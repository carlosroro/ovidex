## Context

Estado actual:
- **Inicio** es una pantalla vacía.
- **Cada módulo guarda lo suyo en su tabla**: `bajas`, `movimientos_lote`, `conteos`, `fotos` y `operaciones_material`. El diseño de `material` dejó para este cambio decidir si hacía falta una tabla de actividad común.
- **Hay acciones sin rastro suficiente** (decisión 1).
- **Concurrencia**: MariaDB 11.8. La primera lectura normal de una transacción fija lo que ve, y cambiar después una fila que otra persona ha modificado da el error 1020. CLAUDE.md recoge las dos formas de tratarlo.
- **Frontend**: los datos compartidos viven en «providers», el único sitio que sabe de dónde salen. El censo, los lotes y los conteos de hoy ya tienen el suyo.

Decisiones tomadas con el usuario:
- Tabla nueva. La entrada se guarda en la misma transacción que la operación, un reenvío no crea otra, y se guardan datos y referencias, no frases.
- Pruebas de que cada operación deja su entrada.
- En las ediciones se guarda cada campo con su valor anterior y el nuevo; de las notas, solo que cambiaron.
- Lo corregido o anulado se ve en dos entradas: la original, marcada, y la corrección.
- En Avisos, de momento, solo el conteo de hoy.
- Editar un animal o un lote y corregir una baja envían y aplican solo los campos modificados (decisión 15).
- Cada entrada guarda la hora en que se hizo y la hora en que llegó al servidor (decisión 5).

## Goals / Non-Goals

**Goals:**
- Que ninguna operación se guarde sin su entrada, ni al revés.
- Que una operación en grupo sea una sola línea.
- Que cargar una parte cueste lo mismo con un mes de datos que con diez años.
- Que un módulo nuevo añada su actividad sin tocar la consulta ni las pantallas.
- Que en la fase 2 cambie de dónde sale la lista, pero no el modelo ni las pantallas.

**Non-Goals:**
- Un registro de auditoría completo: las tablas de cada módulo siguen siendo la fuente de sus datos.
- Entradas pendientes y copia local.
- Decidir por la hora del móvil qué edición de un animal, un lote o una baja vale: hoy vale la última que llega (decisión 15).

## Decisions

### 1. Una tabla nueva, y no una unión de las que existen

| | Unir las tablas que existen | Tabla `actividades` |
|---|---|---|
| Duplicar datos | Nada | Poco: referencias y datos mínimos |
| Acciones sin rastro | No se pueden mostrar | Cubiertas |
| Operaciones en grupo | Hay que adivinarlas por la hora | Una operación, una fila |
| Con años de datos | Ordenar la unión de 6 tablas o más | Un índice por fecha |
| Fase 2 | Repetir la unión en JavaScript | Una lista más que sincronizar |
| Módulo nuevo | Ampliar la consulta común | Añadir un tipo y una llamada |
| Riesgo | Limitada por lo que guarda cada tabla | Olvidarse de registrar (decisión 9) |

Acciones que hoy no dejan rastro suficiente:

| Acción | Qué queda hoy | Con este cambio |
|---|---|---|
| Editar un animal | El último que lo tocó, que pisa cualquier baja o movimiento | Campos con antes y después |
| Editar un lote | El último que lo tocó | Campos con antes y después |
| Archivar o reactivar un lote | El último que lo tocó | Una entrada propia |
| Corregir una baja | El último que la tocó; se pierde lo anterior | Campos con antes y después |
| Borrar una foto de un animal | Nada | Una entrada |
| Cargar desde Excel | Animales sueltos | Una entrada con cuántos |
| Contar varios lotes | Conteos sueltos | Una entrada por envío y día |
| Subir varias fotos | Fotos sueltas | Una entrada por tanda |

### 2. Tabla `actividades`

