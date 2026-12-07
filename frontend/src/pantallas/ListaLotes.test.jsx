import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router'
import { describe, expect, it, vi } from 'vitest'
import { CensoContext } from '../censo/contexto.js'
import { LotesContext } from '../lotes/contexto.js'
import ListaLotes from './ListaLotes.jsx'

function animal(numero, cambios = {}) {
  return {
    id: `id-${numero}`,
    codigo_oficial: `ES${String(numero).padStart(12, '0')}`,
    sexo: 'hembra',
    estado: 'activa',
    lote_id: null,
    ...cambios,
  }
}

// Ya ordenados por nombre, como los da LotesProvider
const LOTES = [
  {
    id: 'lote-a',
    nombre: 'Lote de prueba A',
    estado: 'activo',
    cuenta_corderos: false,
  },
  {
    id: 'lote-z',
    nombre: 'Lote de prueba archivado',
    estado: 'archivado',
    cuenta_corderos: false,
  },
  {
    id: 'lote-b',
    nombre: 'Lote de prueba B',
    estado: 'activo',
    cuenta_corderos: false,
  },
  {
    id: 'lote-p',
    nombre: 'Paridas de prueba',
    estado: 'activo',
    cuenta_corderos: true,
  },
]

const CENSO = [
  // Lote A: 3 hembras activas, 1 macho activo y 1 hembra de baja
  animal(1, { lote_id: 'lote-a' }),
  animal(2, { lote_id: 'lote-a' }),
  animal(3, { lote_id: 'lote-a' }),
  animal(4, { lote_id: 'lote-a', sexo: 'macho' }),
  animal(5, { lote_id: 'lote-a', estado: 'baja' }),
  // Lote B: 1 hembra
  animal(6, { lote_id: 'lote-b' }),
  // Sin lote: 2 hembras y 1 macho
  animal(7),
  animal(8),
  animal(9, { sexo: 'macho' }),
]

function Direccion() {
  const { pathname, search } = useLocation()
  return (
    <p data-testid="direccion">
      {pathname}
      {search}
    </p>
  )
}

function contextos({
  lotes = LOTES,
  estado = 'listo',
  animales = CENSO,
  estadoCenso = 'listo',
} = {}) {
  return {
    lotes: { lotes, estado, recargar: vi.fn(), guardarEnLotes: vi.fn() },
    censo: {
      animales,
      estado: estadoCenso,
      recargar: vi.fn(),
      guardarEnCenso: vi.fn(),
    },
  }
}

function arbol({ lotes, censo }, ruta) {
  return (
    <CensoContext value={censo}>
      <LotesContext value={lotes}>
        <MemoryRouter initialEntries={[ruta]}>
          <Routes>
            <Route path="/rebano/lotes" element={<ListaLotes />} />
            <Route path="*" element={<h1>Otra pantalla</h1>} />
          </Routes>
          <Direccion />
        </MemoryRouter>
      </LotesContext>
    </CensoContext>
  )
}

function pintar(opciones, ruta = '/rebano/lotes') {
  const valores = contextos(opciones)
  const { rerender } = render(arbol(valores, ruta))
  return { ...valores, rerender: (nuevos) => rerender(arbol(nuevos, ruta)) }
}

const direccion = () => screen.getByTestId('direccion').textContent
const tarjeta = (nombre) =>
  screen.getByRole('link', { name: new RegExp(nombre) })
const nombres = () =>
  screen
    .getAllByRole('listitem')
    .map((li) => li.querySelector('.tarjeta-lote__nombre').textContent)

