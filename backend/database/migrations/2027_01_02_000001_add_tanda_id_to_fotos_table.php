<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Fotos que se subieron juntas: la actividad las cuenta como una sola
        // operación. Nula en las fotos anteriores a este cambio. El índice es
        // para contar cuántas quedan de una tanda.
        Schema::table('fotos', function (Blueprint $table) {
            $table->uuid('tanda_id')->nullable()->after('tamano')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fotos', function (Blueprint $table) {
            $table->dropIndex(['tanda_id']);
            $table->dropColumn('tanda_id');
        });
    }
};
