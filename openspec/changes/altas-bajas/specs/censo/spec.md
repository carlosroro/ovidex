## MODIFIED Requirements

### Requirement: Datos de un animal
El sistema SHALL guardar ovejas y carneros en el mismo censo. Cada animal MUST tener: identificador UUID, código oficial (obligatorio y único), tipo de identificador electrónico (`bolo`, `crotal_electronico` o `ninguno`; obligatorio en los animales activos), nombre o número (opcional, máximo 40 caracteres), sexo (`hembra` o `macho`, obligatorio), si es reproductor (sí o no), raza (opcional, máximo 50 caracteres), fecha de nacimiento con su precisión (`exacta`, `mes`, `anio` o `desconocida`), origen (`nacida` o `comprada`; obligatorio en los animales activos), fecha de compra y procedencia (solo en los comprados), madre y padre (opcionales, otros animales del censo), lote (opcional, un lote existente), estado (`activa` o `baja`), notas (opcional, máximo 2000 caracteres), quién lo creó, quién lo modificó por última vez y las fechas de creación y modificación.

#### Scenario: Alta con los datos mínimos
- **WHEN** se crea un animal indicando solo identificador, código oficial, tipo de identificador electrónico, sexo, precisión de nacimiento desconocida y origen `nacida`
- **THEN** el animal se guarda sin nombre, raza, fecha, compra, madre, padre, lote ni notas, y no es reproductor

#### Scenario: Valor no permitido
- **WHEN** se intenta crear un animal con un sexo, tipo de identificador, precisión u origen que no está en la lista permitida
- **THEN** la API responde 422 con un mensaje en el campo correspondiente

#### Scenario: Activo sin identificador electrónico
- **WHEN** se crea un animal activo sin tipo de identificador electrónico
- **THEN** la API responde 422 con el mensaje "Elige el identificador electrónico"

### Requirement: Estado al crear
Todo animal creado desde la API SHALL quedar en estado `activa`, salvo en el alta histórica, en la que MUST quedar en estado `baja`. La API MUST NOT permitir fijar ni cambiar el estado enviándolo en los datos del animal: solo cambia al dar de baja, al anular una baja o con el alta histórica.

#### Scenario: Intento de crear de baja
- **WHEN** se crea un animal enviando el estado `baja` sin los datos de una baja
- **THEN** el animal se guarda como `activa`

#### Scenario: Intento de cambiar el estado al editar
- **WHEN** se edita un animal activo enviando el estado `baja`
- **THEN** el animal sigue `activa` y no se guarda ninguna baja

### Requirement: API del censo
La API SHALL ofrecer, solo con sesión iniciada: listar animales (`GET /api/animales`), ver uno (`GET /api/animales/{id}`), crearlo (`POST /api/animales`, responde 201) y editarlo (`PUT /api/animales/{id}`). MUST NOT existir ninguna forma de borrar un animal. Al ver un animal, la respuesta MUST incluir el identificador, el código oficial y el nombre o número de su madre y de su padre, el identificador, nombre y estado de su lote, el identificador y nombre del creador y del último en modificarlo, si tiene foto de cara y de costado, todas sus fotos (con su tipo, fecha, autor y direcciones de la foto y de la miniatura) ordenadas de la más reciente a la más antigua según la fecha en que se hicieron, y su baja vigente (con el identificador y nombre de quien la registró) o ninguna si está activo. Los errores de validación MUST devolverse con código 422 y un mensaje en castellano por campo.

#### Scenario: Sin sesión
- **WHEN** se llama a cualquiera de las rutas del censo sin sesión iniciada
- **THEN** la API responde 401

#### Scenario: Borrar
- **WHEN** se envía una petición `DELETE /api/animales/{id}`
- **THEN** la API responde 405 y el animal sigue existiendo

#### Scenario: Animal inexistente
- **WHEN** se pide un animal con un identificador que no existe
- **THEN** la API responde 404

#### Scenario: Ver con madre y padre
- **WHEN** se pide un animal que tiene madre y padre
- **THEN** la respuesta incluye el código oficial y el nombre o número de los dos y el nombre del último usuario que lo modificó

