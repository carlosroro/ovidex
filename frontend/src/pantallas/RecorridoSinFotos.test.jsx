import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { listarAnimales, obtenerAnimal } from '../api/animales.js'
import { subirFoto } from '../api/fotos.js'
import CensoProvider from '../censo/CensoProvider.jsx'
import { fotoDePrueba } from '../pruebas/fotos.js'
import { prepararFoto } from '../utilidades/imagen.js'
import RecorridoSinFotos from './RecorridoSinFotos.jsx'

vi.mock('../api/animales.js', () => ({
  listarAnimales: vi.fn(),
  obtenerAnimal: vi.fn(),
}))
vi.mock('../api/fotos.js', () => ({ subirFoto: vi.fn(), borrarFoto: vi.fn() }))
vi.mock('../utilidades/imagen.js', async (original) => ({
  ...(await original()),
  prepararFoto: vi.fn(),
}))

/*
 * "Servidor" falso en memoria: guarda los animales con sus fotos y responde
 * como la API (el listado con los indicadores, la ficha con sus fotos).
 * Al subir una foto, la añade al animal. Datos inventados.
 */
let servidor

function animal(numero, { nombre, estado = 'activa', fotos = [] } = {}) {
  return {
    id: `id-${numero}`,
    codigo_oficial: `ES${String(numero).padStart(12, '0')}`,
    nombre_o_numero: nombre ?? `Prueba ${numero}`,
    sexo: 'hembra',
    reproductor: false,
    estado,
    fotos,
  }
}

const foto = (tipo) => fotoDePrueba({ tipo })

function conIndicadores(datos) {
  return {
    ...datos,
    tiene_foto_cara: datos.fotos.some((f) => f.tipo === 'cara'),
    tiene_foto_costado: datos.fotos.some((f) => f.tipo === 'costado'),
  }
}

function prepararServidor(animales) {
  servidor = new Map(animales.map((a) => [a.id, structuredClone(a)]))

  listarAnimales.mockImplementation(async () =>
    [...servidor.values()].map((a) => {
      const sinFotos = conIndicadores(a)
      delete sinFotos.fotos
      return sinFotos
    }),
  )
  obtenerAnimal.mockImplementation(async (id) =>
    conIndicadores(structuredClone(servidor.get(id))),
  )
  subirFoto.mockImplementation(async (id, datos) => {
    const nueva = fotoDePrueba({ id: datos.id, tipo: datos.tipo })
    servidor.get(id).fotos.push(nueva)
    return nueva
  })
}

function pintar() {
  return render(
    <MemoryRouter initialEntries={['/rebano/sin-fotos']}>
      <CensoProvider>
        <Routes>
          <Route path="/rebano" element={<h1>Lista</h1>} />
          <Route path="/rebano/sin-fotos" element={<RecorridoSinFotos />} />
          <Route path="/rebano/:id" element={<h1>Ficha</h1>} />
        </Routes>
      </CensoProvider>
    </MemoryRouter>,
  )
}

// Nombre del animal que se muestra en el recorrido
const animalActual = () => screen.findByRole('heading', { level: 2 })
const posicion = (texto) => screen.findByText(texto)
const siguiente = () =>
  userEvent.click(screen.getByRole('button', { name: 'Siguiente' }))

/*
 * Hace la foto que falta en un hueco ('cara' o 'costado') como el usuario:
 * pulsa el hueco, elige "Hacer foto" (el menú se cierra y el móvil abriría
 * la cámara) y la "cámara" entrega el archivo.
 */
async function hacerFoto(tipo) {
  await userEvent.click(
    screen.getByRole('button', { name: `Añadir foto de ${tipo} (sin foto)` }),
  )
  const hueco = screen
    .getByRole('dialog', { name: `Foto de ${tipo}` })
    .closest('.hueco-foto__marco')
  await userEvent.click(
    within(hueco).getByRole('button', { name: 'Hacer foto' }),
  )
  await userEvent.upload(
    within(hueco).getByTestId('campo-camara'),
    new File(['x'], `${tipo}.jpg`, { type: 'image/jpeg' }),
  )
  await screen.findByRole('button', {
    name: new RegExp(`^Ver foto de ${tipo}`),
  })
}

// Censo de prueba: en orden de crotal, el recorrido es 1, 3 y 5
const CENSO = [
  animal(1, { nombre: 'Prueba Uno' }),
  animal(2, { nombre: 'Prueba Dos', fotos: [foto('cara'), foto('costado')] }),
  animal(3, { nombre: 'Prueba Tres', fotos: [foto('cara')] }),
  animal(4, { nombre: 'Prueba Cuatro', estado: 'baja' }),
  animal(5, { nombre: 'Prueba Cinco', fotos: [foto('costado')] }),
]

