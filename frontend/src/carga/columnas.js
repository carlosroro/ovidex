/*
 * Columnas de la carga del censo desde una hoja de cálculo.
 *
 * Los títulos y los valores de las listas son los mismos que reconoce el
 * backend (app/Servicios/CargaCenso/Columnas.php e Interprete.php): si se
 * cambia uno, hay que cambiar el otro.
 *
 * - tipo: 'texto', 'lista' o 'fecha'.
 * - valores: los valores de una lista, tal como se ofrecen en el desplegable
 *   de la plantilla. La lista del Lote se rellena con los lotes activos.
 * - formatoTexto: la plantilla pone la columna en formato de texto, para que
 *   Excel no quite ceros a la izquierda ni convierta "03/2021" en una fecha.
 * - ayuda: lo que explica la hoja "Ayuda" de la plantilla.
 */

/** Máximo de filas con datos por carga (el backend tiene el mismo límite). */
export const MAX_FILAS = 2000

/** Tamaño máximo del archivo: 5 MB. */
export const MAX_BYTES = 5 * 1024 * 1024

export const COLUMNAS = [
  {
    titulo: 'Crotal',
    tipo: 'texto',
    formatoTexto: true,
    ayuda: 'Obligatorio. ES seguido de los 12 dígitos, con o sin espacios.',
  },
  {
    titulo: 'Identificador electrónico',
    tipo: 'lista',
    valores: ['Bolo', 'Crotal electrónico', 'Ninguno'],
    ayuda: 'Obligatorio si el animal sigue en el rebaño.',
  },
  {
    titulo: 'Nombre o número',
    tipo: 'texto',
    formatoTexto: true,
    ayuda: 'Opcional. El nombre o número que se usa en el día a día.',
  },
  {
    titulo: 'Sexo',
    tipo: 'lista',
    valores: ['Hembra', 'Macho'],
    ayuda: 'Obligatorio.',
  },
  {
    titulo: 'Reproductor',
    tipo: 'lista',
    valores: ['Sí', 'No'],
    ayuda: 'Solo en los machos. Vacío es No.',
  },
  { titulo: 'Raza', tipo: 'texto', ayuda: 'Opcional.' },
  {
    titulo: 'Fecha de nacimiento',
    tipo: 'fecha',
    formatoTexto: true,
    ayuda: 'dd/mm/aaaa, mm/aaaa o aaaa. Vacía si no se sabe.',
  },
  {
    titulo: 'Origen',
    tipo: 'lista',
    valores: ['Nacida', 'Comprada'],
    ayuda: 'Obligatorio si el animal sigue en el rebaño.',
  },
  {
    titulo: 'Fecha de compra',
    tipo: 'fecha',
    formatoTexto: true,
    ayuda:
      'Solo si es comprada: dd/mm/aaaa, mm/aaaa o aaaa. Obligatoria si sigue en el rebaño.',
  },
  {
    titulo: 'Procedencia',
    tipo: 'texto',
    ayuda: 'Opcional. Por ejemplo, de quién se compró.',
  },
  {
    titulo: 'Madre',
    tipo: 'texto',
    formatoTexto: true,
    ayuda: 'Crotal de la madre: un animal del censo o de este mismo archivo.',
  },
  {
    titulo: 'Padre',
    tipo: 'texto',
    formatoTexto: true,
    ayuda: 'Crotal del padre: un animal del censo o de este mismo archivo.',
  },
  {
    titulo: 'Lote',
    tipo: 'lista',
    valores: [],
    ayuda: 'Opcional. Nombre de un lote activo. Vacío si no tiene lote.',
  },
  { titulo: 'Notas', tipo: 'texto', ayuda: 'Opcional.' },
  {
    titulo: 'Motivo de baja',
    tipo: 'lista',
    valores: ['Venta', 'Muerte', 'Sacrificio'],
    ayuda:
      'Solo si el animal ya no está en el rebaño (alta histórica): entonces es obligatorio.',
  },
  {
    titulo: 'Fecha de baja',
    tipo: 'fecha',
    formatoTexto: true,
    ayuda: 'Obligatoria en un alta histórica: dd/mm/aaaa, mm/aaaa o aaaa.',
  },
  {
    titulo: 'Causa de la muerte',
    tipo: 'lista',
    valores: [
      'Enfermedad',
      'Parto',
      'Accidente',
      'Ataque de animales',
      'Vejez',
      'Desconocida',
      'Otra',
    ],
    ayuda: 'Solo si el motivo de baja es Muerte: entonces es obligatoria.',
  },
  { titulo: 'Detalle de la baja', tipo: 'texto', ayuda: 'Opcional.' },
]

/** Columnas sin las que no se puede leer el archivo. */
export const OBLIGATORIAS = ['Crotal', 'Sexo']

/*
 * Título normalizado, para compararlo: sin tildes, en minúsculas, con "_"
 * como espacio y sin espacios sobrantes. "  Identificador_ELECTRONICO " →
 * "identificador electronico". Igual que normalizarTitulo() del backend.
 */
export function normalizarTitulo(titulo) {
  return String(titulo)
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase()
    .replace(/_/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
}

const POR_TITULO = new Map(
  COLUMNAS.map((columna) => [normalizarTitulo(columna.titulo), columna]),
)

/* Columna que corresponde a un título escrito de cualquier forma, o null. */
export function reconocerColumna(titulo) {
  return POR_TITULO.get(normalizarTitulo(titulo)) ?? null
}
