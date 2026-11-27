<?php

namespace App\Livewire\Ordenes;

use App\Enums\TipoDescuento;
use App\Livewire\Concerns\AvisaRegistroInexistente;
use App\Livewire\Concerns\ExigePermiso;
use App\Models\ChecklistItem;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\OrdenTrabajo;
use App\Models\Servicio;
use App\Services\ServiciosDestacados;
use App\Models\Vehiculo;
use App\Services\CalculadorDescuento;
use App\Support\Catalogos;
use App\Support\Dinero;
use App\Support\Placa;
use App\Support\TextoVinetas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Mechanisms\PersistentMiddleware\PersistentMiddleware;

#[Layout('components.layouts.panel')]
class Formulario extends Component
{
    use AvisaRegistroInexistente, ExigePermiso;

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

    /** Datos de una cita cuyo vehículo no está registrado: el registro rápido se abre con ellos. */
    #[Locked]
    public array $altaInicial = [];

    // Recepción (la fecha de ingreso la pone el servidor al guardar; la sede sale del usuario)
    public ?int $sede_id = null;

    public $kilometraje_ingreso = null;

    public $proximo_kilometraje = null;

    public bool $proximoManual = false;

    public string $observaciones_recepcion = '';

    public array $checklist = [];

    public ?int $tecnico_id = null;

    /**
     * Quién recibe (asesor) ya no se elige: es el empleado del usuario que crea la OT y no cambia al editar. Solo un
     * usuario sin empleado vinculado (p. ej. un superadmin) elige a nombre de quién la registra: asesor_id es NOT NULL.
     */
    public ?int $asesor_id = null;

    // Presupuesto: ítems servicio_fijo | libre. Se editan en el navegador ($wire.items, sin petición por clic);
    // el servidor los valida y recalcula los totales al guardar.
    public array $items = [];

    // Descuento de la orden: solo si el cliente pertenece a una empresa colaboradora
    public string $descuento_tipo = 'ninguno';

    public $descuento_porcentaje = '0';

    /**
     * Lo que el navegador necesita para mostrar los totales en vivo: si aplica descuento y de qué empresa, % de IVA
     * (el guardado en la OT o el vigente) y subtotal de las líneas de Inventario (solo lectura). Solo para mostrar:
     * el servidor nunca lo usa para calcular.
     */
    #[Locked]
    public array $presupuesto = ['aplica' => false, 'iva' => '0.00', 'productos' => '0.00', 'convenio' => null];

    // Cobro. El estado de la OT no se edita aquí: nace en OrdenTrabajo::estadoInicial() y cambia desde el listado.
    public string $estado_cobro = 'pendiente';

    public ?string $forma_cobro = null;

    /** Interruptor "Incluir IVA". Por defecto encendido; el servidor lo respeta al recalcular. */
    public bool $incluye_iva = true;

    // Conversión desde cita
    public ?int $cita_id = null;

    protected function permisoRequerido(): string
    {
        return $this->ordenId ? 'ordenes.editar' : 'ordenes.ver';
    }

