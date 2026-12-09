# pantalla-carga-censo Specification

## Purpose
Ofrecer en la sección Más una pantalla para cargar el censo desde un archivo .xlsx o .csv: descargar una plantilla generada por la app, leer el archivo en el navegador, ver una vista previa con los errores de cada fila antes de guardar y confirmar la carga, con un resumen de lo creado.
## Requirements
### Requirement: Pantalla de carga
La pantalla "Cargar desde Excel" (`/mas/carga`) SHALL explicar brevemente para qué sirve, ofrecer un botón "Descargar plantilla" y un botón para elegir un archivo `.xlsx` o `.csv`, y tener un enlace para volver a Más. La carga MUST necesitar conexión con el servidor: si no la hay, MUST mostrarse un aviso y MUST NOT poder elegirse un archivo.

#### Scenario: Entrar en la pantalla
- **WHEN** el usuario con sesión abre `/mas/carga`
- **THEN** ve la explicación, el botón "Descargar plantilla", el botón para elegir el archivo y el enlace para volver a Más

#### Scenario: Sin conexión
- **WHEN** el usuario, con la app ya abierta, entra en la pantalla desde Más sin conexión con el servidor (sin recargar la página: al recargar sin conexión se muestra el aviso general de la app)
- **THEN** ve un aviso de que la carga necesita conexión y no puede elegir un archivo

### Requirement: Plantilla descargable
La plantilla SHALL generarse en el navegador como un archivo `.xlsx` llamado `plantilla-carga-ovidex.xlsx`, sin guardarse en el repositorio. Su primera hoja, "Animales", MUST contener solo la fila de títulos con todas las columnas admitidas. Las columnas Crotal, Madre, Padre, Nombre o número, Fecha de nacimiento, Fecha de compra y Fecha de baja MUST tener formato de texto. Las columnas Identificador electrónico, Sexo, Reproductor, Origen, Motivo de baja, Causa de la muerte y Lote MUST tener un desplegable con sus valores admitidos; el del Lote MUST tener los nombres de los lotes activos en el momento de descargarla. La plantilla MUST incluir una hoja "Ayuda" con la explicación de cada columna y una fila de ejemplo con datos inventados, que MUST NOT estar en la hoja "Animales".

#### Scenario: Descargar la plantilla
- **WHEN** el usuario pulsa "Descargar plantilla"
- **THEN** se descarga `plantilla-carga-ovidex.xlsx` con la hoja "Animales" que tiene solo los títulos y la hoja "Ayuda"

#### Scenario: Columnas de códigos en formato texto
- **WHEN** se genera la plantilla
- **THEN** las columnas Crotal, Madre, Padre y las de fechas tienen formato de texto

#### Scenario: Desplegables
- **WHEN** se genera la plantilla con los lotes activos "Lote de prueba A" y "Lote de prueba B" y uno archivado
- **THEN** la columna Sexo ofrece Hembra y Macho y la columna Lote ofrece solo los dos lotes activos

#### Scenario: Leer la plantilla vacía
- **WHEN** el usuario sube la plantilla sin rellenar
- **THEN** se muestra el aviso "El archivo no tiene ninguna fila con datos" y no se llega a la vista previa

#### Scenario: La plantilla se abre en Excel o LibreOffice sin avisos
- **WHEN** se abre en Excel o LibreOffice la plantilla generada por la app
- **THEN** se abre sin ningún aviso de reparación, los desplegables ofrecen sus valores y lo escrito en las columnas de texto se conserva tal cual

