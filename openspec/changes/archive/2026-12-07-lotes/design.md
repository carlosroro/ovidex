## Context

Estado actual:
- **Backend**: Laravel 13 con Sanctum (cookie de sesión). Modelo `Animal` con UUID del cliente, auditoría (`creado_por`, `modificado_por`), `AnimalController` (listar, ver, crear, editar), validación en `DatosAnimalRequest` (con comprobaciones entre campos en `after()`) y `AnimalResource`. Servicio `AlmacenFotos` en `app/Servicios`. Pruebas con PHPUnit y SQLite en memoria.
- **Frontend**: `CensoProvider` guarda el censo completo en memoria y lo comparte con `useCenso()`; las llamadas a la API están en `src/api/*.js` y las pantallas nunca usan `peticion()` directamente. Rebaño guarda la búsqueda y los filtros en la dirección (`useSearchParams`). Hay componentes de pestañas accesibles (`Pestanas`), hoja inferior con `<dialog>` (`MenuInferior`), grupo de opciones, casilla, área de texto y tarjeta; no hay un campo desplegable (`<select>`).
- El seeder `CensoPruebaSeeder` crea animales de prueba solo en desarrollo y pruebas.

Restricciones del documento de diseño:
- El conteo diario se hace por lote y necesita saber si en cada lote se cuentan corderos y cuántos adultos activos tiene según el censo.
- Más adelante habrá tratamientos y cubriciones por lote, y una línea de actividad reciente con las acciones de los usuarios.
- Todos los registros llevan UUID generado en el cliente y quién los creó y modificó.
- Uso desde el móvil: botones grandes y pocos toques por acción.

## Goals / Non-Goals

**Goals:**
- Que sea imposible, también por la base de datos, que un animal esté en dos lotes.
- Que el archivado y los movimientos no puedan dejar un lote archivado con animales activos, ni siquiera si dos personas actúan a la vez.
- Mover muchos animales en pocos toques, y que un movimiento en bloque se aplique entero o no se aplique.
- Guardar desde ya el historial de movimientos, aunque todavía no se muestre.
- Dejar los lotes listos para el conteo diario (recuentos por lote calculados en el navegador).

**Non-Goals:**
- Conteo diario, tratamientos y cubriciones por lote.
- Mostrar el historial de movimientos en la ficha o en Inicio.
- Elegir la fecha de un movimiento (se guarda el momento en que se hace).
- Copia local y cola de pendientes (fase 2).

## Decisions

### 1. Tabla `lotes`

| Columna | Tipo | Notas |
|---|---|---|
| `id` | UUID, clave primaria | Lo genera el cliente |
| `nombre` | string(40), único | Normalizado (decisión 2) |
| `notas` | text, nulo | Máximo 2000 caracteres |
| `cuenta_corderos` | boolean, por defecto falso | Lo usará el conteo diario |
| `estado` | string(10), índice | `activo` \| `archivado` (enumeración `EstadoLote`) |
| `creado_por`, `modificado_por` | UUID, nulo, FK a `users` | `nullOnDelete`, como en `animales` |
| `created_at`, `updated_at` | timestamps | |

- `estado` como enumeración, igual que en `animales`, en lugar de una fecha `archivado_el`: es coherente con el resto y deja sitio a otros estados si hicieran falta. Quién y cuándo lo archivó queda en `modificado_por` y `updated_at`.
- Sin borrado: no hay ruta `DELETE` (responde 405) y las claves foráneas que apuntan a `lotes` impiden borrarlo en la base de datos (`restrictOnDelete`).

### 2. Nombre único sin distinguir mayúsculas

- Antes de validar, el nombre se normaliza: se quitan los espacios de los extremos y los espacios seguidos se dejan en uno (`"  Lote   A "` → `"Lote A"`).
- La unicidad se comprueba **sin distinguir mayúsculas** (`"lote a"` y `"Lote A"` son el mismo nombre) y **entre todos los lotes, también los archivados**: si se quiere reutilizar el nombre de un lote archivado, se renombra antes el archivado. Así nunca hay dos lotes que se lean igual en una lista o en el historial.
- La comprobación se hace en el Form Request con dos condiciones: `nombre = ?` y `LOWER(nombre) = LOWER(?)`. En MariaDB, la primera usa la colación de la columna (`utf8mb4_unicode_ci`), que no distingue mayúsculas **ni tildes** ("Paridas" = "parídas"), igual que el índice único: así la validación nunca acepta un nombre que después rechace el índice con un error 500. La segunda es para SQLite (pruebas), que sí distingue mayúsculas. El índice único queda como red de seguridad.

