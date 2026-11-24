<?php

namespace App\Services;

use App\Models\EmpresaColaboradora;
use Illuminate\Validation\ValidationException;

/**
 * Eliminar / restaurar empresas colaboradoras (soft delete).
 *
 * Una empresa con clientes asociados no se elimina: primero se cambian sus clientes.
 * Las OT ya emitidas guardan sus montos: no se recalculan.
 */
class GestorConvenios
{
    /** @throws ValidationException si tiene clientes asociados (clave "convenio") */
    public function eliminar(EmpresaColaboradora $convenio): void
    {
        $clientes = $convenio->clientes()->count();
        if ($clientes > 0) {
            throw ValidationException::withMessages([
                'convenio' => trans_choice('convenios.con_clientes', $clientes, ['nombre' => $convenio->nombre, 'count' => $clientes]),
            ]);
        }
        $convenio->delete();
    }

    public function restaurar(EmpresaColaboradora $convenio): void
    {
        $convenio->restore();
    }
}