#### Scenario: Ver con lote
- **WHEN** se pide un animal que está en un lote
- **THEN** la respuesta incluye el identificador, el nombre y el estado de ese lote

#### Scenario: Ver sin lote
- **WHEN** se pide un animal que no está en ningún lote
- **THEN** la respuesta indica que no tiene lote

#### Scenario: Ver con fotos
- **WHEN** se pide un animal con foto de cara y dos fotos de galería
- **THEN** la respuesta indica que tiene foto de cara y no de costado, e incluye las tres fotos con su tipo, su fecha, el nombre de su autor y sus direcciones, la más reciente primero

#### Scenario: Ver un animal de baja
- **WHEN** se pide un animal dado de baja por muerte
- **THEN** la respuesta incluye el motivo, la fecha con su precisión, la causa, el detalle y el nombre de quien registró la baja

#### Scenario: Ver un animal con una baja anulada
- **WHEN** se pide un animal activo cuya única baja está anulada
- **THEN** la respuesta indica que no tiene baja

### Requirement: Listado completo del censo
El listado (`GET /api/animales`) SHALL devolver todos los animales del censo, activos y de baja, ordenados por código oficial, sin paginar ni filtrar, para que el cliente busque y filtre sobre la lista completa. Cada animal del listado MUST incluir todos sus datos propios, incluidos los identificadores de su madre, de su padre y de su lote, si tiene foto de cara y foto de costado, y los datos propios de su baja vigente (o ninguna), pero no los datos de la madre, el padre, el lote, los usuarios ni la lista de sus fotos.

#### Scenario: Activos y de baja
- **WHEN** hay animales activos y de baja y se pide el listado
- **THEN** aparecen todos, ordenados por código oficial

#### Scenario: Sin paginación
- **WHEN** hay 120 animales y se pide el listado
- **THEN** la respuesta contiene los 120

#### Scenario: Indicadores de fotos
- **WHEN** un animal tiene foto de costado pero no de cara y se pide el listado
- **THEN** ese animal aparece con `tiene_foto_cara` falso y `tiene_foto_costado` verdadero, sin la lista de fotos

#### Scenario: Lote en el listado
- **WHEN** un animal está en un lote y se pide el listado
- **THEN** ese animal aparece con el identificador de su lote, sin el nombre del lote

#### Scenario: Baja en el listado
- **WHEN** un animal está de baja por venta y se pide el listado
- **THEN** ese animal aparece con el motivo y la fecha de su baja, sin el nombre de quien la registró

### Requirement: Animales de prueba en desarrollo
El proyecto SHALL incluir un seeder que, solo en los entornos de desarrollo y pruebas, crea animales inventados con códigos oficiales consecutivos de prueba (`ES000000000001`, `ES000000000002`…) y un identificador UUID fijo para cada uno, entre ellos varios machos reproductores, algunas hembras con madre y padre asignados de entre esos mismos animales y algunos animales comprados con fecha de compra y procedencia inventadas. MUST NOT contener datos reales y MUST NOT duplicar animales si se ejecuta más de una vez. Para saber si un animal de prueba ya existe, MUST buscarse por su identificador, no por su código oficial; si su código oficial ya lo tiene otro animal, ese animal de prueba MUST saltarse sin dar error.

#### Scenario: Ejecutar el seeder
- **WHEN** se ejecutan los seeders en el entorno de desarrollo
- **THEN** el censo tiene animales de prueba activos, al menos un macho reproductor, al menos un animal con madre y padre que cumplen las reglas de sexo y al menos un animal comprado con fecha de compra

#### Scenario: Ejecutarlo dos veces
- **WHEN** se ejecuta el seeder de animales una segunda vez
- **THEN** no se crea ningún animal repetido

#### Scenario: Crotal cambiado a mano
- **WHEN** en desarrollo se cambia a mano el código oficial de un animal de prueba y se vuelve a ejecutar el seeder
- **THEN** no se crea otro animal con el código original

