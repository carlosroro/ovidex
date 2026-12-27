import {
  CartesianGrid,
  Line,
  LineChart,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from 'recharts'
import Aviso from '../componentes/Aviso.jsx'
import Tarjeta from '../componentes/Tarjeta.jsx'
import { formatearFecha, formatearFechaConDia } from '../utilidades/fechas.js'
import './GraficoConteos.css'

/*
 * Las dos series. Se distinguen por el color y también por el trazo (continuo
 * o a rayas) y la marca (círculo o cuadrado).
 *
 * Los colores son variables del tema: al pasar de claro a oscuro cambian
 * solos, sin volver a pintar el gráfico.
 */
const SERIES = [
  { clave: 'adultos', nombre: 'Adultos', color: 'var(--color-principal)' },
  {
    clave: 'corderos',
    nombre: 'Corderos',
    color: 'var(--color-info-texto)',
    rayas: '6 4',
    cuadrada: true,
  },
]

const ALTO = 220
const TEXTO_EJES = { fill: 'var(--color-texto-secundario)', fontSize: 13 }

// Hasta este número de días caben marcas en los extremos de cada tramo
const MAXIMO_CON_EXTREMOS = 31

const diaYMes = (fecha) => `${fecha.slice(8)}/${fecha.slice(5, 7)}`

/*
 * Evolución de los adultos y los corderos en un periodo.
 * - puntos: lo que devuelve puntosDelPeriodo(), con null en los huecos.
 *
 * Es un dibujo: los mismos números están, en texto, en la lista de días.
 * El lector de pantalla lee un resumen.
 */
function GraficoConteos({ puntos }) {
  if (puntos.filter((punto) => punto.adultos !== null).length < 2) {
    return (
      <Aviso variante="info" titulo="Aún no hay gráfico" role="note">
        Hacen falta al menos dos días con todos los lotes contados en estas
        fechas.
      </Aviso>
    )
  }

  // Una serie sin ningún valor no se dibuja ni sale en la leyenda
  const series = SERIES.filter(({ clave }) =>
    puntos.some((punto) => punto[clave] !== null),
  )

  return (
    <Tarjeta>
      <figure className="grafico-conteos">
        <figcaption>
          <h2>Evolución</h2>
          <ul className="grafico-conteos__leyenda">
            {series.map((serie) => (
              <li key={serie.clave}>
                <Muestra serie={serie} />
                {serie.nombre}
              </li>
            ))}
          </ul>
        </figcaption>

        <div role="img" aria-label={resumenEnTexto(puntos, series)}>
          <ResponsiveContainer
            width="100%"
            height={ALTO}
            initialDimension={{ width: 320, height: ALTO }}
          >
            <LineChart
              data={puntos}
              margin={{ top: 8, right: 12, bottom: 0, left: 0 }}
              // Los datos se leen en la lista: el dibujo no recibe el foco
              accessibilityLayer={false}
            >
              <CartesianGrid
                vertical={false}
                stroke="var(--color-borde-tarjeta)"
              />
              <XAxis
                dataKey="fecha"
                tickFormatter={diaYMes}
                minTickGap={24}
                tick={TEXTO_EJES}
                tickLine={false}
                stroke="var(--color-borde-campo)"
              />
              <YAxis
                // Desde 0, para no exagerar las diferencias pequeñas
                domain={[0, 'auto']}
                allowDecimals={false}
                width={38}
                tick={TEXTO_EJES}
                tickLine={false}
                axisLine={false}
              />
              <Tooltip
                content={<GloboDia />}
                isAnimationActive={false}
                cursor={{ stroke: 'var(--color-borde-campo)' }}
              />
              {series.map((serie) => (
                <Line
                  key={serie.clave}
                  dataKey={serie.clave}
                  name={serie.nombre}
                  type="linear"
                  stroke={serie.color}
                  strokeWidth={2}
                  strokeDasharray={serie.rayas}
                  // Un día sin valor corta la línea: no se une por encima
                  connectNulls={false}
                  isAnimationActive={false}
                  dot={({ key, cx, cy, index }) =>
                    llevaMarca(puntos, index, serie.clave) ? (
                      <Marca key={key} cx={cx} cy={cy} serie={serie} />
                    ) : (
                      <g key={key} />
                    )
                  }
                  activeDot={({ key, cx, cy }) => (
                    <Marca key={key} cx={cx} cy={cy} serie={serie} radio={6} />
                  )}
                />
              ))}
            </LineChart>
          </ResponsiveContainer>
        </div>

        <p className="grafico-conteos__nota">
          Los días incompletos o sin contar dejan un hueco. Todos los números
          están en la lista de días.
        </p>
      </figure>
    </Tarjeta>
  )
}

/*
 * ¿Se dibuja la marca de ese día? No en todos, porque taparían la línea:
 * - siempre, si está suelto entre dos huecos: sin línea, no se vería;
 * - en los periodos cortos, también al empezar y al acabar cada tramo.
 */
function llevaMarca(puntos, i, clave) {
  if (puntos[i][clave] === null) return false

  const huecoAntes = (puntos[i - 1]?.[clave] ?? null) === null
  const huecoDespues = (puntos[i + 1]?.[clave] ?? null) === null
  return puntos.length <= MAXIMO_CON_EXTREMOS
    ? huecoAntes || huecoDespues
    : huecoAntes && huecoDespues
}

/* Marca de un día, con un borde del color del fondo que la separa. */
function Marca({ cx, cy, serie, radio = 4 }) {
  const estilo = {
    fill: serie.color,
    stroke: 'var(--color-superficie)',
    strokeWidth: 1.5,
  }

  return serie.cuadrada ? (
    <rect
      x={cx - radio}
      y={cy - radio}
      width={radio * 2}
      height={radio * 2}
      {...estilo}
    />
  ) : (
    <circle cx={cx} cy={cy} r={radio} {...estilo} />
  )
}

/* Trozo de línea con su marca, para la leyenda. */
function Muestra({ serie }) {
  return (
    <svg width="32" height="14" aria-hidden="true">
      <line
        x1="0"
        x2="32"
        y1="7"
        y2="7"
        stroke={serie.color}
        strokeWidth="2"
        strokeDasharray={serie.rayas}
      />
      <Marca cx={16} cy={7} serie={serie} />
    </svg>
  )
}

/* Datos del día que se toca (Recharts pasa active, payload y label). */
function GloboDia({ active, payload, label }) {
  if (!active || !label) return null

  const valores = (payload ?? []).filter(({ value }) => value !== null)

  return (
    <div className="grafico-conteos__globo">
      <strong>{formatearFechaConDia(label)}</strong>
      {valores.length === 0 ? (
        <p>Incompleto o sin contar</p>
      ) : (
        <ul>
          {valores.map(({ dataKey, name, value }) => (
            <li key={dataKey}>
              <Muestra serie={SERIES.find((s) => s.clave === dataKey)} />
              {name}: <strong>{value}</strong>
            </li>
          ))}
        </ul>
      )}
    </div>
  )
}

/* "Gráfico del 01/01/2026 al 10/01/2026. Adultos: entre 10 y 12…" */
function resumenEnTexto(puntos, series) {
  const partes = series.map(({ clave, nombre }) => {
    const valores = puntos.map((p) => p[clave]).filter((v) => v !== null)
    return `${nombre}: entre ${Math.min(...valores)} y ${Math.max(...valores)}, el último ${valores.at(-1)}.`
  })

  return [
    `Gráfico del ${formatearFecha(puntos[0].fecha)} al ${formatearFecha(puntos.at(-1).fecha)}.`,
    ...partes,
  ].join(' ')
}

export default GraficoConteos
