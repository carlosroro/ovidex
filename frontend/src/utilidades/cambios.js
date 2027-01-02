/*
 * Qué ha cambiado al editar una ficha, para enviar solo eso. Si se enviara la
 * ficha entera, un formulario abierto desde antes desharía lo que otra persona
 * haya guardado mientras tanto.
 *
 * Los datos se comparan con los nombres y formatos de la API, y los dos lados
 * ya limpios: así un espacio de más no cuenta como cambio.
 */

/*
 * Los campos de "ahora" cuyo valor es distinto del que había.
 *
 * - enDuda: campos de un envío anterior que quizá llegó al servidor, aunque no
 *   se recibiera su respuesta. Van también, aunque ahora valgan lo mismo que
 *   al principio. Ejemplo: había 10, se envía 8, se pierde la respuesta y se
 *   vuelve a poner 10. Sin esto no se enviaría nada, y en el servidor quedaría
 *   el 8.
 * - juntos: grupos de campos que forman uno solo, como una fecha y su
 *   precisión: [['fecha', 'precision_fecha']]. Si cambia uno, van todos.
 */
export function camposDistintos(
  antes,
  ahora,
  { enDuda = {}, juntos = [] } = {},
) {
  const cambia = (campo) =>
    campo in enDuda || !iguales(antes[campo], ahora[campo])

  return Object.fromEntries(
    Object.entries(ahora).filter(([campo]) => {
      const grupo = juntos.find((campos) => campos.includes(campo)) ?? [campo]
      return grupo.some(cambia)
    }),
  )
}

/*
 * Compara dos valores. La fecha de compra de un material es un objeto
 * { fecha, precision }, y va por partes.
 */
export function iguales(a, b) {
  if (a && b && typeof a === 'object' && typeof b === 'object') {
    return a.fecha === b.fecha && a.precision === b.precision
  }

  return a === b
}

/*
 * Tras este error, ¿pudo guardarse el envío aunque no lo sepamos? Sí, si no
 * hubo respuesta o si el servidor falló. Un 422 o un 409, en cambio, aseguran
 * que no se ha guardado nada.
 */
export function pudoGuardarse(error) {
  return error.tipo === 'red' || error.estado >= 500
}
