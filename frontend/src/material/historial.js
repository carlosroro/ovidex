import { formatearPrecio, precioDesdeApi } from '../utilidades/dinero.js'
import {
  formatearFecha,
  formatearFechaConPrecision,
  formatearHora,
} from '../utilidades/fechas.js'
import { textoDeOpcion } from './filtrarMateriales.js'

/*
 * El historial de un material, contado con palabras. La API da operaciones
 * (quién y cuándo) con sus cambios { campo, valor_anterior, valor_nuevo,
 * aplicado }, de la más reciente a la más antigua.
 */

const NOMBRES = {
  nombre: 'Nombre',
  categoria: 'Categoría',
  cantidad: 'Cantidad',
  ubicacion: 'Ubicación',
  estado: 'Estado',
  fecha_compra: 'Fecha de compra',
  precio_unitario: 'Precio por unidad',
  notas: 'Notas',
  archivado: 'Archivado',
  foto_principal_id: 'Foto principal',
}

const TITULOS = {
  alta: 'Se añadió al inventario',
  foto_anadida: 'Se añadió una foto',
  foto_borrada: 'Se borró una foto',
}

const entreComillas = (texto) => `«${texto}»`

/* "10/01/2026 a las 19:50", en la hora de este móvil. */
export const textoDelMomento = (hora) =>
  `${formatearFecha(hora)} a las ${formatearHora(hora)}`

/* Un valor de la API, como se lee: "8", "12,50 €", "Para reparar"… */
function textoDelValor(campo, valor, opciones) {
  if (valor === null) return 'sin indicar'

  switch (campo) {
    case 'categoria':
      return textoDeOpcion(opciones.categorias, valor)
    case 'estado':
      return textoDeOpcion(opciones.estados, valor)
    case 'precio_unitario':
      return formatearPrecio(precioDesdeApi(valor))
    case 'fecha_compra':
      return formatearFechaConPrecision(valor.fecha, valor.precision)
    case 'cantidad':
      return String(valor)
    case 'archivado':
      return valor ? 'archivado' : 'en uso'
    default:
      return entreComillas(valor)
  }
}

/* Un cambio que sí se hizo: "Cantidad: de 10 a 8". */
function textoAplicado({ campo, valor_anterior, valor_nuevo }, opciones) {
  if (campo === 'archivado') return valor_nuevo ? 'Se archivó' : 'Se reactivó'
  if (campo === 'foto_principal_id') return 'Se cambió la foto principal'

  const nombre = NOMBRES[campo] ?? campo
  const antes = textoDelValor(campo, valor_anterior, opciones)
  const ahora = textoDelValor(campo, valor_nuevo, opciones)

  if (valor_anterior === null) return `${nombre}: se añadió ${ahora}`
  if (valor_nuevo === null) return `${nombre}: se quitó (era ${antes})`
  return `${nombre}: de ${antes} a ${ahora}`
}

/*
 * Uno que no se aplicó. No se dice "de… a…": lo que había al llegar ya era lo
 * que puso la otra persona, y parecería que la cantidad pasó por ahí.
 */
function textoNoAplicado({ campo, valor_nuevo }, opciones) {
  if (campo === 'archivado') {
    return valor_nuevo ? 'Se quiso archivar' : 'Se quiso reactivar'
  }
  if (campo === 'foto_principal_id') return 'Se quiso cambiar la foto principal'

  const nombre = NOMBRES[campo] ?? campo
  return valor_nuevo === null
    ? `${nombre}: se quiso quitar`
    : `${nombre}: se quiso poner ${textoDelValor(campo, valor_nuevo, opciones)}`
}

/*
 * El cambio de ese campo que vale entre unas operaciones: el aplicado más
 * reciente. Devuelve { cambio, operacion }, o null.
 */
function cambioQueVale(campo, operaciones) {
  for (const operacion of operaciones) {
    if (operacion.tipo !== 'edicion') continue
    const cambio = operacion.cambios.find(
      (otro) => otro.campo === campo && otro.aplicado,
    )
    if (cambio) return { cambio, operacion }
  }
  return null
}

const nombreDelAutor = (operacion) => operacion.autor?.nombre ?? 'otra persona'

