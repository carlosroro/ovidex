## Context

Estado actual:
- **Lotes**: tienen `cuenta_corderos` y estado `activo` | `archivado`. No se borran.
- **Recuentos**: `frontend/src/lotes/recuentos.js` calcula en el navegador, a partir del censo en memoria, las ovejas, los carneros y el total de animales **activos** de cada lote. Dar de baja, anular una baja o mover animales lo actualiza al momento.
- **Identificadores**: lotes, bajas y movimientos llevan UUID del cliente, pero un UUID repetido responde 422. Para la cola de la fase 2 eso obligaría a distinguir "ya estaba guardado" de "está mal".
- **Fechas**: el servidor trabaja en UTC. El navegador ya tiene `fechaDeHoy()` y `fechaIsoConDesfase()`, que dan el día y la hora del móvil con su desfase horario.
- **Corderos**: no están en el censo ni hay partos registrados.

Decisiones tomadas con el usuario al preparar la propuesta:
- Con dos conteos del mismo lote y día, vale el que se contó más tarde **según la hora del móvil**, no el que llega antes o después al servidor. El otro se guarda en el historial.
- El campo empieza vacío, con un botón que pone el número del censo.
- De los animales sin lote solo se avisa.
- Un conteo con la hora adelantada (más de 2 minutos por delante de la del servidor) se guarda siempre: rechazarlo haría que en la fase 2 se perdiera al sincronizar sin que nadie lo viera. Para decidir cuál vale se usa entonces la hora del servidor, y queda una marca visible.
- Se pueden corregir conteos de días pasados, manteniendo el número del censo de entonces, pero no crearlos.

## Goals / Non-Goals

**Goals:**
- Contar un lote en el que están todos con un solo toque.
- Que ningún conteo guardado se pierda ni se modifique, tampoco al corregir o al coincidir dos personas.
- Que el resultado sea el mismo llegue en el orden que llegue cada conteo.
- Que reenviar una petición sea siempre seguro.
- Que en la fase 2 cambie de dónde salen y adónde van los datos, pero no el modelo, la API ni las pantallas.

**Non-Goals:**
- Copia local y cola de pendientes.
- Comparar corderos.
- Reconstruir el censo de una fecha pasada.

## Decisions

### 1. Una fila por conteo de un lote, y solo se añaden filas

Tabla `conteos`:

| Columna | Tipo | Notas |
|---|---|---|
| `id` | UUID, clave primaria | Lo genera el cliente |
| `lote_id` | UUID, FK a `lotes` (`restrictOnDelete`) | |
| `fecha` | date | Día al que pertenece, según el móvil |
| `contado_el` | datetime (UTC) | Momento en que se contó, según el móvil. Se guarda tal como llega |
| `ordenado_el` | datetime (UTC) | Momento que decide cuál vale: `contado_el` o, si venía adelantado más de 2 minutos, la hora del servidor al llegar (decisión 2) |
| `adultos` | entero sin signo | De 0 a 9999 |
| `corderos` | entero sin signo, nulo | Nulo: no se contaron |
| `adultos_esperados` | entero sin signo | Adultos activos del lote según el censo en ese momento |
| `lotes_previstos` | entero sin signo | Lotes que había que contar ese día (decisión 7) |
| `creado_por` | UUID, nulo, FK a `users` | `nullOnDelete` |
| `created_at`, `updated_at` | timestamps | `created_at` dice cuándo llegó al servidor |

Índice compuesto (`fecha`, `lote_id`, `ordenado_el`).

- **No hay una fila "conteo del día"**: el día es el conjunto de sus conteos por lote. Dos personas sin conexión crearían cada una su "día" con un UUID distinto y luego habría que fusionarlos. Así, cada una aporta sus lotes y se juntan solos.
- **Corregir es añadir una fila nueva**, con su UUID y su hora. No hay `PUT`. Una fila guardada no cambia nunca, así que no puede haber dos ediciones que se pisen, y el historial sale gratis.
- **Alternativa descartada**: una fila por lote y día (índice único) más una tabla de versiones. Obliga a resolver el conflicto al escribir, y el resultado dependería del orden de llegada si no se hace con mucho cuidado.

### 2. Cuál vale: el que se contó más tarde

De las filas de un mismo lote y fecha, la **vigente** es la de `ordenado_el` mayor. Si empatan, la de `contado_el` mayor y, si también empatan, la de `id` mayor: este último criterio es arbitrario, pero igual en el servidor y en todos los móviles.

