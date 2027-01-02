import { fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  actualizarAnimal,
  crearAnimal,
  obtenerAnimal,
} from '../api/animales.js'
import { ErrorApi } from '../api/cliente.js'
import { CensoContext } from '../censo/contexto.js'
import { LotesContext } from '../lotes/contexto.js'
import FormularioAnimal from './FormularioAnimal.jsx'

vi.mock('../api/animales.js', () => ({
  obtenerAnimal: vi.fn(),
  crearAnimal: vi.fn(),
  actualizarAnimal: vi.fn(),
}))

const UUID_V4 =
  /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

// Censo para el buscador de madre y padre
const CENSO = [
  {
    id: 'id-1',
    codigo_oficial: 'ES000000000001',
    nombre_o_numero: 'Carnero Prueba',
    sexo: 'macho',
    estado: 'activa',
  },
  {
    id: 'id-5',
    codigo_oficial: 'ES000000000005',
    nombre_o_numero: 'Prueba 5',
    sexo: 'hembra',
    estado: 'activa',
  },
]

// Respuesta de la API para un animal guardado
function animalGuardado(cambios = {}) {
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
    padre_id: null,
    madre: {
      id: 'id-5',
      codigo_oficial: 'ES000000000005',
      nombre_o_numero: 'Prueba 5',
    },
    padre: null,
    ...cambios,
  }
}

function Direccion() {
  const { pathname } = useLocation()
  return <p data-testid="direccion">{pathname}</p>
}

// Lotes de prueba, ya ordenados por nombre como los da LotesProvider
const LOTES = [
  { id: 'lote-a', nombre: 'Lote de prueba A', estado: 'activo' },
  { id: 'lote-z', nombre: 'Lote de prueba archivado', estado: 'archivado' },
  { id: 'lote-b', nombre: 'Lote de prueba B', estado: 'activo' },
]

function pintar(ruta = '/rebano/nuevo', { lotes = LOTES } = {}) {
  const censo = {
    animales: CENSO,
    estado: 'listo',
    recargar: vi.fn(),
    guardarEnCenso: vi.fn(),
  }
  const contextoLotes = {
    lotes,
    estado: 'listo',
    recargar: vi.fn(),
    guardarEnLotes: vi.fn(),
  }

  render(
    <CensoContext value={censo}>
      <LotesContext value={contextoLotes}>
        <MemoryRouter initialEntries={[ruta]}>
          <Routes>
            <Route path="/rebano" element={<h1>Lista</h1>} />
            <Route path="/rebano/nuevo" element={<FormularioAnimal />} />
            <Route path="/rebano/:id" element={<h1>Ficha</h1>} />
            <Route path="/rebano/:id/editar" element={<FormularioAnimal />} />
          </Routes>
          <Direccion />
        </MemoryRouter>
      </LotesContext>
    </CensoContext>,
  )

  censo.lotes = contextoLotes
  return censo
}

const direccion = () => screen.getByTestId('direccion').textContent
const campoCrotal = () => screen.getByLabelText('Código oficial (obligatorio)')
const guardar = () =>
  userEvent.click(screen.getByRole('button', { name: 'Guardar' }))

// Rellena los campos obligatorios (la fecha exacta incluida)
async function rellenarObligatorios() {
  await userEvent.type(campoCrotal(), '000000000001')
  await userEvent.click(screen.getByRole('radio', { name: 'Bolo ruminal' }))
  await userEvent.click(screen.getByRole('radio', { name: 'Hembra' }))
  fireEvent.change(screen.getByLabelText('Fecha'), {
    target: { value: '2021-03-14' },
  })
}

// Cuerpo enviado a crearAnimal en la última llamada
const enviado = () => crearAnimal.mock.lastCall[0]

// Grupo de opciones por su leyenda, y una opción dentro de él
const grupo = (nombre) => screen.getByRole('group', { name: nombre })
const enGrupo = (nombreGrupo, nombreOpcion) =>
  within(grupo(nombreGrupo)).getByRole('radio', { name: nombreOpcion })

