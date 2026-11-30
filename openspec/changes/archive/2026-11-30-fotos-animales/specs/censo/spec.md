## MODIFIED Requirements

### Requirement: API del censo
La API SHALL ofrecer, solo con sesión iniciada: listar animales (`GET /api/animales`), ver uno (`GET /api/animales/{id}`), crearlo (`POST /api/animales`, responde 201) y editarlo (`PUT /api/animales/{id}`). MUST NOT existir ninguna forma de borrar un animal. Al ver un animal, la respuesta MUST incluir el identificador, el código oficial y el nombre o número de su madre y de su padre, el identificador y nombre del creador y del último en modificarlo, si tiene foto de cara y de costado, y todas sus fotos (con su tipo, fecha, autor y direcciones de la foto y de la miniatura) ordenadas de la más reciente a la más antigua según la fecha en que se hicieron. Los errores de validación MUST devolverse con código 422 y un mensaje en castellano por campo.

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

#### Scenario: Ver con fotos
- **WHEN** se pide un animal con foto de cara y dos fotos de galería
- **THEN** la respuesta indica que tiene foto de cara y no de costado, e incluye las tres fotos con su tipo, su fecha, el nombre de su autor y sus direcciones, la más reciente primero

### Requirement: Listado completo del censo
El listado (`GET /api/animales`) SHALL devolver todos los animales del censo, activos y de baja, ordenados por código oficial, sin paginar ni filtrar, para que el cliente busque y filtre sobre la lista completa. Cada animal del listado MUST incluir todos sus datos propios, incluidos los identificadores de su madre y de su padre y si tiene foto de cara y foto de costado, pero no los datos de la madre, el padre, los usuarios ni la lista de sus fotos.

#### Scenario: Activos y de baja
- **WHEN** hay animales activos y de baja y se pide el listado
- **THEN** aparecen todos, ordenados por código oficial

#### Scenario: Sin paginación
- **WHEN** hay 120 animales y se pide el listado
- **THEN** la respuesta contiene los 120

#### Scenario: Indicadores de fotos
- **WHEN** un animal tiene foto de costado pero no de cara y se pide el listado
- **THEN** ese animal aparece con `tiene_foto_cara` falso y `tiene_foto_costado` verdadero, sin la lista de fotos
