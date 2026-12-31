## Context

Estado actual:
- **Almacén** es una pantalla vacía (`/almacen`).
- **Fotos**: la tabla `fotos` es polimórfica y `AlmacenFotos` trabaja con cualquier modelo que cumpla `TieneFotos`. Las rutas de ver y borrar (`/fotos/{foto}`) son genéricas; la de subir cuelga del animal. En el frontend, `useSubidasFotos` está atado al animal y al censo, y `VisorFotos`, a los tipos cara, costado y galería.
- **Conteos** ya resolvió los reenvíos (mismo UUID y mismos datos: se da por bueno), la hora del móvil como criterio y la hora adelantada más de 2 minutos.
- **Lotes y animales** se editan con un `PUT` de la ficha entera: gana el último que llega y pisa los demás campos.
- **Listas**: `useListaCompleta` carga la lista una vez, la actualiza en segundo plano y las pantallas filtran en el navegador.

Decisiones tomadas con el usuario al preparar la propuesta:
- El precio se escribe por unidad o por el total, pero se guarda siempre **por unidad**.
- El material no se borra: se **archiva**.
- Si dos personas editan lo mismo, gana el último cambio **campo a campo**, según la hora del móvil.
- Categorías fijas (Tablones, Dornajos, Comederos, Bebederos, Herramientas, Maquinaria y Otros), definidas en **un solo sitio**.
- Estados: Nuevo, Bueno, Regular y Para reparar.
- El nombre **se puede repetir**.
- La ubicación es texto con sugerencias.
- El historial se ve ya en la ficha.

## Goals / Non-Goals

**Goals:**
- Que ningún importe pierda ni gane un céntimo respecto a lo que se escribió.
- Que dos personas puedan editar el mismo material sin pisarse, y que el resultado sea el mismo llegue en el orden que llegue cada cambio.
- Que reenviar una petición sea siempre seguro.
- Que quede registrado quién cambió qué y cuándo, también lo que no se aplicó.
- Que en la fase 2 cambie de dónde salen y adónde van los datos, pero no el modelo, la API ni las pantallas.

**Non-Goals:**
- Copia local y cola de pendientes.
- Un registro de actividad común a toda la app (decisión 4).
- Pasar lotes y animales a cambios campo a campo.

## Decisions

### 1. Tabla `materiales`

| Columna | Tipo | Notas |
|---|---|---|
| `id` | UUID, clave primaria | Lo genera el cliente |
| `nombre` | string(80) | Normalizado como el de los lotes. Se puede repetir |
| `categoria` | string(20), índice | Enumeración `CategoriaMaterial` |
| `cantidad` | entero sin signo | De 1 a 9999 |
| `ubicacion` | string(80), nulo | Normalizada (espacios) |
| `estado` | string(15) | Enumeración `EstadoMaterial`: `nuevo`, `bueno`, `regular`, `para_reparar` |
| `fecha_compra`, `precision_compra` | date y string(12), nulos | Las dos o ninguna; `exacta`, `mes` o `anio` |
| `precio_unitario` | DECIMAL(13,6), nulo | Decisión 2. Nulo: no se sabe. Cero: no costó nada |
| `notas` | text, nulo | Máximo 2000 caracteres |
| `foto_principal_id` | UUID, nulo, FK a `fotos` (`nullOnDelete`) | La elegida a mano (decisión 8) |
| `archivado` | boolean, por defecto falso | |
| `ultimo_cambio_el` | datetime (UTC) | `ordenado_el` más alto de sus altas y ediciones (decisión 5) |
| `creado_por`, `modificado_por` | UUID, nulos, FK a `users` | `nullOnDelete` |
| `created_at`, `updated_at` | timestamps | |

- `archivado` es un booleano y no un valor de `estado`, porque aquí `estado` dice cómo está conservado el material: algo «Para reparar» puede estar archivado o no.
- **La cantidad mínima es 1**: si no queda ninguno, se archiva. Así hay una sola forma de sacar algo del inventario y el valor nunca se divide entre cero.
- **Fecha de compra con precisión**, como la de los animales: del material antiguo muchas veces solo se recuerda el año. Es opcional y reutiliza `CampoFechaPrecision`.

### 2. Precio: por unidad, con 6 decimales

El precio se guarda como DECIMAL(13,6), que es exacto. Viaja en JSON **como texto** (`"33.333333"`), porque un número de JSON se convierte en coma flotante al leerlo. La API rechaza un precio enviado como número.

