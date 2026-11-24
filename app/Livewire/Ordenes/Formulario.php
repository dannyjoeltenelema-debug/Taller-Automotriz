<?php

namespace App\Livewire\Ordenes;

use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Models\Auditoria;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\Modelo;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Models\Vehiculo;
use App\Rules\CedulaRucEcuador;
use App\Rules\PlacaEcuador;
use App\Services\CalculadorDescuento;
use App\Support\Catalogos;
use App\Support\Dinero;
use App\Support\Placa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;

#[Layout('components.layouts.panel')]
class Formulario extends Component
{
    use AvisaRegistroInexistente;

    /**
     * OT que se edita (null = nueva). Se guarda el id, no el modelo: un modelo público se vuelve a
     * buscar con findOrFail en cada petición y, si ya no existe, Livewire responde 404.
     */
    #[Locked]
    public ?int $ordenId = null;

    /** La OT que resolvió la ruta al montar: el primer render no la vuelve a consultar. No viaja en el snapshot. */
    private ?OrdenTrabajo $ordenMontada = null;

    // Cliente y vehículo
    public ?int $cliente_id = null;

    public ?int $vehiculo_id = null;

    public string $buscarCliente = '';

    // Alta rápida (modal)
    public bool $modalAlta = false;

    public bool $altaSoloVehiculo = false;

    public array $nuevo = [];

    /** Cliente ya registrado con el documento escrito en el alta rápida (se le agrega el vehículo; su convenio no se toca). */
    public ?int $clienteExistenteId = null;

    // Ingreso
    public ?int $sede_id = null;

    public string $fecha_ingreso = '';

    public $kilometraje_ingreso = null;

    public $proximo_kilometraje = null;

    public bool $proximoManual = false;

    public ?string $nivel_combustible = '1/2';

    // Recepción y diagnóstico
    public string $observaciones_recepcion = '';

    public array $checklist = [];

    public string $diagnostico = '';

    public ?int $tecnico_id = null;

    /** Solo si el usuario no tiene empleado vinculado (p. ej. un superadmin): quién figura como asesor. */
    public ?int $asesor_id = null;

    // Presupuesto: ítems servicio_fijo | libre. Se editan en el navegador ($wire.items, sin petición por clic);
    // el servidor los valida y recalcula los totales al guardar.
    public array $items = [];

    /**
     * Lo que el navegador necesita para mostrar los totales en vivo: % de descuento del convenio, % de IVA
     * (el guardado en la OT o el vigente), subtotal de las líneas de Inventario (solo lectura) y nombre del
     * convenio. Solo para mostrar: el servidor nunca lo usa para calcular.
     */
    #[Locked]
    public array $presupuesto = ['descuento' => '0.00', 'iva' => '0.00', 'productos' => '0.00', 'convenio' => null];

    // Estado y cobro
    public string $estado = 'recibido';

    public string $estado_cobro = 'pendiente';

    public ?string $forma_cobro = null;

    /** Interruptor "Incluir IVA". Por defecto encendido; el servidor lo respeta al recalcular. */
    public bool $incluye_iva = true;

    /** Textos del resumen guiado que solo conoce el servidor (nombre del cliente y placa). Solo para mostrar. */
    #[Locked]
    public array $guia = ['cliente' => null, 'placa' => null];

    // Conversión desde cita
    public ?int $cita_id = null;

