import { useCallback, useEffect, useRef, useState } from 'react'
import { obtenerAnimal } from '../api/animales.js'
import { ErrorApi } from '../api/cliente.js'
import { subirFoto } from '../api/fotos.js'
import { useCenso } from '../censo/contexto.js'
import { ErrorFormatoImagen, prepararFoto } from '../utilidades/imagen.js'
import { nuevoUuid } from '../utilidades/uuid.js'

/*
 * Cola de subida de fotos de un animal. La usan la ficha y el recorrido
 * "Ovejas sin fotos".
 *
 * - animalId: animal al que se suben las fotos.
 * - alActualizar(animal): recibe la ficha recargada del servidor después de
 *   cada subida (con las fotos ya colocadas: por ejemplo, la cara anterior
 *   ya pasada a la galería). Así la regla de sustitución vive solo en el
 *   servidor.
 *
 * Devuelve:
 * - subidas: lista de fotos en cola, cada una con
 *   { id, tipo, vistaPrevia, estado: 'pendiente'|'subiendo'|'error', mensaje }.
 * - progreso: { actual, total } mientras se sube algo (para "Subiendo 2 de
 *   5"), o null.
 * - anadir(archivos, tipo): pone en cola los archivos elegidos.
 * - reintentar(id), quitar(id): para una foto que ha fallado.
 * - recargar(): vuelve a pedir la ficha (por ejemplo, tras borrar una foto).
 *
 * Las fotos se preparan (prepararFoto) y se suben de una en una, para no
 * saturar la memoria del móvil ni la wifi.
 */
export function useSubidasFotos(animalId, alActualizar) {
  const { guardarEnCenso } = useCenso()
  const [subidas, setSubidas] = useState([])
  // Fotos subidas en la tanda actual (para "Subiendo 2 de 5")
  const [completadas, setCompletadas] = useState(0)

  /*
   * La cola se guarda también en una ref: procesarCola() la lee justo
   * después de cambiarla, antes de que React vuelva a pintar (el estado
   * "subidas" aún tendría el valor anterior). El estado es para pintar.
   */
  const cola = useRef([])
  const subiendo = useRef(false)

  const actualizarCola = useCallback((cambio) => {
    cola.current = cambio(cola.current)
    setSubidas(cola.current)
  }, [])

  const cambiar = useCallback(
    (id, cambios) =>
      actualizarCola((lista) =>
        lista.map((subida) =>
          subida.id === id ? { ...subida, ...cambios } : subida,
        ),
      ),
    [actualizarCola],
  )

  // Quita una foto de la cola y libera su vista previa
  const quitar = useCallback(
    (id) =>
      actualizarCola((lista) => {
        const subida = lista.find((otra) => otra.id === id)
        if (subida) URL.revokeObjectURL(subida.vistaPrevia)
        return lista.filter((otra) => otra.id !== id)
      }),
    [actualizarCola],
  )

  // La última versión de alActualizar, sin tener que recrear las funciones
  const alActualizarActual = useRef(alActualizar)
  useEffect(() => {
    alActualizarActual.current = alActualizar
  })

  /*
   * Pide la ficha al servidor y la reparte: a la pantalla (alActualizar) y
   * al censo de Rebaño (con los indicadores de fotos ya actualizados). Al
   * censo no se le pasa la lista de fotos: no la necesita.
   */
  const recargar = useCallback(async () => {
    try {
      const animal = await obtenerAnimal(animalId)
      const sinFotos = { ...animal }
      delete sinFotos.fotos
      guardarEnCenso(sinFotos)
      alActualizarActual.current?.(animal)
    } catch {
      // Si falla, la foto ya está en el servidor: se verá en la próxima carga
    }
  }, [animalId, guardarEnCenso])

  /*
   * Motor de la cola: sube, una detrás de otra, las fotos pendientes hasta
   * que no quede ninguna. Se llama al añadir fotos y al reintentar una; si
   * ya está subiendo, no hace nada (la vuelta en marcha recogerá las nuevas).
   */
  const procesarCola = useCallback(async () => {
    if (subiendo.current) return
    subiendo.current = true

    let siguiente
    while ((siguiente = cola.current.find((s) => s.estado === 'pendiente'))) {
      cambiar(siguiente.id, { estado: 'subiendo', mensaje: null })

      const resultado = await subirUna(animalId, siguiente)
      if (resultado.correcta) {
        // Se recarga antes de quitar la vista previa: así se pasa de la
        // vista previa a la foto ya guardada sin un hueco vacío entre medias
        await recargar()
        setCompletadas((n) => n + 1)
        quitar(siguiente.id)
      } else {
        cambiar(siguiente.id, { estado: 'error', mensaje: resultado.mensaje })
      }
    }

    subiendo.current = false
  }, [animalId, cambiar, quitar, recargar])

  const anadir = useCallback(
    (archivos, tipo) => {
      const nuevas = archivos.map((archivo) => ({
        id: nuevoUuid(),
        tipo,
        archivo,
        vistaPrevia: URL.createObjectURL(archivo),
        estado: 'pendiente',
        mensaje: null,
      }))
      actualizarCola((lista) => [...lista, ...nuevas])
      procesarCola()
    },
    [actualizarCola, procesarCola],
  )

  const reintentar = useCallback(
    (id) => {
      cambiar(id, { estado: 'pendiente', mensaje: null })
      procesarCola()
    },
    [cambiar, procesarCola],
  )

  // Al salir de la pantalla se liberan las vistas previas que queden
  useEffect(
    () => () => {
      cola.current.forEach((subida) => URL.revokeObjectURL(subida.vistaPrevia))
    },
    [],
  )

  // Cuando ya no queda nada por subir, empieza una tanda nueva
  // (ajuste de estado durante el pintado, permitido por React)
  const activas = subidas.filter((subida) => subida.estado !== 'error').length
  if (activas === 0 && completadas !== 0) setCompletadas(0)

  const enCurso = subidas.some((subida) => subida.estado === 'subiendo')
  const progreso = enCurso
    ? { actual: completadas + 1, total: completadas + activas }
    : null

  return { subidas, progreso, anadir, reintentar, quitar, recargar }
}

/*
 * Prepara y sube una foto. Devuelve { correcta: true } o
 * { correcta: false, mensaje }.
 */
async function subirUna(animalId, subida) {
  try {
    const preparada = await prepararFoto(subida.archivo)
    await subirFoto(animalId, {
      id: subida.id,
      tipo: subida.tipo,
      tomadaEl: preparada.tomadaEl,
      foto: preparada.foto,
      miniatura: preparada.miniatura,
    })
    return { correcta: true }
  } catch (error) {
    // Reintento de una foto que sí llegó la primera vez (se perdió la
    // respuesta): el servidor ya la tiene con este mismo UUID.
    if (yaEstabaSubida(error)) return { correcta: true }

    return { correcta: false, mensaje: mensajeDeError(error) }
  }
}

function yaEstabaSubida(error) {
  return (
    error instanceof ErrorApi &&
    error.estado === 422 &&
    Boolean(error.datos?.errors?.id)
  )
}

// Texto para el usuario según el tipo de error
function mensajeDeError(error) {
  if (error instanceof ErrorFormatoImagen) return error.message
  if (error instanceof ErrorApi && error.tipo === 'red') {
    return 'No se puede conectar con el servidor'
  }
  if (error instanceof ErrorApi && error.estado === 422) {
    const errores = Object.values(error.datos?.errors ?? {}).flat()
    return errores[0] ?? error.message
  }
  return 'No se ha podido subir la foto'
}
