<?php

namespace App\Services;

use App\Exceptions\FranjaCitaLlena;
use App\Models\Cita;
use App\Models\Sede;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Agenda de citas del panel (recepción) y del portal: días permitidos, franjas, cupos y reserva sin sobreventa.
 * Reglas en config/taller.php → citas (días ISO-8601, horario, duración de franja, capacidad y anticipación).
 */
class AgendaCitas
{
    /** @return list<int> días ISO-8601 con agenda (6 = sábado, 7 = domingo). */
    public static function diasPermitidos(): array
    {
        return array_values(array_unique(array_map('intval', (array) config('taller.citas.dias_permitidos'))));
    }

    public static function capacidad(): int
    {
        return max(1, (int) config('taller.citas.capacidad_por_franja'));
    }

    /** @return list<string> */
    public static function estadosQueOcupan(): array
    {
        return (array) config('taller.citas.estados_que_ocupan');
    }

    public static function hoy(): CarbonImmutable
    {
        return CarbonImmutable::now()->startOfDay();
    }

    public static function fechaMaxima(): CarbonImmutable
    {
        return self::hoy()->addDays((int) config('taller.citas.dias_anticipacion_max'));
    }

    /** "sábados y domingos" (para mensajes). */
    public static function diasEnTexto(): string
    {
        $nombres = array_map(fn (int $d) => __('citas.dias_plural')[$d] ?? (string) $d, self::diasPermitidos());
        $ultimo = array_pop($nombres);

        return $nombres ? implode(', ', $nombres).' y '.$ultimo : (string) $ultimo;
    }

    /** "Sábado 28 de noviembre de 2026". */
    public static function fechaLarga(string $fecha): string
    {
        $f = CarbonImmutable::parse($fecha);

        return __('citas.fecha_larga', [
            'dia' => __('citas.dias_largos')[$f->dayOfWeekIso], 'numero' => $f->day,
            'mes' => __('citas.meses')[$f->month], 'anio' => $f->year,
        ]);
    }

    /**
     * Ocupación del mes visible: [Y-m-d => [HH:MM => citas que ocupan cupo]]. Una sola consulta agregada (índice
     * citas_agenda_idx). Fuera del rango agendable devuelve [].
     *
     * @return array<string, array<string, int>>
     */
    public static function ocupacionMes(?int $sedeId, string $mes): array
    {
        if (! $sedeId || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
            return [];
        }
        $inicio = CarbonImmutable::createFromFormat('!Y-m', $mes)->startOfMonth();
        if ($inicio->greaterThan(self::fechaMaxima()) || $inicio->endOfMonth()->lessThan(self::hoy())) {
            return [];
        }

        $filas = Cita::query()->toBase()
            ->where('sede_id', $sedeId)
            ->whereIn('estado', self::estadosQueOcupan())
            ->where('fecha_deseada', '>=', $inicio->toDateString())
            ->where('fecha_deseada', '<', $inicio->addMonth()->toDateString())
            ->selectRaw('fecha_deseada, hora_inicio, COUNT(*) AS n')
            ->groupBy('fecha_deseada', 'hora_inicio')
            ->get();

        $ocupacion = [];
        foreach ($filas as $f) {
            // SQLite guarda "Y-m-d 00:00:00" y "HH:MM"; MySQL, "Y-m-d" y "HH:MM:SS": se normaliza aquí.
            $dia = substr((string) $f->fecha_deseada, 0, 10);
            $hora = substr((string) $f->hora_inicio, 0, 5);
            $ocupacion[$dia][$hora] = ($ocupacion[$dia][$hora] ?? 0) + (int) $f->n;
        }

        return $ocupacion;
    }

    /**
     * Valida la fecha y la franja (sin mirar el cupo). Devuelve el error por campo: ['fecha' => …] o ['franja' => …].
     *
     * @return array<string, string>
     */
    public static function errores(?string $fecha, ?string $franja): array
    {
        if (! $fecha) {
            return ['fecha' => __('citas.elija_fecha')];
        }
        $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? CarbonImmutable::createFromFormat('!Y-m-d', $fecha) : false;
        if (! $dia || $dia->toDateString() !== $fecha) {
            return ['fecha' => __('citas.error.fecha_invalida')];
        }
        if ($dia->lessThan(self::hoy())) {
            return ['fecha' => __('citas.error.fecha_pasada')];
        }
        if ($dia->greaterThan(self::fechaMaxima())) {
            return ['fecha' => __('citas.error.fuera_anticipacion', ['dias' => (int) config('taller.citas.dias_anticipacion_max')])];
        }
        if (! in_array($dia->dayOfWeekIso, self::diasPermitidos(), true)) {
            return ['fecha' => __('citas.error.dia_no_permitido', ['dias' => self::diasEnTexto()])];
        }

        if (! $franja) {
            return ['franja' => __('citas.elija_franja')];
        }
        if (! in_array($franja, Cita::franjas(), true)) {
            return ['franja' => __('citas.error.franja_invalida')];
        }
        if ($dia->isSameDay(self::hoy()) && $dia->setTimeFromTimeString($franja)->lessThanOrEqualTo(CarbonImmutable::now())) {
            return ['franja' => __('citas.error.franja_pasada')];
        }

        return [];
    }

    /**
     * Crea la cita solo si la franja tiene cupo, sin sobreventa entre peticiones simultáneas: en una transacción se
     * bloquea primero la fila de la sede (serializa las reservas de esa sede aunque la franja aún no tenga citas) y
     * luego las citas de esa fecha y franja, se cuentan y solo se inserta si quedan cupos.
     *
     * @param  array<string, mixed>  $datos  atributos de Cita (sede_id, fecha_deseada, hora_inicio, …)
     *
     * @throws FranjaCitaLlena
     */
    public static function reservar(array $datos): Cita
    {
        return DB::transaction(function () use ($datos) {
            Sede::query()->whereKey($datos['sede_id'])->lockForUpdate()->value('id');

            $ocupadas = Cita::query()
                ->where('sede_id', $datos['sede_id'])
                ->delDia($datos['fecha_deseada'])
                ->where('hora_inicio', $datos['hora_inicio'])
                ->whereIn('estado', self::estadosQueOcupan())
                ->lockForUpdate()
                ->count();

            if ($ocupadas >= self::capacidad()) {
                throw new FranjaCitaLlena(__('citas.error.franja_llena'));
            }

            return Cita::create($datos);
        });
    }

    /** Datos fijos que necesita el calendario del navegador (sin consultas). */
    public static function configuracionCalendario(): array
    {
        $franjas = Cita::franjas();

        return [
            'dias' => self::diasPermitidos(),
            'capacidad' => self::capacidad(),
            'hoy' => self::hoy()->toDateString(),
            'ahora' => CarbonImmutable::now()->format('H:i'),
            'max' => self::fechaMaxima()->toDateString(),
            'franjas' => array_map(fn (string $f) => ['hora' => $f, 'etiqueta' => str_replace('–', ' – ', Cita::etiquetaFranja($f))], $franjas),
            'textos' => [
                'dias_cortos' => array_values(__('citas.dias_cortos')),
                'dias_largos' => array_values(__('citas.dias_largos')),
                'meses' => array_values(__('citas.meses')),
                'fecha_larga' => __('citas.fecha_larga'),
                'cupos' => __('citas.cupos'), 'cupo' => __('citas.cupo'), 'lleno' => __('citas.lleno'), 'pasada' => __('citas.pasada'),
                'sin_fecha' => __('citas.sin_fecha'),
            ],
        ];
    }
}
