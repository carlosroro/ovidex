import {
  calcularValor,
  precioDesdeApi,
  sumarValores,
} from '../utilidades/dinero.js'
import { textoDeOpcion } from './filtrarMateriales.js'

/* Valor de un material en céntimos, o null si no se sabe su precio. */
export function valorDeMaterial({ precio_unitario, cantidad }) {
  return calcularValor(precioDesdeApi(precio_unitario), cantidad)
}

/*
 * Valor de una lista de materiales, en total y por categoría:
 *   { total, sinPrecio, categorias: [{ valor, texto, total, sinPrecio }] }
 * - Los importes van en céntimos y ya redondeados: cada total es la suma de
 *   lo que se ve.
 * - Los archivados no cuentan nunca, aunque estén en la lista.
 * - Solo aparecen las categorías que tienen algún material, en el orden de la
 *   API; al final, las que no estén en sus opciones.
 */
export function calcularInventario(materiales, categorias) {
  const enUso = materiales.filter((material) => !material.archivado)
  const conocidas = categorias.map((categoria) => categoria.valor)
  // Un Set no guarda repetidos y conserva el orden
  const claves = new Set([
    ...conocidas,
    ...enUso.map((material) => material.categoria),
  ])

  return {
    ...sumarValores(enUso.map(valorDeMaterial)),
    categorias: [...claves]
      .map((clave) => [
        clave,
        enUso.filter((material) => material.categoria === clave),
      ])
      .filter(([, suyos]) => suyos.length > 0)
      .map(([clave, suyos]) => ({
        valor: clave,
        texto: textoDeOpcion(categorias, clave),
        ...sumarValores(suyos.map(valorDeMaterial)),
      })),
  }
}
