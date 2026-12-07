import { useEffect, useMemo, useRef, useState } from 'react'
import {
  Camera,
  List,
  ListChecks,
  Plus,
  RefreshCw,
  SearchX,
} from 'lucide-react'
import { useSearchParams } from 'react-router'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import CampoBusqueda from '../componentes/CampoBusqueda.jsx'
import CampoSeleccion from '../componentes/CampoSeleccion.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import GrupoOpciones from '../componentes/GrupoOpciones.jsx'
import PestanasRebano from '../componentes/PestanasRebano.jsx'
import { useCenso } from '../censo/contexto.js'
import {
  filtrarAnimales,
  LOTE_SIN,
  LOTE_TODOS,
} from '../censo/filtrarAnimales.js'
import { animalesSinFotos } from '../censo/fotosPendientes.js'
import TarjetaAnimal from '../censo/TarjetaAnimal.jsx'
import BarraSeleccion from '../lotes/BarraSeleccion.jsx'
import { useLotes } from '../lotes/contexto.js'
import HojaMoverLote from '../lotes/HojaMoverLote.jsx'
import './Rebano.css'

const OPCIONES_SEXO = [
  { valor: 'todos', texto: 'Todos' },
  { valor: 'hembra', texto: 'Hembras' },
  { valor: 'macho', texto: 'Machos' },
]

const OPCIONES_ESTADO = [
  { valor: 'activa', texto: 'Activas' },
  { valor: 'baja', texto: 'Bajas' },
  { valor: 'todos', texto: 'Todas' },
]

// Valor de cada filtro cuando no aparece en la dirección
const POR_DEFECTO = {
  buscar: '',
  sexo: 'todos',
  estado: 'activa',
  lote: LOTE_TODOS,
}

// Tarjetas que se pintan de cada vez (ver "Ver más")
const TRAMO = 100

const esOpcion = (opciones, valor) => opciones.some((o) => o.valor === valor)

/*
 * Lee la búsqueda y los filtros de la dirección (/rebano?buscar=47&sexo=macho).
 * Un valor desconocido se cambia por el de por defecto.
 */
function leerFiltros(parametros) {
  const sexo = parametros.get('sexo')
  const estado = parametros.get('estado')

  return {
    buscar: parametros.get('buscar') ?? POR_DEFECTO.buscar,
    sexo: esOpcion(OPCIONES_SEXO, sexo) ? sexo : POR_DEFECTO.sexo,
    estado: esOpcion(OPCIONES_ESTADO, estado) ? estado : POR_DEFECTO.estado,
  }
}

/*
 * Lote elegido en la dirección (/rebano?lote=<id> o ?lote=sin).
 * Un lote que no existe se trata como "todos". Mientras la lista de lotes no
 * ha llegado no se puede saber si existe: se deja tal cual, para no perder
 * el lote al venir desde su pantalla o al recargar.
 */
function leerLote(valor, lotes, lotesListos) {
  if (!valor || valor === LOTE_TODOS) return LOTE_TODOS
  if (valor === LOTE_SIN) return LOTE_SIN
  if (!lotesListos) return valor
  return lotes.some((lote) => lote.id === valor) ? valor : LOTE_TODOS
}

/*
 * Opciones del desplegable "Lote": todos, sin lote, los activos y, si hay,
 * los archivados en su propio grupo. La lista ya viene ordenada por nombre.
 */
function opcionesLote(lotes, elegido) {
  const opcion = (lote) => ({ valor: lote.id, texto: lote.nombre })
  const activos = lotes.filter((lote) => lote.estado === 'activo')
  const archivados = lotes.filter((lote) => lote.estado === 'archivado')

  const opciones = [
    { valor: LOTE_TODOS, texto: 'Todos los lotes' },
    { valor: LOTE_SIN, texto: 'Sin lote' },
    ...activos.map(opcion),
  ]
  if (archivados.length > 0) {
    opciones.push({ grupo: 'Archivados', opciones: archivados.map(opcion) })
  }

  // Lote de la dirección cuando la lista aún no ha llegado: una opción
  // provisional para que el desplegable no diga "Todos los lotes"
  const conocido = [LOTE_TODOS, LOTE_SIN].includes(elegido)
  if (!conocido && !lotes.some((lote) => lote.id === elegido)) {
    opciones.push({ valor: elegido, texto: 'Cargando lotes…' })
  }

  return opciones
}

