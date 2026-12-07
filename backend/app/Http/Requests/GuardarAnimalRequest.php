<?php

namespace App\Http\Requests;

use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Alta de un animal (POST /api/animales).
 *
 * El identificador lo genera el cliente (pensando en las altas sin conexión
 * de la fase 2), así que aquí se exige y se comprueba.
 *
 * Alta histórica: si llega el objeto "baja" (con su propio UUID, motivo,
 * fecha, precisión, causa y detalle), el animal ya no está en el rebaño y se
 * crea directamente de baja. En ese caso:
 * - los datos de la baja se validan con las mismas reglas que al dar de baja
 *   (ReglasBaja, con el prefijo "baja.");
 * - el identificador electrónico, el origen y la fecha de compra pueden ir
 *   vacíos (se rellenan de memoria), porque el animal no estará activo;
 * - no se admite un lote: un animal que ya no está no entra en un lote.
 */
class GuardarAnimalRequest extends DatosAnimalRequest
{
    /**
     * Campos de la baja que se guardan. validated() devuelve el objeto "baja"
     * entero, con cualquier campo de más que envíe el cliente: por eso se
     * filtra con esta lista.
     */
    private const CAMPOS_BAJA = ['id', 'motivo', 'fecha', 'precision_fecha', 'causa', 'detalle'];

    protected function idDelAnimal(): ?string
    {
        $id = $this->input('id');

        return is_string($id) ? $id : null;
    }

    /**
     * ¿Es un alta histórica? Sí si llega el campo "baja" con algún valor.
     * Con "baja": null, es un alta normal.
     */
    public function esHistorica(): bool
    {
        return $this->input('baja') !== null;
    }

    /**
     * En el alta histórica el animal se guarda de baja.
     */
    protected function seraActivo(): bool
    {
        return ! $this->esHistorica();
    }

    /**
     * Los datos validados de la baja, o null en un alta normal.
     *
     * @return array<string, mixed>|null
     */
    public function datosBaja(): ?array
    {
        return $this->esHistorica() ? Arr::only($this->validated('baja'), self::CAMPOS_BAJA) : null;
    }

    /**
     * Además de lo común, la fecha de baja se normaliza según su precisión
     * (como el nacimiento) y su UUID se pasa a minúsculas.
     */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $baja = $this->input('baja');
        if (! is_array($baja)) {
            return;
        }

        if (is_string($baja['id'] ?? null)) {
            $baja['id'] = strtolower($baja['id']);
        }

        $this->merge(['baja' => ReglasBaja::normalizar($baja)]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $reglas = $this->reglasComunes();

        // UUID obligatorio, con formato válido y que no exista ya. Si el mismo
        // alta llega dos veces, la segunda da 422 y no se duplica el animal.
        $reglas['id'] = ['required', 'uuid', Rule::unique('animales', 'id')];

        $reglas['codigo_oficial'][] = Rule::unique('animales', 'codigo_oficial');

        // Sin "baja" (o con null), estas reglas no se añaden: es un alta
        // normal. La regla del campo "baja" está siempre para que solo pueda
        // ser un objeto o null.
        $reglas['baja'] = ['nullable', 'array'];

        if ($this->esHistorica()) {
            $reglas['baja.id'] = ['required', 'uuid', Rule::unique('bajas', 'id')];
            $reglas = [...$reglas, ...(new ReglasBaja('baja.'))->reglas()];

            // Vacío (o null) sí se admite: el formulario oculta el campo.
            $reglas['lote_id'][] = 'prohibited';
        }

        return $reglas;
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            ...parent::after(),
            fn (Validator $validator) => $this->comprobarOrdenDeLaBaja($validator),
        ];
    }

    /**
     * En el alta histórica, la fecha de baja no puede ser anterior al
     * nacimiento ni a la compra indicados en el mismo formulario. Se usa la
     * misma comprobación que al dar de baja.
     */
    private function comprobarOrdenDeLaBaja(Validator $validator): void
    {
        if (! $this->esHistorica() || $validator->errors()->has('baja')) {
            return;
        }

        (new ReglasBaja('baja.'))->comprobarOrden(
            $validator,
            $this->fechaNacimiento($validator),
            $this->fechaCompra($validator),
        );
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'id.required' => 'Falta el identificador del animal.',
            'id.uuid' => 'El identificador del animal no es un UUID válido.',
            'id.unique' => 'Ya existe un animal con ese identificador.',
            'baja.array' => 'Los datos de la baja no son válidos.',
            'baja.id.required' => 'Falta el identificador de la baja.',
            'baja.id.uuid' => 'El identificador de la baja no es un UUID válido.',
            'baja.id.unique' => 'Ya existe una baja con ese identificador.',
            'lote_id.prohibited' => 'Un animal que ya no está en el rebaño no se puede poner en un lote.',
            ...(new ReglasBaja('baja.'))->mensajes(),
            ...parent::messages(),
        ];
    }
}
