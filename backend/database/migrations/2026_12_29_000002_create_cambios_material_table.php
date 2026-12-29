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
        // Qué cambió en cada operación del historial: una fila por campo
        // enviado. Se guardan también los campos que no se aplicaron (otra
        // persona los cambió después) y los que ya tenían ese valor.
        Schema::create('cambios_material', function (Blueprint $table) {
            // Lo genera el servidor.
            $table->uuid('id')->primary();

            $table->foreignUuid('operacion_id')->constrained('operaciones_material')->restrictOnDelete();

            // Nombre del campo: cantidad, ubicacion, precio_unitario…
            $table->string('campo', 30);

            // En JSON, porque cada campo tiene su tipo: un número, un texto
            // o, en la fecha de compra, la fecha con su precisión.
            $table->json('valor_anterior')->nullable();
            $table->json('valor_nuevo')->nullable();

            // Falso: perdió frente a un cambio hecho más tarde.
            $table->boolean('aplicado');

            $table->timestamps();

            // Un campo solo puede estar una vez en cada operación.
            $table->unique(['operacion_id', 'campo']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cambios_material');
    }
};
