import { fechaIsoConDesfase } from '../utilidades/fechas.js'
import { sinEspacios } from '../utilidades/texto.js'
import { nuevoUuid } from '../utilidades/uuid.js'

/*
 * Qué se envía al guardar un material. Todo se manda como un "envío":
 *   { id, cambiado_el, campos }
 * que es lo que en la fase 2 guardará la cola de pendientes.
 *
 * Aquí "campos" tiene siempre los nombres y formatos de la API: la fecha de
 * compra es { fecha, precision } o null, y el precio, un texto o null.
 */

/* Datos que se rellenan en el formulario. */
const CAMPOS = [
  'nombre',
  'categoria',
  'cantidad',
  'ubicacion',
  'estado',
  'fecha_compra',
  'precio_unitario',
  'notas',
]

/* Los campos del formulario, tal como están en una ficha de la API. */
export function camposDeMaterial(material) {
  return Object.fromEntries(CAMPOS.map((campo) => [campo, material[campo]]))
}

/*
 * Los campos cuyo valor es distinto del que había. Los textos se comparan como
 * los guardará el servidor: un espacio de más no es un cambio.
 *
 * "enDuda": campos de un envío anterior que quizá llegó al servidor, aunque no
 * se recibiera su respuesta. Van también, aunque ahora valgan lo mismo que al
 * principio. Ejemplo: había 10, se envía 8, se pierde la respuesta y se vuelve
 * a poner 10. Sin esto no se enviaría nada, y en el servidor quedaría el 8.
 */
export function camposCambiados(antes, ahora, enDuda = {}) {
  const limpios = limpiar(ahora)

  return Object.fromEntries(
    Object.entries(limpios).filter(
      ([campo, valor]) => campo in enDuda || !iguales(antes[campo], valor),
    ),
  )
}

/*
 * Prepara el envío de unos campos.
 * - anterior: el último envío que falló, o null. Si los campos son los
 *   mismos, se devuelve ese: con el mismo id y la misma hora, el servidor lo
 *   reconoce y no lo guarda dos veces.
 * - id: el del material, en un alta. En un cambio se genera uno nuevo.
 * - ultimoCambio: hora del último cambio que se tenía delante
 *   (ultimo_cambio_el de la ficha), o null en un alta.
 */
export function prepararEnvio(
  campos,
  { anterior = null, id = null, ultimoCambio = null } = {},
) {
  const limpios = limpiar(campos)

  if (anterior && mismosCampos(anterior.campos, limpios)) return anterior

  return {
    id: id ?? nuevoUuid(),
    // El envío que falló quizá llegó: este tiene que ser posterior a él
    cambiado_el: horaDelCambio([ultimoCambio, anterior?.cambiado_el]),
    campos: limpios,
  }
}

/*
 * Hora del cambio: ahora o, si no es posterior a las indicadas, un segundo
 * más que la última de ellas. Sin esto, con el reloj del móvil algo atrasado,
 * el cambio perdería frente al que se estaba viendo.
 */
export function horaDelCambio(anteriores = [], ahora = new Date()) {
  // La API guarda segundos enteros
  const enSegundos = (fecha) => Math.floor(new Date(fecha).getTime() / 1000)
  const minimas = anteriores.filter(Boolean).map((hora) => enSegundos(hora) + 1)

  return fechaIsoConDesfase(
    new Date(Math.max(enSegundos(ahora), ...minimas) * 1000),
  )
}

/*
 * Tras este error, ¿pudo guardarse el envío aunque no lo sepamos? Sí, si no
 * hubo respuesta o si el servidor falló. Un 422 o un 409, en cambio, aseguran
 * que no se ha guardado nada.
 */
export function pudoGuardarse(error) {
  return error.tipo === 'red' || error.estado >= 500
}

/*
 * ¿Rechaza el servidor un alta porque ese id ya existe con otros datos? Pasa
 * si la primera vez sí llegó y después se ha corregido algo.
 */
export function altaYaGuardada(error) {
  return error.estado === 422 && Boolean(error.datos?.errors?.id)
}

/*
 * En ese caso, lo que falta se envía como un cambio, comparando con los datos
 * del ALTA que se guardó (los que devuelve esta función) y no con los
 * actuales. Si otra persona ha cambiado algo mientras tanto, así no se deshace.
 */
export function camposDelAlta(ficha) {
  const alta = ficha.historial.find((operacion) => operacion.tipo === 'alta')

  return Object.fromEntries(
    alta.cambios.map((cambio) => [cambio.campo, cambio.valor_nuevo]),
  )
}

/* --- Ayudas --------------------------------------------------------------- */

/* Los textos, como los guarda el servidor; vacíos, como null. */
function limpiar(campos) {
  const limpios = { ...campos }

  for (const campo of ['nombre', 'ubicacion']) {
    if (limpios[campo]) limpios[campo] = sinEspacios(limpios[campo])
  }
  if (limpios.notas) limpios.notas = limpios.notas.trim()
  for (const campo of ['ubicacion', 'notas']) {
    if (limpios[campo] === '') limpios[campo] = null
  }

  return limpios
}

/* Compara dos valores; la fecha de compra es un objeto, y va por partes. */
function iguales(a, b) {
  if (a && b && typeof a === 'object' && typeof b === 'object') {
    return a.fecha === b.fecha && a.precision === b.precision
  }

  return a === b
}

function mismosCampos(unos, otros) {
  const nombres = Object.keys(unos)

  return (
    nombres.length === Object.keys(otros).length &&
    nombres.every(
      (nombre) => nombre in otros && iguales(unos[nombre], otros[nombre]),
    )
  )
}
