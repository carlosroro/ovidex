import { useCallback, useEffect, useRef, useState } from 'react'
import { useAlVolverALaApp } from './useAlVolverALaApp.js'

/*
 * Pide datos al servidor que dependen de algo que cambia (un periodo, un
 * día…). Para datos que usan varias pantallas están los "Provider".
 * - clave: texto que identifica lo que se pide ("2026-01-10"). Al cambiar, se
 *   vuelve a pedir. Con null no se pide nada.
 * - pedir(clave): función que devuelve la promesa. Tiene que ser siempre la
 *   misma (definida fuera del componente).
 *
 * Devuelve { datos, estado, recargar, reintentar }, con estado 'cargando',
 * 'listo' o 'error'.
 * - recargar: actualiza en segundo plano; si falla, deja lo que había. Se
 *   hace solo al volver a la app.
 * - reintentar: vuelve a "cargando".
 */
export function useConsulta(clave, pedir) {
  const [carga, setCarga] = useState({ clave: null, datos: null })
  // Número de la última petición: las respuestas de las anteriores se ignoran
  const ultima = useRef(0)

  const recargar = useCallback(async () => {
    if (clave === null) return

    const numero = ++ultima.current
    let nueva
    try {
      nueva = { clave, datos: await pedir(clave) }
    } catch {
      nueva = { clave, datos: null }
    }
    if (numero !== ultima.current) return

    setCarga((anterior) =>
      nueva.datos === null && anterior.clave === clave && anterior.datos
        ? anterior
        : nueva,
    )
  }, [clave, pedir])

  useEffect(() => {
    recargar()
  }, [recargar])
  useAlVolverALaApp(recargar)

  const reintentar = useCallback(() => {
    setCarga({ clave: null, datos: null })
    recargar()
  }, [recargar])

  // Lo cargado es de otra clave: todavía no ha llegado lo que se pide ahora
  const alDia = clave !== null && carga.clave === clave
  let estado = 'cargando'
  if (alDia) estado = carga.datos ? 'listo' : 'error'

  return { datos: alDia ? carga.datos : null, estado, recargar, reintentar }
}
