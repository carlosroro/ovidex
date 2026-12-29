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
        // Inventario de material del almacén. No se borra: se archiva.
        Schema::create('materiales', function (Blueprint $table) {
            // UUID generado en el cliente: un alta enviada dos veces no se
            // duplica.
            $table->uuid('id')->primary();

            // Se puede repetir (el mismo comedero en dos sitios).
            $table->string('nombre', 80);

            // Enumeraciones CategoriaMaterial y EstadoMaterial. Son textos y
            // no un ENUM de la base de datos para poder añadir valores sin
            // otra migración.
            $table->string('categoria', 20)->index();
            $table->string('estado', 15);

            // De 1 a 9999 (lo comprueba la validación). Subir este máximo
            // obliga a revisar los decimales del precio.
            $table->unsignedSmallInteger('cantidad');
            $table->string('ubicacion', 80)->nullable();

            // Las dos o ninguna. Con precisión de mes se guarda el día 1 y
            // con la de año, el 1 de enero.
            $table->date('fecha_compra')->nullable();
            $table->string('precision_compra', 12)->nullable();

            // Precio de UNA unidad. DECIMAL es exacto (no es coma flotante):
            // 7 cifras enteras y 6 decimales. Con 6 decimales, un total que
            // no se divide exacto (100 € entre 3) vuelve a salir al céntimo
            // al multiplicar por la cantidad.
            // Nulo: no se sabe. Cero: no costó nada.
            $table->decimal('precio_unitario', 13, 6)->nullable();

            $table->text('notas')->nullable();

            // Foto principal elegida a mano. Si se borra la foto, vuelve a
            // nulo y se muestra la más reciente.
            $table->foreignUuid('foto_principal_id')->nullable()->constrained('fotos')->nullOnDelete();

            $table->boolean('archivado')->default(false);

            // Momento del alta o la edición más reciente (ordenado_el de
            // operaciones_material). El móvil lo usa para que su siguiente
            // cambio no quede por detrás del que está viendo.
            $table->dateTime('ultimo_cambio_el');

            // Auditoría: quién lo dio de alta y quién hizo ese último cambio.
            $table->foreignUuid('creado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUuid('modificado_por')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('materiales');
    }
};