### Requirement: Lectura del archivo en el navegador
El archivo SHALL leerse en el navegador, sin subirlo al servidor: solo se envían los valores de las celdas. De un `.xlsx` MUST leerse la primera hoja. De un `.csv` MUST admitirse el separador punto y coma o coma, y la codificación UTF-8 con o sin BOM. La primera fila MUST tomarse como títulos y emparejarse con las columnas admitidas sin distinguir mayúsculas, tildes ni espacios, en cualquier orden; las columnas desconocidas MUST ignorarse avisando de cuáles son. Las filas vacías MUST saltarse. Cada fila MUST conservar su número en el archivo y recibir un UUID para el animal y otro para su baja. Las celdas que Excel guarda como fecha o como número MUST convertirse al texto esperado sin perder dígitos: las fechas de Excel como `AAAA-MM-DD` (el mismo día que se ve en Excel, sin desfase por la zona horaria), los números enteros sin decimales y sin notación científica, los números de serie de Excel en las columnas de fecha como la fecha que representan (salvo un entero de 4 cifras, que es un año) y los valores verdadero y falso como "Sí" y "No". Los problemas del archivo entero MUST mostrarse sin llegar a la vista previa: formato no admitido, archivo de más de 5 MB, CSV que no es UTF-8 ("Guarda el archivo como CSV UTF-8"), falta la columna Crotal o Sexo ("Falta la columna Crotal"), más de 2000 filas con datos (sin contar las vacías), con un mensaje que diga cuántas tiene, cuál es el máximo y que se puede dividir en varios archivos, o ninguna fila con datos.

#### Scenario: Demasiadas filas
- **WHEN** el usuario elige un archivo con 2345 filas con datos
- **THEN** ve el aviso "El archivo tiene 2.345 filas con datos y el máximo por carga es 2000. Divídelo en varios archivos: las filas que ya estén en el censo se omiten, así que puedes cargarlos uno detrás de otro" y no se envía nada al servidor

#### Scenario: Filas vacías que no cuentan
- **WHEN** el archivo tiene 2000 filas con datos y otras filas vacías intercaladas
- **THEN** se leen las 2000 filas y se pasa a comprobarlas

#### Scenario: Leer un xlsx
- **WHEN** el usuario elige un `.xlsx` con los títulos en otro orden y tres animales inventados
- **THEN** se leen las tres filas con sus números de fila del archivo y se pasa a comprobarlas

#### Scenario: CSV de Excel o LibreOffice en español
- **WHEN** el usuario elige un `.csv` en UTF-8 con BOM y separado por punto y coma
- **THEN** se leen las filas correctamente, sin el BOM en el primer título

#### Scenario: CSV sin BOM
- **WHEN** el usuario elige un `.csv` en UTF-8 sin BOM con tildes en los valores
- **THEN** las tildes se leen correctamente

#### Scenario: CSV en otra codificación
- **WHEN** el usuario elige un `.csv` que no es UTF-8 válido
- **THEN** ve el aviso "Guarda el archivo como CSV UTF-8" y no se envía nada al servidor

#### Scenario: Falta una columna obligatoria
- **WHEN** el archivo no tiene la columna Crotal
- **THEN** ve el aviso "Falta la columna Crotal" y no se envía nada al servidor

#### Scenario: Columna desconocida
- **WHEN** el archivo tiene además una columna "Color"
- **THEN** se ignora y la pantalla avisa de que la columna "Color" no se usa

#### Scenario: Celda de fecha de Excel
- **WHEN** una celda de Fecha de nacimiento es una fecha de Excel del 14/03/2021
- **THEN** se envía como `2021-03-14`, también si el navegador está en una zona horaria con desfase respecto a UTC

#### Scenario: Número entero en una celda numérica
- **WHEN** la celda de Nombre o número es el número 12
- **THEN** se envía como `12`, no como `12.0`

#### Scenario: Número largo sin notación científica
- **WHEN** una celda numérica de la columna Madre tiene el número 100000000001
- **THEN** se envía como `100000000001`, con todos sus dígitos y sin notación científica, y el servidor responde con el error de formato del crotal

#### Scenario: Año en una celda numérica
- **WHEN** la celda de Fecha de nacimiento es el número 2021
- **THEN** se envía como `2021` y se interpreta como precisión de año

