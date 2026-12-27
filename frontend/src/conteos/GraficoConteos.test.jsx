import { render, screen } from '@testing-library/react'
import { describe, expect, it } from 'vitest'
import GraficoConteos from './GraficoConteos.jsx'

const punto = (dia, adultos, corderos = null) => ({
  fecha: `2026-01-${dia}`,
  adultos,
  corderos,
})

// Con un hueco el día 08
const PUNTOS = [
  punto('06', 10, 3),
  punto('07', 12, 4),
  punto('08', null),
  punto('09', 11, 5),
]

const lineas = (contenedor) =>
  [...contenedor.querySelectorAll('path.recharts-line-curve')].map((linea) => ({
    // Cada "M" empieza un tramo nuevo de la línea
    tramos: linea.getAttribute('d').match(/M/g).length,
    color: linea.getAttribute('stroke'),
    rayas: linea.getAttribute('stroke-dasharray'),
  }))

describe('GraficoConteos', () => {
  it('un día sin valor corta la línea, y las series se distinguen sin color', () => {
    const { container } = render(<GraficoConteos puntos={PUNTOS} />)
    const [adultos, corderos] = lineas(container)

    expect(adultos.tramos).toBe(2)
    expect(adultos.rayas).toBeNull()
    expect(corderos.rayas).not.toBeNull()
    // Colores del tema, no escritos a mano
    expect(adultos.color).toMatch(/^var\(--color-/)
    expect(corderos.color).toMatch(/^var\(--color-/)
  })

  it('marca un día suelto entre dos huecos, que no tiene línea', () => {
    const { container } = render(
      <GraficoConteos puntos={PUNTOS.map((p) => ({ ...p, corderos: null }))} />,
    )

    // Los extremos del tramo 06-07 y el día 09, suelto
    expect(container.querySelectorAll('.recharts-surface circle')).toHaveLength(
      3,
    )
  })

  it('tiene un resumen para el lector de pantalla', () => {
    render(<GraficoConteos puntos={PUNTOS} />)

    expect(screen.getByRole('img')).toHaveAccessibleName(
      'Gráfico del 06/01/2026 al 09/01/2026. Adultos: entre 10 y 12, el último 11. Corderos: entre 3 y 5, el último 5.',
    )
  })

  it('sin corderos contados solo dibuja los adultos', () => {
    const { container } = render(
      <GraficoConteos puntos={[punto('06', 10), punto('07', 12)]} />,
    )

    expect(lineas(container)).toHaveLength(1)
    expect(screen.queryByText('Corderos')).not.toBeInTheDocument()
  })

  it('con menos de dos días completos dice que hacen falta más conteos', () => {
    render(<GraficoConteos puntos={[punto('06', 10), punto('07', null)]} />)

    expect(screen.queryByRole('img')).not.toBeInTheDocument()
    expect(screen.getByText('Aún no hay gráfico')).toBeInTheDocument()
  })
})
