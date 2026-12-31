## MODIFIED Requirements

### Requirement: Datos de una foto
Cada foto SHALL pertenecer a una única ficha (un animal o un material) y guardar su identificador UUID, su tipo (`cara`, `costado` o `galeria`), la fecha y hora en que se hizo, su ancho, su alto, su tamaño en bytes, el usuario que la subió (autor) y el último que la modificó. El modelo de fotos MUST poder asociarse a otros tipos de ficha sin cambiar la tabla. Un animal MUST tener como máximo una foto de cara y una de costado. Las fotos de un material MUST ser siempre de tipo `galeria`.

#### Scenario: Foto de un animal
- **WHEN** un usuario sube una foto de galería al animal `ES 0000 0000 0001`
- **THEN** la foto queda asociada a ese animal, con tipo `galeria` y con ese usuario como autor

#### Scenario: Una sola cara
- **WHEN** se suben dos fotos de cara seguidas al mismo animal
- **THEN** el animal tiene una sola foto de cara (la última) y la anterior está en la galería

#### Scenario: Foto de un material
- **WHEN** un usuario sube una foto a un material
- **THEN** la foto queda asociada a ese material, con tipo `galeria` y con ese usuario como autor

## ADDED Requirements

### Requirement: Subir una foto a un material
La API SHALL permitir subir una foto a un material con `POST /api/materiales/{id}/fotos`, solo con sesión iniciada y con el mismo formato, las mismas validaciones y la misma respuesta que en los animales. El tipo MUST ser `galeria`. MUST admitirse también en materiales archivados. Un identificador de foto repetido MUST responder 422 en el campo `id` sin guardar nada, también si las dos subidas llegan a la vez.

#### Scenario: Subida correcta
- **WHEN** se sube una foto válida a un material
- **THEN** la API responde 201 con sus datos y aparece en la ficha del material

#### Scenario: Tipo no permitido
- **WHEN** se sube a un material una foto de tipo `cara`
- **THEN** la API responde 422 con un error en el tipo y no se guarda nada

#### Scenario: Misma foto dos veces
- **WHEN** la misma foto llega dos veces
- **THEN** la segunda responde 422 en el campo `id` y el material tiene una sola foto

#### Scenario: Sin sesión
- **WHEN** se sube una foto a un material sin sesión iniciada
- **THEN** la API responde 401 y no se guarda nada

### Requirement: Carpeta de las fotos de un material
Las fotos de un material SHALL guardarse en `material/<nombre>_<código>/`, donde el nombre va en minúsculas, sin tildes y con guiones en lugar de espacios y símbolos, y el código son los 8 primeros caracteres del identificador del material. Al cambiar el nombre, la carpeta MUST renombrarse y las fotos MUST seguir viéndose en las mismas direcciones. Si no se puede renombrar, el cambio MUST deshacerse por completo y la API MUST responder 409 con un mensaje en castellano. Una foto que llega mientras se cambia el nombre MUST quedar en la carpeta que corresponde al nombre final.

#### Scenario: Carpeta legible
- **WHEN** se sube una foto al material "Comedero de prueba", cuyo identificador empieza por `ab12cd34`
- **THEN** el archivo queda dentro de `material/comedero-de-prueba_ab12cd34/`

#### Scenario: Dos materiales con el mismo nombre
- **WHEN** dos materiales se llaman igual y los dos tienen fotos
- **THEN** cada uno tiene su propia carpeta

#### Scenario: Cambiar el nombre
- **WHEN** se cambia el nombre de un material con fotos
- **THEN** su carpeta tiene el nombre nuevo y las fotos se siguen sirviendo

#### Scenario: Cambio de nombre no aplicado
- **WHEN** llega un cambio de nombre que no se aplica porque hay otro posterior
- **THEN** la carpeta no cambia

#### Scenario: Carpeta que no se puede renombrar
- **WHEN** se cambia el nombre y la cantidad de un material y su carpeta no se puede renombrar
- **THEN** la API responde 409, no cambia ni el nombre ni la cantidad y no queda nada en el historial

#### Scenario: Subir mientras se cambia el nombre
- **WHEN** una persona cambia el nombre de un material y a la vez otra le sube una foto
- **THEN** la foto queda en la carpeta del nombre nuevo y se puede ver
