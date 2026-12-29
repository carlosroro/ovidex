<?php

namespace Tests\Soporte;

use App\Models\Foto;
use App\Models\Material;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * Peticiones y datos inventados de material para las pruebas de la API.
 */
trait DatosDeMaterial
{
    /**
     * Cuerpo de un alta con los datos mínimos. $campos cambia o añade campos.
     *
     * @param  array<string, mixed>  $campos
     * @return array<string, mixed>
     */
    protected function datosAlta(array $campos = []): array
    {
        return [
            'id' => (string) Str::uuid(),
            'cambiado_el' => '2026-01-10T10:00:00+01:00',
            'campos' => [
                'nombre' => 'Comedero de prueba',
                'categoria' => 'comederos',
                'cantidad' => 10,
                'estado' => 'bueno',
                ...$campos,
            ],
        ];
    }

    /**
     * Da de alta por la API y devuelve el material guardado.
     *
     * @param  array<string, mixed>  $campos
     */
    protected function darDeAlta(array $campos = []): Material
    {
        $datos = $this->datosAlta($campos);
        $this->postJson('/api/materiales', $datos)->assertCreated();

        return Material::findOrFail($datos['id']);
    }

    /**
     * Envía un cambio hecho a esa hora local ("11:00").
     *
     * @param  array<string, mixed>  $campos
     */
    protected function enviarCambio(Material $material, string $hora, array $campos, ?string $id = null): TestResponse
    {
        return $this->postJson("/api/materiales/{$material->id}/cambios", [
            'id' => $id ?? (string) Str::uuid(),
            'cambiado_el' => "2026-01-10T{$hora}:00+01:00",
            'campos' => $campos,
        ]);
    }

    /**
     * Foto del material sin archivo: basta para lo que se guarda en la base
     * de datos.
     */
    protected function crearFotoSinArchivo(Material $material, string $tomadaEl): Foto
    {
        $foto = new Foto([
            'tipo' => 'galeria', 'archivo' => 'galeria/prueba.jpg', 'tomada_el' => $tomadaEl,
            'ancho' => 100, 'alto' => 100, 'tamano' => 1000,
        ]);
        $foto->ficha()->associate($material);
        $foto->save();

        return $foto;
    }
}
