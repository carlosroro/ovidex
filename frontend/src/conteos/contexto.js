import { createContext, useContext } from 'react'

/*
 * Contexto del conteo diario: lo rellena <ConteosProvider> y lo lee la
 * pantalla de conteo con useConteos(). Se exporta también para que las
 * pruebas puedan dar un valor falso sin llamar a la API.
 *
 * Valor:
 * - dia: hoy, "AAAA-MM-DD", según el móvil.
 * - vigentes: Map de id del lote → conteo guardado que vale hoy.
 * - estado: 'inicial' | 'cargando' | 'listo' | 'error', como en el censo.
 * - recargar(): vuelve a pedir los conteos de hoy, sin tocar el borrador.
 * - borrador: { [id del lote]: entrada } con lo contado sin guardar (ver
 *   borrador.js). Solo están los lotes nuevos o cambiados.
 * - errores: { [id del lote]: mensaje } del último guardado.
 * - guardando: true mientras se guarda.
 * - cambiar(loteId, { adultos } o { corderos }): apunta un número.
 * - descartar(loteId): olvida lo escrito sin guardar en ese lote.
 * - guardar({ esperados, lotesPrevistos }): guarda todo el borrador.
 *   esperados(loteId) da los adultos del censo que se están viendo.
 *   Devuelve una lista con { loteId, enviado, vigente, valeOtro } de cada
 *   lote guardado, o null si hay errores en algún lote (están en
 *   "errores"). Si falla la conexión o el servidor lanza el ErrorApi, y el
 *   borrador se conserva para reintentarlo.
 */
export const ConteosContext = createContext(null)

export function useConteos() {
  const conteos = useContext(ConteosContext)

  if (!conteos) {
    throw new Error('useConteos() debe usarse dentro de <ConteosProvider>')
  }

  return conteos
}