    public function mount(?OrdenTrabajo $orden = null): void
    {
        $this->resetNuevo(); // el modal de alta rápida siempre está en la página (x-show)
        if ($orden?->exists) {
            $this->ordenMontada = $orden;
            $this->ordenId = $orden->id;
            $this->fill($orden->only([
                'cliente_id', 'vehiculo_id', 'sede_id', 'kilometraje_ingreso', 'proximo_kilometraje', 'nivel_combustible',
                'tecnico_id', 'estado', 'estado_cobro', 'forma_cobro', 'incluye_iva',
            ]));
            $this->fecha_ingreso = $orden->fecha_ingreso->format('Y-m-d\TH:i');
            $this->observaciones_recepcion = (string) $orden->observaciones_recepcion;
            $this->diagnostico = (string) $orden->diagnostico;
            $this->checklist = self::normalizarChecklist($orden->checklist ?? []);
            $this->proximoManual = true;
            $this->items = $orden->items()
                ->whereIn('tipo', ['servicio_fijo', 'libre'])
                ->get()
                ->map(fn ($i) => [
                    'tipo' => $i->tipo, 'servicio_id' => $i->servicio_id, 'descripcion' => $i->descripcion,
                    'cantidad' => (string) $i->cantidad, 'precio_unitario' => (string) $i->precio_unitario,
                ])->all();
            $this->sincronizarPresupuesto();

            return;
        }

        $this->fecha_ingreso = now()->format('Y-m-d\TH:i');
        $this->sede_id = auth()->user()->empleado?->sede_id ?? Catalogos::sedesActivas()->min('id');
        // Sin marcar: al marcar un ítem (en el navegador) su texto se anota en Observaciones.
        $this->checklist = Catalogos::checklist()
            ->map(fn ($c) => ['nombre' => $c->nombre, 'ok' => false, 'nota' => '', 'manual' => false])->values()->all();

        // ?cita=ID → "Convertir en OT" (sin parámetro no se consulta nada)
        $citaId = request()->integer('cita');
        $vehiculoId = request()->integer('vehiculo');
        if ($citaId > 0 && ($cita = Cita::find($citaId))) {
            $this->prefillDesdeCita($cita);
        } elseif ($vehiculoId > 0 && ($vehiculo = Vehiculo::find($vehiculoId))) {
            // ?vehiculo=ID → desde la ficha del vehículo
            $this->cliente_id = $vehiculo->cliente_id;
            $this->vehiculo_id = $vehiculo->id;
        }
        $this->sincronizarPresupuesto();
    }

    /** Actualiza $presupuesto (convenio e IVA) tras cambiar de cliente. Reutiliza el computed cliente: 0 consultas extra. */
    private function sincronizarPresupuesto(): void
    {
        unset($this->cliente);
        $convenio = $this->cliente?->empresaColaboradora;
        $this->presupuesto = [
            'descuento' => Dinero::r($convenio?->porcentaje_descuento ?? 0),
            'iva' => Dinero::r($this->orden?->iva_porcentaje ?? Empresa::ivaPorcentaje()),
            'productos' => Dinero::sumar(...$this->productosExistentes->pluck('subtotal')->all()),
            'convenio' => $convenio?->nombre,
        ];
        $this->sincronizarGuia();
    }

    /** Cliente y placa para el paso 1 del progreso (reutiliza los computed: 0 consultas extra). */
    private function sincronizarGuia(): void
    {
        unset($this->vehiculo);
        $this->guia = ['cliente' => $this->cliente?->nombres, 'placa' => $this->vehiculo?->placa_formateada];
    }

    public function updatedClienteId(): void
    {
        $this->sincronizarPresupuesto();
    }

    private function prefillDesdeCita(Cita $cita): void
    {
        $this->cita_id = $cita->id;
        $this->sede_id = $cita->sede_id;
        $this->observaciones_recepcion = trim('Cita: '.$cita->motivo.'. '.($cita->observacion ?? ''));

        $vehiculo = $cita->vehiculo ?? Vehiculo::porPlaca($cita->placa);
        if ($vehiculo) {
            $this->cliente_id = $vehiculo->cliente_id;
            $this->vehiculo_id = $vehiculo->id;
        } else {
            // Placa no registrada: abrir alta rápida con lo que dejó la cita.
            $this->nuevo['placa'] = Placa::formatear($cita->placa);
            $this->nuevo['nombres'] = $cita->cliente_nombre;
            $this->nuevo['telefono'] = $cita->cliente_telefono;
            $this->modalAlta = true;
        }
    }

    /**
     * Checklist de la OT con las mismas claves siempre: {nombre, ok, nota, manual}. La nota por ítem ya no se
     * edita en el formulario, pero la de las OT antiguas se conserva tal cual (se ve en el detalle y en el PDF).
     *
     * @return list<array{nombre: string, ok: bool, nota: string, manual: bool}>
     */
    private static function normalizarChecklist(iterable $checklist): array
    {
        $limpio = [];
        foreach ($checklist as $c) {
            if (! is_array($c)) {
                continue;
            }
            $limpio[] = [
                'nombre' => trim((string) preg_replace('/\s+/u', ' ', (string) ($c['nombre'] ?? ''))),
                'ok' => (bool) ($c['ok'] ?? false),
                'nota' => trim((string) ($c['nota'] ?? '')),
                'manual' => (bool) ($c['manual'] ?? false),
            ];
        }

        return $limpio;
    }

