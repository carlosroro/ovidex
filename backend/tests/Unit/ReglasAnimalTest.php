<?php

namespace Tests\Unit;

use App\Http\Requests\ReglasAnimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Tests\TestCase;

/**
 * ReglasAnimal usada fuera de un Form Request, como la usará la carga desde
 * una hoja de cálculo: con Validator::make() sobre un array de datos.
 *
 * Usa el TestCase de Laravel (no el de PHPUnit) porque el validador necesita
 * la aplicación arrancada, pero no toca la base de datos.
 */
class ReglasAnimalTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $cambios
     */
    private function validar(array $cambios = [], bool $seraActivo = true): MessageBag
    {
        $datos = ReglasAnimal::normalizar(array_merge([
            'codigo_oficial' => 'es 0000 0000 0001',
            'tipo_electronico' => 'bolo',
            'sexo' => 'hembra',
            'precision_nacimiento' => 'exacta',
            'fecha_nacimiento' => '2021-03-14',
            'origen' => 'nacida',
        ], $cambios));

        $reglas = new ReglasAnimal($seraActivo);
        $validator = Validator::make($datos, $reglas->reglas(), $reglas->mensajes(), $reglas->atributos());
        $validator->after(fn ($v) => $reglas->comprobarReproductor($v));
        $validator->after(fn ($v) => $reglas->comprobarOrden($v));
        $validator->passes();

        return $validator->errors();
    }

    public function test_datos_correctos(): void
    {
        $this->assertTrue($this->validar()->isEmpty());
    }

    public function test_normaliza_el_codigo_y_las_fechas(): void
    {
        $datos = ReglasAnimal::normalizar([
            'codigo_oficial' => 'es 0000 0000 0001',
            'precision_nacimiento' => 'mes',
            'fecha_nacimiento' => '2021-03-14',
            'precision_compra' => 'anio',
            'fecha_compra' => '2022-06-14',
            'madre_id' => 'ABCDEF00-0000-4000-8000-000000000001',
        ]);

        $this->assertSame('ES000000000001', $datos['codigo_oficial']);
        $this->assertSame('2021-03-01', $datos['fecha_nacimiento']);
        $this->assertSame('2022-01-01', $datos['fecha_compra']);
        $this->assertSame('abcdef00-0000-4000-8000-000000000001', $datos['madre_id']);
        $this->assertFalse($datos['reproductor']);
    }

    public function test_mensajes_en_castellano(): void
    {
        $errores = $this->validar(['codigo_oficial' => 'ES 0000 0001', 'tipo_electronico' => null]);

        $this->assertSame('El código oficial debe ser ES seguido de 12 dígitos.', $errores->first('codigo_oficial'));
        $this->assertSame('Elige el identificador electrónico.', $errores->first('tipo_electronico'));
    }

    public function test_en_un_animal_de_baja_hay_campos_opcionales(): void
    {
        $errores = $this->validar(['tipo_electronico' => null, 'origen' => 'comprada'], seraActivo: false);

        $this->assertTrue($errores->isEmpty());
    }

    public function test_activo_comprado_sin_fecha_de_compra(): void
    {
        $this->assertSame('Indica la fecha de compra.', $this->validar(['origen' => 'comprada'])->first('fecha_compra'));
    }

    public function test_hembra_reproductora(): void
    {
        $this->assertSame(
            'Solo los machos pueden marcarse como reproductores.',
            $this->validar(['reproductor' => true])->first('reproductor'),
        );
    }

    public function test_compra_anterior_al_nacimiento(): void
    {
        $errores = $this->validar(['origen' => 'comprada', 'fecha_compra' => '2021-02-01', 'precision_compra' => 'exacta']);

        $this->assertSame('La fecha de compra no puede ser anterior al nacimiento.', $errores->first('fecha_compra'));
    }
}
