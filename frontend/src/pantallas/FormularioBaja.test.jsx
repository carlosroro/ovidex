import { fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import {
  MemoryRouter,
  Route,
  Routes,
  useLocation,
  useNavigate,
} from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { obtenerAnimal } from '../api/animales.js'
import { corregirBaja, darDeBaja } from '../api/bajas.js'
import { ErrorApi } from '../api/cliente.js'
import { CensoContext } from '../censo/contexto.js'
import { fechaDeHoy } from '../utilidades/fechas.js'
import FormularioBaja from './FormularioBaja.jsx'

vi.mock('../api/animales.js', () => ({ obtenerAnimal: vi.fn() }))
vi.mock('../api/bajas.js', () => ({
  darDeBaja: vi.fn(),
  corregirBaja: vi.fn(),
}))

const UUID_V4 =
  /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

// Animal tal como lo devuelve la API
function animal(cambios = {}) {
  return {
    id: 'id-15',
    codigo_oficial: 'ES000000000015',
    nombre_o_numero: 'Prueba 15',
    sexo: 'hembra',
    estado: 'activa',
    baja: null,
    ...cambios,
  }
}

const BAJA_APROXIMADA = {
  id: 'baja-1',
  motivo: 'muerte',
  fecha: '2019-01-01',
  precision_fecha: 'anio',
  causa: 'desconocida',
  detalle: null,
}

// Censo para el buscador: dos activos (hembra y macho) y uno de baja
const CENSO = [
  animal({
    id: 'id-1',
    codigo_oficial: 'ES000000000001',
    nombre_o_numero: 'Carnero Prueba',
    sexo: 'macho',
  }),
  animal(),
  animal({
    id: 'id-9',
    codigo_oficial: 'ES000000000009',
    nombre_o_numero: 'Prueba 9',
    estado: 'baja',
  }),
]

function Direccion() {
  const { pathname } = useLocation()
  return <p data-testid="direccion">{pathname}</p>
}

// Botón "atrás" del navegador, para comprobar qué queda en el historial
function Atras() {
  const navigate = useNavigate()
  return (
    <button type="button" onClick={() => navigate(-1)}>
      Atrás del navegador
    </button>
  )
}

/*
 * entradas: historial inicial; se abre la última. La primera hace de
 * pantalla anterior.
 */
function pintar(entradas = ['/rebano/id-15', '/rebano/id-15/baja']) {
  const censo = {
    animales: CENSO,
    estado: 'listo',
    recargar: vi.fn(),
    guardarEnCenso: vi.fn(),
  }

  render(
    <CensoContext value={censo}>
      <MemoryRouter
        initialEntries={entradas}
        initialIndex={entradas.length - 1}
      >
        <Routes>
          <Route path="/" element={<h1>Inicio</h1>} />
          <Route path="/rebano" element={<h1>Lista</h1>} />
          <Route path="/rebano/baja" element={<FormularioBaja />} />
          <Route path="/rebano/:id" element={<h1>Ficha</h1>} />
          <Route path="/rebano/:id/baja" element={<FormularioBaja />} />
          <Route
            path="/rebano/:id/baja/editar"
            element={<FormularioBaja correccion />}
          />
        </Routes>
        <Direccion />
        <Atras />
      </MemoryRouter>
    </CensoContext>,
  )

  return censo
}

const direccion = () => screen.getByTestId('direccion').textContent
const botonDarDeBaja = () => screen.getByRole('button', { name: 'Dar de baja' })
const grupo = (nombre) => screen.getByRole('group', { name: nombre })
const enviado = () => darDeBaja.mock.lastCall[0]

// Espera a que el formulario esté pintado (tras cargar el animal)
const formularioListo = () =>
  screen.findByRole('group', { name: 'Motivo (obligatorio)' })

describe('Dar de baja con el animal fijado (desde la ficha)', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    obtenerAnimal.mockResolvedValue(animal())
    darDeBaja.mockImplementation(async (datos) =>
      animal({ estado: 'baja', baja: { id: datos.id, motivo: datos.motivo } }),
    )
  })

  it('muestra el animal fijado, ningún motivo y la fecha de hoy', async () => {
    pintar()
    await formularioListo()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Dar de baja' }),
    ).toBeInTheDocument()
    expect(obtenerAnimal).toHaveBeenCalledWith('id-15')

    const fijado = screen.getByRole('region', { name: 'Animal' })
    expect(fijado).toHaveTextContent('Prueba 15')
    expect(fijado).toHaveTextContent('ES 0000 0000 0015')
    // No se puede cambiar
    expect(
      screen.queryByRole('button', { name: /Elegir animal|Cambiar/ }),
    ).not.toBeInTheDocument()

    within(grupo('Motivo (obligatorio)'))
      .getAllByRole('radio')
      .forEach((opcion) => expect(opcion).not.toBeChecked())
    expect(screen.getByLabelText('Fecha de baja (obligatorio)')).toHaveValue(
      fechaDeHoy(),
    )

    // Botón rojo, de acción peligrosa
    expect(botonDarDeBaja()).toHaveClass('boton--peligro')
  })

  it('sin motivo: error en su campo, foco y sin llamar a la API', async () => {
    pintar()
    await formularioListo()

    await userEvent.click(botonDarDeBaja())

    expect(grupo('Motivo (obligatorio)')).toHaveAccessibleDescription(
      'Elige el motivo de la baja.',
    )
    expect(screen.getByRole('radio', { name: 'Venta' })).toHaveFocus()
    expect(darDeBaja).not.toHaveBeenCalled()
  })

  it('muerte sin causa: error en la causa', async () => {
    pintar()
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Muerte' }))
    await userEvent.click(botonDarDeBaja())

    expect(grupo('Causa (obligatorio)')).toHaveAccessibleDescription(
      'Elige la causa de la muerte.',
    )
    expect(screen.getByRole('radio', { name: 'Enfermedad' })).toHaveFocus()
    expect(darDeBaja).not.toHaveBeenCalled()
  })

  it('baja correcta: UUID nuevo, censo actualizado y ficha sin volver al formulario', async () => {
    const censo = pintar()
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Muerte' }))
    await userEvent.click(screen.getByRole('radio', { name: 'Enfermedad' }))
    await userEvent.click(botonDarDeBaja())

    expect(darDeBaja).toHaveBeenCalledTimes(1)
    expect(enviado()).toEqual({
      id: expect.stringMatching(UUID_V4),
      animal_id: 'id-15',
      motivo: 'muerte',
      fecha: fechaDeHoy(),
      precision_fecha: 'exacta',
      causa: 'enfermedad',
      detalle: null,
    })
    expect(censo.guardarEnCenso).toHaveBeenCalledWith(
      expect.objectContaining({ id: 'id-15', estado: 'baja' }),
    )
    expect(
      await screen.findByRole('heading', { name: 'Ficha' }),
    ).toBeInTheDocument()
    expect(direccion()).toBe('/rebano/id-15')

    // El formulario se ha sustituido en el historial: atrás no vuelve a él
    await userEvent.click(
      screen.getByRole('button', { name: 'Atrás del navegador' }),
    )
    expect(direccion()).not.toBe('/rebano/id-15/baja')
  })

  it('de Muerte a Venta: la causa desaparece y no se envía', async () => {
    pintar()
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Muerte' }))
    await userEvent.click(screen.getByRole('radio', { name: 'Vejez' }))
    await userEvent.click(screen.getByRole('radio', { name: 'Venta' }))

    expect(
      screen.queryByRole('group', { name: 'Causa (obligatorio)' }),
    ).not.toBeInTheDocument()

    await userEvent.click(botonDarDeBaja())

    expect(enviado()).toMatchObject({ motivo: 'venta', causa: null })
  })

  it('mientras guarda, el botón dice "Guardando…" y no se puede pulsar', async () => {
    darDeBaja.mockReturnValue(new Promise(() => {}))
    pintar()
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Venta' }))
    await userEvent.click(botonDarDeBaja())

    expect(screen.getByRole('button', { name: 'Guardando…' })).toBeDisabled()
  })

  it('error de la fecha de la API: en su campo y con el foco', async () => {
    darDeBaja.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: {
          message: 'La fecha de baja no puede ser anterior al nacimiento.',
          errors: {
            fecha: ['La fecha de baja no puede ser anterior al nacimiento.'],
          },
        },
      }),
    )
    pintar()
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Venta' }))
    await userEvent.click(botonDarDeBaja())

    const fecha = await screen.findByLabelText('Fecha de baja (obligatorio)')
    expect(fecha).toHaveAccessibleDescription(
      'La fecha de baja no puede ser anterior al nacimiento.',
    )
    expect(fecha).toHaveFocus()
    expect(
      screen.queryByRole('alert', { name: /No se ha guardado/ }),
    ).not.toBeInTheDocument()
  })

  it('animal dado de baja por otra persona: aviso y lo escrito se conserva', async () => {
    darDeBaja.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: {
          message: 'Este animal ya está de baja.',
          errors: { animal_id: ['Este animal ya está de baja.'] },
        },
      }),
    )
    pintar()
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Sacrificio' }))
    await userEvent.click(botonDarDeBaja())

    expect(
      await screen.findByText('Este animal ya está de baja.'),
    ).toBeInTheDocument()
    expect(screen.getByRole('radio', { name: 'Sacrificio' })).toBeChecked()
    expect(botonDarDeBaja()).toBeEnabled()
  })

  it('sin conexión: aviso, lo escrito sigue y se puede reintentar con el mismo UUID', async () => {
    darDeBaja.mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
    pintar()
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Venta' }))
    await userEvent.click(botonDarDeBaja())

    expect(
      await screen.findByText(/No se puede conectar con el servidor/),
    ).toBeInTheDocument()
    expect(screen.getByRole('radio', { name: 'Venta' })).toBeChecked()

    const primerId = enviado().id
    await userEvent.click(botonDarDeBaja())
    expect(enviado().id).toBe(primerId)
  })

  it('"Cancelar" vuelve a la ficha sin guardar', async () => {
    pintar()
    await formularioListo()

    await userEvent.click(screen.getByRole('link', { name: 'Cancelar' }))

    expect(direccion()).toBe('/rebano/id-15')
    expect(darDeBaja).not.toHaveBeenCalled()
  })

  it('un animal que ya está de baja: lo explica y ofrece corregir, sin formulario', async () => {
    obtenerAnimal.mockResolvedValue(
      animal({ estado: 'baja', baja: BAJA_APROXIMADA }),
    )
    pintar()

    expect(
      await screen.findByText('Este animal ya está de baja'),
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('group', { name: 'Motivo (obligatorio)' }),
    ).not.toBeInTheDocument()
    expect(
      screen.getByRole('link', { name: 'Corregir la baja' }),
    ).toHaveAttribute('href', '/rebano/id-15/baja/editar')
  })

  it('un animal que no existe', async () => {
    obtenerAnimal.mockRejectedValue(
      new ErrorApi({ tipo: 'http', estado: 404, datos: null }),
    )
    pintar()

    expect(await screen.findByText('Este animal no existe')).toBeInTheDocument()
  })

  it('si no se puede cargar el animal, permite reintentar', async () => {
    obtenerAnimal.mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
    pintar()

    await userEvent.click(
      await screen.findByRole('button', { name: 'Reintentar' }),
    )

    await formularioListo()
    expect(obtenerAnimal).toHaveBeenCalledTimes(2)
  })
})

