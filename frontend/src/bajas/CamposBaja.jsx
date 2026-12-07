import AreaTexto from '../componentes/AreaTexto.jsx'
import CampoFechaPrecision from '../componentes/CampoFechaPrecision.jsx'
import CampoTexto from '../componentes/CampoTexto.jsx'
import GrupoOpciones from '../componentes/GrupoOpciones.jsx'
import { fechaDeHoy } from '../utilidades/fechas.js'
import {
  TEXTOS_CAUSA_MUERTE,
  TEXTOS_MOTIVO_BAJA,
} from '../utilidades/textosAnimal.js'
import './CamposBaja.css'

// Opciones a partir de los textos: { valor, texto }, en su orden
const opcionesDe = (textos) =>
  Object.entries(textos).map(([valor, texto]) => ({ valor, texto }))

const OPCIONES_MOTIVO = opcionesDe(TEXTOS_MOTIVO_BAJA)
const OPCIONES_CAUSA = opcionesDe(TEXTOS_CAUSA_MUERTE)

// Ayuda del detalle según el motivo: qué conviene anotar en cada caso
const AYUDAS_DETALLE = {
  '': 'Opcional.',
  venta: 'Opcional. Por ejemplo, a quién se vendió o el número de la guía.',
  muerte: 'Opcional. Por ejemplo, los síntomas o dónde apareció.',
  sacrificio: 'Opcional. Por ejemplo, por qué se sacrificó.',
}

const ETIQUETAS_FECHA = {
  fecha: 'Fecha de baja',
  mes: 'Mes de la baja',
  anio: 'Año de la baja',
}

const sinRef = () => undefined

/*
 * Campos de una baja: motivo, fecha, causa (solo en las muertes) y detalle.
 * Lo usan la pantalla de baja y el alta histórica del formulario del animal.
 * Las conversiones y la comprobación están en datosBaja.js.
 *
 * - valor: { motivo, fecha, causa, detalle } (ver datosBaja.js).
 * - alCambiar(cambios): recibe solo lo que cambia, por ejemplo { motivo }.
 *   La fecha cambia entera: { fecha: { precision, fecha, mes, anio } }.
 * - conPrecision: si la fecha puede ser de mes o de año (al corregir una
 *   baja y en el alta histórica). Si no, solo fecha exacta (al dar de baja).
 * - errores: { motivo, fecha, precision_fecha, causa, detalle }, con los
 *   nombres de campo de la API.
 * - refCampo(nombre): devuelve la ref de cada campo, para llevar el foco al
 *   primero con error (los mismos nombres que los errores).
 */
function CamposBaja({
  valor,
  alCambiar,
  conPrecision = false,
  errores = {},
  refCampo = sinRef,
}) {
  const cambiarFecha = (cambios) =>
    alCambiar({ fecha: { ...valor.fecha, ...cambios } })

  return (
    <div className="campos-baja">
      <GrupoOpciones
        ref={refCampo('motivo')}
        leyenda="Motivo (obligatorio)"
        opciones={OPCIONES_MOTIVO}
        valor={valor.motivo}
        alCambiar={(motivo) => alCambiar({ motivo })}
        error={errores.motivo}
      />

      {conPrecision ? (
        <CampoFechaPrecision
          leyenda="Fecha de baja (obligatorio)"
          valor={valor.fecha}
          alCambiar={cambiarFecha}
          conDesconocida={false}
          etiquetas={ETIQUETAS_FECHA}
          error={errores.fecha}
          errorPrecision={errores.precision_fecha}
          refPrecision={refCampo('precision_fecha')}
          refFecha={refCampo('fecha')}
        />
      ) : (
        <CampoTexto
          ref={refCampo('fecha')}
          etiqueta="Fecha de baja (obligatorio)"
          type="date"
          max={fechaDeHoy()}
          value={valor.fecha.fecha}
          onChange={(e) => {
            const [anio = '', mes = ''] = e.target.value.split('-')
            cambiarFecha({
              precision: 'exacta',
              fecha: e.target.value,
              mes,
              anio,
            })
          }}
          error={errores.fecha}
        />
      )}

      {valor.motivo === 'muerte' && (
        <GrupoOpciones
          ref={refCampo('causa')}
          leyenda="Causa (obligatorio)"
          variante="vertical"
          opciones={OPCIONES_CAUSA}
          valor={valor.causa}
          alCambiar={(causa) => alCambiar({ causa })}
          error={errores.causa}
        />
      )}

      <AreaTexto
        ref={refCampo('detalle')}
        etiqueta="Detalle"
        ayuda={AYUDAS_DETALLE[valor.motivo] ?? AYUDAS_DETALLE['']}
        maxLength={500}
        value={valor.detalle}
        onChange={(e) => alCambiar({ detalle: e.target.value })}
        error={errores.detalle}
      />
    </div>
  )
}

export default CamposBaja
