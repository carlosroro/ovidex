import {
  errorFechaPrecision,
  fechaPrecisionDesdeApi,
  fechaPrecisionParaApi,
} from '../utilidades/fechaPrecision.js'

/*
 * Datos de una baja en los formularios (pantalla de baja y alta histórica).
 *
 * En pantalla, una baja se guarda como:
 *   { motivo, fecha, causa, detalle }
 * - motivo: 'venta' | 'muerte' | 'sacrificio' ('' si no se ha elegido)
 * - fecha: fecha con precisión { precision, fecha, mes, anio } (ver
 *   utilidades/fechaPrecision.js). Una baja siempre tiene fecha: nunca
 *   "desconocida".
 * - causa: solo en las muertes ('' si no se ha elegido)
 * - detalle: texto libre
 *
 * Lo usa el componente CamposBaja; aquí están las conversiones y la
 * comprobación, para poder probarlas sin pintar nada.
 */

// Mismos mensajes que la API, para que el usuario vea siempre el mismo texto
const MENSAJES_FECHA = {
  exacta: 'Indica la fecha de baja.',
  mes: 'Indica el mes y el año de la baja.',
  anio: 'Indica el año de la baja (4 cifras).',
}

/*
 * Baja vacía: sin motivo (para que no se registre una venta por no fijarse)
 * y con la fecha exacta indicada ('' si no se indica).
 */
export function bajaVacia(fechaInicial = '') {
  return {
    motivo: '',
    fecha: fechaPrecisionDesdeApi(fechaInicial || null, 'exacta'),
    causa: '',
    detalle: '',
  }
}

/* Baja a partir de la que devuelve la API (para corregirla). */
export function bajaDesdeApi(baja) {
  return {
    motivo: baja.motivo,
    fecha: fechaPrecisionDesdeApi(baja.fecha, baja.precision_fecha),
    causa: baja.causa ?? '',
    detalle: baja.detalle ?? '',
  }
}

/*
 * Datos que se envían a la API. La causa solo se envía en las muertes: si se
 * eligió Muerte y una causa y después se cambió a Venta, va vacía.
 */
export function bajaParaApi(valor) {
  return {
    motivo: valor.motivo,
    fecha: fechaPrecisionParaApi(valor.fecha),
    precision_fecha: valor.fecha.precision,
    causa: valor.motivo === 'muerte' ? valor.causa || null : null,
    detalle: valor.detalle.trim() || null,
  }
}

/*
 * Comprobación antes de enviar: los obligatorios (motivo, fecha y, en las
 * muertes, causa). Lo demás (fecha futura o anterior al nacimiento) lo
 * comprueba la API. Devuelve { campo: mensaje } con los errores, con los
 * mismos nombres de campo que la API.
 */
export function erroresBaja(valor) {
  const errores = {}

  if (!valor.motivo) errores.motivo = 'Elige el motivo de la baja.'

  const errorFecha = errorFechaPrecision(valor.fecha, MENSAJES_FECHA)
  if (errorFecha) errores.fecha = errorFecha

  if (valor.motivo === 'muerte' && !valor.causa)
    errores.causa = 'Elige la causa de la muerte.'

  return errores
}