**Por qué 6 decimales.** Al dividir un total entre la cantidad y redondear a 6 decimales, el error de cada unidad es como mucho de 0,0000005 €. Con la cantidad máxima (9999), el error acumulado es como mucho de 0,0049995 €, menos de medio céntimo. Por eso, al multiplicar de nuevo y redondear a céntimos, **sale siempre el total que se escribió**. Con 4 decimales no se cumpliría a partir de 100 unidades. El límite de 9999 unidades forma parte de esta garantía: si se sube, hay que revisar los decimales.

**Cómo se redondea al mostrar.** Siempre al céntimo más cercano, y el medio céntimo hacia arriba:

| Qué se muestra | Cálculo | Ejemplo: 100,00 € entre 3 |
|---|---|---|
| Guardado | total ÷ cantidad, a 6 decimales | `33.333333` |
| Precio por unidad | el guardado, a céntimos; con «≈» si tenía más decimales | ≈ 33,33 € por unidad |
| Valor de la ficha | guardado × cantidad, y **después** a céntimos | 99,999999 → 100,00 € |
| Valor si la cantidad baja a 2 | igual | 66,666666 → 66,67 € |
| Valor de una categoría | suma de los valores ya redondeados de sus fichas | |

- El valor se calcula con el precio guardado, nunca con el que se ve redondeado: 33,33 × 3 daría 99,99 €. El «≈» avisa de que no hay que multiplicar a mano.
- Se suman valores ya redondeados para que el total de una categoría coincida siempre con la suma de lo que se ve en pantalla.

**Dónde se calcula.** En un único sitio, `frontend/src/utilidades/dinero.js`, con enteros `BigInt` (millonésimas de euro y céntimos). El cliente convierte el total en precio por unidad y calcula los valores, porque en la fase 2 tendrá que hacerlo sin servidor. `BigInt` y no `Number`: el precio máximo por la cantidad máxima, en millonésimas, supera el entero más grande que `Number` guarda con exactitud. La API solo guarda y valida `precio_unitario`; no devuelve valores calculados, para que no haya dos cálculos que puedan discrepar.

- **Al leer lo que se escribe**: `1.234,50`, `1234,5` y `1234` valen. El punto se toma como separador de miles si agrupa bien (`1.234`), y como decimal si es el único separador y le siguen una o dos cifras (`12.50`), porque algunos teclados de móvil solo ofrecen el punto. Lo demás da error. El valor total se ve al momento bajo el campo, así que una lectura inesperada salta a la vista.
- **Al mostrar** no se usa `Intl` con números: con cuatro cifras, en español, escribe «1234,50» sin punto.
- **Alternativa descartada**: guardar además el total original. Habría dos fuentes de verdad en cuanto cambiara la cantidad.
- **Alternativa descartada**: céntimos enteros por unidad. No puede representar 100 € entre 3.

**En el formulario**, un selector «Por unidad» / «Por el total» indica qué se está escribiendo:
- Se abre en «Por unidad» o, si el precio guardado tiene más de dos decimales, en «Por el total». Cambiar de modo convierte el número sin alterarlo.
- Al cambiar la cantidad manda **lo último que se escribió**: con un total escrito se mantiene el total y se recalcula el precio por unidad, aunque entre medias se haya mirado el otro modo. Si no se ha escrito nada (editar un material guardado), manda el precio por unidad.
- Si no se toca el precio, **no se envía** y el precio por unidad no cambia. En «Por el total», cambiar solo la cantidad recalcula el total que se ve.
- Si se toca, vale lo escrito con la cantidad que se ve en ese momento.

### 3. Categorías y estados en un solo sitio

`CategoriaMaterial` y `EstadoMaterial` son enumeraciones con su valor y su texto (`texto()`), en el orden en que se muestran. `GET /api/materiales/opciones` devuelve las dos listas como `{ valor, texto }`.

- **Añadir una categoría** es añadir un caso y su texto en `app/Enums/CategoriaMaterial.php`. La validación, el seeder, el filtro, el formulario y el resumen por categoría la toman de ahí. No hay migración, porque la columna es un texto.
- El frontend no contiene ninguna lista de categorías ni un icono por categoría, que sería una segunda lista escondida. Si llega una categoría que aún no conoce, muestra su valor.
- Una prueba comprueba que la API devuelve todos los casos de la enumeración, y otra del frontend, que una categoría inventada en la respuesta aparece en el filtro y en el formulario.