describe('Formulario de alta', () => {
  beforeEach(() => {
    vi.resetAllMocks()
  })

  it('muestra los campos con sus valores iniciales', () => {
    pintar()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Alta de animal' }),
    ).toBeInTheDocument()
    expect(campoCrotal()).toHaveValue('')
    expect(campoCrotal()).toHaveAttribute('inputmode', 'numeric')
    const identificador = screen.getByRole('group', {
      name: 'Identificador electrónico (obligatorio)',
    })
    within(identificador)
      .getAllByRole('radio')
      .forEach((opcion) => expect(opcion).not.toBeChecked())
    expect(screen.getByRole('radio', { name: 'Fecha exacta' })).toBeChecked()
    expect(
      screen.getByRole('radio', { name: 'Nacida en la explotación' }),
    ).toBeChecked()
    expect(
      screen.getByRole('button', { name: 'Elegir madre' }),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Elegir padre' }),
    ).toBeInTheDocument()
    expect(screen.getByLabelText('Notas')).toBeInTheDocument()
  })

  it('sin rellenar, marca los errores, enfoca el primero y no llama a la API', async () => {
    pintar()

    await guardar()

    expect(campoCrotal()).toHaveAccessibleDescription(
      expect.stringContaining('Escribe el código oficial.'),
    )
    expect(
      screen.getByRole('group', {
        name: 'Identificador electrónico (obligatorio)',
      }),
    ).toHaveAccessibleDescription('Elige el identificador electrónico.')
    expect(
      screen.getByRole('group', { name: 'Sexo (obligatorio)' }),
    ).toHaveAccessibleDescription('Elige el sexo.')
    expect(screen.getByLabelText('Fecha')).toHaveAccessibleDescription(
      'Indica la fecha de nacimiento.',
    )
    expect(campoCrotal()).toHaveFocus()
    expect(crearAnimal).not.toHaveBeenCalled()
  })

  it('el foco va al primer campo con error aunque no sea el crotal', async () => {
    pintar()
    await userEvent.type(campoCrotal(), '000000000001')

    await guardar()

    expect(screen.getByRole('radio', { name: 'Bolo ruminal' })).toHaveFocus()
  })

  it('al corregir un campo, desaparece su error', async () => {
    pintar()
    await guardar()

    await userEvent.click(screen.getByRole('radio', { name: 'Hembra' }))

    expect(screen.queryByText('Elige el sexo.')).not.toBeInTheDocument()
  })

  it('el crotal se muestra agrupado y admite pegar el código completo', async () => {
    pintar()

    await userEvent.click(campoCrotal())
    await userEvent.paste('ES 0000 0000 0001')

    expect(campoCrotal()).toHaveValue('0000 0000 0001')
  })

  it('un crotal con menos de 12 dígitos da error sin llamar a la API', async () => {
    pintar()
    await rellenarObligatorios()
    await userEvent.clear(campoCrotal())
    await userEvent.type(campoCrotal(), '12345678')

    await guardar()

    expect(
      screen.getByText('El código oficial debe ser ES seguido de 12 dígitos.'),
    ).toBeInTheDocument()
    expect(crearAnimal).not.toHaveBeenCalled()
  })

  it('la casilla de reproductor solo aparece con Macho', async () => {
    pintar()

    expect(
      screen.queryByRole('checkbox', { name: 'Carnero reproductor' }),
    ).not.toBeInTheDocument()

    await userEvent.click(screen.getByRole('radio', { name: 'Macho' }))
    expect(
      screen.getByRole('checkbox', { name: 'Carnero reproductor' }),
    ).toBeInTheDocument()
  })

  it('marcar reproductor y volver a Hembra lo guarda como no reproductor', async () => {
    crearAnimal.mockResolvedValue(animalGuardado())
    pintar()
    await rellenarObligatorios()

    await userEvent.click(screen.getByRole('radio', { name: 'Macho' }))
    await userEvent.click(
      screen.getByRole('checkbox', { name: 'Carnero reproductor' }),
    )
    await userEvent.click(screen.getByRole('radio', { name: 'Hembra' }))
    await guardar()

    expect(
      screen.queryByRole('checkbox', { name: 'Carnero reproductor' }),
    ).not.toBeInTheDocument()
    expect(enviado()).toMatchObject({ sexo: 'hembra', reproductor: false })
  })

  it('alta correcta: UUID nuevo, crotal normalizado, censo actualizado y ficha', async () => {
    const guardado = animalGuardado({ id: 'id-nuevo' })
    crearAnimal.mockResolvedValue(guardado)
    const censo = pintar()
    await rellenarObligatorios()

    await guardar()

    expect(enviado()).toEqual({
      id: expect.stringMatching(UUID_V4),
      codigo_oficial: 'ES000000000001',
      tipo_electronico: 'bolo',
      nombre_o_numero: null,
      sexo: 'hembra',
      reproductor: false,
      raza: null,
      precision_nacimiento: 'exacta',
      fecha_nacimiento: '2021-03-14',
      origen: 'nacida',
      // Sin origen comprada, los datos de compra van vacíos
      fecha_compra: null,
      precision_compra: null,
      procedencia: null,
      madre_id: null,
      padre_id: null,
      lote_id: null,
      notas: null,
    })
    expect(censo.guardarEnCenso).toHaveBeenCalledWith(guardado)
    expect(direccion()).toBe('/rebano/id-nuevo')
  })

  it('envía los textos opcionales sin espacios sobrantes y la madre elegida', async () => {
    crearAnimal.mockResolvedValue(animalGuardado())
    pintar()
    await rellenarObligatorios()

    await userEvent.type(
      screen.getByLabelText('Nombre o número'),
      '  Prueba 9 ',
    )
    await userEvent.type(screen.getByLabelText('Notas'), 'Nota inventada.')
    await userEvent.click(screen.getByRole('button', { name: 'Elegir madre' }))
    await userEvent.click(screen.getByRole('button', { name: /Prueba 5/ }))
    await guardar()

    expect(enviado()).toMatchObject({
      nombre_o_numero: 'Prueba 9',
      notas: 'Nota inventada.',
      madre_id: 'id-5',
    })
  })

  it('mientras guarda, el botón se desactiva y dice "Guardando…"', async () => {
    crearAnimal.mockReturnValue(new Promise(() => {}))
    pintar()
    await rellenarObligatorios()

    await guardar()

    expect(screen.getByRole('button', { name: 'Guardando…' })).toBeDisabled()
  })

  describe('fecha de nacimiento', () => {
    beforeEach(() => {
      crearAnimal.mockResolvedValue(animalGuardado())
    })

    it('desconocida: sin campos de fecha y se envía sin fecha', async () => {
      pintar()
      await rellenarObligatorios()

      await userEvent.click(screen.getByRole('radio', { name: 'Desconocida' }))
      expect(screen.queryByLabelText('Fecha')).not.toBeInTheDocument()
      expect(screen.queryByLabelText('Año')).not.toBeInTheDocument()
      await guardar()

      expect(enviado()).toMatchObject({
        precision_nacimiento: 'desconocida',
        fecha_nacimiento: null,
      })
    })

    it('mes y año: se envía el día 1', async () => {
      pintar()
      await rellenarObligatorios()

      await userEvent.click(screen.getByRole('radio', { name: 'Mes y año' }))
      await userEvent.selectOptions(screen.getByLabelText('Mes'), 'mayo')
      await userEvent.clear(screen.getByLabelText('Año'))
      await userEvent.type(screen.getByLabelText('Año'), '2022')
      await guardar()

      expect(enviado()).toMatchObject({
        precision_nacimiento: 'mes',
        fecha_nacimiento: '2022-05-01',
      })
    })

    it('solo el año: se envía el 1 de enero', async () => {
      pintar()
      await rellenarObligatorios()

      await userEvent.click(screen.getByRole('radio', { name: 'Solo el año' }))
      expect(screen.queryByLabelText('Mes')).not.toBeInTheDocument()
      await userEvent.clear(screen.getByLabelText('Año'))
      await userEvent.type(screen.getByLabelText('Año'), '2020')
      await guardar()

      expect(enviado()).toMatchObject({
        precision_nacimiento: 'anio',
        fecha_nacimiento: '2020-01-01',
      })
    })

    it('al pasar de fecha exacta a mes y año, conserva el mes y el año', async () => {
      pintar()
      await rellenarObligatorios()

      await userEvent.click(screen.getByRole('radio', { name: 'Mes y año' }))

      expect(screen.getByLabelText('Mes')).toHaveDisplayValue('marzo')
      expect(screen.getByLabelText('Año')).toHaveValue('2021')
    })

    it('el año solo admite cifras', async () => {
      pintar()

      await userEvent.click(screen.getByRole('radio', { name: 'Solo el año' }))
      await userEvent.type(screen.getByLabelText('Año'), '20a2')

      expect(screen.getByLabelText('Año')).toHaveValue('202')
    })

    it('mes y año sin rellenar: un solo error, asociado a los dos campos', async () => {
      pintar()
      await rellenarObligatorios()

      await userEvent.click(screen.getByRole('radio', { name: 'Mes y año' }))
      await userEvent.selectOptions(screen.getByLabelText('Mes'), 'Elige…')
      await guardar()

      const mensaje = 'Indica el mes y el año de nacimiento.'
      expect(screen.getAllByText(mensaje)).toHaveLength(1)
      expect(screen.getByLabelText('Mes')).toHaveAccessibleDescription(mensaje)
      expect(screen.getByLabelText('Mes')).toBeInvalid()
      expect(screen.getByLabelText('Año')).toHaveAccessibleDescription(mensaje)
      expect(screen.getByLabelText('Año')).toBeInvalid()
      expect(screen.getByLabelText('Mes')).toHaveFocus()
      expect(crearAnimal).not.toHaveBeenCalled()
    })

    it('un año incompleto da error sin llamar a la API', async () => {
      pintar()
      await rellenarObligatorios()

      await userEvent.click(screen.getByRole('radio', { name: 'Solo el año' }))
      await userEvent.clear(screen.getByLabelText('Año'))
      await userEvent.type(screen.getByLabelText('Año'), '20')
      await guardar()

      expect(screen.getByLabelText('Año')).toHaveAccessibleDescription(
        'Indica el año de nacimiento (4 cifras).',
      )
      expect(screen.getByLabelText('Año')).toHaveFocus()
      expect(crearAnimal).not.toHaveBeenCalled()
    })
  })

  describe('errores al guardar', () => {
    it('un error 422 se muestra en su campo y se enfoca', async () => {
      crearAnimal.mockRejectedValue(
        new ErrorApi({
          tipo: 'http',
          estado: 422,
          datos: {
            message: 'Ya existe un animal con ese código oficial.',
            errors: {
              codigo_oficial: ['Ya existe un animal con ese código oficial.'],
            },
          },
        }),
      )
      pintar()
      await rellenarObligatorios()

      await guardar()

      expect(campoCrotal()).toHaveAccessibleDescription(
        expect.stringContaining('Ya existe un animal con ese código oficial.'),
      )
      expect(campoCrotal()).toHaveFocus()
      expect(direccion()).toBe('/rebano/nuevo')
    })

    it('un error 422 de un campo que no se ve sale en el aviso', async () => {
      crearAnimal.mockRejectedValue(
        new ErrorApi({
          tipo: 'http',
          estado: 422,
          datos: {
            errors: { id: ['Ya existe un animal con ese identificador.'] },
          },
        }),
      )
      pintar()
      await rellenarObligatorios()

      await guardar()

      expect(screen.getByRole('alert')).toHaveTextContent(
        'Ya existe un animal con ese identificador.',
      )
    })

    it('sin conexión: aviso, se conservan los datos y se reintenta con el mismo UUID', async () => {
      crearAnimal
        .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
        .mockResolvedValueOnce(animalGuardado({ id: 'id-nuevo' }))
      pintar()
      await rellenarObligatorios()

      await guardar()

      expect(screen.getByRole('alert')).toHaveTextContent(
        'No se puede conectar con el servidor',
      )
      expect(campoCrotal()).toHaveValue('0000 0000 0001')
      expect(screen.getByRole('button', { name: 'Guardar' })).toBeEnabled()

      await guardar()

      const [primero, segundo] = crearAnimal.mock.calls.map(([d]) => d.id)
      expect(segundo).toBe(primero)
      expect(direccion()).toBe('/rebano/id-nuevo')
    })
  })

  it('"Cancelar" vuelve a Rebaño sin guardar', async () => {
    pintar()

    await userEvent.click(screen.getByRole('link', { name: 'Cancelar' }))

    expect(direccion()).toBe('/rebano')
    expect(crearAnimal).not.toHaveBeenCalled()
  })
})