`ordenado_el` es igual a `contado_el`, salvo que el móvil vaya adelantado (ver más abajo). La elección se hace en PHP y no en la consulta: MariaDB ordena los UUID de forma distinta a como los compara JavaScript, y en la fase 2 el móvil tiene que elegir el mismo.

- Se **calcula al leer**; no se guarda una marca `vigente`, que habría que mantener al día con cada llegada.
- La llegada no interviene mientras la hora del móvil no esté adelantada. Ejemplo: A cuenta a las 20:00 y B a las 20:10. Aunque B sincronice primero, cuando llegue lo de A seguirá valiendo lo de B.
- `contado_el` es el momento en que se cambió por última vez el número de ese lote, no el de pulsar "Guardar". Es lo que mejor refleja cuándo se contó.
- **Al corregir** un conteo que se está viendo, el cliente pone como `contado_el` la hora actual o, si no es posterior, un segundo más que el `ordenado_el` del conteo corregido. Sin esto, un móvil con el reloj algo atrasado corregiría y no se notaría.
- **Reloj adelantado**: un móvil con la hora muy adelantada ganaría siempre. Si `contado_el` supera en **más de 2 minutos** la hora del servidor al llegar:
  - El conteo **se guarda siempre**, con su `contado_el` original y la hora del servidor en `ordenado_el`. Un conteo está marcado cuando los dos no coinciden; no hace falta otra columna.
  - Si su `fecha` es posterior al día del servidor (en el desfase horario del móvil), se guarda en ese día. Si no, quedaría en un día futuro que el historial no muestra, y sería otra forma de perderlo de vista.
  - La API devuelve `hora_adelantada: true`. Se avisa al guardar, y el detalle del día lo muestra con la hora que marcaba el móvil y la que se ha usado.
  - Un conteo y su corrección que lleguen juntos adelantados tienen el mismo `ordenado_el`: por eso el primer desempate es `contado_el`, que respeta su orden.
  - **Alternativa descartada**: rechazarlos a partir de cierto margen. En la fase 2 quedarían atascados o se perderían sin que nadie lo viera.
  - **Margen de 2 minutos** (incluidos): los relojes del móvil y del PC nunca van exactamente iguales. Dentro del margen se usan la hora y la fecha del móvil, sin marca. Es una constante del servicio `Conteos`.
  - **Una corrección no pierde por el margen**: si ya hay un conteo del mismo lote y día con una hora del móvil anterior y un `ordenado_el` algo por delante del servidor (dentro del margen), el nuevo toma ese mismo `ordenado_el`. Sin esto, un conteo adelantado 1 minuto y 30 segundos ganaría a su corrección adelantada 2 minutos y 30 segundos.

### 3. A qué día pertenece y qué días se admiten

`fecha` es el día de `contado_el` en la hora del móvil. El cliente envía las dos cosas, y `contado_el` con su desfase horario. La API compara `fecha` con el **día local de `contado_el`**, no con "hoy" del servidor:

| Caso | Resultado |
|---|---|
| `fecha` = día de `contado_el` | Conteo normal. Se admite aunque llegue días después |
| `fecha` anterior | Corrección de un día pasado: solo si ese lote ya tiene un conteo ese día; si no, 422 (salvo que la hora venga adelantada: entonces se guarda) |
| `fecha` posterior | 422: solo puede ser un error de programación, porque el cliente saca la fecha de `contado_el` |

- **Por qué no comparar con hoy**: en la fase 2, un conteo del lunes puede llegar el jueves. No es un día olvidado; se contó el lunes. Además, el servidor está en UTC y de madrugada su "hoy" no es el del móvil.
- **Cómo se calcula el día**, igual que en las fotos: el móvil envía su hora local con la diferencia respecto a UTC (`fechaIsoConDesfase()`). El día es el que se lee en esa hora local, **antes** de pasarla a UTC. Ejemplo: `2026-01-11T00:30:00+01:00` es del día 11, aunque en UTC sean las 23:30 del día 10. En la base de datos, `fecha` guarda el 11 y `contado_el`, las 23:30 del 10 en UTC, que al mostrarse vuelve a ser las 00:30 del 11. El día nunca se saca de `contado_el` ya guardado, que ha perdido la diferencia horaria: por eso `fecha` es una columna propia.
- El cambio de hora de verano no necesita nada especial: cada conteo lleva la diferencia que tenía el móvil en ese momento.
- La cola de la fase 2 tendrá que enviar en orden, para que un conteo llegue antes que su corrección de un día posterior.

