import { act, render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider, useLocation } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ErrorApi } from '../api/cliente.js'
import {
  cambiarMaterial,
  crearMaterial,
  obtenerMaterial,
} from '../api/materiales.js'
import { MaterialContext } from '../material/contexto.js'
import { materialDePrueba, OPCIONES_DE_PRUEBA } from '../pruebas/materiales.js'
import FormularioMaterial from './FormularioMaterial.jsx'

vi.mock('../api/materiales.js', () => ({
  cambiarMaterial: vi.fn(),
  crearMaterial: vi.fn(),
  obtenerMaterial: vi.fn(),
}))

const UUID =
  /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/

const SIN_CONEXION = new ErrorApi({ tipo: 'red' })
const error422 = (errors) =>
  new ErrorApi({ tipo: 'http', estado: 422, datos: { message: 'x', errors } })

// 100 € entre 3 unidades
const GUARDADO = materialDePrueba({
  id: 'material-a',
  nombre: 'Comedero de prueba',
  categoria: 'comederos',
  cantidad: 3,
  ubicacion: 'Nave de prueba 1',
  precio_unitario: '33.333333',
  fecha_compra: { fecha: '2021-01-01', precision: 'anio' },
  notas: 'Notas de prueba',
})

function Ficha() {
  const { state } = useLocation()
  return <p>Ficha. Sin aplicar: {JSON.stringify(state?.sinAplicar)}</p>
}

function pintar({
  ruta = '/almacen/material/nuevo',
  desde = '/almacen',
  ...cambios
} = {}) {
  const contexto = {
    materiales: [GUARDADO],
    estado: 'listo',
    opciones: OPCIONES_DE_PRUEBA,
    estadoOpciones: 'listo',
    recargar: vi.fn(),
    guardarEnMaterial: vi.fn(),
    ...cambios,
  }
  const router = createMemoryRouter(
    [
      { path: '/almacen', element: <p>Lista</p> },
      { path: '/almacen/material/nuevo', element: <FormularioMaterial /> },
      { path: '/almacen/material/:id', element: <Ficha /> },
      { path: '/almacen/material/:id/editar', element: <FormularioMaterial /> },
    ],
    { initialEntries: [desde, ruta], initialIndex: 1 },
  )
  render(
    <MaterialContext value={contexto}>
      <RouterProvider router={router} />
    </MaterialContext>,
  )
  return { router, contexto }
}

async function editar(cambios = {}) {
  obtenerMaterial.mockResolvedValue({ ...GUARDADO, ...cambios })
  const resto = pintar({
    ruta: '/almacen/material/material-a/editar',
    desde: '/almacen/material/material-a',
  })
  await screen.findByLabelText('Nombre (obligatorio)')
  return resto
}

const nombre = () => screen.getByLabelText('Nombre (obligatorio)')
const categoria = () => screen.getByLabelText('Categoría (obligatorio)')
const cantidad = () =>
  screen.getByRole('textbox', { name: 'Cantidad (obligatorio)' })
const ubicacion = () => screen.getByLabelText('Ubicación')
const opcion = (texto) => screen.getByRole('radio', { name: texto })
const boton = (texto) => screen.getByRole('button', { name: texto })
const guardar = () => userEvent.click(boton('Guardar'))

async function escribir(campo, texto) {
  await userEvent.clear(campo)
  await userEvent.type(campo, texto)
}

async function rellenar(elNombre = 'Bebedero de prueba') {
  await userEvent.type(nombre(), elNombre)
  await userEvent.selectOptions(categoria(), 'Bebederos')
  await userEvent.type(cantidad(), '10')
  await userEvent.click(opcion('Bueno'))
}

/* Ficha que devolvería el servidor tras un alta que sí llegó. */
const fichaDelAlta = ({ id, campos }) => ({
  ...materialDePrueba({ id, ...campos }),
  historial: [
    {
      tipo: 'alta',
      cambios: Object.entries(campos).map(([campo, valor]) => ({
        campo,
        valor_nuevo: valor,
      })),
    },
  ],
})

