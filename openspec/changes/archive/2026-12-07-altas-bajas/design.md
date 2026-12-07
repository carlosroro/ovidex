## Context

Estado actual:
- **Backend**: `animales` tiene `estado` (`activa` | `baja`, enumeración `EstadoAnimal`), pero ninguna ruta lo cambia: todo animal se crea `activa`. `origen` (`nacida` | `comprada`) y `tipo_electronico` son obligatorios y no hay fecha de compra ni procedencia. `DatosAnimalRequest` reúne las reglas del alta y la edición (normalización en `prepareForValidation()`, comprobaciones entre campos en `after()`). El servicio `CambiosLote` mueve animales y archiva lotes bloqueando la fila del lote (`lockForUpdate`) dentro de una transacción, y lanza `CambioLoteNoPermitido` (que se convierte en un 422) cuando una regla no se cumple.
- **Reglas ya escritas que afectan a las bajas**: los animales de baja conservan su lote, no cuentan en los recuentos ni impiden archivar el lote, no se pueden cambiar de lote y pueden ser madre o padre de otros. Las fotos se pueden subir también a un animal de baja.
- **Frontend**: `CensoProvider` guarda el censo completo en memoria (`useCenso()`, `guardarEnCenso()`). `FormularioAnimal` tiene los campos de nacimiento con precisión escritos dentro del propio formulario. `BuscadorAnimal` (hoja inferior con buscador por crotal) filtra por sexo y busca siempre en todos los estados. Rebaño ya tiene el filtro Activas / Bajas / Todas y la etiqueta "Baja". El menú Registrar tiene la acción "Baja" marcada como "Próximamente". Existe la variante de botón `peligro` (rojo, reservado para borrar y dar de baja) y `DialogoConfirmar`.
- **Seeders**: `CensoPruebaSeeder` decide si un animal de prueba existe buscando su crotal; `LotesPruebaSeeder` también localiza los animales por crotal.

Restricciones del documento de diseño:
- Las bajas no se borran: el animal queda archivado con todo su historial.
- Baja por venta, muerte (con causa) o sacrificio, con su fecha. Sin precios.
- Alta histórica con casi todos los campos opcionales, porque se rellenan de memoria.
- Más adelante: bajas en grupo, actividad reciente con las bajas, aviso de tiempo de espera al vender y funcionamiento sin conexión (UUID del cliente, operaciones que no se duplican si se envían dos veces).

Decisiones tomadas con el usuario al preparar la propuesta: causa de muerte de una lista fija con detalle libre; las bajas se pueden corregir y anular; el código oficial sigue siendo obligatorio en el alta histórica; la fecha de compra es obligatoria (en los animales activos) y la procedencia opcional; la fecha de baja admite precisión de mes o de año; el alta histórica se hace desde el mismo formulario de alta.

## Goals / Non-Goals

**Goals:**
- Que un animal tenga como mucho una baja vigente, también si dos personas lo dan de baja a la vez.
- Que dar de baja, corregir y anular no puedan dejar el estado del animal y su baja en desacuerdo.
- Que anular una baja no pueda dejar un animal activo en un lote archivado, ni siquiera si a la vez se archiva el lote.
- Guardar las bajas anuladas, no borrarlas, para la futura pestaña Historial y la actividad reciente.
- Registrar ovejas antiguas de memoria sin inventar datos (identificador electrónico y origen pueden quedar "sin saber").
- Dejar las bajas preparadas para la fase 2 (UUID del cliente) y para las bajas en grupo.

**Non-Goals:**
- Carga desde hoja de cálculo, bajas en grupo, bajas de corderos y alta desde un parto.
- Aviso de tiempo de espera al vender.
- Mostrar el historial de bajas anuladas.
- Lista de causas editable desde Ajustes.
- Copia local y cola de pendientes (fase 2).

## Decisions

### 1. Las bajas van en una tabla propia, `bajas`

