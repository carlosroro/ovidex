import { useEffect } from 'react'

/*
 * Llama a "accion" cada vez que la app vuelve a verse: al desbloquear el
 * móvil o al volver de otra aplicación o pestaña. Sirve para actualizar los
 * datos que otra persona puede haber cambiado mientras tanto.
 */
export function useAlVolverALaApp(accion) {
  useEffect(() => {
    function alCambiar() {
      if (document.visibilityState === 'visible') accion()
    }

    document.addEventListener('visibilitychange', alCambiar)
    return () => document.removeEventListener('visibilitychange', alCambiar)
  }, [accion])
}