    /** Mismo checklist salvo el orden de las claves de cada ítem (el de los ítems sí importa). */
    private static function mismoChecklist(array $a, array $b): bool
    {
        $canonico = fn (array $lista) => array_map(function ($c) {
            ksort($c);

            return $c;
        }, self::normalizarChecklist($lista));

        return $canonico($a) === $canonico($b);
    }

    private function resetNuevo(): void
    {
        $this->nuevo = [
            'tipo_documento' => 'cedula', 'numero_documento' => '', 'nombres' => '', 'telefono' => '', 'email' => '',
            'direccion' => '', 'empresa_colaboradora_id' => '',
            'placa' => '', 'marca' => '', 'modelo' => '', 'anio' => '', 'color' => '', 'tipo_combustible' => 'gasolina',
        ];
        $this->clienteExistenteId = null;
    }

    /** La OT en edición. En una petición de Livewire reutiliza la que ya resolvió la ruta (PersistentMiddleware). */
    #[Computed]
    public function orden(): ?OrdenTrabajo
    {
        if (! $this->ordenId) {
            return null;
        }
        if ($this->ordenMontada?->getKey() === $this->ordenId) {
            return $this->ordenMontada;
        }

        return app(PersistentMiddleware::class)->getResolvedRouteModel(OrdenTrabajo::class, $this->ordenId)
            ?? OrdenTrabajo::find($this->ordenId);
    }

    // ───────────── Cliente / Vehículo ─────────────

    #[Computed]
    public function resultadosCliente()
    {
        if (mb_strlen(trim($this->buscarCliente)) < 2) {
            return collect();
        }

        return Cliente::buscar($this->buscarCliente)->with('vehiculos.modelo.marca')->orderBy('nombres')->limit(8)->get();
    }

    #[Computed]
    public function cliente(): ?Cliente
    {
        return $this->cliente_id ? Cliente::with(['empresaColaboradora', 'vehiculos.modelo.marca'])->find($this->cliente_id) : null;
    }

    #[Computed]
    public function vehiculo(): ?Vehiculo
    {
        if (! $this->vehiculo_id) {
            return null;
        }

        // Reutiliza el vehículo ya cargado con el cliente (vehiculos.modelo.marca) si corresponde;
        // si el cliente cacheado en este request es otro o no lo tiene, se consulta.
        $cli = $this->cliente;
        $enCliente = $cli && $cli->id === $this->cliente_id ? $cli->vehiculos->firstWhere('id', $this->vehiculo_id) : null;

        return $enCliente ?? Vehiculo::with('modelo.marca')->find($this->vehiculo_id);
    }

    public function seleccionarCliente(int $id, ?int $vehiculoId = null): void
    {
        $cliente = Cliente::with('vehiculos')->find($id);
        if (! $cliente) {
            $this->addError('cliente_id', __('errores.cliente_inexistente'));

            return;
        }
        $this->cliente_id = $cliente->id;

        // Si se buscó por placa, seleccionar ese vehículo; si tiene uno solo, también.
        $placa = Placa::normalizar($this->buscarCliente);
        $porPlaca = $cliente->vehiculos->first(fn ($v) => str_starts_with($v->placa, $placa) && $placa !== '' && ! ctype_digit($placa));
        $this->vehiculo_id = $vehiculoId ?? $porPlaca?->id ?? ($cliente->vehiculos->count() === 1 ? $cliente->vehiculos->first()->id : null);

        $this->buscarCliente = '';
        $this->recalcularProximo();
        $this->sincronizarPresupuesto();
    }

    public function quitarCliente(): void
    {
        $this->cliente_id = null;
        $this->vehiculo_id = null;
        $this->sincronizarPresupuesto();
    }

    public function updatedVehiculoId(): void
    {
        $this->sincronizarGuia();
        $this->recalcularProximo();
    }

    public function abrirAlta(bool $soloVehiculo = false): void
    {
        $this->resetNuevo();
        $this->resetValidation();
        $this->altaSoloVehiculo = $soloVehiculo && $this->cliente_id;
        if (! $soloVehiculo && $this->buscarCliente !== '') {
            $t = trim($this->buscarCliente);
            if (ctype_digit($t)) {
                $this->nuevo['numero_documento'] = $t;
                $this->nuevo['tipo_documento'] = strlen($t) === 13 ? 'ruc' : 'cedula';
                $this->updatedNuevoNumeroDocumento();
            } elseif (Placa::pareceValida($t)) {
                $this->nuevo['placa'] = Placa::formatear($t);
            } else {
                $this->nuevo['nombres'] = $t;
            }
        }
        $this->modalAlta = true;
    }

