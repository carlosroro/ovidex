# carga-censo Specification

## Purpose
Dar de alta muchos animales de una vez a partir de las filas de una hoja de cálculo: interpretar sus valores, comprobarlas con las mismas reglas que el alta a mano (crotal, sexo, fechas con precisión, madre, padre, lote, compra y baja), detectar crotales repetidos o que ya existen, mostrar el resultado fila a fila sin guardar nada y, al confirmar, guardar todo o nada mediante una API protegida por la sesión.
## Requirements
### Requirement: Filas de la carga
La carga SHALL recibir una lista de filas, cada una con su número de fila en el archivo, un UUID para el animal, un UUID para su baja y los valores de sus celdas como texto, identificados por el título de su columna. Las columnas admitidas MUST ser: Crotal, Identificador electrónico, Nombre o número, Sexo, Reproductor, Raza, Fecha de nacimiento, Origen, Fecha de compra, Procedencia, Madre, Padre, Lote, Notas, Motivo de baja, Fecha de baja, Causa de la muerte y Detalle de la baja. Los títulos MUST reconocerse sin distinguir mayúsculas, tildes ni espacios sobrantes. Una carga MUST tener al menos una fila y como mucho 2000; si no, MUST rechazarse entera con 422 sin validar ninguna fila.

#### Scenario: Títulos escritos de otra forma
- **WHEN** una fila llega con las columnas `CROTAL`, `sexo` y `Identificador Electronico`
- **THEN** se reconocen como Crotal, Sexo e Identificador electrónico

#### Scenario: Justo en el límite
- **WHEN** se valida una carga con 2000 filas
- **THEN** se validan todas

#### Scenario: Demasiadas filas
- **WHEN** se envía una carga con 2001 filas
- **THEN** la API responde 422 con el mensaje "La carga tiene más de 2000 filas. Divide el archivo en varios" y no valida ninguna

### Requirement: Interpretación de los valores
Los valores de lista SHALL reconocerse sin distinguir mayúsculas ni tildes: Identificador electrónico (Bolo, Crotal electrónico, Ninguno), Sexo (Hembra, Macho), Reproductor (Sí, No; vacío equivale a No), Origen (Nacida, Comprada), Motivo de baja (Venta, Muerte, Sacrificio) y Causa de la muerte (Enfermedad, Parto, Accidente, Ataque de animales, Vejez, Desconocida, Otra). En las fechas de nacimiento, de compra y de baja, la precisión MUST deducirse de cómo está escrita la fecha: `dd/mm/aaaa` o `aaaa-mm-dd` es `exacta`, `mm/aaaa` es `mes` y `aaaa` es `anio`. Una fecha de nacimiento vacía MUST tratarse como precisión `desconocida`; una fecha de compra o de baja vacía, como no indicada. Un valor que no se entiende MUST dar un error en su columna. Las celdas vacías MUST tratarse como valores no indicados.

#### Scenario: Valores con otras mayúsculas y sin tildes
- **WHEN** una fila tiene Sexo `HEMBRA`, Reproductor `no` e Identificador electrónico `crotal electronico`
- **THEN** se interpreta como hembra, no reproductora, con crotal electrónico

#### Scenario: Fecha de mes
- **WHEN** una fila tiene la Fecha de nacimiento `03/2021`
- **THEN** se interpreta como precisión `mes` y fecha `2021-03-01`

#### Scenario: Fecha de año
- **WHEN** una fila tiene la Fecha de nacimiento `2021`
- **THEN** se interpreta como precisión `anio` y fecha `2021-01-01`

#### Scenario: Fecha mal escrita
- **WHEN** una fila tiene la Fecha de nacimiento `31/02/2021`
- **THEN** la fila tiene en la columna Fecha de nacimiento el error "Escribe la fecha como dd/mm/aaaa, mm/aaaa o aaaa"

#### Scenario: Valor de lista desconocido
- **WHEN** una fila tiene el Sexo `Cordero`
- **THEN** la fila tiene en la columna Sexo el error "Escribe Hembra o Macho"

#### Scenario: Fecha de compra solo con el año
- **WHEN** una fila activa con origen Comprada tiene la Fecha de compra `2022`
- **THEN** se interpreta como compra con precisión `anio` y fecha `2022-01-01`, sin errores

#### Scenario: Compra aproximada en el año del nacimiento
- **WHEN** una fila tiene la Fecha de nacimiento `10/05/2021` y la Fecha de compra `2021`
- **THEN** la fila no tiene errores, porque no es seguro que la compra sea anterior al nacimiento

#### Scenario: Activa comprada sin fecha de compra
- **WHEN** una fila sin datos de baja tiene origen Comprada y la Fecha de compra vacía
- **THEN** la fila tiene en la columna Fecha de compra el error "Indica la fecha de compra"

