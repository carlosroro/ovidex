import { formatearCrotal, ultimosDigitos } from './crotal.js'
import { formatearFechaConPrecision } from './fechas.js'

/*
 * Textos que se muestran en pantalla para cada valor que guarda la API.
 * La API usa valores cortos sin tildes ("crotal_electronico"); la pantalla,
 * frases legibles ("Crotal electrónico").
 */

export const TEXTOS_SEXO = {
  hembra: 'Hembra',
  macho: 'Macho',
}

export const TEXTOS_TIPO_ELECTRONICO = {
  bolo: 'Bolo ruminal',
  crotal_electronico: 'Crotal electrónico',
  ninguno: 'Sin identificador electrónico',
}

export const TEXTOS_ORIGEN = {
  nacida: 'Nacida en la explotación',
  comprada: 'Comprada',
}

export const TEXTOS_ESTADO = {
  activa: 'Activa',
  baja: 'Baja',
}

export const TEXTOS_MOTIVO_BAJA = {
  venta: 'Venta',
  muerte: 'Muerte',
  sacrificio: 'Sacrificio',
}

export const TEXTOS_CAUSA_MUERTE = {
  enfermedad: 'Enfermedad',
  parto: 'Problemas en el parto',
  accidente: 'Accidente',
  ataque_animales: 'Ataque de animales',
  vejez: 'Vejez',
  desconocida: 'Desconocida',
  otra: 'Otra',
}

/*
 * Datos que pueden faltar en los animales de baja (por ejemplo, ovejas
 * antiguas rellenadas de memoria):
 * - NO_SE_SABE: la opción de los formularios para dejarlos vacíos.
 * - NO_CONSTA: lo que muestra la ficha cuando falta el dato.
 */
export const NO_SE_SABE = 'No se sabe'
export const NO_CONSTA = 'No consta'

/*
 * Fecha de una baja según su precisión: "15/09/2023", "05/2019 (aprox.)" o
 * "2019 (aprox.)". Una baja siempre tiene fecha (nunca es desconocida).
 */
export function fechaDeBaja(baja) {
  return formatearFechaConPrecision(baja.fecha, baja.precision_fecha)
}

/*
 * Qué es el animal, en una palabra: "Oveja", "Carnero reproductor" o "Macho".
 */
export function tipoDeAnimal(animal) {
  if (animal.sexo === 'hembra') return 'Oveja'
  return animal.reproductor ? 'Carnero reproductor' : 'Macho'
}

/*
 * Cómo se llama al animal en un título: su nombre o número y, si no tiene,
 * los últimos 4 dígitos del crotal ("…0123").
 */
export function tituloAnimal(animal) {
  return animal.nombre_o_numero || `…${ultimosDigitos(animal.codigo_oficial)}`
}

/*
 * Texto corto para enlazar a un animal (por ejemplo, la madre en la ficha):
 * "Prueba 5 · …0005" o, si no tiene nombre, el crotal agrupado.
 */
export function textoEnlaceAnimal(animal) {
  if (!animal.nombre_o_numero) return formatearCrotal(animal.codigo_oficial)
  return `${animal.nombre_o_numero} · …${ultimosDigitos(animal.codigo_oficial)}`
}
