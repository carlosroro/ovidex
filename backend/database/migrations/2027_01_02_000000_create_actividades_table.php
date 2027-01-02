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
        // Lo que ha hecho cada usuario: una fila por operación, también si
        // afecta a muchos animales. Guarda datos y referencias, no frases.
        Schema::create('actividades', function (Blueprint $table) {
            // Lo genera el servidor: una entrada es consecuencia de una
            // operación, no se crea suelta desde el cliente.
            $table->uuid('id')->primary();

            // Enumeración TipoActividad.
            $table->string('tipo', 30);

            // La operación que la produjo: el id de la baja, del movimiento,
            // de la tanda de fotos…
            $table->uuid('operacion_id');

            // Ficha a la que se refiere ("animal", "lote" o "material").
            // Nulas si no es de una sola, como una carga desde Excel.
            $table->string('ficha_type', 20)->nullable();
            $table->uuid('ficha_id')->nullable();

            // Lo mínimo para contar la operación (depende del tipo).
            $table->json('datos')->nullable();

            // Cuándo se hizo, según el móvil si la operación envía su hora, y
            // momento con el que se ordena: el mismo, salvo si el móvil iba
            // adelantado. Las dos en UTC. Cuándo llegó es created_at.
            $table->dateTime('hecha_el');
            $table->dateTime('ordenada_el');

            $table->foreignUuid('creado_por')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // Una operación deja una sola entrada. Es la segunda barrera: cada
            // servicio ya reconoce sus reenvíos.
            $table->unique(['tipo', 'operacion_id']);

            // Para leer la lista por partes sin recorrer lo anterior.
            $table->index(['ordenada_el', 'id']);

            // Para encontrar las entradas de una ficha, en orden.
            $table->index(['ficha_type', 'ficha_id', 'ordenada_el']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('actividades');
    }
};
