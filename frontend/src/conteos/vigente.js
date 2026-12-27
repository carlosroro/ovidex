/*
 * Qué conteo vale cuando hay varios del mismo lote y día.
 *
 * Es la misma regla que en el servidor (servicio Conteos): el de ordenado_el
 * más tarde; si empatan, el de contado_el más tarde y, si también empatan, el
 * de id mayor. Hace falta aquí para actualizar la pantalla al guardar y,
 * en la fase 2, para decidirlo sin conexión.
 */
function comparar(a, b) {
  return (
    Date.parse(a.ordenado_el) - Date.parse(b.ordenado_el) ||
    Date.parse(a.contado_el) - Date.parse(b.contado_el) ||
    (a.id > b.id ? 1 : -1)
  )
}

/*
 * De los conteos de un mismo día, el que vale en cada lote.
 * Devuelve un Map: id del lote → conteo.
 */
export function vigentesPorLote(conteos) {
  const vigentes = new Map()

  for (const conteo of conteos) {
    const actual = vigentes.get(conteo.lote.id)
    if (!actual || comparar(conteo, actual) > 0) {
      vigentes.set(conteo.lote.id, conteo)
    }
  }

  return vigentes
}

/*
 * Los conteos de un día, por lote y en orden de nombre:
 * [{ vigente, sustituidos }], con los sustituidos del más reciente al más
 * antiguo.
 */
export function conteosPorLote(conteos) {
  const porLote = Map.groupBy(conteos, (conteo) => conteo.lote.id)

  return [...porLote.values()]
    .map((delLote) => {
      const [vigente, ...sustituidos] = delLote.toSorted((a, b) =>
        comparar(b, a),
      )
      return { vigente, sustituidos }
    })
    .sort((a, b) =>
      a.vigente.lote.nombre.localeCompare(b.vigente.lote.nombre, 'es'),
    )
}
