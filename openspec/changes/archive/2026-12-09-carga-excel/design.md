## Context

Estado actual:
- **Backend**: `POST /api/animales` crea un animal activo o, si recibe los datos de una baja, un alta histórica (servicio `Bajas::registrarHistorica`), todo en una transacción. Las reglas están en `DatosAnimalRequest` (normalización en `prepareForValidation()`, reglas por campo en `rules()` y comprobaciones entre campos y contra la base de datos en `after()`); las de la baja ya se sacaron a `ReglasBaja`, que se puede usar con un prefijo. `FechaAproximada` compara fechas con precisión. `CambiosLote::mover()` mueve animales a un lote bloqueando la fila del lote y guarda los movimientos con un identificador de operación. El código oficial tiene índice único en la base de datos.
- **Frontend**: `CensoProvider` guarda el censo completo en memoria y ofrece `recargar()`. Hay utilidades para el crotal (`crotal.js`), las fechas con precisión (`fechaPrecision.js`) y los UUID (`uuid.js`). La sección Más tiene las subpantallas Ajustes y Estado de la conexión.
- **Entorno**: PHP 8.3 en el PC de casa; la app solo se usa en la wifi de casa. `.gitignore` ya ignora `*.xlsx`, `*.xls` y `*.csv`.

Restricciones del documento de diseño: la app ofrece una plantilla con las columnas esperadas; al subir el archivo se ve una vista previa con los errores marcados (crotales repetidos, fechas mal escritas, madres que no existen) y no se importa nada hasta confirmar; sirve también para las ovejas muertas; las fotos se añaden después.

Decisiones tomadas con el usuario al preparar la propuesta:
- Crotal que ya está en el censo: la fila se omite con aviso, sin bloquear.
- Con alguna fila con errores no se puede confirmar (todo o nada).
- Columna de lote opcional; el lote tiene que existir.
- Se leen `.xlsx` y `.csv` (no `.xls`). El CSV admite punto y coma y UTF-8 con o sin BOM.
- Plantilla en `.xlsx`, con las columnas de códigos en formato texto y desplegables en los campos con valores fijos.
- La fecha de compra admite la misma precisión que el nacimiento (exacta, mes y año, o solo año), en la carga y también en el alta y la edición a mano.
- La madre y el padre se buscan en el censo y en el archivo, aunque estén en una fila posterior.
- Límite de filas por carga con un mensaje claro (decisión 5).

Privacidad: nunca se abre un archivo real del usuario durante el desarrollo. Los archivos de prueba se generan desde el código de las pruebas con datos inventados (crotales `ES 0000 0000 0001`…), y no se guarda ningún `.xlsx` ni `.csv` en el repositorio.

## Goals / Non-Goals

**Goals:**
- Que la carga aplique exactamente las mismas reglas que el alta a mano, sin copiarlas.
- Ver todos los errores, fila a fila y columna a columna, antes de guardar nada.
- Que cargar dos veces el mismo archivo (o confirmar dos veces) nunca duplique un animal.
- Que la carga sea todo o nada: o se guardan todos los animales nuevos o ninguno.
- Que el archivo no salga del navegador ni se guarde en el servidor.

**Non-Goals:**
- Actualizar animales existentes desde el archivo.
- Importar parcialmente, crear lotes desde el archivo, leer `.xls` u `.ods`.
- Cargar partos, tratamientos u otros datos que no sean la ficha y la baja.
- Funcionar sin conexión.

## Decisions

### 0. Fecha de compra con precisión