| Columna | Tipo | Notas |
|---|---|---|
| `id` | UUID, clave primaria | Lo genera el cliente |
| `animal_id` | UUID, FK a `animales` (`restrictOnDelete`), índice | |
| `motivo` | string(12) | `venta` \| `muerte` \| `sacrificio` (enumeración `MotivoBaja`) |
| `fecha` | date | Normalizada según la precisión (decisión 4) |
| `precision_fecha` | string(12) | `exacta` \| `mes` \| `anio` |
| `causa` | string(20), nulo | Solo en muertes (enumeración `CausaMuerte`, decisión 5) |
| `detalle` | text, nulo | Máximo 500 caracteres |
| `anulada_el` | datetime, nulo | Nulo: baja vigente |
| `anulada_por` | UUID, nulo, FK a `users` | `nullOnDelete` |
| `creado_por`, `modificado_por` | UUID, nulo, FK a `users` | `nullOnDelete` |
| `created_at`, `updated_at` | timestamps | |
| `animal_vigente_id` | UUID, columna generada, **única** | `animal_id` si `anulada_el` es nulo; si no, nulo (decisión 3) |

- **Por qué una tabla y no columnas en `animales`** (`fecha_baja`, `motivo_baja`…): una baja es un hecho con su autor y su momento, igual que un movimiento de lote. En tabla propia (a) las bajas anuladas se conservan en lugar de borrarse los datos al anular, (b) la actividad reciente podrá listar bajas por fecha con su autor sin mirar todos los animales, (c) con su propio UUID del cliente, en la fase 2 una baja enviada dos veces no se duplica, y (d) las bajas en grupo solo tendrán que añadir un identificador de operación, como `movimientos_lote`.
- **Alternativa descartada**: columnas en `animales`. Es más sencillo hoy, pero anular obligaría a vaciarlas (se pierde el rastro del error) y mezclaría en la ficha del animal los datos de un hecho puntual.
- Sin borrado: no hay ruta `DELETE` (405) y la clave foránea impide borrar un animal con bajas.

### 2. `animales.estado` se mantiene y lo cambia solo el servicio de bajas

El estado sigue en `animales` como hasta ahora: lo usan el filtro de Rebaño, las reglas de lotes, los recuentos y el archivado. Calcularlo a partir de la tabla `bajas` obligaría a cambiar todas esas consultas. A cambio, hay que garantizar que estado y baja nunca discrepen:

- `app/Servicios/Bajas.php` es el único sitio que cambia el estado, siempre en la misma transacción que la baja: `darDeBaja(Animal, datos, User)`, `corregir(Baja, datos, User)`, `anular(Baja, User)` y `registrarHistorica(Animal, datos, User)` (para el alta histórica, decisión 7).
- `estado` sigue sin ser asignable en bloque, como ahora.
- Las reglas que no se cumplen lanzan `BajaNoPermitida`, que se convierte en un 422 con el mensaje en un campo, igual que `CambioLoteNoPermitido`.

### 3. Una sola baja vigente por animal

- **Bloqueo**: `darDeBaja` bloquea la fila del animal (`lockForUpdate`) y comprueba que sigue `activa`; si no, 422 en `animal_id`: "Este animal ya está de baja". Si dos personas dan de baja el mismo animal a la vez, la segunda espera, ve el estado ya cambiado y recibe el 422.
- **Red de seguridad en la base de datos**: la columna generada `animal_vigente_id` (`CASE WHEN anulada_el IS NULL THEN animal_id END`) con índice único. Varias bajas anuladas del mismo animal valen (el índice único admite varios nulos), pero nunca dos vigentes. MariaDB y SQLite admiten columnas generadas, y Laravel las crea con `storedAs()`.
- **Alternativa**: índice único sobre `animal_id` y borrar la fila al anular. Más simple, pero se pierde la baja anulada.

### 4. Fechas con precisión y reglas entre fechas

