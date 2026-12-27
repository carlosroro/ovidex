import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import { guardarConteos, obtenerConteosDelDia } from '../api/conteos.js'
import { CensoContext } from '../censo/contexto.js'
import { ConteosContext } from '../conteos/contexto.js'
import { LotesContext } from '../lotes/contexto.js'
import DiaConteo from './DiaConteo.jsx'

vi.mock('../api/conteos.js', () => ({
  guardarConteos: vi.fn(),
  obtenerConteosDelDia: vi.fn(),
}))

const AYER = '2026-01-09'
const HOY = '2026-01-10'
const LOTES = [
  { id: 'a', nombre: 'Lote A', cuenta_corderos: false },
  { id: 'p', nombre: 'Paridas', cuenta_corderos: true },
]
// En el censo de ahora, el lote A tiene 11 adultos
const CENSO = Array.from({ length: 11 }, (_, i) => ({
  id: `a-${i}`,
  sexo: 'hembra',
  estado: 'activa',
  lote_id: 'a',
}))

// Hora local → texto en UTC, como lo da la API
const hora = (dia, h, min = 0) => new Date(2026, 0, dia, h, min).toISOString()

function conteo(cambios = {}) {
  const contado_el = cambios.contado_el ?? hora(9, 20)
  return {
    id: 'c1',
    lote: { id: 'a', nombre: 'Lote A' },
    fecha: AYER,
    contado_el,
    ordenado_el: contado_el,
    hora_adelantada: false,
    adultos: 10,
    adultos_esperados: 12,
    corderos: null,
    lotes_previstos: 1,
    creado_por: { id: 'uno', nombre: 'Prueba Uno' },
    ...cambios,
  }
}

const recargarHoy = vi.fn()

function pintar(fecha = AYER, { estadoCenso = 'listo' } = {}) {
  render(
    <MemoryRouter
      initialEntries={[
        {
          pathname: `/rebano/conteo/historial/${fecha}`,
          state: { historial: '?periodo=3m' },
        },
      ]}
    >
      <LotesContext value={{ lotes: LOTES, recargar: vi.fn() }}>
        <CensoContext
          value={{ animales: CENSO, estado: estadoCenso, recargar: vi.fn() }}
        >
          <ConteosContext value={{ recargar: recargarHoy }}>
            <Routes>
              <Route
                path="/rebano/conteo/historial/:fecha"
                element={<DiaConteo />}
              />
            </Routes>
          </ConteosContext>
        </CensoContext>
      </LotesContext>
    </MemoryRouter>,
  )
}

const tarjeta = async (nombre) =>
  within(await screen.findByRole('group', { name: nombre }))
const pulsar = (elemento) => userEvent.click(elemento)
const hoja = () => within(screen.getByRole('dialog'))
const abrirHoja = async (nombre = 'Lote A') =>
  pulsar(
    (await tarjeta(nombre)).getByRole('button', { name: `Corregir ${nombre}` }),
  )
const mas = (que = 'Adultos', de = 'Lote A') =>
  hoja().getByRole('button', { name: `Añadir uno: ${que} de ${de}` })
const guardar = () => hoja().getByRole('button', { name: /^Guardar en/ })