describe('Dar de baja eligiendo el animal (desde el menú)', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    darDeBaja.mockImplementation(async (datos) =>
      animal({ id: datos.animal_id, estado: 'baja' }),
    )
  })

  const abrirBuscador = () =>
    userEvent.click(screen.getByRole('button', { name: 'Elegir animal' }))

  it('no carga ningún animal y ofrece elegirlo', () => {
    pintar(['/', '/rebano/baja'])

    expect(obtenerAnimal).not.toHaveBeenCalled()
    expect(screen.getByRole('group', { name: 'Animal' })).toBeInTheDocument()
    expect(screen.getByLabelText('Fecha de baja (obligatorio)')).toHaveValue(
      fechaDeHoy(),
    )
  })

  it('el buscador ofrece solo activos, de los dos sexos', async () => {
    pintar(['/', '/rebano/baja'])

    await abrirBuscador()

    const dialogo = screen.getByRole('dialog', { name: 'Elegir animal' })
    expect(within(dialogo).getByText('Carnero Prueba')).toBeInTheDocument()
    expect(within(dialogo).getByText('Prueba 15')).toBeInTheDocument()
    expect(within(dialogo).queryByText('Prueba 9')).not.toBeInTheDocument()
  })

  it('elegir el animal lo muestra con "Cambiar" y se envía su id', async () => {
    pintar(['/', '/rebano/baja'])

    await abrirBuscador()
    await userEvent.type(
      screen.getByLabelText('Buscar por crotal o nombre'),
      '15',
    )
    await userEvent.click(screen.getByRole('button', { name: /Prueba 15/ }))

    expect(
      screen.getByRole('button', { name: 'Cambiar animal' }),
    ).toBeInTheDocument()

    await userEvent.click(screen.getByRole('radio', { name: 'Venta' }))
    await userEvent.click(botonDarDeBaja())

    expect(enviado().animal_id).toBe('id-15')
    expect(
      await screen.findByRole('heading', { name: 'Ficha' }),
    ).toBeInTheDocument()
  })

  it('sin animal: "Elige el animal", foco en el campo y sin llamar a la API', async () => {
    pintar(['/', '/rebano/baja'])

    await userEvent.click(screen.getByRole('radio', { name: 'Venta' }))
    await userEvent.click(botonDarDeBaja())

    expect(
      screen.getByRole('group', { name: 'Animal' }),
    ).toHaveAccessibleDescription('Elige el animal.')
    expect(screen.getByRole('button', { name: 'Elegir animal' })).toHaveFocus()
    expect(darDeBaja).not.toHaveBeenCalled()
  })

  it('el error del animal de la API va a su campo', async () => {
    darDeBaja.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: {
          message: 'Este animal ya está de baja.',
          errors: { animal_id: ['Este animal ya está de baja.'] },
        },
      }),
    )
    pintar(['/', '/rebano/baja'])

    await abrirBuscador()
    await userEvent.click(screen.getByRole('button', { name: /Prueba 15/ }))
    await userEvent.click(screen.getByRole('radio', { name: 'Venta' }))
    await userEvent.click(botonDarDeBaja())

    expect(
      await screen.findByRole('group', { name: 'Animal' }),
    ).toHaveAccessibleDescription('Este animal ya está de baja.')
  })

  it('"Cancelar" vuelve a la pantalla desde la que se abrió', async () => {
    render(
      <CensoContext
        value={{
          animales: CENSO,
          estado: 'listo',
          recargar: vi.fn(),
          guardarEnCenso: vi.fn(),
        }}
      >
        <MemoryRouter
          initialEntries={[
            { pathname: '/rebano/baja', state: { volverA: '/' } },
          ]}
        >
          <Routes>
            <Route path="/" element={<h1>Inicio</h1>} />
            <Route path="/rebano/baja" element={<FormularioBaja />} />
          </Routes>
        </MemoryRouter>
      </CensoContext>,
    )

    await userEvent.click(screen.getByRole('link', { name: 'Cancelar' }))

    expect(screen.getByRole('heading', { name: 'Inicio' })).toBeInTheDocument()
  })
})