| Columna | Tipo | Notas |
|---|---|---|
| `id` | UUID, clave primaria | Lo genera el servidor |
| `tipo` | string(30) | Enumeración `TipoActividad` |
| `operacion_id` | UUID | La operación que la produjo (decisión 3) |
| `ficha_type`, `ficha_id` | string(20) y UUID, nulos | `animal`, `lote` o `material`. Nulos si no es de una sola ficha |
| `datos` | JSON, nulo | Lo mínimo para contar la operación |
| `tanda_id` | UUID, nulo, con índice | Solo en `foto_borrada`: la tanda que tenía la foto (decisión 4) |
| `hecha_el` | datetime (UTC) | Cuándo se hizo, tal como lo dice el móvil (decisión 5) |
| `ordenada_el` | datetime (UTC) | Hora con la que se ordena y que se muestra (decisión 5) |
| `creado_por` | UUID, nulo, FK a `users` (`nullOnDelete`) | Siempre el usuario de la sesión |
| `created_at`, `updated_at` | timestamps | `created_at`: cuándo llegó al servidor. La API lo da como `recibida_el`, igual que en material |

Índices: único (`tipo`, `operacion_id`), (`ordenada_el`, `id`) para la lista y (`ficha_type`, `ficha_id`, `ordenada_el`) para las marcas de las bajas y, más adelante, la pestaña Historial.

- `lote` se añade al `morphMap`.
- **Qué va en `datos` y qué se lee de su tabla**: si el registro de origen no cambia nunca (un conteo, una operación de material), solo se guarda la referencia. Si puede cambiar (una baja), se copia lo mínimo, porque la entrada tiene que contar lo que se hizo entonces y no lo que pone ahora.
- **Los nombres no se copian**: el crotal, el nombre del lote o el del material se leen al mostrar. Si se corrigen, la actividad antigua muestra el nombre actual, que es con el que se encuentra la ficha.
- Las entradas no se editan ni se borran desde la API.

### 3. Tipos, referencias y reenvíos

| Tipo | `operacion_id` | Ficha | `datos` |
|---|---|---|---|
| `animal_alta` | id del animal | animal | `lote_id` si entró en uno |
| `animal_alta_historica` | id del animal | animal | `motivo` |
| `animal_edicion` | lo genera el servidor | animal | `cambios` |
| `censo_cargado` | lo genera el servidor | — | `creados`, `activos`, `bajas` |
| `animales_movidos` | `operacion_id` del movimiento | el animal si es uno; si son varios, el lote de destino | `cantidad`, `lote_destino_id` y, si todos salen del mismo, `lote_origen_id` |
| `baja` | id de la baja | animal | `motivo`, `fecha`, `precision_fecha`, `causa` |
| `baja_corregida` | lo genera el servidor | animal | `baja_id`, `cambios` |
| `baja_anulada` | id de la baja | animal | `lote_id` si salió de un lote archivado |
| `lote_alta` | id del lote | lote | — |
| `lote_edicion` | lo genera el servidor | lote | `cambios` |
| `lote_archivado`, `lote_reactivado` | lo genera el servidor | lote | — |
| `conteo` | id del primer conteo nuevo de la entrada | — | `fecha`, `conteos` (ids), `correcciones` |
| `fotos_anadidas` | id de la tanda | la primera del grupo | — |
| `foto_borrada` | id de la foto | animal o material | — (la tanda de la foto va en la columna `tanda_id`) |
| `material_alta`, `material_edicion` | id de la operación de material | material | — |

- **Un reenvío no crea otra entrada** porque cada servicio ya reconoce el suyo y no llega a registrar nada. El índice único es la segunda barrera: si algo se escapara, fallaría la operación entera.
- **Guardar sin cambiar nada no es actividad**: una edición con los mismos valores, mover animales que ya estaban en el destino, archivar un lote archivado, anular una baja anulada o cargar un archivo que ya estaba.
- **`cambios`** es una lista `{ campo, antes, despues }`. Una fecha y su precisión son un solo campo, como en material. En el lote, la madre y el padre se guarda el id y el nombre se resuelve al leer. De `notas` y del `detalle` de una baja solo se guarda el campo, sin valores.
- Editar un animal cambiándole también el lote es **una** entrada `animal_edicion` con el lote entre sus cambios.