beforeEach(() => {
  vi.resetAllMocks()
  crearMaterial.mockImplementation(async ({ id, campos }) =>
    materialDePrueba({ id, ...campos }),
  )
  cambiarMaterial.mockImplementation(async (id, { campos }) => ({
    material: { ...GUARDADO, id, ...campos },
    sinAplicar: [],
  }))
})

describe('FormularioMaterial: alta', () => {
  it('empieza vacío, con el estado sin elegir', () => {
    pintar()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Nuevo material' }),
    ).toBeInTheDocument()
    expect(categoria()).toHaveValue('')
    expect(cantidad()).toHaveValue('')
    for (const { texto } of OPCIONES_DE_PRUEBA.estados) {
      expect(opcion(texto)).not.toBeChecked()
    }
    expect(opcion('Desconocida')).toBeChecked()
  })

  it('con lo obligatorio, lo crea y abre su ficha; atrás vuelve a la lista', async () => {
    const { router, contexto } = pintar()
    await rellenar('  Bebedero  de prueba ')
    await guardar()

    const [envio] = crearMaterial.mock.calls[0]
    expect(envio).toEqual({
      id: expect.stringMatching(UUID),
      cambiado_el: expect.stringMatching(/[+-]\d{2}:\d{2}$/),
      campos: {
        nombre: 'Bebedero de prueba',
        categoria: 'bebederos',
        cantidad: 10,
        ubicacion: null,
        estado: 'bueno',
        fecha_compra: null,
        precio_unitario: null,
        notas: null,
      },
    })
    expect(contexto.guardarEnMaterial).toHaveBeenCalledWith(
      expect.objectContaining({ id: envio.id }),
    )
    expect(router.state.location.pathname).toBe(`/almacen/material/${envio.id}`)

    await act(() => router.navigate(-1))
    expect(router.state.location.pathname).toBe('/almacen')
  })

  it('envía la fecha con su precisión y el total repartido', async () => {
    pintar()
    await rellenar()
    await escribir(cantidad(), '4')
    await userEvent.click(opcion('Solo el año'))
    await userEvent.type(screen.getByLabelText('Año de compra'), '2020')
    await userEvent.click(opcion('Por el total'))
    await userEvent.type(screen.getByLabelText('Precio total (€)'), '1.234,50')
    expect(screen.getByRole('status')).toHaveTextContent(
      '≈ 308,63 € por unidad',
    )
    await guardar()

    expect(crearMaterial.mock.calls[0][0].campos).toMatchObject({
      cantidad: 4,
      fecha_compra: { fecha: '2020-01-01', precision: 'anio' },
      precio_unitario: '308.625000',
    })
  })

  it('el total escrito se mantiene al cambiar después la cantidad', async () => {
    pintar()
    await rellenar()
    await escribir(cantidad(), '1')
    await userEvent.click(opcion('Por el total'))
    await userEvent.type(screen.getByLabelText('Precio total (€)'), '100')
    await escribir(cantidad(), '3')

    expect(screen.getByLabelText('Precio total (€)')).toHaveValue('100')
    expect(screen.getByRole('status')).toHaveTextContent('≈ 33,33 € por unidad')
    await guardar()
    expect(crearMaterial.mock.calls[0][0].campos).toMatchObject({
      cantidad: 3,
      precio_unitario: '33.333333',
    })
  })

  it('y también si entre medias se ha mirado el precio por unidad', async () => {
    pintar()
    await rellenar()
    await escribir(cantidad(), '1')
    await userEvent.click(opcion('Por el total'))
    await userEvent.type(screen.getByLabelText('Precio total (€)'), '100')
    await userEvent.click(opcion('Por unidad'))
    await escribir(cantidad(), '3')

    expect(screen.getByRole('status')).toHaveTextContent(
      'Valor total: 100,00 €',
    )
    await userEvent.click(opcion('Por el total'))
    expect(screen.getByLabelText('Precio total (€)')).toHaveValue('100')
    await guardar()
    expect(crearMaterial.mock.calls[0][0].campos.precio_unitario).toBe(
      '33.333333',
    )
  })

  it('sin lo obligatorio, marca los campos y enfoca el primero', async () => {
    pintar()
    await guardar()

    expect(nombre()).toHaveFocus()
    expect(nombre()).toHaveAccessibleDescription(/Escribe el nombre/)
    expect(categoria()).toHaveAttribute('aria-invalid', 'true')
    expect(cantidad()).toHaveAttribute('aria-invalid', 'true')
    expect(crearMaterial).not.toHaveBeenCalled()
  })

  it('si solo falta el estado, el foco va a él', async () => {
    pintar()
    await userEvent.type(nombre(), 'Bebedero de prueba')
    await userEvent.selectOptions(categoria(), 'Bebederos')
    await userEvent.type(cantidad(), '1')
    await guardar()

    expect(screen.getByText('Elige el estado.')).toBeInTheDocument()
    expect(opcion('Nuevo')).toHaveFocus()
    expect(crearMaterial).not.toHaveBeenCalled()
  })

  it.each([
    ['cantidad 0', () => escribir(cantidad(), '0'), /tiene que ser 1 o más/],
    [
      'precio que no se entiende',
      () => userEvent.type(screen.getByLabelText(/Precio por/), '12,5,0'),
      /Escribe un importe como/,
    ],
    [
      'año a medias',
      async () => {
        await userEvent.click(opcion('Solo el año'))
        await userEvent.type(screen.getByLabelText('Año de compra'), '20')
      },
      /Indica el año de compra/,
    ],
  ])('%s: error y no se envía', async (_, accion, mensaje) => {
    pintar()
    await rellenar()
    await accion()
    await guardar()

    expect(screen.getByText(mensaje)).toBeInTheDocument()
    expect(crearMaterial).not.toHaveBeenCalled()
  })

  it('sugiere las ubicaciones ya guardadas, sin repetirlas', () => {
    pintar({
      materiales: [
        GUARDADO,
        materialDePrueba({ ubicacion: 'NAVE de prueba 1' }),
        materialDePrueba({ ubicacion: 'Almacén de prueba', archivado: true }),
        materialDePrueba(),
      ],
    })

    expect([...ubicacion().list.options].map((o) => o.value)).toEqual([
      'Almacén de prueba',
      'Nave de prueba 1',
    ])
  })

  it('ofrece una categoría nueva de la API', () => {
    pintar()
    expect(
      screen.getByRole('option', { name: 'Categoría inventada' }),
    ).toBeInTheDocument()
  })

  it('los errores de la API van a su campo', async () => {
    crearMaterial.mockRejectedValue(
      error422({
        'campos.fecha_compra.fecha': ['La fecha no puede ser posterior a hoy.'],
      }),
    )
    pintar()
    await rellenar()
    await userEvent.click(opcion('Solo el año'))
    await userEvent.type(screen.getByLabelText('Año de compra'), '2999')
    await guardar()

    expect(screen.getByLabelText('Año de compra')).toHaveAccessibleDescription(
      /posterior a hoy/,
    )
    expect(screen.getByLabelText('Año de compra')).toHaveFocus()
    expect(screen.queryByText('No se ha guardado')).not.toBeInTheDocument()
  })

  it('mientras guarda, el botón está desactivado', async () => {
    crearMaterial.mockReturnValue(new Promise(() => {}))
    pintar()
    await rellenar()
    await guardar()

    expect(boton('Guardando…')).toBeDisabled()
  })
})

