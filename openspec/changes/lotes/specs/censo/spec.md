## MODIFIED Requirements

### Requirement: Datos de un animal
El sistema SHALL guardar ovejas y carneros en el mismo censo. Cada animal MUST tener: identificador UUID, código oficial (obligatorio y único), tipo de identificador electrónico (`bolo`, `crotal_electronico` o `ninguno`, obligatorio), nombre o número (opcional, máximo 40 caracteres), sexo (`hembra` o `macho`, obligatorio), si es reproductor (sí o no), raza (opcional, máximo 50 caracteres), fecha de nacimiento con su precisión (`exacta`, `mes`, `anio` o `desconocida`), origen (`nacida` o `comprada`, obligatorio), madre y padre (opcionales, otros animales del censo), lote (opcional, un lote existente), estado (`activa` o `baja`), notas (opcional, máximo 2000 caracteres), quién lo creó, quién lo modificó por última vez y las fechas de creación y modificación.

#### Scenario: Alta con los datos mínimos
- **WHEN** se crea un animal indicando solo identificador, código oficial, tipo de identificador electrónico, sexo, precisión de nacimiento desconocida y origen
- **THEN** el animal se guarda sin nombre, raza, fecha, madre, padre, lote ni notas, y no es reproductor

#### Scenario: Valor no permitido
- **WHEN** se intenta crear un animal con un sexo, tipo de identificador, precisión u origen que no está en la lista permitida
- **THEN** la API responde 422 con un mensaje en el campo correspondiente

### Requirement: API del censo
La API SHALL ofrecer, solo con sesión iniciada: listar animales (`GET /api/animales`), ver uno (`GET /api/animales/{id}`), crearlo (`POST /api/animales`, responde 201) y editarlo (`PUT /api/animales/{id}`). MUST NOT existir ninguna forma de borrar un animal. Al ver un animal, la respuesta MUST incluir el identificador, el código oficial y el nombre o número de su madre y de su padre, el identificador, nombre y estado de su lote, el identificador y nombre del creador y del último en modificarlo, si tiene foto de cara y de costado, y todas sus fotos (con su tipo, fecha, autor y direcciones de la foto y de la miniatura) ordenadas de la más reciente a la más antigua según la fecha en que se hicieron. Los errores de validación MUST devolverse con código 422 y un mensaje en castellano por campo.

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

### Requirement: Listado completo del censo
El listado (`GET /api/animales`) SHALL devolver todos los animales del censo, activos y de baja, ordenados por código oficial, sin paginar ni filtrar, para que el cliente busque y filtre sobre la lista completa. Cada animal del listado MUST incluir todos sus datos propios, incluidos los identificadores de su madre, de su padre y de su lote, y si tiene foto de cara y foto de costado, pero no los datos de la madre, el padre, el lote, los usuarios ni la lista de sus fotos.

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

## ADDED Requirements

### Requirement: Lote al crear o editar un animal
Al crear o editar un animal, la API SHALL aceptar el identificador de su lote, o ninguno para dejarlo sin lote. El lote indicado MUST existir. Si el lote cambia, MUST cumplirse las reglas de los lotes (el destino activo y el animal activo) y MUST guardarse el movimiento en el historial dentro de la misma operación que el resto de los datos: si algo falla, no se guarda ni el animal ni el movimiento. Si al editar no se envía el campo del lote, el animal MUST conservar el lote que tenía; para sacarlo de su lote, el campo MUST enviarse vacío.

#### Scenario: Editar sin enviar el lote
- **WHEN** se edita un animal del lote A sin incluir el campo del lote en la petición
- **THEN** el animal sigue en el lote A y no se guarda ningún movimiento

#### Scenario: Alta en un lote
- **WHEN** se crea un animal indicando un lote activo
- **THEN** el animal queda en ese lote y se guarda su movimiento de entrada

#### Scenario: Lote inexistente
- **WHEN** se crea un animal con un identificador de lote que no existe
- **THEN** la API responde 422 con el mensaje "El lote elegido no existe"

#### Scenario: Cambiar el lote al editar
- **WHEN** se edita un animal activo del lote A indicando el lote B
- **THEN** el animal queda en el lote B y se guarda un movimiento de A a B

#### Scenario: Error en otro campo
- **WHEN** se edita un animal cambiando su lote y con una fecha de nacimiento futura
- **THEN** la API responde 422, el animal sigue en su lote y no se guarda ningún movimiento
