<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Precisión de la fecha de compra (exacta, mes o anio), igual que la del
     * nacimiento: muchas compras antiguas solo se saben por mes o por año.
     *
     * Va siempre junto a fecha_compra: las dos con valor o las dos nulas.
     */
    public function up(): void
    {
        Schema::table('animales', function (Blueprint $table) {
            $table->string('precision_compra', 12)->nullable()->after('fecha_compra');
        });

        // Hasta ahora la fecha de compra era siempre exacta.
        DB::table('animales')
            ->whereNotNull('fecha_compra')
            ->update(['precision_compra' => 'exacta']);
    }

    /**
     * Al quitar la columna, las compras aproximadas quedan como si fueran
     * exactas (con el día 1 o el 1 de enero).
     */
    public function down(): void
    {
        Schema::table('animales', function (Blueprint $table) {
            $table->dropColumn('precision_compra');
        });
    }
};
