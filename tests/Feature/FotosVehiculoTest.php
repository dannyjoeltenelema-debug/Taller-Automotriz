<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\RegistroRapido;
use App\Livewire\Vehiculos\Formulario;
use App\Models\User;
use App\Models\Vehiculo;
use App\Models\VehiculoFoto;
use App\Services\FotosVehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Fotos de vehículos: privadas, recodificadas, con tope y asociadas en la misma transacción. */
class FotosVehiculoTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    private Vehiculo $vehiculo;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed();
        $this->vehiculo = Vehiculo::where('placa', 'PBA4521')->firstOrFail();
    }

    private function admin(): User
    {
        return $this->administrador();
    }

    private function foto(?Vehiculo $v = null): VehiculoFoto
    {
        $v ??= $this->vehiculo;
        app(FotosVehiculo::class)->guardar($v, [UploadedFile::fake()->image('original.jpg', 800, 600)], $this->admin()->id);

        return $v->fotos()->latest('id')->firstOrFail();
    }

    private function url(VehiculoFoto $f, ?Vehiculo $v = null, ?string $tamano = null): string
    {
        return route('vehiculos.fotos.show', array_filter([$v ?? $this->vehiculo, $f, $tamano]));
    }

    public function test_un_invitado_va_al_login(): void
    {
        $this->get($this->url($this->foto()))->assertRedirect('/login');
    }

    public function test_un_usuario_autenticado_con_permiso_ve_la_foto_con_cache_privada(): void
    {
        $foto = $this->foto();
        foreach ([null, 'grande', 'miniatura'] as $tamano) {
            $r = $this->actingAs($this->admin())->get($this->url($foto, null, $tamano))->assertOk();
            $this->assertSame('image/webp', $r->headers->get('Content-Type'));
            $this->assertStringContainsString('private', $r->headers->get('Cache-Control'));
            $this->assertStringContainsString('max-age=86400', $r->headers->get('Cache-Control'));
            $this->assertStringNotContainsString('public', $r->headers->get('Cache-Control'));
        }
    }

    public function test_un_usuario_sin_permiso_recibe_403(): void
    {
        $this->actingAs(User::factory()->create())->get($this->url($this->foto()))->assertForbidden();
    }

    public function test_la_foto_de_otro_vehiculo_da_404(): void
    {
        $foto = $this->foto(Vehiculo::where('placa', 'PCD1234')->firstOrFail());

        $this->actingAs($this->admin())->get($this->url($foto, $this->vehiculo))->assertNotFound();
        $this->actingAs($this->admin())->get($this->url($foto).'/enorme')->assertNotFound();
    }

    public function test_se_guarda_recodificada_en_el_disco_privado_sin_el_nombre_original(): void
    {
        app(FotosVehiculo::class)->guardar($this->vehiculo, [UploadedFile::fake()->image('mi-casa.png', 3000, 1500)], null);
        $foto = $this->vehiculo->fotos()->sole();

        $this->assertMatchesRegularExpression('#^vehiculos/'.$this->vehiculo->id.'/[0-9a-f\-]{36}\.webp$#', $foto->ruta);
        $this->assertMatchesRegularExpression('#^vehiculos/'.$this->vehiculo->id.'/thumbs/[0-9a-f\-]{36}\.webp$#', $foto->ruta_miniatura);
        Storage::disk('local')->assertExists([$foto->ruta, $foto->ruta_miniatura]);
        $this->assertSame([1600, 800], [$foto->ancho, $foto->alto]);
        $mini = getimagesizefromstring(Storage::disk('local')->get($foto->ruta_miniatura));
        $this->assertSame([400, 200, IMAGETYPE_WEBP], [$mini[0], $mini[1], $mini[2]]);
    }

    public function test_el_formulario_guarda_las_fotos_y_la_galeria_las_muestra(): void
    {
        Livewire::actingAs($this->admin())->test(Formulario::class, ['vehiculo' => $this->vehiculo])
            ->set('fotos', [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')])
            ->call('guardar')->assertHasNoErrors()->assertRedirect();

        $this->assertSame(2, $this->vehiculo->fotos()->count());
        $this->assertSame($this->admin()->id, $this->vehiculo->fotos()->first()->subido_por);
        $this->actingAs($this->admin())->get(route('vehiculos.show', $this->vehiculo))->assertOk()
            ->assertSee($this->url($this->vehiculo->fotos()->first(), null, 'miniatura'))->assertSee('loading="lazy"', false);
    }

    public function test_no_deja_subir_mas_de_ocho_contando_las_existentes(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->foto();
        }
        $lw = Livewire::actingAs($this->admin())->test(Formulario::class, ['vehiculo' => $this->vehiculo]);
        $lw->set('fotos', [UploadedFile::fake()->image('a.jpg', 10, 10), UploadedFile::fake()->image('b.jpg', 10, 10)])
            ->call('guardar')->assertHasErrors('fotos');
        $this->assertSame(7, $this->vehiculo->fotos()->count());
    }

    public function test_un_archivo_que_no_es_imagen_es_rechazado(): void
    {
        $falsa = UploadedFile::fake()->createWithContent('foto.jpg', '<?php echo "hola"; ?>');
        Livewire::actingAs($this->admin())->test(Formulario::class, ['vehiculo' => $this->vehiculo])
            ->set('fotos', [UploadedFile::fake()->create('informe.pdf', 10, 'application/pdf')])->call('guardar'); // la subida temporal la descarta
        $this->assertSame(0, $this->vehiculo->fotos()->count());

        // Con extensión de imagen pero sin serlo: GD no la abre.
        Livewire::actingAs($this->admin())->test(Formulario::class, ['vehiculo' => $this->vehiculo])
            ->set('fotos', [$falsa])->call('guardar')->assertHasErrors('fotos');
        $this->assertSame(0, $this->vehiculo->fotos()->count());

        try {
            app(FotosVehiculo::class)->guardar($this->vehiculo, [UploadedFile::fake()->image('ok.jpg'), $falsa], null);
            $this->fail('Debió rechazarla.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fotos', $e->errors());
        }
        $this->assertSame([], Storage::disk('local')->allFiles('vehiculos'), 'Los archivos ya escritos se borran.');
    }

    public function test_una_imagen_con_codigo_anexado_queda_limpia(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'foto');
        $img = imagecreatetruecolor(20, 20);
        imagejpeg($img, $ruta);
        file_put_contents($ruta, '<?php system("x"); ?>', FILE_APPEND);

        app(FotosVehiculo::class)->guardar($this->vehiculo, [new UploadedFile($ruta, 'x.jpg', null, null, true)], null);
        $this->assertStringNotContainsString('<?php', Storage::disk('local')->get($this->vehiculo->fotos()->sole()->ruta));
        unlink($ruta);
    }

    public function test_registro_rapido_asocia_las_fotos_al_vehiculo_nuevo(): void
    {
        Livewire::actingAs($this->admin())->test(RegistroRapido::class)->call('abrir', $this->vehiculo->cliente_id)
            ->set('vehiculo.placa', 'PFF-1234')->set('vehiculo.marca', 'Kia')->set('vehiculo.modelo', 'Rio')->set('vehiculo.anio', '2022')->set('vehiculo.color', 'Blanco')
            ->set('fotos', [UploadedFile::fake()->image('a.jpg', 50, 50)])
            ->call('guardar')->assertHasNoErrors()->assertSet('fotos', [])->assertDispatched('fotos-limpiar');

        $this->assertSame(1, Vehiculo::porPlaca('PFF1234')->fotos()->count());
    }

    public function test_eliminar_foto_borra_registro_y_archivos_solo_de_ese_vehiculo(): void
    {
        $propia = $this->foto();
        $ajena = $this->foto(Vehiculo::where('placa', 'PCD1234')->firstOrFail());

        Livewire::actingAs($this->admin())->test(Formulario::class, ['vehiculo' => $this->vehiculo])
            ->call('eliminarFoto', $ajena->id)->assertDispatched('toast', tipo: 'error')
            ->call('eliminarFoto', $propia->id)->assertDispatched('fotos-existentes', total: 0);

        $this->assertModelMissing($propia);
        $this->assertModelExists($ajena);
        Storage::disk('local')->assertMissing([$propia->ruta, $propia->ruta_miniatura]);
    }

    public function test_borrar_un_vehiculo_borra_sus_fotos(): void
    {
        $v = Vehiculo::create(['placa' => 'PGG-1111', 'cliente_id' => $this->vehiculo->cliente_id, 'marca_id' => $this->vehiculo->marca_id, 'modelo' => 'X', 'anio' => 2020, 'color' => 'Rojo']);
        $foto = $this->foto($v);
        $v->delete();

        $this->assertModelMissing($foto);
        Storage::disk('local')->assertMissing([$foto->ruta, $foto->ruta_miniatura]);
    }

    public function test_la_consulta_publica_no_muestra_fotos(): void
    {
        $this->foto();
        $this->get(route('publico.vehiculo', $this->vehiculo->qr_token))->assertOk()->assertDontSee('/fotos/');
    }

    public function test_el_formulario_ya_no_pide_vin_motor_transmision_intervalo_ni_activo(): void
    {
        $html = $this->actingAs($this->admin())->get(route('vehiculos.edit', $this->vehiculo))->assertOk()->getContent();
        foreach (['wire:model="vin"', 'numero_motor', 'transmision', 'intervalo_mantenimiento_km', 'wire:model="activo"', 'GLP'] as $fuera) {
            $this->assertStringNotContainsString($fuera, $html);
        }
        // Lo que ya tenía guardado no se pierde al editar.
        Livewire::actingAs($this->admin())->test(Formulario::class, ['vehiculo' => $this->vehiculo])->set('color', 'Azul')->call('guardar')->assertHasNoErrors();
        $this->assertSame('9BGKS48U0KG123456', $this->vehiculo->fresh()->vin);
    }

    public function test_combustible_solo_admite_los_cuatro_valores(): void
    {
        $lw = Livewire::actingAs($this->admin())->test(Formulario::class, ['vehiculo' => $this->vehiculo]);
        $lw->set('tipo_combustible', 'glp')->call('guardar')->assertHasErrors('tipo_combustible');
        $lw->set('tipo_combustible', 'electrico')->call('guardar')->assertHasNoErrors();
    }
}
