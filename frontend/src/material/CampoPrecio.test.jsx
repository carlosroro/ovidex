import { useState } from 'react'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import CampoPrecio from './CampoPrecio.jsx'
import { precioInicial } from './precio.js'

function Prueba({ precio = null, cantidad = 3, error }) {
  const [valor, setValor] = useState(() => precioInicial(precio))
  return (
    <CampoPrecio
      valor={valor}
      alCambiar={setValor}
      cantidad={cantidad}
      error={error}
    />
  )
}

const porUnidad = () => screen.getByLabelText('Precio por unidad (€)')
const total = () => screen.getByLabelText('Precio total (€)')
const elegir = (modo) =>
  userEvent.click(screen.getByRole('radio', { name: modo }))

describe('CampoPrecio', () => {
  it('por el total, muestra al momento el precio por unidad', async () => {
    render(<Prueba />)
    await elegir('Por el total')
    await userEvent.type(total(), '10')
    expect(screen.getByRole('status')).toHaveTextContent('≈ 3,33 € por unidad')

    await userEvent.type(total(), '0')
    expect(screen.getByRole('status')).toHaveTextContent('≈ 33,33 € por unidad')
  })

  it('por unidad, muestra al momento el valor total', async () => {
    render(<Prueba />)
    expect(screen.getByRole('status')).toBeEmptyDOMElement()

    await userEvent.type(porUnidad(), '12,5')
    expect(screen.getByRole('status')).toHaveTextContent('Valor total: 37,50 €')
  })

  it('al cambiar de modo, el importe se convierte', async () => {
    render(<Prueba precio="10.000000" />)
    await elegir('Por el total')
    expect(total()).toHaveValue('30,00')
    await elegir('Por unidad')
    expect(porUnidad()).toHaveValue('10,00')
  })

  it('el error de lectura espera a que se salga del campo', async () => {
    render(<Prueba />)
    await userEvent.type(porUnidad(), '12,5,0')
    expect(porUnidad()).not.toHaveAttribute('aria-invalid')

    await userEvent.tab()
    expect(porUnidad()).toHaveAccessibleDescription(/Escribe un importe como/)
  })
})