describe('FormularioMaterial: nombre repetido', () => {
  it('pregunta, y al cancelar no guarda ni pierde lo escrito', async () => {
    pintar()
    await rellenar('COMEDERO de prueba')
    await guardar()

    expect(screen.getByRole('alertdialog')).toHaveTextContent(
      '«Comedero de prueba» ya está en el inventario',
    )
    await userEvent.click(boton('Cancelar'))

    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()
    expect(nombre()).toHaveValue('COMEDERO de prueba')
    expect(crearMaterial).not.toHaveBeenCalled()
  })

  it('"Guardar igualmente" lo crea, y al reintentar no pregunta otra vez', async () => {
    crearMaterial.mockRejectedValueOnce(SIN_CONEXION)
    pintar()
    await rellenar('Comedero de prueba')
    await guardar()
    await userEvent.click(boton('Guardar igualmente'))
    expect(await screen.findByText('No se ha guardado')).toBeInTheDocument()

    await guardar()
    expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument()
    expect(crearMaterial).toHaveBeenCalledTimes(2)
  })

  it('al editar, solo pregunta si se cambia el nombre', async () => {
    await editar()
    await escribir(cantidad(), '5')
    await guardar()

    expect(cambiarMaterial).toHaveBeenCalledTimes(1)
  })
})

