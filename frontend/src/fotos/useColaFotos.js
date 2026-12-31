import { useCallback, useEffect, useRef, useState } from 'react'
import { ErrorApi } from '../api/cliente.js'
import { ErrorFormatoImagen, prepararFoto } from '../utilidades/imagen.js'
import { nuevoUuid } from '../utilidades/uuid.js'

/*
 * Cola de subida de fotos, sirva para lo que sirva la ficha. La usan
 * useSubidasFotos (animales) y la ficha de un material.
 *
 * - subir(foto): envía a la API una foto ya preparada,
 *   { id, tipo, tomadaEl, foto, miniatura }.
 * - recargar(): vuelve a pedir la ficha después de cada subida. No debe
 *   fallar: si no se puede, la foto se verá en la próxima carga.
 *
 * Devuelve:
 * - subidas: lista de fotos en cola, cada una con
 *   { id, tipo, vistaPrevia, estado: 'pendiente'|'subiendo'|'error', mensaje }.
 * - progreso: { actual, total } mientras se sube algo (para "Subiendo 2 de
 *   5"), o null.
 * - anadir(archivos, tipo): pone en cola los archivos elegidos.
 * - reintentar(id), quitar(id): para una foto que ha fallado.
 *
 * TODAS las fotos pasan aquí por prepararFoto(), que las reduce y les quita
 * los metadatos y la ubicación GPS: subir() nunca recibe el archivo original.
 * Se preparan y se suben de una en una, para no saturar la memoria del móvil
 * ni la wifi.
 */
export function useColaFotos({ subir, recargar }) {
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

  // La última versión de las dos funciones, sin tener que recrear las de aquí
  const acciones = useRef({ subir, recargar })
  useEffect(() => {
    acciones.current = { subir, recargar }
  })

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

      const resultado = await subirUna(acciones.current.subir, siguiente)
      if (resultado.correcta) {
        // Se recarga antes de quitar la vista previa: así se pasa de la
        // vista previa a la foto ya guardada sin un hueco vacío entre medias
        await acciones.current.recargar()
        setCompletadas((n) => n + 1)
        quitar(siguiente.id)
      } else {
        cambiar(siguiente.id, { estado: 'error', mensaje: resultado.mensaje })
      }
    }

    subiendo.current = false
  }, [cambiar, quitar])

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

  return { subidas, progreso, anadir, reintentar, quitar }
}

/*
 * Prepara y sube una foto. Devuelve { correcta: true } o
 * { correcta: false, mensaje }.
 */
async function subirUna(subir, subida) {
  try {
    const preparada = await prepararFoto(subida.archivo)
    await subir({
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
