import { useState } from 'react'
import { Plus } from 'lucide-react'
import EstadoSubida from './EstadoSubida.jsx'
import { descripcionFoto } from './fotosAnimal.js'
import SelectorFoto from './SelectorFoto.jsx'
import './GaleriaFotos.css'

/*
 * Galería de la ficha: título con el número de fotos, botón "+ Añadir foto"
 * (se pueden elegir varias) y cuadrícula de miniaturas.
 * - fotos: fotos de la galería, la más reciente primero.
 * - subidas: fotos de la galería que se están subiendo (van al principio).
 * - progreso: { actual, total } para "Subiendo 2 de 5", o null.
 * - alElegir(archivos), alAbrir(foto), alReintentar(id), alQuitar(id).
 */
function GaleriaFotos({
  fotos,
  subidas,
  progreso,
  alElegir,
  alAbrir,
  alReintentar,
  alQuitar,
}) {
  const [eligiendo, setEligiendo] = useState(false)
  const vacia = fotos.length === 0 && subidas.length === 0

  return (
    <section className="galeria-fotos" aria-labelledby="galeria-titulo">
      <div className="galeria-fotos__cabecera">
        <h2 id="galeria-titulo">Galería ({fotos.length})</h2>
        <button
          type="button"
          className="galeria-fotos__anadir"
          onClick={() => setEligiendo(true)}
        >
          <Plus size={20} aria-hidden="true" />
          Añadir foto
        </button>
      </div>

      {progreso && subidas.length > 0 && (
        <p className="galeria-fotos__progreso" role="status">
          Subiendo {progreso.actual} de {progreso.total}
        </p>
      )}

      {vacia ? (
        <p className="galeria-fotos__vacia">
          Todavía no hay fotos en la galería
        </p>
      ) : (
        <ul className="galeria-fotos__cuadricula">
          {subidas.map((subida) => (
            <li key={subida.id} className="galeria-fotos__celda">
              <img
                className="galeria-fotos__imagen"
                src={subida.vistaPrevia}
                alt=""
              />
              <EstadoSubida
                subida={subida}
                alReintentar={alReintentar}
                alQuitar={alQuitar}
              />
            </li>
          ))}
          {fotos.map((foto) => (
            <li key={foto.id} className="galeria-fotos__celda">
              <button
                type="button"
                className="galeria-fotos__foto"
                aria-label={`Ver ${descripcionFoto(foto).toLowerCase()}`}
                onClick={() => alAbrir(foto)}
              >
                <img
                  className="galeria-fotos__imagen"
                  src={foto.url_miniatura}
                  alt=""
                  loading="lazy"
                />
              </button>
            </li>
          ))}
        </ul>
      )}

      <SelectorFoto
        abierto={eligiendo}
        alCerrar={() => setEligiendo(false)}
        titulo="Añadir a la galería"
        multiple
        alElegir={alElegir}
      />
    </section>
  )
}

export default GaleriaFotos
