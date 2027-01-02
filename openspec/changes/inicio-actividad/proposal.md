## Why

Inicio está vacío: al abrir la app no se ve ni cuántos animales hay, ni si se ha contado hoy, ni qué ha hecho la otra persona. Es la última pieza de la fase 1. Además, algunas acciones (editar un animal o un lote, corregir una baja, borrar una foto de un animal) no dejan hoy rastro de qué cambió, y lo que no se guarde ahora no se podrá recuperar después.

## What Changes

- **Registro de actividad**: una tabla nueva guarda una entrada por operación, con quién, qué, cuándo y a qué ficha se refiere. La entrada se guarda en la misma transacción que la operación: o se guardan las dos o ninguna. Un reenvío no crea otra.
- **Datos, no frases**: se guardan el tipo, las referencias y los datos mínimos. El texto lo escribe la app al mostrarla, así que se puede cambiar sin tocar lo guardado.
- **Una operación, una entrada**: cargar un archivo de Excel, mover muchos animales, contar varios lotes o subir varias fotos en la misma visita ocupan una sola línea.
- **Ediciones con detalle**: al editar un animal o un lote, o al corregir una baja, se guarda cada campo cambiado con su valor anterior y el nuevo. De las notas y del detalle de una baja solo se dice que cambiaron.
- **Editar animales, lotes y bajas ya no pisa lo de la otra persona**: hoy se envía la ficha entera, y un formulario abierto desde antes deshace lo que otra persona haya guardado. Pasa a enviarse y aplicarse solo lo modificado. Sin esto, la actividad atribuiría cambios a quien no los hizo.
- **Dos horas por entrada**: cuándo se hizo y cuándo llegó al servidor. La lista se ordena por cuándo se hizo.
- **Correcciones a la vista**: lo que se corrige o se anula sigue en su sitio con una marca («Anulada», «Corregida», «No aplicado»…), y la corrección aparece como entrada nueva con su autor y su hora.
- **Pantalla de Inicio**: fecha y saludo, buscador de animales, ovejas y carneros activos, el conteo de hoy y las últimas entradas de la actividad.
- **Pantalla de toda la actividad** (`/actividad`): agrupada por días, se carga por partes con «Ver más». Cada entrada enlaza a su ficha o pantalla.
- **Preparado para los módulos que faltan**: añadir actividad desde un módulo nuevo es añadir su tipo, una llamada al guardar y su texto. Una prueba falla si aparece una ruta que guarda datos y nadie ha decidido qué actividad deja.

## Capabilities

### New Capabilities
- `actividad`: registro de las operaciones de los usuarios, qué guarda cada una, operaciones en grupo, marcas de lo corregido o anulado, consulta por partes y actividad de prueba en desarrollo.
- `pantalla-inicio`: contenido de Inicio (saludo, buscador, cifras, conteo de hoy y últimas entradas) y pantalla con toda la actividad.

### Modified Capabilities
- `navegacion`: Inicio deja de ser una pantalla vacía y tiene la subpantalla de actividad.
- `fotos`: al subir una foto se puede indicar la tanda a la que pertenece.
- `censo`, `lotes` y `bajas`: editar o corregir cambia solo los campos enviados.
- `formulario-animal`, `pantallas-lotes` y `formulario-baja`: los formularios de edición envían solo lo modificado.

## Impact

- **Backend**: tabla nueva `actividades` y columna `tanda_id` en `fotos` y en `actividades`; enumeración `TipoActividad`, modelo `Actividad`, servicio `RegistroActividad`, consulta con sus detalles por módulo, controlador y ruta `GET /api/actividad`. Cambios en todo lo que guarda datos: `AnimalController`, `LoteController`, `FotoController`, `CambiosLote`, `Bajas`, `CargaCenso`, `Conteos` y `Materiales`. Las respuestas de las rutas actuales no cambian.
- **Edición de animales y lotes y corrección de bajas**: la API aplica solo los campos recibidos y valida la ficha resultante con la fila bloqueada. Un campo que no se envía ya no se vacía.
- **Frontend**: pantallas `Inicio` y `Actividad`, `ActividadProvider`, `api/actividad.js` y los textos de cada tipo. La cola de fotos envía la tanda.
- **Base de datos**: lo hecho antes de este cambio no aparece en la actividad. La instalación de uso todavía no está montada, así que solo afecta a los datos de prueba.
- Sin dependencias nuevas.

## Fuera de este cambio

- Avisos y cifras de alimentación, sanidad y reproducción, incluidos los corderos del año: llegarán con sus módulos. Mientras tanto no se muestra ningún hueco.
- Funcionamiento sin conexión: entradas pendientes, estado de la sincronización y «Sincronizar ahora» (fase 2).
- Rellenar la actividad hacia atrás.
- La pestaña Historial de la ficha del animal. Los datos quedan guardados para hacerla.
- Lista de los animales de una operación en grupo.
- El aviso de las entradas recién llegadas al sincronizar (fase 2).
- Filtrar o buscar en la actividad, deshacer una acción desde ella y avisos en el móvil.
- Inicios y cierres de sesión: no son actividad de la explotación.
