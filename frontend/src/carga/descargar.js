/*
 * Descarga en el navegador un archivo generado en la propia app (la
 * plantilla), sin pasar por el servidor: se crea una dirección temporal para
 * los bytes y se pulsa un enlace invisible con el nombre del archivo.
 *
 * Está aparte para poder sustituirlo en las pruebas (el navegador simulado
 * no descarga nada).
 */
export function descargarArchivo(bytes, nombre, tipo) {
  const url = URL.createObjectURL(new Blob([bytes], { type: tipo }))
  const enlace = document.createElement('a')
  enlace.href = url
  enlace.download = nombre
  document.body.append(enlace)
  enlace.click()
  enlace.remove()
  // Se libera cuando el navegador ya ha empezado la descarga
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}
