<?php

namespace Tests\Feature;

use App\Livewire\Citas\Listado;
use App\Livewire\Publico\VistaVehiculo;
use App\Models\Cita;
use App\Models\User;
use App\Models\Vehiculo;
use App\Services\AgendaCitas;
use App\Support\Catalogos;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Agenda de citas: solo sábados y domingos, franjas de 1 hora con 2 cupos, igual en el panel y en el portal. */
class CitasAgendaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        RateLimiter::clear('cita-publica:127.0.0.1');
    }

    private function sabado(int $semanas = 1): string
    {
        return now()->next(Carbon::SATURDAY)->addWeeks($semanas - 1)->toDateString();
    }

    /** Nueva cita de recepción con los datos completos, lista para guardar. */
    private function panel(string $fecha, string $hora, string $placa = 'PBA-4521'): Testable
    {
        return Livewire::actingAs(User::where('cedula', '1729057412')->firstOrFail())->test(Listado::class)
            ->call('nueva')
            ->set('form.placa', $placa)->set('form.cliente_nombre', 'Juan Pérez')->set('form.cliente_telefono', '0991234567')
            ->set('form.motivo', 'Cambio de aceite')
            ->set('form.fecha_deseada', $fecha)->set('form.hora_inicio', $hora);
    }

    private function portal(string $fecha, string $hora, ?Vehiculo $v = null): Testable
    {
        $v ??= Vehiculo::porPlaca('PBA4521');

        return Livewire::test(VistaVehiculo::class, ['token' => $v->qr_token])
            ->set('motivo', 'Revisión')->set('cliente_nombre', 'Juan')->set('cliente_telefono', '0991112233')
            ->set('fecha_deseada', $fecha)->set('hora_inicio', $hora);
    }

    /** Ocupa la franja con citas abiertas de otros vehículos. */
    private function ocupar(string $fecha, string $hora, int $n, string $estado = 'confirmada'): void
    {
        for ($i = 0; $i < $n; $i++) {
            Cita::create([
                'sede_id' => Catalogos::sedePrincipal()->id, 'placa' => 'PZZ'.random_int(1000, 9999), 'cliente_nombre' => 'Otro',
                'cliente_telefono' => '0990000000', 'fecha_deseada' => $fecha, 'hora_inicio' => $hora, 'motivo' => 'x',
                'origen' => 'recepcion', 'estado' => $estado,
            ]);
        }
    }

    public function test_las_reglas_estan_en_la_configuracion(): void
    {
        $this->assertSame([6, 7], config('taller.citas.dias_permitidos'));
        $this->assertSame(2, config('taller.citas.capacidad_por_franja'));
        $this->assertSame(60, config('taller.citas.duracion_franja_min'));
        $this->assertSame(60, config('taller.citas.dias_anticipacion_max'));
        $this->assertSame(['08:00', '09:00', '10:00', '11:00', '12:00', '13:00'], Cita::franjas());
        $this->assertSame('sábados y domingos', AgendaCitas::diasEnTexto());
        $this->assertSame('Sábado 28 de noviembre de 2026', AgendaCitas::fechaLarga('2026-11-28'));
    }

    public function test_rechaza_lunes_a_viernes_en_el_panel_y_en_el_portal(): void
    {
        $lunes = Carbon::parse($this->sabado(2))->subDays(5);
        for ($d = 0; $d < 5; $d++) {
            $dia = $lunes->copy()->addDays($d)->toDateString();
            $this->panel($dia, '09:00')->call('guardar')->assertHasErrors('form.fecha_deseada')
                ->tap(fn ($c) => $this->assertStringContainsString('Solo se agendan citas los sábados y domingos.', $c->errors()->first('form.fecha_deseada')));
            $this->portal($dia, '09:00')->call('agendar')->assertHasErrors('fecha_deseada')->assertSet('citaEnviada', false);
        }
        $this->assertSame(0, Cita::where('cliente_nombre', 'Juan Pérez')->count());

        $this->panel(Carbon::parse($this->sabado())->addDay()->toDateString(), '09:00')->call('guardar')->assertHasNoErrors(); // domingo
    }

    public function test_rechaza_fechas_pasadas_fuera_de_la_anticipacion_y_franjas_inexistentes(): void
    {
        $sabadoPasado = now()->previous(Carbon::SATURDAY)->toDateString();
        $lejos = now()->addDays(config('taller.citas.dias_anticipacion_max') + 1)->next(Carbon::SATURDAY)->toDateString();

        $this->panel($sabadoPasado, '09:00')->call('guardar')->assertHasErrors('form.fecha_deseada')->tap(fn ($c) => $this->assertStringContainsString('Esa fecha ya pasó', $c->errors()->first('form.fecha_deseada')));
        $this->panel($lejos, '09:00')->call('guardar')->assertHasErrors('form.fecha_deseada')->tap(fn ($c) => $this->assertStringContainsString('hasta 60 días adelante', $c->errors()->first('form.fecha_deseada')));
        $this->panel($this->sabado(), '14:00')->call('guardar')->assertHasErrors('form.hora_inicio');
        $this->panel($this->sabado(), '')->call('guardar')->assertHasErrors('form.hora_inicio');
        $this->panel('', '')->call('guardar')->assertHasErrors('form.fecha_deseada');

        $this->portal($sabadoPasado, '09:00')->call('agendar')->assertHasErrors('fecha_deseada');
        $this->portal($lejos, '09:00')->call('agendar')->assertHasErrors('fecha_deseada');
        $this->portal($this->sabado(), '07:00')->call('agendar')->assertHasErrors('hora_inicio');
    }

    public function test_no_se_elige_una_franja_que_ya_empezo_hoy(): void
    {
        Carbon::setTestNow(Carbon::parse($this->sabado().' 10:30'));

        $this->panel(now()->toDateString(), '10:00')->call('guardar')->assertHasErrors('form.hora_inicio')->tap(fn ($c) => $this->assertStringContainsString('Esa franja ya empezó', $c->errors()->first('form.hora_inicio')));
        $this->panel(now()->toDateString(), '11:00')->call('guardar')->assertHasNoErrors();
    }

    public function test_acepta_dos_citas_en_la_misma_franja_y_rechaza_la_tercera_en_el_panel(): void
    {
        $fecha = $this->sabado();
        $this->panel($fecha, '10:00', 'PBA-4521')->call('guardar')->assertHasNoErrors();
        $this->panel($fecha, '10:00', 'PDE-5678')->call('guardar')->assertHasNoErrors();

        $this->panel($fecha, '10:00', 'PDE-5679')->call('guardar')
            ->assertHasErrors('form.hora_inicio')->tap(fn ($c) => $this->assertStringContainsString('Esa franja se acaba de llenar. Elija otra.', $c->errors()->first('form.hora_inicio')))
            ->assertSet('form.hora_inicio', '')->assertDispatched('citas-disponibilidad');

        $this->assertSame(2, Cita::delDia($fecha)->where('hora_inicio', '10:00')->count());
        // Otra franja del mismo día sigue libre.
        $this->panel($fecha, '12:00', 'PDE-5679')->call('guardar')->assertHasNoErrors();
    }

    public function test_acepta_dos_citas_en_la_misma_franja_y_rechaza_la_tercera_en_el_portal(): void
    {
        $fecha = $this->sabado();
        $this->portal($fecha, '11:00', Vehiculo::porPlaca('PBA4521'))->call('agendar')->assertHasNoErrors()->assertSet('citaEnviada', true);
        $this->portal($fecha, '11:00', Vehiculo::porPlaca('PDE5678'))->call('agendar')->assertHasNoErrors()->assertSet('citaEnviada', true);

        $this->portal($fecha, '11:00', Vehiculo::porPlaca('PDE5679'))->call('agendar')
            ->assertHasErrors('hora_inicio')->tap(fn ($c) => $this->assertStringContainsString('Esa franja se acaba de llenar. Elija otra.', $c->errors()->first('hora_inicio')))
            ->assertSet('citaEnviada', false)->assertDispatched('citas-disponibilidad');
        $this->assertSame(2, Cita::delDia($fecha)->where('hora_inicio', '11:00')->count());
    }

    public function test_una_cita_cancelada_o_atendida_libera_el_cupo(): void
    {
        $fecha = $this->sabado();
        $this->ocupar($fecha, '12:00', 2);
        $this->panel($fecha, '12:00')->call('guardar')->assertHasErrors('form.hora_inicio');

        Cita::delDia($fecha)->where('hora_inicio', '12:00')->first()->update(['estado' => 'cancelada']);
        $this->panel($fecha, '12:00')->call('guardar')->assertHasNoErrors();

        // Lo mismo desde el portal.
        $this->ocupar($fecha, '13:00', 2);
        $this->portal($fecha, '13:00')->call('agendar')->assertHasErrors('hora_inicio');
        Cita::delDia($fecha)->where('hora_inicio', '13:00')->first()->update(['estado' => 'cancelada']);
        $this->portal($fecha, '13:00')->call('agendar')->assertHasNoErrors()->assertSet('citaEnviada', true);
    }

    public function test_la_disponibilidad_del_mes_es_una_consulta_y_marca_los_dias_llenos(): void
    {
        $fecha = $this->sabado(2);
        foreach (Cita::franjas() as $f) {
            $this->ocupar($fecha, $f, 2);
        }
        $this->ocupar($fecha, '08:00', 3, 'cancelada'); // no cuentan
        $otro = Carbon::parse($fecha)->addDay()->toDateString();
        $this->ocupar($otro, '09:00', 1);

        $mes = substr($fecha, 0, 7);
        DB::enableQueryLog();
        $ocupacion = AgendaCitas::ocupacionMes(Catalogos::sedePrincipal()->id, $mes);
        $this->assertCount(1, DB::getQueryLog());
        DB::disableQueryLog();

        // Día lleno: todas sus franjas con los 2 cupos ocupados (el calendario lo tacha).
        $this->assertSame(array_fill_keys(Cita::franjas(), 2), $ocupacion[$fecha]);
        if (substr($otro, 0, 7) === $mes) {
            $this->assertSame(['09:00' => 1], $ocupacion[$otro]);
        }

        // Lo mismo por Livewire, desde el panel y el portal, sin re-render.
        $this->actingAs(User::where('cedula', '1729057412')->firstOrFail());
        $r = Livewire::test(Listado::class)->call('nueva')->call('disponibilidadCitas', $mes)->effects['returns'][0] ?? null;
        $this->assertSame(array_fill_keys(Cita::franjas(), 2), $r['ocupacion'][$fecha]);
        $r = Livewire::test(VistaVehiculo::class, ['token' => Vehiculo::value('qr_token')])->call('disponibilidadCitas', $mes)->effects['returns'][0] ?? null;
        $this->assertSame(array_fill_keys(Cita::franjas(), 2), $r['ocupacion'][$fecha]);

        // Meses fuera de rango o con formato inválido: vacío y sin consultar.
        $this->assertSame([], AgendaCitas::ocupacionMes(Catalogos::sedePrincipal()->id, '2020-01'));
        $this->assertSame([], AgendaCitas::ocupacionMes(Catalogos::sedePrincipal()->id, 'x'));

        // Un día lleno no se puede reservar.
        $this->panel($fecha, '10:00')->call('guardar')->assertHasErrors('form.hora_inicio');
    }

    public function test_el_modal_y_el_portal_usan_el_mismo_selector(): void
    {
        $this->actingAs(User::where('cedula', '1729057412')->firstOrFail());
        Livewire::test(Listado::class)->assertDontSee('selectorCita(', false)
            ->call('nueva')
            ->assertSet('form.fecha_deseada', '')->assertSet('form.hora_inicio', '')
            ->assertSee('selectorCita(', false)->assertSee('modal-lg', false)->assertSee('cita-modal', false)
            ->assertSee('Registrar cita')->assertDontSee('wire:model="form.fecha_deseada"', false)
            ->assertSee('Matriz'); // una sola sede: solo el texto, sin select

        Livewire::test(VistaVehiculo::class, ['token' => Vehiculo::value('qr_token')])
            ->assertSee('selectorCita(', false)->assertSee(__('portal.agendar'))->assertDontSee('type="date"', false)
            ->assertSee('Atendemos con cita los sábados y domingos');

        $this->get(route('citas.index'))->assertOk();
    }
}