### 4. Operaciones en grupo

- **Excel**: una entrada. Los movimientos a cada lote y las bajas históricas de la carga no dejan la suya.
- **Movimiento**: una entrada, sea cual sea la cantidad.
- **Conteos**: una entrada por envío y día. `correcciones` es en cuántos de sus lotes ya había un conteo de ese día hecho antes (uno que llega tarde y pierde no corrige nada); si son todos, se cuenta como «Corrigió el conteo».
- **Fotos**: se suben de una en una, en peticiones distintas, así que el servidor no puede saber cuáles van juntas. El navegador genera un UUID de **tanda** y lo envía con cada foto (`tanda_id`, opcional; sin él, cada foto es su propia tanda). Una tanda es una visita a la ficha o un recorrido completo de «Ovejas sin fotos». Así, hacer las fotos de 30 ovejas seguidas es una línea.
  - El número de fotos y de fichas no se guarda: se cuenta al leer. Las que siguen están en `fotos`, que lleva una columna nueva `tanda_id` con índice; las borradas, en sus entradas `foto_borrada`, que guardan la tanda en una columna `tanda_id` de `actividades`, también con índice (dentro de `datos` habría que recorrer la tabla). Las añadidas son la suma. Así no hay un contador que actualizar ni que se pueda desajustar.
  - **Si después se borra alguna**, la entrada sigue diciendo cuántas se añadieron e indica cuántas se han borrado: «Añadió 4 fotos · 1 borrada». Si se borran todas, sigue ahí: «Añadió 4 fotos · todas borradas». Sustituir una cara o un costado no es borrar: la foto pasa a la galería y sigue en su tanda.
  - **Alternativa descartada**: unir las fotos subidas con pocos minutos de diferencia. Depende de la cobertura y falla en la fase 2, cuando se envíen todas al llegar a casa.

**Operaciones dentro de otras.** `CambiosLote::mover()` se usa suelto y también desde el alta, la edición, la anulación y la carga. Se separa en dos: `mover()`, que registra, y `aplicarMovimiento()`, que no, para usarlo dentro de otra operación. `Bajas::registrarHistorica()` nunca registra: lo hace quien la llama (el alta o la carga).

### 5. Las horas de una entrada

| Hora | Qué es | De dónde sale |
|---|---|---|
| `hecha_el` | Cuándo se hizo | La del móvil en conteos (`contado_el`) y material (`cambiado_el`). En lo demás, la del servidor, porque esas peticiones aún no envían hora |
| `created_at` | Cuándo llegó | La del servidor |
| `ordenada_el` | La que ordena la lista y se muestra | `hecha_el`, salvo si el móvil iba más de 2 minutos adelantado: entonces, la del servidor. Es la regla de `HoraDelMovil`, que ya usan conteos y material |

- **La lista se ordena por cuándo se hizo, no por cuándo llegó.** Un conteo de ayer enviado hoy aparece ayer.
- Un móvil adelantado no puede dejar una entrada fija arriba, y `hecha_el` conserva lo que marcaba.
- En la fase 1 hace falta conexión para guardar, así que en lo que no envía hora las dos coinciden. Las columnas quedan listas para cuando la envíe (decisión 13).
- **Cuándo se ve la llegada**: si llegó más de una hora después de hacerse, la entrada añade «Llegó el 11/01/2026 a las 21:10». Si el móvil iba adelantado, lo indica, como el historial de material.
- En una entrada con varios conteos, las horas son las del último. Una tanda de fotos conserva las de la primera: no salta de sitio al añadir más.

### 6. Registrar dentro de la transacción

`RegistroActividad::registrar()` recibe el tipo, el id de la operación, la ficha, los datos, las horas y el usuario, y añade la fila. Conteos y material le pasan también la hora de orden que ya han decidido, para que no se calcule dos veces. Si no hay una transacción abierta, lanza un error: es un fallo de programación.

