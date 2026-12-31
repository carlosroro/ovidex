import { expect, it } from 'vitest'
import { juntarEstados } from './estados.js'

it.each([
  [['listo', 'listo'], 'listo'],
  [['listo', 'inicial'], 'cargando'],
  [['error', 'cargando'], 'cargando'],
  [['error', 'listo'], 'error'],
])('juntarEstados(%j) es %s', (estados, esperado) => {
  expect(juntarEstados(...estados)).toBe(esperado)
})
