## 1. Tablas y modelos

- [x] 1.1 Crear la enumeración `EstadoLote` (`activo`, `archivado`) en `app/Enums`
- [x] 1.2 Crear la migración de `lotes` (UUID, `nombre` string(40) único, `notas`, `cuenta_corderos`, `estado` con índice, `creado_por` y `modificado_por` con `nullOnDelete`, timestamps)
- [x] 1.3 Crear la migración que añade `lote_id` (UUID, nulo, FK a `lotes` con `restrictOnDelete`, índice) a `animales`
- [x] 1.4 Crear la migración de `movimientos_lote` (UUID, `operacion_id` con índice, `animal_id`, `lote_origen_id` y `lote_destino_id` nulos, `movido_el`, `creado_por` con `nullOnDelete`, timestamps e índice (`animal_id`, `movido_el`))
- [x] 1.5 Crear el modelo `Lote` (`HasUuids`, tabla `lotes`, campos asignables sin `estado` ni auditoría, `casts`, relaciones `animales()`, `creador()` y `modificador()`) y su factoría
- [x] 1.6 Crear el modelo `MovimientoLote` (tabla `movimientos_lote`, relaciones `animal()`, `loteOrigen()`, `loteDestino()` y `creador()`)
- [x] 1.7 Añadir a `Animal` la relación `lote()` y `movimientosLote()`, sin hacer `lote_id` asignable en bloque
- [x] 1.8 Ejecutar `php artisan migrate` y comprobar las tablas en Adminer

## 2. Servicio de cambios de lote

- [x] 2.1 Crear `app/Servicios/CambiosLote.php` con `mover()`: transacción, bloqueo del lote de destino, comprobación de que sigue activo, movimiento solo para los animales cuyo lote cambia, `lote_id` y `modificado_por` actualizados, e inserción de los movimientos en bloque
- [x] 2.2 Añadir `archivar()` al servicio: bloqueo del lote, comprobación de animales activos y cambio de estado y `modificado_por`
- [x] 2.3 Pruebas del servicio: mover con y sin lote de origen, sacar de un lote, animal ya en el destino sin movimiento, destino archivado, deshacer todo si falla una escritura, y archivado con animales activos, solo con bajas y vacío

## 3. API de lotes

- [x] 3.1 Crear `DatosLoteRequest` con la normalización del nombre, las reglas (`nombre`, `notas`, `cuenta_corderos`), la unicidad sin distinguir mayúsculas y los mensajes en castellano; y `GuardarLoteRequest` (con `id` UUID no repetido) y `ActualizarLoteRequest` (que excluye el propio lote de la unicidad)
- [x] 3.2 Crear `LoteResource` (datos propios y, si están cargados, creador y modificador)
- [x] 3.3 Crear `LoteController` con `index`, `show`, `store` (201, siempre activo y con auditoría), `update`, `archivar` (422 con animales activos, 200 si ya estaba archivado) y `reactivar`
- [x] 3.4 Registrar las rutas dentro del grupo `auth:sanctum` con el parámetro restringido a UUID y sin ruta de borrar
- [x] 3.5 Pruebas `LoteCrearTest` y `LoteEditarTest`: datos mínimos, nombre normalizado, vacío, largo y repetido (con otras mayúsculas y con un archivado), mismo nombre al editar, UUID del cliente y repetido, estado ignorado y auditoría
- [x] 3.6 Pruebas `LoteArchivarTest`: archivar vacío, con animales activos (422), solo con bajas, ya archivado, reactivar y editar un archivado
- [x] 3.7 Pruebas `LoteRutasTest` y `LoteListarTest`: 401 sin sesión en todas las rutas, 404, 405 al borrar, listado completo ordenado por nombre y ver con los usuarios

## 4. Movimientos en bloque

