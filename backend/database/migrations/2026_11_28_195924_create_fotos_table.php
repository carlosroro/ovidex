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
        // Fotos de cualquier ficha (ahora animales; más adelante material y
        // partos). Los archivos están en el disco "fotos"; aquí solo se guarda
        // dónde están y sus datos.
        Schema::create('fotos', function (Blueprint $table) {
            // UUID generado en el cliente (preparado para la fase sin conexión).
            $table->uuid('id')->primary();

            // Dueño de la foto (relación polimórfica): tipo de ficha
            // ("animal") y su UUID. Se crean a mano en lugar de con
            // uuidMorphs('ficha') porque este añadiría su propio índice
            // (ficha_type, ficha_id), que sobra con el de abajo.
            $table->string('ficha_type', 20);
            $table->uuid('ficha_id');

            // cara | costado | galeria (enumeración TipoFoto).
            $table->string('tipo', 10);

            // Ruta del archivo RELATIVA a la carpeta de la ficha, por ejemplo
            // "2026-11-28_cara.jpg" o "galeria/2026-11-28_ab12cd34.jpg".
            // Así, al renombrar la carpeta no hay que tocar esta columna.
            $table->string('archivo');

            // Cuándo se hizo la foto (no cuándo se subió).
            $table->dateTime('tomada_el');

            // Dimensiones en píxeles y tamaño en bytes de la foto.
            $table->unsignedSmallInteger('ancho');
            $table->unsignedSmallInteger('alto');
            $table->unsignedInteger('tamano');

            // Auditoría: autor de la foto y último que la modificó (por
            // ejemplo, al pasarla a la galería).
            $table->foreignUuid('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('modificado_por')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // Para encontrar rápido las fotos de una ficha y, dentro de ellas,
            // su cara o su costado actual. Un índice compuesto sirve también
            // para buscar solo por sus primeras columnas (ficha_type, ficha_id).
            $table->index(['ficha_type', 'ficha_id', 'tipo']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fotos');
    }
};