describe('Corregir baja', () => {
  const RUTA = ['/rebano/id-15', '/rebano/id-15/baja/editar']

  beforeEach(() => {
    vi.resetAllMocks()
    obtenerAnimal.mockResolvedValue(
      animal({ estado: 'baja', baja: BAJA_APROXIMADA }),
    )
    corregirBaja.mockImplementation(async (_id, datos) =>
      animal({ estado: 'baja', baja: { ...BAJA_APROXIMADA, ...datos } }),
    )
  })

  it('muestra los datos de una baja aproximada con su precisión', async () => {
    pintar(RUTA)
    await formularioListo()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Corregir baja' }),
    ).toBeInTheDocument()
    expect(screen.getByRole('radio', { name: 'Muerte' })).toBeChecked()
    expect(screen.getByRole('radio', { name: 'Desconocida' })).toBeChecked()
    expect(screen.getByRole('radio', { name: 'Solo el año' })).toBeChecked()
    expect(screen.getByLabelText('Año de la baja')).toHaveValue('2019')
    // Sin la opción "Desconocida" en la precisión de la fecha
    expect(
      within(grupo('Fecha de baja (obligatorio)')).getAllByRole('radio'),
    ).toHaveLength(3)
    expect(screen.getByRole('button', { name: 'Guardar' })).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Dar de baja' }),
    ).not.toBeInTheDocument()
  })

  it('corrección correcta: envía la baja corregida y abre la ficha', async () => {
    const censo = pintar(RUTA)
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Fecha exacta' }))
    fireEvent.change(screen.getByLabelText('Fecha de baja'), {
      target: { value: '2019-06-10' },
    })
    await userEvent.click(screen.getByRole('button', { name: 'Guardar' }))

    // Solo lo que ha cambiado: la fecha, con su precisión
    expect(corregirBaja).toHaveBeenCalledWith('baja-1', {
      fecha: '2019-06-10',
      precision_fecha: 'exacta',
    })
    expect(censo.guardarEnCenso).toHaveBeenCalled()
    expect(
      await screen.findByRole('heading', { name: 'Ficha' }),
    ).toBeInTheDocument()
  })

  it('error sin campo (baja anulada por otra persona): en el aviso', async () => {
    corregirBaja.mockRejectedValue(
      new ErrorApi({
        tipo: 'http',
        estado: 422,
        datos: { message: 'Esta baja está anulada y no se puede corregir.' },
      }),
    )
    pintar(RUTA)
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Accidente' }))
    await userEvent.click(screen.getByRole('button', { name: 'Guardar' }))

    expect(
      await screen.findByText('Esta baja está anulada y no se puede corregir.'),
    ).toBeInTheDocument()
  })

  it('cambiar solo la precisión envía también la fecha', async () => {
    obtenerAnimal.mockResolvedValue(
      animal({
        estado: 'baja',
        baja: { ...BAJA_APROXIMADA, precision_fecha: 'mes' },
      }),
    )
    pintar(RUTA)
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Solo el año' }))
    await userEvent.click(screen.getByRole('button', { name: 'Guardar' }))

    // El 1 de enero vale para "enero de 2019" y para "2019"
    expect(corregirBaja).toHaveBeenCalledWith('baja-1', {
      fecha: '2019-01-01',
      precision_fecha: 'anio',
    })
  })

  it('de Muerte a Venta: envía el motivo y la causa vacía', async () => {
    pintar(RUTA)
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Venta' }))
    await userEvent.click(screen.getByRole('button', { name: 'Guardar' }))

    expect(corregirBaja).toHaveBeenCalledWith('baja-1', {
      motivo: 'venta',
      causa: null,
    })
  })

  it('sin cambios, vuelve a la ficha sin llamar a la API', async () => {
    const censo = pintar(RUTA)
    await formularioListo()

    await userEvent.click(screen.getByRole('button', { name: 'Guardar' }))

    expect(
      await screen.findByRole('heading', { name: 'Ficha' }),
    ).toBeInTheDocument()
    expect(corregirBaja).not.toHaveBeenCalled()
    expect(censo.guardarEnCenso).not.toHaveBeenCalled()
  })

  it('tras un guardado dudoso, vuelve a enviar sus campos aunque se deshagan', async () => {
    corregirBaja.mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
    pintar(RUTA)
    await formularioListo()

    await userEvent.click(screen.getByRole('radio', { name: 'Accidente' }))
    await userEvent.click(screen.getByRole('button', { name: 'Guardar' }))
    await screen.findByRole('alert')
    await userEvent.click(screen.getByRole('radio', { name: 'Desconocida' }))
    await userEvent.click(screen.getByRole('button', { name: 'Guardar' }))

    expect(corregirBaja.mock.calls.map(([, datos]) => datos)).toEqual([
      { causa: 'accidente' },
      { causa: 'desconocida' },
    ])
  })

  it('un animal sin baja: lo explica, sin formulario', async () => {
    obtenerAnimal.mockResolvedValue(animal())
    pintar(RUTA)

    expect(
      await screen.findByText('Este animal no está de baja'),
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('button', { name: 'Guardar' }),
    ).not.toBeInTheDocument()
  })
})
