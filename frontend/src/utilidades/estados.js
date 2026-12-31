/*
 * Une los estados de varias cargas de las que depende una pantalla:
 * - 'listo' si lo están todas;
 * - 'cargando' si alguna no ha terminado (o no ha empezado);
 * - 'error' si han terminado y alguna ha fallado.
 */
export function juntarEstados(...estados) {
  if (estados.every((estado) => estado === 'listo')) return 'listo'

  return estados.some((estado) => ['inicial', 'cargando'].includes(estado))
    ? 'cargando'
    : 'error'
}
