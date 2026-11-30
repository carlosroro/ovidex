# fotos Specification

## Purpose
Guardar las fotos de cada ficha (por ahora, de los animales) de forma privada, con carpetas legibles por ficha: subirlas con su validación, sustituir las de cara y costado pasando la anterior a la galería, servirlas solo con sesión, borrar las de la galería y renombrar la carpeta al corregir el código oficial.
## Requirements
### Requirement: Datos de una foto
Cada foto SHALL pertenecer a una única ficha (por ahora, un animal) y guardar su identificador UUID, su tipo (`cara`, `costado` o `galeria`), la fecha y hora en que se hizo, su ancho, su alto, su tamaño en bytes, el usuario que la subió (autor) y el último que la modificó. El modelo de fotos MUST poder asociarse a otros tipos de ficha sin cambiar la tabla. Una ficha MUST tener como máximo una foto de cara y una de costado.

#### Scenario: Foto de un animal
- **WHEN** un usuario sube una foto de galería al animal `ES 0000 0000 0001`
- **THEN** la foto queda asociada a ese animal, con tipo `galeria` y con ese usuario como autor

#### Scenario: Una sola cara
- **WHEN** se suben dos fotos de cara seguidas al mismo animal
- **THEN** el animal tiene una sola foto de cara (la última) y la anterior está en la galería

### Requirement: Subir una foto
La API SHALL permitir subir una foto a un animal con `POST /api/animales/{id}/fotos` en formato multipart, enviando el `id` (UUID generado en el cliente), el `tipo`, la fecha `tomada_el` (opcional), la `foto` y su `miniatura`. MUST responder 201 con los datos de la foto creada, incluidas las direcciones de la foto y de la miniatura. Si `tomada_el` falta, MUST guardarse la fecha y hora actuales; si está en el futuro, MUST guardarse la fecha y hora actuales en su lugar. Se MUST poder subir fotos tanto a animales activos como de baja.

#### Scenario: Subida correcta
- **WHEN** se sube una foto de galería con un UUID nuevo, una foto y una miniatura válidas
- **THEN** la API responde 201 con el `id`, el tipo, la fecha, el autor y las direcciones de la foto y de la miniatura

#### Scenario: Sin fecha
- **WHEN** se sube una foto sin `tomada_el`
- **THEN** la foto se guarda con la fecha y hora actuales

#### Scenario: Fecha futura
- **WHEN** se sube una foto con `tomada_el` de mañana
- **THEN** la foto se guarda con la fecha y hora actuales

#### Scenario: Animal inexistente
- **WHEN** se sube una foto a un animal que no existe
- **THEN** la API responde 404 y no se guarda nada

#### Scenario: UUID repetido
- **WHEN** se sube una foto con el `id` de una foto que ya existe
- **THEN** la API responde 422 y no se guarda un duplicado

### Requirement: Validación de los archivos
La foto y la miniatura SHALL ser imágenes JPEG. La foto MUST tener como máximo 3 MB y 2560 píxeles de ancho y de alto; la miniatura, como máximo 300 KB y 640 píxeles de ancho y de alto. Si no se cumple, la API MUST responder 422 con un mensaje en castellano para el campo correspondiente y MUST NOT guardar ningún archivo.

#### Scenario: Archivo que no es una imagen
- **WHEN** se envía un archivo de texto como foto
- **THEN** la API responde 422 con un error en el campo `foto`

#### Scenario: Imagen demasiado grande
- **WHEN** se envía una foto de 4000 × 3000 píxeles
- **THEN** la API responde 422 con un error en el campo `foto`

#### Scenario: Archivo demasiado pesado
- **WHEN** se envía una foto de más de 3 MB
- **THEN** la API responde 422 con un error en el campo `foto`

#### Scenario: Falta la miniatura
- **WHEN** se envía una foto sin miniatura
- **THEN** la API responde 422 con un error en el campo `miniatura`

### Requirement: Sustitución de cara y costado
Al subir una foto de tipo `cara` o `costado` a una ficha que ya tiene una de ese tipo, la anterior SHALL pasar a la galería: su tipo MUST cambiar a `galeria`, su archivo MUST moverse a la subcarpeta de la galería, y MUST conservar su fecha original y su autor. La foto anterior MUST NOT borrarse.

#### Scenario: Sustituir la cara
- **WHEN** un animal tiene una foto de cara del 10/05/2026 y se sube una nueva foto de cara
- **THEN** la nueva es la foto de cara, y la anterior aparece en la galería con fecha 10/05/2026 y su autor original

#### Scenario: Sustituir no afecta al costado
- **WHEN** un animal tiene cara y costado y se sube una nueva foto de cara
- **THEN** la foto de costado sigue siendo la misma

