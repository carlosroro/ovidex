import { useMemo } from 'react'
import { ChevronDown } from 'lucide-react'
import Tarjeta from '../componentes/Tarjeta.jsx'
import { formatearValor } from '../utilidades/dinero.js'
import { calcularInventario } from './valorMaterial.js'
import './ValorInventario.css'

/*
 * Valor total del material y, en un desplegable, el de cada categoría.
 *
 * - materiales: los que se ven en la lista. Sin filtros son todos los que
 *   están en uso, así que el mismo cálculo sirve para los dos casos.
 * - filtrado: hay búsqueda o filtros. Solo cambia la etiqueta.
 * - archivados: se están viendo los archivados, que nunca cuentan. En vez de
 *   un importe, se explica por qué no lo hay.
 *
 * El desplegable es <details>, del propio navegador: se abre con el teclado y
 * el lector de pantalla dice si está abierto, sin código extra.
 */
function ValorInventario({ materiales, categorias, filtrado, archivados }) {
  const inventario = useMemo(
    () => calcularInventario(materiales, categorias),
    [materiales, categorias],
  )

  if (archivados) {
    return (
      <Tarjeta>
        <p className="valor-inventario__etiqueta">
          Los archivados no cuentan en el valor
        </p>
      </Tarjeta>
    )
  }

  return (
    <Tarjeta className="valor-inventario">
      <p className="valor-inventario__etiqueta">
        {filtrado ? 'Valor de lo mostrado' : 'Valor del inventario'}
      </p>
      <p className="valor-inventario__total">
        {formatearValor(inventario.total)}
      </p>
      {inventario.sinPrecio > 0 && (
        <p className="valor-inventario__sin-precio">
          {inventario.sinPrecio} sin precio
        </p>
      )}

      {inventario.categorias.length > 0 && (
        <details className="valor-inventario__desplegable">
          <summary className="valor-inventario__resumen">
            Valor por categoría
            <ChevronDown
              className="valor-inventario__flecha"
              size={22}
              aria-hidden="true"
            />
          </summary>
          <ul className="valor-inventario__categorias">
            {inventario.categorias.map((categoria) => (
              <li key={categoria.valor} className="valor-inventario__categoria">
                <div>
                  <p className="valor-inventario__nombre">{categoria.texto}</p>
                  {categoria.sinPrecio > 0 && (
                    <p className="valor-inventario__sin-precio">
                      {categoria.sinPrecio} sin precio
                    </p>
                  )}
                </div>
                <p className="valor-inventario__importe">
                  {formatearValor(categoria.total)}
                </p>
              </li>
            ))}
          </ul>
        </details>
      )}
    </Tarjeta>
  )
}

export default ValorInventario
