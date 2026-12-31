import PestanasEnlaces from './PestanasEnlaces.jsx'

const PESTANAS = [
  { to: '/almacen', texto: 'Material' },
  { to: '/almacen/alimentacion', texto: 'Alimentación' },
]

/* Pestañas de la sección Almacén: "Material" y "Alimentación". */
function PestanasAlmacen() {
  return (
    <PestanasEnlaces etiqueta="Secciones del almacén" pestanas={PESTANAS} />
  )
}

export default PestanasAlmacen
