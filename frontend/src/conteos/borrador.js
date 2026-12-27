import { fechaIsoConDesfase } from '../utilidades/fechas.js'
import { nuevoUuid } from '../utilidades/uuid.js'

/*
 * Lo contado de un lote que aún no se ha guardado (una "entrada" del
 * borrador). Funciones puras: reciben una entrada y devuelven otra.
 *
 * Una entrada tiene:
 * - adultos, corderos: lo escrito (null: sin contar).
 * - id: UUID del conteo que se enviará.
 * - contadoEl: hora del móvil en que se cambió por última vez, con su
 *   diferencia horaria. Decide cuál vale si hay varios conteos.
 * - fecha: día al que pertenece.
 * - corrige: el conteo ya guardado que se está corrigiendo, o null.
 * - envio: lo que se envió, si se intentó guardar y no se sabe si llegó.
 */

const UN_SEGUNDO = 1000

/*
 * Aplica un cambio ({ adultos } o { corderos }) a la entrada de un lote.
 * - entrada: la que había, o null si no se había tocado.
 * - vigente: el conteo guardado que vale hoy en ese lote, o null.
 * - ahora: fecha actual (se puede indicar para las pruebas).
 *
 * Cada cambio es un conteo distinto: lleva otro UUID y otra hora. Devuelve
 * null si ya no queda nada que guardar (se ha vaciado, o ha vuelto a lo que
 * ya estaba guardado).
 */
export function cambiarEntrada(entrada, cambios, vigente, ahora = new Date()) {
  const anterior = entrada ?? {
    adultos: vigente?.adultos ?? null,
    corderos: vigente?.corderos ?? null,
    corrige: vigente ?? null,
    envio: null,
  }
  const { adultos, corderos } = { ...anterior, ...cambios }

  // Sin cambios de verdad: mismo UUID y misma hora
  if (entrada && adultos === entrada.adultos && corderos === entrada.corderos) {
    return entrada
  }

  const vacia = adultos === null && corderos === null
  if (vacia && !vigente) return null

  // Ha vuelto a lo guardado. Si ya se intentó enviar otro número no se puede
  // descartar: quizá llegó al servidor aunque no llegara la respuesta.
  const igualQueLoGuardado =
    vigente && adultos === vigente.adultos && corderos === vigente.corderos
  if (igualQueLoGuardado && !anterior.envio) return null

  const contadoEl = fechaIsoConDesfase(
    momentoPosterior(ahora, [
      vigente?.ordenado_el,
      anterior.corrige?.ordenado_el,
      anterior.envio?.contado_el,
    ]),
  )

  return {
    adultos,
    corderos,
    id: nuevoUuid(),
    contadoEl,
    // El día se lee en la hora del móvil, no en UTC. Una corrección se queda
    // en el día del conteo que corrige, aunque ya sea pasada la medianoche.
    fecha: anterior.corrige?.fecha ?? contadoEl.slice(0, 10),
    corrige: anterior.corrige,
    // Se recuerda, aunque ya no se vaya a reenviar, por lo dicho arriba
    envio: anterior.envio,
  }
}

/*
 * "ahora" o, si no es posterior a todos los momentos indicados, un segundo
 * más que el último. Así una corrección vale siempre más que lo que corrige,
 * aunque el reloj de este móvil vaya atrasado.
 */
function momentoPosterior(ahora, momentos) {
  const minimos = momentos
    .filter(Boolean)
    .map((momento) => Date.parse(momento) + UN_SEGUNDO)

  return new Date(Math.max(ahora.getTime(), ...minimos))
}

/*
 * ¿Se ha intentado enviar esta entrada tal como está? (Si se cambió después
 * del intento, ya es otro conteo.)
 */
export const estaEnviada = (entrada) => entrada.envio?.id === entrada.id

/*
 * Adultos con los que se compara la entrada:
 * - si se corrige un conteo sin cambiar sus adultos (solo los corderos), los
 *   que se esperaban entonces: haber movido animales después no debe crear
 *   una diferencia falsa;
 * - si no, los del censo actual.
 */
export function esperadosDe(entrada, esperadosCenso) {
  if (estaEnviada(entrada)) return entrada.envio.adultos_esperados

  return entrada.corrige && entrada.adultos === entrada.corrige.adultos
    ? entrada.corrige.adultos_esperados
    : esperadosCenso
}

/*
 * El conteo que se envía a la API. Si ya se intentó enviar, exactamente el
 * mismo: el servidor lo reconoce por su UUID y no lo duplica.
 */
export function conteoParaEnviar(
  loteId,
  entrada,
  { esperadosCenso, lotesPrevistos },
) {
  if (estaEnviada(entrada)) return entrada.envio

  return {
    id: entrada.id,
    lote_id: loteId,
    fecha: entrada.fecha,
    contado_el: entrada.contadoEl,
    adultos: entrada.adultos,
    corderos: entrada.corderos,
    adultos_esperados: esperadosDe(entrada, esperadosCenso),
    lotes_previstos: lotesPrevistos,
  }
}
