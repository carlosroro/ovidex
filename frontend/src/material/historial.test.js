import { describe, expect, it } from 'vitest'
import { OPCIONES_DE_PRUEBA } from '../pruebas/materiales.js'
import { entradasDelHistorial, textosSinAplicar } from './historial.js'

const UNO = { id: 'u1', nombre: 'Usuario de Prueba Uno' }
const DOS = { id: 'u2', nombre: 'Usuario de Prueba Dos' }

// Horas sin zona: las del móvil, sea cual sea la zona de quien pasa la prueba
const a = (hora) => `2026-01-10T${hora}:00`

let numero = 0
function operacion(hora, cambios, resto = {}) {
  numero += 1
  return {
    id: `op-${numero}`,
    tipo: 'edicion',
    foto_id: null,
    cambiado_el: a(hora),
    ordenado_el: a(hora),
    recibido_el: a(hora),
    hora_adelantada: false,
    autor: UNO,
    cambios,
    ...resto,
  }
}
const cambio = (campo, valor_anterior, valor_nuevo, aplicado = true) => ({
  campo,
  valor_anterior,
  valor_nuevo,
  aplicado,
})
const entradas = (...historial) =>
  entradasDelHistorial(historial, OPCIONES_DE_PRUEBA)
// Los importes llevan espacios fijos; aquí se comparan con normales
const linea = (...datos) =>
  entradas(operacion('10:00', [cambio(...datos)]))[0].lineas[0].texto.replace(
    /\u00a0/g,
    ' ',
  )

describe('entradasDelHistorial', () => {
  it.each([
    ['cantidad', 10, 8, 'Cantidad: de 10 a 8'],
    ['estado', 'bueno', 'para_reparar', 'Estado: de Bueno a Para reparar'],
    ['categoria', 'otros', 'comederos', 'Categoría: de Otros a Comederos'],
    ['nombre', 'A de prueba', 'B', 'Nombre: de «A de prueba» a «B»'],
    [
      'precio_unitario',
      '10.000000',
      '33.333333',
      'Precio por unidad: de 10,00 € a ≈ 33,33 €',
    ],
    [
      'fecha_compra',
      { fecha: '2021-01-01', precision: 'anio' },
      { fecha: '2021-03-14', precision: 'exacta' },
      'Fecha de compra: de 2021 (aprox.) a 14/03/2021',
    ],
    ['ubicacion', null, 'Nave', 'Ubicación: se añadió «Nave»'],
    ['ubicacion', 'Nave', null, 'Ubicación: se quitó (era «Nave»)'],
    ['archivado', false, true, 'Se archivó'],
    ['archivado', true, false, 'Se reactivó'],
    ['foto_principal_id', null, 'f1', 'Se cambió la foto principal'],
  ])('%s: de %j a %j', (campo, antes, ahora, texto) => {
    expect(linea(campo, antes, ahora)).toBe(texto)
  })

  it('una entrada por operación, con quién y cuándo', () => {
    const [entrada] = entradas(
      operacion('19:50', [
        cambio('cantidad', 10, 8),
        cambio('ubicacion', null, 'Nave de prueba 1'),
      ]),
    )

    expect(entrada.lineas).toHaveLength(2)
    expect(entrada.autor).toBe('Usuario de Prueba Uno')
    expect(entrada.momento).toBe('10/01/2026 a las 19:50')
  })

  it('el alta y las fotos llevan su propio título', () => {
    const titulos = entradas(
      operacion('12:00', [], { tipo: 'foto_borrada' }),
      operacion('11:00', [], { tipo: 'foto_anadida' }),
      operacion('10:00', [cambio('cantidad', null, 10)], { tipo: 'alta' }),
    ).map((entrada) => [entrada.titulo, entrada.lineas.length])

    expect(titulos).toEqual([
      ['Se borró una foto', 0],
      ['Se añadió una foto', 0],
      ['Se añadió al inventario', 0],
    ])
  })

  it('no muestra lo que se envió sin cambiar de valor', () => {
    expect(
      entradas(
        operacion('11:00', [cambio('cantidad', 8, 8)]),
        operacion('10:00', [
          cambio('cantidad', 10, 8),
          cambio('estado', 'bueno', 'bueno'),
        ]),
      ).map((entrada) => entrada.lineas.map((l) => l.campo)),
    ).toEqual([['cantidad']])
  })

  it('un cambio no aplicado dice qué se quiso poner, quién ganó y con qué', () => {
    // A las 10:05 el otro puso 9; el 8 de las 10:00 llegó más tarde
    const [, perdido] = entradas(
      operacion('10:05', [cambio('cantidad', 10, 9)], { autor: DOS }),
      operacion('10:00', [cambio('cantidad', 9, 8, false)], {
        recibido_el: a('10:30'),
      }),
    )

    expect(perdido.lineas[0]).toEqual({
      campo: 'cantidad',
      texto: 'Cantidad: se quiso poner 8',
      motivo:
        'No se aplicó: Usuario de Prueba Dos lo cambió después, el 10/01/2026 a las 10:05, y puso 9.',
    })
  })

  it('el motivo no nombra un cambio que llegó más tarde que ese', () => {
    const [, , perdido] = entradas(
      operacion('11:00', [cambio('cantidad', 9, 7)]),
      operacion('10:05', [cambio('cantidad', 10, 9)], { autor: DOS }),
      operacion('10:00', [cambio('cantidad', 9, 8, false)], {
        recibido_el: a('10:30'),
      }),
    )

    expect(perdido.lineas[0].motivo).toMatch(/Prueba Dos .* y puso 9\.$/)
  })

  it('una foto principal que ya se había borrado tiene otro motivo', () => {
    const [, elegida] = entradas(
      operacion('10:05', [], { tipo: 'foto_borrada', foto_id: 'f1' }),
      operacion('10:00', [cambio('foto_principal_id', null, 'f1', false)], {
        recibido_el: a('10:30'),
      }),
    )

    expect(elegida.lineas[0].motivo).toBe(
      'No se aplicó: esa foto ya se había borrado.',
    )
  })

  it('con el móvil adelantado, dice lo que marcaba', () => {
    const [entrada] = entradas(
      operacion('10:00', [cambio('cantidad', 10, 8)], {
        cambiado_el: a('13:00'),
        hora_adelantada: true,
      }),
    )

    expect(entrada.momento).toBe('10/01/2026 a las 10:00')
    expect(entrada.horaAdelantada).toBe('10/01/2026 a las 13:00')
  })
})

describe('textosSinAplicar', () => {
  it('dice el campo, el valor que ha quedado y quién lo puso', () => {
    const ficha = {
      cantidad: 9,
      ubicacion: null,
      archivado: true,
      historial: [
        operacion(
          '10:05',
          [
            cambio('cantidad', 10, 9),
            cambio('ubicacion', 'Nave', null),
            cambio('archivado', false, true),
          ],
          { autor: DOS },
        ),
      ],
    }
    const quien = 'Lo cambió Usuario de Prueba Dos el 10/01/2026 a las 10:05.'

    expect(
      textosSinAplicar(
        ficha,
        ['cantidad', 'ubicacion', 'archivado'],
        OPCIONES_DE_PRUEBA,
      ),
    ).toEqual([
      `Cantidad: ha quedado 9. ${quien}`,
      `Ubicación: ha quedado sin indicar. ${quien}`,
      `El material ha quedado archivado. ${quien}`,
    ])
  })
})
