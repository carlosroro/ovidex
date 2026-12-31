import { compararTextos, mismoTexto, sinTildes } from '../utilidades/texto.js'

/*
 * Buscar y filtrar en la lista completa de material. Son funciones "puras",
 * como filtrarAnimales: reciben la lista y devuelven otra, sin React ni red.
 *
 * Filtros (null o '' es "sin filtro"):
 * - buscar: parte del nombre, sin distinguir mayúsculas ni tildes.
 * - categoria, estado: su valor en la API ('comederos', 'para_reparar').
 * - ubicacion: una de ubicacionesDe().
 * - archivados: false, solo los que están en uso; true, solo los archivados.
 * El orden de la lista se conserva.
 */
export function filtrarMateriales(
  materiales,
  {
    buscar = '',
    categoria = null,
    ubicacion = null,
    estado = null,
    archivados = false,
  } = {},
) {
  const texto = sinTildes(buscar.trim())

  return materiales.filter(
    (material) =>
      material.archivado === archivados &&
      (!categoria || material.categoria === categoria) &&
      (!estado || material.estado === estado) &&
      (!ubicacion || mismoTexto(material.ubicacion ?? '', ubicacion)) &&
      sinTildes(material.nombre).includes(texto),
  )
}

/*
 * ¿Hay búsqueda o algún filtro puesto? Decide si el valor es el "del
 * inventario" o el "de lo mostrado". Ver los archivados no cuenta: ahí no se
 * muestra ningún valor.
 */
export function hayFiltros({
  buscar = '',
  categoria = null,
  ubicacion = null,
  estado = null,
} = {}) {
  return Boolean(buscar.trim() || categoria || ubicacion || estado)
}

/*
 * Ubicaciones de esos materiales, ordenadas y sin repetir las que solo se
 * diferencian en mayúsculas o tildes (se queda la primera que aparece). Para
 * el filtro y para las sugerencias del formulario.
 */
export function ubicacionesDe(materiales) {
  const distintas = []

  for (const { ubicacion } of materiales) {
    if (ubicacion && !distintas.some((otra) => mismoTexto(otra, ubicacion))) {
      distintas.push(ubicacion)
    }
  }

  return distintas.sort(compararTextos)
}

/*
 * Otro material que ya se llama igual, o null. "id" es el del que se está
 * editando, que no cuenta. Los archivados sí: se pueden reactivar.
 */
export function buscarNombreRepetido(materiales, nombre, id = null) {
  return (
    materiales.find(
      (material) => material.id !== id && mismoTexto(material.nombre, nombre),
    ) ?? null
  )
}

/*
 * Texto de una opción: 'para_reparar' → "Para reparar". Si no está en la
 * lista (aún no ha llegado, o es nueva), se muestra su valor.
 */
export function textoDeOpcion(opciones, valor) {
  return opciones.find((opcion) => opcion.valor === valor)?.texto ?? valor
}