### 4. Historial: una operación con sus cambios

`operaciones_material` (quién y cuándo):

| Columna | Tipo | Notas |
|---|---|---|
| `id` | UUID, clave primaria | Del cliente en las ediciones; en el alta, el id del material; en una foto añadida, el id de la foto; en una borrada, lo genera el servidor |
| `material_id` | UUID, FK a `materiales` (`restrictOnDelete`) | |
| `tipo` | string(15) | `alta`, `edicion`, `foto_anadida`, `foto_borrada` |
| `foto_id` | UUID, nulo, **sin FK** | La foto puede haberse borrado |
| `cambiado_el` | datetime (UTC) | Hora del móvil, tal como llega |
| `ordenado_el` | datetime (UTC) | Hora que decide (decisión 5) |
| `creado_por` | UUID, nulo, FK a `users` | |
| `created_at`, `updated_at` | timestamps | `created_at`: cuándo llegó |

`cambios_material` (qué), una fila por campo enviado:

| Columna | Tipo | Notas |
|---|---|---|
| `id` | UUID, clave primaria | Lo genera el servidor |
| `operacion_id` | UUID, FK a `operaciones_material` | Único junto a `campo` |
| `campo` | string(30) | |
| `valor_anterior`, `valor_nuevo` | JSON, nulos | |
| `aplicado` | boolean | Falso si perdió frente a un cambio posterior |

Índice (`material_id`, `ordenado_el`) en las operaciones.

- Las filas solo se añaden: ni se modifican ni se borran.
- El alta guarda también una fila por campo. Sirve para reconocer un reenvío aunque el material se haya editado después.
- **La fecha de compra y su precisión son un solo campo** (`fecha_compra`, con un valor `{ fecha, precision }`). Por separado, dos cambios a la vez podrían dejar una mezcla sin sentido.
- **Se guardan también los campos enviados cuyo valor no cambia.** Ejemplo: a las 10:05 alguien confirma 8 unidades cuando ya ponía 8, y después llega un cambio de las 10:02 que pone 5. Tiene que valer 8, y sin esa fila no se sabría. La ficha no los muestra.
- **Actividad reciente**: Inicio podrá leer `operaciones_material` igual que leerá `conteos`, `bajas` o `movimientos_lote`. Cada parte de la app guarda su historial en su tabla.
- **Alternativa descartada**: una tabla de actividad común. Duplicaría lo que ya guardan las demás y habría que rellenarla hacia atrás; se decidirá al hacer Inicio, con todas las necesidades delante.

### 5. Gana el último cambio, campo a campo

Todas las modificaciones (editar, archivar, reactivar y elegir la foto principal) usan la misma petición:

```
POST /api/materiales/{material}/cambios
{ "id": "<uuid>", "cambiado_el": "2026-01-10T19:50:00+01:00",
  "campos": { "cantidad": 8, "ubicacion": "Nave de prueba 1" } }
```

Es justo lo que guardará la cola de la fase 2. Por cada campo, el cambio se aplica si es posterior a la última **edición** guardada de ese campo; si no, se guarda con `aplicado: false`.

- **Orden**: `ordenado_el`, después `cambiado_el` y después `id`, comparados en PHP. Es el mismo criterio que en los conteos y por el mismo motivo: el móvil tendrá que elegir igual.
- **El alta no compite**: una edición siempre se hizo sobre un material que ya existía, aunque los relojes de dos móviles digan otra cosa.
- **Hora adelantada**: si `cambiado_el` supera en más de 2 minutos la del servidor, el cambio se guarda, se ordena con la hora del servidor y queda marcado. Es la regla de `Conteos`, incluida la excepción de que una corrección no quede por detrás de lo que corrige. Se extrae a `App\Utilidades\HoraDelMovil` y la usan los dos; las pruebas de los conteos no deben cambiar.
- **Hora atrasada**: el cliente envía la hora actual o, si no es posterior, un segundo más que el `ultimo_cambio_el` que estaba viendo. Sin esto, un móvil con el reloj algo atrasado editaría y no se notaría.
- `modificado_por` y `ultimo_cambio_el` corresponden al alta o la edición de `ordenado_el` más alto, no a la última en llegar.
- **Respuesta**: 200 con la ficha completa y `sin_aplicar`, la lista de campos que perdieron. La pantalla lo avisa.

