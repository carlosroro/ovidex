import { useState } from 'react'
import { moverAnimales } from '../api/lotes.js'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import GrupoOpciones from '../componentes/GrupoOpciones.jsx'
import MenuInferior from '../componentes/MenuInferior.jsx'
import { nuevoUuid } from '../utilidades/uuid.js'
import { useLotes } from './contexto.js'
import './HojaMoverLote.css'

// Valor de la opción "Sacar de su lote" (los lotes usan su UUID)
const SACAR = 'sacar'

// Lo mismo que admite la API en una sola operación
const MAXIMO_ANIMALES = 500

const animales = (n) => `${n} ${n === 1 ? 'animal' : 'animales'}`

/*
 * Mensaje para el usuario a partir de un error de la API. Si el servidor
 * explica el motivo en un campo (por ejemplo, "No se puede asignar un animal
 * a un lote archivado."), se muestra ese.
 */
function textoError(error) {
  if (error.tipo === 'red') {
    return 'No se puede conectar con el servidor. Ningún animal ha cambiado de lote. Comprueba la conexión y vuelve a intentarlo.'
  }
  const errores = Object.values(error.datos?.errors ?? {}).flat()
  return errores[0] ?? error.message
}

// ¿El servidor dice que esta operación ya estaba aplicada?
const yaAplicada = (error) =>
  error.tipo === 'http' &&
  error.estado === 422 &&
  Boolean(error.datos?.errors?.operacion_id)

/*
 * Hoja inferior para mover los animales seleccionados a un lote (o sacarlos
 * del suyo). Se elige el destino y se confirma con un segundo botón: dos
 * toques, para no mover a un lote por un toque equivocado.
 *
 * - abierto, alCerrar: como en MenuInferior.
 * - ids: animales seleccionados.
 * - ocultos: cuántos de ellos no se ven con los filtros actuales; se avisa
 *   antes de confirmar, para que nada se mueva sin que se sepa.
 * - alTerminar({ animales, movidos, nombreLote }): la operación se ha hecho.
 *   nombreLote es null al sacar de su lote. Si el servidor dice que la
 *   operación ya estaba aplicada, llega { yaAplicada: true }.
 *
 * IDENTIFICADOR DE LA OPERACIÓN: se genera al confirmar y se guarda. Si la
 * petición falla (por ejemplo, se corta la red sin saber si el servidor llegó
 * a guardarla), al reintentar la MISMA operación (mismo destino y mismos
 * animales) se reutiliza: el servidor no la aplica dos veces y responde que
 * ya estaba hecha. Si se cambia el destino o la selección, es otra operación
 * y lleva un identificador nuevo.
 */
function HojaMoverLote({ abierto, alCerrar, ids, ocultos, alTerminar }) {
  const { lotes } = useLotes()
  const [destino, setDestino] = useState('')
  const [enviando, setEnviando] = useState(false)
  const [error, setError] = useState(null)
  // { clave, operacionId } de la última operación que no terminó bien
  const [pendiente, setPendiente] = useState(null)

  const activos = lotes.filter((lote) => lote.estado === 'activo')
  const opciones = [
    ...activos.map((lote) => ({ valor: lote.id, texto: lote.nombre })),
    { valor: SACAR, texto: 'Sacar de su lote' },
  ]
  // Si el lote elegido deja de estar entre los activos, no hay destino
  const elegido = opciones.some((o) => o.valor === destino) ? destino : ''

  const cantidad = ids.length
  const demasiados = cantidad > MAXIMO_ANIMALES
  const textoBoton = enviando
    ? 'Moviendo…'
    : elegido === SACAR
      ? `Sacar ${animales(cantidad)} de su lote`
      : `Mover ${animales(cantidad)}`

  function cerrar() {
    if (enviando) return
    setError(null)
    alCerrar()
  }

  async function mover() {
    const loteId = elegido === SACAR ? null : elegido
    const clave = `${elegido}|${[...ids].sort().join(',')}`
    const operacionId =
      pendiente?.clave === clave ? pendiente.operacionId : nuevoUuid()

    setPendiente({ clave, operacionId })
    setEnviando(true)
    setError(null)

    try {
      const respuesta = await moverAnimales({
        operacionId,
        animales: ids,
        loteId,
      })
      setPendiente(null)
      alTerminar({
        animales: respuesta.animales,
        movidos: respuesta.movidos,
        nombreLote: activos.find((lote) => lote.id === loteId)?.nombre ?? null,
      })
    } catch (fallo) {
      if (yaAplicada(fallo)) {
        setPendiente(null)
        alTerminar({ yaAplicada: true })
      } else {
        setError(textoError(fallo))
      }
    } finally {
      setEnviando(false)
    }
  }

  return (
    <MenuInferior abierto={abierto} alCerrar={cerrar} titulo="Mover a lote">
      <div className="hoja-mover">
        {ocultos > 0 && (
          <Aviso variante="aviso" role="note">
            De los {animales(cantidad)} seleccionados,{' '}
            {ocultos === 1
              ? '1 no se ve con la búsqueda y los filtros actuales. También se moverá.'
              : `${ocultos} no se ven con la búsqueda y los filtros actuales. También se moverán.`}
          </Aviso>
        )}

        {demasiados && (
          <Aviso variante="aviso" role="note">
            Se pueden mover como máximo {MAXIMO_ANIMALES} animales a la vez.
            Quita algunos de la selección.
          </Aviso>
        )}

        <GrupoOpciones
          leyenda="Destino"
          variante="vertical"
          opciones={opciones}
          valor={elegido}
          alCambiar={setDestino}
        />

        {error && <Aviso variante="error">{error}</Aviso>}

        <Boton
          bloque
          onClick={mover}
          disabled={!elegido || enviando || demasiados || cantidad === 0}
        >
          {textoBoton}
        </Boton>
      </div>
    </MenuInferior>
  )
}

export default HojaMoverLote
