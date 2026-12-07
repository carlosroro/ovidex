import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { listarAnimales } from '../api/animales.js'
import { ErrorApi } from '../api/cliente.js'
import { moverAnimales } from '../api/lotes.js'
import CensoProvider from '../censo/CensoProvider.jsx'
import { LotesContext } from '../lotes/contexto.js'
import Rebano from './Rebano.jsx'

vi.mock('../api/animales.js', () => ({ listarAnimales: vi.fn() }))
vi.mock('../api/lotes.js', () => ({ moverAnimales: vi.fn() }))

// Animal de prueba (crotales ES 0000 0000 00NN)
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

const CENSO = [
  animal(1, { lote_id: 'lote-a' }),
  animal(2, { lote_id: 'lote-a' }),
  animal(3),
  animal(47),
  animal(52, { lote_id: 'lote-b' }),
  animal(9, { estado: 'baja', lote_id: 'lote-a' }),
]

const LOTES = [
  { id: 'lote-a', nombre: 'Lote de prueba A', estado: 'activo' },
  { id: 'lote-z', nombre: 'Lote de prueba archivado', estado: 'archivado' },
  { id: 'lote-b', nombre: 'Lote de prueba B', estado: 'activo' },
]

const UUID =
  /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

/*
 * Rebaño con el CensoProvider de verdad (la API del censo, simulada) para
 * comprobar que el censo en memoria cambia tras mover, y unos lotes falsos.
 */
async function pintar({ animales = CENSO, ruta = '/rebano' } = {}) {
  listarAnimales.mockResolvedValue(animales)
  const lotes = {
    lotes: LOTES,
    estado: 'listo',
    recargar: vi.fn(),
    guardarEnLotes: vi.fn(),
  }

  render(
    <MemoryRouter initialEntries={[ruta]}>
      <CensoProvider>
        <LotesContext value={lotes}>
          <Routes>
            <Route path="/rebano" element={<Rebano />} />
            <Route path="/rebano/:id" element={<h1>Ficha</h1>} />
          </Routes>
        </LotesContext>
      </CensoProvider>
    </MemoryRouter>,
  )

  // Espera a que llegue el censo
  await screen.findAllByRole('listitem')
}

const boton = (nombre) => screen.getByRole('button', { name: nombre })
const casilla = (nombre) =>
  screen.getByRole('checkbox', { name: new RegExp(nombre) })
// Contador de la barra fija ("2 seleccionados")
const contador = () => screen.getByText(/^\d+ seleccionados?$/)
const hoja = () => screen.getByRole('dialog', { name: 'Mover a lote' })

async function seleccionar(...nombres) {
  await userEvent.click(boton('Seleccionar'))
  for (const nombre of nombres) await userEvent.click(casilla(nombre))
}

async function abrirHojaYElegir(destino) {
  await userEvent.click(boton('Mover a lote'))
  await userEvent.click(within(hoja()).getByRole('radio', { name: destino }))
}

// Respuesta del servidor: los animales indicados, ya en su nuevo lote
function respuesta(numeros, loteId, movidos = numeros.length) {
  return {
    animales: numeros.map((n) =>
      animal(n, { ...CENSO.find((a) => a.id === `id-${n}`), lote_id: loteId }),
    ),
    movidos,
  }
}

