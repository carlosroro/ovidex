import { useId } from 'react'
import { CircleAlert } from 'lucide-react'
import { fechaDeHoy } from '../utilidades/fechas.js'
import CampoTexto from './CampoTexto.jsx'
import GrupoOpciones from './GrupoOpciones.jsx'
import './CampoFechaPrecision.css'

const OPCIONES_PRECISION = [
  { valor: 'exacta', texto: 'Fecha exacta' },
  { valor: 'mes', texto: 'Mes y año' },
  { valor: 'anio', texto: 'Solo el año' },
]

const OPCION_DESCONOCIDA = { valor: 'desconocida', texto: 'Desconocida' }

const MESES = [
  'enero',
  'febrero',
  'marzo',
  'abril',
  'mayo',
  'junio',
  'julio',
  'agosto',
  'septiembre',
  'octubre',
  'noviembre',
  'diciembre',
]

const ETIQUETAS = { fecha: 'Fecha', mes: 'Mes', anio: 'Año' }

/*
 * Fecha con precisión: primero se elige qué se sabe de ella (fecha exacta,
 * mes y año, solo el año o, si se ofrece, desconocida) y después aparecen
 * los campos de esa precisión.
 *
 * Lo usan el nacimiento y la compra del formulario del animal y la fecha de
 * la baja.
 * Las conversiones y la comprobación están en utilidades/fechaPrecision.js.
 *
 * - leyenda: título del grupo de precisión ("Fecha de nacimiento").
 * - valor: { precision, fecha, mes, anio } (ver fechaPrecision.js).
 * - alCambiar(cambios): recibe solo lo que cambia, por ejemplo { anio }.
 * - conDesconocida: si se ofrece "Desconocida" (la baja no la ofrece; la
 *   compra, solo cuando no es obligatoria).
 * - etiquetas: { fecha, mes, anio }, por si hay dos fechas en la misma
 *   pantalla y hay que distinguirlas ("Año de la baja").
 * - error: mensaje de error de la fecha. errorPrecision: el de la precisión.
 * - refPrecision, refFecha: para llevar el foco al grupo o a la fecha (al
 *   mes, con precisión de mes) cuando tienen un error.
 */
function CampoFechaPrecision({
  leyenda,
  valor,
  alCambiar,
  conDesconocida = true,
  etiquetas: etiquetasPropias,
  error,
  errorPrecision,
  refPrecision,
  refFecha,
}) {
  const id = useId()
  const idErrorMesAnio = `${id}-error-mes-anio`
  const etiquetas = { ...ETIQUETAS, ...etiquetasPropias }
  const opciones = conDesconocida
    ? [...OPCIONES_PRECISION, OPCION_DESCONOCIDA]
    : OPCIONES_PRECISION

  // Fecha exacta: se guardan también año y mes, para conservarlos si
  // después se cambia a "Mes y año" o "Solo el año"
  function cambiarFechaExacta(fecha) {
    const [anio = '', mes = ''] = fecha.split('-')
    alCambiar({ fecha, anio, mes })
  }

  return (
    <div className="campo-fecha-precision">
      <GrupoOpciones
        ref={refPrecision}
        leyenda={leyenda}
        opciones={opciones}
        valor={valor.precision}
        alCambiar={(precision) => alCambiar({ precision })}
        error={errorPrecision}
      />

      {valor.precision === 'exacta' && (
        <CampoTexto
          ref={refFecha}
          etiqueta={etiquetas.fecha}
          type="date"
          max={fechaDeHoy()}
          value={valor.fecha}
          onChange={(e) => cambiarFechaExacta(e.target.value)}
          error={error}
        />
      )}

      {valor.precision === 'mes' && (
        <div className="campo-fecha-precision__mes-anio-bloque">
          <div className="campo-fecha-precision__mes-anio">
            <SelectorMes
              ref={refFecha}
              etiqueta={etiquetas.mes}
              value={valor.mes}
              onChange={(e) => alCambiar({ mes: e.target.value })}
              invalido={Boolean(error)}
              aria-describedby={error ? idErrorMesAnio : undefined}
            />
            {/* El error va debajo de los dos campos (en la columna del año
                no cabe); los dos se marcan y lo enlazan */}
            <CampoAnio
              etiqueta={etiquetas.anio}
              valor={valor.anio}
              alCambiar={(anio) => alCambiar({ anio })}
              className={error ? 'campo--error' : ''}
              aria-invalid={error ? true : undefined}
              aria-describedby={error ? idErrorMesAnio : undefined}
            />
          </div>
          {error && (
            <p id={idErrorMesAnio} className="campo-fecha-precision__error">
              <CircleAlert size={18} aria-hidden="true" />
              {error}
            </p>
          )}
        </div>
      )}

      {valor.precision === 'anio' && (
        <CampoAnio
          ref={refFecha}
          etiqueta={etiquetas.anio}
          valor={valor.anio}
          alCambiar={(anio) => alCambiar({ anio })}
          error={error}
        />
      )}
    </div>
  )
}

/*
 * Campo del año (4 cifras, teclado numérico). Solo admite cifras. El resto
 * de props (className, aria-…, error, ref) van a CampoTexto.
 */
function CampoAnio({ etiqueta, valor, alCambiar, ...resto }) {
  return (
    <CampoTexto
      etiqueta={etiqueta}
      inputMode="numeric"
      autoComplete="off"
      maxLength={4}
      placeholder="AAAA"
      value={valor}
      onChange={(e) => alCambiar(e.target.value.replace(/\D/g, ''))}
      {...resto}
    />
  )
}

/*
 * Lista desplegable de meses (<select>) con el aspecto de CampoTexto.
 */
function SelectorMes({ etiqueta, invalido, ref, ...resto }) {
  const id = useId()
  return (
    <div className={invalido ? 'campo campo--error' : 'campo'}>
      <label htmlFor={id} className="campo__etiqueta">
        {etiqueta}
      </label>
      <select
        ref={ref}
        id={id}
        className="campo__entrada campo-fecha-precision__selector"
        aria-invalid={invalido || undefined}
        {...resto}
      >
        <option value="">Elige…</option>
        {MESES.map((mes, i) => (
          <option key={mes} value={String(i + 1).padStart(2, '0')}>
            {mes}
          </option>
        ))}
      </select>
    </div>
  )
}

export default CampoFechaPrecision