- La fecha de baja se guarda como el nacimiento: con precisión `exacta`, `mes` (se guarda el día 1) o `anio` (el 1 de enero). No admite `desconocida`: toda baja tiene una fecha al menos aproximada. La normalización del nacimiento se saca a un método de la enumeración `PrecisionFecha` para usarla en los dos sitios.
- La API admite cualquier precisión en cualquier baja; es la interfaz la que solo ofrece la fecha exacta al dar de baja un animal del rebaño (decisión 10).
- **Reglas** (en la baja, en el alta y en la edición del animal):
  - Ninguna fecha puede ser posterior a hoy.
  - La compra no puede ser anterior al nacimiento, y la baja no puede ser anterior al nacimiento ni a la compra.
  - **Con fechas aproximadas solo se rechaza lo que es seguro que está mal**: una fecha aproximada representa un periodo (un mes o un año), y se compara el **final** del periodo de la fecha que debe ser posterior con el **principio** del periodo de la que debe ser anterior. Ejemplo: nacimiento exacto 10/05/2021 y baja "2021" (solo el año) se acepta, porque la baja pudo ser en diciembre; baja "2020" se rechaza.
  - Al editar un animal de baja, se comprueba también que el nacimiento y la compra nuevos no queden después de su baja vigente.

### 5. Causa de muerte de una lista fija

Enumeración `CausaMuerte`: `enfermedad`, `parto`, `accidente`, `ataque_animales`, `vejez`, `desconocida`, `otra`. En la interfaz: "Enfermedad", "Problemas en el parto", "Accidente", "Ataque de animales", "Vejez", "Desconocida" y "Otra".

- Obligatoria si el motivo es `muerte`; prohibida en venta y sacrificio (al cambiar el motivo al corregir, el cliente la envía vacía).
- `detalle`: texto libre opcional en todos los motivos (por ejemplo, la enfermedad concreta, el destino de la venta o el motivo del sacrificio).
- **Lista fija y no editable**: se puede agrupar en estadísticas y no necesita pantalla de ajustes. Si hace falta otra causa, es un cambio pequeño de código; mientras, "Otra" con su detalle.

### 6. API de bajas

Dentro del grupo `auth:sanctum`, con `{baja}` restringido a UUID.

| Método y ruta | Qué hace |
|---|---|
| `POST /api/bajas` | Da de baja un animal activo (201) |
| `PUT /api/bajas/{baja}` | Corrige motivo, fecha, precisión, causa y detalle de una baja vigente |
| `POST /api/bajas/{baja}/anular` | Anula la baja (200); anular una ya anulada no hace nada (200) |

- Cuerpo del alta: `{ id, animal_id, motivo, fecha, precision_fecha, causa, detalle }`. `id` obligatorio, UUID y no repetido (422 si ya existe, como en animales y lotes).
- **Las tres responden con el animal en formato de ficha** (con su baja vigente o sin ella), no con la baja: la pantalla que llama siempre acaba mostrando la ficha y actualizando el censo en memoria, así que se ahorra una petición.
- Corregir una baja anulada: 422 "Esta baja está anulada y no se puede corregir". La corrección actualiza `modificado_por` de la baja, no los datos del animal.
- **Anular es idempotente** (como archivar un lote): en la fase 2, si la petición se reenvía, no da error.
- No hay listado de bajas ni ruta para ver una suelta: hoy solo se consultan a través del animal.
- **Censo**: el listado añade a cada animal `fecha_compra`, `procedencia` y `baja` (los datos propios de su baja vigente, o nulo); la ficha añade además en `baja` quién la registró (`creado_por`). Se carga con una relación `bajaVigente()` (`hasOne` con `anulada_el` nulo) y `with()`: una consulta más para todo el censo.

### 7. Alta histórica en la misma ruta del alta

`POST /api/animales` acepta un objeto opcional `baja: { id, motivo, fecha, precision_fecha, causa, detalle }`. Si viene:

- El animal se crea ya de baja y su baja se guarda en la misma transacción (`registrarHistorica`): o se guardan los dos o ninguno.
- `tipo_electronico` y `origen` pueden ir vacíos ("no se sabe"), la fecha de compra es opcional y `lote_id` no se admite (422): un animal que ya no está no entra en un lote ni genera movimiento.
- Siguen siendo obligatorios el `id`, el código oficial (formato y único) y el sexo (lo exigen las reglas de madre y padre), además de la precisión del nacimiento (que puede ser `desconocida`).
- **Alternativa**: crear el animal y después llamar a `POST /api/bajas`. Son dos peticiones que pueden quedar a medias (un animal activo que no debería estarlo) y obligaría a crearlo activo con datos incompletos.

### 8. Datos que pueden faltar y datos de compra