#### Scenario: Fallo durante la sustitución
- **WHEN** falla el guardado del archivo nuevo mientras se sustituye una foto de cara
- **THEN** la foto de cara anterior sigue siendo la foto de cara, con su archivo en su sitio, y no se crea la foto nueva

### Requirement: Almacenamiento privado y carpetas legibles
Las fotos SHALL guardarse en un almacenamiento privado, no accesible por una dirección pública, en una carpeta configurable con una variable de entorno. Cada ficha MUST tener su propia carpeta; la de un animal MUST ser `ovejas/<código oficial>/`. Dentro, la foto de cara actual MUST llamarse `AAAA-MM-DD_cara.jpg`, la de costado `AAAA-MM-DD_costado.jpg` (con la fecha en que se hicieron) y las de la galería MUST estar en la subcarpeta `galeria/`, con nombres que empiezan por su fecha. Las miniaturas MUST guardarse en una subcarpeta `miniaturas/` aparte.

#### Scenario: Carpeta de una foto de cara
- **WHEN** se sube la foto de cara del animal `ES000000000001` hecha el 28/11/2026
- **THEN** el archivo se guarda como `ovejas/ES000000000001/2026-11-28_cara.jpg` y su miniatura en `ovejas/ES000000000001/miniaturas/`

#### Scenario: Carpeta de una foto de galería
- **WHEN** se sube una foto de galería del animal `ES000000000001` hecha el 28/11/2026
- **THEN** el archivo se guarda en `ovejas/ES000000000001/galeria/` con un nombre que empieza por `2026-11-28`

#### Scenario: Foto sustituida
- **WHEN** se sustituye la foto de cara del 10/05/2026 del animal `ES000000000001`
- **THEN** su archivo pasa a `ovejas/ES000000000001/galeria/` con un nombre que empieza por `2026-05-10_cara`

### Requirement: Renombrado de la carpeta al corregir el código oficial
Al editar un animal y cambiar su código oficial, su carpeta de fotos SHALL renombrarse con el código nuevo, y sus fotos MUST seguir viéndose sin cambiar sus direcciones. Si la carpeta no se puede renombrar, la edición MUST deshacerse por completo y la API MUST responder 409 con un mensaje en castellano.

#### Scenario: Corregir el código
- **WHEN** el animal `ES000000000001` tiene fotos y se edita su código a `ES000000000009`
- **THEN** sus fotos están en `ovejas/ES000000000009/`, ya no existe `ovejas/ES000000000001/` y las fotos se siguen sirviendo

#### Scenario: Editar sin cambiar el código
- **WHEN** se edita el nombre de un animal con fotos sin cambiar su código
- **THEN** su carpeta de fotos no cambia

#### Scenario: Animal sin fotos
- **WHEN** se cambia el código de un animal que no tiene fotos
- **THEN** la edición se guarda sin error

#### Scenario: Carpeta de destino ocupada
- **WHEN** se cambia el código de un animal con fotos a `ES000000000009` y ya existe una carpeta `ovejas/ES000000000009/`
- **THEN** la API responde 409, el animal conserva su código anterior y sus fotos siguen en su carpeta

### Requirement: Ver las fotos solo con sesión
La API SHALL servir cada foto en `GET /api/fotos/{id}` y su miniatura en `GET /api/fotos/{id}/miniatura` como imágenes JPEG, solo con sesión iniciada. Las respuestas MUST permitir que el navegador las guarde en su caché privada.

#### Scenario: Con sesión
- **WHEN** un usuario con sesión pide la miniatura de una foto
- **THEN** recibe la imagen JPEG con código 200

#### Scenario: Sin sesión
- **WHEN** se pide una foto o una miniatura sin sesión iniciada
- **THEN** la API responde 401 y no envía la imagen

#### Scenario: Foto inexistente
- **WHEN** se pide una foto con un identificador que no existe
- **THEN** la API responde 404

#### Scenario: Foto tras pasar a la galería
- **WHEN** una foto de cara ha pasado a la galería al sustituirla
- **THEN** se sigue sirviendo en la misma dirección

### Requirement: Borrar fotos de la galería
La API SHALL permitir borrar una foto de la galería con `DELETE /api/fotos/{id}`, respondiendo 204 y eliminando la foto, su miniatura y su registro. Las fotos de cara y costado MUST NOT poder borrarse: la API MUST responder 422 con el mensaje "Las fotos de cara y costado no se borran; solo se sustituyen".

#### Scenario: Borrar de la galería
- **WHEN** se borra una foto de la galería
- **THEN** la API responde 204, la foto deja de aparecer en la ficha y sus archivos ya no existen

#### Scenario: Intentar borrar la cara
- **WHEN** se intenta borrar la foto de cara de un animal
- **THEN** la API responde 422 y la foto sigue existiendo

#### Scenario: Sin sesión
- **WHEN** se intenta borrar una foto sin sesión iniciada
- **THEN** la API responde 401 y la foto sigue existiendo

