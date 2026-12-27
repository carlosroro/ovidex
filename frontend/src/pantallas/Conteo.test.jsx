import { act, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { Link, MemoryRouter, Route, Routes, useLocation } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import { guardarConteos, obtenerConteosDelDia } from '../api/conteos.js'
import { CensoContext } from '../censo/contexto.js'
import ConteosProvider from '../conteos/ConteosProvider.jsx'
import { LotesContext } from '../lotes/contexto.js'
import Conteo from './Conteo.jsx'

// La API se sustituye por funciones falsas; ConteosProvider es el de verdad
vi.mock('../api/conteos.js', () => ({
  guardarConteos: vi.fn(),
  obtenerConteosDelDia: vi.fn(),
}))

const lote = (id, nombre, cambios = {}) => ({
  id,
  nombre,
  estado: 'activo',
  cuenta_corderos: false,
  ...cambios,
})

const LOTES = [
  lote('a', 'Lote A'),
  lote('p', 'Paridas', { cuenta_corderos: true }),
  lote('v', 'Lote vacío'),
  lote('z', 'Lote archivado', { estado: 'archivado' }),
]

const animalesEn = (lote_id, cuantos) =>
  Array.from({ length: cuantos }, (_, i) => ({
    id: `${lote_id}-${i}`,
    // El primero, macho: ovejas y carneros se cuentan juntos
    sexo: i === 0 ? 'macho' : 'hembra',
    estado: 'activa',
    lote_id,
  }))

const CENSO = [...animalesEn('a', 12), ...animalesEn('p', 8)]

const guardado = (envio, cambios = {}) => ({
  ...envio,
  lote: { id: envio.lote_id, nombre: envio.lote_id },
  ordenado_el: envio.contado_el,
  hora_adelantada: false,
  creado_por: { id: 'yo', nombre: 'Prueba Uno' },
  ...cambios,
})

// Conteo del lote A guardado por otra persona a las 19:00
const deOtra = (cambios = {}) =>
  guardado(
    {
      id: 'otra',
      lote_id: 'a',
      fecha: '2026-01-10',
      contado_el: new Date(2026, 0, 10, 19, 0).toISOString(),
      adultos: 10,
      corderos: null,
      adultos_esperados: 12,
      lotes_previstos: 2,
    },
    { creado_por: { id: 'otra', nombre: 'Prueba Dos' }, ...cambios },
  )

function Direccion() {
  const { pathname, search } = useLocation()
  return <p data-testid="direccion">{pathname + search}</p>
}

const recargarCenso = vi.fn()
const recargarLotes = vi.fn()

async function pintar({
  deHoy = [],
  lotes = LOTES,
  animales = CENSO,
  estadoCenso = 'listo',
} = {}) {
  obtenerConteosDelDia.mockResolvedValue(deHoy)
  const arbol = (censo) => (
    <MemoryRouter initialEntries={['/rebano/conteo']}>
      <LotesContext value={{ lotes, estado: 'listo', recargar: recargarLotes }}>
        <CensoContext
          value={{
            animales: censo,
            estado: estadoCenso,
            recargar: recargarCenso,
          }}
        >
          <ConteosProvider>
            <Routes>
              <Route path="/rebano/conteo" element={<Conteo />} />
              <Route
                path="*"
                element={<Link to="/rebano/conteo">Volver</Link>}
              />
            </Routes>
            <Link to="/rebano/otra">Ir a otra</Link>
            <Direccion />
          </ConteosProvider>
        </CensoContext>
      </LotesContext>
    </MemoryRouter>
  )
  const { rerender } = render(arbol(animales))
  await waitFor(() =>
    expect(screen.queryByText('Cargando el conteo…')).not.toBeInTheDocument(),
  )
  return { cambiarCenso: (censo) => rerender(arbol(censo)) }
}

const tarjeta = (nombre) => within(screen.getByRole('group', { name: nombre }))
const campo = (nombre, que = 'Adultos') =>
  tarjeta(nombre).getByRole('textbox', { name: `${que} de ${nombre}` })
const mas = (nombre, que = 'Adultos') =>
  tarjeta(nombre).getByRole('button', {
    name: `Añadir uno: ${que} de ${nombre}`,
  })
const menos = (nombre) =>
  tarjeta(nombre).getByRole('button', {
    name: `Quitar uno: Adultos de ${nombre}`,
  })
const todos = (nombre) =>
  tarjeta(nombre).getByRole('button', { name: /^Están todos/ })
const deshacer = (nombre) =>
  tarjeta(nombre).queryByRole('button', { name: /^Deshacer/ })
const botonGuardar = () =>
  screen.getByRole('button', { name: /^(Guardar|Guardando|Nada que)/ })
const total = (nombre) =>
  screen.getByText(nombre, { selector: 'dt' }).nextSibling.textContent
const pulsar = (elemento) => userEvent.click(elemento)
const enviados = (n = 1) => guardarConteos.mock.calls[n - 1][0]

describe('Pantalla de conteo', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 0, 10, 20, 0))
    obtenerConteosDelDia.mockReset()
    recargarCenso.mockReset()
    guardarConteos
      .mockReset()
      .mockImplementation(async (envios) => envios.map((e) => guardado(e)))
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  // --- Qué se ve ---

  it('muestra los lotes previstos, vacíos y sin contar', async () => {
    await pintar()

    expect(
      screen.getByText('Sábado, 10/01/2026 · 0 de 2 lotes'),
    ).toBeInTheDocument()
    expect(campo('Lote A')).toHaveValue('')
    expect(tarjeta('Lote A').getByText('Censo: 12')).toBeInTheDocument()
    expect(tarjeta('Lote A').getByText('Sin contar')).toBeInTheDocument()
    expect(screen.queryByText('Lote archivado')).not.toBeInTheDocument()
    expect(botonGuardar()).toBeDisabled()
  })

  it('enlaza al historial', async () => {
    await pintar()
    expect(screen.getByRole('link', { name: 'Historial' })).toHaveAttribute(
      'href',
      '/rebano/conteo/historial',
    )
  })

  it('los lotes vacíos están plegados y también se pueden contar', async () => {
    await pintar()
    expect(screen.queryByText('Lote vacío')).not.toBeInTheDocument()

    await pulsar(screen.getByRole('button', { name: 'Lotes vacíos (1)' }))
    await pulsar(mas('Lote vacío'))

    expect(tarjeta('Lote vacío').getByText('Sobra 1')).toBeInTheDocument()
    // Con él, los lotes de hoy son tres
    await pulsar(botonGuardar())
    expect(enviados()[0]).toMatchObject({ lote_id: 'v', lotes_previstos: 3 })
  })

  it('avisa de los animales sin lote y enlaza a ellos', async () => {
    await pintar({ animales: [...CENSO, ...animalesEn(null, 2)] })

    await pulsar(
      screen.getByRole('link', {
        name: '2 animales sin lote no entran en el conteo',
      }),
    )

    expect(screen.getByTestId('direccion')).toHaveTextContent(
      '/rebano?lote=sin',
    )
  })

  it('sin lotes activos lo indica', async () => {
    await pintar({ lotes: [] })
    expect(screen.getByText('No hay lotes para contar')).toBeInTheDocument()
  })

  it('si no se puede cargar el censo no muestra ceros y deja reintentar', async () => {
    await pintar({ estadoCenso: 'error', animales: [] })
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument()
    recargarCenso.mockClear()

    await pulsar(screen.getByRole('button', { name: 'Reintentar' }))

    expect(recargarCenso).toHaveBeenCalled()
  })

  // --- Contar ---

  it('"Están todos" y después "−" dos veces: faltan 2', async () => {
    await pintar()

    await pulsar(todos('Lote A'))
    expect(campo('Lote A')).toHaveValue('12')
    expect(tarjeta('Lote A').getByText('Cuadra')).toBeInTheDocument()

    await pulsar(menos('Lote A'))
    await pulsar(menos('Lote A'))
    expect(campo('Lote A')).toHaveValue('10')
    expect(tarjeta('Lote A').getByText('Faltan 2')).toBeInTheDocument()
  })

  it('los corderos suman en los totales, sin comparar', async () => {
    await pintar()
    await pulsar(todos('Lote A'))
    await pulsar(todos('Paridas'))
    expect(
      screen.getByText('Corderos sin contar en 1 lote'),
    ).toBeInTheDocument()

    await userEvent.type(campo('Paridas', 'Corderos'), '5')

    expect(total('Adultos')).toBe('20')
    expect(total('Corderos')).toBe('5')
    expect(total('Total')).toBe('25')
    expect(tarjeta('Paridas').getByText('Sin comparar')).toBeInTheDocument()
    expect(tarjeta('Paridas').getAllByText(/Cuadra|Falta|Sobra/)).toHaveLength(
      1,
    )
    expect(tarjeta('Lote A').queryByText('Corderos')).not.toBeInTheDocument()
  })

  // --- Los tres estados y los toques sin querer ---

  it('pasa de "Sin contar" a "Sin guardar" y a "Guardado"', async () => {
    await pintar()
    await pulsar(todos('Lote A'))
    expect(tarjeta('Lote A').getByText('Sin guardar')).toBeInTheDocument()
    // Los demás no cambian
    expect(tarjeta('Paridas').getByText('Sin contar')).toBeInTheDocument()

    await pulsar(botonGuardar())

    expect(tarjeta('Lote A').getByText('Guardado')).toBeInTheDocument()
    expect(tarjeta('Lote A').getByText('Prueba Uno, 20:00')).toBeInTheDocument()
    expect(tarjeta('Paridas').getByText('Sin contar')).toBeInTheDocument()
    expect(screen.getByText(/1 de 2 lotes/)).toBeInTheDocument()
    expect(botonGuardar()).toBeDisabled()
  })

  it('tocar los números o pulsar Intro no guarda nada', async () => {
    await pintar()

    await pulsar(mas('Lote A'))
    await pulsar(todos('Lote A'))
    await userEvent.type(campo('Paridas'), '8{Enter}')

    expect(guardarConteos).not.toHaveBeenCalled()
  })

  it('"Deshacer" quita un toque sin querer', async () => {
    await pintar()
    expect(deshacer('Lote A')).not.toBeInTheDocument()
    await pulsar(mas('Lote A'))

    await pulsar(deshacer('Lote A'))

    expect(campo('Lote A')).toHaveValue('')
    expect(tarjeta('Lote A').getByText('Sin contar')).toBeInTheDocument()
    expect(botonGuardar()).toBeDisabled()
  })

  it('"Deshacer" una corrección vuelve a lo guardado', async () => {
    await pintar({ deHoy: [deOtra()] })
    await pulsar(mas('Lote A'))
    expect(
      tarjeta('Lote A').getByText('Guardado: 10 adultos · Prueba Dos, 19:00'),
    ).toBeInTheDocument()

    await pulsar(deshacer('Lote A'))

    expect(campo('Lote A')).toHaveValue('10')
    expect(tarjeta('Lote A').getByText('Guardado')).toBeInTheDocument()
  })

  // --- Guardar ---

  it('guarda solo lo contado y avisa de lo que se ha guardado', async () => {
    await pintar()
    await userEvent.type(campo('Lote A'), '10')
    expect(botonGuardar()).toHaveTextContent('Guardar 1 lote')

    await pulsar(botonGuardar())

    expect(enviados()).toHaveLength(1)
    expect(enviados()[0]).toMatchObject({
      lote_id: 'a',
      fecha: '2026-01-10',
      adultos: 10,
      corderos: null,
      adultos_esperados: 12,
      lotes_previstos: 2,
    })
    const aviso = screen.getByText('Guardado: 1 lote').closest('.aviso')
    expect(aviso).toHaveTextContent('Lote A: 10 adultos')
    expect(aviso).toHaveTextContent('Faltan 2')

    // Se queda hasta cerrarlo o tocar otro número
    await pulsar(screen.getByRole('button', { name: 'Entendido' }))
    expect(screen.queryByText('Guardado: 1 lote')).not.toBeInTheDocument()
  })

  it('el aviso desaparece al tocar otro número, y el segundo guardado solo lleva ese lote', async () => {
    await pintar()
    await pulsar(todos('Lote A'))
    await pulsar(botonGuardar())

    await pulsar(todos('Paridas'))
    expect(screen.queryByText('Guardado: 1 lote')).not.toBeInTheDocument()
    await pulsar(botonGuardar())

    expect(enviados(2).map((e) => e.lote_id)).toEqual(['p'])
  })

  it('solo con corderos pide los adultos y lleva el foco a su campo', async () => {
    await pintar()
    await pulsar(mas('Paridas', 'Corderos'))

    await pulsar(botonGuardar())

    expect(campo('Paridas')).toHaveAccessibleDescription(
      'Escribe el número de adultos',
    )
    expect(campo('Paridas')).toHaveFocus()
    expect(guardarConteos).not.toHaveBeenCalled()
  })

  it('sin conexión conserva lo contado y el reintento envía lo mismo', async () => {
    await pintar()
    await pulsar(todos('Lote A'))
    guardarConteos.mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))

    await pulsar(botonGuardar())
    expect(screen.getByRole('alert')).toHaveTextContent(
      'Lo que has contado sigue aquí',
    )
    expect(tarjeta('Lote A').getByText('Sin guardar')).toBeInTheDocument()

    vi.setSystemTime(new Date(2026, 0, 10, 20, 30))
    await pulsar(botonGuardar())
    expect(enviados(2)).toEqual(enviados(1))
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })

  it('un error de la API aparece en su lote', async () => {
    await pintar()
    await pulsar(todos('Lote A'))
    guardarConteos.mockRejectedValueOnce(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: { errors: { 'conteos.0.adultos': ['Mensaje de prueba'] } },
      }),
    )

    await pulsar(botonGuardar())

    expect(campo('Lote A')).toHaveAccessibleDescription('Mensaje de prueba')
    expect(campo('Lote A')).toHaveValue('12')
  })

  it('mientras guarda, el botón lo indica y está desactivado', async () => {
    await pintar()
    await pulsar(todos('Lote A'))
    let responder
    guardarConteos.mockReturnValueOnce(new Promise((r) => (responder = r)))

    await pulsar(botonGuardar())

    expect(botonGuardar()).toHaveTextContent('Guardando…')
    expect(botonGuardar()).toBeDisabled()
    await act(async () => responder(enviados().map((e) => guardado(e))))
    expect(screen.getByText('Guardado: 1 lote')).toBeInTheDocument()
  })

  it('indica si vale el conteo de la otra persona', async () => {
    await pintar()
    await pulsar(todos('Lote A'))
    guardarConteos.mockResolvedValueOnce([
      deOtra({ ordenado_el: new Date(2026, 0, 10, 20, 10).toISOString() }),
    ])

    await pulsar(botonGuardar())

    expect(
      screen.getByText(
        'Vale el conteo de Prueba Dos, hecho más tarde: 10 adultos',
      ),
    ).toBeInTheDocument()
    expect(campo('Lote A')).toHaveValue('10')
  })

  it('avisa si la hora del móvil está adelantada y en qué día se guardó', async () => {
    await pintar()
    await pulsar(todos('Lote A'))
    guardarConteos.mockImplementationOnce(async ([envio]) => [
      guardado(envio, { hora_adelantada: true, fecha: '2026-01-09' }),
    ])

    await pulsar(botonGuardar())

    expect(
      screen.getByText(/La hora de este móvil está adelantada/),
    ).toHaveTextContent('Se ha guardado en el día 09/01/2026.')
  })

  // --- Correcciones y conservar lo escrito ---

  it('corregir solo los corderos mantiene lo que esperaba el censo al contar', async () => {
    const { cambiarCenso } = await pintar()
    await pulsar(todos('Paridas'))
    await pulsar(botonGuardar())

    // Se mueven 3 animales fuera del lote
    cambiarCenso([...animalesEn('a', 12), ...animalesEn('p', 5)])
    expect(
      tarjeta('Paridas').getByText('Censo al contar: 8 · Ahora: 5'),
    ).toBeInTheDocument()
    await pulsar(mas('Paridas', 'Corderos'))
    await pulsar(botonGuardar())

    expect(enviados(2)[0]).toMatchObject({
      adultos: 8,
      adultos_esperados: 8,
      corderos: 1,
    })
  })

  it('lo escrito sigue ahí al ir a otra pantalla y volver', async () => {
    await pintar()
    await userEvent.type(campo('Lote A'), '11')

    await pulsar(screen.getByRole('link', { name: 'Ir a otra' }))
    await pulsar(screen.getByRole('link', { name: 'Volver' }))

    expect(campo('Lote A')).toHaveValue('11')
    expect(tarjeta('Lote A').getByText('Sin guardar')).toBeInTheDocument()
  })

  it('pasada la medianoche, lo escrito indica que es del día anterior', async () => {
    await pintar()
    await pulsar(todos('Lote A'))

    vi.setSystemTime(new Date(2026, 0, 11, 0, 5))
    await act(async () => {
      document.dispatchEvent(new Event('visibilitychange'))
    })

    expect(
      tarjeta('Lote A').getByText('Es del 10/01/2026: se guardará en ese día.'),
    ).toBeInTheDocument()
  })
})