Ejemplo inventado, con 10 comederos en la «Nave de prueba 1»:

| Hora | Persona | Cambio | Llega | Resultado |
|---|---|---|---|---|
| 10:00 | A | cantidad 8 | la segunda | No se aplica: B la cambió después. Queda en el historial |
| 10:05 | B | cantidad 9, estado Regular | la primera | Se aplican los dos |
| 10:02 | A | ubicación «Nave de prueba 2» | la tercera | Se aplica: nadie más tocó la ubicación |

Resultado: 9 comederos, estado Regular, en la «Nave de prueba 2», llegue en el orden que llegue.

- **Cruce entre precio y cantidad**: si A escribe «100 € por 3 unidades» y B cambia a la vez la cantidad a 4, queda 33,333333 € por unidad y 4 unidades (133,33 €). Es la consecuencia de guardar el precio por unidad, y es lo razonable: lo pagado por cada una no cambia.
- **Validación**: un cambio con un campo desconocido o sin campos da 422. Ignorarlo en silencio perdería datos.
- **Los archivados se pueden editar**: rechazarlo haría perder un cambio hecho sin conexión mientras la otra persona archivaba.
- **Alternativa descartada**: `PUT` de la ficha entera, como en lotes. El segundo en guardar deshace lo que el primero cambió en otros campos.

### 6. Reenvíos

| Caso | Alta | Cambio |
|---|---|---|
| UUID nuevo | 201 | 200 |
| Mismo UUID y mismos datos | 200, con la ficha actual | 200, con la ficha actual y su `sin_aplicar` original |
| Mismo UUID y otros datos | 422 | 422 |

En el cliente, si el guardado falla sin respuesta o con un 5xx, el formulario **conserva el UUID, la hora y los datos enviados**, y el reintento manda lo mismo. Si se cambia algo antes de reintentar:
- En una edición es otro cambio, con UUID y hora nuevos. Si el primero llegó a guardarse, no molesta. Van también los campos del envío sin respuesta aunque vuelvan a su valor original: si no, con 10 → 8 (sin respuesta) → 10 no se enviaría nada y podría quedar el 8.
- En un alta se mantiene el UUID, porque es el del material. Si la primera sí había llegado, la API responde 422 en `id`; entonces la app carga ese material y envía como una edición las diferencias **con los datos de su alta** (están en el historial), no con los actuales, para no deshacer lo que otra persona haya cambiado entretanto. Así no se duplica ni se pierde nada.

Las fotos conservan su comportamiento: un UUID repetido responde 422 en `id`, y el frontend ya lo da por subido.

### 7. Peticiones que chocan

Se aplica la regla de CLAUDE.md. Todo está en `app/Servicios/Materiales.php`:

| Operación | Regla | Cómo |
|---|---|---|
| Alta | **Repetir**: solo añade filas y choca por un UUID que aún no existe | Transacción: busca el UUID, inserta. Si falla por clave repetida (1062) o por el 1020, se repite **una sola vez** en una transacción nueva, que ya encuentra la fila y la trata como reenvío. Un segundo fallo sigue adelante |
| Cambio | **Bloquear**: depende de lo que ya hay | Lo primero es `lockForUpdate()` sobre el material. Después se busca la operación, se comparan los campos, se guarda el historial y, al final, se renombra la carpeta |
| Subir foto | **Bloquear** | Bloquea el material, comprueba que la foto no existe, guarda la operación y, por último, los archivos |
| Borrar foto | **Bloquear** | Bloquea el material, vuelve a leer la foto (404 si ya no está), guarda la operación y borra la fila. Los archivos se borran al confirmarse la transacción |

- **Orden de los bloqueos**: siempre el material antes que sus fotos y operaciones.
- **Dentro de la transacción no se lee nada antes del bloqueo.** En MariaDB, la primera lectura normal fija lo que la transacción ve y después daría el error 1020. La validación y la búsqueda del material de la ruta ocurren antes de abrirla.
- **El alta es segura al repetirse**: mismos UUID y ningún efecto fuera de la base de datos, porque las fotos van aparte.
- **La carpeta se calcula con el material releído tras el bloqueo.** Si no, una foto que llega mientras otra persona cambia el nombre se guardaría en la carpeta antigua y dejaría de verse. Por eso el servicio pasa a `AlmacenFotos` el modelo bloqueado y no el de la ruta.
- **Los reenvíos simultáneos de un cambio** no necesitan repetirse: el segundo espera el bloqueo y encuentra la operación guardada.
- Se comprueba en MariaDB con `tests/Manual/concurrencia-material.php` y sus contrapruebas: SQLite no reproduce estos choques.

