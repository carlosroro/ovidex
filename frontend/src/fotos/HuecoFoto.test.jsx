import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { fotoDePrueba, subidaDePrueba } from '../pruebas/fotos.js'
import HuecoFoto from './HuecoFoto.jsx'

function pintar(props = {}) {
  const funciones = {
    alElegir: vi.fn(),
    alAbrir: vi.fn(),
    alReintentar: vi.fn(),
    alQuitar: vi.fn(),
  }
  render(<HuecoFoto tipo="cara" foto={null} {...funciones} {...props} />)
  return funciones
}

describe('HuecoFoto', () => {
  it('sin foto muestra "Sin foto" y ofrece hacer o elegir una', async () => {
    const usuario = userEvent.setup()
    pintar({ tipo: 'costado' })

    const hueco = screen.getByRole('button', {
      name: 'Añadir foto de costado (sin foto)',
    })
    expect(hueco).toHaveTextContent('Sin foto')
    expect(screen.getByText('Costado')).toBeInTheDocument()

    await usuario.click(hueco)

    expect(
      screen.getByRole('dialog', { name: 'Foto de costado' }),
    ).toBeVisible()
    expect(screen.getByRole('button', { name: 'Hacer foto' })).toBeVisible()
    expect(
      screen.getByRole('button', { name: 'Elegir del móvil' }),
    ).toBeVisible()
  })

  it('entrega la foto hecha o elegida (una sola)', async () => {
    const usuario = userEvent.setup()
    const { alElegir } = pintar()
    const archivo = new File(['x'], 'cara.jpg', { type: 'image/jpeg' })

    expect(screen.getByTestId('campo-galeria')).not.toHaveAttribute('multiple')
    await usuario.upload(screen.getByTestId('campo-camara'), archivo)

    expect(alElegir).toHaveBeenCalledWith([archivo])
  })

  it('con foto muestra su miniatura y al pulsarla abre el visor', async () => {
    const usuario = userEvent.setup()
    const foto = fotoDePrueba({
      id: 'f1',
      tipo: 'cara',
      tomada_el: '2026-05-10T10:00:00+00:00',
    })
    const { alAbrir } = pintar({ foto })

    const boton = screen.getByRole('button', {
      name: 'Ver foto de cara del 10/05/2026',
    })
    expect(boton.querySelector('img')).toHaveAttribute(
      'src',
      '/api/fotos/f1/miniatura',
    )

    await usuario.click(boton)

    expect(alAbrir).toHaveBeenCalled()
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })

  it('mientras sube, muestra la vista previa y "Subiendo…"', () => {
    pintar({
      foto: fotoDePrueba({ tipo: 'cara' }),
      subida: subidaDePrueba({ tipo: 'cara', vistaPrevia: 'blob:nueva' }),
    })

    expect(screen.getByRole('status')).toHaveTextContent('Subiendo…')
    expect(document.querySelector('img')).toHaveAttribute('src', 'blob:nueva')
    // Mientras sube no se puede abrir el visor
    expect(screen.queryByRole('button', { name: /^Ver/ })).toBeNull()
  })

  it('si la subida falla, muestra el motivo y permite reintentar o quitar', async () => {
    const usuario = userEvent.setup()
    const subida = subidaDePrueba({
      id: 's1',
      tipo: 'cara',
      estado: 'error',
      mensaje: 'No se puede conectar con el servidor',
    })
    const { alReintentar, alQuitar } = pintar({ subida })

    expect(screen.getByRole('alert')).toHaveTextContent(
      'No se puede conectar con el servidor',
    )

    await usuario.click(screen.getByRole('button', { name: 'Reintentar' }))
    expect(alReintentar).toHaveBeenCalledWith('s1')

    await usuario.click(
      screen.getByRole('button', { name: 'Quitar esta foto' }),
    )
    expect(alQuitar).toHaveBeenCalledWith('s1')
  })
})