### 3. El lote del animal es una columna de `animales`

`animales.lote_id`: UUID, nulo, FK a `lotes` (`restrictOnDelete`), con índice.

- Una sola columna hace que "un animal en dos lotes" sea imposible por construcción, sin tener que comprobarlo.
- **Alternativa**: tabla intermedia animal–lote con fechas de entrada y salida. Permite reconstruir en qué lote estaba un animal en cualquier fecha, pero obliga a garantizar a mano que solo haya una fila abierta por animal. Esa información ya la da el historial (decisión 4), así que no compensa.
- Los animales que ya existen quedan sin lote al migrar.
- Los animales de baja conservan su lote (sirve como dato histórico), pero no cuentan en los recuentos ni impiden archivar el lote.

### 4. Historial en `movimientos_lote`

| Columna | Tipo | Notas |
|---|---|---|
| `id` | UUID, clave primaria | Lo genera el servidor |
| `operacion_id` | UUID, índice | Agrupa los movimientos de una misma operación |
| `animal_id` | UUID, FK a `animales` | |
| `lote_origen_id` | UUID, nulo, FK a `lotes` | Nulo: no tenía lote |
| `lote_destino_id` | UUID, nulo, FK a `lotes` | Nulo: se saca del lote |
| `movido_el` | datetime | Momento de la operación (hora del servidor, en UTC) |
| `creado_por` | UUID, nulo, FK a `users` | Usuario que lo movió (`nullOnDelete`) |
| `created_at`, `updated_at` | timestamps | |

- Índice (`animal_id`, `movido_el`) para mostrar en el futuro el historial de un animal.
- **`operacion_id`**: en un movimiento en bloque lo envía el cliente (UUID generado en el navegador); en un cambio desde el formulario lo genera el servidor. Permitirá mostrar en la actividad reciente "12 animales movidos a Lote A" como una sola entrada, y en la fase 2 evitar que una operación enviada dos veces se aplique dos veces (si el `operacion_id` ya existe, la API responde 422 sin cambiar nada).
- Los movimientos los crea el servidor como consecuencia de una operación, así que su propio `id` no viene del cliente.
- Dar de alta un animal en un lote también es un movimiento (de "sin lote" al lote), para saber desde cuándo está en él.
- Mover un animal al lote en el que ya está **no** genera movimiento: no hay cambio.

### 5. Un servicio para todos los cambios de lote

`app/Servicios/CambiosLote.php` con `mover(iterable $animales, ?Lote $destino, User $usuario, string $operacionId)`. Lo usan el movimiento en bloque, el alta y la edición del animal, y el seeder. Dentro de una transacción:

1. **Bloquea la fila del lote de destino** (`lockForUpdate`) y comprueba que sigue activo.
2. Para cada animal cuyo lote cambia: crea su movimiento, cambia `lote_id` y pone al usuario como `modificado_por`.
3. Si algo falla, la transacción deshace todo: no queda ningún animal movido ni ningún movimiento a medias.

El archivado bloquea también la fila del lote antes de contar sus animales activos. Como los dos caminos bloquean la misma fila, si una persona archiva un lote mientras otra mueve animales a él, uno espera al otro y el segundo ve el estado ya cambiado: nunca queda un lote archivado con animales activos.

- **Alternativa**: hacerlo en un observador del modelo `Animal` (al cambiar `lote_id`, crear el movimiento). Es más "automático", pero esconde una escritura en otra tabla, necesita saber el usuario y el `operacion_id` por otra vía y se dispararía también en el seeder y en las factorías de las pruebas. Un servicio explícito se entiende y se prueba mejor.

### 6. API

Todas dentro del grupo `auth:sanctum`, con los parámetros restringidos a UUID.

| Método y ruta | Qué hace |
|---|---|
| `GET /api/lotes` | Todos los lotes (activos y archivados), ordenados por nombre, sin paginar |
| `GET /api/lotes/{lote}` | Un lote, con el nombre de quien lo creó y lo modificó |
| `POST /api/lotes` | Alta con el UUID del cliente (201). Siempre queda `activo` |
| `PUT /api/lotes/{lote}` | Editar nombre, notas y si se cuentan corderos (también si está archivado) |
| `POST /api/lotes/{lote}/archivar` | Archiva; 422 si tiene animales activos. Archivar uno ya archivado no hace nada (200) |
| `POST /api/lotes/{lote}/reactivar` | Vuelve a dejarlo activo (200) |
| `POST /api/movimientos-lote` | Mueve uno o varios animales a un lote o los saca de su lote |