- **Nada de eventos de Eloquent.** Saltarían una vez por fila (cien en una carga), no conocen la operación ni al usuario, y varias operaciones escriben con `insert()` y `update()`, que no los lanzan.
- `LoteController` (crear y editar) y el borrado de fotos de animales no usan hoy una transacción: pasan a usarla.

**Bloqueos**, según la regla de CLAUDE.md:
- **Editar un animal**: el valor anterior tiene que ser el real, no el leído al empezar la petición. La transacción bloquea el lote de destino (si se envía), después el animal, lo lee de nuevo y entonces valida, compara y guarda. El orden lote → animal no cambia. Esto evita el choque de dos guardados simultáneos; que un formulario antiguo no pise lo de otra persona lo resuelve la decisión 15.
- **Editar un lote**: igual, con su fila.
- **Corregir una baja**: se bloquean el animal y después la baja, en el mismo orden que al anularla. El animal hace falta porque la fecha de la baja se comprueba con su nacimiento y su compra, que otra persona podría estar editando.
- **Tanda de fotos**: dos fotos de la misma tanda pueden llegar a la vez y las dos necesitan la misma entrada. Se escribe con `upsert` sobre (`tipo`, `operacion_id`) y es **lo primero de la transacción**, antes de bloquear la ficha y de cualquier lectura: la segunda espera a la primera y la encuentra. Si se hiciera al final, la segunda ya habría leído y MariaDB daría el error 1020. Vale también para las fotos de material, donde va antes de bloquear el material. El orden es siempre tanda → ficha.
- **El resto** solo añade una fila propia: no hay con qué chocar.
- **Conteos** ya repite la operación entera si choca. Al repetirla, los conteos existen y no se registra nada.

### 7. Marcas: se calculan al leer

| Marca | Cuándo |
|---|---|
| `anulada` | Entrada `baja` o `baja_corregida` cuya baja está anulada |
| `corregida` | Entrada `baja` con una corrección posterior, o `conteo` en el que ya no vale ninguno de sus conteos |
| `corregida_en_parte` | `conteo` en el que algunos valen y otros no |
| `no_aplicada` | `material_edicion` en la que no se aplicó ningún cambio |
| `no_aplicada_en_parte` | `material_edicion` en la que se aplicaron solo algunos |
| `borradas` | `fotos_anadidas` de la que no queda ninguna foto |
| `borradas_en_parte` | `fotos_anadidas` de la que se han borrado algunas. Sus `datos` dicen cuántas se añadieron y cuántas se han borrado |

- `anulada` gana a `corregida`.
- No se guardan: así corregir algo nunca obliga a cambiar entradas viejas, y una marca no puede contradecir a los datos.
- Qué conteo vale lo decide `Conteos`, como hasta ahora: no se repite la regla. Si un lote se contó y se corrigió en el mismo envío, cuenta el que valía de los dos.
- En material, un campo enviado sin cambiar de valor no cuenta para la marca ni se muestra, como en el historial de la ficha.
- **No dependen de la página**: se buscan en las tablas de cada módulo (o, en las correcciones de bajas, por el animal), nunca entre las demás entradas de la página. La original lleva su marca aunque la corrección esté en otra.
- Una edición de material que después otra persona cambia de nuevo no lleva marca: se aplicó, y el cambio siguiente tiene su propia entrada.

### 8. Consulta por partes

`GET /api/actividad?cantidad=20&cursor=…` → `{ data: [...], siguiente: "…" | null }`, de lo más reciente a lo más antiguo.

Cada entrada lleva `id`, `tipo`, `operacion_id`, `hecha_el`, `ordenada_el`, `hora_adelantada`, `recibida_el`, `autor`, `ficha` (`{ tipo, id, nombre }`; en un animal, el nombre es su crotal), `datos` ya completados y `marca`. En `datos`, cada referencia llega con su nombre: `lote_id` se convierte en `lote: { id, nombre }`. Los cambios de material llevan los nombres de su historial (`valor_anterior`, `valor_nuevo`, `aplicado`), para reutilizar sus textos.

