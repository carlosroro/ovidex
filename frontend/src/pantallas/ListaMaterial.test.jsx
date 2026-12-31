import { act, fireEvent, render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider, useLocation } from 'react-router'
import { describe, expect, it, vi } from 'vitest'
import { MaterialContext } from '../material/contexto.js'
import { fotoDePrueba } from '../pruebas/fotos.js'
import { materialDePrueba, OPCIONES_DE_PRUEBA } from '../pruebas/materiales.js'
import ListaMaterial from './ListaMaterial.jsx'

// Ya ordenados por nombre, como los da MaterialProvider.
// En uso: comederos 100,00 + 50,50; bebederos 20,00; otros, sin precio
const MATERIALES = [
  materialDePrueba({
    id: 'bebedero',
    nombre: 'Bebedero de prueba',
    categoria: 'bebederos',
    ubicacion: 'Nave de prueba 1',
    estado: 'para_reparar',
    precio_unitario: '20.000000',
  }),
  materialDePrueba({
    id: 'comedero-a',
    nombre: 'Comedero de prueba A',
    categoria: 'comederos',
    cantidad: 10,
    ubicacion: 'Nave de prueba 1',
    precio_unitario: '10.000000',
  }),
  materialDePrueba({
    id: 'comedero-b',
    nombre: 'Comedero de prueba B',
    categoria: 'comederos',
    ubicacion: 'Nave de prueba 2',
    precio_unitario: '50.500000',
  }),
  materialDePrueba({
    id: 'viejo',
    nombre: 'Comedero de prueba viejo',
    categoria: 'comederos',
    precio_unitario: '900.000000',
    archivado: true,
  }),
  materialDePrueba({ id: 'mesa', nombre: 'Mesa de prueba' }),
]

function Ficha() {
  return <p>Ficha con «{useLocation().state?.busquedaMaterial}»</p>
}

function pintar({ direccion = '/almacen', ...cambios } = {}) {
  const router = createMemoryRouter(
    [
      { path: '/almacen', element: <ListaMaterial /> },
      { path: '/almacen/material/:id', element: <Ficha /> },
    ],
    { initialEntries: [direccion] },
  )
  const contexto = {
    materiales: MATERIALES,
    estado: 'listo',
    opciones: OPCIONES_DE_PRUEBA,
    estadoOpciones: 'listo',
    recargar: vi.fn(),
    guardarEnMaterial: vi.fn(),
    ...cambios,
  }
  const arbol = (valor) => (
    <MaterialContext value={valor}>
      <RouterProvider router={router} />
    </MaterialContext>
  )
  const { rerender } = render(arbol(contexto))

  return {
    router,
    contexto,
    cambiar: (nuevos) => rerender(arbol({ ...contexto, ...nuevos })),
  }
}

// Los importes llevan un espacio fijo antes del €; aquí se compara con uno normal
const texto = (elemento) => elemento.textContent.replace(/\u00a0/g, ' ')

const tarjetas = () =>
  screen
    .queryAllByRole('link')
    .filter((enlace) =>
      /^\/almacen\/material\/(?!nuevo$)/.test(enlace.getAttribute('href')),
    )
const ids = () =>
  tarjetas().map((enlace) => enlace.getAttribute('href').split('/').at(-1))
const campo = (nombre) => screen.getByRole('combobox', { name: nombre })
const buscador = () => screen.getByRole('textbox', { name: /Buscar material/ })
const total = (etiqueta) => texto(screen.getByText(etiqueta).nextSibling)

/* Filas de "Valor por categoría": ["Comederos 150,50 €", …] */
async function abrirCategorias() {
  const resumen = screen.getByText('Valor por categoría')
  await userEvent.click(resumen)
  return within(resumen.closest('details'))
    .getAllByRole('listitem')
    .map((fila) =>
      [...fila.querySelectorAll('p')]
        .map((parrafo) => texto(parrafo))
        .join(' '),
    )
}

