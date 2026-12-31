import { describe, expect, it } from 'vitest'
import { materialDePrueba, OPCIONES_DE_PRUEBA } from '../pruebas/materiales.js'
import { calcularInventario, valorDeMaterial } from './valorMaterial.js'

const { categorias } = OPCIONES_DE_PRUEBA

const con = (categoria, precio_unitario, cambios) =>
  materialDePrueba({ categoria, precio_unitario, ...cambios })

it('valorDeMaterial: con el precio guardado, no con el redondeado', () => {
  expect(valorDeMaterial(con('otros', '33.333333', { cantidad: 3 }))).toBe(
    10000n,
  )
  expect(valorDeMaterial(con('otros', null, { cantidad: 3 }))).toBeNull()
})

describe('calcularInventario', () => {
  it('suma por categoría, en el orden de la API, y en total', () => {
    const inventario = calcularInventario(
      [
        con('bebederos', '20.000000'),
        con('comederos', '100.000000'),
        con('comederos', '50.500000'),
      ],
      categorias,
    )

    expect(inventario).toEqual({
      total: 17050n,
      sinPrecio: 0,
      categorias: [
        { valor: 'comederos', texto: 'Comederos', total: 15050n, sinPrecio: 0 },
        { valor: 'bebederos', texto: 'Bebederos', total: 2000n, sinPrecio: 0 },
      ],
    })
  })

  it('cuenta aparte los que no tienen precio; un precio 0 sí lo es', () => {
    const inventario = calcularInventario(
      [
        con('otros', '10.000000'),
        con('otros', null),
        con('otros', null),
        con('otros', '0.000000'),
      ],
      categorias,
    )

    expect(inventario).toMatchObject({ total: 1000n, sinPrecio: 2 })
    expect(inventario.categorias).toMatchObject([
      { total: 1000n, sinPrecio: 2 },
    ])
  })

  it('los archivados no cuentan nunca', () => {
    const inventario = calcularInventario(
      [con('otros', '50.000000', { archivado: true })],
      categorias,
    )

    expect(inventario).toEqual({ total: 0n, sinPrecio: 0, categorias: [] })
  })

  it('una categoría que no está en las opciones no se pierde', () => {
    const inventario = calcularInventario(
      [con('nueva', '5.000000'), con('otros', '1.000000')],
      categorias,
    )

    expect(inventario.total).toBe(600n)
    expect(inventario.categorias.map((c) => c.texto)).toEqual([
      'Otros',
      'nueva',
    ])
  })
})
