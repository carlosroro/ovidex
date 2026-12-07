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
        // Bajas de los animales: venta, muerte o sacrificio. No se borran:
        // una baja registrada por error se anula y queda guardada como
        // anulada. El estado del animal (animales.estado) lo cambia el
        // servicio Bajas en la misma transacción.
        Schema::create('bajas', function (Blueprint $table) {
            // UUID generado en el cliente (preparado para la fase sin
            // conexión: una baja enviada dos veces no se duplica).
            $table->uuid('id')->primary();

            // restrictOnDelete: los animales no se borran, y si alguien lo
            // intentara a mano, la base de datos no dejaría bajas huérfanas.
            // constrained() ya crea el índice de la columna.
            $table->foreignUuid('animal_id')->constrained('animales')->restrictOnDelete();

            // venta | muerte | sacrificio (enumeración MotivoBaja).
            $table->string('motivo', 12);

            // Fecha completa + precisión (exacta, mes o anio), como el
            // nacimiento. Con precisión de mes se guarda el día 1 y con
            // precisión de año el 1 de enero.
            $table->date('fecha');
            $table->string('precision_fecha', 12);

            // Solo en las muertes (enumeración CausaMuerte).
            $table->string('causa', 20)->nullable();
            // Texto libre opcional (máximo 500 caracteres, lo comprueba la
            // validación).
            $table->text('detalle')->nullable();

            // Anulación: nulo mientras la baja está vigente.
            $table->dateTime('anulada_el')->nullable();
            $table->foreignUuid('anulada_por')->nullable()->constrained('users')->nullOnDelete();

            // Auditoría: quién registró la baja y quién la modificó por última vez.
            $table->foreignUuid('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('modificado_por')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // Red de seguridad: como mucho UNA baja vigente por animal.
            // Es una columna que calcula la propia base de datos (columna
            // generada): vale animal_id si la baja no está anulada y NULL si
            // lo está. Con un índice único, dos bajas vigentes del mismo
            // animal darían el mismo valor y la base de datos rechazaría la
            // segunda. Las anuladas valen NULL, y un índice único admite
            // varios NULL, así que puede haber muchas anuladas.
            // El control principal lo hace el servicio Bajas (bloquea la
            // fila del animal y comprueba su estado); esto es por si algo
            // se escapara.
            $table->uuid('animal_vigente_id')
                ->nullable()
                ->storedAs('CASE WHEN anulada_el IS NULL THEN animal_id END')
                ->unique();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bajas');
    }
};
