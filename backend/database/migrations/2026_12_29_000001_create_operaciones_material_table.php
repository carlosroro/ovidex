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
        // Historial del material: quién hizo algo y cuándo (alta, edición,
        // foto añadida o borrada). Lo que cambió en cada una está en
        // cambios_material. Las filas solo se añaden.
        Schema::create('operaciones_material', function (Blueprint $table) {
            // En una edición, el UUID que envía el cliente: así un cambio
            // enviado dos veces se reconoce. En el alta es el id del
            // material; en una foto añadida, el de la foto.
            $table->uuid('id')->primary();

            // restrictOnDelete: los materiales no se borran.
            $table->foreignUuid('material_id')->constrained('materiales')->restrictOnDelete();

            // alta | edicion | foto_anadida | foto_borrada
            // (enumeración TipoOperacionMaterial).
            $table->string('tipo', 15);

            // Sin clave foránea a propósito: la foto puede estar ya borrada
            // y el historial tiene que conservar cuál era.
            $table->uuid('foto_id')->nullable();

            // Hora del móvil en UTC, tal como llega, aunque la tenga mal.
            $table->dateTime('cambiado_el');

            // Hora que decide qué cambio vale. Es cambiado_el, salvo que el
            // móvil fuera adelantado: entonces, la del servidor.
            $table->dateTime('ordenado_el');

            $table->foreignUuid('creado_por')->nullable()->constrained('users')->nullOnDelete();

            // created_at: cuándo llegó al servidor.
            $table->timestamps();

            // Para leer el historial de un material en orden.
            $table->index(['material_id', 'ordenado_el']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operaciones_material');
    }
};
