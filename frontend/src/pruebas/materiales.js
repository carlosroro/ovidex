/*
 * Material inventado para las pruebas, con la forma del que devuelve la API
 * (MaterialResource, en el listado).
 */
let contador = 0

export function materialDePrueba(cambios = {}) {
  contador += 1

  return {
    id: `material-${contador}`,
    nombre: `Material de prueba ${contador}`,
    categoria: 'otros',
    cantidad: 1,
    ubicacion: null,
    estado: 'bueno',
    fecha_compra: null,
    precio_unitario: null,
    notas: null,
    archivado: false,
    foto_principal_id: null,
    foto_principal: null,
    ultimo_cambio_el: '2026-01-10T09:00:00+00:00',
    ...cambios,
  }
}

/* Como las de la API, pero con una categoría que no existe en ella. */
export const OPCIONES_DE_PRUEBA = {
  categorias: [
    { valor: 'comederos', texto: 'Comederos' },
    { valor: 'bebederos', texto: 'Bebederos' },
    { valor: 'inventada', texto: 'Categoría inventada' },
    { valor: 'otros', texto: 'Otros' },
  ],
  estados: [
    { valor: 'nuevo', texto: 'Nuevo' },
    { valor: 'bueno', texto: 'Bueno' },
    { valor: 'regular', texto: 'Regular' },
    { valor: 'para_reparar', texto: 'Para reparar' },
  ],
}