### 4. Reenviar no duplica

Por cada conteo recibido:

- **UUID nuevo**: se guarda.
- **UUID ya guardado con los mismos datos** (lote, fecha, `contado_el`, adultos y corderos; la fecha no se compara si se ajustó por venir adelantado): no se guarda nada y se responde como si se acabara de guardar.
- **UUID ya guardado con otros datos**: 422. Solo puede ser un error de programación, y callarlo perdería un conteo.

Si las dos copias llegan a la vez, la clave primaria no deja guardar la segunda. MariaDB lo indica con el error de clave repetida (1062) o, como esa transacción ya había mirado la tabla, con el 1020 ("Record has changed since last read"), que Laravel no convierte en `UniqueConstraintViolationException`. El servicio reconoce los dos, repite la operación una sola vez en una transacción nueva y entonces ya encuentra la fila.

**Como mucho hay dos intentos.** Si el segundo también falla, el error no se oculta: la API responde 500, la transacción se ha deshecho y no queda nada guardado de esa petición. El móvil conserva los conteos y puede reenviarlos tal cual. Es muy improbable: haría falta que un tercer envío chocara justo durante la repetición. No se repite más veces para no dejar esperando a la persona ni esconder un fallo de verdad.

En el cliente, si el guardado falla sin respuesta o con un error del servidor (5xx), el borrador **conserva el UUID, la hora y los datos enviados** y el reintento manda lo mismo. Si el usuario cambia el número de ese lote, pasa a ser otro conteo, con UUID y hora nuevos.

- Es distinto de lotes y bajas (422 si se repite), a propósito. Cuando llegue la fase 2 habrá que decidir si se unifican; no se tocan aquí.

**Servidor web en marcha y API parada**: Vite (y Caddy en la instalación de uso) responde entonces 502, 503 o 504. El cliente de la API los convierte en un error de red, en un solo sitio para todas las pantallas: para la persona es lo mismo que no poder conectar. Un 500 sigue siendo "el servidor ha dado un error", porque ahí la API sí ha respondido. `/api/estado` no pasa por ese cliente: su 503 propio indica que falla la base de datos.

### 5. Qué se guarda cuando no cuadra

Diferencia = `adultos` − `adultos_esperados`. Se calcula, no se guarda. Ejemplo inventado: el censo dice 12 y se cuentan 10.

1. **Se guarda** `adultos: 10`, `adultos_esperados: 12`. El censo no cambia.
2. **Al guardar** se ve el aviso "Lote de prueba A: faltan 2".
3. **En el historial**, el día aparece en naranja con "Faltan 2" y, en su detalle, "10 contados · 12 en el censo".
4. **Si al día siguiente se registra una baja**, ese conteo sigue diciendo "Faltan 2": era verdad ese día. El conteo nuevo ya se compara con 11.

- **Lo envía el cliente**: es el número que la persona tenía delante. En la fase 2, al llegar el conteo días después, el censo del servidor ya podría ser otro.
- **Alternativa descartada**: comparar siempre con el censo actual. Las diferencias antiguas aparecerían y desaparecerían con cada baja o movimiento. Reconstruir el censo de un día pasado tampoco es fiable: una baja se puede registrar tarde o con fecha aproximada.
- **Al corregir**:
  - Un día pasado: el **servidor** copia `adultos_esperados` y `lotes_previstos` del conteo vigente de ese lote y día, e ignora los que lleguen.
  - Hoy, cambiando los adultos: se compara con el censo actual, porque es un recuento nuevo.
  - Hoy, cambiando solo los corderos: el cliente mantiene el esperado que tenía. Si no, haber movido animales después de contar crearía una diferencia falsa.
- **Las diferencias no se suman entre lotes**. Si en uno faltan 2 y en otro sobran 2, el día muestra "Faltan 2 · Sobran 2", no "Cuadra": lo normal es que haya animales en el lote equivocado, y eso interesa verlo.

### 6. Corderos: se apuntan, pero no se comparan

