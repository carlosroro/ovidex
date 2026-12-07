import { useState } from 'react'
import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import CamposBaja from './CamposBaja.jsx'
import { bajaParaApi, bajaVacia } from './datosBaja.js'

/*
 * CamposBaja es "controlado": este envoltorio guarda el valor, como hará el
 * formulario, y lo muestra (ya preparado para la API) para comprobarlo.
 */
function Baja({ inicial = bajaVacia('2026-12-07'), ...props }) {
  const [valor, setValor] = useState(inicial)
  return (
    <>
      <CamposBaja
        valor={valor}
        alCambiar={(cambios) => setValor((v) => ({ ...v, ...cambios }))}
        {...props}
      />
      <output data-testid="para-api">
        {JSON.stringify(bajaParaApi(valor))}
      </output>
    </>
  )
}

const paraApi = () => JSON.parse(screen.getByTestId('para-api').textContent)
const grupo = (nombre) => screen.getByRole('group', { name: nombre })

describe('CamposBaja', () => {
  it('motivo sin elegir, fecha exacta y detalle opcional; sin causa', () => {
    render(<Baja />)

    within(grupo('Motivo (obligatorio)'))
      .getAllByRole('radio')
      .forEach((opcion) => expect(opcion).not.toBeChecked())
    expect(screen.getByLabelText('Fecha de baja (obligatorio)')).toHaveValue(
      '2026-12-07',
    )
    expect(screen.getByLabelText('Detalle')).toBeInTheDocument()
    expect(
      screen.queryByRole('group', { name: 'Causa (obligatorio)' }),
    ).not.toBeInTheDocument()
  })

  it('las opciones de motivo', () => {
    render(<Baja />)

    expect(
      within(grupo('Motivo (obligatorio)'))
        .getAllByRole('radio')
        .map((r) => r.labels[0].textContent),
    ).toEqual(['Venta', 'Muerte', 'Sacrificio'])
  })

  it('al dar de baja, la fecha es solo exacta (sin precisión)', () => {
    render(<Baja />)

    expect(
      screen.queryByRole('radio', { name: 'Solo el año' }),
    ).not.toBeInTheDocument()
  })

  it('con Muerte aparece la causa con sus siete opciones', async () => {
    render(<Baja />)

    await userEvent.click(screen.getByRole('radio', { name: 'Muerte' }))

    expect(
      within(grupo('Causa (obligatorio)'))
        .getAllByRole('radio')
        .map((r) => r.labels[0].textContent),
    ).toEqual([
      'Enfermedad',
      'Problemas en el parto',
      'Accidente',
      'Ataque de animales',
      'Vejez',
      'Desconocida',
      'Otra',
    ])
  })

  it('al cambiar de Muerte a Venta la causa desaparece y no se envía', async () => {
    render(<Baja />)

    await userEvent.click(screen.getByRole('radio', { name: 'Muerte' }))
    await userEvent.click(screen.getByRole('radio', { name: 'Enfermedad' }))
    expect(paraApi().causa).toBe('enfermedad')

    await userEvent.click(screen.getByRole('radio', { name: 'Venta' }))

    expect(
      screen.queryByRole('group', { name: 'Causa (obligatorio)' }),
    ).not.toBeInTheDocument()
    expect(paraApi()).toMatchObject({ motivo: 'venta', causa: null })
  })

  it('la ayuda del detalle cambia con el motivo', async () => {
    render(<Baja />)
    const detalle = screen.getByLabelText('Detalle')

    expect(detalle).toHaveAccessibleDescription('Opcional.')

    await userEvent.click(screen.getByRole('radio', { name: 'Muerte' }))
    expect(detalle).toHaveAccessibleDescription(
      'Opcional. Por ejemplo, los síntomas o dónde apareció.',
    )

    await userEvent.click(screen.getByRole('radio', { name: 'Venta' }))
    expect(detalle).toHaveAccessibleDescription(
      'Opcional. Por ejemplo, a quién se vendió o el número de la guía.',
    )
  })

  it('cambiar la fecha exacta', async () => {
    render(<Baja />)

    const fecha = screen.getByLabelText('Fecha de baja (obligatorio)')
    await userEvent.clear(fecha)
    await userEvent.type(fecha, '2026-11-30')

    expect(paraApi()).toMatchObject({
      fecha: '2026-11-30',
      precision_fecha: 'exacta',
    })
  })

  describe('con precisión (corregir y alta histórica)', () => {
    it('ofrece exacta, mes y año, sin "Desconocida"', () => {
      render(<Baja conPrecision />)

      expect(
        within(grupo('Fecha de baja (obligatorio)'))
          .getAllByRole('radio')
          .map((r) => r.labels[0].textContent),
      ).toEqual(['Fecha exacta', 'Mes y año', 'Solo el año'])
    })

    it('una fecha de solo el año', async () => {
      render(<Baja conPrecision />)

      await userEvent.click(screen.getByRole('radio', { name: 'Solo el año' }))
      await userEvent.clear(screen.getByLabelText('Año de la baja'))
      await userEvent.type(screen.getByLabelText('Año de la baja'), '2019')

      expect(paraApi()).toMatchObject({
        fecha: '2019-01-01',
        precision_fecha: 'anio',
      })
    })
  })

  it('muestra cada error en su campo', () => {
    render(
      <Baja
        inicial={{ ...bajaVacia('2026-12-07'), motivo: 'muerte' }}
        errores={{
          motivo: 'Error del motivo',
          fecha: 'La fecha de baja no puede ser anterior al nacimiento.',
          causa: 'Elige la causa de la muerte.',
          detalle: 'Error del detalle',
        }}
      />,
    )

    expect(grupo('Motivo (obligatorio)')).toHaveAccessibleDescription(
      'Error del motivo',
    )
    expect(
      screen.getByLabelText('Fecha de baja (obligatorio)'),
    ).toHaveAccessibleDescription(
      'La fecha de baja no puede ser anterior al nacimiento.',
    )
    expect(grupo('Causa (obligatorio)')).toHaveAccessibleDescription(
      'Elige la causa de la muerte.',
    )
    expect(screen.getByLabelText('Detalle')).toHaveAccessibleDescription(
      expect.stringContaining('Error del detalle'),
    )
  })

  it('refCampo da la ref de cada campo para llevarle el foco', () => {
    const refs = {}
    render(
      <Baja
        inicial={{ ...bajaVacia('2026-12-07'), motivo: 'muerte' }}
        refCampo={(nombre) => (elemento) => {
          refs[nombre] = elemento
        }}
      />,
    )

    expect(refs.motivo).toBe(screen.getByRole('radio', { name: 'Venta' }))
    expect(refs.fecha).toBe(
      screen.getByLabelText('Fecha de baja (obligatorio)'),
    )
    expect(refs.causa).toBe(screen.getByRole('radio', { name: 'Enfermedad' }))
    expect(refs.detalle).toBe(screen.getByLabelText('Detalle'))
  })
})
