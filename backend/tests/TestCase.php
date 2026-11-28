<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    /**
     * Carpeta temporal del disco "fotos" durante la prueba actual.
     */
    private ?string $carpetaFotosPrueba = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->usarCarpetaTemporalParaFotos();
    }

    protected function tearDown(): void
    {
        if ($this->carpetaFotosPrueba !== null) {
            File::deleteDirectory($this->carpetaFotosPrueba);
            $this->carpetaFotosPrueba = null;
        }

        parent::tearDown();
    }

    /**
     * En TODAS las pruebas, el disco "fotos" apunta a una carpeta nueva dentro
     * de la carpeta temporal del sistema, que se borra al terminar la prueba.
     *
     * Por qué no Storage::fake('fotos'): ese método siempre usa una carpeta
     * dentro del proyecto (storage/framework/testing), y en Windows, con el
     * proyecto en Documentos, la protección contra ransomware del antivirus
     * bloquea que se muevan o borren imágenes ahí. Así, además, ninguna prueba
     * puede escribir fotos en el proyecto aunque se olvide de configurarlo.
     *
     * El resto de la configuración del disco (por ejemplo, throw: true) es la
     * misma que en la app.
     */
    private function usarCarpetaTemporalParaFotos(): void
    {
        $this->carpetaFotosPrueba = sys_get_temp_dir().DIRECTORY_SEPARATOR.'ovidex-pruebas-fotos-'.Str::random(12);

        config(['filesystems.disks.fotos.root' => $this->carpetaFotosPrueba]);

        // Olvida el disco si ya se había creado, para que use la carpeta nueva.
        Storage::forgetDisk('fotos');
    }
}