describe('ListaLotes', () => {
  it('al entrar pide los lotes y el censo', () => {
    const { lotes, censo } = pintar()

    expect(lotes.recargar).toHaveBeenCalledTimes(1)
    expect(censo.recargar).toHaveBeenCalledTimes(1)
  })

  it('muestra las pestañas con Lotes como actual y el botón "Nuevo lote"', () => {
    pintar()

    expect(screen.getByRole('link', { name: 'Lotes' })).toHaveAttribute(
      'aria-current',
      'page',
    )
    expect(screen.getByRole('link', { name: 'Nuevo lote' })).toHaveAttribute(
      'href',
      '/rebano/lotes/nuevo',
    )
  })

  it('por defecto, los activos por nombre y al final "Sin lote"', () => {
    pintar()

    expect(screen.getByRole('radio', { name: 'Activos' })).toBeChecked()
    expect(nombres()).toEqual([
      'Lote de prueba A',
      'Lote de prueba B',
      'Paridas de prueba',
      'Sin lote',
    ])
  })

  it('cada lote lleva a su pantalla con su recuento, sin contar las bajas', () => {
    pintar()

    expect(tarjeta('Lote de prueba A')).toHaveAttribute(
      'href',
      '/rebano/lotes/lote-a',
    )
    expect(tarjeta('Lote de prueba A')).toHaveTextContent(
      '3 ovejas · 1 carnero',
    )
    expect(tarjeta('Lote de prueba B')).toHaveTextContent(
      '1 oveja · 0 carneros',
    )
  })

  it('la etiqueta "Corderos" solo en los lotes que los cuentan', () => {
    pintar()

    expect(tarjeta('Paridas de prueba')).toHaveTextContent('Corderos')
    expect(tarjeta('Lote de prueba A')).not.toHaveTextContent('Corderos')
  })

  it('"Sin lote" cuenta los activos sin lote y lleva a Animales filtrada', () => {
    pintar()

    expect(tarjeta('Sin lote')).toHaveTextContent('2 ovejas · 1 carnero')
    expect(tarjeta('Sin lote')).toHaveAttribute('href', '/rebano?lote=sin')
  })

  it('"Archivados" muestra solo los archivados, sin "Sin lote", y queda en la dirección', async () => {
    pintar()

    await userEvent.click(screen.getByRole('radio', { name: 'Archivados' }))

    expect(nombres()).toEqual(['Lote de prueba archivado'])
    expect(direccion()).toBe('/rebano/lotes?estado=archivado')

    await userEvent.click(screen.getByRole('radio', { name: 'Activos' }))
    expect(direccion()).toBe('/rebano/lotes')
  })

  it('al abrir la dirección con ?estado=archivado muestra los archivados', () => {
    pintar({}, '/rebano/lotes?estado=archivado')

    expect(screen.getByRole('radio', { name: 'Archivados' })).toBeChecked()
    expect(nombres()).toEqual(['Lote de prueba archivado'])
  })

  it('los recuentos cambian al momento cuando cambia el censo', () => {
    const valores = pintar()
    expect(tarjeta('Lote de prueba B')).toHaveTextContent('1 oveja')

    // Dos ovejas pasan de A a B (como al moverlas con Seleccionar)
    const movido = CENSO.map((a) =>
      a.id === 'id-1' || a.id === 'id-2' ? { ...a, lote_id: 'lote-b' } : a,
    )
    valores.rerender({
      lotes: valores.lotes,
      censo: { ...valores.censo, animales: movido },
    })

    expect(tarjeta('Lote de prueba A')).toHaveTextContent('1 oveja · 1 carnero')
    expect(tarjeta('Lote de prueba B')).toHaveTextContent(
      '3 ovejas · 0 carneros',
    )
  })

  it('sin el censo todavía, no muestra recuentos falsos', () => {
    pintar({ animales: [], estadoCenso: 'cargando' })

    expect(tarjeta('Lote de prueba A')).not.toHaveTextContent('ovejas')
  })

  it('mientras carga por primera vez lo indica', () => {
    pintar({ lotes: [], estado: 'cargando' })

    expect(screen.getByRole('status')).toHaveTextContent('Cargando los lotes…')
  })

  it('sin ningún lote invita a crear uno', () => {
    pintar({ lotes: [] })

    expect(screen.getByText('Todavía no hay lotes')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Crear un lote' })).toHaveAttribute(
      'href',
      '/rebano/lotes/nuevo',
    )
    expect(screen.queryByText('Sin lote')).not.toBeInTheDocument()
  })

  it('sin archivados lo dice', () => {
    pintar(
      { lotes: LOTES.filter((l) => l.estado === 'activo') },
      '/rebano/lotes?estado=archivado',
    )

    expect(screen.getByText('No hay lotes archivados')).toBeInTheDocument()
  })

  it('si no se pueden cargar, muestra el error y permite reintentar', async () => {
    const { lotes } = pintar({ lotes: [], estado: 'error' })

    expect(screen.getByRole('alert')).toHaveTextContent(
      'No se pueden cargar los lotes',
    )
    await userEvent.click(screen.getByRole('button', { name: 'Reintentar' }))

    expect(lotes.recargar).toHaveBeenCalledTimes(2)
  })

  it('pulsar un lote abre su pantalla', async () => {
    pintar()

    await userEvent.click(tarjeta('Lote de prueba B'))

    expect(direccion()).toBe('/rebano/lotes/lote-b')
    expect(
      within(document.body).getByRole('heading', { name: 'Otra pantalla' }),
    ).toBeInTheDocument()
  })
})
