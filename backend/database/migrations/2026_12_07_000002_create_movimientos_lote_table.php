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
        // Historial de cambios de lote: una fila por animal cada vez que
        // cambia de lote (también al darlo de alta en uno o al sacarlo).
        Schema::create('movimientos_lote', function (Blueprint $table) {
            // Lo genera el servidor: los movimientos son consecuencia de una
            // operación, no se crean sueltos desde el cliente.
            $table->uuid('id')->primary();

            // Agrupa los movimientos de una misma operación (por ejemplo, 12
            // animales movidos a la vez). En los movimientos en bloque lo
            // envía el cliente; en los del formulario lo genera el servidor.
            $table->uuid('operacion_id')->index();

            // restrictOnDelete: ni animales ni lotes se borran, y si alguien
            // lo intentara a mano, la base de datos no dejaría huérfano el
            // historial. Sin index() extra en animal_id: el índice compuesto
            // de abajo empieza por él y sirve también para buscar solo por él.
            $table->foreignUuid('animal_id')->constrained('animales')->restrictOnDelete();

            // Nulo en el origen: no tenía lote. Nulo en el destino: se saca
            // del lote.
            $table->foreignUuid('lote_origen_id')->nullable()->constrained('lotes')->restrictOnDelete();
            $table->foreignUuid('lote_destino_id')->nullable()->constrained('lotes')->restrictOnDelete();

            // Momento del movimiento (hora del servidor, en UTC).
            $table->dateTime('movido_el');

            // Usuario que hizo el movimiento.
            $table->foreignUuid('creado_por')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // Para mostrar en el futuro el historial de un animal en orden.
            $table->index(['animal_id', 'movido_el']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('movimientos_lote');
    }
};