- **Columna nueva** `animales.precision_compra` (string(12), nulo), con los valores `exacta`, `mes` y `anio`, junto a `fecha_compra`. Se guarda igual que el nacimiento: con precisión `mes`, el día 1; con `anio`, el 1 de enero (método de normalización que ya tiene `PrecisionFecha`).
- **Sin `desconocida`**: si no se sabe ni el año de la compra, se deja la fecha vacía (solo posible en los animales de baja, como ahora). En los activos comprados siguen siendo obligatorias la fecha y su precisión.
- **Migración**: las filas con `fecha_compra` pasan a `exacta`; las demás quedan en nulo. El `down()` borra la columna. Fecha y precisión van siempre juntas: las dos con valor o las dos vacías.
- **Orden de fechas**: `FechaAproximada::desde()` ya recibe la precisión. Hasta ahora la compra se trataba siempre como exacta; ahora se le pasa `precision_compra` en `DatosAnimalRequest` (compra frente a nacimiento y a la baja) y en `DatosBajaRequest` (baja frente a la compra). Así, una compra en "2021" y un nacimiento el 10/05/2021 se aceptan, porque no es seguro que el orden sea incorrecto.
- **Frontend**: el formulario usa el componente `CampoFechaPrecision` que ya usa el nacimiento. La opción "Desconocida" solo aparece cuando la compra es opcional (alta histórica y edición de un animal de baja) y significa "sin fecha de compra"; en un alta normal no aparece. La ficha reutiliza el mismo formato que el nacimiento ("03/2021 (aprox.)"). Detalles: (1) cuando la compra es opcional, también se puede dejar sin escribir (se envía sin fecha, como hasta ahora), pero lo que se escriba tiene que estar completo (un año sin mes con "Mes y año" da error); (2) si en un alta histórica se elige "Desconocida" y después se vuelve a "¿Sigue en el rebaño? Sí", ninguna precisión queda marcada y al guardar sale "Elige la precisión de la fecha de compra", igual que con "No se sabe" en el identificador y el origen.
- **API**: `precision_compra` se recibe al crear y editar y se devuelve en el listado y en la ficha. Si se envía `fecha_compra` sin `precision_compra`, error "Elige la precisión de la fecha de compra" (no se supone `exacta`, para no tratar como exacta una fecha aproximada por un fallo del cliente).

Alternativa descartada: **mantener la compra exacta y que el usuario ponga el 1 de enero** cuando no sabe el día. Mete en el censo una fecha que parece exacta y no lo es, y las comprobaciones de orden darían errores falsos.

### 1. El archivo se lee en el navegador y las filas se validan en el backend

El navegador abre el archivo, lo convierte en una lista de filas de texto (una por animal, con su número de fila) y envía esa lista en JSON. El backend interpreta los valores, los valida y, al confirmar, los guarda.

Por qué así:
- **Las reglas viven en un solo sitio**: interpretar "03/2021" como precisión `mes`, comprobar el crotal, el orden de las fechas o si la madre existe ya está en Laravel. Si el navegador validara, habría que duplicar todas esas reglas en JavaScript y mantenerlas iguales para siempre.
- **El servidor no abre archivos binarios**: un `.xlsx` es un ZIP con XML dentro. Leerlo en el servidor expone a archivos manipulados (bombas ZIP, XML con entidades externas), que son justo los fallos históricos de las librerías de PHP. En el navegador, lo peor que puede pasar con un archivo raro es que se cuelgue esa pestaña.
- **El archivo no se sube ni se guarda**: al servidor solo llegan los valores de las celdas. No queda ninguna copia del Excel en el disco del PC, ni hay que borrar temporales.
- **Vista previa sin estado**: como el navegador conserva las filas, validar y confirmar son dos peticiones independientes con los mismos datos. El servidor no tiene que recordar "la carga pendiente" entre una y otra.
- **PHP 8.3**: la librería buena para leer hojas de cálculo en PHP (OpenSpout) exige ya PHP 8.4 en su última versión (decisión 2).

