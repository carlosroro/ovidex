import { useState } from 'react'
import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { fechaPrecisionVacia } from '../utilidades/fechaPrecision.js'
import CampoFechaPrecision from './CampoFechaPrecision.jsx'

/*
 * El componente es "controlado": el valor lo guarda quien lo usa. Este
 * envoltorio hace de formulario y muestra el valor para comprobarlo.
 */
function Fecha({ inicial = fechaPrecisionVacia(), ...props }) {
  const [valor, setValor] = useState(inicial)
  return (
    <>
      <CampoFechaPrecision
        leyenda="Fecha de prueba"
        valor={valor}
        alCambiar={(cambios) => setValor((v) => ({ ...v, ...cambios }))}
        {...props}
      />
      <output data-testid="valor">{JSON.stringify(valor)}</output>
    </>
  )
}

const valorActual = () => JSON.parse(screen.getByTestId('valor').textContent)

describe('CampoFechaPrecision', () => {
  it('ofrece las cuatro precisiones con "Desconocida" por defecto', () => {
    render(<Fecha />)

    const grupo = screen.getByRole('group', { name: 'Fecha de prueba' })
    expect(
      within(grupo)
        .getAllByRole('radio')
        .map((r) => r.labels[0].textContent),
    ).toEqual(['Fecha exacta', 'Mes y año', 'Solo el año', 'Desconocida'])
  })

  it('sin "Desconocida" si no se pide', () => {
    render(<Fecha conDesconocida={false} />)

    expect(screen.getAllByRole('radio')).toHaveLength(3)
    expect(
      screen.queryByRole('radio', { name: 'Desconocida' }),
    ).not.toBeInTheDocument()
  })

  it('con fecha exacta, un campo de fecha que no admite días futuros', () => {
    render(<Fecha />)

    const fecha = screen.getByLabelText('Fecha')
    expect(fecha).toHaveAttribute('type', 'date')
    expect(fecha).toHaveAttribute('max')
  })

  it('al escribir la fecha exacta guarda también su mes y su año', async () => {
    render(<Fecha />)

    await userEvent.type(screen.getByLabelText('Fecha'), '2021-03-14')

    expect(valorActual()).toEqual({
      precision: 'exacta',
      fecha: '2021-03-14',
      mes: '03',
      anio: '2021',
    })

    // Y al cambiar a "Mes y año" se conservan
    await userEvent.click(screen.getByRole('radio', { name: 'Mes y año' }))
    expect(screen.getByLabelText('Mes')).toHaveDisplayValue('marzo')
    expect(screen.getByLabelText('Año')).toHaveValue('2021')
  })

  it('el año solo admite cifras', async () => {
    render(<Fecha inicial={fechaPrecisionVacia('anio')} />)

    await userEvent.type(screen.getByLabelText('Año'), '20a2')

    expect(screen.getByLabelText('Año')).toHaveValue('202')
  })

  it('desconocida: sin campos de fecha', () => {
    render(<Fecha inicial={fechaPrecisionVacia('desconocida')} />)

    expect(screen.queryByLabelText('Fecha')).not.toBeInTheDocument()
    expect(screen.queryByLabelText('Año')).not.toBeInTheDocument()
  })

  it('con mes y año, el error marca los dos campos y los dos lo leen', () => {
    render(<Fecha inicial={fechaPrecisionVacia('mes')} error="Falta el mes" />)

    for (const campo of [
      screen.getByLabelText('Mes'),
      screen.getByLabelText('Año'),
    ]) {
      expect(campo).toBeInvalid()
      expect(campo).toHaveAccessibleDescription('Falta el mes')
    }
  })

  it('acepta etiquetas propias', () => {
    render(
      <Fecha
        inicial={fechaPrecisionVacia('mes')}
        etiquetas={{ mes: 'Mes de la baja', anio: 'Año de la baja' }}
      />,
    )

    expect(screen.getByLabelText('Mes de la baja')).toBeInTheDocument()
    expect(screen.getByLabelText('Año de la baja')).toBeInTheDocument()
  })

  it('dos en la misma pantalla no comparten identificadores', () => {
    render(
      <>
        <Fecha inicial={fechaPrecisionVacia('mes')} error="Error A" />
        <Fecha
          inicial={fechaPrecisionVacia('mes')}
          error="Error B"
          etiquetas={{ mes: 'Mes B', anio: 'Año B' }}
        />
      </>,
    )

    // Cada campo lee SU error, no el del otro
    expect(screen.getByLabelText('Mes')).toHaveAccessibleDescription('Error A')
    expect(screen.getByLabelText('Mes B')).toHaveAccessibleDescription(
      'Error B',
    )
    expect(screen.getByLabelText('Año B')).toHaveAccessibleDescription(
      'Error B',
    )
  })

  it('refFecha va al campo de la fecha para poder enfocarlo', () => {
    let elemento = null
    render(
      <Fecha
        inicial={fechaPrecisionVacia('mes')}
        refFecha={(e) => (elemento = e)}
      />,
    )

    expect(elemento).toBe(screen.getByLabelText('Mes'))
  })
})