describe('Modo Seleccionar', () => {
  beforeEach(() => {
    listarAnimales.mockReset()
    moverAnimales.mockReset()
  })

  it('al activarlo, las tarjetas pasan a ser casillas y aparece la barra', async () => {
    await pintar()

    await userEvent.click(boton('Seleccionar'))

    expect(screen.queryByRole('link', { name: /Prueba 1/ })).toBeNull()
    expect(casilla('Prueba 1 ES 0000 0000 0001')).not.toBeChecked()
    expect(contador()).toHaveTextContent('0 seleccionados')
    expect(boton('Mover a lote')).toBeDisabled()
  })

  it('tocar una tarjeta la marca y no abre la ficha; otra vez, la desmarca', async () => {
    await pintar()

    await seleccionar('Prueba 1 ', 'Prueba 3')
    expect(casilla('Prueba 1 ')).toBeChecked()
    expect(contador()).toHaveTextContent('2 seleccionados')
    expect(screen.queryByRole('heading', { name: 'Ficha' })).toBeNull()

    await userEvent.click(casilla('Prueba 1 '))
    expect(casilla('Prueba 1 ')).not.toBeChecked()
    expect(contador()).toHaveTextContent('1 seleccionado')
  })

  it('los animales de baja aparecen desactivados y no se marcan', async () => {
    await pintar({ ruta: '/rebano?estado=todos' })
    await userEvent.click(boton('Seleccionar'))

    expect(casilla('Prueba 9')).toBeDisabled()
    await userEvent.click(casilla('Prueba 9'))

    expect(casilla('Prueba 9')).not.toBeChecked()
    expect(contador()).toHaveTextContent('0 seleccionados')
  })

  it('"Cancelar" sale del modo, vacía la selección y lleva el foco a "Seleccionar"', async () => {
    await pintar()
    await seleccionar('Prueba 1 ')

    await userEvent.click(boton('Cancelar'))

    expect(screen.queryByRole('checkbox')).toBeNull()
    expect(screen.getByRole('link', { name: /Prueba 1 / })).toBeInTheDocument()
    expect(boton('Seleccionar')).toHaveFocus()

    // Al volver a entrar, la selección está vacía
    await userEvent.click(boton('Seleccionar'))
    expect(contador()).toHaveTextContent('0 seleccionados')
  })

  it('"Seleccionar todos" marca los activos filtrados, también los que no se han pintado', async () => {
    const muchos = Array.from({ length: 150 }, (_, i) => animal(i + 1))
    await pintar({ animales: [...muchos, animal(999, { estado: 'baja' })] })
    await userEvent.click(boton('Seleccionar'))

    expect(screen.getAllByRole('checkbox')).toHaveLength(100)
    await userEvent.click(boton('Seleccionar todos (150)'))

    expect(contador()).toHaveTextContent('150 seleccionados')
  })

  it('"Seleccionar todos" solo añade los que cumplen los filtros', async () => {
    await pintar({ ruta: '/rebano?lote=lote-a' })
    await userEvent.click(boton('Seleccionar'))

    await userEvent.click(boton('Seleccionar todos (2)'))

    expect(contador()).toHaveTextContent('2 seleccionados')
  })

  it('"Quitar selección" desmarca todo y sigue en el modo', async () => {
    await pintar()
    await seleccionar('Prueba 1 ', 'Prueba 2')

    await userEvent.click(boton('Quitar selección'))

    expect(contador()).toHaveTextContent('0 seleccionados')
    expect(screen.getAllByRole('checkbox').length).toBeGreaterThan(0)
  })

  it('la selección se conserva al buscar, y la barra dice cuántos no se ven', async () => {
    await pintar()
    await userEvent.click(boton('Seleccionar'))
    const buscador = screen.getByLabelText('Buscar por crotal o nombre')

    await userEvent.type(buscador, '47')
    await userEvent.click(casilla('Prueba 47'))
    await userEvent.clear(buscador)
    await userEvent.type(buscador, '52')
    await userEvent.click(casilla('Prueba 52'))

    expect(contador()).toHaveTextContent('2 seleccionados')
    expect(screen.getByText('1 no se ve con estos filtros')).toBeInTheDocument()
  })
})

