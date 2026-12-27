import {
  CheckCheck,
  CircleCheck,
  CircleDashed,
  PencilLine,
  Undo2,
} from 'lucide-react'
import Boton from '../componentes/Boton.jsx'
import CampoNumero from '../componentes/CampoNumero.jsx'
import Etiqueta from '../componentes/Etiqueta.jsx'
import Tarjeta from '../componentes/Tarjeta.jsx'
import { formatearFecha, formatearHora } from '../utilidades/fechas.js'
import { esperadosDe } from './borrador.js'
import ResultadoConteo from './ResultadoConteo.jsx'
import { textoContado } from './textos.js'
import './TarjetaConteo.css'

// Texto, icono y color de cada estado. El naranja se reserva para los avisos.
const ESTADOS = {
  'sin-contar': {
    texto: 'Sin contar',
    icono: CircleDashed,
    variante: 'neutra',
  },
  'sin-guardar': { texto: 'Sin guardar', icono: PencilLine, variante: 'info' },
  guardado: { texto: 'Guardado', icono: CircleCheck, variante: 'principal' },
}

/*
 * Conteo de un lote: adultos, comparados con el censo, y corderos si se
 * cuentan en él.
 * - entrada: lo escrito sin guardar (ver borrador.js), o null.
 * - vigente: lo guardado hoy, o null.
 * - esperadosCenso: adultos activos del lote ahora mismo.
 * - idAdultos: id del campo de adultos, para poder llevar el foco a él.
 * - dia: hoy, para avisar si lo escrito es de otro día.
 */
function TarjetaConteo({
  lote,
  entrada,
  vigente,
  esperadosCenso,
  idAdultos,
  dia,
  error,
  alCambiar,
  alDeshacer,
}) {
  let estado = 'sin-contar'
  if (entrada) estado = 'sin-guardar'
  else if (vigente) estado = 'guardado'

  const { texto, icono: Icono, variante } = ESTADOS[estado]
  const { adultos = null, corderos = null } = entrada ?? vigente ?? {}

  // Lo guardado se compara con el censo de cuando se contó
  let esperados = esperadosCenso
  if (entrada) esperados = esperadosDe(entrada, esperadosCenso)
  else if (vigente) esperados = vigente.adultos_esperados

  // También si ya no se cuentan, pero están contados: si no, se sumarían en
  // los totales sin verse
  const conCorderos = lote.cuenta_corderos || corderos !== null

  return (
    <Tarjeta
      role="group"
      aria-label={lote.nombre}
      className={`tarjeta-conteo tarjeta-conteo--${estado}`}
    >
      <div>
        <div className="tarjeta-conteo__cabecera">
          <h2 className="tarjeta-conteo__nombre">{lote.nombre}</h2>
          <Etiqueta variante={variante}>
            <Icono size={16} aria-hidden="true" />
            {texto}
          </Etiqueta>
        </div>
        {vigente && (
          <p className="tarjeta-conteo__detalle">
            {/* Si se está cambiando, lo guardado sigue a la vista */}
            {entrada && `Guardado: ${textoContado(vigente)} · `}
            {vigente.creado_por?.nombre ?? 'Sin autor'},{' '}
            {formatearHora(vigente.contado_el)}
          </p>
        )}
        {entrada && entrada.fecha !== dia && (
          <p className="tarjeta-conteo__detalle">
            Es del {formatearFecha(entrada.fecha)}: se guardará en ese día.
          </p>
        )}
      </div>

      <div className="tarjeta-conteo__bloque">
        <CampoNumero
          id={idAdultos}
          etiqueta="Adultos"
          de={lote.nombre}
          valor={adultos}
          alCambiar={(numero) => alCambiar({ adultos: numero })}
          error={error}
        />
        <div className="tarjeta-conteo__comparacion">
          <span>
            {esperados === esperadosCenso
              ? `Censo: ${esperados}`
              : `Censo al contar: ${esperados} · Ahora: ${esperadosCenso}`}
          </span>
          {adultos !== null && (
            <ResultadoConteo diferencia={adultos - esperados} />
          )}
        </div>
        <Boton
          variante="secundario"
          icono={CheckCheck}
          bloque
          onClick={() => alCambiar({ adultos: esperadosCenso })}
        >
          Están todos ({esperadosCenso}){' '}
          <span className="solo-lectores">en {lote.nombre}</span>
        </Boton>
      </div>

      {conCorderos && (
        <div className="tarjeta-conteo__bloque">
          <CampoNumero
            etiqueta="Corderos"
            de={lote.nombre}
            valor={corderos}
            alCambiar={(numero) => alCambiar({ corderos: numero })}
          />
          <div className="tarjeta-conteo__comparacion">
            <span>
              {corderos === null && adultos !== null
                ? 'Corderos sin contar'
                : 'Sin comparar'}
            </span>
          </div>
        </div>
      )}

      {entrada && (
        <Boton variante="secundario" icono={Undo2} bloque onClick={alDeshacer}>
          Deshacer{' '}
          <span className="solo-lectores">lo escrito en {lote.nombre}</span>
        </Boton>
      )}
    </Tarjeta>
  )
}

export default TarjetaConteo
