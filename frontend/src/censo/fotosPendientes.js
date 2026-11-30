/*
 * Fotos de identificación pendientes de un animal del censo, según los
 * indicadores de la API (tiene_foto_cara y tiene_foto_costado).
 *
 * Solo cuentan los animales activos: a los de baja no se les van a hacer
 * fotos, así que no se marcan como pendientes.
 */

/* ¿Le falta al animal (activo) la foto de cara, la de costado o las dos? */
export function faltanFotos(animal) {
  return (
    animal.estado === 'activa' &&
    (!animal.tiene_foto_cara || !animal.tiene_foto_costado)
  )
}

/*
 * Texto de la etiqueta de la lista: "Sin fotos", "Falta cara",
 * "Falta costado", o null si no le falta ninguna (o está de baja).
 */
export function textoFotosPendientes(animal) {
  if (!faltanFotos(animal)) return null
  if (!animal.tiene_foto_cara && !animal.tiene_foto_costado) return 'Sin fotos'
  return animal.tiene_foto_cara ? 'Falta costado' : 'Falta cara'
}

/* Animales activos con alguna foto pendiente, en el orden de la lista. */
export function animalesSinFotos(animales) {
  return animales.filter(faltanFotos)
}