describe('FormularioMaterial: edición', () => {
  it('carga los datos actuales', async () => {
    await editar()

    expect(
      screen.getByRole('heading', { level: 1, name: 'Editar material' }),
    ).toBeInTheDocument()
    expect(nombre()).toHaveValue('Comedero de prueba')
    expect(categoria()).toHaveValue('comederos')
    expect(cantidad()).toHaveValue('3')
    expect(opcion('Bueno')).toBeChecked()
    expect(screen.getByLabelText('Año de compra')).toHaveValue('2021')
    // Con más de dos decimales se abre por el total
    expect(screen.getByLabelText('Precio total (€)')).toHaveValue('100,00')
  })

  it('envía solo lo que ha cambiado, con una hora posterior a la que veía', async () => {
    // Otra persona lo cambió con un reloj 5 minutos por delante del de aquí
    const ultimo = new Date(Date.now() + 5 * 60_000).toISOString()
    await editar({ ultimo_cambio_el: ultimo })
    await escribir(ubicacion(), 'Nave de prueba 2')
    await guardar()

    const [id, envio] = cambiarMaterial.mock.calls[0]
    expect(id).toBe('material-a')
    expect(envio.campos).toEqual({ ubicacion: 'Nave de prueba 2' })
    expect(new Date(envio.cambiado_el) > new Date(ultimo)).toBe(true)
  })

  it('al cambiar solo la cantidad, el total se recalcula y el precio no va', async () => {
    await editar()
    await escribir(cantidad(), '2')

    expect(screen.getByLabelText('Precio total (€)')).toHaveValue('66,67')
    await guardar()
    expect(cambiarMaterial.mock.calls[0][1].campos).toEqual({ cantidad: 2 })
  })

  it('sin cambios, vuelve a la ficha sin llamar a la API', async () => {
    const { router } = await editar()
    await guardar()

    expect(router.state.location.pathname).toBe('/almacen/material/material-a')
    expect(cambiarMaterial).not.toHaveBeenCalled()
  })

  it('pasa a la ficha los campos que no se han aplicado', async () => {
    cambiarMaterial.mockResolvedValue({
      material: GUARDADO,
      sinAplicar: ['cantidad'],
    })
    await editar()
    await escribir(cantidad(), '8')
    await guardar()

    expect(screen.getByText(/Ficha/)).toHaveTextContent(
      'Sin aplicar: ["cantidad"]',
    )
  })
})

