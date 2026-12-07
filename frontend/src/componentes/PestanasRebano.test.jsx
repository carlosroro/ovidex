import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { describe, expect, it } from 'vitest'
import PestanasRebano from './PestanasRebano.jsx'

// Dos pantallas mínimas con las pestañas, empezando en la dirección indicada
function pintarEn(direccion) {
  const router = createMemoryRouter(
    [
      { path: '/rebano', element: <PestanasRebano /> },
      { path: '/rebano/lotes', element: <PestanasRebano /> },
    ],
    { initialEntries: [direccion] },
  )
  render(<RouterProvider router={router} />)
  return router
}

const pestana = (nombre) => screen.getByRole('link', { name: nombre })

describe('PestanasRebano', () => {
  it('son enlaces de navegación a cada pestaña', () => {
    pintarEn('/rebano')

    expect(
      screen.getByRole('navigation', { name: 'Secciones del rebaño' }),
    ).toBeInTheDocument()
    expect(pestana('Animales')).toHaveAttribute('href', '/rebano')
    expect(pestana('Lotes')).toHaveAttribute('href', '/rebano/lotes')
  })

  it('en /rebano la actual es Animales', () => {
    pintarEn('/rebano')

    expect(pestana('Animales')).toHaveAttribute('aria-current', 'page')
    expect(pestana('Lotes')).not.toHaveAttribute('aria-current')
  })

  it('al abrir /rebano/lotes directamente la actual es Lotes', () => {
    pintarEn('/rebano/lotes')

    expect(pestana('Lotes')).toHaveAttribute('aria-current', 'page')
    expect(pestana('Animales')).not.toHaveAttribute('aria-current')
  })

  it('al pulsar Lotes cambia la dirección y la pestaña actual', async () => {
    const router = pintarEn('/rebano')

    await userEvent.click(pestana('Lotes'))

    expect(router.state.location.pathname).toBe('/rebano/lotes')
    expect(pestana('Lotes')).toHaveAttribute('aria-current', 'page')
  })
})