    /** Al salir del campo documento (wire:model.blur): ¿ya existe ese cliente? Usa el índice UNIQUE. */
    public function updatedNuevoNumeroDocumento(): void
    {
        $doc = trim((string) ($this->nuevo['numero_documento'] ?? ''));
        $this->clienteExistenteId = $doc !== '' ? Cliente::where('numero_documento', $doc)->value('id') : null;
        unset($this->clienteExistente);
    }

    /** Cliente existente con su convenio (el convenio sale de la caché de catálogos: 1 sola consulta). */
    #[Computed]
    public function clienteExistente(): ?Cliente
    {
        if (! $this->clienteExistenteId || $this->altaSoloVehiculo) {
            return null;
        }
        $cliente = Cliente::find($this->clienteExistenteId, ['id', 'nombres', 'numero_documento', 'empresa_colaboradora_id']);
        Catalogos::asignarConvenios($cliente);

        return $cliente;
    }

    public function updatedNuevoMarca(): void
    {
        $this->nuevo['modelo'] = '';
    }

    #[Computed]
    public function modelosSugeridos()
    {
        return Catalogos::modelosDe($this->nuevo['marca'] ?? '');
    }

    public function guardarAlta(): void
    {
        $this->nuevo['placa'] = Placa::normalizar($this->nuevo['placa']);
        if (! $this->altaSoloVehiculo) {
            $this->updatedNuevoNumeroDocumento(); // se re-verifica al guardar (el documento pudo cambiar)
        }
        $usarExistente = ! $this->altaSoloVehiculo && $this->clienteExistenteId;

        $reglas = [
            'nuevo.placa' => ['required', new PlacaEcuador, Rule::unique('vehiculos', 'placa')],
            'nuevo.marca' => ['required', 'string', 'max:60'],
            'nuevo.modelo' => ['required', 'string', 'max:80'],
            'nuevo.anio' => ['required', 'integer', 'min:1950', 'max:'.(date('Y') + 1)],
            'nuevo.color' => ['required', 'string', 'max:40'],
            'nuevo.tipo_combustible' => ['required', Rule::in(array_keys(Vehiculo::COMBUSTIBLES))],
        ];
        if (! $this->altaSoloVehiculo && ! $usarExistente) {
            $reglas += [
                'nuevo.tipo_documento' => ['required', Rule::in(array_keys(Cliente::TIPOS_DOCUMENTO))],
                'nuevo.numero_documento' => array_filter([
                    'required', 'string', 'max:20', Rule::unique('clientes', 'numero_documento'),
                    match ($this->nuevo['tipo_documento']) {
                        'cedula' => 'digits:10', 'ruc' => 'digits:13', default => null,
                    },
                    $this->nuevo['tipo_documento'] !== 'pasaporte' ? new CedulaRucEcuador($this->nuevo['tipo_documento']) : null,
                ]),
                'nuevo.nombres' => ['required', 'string', 'max:150'],
                'nuevo.telefono' => ['required', 'regex:/^\+?\d{9,13}$/'],
                'nuevo.email' => ['nullable', 'email', 'max:120'],
                'nuevo.direccion' => ['nullable', 'string', 'max:255'],
                'nuevo.empresa_colaboradora_id' => ['nullable', Rule::exists('empresas_colaboradoras', 'id')->whereNull('deleted_at')],
            ];
        }
        $this->validate($reglas, [], [
            'nuevo.placa' => 'placa', 'nuevo.marca' => 'marca', 'nuevo.modelo' => 'modelo', 'nuevo.anio' => 'año',
            'nuevo.color' => 'color', 'nuevo.numero_documento' => 'cédula/RUC', 'nuevo.nombres' => 'nombre',
            'nuevo.telefono' => 'teléfono', 'nuevo.email' => 'correo',
        ]);

        DB::transaction(function () use ($usarExistente) {
            $clienteId = $usarExistente ? $this->clienteExistenteId : $this->cliente_id;
            if (! $this->altaSoloVehiculo && ! $usarExistente) {
                $clienteId = Cliente::create([
                    'tipo_documento' => $this->nuevo['tipo_documento'],
                    'numero_documento' => trim($this->nuevo['numero_documento']),
                    'nombres' => trim($this->nuevo['nombres']),
                    'telefono' => $this->nuevo['telefono'],
                    'email' => $this->nuevo['email'] ?: null,
                    'direccion' => $this->nuevo['direccion'] ?: null,
                    'empresa_colaboradora_id' => $this->nuevo['empresa_colaboradora_id'] ?: null,
                ])->id;
            }

            // VIN, km y fotos NO se piden en el alta rápida (se editan en la ficha del vehículo).
            $vehiculo = Vehiculo::create([
                'placa' => $this->nuevo['placa'],
                'cliente_id' => $clienteId,
                'modelo_id' => Modelo::resolver($this->nuevo['marca'], $this->nuevo['modelo'])->id,
                'anio' => (int) $this->nuevo['anio'],
                'color' => trim($this->nuevo['color']),
                'tipo_combustible' => $this->nuevo['tipo_combustible'],
            ]);

            $this->cliente_id = $clienteId;
            $this->vehiculo_id = $vehiculo->id;
        });

        $this->modalAlta = false;
        $this->buscarCliente = '';
        $this->recalcularProximo();
        $this->sincronizarPresupuesto();
    }