Reparto del trabajo:
- **Navegador (lectura)**: elegir la primera hoja, localizar la fila de títulos, emparejar cada columna por su título, saltar las filas vacías y convertir cada celda en texto. Las celdas que Excel guarda como fecha o como número se convierten al texto que espera el backend **sin perder dígitos** (función `celdaATexto()` en `leerArchivo.js`, con pruebas propias):
  - **Celdas de fecha** (llegan como `Date`): `AAAA-MM-DD` leyendo el día con los métodos UTC (`getUTCFullYear()`…). Con los métodos locales, en España una fecha de medianoche UTC puede quedarse en el día anterior.
  - **Números enteros** (un "Nombre o número" `12`, un año `2021` escrito en una celda numérica): sin decimales (`12`, no `12.0`) y **nunca en notación científica**. Un número grande, como un crotal de 12 dígitos escrito sin `ES` en una celda numérica, se convierte con `BigInt` o `toLocaleString('fullwide', { useGrouping: false })`, no con `String()`, que a partir de 21 dígitos da `1e+21`. Los ceros a la izquierda ya se han perdido dentro de Excel y no se pueden recuperar: por eso la plantilla pone esas columnas en formato texto, y si un crotal llega sin `ES`, el backend da el error de formato habitual.
  - **Números con decimales**: tal cual, con punto (`12.5`); el backend los rechazará donde no tengan sentido.
  - **Número de serie de Excel en una columna de fecha** (una fecha que Excel guardó como número sin formato de fecha, por ejemplo `44269`): en las tres columnas de fecha, un entero de 5 cifras se convierte a la fecha que representa (días desde el 30/12/1899) como `AAAA-MM-DD`. Un entero de 4 cifras se deja como está, porque es un año (`2021`).
  - **Booleanos** (`TRUE`/`FALSE` de Excel): `Sí`/`No`.
- **Backend (interpretación y validación)**: convertir el texto en valores del dominio (`"Hembra"` → `hembra`, `"03/2021"` → fecha `2021-03-01` con precisión `mes`) y aplicar las reglas.

Alternativa descartada: **subir el archivo y leerlo en el backend**. Mantiene todo en PHP, pero obliga a usar una librería de lectura en el servidor (decisión 2), a guardar el archivo o sus filas entre la vista previa y la confirmación (o a subirlo dos veces) y deja en el disco del PC un archivo con los datos del rebaño.

Alternativa descartada: **leer y validar todo en el navegador** y enviar solo los animales correctos. Duplicaría las reglas y la vista previa no podría saber de forma fiable qué crotales y lotes hay en el servidor.

### 2. Librerías: `read-excel-file`, `papaparse` y `fflate`

Comprobado el 08/12/2026 en npm y Packagist, instalando cada opción en una carpeta temporal y pasando `npm audit`:

| Opción | Estado | Resultado |
|---|---|---|
| **`read-excel-file`** (leer `.xlsx`) | 9.3.x, MIT, decenas de versiones publicadas en 2026 | **0 avisos**. Elegida |
| **`papaparse`** (leer `.csv`) | 5.7.x, MIT, publicada en noviembre de 2026 | **0 avisos**. Elegida |
| **`fflate`** (comprimir la plantilla) | 0.8.x, MIT; ya es dependencia de `read-excel-file` | **0 avisos**. Elegida |
| `xlsx` (SheetJS) en npm | Congelada en 0.18.5; las versiones nuevas solo se publican fuera de npm | Aviso **alto**: contaminación de prototipos y ReDoS. Descartada |
| `exceljs` | Última versión en diciembre de 2024 | Con avisos y sin mantenimiento. Descartada |
| `write-excel-file` (plantilla) | Mantenida | No permite desplegables y arrastra una dependencia con 4 avisos moderados. Descartada |
| `openspout/openspout` (PHP) | Mantenida, sin avisos | La última versión exige PHP 8.4. Descartada (y además la lectura va en el navegador) |
| `phpoffice/phpspreadsheet` (PHP) | Mantenida | 35 avisos históricos (XXE, XSS), todos corregidos, pero es pesada y la lectura va en el navegador. Descartada |

