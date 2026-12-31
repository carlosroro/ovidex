# Mejoras pendientes

Mejoras que no forman parte de ningún cambio en curso. Están aquí, y no en `openspec/changes/`, para que no se archiven con el cambio en el que se detectaron.

Cómo usar este archivo:

- Cada mejora dice qué falta, por qué importa y qué hay hoy.
- Al empezar una, se crea su cambio de OpenSpec y se quita de aquí cuando esté archivado.
- Este archivo se sube al repositorio: describe las mejoras de forma genérica, sin datos reales de la explotación.

## Comprobar en el servidor que las fotos no traen metadatos ni GPS

Afecta a las fotos de **animales y material**. Detectada en el cambio `material`.

- **Hoy**: los metadatos los quita solo el navegador, al redibujar la foto antes de subirla (`prepararFoto()`, en `frontend/src/utilidades/imagen.js`). El servidor comprueba que es un JPEG, su peso y sus dimensiones, pero no si trae metadatos.
- **Por qué importa**: si un fallo del navegador, una versión antigua de la app o una petición hecha por otro medio enviara la foto original, se guardaría con la ubicación de la explotación sin que nadie se diera cuenta.
- **Qué falta**: que el servidor lo compruebe tanto en la foto como en la miniatura. Las reglas de los archivos están en `SubirFotoRequest`, que ya comparten animales y material.
- **Por decidir**: si se rechaza la foto (422) o se limpia al guardarla, qué bloques se consideran metadatos (EXIF, XMP, IPTC…), y si se revisan las fotos ya guardadas.
