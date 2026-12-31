import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { describe, expect, it } from 'vitest'
import Alimentacion from '../pantallas/Alimentacion.jsx'
import PestanasAlmacen from './PestanasAlmacen.jsx'

function pintarEn(direccion) {
  const router = createMemoryRouter(
    [
      { path: '/almacen', element: <PestanasAlmacen /> },
      { path: '/almacen/alimentacion', element: <Alimentacion /> },
    ],
    { initialEntries: [direccion] },
  )
  render(<RouterProvider router={router} />)
  return router
}

const pestana = (nombre) => screen.getByRole('link', { name: nombre })

describe('PestanasAlmacen', () => {
  it('en /almacen la actual es Material', () => {
    pintarEn('/almacen')

    expect(
      screen.getByRole('navigation', { name: 'Secciones del almacén' }),
    ).toBeInTheDocument()
    expect(pestana('Material')).toHaveAttribute('aria-current', 'page')
    expect(pestana('Alimentación')).not.toHaveAttribute('aria-current')
  })

  it('Alimentación avisa de que llegará más adelante, y atrás vuelve', async () => {
    const router = pintarEn('/almacen')

    await userEvent.click(pestana('Alimentación'))

    expect(router.state.location.pathname).toBe('/almacen/alimentacion')
    expect(
      screen.getByRole('heading', { level: 1, name: 'Almacén' }),
    ).toBeInTheDocument()
    expect(screen.getByText(/llegará más adelante/)).toBeInTheDocument()
    expect(pestana('Alimentación')).toHaveAttribute('aria-current', 'page')
    expect(pestana('Material')).not.toHaveAttribute('aria-current')

    await router.navigate(-1)
    expect(router.state.location.pathname).toBe('/almacen')
  })
})