describe('Detalle de un día', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 0, 10, 9, 15))
    recargarHoy.mockReset()
    guardarConteos.mockReset()
    obtenerConteosDelDia.mockReset().mockResolvedValue([conteo()])
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  // --- Detalle ---

  it('muestra el día, lo contado, lo esperado entonces y el autor', async () => {
    pintar()

    const lote = await tarjeta('Lote A')
    expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent(
      'Viernes, 09/01/2026',
    )
    expect(screen.getByText('Conteo · Ayer')).toBeInTheDocument()
    expect(lote.getByText('10 contados · 12 en el censo')).toBeInTheDocument()
    expect(lote.getByText('Faltan 2')).toBeInTheDocument()
    expect(lote.getByText('Prueba Uno, 20:00')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Historial' })).toHaveAttribute(
      'href',
      '/rebano/conteo/historial?periodo=3m',
    )
  })

  it('indica los corderos sin contar, y los contados "Sin comparar"', async () => {
    obtenerConteosDelDia.mockResolvedValue([
      conteo({ corderos: 4 }),
      conteo({ id: 'c2', lote: { id: 'p', nombre: 'Paridas' } }),
    ])
    pintar()

    expect(
      (await tarjeta('Lote A')).getByText('4 corderos · Sin comparar'),
    ).toBeInTheDocument()
    expect(
      (await tarjeta('Paridas')).getByText('Corderos sin contar'),
    ).toBeInTheDocument()
  })

  it('un día incompleto dice cuántos lotes faltaron, sin ofrecer añadirlos', async () => {
    obtenerConteosDelDia.mockResolvedValue([conteo({ lotes_previstos: 3 })])
    pintar()

    expect(
      await screen.findByText('Incompleto: 1 de 3 lotes'),
    ).toBeInTheDocument()
    expect(screen.getByText('Faltaron 2 lotes por contar.')).toBeInTheDocument()
    expect(screen.getAllByRole('button')).toHaveLength(1)
  })

  it('despliega los sustituidos, con su autor y su hora', async () => {
    obtenerConteosDelDia.mockResolvedValue([
      conteo({
        id: 'c0',
        adultos: 9,
        contado_el: hora(9, 19),
        creado_por: { id: 'dos', nombre: 'Prueba Dos' },
      }),
      conteo(),
    ])
    pintar()

    const lote = await tarjeta('Lote A')
    expect(lote.getByText('Faltan 2')).toBeInTheDocument()
    expect(lote.getByText('9 adultos')).not.toBeVisible()

    await pulsar(lote.getByText('1 conteo sustituido'))

    expect(lote.getByText('9 adultos')).toBeVisible()
    expect(lote.getByText('Prueba Dos, 19:00')).toBeVisible()
  })

  it('marca la hora del móvil adelantada, con las dos horas', async () => {
    obtenerConteosDelDia.mockResolvedValue([
      conteo({
        contado_el: hora(9, 21),
        ordenado_el: hora(9, 20),
        hora_adelantada: true,
      }),
    ])
    pintar()

    expect(
      await screen.findByText(/^Hora del móvil adelantada/),
    ).toHaveTextContent('marcaba 21:00 y se ha usado 20:00')
  })

  it.each(['2026-02-31', 'hola'])(
    'con una fecha no válida (%s) no pregunta al servidor',
    (fecha) => {
      pintar(fecha)

      expect(screen.getByText('Ese día no hay conteos')).toBeInTheDocument()
      expect(obtenerConteosDelDia).not.toHaveBeenCalled()
    },
  )

  it('un día sin conteos enlaza al historial', async () => {
    obtenerConteosDelDia.mockResolvedValue([])
    pintar()

    expect(
      await screen.findByText('Ese día no hay conteos'),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('link', { name: 'Ir al historial' }),
    ).toBeInTheDocument()
  })

  // --- Corregir ---

  it('la hoja deja claro qué día se corrige y compara con el censo de entonces', async () => {
    pintar()

    await abrirHoja()
    expect(hoja().getByText(/^Conteo del día/)).toHaveTextContent(
      'Conteo del día · Ayer Viernes, 09/01/2026',
    )
    // 12 aquel día; ahora hay 11
    expect(hoja().getByText('Censo de aquel día: 12')).toBeInTheDocument()
    expect(hoja().getByRole('button', { name: 'Sin cambios' })).toBeDisabled()

    await pulsar(mas())

    expect(hoja().getByText('Falta 1')).toBeInTheDocument()
    expect(guardar()).toHaveTextContent('Guardar en el 09/01/2026')
  })

  it('corrige un día pasado: el anterior queda entre los sustituidos', async () => {
    pintar()
    await abrirHoja()
    await pulsar(mas())
    await pulsar(mas())
    guardarConteos.mockImplementation(async ([envio]) => {
      const nuevo = conteo({ ...envio, lote: LOTES[0] })
      obtenerConteosDelDia.mockResolvedValue([conteo(), nuevo])
      return [nuevo]
    })

    await pulsar(guardar())

    expect(guardarConteos.mock.calls[0][0][0]).toMatchObject({
      lote_id: 'a',
      fecha: AYER,
      adultos: 12,
      adultos_esperados: 12,
    })
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(
      screen.getByText('Corregido el conteo del 09/01/2026'),
    ).toBeInTheDocument()
    const lote = await tarjeta('Lote A')
    expect(await lote.findByText('Cuadra')).toBeInTheDocument()
    expect(lote.getByText('1 conteo sustituido')).toBeInTheDocument()
    // Se corrigió otro día: se ve la fecha, no solo la hora
    expect(lote.getByText('Prueba Uno, 10/01/2026 09:15')).toBeInTheDocument()
    expect(recargarHoy).not.toHaveBeenCalled()
  })

  it('al corregir hoy compara con el censo actual y actualiza la pantalla de conteo', async () => {
    obtenerConteosDelDia.mockResolvedValue([
      conteo({ fecha: HOY, contado_el: hora(10, 8) }),
    ])
    pintar(HOY)
    await abrirHoja()
    await pulsar(mas())
    expect(hoja().getByText('Censo: 11')).toBeInTheDocument()
    guardarConteos.mockImplementation(async ([envio]) => [
      conteo({ ...envio, lote: LOTES[0] }),
    ])

    await pulsar(guardar())

    expect(guardarConteos.mock.calls[0][0][0]).toMatchObject({
      fecha: HOY,
      adultos_esperados: 11,
    })
    expect(recargarHoy).toHaveBeenCalled()
  })

  it('hoy, sin el censo cargado, no se puede corregir', async () => {
    obtenerConteosDelDia.mockResolvedValue([conteo({ fecha: HOY })])
    pintar(HOY, { estadoCenso: 'error' })

    expect(
      (await tarjeta('Lote A')).getByRole('button', { name: /Corregir/ }),
    ).toBeDisabled()
  })

  it('cancelar no guarda nada, y al volver a abrir está lo guardado', async () => {
    pintar()
    await abrirHoja()
    await pulsar(mas())

    await pulsar(hoja().getByRole('button', { name: 'Cancelar' }))

    expect(guardarConteos).not.toHaveBeenCalled()
    await abrirHoja()
    expect(hoja().getByRole('textbox')).toHaveValue('10')
  })

  it('si falla conserva lo escrito y reenvía lo mismo; al cancelar pregunta si llegó', async () => {
    pintar()
    await abrirHoja()
    await pulsar(mas())
    guardarConteos.mockRejectedValue(new ErrorApi({ tipo: 'red' }))

    await pulsar(guardar())
    expect(hoja().getByRole('alert')).toHaveTextContent('Lo escrito sigue aquí')
    expect(hoja().getByRole('textbox')).toHaveValue('11')

    await pulsar(guardar())
    expect(guardarConteos.mock.calls[1]).toEqual(guardarConteos.mock.calls[0])

    expect(obtenerConteosDelDia).toHaveBeenCalledTimes(1)
    await pulsar(hoja().getByRole('button', { name: 'Cancelar' }))
    expect(obtenerConteosDelDia).toHaveBeenCalledTimes(2)
  })

  it('sin adultos pide el número', async () => {
    pintar()
    await abrirHoja()
    await userEvent.clear(hoja().getByRole('textbox'))
    await pulsar(guardar())

    expect(hoja().getByRole('textbox')).toHaveAccessibleDescription(
      'Escribe el número de adultos',
    )
    expect(guardarConteos).not.toHaveBeenCalled()
  })

  it('solo ofrece los corderos donde se cuentan', async () => {
    obtenerConteosDelDia.mockResolvedValue([
      conteo(),
      conteo({ id: 'c2', lote: { id: 'p', nombre: 'Paridas' } }),
    ])
    pintar()

    await abrirHoja('Lote A')
    expect(hoja().getAllByRole('textbox')).toHaveLength(1)
    await pulsar(hoja().getByRole('button', { name: 'Cancelar' }))

    await abrirHoja('Paridas')
    expect(hoja().getAllByRole('textbox')).toHaveLength(2)
  })
})