### Requirement: Mismas reglas que el alta a mano
Cada fila SHALL validarse con las mismas reglas y los mismos mensajes que el alta de un animal en la API del censo. Si la fila tiene algún valor en Motivo de baja, Fecha de baja, Causa de la muerte o Detalle de la baja, MUST tratarse como un alta histórica, con las reglas de las bajas y los campos que son opcionales en el alta histórica; si no, como un alta de un animal activo. Las comprobaciones del alta a mano y de la carga MUST compartir el mismo código, de modo que un cambio en una regla se aplique a las dos.

#### Scenario: Crotal con formato incorrecto
- **WHEN** una fila tiene el Crotal `ES 0000 0001`
- **THEN** la fila tiene en la columna Crotal el error "El código oficial debe ser ES seguido de 12 dígitos"

#### Scenario: Activa sin identificador electrónico
- **WHEN** una fila sin datos de baja no tiene Identificador electrónico
- **THEN** la fila tiene en la columna Identificador electrónico el error "Elige el identificador electrónico"

#### Scenario: Alta histórica con datos mínimos
- **WHEN** una fila tiene solo Crotal, Sexo, Motivo de baja `Muerte`, Fecha de baja `2019` y Causa de la muerte `Desconocida`
- **THEN** la fila no tiene errores y es de tipo baja

#### Scenario: Datos de baja sin motivo
- **WHEN** una fila tiene la Fecha de baja `2019` pero no el Motivo de baja
- **THEN** la fila tiene un error en la columna Motivo de baja

#### Scenario: Varios errores en una fila
- **WHEN** una fila tiene un Sexo desconocido y una Fecha de nacimiento futura
- **THEN** la fila muestra los dos errores, cada uno en su columna

### Requirement: Madre, padre y lote en la carga
La madre y el padre SHALL indicarse por su crotal, escrito con o sin espacios, y MUST buscarse entre todas las filas del archivo, sea cual sea su posición (también en una fila posterior a la del hijo), y en el censo, en cualquier estado. Si no están en ninguno de los dos, MUST darse el error "La madre no está en el censo ni en el archivo" (o "El padre no está en el censo ni en el archivo"). La madre MUST ser hembra y el padre macho, con los mismos mensajes que en el alta a mano, y un animal MUST NOT ser su propia madre ni su propio padre. Las filas del archivo MUST NOT formar una genealogía circular. El lote SHALL indicarse por su nombre, comparado sin mayúsculas y sin espacios sobrantes, y MUST ser un lote existente y activo; los animales de baja MUST NOT llevar lote.

#### Scenario: Madre en el mismo archivo, más abajo
- **WHEN** la fila 3 tiene como Madre `ES 0000 0000 0010` y ese crotal es una hembra de la fila 8 del mismo archivo
- **THEN** la fila 3 no tiene error en la madre

#### Scenario: Padre en el mismo archivo, más abajo
- **WHEN** la fila 2 tiene como Padre `ES 0000 0000 0020` y ese crotal es un macho de la fila 15 del mismo archivo
- **THEN** la fila 2 no tiene error en el padre y, al importar, el animal queda con ese padre

#### Scenario: Madre en el censo
- **WHEN** una fila tiene como Madre el crotal de una hembra del censo que no está en el archivo
- **THEN** la fila no tiene error en la madre

#### Scenario: Madre que no existe
- **WHEN** una fila tiene como Madre un crotal que no está en el censo ni en el archivo
- **THEN** la fila tiene en la columna Madre el error "La madre no está en el censo ni en el archivo"

#### Scenario: Madre del censo que es macho
- **WHEN** una fila tiene como Madre el crotal de un macho del censo
- **THEN** la fila tiene en la columna Madre el error "La madre tiene que ser una hembra"

#### Scenario: Genealogía circular
- **WHEN** en el archivo la hembra de la fila 2 es madre de la de la fila 3 y la de la fila 3 es madre de la de la fila 2
- **THEN** las dos filas tienen un error en la columna Madre

#### Scenario: Lote con otras mayúsculas
- **WHEN** existe el lote activo "Lote de prueba A" y una fila tiene el Lote `lote de prueba a`
- **THEN** la fila no tiene error y el animal irá a ese lote

#### Scenario: Lote que no existe
- **WHEN** una fila tiene un Lote que no es el nombre de ningún lote
- **THEN** la fila tiene en la columna Lote el error "No hay ningún lote con ese nombre"

#### Scenario: Lote archivado
- **WHEN** una fila tiene el nombre de un lote archivado
- **THEN** la fila tiene en la columna Lote el error "Ese lote está archivado"

#### Scenario: Alta histórica con lote
- **WHEN** una fila con datos de baja tiene un Lote
- **THEN** la fila tiene un error en la columna Lote

