import { LoaderCircle, RefreshCw, X } from 'lucide-react'
import './EstadoSubida.css'

/*
 * Capa sobre la vista previa de una foto que se está subiendo:
 * - pendiente o subiendo: "En cola…" / "Subiendo…";
 * - error: el motivo y los botones "Reintentar" y "Quitar".
 * La comparten los huecos de cara y costado y la galería.
 */
function EstadoSubida({ subida, alReintentar, alQuitar }) {
  if (subida.estado === 'error') {
    return (
      <div className="estado-subida estado-subida--error" role="alert">
        <p className="estado-subida__mensaje">{subida.mensaje}</p>
        <div className="estado-subida__acciones">
          <button
            type="button"
            className="estado-subida__boton"
            onClick={() => alReintentar(subida.id)}
          >
            <RefreshCw size={16} aria-hidden="true" />
            Reintentar
          </button>
          <button
            type="button"
            className="estado-subida__boton"
            aria-label="Quitar esta foto"
            onClick={() => alQuitar(subida.id)}
          >
            <X size={16} aria-hidden="true" />
            Quitar
          </button>
        </div>
      </div>
    )
  }

  return (
    <div className="estado-subida" role="status">
      <LoaderCircle
        className="estado-subida__giro"
        size={22}
        aria-hidden="true"
      />
      <span>{subida.estado === 'subiendo' ? 'Subiendo…' : 'En cola…'}</span>
    </div>
  )
}

export default EstadoSubida
