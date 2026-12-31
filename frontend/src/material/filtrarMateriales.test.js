import { describe, expect, it } from 'vitest'
import { materialDePrueba, OPCIONES_DE_PRUEBA } from '../pruebas/materiales.js'
import {
  buscarNombreRepetido,
  filtrarMateriales,
  hayFiltros,
  textoDeOpcion,
  ubicacionesDe,
} from './filtrarMateriales.js'

const comedero = materialDePrueba({
  nombre: 'Comedero de prueba',
  categoria: 'comederos',
  ubicacion: 'Nave de prueba 1',
})
const metalico = materialDePrueba({
  nombre: 'Comedero metálico de prueba',
  categoria: 'comederos',
  ubicacion: 'Nave de prueba 2',
  estado: 'para_reparar',
})
const bebedero = materialDePrueba({
  nombre: 'Bebedero de prueba',
  categoria: 'bebederos',
  ubicacion: 'nave de prueba 1',
})
const archivado = materialDePrueba({
  nombre: 'Archivado de prueba',
  archivado: true,
})
const todos = [comedero, metalico, bebedero, archivado]

describe('filtrarMateriales', () => {
  it.each([
    ['sin filtros, los no archivados', {}, [comedero, metalico, bebedero]],
    ['solo los archivados', { archivados: true }, [archivado]],
    ['por nombre, sin tildes', { buscar: ' METALICO ' }, [metalico]],
    ['por categoría', { categoria: 'comederos' }, [comedero, metalico]],
    ['por estado', { estado: 'para_reparar' }, [metalico]],
    [
      'por ubicación, aunque esté escrita distinta',
      { ubicacion: 'Nave de prueba 1' },
      [comedero, bebedero],
    ],
    [
      'todo a la vez',
      {
        buscar: 'prueba',
        categoria: 'comederos',
        ubicacion: 'Nave de prueba 1',
        estado: 'bueno',
      },
      [comedero],
    ],
    ['sin resultados', { buscar: 'nada' }, []],
  ])('%s', (_, filtros, esperados) => {
    expect(filtrarMateriales(todos, filtros)).toEqual(esperados)
  })
})

it('hayFiltros: con búsqueda o algún filtro, pero no por ver los archivados', () => {
  expect(hayFiltros()).toBe(false)
  expect(hayFiltros({ buscar: '  ', archivados: true })).toBe(false)
  expect(hayFiltros({ buscar: 'x' })).toBe(true)
  expect(hayFiltros({ ubicacion: 'Nave de prueba 1' })).toBe(true)
})

it('ubicacionesDe: ordenadas, sin vacías ni repetidas', () => {
  expect(ubicacionesDe([metalico, comedero, bebedero, archivado])).toEqual([
    'Nave de prueba 1',
    'Nave de prueba 2',
  ])
})

describe('buscarNombreRepetido', () => {
  it('encuentra otro que se llama igual, salvo mayúsculas y tildes', () => {
    expect(buscarNombreRepetido(todos, 'comedero METALICO de prueba')).toBe(
      metalico,
    )
    expect(buscarNombreRepetido(todos, 'Archivado de prueba')).toBe(archivado)
  })

  it('no cuenta el que se está editando ni los parecidos', () => {
    expect(buscarNombreRepetido(todos, comedero.nombre, comedero.id)).toBeNull()
    expect(buscarNombreRepetido(todos, 'Comedero')).toBeNull()
  })
})

it('textoDeOpcion: su texto o, si no se conoce, su valor', () => {
  const { categorias } = OPCIONES_DE_PRUEBA

  expect(textoDeOpcion(categorias, 'inventada')).toBe('Categoría inventada')
  expect(textoDeOpcion(categorias, 'desconocida')).toBe('desconocida')
})
