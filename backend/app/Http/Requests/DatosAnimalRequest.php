<?php

namespace App\Http\Requests;

use App\Enums\EstadoAnimal;
use App\Enums\Sexo;
use App\Models\Animal;
use App\Models\Lote;
use App\Utilidades\FechaAproximada;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Reglas comunes al alta (GuardarAnimalRequest) y a la edición
 * (ActualizarAnimalRequest) de un animal.
 *
 * Orden en que Laravel ejecuta un Form Request:
 *   1. prepareForValidation(): se ajustan los datos recibidos (normalizar).
 *   2. rules(): reglas de cada campo por separado.
 *   3. after(): comprobaciones que necesitan varios campos o la base de datos.
 *      Se ejecutan siempre, aunque el paso 2 haya encontrado errores; por eso
 *      cada comprobación se salta si su campo ya tiene un error.
 * Si algo falla, Laravel responde 422 con { message, errors: { campo: [...] } }.
 *
 * Las reglas de los datos propios del animal están en ReglasAnimal, que
 * comparte con la carga desde una hoja de cálculo. Aquí se añade lo que
 * consulta la base de datos: madre, padre y lote por su identificador, y las
 * fechas frente a la baja ya guardada.
 *
 * Las clases hijas indican el animal que se está guardando con
 * idDelAnimal() y añaden sus reglas propias.
 */
abstract class DatosAnimalRequest extends FormRequest
{
    /**
     * Identificador del animal que se guarda: el recibido en el alta o el de
     * la dirección en la edición. Sirve para impedir que sea su propia madre.
     */
    abstract protected function idDelAnimal(): ?string;

    /**
     * Animal que se edita, tal como está guardado (null en el alta). Sirve
     * para saber si el lote cambia y si el animal está de baja.
     */
    protected function animalGuardado(): ?Animal
    {
        return null;
    }

    /**
     * ¿El animal estará activo después de guardarlo? En un alta normal o en
     * la edición de un activo, sí; en la edición de una baja, no. De esto
     * depende qué campos son obligatorios: en los animales de baja (por
     * ejemplo, ovejas antiguas rellenadas de memoria) el identificador
     * electrónico, el origen y la fecha de compra pueden no saberse.
     */
    protected function seraActivo(): bool
    {
        $animal = $this->animalGuardado();

        return $animal === null || $animal->estado === EstadoAnimal::Activa;
    }

    /**
     * Reglas de los datos propios del animal (ver ReglasAnimal).
     */
    protected function reglasAnimal(): ReglasAnimal
    {
        return new ReglasAnimal($this->seraActivo());
    }

    /**
     * Paso 1: normalizar los datos antes de validarlos (ver ReglasAnimal).
     */
    protected function prepareForValidation(): void
    {
        $this->merge(ReglasAnimal::normalizar($this->all()));
    }

    /**
     * Paso 2: reglas de cada campo. Las hijas añaden "id" (alta) y la regla
     * de código repetido (distinta en alta y edición).
     *
     * @return array<string, mixed>
     */
    protected function reglasComunes(): array
    {
        return [
            ...$this->reglasAnimal()->reglas(),
            // Que existan se comprueba aquí; que sean hembra/macho, en after().
            'madre_id' => ['nullable', 'uuid', 'exists:animales,id'],
            'padre_id' => ['nullable', 'uuid', 'exists:animales,id'],
            // Que exista se comprueba aquí; las reglas de los lotes (activo,
            // animal no de baja), en after() y solo si el lote cambia.
            // Si no se envía al editar, el animal conserva su lote.
            'lote_id' => ['nullable', 'uuid', 'exists:lotes,id'],
        ];
    }

