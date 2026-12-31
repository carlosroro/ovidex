import PestanasEnlaces from './PestanasEnlaces.jsx'

const PESTANAS = [
  { to: '/rebano', texto: 'Animales' },
  { to: '/rebano/lotes', texto: 'Lotes' },
]

/* Pestañas de la sección Rebaño: "Animales" y "Lotes". */
function PestanasRebano() {
  return <PestanasEnlaces etiqueta="Secciones del rebaño" pestanas={PESTANAS} />
}

export default PestanasRebano