describe('Recorrido "Ovejas sin fotos"', () => {
  beforeEach(() => {
    vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:vista-previa')
    vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {})
    prepararFoto.mockResolvedValue({
      foto: new Blob(['foto']),
      miniatura: new Blob(['mini']),
      tomadaEl: '2026-11-28T10:00:00+01:00',
    })
  })

  afterEach(() => {
    vi.restoreAllMocks()
    vi.clearAllMocks()
  })

  it('empieza por el primero, con su posición, su crotal y sus huecos', async () => {
    prepararServidor(CENSO)
    pintar()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Ovejas sin fotos' }),
    ).toBeInTheDocument()
    expect(await animalActual()).toHaveTextContent('Prueba Uno')
    expect(screen.getByText('1 de 3')).toBeInTheDocument()
    expect(screen.getByText('ES 0000 0000 0001')).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Añadir foto de cara (sin foto)' }),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Añadir foto de costado (sin foto)' }),
    ).toBeInTheDocument()
  })

  it('recorre en orden de crotal solo los activos a los que les falta alguna foto', async () => {
    prepararServidor(CENSO)
    pintar()

    expect(await animalActual()).toHaveTextContent('Prueba Uno')
    await siguiente()
    expect(await animalActual()).toHaveTextContent('Prueba Tres')
    expect(screen.getByText('2 de 3')).toBeInTheDocument()
    // Ya tiene cara: se ve su miniatura; solo falta el costado
    expect(
      screen.getByRole('button', { name: /^Ver foto de cara/ }),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Añadir foto de costado (sin foto)' }),
    ).toBeInTheDocument()

    await siguiente()
    expect(await animalActual()).toHaveTextContent('Prueba Cinco')
    expect(screen.getByText('3 de 3')).toBeInTheDocument()
    // Ni el que tiene las dos fotos ni el de baja aparecen
    expect(screen.queryByText('Prueba Dos')).not.toBeInTheDocument()
    expect(screen.queryByText('Prueba Cuatro')).not.toBeInTheDocument()
  })

  it('completar un animal no lo saca del recorrido hasta pulsar "Siguiente"', async () => {
    prepararServidor(CENSO)
    pintar()
    expect(await animalActual()).toHaveTextContent('Prueba Uno')

    await hacerFoto('cara')
    await hacerFoto('costado')

    // Sigue en el mismo animal, ya con sus dos fotos
    expect(screen.getByRole('heading', { level: 2 })).toHaveTextContent(
      'Prueba Uno',
    )
    expect(screen.getByText('1 de 3')).toBeInTheDocument()
    expect(subirFoto).toHaveBeenCalledTimes(2)

    await siguiente()
    expect(await animalActual()).toHaveTextContent('Prueba Tres')
    expect(screen.getByText('2 de 3')).toBeInTheDocument()
  })

  it('"Ver ficha" abre la ficha del animal', async () => {
    prepararServidor(CENSO)
    pintar()
    await animalActual()

    expect(screen.getByRole('link', { name: 'Ver ficha' })).toHaveAttribute(
      'href',
      '/rebano/id-1',
    )
    await userEvent.click(screen.getByRole('link', { name: 'Ver ficha' }))
    expect(
      screen.getByRole('heading', { level: 1, name: 'Ficha' }),
    ).toBeInTheDocument()
  })

  it('si se salta alguno, al final dice que quedan pendientes', async () => {
    prepararServidor(CENSO)
    pintar()

    await animalActual()
    await siguiente()
    await posicion('2 de 3')
    await siguiente()
    await posicion('3 de 3')
    await siguiente()

    expect(await screen.findByText('Has llegado al final')).toBeInTheDocument()
    expect(
      screen.getByText('Quedan 3 animales con alguna foto pendiente.'),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('link', { name: 'Volver a Rebaño' }),
    ).toHaveAttribute('href', '/rebano')
  })

  it('si se completan todos, al final dice que no quedan', async () => {
    prepararServidor([
      animal(1, { nombre: 'Prueba Uno', fotos: [foto('cara')] }),
      animal(2, {
        nombre: 'Prueba Dos',
        fotos: [foto('cara'), foto('costado')],
      }),
    ])
    pintar()
    expect(await animalActual()).toHaveTextContent('Prueba Uno')
    expect(screen.getByText('1 de 1')).toBeInTheDocument()

    await hacerFoto('costado')
    await siguiente()

    expect(
      await screen.findByText('No quedan ovejas sin fotos'),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('link', { name: 'Volver a Rebaño' }),
    ).toBeInTheDocument()
  })

  it('si no falta ninguna foto, lo dice al entrar', async () => {
    prepararServidor([
      animal(2, { fotos: [foto('cara'), foto('costado')] }),
      animal(4, { estado: 'baja' }),
    ])
    pintar()

    expect(
      await screen.findByText('No quedan ovejas sin fotos'),
    ).toBeInTheDocument()
    expect(obtenerAnimal).not.toHaveBeenCalled()
  })

  it('al recargar empieza de nuevo con los que siguen pendientes', async () => {
    prepararServidor(CENSO)
    const { unmount } = pintar()
    expect(await animalActual()).toHaveTextContent('Prueba Uno')
    await hacerFoto('cara')
    await hacerFoto('costado')
    await siguiente()
    expect(await animalActual()).toHaveTextContent('Prueba Tres')

    // Recargar la página: la app (y su censo en memoria) empieza de cero
    unmount()
    pintar()

    expect(await animalActual()).toHaveTextContent('Prueba Tres')
    expect(screen.getByText('1 de 2')).toBeInTheDocument()
  })

  it('si no se puede cargar el rebaño, avisa y permite reintentar', async () => {
    prepararServidor(CENSO)
    listarAnimales.mockRejectedValueOnce(new Error('sin conexión'))
    pintar()

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'No se puede cargar el rebaño',
    )
    await userEvent.click(screen.getByRole('button', { name: 'Reintentar' }))

    expect(await animalActual()).toHaveTextContent('Prueba Uno')
  })
})