const textoAnimales = (n) => `${n} ${n === 1 ? 'animal' : 'animales'}`

/*
 * Aviso tras mover: "3 animales movidos a Lote A", "1 animal sacado de su
 * lote"… "movidos" es lo que dice el servidor: no cuenta los que ya
 * estaban en ese lote.
 */
function textoMovimiento({ movidos, nombreLote }) {
  if (movidos === 0) {
    return nombreLote
      ? `Ningún animal ha cambiado: ya estaban en ${nombreLote}`
      : 'Ningún animal ha cambiado: ya estaban sin lote'
  }
  const plural = movidos !== 1
  return nombreLote
    ? `${textoAnimales(movidos)} ${plural ? 'movidos' : 'movido'} a ${nombreLote}`
    : `${textoAnimales(movidos)} ${plural ? 'sacados' : 'sacado'} de su lote`
}

const textoTotal = (n) => `${n} ${n === 1 ? 'animal' : 'animales'}`

/*
 * Pantalla Rebaño: lista del censo con buscador y filtros.
 *
 * - La lista sale de useCenso() (todo el censo en memoria) y se filtra en el
 *   navegador a cada tecla, sin pedir nada al servidor.
 * - La búsqueda y los filtros viven en la dirección: al volver de una ficha
 *   con el botón atrás, o al recargar, la lista sigue igual.
 * - Modo Seleccionar: las tarjetas pasan a ser casillas para mover varios
 *   animales de lote a la vez. La selección es un conjunto (Set) de ids en
 *   el estado de la pantalla, y se conserva al buscar o cambiar filtros.
 */
