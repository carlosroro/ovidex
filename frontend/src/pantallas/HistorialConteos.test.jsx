import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import { listarConteos } from '../api/conteos.js'
import HistorialConteos from './HistorialConteos.jsx'

vi.mock('../api/conteos.js', () => ({ listarConteos: vi.fn() }))

const conteo = (fecha, lote, cambios = {}) => ({
  id: `${fecha}-${lote}`,
  lote: { id: lote, nombre: lote },
  fecha,
  adultos: 10,
  adultos_esperados: 10,
  corderos: null,
  lotes_previstos: 1,
  ...cambios,
})

function Direccion() {
  const { pathname, search, state } = useLocation()
  return (
    <p data-testid="direccion">
      {pathname + search} {state?.historial}
    </p>
  )
}

function pintar(busqueda = '') {
  render(
    <MemoryRouter initialEntries={[`/rebano/conteo/historial${busqueda}`]}>
      <Routes>
        <Route path="/rebano/conteo/historial" element={<HistorialConteos />} />
        <Route path="*" element={null} />
      </Routes>
      <Direccion />
    </MemoryRouter>,
  )
}

const dia = (texto) => screen.findByRole('link', { name: new RegExp(texto) })
const boton = (name) => screen.getByRole('button', { name })
const direccion = () => screen.getByTestId('direccion')

describe('Historial de conteos', () => {
  beforeEach(() => {
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(new Date(2026, 0, 10, 20, 0))
    listarConteos.mockReset().mockResolvedValue([])
  })

  afterEach(() => {
    vi.useRealTimers()
  })

  it('pide los últimos 30 días y no deja pasar a un periodo futuro', async () => {
    pintar()

    expect(await screen.findByText('No hay conteos')).toBeInTheDocument()
    expect(listarConteos).toHaveBeenCalledExactlyOnceWith(
      '2025-12-12',
      '2026-01-10',
    )
    expect(screen.getByText('12/12/2025 – 10/01/2026')).toBeInTheDocument()
    expect(boton('Siguiente')).toBeDisabled()
  })

  it('la lista da en texto los números del gráfico y el resultado de cada día', async () => {
    listarConteos.mockResolvedValue([
      conteo('2026-01-07', 'a', { corderos: 4 }),
      conteo('2026-01-08', 'a', { adultos: 8, lotes_previstos: 2 }),
      conteo('2026-01-08', 'b', { adultos: 12, lotes_previstos: 2 }),
      conteo('2026-01-09', 'a', { lotes_previstos: 3 }),
    ])
    pintar()

    const cuadra = await dia('Miércoles, 07/01/2026')
    expect(cuadra).toHaveTextContent('Adultos10Corderos4Total14Cuadra')

    const diferencias = await dia('Jueves, 08/01/2026')
    expect(diferencias).toHaveTextContent('Faltan 2 · Sobran 2')
    expect(diferencias).toHaveTextContent('sin contar')

    const incompleto = await dia('Viernes, 09/01/2026')
    expect(incompleto).toHaveTextContent('Incompleto: 1 de 3 lotes')
    expect(incompleto).not.toHaveTextContent('Cuadra')

    // El más reciente, primero. El día incompleto no entra en el gráfico
    expect(
      screen.getAllByRole('listitem').filter((li) => li.querySelector('a'))[0],
    ).toContainElement(incompleto)
    expect(screen.getByRole('img')).toHaveAccessibleName(
      /Adultos: entre 10 y 20, el último 20/,
    )
  })

  it('el periodo va en la dirección y pasa al detalle para poder volver', async () => {
    listarConteos.mockResolvedValue([conteo('2025-10-05', 'a')])
    pintar()

    await userEvent.click(screen.getByRole('radio', { name: '3 meses' }))
    await userEvent.click(boton('Anterior'))
    expect(direccion()).toHaveTextContent('?periodo=3m&hasta=2025-10-11')
    expect(listarConteos).toHaveBeenLastCalledWith('2025-07-13', '2025-10-11')

    await userEvent.click(await dia('05/10/2025'))
    expect(direccion()).toHaveTextContent(
      '/rebano/conteo/historial/2025-10-05 ?periodo=3m&hasta=2025-10-11',
    )
  })

  it('"Siguiente" vuelve al periodo que termina hoy', async () => {
    pintar('?periodo=30d&hasta=2025-12-11')

    await userEvent.click(boton('Siguiente'))

    expect(direccion()).toHaveTextContent(/\?periodo=30d$/)
    expect(boton('Siguiente')).toBeDisabled()
  })

  it('si falla, deja reintentar', async () => {
    listarConteos.mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
    pintar()
    expect(await screen.findByRole('alert')).toBeInTheDocument()

    await userEvent.click(boton('Reintentar'))

    expect(await screen.findByText('No hay conteos')).toBeInTheDocument()
  })

  it('si llegan desordenadas, vale la respuesta del último periodo', async () => {
    let responderPrimera
    listarConteos.mockReturnValueOnce(
      new Promise((resolver) => (responderPrimera = resolver)),
    )
    pintar()

    await userEvent.click(boton('Anterior'))
    expect(await screen.findByText('No hay conteos')).toBeInTheDocument()
    responderPrimera([conteo('2026-01-10', 'a')])
    await Promise.resolve()

    expect(screen.getByText('No hay conteos')).toBeInTheDocument()
  })
})