- **Archivar y reactivar como acciones propias** en lugar de enviar `estado` en el `PUT`: así el `PUT` no tiene que mezclar la validación de los datos con la regla de los animales activos, y queda claro en la API qué es cada cosa. **Reactivar** no estaba en la petición inicial, pero sin ella archivar por error no tendría vuelta atrás (los lotes no se borran ni se crean dos con el mismo nombre).
- **Movimiento en bloque**: cuerpo `{ operacion_id, animales: [uuid, …], lote_id: uuid | null }`.
  - `animales`: obligatorio, entre 1 y 500 identificadores distintos; todos deben existir y estar activos.
  - `lote_id`: nulo para sacarlos de su lote; si se indica, el lote debe existir y estar activo.
  - Si falla cualquier comprobación, 422 y no se mueve ninguno.
  - Responde 200 con `{ data: [animales en formato de listado], movidos: n }`: el cliente actualiza su censo en memoria con esos animales sin descargarlo entero, y `movidos` dice cuántos cambiaron de verdad (los que ya estaban en el destino no cuentan).
- **Recuentos**: la API de lotes **no** devuelve cuántos animales tiene cada lote. El navegador ya tiene el censo completo y los calcula al momento (decisión 8), de modo que los números cambian en cuanto se mueve un animal sin volver a pedir los lotes. La única comprobación de recuento en el servidor es la del archivado.
- **Censo**: el listado de animales añade `lote_id`; la ficha (`GET /api/animales/{id}`) añade `lote` con `id`, `nombre` y `estado`. Crear y editar un animal aceptan `lote_id`.

### 7. Reglas del lote al crear o editar un animal

En `DatosAnimalRequest`:
- `lote_id`: nulo o UUID de un lote existente.
- En `after()`, **solo si el lote cambia** (en el alta, si se indica; en la edición, si es distinto del actual):
  - el lote de destino debe estar activo: "No se puede asignar un animal a un lote archivado.";
  - el animal debe estar activo: "Un animal de baja no se puede cambiar de lote.".
- Si el lote no cambia, no se comprueba nada: editar la raza de un animal de baja que sigue en un lote ya archivado se guarda sin error.

El controlador guarda los datos del animal y, en la misma transacción, llama al servicio de la decisión 5 si el lote ha cambiado. `lote_id` deja de ser asignable en bloque en el modelo para que solo lo cambie el servicio.

### 8. Frontend: lotes en memoria, como el censo

- `src/api/lotes.js`: `listarLotes`, `obtenerLote`, `crearLote`, `actualizarLote`, `archivarLote`, `reactivarLote` y `moverAnimales({ operacionId, animales, loteId })`.
- `src/lotes/LotesProvider.jsx` y `useLotes()`: la lista completa de lotes con `estado`, `recargar()` y `guardarEnLotes(lote)`, con el mismo funcionamiento que `CensoProvider` (primera carga con aviso, después en segundo plano y sin vaciar la lista). Se coloca junto a `CensoProvider`, dentro de las rutas protegidas. En la fase 2 solo cambiará su interior.
- `guardarEnCenso()` acepta también una lista de animales, para actualizar de una vez los que devuelve el movimiento en bloque.
- `src/lotes/recuentos.js`: `recuentosPorLote(animales)` → para cada lote (y para "sin lote"), número de hembras y de machos **activos**. Las pantallas lo calculan con `useMemo` a partir del censo. En la interfaz, las hembras se muestran como "ovejas" y los machos como "carneros".

### 9. Rutas y pestañas de Rebaño

| Dirección | Pantalla |
|---|---|
| `/rebano` | Pestaña Animales (la lista actual) |
| `/rebano/lotes` | Pestaña Lotes (lista de lotes) |
| `/rebano/lotes/nuevo` | Alta de lote |
| `/rebano/lotes/:loteId` | Pantalla del lote |
| `/rebano/lotes/:loteId/editar` | Edición del lote |