- **Cursor y no número de página.** El cursor dice «a partir de esta entrada», así que MariaDB va directa con el índice (`ordenada_el`, `id`), sin recorrer las anteriores. Además, si llega una entrada nueva mientras se lee, no se repite ni se salta ninguna. Se usa `cursorPaginate()` de Laravel.
- **Una que llega tarde entre dos páginas** ocupa el sitio de cuando se hizo. Si cae en lo que falta por leer, sale al llegar a ella. Si cae en lo ya leído, no sale con «Ver más»: aparece en su sitio al actualizar la lista (decisión 12). Las demás no se mueven en ningún caso.
- `cantidad` va de 1 a 100; por defecto, 20. Un cursor mal formado responde 422: Laravel lo ignoraría y devolvería otra vez el principio.
- **Detalles por módulo.** Una clase por módulo (`DetalleBajas`, `DetalleConteos`, `DetalleFotos`, `DetalleMaterial`) recibe **todas** las entradas suyas de esa parte y completa datos y marcas con unas pocas consultas. Fichas, lotes y autores se cargan igual. El número de consultas no depende de cuántas entradas haya: con todos los tipos en la página son 11.
- El rendimiento se comprueba en MariaDB con 100.000 entradas inventadas, mirando con `EXPLAIN` que usa el índice, también en una parte muy antigua.

### 9. Que nadie se olvide de registrar

1. **Una prueba por operación**: la hace por la API y comprueba tipo, autor, ficha y datos, y que hay exactamente una entrada.
2. **Todo o nada**: con un registro que falla a propósito, ninguna operación guarda nada; y si falla la operación, no queda la entrada.
3. **Inventario de rutas** (`ActividadInventarioTest`): la prueba recorre las rutas `POST`, `PUT`, `PATCH` y `DELETE` de la API y exige que cada una esté en una lista con los tipos que deja, o marcada como «sin actividad» (entrar, salir y validar una carga). Una ruta nueva hace fallar la prueba hasta que se decida, con un mensaje que explica los pasos. Cada operación de la lista se ejecuta de verdad, y con ella se comprueban también su entrada y el «todo o nada».

**Añadir actividad desde un módulo nuevo:**
1. Su caso en `TipoActividad`.
2. `registrar()` dentro de la transacción de su servicio.
3. Si necesita leer algo más o tiene marcas, su clase de detalle.
4. Su icono, su texto y su enlace en el frontend.

No cambian la tabla, la consulta ni las pantallas. Se resume en CLAUDE.md.

### 10. Textos y enlaces en el frontend

`actividad/tipos.js` tiene, por tipo, su icono, su texto y su enlace. Son funciones puras: en la fase 2 servirán igual para las entradas pendientes, que el servidor aún no conoce.

| Entrada | Ejemplo | Enlace |
|---|---|---|
| Alta, edición, baja | «Dio de baja ES 0000 0000 0001 por venta» | Ficha del animal |
| Movimiento de varios | «Movió 40 animales a Lote de prueba A» | El lote de destino |
| Varios sacados de su lote | «Sacó 5 animales de Lote de prueba A» | Rebaño con el filtro «Sin lote» (`/rebano?lote=sin`) |
| Carga desde Excel | «Cargó 100 animales desde Excel · 90 activos y 10 de baja» | Rebaño: `/rebano` si son todos activos, `?estado=todos` si hay de los dos y `?estado=baja` si son todos de baja |
| Lote | «Archivó Lote de prueba B» | El lote |
| Conteo | «Contó 3 lotes · Falta 1» | El día en el historial de conteos |
| Fotos | «Añadió 4 fotos a ES 0000 0000 0001», «Añadió fotos a 12 animales» y, si se han borrado, «· 1 borrada» o «· todas borradas» | La ficha; si son varias, Rebaño |
| Material | «Comedero de prueba · Cantidad: de 10 a 8» | Ficha del material |