    public function mount(?OrdenTrabajo $orden = null): void
    {
        if ($orden?->exists) {
            $this->ordenMontada = $orden;
            $this->ordenId = $orden->id;
            $this->fill($orden->only([
                'cliente_id', 'vehiculo_id', 'sede_id', 'kilometraje_ingreso', 'proximo_kilometraje',
                'tecnico_id', 'estado_cobro', 'forma_cobro', 'incluye_iva',
            ]));
            $this->normalizarCobro();
            $this->descuento_tipo = $orden->descuento_tipo->value;
            $this->descuento_porcentaje = (string) $orden->descuento_porcentaje;
            $this->observaciones_recepcion = (string) $orden->observaciones_recepcion;
            $this->checklist = self::normalizarChecklist($orden->checklist ?? []);
            $this->proximoManual = true;
            $this->items = $orden->items()
                ->whereIn('tipo', ['servicio_fijo', 'libre'])
                ->get()
                // Una línea de un servicio que ya no existe (servicio_id = null por la FK nullOnDelete) se edita como
                // ítem libre: conserva su descripción, cantidad y precio, y la OT se puede volver a guardar.
                ->map(fn ($i) => [
                    'tipo' => $i->tipo === 'servicio_fijo' && $i->servicio_id === null ? 'libre' : $i->tipo,
                    'servicio_id' => $i->servicio_id, 'descripcion' => $i->descripcion,
                    // "2.00" → "2": la cantidad entera se edita como entera (el ítem libre la exige así).
                    'cantidad' => preg_replace('/\.0+$/', '', (string) $i->cantidad), 'precio_unitario' => (string) $i->precio_unitario,
                ])->all();
            $this->sincronizarPresupuesto();

            return;
        }

        $this->sede_id = $this->sedePorDefecto();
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

    /** Sede del empleado del usuario si está activa; si no, la principal. */
    private function sedePorDefecto(): ?int
    {
        $propia = auth()->user()->empleado?->sede_id;

        return $propia && Catalogos::sedesActivas()->contains('id', $propia) ? $propia : Catalogos::sedePrincipal()?->id;
    }

    /** Sedes elegibles: las activas y, al editar, la que la OT ya tenía aunque hoy esté inactiva. */
    private function sedesElegibles()
    {
        return Catalogos::sedes()->filter(fn ($s) => $s->activa || $s->id === $this->orden?->sede_id)->values();
    }

    /**
     * ¿Se puede descontar? Solo si el cliente pertenece a una empresa colaboradora. Una OT que ya tenía descuento lo
     * conserva aunque después el cliente haya salido de la empresa.
     */
    private function aplicaDescuento(?Cliente $cliente): bool
    {
        return $cliente?->empresaColaboradora !== null
            || ($cliente && $this->orden?->exists && $this->orden->cliente_id === $cliente->id && $this->orden->getRawOriginal('descuento_tipo') !== TipoDescuento::Ninguno->value);
    }

    /** Actualiza $presupuesto (empresa e IVA) tras cambiar de cliente. Reutiliza el computed cliente: 0 consultas extra. */
    private function sincronizarPresupuesto(): void
    {
        unset($this->cliente, $this->vehiculo);
        $this->presupuesto = [
            'aplica' => $this->aplicaDescuento($this->cliente),
            'iva' => Dinero::r($this->orden?->iva_porcentaje ?? Empresa::ivaPorcentaje()),
            'productos' => Dinero::sumar(...$this->productosExistentes->pluck('subtotal')->all()),
            'convenio' => $this->cliente?->empresaColaboradora?->nombre,
        ];
        if (! $this->presupuesto['aplica']) {
            $this->descuento_tipo = TipoDescuento::Ninguno->value;
            $this->descuento_porcentaje = '0';
        }
    }

    public function updatedClienteId(): void
    {
        $this->sincronizarPresupuesto();
    }

    private function prefillDesdeCita(Cita $cita): void
    {
        $this->cita_id = $cita->id;
        $this->sede_id = Catalogos::sedesActivas()->contains('id', $cita->sede_id) ? $cita->sede_id : $this->sede_id;
        $this->observaciones_recepcion = TextoVinetas::normalizar('Cita: '.$cita->motivo."\n".($cita->observacion ?? ''));

        $vehiculo = $cita->vehiculo ?? Vehiculo::porPlaca($cita->placa);
        if ($vehiculo) {
            $this->cliente_id = $vehiculo->cliente_id;
            $this->vehiculo_id = $vehiculo->id;
        } else {
            // Placa no registrada: el registro rápido se abre con lo que dejó la cita.
            $this->altaInicial = ['placa' => $cita->placa, 'nombres' => $cita->cliente_nombre, 'telefono' => $cita->cliente_telefono];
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

        return Cliente::buscar($this->buscarCliente)->with('vehiculos.marca')->orderBy('nombres')->limit(8)->get();
    }

    #[Computed]
    public function cliente(): ?Cliente
    {
        return $this->cliente_id ? Cliente::with(['empresaColaboradora', 'vehiculos.marca'])->find($this->cliente_id) : null;
    }

    #[Computed]
    public function vehiculo(): ?Vehiculo
    {
        if (! $this->vehiculo_id) {
            return null;
        }

        // Reutiliza el vehículo ya cargado con el cliente (vehiculos.marca) si corresponde;
        // si el cliente cacheado en este request es otro o no lo tiene, se consulta.
        $cli = $this->cliente;
        $enCliente = $cli && $cli->id === $this->cliente_id ? $cli->vehiculos->firstWhere('id', $this->vehiculo_id) : null;

        return $enCliente ?? Vehiculo::with('marca')->find($this->vehiculo_id);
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

    /** Registro rápido (componente hijo): queda seleccionado lo que se acaba de registrar. */
    #[On('cliente-registrado')]
    public function clienteRegistrado(int $clienteId, int $vehiculoId): void
    {
        $this->seleccionarCliente($clienteId, $vehiculoId);
    }

    public function quitarCliente(): void
    {
        $this->cliente_id = null;
        $this->vehiculo_id = null;
        $this->sincronizarPresupuesto();
    }

    public function updatedVehiculoId(): void
    {
        $this->recalcularProximo();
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
        $intervalo = $this->vehiculo?->intervaloKm() ?? config('taller.intervalo_mantenimiento_km');
        $this->proximo_kilometraje = (int) $this->kilometraje_ingreso + $intervalo;
    }

    // ───────────── Checklist ─────────────

    /**
     * Guarda en el catálogo un ítem escrito en la OT (aparece en las próximas órdenes). Devuelve el nombre oficial
     * (si ya existía con otra escritura, ese). No re-renderiza la OT: la lista la mantiene el navegador.
     *
     * @return array{nombre: string|null, error: string|null}
     */
    #[Renderless]
    public function crearItemChecklist(string $nombre): array
    {
        $max = (int) config('taller.ordenes.checklist.nombre_max');
        $limpio = ChecklistItem::nombreLimpio($nombre);
        $error = match (true) {
            $limpio === '' => __('ordenes.recepcion.error_vacio'),
            (bool) preg_match('/[<>]/', $limpio) => __('ordenes.recepcion.error_html'),
            mb_strlen($limpio) > $max => __('ordenes.recepcion.error_largo', ['max' => $max]),
            default => null,
        };

        return $error ? ['nombre' => null, 'error' => $error] : ['nombre' => ChecklistItem::resolver($limpio)->nombre, 'error' => null];
    }

    /**
     * Borrado rápido de un ítem del catálogo de checklist desde la OT (×). El navegador lo quita al instante y llama
     * aquí al vencer el "Deshacer" (borrado diferido): si deshacen, el servidor no se entera. Un ítem marcado en alguna
     * orden no se borra: se desactiva (sale del catálogo igual). Exige permiso de catálogos.
     */
    #[Renderless]
    public function eliminarItemChecklist(string $nombre): bool
    {
        $this->authorize('catalogos.eliminar');
        $item = ChecklistItem::porNombre($nombre);
        if ($item) {
            $item->usadoEnOrdenes() ? $item->update(['activo' => false]) : $item->delete();
        }

        return true;
    }

    /**
     * Borrado rápido de un servicio del catálogo desde la OT (× del botón). Mismo patrón diferido. Las líneas de OT ya
     * guardadas conservan descripción y precio (FK nullOnDelete); en la OT abierta el navegador ya convirtió esa línea
     * en ítem libre.
     */
    #[Renderless]
    public function eliminarServicioCatalogo(int $id): bool
    {
        $this->authorize('catalogos.eliminar');
        Servicio::find($id)?->delete();

        return true;
    }

    // ───────────── Ítems ─────────────

    public function agregarServicio(int $id): void
    {
        $s = Servicio::find($id);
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
        $this->items[] = ['tipo' => 'libre', 'servicio_id' => null, 'descripcion' => '', 'cantidad' => '1', 'precio_unitario' => ''];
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
        return app(CalculadorDescuento::class)->calcular(
            $lineas, TipoDescuento::tryFrom($this->descuento_tipo) ?? TipoDescuento::Ninguno, $this->descuento_porcentaje,
            $this->orden?->iva_porcentaje, $this->incluye_iva,
        );
    }

    // ───────────── Asesor y cobro ─────────────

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

    /** Pendiente (o cualquier estado que no sea pagado) no lleva forma de cobro: se limpia a null. */
    private function normalizarCobro(): void
    {
        if ($this->estado_cobro !== OrdenTrabajo::COBRO_PAGADO) {
            $this->forma_cobro = null;
        }
    }

    // ───────────── Guardar ─────────────

    protected function rules(): array
    {
        return [
            'cliente_id' => ['required', 'exists:clientes,id'],
            'vehiculo_id' => ['required', Rule::exists('vehiculos', 'id')->where('cliente_id', $this->cliente_id)],
            'sede_id' => ['required', Rule::in($this->sedesElegibles()->pluck('id'))],
            'kilometraje_ingreso' => ['required', 'integer', 'min:0', 'max:2000000'],
            'proximo_kilometraje' => ['nullable', 'integer', 'gt:kilometraje_ingreso'],
            'observaciones_recepcion' => ['nullable', 'string', 'max:2000'],
            'checklist' => ['array', 'max:'.config('taller.ordenes.checklist.items_max')],
            'checklist.*' => ['array'],
            'checklist.*.nombre' => ['required', 'string', 'max:'.config('taller.ordenes.checklist.nombre_max'), 'not_regex:/[<>]/'],
            'checklist.*.ok' => ['boolean'],
            'checklist.*.manual' => ['sometimes', 'boolean'], // solo en OT antiguas (ítems propios de la orden)
            'checklist.*.nota' => ['nullable', 'string', 'max:150'],
            'tecnico_id' => ['nullable', Rule::exists('empleados', 'id')->whereIn('cargo', config('taller.ordenes.cargos_tecnico'))],
            'asesor_id' => [$this->requiereAsesor ? 'required' : 'nullable',
                Rule::exists('empleados', 'id')->whereIn('cargo', config('taller.ordenes.cargos_asesor'))->where('activo', true)],
            'items' => ['array', 'max:'.config('taller.ordenes.items_max')],
            'items.*' => ['array'],
            'items.*.tipo' => ['required', Rule::in(['servicio_fijo', 'libre'])],
            // Servicio fijo: del catálogo (caché, 0 consultas) o uno que esta OT ya tenía.
            'items.*.servicio_id' => ['nullable', 'required_if:items.*.tipo,servicio_fijo',
                function (string $atributo, mixed $valor, \Closure $falla) {
                    $tipo = data_get($this->items, str_replace(['items.', '.servicio_id'], '', $atributo).'.tipo');
                    if ($tipo === 'servicio_fijo' && ! in_array((int) $valor, $this->serviciosPermitidos(), true)) {
                        $falla(__('ordenes.presupuesto.servicio_no_disponible'));
                    }
                }],
        ] + $this->reglasLineas() + [
            'descuento_tipo' => ['required', Rule::enum(TipoDescuento::class)],
            'descuento_porcentaje' => [Rule::excludeIf($this->descuento_tipo !== TipoDescuento::Porcentaje->value), 'required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'estado_cobro' => ['required', Rule::in(OrdenTrabajo::ESTADOS_COBRO)],
            // guardar() ya la limpió si no está pagada; prohibited es la defensa por si se valida sin pasar por ahí.
            'forma_cobro' => ['nullable', 'required_if:estado_cobro,'.OrdenTrabajo::COBRO_PAGADO,
                Rule::prohibitedIf($this->estado_cobro !== OrdenTrabajo::COBRO_PAGADO), Rule::in($this->formasCobro())],
            'incluye_iva' => ['boolean'],
        ];
    }

    /**
     * Reglas de cada línea según su tipo. El ítem libre es más estricto (descripción de 3+ caracteres, cantidad entera
     * >= 1 y precio > 0 con hasta 2 decimales); servicio_fijo conserva las de antes: el catálogo hoy está en $0.00.
     *
     * @return array<string, list<string>>
     */
    private function reglasLineas(): array
    {
        $reglas = [];
        foreach (array_keys($this->items) as $i) {
            $libre = data_get($this->items, "{$i}.tipo") === 'libre';
            $reglas["items.{$i}.descripcion"] = $libre ? ['required', 'string', 'min:3', 'max:255'] : ['required', 'string', 'max:255'];
            $reglas["items.{$i}.cantidad"] = $libre ? ['required', 'integer', 'min:1', 'max:9999'] : ['required', 'numeric', 'min:0.01', 'max:9999'];
            $reglas["items.{$i}.precio_unitario"] = $libre ? ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:999999'] : ['required', 'numeric', 'min:0', 'max:999999'];
        }

        return $reglas;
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
            'descuento_porcentaje' => __('ordenes.descuento.atributo'), 'sede_id' => 'sede',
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
        $this->authorize($this->ordenId ? 'ordenes.editar' : 'ordenes.crear');

        // El ítem libre se recorta antes de validar (el mínimo de 3 caracteres es sin espacios a los extremos).
        $this->items = array_map(fn ($i) => is_array($i) && ($i['tipo'] ?? null) === 'libre'
            ? ['descripcion' => trim((string) ($i['descripcion'] ?? ''))] + $i : $i, $this->items);
        $this->normalizarCobro();

        $this->validate(null, [
            'checklist.*.nombre.not_regex' => __('ordenes.recepcion.error_html'),
            'checklist.*.nombre.max' => __('ordenes.recepcion.error_largo', ['max' => config('taller.ordenes.checklist.nombre_max')]),
            'checklist.max' => __('ordenes.recepcion.error_total', ['max' => config('taller.ordenes.checklist.items_max')]),
            'items.max' => __('ordenes.presupuesto.max_lineas', ['max' => config('taller.ordenes.items_max')]),
            'items.*.cantidad.min' => __('ordenes.presupuesto.cantidad_mayor_cero'),
            'items.*.precio_unitario.min' => __('ordenes.presupuesto.precio_no_negativo'),
            'items.*.descripcion.required' => __('ordenes.presupuesto.descripcion_requerida'),
            'items.*.descripcion.min' => __('ordenes.presupuesto.descripcion_corta'),
            'items.*.cantidad.integer' => __('ordenes.presupuesto.cantidad_entera'),
            'items.*.precio_unitario.required' => __('ordenes.presupuesto.precio_mayor_cero'),
            'items.*.precio_unitario.gt' => __('ordenes.presupuesto.precio_mayor_cero'),
            'items.*.precio_unitario.decimal' => __('ordenes.presupuesto.precio_decimales'),
            'items.*.servicio_id.required_if' => __('ordenes.presupuesto.servicio_no_disponible'),
            'forma_cobro.required_if' => __('ordenes.cobro.forma_requerida'),
            'forma_cobro.in' => __('ordenes.cobro.forma_invalida'),
            'forma_cobro.prohibited' => __('ordenes.cobro.forma_prohibida'),
        ]);

        // Observaciones como lista "- …": el navegador pone las viñetas, pero aquí se normaliza siempre.
        $this->observaciones_recepcion = TextoVinetas::normalizar($this->observaciones_recepcion);

        // Asesor: el de la OT si ya existe; si no, el empleado del usuario; si no tiene, el elegido en el selector.
        $asesorId = $this->orden?->asesor_id ?? auth()->user()->empleado?->id ?? $this->asesor_id;

        $orden = DB::transaction(function () use ($asesorId) {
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

            // Sin empresa colaboradora no hay descuento, diga lo que diga el navegador.
            $tipo = $this->aplicaDescuento($cliente) ? TipoDescuento::from($this->descuento_tipo) : TipoDescuento::Ninguno;
            $porcentaje = CalculadorDescuento::porcentajeAplicado($tipo, $this->descuento_porcentaje);

            $totales = app(CalculadorDescuento::class)->calcular(
                $items->concat($this->productosExistentes->map(fn ($p) => $p->only(['cantidad', 'precio_unitario']))),
                $tipo,
                $porcentaje,
                $this->orden?->iva_porcentaje, // null en una OT nueva → IVA vigente (el observer lo guarda en la OT)
                $this->incluye_iva            // interruptor: sin IVA → iva = 0 (la tasa se conserva en la OT)
            );

            $datos = [
                'sede_id' => $this->sede_id,
                'vehiculo_id' => $this->vehiculo_id,
                'cliente_id' => $cliente->id,
                'asesor_id' => $asesorId,
                'tecnico_id' => $this->tecnico_id ?: null,
                'kilometraje_ingreso' => (int) $this->kilometraje_ingreso,
                'proximo_kilometraje' => $this->proximo_kilometraje ?: null,
                'observaciones_recepcion' => $this->observaciones_recepcion ?: null,
                'checklist' => self::normalizarChecklist($this->checklist),
                'descuento_tipo' => $tipo,
                'descuento_porcentaje' => $porcentaje,
                'estado_cobro' => $this->estado_cobro,
                'forma_cobro' => $this->estado_cobro === OrdenTrabajo::COBRO_PAGADO ? $this->forma_cobro : null,
                'incluye_iva' => $this->incluye_iva,
            ] + collect($totales)->only(['subtotal', 'descuento', 'iva', 'total'])->all();

            if ($this->orden?->exists) {
                $orden = $this->orden;
                // El JSON de MySQL reordena las claves y Eloquent compara el array en orden estricto: sin esto, cada
                // guardado sin cambios "modificaba" el checklist y dejaba una auditoría falsa.
                if (self::mismoChecklist($orden->checklist ?? [], $datos['checklist'])) {
                    unset($datos['checklist']);
                }
                $orden->update($datos); // el estado no se toca: cambia desde el listado (con su auditoría)
            } else {
                // Nace en el estado inicial; el observer genera el código OT-AAAA-NNNN y la traza en ot_estados.
                $orden = OrdenTrabajo::create($datos + ['fecha_ingreso' => now(), 'estado' => OrdenTrabajo::estadoInicial()]);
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
            'servicios' => app(ServiciosDestacados::class)->ordenar(Catalogos::servicios()),
            'tecnicos' => $tecnicos,
            'sedes' => $this->sedesElegibles(),
            'productos' => $this->productosExistentes,
            'historial' => $this->orden?->historialEstados()->with('empleado:id,nombres,apellidos')->get() ?? collect(),
            'formasCobro' => $this->formasCobro(),
            // El × de borrado rápido (checklist y servicios) solo se dibuja con permiso; el servidor lo vuelve a exigir.
            'puedeBorrarCatalogo' => auth()->user()->can('catalogos.eliminar'),
        ])->title($this->orden ? 'OT '.$this->orden->codigo : 'Nueva orden de trabajo');
    }
}