    // ───────────── Kilometraje ─────────────

    public function updatedKilometrajeIngreso(): void
    {
        $this->recalcularProximo();
    }

    public function updatedProximoKilometraje(): void
    {
        $this->proximoManual = $this->proximo_kilometraje !== '' && $this->proximo_kilometraje !== null;
    }

    public function recalcularProximo(bool $forzar = false): void
    {
        unset($this->vehiculo); // invalida el computed cacheado
        if ($forzar) {
            $this->proximoManual = false;
        }
        if ($this->proximoManual || ! is_numeric($this->kilometraje_ingreso)) {
            return;
        }
        $intervalo = $this->vehiculo?->intervalo_mantenimiento_km ?? config('taller.mantenimiento.intervalo_km');
        $this->proximo_kilometraje = (int) $this->kilometraje_ingreso + $intervalo;
    }

    // ───────────── Ítems ─────────────

    public function agregarServicio(int $id): void
    {
        $s = Servicio::where('activo', true)->find($id);
        if (! $s) {
            $this->addError('items', __('errores.servicio_inexistente'));

            return;
        }
        $this->resetErrorBag('items');
        $this->items[] = [
            'tipo' => 'servicio_fijo', 'servicio_id' => $s->id, 'descripcion' => $s->nombre,
            'cantidad' => '1', 'precio_unitario' => (string) $s->precio_referencial,
        ];
    }

    public function agregarLibre(): void
    {
        $this->items[] = ['tipo' => 'libre', 'servicio_id' => null, 'descripcion' => '', 'cantidad' => '1', 'precio_unitario' => '0.00'];
    }

    // TODO INVENTARIO: aquí el otro dev agrega líneas tipo=producto que descuentan stock.
    // Este formulario solo gestiona 'servicio_fijo' y 'libre'; al guardar NO toca las
    // líneas tipo=producto existentes y las incluye en los totales (ver productosExistentes()).

    public function quitarItem(int $i): void
    {
        unset($this->items[$i]);
        $this->items = array_values($this->items);
    }

    /** Líneas tipo=producto ya cargadas por el módulo Inventario (solo lectura aquí). Una consulta por request. */
    #[Computed]
    public function productosExistentes()
    {
        return $this->orden?->exists
            ? $this->orden->items()->where('tipo', 'producto')->get(['descripcion', 'cantidad', 'precio_unitario', 'subtotal'])
            : collect();
    }

    #[Computed]
    public function totales(): array
    {
        $lineas = collect($this->items)
            ->map(fn ($i) => ['cantidad' => is_numeric($i['cantidad']) ? $i['cantidad'] : 0, 'precio_unitario' => is_numeric($i['precio_unitario']) ? $i['precio_unitario'] : 0])
            ->concat($this->productosExistentes->map(fn ($p) => $p->only(['cantidad', 'precio_unitario'])));

        // IVA histórico: una OT existente usa el % guardado; una nueva, el vigente de empresa.
        return app(CalculadorDescuento::class)->calcular($lineas, $this->cliente, $this->orden?->iva_porcentaje, $this->incluye_iva);
    }

    // ───────────── Asesor y estado ─────────────

