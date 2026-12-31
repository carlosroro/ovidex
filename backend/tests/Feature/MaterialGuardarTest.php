<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\OperacionMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Soporte\DatosDeMaterial;
use Tests\Soporte\PeticionesDelFrontend;
use Tests\TestCase;

/**
 * POST /api/materiales. Las reglas de reenvíos y horas se prueban a fondo en
 * MaterialesServicioTest; aquí, lo que entra y sale por la API.
 */
class MaterialGuardarTest extends TestCase
{
    use DatosDeMaterial, PeticionesDelFrontend, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-01-10T12:00:00+01:00');
        $this->usuario = $this->entrar();
    }

    public function test_alta_con_los_datos_minimos(): void
    {
        $datos = $this->datosAlta();
        $autor = ['id' => $this->usuario->id, 'nombre' => $this->usuario->nombre];

        $this->postJson('/api/materiales', $datos)
            ->assertCreated()
            ->assertJson(['data' => [
                'id' => $datos['id'],
                'nombre' => 'Comedero de prueba',
                'categoria' => 'comederos',
                'cantidad' => 10,
                'ubicacion' => null,
                'estado' => 'bueno',
                'fecha_compra' => null,
                'precio_unitario' => null,
                'notas' => null,
                'archivado' => false,
                'foto_principal_id' => null,
                'foto_principal' => null,
                'ultimo_cambio_el' => '2026-01-10T09:00:00+00:00',
                'creado_por' => $autor,
                'modificado_por' => $autor,
                'fotos' => [],
            ]])
            ->assertJsonPath('data.historial.0.tipo', 'alta')
            ->assertJsonPath('data.historial.0.autor', $autor);
    }

    public function test_alta_con_todos_los_datos(): void
    {
        $this->postJson('/api/materiales', $this->datosAlta([
            'nombre' => '  Comedero   de prueba ',
            'ubicacion' => ' Nave  de prueba 1 ',
            'fecha_compra' => ['fecha' => '2021-03-14', 'precision' => 'anio'],
            'precio_unitario' => '33.333333',
            'notas' => 'Notas inventadas',
        ]))
            ->assertCreated()
            ->assertJsonPath('data.nombre', 'Comedero de prueba')
            ->assertJsonPath('data.ubicacion', 'Nave de prueba 1')
            ->assertJsonPath('data.fecha_compra', ['fecha' => '2021-01-01', 'precision' => 'anio'])
            ->assertJsonPath('data.precio_unitario', '33.333333')
            ->assertJsonPath('data.notas', 'Notas inventadas');
    }

    public function test_un_reenvio_responde_200_y_no_duplica(): void
    {
        $datos = $this->datosAlta();

        $this->postJson('/api/materiales', $datos)->assertCreated();
        // El UUID es el mismo aunque llegue en mayúsculas.
        $this->postJson('/api/materiales', [...$datos, 'id' => strtoupper($datos['id'])])
            ->assertOk()
            ->assertJsonPath('data.id', $datos['id']);

        $this->assertSame(1, Material::count());
        $this->assertSame(1, OperacionMaterial::count());
    }

    public function test_el_mismo_id_con_otros_datos_responde_422(): void
    {
        $datos = $this->datosAlta();
        $this->postJson('/api/materiales', $datos)->assertCreated();

        $datos['campos']['nombre'] = 'Otro de prueba';
        $this->postJson('/api/materiales', $datos)->assertJsonValidationErrors(['id']);

        $this->assertSame('Comedero de prueba', Material::sole()->nombre);
    }

    public function test_el_nombre_se_puede_repetir(): void
    {
        $this->darDeAlta();
        $this->darDeAlta();

        $this->assertSame(2, Material::where('nombre', 'Comedero de prueba')->count());
    }

    #[DataProvider('camposNoValidos')]
    public function test_campo_no_valido(array $campos, string $error, ?string $mensaje = null): void
    {
        $respuesta = $this->postJson('/api/materiales', $this->datosAlta($campos))->assertUnprocessable();

        $this->assertSame([$error], array_keys($respuesta->json('errors')));
        if ($mensaje !== null) {
            $this->assertSame([$mensaje], $respuesta->json('errors')[$error]);
        }
        $this->assertSame(0, Material::count());
    }

    public static function camposNoValidos(): array
    {
        $precio = 'El precio no es válido: de 0 a 9999999.999999, con 6 decimales como máximo.';
        $compra = fn (mixed $fecha, mixed $precision) => ['fecha_compra' => ['fecha' => $fecha, 'precision' => $precision]];

        return [
            'nombre con espacios' => [['nombre' => '   '], 'campos.nombre', 'Escribe el nombre del material.'],
            'nombre largo' => [['nombre' => str_repeat('a', 81)], 'campos.nombre', 'El nombre no puede tener más de 80 caracteres.'],
            'categoría desconocida' => [['categoria' => 'inventada'], 'campos.categoria', 'El valor elegido en la categoría no es válido.'],
            'sin categoría' => [['categoria' => null], 'campos.categoria', 'Elige la categoría.'],
            'cantidad 0' => [['cantidad' => 0], 'campos.cantidad', 'La cantidad tiene que estar entre 1 y 9999.'],
            'cantidad 10000' => [['cantidad' => 10000], 'campos.cantidad'],
            'cantidad con decimales' => [['cantidad' => 1.5], 'campos.cantidad'],
            'ubicación larga' => [['ubicacion' => str_repeat('a', 81)], 'campos.ubicacion'],
            'estado desconocido' => [['estado' => 'inventado'], 'campos.estado'],
            'notas largas' => [['notas' => str_repeat('a', 2001)], 'campos.notas'],
            'precio como número' => [['precio_unitario' => 33.33], 'campos.precio_unitario', 'El precio tiene que enviarse como texto.'],
            'precio con 7 decimales' => [['precio_unitario' => '1.2345678'], 'campos.precio_unitario', $precio],
            'precio negativo' => [['precio_unitario' => '-5.00'], 'campos.precio_unitario', $precio],
            'precio demasiado alto' => [['precio_unitario' => '10000000'], 'campos.precio_unitario', $precio],
            'precio con coma' => [['precio_unitario' => '12,50'], 'campos.precio_unitario', $precio],
            'precio con exponente' => [['precio_unitario' => '1e3'], 'campos.precio_unitario', $precio],
            'fecha sin precisión' => [$compra('2021-03-14', null), 'campos.fecha_compra.precision', 'Elige la precisión de la fecha de compra.'],
            'precisión sin fecha' => [$compra(null, 'anio'), 'campos.fecha_compra.fecha', 'Indica la fecha de compra.'],
            'precisión desconocida' => [$compra('2021-03-14', 'desconocida'), 'campos.fecha_compra.precision'],
            'fecha futura' => [$compra('2026-01-11', 'exacta'), 'campos.fecha_compra.fecha', 'La fecha de compra no puede ser posterior a hoy.'],
            'fecha que no existe' => [$compra('2021-02-31', 'exacta'), 'campos.fecha_compra.fecha', 'La fecha de compra no es válida.'],
            'archivado en el alta' => [['archivado' => true], 'campos', 'Hay datos que no se pueden indicar: archivado.'],
            'otro autor' => [['creado_por' => 'x'], 'campos', 'Hay datos que no se pueden indicar: creado_por.'],
        ];
    }

    public function test_la_fecha_de_compra_no_se_admite_como_texto_suelto(): void
    {
        $this->postJson('/api/materiales', $this->datosAlta(['fecha_compra' => '2021-03-14']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['campos.fecha_compra' => 'La fecha de compra no tiene el formato correcto.']);
    }

    #[DataProvider('precios')]
    public function test_precios_admitidos(?string $enviado, ?string $devuelto): void
    {
        $this->postJson('/api/materiales', $this->datosAlta(['precio_unitario' => $enviado]))
            ->assertCreated()
            ->assertJsonPath('data.precio_unitario', $devuelto);
    }

    public static function precios(): array
    {
        return [
            'sin precio' => [null, null],
            'vacío: no se sabe' => ['', null],
            'cero: no costó nada' => ['0', '0.000000'],
            'dos decimales' => ['12.50', '12.500000'],
            'el máximo' => ['9999999.999999', '9999999.999999'],
        ];
    }

    public function test_el_anio_actual_no_es_una_fecha_futura(): void
    {
        $this->postJson('/api/materiales', $this->datosAlta([
            'fecha_compra' => ['fecha' => '2026-12-31', 'precision' => 'anio'],
        ]))->assertCreated()->assertJsonPath('data.fecha_compra.fecha', '2026-01-01');
    }

    public function test_fecha_y_precision_vacias_es_no_indicarla(): void
    {
        $this->postJson('/api/materiales', $this->datosAlta([
            'fecha_compra' => ['fecha' => '', 'precision' => ''],
        ]))->assertCreated()->assertJsonPath('data.fecha_compra', null);
    }

    public function test_el_id_y_la_hora_con_su_diferencia_horaria_son_obligatorios(): void
    {
        $this->postJson('/api/materiales', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.id', ['Falta el identificador.'])
            ->assertJsonPath('errors.cambiado_el', ['Falta la hora.'])
            ->assertJsonPath('errors.campos', ['No hay ningún dato que guardar.']);

        $this->postJson('/api/materiales', [...$this->datosAlta(), 'id' => 'x', 'cambiado_el' => '2026-01-10T10:00:00'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.id', ['El identificador no es un UUID válido.'])
            ->assertJsonPath('errors.cambiado_el', ['La hora no es válida o le falta la diferencia horaria.']);
    }
}
