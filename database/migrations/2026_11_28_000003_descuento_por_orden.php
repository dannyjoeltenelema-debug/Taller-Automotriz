<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El descuento se decide por orden (App\Enums\TipoDescuento), ya no por la empresa colaboradora.
 * Las OT que tenían descuento conservan su monto: pasan a tipo "porcentaje" con el % que resulta de sus valores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ordenes_trabajo', function (Blueprint $table) {
            $table->string('descuento_tipo', 20)->default('ninguno')->after('subtotal');
            $table->decimal('descuento_porcentaje', 5, 2)->default(0)->after('descuento_tipo');
        });

        DB::table('ordenes_trabajo')->where('descuento', '>', 0)->where('subtotal', '>', 0)->orderBy('id')
            ->get(['id', 'subtotal', 'descuento'])
            ->each(fn ($o) => DB::table('ordenes_trabajo')->where('id', $o->id)->update([
                'descuento_tipo' => 'porcentaje',
                'descuento_porcentaje' => min(100, round($o->descuento * 100 / $o->subtotal, 2)),
            ]));
    }

    public function down(): void
    {
        Schema::table('ordenes_trabajo', function (Blueprint $table) {
            $table->dropColumn(['descuento_tipo', 'descuento_porcentaje']);
        });
    }
};