#### Scenario: Número de serie de Excel en una columna de fecha
- **WHEN** la celda de Fecha de compra es el número 44269 sin formato de fecha
- **THEN** se envía como `2021-03-14`

#### Scenario: Verdadero o falso de Excel
- **WHEN** la celda de Reproductor es el valor VERDADERO de Excel o LibreOffice
- **THEN** se envía como `Sí`

#### Scenario: Formato no admitido
- **WHEN** el usuario elige un archivo `.xls`
- **THEN** ve un aviso de que solo se admiten `.xlsx` y `.csv`

### Requirement: Vista previa con los errores fila a fila
Después de leer el archivo, la app SHALL comprobar las filas con el servidor y mostrar una vista previa sin guardar nada. La vista previa MUST mostrar un resumen con el número de animales nuevos (activos y de baja), de filas que ya están en el censo y de filas con errores, y una lista de filas con un filtro "Con errores", "Se omiten" y "Todas", que MUST empezar en "Con errores" si hay alguno. Cada fila MUST mostrar "Fila N" con su número en el archivo, el crotal agrupado, si será activa o de baja, y sus errores, cada uno con el título de su columna. Las filas cuyo crotal ya está en el censo MUST mostrar "Ya está en el censo, se omite".

#### Scenario: Ver los errores
- **WHEN** el archivo tiene la fila 7 con la Fecha de nacimiento mal escrita
- **THEN** la vista previa muestra "Fila 7", su crotal y "Fecha de nacimiento: Escribe la fecha como dd/mm/aaaa, mm/aaaa o aaaa"

#### Scenario: Filtro inicial
- **WHEN** la vista previa tiene alguna fila con errores
- **THEN** el filtro "Con errores" está elegido y solo se ven esas filas

#### Scenario: Filas que se omiten
- **WHEN** una fila tiene un crotal que ya está en el censo y se elige el filtro "Se omiten"
- **THEN** se ve esa fila con el aviso "Ya está en el censo, se omite"

#### Scenario: Error del servidor al comprobar
- **WHEN** el servidor no responde al comprobar las filas
- **THEN** se muestra un aviso de error con la opción de reintentar y no se muestra la vista previa

### Requirement: Confirmar la carga
El botón "Cargar N animales", con N el número de animales nuevos, SHALL estar activo solo si no hay ninguna fila con errores y hay al menos un animal nuevo. Con errores, MUST mostrarse "Corrige el archivo y vuelve a subirlo" y un botón para elegir otro archivo. Mientras se envía la carga, el botón MUST estar desactivado. Si el servidor responde con errores en las filas (porque el censo cambió), MUST volver a la vista previa con esos errores. Al terminar, MUST mostrarse cuántos animales se han creado (activos y de baja) y cuántos se han omitido, MUST volver a cargarse el censo y MUST ofrecerse un enlace a Rebaño.

#### Scenario: Confirmar sin errores
- **WHEN** la vista previa tiene tres animales nuevos sin errores y el usuario pulsa "Cargar 3 animales"
- **THEN** se guardan, se muestra que se han creado 3 animales y, al ir a Rebaño, aparecen en la lista

#### Scenario: Con errores no se puede confirmar
- **WHEN** la vista previa tiene alguna fila con errores
- **THEN** el botón de cargar está desactivado y se ve "Corrige el archivo y vuelve a subirlo"

#### Scenario: Todas las filas ya existen
- **WHEN** todas las filas del archivo ya están en el censo
- **THEN** el botón de cargar está desactivado y el resumen indica que no hay animales nuevos

#### Scenario: Doble pulsación
- **WHEN** el usuario pulsa dos veces seguidas "Cargar 3 animales"
- **THEN** solo se envía una carga

#### Scenario: El censo cambió antes de confirmar
- **WHEN** al confirmar el servidor responde que una fila tiene ahora un error
- **THEN** la vista previa vuelve a mostrarse con ese error y no se ha guardado nada

