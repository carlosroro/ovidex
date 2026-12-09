<?php

namespace Tests\Unit;

use App\Enums\PrecisionFecha;
use App\Servicios\CargaCenso\Columnas;
use App\Servicios\CargaCenso\Interprete;
use App\Servicios\CargaCenso\ValorNoValido;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Traducción del texto de las celdas a valores del censo. No necesita la
 * aplicación ni la base de datos.
 */
class CargaCensoInterpreteTest extends TestCase
{
    // --- Títulos ---------------------------------------------------------------

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function titulos(): array
    {
        return [
            'mayúsculas' => ['CROTAL', Columnas::CROTAL],
            'sin tilde' => ['Identificador Electronico', Columnas::IDENTIFICADOR],
            'espacios sobrantes' => ['  fecha   de  nacimiento ', Columnas::NACIMIENTO],
            'con tilde' => ['Nombre o número', Columnas::NOMBRE],
            'desconocido' => ['Color', null],
        ];
    }

    #[DataProvider('titulos')]
    public function test_reconoce_los_titulos(string $titulo, ?string $columna): void
    {
        $this->assertSame($columna, Columnas::reconocer($titulo));
    }

    // --- Texto -------------------------------------------------------------------

    public function test_texto_vacio_es_null(): void
    {
        $this->assertNull(Interprete::texto('   '));
        $this->assertNull(Interprete::texto(null));
        $this->assertSame('Raza de prueba A', Interprete::texto('  Raza de prueba A '));
        $this->assertSame('12', Interprete::texto(12));
    }

    // --- Listas --------------------------------------------------------------------

    public function test_listas_sin_mayusculas_ni_tildes(): void
    {
        $this->assertSame('hembra', Interprete::sexo('HEMBRA'));
        $this->assertSame('crotal_electronico', Interprete::tipoElectronico('crotal electronico'));
        $this->assertSame('crotal_electronico', Interprete::tipoElectronico('Crotal Electrónico'));
        $this->assertSame('crotal_electronico', Interprete::tipoElectronico('crotal_electronico'));
        $this->assertSame('nacida', Interprete::origen('Nacida en la explotación'));
        $this->assertSame('ataque_animales', Interprete::causaMuerte('Ataque de animales'));
        $this->assertSame('muerte', Interprete::motivoBaja('muerte'));
        $this->assertNull(Interprete::sexo(null));
    }

    public function test_reproductor(): void
    {
        $this->assertTrue(Interprete::reproductor('Sí'));
        $this->assertTrue(Interprete::reproductor('SI'));
        $this->assertFalse(Interprete::reproductor('no'));
        $this->assertFalse(Interprete::reproductor(null));
    }

    public function test_reproductor_no_valido(): void
    {
        $this->expectExceptionObject(new ValorNoValido('Escribe Sí o No.'));
        Interprete::reproductor('quizá');
    }

    public function test_valor_de_lista_desconocido(): void
    {
        $this->expectExceptionObject(new ValorNoValido('Escribe Hembra o Macho.'));
        Interprete::sexo('Cordero');
    }

    // --- Fechas --------------------------------------------------------------------

    /**
     * @return array<string, array{string, string, PrecisionFecha}>
     */
    public static function fechas(): array
    {
        return [
            'exacta' => ['14/03/2021', '2021-03-14', PrecisionFecha::Exacta],
            'exacta sin ceros' => ['4/3/2021', '2021-03-04', PrecisionFecha::Exacta],
            'celda de fecha de Excel' => ['2021-03-14', '2021-03-14', PrecisionFecha::Exacta],
            'mes' => ['03/2021', '2021-03-01', PrecisionFecha::Mes],
            'mes sin cero' => ['3/2021', '2021-03-01', PrecisionFecha::Mes],
            'año' => ['2021', '2021-01-01', PrecisionFecha::Anio],
        ];
    }

    #[DataProvider('fechas')]
    public function test_fechas_con_su_precision(string $texto, string $fecha, PrecisionFecha $precision): void
    {
        $this->assertSame([$fecha, $precision], Interprete::fecha($texto));
    }

    public function test_fecha_vacia(): void
    {
        $this->assertNull(Interprete::fecha(null));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function fechasNoValidas(): array
    {
        return [
            '31 de febrero' => ['31/02/2021'],
            'mes 13' => ['13/2021'],
            'año de dos cifras' => ['14/03/21'],
            'año imposible' => ['0221'],
            'texto' => ['marzo de 2021'],
            'con guiones al revés' => ['14-03-2021'],
            'día sin mes' => ['14//2021'],
        ];
    }

    #[DataProvider('fechasNoValidas')]
    public function test_fechas_no_validas(string $texto): void
    {
        $this->expectExceptionObject(new ValorNoValido('Escribe la fecha como dd/mm/aaaa, mm/aaaa o aaaa.'));
        Interprete::fecha($texto);
    }
}
