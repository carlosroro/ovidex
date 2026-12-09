import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter, Route, Routes } from 'react-router'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { importarCarga, validarCarga } from '../api/cargaCenso.js'
import { ErrorApi } from '../api/cliente.js'
import { consultarEstado } from '../api/estado.js'
import { descargarArchivo } from '../carga/descargar.js'
import { CensoContext } from '../censo/contexto.js'
import { LotesContext } from '../lotes/contexto.js'
import { archivoCsv, archivoXlsx, crotal } from '../pruebas/hojaCalculo.js'
import CargaCenso from './CargaCenso.jsx'

/*
 * Pantalla "Cargar desde Excel". Los archivos se fabrican en memoria con
 * datos inventados; se simulan la API, la consulta de la conexión y la
 * descarga (el navegador de las pruebas no descarga nada).
 */

vi.mock('../api/cargaCenso.js', () => ({
  validarCarga: vi.fn(),
  importarCarga: vi.fn(),
}))
vi.mock('../api/estado.js', () => ({ consultarEstado: vi.fn() }))
vi.mock('../carga/descargar.js', () => ({ descargarArchivo: vi.fn() }))

const LOTES = [
  { id: 'l1', nombre: 'Lote de prueba A', estado: 'activo' },
  { id: 'l2', nombre: 'Lote de prueba B', estado: 'archivado' },
]

// Respuesta de validar: cada fila como { fila, resultado, tipo, errores }
function respuestaValidar(filas) {
  const cuenta = (condicion) => filas.filter(condicion).length
  const nueva = (f) => f.resultado === 'nueva'
  return {
    resumen: {
      total: filas.length,
      nuevas: cuenta(nueva),
      activas: cuenta((f) => nueva(f) && f.tipo !== 'baja'),
      bajas: cuenta((f) => nueva(f) && f.tipo === 'baja'),
      ya_existen: cuenta((f) => f.resultado === 'ya_existe'),
      con_errores: cuenta((f) => f.resultado === 'error'),
    },
    filas: filas.map((f) => ({
      codigo_oficial: `ES00000000${String(f.fila - 1).padStart(4, '0')}`,
      tipo: 'activa',
      errores: {},
      ...f,
    })),
  }
}

const TRES_NUEVAS = respuestaValidar([
  { fila: 2, resultado: 'nueva' },
  { fila: 3, resultado: 'nueva' },
  { fila: 4, resultado: 'nueva', tipo: 'baja' },
])

const CON_ERRORES = respuestaValidar([
  { fila: 2, resultado: 'nueva' },
  { fila: 3, resultado: 'ya_existe' },
  {
    fila: 7,
    resultado: 'error',
    errores: {
      'Fecha de nacimiento': [
        'Escribe la fecha como dd/mm/aaaa, mm/aaaa o aaaa.',
      ],
    },
  },
])

// Archivo inventado con tantas filas como se indique
const archivo = (filas = 3, extra = []) =>
  archivoXlsx([
    ['Crotal', 'Sexo', ...extra],
    ...Array.from({ length: filas }, (_, i) => [crotal(i + 1), 'Hembra']),
  ])

function pintar({ recargarCenso = vi.fn() } = {}) {
  const censo = {
    animales: [],
    estado: 'listo',
    recargar: recargarCenso,
    guardarEnCenso: vi.fn(),
  }
  const lotes = {
    lotes: LOTES,
    estado: 'listo',
    recargar: vi.fn(),
    guardarEnLotes: vi.fn(),
  }

  render(
    <CensoContext value={censo}>
      <LotesContext value={lotes}>
        <MemoryRouter initialEntries={['/mas/carga']}>
          <Routes>
            <Route path="/mas/carga" element={<CargaCenso />} />
            <Route path="/rebano" element={<p>Pantalla Rebaño</p>} />
          </Routes>
        </MemoryRouter>
      </LotesContext>
    </CensoContext>,
  )

  return { recargarCenso }
}

const botonElegir = () => screen.getByRole('button', { name: 'Elegir archivo' })

// Espera a que se compruebe la conexión y elige el archivo
async function subir(fichero) {
  await screen.findByRole('button', { name: 'Elegir archivo' })
  await userEvent.upload(screen.getByLabelText('Archivo de la carga'), fichero)
}

