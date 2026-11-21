<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de errores consultable desde Sistema > Registro de errores (ver docs/ARQUITECTURA.md §8.9).
 *
 * Un mismo error (misma huella) es UNA fila: cada repetición suma `ocurrencias` y mueve `ultima_vez`.
 * La escritura es un solo upsert sobre `huella_abierta`:
 *  - `huella_abierta` = huella mientras el error no está resuelto; NULL cuando se resuelve.
 *  - UNIQUE(huella_abierta): solo puede haber una fila abierta por huella. Los NULL no chocan entre sí
 *    (igual en MySQL y en SQLite), así que los resueltos se conservan como historial y, si el error
 *    vuelve, nace una fila abierta nueva.
 *  Se eligió esta columna y no UNIQUE(huella, resuelto_at) porque, al ser NULL resuelto_at en todos los
 *  abiertos, ese índice no impediría dos filas abiertas con la misma huella en ninguno de los dos motores.
 *
 * Nunca guarda contraseñas, _token, cookies, cabeceras Authorization, APP_KEY ni valores del .env:
 * App\Support\RegistroErrores los redacta antes de escribir y no guarda el payload ni el snapshot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registros_error', function (Blueprint $table) {
            $table->id();
            $table->string('nivel', 10);                       // error | warning | critical
            $table->string('tipo', 20);                        // excepcion | http_404 | http_403 | http_419 | http_500 | livewire
            $table->unsignedSmallInteger('codigo_http')->nullable();
            $table->string('mensaje', 1000);
            $table->string('clase_excepcion', 255)->nullable();
            $table->string('archivo', 500)->nullable();        // relativo a la raíz del proyecto
            $table->unsignedInteger('linea')->nullable();
            $table->text('traza')->nullable();                 // sin argumentos; truncada (config taller.errores.traza_max_bytes)
            $table->string('metodo', 10)->nullable();
            $table->string('url', 1000)->nullable();
            $table->string('ruta_nombre', 150)->nullable();
            $table->string('componente_livewire', 150)->nullable();
            $table->string('accion_livewire', 150)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sede_id')->nullable()->constrained('sedes')->nullOnDelete();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->char('huella', 64);                        // sha256 de clase + archivo + línea + ruta o componente/acción
            $table->char('huella_abierta', 64)->nullable();    // = huella mientras no está resuelto
            $table->unsignedInteger('ocurrencias')->default(1);
            $table->timestamp('primera_vez')->nullable();
            $table->timestamp('ultima_vez')->nullable();
            $table->timestamp('resuelto_at')->nullable();
            $table->foreignId('resuelto_por')->nullable()->constrained('users')->nullOnDelete();

            $table->unique('huella_abierta');
            $table->index('huella');                           // búsqueda por código ERR-XXXXXX (prefijo de la huella)
            $table->index(['tipo', 'ultima_vez']);
            $table->index(['user_id', 'ultima_vez']);
            $table->index('ultima_vez');
        });
    }

    public function down(): void
    {
        // Solo borra esta tabla (no toca users ni sedes, a las que apunta con FK nullOnDelete).
        Schema::dropIfExists('registros_error');
    }
};