- Las versiones se fijan con `--save-exact` y se vuelve a pasar `npm audit` al instalarlas (tarea 1). **Instaladas**: `read-excel-file` 9.3.25, `papaparse` 5.7.1 y `fflate` 0.8.4; `npm audit`: 0 vulnerabilidades.
- **Números exactos**: `read-excel-file` se llama con la opción `parseNumber`, que da cada celda numérica como el texto escrito en el archivo (`"100000000001"`) en vez de un número de JavaScript; así no se pierde ningún dígito, ni siquiera en números de más de 15 cifras. Las celdas con formato de fecha siguen llegando como `Date`.
- **Columna repetida**: si dos títulos corresponden a la misma columna ("Crotal" y "CROTAL"), el archivo se rechaza con "La columna Crotal está repetida. Deja solo una", porque no se sabría cuál usar.
- `read-excel-file` no tiene entrada por defecto: se importa desde `read-excel-file/universal`, que funciona igual en el navegador y en las pruebas (Vitest con jsdom). Si diera problemas en el navegador, `read-excel-file/browser`.
- **CSV con `papaparse`**: los bytes se decodifican con `TextDecoder('utf-8', { fatal: true })`, quitando el BOM si lo hay; si no es UTF-8 válido se muestra "Guarda el archivo como CSV UTF-8", con cómo hacerlo en LibreOffice (Guardar como → "Texto CSV", juego de caracteres "Unicode (UTF-8)") y en Excel (Guardar como → "CSV UTF-8 (delimitado por comas)"). El separador es el que más aparece en la fila de títulos, entre `;` y `,` (Excel en español usa `;`): la detección automática de `papaparse` se probó y elige la coma en archivos separados por punto y coma con pocas filas o con líneas vacías.
- **Plantilla con `fflate`**: un `.xlsx` mínimo son unos pocos archivos XML dentro de un ZIP. El módulo `plantillaXlsx.js` escribe esos XML (hojas, estilos con el formato de texto `@` y validaciones de datos tipo lista) y `fflate` los comprime. Es poco código, sin dependencias con avisos, y sirve también para **generar los `.xlsx` de prueba** desde las pruebas (decisión 10).

### 3. Columnas del archivo

Las columnas se reconocen por su **título**, sin distinguir mayúsculas, tildes ni espacios, y en cualquier orden. Las columnas desconocidas se ignoran con un aviso. Si falta una columna obligatoria (Crotal o Sexo), el archivo entero se rechaza antes de validar, con un mensaje que dice cuál falta.

| Título | Campo | Valores admitidos |
|---|---|---|
| Crotal | `codigo_oficial` | `ES` + 12 dígitos, con o sin espacios |
| Identificador electrónico | `tipo_electronico` | Bolo · Crotal electrónico · Ninguno |
| Nombre o número | `nombre_o_numero` | Texto |
| Sexo | `sexo` | Hembra · Macho |
| Reproductor | `reproductor` | Sí · No (vacío = No) |
| Raza | `raza` | Texto |
| Fecha de nacimiento | `fecha_nacimiento` + precisión | `dd/mm/aaaa`, `mm/aaaa`, `aaaa` o vacía |
| Origen | `origen` | Nacida · Comprada |
| Fecha de compra | `fecha_compra` + precisión | `dd/mm/aaaa`, `mm/aaaa`, `aaaa` o vacía |
| Procedencia | `procedencia` | Texto |
| Madre | `madre_id` | Crotal de la madre |
| Padre | `padre_id` | Crotal del padre |
| Lote | `lote_id` | Nombre de un lote activo |
| Notas | `notas` | Texto |
| Motivo de baja | `baja.motivo` | Venta · Muerte · Sacrificio |
| Fecha de baja | `baja.fecha` + precisión | `dd/mm/aaaa`, `mm/aaaa` o `aaaa` |
| Causa de la muerte | `baja.causa` | Enfermedad · Parto · Accidente · Ataque de animales · Vejez · Desconocida · Otra |
| Detalle de la baja | `baja.detalle` | Texto |

