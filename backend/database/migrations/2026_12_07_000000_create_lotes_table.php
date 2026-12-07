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
        // Lotes: grupos de animales sobre los que se hacen el conteo diario y,
        // más adelante, tratamientos y cubriciones. No se borran: se archivan.
        Schema::create('lotes', function (Blueprint $table) {
            // UUID generado en el cliente (preparado para la fase sin conexión).
            $table->uuid('id')->primary();

            // Nombre normalizado (sin espacios sobrantes). Que no se repita
            // sin distinguir mayúsculas lo comprueba la validación; este
            // índice único es la red de seguridad.
            $table->string('nombre', 40)->unique();
            $table->text('notas')->nullable();

            // Si en el conteo diario de este lote se cuentan corderos aparte.
            $table->boolean('cuenta_corderos')->default(false);

            // activo | archivado (enumeración EstadoLote). Con índice porque
            // las pantallas separan los activos de los archivados.
            $table->string('estado', 10)->default('activo')->index();

            // Auditoría: quién creó el lote y quién lo modificó por última vez.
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
        Schema::dropIfExists('lotes');
    }
};
