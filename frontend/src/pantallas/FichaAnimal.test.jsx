import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { obtenerAnimal } from '../api/animales.js'
import { ErrorApi } from '../api/cliente.js'
import { borrarFoto, subirFoto } from '../api/fotos.js'
import { CensoContext } from '../censo/contexto.js'
import { fotoDePrueba } from '../pruebas/fotos.js'
import { prepararFoto } from '../utilidades/imagen.js'
import FichaAnimal from './FichaAnimal.jsx'

vi.mock('../api/animales.js', () => ({ obtenerAnimal: vi.fn() }))
vi.mock('../api/fotos.js', () => ({ subirFoto: vi.fn(), borrarFoto: vi.fn() }))
// Se simula solo prepararFoto (jsdom no puede dibujar imágenes)
vi.mock('../utilidades/imagen.js', async (original) => ({
  ...(await original()),
  prepararFoto: vi.fn(),
}))

// Función del censo que la ficha llama al cambiar las fotos
const guardarEnCenso = vi.fn()

// Datos inventados con la forma de la respuesta de GET /api/animales/{id}
function animal(cambios = {}) {
  return {
    id: 'id-15',
    codigo_oficial: 'ES000000000015',
    tipo_electronico: 'bolo',
    nombre_o_numero: 'Prueba 15',
    sexo: 'hembra',
    reproductor: false,
    raza: 'Raza de prueba A',
    fecha_nacimiento: '2021-03-14',
    precision_nacimiento: 'exacta',
    origen: 'nacida',
    estado: 'activa',
    notas: null,
    madre_id: 'id-5',
    padre_id: 'id-1',
    madre: {
      id: 'id-5',
      codigo_oficial: 'ES000000000005',
      nombre_o_numero: 'Prueba 5',
    },
    padre: {
      id: 'id-1',
      codigo_oficial: 'ES000000000001',
      nombre_o_numero: null,
    },
    creado_por: { id: 'u1', nombre: 'Usuario de Prueba Uno' },
    modificado_por: { id: 'u2', nombre: 'Usuario de Prueba Dos' },
    created_at: '2026-11-01T10:00:00+01:00',
    updated_at: '2026-11-20T10:00:00+01:00',
    tiene_foto_cara: false,
    tiene_foto_costado: false,
    fotos: [],
    ...cambios,
  }
}

// Muestra la dirección actual (para comprobar adónde llevan los enlaces)
function Direccion() {
  const { pathname, search } = useLocation()
  return (
    <p data-testid="direccion">
      {pathname}
      {search}
    </p>
  )
}

function pintar({ ruta = '/rebano/id-15', estado } = {}) {
  render(
    <CensoContext value={{ guardarEnCenso }}>
      <MemoryRouter initialEntries={[{ pathname: ruta, state: estado }]}>
        <Routes>
          <Route path="/rebano" element={<h1>Lista</h1>} />
          <Route path="/rebano/:id" element={<FichaAnimal />} />
          <Route path="/rebano/:id/editar" element={<h1>Editar</h1>} />
          <Route path="/rebano/lotes/:loteId" element={<h1>Lote</h1>} />
        </Routes>
        <Direccion />
      </MemoryRouter>
    </CensoContext>,
  )
}

const direccion = () => screen.getByTestId('direccion').textContent
const titulo = () => screen.findByRole('heading', { level: 1 })

// Valor de una fila de la pestaña Datos ("Raza" → "Raza de prueba A")
function dato(nombre) {
  const termino = screen.getByText(nombre, { selector: 'dt' })
  return termino.nextElementSibling
}