- Los valores de lista se comparan sin mayúsculas ni tildes ("si", "SÍ", "crotal electronico" valen).
- **Fechas** (nacimiento, compra y baja): la precisión se deduce de cómo está escrita: `14/03/2021` → `exacta`; `03/2021` o `3/2021` → `mes`; `2021` → `anio`. También se admite `AAAA-MM-DD` (lo que envía el navegador cuando la celda es una fecha de Excel), con precisión `exacta`. Vacía significa: en el nacimiento, precisión `desconocida`; en la compra y la baja, que no se indica (y se aplican las reglas de si es obligatoria).
- Si alguna columna de la baja tiene valor, la fila es un **alta histórica** y el motivo pasa a ser obligatorio.

### 4. La plantilla

Se genera en el navegador al pulsar "Descargar plantilla" (`plantilla-carga-ovidex.xlsx`). No se guarda ningún `.xlsx` en el repositorio.
- **Hoja "Animales"**: solo la fila de títulos, en negrita e inmovilizada. Las columnas Crotal, Madre, Padre, Nombre o número y las tres de fechas tienen el **formato de texto**, para que Excel no quite ceros ni convierta `03/2021` en una fecha exacta del día 1.
- **Desplegables** (validación de datos tipo lista) en Identificador electrónico, Sexo, Reproductor, Origen, Motivo de baja, Causa de la muerte y Lote, hasta la fila 2000. Las listas están en una hoja oculta "Listas", porque una lista escrita en la propia validación no puede pasar de 255 caracteres. Los nombres de los **lotes activos** se leen de la app en el momento de descargar.
- **Hoja "Ayuda"**: qué significa cada columna, qué valores admite, cómo escribir las fechas aproximadas y una fila de ejemplo inventada (`ES 0000 0000 0001`). Como la app solo lee la primera hoja, el ejemplo nunca se carga por error.

### 5. Validación fila a fila: `POST /api/carga-censo/validar`

El servicio `CargaCenso` recibe todas las filas y devuelve el resultado de cada una sin guardar nada:

```json
{
  "resumen": { "total": 3, "nuevas": 1, "activas": 1, "bajas": 0, "ya_existen": 1, "con_errores": 1 },
  "filas": [
    { "fila": 2, "codigo_oficial": "ES000000000001", "resultado": "nueva", "tipo": "activa", "errores": {} },
    { "fila": 3, "codigo_oficial": "ES000000000002", "resultado": "ya_existe", "tipo": "activa", "errores": {} },
    { "fila": 4, "codigo_oficial": "ES000000000003", "resultado": "error", "tipo": "baja",
      "errores": { "Fecha de baja": ["Escribe la fecha como dd/mm/aaaa, mm/aaaa o aaaa"] } }
  ]
}
```

- `fila` es el número de fila **del archivo** (el que se ve en Excel), que envía el navegador.
- Los errores se agrupan por el **título de la columna**, no por el nombre interno del campo, para que se sepa qué celda corregir. Una fila puede tener varios errores a la vez.
- Pasos para cada fila: (1) interpretar los textos (decisión 3); si un valor no se entiende, error en su columna; (2) aplicar las reglas del animal (decisión 6); (3) comprobaciones contra el archivo y el censo (decisiones 7 y 8).
- Para no hacer una consulta por fila, se cargan de una vez los crotales del censo que aparecen en el archivo (como animal o como madre o padre) y los lotes por su nombre normalizado.
- **Límite: 2000 filas con datos por carga** (las filas vacías no cuentan). Por qué 2000: el rebaño es de cientos de animales y el historial de ovejas muertas que se recupere se mide también en cientos, así que 2000 deja margen de sobra para hacerlo de una vez. A la vez, mantiene acotados el tamaño de la petición (unos 1–2 MB de JSON), el tiempo de una transacción y el de pintar la vista previa en el móvil. El navegador lo comprueba antes de enviar nada, con el mensaje: "El archivo tiene 2.345 filas con datos y el máximo por carga es 2000. Divídelo en varios archivos: las filas que ya estén en el censo se omiten, así que puedes cargarlos uno detrás de otro". El backend lo vuelve a comprobar (422, "La carga tiene más de 2000 filas. Divide el archivo en varios") por si llega una petición sin pasar por la pantalla. El número está en una constante en cada lado, para cambiarlo en un solo sitio si hiciera falta.