- Estos enlaces abren la lista **como está ahora**: «Sin lote» muestra todos los animales sin lote, no solo los de esa operación, y Rebaño no distingue los de una carga.
- Los textos de los campos de material reutilizan `material/historial.js`, para que digan lo mismo que la ficha.
- Con más de dos campos cambiados se nombran los campos, sin los valores.
- **Un tipo desconocido** se muestra como «Hizo un cambio», con autor y hora y sin enlace. Pasará en la fase 2, cuando un móvil tenga una versión antigua de la app.
- Una prueba lee los casos de `TipoActividad.php` y comprueba que todos tienen texto.

### 11. Pantalla de Inicio

De arriba abajo, según el mockup:
1. **Fecha y saludo** («Buenos días», «Buenas tardes» o «Buenas noches», según la hora del móvil).
2. **Buscador** por crotal o nombre, con los resultados debajo mientras se escribe: hasta 5 animales activos y un enlace para verlos todos en Rebaño. Usa `filtrarAnimales()`. No basta con enviar la búsqueda con Intro, porque el teclado numérico del iPhone no tiene esa tecla.
3. **Cifras**: ovejas y carneros activos, contados como en los lotes (hembras y machos). Cada una abre Rebaño con su filtro. La tercera cifra del mockup, los corderos, no aparece.
4. **Avisos**: el conteo de hoy, con enlace a la pantalla de conteo. Usa `separarLotes()` y `resumenDelDia()`. Solo se muestra en naranja si faltan o sobran animales; «Sin contar» es neutro, porque hasta la noche es lo normal. Si no hay lotes que contar, no aparece la sección.
5. **Actividad reciente**: las 8 últimas entradas y «Ver toda la actividad».

Cada bloque carga y falla por separado: si no llega la actividad, las cifras se siguen viendo.

### 12. `ActividadProvider`

Guarda las entradas ya cargadas y las comparten Inicio y `/actividad`, para que al volver de una ficha siga cargado lo mismo.

- **Ver más** pide la siguiente parte y la añade. Es un botón y no una carga automática al bajar, como en Rebaño.
- **Al entrar y al volver a la app** se piden de nuevo, en una sola petición, tantas como había (máximo 100) y sustituyen a la lista. Mezclar solo las nuevas dejaría sin su marca una entrada que se acaba de anular. Si había más de 100, las demás se vuelven a pedir con «Ver más».
- Si falla al actualizar, se queda lo que había.

### 13. Qué queda preparado para la fase 2

- Cada móvil descargará `actividades` como una tabla más.
- Una operación pendiente se pintará con su tipo y su `operacion_id`, los mismos que tendrá en el servidor: al sincronizar, la entrada definitiva **sustituye** a la pendiente.
- Las operaciones que hoy no envían hora la enviarán, y será su `hecha_el`. Las ediciones de animales y lotes y las correcciones de bajas enviarán además un identificador, que será su `operacion_id`. Las entradas ya guardadas no cambian.
- **Entradas que llegan tarde**: se colocan en el día y la hora en que se hicieron, con «Llegó el…». Ejemplo: si la otra persona sincroniza el martes por la noche lo que hizo el lunes, aparece en el lunes, por debajo de lo ya visto del martes.
- Por eso lo recién llegado puede no estar entre las 8 entradas de Inicio. En la fase 2 se propone un aviso del tipo «Han llegado 12 entradas nuevas de la otra persona», que se podrá calcular con `created_at`. No forma parte de este cambio.
- Lo propio sin enviar se verá en su hora, marcado como pendiente.

### 14. Datos de prueba

`ActividadPruebaSeeder` crea unas 60 entradas inventadas repartidas en varios meses, de todos los tipos, sobre los datos de prueba que existan y con identificadores fijos: se puede lanzar solo y repetirlo sin duplicar. Los demás seeders que usan los servicios dejan además sus entradas.

### 15. Editar animales, lotes y bajas: solo los campos modificados

**El problema.** El formulario envía hoy la ficha entera y la API la aplica entera. Si una persona cambia la raza y otra, con el formulario abierto desde antes, guarda solo unas notas, la raza **vuelve atrás**. Y con este cambio sería peor: la actividad diría que la segunda persona cambió la raza, que no tocó. Con los lotes y la corrección de una baja pasa lo mismo. Por eso se arregla aquí y antes de registrar ediciones.