### Requirement: Crotales repetidos y que ya existen
El crotal de cada fila SHALL compararse ya normalizado (mayúsculas y sin espacios). Si el crotal ya lo tiene un animal del censo, en cualquier estado, la fila MUST marcarse como "ya existe", MUST NOT tener errores por ello, MUST NOT bloquear la carga y MUST NOT cambiar nada del animal existente al confirmar. Si el mismo crotal aparece en varias filas del archivo, todas ellas MUST tener un error en la columna Crotal que indique en qué otras filas se repite.

#### Scenario: Crotal que ya está en el censo escrito de otra forma
- **WHEN** existe un animal con `ES000000000001` y una fila tiene el Crotal `es 0000 0000 0001`
- **THEN** la fila se marca como "ya existe", sin errores

#### Scenario: Crotal repetido en el archivo
- **WHEN** las filas 4 y 9 tienen el mismo crotal, que no está en el censo
- **THEN** las dos filas tienen en la columna Crotal un error que indica la otra fila

### Requirement: Validar sin guardar
La API SHALL ofrecer `POST /api/carga-censo/validar`, que recibe las filas, las valida y MUST NOT guardar nada. Responde 200 con un resumen (filas totales, animales nuevos, de ellos cuántos activos y cuántos de baja, filas que ya existen y filas con errores) y, para cada fila, su número en el archivo, su crotal normalizado, su resultado (`nueva`, `ya_existe` o `error`), su tipo (`activa` o `baja`) y sus errores agrupados por el título de la columna, con todos los errores de la fila a la vez.

#### Scenario: Resultado de cada fila
- **WHEN** se validan tres filas: una correcta y nueva, una cuyo crotal ya está en el censo y una con la fecha de baja mal escrita
- **THEN** la API responde 200 con resultados `nueva`, `ya_existe` y `error`, el número de fila de cada una y el error en la columna Fecha de baja

#### Scenario: No se guarda nada
- **WHEN** se validan filas correctas y nuevas
- **THEN** el censo no cambia

### Requirement: Importar todo o nada
La API SHALL ofrecer `POST /api/carga-censo/importar`, que recibe las mismas filas y MUST volver a validarlas todas. Si alguna fila tiene errores, MUST responder 422 con el mismo formato que la validación y MUST NOT guardar nada. Si ninguna tiene errores, MUST crear en una sola transacción todos los animales nuevos con el identificador recibido, con su madre y su padre (aunque estén en el mismo archivo y en cualquier orden), con la baja de las altas históricas (con su identificador recibido) y metiendo a los activos en su lote con su movimiento; el usuario de la sesión MUST quedar como creador y como último en modificar los animales y las bajas. Si algo falla al guardar, MUST NOT guardarse nada. Las filas que ya existen MUST omitirse. Responde 201 con el número de animales creados, activos, de baja y omitidos, o 200 sin crear nada si todas las filas ya existían.

#### Scenario: Carga correcta
- **WHEN** se importan una hembra activa en el lote "Lote de prueba A", su cría en una fila anterior con ella como madre y una oveja de baja por muerte
- **THEN** la API responde 201, los tres animales quedan creados con los identificadores enviados, la cría tiene su madre, la hembra está en el lote con su movimiento de entrada y la oveja de baja tiene su baja

#### Scenario: Una fila con errores
- **WHEN** se importan diez filas y una de ellas tiene un error
- **THEN** la API responde 422 con el error de esa fila y no se crea ningún animal

#### Scenario: Mismo archivo dos veces
- **WHEN** se importa un archivo correctamente y después se vuelve a importar el mismo
- **THEN** la segunda vez la API responde 200, todas las filas se omiten y en el censo no hay animales repetidos

#### Scenario: Confirmación enviada dos veces
- **WHEN** el cliente envía dos veces la misma importación con los mismos identificadores
- **THEN** la segunda no crea ningún animal

#### Scenario: El censo cambia después de validar
- **WHEN** se valida un archivo sin errores, se archiva el lote de una de sus filas y después se importa
- **THEN** la API responde 422 con el error "Ese lote está archivado" en esa fila y no se guarda nada

#### Scenario: Dos cargas a la vez con un crotal en común
- **WHEN** dos importaciones con un crotal nuevo en común se guardan al mismo tiempo
- **THEN** una se guarda entera y la otra responde 409 con el mensaje "El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo" sin guardar nada

### Requirement: API de la carga protegida
Las rutas de la carga SHALL estar disponibles solo con sesión iniciada. Los errores que afectan a la carga entera (sin filas, demasiadas filas, datos con una forma incorrecta) MUST responder 422 con un mensaje en castellano.

#### Scenario: Sin sesión
- **WHEN** se llama a `POST /api/carga-censo/validar` sin sesión iniciada
- **THEN** la API responde 401

#### Scenario: Carga vacía
- **WHEN** se envía una carga sin filas
- **THEN** la API responde 422 con el mensaje "El archivo no tiene ninguna fila con datos"

