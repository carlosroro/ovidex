import { useState } from 'react'
import { fireEvent, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { fotoDePrueba } from '../pruebas/fotos.js'
import VisorFotos from './VisorFotos.jsx'

// En el orden del visor: cara, costado y galería
const CARA = fotoDePrueba({
  id: 'cara',
  tipo: 'cara',
  tomada_el: '2026-05-10T10:00:00+00:00',
})
const COSTADO = fotoDePrueba({
  id: 'costado',
  tipo: 'costado',
  tomada_el: '2026-05-11T10:00:00+00:00',
})
const GALERIA = fotoDePrueba({
  id: 'galeria',
  tipo: 'galeria',
  tomada_el: '2026-11-15T10:00:00+00:00',
  autor: { id: 'u2', nombre: 'Usuario de Prueba Dos' },
})
const FOTOS = [CARA, COSTADO, GALERIA]

/*
 * Pantalla de prueba: un botón abre el visor en una foto y guarda la
 * posición, como hará la ficha.
 */
function ConVisor({
  fotos = FOTOS,
  inicial = 0,
  alSustituir,
  alBorrar,
  principal,
}) {
  const [indice, setIndice] = useState(null)
  return (
    <>
      <button type="button" onClick={() => setIndice(inicial)}>
        Abrir visor
      </button>
      <VisorFotos
        fotos={fotos}
        indice={indice}
        alCambiarIndice={setIndice}
        alCerrar={() => setIndice(null)}
        alSustituir={alSustituir ?? vi.fn()}
        alBorrar={alBorrar ?? vi.fn()}
        principal={principal}
      />
    </>
  )
}

async function abrir(usuario, props) {
  const resultado = render(<ConVisor {...props} />)
  await usuario.click(screen.getByRole('button', { name: 'Abrir visor' }))
  return resultado
}

const imagen = () => screen.getByRole('img')
const visor = () => screen.getByRole('dialog', { name: 'Visor de fotos' })

describe('VisorFotos', () => {
  it('muestra la foto en grande con su tipo, fecha y autor', async () => {
    const usuario = userEvent.setup()
    await abrir(usuario, { inicial: 2 })

    expect(visor()).toBeVisible()
    expect(imagen()).toHaveAttribute('src', '/api/fotos/galeria')
    expect(imagen()).toHaveAttribute('alt', 'Foto de galería del 15/11/2026')
    expect(screen.getByText('Galería')).toBeInTheDocument()
    expect(
      screen.getByText('15/11/2026 · Usuario de Prueba Dos'),
    ).toBeInTheDocument()
    expect(screen.getByText('3 de 3')).toBeInTheDocument()
  })

  it('sin autor (usuario borrado) muestra solo la fecha', async () => {
    const usuario = userEvent.setup()
    await abrir(usuario, { fotos: [{ ...CARA, autor: null }] })

    expect(screen.getByText('10/05/2026')).toBeInTheDocument()
  })

  it('pasa a la siguiente y a la anterior con los botones', async () => {
    const usuario = userEvent.setup()
    await abrir(usuario)

    expect(screen.getByRole('button', { name: 'Foto anterior' })).toBeDisabled()
    await usuario.click(screen.getByRole('button', { name: 'Foto siguiente' }))
    expect(imagen()).toHaveAttribute('src', '/api/fotos/costado')

    await usuario.click(screen.getByRole('button', { name: 'Foto siguiente' }))
    expect(imagen()).toHaveAttribute('src', '/api/fotos/galeria')
    expect(
      screen.getByRole('button', { name: 'Foto siguiente' }),
    ).toBeDisabled()

    await usuario.click(screen.getByRole('button', { name: 'Foto anterior' }))
    expect(imagen()).toHaveAttribute('src', '/api/fotos/costado')
  })

  it('se navega con las flechas del teclado', async () => {
    const usuario = userEvent.setup()
    await abrir(usuario)
    // El navegador lleva el foco dentro del visor al abrirlo; la versión
    // simulada de showModal() de las pruebas no lo hace
    screen.getByRole('button', { name: 'Cerrar' }).focus()

    await usuario.keyboard('{ArrowRight}')
    expect(imagen()).toHaveAttribute('src', '/api/fotos/costado')

    await usuario.keyboard('{ArrowLeft}')
    expect(imagen()).toHaveAttribute('src', '/api/fotos/cara')
  })

  it('se navega deslizando el dedo', async () => {
    const usuario = userEvent.setup()
    await abrir(usuario)
    const escenario = imagen().parentElement

    // Dedo hacia la izquierda: siguiente
    fireEvent.pointerDown(escenario, { clientX: 300 })
    fireEvent.pointerUp(escenario, { clientX: 150 })
    expect(imagen()).toHaveAttribute('src', '/api/fotos/costado')

    // Un movimiento pequeño no cambia de foto
    fireEvent.pointerDown(escenario, { clientX: 300 })
    fireEvent.pointerUp(escenario, { clientX: 280 })
    expect(imagen()).toHaveAttribute('src', '/api/fotos/costado')

    // Dedo hacia la derecha: anterior
    fireEvent.pointerDown(escenario, { clientX: 100 })
    fireEvent.pointerUp(escenario, { clientX: 250 })
    expect(imagen()).toHaveAttribute('src', '/api/fotos/cara')
  })

  it('se cierra con "Cerrar" y el foco vuelve a lo que se pulsó', async () => {
    const usuario = userEvent.setup()
    await abrir(usuario)

    await usuario.click(screen.getByRole('button', { name: 'Cerrar' }))

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Abrir visor' })).toHaveFocus()
  })

  it('se cierra con la tecla Escape', async () => {
    const usuario = userEvent.setup()
    await abrir(usuario)

    // En el navegador, Escape lanza el evento "cancel" del <dialog>
    fireEvent(visor(), new Event('cancel', { cancelable: true }))

    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Abrir visor' })).toHaveFocus()
  })

  it('la cara y el costado se sustituyen, no se borran', async () => {
    const usuario = userEvent.setup()
    const alSustituir = vi.fn()
    await abrir(usuario, { alSustituir })

    expect(screen.queryByRole('button', { name: 'Borrar' })).toBeNull()
    await usuario.click(screen.getByRole('button', { name: 'Sustituir' }))
    expect(
      screen.getByRole('dialog', { name: 'Sustituir la foto de cara' }),
    ).toBeVisible()

    const nueva = new File(['x'], 'nueva.jpg', { type: 'image/jpeg' })
    await usuario.upload(screen.getByTestId('campo-camara'), nueva)

    expect(alSustituir).toHaveBeenCalledWith('cara', [nueva])
  })

  it('las fotos de la galería se borran después de confirmar', async () => {
    const usuario = userEvent.setup()
    const alBorrar = vi.fn().mockResolvedValue()
    await abrir(usuario, { inicial: 2, alBorrar })

    expect(screen.queryByRole('button', { name: 'Sustituir' })).toBeNull()
    await usuario.click(screen.getByRole('button', { name: 'Borrar' }))

    expect(
      screen.getByText('¿Borrar esta foto? No se puede deshacer.'),
    ).toBeInTheDocument()
    expect(alBorrar).not.toHaveBeenCalled()

    await usuario.click(screen.getByRole('button', { name: 'Borrar' }))

    expect(alBorrar).toHaveBeenCalledWith(GALERIA)
  })

  it('al cancelar no se borra nada', async () => {
    const usuario = userEvent.setup()
    const alBorrar = vi.fn()
    await abrir(usuario, { inicial: 2, alBorrar })

    await usuario.click(screen.getByRole('button', { name: 'Borrar' }))
    await usuario.click(screen.getByRole('button', { name: 'Cancelar' }))

    expect(alBorrar).not.toHaveBeenCalled()
    expect(
      screen.queryByText('¿Borrar esta foto? No se puede deshacer.'),
    ).not.toBeInTheDocument()
    expect(imagen()).toHaveAttribute('src', '/api/fotos/galeria')
  })

  it('si no se puede borrar, avisa y la foto sigue', async () => {
    const usuario = userEvent.setup()
    const alBorrar = vi.fn().mockRejectedValue(new Error('sin conexión'))
    await abrir(usuario, { inicial: 2, alBorrar })

    await usuario.click(screen.getByRole('button', { name: 'Borrar' }))
    await usuario.click(screen.getByRole('button', { name: 'Borrar' }))

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'No se ha podido borrar la foto',
    )
    expect(imagen()).toHaveAttribute('src', '/api/fotos/galeria')
  })

  it('si se borra la última foto, muestra la anterior; si no queda ninguna, se cierra', async () => {
    const usuario = userEvent.setup()
    const { rerender } = await abrir(usuario, { inicial: 2 })

    // La ficha recargada ya no trae la foto de galería
    rerender(<ConVisor fotos={[CARA, COSTADO]} inicial={2} />)
    expect(imagen()).toHaveAttribute('src', '/api/fotos/costado')
    expect(screen.getByText('2 de 2')).toBeInTheDocument()

    rerender(<ConVisor fotos={[]} inicial={2} />)
    expect(screen.queryByRole('dialog')).not.toBeInTheDocument()
  })
})