describe('Formulario de edición', () => {
  beforeEach(() => {
    vi.resetAllMocks()
  })

  it('carga los datos actuales del animal', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado())
    pintar('/rebano/id-15/editar')

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Editar animal' }),
    ).toBeInTheDocument()
    expect(obtenerAnimal).toHaveBeenCalledWith('id-15')
    expect(await screen.findByDisplayValue('0000 0000 0015')).toBe(
      campoCrotal(),
    )
    expect(screen.getByRole('radio', { name: 'Bolo ruminal' })).toBeChecked()
    expect(screen.getByLabelText('Nombre o número')).toHaveValue('Prueba 15')
    expect(screen.getByLabelText('Fecha')).toHaveValue('2021-03-14')
    expect(screen.getByRole('group', { name: 'Madre' })).toHaveTextContent(
      'Prueba 5',
    )
  })

  it('carga una fecha con precisión de mes en sus campos', async () => {
    obtenerAnimal.mockResolvedValue(
      animalGuardado({
        precision_nacimiento: 'mes',
        fecha_nacimiento: '2021-03-01',
      }),
    )
    pintar('/rebano/id-15/editar')

    expect(await screen.findByLabelText('Mes')).toHaveDisplayValue('marzo')
    expect(screen.getByLabelText('Año')).toHaveValue('2021')
  })

  it('guarda los cambios con actualizarAnimal y abre la ficha', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado())
    const editado = animalGuardado({ raza: 'Raza de prueba B' })
    actualizarAnimal.mockResolvedValue(editado)
    const censo = pintar('/rebano/id-15/editar')
    const raza = await screen.findByLabelText('Raza')

    await userEvent.clear(raza)
    await userEvent.type(raza, 'Raza de prueba B')
    await guardar()

    // Solo lo que ha cambiado, y sin id en el cuerpo
    expect(actualizarAnimal).toHaveBeenCalledWith('id-15', {
      raza: 'Raza de prueba B',
    })
    expect(crearAnimal).not.toHaveBeenCalled()
    expect(censo.guardarEnCenso).toHaveBeenCalledWith(editado)
    expect(direccion()).toBe('/rebano/id-15')
  })

  it('guarda en el censo lo que responde la API, con lo que haya cambiado otra persona', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado())
    const respuesta = animalGuardado({
      raza: 'Raza de otra persona',
      notas: 'Notas de prueba',
    })
    actualizarAnimal.mockResolvedValue(respuesta)
    const censo = pintar('/rebano/id-15/editar')

    await userEvent.type(
      await screen.findByLabelText('Notas'),
      'Notas de prueba',
    )
    await guardar()

    expect(actualizarAnimal).toHaveBeenCalledWith('id-15', {
      notas: 'Notas de prueba',
    })
    expect(censo.guardarEnCenso).toHaveBeenCalledWith(respuesta)
  })

  it('al cambiar la precisión del nacimiento, envía la fecha y la precisión', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado())
    actualizarAnimal.mockResolvedValue(animalGuardado())
    pintar('/rebano/id-15/editar')

    await userEvent.click(
      await screen.findByRole('radio', { name: 'Solo el año' }),
    )
    await guardar()

    expect(actualizarAnimal).toHaveBeenCalledWith('id-15', {
      fecha_nacimiento: '2021-01-01',
      precision_nacimiento: 'anio',
    })
  })

  it('sin cambios (un espacio de más no cuenta), vuelve a la ficha sin llamar a la API', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado())
    const censo = pintar('/rebano/id-15/editar')

    await userEvent.type(await screen.findByLabelText('Raza'), '  ')
    await guardar()

    expect(actualizarAnimal).not.toHaveBeenCalled()
    expect(censo.guardarEnCenso).not.toHaveBeenCalled()
    expect(direccion()).toBe('/rebano/id-15')
  })

  it('tras un guardado dudoso, vuelve a enviar sus campos aunque se deshagan', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado())
    actualizarAnimal
      .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
      .mockResolvedValueOnce(animalGuardado())
    pintar('/rebano/id-15/editar')
    const raza = await screen.findByLabelText('Raza')

    fireEvent.change(raza, { target: { value: 'Raza de prueba B' } })
    await guardar()
    await screen.findByRole('alert')
    fireEvent.change(raza, { target: { value: 'Raza de prueba A' } })
    await guardar()

    expect(actualizarAnimal).toHaveBeenLastCalledWith('id-15', {
      raza: 'Raza de prueba A',
    })
    expect(direccion()).toBe('/rebano/id-15')
  })

  it('un error 422 en un campo que no se ha enviado se muestra en ese campo', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado())
    actualizarAnimal.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: { errors: { madre_id: ['La madre tiene que ser una hembra.'] } },
      }),
    )
    pintar('/rebano/id-15/editar')

    await userEvent.type(
      await screen.findByLabelText('Notas'),
      'Notas de prueba',
    )
    await guardar()

    expect(actualizarAnimal.mock.lastCall[1]).not.toHaveProperty('madre_id')
    expect(
      await screen.findByText('La madre tiene que ser una hembra.'),
    ).toBeInTheDocument()
    expect(direccion()).toBe('/rebano/id-15/editar')
  })

  it('"Cancelar" vuelve a la ficha', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado())
    pintar('/rebano/id-15/editar')

    expect(
      await screen.findByRole('link', { name: 'Cancelar' }),
    ).toHaveAttribute('href', '/rebano/id-15')
  })

  it('si el animal no existe, lo dice', async () => {
    obtenerAnimal.mockRejectedValue(
      new ErrorApi({ tipo: 'http', estado: 404, datos: null }),
    )
    pintar('/rebano/id-15/editar')

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Este animal no existe',
    )
    expect(
      screen.queryByRole('button', { name: 'Guardar' }),
    ).not.toBeInTheDocument()
  })

  it('sin conexión al cargar, permite reintentar', async () => {
    obtenerAnimal
      .mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
      .mockResolvedValueOnce(animalGuardado())
    pintar('/rebano/id-15/editar')

    await userEvent.click(
      await screen.findByRole('button', { name: 'Reintentar' }),
    )

    expect(await screen.findByLabelText('Raza')).toHaveValue('Raza de prueba A')
  })
})