describe('ListaMaterial: la lista', () => {
  it('muestra los que están en uso, en orden, y los pide al entrar', () => {
    const { contexto } = pintar()

    expect(ids()).toEqual(['bebedero', 'comedero-a', 'comedero-b', 'mesa'])
    expect(screen.getByRole('status')).toHaveTextContent('4 materiales')
    expect(
      screen.getByRole('link', { name: 'Nuevo material' }),
    ).toHaveAttribute('href', '/almacen/material/nuevo')
    expect(contexto.recargar).toHaveBeenCalledTimes(1)
  })

  it('cada tarjeta lleva sus datos con los textos de la API', () => {
    pintar()
    const [bebedero, comedero, , mesa] = tarjetas()

    expect(texto(bebedero)).toBe(
      'Bebedero de pruebaBebederos · 1 unidadNave de prueba 120,00 €Para reparar',
    )
    expect(texto(comedero)).toBe(
      'Comedero de prueba AComederos · 10 unidadesNave de prueba 1100,00 €',
    )
    expect(texto(mesa)).toBe('Mesa de pruebaOtros · 1 unidadSin precio')
  })

  it('un precio de 0 no es "Sin precio"', () => {
    pintar({ materiales: [materialDePrueba({ precio_unitario: '0.000000' })] })

    expect(texto(tarjetas()[0])).toContain('0,00 €')
    expect(screen.queryByText(/sin precio/i)).not.toBeInTheDocument()
  })

  it('muestra la miniatura, y un icono si no hay foto o no carga', () => {
    const foto = fotoDePrueba()
    const conFoto = materialDePrueba({ foto_principal: foto })
    const { cambiar } = pintar({ materiales: [conFoto, materialDePrueba()] })
    const [primera, segunda] = tarjetas()

    const imagen = primera.querySelector('img')
    expect(imagen).toHaveAttribute('src', foto.url_miniatura)
    expect(segunda.querySelector('img')).toBeNull()

    fireEvent.error(imagen)
    expect(primera.querySelector('img')).toBeNull()

    // Con otra foto principal se vuelve a intentar
    const otra = fotoDePrueba()
    cambiar({ materiales: [{ ...conFoto, foto_principal: otra }] })
    expect(tarjetas()[0].querySelector('img')).toHaveAttribute(
      'src',
      otra.url_miniatura,
    )
  })
})

describe('ListaMaterial: búsqueda y filtros', () => {
  it('combina la categoría y la ubicación, y las guarda en la dirección', async () => {
    const { router } = pintar()

    await userEvent.selectOptions(campo('Categoría'), 'Comederos')
    expect(ids()).toEqual(['comedero-a', 'comedero-b'])

    await userEvent.selectOptions(campo('Ubicación'), 'Nave de prueba 1')
    expect(ids()).toEqual(['comedero-a'])

    const parametros = new URLSearchParams(router.state.location.search)
    expect(Object.fromEntries(parametros)).toEqual({
      categoria: 'comederos',
      ubicacion: 'Nave de prueba 1',
    })
  })

  it('filtra por estado y busca por nombre sin distinguir mayúsculas', async () => {
    pintar()

    await userEvent.selectOptions(campo('Estado'), 'Para reparar')
    expect(ids()).toEqual(['bebedero'])

    await userEvent.selectOptions(campo('Estado'), 'Todos')
    await userEvent.type(buscador(), 'PRUEBA b')
    expect(ids()).toEqual(['comedero-b'])
  })

  it('al volver de una ficha conserva la búsqueda y los filtros', async () => {
    const { router } = pintar()
    await userEvent.type(buscador(), 'comedero')
    await userEvent.selectOptions(campo('Ubicación'), 'Nave de prueba 2')

    await userEvent.click(tarjetas()[0])
    expect(screen.getByText(/Ficha con/)).toHaveTextContent('buscar=comedero')

    await act(() => router.navigate(-1))
    expect(buscador()).toHaveValue('comedero')
    expect(campo('Ubicación')).toHaveValue('Nave de prueba 2')
    expect(ids()).toEqual(['comedero-b'])
  })

  it('una categoría nueva de la API sale en el filtro y en la tarjeta', async () => {
    pintar({
      materiales: [
        ...MATERIALES,
        materialDePrueba({ id: 'nuevo-tipo', categoria: 'inventada' }),
      ],
    })

    await userEvent.selectOptions(campo('Categoría'), 'Categoría inventada')

    expect(ids()).toEqual(['nuevo-tipo'])
    expect(tarjetas()[0]).toHaveTextContent('Categoría inventada · 1 unidad')
  })

  it('un valor desconocido en la dirección es como no tener filtro', () => {
    pintar({
      direccion:
        '/almacen?categoria=nada&estado=nada&ubicacion=nada&mostrar=nada',
    })

    expect(ids()).toHaveLength(4)
    expect(campo('Categoría')).toHaveValue('')
    expect(screen.getByText('Valor del inventario')).toBeInTheDocument()
  })

  it('una ubicación con otras mayúsculas en la dirección vale igual', () => {
    pintar({ direccion: '/almacen?ubicacion=NAVE%20de%20prueba%202' })

    expect(ids()).toEqual(['comedero-b'])
    expect(campo('Ubicación')).toHaveValue('Nave de prueba 2')
  })

  it('sin resultados, "Quitar filtros" los quita y no pierde el foco', async () => {
    const { router } = pintar({ direccion: '/almacen?buscar=xyz&estado=nuevo' })
    expect(screen.getByText('Ningún material coincide')).toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('button', { name: 'Quitar filtros' }),
    )

    expect(router.state.location.search).toBe('')
    expect(ids()).toHaveLength(4)
    expect(screen.getByRole('heading', { name: 'Inventario' })).toHaveFocus()
  })
})

