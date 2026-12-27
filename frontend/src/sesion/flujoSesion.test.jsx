import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { MemoryRouter } from 'react-router'
import { afterEach, describe, expect, it, vi } from 'vitest'
import App from '../App.jsx'
import SesionProvider from './SesionProvider.jsx'

/*
 * Pruebas del flujo completo con la sesión, las rutas y las pantallas reales.
 * Solo se simula fetch (las respuestas del servidor, en orden).
 */

const USUARIO = { id: '1', nombre: 'Usuario de Prueba', usuario: 'prueba1' }

function respuesta(estado, datos) {
  return new Response(datos ? JSON.stringify(datos) : null, { status: estado })
}

function pintarApp(ruta, ...respuestas) {
  // Con la cookie CSRF ya puesta, el cliente no la pide antes de cada POST
  document.cookie = 'XSRF-TOKEN=token-de-prueba; path=/'
  // Las respuestas, en orden; o una función que responde según la ruta
  const falso = vi.fn()
  if (typeof respuestas[0] === 'function') {
    falso.mockImplementation(respuestas[0])
  } else {
    respuestas.forEach((r) => falso.mockResolvedValueOnce(r))
  }
  vi.stubGlobal('fetch', falso)

  render(
    <MemoryRouter initialEntries={[ruta]}>
      <SesionProvider>
        <App />
      </SesionProvider>
    </MemoryRouter>,
  )
}

// Peticiones hechas a la API, como "POST /api/login"
const peticionesHechas = () =>
  fetch.mock.calls.map(([ruta, opciones]) => `${opciones.method} ${ruta}`)

async function entrar() {
  const usuarioReal = userEvent.setup()
  await usuarioReal.type(await screen.findByLabelText('Usuario'), 'prueba1')
  await usuarioReal.type(screen.getByLabelText('Contraseña'), 'clave')
  await usuarioReal.click(screen.getByRole('button', { name: 'Entrar' }))
}

afterEach(() => {
  vi.unstubAllGlobals()
  document.cookie = 'XSRF-TOKEN=; path=/; expires=Thu, 01 Jan 1970 00:00:00 GMT'
})

describe('flujo de sesión', () => {
  it('con sesión, recargar /mas/carga muestra la carga con "Más" destacado', async () => {
    // Respuestas según la ruta: la pantalla pide también los lotes y el
    // estado de la conexión, en un orden que no importa
    pintarApp('/mas/carga', async (ruta) => {
      if (ruta === '/api/usuario') return respuesta(200, USUARIO)
      if (ruta === '/api/estado') {
        return respuesta(200, { api: 'ok', base_datos: 'ok' })
      }
      return respuesta(200, { data: [] })
    })

    // La pantalla se descarga aparte (lazy) con las librerías de hojas de
    // cálculo: la primera vez puede tardar más del segundo de espera normal
    expect(
      await screen.findByRole(
        'heading',
        { level: 1, name: 'Cargar desde Excel' },
        { timeout: 5000 },
      ),
    ).toBeInTheDocument()
    const barra = screen.getByRole('navigation', {
      name: 'Navegación principal',
    })
    expect(within(barra).getByRole('link', { name: /Más/ })).toHaveAttribute(
      'aria-current',
      'page',
    )
    expect(
      await screen.findByRole('button', { name: 'Elegir archivo' }),
    ).toBeEnabled()
  })

  it('sin sesión, abrir una sección lleva al login y, tras entrar, a esa sección', async () => {
    pintarApp('/rebano', respuesta(401), respuesta(200, USUARIO))

    await entrar()

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Rebaño' }),
    ).toBeInTheDocument()
  })

  it('cerrar sesión lleva al login y, al volver a entrar, a Inicio (no a Más)', async () => {
    pintarApp(
      '/mas',
      respuesta(200, USUARIO), // GET /api/usuario al arrancar
      respuesta(204), //          POST /api/logout
      respuesta(200, USUARIO), // POST /api/login
    )

    await userEvent.click(
      await screen.findByRole('button', { name: 'Cerrar sesión' }),
    )
    await entrar()

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Inicio' }),
    ).toBeInTheDocument()
    expect(peticionesHechas()).toEqual([
      'GET /api/usuario',
      'POST /api/logout',
      'POST /api/login',
    ])
  })
})

/*
 * Con Laravel parado, Vite o Caddy responden 502, 503 o 504. Todas las
 * pantallas usan el mismo cliente de la API: aquí se comprueban un arranque,
 * una carga, un guardado y el cierre de sesión.
 */
describe('Laravel parado (502, 503 o 504)', () => {
  const parado = (estado) => new Response('', { status: estado })
  const enElLogin = () => screen.queryByRole('button', { name: 'Entrar' })
  const LOTE = {
    id: 'a',
    nombre: 'Lote de prueba A',
    estado: 'activo',
    cuenta_corderos: true,
  }

  it.each([502, 503, 504])(
    'al abrir la app con un %i no va al login: deja reintentar',
    async (estado) => {
      pintarApp('/rebano', parado(estado), respuesta(200, USUARIO))

      expect(
        await screen.findByText('No se puede conectar con el servidor'),
      ).toBeInTheDocument()
      expect(enElLogin()).not.toBeInTheDocument()

      await userEvent.click(screen.getByRole('button', { name: 'Reintentar' }))
      expect(
        await screen.findByRole('heading', { level: 1, name: 'Rebaño' }),
      ).toBeInTheDocument()
    },
  )

  it('al cargar una lista muestra el error con "Reintentar", sin cerrar la sesión', async () => {
    pintarApp('/rebano/lotes', async (ruta) =>
      ruta === '/api/usuario' ? respuesta(200, USUARIO) : parado(502),
    )

    expect(
      await screen.findByRole('button', { name: 'Reintentar' }),
    ).toBeInTheDocument()
    expect(enElLogin()).not.toBeInTheDocument()
  })

  it('al guardar un conteo dice que no se puede conectar y conserva lo escrito', async () => {
    pintarApp('/rebano/conteo', async (ruta, { method }) => {
      if (method === 'POST') return parado(502)
      if (ruta === '/api/usuario') return respuesta(200, USUARIO)
      return respuesta(200, { data: ruta === '/api/lotes' ? [LOTE] : [] })
    })
    const campo = await screen.findByRole('textbox', { name: /^Adultos/ })
    await userEvent.type(campo, '5')

    await userEvent.click(
      screen.getByRole('button', { name: 'Guardar 1 lote' }),
    )

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'No se puede conectar con el servidor',
    )
    expect(campo).toHaveValue('5')
    expect(enElLogin()).not.toBeInTheDocument()
  })

  it('al cerrar sesión avisa y la sesión sigue abierta', async () => {
    pintarApp('/mas', respuesta(200, USUARIO), parado(503))

    await userEvent.click(
      await screen.findByRole('button', { name: 'Cerrar sesión' }),
    )

    expect(await screen.findByRole('alert')).toBeInTheDocument()
    expect(enElLogin()).not.toBeInTheDocument()
  })
})