describe('Campo Lote', () => {
  beforeEach(() => {
    obtenerAnimal.mockReset()
    crearAnimal.mockReset()
    actualizarAnimal.mockReset()
  })

  const campoLote = () => screen.getByLabelText('Lote')
  const opciones = () =>
    within(campoLote())
      .getAllByRole('option')
      .map((opcion) => opcion.textContent)

  // Baja en un lote archivado, como la devuelve GET /api/animales/{id}
  const bajaEnArchivado = () =>
    animalGuardado({
      estado: 'baja',
      lote_id: 'lote-z',
      lote: {
        id: 'lote-z',
        nombre: 'Lote de prueba archivado',
        estado: 'archivado',
      },
    })

  it('al entrar pide la lista de lotes', () => {
    const censo = pintar()

    expect(censo.lotes.recargar).toHaveBeenCalledTimes(1)
  })

  it('en el alta: "Sin lote" por defecto y solo los lotes activos', () => {
    pintar()

    expect(campoLote().tagName).toBe('SELECT')
    expect(campoLote()).toHaveValue('')
    expect(opciones()).toEqual([
      'Sin lote',
      'Lote de prueba A',
      'Lote de prueba B',
    ])
    expect(campoLote()).toBeEnabled()
  })

  it('alta en un lote: envía su id', async () => {
    crearAnimal.mockResolvedValue(animalGuardado({ lote_id: 'lote-a' }))
    pintar()
    await rellenarObligatorios()

    await userEvent.selectOptions(campoLote(), 'Lote de prueba A')
    await guardar()

    expect(enviado().lote_id).toBe('lote-a')
  })

  it('en la edición muestra el lote actual y "Sin lote" lo saca del lote', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado({ lote_id: 'lote-a' }))
    actualizarAnimal.mockResolvedValue(animalGuardado({ lote_id: null }))
    pintar('/rebano/id-15/editar')

    expect(await screen.findByLabelText('Lote')).toHaveValue('lote-a')
    await userEvent.selectOptions(campoLote(), 'Sin lote')
    await guardar()

    expect(actualizarAnimal.mock.lastCall[1].lote_id).toBeNull()
  })

  it('una baja en un lote archivado: lo muestra marcado, sin ofrecer los demás archivados', async () => {
    obtenerAnimal.mockResolvedValue(bajaEnArchivado())
    pintar('/rebano/id-15/editar', {
      lotes: [
        ...LOTES,
        {
          id: 'lote-y',
          nombre: 'Otro archivado de prueba',
          estado: 'archivado',
        },
      ],
    })

    expect(await screen.findByLabelText('Lote')).toHaveValue('lote-z')
    expect(opciones()).toEqual([
      'Sin lote',
      'Lote de prueba A',
      'Lote de prueba B',
      'Lote de prueba archivado (archivado)',
    ])
  })

  it('en una baja el campo no se puede cambiar y explica por qué', async () => {
    obtenerAnimal.mockResolvedValue(bajaEnArchivado())
    pintar('/rebano/id-15/editar')

    expect(await screen.findByLabelText('Lote')).toBeDisabled()
    expect(campoLote()).toHaveAccessibleDescription(
      'Un animal de baja no se puede cambiar de lote.',
    )
  })

  it('una baja se puede editar sin tocar su lote archivado', async () => {
    obtenerAnimal.mockResolvedValue(bajaEnArchivado())
    actualizarAnimal.mockResolvedValue(bajaEnArchivado())
    pintar('/rebano/id-15/editar')
    const raza = await screen.findByLabelText('Raza')

    await userEvent.clear(raza)
    await userEvent.type(raza, 'Raza de prueba B')
    await guardar()

    // El lote no se envía: la API lo deja como está
    expect(actualizarAnimal.mock.lastCall[1]).toEqual({
      raza: 'Raza de prueba B',
    })
  })

  it('si la lista de lotes aún no ha llegado, el lote del animal se ve igual', async () => {
    obtenerAnimal.mockResolvedValue(bajaEnArchivado())
    pintar('/rebano/id-15/editar', { lotes: [] })

    expect(await screen.findByLabelText('Lote')).toHaveValue('lote-z')
    expect(
      within(campoLote()).getByRole('option', {
        name: 'Lote de prueba archivado (archivado)',
      }),
    ).toBeInTheDocument()
  })

  it('si otra persona ha archivado el lote elegido, el mensaje va al campo Lote con el foco', async () => {
    crearAnimal.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: {
          message: 'No se puede asignar un animal a un lote archivado.',
          errors: {
            lote_id: ['No se puede asignar un animal a un lote archivado.'],
          },
        },
      }),
    )
    pintar()
    await rellenarObligatorios()

    await userEvent.selectOptions(campoLote(), 'Lote de prueba B')
    await guardar()

    expect(campoLote()).toHaveAccessibleDescription(
      'No se puede asignar un animal a un lote archivado.',
    )
    expect(campoLote()).toHaveAttribute('aria-invalid', 'true')
    expect(campoLote()).toHaveFocus()
  })
})