describe('ListaMaterial: el valor', () => {
  it('sin filtros es el del inventario, sin los archivados', async () => {
    pintar()

    expect(total('Valor del inventario')).toBe('170,50 €')
    expect(await abrirCategorias()).toEqual([
      'Comederos 150,50 €',
      'Bebederos 20,00 €',
      'Otros 1 sin precio 0,00 €',
    ])
    expect(screen.getAllByText('1 sin precio')).toHaveLength(2)
  })

  it('con un filtro es el de lo mostrado, también por categoría', async () => {
    pintar()
    await userEvent.selectOptions(campo('Categoría'), 'Bebederos')

    expect(total('Valor de lo mostrado')).toBe('20,00 €')
    expect(screen.queryByText('Valor del inventario')).not.toBeInTheDocument()
    expect(screen.queryByText(/sin precio/)).not.toBeInTheDocument()
    expect(await abrirCategorias()).toEqual(['Bebederos 20,00 €'])
  })

  it('con una búsqueda es el de lo mostrado, y al borrarla vuelve', async () => {
    pintar()
    await userEvent.type(buscador(), 'prueba b')
    expect(total('Valor de lo mostrado')).toBe('50,50 €')

    await userEvent.click(
      screen.getByRole('button', { name: 'Borrar búsqueda' }),
    )
    expect(total('Valor del inventario')).toBe('170,50 €')
  })

  it.each(['/almacen', '/almacen?categoria=comederos'])(
    'viendo los archivados desde %s no hay importe total',
    async (direccion) => {
      pintar({ direccion })
      await userEvent.selectOptions(campo('Mostrar'), 'Archivados')

      expect(ids()).toEqual(['viejo'])
      expect(
        screen.getByText('Los archivados no cuentan en el valor'),
      ).toBeInTheDocument()
      expect(screen.queryByText(/^Valor/)).not.toBeInTheDocument()
    },
  )

  it('al archivar un material, el total baja sin recargar', () => {
    const { cambiar } = pintar()

    cambiar({
      materiales: MATERIALES.map((material) =>
        material.id === 'comedero-b'
          ? { ...material, archivado: true }
          : material,
      ),
    })

    expect(total('Valor del inventario')).toBe('120,00 €')
  })
})

describe('ListaMaterial: carga, error y vacío', () => {
  it.each([
    ['inicial', 'cargando'],
    ['cargando', 'cargando'],
    // La lista ha llegado antes que las categorías: aún no se pinta
    ['listo', 'cargando'],
    // Al reintentar, la lista se está pidiendo otra vez
    ['cargando', 'error'],
  ])('lista %s y opciones %s: cargando', (estado, estadoOpciones) => {
    pintar({ estado, estadoOpciones })

    expect(screen.getByRole('status')).toHaveTextContent(
      'Cargando el material…',
    )
    expect(tarjetas()).toHaveLength(0)
    expect(screen.queryByRole('alert')).not.toBeInTheDocument()
  })

  it.each([
    ['error', 'error'],
    ['error', 'listo'],
    ['listo', 'error'],
  ])(
    'lista %s y opciones %s: aviso y Reintentar',
    async (estado, estadoOpciones) => {
      const { contexto } = pintar({ estado, estadoOpciones })
      expect(screen.getByRole('alert')).toHaveTextContent(
        'No se puede cargar el material',
      )

      await userEvent.click(screen.getByRole('button', { name: 'Reintentar' }))
      expect(contexto.recargar).toHaveBeenCalledTimes(2)
    },
  )

  it('sin material, invita a añadir el primero', () => {
    pintar({ materiales: [] })

    expect(screen.getByText('Todavía no hay material')).toBeInTheDocument()
    expect(
      screen.getByRole('link', { name: 'Nuevo material' }),
    ).toBeInTheDocument()
    expect(screen.queryByText('Valor del inventario')).not.toBeInTheDocument()
  })

  it('distingue "no hay archivados" de "todo está archivado"', async () => {
    const enUso = materialDePrueba()
    const { cambiar } = pintar({
      materiales: [enUso],
      direccion: '/almacen?mostrar=archivados',
    })
    expect(screen.getByText('No hay material archivado')).toBeInTheDocument()

    await userEvent.click(
      screen.getByRole('button', { name: 'Quitar filtros' }),
    )
    cambiar({ materiales: [{ ...enUso, archivado: true }] })
    expect(screen.getByText('No hay material en uso')).toBeInTheDocument()
  })
})