- Migración: `tipo_electronico` y `origen` pasan a admitir nulo, y se añaden `fecha_compra` (date, nulo) y `procedencia` (string(100), nulo).
- **Reglas** en `DatosAnimalRequest` según el estado que tendrá el animal (activo en un alta normal o en la edición de un activo; de baja en un alta histórica o en la edición de una baja):
  - Activo: `tipo_electronico` y `origen` obligatorios; con origen `comprada`, `fecha_compra` obligatoria.
  - De baja: los tres opcionales.
  - En los dos casos, `fecha_compra` y `procedencia` solo se admiten con origen `comprada` (el cliente las envía vacías al cambiar a otro origen).
- Un animal al que se le anula la baja puede quedar activo con algún dato sin saber. No se impide anular por eso: la anulación corrige un error y debe ser inmediata. La próxima vez que se edite, el formulario pedirá los datos que faltan.
- `AnimalResource` y el frontend tratan esos campos como opcionales (en la ficha, "No consta"; sin etiqueta de identificador electrónico).

### 9. Anular: el animal vuelve activo y conserva su lote si sigue activo

Al anular, dentro de una transacción el servicio bloquea la fila del animal y, si tiene lote, **la fila de su lote** (el mismo bloqueo que usan el archivado y los movimientos), y después:

- Si el lote está activo (o no tiene lote): el animal vuelve a `activa` y **conserva su lote**. Lo normal es anular justo después del error, con el animal todavía en su lote de siempre.
- Si el lote está archivado: el animal vuelve a `activa` y **sale del lote** con `CambiosLote` (queda un movimiento del lote a "sin lote").
- Como el archivado bloquea la misma fila antes de contar los animales activos, si a la vez se archiva el lote y se anula la baja de uno de sus animales, o el archivado ve al animal ya activo y responde 422, o la anulación ve el lote ya archivado y saca al animal: nunca queda un lote archivado con animales activos.
- La baja queda con `anulada_el` y `anulada_por`, y el animal con el usuario como último en modificarlo.

> En la pregunta inicial se planteó que el animal volviera siempre "sin lote". Esta decisión, confirmada en la revisión, lo deja en su lote si el lote sigue activo, que es el caso habitual de una baja equivocada, y solo lo saca si el lote está archivado.

### 10. Frontend

**API y componentes**
- `src/api/bajas.js`: `darDeBaja(datos)`, `corregirBaja(id, datos)` y `anularBaja(id)`. Las tres devuelven el animal.
- `src/componentes/CampoFechaPrecision.jsx`: se sacan del formulario del animal los campos de fecha con precisión (precisión, fecha completa, mes y año, solo año) para usarlos también en la baja. Con una opción para ofrecer o no "Desconocida". Las pruebas actuales del formulario siguen valiendo.
- `src/bajas/CamposBaja.jsx`: motivo (grupo de opciones Venta / Muerte / Sacrificio), fecha (solo exacta, o con precisión), causa (grupo de opciones grande, solo si el motivo es Muerte) y detalle (área de texto con una ayuda distinta para cada motivo). Lo usan la pantalla de baja y el alta histórica.
- `BuscadorAnimal` admite filtrar por estado y deja el sexo como opcional; la baja lo usa con solo animales activos de los dos sexos.
- Textos nuevos en `textosAnimal.js`: motivos, causas y "No se sabe".

**Pantalla de baja** (`FormularioBaja`)

| Dirección | Pantalla |
|---|---|
| `/rebano/baja` | "Dar de baja" eligiendo el animal (desde el menú Registrar) |
| `/rebano/:id/baja` | "Dar de baja" ese animal (desde su ficha) |
| `/rebano/:id/baja/editar` | "Corregir baja" |

