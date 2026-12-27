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
        // Conteo diario: una fila cada vez que se cuenta un lote. Las filas
        // solo se añaden: corregir un conteo es guardar otro del mismo lote y
        // fecha, y vale el que se contó más tarde. No hay una fila "del día":
        // el día es el conjunto de los conteos de sus lotes.
        Schema::create('conteos', function (Blueprint $table) {
            // UUID generado en el cliente: un conteo enviado dos veces no se
            // duplica.
            $table->uuid('id')->primary();

            // restrictOnDelete: los lotes no se borran, y si alguien lo
            // intentara a mano, la base de datos no dejaría conteos huérfanos.
            $table->foreignUuid('lote_id')->constrained('lotes')->restrictOnDelete();

            // Día al que pertenece, según el móvil (no según UTC).
            $table->date('fecha');

            // Momento en que se contó según el móvil, en UTC. Se guarda tal
            // como llega, aunque el móvil tenga la hora mal.
            $table->dateTime('contado_el');

            // Momento que decide qué conteo vale. Es contado_el, salvo que
            // llegara adelantado más de 2 minutos respecto al servidor:
            // entonces es la hora del servidor al llegar. Si los dos no
            // coinciden, el conteo se marca como "hora del móvil adelantada".
            $table->dateTime('ordenado_el');

            // Ovejas y carneros juntos.
            $table->unsignedSmallInteger('adultos');
            // Nulo: no se contaron. Es distinto de 0 (se miró y no había).
            $table->unsignedSmallInteger('corderos')->nullable();

            // Adultos activos del lote según el censo en el momento de contar.
            // Se guarda para que las altas, bajas y movimientos posteriores no
            // cambien la diferencia de un conteo antiguo.
            $table->unsignedInteger('adultos_esperados');

            // Cuántos lotes había que contar ese día: permite saber después si
            // el día quedó incompleto.
            $table->unsignedSmallInteger('lotes_previstos');

            // Usuario que lo contó.
            $table->foreignUuid('creado_por')->nullable()->constrained('users')->nullOnDelete();

            // created_at: cuándo llegó al servidor.
            $table->timestamps();

            // Para buscar por día o por periodo y, dentro de cada lote,
            // encontrar el que vale.
            $table->index(['fecha', 'lote_id', 'ordenado_el']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('conteos');
    }
};