### 8. Fotos del material

- `Material` cumple `TieneFotos` y se añade `'material'` al `morphMap`. Solo admite el tipo `galeria`; `cara` o `costado` dan 422.
- **Carpeta**: `material/<nombre>_<8 primeros caracteres del UUID>/`, con el nombre en minúsculas, sin tildes y con guiones (`comedero-de-prueba_ab12cd34`). El nombre la hace legible y el código permite repetirlo. Si el nombre no deja ningún carácter válido, se usa `material`.
- **Al cambiar el nombre** la carpeta se renombra en la misma transacción, como con el crotal. Si no se puede (por ejemplo, Windows tiene un archivo abierto), 409 y no se guarda nada; reintentar es seguro. El mensaje de `CarpetaFotosNoRenombrable` habla ahora de «este animal» y pasa a servir para cualquier ficha.
- **Foto principal**: la elegida o, si no se ha elegido ninguna o se borró, **la más reciente**. Se calcula al leer: subir la primera foto no tiene que modificar el material. La API devuelve `foto_principal_id` (la elegida) y `foto_principal` (la que se muestra).
- Elegirla es un cambio más, con el campo `foto_principal_id`. Una foto de otro material, o que nunca existió, da 422. Si la foto **se borró** entretanto, el cambio se guarda sin aplicar: rechazarlo dejaría un pendiente atascado en la fase 2.
- Añadir y borrar fotos queda en el historial con la hora del servidor. En la fase 2 habrá que enviar la del móvil.
- `AlmacenFotos::borrar()` pasa a borrar los archivos con `DB::afterCommit()`: ahora se llama dentro de una transacción y, si esta se deshiciera, la foto seguiría en la ficha sin su archivo. Sin transacción se ejecuta al momento, como hasta ahora.

### 9. API

Dentro de `auth:sanctum`, con los parámetros restringidos a UUID:

| Método y ruta | Qué hace |
|---|---|
| `GET /api/materiales` | Todos, también los archivados, por nombre y sin paginar |
| `GET /api/materiales/opciones` | Categorías y estados |
| `GET /api/materiales/{material}` | Ficha con usuarios, fotos e historial |
| `POST /api/materiales` | Alta (201, o 200 si es un reenvío) |
| `POST /api/materiales/{material}/cambios` | Editar, archivar, reactivar o elegir la foto principal |
| `POST /api/materiales/{material}/fotos` | Subir una foto |

- **El alta y los cambios tienen la misma forma**: `{ id, cambiado_el, campos: { … } }`. Comparten las reglas, y los errores llevan siempre el mismo nombre (`campos.cantidad`). La fecha de compra va como `{ fecha, precision }`, tanto al enviarla como al recibirla. Un dato desconocido dentro de `campos` da 422 también en el alta.
- No hay `PUT` ni `DELETE` de un material: responden 405.
- `DELETE /api/fotos/{foto}` sigue siendo la ruta para borrar; si la foto es de un material, `FotoController` lo delega en `Materiales`.
- El listado incluye la foto principal, pero no la lista de fotos ni el historial.

### 10. Frontend

| Dirección | Pantalla |
|---|---|
| `/almacen` | Pestaña Material: lista |
| `/almacen/alimentacion` | Pestaña Alimentación: aviso de que llegará más adelante |
| `/almacen/material/nuevo` | Alta |
| `/almacen/material/:id` | Ficha |
| `/almacen/material/:id/editar` | Edición |

- **Datos**: `MaterialProvider` con `useListaCompleta(listarMateriales, porNombre)`, dentro de las rutas protegidas. Las opciones se piden con `useConsulta`. El orden por nombre de `LotesProvider` pasa a una utilidad común.
- **Lista**: búsqueda por nombre y filtros de categoría, ubicación, estado y archivados, calculados en el navegador y guardados en la dirección. Las ubicaciones del filtro salen de los propios materiales y se agrupan sin distinguir mayúsculas ni tildes.
- **Valor**: arriba, el total y un desplegable «Valor por categoría». Los dos se calculan con los mismos materiales, y la etiqueta dice cuáles son:
  - Sin búsqueda ni filtros: «Valor del inventario», con todos los no archivados.
  - Con búsqueda o algún filtro: «Valor de lo mostrado», solo con los que se ven.
  - **Los archivados nunca cuentan.** Al ver los archivados no se muestra un importe, que sería siempre 0,00 € y parecería un error, sino «Los archivados no cuentan en el valor».