- `baja` es un segmento fijo y gana a `:id`, como `nuevo`, `sin-fotos` y `lotes`.
- **Campo Animal**: desde el menú, un botón "Elegir animal" que abre el buscador (solo activos) y, una vez elegido, muestra el animal con "Cambiar"; desde la ficha, el animal viene fijado. Si la dirección es de un animal ya de baja, en lugar del formulario se explica que ya está de baja, con un enlace para corregir la baja.
- **Al dar de baja** la fecha es solo exacta y por defecto hoy, el motivo no tiene ningún valor elegido (para que no se registre una venta por no fijarse) y el botón es "Dar de baja", en rojo (variante `peligro`). No hay diálogo de confirmación: la baja se puede anular.
- **Al corregir**, la fecha muestra su precisión y se puede cambiar; el botón es "Guardar".
- Funciona como el resto de formularios: comprueba los obligatorios antes de llamar a la API, genera el UUID en el alta, "Guardando…", errores en su campo (los de `animal_id` y los generales, en el aviso de encima del botón) y, al terminar, `guardarEnCenso(animal)` y abre la ficha sin dejar el formulario en el historial.

**Ficha**
- Si está de baja: bajo la tarjeta DNI, un bloque "De baja" con el motivo, la fecha (con "(aprox.)" si no es exacta), la causa, el detalle y "Registrada por {nombre}", y los botones "Corregir" y "Anular baja". Anular pide confirmación con `DialogoConfirmar` ("¿Anular la baja?"), con un texto que explica qué va a pasar según el lote que tiene la ficha: el animal volverá al rebaño como activo y, si su lote está archivado, volverá sin lote (si el lote está activo, seguirá en él). Al terminar, la ficha y el censo se actualizan y un mensaje de resultado dice si el animal ha quedado sin lote, comparando su lote antes y después: el diálogo avisa con lo que se sabe al abrirlo, pero el mensaje se basa en lo que ha pasado de verdad (otra persona podría haber archivado el lote entre medias).
- Si está activo: un botón "Dar de baja" (variante `peligro`, secundario) al final de la pestaña Datos, lejos de "Editar" para no pulsarlo por error.
- Pestaña Datos: "Compra" (fecha) y "Procedencia" solo si el origen es comprada; "No consta" en el origen si no se sabe.

**Formulario del animal**
- En el alta, primera pregunta "¿Sigue en el rebaño?" con "Sí" (por defecto) y "No, ya no está (alta histórica)". Con "No": aparecen los campos de la baja (con precisión de fecha), el campo Lote se oculta, el identificador electrónico y el origen ofrecen además "No se sabe", y las etiquetas "(obligatorio)" solo quedan en código, sexo, motivo, fecha de baja y causa (si es muerte). El título pasa a "Alta histórica".
- La edición no muestra esa pregunta (la baja se gestiona desde la ficha), pero si el animal está de baja ofrece también "No se sabe" en identificador electrónico y origen.
- Con origen "Comprada": "Fecha de compra" (obligatoria salvo en el alta histórica y en animales de baja) y "Procedencia (opcional)".

**Rebaño y menú**
- La etiqueta de baja de la tarjeta pasa a "Baja: venta", "Baja: muerte" o "Baja: sacrificio".
- La acción "Baja" del menú Registrar enlaza a `/rebano/baja`.

### 11. Seeders: UUID fijos y bajas de prueba

- **Mejora pendiente del cambio de lotes**: `CensoPruebaSeeder` da a cada animal de prueba un UUID fijo derivado de su número (`00000000-0000-4000-8000-00000000000N`) y comprueba si existe **por UUID**, no por crotal. Si existe, no lo toca (aunque se haya cambiado su crotal a mano: ya no se duplica). Si no existe pero su crotal ya lo usa otro animal, se salta ese animal en lugar de fallar por el índice único. `LotesPruebaSeeder` pasa a localizar los animales por esos UUID.
- **Datos de compra de prueba**: los animales de prueba comprados reciben una fecha de compra inventada posterior a su nacimiento y una procedencia claramente falsa ("Procedencia de prueba").
- **`BajasPruebaSeeder`** (solo en desarrollo y pruebas, después de `LotesPruebaSeeder`):
  - Da de baja, con el servicio, unos pocos animales de prueba fijos (alguno dentro de un lote): al menos una venta, una muerte con causa y detalle, y un sacrificio. Solo los que siguen activos y **no han tenido nunca una baja**, para no rehacer nada que se haya anulado a mano en desarrollo.
  - Crea un par de altas históricas con UUID y crotales de prueba fijos fuera del rango de los activos, una con fecha de baja aproximada y datos sin saber. No las duplica.
  - Las bajas de prueba también llevan UUID fijos.

