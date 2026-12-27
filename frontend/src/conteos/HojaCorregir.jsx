import { useRef, useState } from 'react'
import { CalendarDays, Save } from 'lucide-react'
import { guardarConteos } from '../api/conteos.js'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CampoNumero from '../componentes/CampoNumero.jsx'
import MenuInferior from '../componentes/MenuInferior.jsx'
import {
  fechaDeHoy,
  formatearFecha,
  formatearFechaConDia,
  textoHace,
} from '../utilidades/fechas.js'
import { cambiarEntrada, conteoParaEnviar, esperadosDe } from './borrador.js'
import ResultadoConteo from './ResultadoConteo.jsx'
import { textoContado } from './textos.js'

import './HojaCorregir.css'

/*
 * Hoja inferior para corregir un conteo del historial. El día que se corrige
 * se ve arriba, destacado, y también en el botón de guardar.
 *
 * Corregir no cambia el conteo: guarda otro del mismo día, que pasa a valer.
 * El anterior queda entre los sustituidos.
 *
 * - conteo: el que se corrige (el que vale en su lote y día).
 * - conCorderos: si se muestra el campo de corderos.
 * - esperadosCenso: adultos del lote en el censo de ahora. Solo se usa si el
 *   conteo es de hoy; uno pasado se compara siempre con los de aquel día.
 * - alCerrar({ quizaGuardado }): se cierra sin confirmar que se ha guardado.
 *   quizaGuardado: se intentó, y no se sabe si llegó al servidor.
 * - alGuardar({ loteId, enviado, vigente, valeOtro }): se ha guardado.
 *
 * Se monta al abrirla y se desmonta al cerrarla: así empieza siempre con lo
 * guardado.
 */
function HojaCorregir({
  conteo,
  conCorderos,
  esperadosCenso,
  alCerrar,
  alGuardar,
}) {
  // Lo escrito, con las mismas reglas que en la pantalla de conteo (UUID,
  // hora y reenvío sin duplicar). null: igual que lo guardado.
  const [entrada, setEntrada] = useState(null)
  const [errorAdultos, setErrorAdultos] = useState(null)
  const [error, setError] = useState(null)
  const [guardando, setGuardando] = useState(false)
  // Un segundo toque puede llegar antes de que el botón se desactive
  const enCurso = useRef(false)

  const { lote, fecha } = conteo
  const esHoy = fecha === fechaDeHoy()
  const { adultos, corderos } = entrada ?? conteo

  const esperadosDelDia = esHoy ? esperadosCenso : conteo.adultos_esperados
  const esperados = entrada
    ? esperadosDe(entrada, esperadosDelDia)
    : conteo.adultos_esperados

  function cambiar(cambios) {
    setErrorAdultos(null)
    setError(null)
    setEntrada((anterior) => cambiarEntrada(anterior, cambios, conteo))
  }

  function cerrar() {
    if (enCurso.current) return
    alCerrar({ quizaGuardado: Boolean(entrada?.envio) })
  }

  async function guardar() {
    if (enCurso.current) return
    if (adultos === null) {
      setErrorAdultos('Escribe el número de adultos')
      return
    }

    const enviado = conteoParaEnviar(lote.id, entrada, {
      esperadosCenso: esperadosDelDia,
      lotesPrevistos: conteo.lotes_previstos,
    })
    // Se apunta antes de enviarlo: si no llega la respuesta, el reintento
    // manda exactamente lo mismo
    setEntrada({ ...entrada, envio: enviado })
    setErrorAdultos(null)
    setError(null)
    setGuardando(true)
    enCurso.current = true

    try {
      const [vigente] = await guardarConteos([enviado])
      alGuardar({
        loteId: lote.id,
        enviado,
        vigente,
        valeOtro: vigente.id !== enviado.id,
      })
    } catch (fallo) {
      setError(textoError(fallo))
    } finally {
      enCurso.current = false
      setGuardando(false)
    }
  }

  let textoBoton = `Guardar en el ${formatearFecha(fecha)}`
  if (guardando) textoBoton = 'Guardando…'
  else if (!entrada) textoBoton = 'Sin cambios'

  return (
    <MenuInferior abierto alCerrar={cerrar} titulo={`Corregir ${lote.nombre}`}>
      <div className="hoja-corregir">
        <p className="hoja-corregir__dia">
          <CalendarDays size={28} aria-hidden="true" />
          <span>
            Conteo del día · {textoHace(fecha)}{' '}
            <strong className="hoja-corregir__fecha">
              {formatearFechaConDia(fecha)}
            </strong>
          </span>
        </p>

        <p>Guardado ahora: {textoContado(conteo)}</p>

        <div>
          <CampoNumero
            etiqueta="Adultos"
            de={lote.nombre}
            valor={adultos}
            alCambiar={(numero) => cambiar({ adultos: numero })}
            error={errorAdultos}
          />
          <div className="hoja-corregir__comparacion">
            <span>
              {esHoy ? 'Censo' : 'Censo de aquel día'}: {esperados}
            </span>
            {adultos !== null && (
              <ResultadoConteo diferencia={adultos - esperados} />
            )}
          </div>
        </div>

        {conCorderos && (
          <CampoNumero
            etiqueta="Corderos"
            de={lote.nombre}
            valor={corderos}
            alCambiar={(numero) => cambiar({ corderos: numero })}
          />
        )}

        {error && (
          <Aviso variante="error" titulo="No se ha podido guardar">
            {error}
          </Aviso>
        )}

        <Boton
          icono={Save}
          bloque
          onClick={guardar}
          disabled={!entrada || guardando}
        >
          {textoBoton}
        </Boton>
        <Boton
          variante="secundario"
          bloque
          onClick={cerrar}
          disabled={guardando}
        >
          Cancelar
        </Boton>
      </div>
    </MenuInferior>
  )
}

/* Si el servidor explica el motivo (422), se muestra ese. */
function textoError(error) {
  if (error.tipo === 'red') {
    return 'No se puede conectar con el servidor. Lo escrito sigue aquí: comprueba la wifi y que el servidor está encendido, y vuelve a pulsar Guardar.'
  }
  if (error.estado === 422) {
    return Object.values(error.datos?.errors ?? {}).flat()[0] ?? error.message
  }
  return 'El servidor ha dado un error. Lo escrito sigue aquí: vuelve a pulsar Guardar.'
}

export default HojaCorregir
