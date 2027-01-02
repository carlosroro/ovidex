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
        // Solo en "foto_borrada": la tanda que tenía la foto, cuya fila ya no
        // existe. Es una columna y no va en "datos" para poder contar, con el
        // índice, cuántas se han borrado de una tanda.
        Schema::table('actividades', function (Blueprint $table) {
            $table->uuid('tanda_id')->nullable()->after('operacion_id')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('actividades', function (Blueprint $table) {
            $table->dropIndex(['tanda_id']);
            $table->dropColumn('tanda_id');
        });
    }
};
