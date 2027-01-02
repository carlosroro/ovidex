import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { act } from 'react'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import { actualizarLote, crearLote, obtenerLote } from '../api/lotes.js'
import { LotesContext } from '../lotes/contexto.js'
import FormularioLote from './FormularioLote.jsx'

vi.mock('../api/lotes.js', () => ({
  obtenerLote: vi.fn(),
  crearLote: vi.fn(),
  actualizarLote: vi.fn(),
}))

const UUID =
  /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

function lote(cambios = {}) {
  return {
    id: 'lote-a',
    nombre: 'Lote de prueba A',
    notas: 'Notas de prueba',
    cuenta_corderos: false,
    estado: 'activo',
    ...cambios,
  }
}

/*
 * Formulario con un historial real: se llega desde "desde" (la lista o la
 * pantalla del lote), para comprobar que al guardar el botón atrás no
 * vuelve al formulario.
 */
function pintar({
  ruta = '/rebano/lotes/nuevo',
  desde = '/rebano/lotes',
} = {}) {
  const lotes = {
    lotes: [],
    estado: 'listo',
    recargar: vi.fn(),
    guardarEnLotes: vi.fn(),
  }
  const router = createMemoryRouter(
    [
      { path: '/rebano/lotes', element: <h1>Lista de lotes</h1> },
      { path: '/rebano/lotes/nuevo', element: <FormularioLote /> },
      { path: '/rebano/lotes/:loteId', element: <h1>Pantalla del lote</h1> },
      { path: '/rebano/lotes/:loteId/editar', element: <FormularioLote /> },
    ],
    { initialEntries: [desde, ruta], initialIndex: 1 },
  )

  render(
    <LotesContext value={lotes}>
      <RouterProvider router={router} />
    </LotesContext>,
  )

  return { lotes, router }
}

const nombre = () => screen.getByLabelText('Nombre (obligatorio)')
const corderos = () =>
  screen.getByRole('checkbox', { name: 'Se cuentan corderos en este lote' })
const notas = () => screen.getByLabelText('Notas')
const guardar = () =>
  userEvent.click(screen.getByRole('button', { name: 'Guardar' }))

describe('FormularioLote: alta', () => {
  beforeEach(() => {
    crearLote.mockReset()
    actualizarLote.mockReset()
    obtenerLote.mockReset()
  })

  it('tiene el título "Nuevo lote" y los campos vacíos', () => {
    pintar()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Nuevo lote' }),
    ).toBeInTheDocument()
    expect(nombre()).toHaveValue('')
    expect(corderos()).not.toBeChecked()
    expect(notas()).toHaveValue('')
  })

  it('crea el lote con un UUID del navegador y abre su pantalla sin dejar el formulario en el historial', async () => {
    crearLote.mockImplementation(async (datos) => ({
      ...datos,
      estado: 'activo',
    }))
    const { lotes, router } = pintar()

    await userEvent.type(nombre(), '  Lote de prueba nuevo ')
    await userEvent.click(corderos())
    await guardar()

    const [enviado] = crearLote.mock.calls[0]
    expect(enviado).toEqual({
      id: expect.stringMatching(UUID),
      nombre: 'Lote de prueba nuevo',
      cuenta_corderos: true,
      notas: null,
    })
    expect(lotes.guardarEnLotes).toHaveBeenCalledWith(
      expect.objectContaining({ id: enviado.id }),
    )
    expect(router.state.location.pathname).toBe(`/rebano/lotes/${enviado.id}`)

    // Atrás vuelve a la lista, no al formulario
    await act(() => router.navigate(-1))
    expect(router.state.location.pathname).toBe('/rebano/lotes')
  })

  it('con el nombre vacío, muestra el error en el campo, le da el foco y no llama a la API', async () => {
    pintar()

    await userEvent.type(nombre(), '   ')
    await guardar()

    expect(nombre()).toHaveAccessibleDescription(/Escribe el nombre del lote\./)
    expect(nombre()).toHaveAttribute('aria-invalid', 'true')
    expect(nombre()).toHaveFocus()
    expect(crearLote).not.toHaveBeenCalled()
  })

  it('el nombre repetido se muestra junto al campo, con el mensaje del servidor', async () => {
    crearLote.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: {
          message: 'Ya existe un lote con ese nombre.',
          errors: { nombre: ['Ya existe un lote con ese nombre.'] },
        },
      }),
    )
    pintar()

    await userEvent.type(nombre(), 'Lote de prueba A')
    await guardar()

    expect(nombre()).toHaveAccessibleDescription(
      /Ya existe un lote con ese nombre\./,
    )
    expect(nombre()).toHaveFocus()
    // No hay además un aviso general repetido
    expect(screen.queryByText('No se ha guardado')).not.toBeInTheDocument()
    // Al cambiar el nombre, el error desaparece
    await userEvent.type(nombre(), ' bis')
    expect(nombre()).not.toHaveAttribute('aria-invalid')
  })

  it('mientras guarda, el botón dice "Guardando…" y está desactivado', async () => {
    crearLote.mockReturnValue(new Promise(() => {}))
    pintar()

    await userEvent.type(nombre(), 'Lote de prueba nuevo')
    await guardar()

    expect(screen.getByRole('button', { name: 'Guardando…' })).toBeDisabled()
  })

  it('sin conexión, avisa y conserva lo escrito; al reintentar envía el mismo UUID', async () => {
    crearLote
      .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
      .mockImplementationOnce(async (datos) => datos)
    const { router } = pintar()

    await userEvent.type(nombre(), 'Lote de prueba nuevo')
    await userEvent.type(notas(), 'Notas de prueba')
    await guardar()

    expect(screen.getByRole('alert')).toHaveTextContent(
      'No se puede conectar con el servidor',
    )
    expect(nombre()).toHaveValue('Lote de prueba nuevo')
    expect(notas()).toHaveValue('Notas de prueba')

    await guardar()

    const [primero, segundo] = crearLote.mock.calls.map((c) => c[0])
    expect(segundo.id).toBe(primero.id)
    expect(router.state.location.pathname).toBe(`/rebano/lotes/${primero.id}`)
  })

  it('"Cancelar" vuelve a la lista sin guardar', async () => {
    const { router } = pintar()

    await userEvent.type(nombre(), 'Lote de prueba nuevo')
    await userEvent.click(screen.getByRole('link', { name: 'Cancelar' }))

    expect(router.state.location.pathname).toBe('/rebano/lotes')
    expect(crearLote).not.toHaveBeenCalled()
  })
})