const filasVisibles = () =>
  within(screen.getByRole('list', { name: 'Filas del archivo' }))
    .getAllByRole('listitem')
    .filter((li) => li.classList.contains('carga__fila'))

describe('Cargar desde Excel', () => {
  beforeEach(() => {
    vi.resetAllMocks()
    consultarEstado.mockResolvedValue('ok')
  })

  it('al entrar: explicación, plantilla, elegir archivo y volver a Más', async () => {
    pintar()

    expect(
      screen.getByRole('heading', { name: 'Cargar desde Excel' }),
    ).toBeInTheDocument()
    expect(screen.getByText(/una fila por animal/)).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Descargar plantilla' }),
    ).toBeEnabled()
    expect(
      await screen.findByRole('button', { name: 'Elegir archivo' }),
    ).toBeEnabled()
    expect(screen.getByRole('link', { name: /Más/ })).toHaveAttribute(
      'href',
      '/mas',
    )
  })

  it('sin conexión: aviso y no se puede elegir archivo', async () => {
    consultarEstado.mockResolvedValue('sin-api')
    pintar()

    expect(
      await screen.findByText('La carga necesita conexión con el servidor'),
    ).toBeInTheDocument()
    expect(botonElegir()).toBeDisabled()
    expect(screen.getByLabelText('Archivo de la carga')).toBeDisabled()

    // Al volver la conexión, se puede reintentar
    consultarEstado.mockResolvedValue('ok')
    await userEvent.click(
      screen.getByRole('button', { name: 'Volver a comprobar la conexión' }),
    )
    expect(
      await screen.findByRole('button', { name: 'Elegir archivo' }),
    ).toBeEnabled()
  })

  it('descargar la plantilla: un .xlsx con el nombre de la plantilla', async () => {
    pintar()

    await userEvent.click(
      screen.getByRole('button', { name: 'Descargar plantilla' }),
    )

    expect(descargarArchivo).toHaveBeenCalledOnce()
    const [bytes, nombre, tipo] = descargarArchivo.mock.lastCall
    expect(nombre).toBe('plantilla-carga-ovidex.xlsx')
    expect(tipo).toBe(
      'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    )
    // Un ZIP (los .xlsx empiezan por "PK")
    expect(String.fromCharCode(bytes[0], bytes[1])).toBe('PK')
  })

  it('un problema del archivo entero se muestra sin llamar al servidor', async () => {
    pintar()

    await subir(archivoCsv('Sexo;Raza\nHembra;Raza A\n'))

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'Falta la columna Crotal',
    )
    expect(validarCarga).not.toHaveBeenCalled()
    expect(botonElegir()).toBeEnabled()
  })

  it('envía al servidor las filas leídas del archivo', async () => {
    validarCarga.mockResolvedValue(TRES_NUEVAS)
    pintar()

    await subir(archivo(3))

    await screen.findByText('prueba.xlsx')
    const filas = validarCarga.mock.lastCall[0]
    expect(filas.map((f) => [f.fila, f.celdas.Crotal])).toEqual([
      [2, crotal(1)],
      [3, crotal(2)],
      [4, crotal(3)],
    ])
  })

  it('ver los errores: empieza en "Con errores" con la fila, su crotal y el error', async () => {
    validarCarga.mockResolvedValue(CON_ERRORES)
    pintar()

    await subir(archivo(6))

    expect(
      await screen.findByRole('radio', { name: 'Con errores (1)' }),
    ).toBeChecked()
    const [fila] = filasVisibles()
    expect(filasVisibles()).toHaveLength(1)
    expect(fila).toHaveTextContent('Fila 7')
    expect(fila).toHaveTextContent('ES 0000 0000 0006')
    expect(fila).toHaveTextContent(
      'Fecha de nacimiento: Escribe la fecha como dd/mm/aaaa, mm/aaaa o aaaa.',
    )
  })

  it('con errores no se puede confirmar', async () => {
    validarCarga.mockResolvedValue(CON_ERRORES)
    pintar()

    await subir(archivo(6))

    expect(
      await screen.findByText('Corrige el archivo y vuelve a subirlo'),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Cargar 1 animal' }),
    ).toBeDisabled()
    expect(
      screen.getByRole('button', { name: 'Elegir otro archivo' }),
    ).toBeEnabled()
  })

  it('filas que se omiten: "Ya está en el censo, se omite"', async () => {
    validarCarga.mockResolvedValue(CON_ERRORES)
    pintar()
    await subir(archivo(6))

    await userEvent.click(
      await screen.findByRole('radio', { name: 'Se omiten (1)' }),
    )

    expect(filasVisibles()).toHaveLength(1)
    expect(filasVisibles()[0]).toHaveTextContent('Fila 3')
    expect(filasVisibles()[0]).toHaveTextContent(
      'Ya está en el censo, se omite',
    )

    await userEvent.click(screen.getByRole('radio', { name: 'Todas (3)' }))
    expect(filasVisibles()).toHaveLength(3)
  })

  it('columnas que no se usan: aviso', async () => {
    validarCarga.mockResolvedValue(TRES_NUEVAS)
    pintar()

    await subir(archivo(3, ['Color']))

    expect(
      await screen.findByText('La columna "Color" no se usa: se ignora.'),
    ).toBeInTheDocument()
  })

  it('sin errores: empieza en "Todas" y resume lo que se va a crear', async () => {
    validarCarga.mockResolvedValue(TRES_NUEVAS)
    pintar()

    await subir(archivo(3))

    expect(
      await screen.findByRole('radio', { name: 'Todas (3)' }),
    ).toBeChecked()
    const resumen = screen.getByRole('list', { name: 'Resumen' })
    expect(resumen).toHaveTextContent(
      '3 animales nuevos (2 en el rebaño y 1 de baja)',
    )
    expect(filasVisibles()[2]).toHaveTextContent('De baja')
    expect(
      screen.getByRole('button', { name: 'Cargar 3 animales' }),
    ).toBeEnabled()
  })

  it('todas las filas ya existen: no hay nada que cargar', async () => {
    validarCarga.mockResolvedValue(
      respuestaValidar([
        { fila: 2, resultado: 'ya_existe' },
        { fila: 3, resultado: 'ya_existe' },
      ]),
    )
    pintar()

    await subir(archivo(2))

    expect(
      await screen.findByText('No hay animales nuevos'),
    ).toBeInTheDocument()
    expect(
      screen.getByRole('button', { name: 'Cargar 0 animales' }),
    ).toBeDisabled()
  })

  it('error del servidor al comprobar: aviso con reintento y sin vista previa', async () => {
    validarCarga.mockRejectedValueOnce(new ErrorApi({ tipo: 'red' }))
    pintar()

    await subir(archivo(3))

    expect(
      await screen.findByText('No se han podido comprobar las filas'),
    ).toBeInTheDocument()
    expect(
      screen.queryByRole('group', { name: 'Mostrar' }),
    ).not.toBeInTheDocument()
    expect(screen.queryByText(/Cargar \d/)).not.toBeInTheDocument()

    validarCarga.mockResolvedValue(TRES_NUEVAS)
    await userEvent.click(screen.getByRole('button', { name: 'Reintentar' }))

    expect(
      await screen.findByRole('button', { name: 'Cargar 3 animales' }),
    ).toBeEnabled()
    // Se reintenta con las mismas filas (y los mismos UUID)
    expect(validarCarga.mock.calls[1][0]).toBe(validarCarga.mock.calls[0][0])
  })

  it('confirmar: guarda, recarga el censo y enlaza a Rebaño', async () => {
    validarCarga.mockResolvedValue(TRES_NUEVAS)
    importarCarga.mockResolvedValue({
      tipo: 'hecho',
      resumen: { creados: 3, activos: 2, bajas: 1, omitidos: 1 },
    })
    const { recargarCenso } = pintar()
    await subir(archivo(3))

    await userEvent.click(
      await screen.findByRole('button', { name: 'Cargar 3 animales' }),
    )

    expect(await screen.findByText('Carga terminada')).toBeInTheDocument()
    expect(
      screen.getByText(
        'Se han creado 3 animales: 2 en el rebaño y 1 de baja. Se han omitido 1 que ya estaban en el censo.',
      ),
    ).toBeInTheDocument()
    // Se envían las mismas filas que se comprobaron
    expect(importarCarga).toHaveBeenCalledWith(validarCarga.mock.lastCall[0])
    expect(recargarCenso).toHaveBeenCalledOnce()

    await userEvent.click(screen.getByRole('link', { name: 'Ir a Rebaño' }))
    expect(screen.getByText('Pantalla Rebaño')).toBeInTheDocument()
  })

  it('doble pulsación: solo se envía una carga', async () => {
    validarCarga.mockResolvedValue(TRES_NUEVAS)
    let terminar
    importarCarga.mockReturnValue(
      new Promise((resolver) => {
        terminar = resolver
      }),
    )
    pintar()
    await subir(archivo(3))
    const boton = await screen.findByRole('button', {
      name: 'Cargar 3 animales',
    })

    await userEvent.dblClick(boton)

    expect(importarCarga).toHaveBeenCalledOnce()
    expect(screen.getByRole('button', { name: 'Cargando…' })).toBeDisabled()

    terminar({
      tipo: 'hecho',
      resumen: { creados: 3, activos: 2, bajas: 1, omitidos: 0 },
    })
    expect(await screen.findByText('Carga terminada')).toBeInTheDocument()
  })

  it('el censo cambió antes de confirmar: vuelve a la vista previa con el error', async () => {
    validarCarga.mockResolvedValue(TRES_NUEVAS)
    importarCarga.mockResolvedValue({
      tipo: 'errores',
      resultado: respuestaValidar([
        { fila: 2, resultado: 'nueva' },
        {
          fila: 3,
          resultado: 'error',
          errores: { Lote: ['Ese lote está archivado.'] },
        },
        { fila: 4, resultado: 'nueva', tipo: 'baja' },
      ]),
    })
    const { recargarCenso } = pintar()
    await subir(archivo(3))

    await userEvent.click(
      await screen.findByRole('button', { name: 'Cargar 3 animales' }),
    )

    expect(
      await screen.findByText('No se ha guardado nada'),
    ).toBeInTheDocument()
    expect(screen.getByRole('radio', { name: 'Con errores (1)' })).toBeChecked()
    expect(filasVisibles()[0]).toHaveTextContent(
      'Lote: Ese lote está archivado.',
    )
    expect(
      screen.getByRole('button', { name: 'Cargar 2 animales' }),
    ).toBeDisabled()
    expect(recargarCenso).not.toHaveBeenCalled()
  })

  it('otra carga guardó a la vez un crotal (409): se vuelve a comprobar', async () => {
    validarCarga.mockResolvedValueOnce(TRES_NUEVAS).mockResolvedValueOnce(
      respuestaValidar([
        { fila: 2, resultado: 'ya_existe' },
        { fila: 3, resultado: 'nueva' },
        { fila: 4, resultado: 'nueva', tipo: 'baja' },
      ]),
    )
    importarCarga.mockResolvedValue({
      tipo: 'censo-cambiado',
      mensaje:
        'El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo.',
    })
    pintar()
    await subir(archivo(3))

    await userEvent.click(
      await screen.findByRole('button', { name: 'Cargar 3 animales' }),
    )

    expect(
      await screen.findByText(/El censo ha cambiado mientras se cargaba/),
    ).toBeInTheDocument()
    expect(validarCarga).toHaveBeenCalledTimes(2)
    expect(
      screen.getByRole('button', { name: 'Cargar 2 animales' }),
    ).toBeEnabled()
  })

  it('sin conexión al confirmar: aviso y se puede volver a intentar', async () => {
    validarCarga.mockResolvedValue(TRES_NUEVAS)
    importarCarga.mockRejectedValue(new ErrorApi({ tipo: 'red' }))
    pintar()
    await subir(archivo(3))

    await userEvent.click(
      await screen.findByRole('button', { name: 'Cargar 3 animales' }),
    )

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'No se ha podido confirmar la carga',
    )
    expect(
      screen.getByRole('button', { name: 'Cargar 3 animales' }),
    ).toBeEnabled()
  })
})