function Rebano() {
  const { animales, estado, recargar, guardarEnCenso } = useCenso()
  const [parametros, setParametros] = useSearchParams()
  const { buscar, sexo, estado: filtroEstado } = leerFiltros(parametros)
  const { lotes, estado: estadoLotes, recargar: recargarLotes } = useLotes()
  const lote = leerLote(parametros.get('lote'), lotes, estadoLotes === 'listo')

  // Al entrar, se piden el censo y los lotes: la primera vez con
  // "Cargando…" y las siguientes en segundo plano (la lista se ve al momento)
  useEffect(() => {
    recargar()
  }, [recargar])

  useEffect(() => {
    recargarLotes()
  }, [recargarLotes])

  // Modo Seleccionar: null fuera del modo; dentro, un Set con los ids
  const [seleccion, setSeleccion] = useState(null)
  const seleccionando = seleccion !== null
  const [hojaAbierta, setHojaAbierta] = useState(false)
  // Texto del aviso tras mover animales
  const [resultado, setResultado] = useState(null)

  // Al salir del modo, la barra (donde estaba el foco) desaparece: el foco
  // se lleva al botón "Seleccionar", para no dejarlo perdido en la página
  const botonSeleccionar = useRef(null)
  const estabaSeleccionando = useRef(false)
  useEffect(() => {
    if (estabaSeleccionando.current && !seleccionando) {
      botonSeleccionar.current?.focus()
    }
    estabaSeleccionando.current = seleccionando
  }, [seleccionando])

  // Nombre de cada lote por su id, para la etiqueta de las tarjetas
  const nombresLotes = useMemo(
    () => new Map(lotes.map((l) => [l.id, l.nombre])),
    [lotes],
  )

  // Cambia un filtro en la dirección. "replace": escribir en el buscador no
  // llena el historial (el botón atrás no va letra a letra).
  function cambiarFiltro(nombre, valor) {
    setParametros(
      (actuales) => {
        const nuevos = new URLSearchParams(actuales)
        if (valor === POR_DEFECTO[nombre]) nuevos.delete(nombre)
        else nuevos.set(nombre, valor)
        return nuevos
      },
      { replace: true },
    )
  }

  // useMemo: solo se vuelve a filtrar si cambia la lista o algún filtro
  const resultados = useMemo(
    () =>
      filtrarAnimales(animales, { buscar, sexo, estado: filtroEstado, lote }),
    [animales, buscar, sexo, filtroEstado, lote],
  )

  // Cuántas tarjetas se pintan. Al cambiar la búsqueda o un filtro, se
  // vuelve al primer tramo. La "clave" resume los filtros: si ya no es la
  // misma, el tramo se reinicia aquí mismo, durante el pintado (React lo
  // permite y así no se ve ni un instante la cantidad anterior).
  const clave = `${buscar}|${sexo}|${filtroEstado}|${lote}`
  const [tramo, setTramo] = useState({ clave, cantidad: TRAMO })
  if (tramo.clave !== clave) setTramo({ clave, cantidad: TRAMO })
  const cantidad = tramo.clave === clave ? tramo.cantidad : TRAMO
  const visibles = resultados.slice(0, cantidad)
  const quedan = resultados.length - visibles.length

  const listo = estado === 'listo'

  // Ids de los activos que cumplen la búsqueda y los filtros (también los
  // que aún no se han pintado por el tramo): los que marca "Seleccionar todos"
  const activosFiltrados = useMemo(
    () => resultados.filter((a) => a.estado === 'activa').map((a) => a.id),
    [resultados],
  )

  // Seleccionados que no se ven con la búsqueda y los filtros actuales
  const ocultos = useMemo(() => {
    if (!seleccion) return 0
    const queSeVen = new Set(resultados.map((a) => a.id))
    return [...seleccion].filter((id) => !queSeVen.has(id)).length
  }, [seleccion, resultados])

  function empezarSeleccion() {
    setResultado(null)
    setSeleccion(new Set())
  }

  function salirDeSeleccion() {
    setHojaAbierta(false)
    setSeleccion(null)
  }

  function alternar(id) {
    setSeleccion((actual) => {
      const nueva = new Set(actual)
      if (nueva.has(id)) nueva.delete(id)
      else nueva.add(id)
      return nueva
    })
  }

  // Añade a la selección todos los activos filtrados (no quita ninguno)
  function seleccionarTodos() {
    setSeleccion((actual) => new Set([...actual, ...activosFiltrados]))
  }

  // La hoja ha terminado de mover: se actualiza el censo con los animales
  // que devuelve el servidor (sin descargarlo entero), se sale del modo y
  // se avisa del resultado
  function alTerminarMovimiento(fin) {
    if (fin.yaAplicada) {
      // Un reintento de una operación que el servidor ya había guardado:
      // no hay animales en la respuesta, así que se recarga el censo
      recargar()
      setResultado('El movimiento ya se había guardado. La lista está al día.')
    } else {
      guardarEnCenso(fin.animales)
      setResultado(textoMovimiento(fin))
    }
    salirDeSeleccion()
  }

  // Animales activos a los que les falta alguna foto de identificación
  const sinFotos = useMemo(() => animalesSinFotos(animales), [animales])

  return (
    <>
      <CabeceraPantalla
        titulo="Rebaño"
        subtitulo={listo ? textoTotal(resultados.length) : undefined}
        accion={
          <Boton to="/rebano/nuevo" icono={Plus}>
            Alta
          </Boton>
        }
      />

      <PestanasRebano />

      {/* Atajo para completar las fotos de identificación sobre el terreno.
          El número es de todo el censo, sin la búsqueda ni los filtros. */}
      {listo && sinFotos.length > 0 && (
        <Boton
          variante="secundario"
          icono={Camera}
          to="/rebano/sin-fotos"
          bloque
        >
          Ovejas sin fotos ({sinFotos.length})
        </Boton>
      )}

      <div className="rebano__controles">
        <CampoBusqueda
          etiqueta="Buscar por crotal o nombre"
          placeholder="Crotal o nombre"
          valor={buscar}
          alCambiar={(texto) => cambiarFiltro('buscar', texto)}
          cambioTeclado
        />
        <div className="rebano__filtros">
          <GrupoOpciones
            leyenda="Sexo"
            opciones={OPCIONES_SEXO}
            valor={sexo}
            alCambiar={(valor) => cambiarFiltro('sexo', valor)}
          />
          <GrupoOpciones
            leyenda="Estado"
            opciones={OPCIONES_ESTADO}
            valor={filtroEstado}
            alCambiar={(valor) => cambiarFiltro('estado', valor)}
          />
        </div>
        <CampoSeleccion
          etiqueta="Lote"
          opciones={opcionesLote(lotes, lote)}
          value={lote}
          onChange={(evento) => cambiarFiltro('lote', evento.target.value)}
        />
      </div>

      {/* Anuncia al lector de pantalla cuántos resultados hay al buscar */}
      {listo && (
        <p className="solo-lectores" role="status">
          {textoTotal(resultados.length)}
        </p>
      )}

      {(estado === 'inicial' || estado === 'cargando') && (
        <p role="status" className="rebano__cargando">
          Cargando el rebaño…
        </p>
      )}

      {estado === 'error' && (
        <div className="rebano__error">
          <Aviso variante="error" titulo="No se puede cargar el rebaño">
            Comprueba que estás en la wifi de casa y que el servidor está
            encendido.
          </Aviso>
          <Boton
            variante="secundario"
            icono={RefreshCw}
            bloque
            onClick={recargar}
          >
            Reintentar
          </Boton>
        </div>
      )}

      {listo && animales.length === 0 && (
        <div className="rebano__vacio">
          <EstadoVacio icono={List} titulo="Todavía no hay animales">
            Da de alta el primer animal para empezar el censo.
          </EstadoVacio>
          <Boton to="/rebano/nuevo" icono={Plus} bloque>
            Dar de alta
          </Boton>
        </div>
      )}

      {listo && animales.length > 0 && resultados.length === 0 && (
        <EstadoVacio
          icono={SearchX}
          titulo="Ningún animal coincide con la búsqueda"
        >
          Prueba con otros dígitos o cambia los filtros.
        </EstadoVacio>
      )}

      {resultado && <Aviso variante="correcto">{resultado}</Aviso>}

      {listo && animales.length > 0 && (
        <div className="rebano__seleccion">
          {seleccionando ? (
            <>
              <Boton
                variante="secundario"
                onClick={seleccionarTodos}
                disabled={activosFiltrados.length === 0}
              >
                Seleccionar todos ({activosFiltrados.length})
              </Boton>
              {seleccion.size > 0 && (
                <Boton
                  variante="secundario"
                  onClick={() => setSeleccion(new Set())}
                >
                  Quitar selección
                </Boton>
              )}
            </>
          ) : (
            <Boton
              ref={botonSeleccionar}
              variante="secundario"
              icono={ListChecks}
              onClick={empezarSeleccion}
            >
              Seleccionar
            </Boton>
          )}
        </div>
      )}

      {listo && visibles.length > 0 && (
        <>
          <ul className="rebano__lista">
            {visibles.map((animal) => (
              <li key={animal.id}>
                {/* La ficha recibe la búsqueda para que "Rebaño" vuelva a ella */}
                <TarjetaAnimal
                  animal={animal}
                  estadoNavegacion={{ busquedaRebano: parametros.toString() }}
                  nombreLote={nombresLotes.get(animal.lote_id)}
                  casilla={
                    seleccionando
                      ? {
                          marcada: seleccion.has(animal.id),
                          desactivada: animal.estado !== 'activa',
                          alCambiar: () => alternar(animal.id),
                        }
                      : undefined
                  }
                />
              </li>
            ))}
          </ul>

          {quedan > 0 && (
            <Boton
              variante="secundario"
              bloque
              onClick={() => setTramo({ clave, cantidad: cantidad + TRAMO })}
            >
              Ver más ({quedan} {quedan === 1 ? 'animal más' : 'animales más'})
            </Boton>
          )}
        </>
      )}

      {seleccionando && (
        <>
          {/* Hueco al final de la lista para que la barra fija no tape la
              última tarjeta */}
          <div className="rebano__hueco-seleccion" aria-hidden="true" />
          <BarraSeleccion
            cantidad={seleccion.size}
            ocultos={ocultos}
            alMover={() => setHojaAbierta(true)}
            alCancelar={salirDeSeleccion}
          />
          <HojaMoverLote
            abierto={hojaAbierta}
            alCerrar={() => setHojaAbierta(false)}
            ids={[...seleccion]}
            ocultos={ocultos}
            alTerminar={alTerminarMovimiento}
          />
        </>
      )}
    </>
  )
}

export default Rebano
