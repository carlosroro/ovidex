import { useState } from 'react'
import { Package } from 'lucide-react'
import Etiqueta from '../componentes/Etiqueta.jsx'
import Tarjeta from '../componentes/Tarjeta.jsx'
import { formatearValor } from '../utilidades/dinero.js'
import { textoDeOpcion } from './filtrarMateriales.js'
import { valorDeMaterial } from './valorMaterial.js'
import './TarjetaMaterial.css'

/*
 * Un material en la lista: enlace a su ficha con la miniatura de su foto
 * principal, el nombre, la categoría, la cantidad, la ubicación, el valor
 * total y, si hay que repararlo, una etiqueta de aviso.
 *
 * - opciones: { categorias, estados } de la API, para poner sus textos.
 * - estadoNavegacion: se pasa a la ficha (la búsqueda de la lista, para que
 *   su enlace "Almacén" vuelva a ella).
 */
function TarjetaMaterial({ material, opciones, estadoNavegacion }) {
  const valor = valorDeMaterial(material)
  const { cantidad } = material

  return (
    <Tarjeta
      to={`/almacen/material/${material.id}`}
      state={estadoNavegacion}
      className="tarjeta-material"
    >
      <Miniatura url={material.foto_principal?.url_miniatura} />
      <div className="tarjeta-material__datos">
        <p className="tarjeta-material__nombre">{material.nombre}</p>
        <p className="tarjeta-material__detalle">
          {textoDeOpcion(opciones.categorias, material.categoria)} · {cantidad}{' '}
          {cantidad === 1 ? 'unidad' : 'unidades'}
        </p>
        {material.ubicacion && (
          <p className="tarjeta-material__ubicacion">{material.ubicacion}</p>
        )}
        <p className="tarjeta-material__pie">
          {/* null es "no se sabe"; un valor de 0 sí se muestra (0,00 €) */}
          {valor === null ? (
            <span className="tarjeta-material__sin-precio">Sin precio</span>
          ) : (
            <span className="tarjeta-material__valor">
              {formatearValor(valor)}
            </span>
          )}
          {material.estado === 'para_reparar' && (
            <Etiqueta pequena variante="aviso">
              {textoDeOpcion(opciones.estados, material.estado)}
            </Etiqueta>
          )}
        </p>
      </div>
    </Tarjeta>
  )
}

/*
 * Miniatura decorativa (alt="": el nombre ya está al lado). Sin foto, o si no
 * se puede cargar, un icono. Se guarda QUÉ dirección ha fallado, y no solo
 * que ha fallado: si cambia la foto principal, se intenta con la nueva.
 */
function Miniatura({ url }) {
  const [fallida, setFallida] = useState(null)

  return (
    <div className="tarjeta-material__miniatura">
      {url && url !== fallida ? (
        <img src={url} alt="" loading="lazy" onError={() => setFallida(url)} />
      ) : (
        <Package size={28} aria-hidden="true" />
      )}
    </div>
  )
}

export default TarjetaMaterial
