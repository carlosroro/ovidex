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
        Schema::table('animales', function (Blueprint $table) {
            // Lote del animal, o ninguno. Al ser una sola columna, un animal
            // no puede estar en dos lotes a la vez.
            // - after('padre_id'): solo para que en Adminer salga junto a los
            //   demás datos (SQLite lo ignora).
            // - restrictOnDelete: la base de datos no deja borrar un lote que
            //   tenga animales (los lotes se archivan, no se borran).
            // - constrained() ya crea el índice de la columna.
            $table->foreignUuid('lote_id')
                ->nullable()
                ->after('padre_id')
                ->constrained('lotes')
                ->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('animales', function (Blueprint $table) {
            // Borra la clave foránea, su índice y la columna.
            $table->dropConstrainedForeignId('lote_id');
        });
    }
};