describe('FormularioMaterial: reintentos', () => {
  it('un alta sin respuesta se reenvía exactamente igual', async () => {
    crearMaterial.mockRejectedValueOnce(SIN_CONEXION)
    pintar()
    await rellenar()
    await guardar()

    expect(screen.getByRole('alert')).toHaveTextContent(
      'No se puede conectar con el servidor',
    )
    expect(nombre()).toHaveValue('Bebedero de prueba')

    await guardar()
    const [[primero], [segundo]] = crearMaterial.mock.calls
    expect(segundo).toEqual(primero)
  })

  it('un alta corregida que sí había llegado se termina con un cambio', async () => {
    crearMaterial
      .mockRejectedValueOnce(SIN_CONEXION)
      .mockRejectedValueOnce(error422({ id: ['Ya existe'] }))
    pintar()
    await rellenar()
    await guardar()

    const [primero] = crearMaterial.mock.calls[0]
    obtenerMaterial.mockResolvedValue(fichaDelAlta(primero))
    await escribir(cantidad(), '12')
    await guardar()

    await waitFor(() => expect(cambiarMaterial).toHaveBeenCalledTimes(1))
    const [id, envio] = cambiarMaterial.mock.calls[0]
    expect(id).toBe(primero.id)
    expect(envio.id).not.toBe(primero.id)
    expect(envio.campos).toEqual({ cantidad: 12 })
    expect(await screen.findByText(/Ficha/)).toBeInTheDocument()
  })

  it('si también se pierde ese cambio y se vuelve al valor del alta, se envía', async () => {
    crearMaterial
      .mockRejectedValueOnce(SIN_CONEXION)
      .mockRejectedValueOnce(error422({ id: ['Ya existe'] }))
    cambiarMaterial.mockRejectedValueOnce(SIN_CONEXION)
    pintar()
    await rellenar()
    await guardar()
    obtenerMaterial.mockResolvedValue(
      fichaDelAlta(crearMaterial.mock.calls[0][0]),
    )
    await escribir(cantidad(), '12')
    await guardar()
    await screen.findByText('No se ha guardado')

    // El 12 quizá llegó: volver a 10 tiene que deshacerlo
    await escribir(cantidad(), '10')
    await guardar()

    expect(cambiarMaterial.mock.calls[1][1].campos).toEqual({ cantidad: 10 })
    expect(crearMaterial).toHaveBeenCalledTimes(2)
  })

  it('una edición sin respuesta: igual se reenvía; corregida, es otra', async () => {
    cambiarMaterial
      .mockRejectedValueOnce(SIN_CONEXION)
      .mockRejectedValueOnce(SIN_CONEXION)
    await editar()
    await escribir(cantidad(), '8')
    await guardar()
    await guardar()
    await escribir(cantidad(), '3')
    await guardar()

    const [uno, dos, tres] = cambiarMaterial.mock.calls.map(([, e]) => e)
    expect(dos).toEqual(uno)
    expect(tres.id).not.toBe(uno.id)
    // Vuelve a ser lo que había, pero va porque el 8 quizá llegó
    expect(tres.campos).toEqual({ cantidad: 3 })
    expect(new Date(tres.cambiado_el) > new Date(uno.cambiado_el)).toBe(true)
  })
})

describe('FormularioMaterial: carga', () => {
  it('sin las categorías y los estados, avisa y deja reintentar', async () => {
    const { contexto } = pintar({ estadoOpciones: 'error' })

    expect(screen.getByRole('alert')).toHaveTextContent(
      'No se pueden cargar los datos',
    )
    expect(screen.queryByRole('textbox')).not.toBeInTheDocument()

    await userEvent.click(boton('Reintentar'))
    expect(contexto.recargar).toHaveBeenCalledTimes(2)
  })

  it('si falla la carga del material, "Reintentar" lo vuelve a pedir', async () => {
    obtenerMaterial
      .mockRejectedValueOnce(SIN_CONEXION)
      .mockResolvedValueOnce(GUARDADO)
    pintar({ ruta: '/almacen/material/material-a/editar' })

    await userEvent.click(
      await screen.findByRole('button', { name: 'Reintentar' }),
    )
    expect(await screen.findByLabelText('Nombre (obligatorio)')).toHaveValue(
      'Comedero de prueba',
    )
  })

  it('un material que no existe lo dice', async () => {
    obtenerMaterial.mockRejectedValue(
      new ErrorApi({ tipo: 'http', estado: 404 }),
    )
    pintar({ ruta: '/almacen/material/nada/editar' })

    expect(
      await screen.findByText('Este material no existe'),
    ).toBeInTheDocument()
  })
})