    /** El usuario no tiene empleado vinculado y la OT es nueva: debe elegir el asesor. */
    #[Computed]
    public function requiereAsesor(): bool
    {
        return ! $this->orden?->exists && ! auth()->user()->empleado;
    }

    #[Computed]
    public function asesores()
    {
        return $this->requiereAsesor
            ? Empleado::asesoresActivos()->orderBy('apellidos')->get(['id', 'nombres', 'apellidos', 'cargo'])
            : collect();
    }

    /** Estados que se pueden elegir: el actual y las transiciones permitidas (config/taller.php). */
    #[Computed]
    public function estadosElegibles(): array
    {
        return ($this->orden ?? new OrdenTrabajo)->estadosElegibles(auth()->user());
    }

    // ───────────── Guardar ─────────────

    protected function rules(): array
    {
        return [
            'cliente_id' => ['required', 'exists:clientes,id'],
            'vehiculo_id' => ['required', Rule::exists('vehiculos', 'id')->where('cliente_id', $this->cliente_id)],
            'sede_id' => ['required', 'exists:sedes,id'],
            'fecha_ingreso' => ['required', 'date'],
            'kilometraje_ingreso' => ['required', 'integer', 'min:0', 'max:2000000'],
            'proximo_kilometraje' => ['nullable', 'integer', 'gt:kilometraje_ingreso'],
            'nivel_combustible' => ['nullable', Rule::in(array_keys(OrdenTrabajo::NIVELES_COMBUSTIBLE))],
            'observaciones_recepcion' => ['nullable', 'string', 'max:2000'],
            'diagnostico' => ['nullable', 'string', 'max:4000'],
            'checklist' => ['array', 'max:'.config('taller.ordenes.checklist.items_max'),
                function (string $atributo, mixed $valor, \Closure $falla) {
                    $max = config('taller.ordenes.checklist.manuales_max');
                    if (is_array($valor) && collect($valor)->filter(fn ($c) => ! empty($c['manual']))->count() > $max) {
                        $falla(__('ordenes.recepcion.error_max', ['max' => $max]));
                    }
                }],
            'checklist.*' => ['array'],
            'checklist.*.nombre' => ['required', 'string', 'max:'.config('taller.ordenes.checklist.nombre_max'), 'not_regex:/[<>]/'],
            'checklist.*.ok' => ['boolean'],
            'checklist.*.manual' => ['sometimes', 'boolean'],
            'checklist.*.nota' => ['nullable', 'string', 'max:150'],
            'tecnico_id' => ['nullable', Rule::exists('empleados', 'id')->whereIn('cargo', config('taller.ordenes.cargos_tecnico'))],
            'asesor_id' => [$this->requiereAsesor ? 'required' : 'nullable',
                Rule::exists('empleados', 'id')->whereIn('cargo', config('taller.ordenes.cargos_asesor'))->where('activo', true)],
            'items' => ['array', 'max:'.config('taller.ordenes.items_max')],
            'items.*' => ['array'],
            'items.*.tipo' => ['required', Rule::in(['servicio_fijo', 'libre'])],
            // Servicio fijo: del catálogo activo (caché, 0 consultas) o uno que esta OT ya tenía (aunque hoy esté inactivo).
            'items.*.servicio_id' => ['nullable', 'required_if:items.*.tipo,servicio_fijo',
                function (string $atributo, mixed $valor, \Closure $falla) {
                    $tipo = data_get($this->items, str_replace(['items.', '.servicio_id'], '', $atributo).'.tipo');
                    if ($tipo === 'servicio_fijo' && ! in_array((int) $valor, $this->serviciosPermitidos(), true)) {
                        $falla(__('ordenes.presupuesto.servicio_no_disponible'));
                    }
                }],
            'items.*.descripcion' => ['required', 'string', 'max:255'],
            'items.*.cantidad' => ['required', 'numeric', 'min:0.01', 'max:9999'],
            'items.*.precio_unitario' => ['required', 'numeric', 'min:0', 'max:999999'],
            'estado' => ['required', Rule::in($this->estadosElegibles)],
            'estado_cobro' => ['required', Rule::in(['pendiente', 'pagado'])],
            'forma_cobro' => ['nullable', 'required_if:estado_cobro,pagado', Rule::in($this->formasCobro())],
            'incluye_iva' => ['boolean'],
        ];
    }

