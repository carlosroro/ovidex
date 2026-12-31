import { useState } from 'react'
import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import CampoNumero from './CampoNumero.jsx'

// Campo con su estado, como lo usaría una pantalla
function Prueba({ inicial = null, ...resto }) {
  const [valor, setValor] = useState(inicial)
  return (
    <>
      <CampoNumero
        etiqueta="Adultos"
        de="Lote A"
        valor={valor}
        alCambiar={setValor}
        {...resto}
      />
      <p data-testid="valor">{JSON.stringify(valor)}</p>
    </>
  )
}

const campo = () => screen.getByRole('textbox', { name: 'Adultos de Lote A' })
const mas = () =>
  screen.getByRole('button', { name: 'Añadir uno: Adultos de Lote A' })
const menos = () =>
  screen.getByRole('button', { name: 'Quitar uno: Adultos de Lote A' })
const valor = () => JSON.parse(screen.getByTestId('valor').textContent)

describe('CampoNumero', () => {
  it('vacío: "−" está desactivado y "+" pone 1', async () => {
    render(<Prueba />)
    expect(campo()).toHaveValue('')
    expect(menos()).toBeDisabled()

    await userEvent.click(mas())

    expect(valor()).toBe(1)
  })

  it('suma y resta sin bajar de cero', async () => {
    render(<Prueba inicial={1} />)

    await userEvent.click(menos())

    expect(valor()).toBe(0)
    expect(menos()).toBeDisabled()
  })

  it('al tocarlo se escribe encima del número que había', async () => {
    render(<Prueba inicial={12} />)

    await userEvent.click(campo())
    await userEvent.keyboard('9')

    expect(valor()).toBe(9)
  })

  it('abre el teclado numérico y solo admite cifras, como mucho cuatro', async () => {
    render(<Prueba />)
    expect(campo()).toHaveAttribute('inputmode', 'numeric')

    await userEvent.type(campo(), '-1,2a345')

    expect(valor()).toBe(1234)
  })

  it('no pasa de 9999', () => {
    render(<Prueba inicial={9999} />)
    expect(mas()).toBeDisabled()
  })

  it('al borrarlo queda vacío, no a cero', async () => {
    render(<Prueba inicial={5} />)

    await userEvent.clear(campo())

    expect(valor()).toBeNull()
  })

  it('Intro cierra el teclado', async () => {
    render(<Prueba />)

    await userEvent.type(campo(), '5{Enter}')

    expect(campo()).not.toHaveFocus()
    expect(valor()).toBe(5)
  })

  it('enlaza el error con el campo', () => {
    render(<Prueba error="Mensaje de prueba" />)

    expect(campo()).toBeInvalid()
    expect(campo()).toHaveAccessibleDescription('Mensaje de prueba')
  })
})

describe('CampoNumero suelto y con mínimo', () => {
  it('sin "de" se llama como su etiqueta, y "−" no baja del mínimo', async () => {
    render(<Prueba de={undefined} etiqueta="Cantidad" minimo={1} inicial={2} />)
    const quitar = screen.getByRole('button', { name: 'Quitar uno: Cantidad' })
    expect(screen.getByRole('textbox', { name: 'Cantidad' })).toHaveValue('2')

    await userEvent.click(quitar)

    expect(valor()).toBe(1)
    expect(quitar).toBeDisabled()
  })
})
