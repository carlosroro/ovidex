/*
 * Utilidades de fechas.
 *
 * La API envía las fechas sin hora como "AAAA-MM-DD". Se leen a mano (año,
 * mes y día) en lugar de con new Date("AAAA-MM-DD"), porque eso interpreta
 * la fecha en UTC y, según la zona horaria, puede mostrar el día anterior.
 */

// Partes de una fecha "AAAA-MM-DD" (o del principio de "AAAA-MM-DDThh:mm…")
function partesDeFecha(texto) {
  const coincidencia = /^(\d{4})-(\d{2})-(\d{2})$/.exec(texto ?? '')
  if (!coincidencia) return null

  const [, anio, mes, dia] = coincidencia
  return { anio: Number(anio), mes: Number(mes), dia: Number(dia) }
}

const dosCifras = (numero) => String(numero).padStart(2, '0')

/*
 * Fecha de hoy "AAAA-MM-DD", en la zona horaria del móvil (no en UTC: a las
 * 00:30 en España, toISOString() aún daría el día anterior).
 * "ahora" se puede indicar para las pruebas.
 */
export function fechaDeHoy(ahora = new Date()) {
  return `${ahora.getFullYear()}-${dosCifras(ahora.getMonth() + 1)}-${dosCifras(ahora.getDate())}`
}

/*
 * Fecha y hora en formato ISO con el desfase horario del móvil:
 * "2026-11-28T00:30:00+01:00".
 *
 * toISOString() no sirve aquí: siempre da la hora en UTC ("…T23:30:00Z" del
 * día anterior). Con el desfase, el servidor sabe qué día era en el móvil
 * (para el nombre del archivo de una foto) y también el instante exacto.
 */
export function fechaIsoConDesfase(fecha) {
  // getTimezoneOffset() da los minutos que hay que SUMAR a la hora local para
  // llegar a UTC: -60 en invierno en España (UTC+1). Por eso se invierte.
  const desfase = -fecha.getTimezoneOffset()
  const signo = desfase >= 0 ? '+' : '-'
  const minutos = Math.abs(desfase)

  return (
    `${fecha.getFullYear()}-${dosCifras(fecha.getMonth() + 1)}-${dosCifras(fecha.getDate())}` +
    `T${dosCifras(fecha.getHours())}:${dosCifras(fecha.getMinutes())}:${dosCifras(fecha.getSeconds())}` +
    `${signo}${dosCifras(Math.floor(minutos / 60))}:${dosCifras(minutos % 60)}`
  )
}

/*
 * Fecha para mostrar: "2021-03-14" → "14/03/2021".
 * Acepta también una fecha con hora (como updated_at, "2026-11-20T10:30:00+01:00"),
 * que se muestra con el día de la zona horaria del móvil.
 */
export function formatearFecha(texto) {
  if (!texto) return ''

  const partes = partesDeFecha(texto)
  if (partes) {
    return `${dosCifras(partes.dia)}/${dosCifras(partes.mes)}/${partes.anio}`
  }

  const fecha = new Date(texto)
  if (Number.isNaN(fecha.getTime())) return ''

  return `${dosCifras(fecha.getDate())}/${dosCifras(fecha.getMonth() + 1)}/${fecha.getFullYear()}`
}

/* ¿Es un día que existe, como "AAAA-MM-DD"? ("2026-02-31" no lo es.) */
export function esFecha(texto) {
  return partesDeFecha(texto) !== null && sumarDias(texto, 0) === texto
}

/*
 * Suma (o resta) días a una fecha: ("2026-01-31", 1) → "2026-02-01".
 * Cuenta en UTC a propósito: ahí todos los días tienen 24 horas, y el cambio
 * de hora de verano no puede saltarse ni repetir ninguno.
 */
export function sumarDias(texto, dias) {
  const { anio, mes, dia } = partesDeFecha(texto)
  return new Date(Date.UTC(anio, mes - 1, dia + dias))
    .toISOString()
    .slice(0, 10)
}

/* "Hoy", "Ayer" o "Hace 5 días". */
export function textoHace(texto, hoy = fechaDeHoy()) {
  const dias = Math.round((Date.parse(hoy) - Date.parse(texto)) / 86400000)
  if (dias === 0) return 'Hoy'
  if (dias === 1) return 'Ayer'
  // Un día futuro solo se ve escribiendo la dirección a mano
  return dias > 0 ? `Hace ${dias} días` : 'Aún no ha llegado'
}

/*
 * Fecha con el día de la semana: "2026-01-10" → "Sábado, 10/01/2026".
 */
export function formatearFechaConDia(texto) {
  const partes = partesDeFecha(texto)
  if (!partes) return ''

  const dia = new Date(
    partes.anio,
    partes.mes - 1,
    partes.dia,
  ).toLocaleDateString('es', { weekday: 'long' })

  return `${dia[0].toUpperCase()}${dia.slice(1)}, ${formatearFecha(texto)}`
}

/*
 * Hora para mostrar, en la zona horaria del móvil:
 * "2026-01-10T18:50:00+00:00" → "19:50" (en España, en invierno).
 */
export function formatearHora(texto) {
  const fecha = new Date(texto)
  if (Number.isNaN(fecha.getTime())) return ''

  return `${dosCifras(fecha.getHours())}:${dosCifras(fecha.getMinutes())}`
}

/*
 * Fecha según lo que se sabe de ella (su precisión), para el nacimiento, la
 * compra o la baja:
 * - exacta: "14/03/2021"
 * - mes: "03/2021 (aprox.)"
 * - anio: "2021 (aprox.)"
 * - desconocida (o sin fecha): "Desconocida"
 */
export function formatearFechaConPrecision(fecha, precision) {
  const partes = partesDeFecha(fecha)

  if (!partes || precision === 'desconocida') return 'Desconocida'

  if (precision === 'mes') {
    return `${dosCifras(partes.mes)}/${partes.anio} (aprox.)`
  }

  if (precision === 'anio') return `${partes.anio} (aprox.)`

  return formatearFecha(fecha)
}

/* Nacimiento: igual que formatearFechaConPrecision(). */
export const formatearNacimiento = formatearFechaConPrecision

/*
 * Edad a partir de la fecha de nacimiento, o null si no se conoce:
 * - desde 1 año: "1 año", "5 años";
 * - por debajo: "1 mes", "8 meses" o "Menos de 1 mes".
 * Con precisión de mes o de año va precedida de "≈" ("≈ 5 años").
 * "hoy" se puede indicar para las pruebas.
 */
export function calcularEdad(fecha, precision, hoy = new Date()) {
  const partes = partesDeFecha(fecha)

  if (!partes || precision === 'desconocida') return null

  // Meses cumplidos: no cuenta el mes en curso si aún no se ha llegado al día
  let meses =
    (hoy.getFullYear() - partes.anio) * 12 + (hoy.getMonth() + 1 - partes.mes)
  if (hoy.getDate() < partes.dia) meses -= 1
  meses = Math.max(meses, 0)

  const aproximada = precision === 'mes' || precision === 'anio'
  const prefijo = aproximada ? '≈ ' : ''

  if (meses >= 12) {
    const anios = Math.floor(meses / 12)
    return `${prefijo}${anios} ${anios === 1 ? 'año' : 'años'}`
  }

  if (meses >= 1) {
    return `${prefijo}${meses} ${meses === 1 ? 'mes' : 'meses'}`
  }

  return aproximada ? '≈ menos de 1 mes' : 'Menos de 1 mes'
}
