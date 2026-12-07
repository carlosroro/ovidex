import { fireEvent, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import { describe, expect, it, vi } from 'vitest'
import DialogoConfirmar from './DialogoConfirmar.jsx'

// Pantalla de prueba: un botón abre la ventana, como en las pantallas reales
function Pantalla({ alConfirmar = () => {}, ...props }) {
  const [abierto, setAbierto] = useState(false)

  return (
    <>
      <button type="button" onClick={() => setAbierto(true)}>
        Archivar lote
      </button>
      <DialogoConfirmar
        abierto={abierto}
        titulo="¿Archivar «Lote de prueba A»?"
        textoAccion="Archivar"
        alConfirmar={alConfirmar}
        alCancelar={() => setAbierto(false)}
        {...props}
      >
        Dejará de aparecer en la lista de lotes activos.
      </DialogoConfirmar>
    </>
  )
}

// Abre la ventana pulsando el botón y la devuelve
async function abrir() {
  await userEvent.click(screen.getByRole('button', { name: 'Archivar lote' }))
  return screen.getByRole('alertdialog')
}

// La tecla Escape en un <dialog> real dispara el evento "cancel"
function pulsarEscape(dialogo) {
  fireEvent(dialogo, new Event('cancel', { cancelable: true }))
}

describe('DialogoConfirmar', () => {
  it('cerrado no se muestra', () => {
    render(<Pantalla />)

    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()
  })

  it('al abrirse tiene título, texto y lleva el foco a la ventana', async () => {
    render(<Pantalla />)

    const dialogo = await abrir()

    expect(dialogo).toHaveAttribute('open')
    expect(dialogo).toHaveAccessibleName('¿Archivar «Lote de prueba A»?')
    expect(dialogo).toHaveAccessibleDescription(
      'Dejará de aparecer en la lista de lotes activos.',
    )
    expect(dialogo).toHaveFocus()
  })

  it('el botón de acción llama a alConfirmar', async () => {
    const alConfirmar = vi.fn()
    render(<Pantalla alConfirmar={alConfirmar} />)
    await abrir()

    await userEvent.click(screen.getByRole('button', { name: 'Archivar' }))

    expect(alConfirmar).toHaveBeenCalledOnce()
  })

  it('"Cancelar" cierra y devuelve el foco al botón que la abrió', async () => {
    render(<Pantalla />)
    const dialogo = await abrir()

    await userEvent.click(screen.getByRole('button', { name: 'Cancelar' }))

    expect(dialogo).not.toHaveAttribute('open')
    expect(screen.getByRole('button', { name: 'Archivar lote' })).toHaveFocus()
  })

  it('la tecla Escape cierra y devuelve el foco', async () => {
    render(<Pantalla />)
    const dialogo = await abrir()

    pulsarEscape(dialogo)

    expect(dialogo).not.toHaveAttribute('open')
    expect(screen.getByRole('button', { name: 'Archivar lote' })).toHaveFocus()
  })

  it('tocar fuera (el fondo) cierra y devuelve el foco', async () => {
    render(<Pantalla />)
    const dialogo = await abrir()

    // El toque fuera del contenido cae en el propio <dialog>
    await userEvent.click(dialogo)

    expect(dialogo).not.toHaveAttribute('open')
    expect(screen.getByRole('button', { name: 'Archivar lote' })).toHaveFocus()
  })

  it('tocar dentro del contenido no la cierra', async () => {
    render(<Pantalla />)
    const dialogo = await abrir()

    await userEvent.click(
      screen.getByText('Dejará de aparecer en la lista de lotes activos.'),
    )

    expect(dialogo).toHaveAttribute('open')
  })

  it('con el botón de peligro se pinta como tal', async () => {
    render(<Pantalla variante="peligro" />)
    await abrir()

    expect(screen.getByRole('button', { name: 'Archivar' })).toHaveClass(
      'boton--peligro',
    )
  })

  it('mientras está ocupada no se puede cerrar ni repetir la acción', async () => {
    const alConfirmar = vi.fn()
    render(<Pantalla ocupado alConfirmar={alConfirmar} />)
    const dialogo = await abrir()

    expect(screen.getByRole('button', { name: 'Archivar' })).toBeDisabled()
    expect(screen.getByRole('button', { name: 'Cancelar' })).toBeDisabled()

    pulsarEscape(dialogo)
    await userEvent.click(dialogo)

    expect(dialogo).toHaveAttribute('open')
    expect(alConfirmar).not.toHaveBeenCalled()
  })

  it('muestra el error y sigue abierta', async () => {
    render(<Pantalla error="El lote todavía tiene animales activos." />)
    const dialogo = await abrir()

    expect(screen.getByRole('alert')).toHaveTextContent(
      'El lote todavía tiene animales activos.',
    )
    expect(dialogo).toHaveAttribute('open')
  })
})
