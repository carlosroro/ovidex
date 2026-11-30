/*
 * Fotos inventadas para las pruebas, con la forma de las que devuelve la API
 * (FotoResource). Las direcciones no apuntan a nada real.
 */
let contador = 0

export function fotoDePrueba(cambios = {}) {
  contador += 1
  const id = cambios.id ?? `foto-${contador}`

  return {
    id,
    tipo: 'galeria',
    tomada_el: '2026-11-15T10:00:00+00:00',
    ancho: 1920,
    alto: 1440,
    autor: { id: 'u1', nombre: 'Usuario de Prueba Uno' },
    url: `/api/fotos/${id}`,
    url_miniatura: `/api/fotos/${id}/miniatura`,
    ...cambios,
  }
}

/* Una foto en la cola de subida (useSubidasFotos). */
export function subidaDePrueba(cambios = {}) {
  return {
    id: 'subida-1',
    tipo: 'galeria',
    vistaPrevia: 'blob:vista-previa-1',
    estado: 'subiendo',
    mensaje: null,
    ...cambios,
  }
}