- **Sin precio no es cero**: esos materiales no suman y se indica cuántos son («2 sin precio»).
- **Formulario**: `CampoTexto`, `CampoSeleccion`, `CampoNumero` (que ya limita a 9999), `CampoFechaPrecision`, `GrupoOpciones` y `AreaTexto`. La ubicación es un `CampoTexto` con `<datalist>`, las sugerencias propias del navegador. El estado empieza sin elegir, para no guardar uno que nadie ha mirado.
- **Nombre repetido**: al dar de alta o cambiar el nombre, si ya hay otro igual (sin distinguir mayúsculas ni tildes), `DialogoConfirmar` pregunta antes de guardar. Es solo una ayuda del navegador; la API no lo comprueba.
- **Fotos**: la cola de subida pasa a `useColaFotos`, que recibe cómo subir una foto y cómo recargar la ficha, en lugar de saber de animales; `useSubidasFotos` la usa para ellos. Todas las fotos pasan en la cola por `prepararFoto()`, que les quita los metadatos y el GPS. `VisorFotos` admite una acción más, «Usar como principal». Se conservan sus pruebas actuales.
- **Archivar** pide confirmación con `DialogoConfirmar`; reactivar no.
- **Historial**: las 10 operaciones más recientes y un botón «Ver todo». Cada cambio se escribe con palabras («Cantidad: de 10 a 8»); los no aplicados llevan la etiqueta «No aplicado», lo que se quiso poner y el motivo, con quién lo cambió después, cuándo y con qué valor.

### 11. Seeder de prueba

`MaterialPruebaSeeder` (solo en desarrollo y pruebas) crea con UUID fijos materiales claramente inventados: uno por categoría, uno con un precio que no divide exacto, uno sin precio, dos con el mismo nombre, uno archivado y uno con historial de varios cambios, incluido uno sin aplicar. Usa el servicio `Materiales`, así que ejecutarlo otra vez es un reenvío y no duplica nada.

## Risks / Trade-offs

- [La hora del móvil decide; un reloj mal puesto da por bueno el cambio equivocado] → Las mismas medidas que en los conteos: una hora adelantada se sustituye por la del servidor y queda marcada, y el valor perdido se ve en el historial.
- [Campo a campo puede juntar dos cambios que por separado tenían sentido] → Los campos son casi independientes; los que no lo son (fecha y precisión) viajan juntos, y el cruce entre precio y cantidad tiene un resultado razonable (decisión 5).
- [Material se edita distinto que lotes y animales] → Es a propósito. Al llegar la fase 2 habrá que decidir si se unifican; queda anotado.
- [Tres tablas para un inventario pequeño] → Dan a la vez el historial pedido, los reenvíos y la resolución de conflictos.
- [Extraer la regla de la hora adelantada toca `Conteos`, que ya funciona] → Sin cambiar su comportamiento, con sus pruebas intactas y repitiendo su comprobación manual en MariaDB.
- [SQLite guarda los DECIMAL como coma flotante] → Solo en las pruebas; con 13 cifras no se pierde ninguna y el modelo los devuelve como texto con 6 decimales. La tabla se comprueba también en MariaDB.
- [Si fallara la confirmación de la transacción después de escribir los archivos, quedarían sueltos en el disco] → Muy improbable, no afecta a ninguna ficha y ya ocurre así con los animales.
- [El historial de una ficha se envía entero] → Son pocas filas por material. Si creciera, se pagina.

## Migration Plan

1. Rama `material`. Migraciones en este orden: `materiales`, `operaciones_material` y `cambios_material`. No tocan datos existentes.
2. `php artisan db:seed --class=MaterialPruebaSeeder` añade los materiales de prueba sin rehacer la base de datos.
3. Vuelta atrás: `php artisan migrate:rollback --step=3`. Las fotos de prueba de materiales que se hubieran subido se borran antes desde la app, porque la tabla `fotos` no tiene clave foránea hacia su ficha.

## Open Questions

Ninguna que impida empezar. Para la fase 2 queda decidir si lotes y animales pasan también a cambios campo a campo, y enviar la hora del móvil al añadir y borrar fotos.
