<?php

namespace Tests\Feature;

use App\Livewire\Ordenes\Formulario;
use App\Livewire\Ordenes\Listado;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Nueva OT: presupuesto sin buscador, ítem libre validado, sección "Resumen", estado automático y regla de cobro. */
class OtResumenTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function admin(): User
    {
        return User::where('cedula', '1710000009')->firstOrFail();
    }

    /** Nueva OT de un cliente sin convenio, lista para guardar salvo las líneas. */
    private function nuevaOt(array $items): Testable
    {
        $v = Vehiculo::whereHas('cliente', fn ($q) => $q->whereNull('empresa_colaboradora_id'))->firstOrFail();

        return Livewire::actingAs($this->admin())->test(Formulario::class)
            ->set('cliente_id', $v->cliente_id)->set('vehiculo_id', $v->id)->set('kilometraje_ingreso', 70000)
            ->set('items', $items);
    }

    private function libre(string $descripcion, string $cantidad, string $precio): array
    {
        return ['tipo' => 'libre', 'servicio_id' => null, 'descripcion' => $descripcion, 'cantidad' => $cantidad, 'precio_unitario' => $precio];
    }

    // ───────────── Ítem libre ─────────────

    public static function libresIncompletos(): array
    {
        return [
            'sin descripción' => [['', '1', '10.00'], 'items.0.descripcion', 'Ingrese la descripción'],
            'descripción de 2 caracteres (sin espacios)' => [['  ab  ', '1', '10.00'], 'items.0.descripcion', 'Ingrese la descripción (mínimo 3 caracteres)'],
            'precio 0' => [['Revisión de frenos', '1', '0'], 'items.0.precio_unitario', 'Ingrese un precio mayor a 0'],
            'precio vacío' => [['Revisión de frenos', '1', ''], 'items.0.precio_unitario', 'Ingrese un precio mayor a 0'],
            'precio con 3 decimales' => [['Revisión de frenos', '1', '10.555'], 'items.0.precio_unitario', null],
            'cantidad decimal' => [['Revisión de frenos', '1.5', '10.00'], 'items.0.cantidad', null],
            'cantidad 0' => [['Revisión de frenos', '0', '10.00'], 'items.0.cantidad', null],
        ];
    }

    #[DataProvider('libresIncompletos')]
    public function test_un_item_libre_incompleto_no_guarda_y_marca_su_linea(array $linea, string $campo, ?string $mensaje): void
    {
        $antes = OrdenTrabajo::count();
        $lw = $this->nuevaOt([$this->libre(...$linea)])->call('guardar')->assertHasErrors([$campo]);

        if ($mensaje) {
            $this->assertSame($mensaje, $lw->errors()->first($campo));
        }
        $this->assertSame($antes, OrdenTrabajo::count());
    }

    public function test_un_item_libre_completo_guarda_recortado(): void
    {
        $this->nuevaOt([$this->libre('  Alineación  ', '2', '12.50')])->call('guardar')->assertHasNoErrors();

        $linea = OrdenTrabajo::latest('id')->firstOrFail()->items()->sole();
        $this->assertSame(['libre', 'Alineación', '2.00', '12.50', '25.00'], [$linea->tipo, $linea->descripcion, $linea->cantidad, $linea->precio_unitario, $linea->subtotal]);
    }

    public function test_las_lineas_de_servicio_fijo_a_cero_siguen_guardando(): void
    {
        $s = Servicio::firstOrFail();
        $this->nuevaOt([['tipo' => 'servicio_fijo', 'servicio_id' => $s->id, 'descripcion' => $s->nombre, 'cantidad' => '1', 'precio_unitario' => '0.00']])
            ->call('guardar')->assertHasNoErrors();

        $this->assertSame('0.00', OrdenTrabajo::latest('id')->firstOrFail()->total);
    }

    public function test_agregar_libre_desde_el_servidor_deja_el_precio_vacio(): void
    {
        $this->nuevaOt([])->call('agregarLibre')->assertSet('items.0.precio_unitario', '')->assertSet('items.0.tipo', 'libre');
    }

    // ───────────── Estado inicial y asesor ─────────────

    public function test_la_ot_nueva_toma_el_estado_inicial_y_el_asesor_es_el_usuario(): void
    {
        $this->nuevaOt([$this->libre('Diagnóstico', '1', '20')])->call('guardar')->assertHasNoErrors();

        $ot = OrdenTrabajo::latest('id')->firstOrFail();
        $this->assertSame(OrdenTrabajo::estadoInicial(), $ot->estado);
        $this->assertSame(array_key_first(OrdenTrabajo::ESTADOS), $ot->estado);
        $this->assertSame($this->admin()->empleado->id, $ot->asesor_id);
        $this->assertDatabaseHas('ot_estados', ['orden_id' => $ot->id, 'estado_anterior' => null, 'estado_nuevo' => OrdenTrabajo::estadoInicial()]);
    }

    public function test_editar_no_cambia_el_estado_ni_el_asesor(): void
    {
        $ot = OrdenTrabajo::where('estado', 'en_proceso')->firstOrFail();
        $asesor = $ot->asesor_id;

        Livewire::actingAs(User::where('cedula', '1710000009')->firstOrFail())->test(Formulario::class, ['orden' => $ot])
            ->set('observaciones_recepcion', 'Cambio menor')->call('guardar')->assertHasNoErrors();

        $this->assertSame(['en_proceso', $asesor], [$ot->fresh()->estado, $ot->fresh()->asesor_id]);
    }

    public function test_el_estado_sigue_cambiando_desde_el_listado_con_auditoria(): void
    {
        $ot = OrdenTrabajo::where('estado', 'recibido')->firstOrFail();

        Livewire::actingAs($this->admin())->test(Listado::class)->call('cambiarEstado', $ot->id, 'en_proceso');

        $this->assertSame('en_proceso', $ot->fresh()->estado);
        $this->assertDatabaseHas('ot_estados', ['orden_id' => $ot->id, 'estado_anterior' => 'recibido', 'estado_nuevo' => 'en_proceso']);
        $this->assertDatabaseHas('auditorias', ['auditable_id' => $ot->id, 'auditable_type' => $ot->getMorphClass(), 'accion' => 'actualizado', 'user_id' => $this->admin()->id]);
    }

    // ───────────── Cobro ─────────────

    public function test_pendiente_con_forma_enviada_guarda_null(): void
    {
        $this->nuevaOt([$this->libre('Diagnóstico', '1', '20')])
            ->set('estado_cobro', 'pendiente')->set('forma_cobro', 'efectivo')
            ->call('guardar')->assertHasNoErrors()->assertSet('forma_cobro', null);

        $this->assertNull(OrdenTrabajo::latest('id')->value('forma_cobro'));
    }

    public function test_pagado_sin_forma_da_error(): void
    {
        $lw = $this->nuevaOt([$this->libre('Diagnóstico', '1', '20')])
            ->set('estado_cobro', 'pagado')->set('forma_cobro', null)
            ->call('guardar')->assertHasErrors(['forma_cobro' => 'required_if']);

        $this->assertSame('Seleccione la forma de cobro.', $lw->errors()->first('forma_cobro'));
    }

    public function test_pagado_con_forma_guarda(): void
    {
        $this->nuevaOt([$this->libre('Diagnóstico', '1', '20')])
            ->set('estado_cobro', 'pagado')->set('forma_cobro', 'transferencia')
            ->call('guardar')->assertHasNoErrors();

        $this->assertSame(['pagado', 'transferencia'], [OrdenTrabajo::latest('id')->value('estado_cobro'), OrdenTrabajo::latest('id')->value('forma_cobro')]);
    }

    public function test_al_editar_una_ot_pendiente_con_forma_antigua_se_limpia(): void
    {
        $ot = OrdenTrabajo::firstOrFail();
        DB::table('ordenes_trabajo')->where('id', $ot->id)->update(['estado_cobro' => 'pendiente', 'forma_cobro' => 'efectivo']);

        Livewire::actingAs($this->admin())->test(Formulario::class, ['orden' => $ot->fresh()])
            ->assertSet('forma_cobro', null)->call('guardar')->assertHasNoErrors();

        $this->assertNull($ot->fresh()->forma_cobro);
    }

    public function test_la_migracion_de_datos_limpia_las_ot_pendientes_con_forma(): void
    {
        [$a, $b] = OrdenTrabajo::orderBy('id')->take(2)->pluck('id')->all();
        DB::table('ordenes_trabajo')->where('id', $a)->update(['estado_cobro' => 'pendiente', 'forma_cobro' => 'transferencia']);
        DB::table('ordenes_trabajo')->where('id', $b)->update(['estado_cobro' => 'pagado', 'forma_cobro' => 'efectivo']);

        $migracion = require database_path('migrations/2026_11_30_000001_limpia_forma_cobro_de_ot_pendientes.php');
        $migracion->up();
        $migracion->up(); // idempotente

        $this->assertNull(DB::table('ordenes_trabajo')->where('id', $a)->value('forma_cobro'));
        $this->assertSame('efectivo', DB::table('ordenes_trabajo')->where('id', $b)->value('forma_cobro'), 'Una OT pagada conserva su forma.');
    }

    // ───────────── Vistas ─────────────

    public function test_crear_y_editar_responden_sin_las_secciones_quitadas(): void
    {
        $ot = OrdenTrabajo::firstOrFail();
        foreach (['/panel/ordenes/nueva', route('ordenes.edit', $ot)] as $url) {
            $html = $this->actingAs($this->admin())->get($url)->assertOk()->getContent();

            foreach (['Agregar otro servicio', 'Técnico y estado', 'Quién recibe', 'Estado de la orden', 'wire:model="estado"', 'ot-seccion-tecnico'] as $fuera) {
                $this->assertStringNotContainsString($fuera, $html, "{$url}: no debe tener «{$fuera}».");
            }
            $resumen = substr($html, strpos($html, 'id="ot-seccion-resumen"'));
            $this->assertStringContainsString('wire:model="tecnico_id"', $resumen, 'El técnico va en Resumen.');
            $this->assertStringContainsString('data-segmentado="estado_cobro"', $resumen, 'El estado de cobro es un segmentado.');
            $this->assertStringContainsString('wire:model="forma_cobro"', $resumen);
            $this->assertStringContainsString(e(__('ordenes.presupuesto.agregar_libre')), $html);
            $this->assertStringContainsString(e(__('ordenes.presupuesto.libre_incompleto')), $html);
        }
    }

    public function test_la_seccion_se_llama_4_resumen_sin_convenio(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel/ordenes/nueva')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<span class="seccion-ot-num">4\.<\/span>\s*(<!--.*?-->)?Resumen/', $html);
    }

    public function test_forma_de_cobro_deshabilitada_si_esta_pendiente(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel/ordenes/nueva')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<select[^>]*wire:model="forma_cobro"[^>]*\sdisabled/', $html);
    }

    public function test_registro_rapido_usa_la_grilla_alineada_y_fotos_compactas(): void
    {
        $html = $this->actingAs($this->admin())->get('/panel/ordenes/nueva')->assertOk()->getContent();

        $this->assertStringContainsString('modal-caja modal-5xl', $html);
        $this->assertStringContainsString('form-alineado', $html);
        $this->assertStringContainsString('fotos-compacta', $html);
        // Fila 3 de Cliente: Correo | Empresa colaboradora; Dirección después.
        $correo = strpos($html, 'Correo (opcional)');
        $empresa = strpos($html, e(__('convenios.etiqueta')), $correo);
        $direccion = strpos($html, 'Dirección (opcional)', $correo);
        $this->assertNotFalse($empresa);
        $this->assertLessThan($direccion, $empresa);
    }

    public function test_el_formulario_de_clientes_usa_la_grilla_del_registro_rapido(): void
    {
        $html = $this->actingAs($this->admin())->get(route('clientes.index', ['nuevo' => 1]))->assertOk()->getContent();

        $this->assertStringContainsString('<div class="form-alineado">', $html);
        $this->assertStringContainsString('modal-caja modal-md', $html);
        $modal = substr($html, strpos($html, '<div class="form-alineado">'));
        $this->assertTrue(strpos($modal, 'Tipo de documento') < strpos($modal, 'Número de documento')
            && strpos($modal, 'Número de documento') < strpos($modal, 'Nombre / Razón social')
            && strpos($modal, 'Teléfono WhatsApp') < strpos($modal, 'Correo (opcional)')
            && strpos($modal, 'Correo (opcional)') < strpos($modal, 'Dirección (opcional)'), 'Orden de la grilla de 2 columnas');
    }
}