#### Scenario: Código ocupado por otro animal
- **WHEN** el código de un animal de prueba ya lo tiene un animal con otro identificador y se ejecuta el seeder
- **THEN** ese animal de prueba no se crea y el seeder termina sin error

#### Scenario: Entorno de uso
- **WHEN** se ejecutan los seeders en un entorno que no es de desarrollo ni de pruebas
- **THEN** no se crea ningún animal

## ADDED Requirements

### Requirement: Datos de compra
Con origen `comprada`, el animal SHALL guardar la fecha de compra (fecha completa, no posterior a hoy) y la procedencia (opcional, texto de máximo 100 caracteres). En los animales activos, la fecha de compra MUST ser obligatoria cuando el origen es `comprada`; en los de baja, MUST ser opcional. Con otro origen, la fecha de compra y la procedencia MUST NOT indicarse.

#### Scenario: Compra sin fecha
- **WHEN** se crea un animal activo con origen `comprada` sin fecha de compra
- **THEN** la API responde 422 con el mensaje "Indica la fecha de compra"

#### Scenario: Compra con procedencia
- **WHEN** se crea un animal con origen `comprada`, una fecha de compra y la procedencia "Procedencia de prueba"
- **THEN** el animal se guarda con esa fecha y esa procedencia

#### Scenario: Fecha de compra en un animal nacido en la explotación
- **WHEN** se crea un animal con origen `nacida` y una fecha de compra
- **THEN** la API responde 422 con un error en la fecha de compra

#### Scenario: Compra antes del nacimiento
- **WHEN** se crea un animal nacido el 10/05/2021 con fecha de compra 01/05/2021
- **THEN** la API responde 422 con el mensaje "La fecha de compra no puede ser anterior al nacimiento"

### Requirement: Alta histórica
Al crear un animal, la API SHALL aceptar opcionalmente los datos de una baja (identificador UUID, motivo, fecha con su precisión, causa y detalle, con las reglas de las bajas). Si vienen, el animal MUST crearse en estado `baja` y su baja MUST guardarse en la misma operación: si algo falla, no se guarda ni el animal ni la baja. En el alta histórica, el tipo de identificador electrónico, el origen y la fecha de compra MUST ser opcionales, y MUST NOT indicarse un lote. El identificador, el código oficial (con su formato y sin repetirse), el sexo y la precisión del nacimiento MUST seguir siendo obligatorios.

#### Scenario: Alta histórica con datos mínimos
- **WHEN** se crea un animal indicando solo identificador, código oficial, sexo, precisión de nacimiento desconocida y una baja por muerte con causa `desconocida` y fecha de precisión `anio`
- **THEN** la API responde 201 y el animal queda de baja, sin identificador electrónico ni origen, con su baja

#### Scenario: Alta histórica en un lote
- **WHEN** se crea un animal con los datos de una baja y un lote
- **THEN** la API responde 422 con un error en el lote y no se guarda nada

#### Scenario: Baja no válida
- **WHEN** se crea un animal con los datos de una baja por muerte sin causa
- **THEN** la API responde 422 con un error en la causa y no se guarda ni el animal ni la baja

#### Scenario: Código repetido en un alta histórica
- **WHEN** se crea un alta histórica con un código oficial que ya tiene otro animal
- **THEN** la API responde 422 con el mensaje "Ya existe un animal con ese código oficial"

### Requirement: Datos sin saber en los animales de baja
Al editar un animal de baja, el tipo de identificador electrónico, el origen y la fecha de compra SHALL poder quedar vacíos. Al editar un animal activo, MUST cumplir las mismas reglas que en el alta normal, también si es un animal al que se le ha anulado la baja y le faltan esos datos.

#### Scenario: Editar una baja sin origen
- **WHEN** se edita la raza de un animal de baja que no tiene origen
- **THEN** se guarda el cambio sin error

#### Scenario: Animal reactivado sin datos
- **WHEN** se edita un animal activo sin identificador electrónico tras anularle la baja, sin indicarlo
- **THEN** la API responde 422 con el mensaje "Elige el identificador electrónico"