### 6. Las reglas del animal se sacan a `ReglasAnimal`

Igual que se hizo con `ReglasBaja`, las reglas por campo y las comprobaciones entre campos de `DatosAnimalRequest` (formato y normalización del crotal, valores permitidos, precisión de las fechas, datos de compra, reproductor solo en machos, campos opcionales en el alta histórica, orden de las fechas) pasan a una clase `ReglasAnimal` que usan tanto el Form Request como la carga. `DatosAnimalRequest` la llama y su comportamiento no cambia; las pruebas actuales del censo y de las bajas lo garantizan.

Lo que **no** se reutiliza tal cual son las comprobaciones de madre, padre y lote, porque en la carga se indican por crotal o por nombre, no por identificador, y la madre puede estar en el mismo archivo. `CargaCenso` resuelve primero el crotal o el nombre a un identificador y luego aplica las mismas reglas (la madre es hembra, el padre es macho, el lote está activo, los animales de baja no llevan lote) con los mismos mensajes.

### 7. Cómo se evita duplicar animales

Hay cuatro situaciones distintas y cada una tiene su defensa:

1. **El crotal ya está en el censo** (por ejemplo, se sube otra vez el mismo archivo): la fila sale como `ya_existe`, con el aviso "Ya está en el censo, se omite", y al confirmar no se toca. La comparación se hace con el crotal normalizado (mayúsculas y sin espacios), así que `es 0000 0000 0001` y `ES000000000001` son el mismo. No bloquea la carga, de modo que el mismo archivo se puede subir varias veces o ampliarse poco a poco.
2. **El crotal se repite dentro del archivo**: error en todas las filas que lo llevan ("Este crotal se repite en las filas 4 y 9"). No se elige una de ellas, porque no se sabe cuál es la buena.
3. **Se confirma dos veces** (doble pulsación, o reintento tras un corte): el navegador desactiva el botón mientras se envía. Si aun así llegan dos confirmaciones, la segunda vuelve a validar, encuentra todos los crotales como `ya_existe` y no crea nada. Los UUID de los animales y de las bajas se generan en el navegador al leer el archivo, así que la misma carga lleva siempre los mismos identificadores.
4. **Dos cargas a la vez** con algún crotal en común: el índice único del código oficial en la base de datos impide el segundo. Si al guardar salta esa restricción, se deshace toda la transacción y la API responde 409 con "El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo".

### 8. Comprobaciones propias del archivo

- **Madre y padre por crotal**: antes de validar ninguna fila se hace un índice de todos los crotales del archivo, de modo que el orden de las filas no importa (la madre puede estar en una fila posterior a la de su cría). Se busca primero en ese índice y después en el censo (en cualquier estado). Si no aparece en ninguno: "La madre no está en el censo ni en el archivo". El sexo se comprueba con el del animal encontrado (de la fila del archivo o del censo). Si la madre es una fila del archivo que tiene errores, la fila de la hija no da error por eso (el usuario ya ve el error en la de la madre, y al ser todo o nada no se guardará ninguna de las dos).
- **Genealogía en círculo** (A madre de B y B madre de A dentro del archivo): error en las filas implicadas.
- **Lote por nombre**: se normaliza igual que al crear un lote (espacios) y se busca sin distinguir mayúsculas. Si no existe: "No hay ningún lote con ese nombre"; si está archivado: "Ese lote está archivado".

### 9. Confirmar: `POST /api/carga-censo/importar`