    /**
     * Paso 3: comprobaciones entre campos.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        $reglas = $this->reglasAnimal();

        return [
            fn (Validator $validator) => $reglas->comprobarReproductor($validator),
            fn (Validator $validator) => $this->comprobarProgenitor($validator, 'madre_id', Sexo::Hembra),
            fn (Validator $validator) => $this->comprobarProgenitor($validator, 'padre_id', Sexo::Macho),
            fn (Validator $validator) => $this->comprobarLote($validator),
            fn (Validator $validator) => $reglas->comprobarOrden($validator),
            fn (Validator $validator) => $this->comprobarFechasFrenteALaBaja($validator),
        ];
    }

    /**
     * Si el animal está de baja, ni el nacimiento ni la compra pueden quedar
     * después de su baja. Con fechas aproximadas solo se rechaza lo que es
     * seguro que está mal (ver FechaAproximada).
     */
    private function comprobarFechasFrenteALaBaja(Validator $validator): void
    {
        $baja = $this->animalGuardado()?->bajaVigente;
        if ($baja === null) {
            return;
        }

        $errores = $validator->errors();
        $nacimiento = $this->fechaNacimiento($validator);
        $compra = $this->fechaCompra($validator);
        $fechaBaja = FechaAproximada::desde($baja->fecha, $baja->precision_fecha);

        if ($nacimiento !== null && $fechaBaja->esSeguroAnteriorA($nacimiento)) {
            $errores->add('fecha_nacimiento', 'La fecha de nacimiento no puede ser posterior a la baja.');
        }

        if ($compra !== null && $fechaBaja->esSeguroAnteriorA($compra)) {
            $errores->add('fecha_compra', 'La fecha de compra no puede ser posterior a la baja.');
        }
    }

    /**
     * Fecha de nacimiento recibida, como periodo (ver ReglasAnimal).
     */
    protected function fechaNacimiento(Validator $validator): ?FechaAproximada
    {
        return ReglasAnimal::fechaNacimiento($validator);
    }

    /**
     * Fecha de compra recibida, como periodo (ver ReglasAnimal).
     */
    protected function fechaCompra(Validator $validator): ?FechaAproximada
    {
        return ReglasAnimal::fechaCompra($validator);
    }

    /**
     * Reglas de los lotes, solo si el lote cambia: en el alta, si se indica
     * uno; en la edición, si es distinto del que tiene. Si no cambia, no se
     * comprueba nada (por ejemplo, editar la raza de una baja que sigue en
     * un lote ya archivado).
     */
    private function comprobarLote(Validator $validator): void
    {
        if (! $this->has('lote_id') || $validator->errors()->has('lote_id')) {
            return;
        }

        $loteNuevo = $this->input('lote_id');
        $animal = $this->animalGuardado();

        if ($loteNuevo === $animal?->lote_id) {
            return;
        }

        if ($animal !== null && $animal->estado !== EstadoAnimal::Activa) {
            $validator->errors()->add('lote_id', 'Un animal de baja no se puede cambiar de lote.');

            return;
        }

        if ($loteNuevo !== null && ! Lote::findOrFail($loteNuevo)->estaActivo()) {
            $validator->errors()->add('lote_id', 'No se puede asignar un animal a un lote archivado.');
        }
    }

    /**
     * La madre tiene que ser hembra y el padre macho, y ninguno puede ser el
     * propio animal. Un animal de baja sí vale (una oveja muerta sigue siendo
     * la madre).
     */
    private function comprobarProgenitor(Validator $validator, string $campo, Sexo $sexoEsperado): void
    {
        $id = $this->input($campo);
        // Sin progenitor, o con un error previo (no es UUID, no existe): nada que añadir.
        if ($id === null || $validator->errors()->has($campo)) {
            return;
        }

        $esMadre = $campo === 'madre_id';

        if ($id === $this->idDelAnimal()) {
            $validator->errors()->add($campo, $esMadre
                ? 'Un animal no puede ser su propia madre.'
                : 'Un animal no puede ser su propio padre.');

            return;
        }

        // value() aplica los casts del modelo: devuelve Sexo::Hembra, no 'hembra'.
        $sexo = Animal::whereKey($id)->value('sexo');
        if ($sexo !== $sexoEsperado) {
            $validator->errors()->add($campo, $esMadre
                ? 'La madre tiene que ser una hembra.'
                : 'El padre tiene que ser un macho.');
        }
    }

    /**
     * Mensajes en castellano: los de ReglasAnimal más los de las
     * comprobaciones contra la base de datos.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...$this->reglasAnimal()->mensajes(),
            'codigo_oficial.unique' => 'Ya existe un animal con ese código oficial.',
            'madre_id.exists' => 'La madre elegida no existe en el censo.',
            'padre_id.exists' => 'El padre elegido no existe en el censo.',
            'lote_id.exists' => 'El lote elegido no existe.',
        ];
    }

    /**
     * Nombres de los campos en los mensajes generales.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->reglasAnimal()->atributos();
    }
}