describe('Mover los seleccionados', () => {
  beforeEach(() => {
    listarAnimales.mockReset()
    moverAnimales.mockReset()
  })

  it('sin elegir destino, el botón para mover está desactivado', async () => {
    await pintar()
    await seleccionar('Prueba 3')

    await userEvent.click(boton('Mover a lote'))

    expect(hoja()).toHaveAttribute('open')
    expect(
      within(hoja()).getByRole('button', { name: 'Mover 1 animal' }),
    ).toBeDisabled()
    // Solo los lotes activos y "Sacar de su lote"
    expect(
      within(hoja())
        .getAllByRole('radio')
        .map((opcion) => opcion.closest('label').textContent),
    ).toEqual(['Lote de prueba A', 'Lote de prueba B', 'Sacar de su lote'])
  })

  it('mueve en una sola operación, avisa con el resultado y sale del modo', async () => {
    let responder
    moverAnimales.mockReturnValue(
      new Promise((resolver) => {
        responder = resolver
      }),
    )
    await pintar()
    await seleccionar('Prueba 1 ', 'Prueba 3', 'Prueba 47')
    await abrirHojaYElegir('Lote de prueba B')

    await userEvent.click(boton('Mover 3 animales'))

    // Mientras se envía
    expect(boton('Moviendo…')).toBeDisabled()
    expect(moverAnimales).toHaveBeenCalledOnce()
    const [{ operacionId, animales, loteId }] = moverAnimales.mock.calls[0]
    expect(operacionId).toMatch(UUID)
    expect(animales).toEqual(['id-1', 'id-3', 'id-47'])
    expect(loteId).toBe('lote-b')

    responder(respuesta([1, 3, 47], 'lote-b'))

    expect(
      await screen.findByText('3 animales movidos a Lote de prueba B'),
    ).toBeInTheDocument()
    expect(screen.queryByRole('checkbox')).toBeNull()
    expect(boton('Seleccionar')).toHaveFocus()
    // El censo en memoria ya tiene el lote nuevo, sin volver a descargarlo
    for (const nombre of ['Prueba 1 ', 'Prueba 3', 'Prueba 47']) {
      expect(
        screen.getByRole('link', { name: new RegExp(nombre) }),
      ).toHaveTextContent('Lote: Lote de prueba B')
    }
    expect(listarAnimales).toHaveBeenCalledOnce()
  })

  it('el aviso cuenta solo los que cambiaron de lote', async () => {
    moverAnimales.mockResolvedValue(respuesta([1, 2, 3], 'lote-a', 1))
    await pintar()
    await seleccionar('Prueba 1 ', 'Prueba 2', 'Prueba 3')
    await abrirHojaYElegir('Lote de prueba A')

    await userEvent.click(boton('Mover 3 animales'))

    expect(
      await screen.findByText('1 animal movido a Lote de prueba A'),
    ).toBeInTheDocument()
  })

  it('"Sacar de su lote" los deja sin lote', async () => {
    moverAnimales.mockResolvedValue(respuesta([1, 2], null))
    await pintar()
    await seleccionar('Prueba 1 ', 'Prueba 2')
    await abrirHojaYElegir('Sacar de su lote')

    await userEvent.click(boton('Sacar 2 animales de su lote'))

    expect(moverAnimales.mock.calls[0][0].loteId).toBeNull()
    expect(
      await screen.findByText('2 animales sacados de su lote'),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('link', { name: /Prueba 1 / }),
    ).not.toHaveTextContent('Lote:')
  })

  it('con la lista filtrada por un lote, los movidos a otro dejan de verse', async () => {
    moverAnimales.mockResolvedValue(respuesta([1, 2], 'lote-b'))
    await pintar({ ruta: '/rebano?lote=lote-a' })
    await seleccionar('Prueba 1 ', 'Prueba 2')
    await abrirHojaYElegir('Lote de prueba B')

    await userEvent.click(boton('Mover 2 animales'))

    expect(
      await screen.findByText('Ningún animal coincide con la búsqueda'),
    ).toBeInTheDocument()
  })

  it('antes de confirmar avisa de los seleccionados que no se ven', async () => {
    await pintar()
    await userEvent.click(boton('Seleccionar'))
    await userEvent.click(casilla('Prueba 1 '))
    await userEvent.click(casilla('Prueba 3'))
    await userEvent.type(
      screen.getByLabelText('Buscar por crotal o nombre'),
      '3',
    )

    await userEvent.click(boton('Mover a lote'))

    expect(within(hoja()).getByRole('note')).toHaveTextContent(
      'De los 2 animales seleccionados, 1 no se ve con la búsqueda y los filtros actuales. También se moverá.',
    )
  })

  it('si falla la red: aviso en la hoja, nada cambia y al reintentar se reutiliza el identificador', async () => {
    moverAnimales
      .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
      .mockResolvedValueOnce(respuesta([3], 'lote-a'))
    await pintar()
    await seleccionar('Prueba 3')
    await abrirHojaYElegir('Lote de prueba A')

    await userEvent.click(boton('Mover 1 animal'))

    expect(await within(hoja()).findByRole('alert')).toHaveTextContent(
      'No se puede conectar con el servidor',
    )
    expect(contador()).toHaveTextContent('1 seleccionado')
    // Y el animal sigue sin lote
    expect(casilla('Prueba 3').closest('label')).not.toHaveTextContent('Lote:')

    // Reintento: la misma operación, con el mismo identificador
    await userEvent.click(boton('Mover 1 animal'))

    await screen.findByText('1 animal movido a Lote de prueba A')
    const [primera, segunda] = moverAnimales.mock.calls.map((c) => c[0])
    expect(segunda.operacionId).toBe(primera.operacionId)
  })

  it('si cambia el destino tras un fallo, es otra operación con otro identificador', async () => {
    moverAnimales
      .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
      .mockResolvedValueOnce(respuesta([3], 'lote-b'))
    await pintar()
    await seleccionar('Prueba 3')
    await abrirHojaYElegir('Lote de prueba A')
    await userEvent.click(boton('Mover 1 animal'))
    await within(hoja()).findByRole('alert')

    await userEvent.click(
      within(hoja()).getByRole('radio', { name: 'Lote de prueba B' }),
    )
    await userEvent.click(boton('Mover 1 animal'))

    await screen.findByText('1 animal movido a Lote de prueba B')
    const [primera, segunda] = moverAnimales.mock.calls.map((c) => c[0])
    expect(segunda.operacionId).toMatch(UUID)
    expect(segunda.operacionId).not.toBe(primera.operacionId)
  })

  it('si el servidor ya había guardado la operación, lo dice y recarga el censo', async () => {
    moverAnimales
      .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
      .mockRejectedValueOnce(
        new ErrorApi({
          tipo: 'http',
          estado: 422,
          datos: {
            message: 'Esta operación ya se ha aplicado.',
            errors: { operacion_id: ['Esta operación ya se ha aplicado.'] },
          },
        }),
      )
    await pintar()
    await seleccionar('Prueba 3')
    await abrirHojaYElegir('Lote de prueba A')
    await userEvent.click(boton('Mover 1 animal'))
    await within(hoja()).findByRole('alert')

    await userEvent.click(boton('Mover 1 animal'))

    expect(
      await screen.findByText(
        'El movimiento ya se había guardado. La lista está al día.',
      ),
    ).toBeInTheDocument()
    await waitFor(() => expect(listarAnimales).toHaveBeenCalledTimes(2))
    expect(screen.queryByRole('checkbox')).toBeNull()
  })

  it('si otra persona archivó el lote, muestra el motivo y conserva la selección', async () => {
    moverAnimales.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: {
          message: 'No se puede asignar un animal a un lote archivado.',
          errors: {
            lote_id: ['No se puede asignar un animal a un lote archivado.'],
          },
        },
      }),
    )
    await pintar()
    await seleccionar('Prueba 3', 'Prueba 47')
    await abrirHojaYElegir('Lote de prueba A')

    await userEvent.click(boton('Mover 2 animales'))

    expect(await within(hoja()).findByRole('alert')).toHaveTextContent(
      'No se puede asignar un animal a un lote archivado.',
    )
    expect(contador()).toHaveTextContent('2 seleccionados')
  })

  it('con más de 500 seleccionados no deja mover y lo explica', async () => {
    const muchos = Array.from({ length: 501 }, (_, i) => animal(i + 1))
    await pintar({ animales: muchos })
    await userEvent.click(boton('Seleccionar'))
    await userEvent.click(boton('Seleccionar todos (501)'))
    await abrirHojaYElegir('Lote de prueba A')

    expect(within(hoja()).getByRole('note')).toHaveTextContent(
      'Se pueden mover como máximo 500 animales a la vez.',
    )
    expect(boton('Mover 501 animales')).toBeDisabled()
  })
})