## Risks / Trade-offs

- [El estado del animal y su baja podrían discrepar] → Solo el servicio de bajas los cambia, siempre en la misma transacción; las pruebas comprueban los dos después de cada operación; el índice único de la columna generada impide dos bajas vigentes.
- [Dos personas dan de baja el mismo animal a la vez] → Bloqueo de la fila del animal y comprobación del estado (decisión 3). SQLite, que usan las pruebas, ignora los bloqueos: se comprueba a mano en MariaDB con dos procesos, como se hizo con los lotes, y el índice único hace de red de seguridad en los dos motores.
- [Anular la baja mientras se archiva su lote] → Ambos bloquean la fila del lote (decisión 9). Se comprueba igual, a mano en MariaDB (`tests/Manual/concurrencia-bajas.php`).
- [Error 1020 de MariaDB si una transacción lee antes de bloquear] → Con `innodb_snapshot_isolation` (activado por defecto en MariaDB 11.6 o posterior), la primera lectura normal fija lo que ve la transacción, y bloquear después una fila que otra persona ha cambiado da el error 1020. La comprobación manual lo detectó en la primera versión de `anular()`; ahora el lote se lee antes de abrir la transacción y lo primero dentro es bloquear. Regla para los servicios: dentro de una transacción, bloquear antes de hacer cualquier lectura normal. Revisadas todas las transacciones existentes: el alta y la edición de un animal con lote (`AnimalController`) no la cumplían (leían el lote sin bloquearlo y la edición bloqueaba el animal antes que el lote); se corrigen bloqueando el lote de destino lo primero, y el script de concurrencia de lotes lo comprueba con dos escenarios nuevos y su contraprueba.
- [`tipo_electronico` y `origen` pueden ser nulos y hay código que da por hecho que no lo son] → `AnimalResource` (`->value` sobre nulo), los textos del frontend y el formulario de edición. Las pruebas cubren un animal histórico sin esos datos en el listado, la ficha y la edición.
- [Columnas generadas en SQLite] → Laravel las admite con `storedAs()` en las dos bases de datos. Si la prueba de migración falla en SQLite, se deja solo el bloqueo y la comprobación en el servicio, y se anota.
- [Comparar fechas aproximadas puede aceptar alguna combinación imposible] → Es intencionado: con datos de memoria es mejor aceptar algo dudoso que impedir registrar la oveja. Solo se rechaza lo que es seguro que está mal (decisión 4).
- [Un animal reactivado al anular puede tener datos sin saber] → Se acepta (decisión 8); el formulario los pide al editarlo.
- [Con la fecha de baja del servidor en fase 2] → No aplica: la fecha de la baja la escribe el usuario. Solo `anulada_el` y las marcas de tiempo son del servidor, como en los movimientos de lote.

## Migration Plan

1. Migraciones nuevas, en este orden: columnas de compra y campos que admiten nulo en `animales`, y tabla `bajas`. No cambia ningún dato: los animales actuales siguen activos y sin fecha de compra.
2. Volver atrás: el `down()` de cada migración deshace la suya (primero `bajas`, después las columnas). Devolver `tipo_electronico` y `origen` a obligatorios falla si ya hay altas históricas sin esos datos; en desarrollo, `php artisan migrate:rollback --step=2` sobre una base sin altas históricas.
3. No hay datos reales que migrar.
4. **Base de datos de desarrollo**: los animales de prueba que ya existen tienen UUID aleatorios. Con el seeder nuevo no se duplican ni dan error (se saltan por el crotal), pero tampoco reciben los UUID fijos, así que `BajasPruebaSeeder` no encontraría sus animales. Para tener las bajas de prueba hay que rehacer la base de datos de desarrollo (`php artisan migrate:fresh --seed`). **Se hará solo si el usuario lo autoriza**, porque vacía todas las tablas de desarrollo.

## Open Questions

- Ninguna. Confirmado en la revisión: al anular una baja, el animal conserva su lote si sigue activo y queda sin lote si está archivado (decisión 9); rehacer la base de datos de desarrollo en la tarea 6.7, revisando antes qué se pierde y si quedarían fotos huérfanas (plan de migración, paso 4).
