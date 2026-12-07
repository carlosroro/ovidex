## Why

Los lotes son la forma de organizar el rebaño en el día a día: el conteo diario se hace lote a lote, y más adelante los tratamientos y las cubriciones también se aplicarán por lote. Ahora que el censo y las fotos están terminados, los lotes son la siguiente pieza de la fase 1 y la base imprescindible del conteo diario.

## What Changes

- **Modelo de lotes**: tabla `lotes` con UUID generado en el frontend, nombre (único), notas, si en el lote se cuentan corderos (lo usará el conteo diario), estado (`activo` o `archivado`) y quién lo crea y lo modifica. Los lotes no se borran: se archivan.
- **Un animal, como mucho un lote**: cada animal tiene un campo de lote, que puede estar vacío. No se puede asignar un animal a un lote archivado, ni archivar un lote que todavía tiene animales activos.
- **Historial de movimientos**: cada cambio de lote de un animal (también al darlo de alta en un lote) guarda el animal, el lote de origen, el de destino, la fecha y el usuario, tanto si se cambia desde el formulario como si se mueven varios animales a la vez.
- **API REST protegida**: listar, ver, crear, editar, archivar y reactivar lotes, y mover uno o varios animales a un lote (o sacarlos de su lote) en una sola operación que se aplica entera o no se aplica.
- **Censo**: el animal incluye su lote en la API y el formulario del animal permite elegirlo.
- **Rebaño con pestañas "Animales" y "Lotes"**. En Animales, filtro por lote (incluido "Sin lote") guardado en la dirección como el resto de filtros, y el nombre del lote en cada tarjeta.
- **Lista de lotes**: activos por defecto, con opción de ver los archivados, con el número de ovejas y carneros activos de cada uno.
- **Pantalla de cada lote**: sus datos, sus recuentos y sus animales (con las mismas tarjetas que Rebaño). Formulario para crear y editar lotes, y archivado con confirmación.
- **Ficha del animal**: su lote en la pestaña Datos, enlazado a la pantalla del lote.
- **Modo "Seleccionar"** en la lista de animales: marcar varios animales y moverlos juntos a un lote o sacarlos de su lote, pensado para el móvil (zonas táctiles grandes y contador de seleccionados).
- **Lista de lotes completa en el navegador**, igual que el censo, preparada para la fase 2. Las pantallas usan funciones de API propias, no `peticion()` directamente.
- **Seeder de desarrollo** con lotes inventados y los animales de prueba repartidos en ellos.
- **Pruebas** del backend (validaciones, un solo lote por animal, archivado, movimientos en bloque y su historial) y del frontend (pestañas, filtro, pantalla de lote, formulario y modo Seleccionar).

## Capabilities

### New Capabilities
- `lotes`: modelo de lotes, archivado, regla de un solo lote por animal, historial de movimientos, API (listar, ver, crear, editar, archivar, reactivar y mover animales en bloque) y seeder de lotes de prueba.
- `pantallas-lotes`: en el frontend, lista de lotes, pantalla de cada lote con sus animales y recuentos, formulario de lote y archivado con confirmación.
- `mover-animales`: modo "Seleccionar" de la lista de animales para mover varios animales a un lote o sacarlos de su lote en una sola operación.

### Modified Capabilities
- `censo`: el animal tiene un lote (opcional); el listado y la ficha de la API lo incluyen; al crear o editar se puede indicar, con las reglas de los lotes y su movimiento en el historial.
- `rebano`: pestañas "Animales" y "Lotes", filtro por lote y nombre del lote en las tarjetas.
- `ficha-animal`: la pestaña Datos muestra el lote del animal, enlazado a su pantalla.
- `formulario-animal`: nuevo campo para elegir el lote.
- `navegacion`: nuevas subpantallas del Rebaño para los lotes.

## Impact

- **Backend**: migraciones nuevas (`lotes`, `movimientos_lote` y columna `lote_id` en `animales`), modelos `Lote` y `MovimientoLote`, enumeración `EstadoLote`, `LoteController`, controlador de movimientos, Form Requests y Resources nuevos, servicio que aplica los cambios de lote y registra el historial, cambios en `AnimalController`, `DatosAnimalRequest` y `AnimalResource`, rutas nuevas dentro del grupo `auth:sanctum`, seeder de lotes y pruebas.
- **Frontend**: `api/lotes.js`, proveedor de la lista de lotes, pantallas de lotes, pestañas en Rebaño, filtro por lote, modo Seleccionar, cambios en `FichaAnimal`, `FormularioAnimal`, `TarjetaAnimal` y en las rutas de `App.jsx`, y pruebas.
- **Base de datos**: tablas y columna nuevas; los animales existentes quedan sin lote.
- Sin dependencias nuevas.

## Fuera de este cambio

- Conteo diario (solo se guarda si en el lote se cuentan corderos).
- Tratamientos y cubriciones por lote.
- Mostrar el historial de movimientos en la pestaña Historial de la ficha (se guarda, pero aún no se muestra).
- Actividad reciente en Inicio.
- Uso del lector de chips para seleccionar animales.
- Funcionamiento sin conexión (copia local y cola de pendientes).
- Elegir a mano la fecha de un movimiento: se guarda el momento en que se hace.