describe('Datos de compra', () => {
  beforeEach(() => {
    vi.resetAllMocks()
  })

  const COMPRA = 'Fecha de compra (obligatorio)'
  const elegirComprada = () =>
    userEvent.click(screen.getByRole('radio', { name: 'Comprada' }))
  const fechaCompra = () => screen.getByLabelText('Fecha de compra')
  const precisionCompra = (opcion) => userEvent.click(enGrupo(COMPRA, opcion))

  it('los campos de compra solo aparecen con origen Comprada, con la fecha exacta elegida', async () => {
    pintar()
    expect(screen.queryByText(/Fecha de compra/)).not.toBeInTheDocument()

    await elegirComprada()

    expect(enGrupo(COMPRA, 'Fecha exacta')).toBeChecked()
    expect(fechaCompra()).toHaveAttribute('type', 'date')
    expect(screen.getByLabelText('Procedencia (opcional)')).toBeInTheDocument()
  })

  it('en un alta normal no se ofrece "Desconocida"', async () => {
    pintar()
    await elegirComprada()

    expect(
      within(grupo(COMPRA))
        .getAllByRole('radio')
        .map((r) => r.labels[0].textContent),
    ).toEqual(['Fecha exacta', 'Mes y año', 'Solo el año'])
  })

  it('comprada sin fecha de compra: error con el foco y sin llamar a la API', async () => {
    pintar()
    await rellenarObligatorios()
    await elegirComprada()

    await guardar()

    expect(fechaCompra()).toHaveAccessibleDescription(
      'Indica la fecha de compra.',
    )
    expect(fechaCompra()).toHaveFocus()
    expect(crearAnimal).not.toHaveBeenCalled()
  })

  it('envía la fecha exacta con su precisión y la procedencia sin espacios sobrantes', async () => {
    crearAnimal.mockResolvedValue(animalGuardado())
    pintar()
    await rellenarObligatorios()
    await elegirComprada()

    fireEvent.change(fechaCompra(), { target: { value: '2022-05-10' } })
    await userEvent.type(
      screen.getByLabelText('Procedencia (opcional)'),
      ' Procedencia de prueba ',
    )
    await guardar()

    expect(enviado()).toMatchObject({
      origen: 'comprada',
      fecha_compra: '2022-05-10',
      precision_compra: 'exacta',
      procedencia: 'Procedencia de prueba',
    })
  })

  it('compra con mes y año: se envía el día 1', async () => {
    crearAnimal.mockResolvedValue(animalGuardado())
    pintar()
    await rellenarObligatorios()
    await elegirComprada()

    await precisionCompra('Mes y año')
    await userEvent.selectOptions(screen.getByLabelText('Mes de compra'), '03')
    await userEvent.type(screen.getByLabelText('Año de compra'), '2021')
    await guardar()

    expect(enviado()).toMatchObject({
      fecha_compra: '2021-03-01',
      precision_compra: 'mes',
    })
  })

  it('compra solo con el año: se envía el 1 de enero', async () => {
    crearAnimal.mockResolvedValue(animalGuardado())
    pintar()
    await rellenarObligatorios()
    await elegirComprada()

    await precisionCompra('Solo el año')
    await userEvent.type(screen.getByLabelText('Año de compra'), '2021')
    await guardar()

    expect(enviado()).toMatchObject({
      fecha_compra: '2021-01-01',
      precision_compra: 'anio',
    })
  })

  it('compra con el año incompleto: error en el año y sin llamar a la API', async () => {
    pintar()
    await rellenarObligatorios()
    await elegirComprada()

    await precisionCompra('Solo el año')
    await userEvent.type(screen.getByLabelText('Año de compra'), '21')
    await guardar()

    expect(screen.getByLabelText('Año de compra')).toHaveAccessibleDescription(
      'Indica el año de compra (4 cifras).',
    )
    expect(screen.getByLabelText('Año de compra')).toHaveFocus()
    expect(crearAnimal).not.toHaveBeenCalled()
  })

  it('al volver a nacida, los campos desaparecen y se envían vacíos', async () => {
    crearAnimal.mockResolvedValue(animalGuardado())
    pintar()
    await rellenarObligatorios()
    await elegirComprada()
    await precisionCompra('Solo el año')
    await userEvent.type(screen.getByLabelText('Año de compra'), '2021')
    await userEvent.type(
      screen.getByLabelText('Procedencia (opcional)'),
      'Procedencia de prueba',
    )

    await userEvent.click(
      screen.getByRole('radio', { name: 'Nacida en la explotación' }),
    )
    expect(screen.queryByText(/Fecha de compra/)).not.toBeInTheDocument()
    await guardar()

    expect(enviado()).toMatchObject({
      origen: 'nacida',
      fecha_compra: null,
      precision_compra: null,
      procedencia: null,
    })
  })

  it('al volver a elegir Comprada, la precisión empieza otra vez en "Fecha exacta"', async () => {
    pintar()
    await elegirComprada()
    await precisionCompra('Solo el año')

    await userEvent.click(
      screen.getByRole('radio', { name: 'Nacida en la explotación' }),
    )
    await elegirComprada()

    expect(enGrupo(COMPRA, 'Fecha exacta')).toBeChecked()
    expect(fechaCompra()).toHaveValue('')
  })

  it('la edición de una compra exacta muestra su fecha y su procedencia', async () => {
    obtenerAnimal.mockResolvedValue(
      animalGuardado({
        origen: 'comprada',
        fecha_compra: '2022-05-10',
        precision_compra: 'exacta',
        procedencia: 'Procedencia de prueba',
      }),
    )
    pintar('/rebano/id-15/editar')

    expect(await screen.findByLabelText('Fecha de compra')).toHaveValue(
      '2022-05-10',
    )
    expect(enGrupo(COMPRA, 'Fecha exacta')).toBeChecked()
    expect(screen.getByLabelText('Procedencia (opcional)')).toHaveValue(
      'Procedencia de prueba',
    )
  })

  it('la edición de una compra aproximada muestra su precisión y se puede cambiar', async () => {
    const comprada = animalGuardado({
      origen: 'comprada',
      fecha_compra: '2021-01-01',
      precision_compra: 'anio',
    })
    obtenerAnimal.mockResolvedValue(comprada)
    actualizarAnimal.mockResolvedValue(comprada)
    pintar('/rebano/id-15/editar')

    expect(await screen.findByLabelText('Año de compra')).toHaveValue('2021')
    expect(enGrupo(COMPRA, 'Solo el año')).toBeChecked()

    fireEvent.change(screen.getByLabelText('Año de compra'), {
      target: { value: '2022' },
    })
    await guardar()

    expect(actualizarAnimal.mock.lastCall[1]).toEqual({
      fecha_compra: '2022-01-01',
      precision_compra: 'anio',
    })
  })

  it('un error de la API en la precisión se muestra en su grupo', async () => {
    crearAnimal.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: {
          errors: {
            precision_compra: ['Elige la precisión de la fecha de compra.'],
          },
        },
      }),
    )
    pintar()
    await rellenarObligatorios()
    await elegirComprada()
    fireEvent.change(fechaCompra(), { target: { value: '2022-05-10' } })

    await guardar()

    expect(grupo(COMPRA)).toHaveAccessibleDescription(
      'Elige la precisión de la fecha de compra.',
    )
  })
})

