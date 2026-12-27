import './TotalesConteo.css'

/*
 * Adultos, corderos y total, en tres columnas.
 * - totales: lo que devuelven totalesDe() o resumenDelDia().
 * Si no se contó ningún cordero pone "–": no es lo mismo que contar 0.
 */
function TotalesConteo({ totales }) {
  return (
    <dl className="totales-conteo">
      <div>
        <dt>Adultos</dt>
        <dd>{totales.adultos}</dd>
      </div>
      <div>
        <dt>Corderos</dt>
        <dd>
          {totales.corderosContados ? (
            totales.corderos
          ) : (
            <>
              <span aria-hidden="true">–</span>
              <span className="solo-lectores">sin contar</span>
            </>
          )}
        </dd>
      </div>
      <div>
        <dt>Total</dt>
        <dd>{totales.total}</dd>
      </div>
    </dl>
  )
}

export default TotalesConteo