- No hay columna `corderos_esperados` ni un número provisional. Cuando llegue la reproducción se añadirá esa columna admitiendo nulo, y los conteos anteriores seguirán "sin comparar", que es la verdad.
- La interfaz muestra "Sin comparar" en gris. Nunca usa el verde de "Cuadra" ni el naranja de los avisos.
- **Nulo y cero son distintos**: nulo es "no se contaron", y cero, "se miró y no había". Se puede guardar un lote sin sus corderos; queda como "Corderos sin contar" y el total lo indica.
- La API **no exige** que `corderos` concuerde con `cuenta_corderos`. Alguien puede cambiar esa opción mientras otro móvil tiene un conteo pendiente, y rechazarlo perdería el dato. Por lo mismo admite conteos de un lote ya archivado. Es la interfaz la que solo ofrece lotes activos, y corderos solo donde se cuentan.

### 7. Días incompletos

Un día en que se contaron 2 de 3 lotes tendría un total muy bajo y, en el gráfico, una caída falsa. Para reconocerlo después, cada conteo guarda `lotes_previstos`. Un día está **incompleto** si tiene menos lotes contados que el mayor `lotes_previstos` de sus conteos vigentes.

- **Lote previsto**: lote activo que tiene animales activos o cuenta corderos, o que se ha contado hoy aunque esté vacío.
- Los demás lotes activos (vacíos) van al final, plegados en "Lotes vacíos", para no obligar a apuntar un cero cada día.
- **Alternativa descartada**: deducirlo de los lotes que hay ahora. No se sabe qué lotes estaban activos en una fecha pasada, porque no se guarda cuándo se archivó cada uno.

### 8. API

Dentro del grupo `auth:sanctum`:

| Método y ruta | Qué hace |
|---|---|
| `POST /api/conteos` | Guarda entre 1 y 100 conteos |
| `GET /api/conteos?desde=&hasta=` | Conteos vigentes del periodo (máximo 366 días) |
| `GET /api/conteos/{fecha}` | Todos los conteos de un día, también los sustituidos |

- **`POST`**: `{ conteos: [{ id, lote_id, fecha, contado_el, adultos, corderos, adultos_esperados, lotes_previstos }] }`. Un solo guardado envía todos los lotes cambiados. Es **todo o nada**: los errores van por posición (`conteos.1.adultos`), y la pantalla los muestra en su lote. Se procesan por orden de `contado_el`, para que un conteo y su corrección puedan ir juntos.
- **Respuesta**: el conteo **vigente** de cada lote y fecha enviados. Puede ser el de la otra persona, si contó más tarde. 201 si se guardó alguno y 200 si ya estaban todos.
- **Formato** de un conteo: sus datos, `lote` (`id` y `nombre`), `creado_por` (`id` y `nombre`), `vigente`, `hora_adelantada` y, en el periodo, `sustituidos` (cuántos hay detrás).
- **`GET /{fecha}`** de un día sin conteos responde 200 con una lista vacía: es una respuesta normal al abrir la pantalla.
- El nombre del lote es el actual; si se le cambia, cambia también en el historial.
- La lógica va en el servicio `app/Servicios/Conteos.php`. Los errores de reglas usan `ValidationException::withMessages()`, porque pueden afectar a varias posiciones.

### 9. Pantalla de conteo

Ruta `/rebano/conteo`, para que "Rebaño" quede destacado, como en la baja.

```
Conteo            [Historial]
Jueves, 10/12/2026 · 1 de 3 lotes

⚠ 2 animales sin lote no entran   >

┌ Lote de prueba A ─────────┐
│ Censo: 12                 │
│  [ − ]      10     [ + ]  │
│  ⚠ Faltan 2               │
│  [ Están todos (12) ]     │
└───────────────────────────┘
┌ Lote de prueba B ─────────┐
│ Adultos · Censo: 8        │
│  [ − ]      __     [ + ]  │
│  [ Están todos (8) ]      │
│ Corderos · Sin comparar   │
│  [ − ]      __     [ + ]  │
└───────────────────────────┘
▸ Lotes vacíos (1)
───────────────────────────────
Adultos 10 · Corderos 0 · Total 10
[        Guardar 1 lote        ]
```

