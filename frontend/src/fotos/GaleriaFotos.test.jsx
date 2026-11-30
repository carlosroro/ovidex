import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { fotoDePrueba, subidaDePrueba } from '../pruebas/fotos.js'
import GaleriaFotos from './GaleriaFotos.jsx'

function pintar(props = {}) {
  const funciones = {
    alElegir: vi.fn(),
    alAbrir: vi.fn(),
    alReintentar: vi.fn(),
    alQuitar: vi.fn(),
  }
  render(
    <GaleriaFotos
      fotos={[]}
      subidas={[]}
      progreso={null}
      {...funciones}
      {...props}
    />,
  )
  return funciones
}

// Fotos de la galería en el orden de la API (la más reciente primero)
const FOTOS = [
  fotoDePrueba({ id: 'g3', tomada_el: '2026-11-20T10:00:00+00:00' }),
  fotoDePrueba({ id: 'g2', tomada_el: '2026-10-05T10:00:00+00:00' }),
  fotoDePrueba({ id: 'g1', tomada_el: '2025-03-01T10:00:00+00:00' }),
]

describe('GaleriaFotos', () => {
  it('muestra el número de fotos y las miniaturas, la más reciente primero', () => {
    pintar({ fotos: FOTOS })

    expect(
      screen.getByRole('heading', { name: 'Galería (3)' }),
    ).toBeInTheDocument()
    const botones = within(screen.getByRole('list')).getAllByRole('button')
    expect(botones.map((boton) => boton.getAttribute('aria-label'))).toEqual([
      'Ver foto de galería del 20/11/2026',
      'Ver foto de galería del 05/10/2026',
      'Ver foto de galería del 01/03/2025',
    ])
    expect(botones[0].querySelector('img')).toHaveAttribute(
      'src',
      '/api/fotos/g3/miniatura',
    )
  })

  it('sin fotos muestra un mensaje', () => {
    pintar()

    expect(
      screen.getByRole('heading', { name: 'Galería (0)' }),
    ).toBeInTheDocument()
    expect(
      screen.getByText('Todavía no hay fotos en la galería'),
    ).toBeInTheDocument()
  })

  it('al pulsar una miniatura avisa de qué foto abrir', async () => {
    const usuario = userEvent.setup()
    const { alAbrir } = pintar({ fotos: FOTOS })

    await usuario.click(
      screen.getByRole('button', {
        name: 'Ver foto de galería del 05/10/2026',
      }),
    )

    expect(alAbrir).toHaveBeenCalledWith(FOTOS[1])
  })

  it('"Añadir foto" permite elegir varias a la vez', async () => {
    const usuario = userEvent.setup()
    const { alElegir } = pintar()
    const archivos = [
      new File(['a'], 'a.jpg', { type: 'image/jpeg' }),
      new File(['b'], 'b.jpg', { type: 'image/jpeg' }),
      new File(['c'], 'c.jpg', { type: 'image/jpeg' }),
    ]

    await usuario.click(screen.getByRole('button', { name: 'Añadir foto' }))
    expect(
      screen.getByRole('dialog', { name: 'Añadir a la galería' }),
    ).toBeVisible()
    expect(screen.getByTestId('campo-galeria')).toHaveAttribute('multiple')

    await usuario.upload(screen.getByTestId('campo-galeria'), archivos)

    expect(alElegir).toHaveBeenCalledWith(archivos)
  })

  it('las fotos que se suben van al principio, con el progreso', () => {
    pintar({
      fotos: FOTOS,
      subidas: [
        subidaDePrueba({ id: 's1', vistaPrevia: 'blob:1', estado: 'subiendo' }),
        subidaDePrueba({
          id: 's2',
          vistaPrevia: 'blob:2',
          estado: 'pendiente',
        }),
      ],
      progreso: { actual: 2, total: 3 },
    })

    expect(screen.getByText('Subiendo 2 de 3')).toBeInTheDocument()
    const imagenes = screen.getByRole('list').querySelectorAll('img')
    expect([...imagenes].slice(0, 2).map((img) => img.src)).toEqual([
      'blob:1',
      'blob:2',
    ])
    expect(screen.getByText('Subiendo…')).toBeInTheDocument()
    expect(screen.getByText('En cola…')).toBeInTheDocument()
    // El contador solo cuenta las fotos ya guardadas
    expect(
      screen.getByRole('heading', { name: 'Galería (3)' }),
    ).toBeInTheDocument()
  })

  it('una subida con error se puede reintentar o quitar', async () => {
    const usuario = userEvent.setup()
    const { alReintentar, alQuitar } = pintar({
      subidas: [
        subidaDePrueba({
          id: 's1',
          estado: 'error',
          mensaje: 'Este formato de imagen no se puede usar',
        }),
      ],
    })

    expect(screen.getByRole('alert')).toHaveTextContent(
      'Este formato de imagen no se puede usar',
    )
    expect(
      screen.queryByText('Todavía no hay fotos en la galería'),
    ).not.toBeInTheDocument()

    await usuario.click(screen.getByRole('button', { name: 'Reintentar' }))
    await usuario.click(
      screen.getByRole('button', { name: 'Quitar esta foto' }),
    )

    expect(alReintentar).toHaveBeenCalledWith('s1')
    expect(alQuitar).toHaveBeenCalledWith('s1')
  })
})