/* Por qué no se aplicó un cambio. */
function motivoDeNoAplicado(
  { campo, valor_nuevo },
  operacion,
  historial,
  opciones,
) {
  // Solo cuenta lo que ya había en el servidor cuando llegó este cambio
  const yaEstaban = historial.filter(
    (otra) =>
      otra !== operacion &&
      new Date(otra.recibido_el) <= new Date(operacion.recibido_el),
  )

  if (
    campo === 'foto_principal_id' &&
    yaEstaban.some(
      (otra) => otra.tipo === 'foto_borrada' && otra.foto_id === valor_nuevo,
    )
  ) {
    return 'No se aplicó: esa foto ya se había borrado.'
  }

  // La lista va de lo más reciente a lo más antiguo: los posteriores están antes
  const posteriores = yaEstaban.filter(
    (otra) => historial.indexOf(otra) < historial.indexOf(operacion),
  )
  const otro = cambioQueVale(campo, posteriores)
  if (!otro) return 'No se aplicó: había un cambio posterior.'

  const quien = nombreDelAutor(otro.operacion)
  const cuando = textoDelMomento(otro.operacion.ordenado_el)
  const que = {
    archivado: otro.cambio.valor_nuevo ? 'lo archivó' : 'lo reactivó',
    foto_principal_id: 'eligió otra',
  }[campo]

  return que
    ? `No se aplicó: ${quien} ${que} después, el ${cuando}.`
    : `No se aplicó: ${quien} lo cambió después, el ${cuando}, y puso ${textoDelValor(campo, otro.cambio.valor_nuevo, opciones)}.`
}

/*
 * Las entradas que se pintan, de la más reciente a la más antigua:
 *   { id, titulo, autor, momento, horaAdelantada, lineas }
 * - titulo: de las que no son una edición ("Se añadió una foto"), o null.
 * - lineas: [{ campo, texto, motivo }]. Con "motivo", el cambio no se aplicó.
 * - horaAdelantada: lo que marcaba el móvil, si iba adelantado, o null.
 * Los campos que se enviaron sin cambiar de valor no se muestran, y una
 * edición en la que no cambió nada, tampoco.
 */
export function entradasDelHistorial(historial, opciones) {
  return historial
    .map((operacion) => ({
      id: operacion.id,
      titulo: TITULOS[operacion.tipo] ?? null,
      autor: operacion.autor?.nombre ?? 'Sin autor',
      momento: textoDelMomento(operacion.ordenado_el),
      horaAdelantada: operacion.hora_adelantada
        ? textoDelMomento(operacion.cambiado_el)
        : null,
      lineas:
        operacion.tipo === 'edicion'
          ? operacion.cambios.filter(cambiaElValor).map((cambio) => ({
              campo: cambio.campo,
              texto: cambio.aplicado
                ? textoAplicado(cambio, opciones)
                : textoNoAplicado(cambio, opciones),
              motivo: cambio.aplicado
                ? null
                : motivoDeNoAplicado(cambio, operacion, historial, opciones),
            }))
          : [],
    }))
    .filter((entrada) => entrada.titulo || entrada.lineas.length > 0)
}

// Los valores son textos, números o la fecha con su precisión, que la API da
// siempre en el mismo orden: basta con comparar su JSON
const cambiaElValor = ({ valor_anterior, valor_nuevo }) =>
  JSON.stringify(valor_anterior) !== JSON.stringify(valor_nuevo)

/*
 * Tras guardar, qué ha pasado con cada campo que no se ha aplicado: cuál es,
 * qué valor ha quedado y quién lo puso.
 *   "Cantidad: ha quedado 9. Lo cambió Usuario de Prueba Dos el … a las …."
 */
export function textosSinAplicar(ficha, campos, opciones) {
  return campos.map((campo) => {
    const vigente = cambioQueVale(campo, ficha.historial)
    const quien =
      vigente &&
      `${nombreDelAutor(vigente.operacion)} el ${textoDelMomento(vigente.operacion.ordenado_el)}`

    if (campo === 'foto_principal_id') {
      return 'Foto principal: la que has elegido se ha borrado o se ha cambiado por otra después.'
    }
    if (campo === 'archivado') {
      const queda = `El material ha quedado ${textoDelValor(campo, ficha.archivado, opciones)}.`
      return quien ? `${queda} Lo cambió ${quien}.` : queda
    }

    const queda = `${NOMBRES[campo] ?? campo}: ha quedado ${textoDelValor(campo, ficha[campo], opciones)}.`
    return quien ? `${queda} Lo cambió ${quien}.` : queda
  })
}