- **Una mano**: − y + a los lados del número, de al menos 56 px; número de al menos 32 px con `inputmode="numeric"`; totales y "Guardar" fijos abajo, como `BarraSeleccion`, dejando el hueco del botón ➕. Al enfocar un número se selecciona entero, para escribir encima sin borrar.
- − está desactivado con el campo vacío o a cero; + con el campo vacío pone 1.
- "Guardar" envía solo los lotes nuevos o cambiados, así que se puede ir guardando lote a lote.
- Los lotes ya contados hoy aparecen con su número, quién lo contó y a qué hora. Cambiarlos y guardar es corregir.
- **Adultos obligatorios**: si solo se han apuntado corderos en un lote, se pide el número de adultos.
- Sin el censo cargado no se puede comparar ni guardar: se muestra el error con "Reintentar", no unos ceros falsos.

**Estado de cada lote**, con texto, icono y borde, no solo con color:

| Estado | Etiqueta | Tarjeta |
|---|---|---|
| Sin contar | "Sin contar", gris | Borde discontinuo |
| Contado sin guardar | "Sin guardar", azul (el naranja se reserva para los avisos) | Borde azul grueso y botón "Deshacer" |
| Guardado | "Guardado", verde, con quién y a qué hora | Borde verde |

**Toques sin querer**: tocar los números nunca guarda, tampoco la tecla Intro del teclado; solo guarda el botón "Guardar N lotes". Un número puesto por error se quita con "Deshacer", que devuelve el lote a como estaba. Si ese número ya se había intentado enviar, se vuelve a preguntar al servidor, porque pudo llegar.

**Al guardar**: un aviso encima de los totales, siempre a la vista, con los lotes guardados, sus números y sus diferencias. Se queda hasta cerrarlo o hasta tocar otro número.

**Borrador**: `ConteosProvider`, dentro de `RutaProtegida`, guarda en memoria los conteos de hoy y lo escrito sin guardar. Así se puede ir a ver el lote o un animal y volver sin perder lo contado. Se olvida al cerrar la sesión. Al recargar la página se pierde; en la fase 2 pasará a IndexedDB.

**Cambio de día**: al volver a la app se comprueba la fecha. Lo ya escrito conserva su `contado_el` y se guarda en el día en que se contó.

**Conteo de otra persona**: al entrar y al volver a la app se piden los conteos de hoy. Lo recibido no borra lo escrito sin guardar; la tarjeta muestra también lo que contó la otra persona. Si al guardar vale el suyo, se indica.

### 10. Historial y gráfico

- `/rebano/conteo/historial`: periodo de 30 días, 3 meses o 1 año, con "Anterior" y "Siguiente", guardado en la dirección. Una sola petición alimenta la lista y el gráfico.
- `/rebano/conteo/historial/:fecha`: detalle del día. "Corregir" abre una hoja inferior con los mismos campos que la tarjeta de conteo.
- Totales, diferencias y días incompletos se calculan en funciones puras (`src/conteos/resumen.js`), que en la fase 2 servirán igual con los datos locales.
- **Periodos** de 30, 91 y 365 días, siempre iguales: así "Anterior" y "Siguiente" vuelven exactamente al mismo sitio.
- **Qué día se corrige**: la hoja muestra arriba, destacado, el día de la semana, la fecha y cuánto hace ("Ayer", "Hace 5 días"); el botón dice "Guardar en el 09/12/2026" y el aviso posterior, "Corregido el conteo del 09/12/2026". La comparación pone "Censo de aquel día". Si se cuenta un día y se corrige otro, junto al autor aparece la fecha de la corrección.
- **Colores del gráfico**: las variables del tema (verde principal para los adultos y azul para los corderos), que cambian solas con el modo claro u oscuro. Además, los adultos llevan línea continua y círculos, y los corderos, línea a rayas y cuadrados.
- **Sin el gráfico se lee lo mismo**: cada día de la lista tiene sus tres totales y su resultado. El dibujo tiene un resumen para el lector de pantalla y no recibe el foco. Las marcas no van en todos los días, porque taparían la línea: solo en los días sueltos entre huecos y, con 30 días, también en los extremos de cada tramo.
- **Gráfico**: líneas de adultos y de corderos con Recharts. Los días incompletos y sin contar no se dibujan como un valor: dejan un hueco. La lista de debajo da los mismos datos en texto.
- Recharts se instala con **versión exacta** (`--save-exact`), después de comprobar que está mantenida (publicaciones recientes, sin avisos de abandono y compatible con la versión de React del proyecto), y se pasa `npm audit`.
- La pantalla se carga con `lazy()`, como la carga desde Excel, para que Recharts no pese al abrir el conteo.

### 11. Regla para los servicios: bloquear antes de leer o repetir la operación

