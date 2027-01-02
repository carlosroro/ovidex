import { camposDistintos, iguales } from '../utilidades/cambios.js'
import { fechaIsoConDesfase } from '../utilidades/fechas.js'
import { sinEspacios } from '../utilidades/texto.js'
import { nuevoUuid } from '../utilidades/uuid.js'

// También decide qué hacer tras un envío de material que falla
export { pudoGuardarse } from '../utilidades/cambios.js'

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
 * "enDuda": campos de un envío que quizá llegó (ver camposDistintos).
 */
export function camposCambiados(antes, ahora, enDuda = {}) {
  return camposDistintos(antes, limpiar(ahora), { enDuda })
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

function mismosCampos(unos, otros) {
  const nombres = Object.keys(unos)

  return (
    nombres.length === Object.keys(otros).length &&
    nombres.every(
      (nombre) => nombre in otros && iguales(unos[nombre], otros[nombre]),
    )
  )
}
