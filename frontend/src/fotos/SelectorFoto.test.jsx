import { useState } from 'react'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, describe, expect, it, vi } from 'vitest'
import SelectorFoto from './SelectorFoto.jsx'

// Archivo de imagen inventado (el contenido da igual: no se procesa aquí)
const imagen = (nombre) => new File(['x'], nombre, { type: 'image/jpeg' })

// Botón que abre el selector, como lo usan los huecos y la galería
function ConSelector({ multiple, alElegir }) {
  const [abierto, setAbierto] = useState(false)
  return (
    <>
      <button type="button" onClick={() => setAbierto(true)}>
        Añadir
      </button>
      <SelectorFoto
        abierto={abierto}
        alCerrar={() => setAbierto(false)}
        titulo="Foto de cara"
        multiple={multiple}
        alElegir={alElegir}
      />
    </>
  )
}

describe('SelectorFoto', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('"Hacer foto" abre la cámara trasera del móvil', () => {
    render(<ConSelector alElegir={vi.fn()} />)

    const camara = screen.getByTestId('campo-camara')
    expect(camara).toHaveAttribute('type', 'file')
    expect(camara).toHaveAttribute('accept', 'image/*')
    expect(camara).toHaveAttribute('capture', 'environment')
    expect(camara).not.toHaveAttribute('multiple')
  })

  it('"Elegir del móvil" solo permite varias fotos cuando se pide', () => {
    const { unmount } = render(<ConSelector alElegir={vi.fn()} />)
    expect(screen.getByTestId('campo-galeria')).not.toHaveAttribute('multiple')
    expect(screen.getByTestId('campo-galeria')).not.toHaveAttribute('capture')
    unmount()

    render(<ConSelector multiple alElegir={vi.fn()} />)
    expect(screen.getByTestId('campo-galeria')).toHaveAttribute('multiple')
  })

  it('cada opción abre su campo y cierra el menú', async () => {
    const usuario = userEvent.setup()
    const pulsar = vi.spyOn(HTMLInputElement.prototype, 'click')
    render(<ConSelector alElegir={vi.fn()} />)

    await usuario.click(screen.getByRole('button', { name: 'Añadir' }))
    expect(screen.getByRole('dialog', { name: 'Foto de cara' })).toBeVisible()

    await usuario.click(screen.getByRole('button', { name: 'Hacer foto' }))

    expect(pulsar.mock.contexts[0]).toBe(screen.getByTestId('campo-camara'))
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()

    await usuario.click(screen.getByRole('button', { name: 'Añadir' }))
    await usuario.click(
      screen.getByRole('button', { name: 'Elegir del móvil' }),
    )
    expect(pulsar.mock.contexts[1]).toBe(screen.getByTestId('campo-galeria'))
  })

  it('entrega los archivos elegidos', async () => {
    const usuario = userEvent.setup()
    const alElegir = vi.fn()
    render(<ConSelector multiple alElegir={alElegir} />)
    const fotos = [imagen('a.jpg'), imagen('b.jpg')]

    await usuario.upload(screen.getByTestId('campo-galeria'), fotos)

    expect(alElegir).toHaveBeenCalledWith(fotos)
  })
})
