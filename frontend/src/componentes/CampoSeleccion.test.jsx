import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { useState } from 'react'
import { describe, expect, it } from 'vitest'
import CampoSeleccion from './CampoSeleccion.jsx'

const OPCIONES = [
  { valor: 'todos', texto: 'Todos los lotes' },
  { valor: 'sin', texto: 'Sin lote' },
  { valor: 'lote-a', texto: 'Lote de prueba A' },
  {
    grupo: 'Archivados',
    opciones: [{ valor: 'lote-z', texto: 'Lote de prueba archivado' }],
  },
]

// Desplegable controlado, como lo usarán las pantallas
function Controlado(props) {
  const [valor, setValor] = useState('todos')

  return (
    <CampoSeleccion
      etiqueta="Lote"
      opciones={OPCIONES}
      value={valor}
      onChange={(evento) => setValor(evento.target.value)}
      {...props}
    />
  )
}

describe('CampoSeleccion', () => {
  it('es un <select> nativo unido a su etiqueta', () => {
    render(<Controlado />)

    const campo = screen.getByLabelText('Lote')
    expect(campo.tagName).toBe('SELECT')
    expect(campo).toHaveRole('combobox')
    expect(campo).toHaveValue('todos')
  })

  it('pinta las opciones y los grupos', () => {
    render(<Controlado />)

    const campo = screen.getByLabelText('Lote')
    expect(within(campo).getAllByRole('option')).toHaveLength(4)

    const grupo = within(campo).getByRole('group', { name: 'Archivados' })
    expect(
      within(grupo).getByRole('option', { name: 'Lote de prueba archivado' }),
    ).toBeInTheDocument()
  })

  it('al elegir una opción cambia el valor', async () => {
    render(<Controlado />)

    await userEvent.selectOptions(screen.getByLabelText('Lote'), 'Sin lote')

    expect(screen.getByLabelText('Lote')).toHaveValue('sin')
  })

  it('también se puede elegir una opción de un grupo', async () => {
    render(<Controlado />)

    await userEvent.selectOptions(
      screen.getByLabelText('Lote'),
      'Lote de prueba archivado',
    )

    expect(screen.getByLabelText('Lote')).toHaveValue('lote-z')
  })

  it('una opción desactivada no se puede elegir', () => {
    render(
      <CampoSeleccion
        etiqueta="Lote"
        opciones={[
          { valor: 'a', texto: 'A' },
          { valor: 'b', texto: 'B', desactivada: true },
        ]}
        defaultValue="a"
      />,
    )

    expect(screen.getByRole('option', { name: 'B' })).toBeDisabled()
  })

  it('enlaza la ayuda y el error para que se lean al enfocar el campo', () => {
    render(
      <Controlado
        ayuda="Solo aparecen los lotes activos"
        error="No se puede asignar un animal a un lote archivado."
      />,
    )

    const campo = screen.getByLabelText('Lote')
    expect(campo).toHaveAccessibleDescription(
      'Solo aparecen los lotes activos No se puede asignar un animal a un lote archivado.',
    )
    expect(campo).toHaveAttribute('aria-invalid', 'true')
  })

  it('sin error no marca el campo como no válido', () => {
    render(<Controlado />)

    expect(screen.getByLabelText('Lote')).not.toHaveAttribute('aria-invalid')
  })

  it('con la etiqueta oculta sigue teniendo nombre accesible', () => {
    render(<Controlado etiquetaOculta />)

    expect(screen.getByLabelText('Lote')).toBeInTheDocument()
    expect(screen.getByText('Lote')).toHaveClass('solo-lectores')
  })
})
