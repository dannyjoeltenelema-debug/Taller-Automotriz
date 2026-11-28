<?php

namespace Database\Seeders;

use App\Enums\TipoDescuento;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\EmpresaColaboradora;
use App\Models\Marca;
use App\Models\OrdenTrabajo;
use App\Models\Sede;
use App\Models\Servicio;
use App\Models\Vehiculo;
use App\Services\CalculadorDescuento;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Clientes, vehículos, OTs y citas de ejemplo (sin inventario). */
class DemoOperacionSeeder extends Seeder
{
    public function run(): void
    {
        $avianca = EmpresaColaboradora::where('nombre', 'Avianca')->value('id');

        $clientes = [
            'juan' => ['cedula', '1722223334', 'Juan Carlos Pérez Andrade', '0991234567', 'jperez@correo.ec', null],
            'ana' => ['cedula', '0912345675', 'Ana Lucía Torres Villacís', '0987654321', 'anatorres@correo.ec', $avianca],
            'trans' => ['ruc', '1791234567001', 'Transportes Andinos S.A.', '0992334455', 'flota@transandinos.ec', null],
            'roberto' => ['cedula', '1713579132', 'Roberto Vásquez Mora', '0976543210', null, $avianca],
            'comercial' => ['ruc', '0990011223001', 'Comercial El Ejido Cía. Ltda.', '0942567890', 'compras@elejido.ec', null],
        ];
        $c = [];
        foreach ($clientes as $k => [$tipo, $doc, $nom, $tel, $mail, $conv]) {
            $c[$k] = Cliente::create([
                'tipo_documento' => $tipo, 'numero_documento' => $doc, 'nombres' => $nom, 'telefono' => $tel,
                'email' => $mail, 'empresa_colaboradora_id' => $conv, 'direccion' => $k === 'trans' ? 'Panamericana Norte km 7, Quito' : null,
            ]);
        }

        $marca = Marca::pluck('id', 'nombre');
        $v = [];
        foreach ([
            ['PBA-4521', 'juan', 'Chevrolet', 'Sail', 2019, 'Plata', 'gasolina', 'manual', '9BGKS48U0KG123456'],
            ['PCD-1234', 'ana', 'Kia', 'Sportage', 2021, 'Blanco', 'gasolina', 'automatica', null],
            ['PDE-5678', 'trans', 'Toyota', 'Hilux', 2020, 'Gris', 'diesel', 'manual', 'MR0FB8CD3L0123456'],
            ['PDE-5679', 'trans', 'Toyota', 'Hilux', 2022, 'Blanco', 'diesel', 'manual', null],
            ['PBX-7890', 'roberto', 'Hyundai', 'Accent', 2018, 'Amarillo', 'gasolina', 'manual', null],
            ['GSA-3456', 'comercial', 'Chevrolet', 'D-Max', 2017, 'Rojo', 'diesel', 'manual', null],
        ] as [$placa, $cli, $nombreMarca, $modelo, $anio, $color, $comb, $trans, $vin]) {
            $v[$placa] = Vehiculo::create([
                'placa' => $placa, 'cliente_id' => $c[$cli]->id, 'marca_id' => $marca[$nombreMarca], 'modelo' => $modelo,
                'anio' => $anio, 'color' => $color, 'tipo_combustible' => $comb, 'transmision' => $trans, 'vin' => $vin,
            ]);
        }

        $sede = Sede::where('es_principal', true)->firstOrFail();
        $asesor = Empleado::where('cedula', '1712345675')->firstOrFail(); // Diego Salazar (administrador): recibe las OT de demo
        $tecnicos = Empleado::tecnicosActivos()->orderBy('id')->get();
        $servicios = Servicio::get(['id', 'nombre'])->keyBy('nombre');

        // Los precios de las líneas son de ejemplo: el catálogo se siembra en 0.00.
        $ot = function (Vehiculo $veh, string $fecha, int $km, array $fijos, array $libres, array $estados, ?Empleado $tec, ?string $cobro = null, TipoDescuento $tipo = TipoDescuento::Ninguno, int $porcentaje = 0) use ($asesor, $servicios, $sede) {
            DB::transaction(function () use ($veh, $fecha, $km, $fijos, $libres, $estados, $tec, $cobro, $tipo, $porcentaje, $asesor, $servicios, $sede) {
                $items = [];
                // El catálogo tiene solo 3 servicios: el resto de trabajos de ejemplo va como ítem libre.
                foreach ($fijos as [$nombre, $precio]) {
                    $servicio = $servicios[$nombre] ?? null;
                    $items[] = ['tipo' => $servicio ? 'servicio_fijo' : 'libre', 'servicio_id' => $servicio?->id, 'descripcion' => $nombre, 'cantidad' => 1, 'precio_unitario' => $precio];
                }
                foreach ($libres as [$desc, $cant, $precio]) {
                    $items[] = ['tipo' => 'libre', 'servicio_id' => null, 'descripcion' => $desc, 'cantidad' => $cant, 'precio_unitario' => $precio];
                }
                $totales = app(CalculadorDescuento::class)->calcular($items, $tipo, $porcentaje);

                $orden = OrdenTrabajo::create([
                    'sede_id' => $sede->id, 'vehiculo_id' => $veh->id, 'cliente_id' => $veh->cliente_id,
                    'asesor_id' => $asesor->id, 'tecnico_id' => $tec?->id, 'fecha_ingreso' => $fecha,
                    'kilometraje_ingreso' => $km, 'proximo_kilometraje' => $km + $veh->intervaloKm(),
                    'observaciones_recepcion' => "Vehículo ingresa por mantenimiento.\n- Rayón leve en puerta posterior derecha",
                    'checklist' => [
                        ['nombre' => 'Rayón leve en puerta posterior derecha', 'ok' => true, 'nota' => '', 'manual' => false],
                    ],
                    'descuento_tipo' => $tipo, 'descuento_porcentaje' => $porcentaje,
                    'estado' => 'recibido',
                ] + collect($totales)->only(['subtotal', 'descuento', 'iva', 'total'])->all());

                foreach ($items as $it) {
                    $orden->items()->create($it + ['subtotal' => CalculadorDescuento::subtotalLinea($it['cantidad'], $it['precio_unitario'])]);
                }

                foreach ($estados as $e) {
                    $orden->update(['estado' => $e]);
                }
                if ($cobro) {
                    $orden->update(['estado_cobro' => 'pagado', 'forma_cobro' => $cobro]);
                }
                if ($orden->estado === 'entregado') {
                    $orden->update(['fecha_entrega' => (new \DateTime($fecha))->modify('+1 day')]);
                }
            });
        };

        $entregada = ['en_proceso', 'entregado'];
        // Historial (entregadas)
        $ot($v['PBA-4521'], now()->subMonths(7)->format('Y-m-d 09:15'), 40210, [['Cambio de aceite de motor', 35], ['Cambio de filtro de aceite', 8]], [['Aceite 10W-30 sintético (galón)', 1, 32.50]], $entregada, $tecnicos[0], 'efectivo');
        $ot($v['PBA-4521'], now()->subMonths(2)->format('Y-m-d 10:00'), 45380, [['Cambio de aceite de motor', 35], ['Revisión de neumáticos y presión', 10]], [], $entregada, $tecnicos[0], 'tarjeta');
        $ot($v['PDE-5678'], now()->subDays(20)->format('Y-m-d 08:30'), 98120, [['Inspección del sistema de frenos', 45]], [['Rectificación de discos (par)', 1, 40.00]], $entregada, $tecnicos[2], 'transferencia');
        // Activas (dos de clientes de Avianca: una con % y otra como ROL)
        $ot($v['PCD-1234'], now()->subDays(1)->format('Y-m-d 11:20'), 22500, [['Inspección general de seguridad con informe', 60]], [['Limpieza de cuerpo de aceleración', 1, 15.00]], ['en_proceso'], $tecnicos[1], null, TipoDescuento::Porcentaje, 10);
        $ot($v['PDE-5679'], now()->format('Y-m-d 08:45'), 31050, [['Cambio de filtro de combustible', 22], ['Limpieza de motor', 30]], [], ['en_proceso'], $tecnicos[2]);
        $ot($v['PBX-7890'], now()->format('Y-m-d 09:30'), 120400, [['Inspección de suspensión', 18]], [['Cambio de terminales de dirección (mano de obra)', 2, 12.50]], [], null, null, TipoDescuento::Rol);

        // Citas: la agenda atiende sábados y domingos (config/taller.php → citas.dias_permitidos).
        $sabado = now()->next(\Carbon\Carbon::SATURDAY);
        Cita::create([
            'sede_id' => $sede->id, 'vehiculo_id' => $v['PBA-4521']->id, 'placa' => 'PBA4521', 'cliente_nombre' => 'Juan Carlos Pérez Andrade',
            'cliente_telefono' => '0991234567', 'fecha_deseada' => $sabado->toDateString(), 'hora_inicio' => '09:00',
            'motivo' => 'Cambio de aceite', 'observacion' => 'Escaneó el QR del parabrisas', 'origen' => 'qr_vehiculo',
        ]);
        Cita::create([
            'sede_id' => $sede->id, 'vehiculo_id' => $v['GSA-3456']->id, 'placa' => 'GSA3456', 'cliente_nombre' => 'Comercial El Ejido Cía. Ltda.',
            'cliente_telefono' => '0942567890', 'fecha_deseada' => $sabado->copy()->addDay()->toDateString(), 'hora_inicio' => '11:00',
            'motivo' => 'Ruido en la suspensión', 'origen' => 'recepcion', 'estado' => 'confirmada',
        ]);
        Cita::create([
            'sede_id' => $sede->id, 'placa' => 'PCX1020', 'cliente_nombre' => 'Paola Jiménez Ortiz',
            'cliente_telefono' => '0984455667', 'fecha_deseada' => $sabado->toDateString(), 'hora_inicio' => '08:00',
            'motivo' => 'Revisión de frenos', 'observacion' => 'Cliente nuevo, llamó por teléfono', 'origen' => 'recepcion',
        ]);
    }
}
