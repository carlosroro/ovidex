import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import { materialDePrueba } from '../pruebas/materiales.js'
import {
  altaYaGuardada,
  camposCambiados,
  camposDeMaterial,
  camposDelAlta,
  horaDelCambio,
  prepararEnvio,
  pudoGuardarse,
} from './envio.js'

const segundos = (hora) => new Date(hora).getTime() / 1000

const antes = camposDeMaterial(
  materialDePrueba({
    nombre: 'Comedero de prueba',
    cantidad: 10,
    ubicacion: 'Nave de prueba 1',
    precio_unitario: '33.333333',
    fecha_compra: { fecha: '2021-01-01', precision: 'anio' },
  }),
)

describe('camposCambiados', () => {
  it('sin tocar nada, no hay cambios', () => {
    expect(
      camposCambiados(antes, {
        ...antes,
        // Lo que devuelve el formulario: otro objeto igual, espacios y vacíos
        fecha_compra: { precision: 'anio', fecha: '2021-01-01' },
        nombre: ' Comedero  de prueba ',
        notas: '  ',
      }),
    ).toEqual({})
  })

  it('solo lo que ha cambiado: el precio no va al cambiar la cantidad', () => {
    expect(camposCambiados(antes, { ...antes, cantidad: 2 })).toEqual({
      cantidad: 2,
    })
  })

  it('un dato que se vacía va como null', () => {
    expect(
      camposCambiados(antes, {
        ...antes,
        ubicacion: '',
        precio_unitario: null,
        fecha_compra: null,
      }),
    ).toEqual({ ubicacion: null, precio_unitario: null, fecha_compra: null })
  })

  it('la misma fecha con otra precisión es un cambio', () => {
    const fecha_compra = { fecha: '2021-01-01', precision: 'exacta' }

    expect(camposCambiados(antes, { ...antes, fecha_compra })).toEqual({
      fecha_compra,
    })
  })

  it('un campo de un envío en duda va aunque vuelva a su valor', () => {
    // Había 10, se envió 8 sin recibir respuesta y se vuelve a poner 10
    expect(camposCambiados(antes, antes, { cantidad: 8 })).toEqual({
      cantidad: 10,
    })
  })
})

describe('horaDelCambio', () => {
  const ahora = new Date('2026-01-10T12:00:00.900Z')

  it('es la del móvil, con su diferencia horaria', () => {
    const hora = horaDelCambio([null, undefined], ahora)

    expect(hora).toMatch(/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/)
    expect(segundos(hora)).toBe(segundos('2026-01-10T12:00:00Z'))
  })

  it.each([
    ['anterior', '2026-01-10T11:00:00+00:00', '2026-01-10T12:00:00Z'],
    ['del mismo segundo', '2026-01-10T12:00:00+00:00', '2026-01-10T12:00:01Z'],
    // El reloj de este móvil va 5 minutos atrasado
    ['posterior', '2026-01-10T12:05:00+00:00', '2026-01-10T12:05:01Z'],
  ])('si el último cambio visto es %s', (_, ultimo, esperada) => {
    expect(segundos(horaDelCambio([ultimo], ahora))).toBe(segundos(esperada))
  })
})

describe('prepararEnvio', () => {
  beforeEach(() => {
    vi.useFakeTimers({ now: new Date('2026-01-10T12:00:00Z') })
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('un cambio lleva un id nuevo; un alta, el del material', () => {
    const uno = prepararEnvio({ cantidad: 8 })
    const otro = prepararEnvio({ cantidad: 8 })

    expect(uno.campos).toEqual({ cantidad: 8 })
    expect(uno.id).not.toBe(otro.id)
    expect(prepararEnvio(antes, { id: 'material-1' }).id).toBe('material-1')
  })

  it('reintentar lo mismo manda exactamente el mismo envío', () => {
    const anterior = prepararEnvio({
      cantidad: 8,
      fecha_compra: { fecha: '2021-01-01', precision: 'anio' },
    })
    vi.advanceTimersByTime(60_000)

    expect(
      prepararEnvio(
        {
          fecha_compra: { fecha: '2021-01-01', precision: 'anio' },
          cantidad: 8,
        },
        { anterior },
      ),
    ).toBe(anterior)
  })

  it.each([
    ['otro valor', { cantidad: 7 }],
    ['un campo más', { cantidad: 8, estado: 'regular' }],
  ])('si cambia algo (%s), es otro cambio y posterior', (_, campos) => {
    const anterior = prepararEnvio({ cantidad: 8 })
    // En el mismo segundo: aun así tiene que ganar al anterior
    const nuevo = prepararEnvio(campos, { anterior })

    expect(nuevo.id).not.toBe(anterior.id)
    expect(nuevo.campos).toEqual(campos)
    expect(segundos(nuevo.cambiado_el)).toBe(segundos(anterior.cambiado_el) + 1)
  })

  it('un alta corregida conserva el id del material', () => {
    const anterior = prepararEnvio(antes, { id: 'material-1' })
    const nuevo = prepararEnvio(
      { ...antes, cantidad: 12 },
      { anterior, id: 'material-1' },
    )

    expect(nuevo.id).toBe('material-1')
    expect(nuevo.campos.cantidad).toBe(12)
  })
})

describe('errores al guardar', () => {
  it.each([
    ['sin conexión', { tipo: 'red' }, true],
    ['fallo del servidor', { tipo: 'http', estado: 500 }, true],
    ['datos no válidos', { tipo: 'http', estado: 422 }, false],
    ['carpeta que no se puede renombrar', { tipo: 'http', estado: 409 }, false],
  ])('%s: ¿pudo guardarse?', (_, error, esperado) => {
    expect(pudoGuardarse(new ErrorApi(error))).toBe(esperado)
  })

  it('reconoce un alta que ya estaba guardada', () => {
    const conErrores = (errors) =>
      new ErrorApi({ tipo: 'http', estado: 422, datos: { errors } })

    expect(altaYaGuardada(conErrores({ id: ['Ya existe'] }))).toBe(true)
    expect(altaYaGuardada(conErrores({ 'campos.nombre': ['x'] }))).toBe(false)
    expect(altaYaGuardada(new ErrorApi({ tipo: 'red' }))).toBe(false)
  })
})

it('camposDelAlta da los del alta, para no deshacer lo de otra persona', () => {
  const ficha = {
    ...materialDePrueba({ cantidad: 10, ubicacion: 'Nave de prueba 2' }),
    historial: [
      {
        tipo: 'edicion',
        cambios: [
          {
            campo: 'ubicacion',
            valor_anterior: 'Nave de prueba 1',
            valor_nuevo: 'Nave de prueba 2',
          },
        ],
      },
      {
        tipo: 'alta',
        cambios: Object.entries(antes).map(([campo, valor]) => ({
          campo,
          valor_anterior: null,
          valor_nuevo: valor,
        })),
      },
    ],
  }

  // El usuario solo ha corregido la cantidad; la ubicación la cambió otro
  expect(
    camposCambiados(camposDelAlta(ficha), { ...antes, cantidad: 12 }),
  ).toEqual({ cantidad: 12 })
})