**La solución.**
- **El formulario envía solo lo que ha cambiado** respecto a la ficha que cargó. Para comparar, prepara las dos versiones con la misma función, así un espacio de más no cuenta como cambio. Si no ha cambiado nada, no llama a la API y vuelve a la ficha.
- **La API aplica solo lo que recibe.** Un campo que no llega se queda como está; para vaciarlo se envía `null`. Laravel ya admite `PATCH` en estas rutas: la app pasa a usarlo, y `PUT` hace lo mismo.
- **Campos que van juntos**: cada fecha con su precisión. Se envían y se registran como uno.
- **Campos que dependen de otros**: si llega el sexo hembra, el servidor quita la marca de reproductor; si llega un origen distinto de comprada, quita los datos de compra; si llega un motivo de baja distinto de muerte, quita la causa. Así no queda una mezcla imposible si otra persona los acababa de rellenar. Lo que se quite consta entre los cambios.
- **Se valida la ficha resultante**: la guardada más lo recibido, con las reglas de siempre y **con la ficha ya bloqueada**, como hace la carga desde Excel. Ejemplo: si alguien pone que nació en la explotación mientras otra persona escribe su fecha de compra, la segunda recibe un 422 en ese campo.
- **Reintento tras perder la respuesta**: los campos de un envío que quizá llegó se vuelven a enviar aunque se hayan dejado como al principio, igual que en material.
- Si nada cambia de verdad, no se actualiza el último en modificarla ni queda actividad.

**Si las dos tocan el mismo campo**, vale la última que llega y quedan las dos entradas: la segunda muestra como valor anterior el que puso la primera. Aquí no se usa la hora del móvil como en material: con conexión, el orden de llegada es el de guardado. En la fase 2 hará falta, y se podrá decidir con `hecha_el`.

**Alternativas descartadas.** Rechazar el guardado si la ficha ha cambiado («recarga y vuelve a empezar»): obliga a repetir el trabajo aunque no choque nada. Copiar las tablas de operaciones de material: es lo que pedirá la cola de pendientes, y sin ella no aporta nada.

**Pruebas actuales que cambian**: `LoteEditarTest` comprueba que no enviar «se cuentan corderos» lo deja en «no», que es justo lo que se corrige, y las pruebas de los formularios de animal, de lote y de corregir baja que esperan la ficha entera en el envío.

## Risks / Trade-offs

- **Un módulo futuro se olvida de registrar** → inventario de rutas (decisión 9). No cubre lo que se haga por comandos, que hoy no tocan datos de la explotación.
- **Se tocan todos los servicios que guardan datos** → no cambian sus respuestas, sus pruebas actuales tienen que pasar sin modificarse (salvo las de la decisión 15), y se repiten los scripts de concurrencia.
- **Si falla el registro, falla la operación** → es lo que se busca. Solo añade una fila, así que es muy poco probable.
- **Una entrada puede aparecer más abajo de lo ya leído** si se hizo antes y llegó después → es su sitio correcto, e indica cuándo llegó. El aviso de lo recién llegado queda para la fase 2 (decisión 13).
- **La edición de animales, lotes y bajas cambia de comportamiento en la API** → solo la usa esta app. Una petición con todos los campos sigue dando el mismo resultado.
- **Una entrada antigua muestra el nombre actual de la ficha** → a cambio, siempre se reconoce. El cambio de nombre tiene su propia entrada.

## Migration Plan

1. Tres migraciones: crear `actividades`, añadir `tanda_id` (nula) a `fotos` y añadir `tanda_id` (nula, con índice) a `actividades`. Con su `down()`.
2. No se rellena nada hacia atrás.
3. Para volver atrás: revertir el código y las tres migraciones. No se pierde ningún dato de los módulos; sí el detalle de las ediciones, que solo está aquí.

## Open Questions

Ninguna.