- `lotes` es un segmento fijo: React Router lo prefiere a `/rebano/:id`, como ya pasa con `nuevo` y `sin-fotos`.
- **Las pestañas Animales y Lotes son enlaces** (`<nav>` con `aria-current="page"` en la actual), con aspecto de pestañas. Cada una es una dirección distinta, así que funcionan el botón atrás, recargar y los enlaces directos. El componente `Pestanas` (patrón `tablist` de WAI-ARIA) es para cambiar de panel dentro de una misma pantalla y no encaja aquí.
- El filtro de lote va en la dirección como el resto: `?lote=<uuid>` o `?lote=sin`. Sin el parámetro, todos los lotes. Un valor que no corresponde a ningún lote se trata como "todos".

### 10. Campo desplegable reutilizable

Nuevo componente base `CampoSeleccion` (etiqueta, `<select>` nativo, error y ayuda, con el mismo aspecto que `CampoTexto`). Se usa en el filtro de lote y en el formulario del animal. El `<select>` nativo abre en el móvil el selector del propio sistema, que es grande, accesible y conocido.

- Opciones del filtro: "Todos los lotes", "Sin lote", los lotes activos por nombre y, si hay, un grupo "Archivados" (para encontrar animales de baja que se quedaron en un lote archivado).
- Opciones del formulario: "Sin lote" y los lotes activos; si el animal está en un lote archivado, ese lote también aparece, marcado "(archivado)", para que el formulario muestre su valor real.

### 11. Modo "Seleccionar"

En la pestaña Animales, un botón "Seleccionar" activa el modo:

- Cada tarjeta deja de ser un enlace y pasa a ser una **casilla del tamaño de toda la tarjeta** (`<label>` con `<input type="checkbox">`), con una marca de verificación grande y el fondo destacado cuando está marcada. Los animales de baja aparecen desactivados.
- Arriba, "Seleccionar todos (n)" marca todos los animales activos que cumplen la búsqueda y los filtros (no solo los pintados en el tramo actual) y "Quitar selección" los desmarca.
- Una **barra fija encima de la navegación inferior** muestra "n seleccionados" (anunciado al lector de pantalla), "Mover a lote" (desactivado con 0) y "Cancelar".
- La selección se guarda en el estado de la pantalla como un conjunto de identificadores y **se conserva al cambiar la búsqueda o los filtros**: así se puede buscar `47`, marcarlo, buscar `52`, marcarlo y moverlos juntos. Salir del modo la vacía.
- "Mover a lote" abre una hoja inferior (`<dialog>`, como `MenuInferior`) con los lotes activos y "Sacar de su lote" como opciones grandes de una sola elección, y un botón "Mover n animales" que aplica la operación. Elegir y confirmar en dos toques evita mover a un lote por un toque equivocado.
- Al terminar: la hoja se cierra, se sale del modo, el censo se actualiza con la respuesta y aparece un aviso "n animales movidos a {lote}" (o "sacados de su lote"). Si falla, el aviso de error aparece en la hoja y la selección se conserva para reintentar.

### 12. Pantallas de lotes

- **Lista** (`/rebano/lotes`): botón "Nuevo lote", filtro Activos / Archivados (en la dirección, `?estado=archivado`), y una tarjeta por lote con su nombre, "n ovejas · n carneros" y la etiqueta "Corderos" si se cuentan. Con el filtro Activos, al final una tarjeta "Sin lote" con los animales activos sin lote, que lleva a `/rebano?lote=sin`.
- **Lote** (`/rebano/lotes/:loteId`): enlace "Lotes" para volver, nombre, etiquetas "Archivado" y "Se cuentan corderos", recuentos (ovejas, carneros y total), notas, sus animales activos con `TarjetaAnimal` (sin la etiqueta de lote, que sería repetida), un botón "Mover animales" que lleva a `/rebano?lote=<id>` (allí se usa Seleccionar), "Editar" y "Archivar" o "Reactivar".
- **Archivar**: si el lote tiene animales activos, el botón está desactivado y se explica "Para archivarlo, saca antes sus animales". Si no, pide confirmación en un diálogo ("¿Archivar el lote {nombre}? No se podrán asignar animales hasta que lo reactives.") con "Archivar" y "Cancelar".
- **Formulario**: nombre (obligatorio), casilla "Se cuentan corderos en este lote" y notas. Funciona como el del animal: comprueba antes de llamar a la API, genera el UUID en el alta, "Guardando…", errores en su campo y, al guardar, abre el lote sin dejar el formulario en el historial.