Cuando dos peticiones pueden chocar, hay dos formas de resolverlo. Esta regla vale también para los servicios que vengan después.

| | Bloquear antes de leer | Repetir la operación |
|---|---|---|
| **Cuándo** | Se **cambia algo que ya existe**, o la decisión depende del estado de una fila que ya existe | Solo se **añaden filas** y el choque es por un identificador único que aún no existe |
| **Por qué** | Hay una fila que bloquear, y la segunda petición tiene que decidir con el estado ya cambiado | No se puede bloquear una fila que todavía no existe; el choque solo se ve al insertar |
| **Cómo** | Lo primero de la transacción es `lockForUpdate()`, antes de cualquier lectura normal, y siempre en el mismo orden (el lote antes que sus animales) | Se captura el error, se abre una transacción **nueva** y se repite **una sola vez** |
| **Resultado** | La segunda espera y recibe un 422 con su motivo, o actúa sobre lo ya cambiado | La segunda encuentra la fila y la trata como un reenvío |
| **Ejemplos** | `CambiosLote`, `Bajas`, alta y edición de un animal en un lote | `Conteos` |

- **Por qué importa el orden**: en MariaDB, la primera lectura normal de una transacción fija lo que esa transacción ve. Si después toca una fila que otra ha cambiado, falla con el error 1020. Por eso se bloquea **antes** de leer, y por eso la repetición necesita una transacción nueva: dentro de la misma seguiría sin ver la fila.
- **Repetir solo es válido si** la operación es segura al repetirse (mismos UUID y ningún efecto fuera de la base de datos, como guardar una foto), se reconocen solo los errores de ese choque (clave repetida y 1020) y hay un tope de intentos. Cualquier otro error sigue adelante.
- **Repetir no sustituye al bloqueo**: si hay que comprobar el estado de una fila que otra persona puede cambiar, se bloquea.
- **Si el choque significa otra cosa, no se repite, se avisa**: en la carga desde Excel, un crotal repetido quiere decir que el censo ha cambiado, y se responde 409.
- **Las dos se comprueban en MariaDB** con un script en `tests/Manual` y su contraprueba: SQLite ignora los bloqueos y no da el error 1020.

## Risks / Trade-offs

- [La hora del móvil decide; un reloj mal puesto da por bueno el conteo equivocado] → Los móviles ponen la hora solos, una hora adelantada se sustituye por la del servidor y queda marcada, y el conteo sustituido siempre se puede consultar y volver a poner corrigiendo.
- [Un conteo adelantado que llega tarde se ordena por su llegada y puede ganar a otro posterior] → Es inevitable sin una hora fiable; la marca permite verlo y corregirlo.
- [Si el reloj del PC se atrasa más de 2 minutos, se marcarían conteos correctos] → Los conteos se guardan igualmente, y muchas marcas seguidas indican que hay que ajustar la hora del PC.
- ["Están todos" se puede pulsar sin contar] → Es un toque consciente en cada lote, y no hay un botón para todos a la vez.
- [`adultos_esperados` y `lotes_previstos` los envía el cliente y la API no los contrasta con el censo] → Son solo informativos, los dos usuarios son de confianza y contrastarlos rechazaría conteos correctos que llegan tarde.
- [El censo en memoria puede ir por detrás de lo que ha hecho la otra persona] → Se recarga al entrar en la pantalla. Se guarda exactamente lo que se veía.
- [En la fase 1 un guardado sin conexión no queda en el móvil si se cierra la app] → Se avisa en el error y el borrador se conserva mientras no se recargue. Se resuelve en la fase 2.
- [La tabla crece cada día] → Son pocas filas por día, siempre se consulta por fechas y hay índice.
- [SQLite, en las pruebas, no reproduce bien dos escrituras a la vez] → Comprobación manual en MariaDB con dos procesos, como en lotes y bajas.

## Migration Plan

1. Rama `conteo-diario`. `php artisan migrate` crea la tabla `conteos`; no toca datos existentes.
2. `php artisan db:seed --class=ConteosPruebaSeeder` añade los conteos de prueba sin rehacer la base de datos.
3. Vuelta atrás: `php artisan migrate:rollback` borra la tabla y los conteos de desarrollo. Las demás tablas no se ven afectadas.

## Open Questions

Ninguna que impida empezar. Para la fase 2 queda decidir si lotes, bajas y movimientos adoptan también la respuesta sin error a los reenvíos (decisión 4).