- Recibe las mismas filas y **vuelve a validarlas todas** (entre la vista previa y la confirmación pudo cambiar el censo), dentro de la transacción y después de bloquear los lotes. Si alguna fila tiene errores responde 422 con el mismo formato que la validación y no guarda nada.
- **Regla de bloquear antes de cualquier lectura normal** (como en `AnimalController` y `Bajas`): en MariaDB, la primera lectura normal de una transacción fija lo que verá; si después bloquea una fila que otra persona cambió entre medias, falla con el error 1020 y la API respondería 500. Por eso:
  - **Antes de la transacción**: se averiguan los identificadores de los lotes que nombra el archivo (lectura aparte, que no afecta a la transacción).
  - **Paso 1, lo primero dentro**: bloquear esos lotes con `lockForUpdate()`, **ordenados por id**, en el mismo orden que `CambiosLote` (primero los lotes, después los animales). Si alguien está archivando uno, la carga espera; dos cargas a la vez bloquean los lotes en el mismo orden y no se bloquean entre sí.
  - **Paso 2**: volver a analizar con los lotes ya bloqueados, de modo que **se vuelve a comprobar dentro que siguen activos**: un lote archivado justo antes da el error de la fila "Ese lote está archivado" (422). Si un animal fuera a un lote que no se bloqueó (porque se renombró entre medias para llamarse como el del archivo), 409.
- Después, en la misma transacción: (3) crea los animales nuevos (las altas históricas con `Bajas::registrarHistorica`, que es el único que pone un animal de baja), con la madre y el padre que ya están en el censo; (4) pone la madre y el padre que son otra fila del archivo, ahora que todos existen (así el orden de las filas no choca con las claves foráneas); (5) mete en cada lote a sus animales con `CambiosLote::mover()`, que guarda los movimientos con un identificador de operación por lote. El usuario de la sesión queda como creador. Si algo falla, no se guarda nada.
- **Comprobado en MariaDB** con el escenario 5 de `tests/Manual/concurrencia-lotes.php` (una persona archiva el lote mientras otra confirma la carga) y su contraprueba C (sin el bloqueo, la carga termina en un error 500).
- Responde 201 con el resumen (animales creados, activos, de baja y omitidos). Si todas las filas ya existían, responde 200 sin crear nada.
- 2000 filas en una transacción es poco para MariaDB. Si en la práctica tarda, se puede insertar por bloques dentro de la misma transacción sin cambiar el comportamiento.

### 10. La pantalla en el frontend

`/mas/carga`, enlazada desde Más como "Cargar desde Excel". Pasos:
1. **Inicio**: explicación breve, botón "Descargar plantilla" y botón para elegir el archivo (`accept=".xlsx,.csv"`, máximo 5 MB).
2. **Leyendo y comprobando**: lectura en el navegador y llamada a `validar`. Los errores del archivo entero (formato no admitido, falta la columna Crotal, demasiadas filas, CSV que no es UTF-8, hoja vacía) se muestran sin llegar a la vista previa.
3. **Vista previa**: resumen con las cifras y una lista de filas con filtro "Con errores · Se omiten · Todas" (por defecto, "Con errores" si hay alguno). Cada fila muestra "Fila 7", el crotal agrupado, si será activa o de baja y sus errores por columna. El botón "Cargar N animales" solo se activa si no hay errores y hay al menos un animal nuevo; con errores se muestra "Corrige el archivo y vuelve a subirlo" y un botón para elegir otro archivo.
4. **Hecho**: resumen de lo creado, `recargar()` del censo y enlace a Rebaño.

Las filas leídas se guardan en el estado de la pantalla, no en IndexedDB: si se sale, se pierde la carga a medias, que es lo esperado.