- [x] 4.1 Crear `MoverAnimalesRequest` (`operacion_id` UUID no usado, `animales` entre 1 y 500 UUID distintos existentes y activos, `lote_id` nulo o lote existente y activo) con los mensajes en castellano
- [x] 4.2 Crear `MovimientoLoteController` (acción única) que llama al servicio y responde 200 con los animales en formato de listado y el número de movidos; registrar `POST /api/movimientos-lote`
- [x] 4.3 Pruebas `MoverAnimalesTest`: mover varios, sacar de su lote, alguno ya en el destino, animal de baja, animal inexistente, destino archivado, lista vacía, más de 500, operación repetida, historial con el mismo `operacion_id` y el usuario, y nada aplicado si falla a mitad
- [x] 4.4 Prueba de archivar y mover a la vez: el lote nunca queda archivado con animales activos (comprobada a mano en MariaDB con dos procesos, porque SQLite ignora los bloqueos)

## 5. Cambios en el censo (backend)

- [x] 5.1 Añadir `lote_id` a `DatosAnimalRequest` (nulo, UUID, existente) y, en `after()`, las reglas de lote archivado y animal de baja solo cuando el lote cambia
- [x] 5.2 En `AnimalController`, aplicar el lote con el servicio en la misma transacción del alta y de la edición (solo si el campo llega y cambia), y cargar el lote en `conDetalle()`
- [x] 5.3 Añadir `lote_id` al listado y `lote` (`id`, `nombre`, `estado`) a la ficha en `AnimalResource`
- [x] 5.4 Pruebas: alta en un lote con su movimiento, alta sin lote sin movimiento, lote inexistente, cambiar de lote al editar, sacarlo, editar sin enviar el lote, editar una baja en un lote archivado sin cambiarlo, nada guardado si otro campo falla, y lote en el listado y en la ficha

## 6. Seeder de lotes de prueba

- [x] 6.1 Crear `LotesPruebaSeeder` (solo en desarrollo y pruebas): lotes inventados con UUID fijos, uno con corderos y uno archivado, y reparto fijo de los animales activos sin movimientos usando el servicio, dejando algunos sin lote
- [x] 6.2 Llamarlo desde `DatabaseSeeder` después de `CensoPruebaSeeder`
- [x] 6.3 Pruebas `LotesPruebaSeederTest`: lotes y reparto creados, segunda ejecución sin duplicados ni movimientos nuevos, y nada en un entorno de uso
- [x] 6.4 Ejecutar todas las pruebas del backend (`php artisan test`) y los seeders en desarrollo

## 7. Datos de lotes en el frontend

- [x] 7.1 Crear `src/api/lotes.js` (`listarLotes`, `obtenerLote`, `crearLote`, `actualizarLote`, `archivarLote`, `reactivarLote`, `moverAnimales`) con sus pruebas
- [x] 7.2 Crear `src/lotes/LotesProvider.jsx` y `src/lotes/contexto.js` (`useLotes()`: `lotes`, `estado`, `recargar`, `guardarEnLotes`) con sus pruebas, y colocarlo junto a `CensoProvider` en `App.jsx`
- [x] 7.3 Hacer que `guardarEnCenso()` acepte también una lista de animales, con su prueba
- [x] 7.4 Crear `src/lotes/recuentos.js` (`recuentosPorLote()`: hembras y machos activos por lote y sin lote) con sus pruebas
- [x] 7.5 Añadir el filtro de lote (`todos`, `sin` o identificador) a `filtrarAnimales()` con sus pruebas

## 8. Componentes base

- [x] 8.1 Crear `CampoSeleccion` (etiqueta, `<select>` nativo con grupos, error y ayuda, con el aspecto de `CampoTexto` en modo claro y oscuro) con sus pruebas
- [x] 8.2 Crear `DialogoConfirmar` (`<dialog>` modal con título, texto, botón de acción y "Cancelar") con sus pruebas
- [x] 8.3 Crear `PestanasRebano` (enlaces "Animales" y "Lotes" con `aria-current`) con su prueba

## 9. Rebaño: pestañas, filtro y tarjetas

- [x] 9.1 Añadir las rutas de lotes en `App.jsx` (`/rebano/lotes`, `nuevo`, `:loteId` y `:loteId/editar`)
- [x] 9.2 Añadir las pestañas a Rebaño y el desplegable "Lote" (todos, sin lote, activos y grupo de archivados), leído y guardado en la dirección, tratando un lote desconocido como "todos"
- [x] 9.3 Añadir la etiqueta con el nombre del lote a `TarjetaAnimal`, con una opción para ocultarla
- [x] 9.4 Pruebas de Rebaño: pestañas, filtro por lote y "Sin lote", combinación con la búsqueda, conservación al volver de una ficha, lote desconocido y etiqueta en la tarjeta

