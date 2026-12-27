import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router'
import { describe, expect, it } from 'vitest'
import BarraNavegacion from './BarraNavegacion.jsx'

function Direccion() {
  const { pathname } = useLocation()
  return <p data-testid="direccion">{pathname}</p>
}

// Muestra el volverA que llega a la pantalla de baja
function PantallaBaja() {
  const { state } = useLocation()
  return (
    <>
      <h1>Dar de baja</h1>
      <p data-testid="volver-a">{state?.volverA}</p>
    </>
  )
}

// Barra de navegación real (con su botón "Registrar" y su menú)
function pintar(entrada = '/') {
  render(
    <MemoryRouter initialEntries={[entrada]}>
      <Routes>
        <Route path="/" element={<h1>Inicio</h1>} />
        <Route path="/rebano" element={<h1>Rebaño</h1>} />
        <Route path="/rebano/nuevo" element={<h1>Alta de animal</h1>} />
        <Route path="/rebano/baja" element={<PantallaBaja />} />
      </Routes>
      <BarraNavegacion />
      <Direccion />
    </MemoryRouter>,
  )
}

const direccion = () => screen.getByTestId('direccion').textContent
const volverA = () => screen.getByTestId('volver-a').textContent
const botonRegistrar = () => screen.getByRole('button', { name: 'Registrar' })
const menu = () => screen.queryByRole('dialog', { name: 'Registrar' })

async function abrirMenu() {
  await userEvent.click(botonRegistrar())
  return menu()
}

describe('Menú Registrar', () => {
  it('muestra las siete acciones', async () => {
    pintar()

    const abierto = await abrirMenu()

    expect(within(abierto).getAllByRole('listitem')).toHaveLength(7)
  })

  it('"Alta" es un enlace al formulario de alta, sin "Próximamente"', async () => {
    pintar()

    const alta = within(await abrirMenu()).getByRole('link', { name: 'Alta' })

    expect(alta).toHaveAttribute('href', '/rebano/nuevo')
    expect(alta).not.toHaveTextContent('Próximamente')
    expect(alta).not.toHaveAttribute('aria-disabled')
  })

  it('pulsar "Conteo" cierra el menú y abre el conteo de hoy', async () => {
    pintar()

    await userEvent.click(
      within(await abrirMenu()).getByRole('link', { name: 'Conteo' }),
    )

    expect(menu()).not.toBeInTheDocument()
    expect(direccion()).toBe('/rebano/conteo')
  })

  it('las demás acciones siguen marcadas como "Próximamente"', async () => {
    pintar()

    const abierto = await abrirMenu()

    for (const nombre of [
      'Parto',
      'Tratamiento',
      'Foto',
      'Compra de alimento',
    ]) {
      const accion = within(abierto).getByRole('button', {
        name: `${nombre}, Próximamente`,
      })
      expect(accion).toHaveAttribute('aria-disabled', 'true')
    }
  })

  it('pulsar "Alta" cierra el menú y abre el formulario', async () => {
    pintar()

    await userEvent.click(
      within(await abrirMenu()).getByRole('link', { name: 'Alta' }),
    )

    expect(menu()).not.toBeInTheDocument()
    expect(direccion()).toBe('/rebano/nuevo')
    expect(
      screen.getByRole('heading', { name: 'Alta de animal' }),
    ).toBeInTheDocument()
    // Se ha ido a otra pantalla: el foco no vuelve al botón "Registrar"
    expect(botonRegistrar()).not.toHaveFocus()
  })

  it('"Baja" es un enlace a la pantalla de baja, sin "Próximamente"', async () => {
    pintar()

    const baja = within(await abrirMenu()).getByRole('link', { name: 'Baja' })

    expect(baja).toHaveAttribute('href', '/rebano/baja')
    expect(baja).not.toHaveTextContent('Próximamente')
  })

  it('pulsar "Baja" cierra el menú y la pantalla de baja sabe adónde volver', async () => {
    pintar('/rebano?estado=activa')

    await userEvent.click(
      within(await abrirMenu()).getByRole('link', { name: 'Baja' }),
    )

    expect(menu()).not.toBeInTheDocument()
    expect(direccion()).toBe('/rebano/baja')
    expect(volverA()).toBe('/rebano?estado=activa')
  })

  it('pulsar "Baja" desde la pantalla de baja conserva adónde volver', async () => {
    pintar({ pathname: '/rebano/baja', state: { volverA: '/rebano' } })

    await userEvent.click(
      within(await abrirMenu()).getByRole('link', { name: 'Baja' }),
    )

    expect(volverA()).toBe('/rebano')
  })

  it('pulsar "Parto" no hace nada', async () => {
    pintar()

    const abierto = await abrirMenu()
    await userEvent.click(
      within(abierto).getByRole('button', { name: 'Parto, Próximamente' }),
    )

    expect(menu()).toBeInTheDocument()
    expect(direccion()).toBe('/')
  })

  it('"Cerrar" cierra el menú y devuelve el foco a "Registrar"', async () => {
    pintar()

    await userEvent.click(
      within(await abrirMenu()).getByRole('button', { name: 'Cerrar' }),
    )

    expect(menu()).not.toBeInTheDocument()
    expect(botonRegistrar()).toHaveFocus()
  })

  it('tras ir a "Alta", al volver a abrir y cerrar, el foco vuelve a "Registrar"', async () => {
    pintar()
    await userEvent.click(
      within(await abrirMenu()).getByRole('link', { name: 'Alta' }),
    )

    await userEvent.click(
      within(await abrirMenu()).getByRole('button', { name: 'Cerrar' }),
    )

    expect(botonRegistrar()).toHaveFocus()
  })
})