- **Carga diferida**: la pantalla se importa con `lazy()` en `App.jsx`. Las tres librerías de hojas de cálculo suman unos 115 kB que el resto de la app no usa; así solo se descargan al entrar en `/mas/carga` y el arranque de la app no crece.
- **Conexión**: al entrar, la pantalla consulta `/api/estado` con la misma función que "Estado de la conexión" (sacada a `api/estado.js`). Sin respuesta, se avisa y no se puede elegir archivo, con un botón para volver a comprobar.
- **Si el servidor responde 409 al confirmar**, la pantalla vuelve a comprobar las filas sola y muestra la vista previa actualizada (las filas que guardó la otra carga pasan a "se omite"), con un aviso. Si no se puede confirmar por un fallo de conexión, se puede reintentar sin riesgo: las filas llevan los mismos UUID y crotales, y las ya guardadas se omiten.

**Pruebas sin archivos reales**: un ayudante de pruebas (`src/pruebas/hojaCalculo.js`) crea en memoria `.xlsx` con datos inventados usando el mismo generador que la plantilla, y los CSV se escriben como texto en la propia prueba (con y sin BOM, con `;`). En el backend las pruebas envían directamente las filas en JSON. Ningún archivo de hoja de cálculo se guarda en el repositorio.

## Risks / Trade-offs

- [Excel convierte lo que se escribe: `03/2021` en una fecha exacta, `ES 0000…` sin problema, pero un número largo en notación científica] → La plantilla pone esas columnas en formato texto. Si el usuario usa su propio Excel con fechas de tipo fecha, se toman como exactas, y la ayuda lo explica.
- [Un CSV guardado como "CSV (delimitado por comas)" en Excel en español no es UTF-8, sino Windows-1252] → Mensaje claro pidiendo "CSV UTF-8" o, mejor, el propio `.xlsx`.
- [La lectura de un archivo grande o manipulado bloquea la pestaña] → Límite de 5 MB y de 2000 filas; el riesgo queda en el navegador, no en el servidor.
- [Las reglas sacadas a `ReglasAnimal` cambian sin querer el alta a mano] → Se hace como primera tarea del backend, sin tocar nada más, y se pasan todas las pruebas existentes antes de seguir.
- [Una fila que ya existe tiene datos distintos en el archivo y el usuario espera que se actualicen] → La vista previa dice "se omite" y la propuesta lo deja fuera; se puede plantear más adelante.
- [Cambiar la fecha de compra toca el alta a mano, la edición, la ficha y las bajas, no solo la carga] → Va en su propio bloque de tareas, antes que la carga, con sus pruebas; las pruebas actuales de compra y de bajas deben seguir pasando con la precisión `exacta`.
- [La plantilla se genera a mano (XML) y Excel o LibreOffice podrían abrirla con un aviso de "reparar"] → Se prueba en la comprobación final abriéndola en la hoja de cálculo: sin avisos, con los desplegables funcionando y con las columnas de texto respetadas. **Comprobado en LibreOffice Calc** (el programa que se usa en la explotación) el 09/12/2026: se abre sin avisos, "Listas" está oculta, los desplegables funcionan (también el de lotes activos) y lo escrito en las columnas de texto se conserva tal cual. No se ha probado en Microsoft Excel.
- [Todo o nada obliga a corregir el archivo aunque falle una sola fila de cientos] → Es lo acordado; los errores se ven todos a la vez y con su número de fila, así que se corrigen de una pasada.
- [`fflate` 0.8.4 se publicó hace poco] → Versión fijada, `npm audit` al instalar y es la misma que ya usa `read-excel-file`.

## Migration Plan

- Una migración (`precision_compra`), que pone `exacta` en las compras ya guardadas. Ejecutar `php artisan migrate` en desarrollo.
- Instalar las dependencias del frontend (`npm install`) al bajar la rama.
- Vuelta atrás: quitar las rutas y la pantalla. Los animales cargados son animales normales; si una carga sale mal, se corrigen o se dan de baja como cualquier otro (no existe borrado de animales). El `down()` de la migración quita `precision_compra` (las fechas aproximadas quedarían como si fueran exactas).

## Open Questions

Ninguna.