describe('VisorFotos: foto principal', () => {
  const OTRA = fotoDePrueba({ id: 'otra', tipo: 'galeria' })
  const boton = (name) => screen.getByRole('button', { name })

  it('sin "principal" (los animales) no se ofrece', async () => {
    const usuario = userEvent.setup()
    await abrir(usuario, { inicial: 2 })

    expect(screen.queryByRole('button', { name: /principal/ })).toBeNull()
  })

  it('la elige, y en la que ya lo es solo lo indica', async () => {
    const usuario = userEvent.setup()
    const alElegir = vi.fn().mockResolvedValue()
    await abrir(usuario, {
      fotos: [GALERIA, OTRA],
      principal: { id: 'galeria', alElegir },
    })

    await usuario.click(boton('Es la foto principal'))
    expect(alElegir).not.toHaveBeenCalled()

    await usuario.click(boton('Foto siguiente'))
    await usuario.click(boton('Usar como principal'))
    expect(alElegir).toHaveBeenCalledWith(OTRA)
  })

  it('si no se puede, avisa y se puede repetir', async () => {
    const usuario = userEvent.setup()
    const alElegir = vi.fn().mockRejectedValue(new Error('sin conexión'))
    await abrir(usuario, {
      fotos: [OTRA],
      principal: { id: 'galeria', alElegir },
    })
    await usuario.click(boton('Usar como principal'))

    expect(await screen.findByRole('alert')).toHaveTextContent(
      'No se ha podido cambiar la foto principal',
    )
    expect(boton('Usar como principal')).toBeInTheDocument()
  })
})
