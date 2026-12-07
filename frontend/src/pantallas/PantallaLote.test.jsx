import { fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import { archivarLote, obtenerLote, reactivarLote } from '../api/lotes.js'
import { CensoContext } from '../censo/contexto.js'
import { LotesContext } from '../lotes/contexto.js'
import PantallaLote from './PantallaLote.jsx'

vi.mock('../api/lotes.js', () => ({
  obtenerLote: vi.fn(),
  archivarLote: vi.fn(),
  reactivarLote: vi.fn(),
}))

function animal(numero, cambios = {}) {
  return {
    id: `id-${numero}`,
    codigo_oficial: `ES${String(numero).padStart(12, '0')}`,
    nombre_o_numero: `Prueba ${numero}`,
    sexo: 'hembra',
    reproductor: false,
    fecha_nacimiento: null,
    precision_nacimiento: 'desconocida',
    estado: 'activa',
    tiene_foto_cara: true,
    tiene_foto_costado: true,
    lote_id: null,
    ...cambios,
  }
}

// Lote con 2 ovejas y 1 carnero activos (y una baja, que no cuenta)
const CENSO = [
  animal(1, { lote_id: 'lote-a' }),
  animal(2, { lote_id: 'lote-a' }),
  animal(3, { lote_id: 'lote-a', sexo: 'macho' }),
  animal(4, { lote_id: 'lote-a', estado: 'baja' }),
  animal(5, { lote_id: 'lote-b' }),
  animal(6),
]

function lote(cambios = {}) {
  return {
    id: 'lote-a',
    nombre: 'Lote de prueba A',
    notas: null,
    cuenta_corderos: false,
    estado: 'activo',
    updated_at: '2026-12-01T10:00:00+01:00',
    modificado_por: { id: 1, nombre: 'Usuario de prueba' },
    ...cambios,
  }
}

function Direccion() {
  const { pathname, search } = useLocation()
  return (
    <p data-testid="direccion">
      {pathname}
      {search}
    </p>
  )
}

function pintar({
  ruta = '/rebano/lotes/lote-a',
  animales = CENSO,
  lista = [lote()],
} = {}) {
  const lotes = {
    lotes: lista,
    estado: 'listo',
    recargar: vi.fn(),
    guardarEnLotes: vi.fn(),
  }
  const censo = {
    animales,
    estado: 'listo',
    recargar: vi.fn(),
    guardarEnCenso: vi.fn(),
  }

  render(
    <CensoContext value={censo}>
      <LotesContext value={lotes}>
        <MemoryRouter initialEntries={[ruta]}>
          <Routes>
            <Route path="/rebano/lotes/:loteId" element={<PantallaLote />} />
            <Route path="*" element={<h1>Otra pantalla</h1>} />
          </Routes>
          <Direccion />
        </MemoryRouter>
      </LotesContext>
    </CensoContext>,
  )

  return { lotes, censo }
}

const boton = (nombre) => screen.getByRole('button', { name: nombre })
const recuento = (nombre) =>
  screen.getByText(nombre, { selector: 'dt' }).nextElementSibling.textContent
const sinAnimales = CENSO.filter((a) => a.lote_id !== 'lote-a')

describe('PantallaLote', () => {
  beforeEach(() => {
    obtenerLote.mockReset()
    archivarLote.mockReset()
    reactivarLote.mockReset()
  })

  it('muestra el lote: nombre, etiquetas, recuentos, notas, animales y pie', async () => {
    obtenerLote.mockResolvedValue(
      lote({ cuenta_corderos: true, notas: 'Notas de prueba' }),
    )
    pintar()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Lote de prueba A' }),
    ).toBeInTheDocument()
    expect(
      await screen.findByText('Modificado por Usuario de prueba · 01/12/2026'),
    ).toBeInTheDocument()
    expect(screen.getByText('Se cuentan corderos')).toBeInTheDocument()
    expect(screen.queryByText('Archivado')).not.toBeInTheDocument()
    expect(recuento('Ovejas')).toBe('2')
    expect(recuento('Carneros')).toBe('1')
    expect(recuento('Total')).toBe('3')
    expect(screen.getByText('Notas de prueba')).toBeInTheDocument()

    const animales = within(screen.getByRole('region', { name: 'Animales' }))
    expect(animales.getAllByRole('link')).toHaveLength(3)
    // Sin la etiqueta de lote, que aquí sería repetida
    expect(animales.queryByText(/Lote:/)).not.toBeInTheDocument()
  })

  it('al entrar pide el lote, la lista de lotes y el censo', () => {
    obtenerLote.mockResolvedValue(lote())
    const { lotes, censo } = pintar()

    expect(obtenerLote).toHaveBeenCalledWith('lote-a')
    expect(lotes.recargar).toHaveBeenCalledTimes(1)
    expect(censo.recargar).toHaveBeenCalledTimes(1)
  })

  it('con el lote ya en la lista, se ve al momento mientras llega el detalle', () => {
    obtenerLote.mockReturnValue(new Promise(() => {}))
    pintar()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Lote de prueba A' }),
    ).toBeInTheDocument()
    expect(screen.queryByText('Cargando el lote…')).not.toBeInTheDocument()
  })

  it('pulsar un animal abre su ficha', async () => {
    obtenerLote.mockResolvedValue(lote())
    pintar()

    await userEvent.click(screen.getByRole('link', { name: /Prueba 1/ }))

    expect(screen.getByTestId('direccion')).toHaveTextContent('/rebano/id-1')
  })

  it('"Mover animales" lleva a Animales filtrada por este lote', async () => {
    obtenerLote.mockResolvedValue(lote())
    pintar()

    expect(
      screen.getByRole('link', { name: 'Mover animales' }),
    ).toHaveAttribute('href', '/rebano?lote=lote-a')
    expect(screen.getByRole('link', { name: 'Editar' })).toHaveAttribute(
      'href',
      '/rebano/lotes/lote-a/editar',
    )
  })

  it('un lote sin animales activos lo dice y tiene los recuentos a cero', async () => {
    obtenerLote.mockResolvedValue(lote())
    pintar({ animales: sinAnimales })

    expect(screen.getByText('Este lote no tiene animales')).toBeInTheDocument()
    expect(recuento('Total')).toBe('0')
    expect(boton('Archivar')).toBeEnabled()
  })

  it('con animales activos no deja archivar, explica por qué y ofrece moverlos', async () => {
    obtenerLote.mockResolvedValue(lote())
    pintar()

    expect(boton('Archivar')).toBeDisabled()
    expect(boton('Archivar')).toHaveAccessibleDescription(
      /Para archivarlo, saca antes sus animales/,
    )
    expect(
      screen.getByRole('link', { name: 'Mover sus animales a otro lote' }),
    ).toHaveAttribute('href', '/rebano?lote=lote-a')
  })

  describe('archivar', () => {
    it('pide confirmación y, al confirmar, muestra el lote archivado', async () => {
      obtenerLote.mockResolvedValue(lote())
      archivarLote.mockResolvedValue(lote({ estado: 'archivado' }))
      const { lotes } = pintar({ animales: sinAnimales })

      await userEvent.click(boton('Archivar'))
      const dialogo = screen.getByRole('alertdialog', {
        name: '¿Archivar el lote Lote de prueba A?',
      })
      expect(dialogo).toHaveAccessibleDescription(
        'No se podrán asignar animales hasta que lo reactives.',
      )
      await userEvent.click(
        within(dialogo).getByRole('button', { name: 'Archivar' }),
      )

      expect(archivarLote).toHaveBeenCalledWith('lote-a')
      expect(dialogo).not.toHaveAttribute('open')
      expect(screen.getByText('Archivado')).toBeInTheDocument()
      // El mismo botón pasa a "Reactivar" y conserva el foco
      expect(boton('Reactivar')).toHaveFocus()
      expect(
        screen.queryByRole('link', { name: 'Mover animales' }),
      ).not.toBeInTheDocument()
      expect(lotes.guardarEnLotes).toHaveBeenCalledWith(
        expect.objectContaining({ id: 'lote-a', estado: 'archivado' }),
      )
    })

    it('"Cancelar" cierra el diálogo y el lote sigue activo', async () => {
      obtenerLote.mockResolvedValue(lote())
      pintar({ animales: sinAnimales })

      await userEvent.click(boton('Archivar'))
      const dialogo = screen.getByRole('alertdialog')
      await userEvent.click(
        within(dialogo).getByRole('button', { name: 'Cancelar' }),
      )

      expect(dialogo).not.toHaveAttribute('open')
      expect(archivarLote).not.toHaveBeenCalled()
      expect(screen.queryByText('Archivado')).not.toBeInTheDocument()
      expect(boton('Archivar')).toHaveFocus()
    })

    it('Escape también cancela', async () => {
      obtenerLote.mockResolvedValue(lote())
      pintar({ animales: sinAnimales })

      await userEvent.click(boton('Archivar'))
      const dialogo = screen.getByRole('alertdialog')
      fireEvent(dialogo, new Event('cancel', { cancelable: true }))

      expect(dialogo).not.toHaveAttribute('open')
      expect(archivarLote).not.toHaveBeenCalled()
    })

    it('si el servidor dice que tiene animales activos, lo explica con el enlace para moverlos', async () => {
      obtenerLote.mockResolvedValue(lote())
      archivarLote.mockRejectedValue(
        new ErrorApi({
          tipo: 'http',
          estado: 422,
          datos: {
            message: 'No se puede archivar un lote con animales activos.',
          },
        }),
      )
      // En este móvil el lote aún parece vacío (otra persona ha movido
      // animales a él)
      const { censo } = pintar({ animales: sinAnimales })

      await userEvent.click(boton('Archivar'))
      const dialogo = screen.getByRole('alertdialog')
      await userEvent.click(
        within(dialogo).getByRole('button', { name: 'Archivar' }),
      )

      expect(dialogo).not.toHaveAttribute('open')
      const aviso = screen.getByRole('alert')
      expect(aviso).toHaveTextContent(
        'Para archivarlo, saca antes sus animales',
      )
      expect(aviso).toHaveTextContent('todavía tiene animales activos')
      expect(
        within(aviso).getByRole('link', {
          name: 'Mover sus animales a otro lote',
        }),
      ).toHaveAttribute('href', '/rebano?lote=lote-a')
      // Se actualiza el censo para que esos animales aparezcan
      expect(censo.recargar).toHaveBeenCalledTimes(2)
      expect(screen.queryByText('Archivado')).not.toBeInTheDocument()
    })

    it('sin conexión, el error se ve en el diálogo y el lote sigue activo', async () => {
      obtenerLote.mockResolvedValue(lote())
      archivarLote.mockRejectedValue(new ErrorApi({ tipo: 'red' }))
      pintar({ animales: sinAnimales })

      await userEvent.click(boton('Archivar'))
      const dialogo = screen.getByRole('alertdialog')
      await userEvent.click(
        within(dialogo).getByRole('button', { name: 'Archivar' }),
      )

      expect(dialogo).toHaveAttribute('open')
      expect(within(dialogo).getByRole('alert')).toHaveTextContent(
        'No se puede conectar con el servidor',
      )
      expect(screen.queryByText('Archivado')).not.toBeInTheDocument()
    })
  })

  describe('reactivar', () => {
    const archivado = () => lote({ estado: 'archivado' })

    it('un lote archivado se reactiva y vuelve a mostrarse activo', async () => {
      obtenerLote.mockResolvedValue(archivado())
      reactivarLote.mockResolvedValue(lote())
      const { lotes } = pintar({ animales: sinAnimales, lista: [archivado()] })

      expect(screen.getByText('Archivado')).toBeInTheDocument()
      await userEvent.click(boton('Reactivar'))

      expect(reactivarLote).toHaveBeenCalledWith('lote-a')
      expect(screen.queryByText('Archivado')).not.toBeInTheDocument()
      expect(boton('Archivar')).toBeInTheDocument()
      expect(lotes.guardarEnLotes).toHaveBeenCalledWith(
        expect.objectContaining({ estado: 'activo' }),
      )
    })

    it('si falla, avisa y el lote sigue archivado', async () => {
      obtenerLote.mockResolvedValue(archivado())
      reactivarLote.mockRejectedValue(new ErrorApi({ tipo: 'red' }))
      pintar({ animales: sinAnimales, lista: [archivado()] })

      await userEvent.click(boton('Reactivar'))

      expect(screen.getByRole('alert')).toHaveTextContent(
        'No se puede conectar con el servidor',
      )
      expect(screen.getByText('Archivado')).toBeInTheDocument()
    })
  })

  it('un lote que no existe lo dice y enlaza a la lista', async () => {
    obtenerLote.mockRejectedValue(
      new ErrorApi({ tipo: 'http', estado: 404, datos: {} }),
    )
    pintar({ ruta: '/rebano/lotes/no-existe', lista: [] })

    expect(await screen.findByText('Este lote no existe')).toBeInTheDocument()
    expect(
      screen.getByRole('link', { name: 'Ir a la lista de lotes' }),
    ).toHaveAttribute('href', '/rebano/lotes')
  })

  it('si no se puede cargar, permite reintentar', async () => {
    obtenerLote
      .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
      .mockResolvedValueOnce(lote())
    pintar({ lista: [] })

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'No se puede cargar el lote',
    )
    await userEvent.click(boton('Reintentar'))

    expect(
      await screen.findByRole('heading', {
        level: 1,
        name: 'Lote de prueba A',
      }),
    ).toBeInTheDocument()
  })
})