describe('FormularioLote: edición', () => {
  const editar = {
    ruta: '/rebano/lotes/lote-a/editar',
    desde: '/rebano/lotes/lote-a',
  }

  beforeEach(() => {
    crearLote.mockReset()
    actualizarLote.mockReset()
    obtenerLote.mockReset()
  })

  it('carga los datos del lote con el título "Editar lote"', async () => {
    obtenerLote.mockResolvedValue(lote({ cuenta_corderos: true }))
    pintar(editar)

    expect(await screen.findByDisplayValue('Lote de prueba A')).toBe(nombre())
    expect(
      screen.getByRole('heading', { level: 1, name: 'Editar lote' }),
    ).toBeInTheDocument()
    expect(corderos()).toBeChecked()
    expect(notas()).toHaveValue('Notas de prueba')
    expect(obtenerLote).toHaveBeenCalledWith('lote-a')
  })

  it('guarda los cambios y abre la pantalla del lote', async () => {
    obtenerLote.mockResolvedValue(lote())
    actualizarLote.mockImplementation(async (id, datos) => ({
      ...lote(),
      ...datos,
    }))
    const { lotes, router } = pintar(editar)

    await screen.findByDisplayValue('Lote de prueba A')
    await userEvent.clear(notas())
    await userEvent.type(notas(), 'Notas nuevas de prueba')
    await guardar()

    // Solo lo que ha cambiado
    expect(actualizarLote).toHaveBeenCalledWith('lote-a', {
      notas: 'Notas nuevas de prueba',
    })
    expect(crearLote).not.toHaveBeenCalled()
    expect(lotes.guardarEnLotes).toHaveBeenCalledWith(
      expect.objectContaining({ notas: 'Notas nuevas de prueba' }),
    )
    expect(router.state.location.pathname).toBe('/rebano/lotes/lote-a')
  })

  it('sin cambios (un espacio de más no cuenta), vuelve al lote sin llamar a la API', async () => {
    obtenerLote.mockResolvedValue(lote())
    const { lotes, router } = pintar(editar)

    await screen.findByDisplayValue('Lote de prueba A')
    await userEvent.type(nombre(), '  ')
    await guardar()

    expect(actualizarLote).not.toHaveBeenCalled()
    expect(lotes.guardarEnLotes).not.toHaveBeenCalled()
    expect(router.state.location.pathname).toBe('/rebano/lotes/lote-a')
  })

  it('tras un guardado dudoso, vuelve a enviar sus campos aunque se deshagan', async () => {
    obtenerLote.mockResolvedValue(lote())
    actualizarLote
      .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
      .mockResolvedValueOnce(lote())
    pintar(editar)

    await screen.findByDisplayValue('Lote de prueba A')
    await userEvent.click(corderos())
    await guardar()
    await screen.findByRole('alert')
    await userEvent.click(corderos())
    await guardar()

    expect(actualizarLote.mock.calls.map(([, datos]) => datos)).toEqual([
      { cuenta_corderos: true },
      { cuenta_corderos: false },
    ])
  })

  it('"Cancelar" vuelve a la pantalla del lote', async () => {
    obtenerLote.mockResolvedValue(lote())
    pintar(editar)

    await screen.findByDisplayValue('Lote de prueba A')

    expect(screen.getByRole('link', { name: 'Cancelar' })).toHaveAttribute(
      'href',
      '/rebano/lotes/lote-a',
    )
  })

  it('un lote que no existe lo dice', async () => {
    obtenerLote.mockRejectedValue(
      new ErrorApi({ tipo: 'http', estado: 404, datos: {} }),
    )
    pintar(editar)

    expect(await screen.findByText('Este lote no existe')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Guardar' })).toBeNull()
  })
})