describe('Alta histórica', () => {
  beforeEach(() => {
    vi.resetAllMocks()
  })

  const elegirHistorica = () =>
    userEvent.click(
      screen.getByRole('radio', { name: 'No, ya no está (alta histórica)' }),
    )

  // Lo mínimo del animal: código, sexo y nacimiento desconocido
  async function rellenarAnimalMinimo() {
    await userEvent.type(campoCrotal(), '000000000001')
    await userEvent.click(screen.getByRole('radio', { name: 'Hembra' }))
    await userEvent.click(enGrupo('Fecha de nacimiento', 'Desconocida'))
  }

  // Baja por muerte de causa desconocida, con la fecha "Solo el año" 2019
  async function rellenarBaja() {
    await userEvent.click(enGrupo('Motivo (obligatorio)', 'Muerte'))
    await userEvent.click(enGrupo('Causa (obligatorio)', 'Desconocida'))
    await userEvent.click(enGrupo('Fecha de baja (obligatorio)', 'Solo el año'))
    await userEvent.type(screen.getByLabelText('Año de la baja'), '2019')
  }

  it('el alta empieza con "¿Sigue en el rebaño?" en "Sí", sin sección Baja', () => {
    pintar()

    expect(enGrupo('¿Sigue en el rebaño?', 'Sí')).toBeChecked()
    expect(
      screen.queryByRole('heading', { name: 'Baja' }),
    ).not.toBeInTheDocument()
    expect(screen.queryByRole('radio', { name: 'No se sabe' })).toBeNull()
  })

  it('al elegirla cambia el título, aparece la Baja, se oculta el Lote y se ofrece "No se sabe"', async () => {
    pintar()

    await elegirHistorica()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Alta histórica' }),
    ).toBeInTheDocument()
    expect(screen.getByRole('heading', { name: 'Baja' })).toBeInTheDocument()
    expect(screen.queryByLabelText('Lote')).not.toBeInTheDocument()
    // Ya no son obligatorios: sin "(obligatorio)" y con "No se sabe"
    expect(
      enGrupo('Identificador electrónico', 'No se sabe'),
    ).toBeInTheDocument()
    expect(enGrupo('Origen', 'No se sabe')).toBeInTheDocument()
    // La fecha de baja admite mes o año
    expect(
      enGrupo('Fecha de baja (obligatorio)', 'Mes y año'),
    ).toBeInTheDocument()
  })

  it('alta histórica correcta: un POST con los dos UUID y sin lote', async () => {
    const guardado = animalGuardado({ id: 'id-nuevo', estado: 'baja' })
    crearAnimal.mockResolvedValue(guardado)
    const censo = pintar()
    await elegirHistorica()
    await rellenarAnimalMinimo()
    await rellenarBaja()

    await guardar()

    expect(crearAnimal).toHaveBeenCalledTimes(1)
    const cuerpo = enviado()
    expect(cuerpo).toMatchObject({
      id: expect.stringMatching(UUID_V4),
      codigo_oficial: 'ES000000000001',
      tipo_electronico: null,
      sexo: 'hembra',
      precision_nacimiento: 'desconocida',
      fecha_nacimiento: null,
      origen: 'nacida',
      baja: {
        id: expect.stringMatching(UUID_V4),
        motivo: 'muerte',
        fecha: '2019-01-01',
        precision_fecha: 'anio',
        causa: 'desconocida',
        detalle: null,
      },
    })
    expect(cuerpo.baja.id).not.toBe(cuerpo.id)
    expect(cuerpo).not.toHaveProperty('lote_id')
    expect(censo.guardarEnCenso).toHaveBeenCalledWith(guardado)
    expect(direccion()).toBe('/rebano/id-nuevo')
  })

  it('"No se sabe" en identificador y origen se envía vacío', async () => {
    crearAnimal.mockResolvedValue(animalGuardado())
    pintar()
    await elegirHistorica()
    await rellenarAnimalMinimo()
    await userEvent.click(enGrupo('Identificador electrónico', 'No se sabe'))
    await userEvent.click(enGrupo('Origen', 'No se sabe'))
    await rellenarBaja()

    await guardar()

    expect(enviado()).toMatchObject({ tipo_electronico: null, origen: null })
  })

  it('sin motivo: error en el Motivo con el foco y sin llamar a la API', async () => {
    pintar()
    await elegirHistorica()
    await rellenarAnimalMinimo()

    await guardar()

    expect(grupo('Motivo (obligatorio)')).toHaveAccessibleDescription(
      'Elige el motivo de la baja.',
    )
    expect(enGrupo('Motivo (obligatorio)', 'Venta')).toHaveFocus()
    expect(crearAnimal).not.toHaveBeenCalled()
  })

  it('comprada sin fecha de compra no da error: no es obligatoria', async () => {
    crearAnimal.mockResolvedValue(animalGuardado())
    pintar()
    await elegirHistorica()
    await rellenarAnimalMinimo()
    await userEvent.click(screen.getByRole('radio', { name: 'Comprada' }))
    await rellenarBaja()

    expect(grupo('Fecha de compra (opcional)')).toBeInTheDocument()
    expect(screen.getByLabelText('Fecha de compra')).toHaveValue('')
    await guardar()

    expect(enviado()).toMatchObject({
      origen: 'comprada',
      fecha_compra: null,
      precision_compra: null,
    })
  })

  it('compra "Desconocida": sin campos de fecha y sin fecha de compra', async () => {
    crearAnimal.mockResolvedValue(animalGuardado())
    pintar()
    await elegirHistorica()
    await rellenarAnimalMinimo()
    await userEvent.click(screen.getByRole('radio', { name: 'Comprada' }))
    await rellenarBaja()

    await userEvent.click(enGrupo('Fecha de compra (opcional)', 'Desconocida'))
    expect(screen.queryByLabelText('Fecha de compra')).not.toBeInTheDocument()
    expect(screen.queryByLabelText('Año de compra')).not.toBeInTheDocument()
    await guardar()

    expect(enviado()).toMatchObject({
      origen: 'comprada',
      fecha_compra: null,
      precision_compra: null,
    })
  })

  it('compra a medio escribir: aunque no sea obligatoria, da error', async () => {
    pintar()
    await elegirHistorica()
    await rellenarAnimalMinimo()
    await userEvent.click(screen.getByRole('radio', { name: 'Comprada' }))
    await rellenarBaja()

    await userEvent.click(enGrupo('Fecha de compra (opcional)', 'Mes y año'))
    await userEvent.type(screen.getByLabelText('Año de compra'), '2018')
    await guardar()

    expect(screen.getByLabelText('Mes de compra')).toHaveAccessibleDescription(
      'Indica el mes y el año de compra.',
    )
    expect(crearAnimal).not.toHaveBeenCalled()
  })

  it('compra "Desconocida" y vuelta a "Sí": hay que elegir otra precisión', async () => {
    pintar()
    await elegirHistorica()
    await rellenarAnimalMinimo()
    await userEvent.click(screen.getByRole('radio', { name: 'Comprada' }))
    await userEvent.click(enGrupo('Fecha de compra (opcional)', 'Desconocida'))

    await userEvent.click(screen.getByRole('radio', { name: 'Sí' }))
    // Ya no se ofrece, así que ninguna opción sale marcada
    expect(
      within(grupo('Fecha de compra (obligatorio)')).queryByRole('radio', {
        checked: true,
      }),
    ).not.toBeInTheDocument()
    await userEvent.click(
      enGrupo('Identificador electrónico (obligatorio)', 'Bolo ruminal'),
    )
    await userEvent.click(enGrupo('Fecha de nacimiento', 'Solo el año'))
    await userEvent.type(screen.getByLabelText('Año'), '2020')
    await guardar()

    expect(grupo('Fecha de compra (obligatorio)')).toHaveAccessibleDescription(
      'Elige la precisión de la fecha de compra.',
    )
    expect(crearAnimal).not.toHaveBeenCalled()
  })

  it('al volver a "Sí", desaparece la Baja, vuelve el Lote y se crea activo', async () => {
    crearAnimal.mockResolvedValue(animalGuardado())
    pintar()
    await elegirHistorica()
    await userEvent.click(enGrupo('Identificador electrónico', 'No se sabe'))
    await rellenarBaja()

    await userEvent.click(enGrupo('¿Sigue en el rebaño?', 'Sí'))

    expect(
      screen.getByRole('heading', { level: 1, name: 'Alta de animal' }),
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('heading', { name: 'Baja' }),
    ).not.toBeInTheDocument()
    expect(screen.getByLabelText('Lote')).toBeInTheDocument()
    // "No se sabe" ya no se ofrece: el identificador queda sin elegir
    expect(screen.queryByRole('radio', { name: 'No se sabe' })).toBeNull()
    within(grupo('Identificador electrónico (obligatorio)'))
      .getAllByRole('radio')
      .forEach((opcion) => expect(opcion).not.toBeChecked())
    // …y cuenta como sin elegir: hay que elegirlo antes de guardar
    await guardar()
    expect(
      grupo('Identificador electrónico (obligatorio)'),
    ).toHaveAccessibleDescription('Elige el identificador electrónico.')
    expect(crearAnimal).not.toHaveBeenCalled()

    await rellenarObligatorios()
    await guardar()

    expect(enviado()).not.toHaveProperty('baja')
    expect(enviado()).toMatchObject({ tipo_electronico: 'bolo', lote_id: null })
  })

  it('un error de la API en la fecha de baja va a su campo con el foco', async () => {
    crearAnimal.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: {
          message: 'La fecha de baja no puede ser anterior al nacimiento.',
          errors: {
            'baja.fecha': [
              'La fecha de baja no puede ser anterior al nacimiento.',
            ],
          },
        },
      }),
    )
    pintar()
    await elegirHistorica()
    await rellenarAnimalMinimo()
    await rellenarBaja()

    await guardar()

    const anio = screen.getByLabelText('Año de la baja')
    expect(anio).toHaveAccessibleDescription(
      expect.stringContaining(
        'La fecha de baja no puede ser anterior al nacimiento.',
      ),
    )
    expect(anio).toHaveFocus()
    expect(
      screen.queryByRole('heading', { name: 'No se ha guardado' }),
    ).toBeNull()
  })
})

