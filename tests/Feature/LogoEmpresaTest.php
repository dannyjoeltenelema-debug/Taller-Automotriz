<?php

namespace Tests\Feature;

use App\Livewire\Configuracion\DatosEmpresa;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\PersonalDePrueba;
use Tests\TestCase;

/** Datos del taller: logo (PNG, JPG, WEBP, ICO; no SVG), favicon y apple-touch-icon; sin campo IVA. */
class LogoEmpresaTest extends TestCase
{
    use PersonalDePrueba, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');  // temporales de Livewire
        Storage::fake(config('taller.logo.disco'));
    }

    private function admin(): User
    {
        return $this->administrador();
    }

    private function subir(UploadedFile $archivo)
    {
        return Livewire::actingAs($this->admin())->test(DatosEmpresa::class)->set('logoArchivo', $archivo);
    }

    /** @return array{int,int} */
    private function medidas(string $ruta): array
    {
        $info = getimagesizefromstring(Storage::disk('public')->get($ruta));

        return [$info[0], $info[1]];
    }

    /** ICO con una imagen PNG adentro (formato de Windows Vista en adelante). */
    private function icoConPng(): string
    {
        $img = imagecreatetruecolor(48, 48);
        imagefill($img, 0, 0, imagecolorallocate($img, 30, 64, 175));
        ob_start();
        imagepng($img);
        $png = (string) ob_get_clean();

        return pack('vvv', 0, 1, 1).pack('CCCCvvVV', 48, 48, 0, 0, 1, 32, strlen($png), 22).$png;
    }

    /** ICO clásico: DIB de 32 bits (2×2) con el alto duplicado por la máscara AND. */
    private function icoConDib(): string
    {
        $cab = pack('VllvvVVllVV', 40, 2, 4, 1, 32, 0, 16, 0, 0, 0, 0);
        $pixeles = str_repeat("\xAF\x40\x1E\xFF", 4);   // BGRA
        $mascara = str_repeat("\x00", 8);              // 2 filas × 4 bytes
        $dib = $cab.$pixeles.$mascara;

        return pack('vvv', 0, 1, 1).pack('CCCCvvVV', 2, 2, 0, 0, 1, 32, strlen($dib), 22).$dib;
    }

    public function test_subir_un_png_genera_logo_favicon_y_apple_touch_icon(): void
    {
        $this->subir(UploadedFile::fake()->image('logo.png', 300, 100))->assertHasNoErrors()
            ->assertDispatched('toast')->assertDispatched('marca-empresa-actualizada')->assertSet('logoArchivo', null);

        $e = Empresa::firstOrFail();
        $this->assertSame(['empresa/logo.png', 'empresa/favicon-32.png', 'empresa/apple-touch-icon.png'], [$e->logo, $e->favicon, $e->apple_touch_icon]);
        Storage::disk('public')->assertExists([$e->logo, $e->favicon, $e->apple_touch_icon]);
        $this->assertSame([192, 64], $this->medidas($e->logo), 'Alto 64 px, ancho proporcional.');
        $this->assertSame([32, 32], $this->medidas($e->favicon));
        $this->assertSame([180, 180], $this->medidas($e->apple_touch_icon));
        $this->assertStringStartsWith("\x89PNG", Storage::disk('public')->get($e->favicon));
        $this->assertStringContainsString('/storage/empresa/logo.png?v='.$e->updated_at->getTimestamp(), $e->logoUrl());
    }

    public function test_acepta_jpg_webp_e_ico(): void
    {
        $this->subir(UploadedFile::fake()->image('logo.jpg', 120, 120))->assertHasNoErrors();
        $this->subir(UploadedFile::fake()->image('logo.webp', 120, 60))->assertHasNoErrors();
        $this->assertSame([128, 64], $this->medidas(Empresa::firstOrFail()->logo));

        $this->subir(UploadedFile::fake()->createWithContent('logo.ico', $this->icoConPng()))->assertHasNoErrors();
        $this->assertSame([64, 64], $this->medidas(Empresa::firstOrFail()->logo));

        $this->subir(UploadedFile::fake()->createWithContent('clasico.ico', $this->icoConDib()))->assertHasNoErrors();
        $this->assertSame([32, 32], $this->medidas(Empresa::firstOrFail()->favicon));
    }

    public function test_svg_o_un_archivo_que_no_es_imagen_se_rechaza(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"><script>alert(1)</script></svg>';
        $this->subir(UploadedFile::fake()->createWithContent('logo.svg', $svg))->assertHasErrors('logoArchivo');
        $this->subir(UploadedFile::fake()->createWithContent('logo.png', 'esto no es una imagen'))->assertHasErrors('logoArchivo');
        $this->subir(UploadedFile::fake()->createWithContent('logo.ico', "\x00\x00\x01\x00basura"))->assertHasErrors('logoArchivo');
        $this->subir(UploadedFile::fake()->image('enorme.png', 100, 100)->size(3000))->assertHasErrors('logoArchivo');

        $this->assertNull(Empresa::firstOrFail()->logo);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_los_layouts_muestran_el_logo_y_el_favicon(): void
    {
        $this->subir(UploadedFile::fake()->image('logo.png', 300, 100));
        $e = Empresa::actual();

        foreach (['/panel/ordenes' => $this->admin(), '/' => null, '/login' => null] as $url => $user) {
            $this->app['auth']->forgetGuards();
            $user && $this->actingAs($user);
            $this->get($url)->assertOk()
                ->assertSee('<img src="'.$e->logoUrl().'"', false)
                ->assertSee('<link rel="icon" type="image/png" sizes="32x32" href="'.$e->faviconUrl().'">', false)
                ->assertSee('<link rel="apple-touch-icon" sizes="180x180" href="'.$e->appleTouchIconUrl().'">', false)
                ->assertSee($e->razon_social);
        }
    }

    public function test_sin_logo_solo_el_nombre_y_el_favicon_por_defecto(): void
    {
        $this->get('/')->assertOk()->assertDontSee('/storage/empresa/', false)
            ->assertSee('<link rel="icon" href="'.asset('favicon.ico').'">', false)->assertDontSee('apple-touch-icon');
    }

    public function test_quitar_borra_los_archivos_y_vuelve_al_favicon_por_defecto(): void
    {
        $this->subir(UploadedFile::fake()->image('logo.png', 300, 100));

        Livewire::actingAs($this->admin())->test(DatosEmpresa::class)->call('quitarLogo')->assertDispatched('marca-empresa-actualizada', logo: null);

        $e = Empresa::firstOrFail();
        $this->assertSame([null, null, null], [$e->logo, $e->favicon, $e->apple_touch_icon]);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->get('/')->assertSee('favicon.ico');
    }

    public function test_el_formulario_ya_no_tiene_iva_y_guardar_no_lo_cambia(): void
    {
        Livewire::actingAs($this->admin())->test(DatosEmpresa::class)
            ->assertDontSee('IVA (%)')->assertSee('Logo de la empresa')->assertSee('No se acepta SVG')
            ->set('form.razon_social', 'Taller Andino')->set('form.iva_porcentaje', '0')->call('guardar')->assertHasNoErrors();

        $e = Empresa::firstOrFail();
        $this->assertSame('Taller Andino', $e->razon_social);
        $this->assertEquals(15, $e->iva_porcentaje);
        $this->assertSame(15.0, Empresa::ivaPorcentaje());
    }
}
