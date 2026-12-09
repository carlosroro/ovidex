/*
 * Fechas con precisión (nacimiento, compra y baja) en los formularios.
 *
 * En pantalla, una fecha con precisión se guarda como un objeto:
 *   { precision, fecha, mes, anio }
 * - precision: 'exacta' | 'mes' | 'anio' | 'desconocida'
 * - fecha: la fecha exacta "AAAA-MM-DD" ('' si no hay)
 * - mes: "01"…"12" y anio: "AAAA", para las precisiones de mes y de año
 * Se guardan las tres partes a la vez para conservar lo escrito al cambiar de
 * precisión (por ejemplo, de fecha exacta a "Mes y año").
 *
 * Lo usa el componente CampoFechaPrecision; aquí están las conversiones y la
 * comprobación, para poder probarlas sin pintar nada.
 */

/* Valor vacío, con la precisión indicada. */
export function fechaPrecisionVacia(precision = 'exacta') {
  return { precision, fecha: '', mes: '', anio: '' }
}

/* Valor a partir de lo que guarda la API ("AAAA-MM-DD" o null y su precisión). */
export function fechaPrecisionDesdeApi(fecha, precision) {
  const [anio = '', mes = ''] = (fecha ?? '').split('-')

  return {
    precision,
    fecha: precision === 'exacta' ? (fecha ?? '') : '',
    mes,
    anio,
  }
}

/*
 * Fecha que se envía a la API, según la precisión: la exacta tal cual, la de
 * mes con el día 1, la de año con el 1 de enero y, si es desconocida, ninguna.
 */
export function fechaPrecisionParaApi(valor) {
  switch (valor.precision) {
    case 'exacta':
      return valor.fecha || null
    case 'mes':
      return valor.anio && valor.mes ? `${valor.anio}-${valor.mes}-01` : null
    case 'anio':
      return valor.anio ? `${valor.anio}-01-01` : null
    default:
      return null
  }
}

/*
 * Comprobación antes de enviar: falta la fecha o el año no tiene 4 cifras.
 * Devuelve el mensaje de error, o null si está bien.
 * - mensajes: { exacta, mes, anio }, un mensaje para cada precisión (cada
 *   formulario dice "de nacimiento" o "de la baja").
 */
export function errorFechaPrecision(valor, mensajes) {
  const anioValido = /^\d{4}$/.test(valor.anio)

  if (valor.precision === 'exacta' && !valor.fecha) return mensajes.exacta
  if (valor.precision === 'mes' && (!valor.mes || !anioValido))
    return mensajes.mes
  if (valor.precision === 'anio' && !anioValido) return mensajes.anio

  return null
}
