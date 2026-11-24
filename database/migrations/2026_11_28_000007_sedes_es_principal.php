<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sede principal: la que se usa en la OT si el usuario no tiene empleado con sede. En BD existentes, la activa más antigua. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sedes', function (Blueprint $table) {
            $table->boolean('es_principal')->default(false)->after('activa');
        });

        $id = DB::table('sedes')->where('activa', true)->min('id') ?? DB::table('sedes')->min('id');
        if ($id) {
            DB::table('sedes')->where('id', $id)->update(['es_principal' => true]);
        }
    }

    public function down(): void
    {
        Schema::table('sedes', function (Blueprint $table) {
            $table->dropColumn('es_principal');
        });
    }
};