describe('Ficha del animal', () => {
  beforeEach(() => {
    obtenerAnimal.mockReset()
  })

  it('pide el animal de la dirección y lo indica mientras carga', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar()

    expect(screen.getByRole('status')).toHaveTextContent('Cargando la ficha…')
    expect(obtenerAnimal).toHaveBeenCalledWith('id-15')
    expect(await titulo()).toHaveTextContent('Prueba 15')
  })

  it('muestra la tarjeta DNI: tipo, estado, código agrupado y etiquetas', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar()

    const tarjeta = (await titulo()).closest('section')
    expect(tarjeta).toHaveTextContent('Oveja')
    expect(within(tarjeta).getByText('Activa')).toBeInTheDocument()
    expect(within(tarjeta).getByText('Código oficial')).toBeInTheDocument()
    expect(within(tarjeta).getByText('ES 0000 0000 0015')).toBeInTheDocument()

    const etiquetas = within(tarjeta).getByRole('list', { name: 'Resumen' })
    expect(etiquetas).toHaveTextContent('Hembra')
    expect(etiquetas).toHaveTextContent('años')
    expect(etiquetas).toHaveTextContent('Bolo ruminal')
  })

  it('sin fotos, los huecos de cara y costado dicen "Sin foto"', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar()
    await titulo()

    expect(
      screen.getByRole('button', { name: 'Añadir foto de cara (sin foto)' }),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Añadir foto de costado (sin foto)' }),
    ).toBeInTheDocument()
    expect(screen.getAllByText('Sin foto')).toHaveLength(2)
  })

  it('sin nombre, el título son los últimos 4 dígitos del crotal', async () => {
    obtenerAnimal.mockResolvedValue(
      animal({ nombre_o_numero: null, codigo_oficial: 'ES000000000123' }),
    )
    pintar()

    expect(await titulo()).toHaveTextContent('…0123')
  })

  it('un carnero reproductor de baja', async () => {
    obtenerAnimal.mockResolvedValue(
      animal({ sexo: 'macho', reproductor: true, estado: 'baja' }),
    )
    pintar()

    const tarjeta = (await titulo()).closest('section')
    expect(tarjeta).toHaveTextContent('Carnero reproductor')
    expect(within(tarjeta).getByText('Baja')).toBeInTheDocument()
    expect(within(tarjeta).getByText('Reproductor')).toBeInTheDocument()
  })

  it('con la fecha desconocida no hay etiqueta de edad', async () => {
    obtenerAnimal.mockResolvedValue(
      animal({ fecha_nacimiento: null, precision_nacimiento: 'desconocida' }),
    )
    pintar()
    await titulo()

    const etiquetas = screen.getByRole('list', { name: 'Resumen' })
    expect(within(etiquetas).getAllByRole('listitem')).toHaveLength(2)
    expect(dato('Nacimiento')).toHaveTextContent('Desconocida')
  })

  it.each([
    ['exacta', '2021-03-14', '14/03/2021', /^\d+ años$/],
    ['mes', '2021-03-01', '03/2021 (aprox.)', /^≈ \d+ años$/],
    ['anio', '2021-01-01', '2021 (aprox.)', /^≈ \d+ años$/],
  ])(
    'nacimiento con precisión %s',
    async (precision, fecha, textoNacimiento, textoEdad) => {
      obtenerAnimal.mockResolvedValue(
        animal({ fecha_nacimiento: fecha, precision_nacimiento: precision }),
      )
      pintar()
      await titulo()

      expect(dato('Nacimiento')).toHaveTextContent(textoNacimiento)
      const etiquetas = screen.getByRole('list', { name: 'Resumen' })
      expect(within(etiquetas).getByText(textoEdad)).toBeInTheDocument()
    },
  )

  it('la pestaña Datos muestra raza, origen, madre, padre y notas', async () => {
    obtenerAnimal.mockResolvedValue(animal({ notas: 'Nota inventada.' }))
    pintar()
    await titulo()

    expect(screen.getByRole('tab', { name: 'Datos' })).toHaveAttribute(
      'aria-selected',
      'true',
    )
    expect(dato('Raza')).toHaveTextContent('Raza de prueba A')
    expect(dato('Origen')).toHaveTextContent('Nacida en la explotación')
    expect(dato('Madre')).toHaveTextContent('Prueba 5 · …0005')
    // El padre no tiene nombre: se muestra su crotal agrupado
    expect(dato('Padre')).toHaveTextContent('ES 0000 0000 0001')
    expect(screen.getByRole('heading', { name: 'Notas' })).toBeInTheDocument()
    expect(screen.getByText('Nota inventada.')).toBeInTheDocument()
  })

  it('sin raza, padre ni notas muestra guiones y no muestra Notas', async () => {
    obtenerAnimal.mockResolvedValue(
      animal({ raza: null, padre: null, padre_id: null }),
    )
    pintar()
    await titulo()

    expect(dato('Raza')).toHaveTextContent('—')
    expect(dato('Padre')).toHaveTextContent('—')
    expect(
      screen.queryByRole('heading', { name: 'Notas' }),
    ).not.toBeInTheDocument()
  })

  it('el lote es un enlace a la pantalla del lote', async () => {
    obtenerAnimal.mockResolvedValue(
      animal({
        lote_id: 'lote-a',
        lote: { id: 'lote-a', nombre: 'Lote de prueba A', estado: 'activo' },
      }),
    )
    pintar()
    await titulo()

    expect(dato('Lote')).toHaveTextContent(/^Lote de prueba A$/)
    await userEvent.click(
      within(dato('Lote')).getByRole('link', { name: 'Lote de prueba A' }),
    )

    expect(direccion()).toBe('/rebano/lotes/lote-a')
  })

  it('sin lote muestra "Sin lote"', async () => {
    obtenerAnimal.mockResolvedValue(animal({ lote_id: null, lote: null }))
    pintar()
    await titulo()

    expect(dato('Lote')).toHaveTextContent('Sin lote')
    expect(within(dato('Lote')).queryByRole('link')).not.toBeInTheDocument()
  })

  it('una baja en un lote archivado muestra el enlace y "(archivado)"', async () => {
    obtenerAnimal.mockResolvedValue(
      animal({
        estado: 'baja',
        lote_id: 'lote-z',
        lote: {
          id: 'lote-z',
          nombre: 'Lote de prueba archivado',
          estado: 'archivado',
        },
      }),
    )
    pintar()
    await titulo()

    expect(dato('Lote')).toHaveTextContent(
      'Lote de prueba archivado (archivado)',
    )
    expect(
      within(dato('Lote')).getByRole('link', {
        name: 'Lote de prueba archivado',
      }),
    ).toHaveAttribute('href', '/rebano/lotes/lote-z')
  })

  it('el enlace a la madre abre su ficha y vuelve a la pestaña Datos', async () => {
    obtenerAnimal.mockResolvedValueOnce(animal()).mockResolvedValueOnce(
      animal({
        id: 'id-5',
        codigo_oficial: 'ES000000000005',
        nombre_o_numero: 'Prueba 5',
        madre: null,
        padre: null,
      }),
    )
    pintar()
    await titulo()
    await userEvent.click(screen.getByRole('tab', { name: 'Sanidad' }))

    // La pestaña Sanidad oculta Datos: se vuelve a Datos para usar el enlace
    await userEvent.click(screen.getByRole('tab', { name: 'Datos' }))
    await userEvent.click(
      screen.getByRole('link', { name: 'Prueba 5 · …0005' }),
    )

    expect(direccion()).toBe('/rebano/id-5')
    expect(obtenerAnimal).toHaveBeenLastCalledWith('id-5')
    expect(
      await screen.findByRole('heading', { level: 1, name: 'Prueba 5' }),
    ).toBeInTheDocument()
    expect(screen.getByRole('tab', { name: 'Datos' })).toHaveAttribute(
      'aria-selected',
      'true',
    )
  })

  it('al cambiar de ficha con otra pestaña elegida, vuelve a Datos', async () => {
    obtenerAnimal
      .mockResolvedValueOnce(animal())
      .mockResolvedValueOnce(
        animal({ id: 'id-5', nombre_o_numero: 'Prueba 5' }),
      )
    pintar()
    await titulo()

    await userEvent.click(screen.getByRole('tab', { name: 'Historial' }))
    await userEvent.click(screen.getByRole('tab', { name: 'Datos' }))
    await userEvent.click(screen.getByRole('link', { name: /Prueba 5/ }))

    await screen.findByRole('heading', { level: 1, name: 'Prueba 5' })
    expect(screen.getByRole('tab', { name: 'Datos' })).toHaveAttribute(
      'aria-selected',
      'true',
    )
  })

  it('las demás pestañas dicen "Próximamente"', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar()
    await titulo()

    for (const nombre of ['Reproducción', 'Sanidad', 'Historial']) {
      await userEvent.click(screen.getByRole('tab', { name: nombre }))
      expect(screen.getByRole('tabpanel')).toHaveTextContent('Próximamente')
    }
  })

  it('las pestañas se recorren con las flechas', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar()
    await titulo()

    screen.getByRole('tab', { name: 'Datos' }).focus()
    await userEvent.keyboard('{ArrowRight}')

    expect(screen.getByRole('tab', { name: 'Reproducción' })).toHaveFocus()
    expect(screen.getByRole('tab', { name: 'Reproducción' })).toHaveAttribute(
      'aria-selected',
      'true',
    )
  })

  it('el pie dice quién la modificó y cuándo', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar()
    await titulo()

    expect(
      screen.getByText('Modificada por Usuario de Prueba Dos · 20/11/2026'),
    ).toBeInTheDocument()
  })

  it('si el usuario ya no existe, el pie solo dice la fecha', async () => {
    obtenerAnimal.mockResolvedValue(animal({ modificado_por: null }))
    pintar()
    await titulo()

    expect(screen.getByText('Modificada el 20/11/2026')).toBeInTheDocument()
  })

  it('"Editar" lleva al formulario de edición', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar()
    await titulo()

    await userEvent.click(screen.getByRole('link', { name: 'Editar' }))

    expect(direccion()).toBe('/rebano/id-15/editar')
  })

  it('"Rebaño" vuelve a la lista con la búsqueda que tenía', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar({ estado: { busquedaRebano: 'buscar=15&sexo=hembra' } })
    await titulo()

    await userEvent.click(screen.getByRole('link', { name: 'Rebaño' }))

    expect(direccion()).toBe('/rebano?buscar=15&sexo=hembra')
  })

  it('abierta directamente, "Rebaño" vuelve a la lista sin filtros', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar()
    await titulo()

    expect(screen.getByRole('link', { name: 'Rebaño' })).toHaveAttribute(
      'href',
      '/rebano',
    )
  })

  it('la búsqueda de la lista se conserva al ir a la madre', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar({ estado: { busquedaRebano: 'buscar=15' } })
    await titulo()

    await userEvent.click(
      screen.getByRole('link', { name: 'Prueba 5 · …0005' }),
    )
    await titulo()

    expect(screen.getByRole('link', { name: 'Rebaño' })).toHaveAttribute(
      'href',
      '/rebano?buscar=15',
    )
  })

  it('si el animal no existe, lo dice y ofrece ir a Rebaño', async () => {
    obtenerAnimal.mockRejectedValue(
      new ErrorApi({ tipo: 'http', estado: 404, datos: null }),
    )
    pintar()

    expect(await screen.findByText('Este animal no existe')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Ir a Rebaño' })).toHaveAttribute(
      'href',
      '/rebano',
    )
    expect(
      screen.queryByRole('link', { name: 'Editar' }),
    ).not.toBeInTheDocument()
  })

  it('sin conexión muestra el error y permite reintentar', async () => {
    obtenerAnimal
      .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
      .mockResolvedValueOnce(animal())
    pintar()

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'No se puede cargar la ficha',
    )
    await userEvent.click(screen.getByRole('button', { name: 'Reintentar' }))

    expect(await titulo()).toHaveTextContent('Prueba 15')
    expect(obtenerAnimal).toHaveBeenCalledTimes(2)
  })
})