describe('Edición de un animal de baja', () => {
  beforeEach(() => {
    vi.resetAllMocks()
  })

  it('muestra "No se sabe" en los datos que no se saben y no los toca al guardar', async () => {
    obtenerAnimal.mockResolvedValue(
      animalGuardado({ estado: 'baja', tipo_electronico: null, origen: null }),
    )
    actualizarAnimal.mockResolvedValue(animalGuardado({ estado: 'baja' }))
    pintar('/rebano/id-15/editar')

    const identificador = await screen.findByRole('group', {
      name: 'Identificador electrónico',
    })
    expect(
      within(identificador).getByRole('radio', { name: 'No se sabe' }),
    ).toBeChecked()
    expect(
      within(screen.getByRole('group', { name: 'Origen' })).getByRole('radio', {
        name: 'No se sabe',
      }),
    ).toBeChecked()
    // La edición no pregunta si sigue en el rebaño
    expect(
      screen.queryByRole('group', { name: '¿Sigue en el rebaño?' }),
    ).not.toBeInTheDocument()

    await userEvent.type(screen.getByLabelText('Notas'), 'Notas de prueba')
    await guardar()

    expect(actualizarAnimal.mock.lastCall[1]).toEqual({
      notas: 'Notas de prueba',
    })
  })

  it('elegir "No se sabe" en un dato que se sabía lo envía vacío', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado({ estado: 'baja' }))
    actualizarAnimal.mockResolvedValue(animalGuardado({ estado: 'baja' }))
    pintar('/rebano/id-15/editar')

    await screen.findByRole('group', { name: 'Identificador electrónico' })
    await userEvent.click(enGrupo('Identificador electrónico', 'No se sabe'))
    await guardar()

    expect(actualizarAnimal.mock.lastCall[1]).toEqual({
      tipo_electronico: null,
    })
  })

  it('una compra sin fecha muestra "Desconocida" y no se toca al guardar', async () => {
    const deBaja = animalGuardado({
      estado: 'baja',
      origen: 'comprada',
      fecha_compra: null,
      precision_compra: null,
    })
    obtenerAnimal.mockResolvedValue(deBaja)
    actualizarAnimal.mockResolvedValue(deBaja)
    pintar('/rebano/id-15/editar')

    expect(
      await screen.findByRole('radio', { name: 'Desconocida', checked: true }),
    ).toBeInTheDocument()
    expect(enGrupo('Fecha de compra (opcional)', 'Desconocida')).toBeChecked()
    await userEvent.type(screen.getByLabelText('Notas'), 'Notas de prueba')
    await guardar()

    expect(actualizarAnimal.mock.lastCall[1]).toEqual({
      notas: 'Notas de prueba',
    })
  })

  it('un animal activo no ofrece "No se sabe"', async () => {
    obtenerAnimal.mockResolvedValue(animalGuardado())
    pintar('/rebano/id-15/editar')

    await screen.findByRole('group', {
      name: 'Identificador electrónico (obligatorio)',
    })
    expect(screen.queryByRole('radio', { name: 'No se sabe' })).toBeNull()
  })
})