## 10. Modo Seleccionar

- [x] 10.1 Añadir el modo Seleccionar a Rebaño: botón, tarjetas como casillas de toda la tarjeta (bajas desactivadas), selección guardada al cambiar los filtros, "Seleccionar todos (n)" y "Quitar selección"
- [x] 10.2 Crear la barra fija de selección encima de la navegación inferior (contador anunciado, "Mover a lote" y "Cancelar"), respetando la zona segura del móvil
- [x] 10.3 Crear la hoja inferior para elegir el destino (lotes activos y "Sacar de su lote"), con el botón "Mover n animales", "Moviendo…", el aviso de error y el UUID de la operación generado en el navegador
- [x] 10.4 Al terminar: actualizar el censo con los animales devueltos, salir del modo y mostrar el aviso con el resultado
- [x] 10.5 Pruebas: activar y cancelar, marcar y desmarcar, bajas no seleccionables, seleccionar todos más allá del tramo, conservar la selección al buscar, mover, sacar, botón desactivado sin destino, error de conexión y lote archivado

## 11. Pantallas de lotes

- [x] 11.1 Crear la pantalla `ListaLotes` (filtro Activos/Archivados en la dirección, tarjetas con recuentos y etiqueta "Corderos", tarjeta "Sin lote", "Nuevo lote" y estados de carga, vacío y error)
- [x] 11.2 Crear la pantalla `PantallaLote` (datos, etiquetas, recuentos, notas, animales con `TarjetaAnimal` sin etiqueta de lote, "Mover animales", "Editar", pie de modificación y estados de carga, inexistente y error)
- [x] 11.3 Añadir a `PantallaLote` el archivado (desactivado con animales activos, confirmación con `DialogoConfirmar`) y la reactivación, actualizando la lista de lotes en memoria
- [x] 11.4 Crear `FormularioLote` (alta y edición, comprobación del nombre, UUID en el alta, "Guardando…", errores por campo y generales, sin volver al formulario con el botón atrás)
- [x] 11.5 Pruebas de `ListaLotes`, `PantallaLote` (incluido archivar, cancelar y reactivar) y `FormularioLote`

## 12. Ficha y formulario del animal

- [x] 12.1 Añadir la fila "Lote" a la pestaña Datos de `FichaAnimal` (enlace, "(archivado)" o "Sin lote") con sus pruebas
- [x] 12.2 Añadir el campo "Lote" a `FormularioAnimal` con `CampoSeleccion` (activos y, si es el caso, el archivado actual), enviar `lote_id` y mostrar su error en el campo
- [x] 12.3 Pruebas del formulario: alta en un lote, sacar del lote, archivados fuera de las opciones, animal en lote archivado y error de lote archivado

## 13. Comprobación final

- [x] 13.1 Ejecutar las pruebas y el linter del frontend (`npm test` y `npm run lint`) y las del backend
- [x] 13.2 Probar a mano en el móvil (o en el modo móvil del navegador), en modo claro y oscuro: crear, editar, archivar y reactivar lotes, filtrar, mover varios animales con Seleccionar y cambiar el lote desde el formulario
  - Revisar `DialogoConfirmar` y `CampoSeleccion` en modo claro y oscuro (contraste del texto, borde del diálogo sobre el fondo oscurecido, lista nativa de opciones)
  - En el modo Seleccionar, comprobar en el móvil que la barra fija no tapa la última tarjeta ni queda tapada por el botón ➕, con y sin barra de gestos, y que la tarjeta marcada se distingue bien en los dos modos
  - Probar en el navegador real que la tecla Escape y el toque fuera cierran el diálogo y que el foco va al diálogo al abrirse y vuelve al botón al cerrarse
- [x] 13.3 Revisar que no hay datos reales en el código, las pruebas ni el seeder