describe('Fotos en la ficha', () => {
  const CARA = fotoDePrueba({
    id: 'cara-1',
    tipo: 'cara',
    tomada_el: '2026-05-10T10:00:00+00:00',
  })
  const COSTADO = fotoDePrueba({
    id: 'costado-1',
    tipo: 'costado',
    tomada_el: '2026-05-10T10:05:00+00:00',
  })
  const GALERIA_RECIENTE = fotoDePrueba({
    id: 'galeria-2',
    tomada_el: '2026-11-15T10:00:00+00:00',
  })
  const GALERIA_ANTIGUA = fotoDePrueba({
    id: 'galeria-1',
    tomada_el: '2026-06-01T10:00:00+00:00',
  })

  const archivo = (nombre) => new File(['x'], nombre, { type: 'image/jpeg' })
  const galeria = () =>
    screen.getByRole('heading', { name: /^Galería/ }).closest('section')
  const visor = () => screen.getByRole('dialog', { name: 'Visor de fotos' })

  beforeEach(() => {
    obtenerAnimal.mockReset()
    guardarEnCenso.mockReset()
    subirFoto.mockReset()
    borrarFoto.mockReset()
    // jsdom no tiene URL.createObjectURL ni puede preparar imágenes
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
  })

  it('los huecos muestran las miniaturas de la cara y el costado', async () => {
    obtenerAnimal.mockResolvedValue(animal({ fotos: [CARA, COSTADO] }))
    pintar()
    await titulo()

    const cara = screen.getByRole('button', {
      name: 'Ver foto de cara del 10/05/2026',
    })
    expect(cara.querySelector('img')).toHaveAttribute(
      'src',
      '/api/fotos/cara-1/miniatura',
    )
    expect(
      screen.getByRole('button', {
        name: 'Ver foto de costado del 10/05/2026',
      }),
    ).toBeInTheDocument()
    expect(screen.queryByText('Sin foto')).not.toBeInTheDocument()
  })

  it('la galería va en la pestaña Datos, entre los datos y las notas', async () => {
    obtenerAnimal.mockResolvedValue(
      animal({
        notas: 'Nota inventada.',
        fotos: [CARA, GALERIA_RECIENTE, GALERIA_ANTIGUA],
      }),
    )
    pintar()
    await titulo()

    expect(
      screen.getByRole('heading', { name: 'Galería (2)' }),
    ).toBeInTheDocument()
    const miniaturas = within(galeria()).getAllByRole('button', {
      name: /^Ver/,
    })
    expect(miniaturas.map((b) => b.getAttribute('aria-label'))).toEqual([
      'Ver foto de galería del 15/11/2026',
      'Ver foto de galería del 01/06/2026',
    ])

    // Orden dentro de la pestaña: datos, galería y notas
    const lista = screen.getByRole('tabpanel').querySelector('dl')
    const notas = screen.getByRole('heading', { name: 'Notas' })
    const siguiente = Node.DOCUMENT_POSITION_FOLLOWING
    expect(lista.compareDocumentPosition(galeria()) & siguiente).toBeTruthy()
    expect(galeria().compareDocumentPosition(notas) & siguiente).toBeTruthy()
  })

  it('el visor recorre cara, costado y galería', async () => {
    const usuario = userEvent.setup()
    obtenerAnimal.mockResolvedValue(
      animal({ fotos: [CARA, COSTADO, GALERIA_RECIENTE] }),
    )
    pintar()
    await titulo()

    await usuario.click(
      screen.getByRole('button', {
        name: 'Ver foto de costado del 10/05/2026',
      }),
    )

    expect(within(visor()).getByRole('img')).toHaveAttribute(
      'src',
      '/api/fotos/costado-1',
    )
    expect(within(visor()).getByText('2 de 3')).toBeInTheDocument()
    await usuario.click(
      within(visor()).getByRole('button', { name: 'Foto siguiente' }),
    )
    expect(within(visor()).getByRole('img')).toHaveAttribute(
      'src',
      '/api/fotos/galeria-2',
    )
  })

  it('hacer la foto de un hueco vacío la sube y actualiza la ficha y el censo', async () => {
    const usuario = userEvent.setup()
    const nuevaCara = fotoDePrueba({
      id: 'cara-nueva',
      tipo: 'cara',
      tomada_el: '2026-11-28T09:00:00+00:00',
    })
    obtenerAnimal
      .mockResolvedValueOnce(animal())
      .mockResolvedValueOnce(
        animal({ tiene_foto_cara: true, fotos: [nuevaCara] }),
      )
    subirFoto.mockResolvedValue(nuevaCara)
    pintar()
    await titulo()

    await usuario.click(
      screen.getByRole('button', { name: 'Añadir foto de cara (sin foto)' }),
    )
    const hueco = screen
      .getByRole('dialog', { name: 'Foto de cara' })
      .closest('.hueco-foto__marco')
    await usuario.upload(
      within(hueco).getByTestId('campo-camara'),
      archivo('cara.jpg'),
    )

    expect(
      await screen.findByRole('button', {
        name: 'Ver foto de cara del 28/11/2026',
      }),
    ).toBeInTheDocument()
    expect(subirFoto).toHaveBeenCalledWith(
      'id-15',
      expect.objectContaining({ tipo: 'cara' }),
    )
    // Rebaño se entera de que ya tiene cara (sin la lista de fotos)
    const enCenso = guardarEnCenso.mock.calls[0][0]
    expect(enCenso).toMatchObject({ id: 'id-15', tiene_foto_cara: true })
    expect(enCenso).not.toHaveProperty('fotos')
  })

  it('al sustituir la cara, la anterior aparece en la galería con su fecha', async () => {
    const usuario = userEvent.setup()
    const nuevaCara = fotoDePrueba({
      id: 'cara-nueva',
      tipo: 'cara',
      tomada_el: '2026-11-28T09:00:00+00:00',
    })
    // Así devuelve el servidor la ficha tras sustituir: la cara anterior ya
    // es una foto de galería y conserva su fecha
    const anteriorEnGaleria = { ...CARA, tipo: 'galeria' }
    obtenerAnimal
      .mockResolvedValueOnce(animal({ fotos: [CARA] }))
      .mockResolvedValueOnce(animal({ fotos: [nuevaCara, anteriorEnGaleria] }))
    subirFoto.mockResolvedValue(nuevaCara)
    pintar()
    await titulo()
    expect(
      screen.getByRole('heading', { name: 'Galería (0)' }),
    ).toBeInTheDocument()

    await usuario.click(
      screen.getByRole('button', { name: 'Ver foto de cara del 10/05/2026' }),
    )
    expect(
      within(visor()).queryByRole('button', { name: 'Borrar' }),
    ).not.toBeInTheDocument()
    await usuario.click(
      within(visor()).getByRole('button', { name: 'Sustituir' }),
    )
    await usuario.upload(
      within(visor()).getByTestId('campo-camara'),
      archivo('nueva.jpg'),
    )

    expect(
      await screen.findByRole('heading', { name: 'Galería (1)' }),
    ).toBeInTheDocument()
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Ver foto de cara del 28/11/2026' }),
    ).toBeInTheDocument()
    expect(
      within(galeria()).getByRole('button', {
        name: 'Ver foto de galería del 10/05/2026',
      }),
    ).toBeInTheDocument()
  })

  it('se pueden añadir varias fotos a la galería a la vez', async () => {
    const usuario = userEvent.setup()
    const nuevas = [
      fotoDePrueba({ id: 'g-a' }),
      fotoDePrueba({ id: 'g-b' }),
      fotoDePrueba({ id: 'g-c' }),
    ]
    obtenerAnimal
      .mockResolvedValueOnce(animal())
      .mockResolvedValueOnce(animal({ fotos: nuevas.slice(0, 1) }))
      .mockResolvedValueOnce(animal({ fotos: nuevas.slice(0, 2) }))
      .mockResolvedValueOnce(animal({ fotos: nuevas }))
    subirFoto.mockResolvedValue({})
    pintar()
    await titulo()

    await usuario.click(
      within(galeria()).getByRole('button', { name: 'Añadir foto' }),
    )
    await usuario.upload(within(galeria()).getByTestId('campo-galeria'), [
      archivo('a.jpg'),
      archivo('b.jpg'),
      archivo('c.jpg'),
    ])

    expect(
      await screen.findByRole('heading', { name: 'Galería (3)' }),
    ).toBeInTheDocument()
    expect(subirFoto).toHaveBeenCalledTimes(3)
    expect(subirFoto.mock.calls.map(([, datos]) => datos.tipo)).toEqual([
      'galeria',
      'galeria',
      'galeria',
    ])
  })

  it('borrar una foto de la galería pide confirmación y la quita', async () => {
    const usuario = userEvent.setup()
    obtenerAnimal
      .mockResolvedValueOnce(
        animal({ fotos: [GALERIA_RECIENTE, GALERIA_ANTIGUA] }),
      )
      .mockResolvedValueOnce(animal({ fotos: [GALERIA_ANTIGUA] }))
    borrarFoto.mockResolvedValue()
    pintar()
    await titulo()

    await usuario.click(
      screen.getByRole('button', {
        name: 'Ver foto de galería del 15/11/2026',
      }),
    )
    await usuario.click(within(visor()).getByRole('button', { name: 'Borrar' }))
    expect(
      within(visor()).getByText('¿Borrar esta foto? No se puede deshacer.'),
    ).toBeInTheDocument()
    expect(borrarFoto).not.toHaveBeenCalled()

    await usuario.click(within(visor()).getByRole('button', { name: 'Borrar' }))

    expect(borrarFoto).toHaveBeenCalledWith('galeria-2')
    expect(
      await screen.findByRole('heading', { name: 'Galería (1)' }),
    ).toBeInTheDocument()
    // El visor pasa a la foto que queda
    await waitFor(() =>
      expect(within(visor()).getByRole('img')).toHaveAttribute(
        'src',
        '/api/fotos/galeria-1',
      ),
    )
  })

  it('si no se puede borrar, avisa y la foto sigue en la galería', async () => {
    const usuario = userEvent.setup()
    obtenerAnimal.mockResolvedValue(animal({ fotos: [GALERIA_RECIENTE] }))
    borrarFoto.mockRejectedValue(new ErrorApi({ tipo: 'red' }))
    pintar()
    await titulo()

    await usuario.click(
      screen.getByRole('button', {
        name: 'Ver foto de galería del 15/11/2026',
      }),
    )
    await usuario.click(within(visor()).getByRole('button', { name: 'Borrar' }))
    await usuario.click(within(visor()).getByRole('button', { name: 'Borrar' }))

    expect(await within(visor()).findByRole('alert')).toHaveTextContent(
      'No se ha podido borrar la foto',
    )
    expect(
      screen.getByRole('heading', { name: 'Galería (1)' }),
    ).toBeInTheDocument()
  })
})