    /**
     * Formas de cobro elegibles: las vigentes (OrdenTrabajo::FORMAS_COBRO) y, al editar, la que la OT ya tenía aunque
     * hoy no se ofrezca (p. ej. 'tarjeta' en OT antiguas): no se obliga a cambiar un dato histórico para guardar.
     *
     * @return list<string>
     */
    private function formasCobro(): array
    {
        $actual = $this->orden?->getRawOriginal('forma_cobro');

        return array_values(array_unique(array_filter([...OrdenTrabajo::FORMAS_COBRO, $actual])));
    }

    /** @return list<int> ids de servicio que una línea servicio_fijo puede usar. */
    private function serviciosPermitidos(): array
    {
        return once(fn () => Catalogos::servicios()->pluck('id')
            ->merge($this->orden?->exists ? $this->orden->items()->whereNotNull('servicio_id')->pluck('servicio_id') : [])
            ->map(fn ($id) => (int) $id)->unique()->values()->all());
    }

    protected function validationAttributes(): array
    {
        return [
            'cliente_id' => 'cliente', 'vehiculo_id' => 'vehículo', 'asesor_id' => 'asesor', 'kilometraje_ingreso' => 'kilometraje de ingreso',
            'proximo_kilometraje' => 'próximo kilometraje', 'items.*.descripcion' => 'descripción del ítem',
            'checklist.*.nombre' => __('ordenes.recepcion.atributo_item'), 'observaciones_recepcion' => __('ordenes.recepcion.observaciones'),
            'items.*.cantidad' => 'cantidad', 'items.*.precio_unitario' => 'precio unitario', 'forma_cobro' => 'forma de cobro',
        ];
    }

