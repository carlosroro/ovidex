import { useEffect, useMemo, useRef } from 'react'
import { Package, Plus, RefreshCw, SearchX } from 'lucide-react'
import { useSearchParams } from 'react-router'
import Aviso from '../componentes/Aviso.jsx'
import Boton from '../componentes/Boton.jsx'
import CabeceraPantalla from '../componentes/CabeceraPantalla.jsx'
import CampoBusqueda from '../componentes/CampoBusqueda.jsx'
import CampoSeleccion from '../componentes/CampoSeleccion.jsx'
import EstadoVacio from '../componentes/EstadoVacio.jsx'
import PestanasAlmacen from '../componentes/PestanasAlmacen.jsx'
import { useMaterial } from '../material/contexto.js'
import {
  filtrarMateriales,
  hayFiltros,
  ubicacionesDe,
} from '../material/filtrarMateriales.js'
import TarjetaMaterial from '../material/TarjetaMaterial.jsx'
import ValorInventario from '../material/ValorInventario.jsx'
import { juntarEstados } from '../utilidades/estados.js'
import { mismoTexto } from '../utilidades/texto.js'
import './ListaMaterial.css'

const OPCIONES_MOSTRAR = [
  { valor: '', texto: 'En uso' },
  { valor: 'archivados', texto: 'Archivados' },
]

/*
 * Categoría o estado elegido en la dirección (/almacen?categoria=comederos).
 * Uno que la API no ofrece es "sin filtro" ('').
 */
const leerOpcion = (valor, opciones) =>
  opciones.some((opcion) => opcion.valor === valor) ? valor : ''

const conTodas = (texto, opciones) => [{ valor: '', texto }, ...opciones]

const textoTotal = (n) => `${n} ${n === 1 ? 'material' : 'materiales'}`

/*
 * Pestaña "Material" del Almacén (/almacen): valor del inventario y lista del
 * material, con buscador y filtros.
 *
 * - La lista sale de useMaterial() (toda en memoria) y se filtra en el
 *   navegador, sin pedir nada al servidor.
 * - La búsqueda y los filtros viven en la dirección: al volver de una ficha,
 *   o al recargar, la lista sigue igual.
 * - El valor se calcula con lo que se ve, así que siempre cuadra con la lista.
 */
