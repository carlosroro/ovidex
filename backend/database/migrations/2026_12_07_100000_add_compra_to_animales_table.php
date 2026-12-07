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
            // Datos de compra: solo en los animales con origen "comprada".
            // La fecha es obligatoria en los activos; eso lo comprueba la
            // validación, porque en un alta histórica puede no saberse.
            $table->date('fecha_compra')->nullable()->after('origen');
            $table->string('procedencia', 100)->nullable()->after('fecha_compra');

            // En un alta histórica (ovejas que ya no están, rellenadas de
            // memoria) puede no saberse el identificador electrónico ni el
            // origen: nulo significa "no se sabe". En los animales activos
            // siguen siendo obligatorios (lo comprueba la validación).
            // change(): modifica una columna que ya existe; hay que repetir
            // su definición completa, no solo lo que cambia.
            $table->string('tipo_electronico', 20)->nullable()->change();
            $table->string('origen', 10)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Volver a hacer obligatorios tipo_electronico y origen falla si ya hay
     * animales sin esos datos (altas históricas).
     */
    public function down(): void
    {
        Schema::table('animales', function (Blueprint $table) {
            $table->dropColumn(['fecha_compra', 'procedencia']);
            $table->string('tipo_electronico', 20)->nullable(false)->change();
            $table->string('origen', 10)->nullable(false)->change();
        });
    }
};