    /**
     * @param  string|null  $totalNavegador  el total que mostraba el navegador; solo se compara con el del servidor
     *                                       (si difiere, manda el del servidor y queda una advertencia en el log).
     */
    public function guardar(?string $totalNavegador = null)
    {
        if ($this->ordenId && ! $this->orden) {
            $this->avisarInexistente('errores.orden_inexistente');

            return null;
        }

        $this->validate(null, [
            'estado.in' => 'Ese cambio de estado no está permitido desde el estado actual de la orden.',
            'checklist.*.nombre.not_regex' => __('ordenes.recepcion.error_html'),
            'checklist.*.nombre.max' => __('ordenes.recepcion.error_largo', ['max' => config('taller.ordenes.checklist.nombre_max')]),
            'checklist.max' => __('ordenes.recepcion.error_total', ['max' => config('taller.ordenes.checklist.items_max')]),
            'items.max' => __('ordenes.presupuesto.max_lineas', ['max' => config('taller.ordenes.items_max')]),
            'items.*.cantidad.min' => __('ordenes.presupuesto.cantidad_mayor_cero'),
            'items.*.precio_unitario.min' => __('ordenes.presupuesto.precio_no_negativo'),
            'items.*.descripcion.required' => __('ordenes.presupuesto.descripcion_requerida'),
            'items.*.servicio_id.required_if' => __('ordenes.presupuesto.servicio_no_disponible'),
            'forma_cobro.required_if' => __('ordenes.cobro.forma_requerida'),
            'forma_cobro.in' => __('ordenes.cobro.forma_invalida'),
        ]);

        // Asesor: el de la OT si ya existe; si no, el empleado del usuario; si no tiene, el elegido en el selector.
        $asesorId = $this->orden?->asesor_id ?? auth()->user()->empleado?->id ?? $this->asesor_id;
        $estadoAnterior = $this->orden?->getRawOriginal('estado');

        $orden = DB::transaction(function () use ($asesorId, $estadoAnterior) {
            $cliente = Cliente::with('empresaColaboradora')->find($this->cliente_id)
                ?? throw ValidationException::withMessages(['cliente_id' => __('errores.cliente_inexistente')]);

            $items = collect($this->items)->map(fn ($i) => [
                'tipo' => $i['tipo'],
                'servicio_id' => $i['tipo'] === 'servicio_fijo' ? (int) $i['servicio_id'] : null,
                'descripcion' => trim($i['descripcion']),
                'cantidad' => Dinero::r($i['cantidad']),
                'precio_unitario' => Dinero::r($i['precio_unitario']),
                'subtotal' => CalculadorDescuento::subtotalLinea($i['cantidad'], $i['precio_unitario']),
            ]);

            $totales = app(CalculadorDescuento::class)->calcular(
                $items->concat($this->productosExistentes->map(fn ($p) => $p->only(['cantidad', 'precio_unitario']))),
                $cliente,
                $this->orden?->iva_porcentaje, // null en una OT nueva → IVA vigente (el observer lo guarda en la OT)
                $this->incluye_iva            // interruptor: sin IVA → iva = 0 (la tasa se conserva en la OT)
            );

            $datos = [
                'sede_id' => $this->sede_id,
                'vehiculo_id' => $this->vehiculo_id,
                'cliente_id' => $cliente->id,
                'asesor_id' => $asesorId,
                'tecnico_id' => $this->tecnico_id ?: null,
                'fecha_ingreso' => $this->fecha_ingreso,
                'kilometraje_ingreso' => (int) $this->kilometraje_ingreso,
                'proximo_kilometraje' => $this->proximo_kilometraje ?: null,
                'nivel_combustible' => $this->nivel_combustible ?: null,
                'observaciones_recepcion' => $this->observaciones_recepcion ?: null,
                'checklist' => self::normalizarChecklist($this->checklist),
                'diagnostico' => $this->diagnostico ?: null,
                'estado' => $this->estado,
                'estado_cobro' => $this->estado_cobro,
                'forma_cobro' => $this->estado_cobro === 'pagado' ? $this->forma_cobro : null,
                'incluye_iva' => $this->incluye_iva,
            ] + collect($totales)->only(['subtotal', 'descuento', 'iva', 'total'])->all();

            if ($this->orden?->exists) {
                $orden = $this->orden;
                // El JSON de MySQL reordena las claves y Eloquent compara el array en orden estricto: sin esto, cada
                // guardado sin cambios "modificaba" el checklist y dejaba una auditoría falsa.
                if (self::mismoChecklist($orden->checklist ?? [], $datos['checklist'])) {
                    unset($datos['checklist']);
                }
                $orden->update($datos);
                if ($estadoAnterior !== $orden->estado && OrdenTrabajo::esEstadoFinal($estadoAnterior)) {
                    Auditoria::registrar('reabierto', $orden, ['estado' => $estadoAnterior], ['estado' => $orden->estado]);
                }
            } else {
                $orden = OrdenTrabajo::create($datos); // el observer genera el código OT-AAAA-NNNN
            }

            // Reemplaza solo las líneas de este formulario; las tipo=producto son del módulo Inventario.
            $orden->items()->whereIn('tipo', ['servicio_fijo', 'libre'])->delete();
            $orden->items()->createMany($items->all());

            if ($this->cita_id) {
                Cita::whereKey($this->cita_id)->update(['orden_id' => $orden->id, 'estado' => 'atendida']);
            }

            return $orden;
        });

        if ($totalNavegador !== null && (! is_numeric($totalNavegador) || Dinero::r($totalNavegador) !== Dinero::r($orden->total))) {
            Log::warning('OT: el total del navegador no coincide con el del servidor; se guardó el del servidor.', [
                'orden' => $orden->codigo, 'navegador' => mb_substr($totalNavegador, 0, 30), 'servidor' => Dinero::r($orden->total),
                'user_id' => auth()->id(),
            ]);
        }

        session()->flash('ok', "Orden {$orden->codigo} guardada correctamente.");

        return $this->redirectRoute('ordenes.edit', $orden, navigate: true);
    }

    public function render()
    {
        // Técnicos activos desde la caché; si la OT tiene asignado uno ya inactivo, se agrega.
        $tecnicos = Catalogos::tecnicos();
        if ($this->tecnico_id && ! $tecnicos->contains('id', $this->tecnico_id) && ($asignado = Empleado::find($this->tecnico_id))) {
            $tecnicos = $tecnicos->push($asignado)->sortBy('nombres', SORT_NATURAL | SORT_FLAG_CASE)->values();
        }

        return view('livewire.ordenes.formulario', [
            'orden' => $this->orden,
            'servicios' => Catalogos::servicios(),
            'tecnicos' => $tecnicos,
            'sedes' => Catalogos::sedesActivas(),
            'convenios' => Catalogos::convenios(),
            'estados' => $this->estadosElegibles,
            'marcas' => Catalogos::marcas(),
            'productos' => $this->productosExistentes,
            'historial' => $this->orden?->historialEstados()->with('empleado:id,nombres,apellidos')->get() ?? collect(),
            'formasCobro' => $this->formasCobro(),
        ])->title($this->orden ? 'OT '.$this->orden->codigo : 'Nueva orden de trabajo');
    }
}