function ListaMaterial() {
  const {
    materiales,
    estado: estadoLista,
    opciones,
    estadoOpciones,
    recargar,
  } = useMaterial()
  // La lista y las opciones (categorías y estados) llegan por separado. Se
  // espera a las dos: sin las opciones no hay filtros ni textos que mostrar
  const estado = juntarEstados(estadoLista, estadoOpciones)
  const [parametros, setParametros] = useSearchParams()
  const titulo = useRef(null)

  // Al entrar se pide la lista: la primera vez con "Cargando…" y las
  // siguientes en segundo plano
  useEffect(() => {
    recargar()
  }, [recargar])

  const ubicaciones = useMemo(() => ubicacionesDe(materiales), [materiales])

  const buscar = parametros.get('buscar') ?? ''
  const categoria = leerOpcion(parametros.get('categoria'), opciones.categorias)
  const estadoMaterial = leerOpcion(parametros.get('estado'), opciones.estados)
  // Se usa la ubicación tal como está en la lista: es la que tiene opción
  const ubicacion =
    ubicaciones.find((una) =>
      mismoTexto(una, parametros.get('ubicacion') ?? ''),
    ) ?? ''
  const archivados = parametros.get('mostrar') === 'archivados'
  const filtrado = hayFiltros({
    buscar,
    categoria,
    ubicacion,
    estado: estadoMaterial,
  })

  // useMemo: solo se vuelve a filtrar si cambia la lista o algún filtro
  const resultados = useMemo(
    () =>
      filtrarMateriales(materiales, {
        buscar,
        categoria,
        ubicacion,
        estado: estadoMaterial,
        archivados,
      }),
    [materiales, buscar, categoria, ubicacion, estadoMaterial, archivados],
  )

  // Cambia un filtro en la dirección; '' lo quita. "replace": escribir en el
  // buscador no llena el historial (el botón atrás no va letra a letra).
  function cambiarFiltro(nombre, valor) {
    setParametros(
      (actuales) => {
        const nuevos = new URLSearchParams(actuales)
        if (valor) nuevos.set(nombre, valor)
        else nuevos.delete(nombre)
        return nuevos
      },
      { replace: true },
    )
  }

  // El botón desaparece al pulsarlo: el foco pasa al título de la lista, para
  // no dejarlo perdido (al buscador no: abriría el teclado del móvil)
  function quitarFiltros() {
    setParametros({}, { replace: true })
    titulo.current?.focus()
  }

  // La ficha y el formulario reciben la búsqueda, para poder volver a ella
  const estadoNavegacion = { busquedaMaterial: parametros.toString() }

  const listo = estado === 'listo'

  return (
    <>
      <CabeceraPantalla titulo="Almacén" />

      <PestanasAlmacen />

      {estado === 'cargando' && (
        <p role="status" className="lista-material__cargando">
          Cargando el material…
        </p>
      )}

      {estado === 'error' && (
        <div className="lista-material__bloque">
          <Aviso variante="error" titulo="No se puede cargar el material">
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

      {listo && materiales.length === 0 && (
        <div className="lista-material__bloque">
          <EstadoVacio icono={Package} titulo="Todavía no hay material">
            Añade el primero para empezar el inventario.
          </EstadoVacio>
          <Boton to="/almacen/material/nuevo" icono={Plus} bloque>
            Nuevo material
          </Boton>
        </div>
      )}

      {listo && materiales.length > 0 && (
        <>
          <Boton
            to="/almacen/material/nuevo"
            state={estadoNavegacion}
            icono={Plus}
            bloque
          >
            Nuevo material
          </Boton>

          <ValorInventario
            materiales={resultados}
            categorias={opciones.categorias}
            filtrado={filtrado}
            archivados={archivados}
          />

          <section
            className="lista-material__bloque"
            aria-labelledby="titulo-inventario"
          >
            <div className="lista-material__cabecera">
              <h2 id="titulo-inventario" ref={titulo} tabIndex={-1}>
                Inventario
              </h2>
              {/* El lector de pantalla lo anuncia al buscar o filtrar */}
              <p role="status" className="lista-material__total">
                {textoTotal(resultados.length)}
              </p>
            </div>

            <CampoBusqueda
              etiqueta="Buscar material por nombre"
              placeholder="Buscar por nombre"
              valor={buscar}
              alCambiar={(texto) => cambiarFiltro('buscar', texto)}
            />

            <div className="lista-material__filtros">
              <CampoSeleccion
                etiqueta="Categoría"
                opciones={conTodas('Todas', opciones.categorias)}
                value={categoria}
                onChange={(e) => cambiarFiltro('categoria', e.target.value)}
              />
              <CampoSeleccion
                etiqueta="Ubicación"
                opciones={conTodas(
                  'Todas',
                  ubicaciones.map((una) => ({ valor: una, texto: una })),
                )}
                value={ubicacion}
                onChange={(e) => cambiarFiltro('ubicacion', e.target.value)}
              />
              <CampoSeleccion
                etiqueta="Estado"
                opciones={conTodas('Todos', opciones.estados)}
                value={estadoMaterial}
                onChange={(e) => cambiarFiltro('estado', e.target.value)}
              />
              <CampoSeleccion
                etiqueta="Mostrar"
                opciones={OPCIONES_MOSTRAR}
                value={archivados ? 'archivados' : ''}
                onChange={(e) => cambiarFiltro('mostrar', e.target.value)}
              />
            </div>

            {resultados.length === 0 && (
              <>
                <SinResultados filtrado={filtrado} archivados={archivados} />
                {(filtrado || archivados) && (
                  <Boton variante="secundario" bloque onClick={quitarFiltros}>
                    Quitar filtros
                  </Boton>
                )}
              </>
            )}

            {resultados.length > 0 && (
              <ul className="lista-material__lista">
                {resultados.map((material) => (
                  <li key={material.id}>
                    <TarjetaMaterial
                      material={material}
                      opciones={opciones}
                      estadoNavegacion={estadoNavegacion}
                    />
                  </li>
                ))}
              </ul>
            )}
          </section>
        </>
      )}
    </>
  )
}

/* Por qué no se ve ningún material, aunque los haya. */
function SinResultados({ filtrado, archivados }) {
  if (filtrado) {
    return (
      <EstadoVacio icono={SearchX} titulo="Ningún material coincide">
        Prueba con otro nombre o cambia los filtros.
      </EstadoVacio>
    )
  }

  return archivados ? (
    <EstadoVacio icono={Package} titulo="No hay material archivado" />
  ) : (
    <EstadoVacio icono={Package} titulo="No hay material en uso">
      Todo está archivado: elige «Archivados» en «Mostrar» para verlo.
    </EstadoVacio>
  )
}

export default ListaMaterial