### 13. Seeder de lotes de prueba

`LotesPruebaSeeder` (solo en desarrollo y pruebas, después de `CensoPruebaSeeder`):
- Crea, con UUID fijos para no duplicarlos, unos pocos lotes con nombres claramente inventados ("Lote de prueba A", "Lote de prueba B", "Paridas de prueba" con corderos y "Lote de prueba archivado", archivado y sin animales activos).
- Reparte los animales activos de prueba de forma fija según su código, dejando algunos sin lote, usando el servicio de la decisión 5 (así también genera historial).
- Solo reparte animales que **no tienen ningún movimiento**: si se ejecuta otra vez, o si en desarrollo se ha movido algún animal a mano, no lo vuelve a tocar.

## Risks / Trade-offs

- [Dos personas archivan un lote y mueven animales a él a la vez] → Ambos caminos bloquean la fila del lote dentro de una transacción (decisión 5). Las pruebas automáticas usan SQLite, que ignora los bloqueos, así que se comprobó a mano en MariaDB con dos procesos a la vez (y, como contraprueba, quitando el bloqueo: el lote quedaba archivado con un animal activo).
- [La unicidad del nombre se comporta distinto en SQLite y en MariaDB] → Se comprueba en PHP con `LOWER()` en los dos, y el índice único hace de red de seguridad.
- [Movimientos de cientos de animales en una petición] → Límite de 500 por operación (de sobra para el tamaño del rebaño) y una sola transacción; las inserciones del historial se hacen en bloque.
- [El censo y los lotes en memoria pueden quedar desfasados respecto a lo que ha hecho otra persona] → Como en Rebaño, al entrar en cada pantalla se vuelven a pedir en segundo plano; y el servidor siempre comprueba las reglas, así que un dato viejo como mucho provoca un 422 con su mensaje.
- [La fecha de un movimiento es la del servidor] → Ahora todo se hace conectado y coincide con el momento real. En la fase 2, con cambios sin conexión, habrá que enviar la hora del móvil; queda anotado para entonces.
- [El modo Seleccionar en pantallas pequeñas] → Barra fija con pocos botones grandes, la casilla ocupa toda la tarjeta y la selección no se pierde al buscar.

## Migration Plan

1. Migraciones nuevas, en este orden: `lotes`, columna `lote_id` en `animales` y `movimientos_lote`. Los animales existentes quedan sin lote.
2. Volver atrás: el `down()` de cada migración deshace la suya (primero `movimientos_lote`, después la columna y por último `lotes`). En desarrollo, `php artisan migrate:rollback --step=3`.
3. No hay datos reales que migrar.

## Mejoras pendientes (fuera de este cambio)

- **Seeder del censo y crotales cambiados a mano.** `CensoPruebaSeeder` decide si un animal de prueba ya existe buscando su crotal. Si en desarrollo se cambia a mano el crotal de un animal de prueba, al volver a ejecutar los seeders lo da por desaparecido y crea otro con el crotal original: el rebaño queda con dos animales que son el mismo. Después, `LotesPruebaSeeder` coloca el duplicado en un lote, porque es un animal de prueba sin movimientos. Posible solución: dar UUID fijos a los animales de prueba (como ya hacen los lotes) y comprobar por UUID, no por crotal.
- **Cualquier 422 al archivar se interpreta como «tiene animales activos».** La pantalla del lote (`PantallaLote`) no lee el mensaje: si `POST /api/lotes/{id}/archivar` responde 422, explica que hay que sacar antes los animales, ofrece el enlace a `/rebano?lote=<id>` y recarga el censo. Hoy es correcto, porque es el único motivo por el que el backend rechaza el archivado con 422 (archivar un lote ya archivado no da error). Si el backend añade otro motivo, habrá que distinguirlos: por ejemplo, que `CambioLoteNoPermitido::loteConAnimales()` devuelva el error en un campo propio (`errors.animales`) y que el frontend compruebe ese campo.

## Open Questions

- Ninguna. Confirmado en la revisión: reactivar lotes (decisión 6), tarjeta "Sin lote" en la lista de lotes y botón "Mover animales" en la pantalla del lote (decisión 12), etiqueta del lote en las tarjetas de Rebaño, los animales de baja conservan su lote sin contar en los recuentos (decisión 3) y un máximo de 500 animales por movimiento (decisión 6).
