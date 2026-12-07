# bajas Specification

## Purpose
Registrar que un animal deja el rebaño (por venta, muerte o sacrificio) con su fecha, aunque sea aproximada, la causa en las muertes y quién la registra; poder corregir o anular una baja equivocada sin perderla, y ofrecerlo mediante una API protegida por la sesión.
## Requirements
### Requirement: Datos de una baja
El sistema SHALL guardar las bajas de los animales del censo. Cada baja MUST tener: identificador UUID, el animal, el motivo (`venta`, `muerte` o `sacrificio`, obligatorio), la fecha con su precisión (`exacta`, `mes` o `anio`, obligatorias), la causa (solo en las muertes), un detalle opcional (máximo 500 caracteres), quién la registró, quién la modificó por última vez, las fechas de creación y modificación y, si se ha anulado, cuándo y quién la anuló. Las bajas MUST NOT borrarse.

#### Scenario: Baja por venta con los datos mínimos
- **WHEN** se da de baja un animal activo indicando solo identificador, animal, motivo `venta`, fecha de hoy y precisión `exacta`
- **THEN** se guarda la baja sin causa ni detalle y el animal queda de baja

#### Scenario: Motivo no permitido
- **WHEN** se intenta dar de baja un animal con el motivo `regalo`
- **THEN** la API responde 422 con un error en el motivo

#### Scenario: Detalle demasiado largo
- **WHEN** se intenta dar de baja un animal con un detalle de 501 caracteres
- **THEN** la API responde 422 con un error en el detalle

### Requirement: Causa de la muerte
En las bajas por muerte, la causa SHALL ser obligatoria y MUST ser una de estas: `enfermedad`, `parto`, `accidente`, `ataque_animales`, `vejez`, `desconocida` u `otra`. En las bajas por venta o sacrificio, la causa MUST NOT indicarse. El detalle MUST poder indicarse con cualquier motivo.

#### Scenario: Muerte sin causa
- **WHEN** se da de baja un animal por muerte sin indicar la causa
- **THEN** la API responde 422 con el mensaje "Elige la causa de la muerte"

#### Scenario: Muerte con causa y detalle
- **WHEN** se da de baja un animal por muerte con la causa `otra` y un detalle
- **THEN** la baja se guarda con esa causa y ese detalle

#### Scenario: Venta con causa
- **WHEN** se da de baja un animal por venta indicando la causa `enfermedad`
- **THEN** la API responde 422 con un error en la causa

### Requirement: Fecha de la baja
La fecha de la baja SHALL indicarse siempre, con precisión `exacta`, `mes` o `anio`; la precisión `desconocida` MUST NOT admitirse. Con precisión `mes`, la fecha MUST guardarse como el día 1 de ese mes, y con precisión `anio`, como el 1 de enero de ese año. La fecha MUST NOT ser posterior al día actual.

#### Scenario: Baja con precisión de mes
- **WHEN** se da de baja un animal con precisión `mes` y la fecha `2021-03-14`
- **THEN** se guarda la fecha `2021-03-01`

#### Scenario: Fecha futura
- **WHEN** se da de baja un animal con una fecha posterior a hoy
- **THEN** la API responde 422 con el mensaje "La fecha de baja no puede ser posterior a hoy"

#### Scenario: Precisión desconocida
- **WHEN** se da de baja un animal con precisión `desconocida`
- **THEN** la API responde 422 con un error en la precisión de la fecha

### Requirement: Orden de las fechas del animal
La fecha de compra MUST NOT ser anterior al nacimiento, y la fecha de baja MUST NOT ser anterior al nacimiento ni a la compra. Cuando alguna de las fechas es aproximada (de mes o de año), SHALL rechazarse solo si es seguro que el orden es incorrecto: el final del periodo de la fecha que debe ser posterior MUST compararse con el principio del periodo de la que debe ser anterior. Esta regla MUST comprobarse al dar de baja, al corregir una baja, en el alta histórica y al editar un animal de baja.

#### Scenario: Baja antes del nacimiento
- **WHEN** un animal nació el 10/05/2021 y se le da de baja con fecha exacta 01/05/2021
- **THEN** la API responde 422 con el mensaje "La fecha de baja no puede ser anterior al nacimiento"

#### Scenario: Baja aproximada en el año del nacimiento
- **WHEN** un animal nació el 10/05/2021 y se le da de baja con precisión `anio` y el año 2021
- **THEN** la baja se acepta

#### Scenario: Baja aproximada anterior al nacimiento
- **WHEN** un animal nació el 10/05/2021 y se le da de baja con precisión `anio` y el año 2020
- **THEN** la API responde 422 con un error en la fecha de baja

#### Scenario: Baja antes de la compra
- **WHEN** un animal se compró el 01/06/2023 y se le da de baja con fecha 01/05/2023
- **THEN** la API responde 422 con el mensaje "La fecha de baja no puede ser anterior a la compra"

#### Scenario: Cambiar el nacimiento de una baja
- **WHEN** se edita un animal dado de baja el 01/05/2023 y se le pone como nacimiento el 01/06/2023
- **THEN** la API responde 422 con un error en la fecha de nacimiento

### Requirement: Dar de baja un animal
La API SHALL permitir dar de baja un animal activo con `POST /api/bajas`, indicando un identificador UUID generado por el cliente. Al guardarse la baja, el animal MUST pasar a estado `baja` en la misma operación, conservando su ficha, sus fotos, su genealogía y su lote, y con el usuario de la sesión como último en modificarlo. Si el animal no existe o ya está de baja, MUST responder 422 sin guardar nada. Si el identificador no es un UUID válido o ya existe, MUST responder 422 sin guardar nada. Si dos peticiones intentan dar de baja el mismo animal a la vez, MUST guardarse solo una baja. La respuesta MUST ser el animal en el mismo formato que al verlo, con su baja.

#### Scenario: Baja correcta
- **WHEN** un usuario da de baja por muerte un animal activo del lote A
- **THEN** la API responde 201 con el animal de baja, que incluye los datos de la baja, el animal sigue en el lote A y la baja guarda a ese usuario como quien la registró

#### Scenario: Animal ya de baja
- **WHEN** se intenta dar de baja un animal que ya está de baja
- **THEN** la API responde 422 con el mensaje "Este animal ya está de baja" y no se guarda otra baja

#### Scenario: Animal inexistente
- **WHEN** se intenta dar de baja un identificador que no corresponde a ningún animal
- **THEN** la API responde 422 con un error en el animal

#### Scenario: UUID repetido
- **WHEN** el cliente envía dos veces la misma baja con el mismo UUID
- **THEN** la segunda petición responde 422 y solo hay una baja con ese identificador

#### Scenario: Dos bajas a la vez
- **WHEN** dos usuarios dan de baja el mismo animal al mismo tiempo
- **THEN** una petición se guarda y la otra responde 422, y el animal tiene una sola baja vigente

#### Scenario: Ya no cuenta como activo
- **WHEN** se da de baja el único animal activo de un lote
- **THEN** el lote se puede archivar

### Requirement: Corregir una baja
La API SHALL permitir corregir el motivo, la fecha, la precisión, la causa y el detalle de una baja vigente con `PUT /api/bajas/{id}`, con las mismas reglas que al darla de alta. El animal y el identificador de la baja MUST NOT poder cambiarse. Al corregirla, MUST actualizarse solo el último en modificar la baja. Una baja anulada MUST NOT poder corregirse. La respuesta MUST ser el animal en el mismo formato que al verlo.

#### Scenario: Cambiar el motivo
- **WHEN** se corrige una baja por venta y se cambia a muerte con la causa `accidente`
- **THEN** la baja queda por muerte con esa causa y la respuesta muestra el animal con la baja corregida

#### Scenario: Corrección por otro usuario
- **WHEN** un segundo usuario corrige una baja registrada por el primero
- **THEN** quien la registró sigue siendo el primero y el último en modificarla pasa a ser el segundo

#### Scenario: Corregir una baja anulada
- **WHEN** se intenta corregir una baja anulada
- **THEN** la API responde 422 con el mensaje "Esta baja está anulada y no se puede corregir"

### Requirement: Anular una baja
La API SHALL permitir anular una baja vigente con `POST /api/bajas/{id}/anular`. Al anularla, la baja MUST conservarse con el momento y el usuario de la anulación, y el animal MUST volver a estado `activa` en la misma operación, con el usuario de la sesión como último en modificarlo. Si el animal está en un lote activo, MUST conservarlo; si está en un lote archivado, MUST quedar sin lote y MUST guardarse el movimiento correspondiente. Anular una baja ya anulada MUST responder correctamente sin cambiar nada. Después de anularla, el animal MUST poder darse de baja de nuevo. La respuesta MUST ser el animal en el mismo formato que al verlo, sin baja.

#### Scenario: Anular una baja
- **WHEN** se anula la baja de un animal que está en el lote A, activo
- **THEN** la API responde 200, el animal vuelve a estar activo en el lote A y la baja queda guardada como anulada por ese usuario

#### Scenario: Lote archivado
- **WHEN** se anula la baja de un animal cuyo lote se archivó después de la baja
- **THEN** el animal vuelve a estar activo sin lote y se guarda un movimiento de ese lote a "sin lote"

#### Scenario: Anular dos veces
- **WHEN** se anula una baja que ya estaba anulada
- **THEN** la API responde 200 y no cambia nada

#### Scenario: Volver a dar de baja
- **WHEN** se anula la baja de un animal y después se le da de baja de nuevo
- **THEN** el animal tiene una baja vigente y otra anulada

### Requirement: API de bajas
Las rutas de bajas SHALL estar disponibles solo con sesión iniciada. MUST NOT existir ninguna forma de borrar una baja. Los errores de validación MUST devolverse con código 422 y un mensaje en castellano por campo. Una baja con un identificador que no existe MUST responder 404 al corregirla o anularla.

#### Scenario: Sin sesión
- **WHEN** se llama a cualquiera de las rutas de bajas sin sesión iniciada
- **THEN** la API responde 401

#### Scenario: Borrar
- **WHEN** se envía una petición `DELETE /api/bajas/{id}`
- **THEN** la API responde 405 y la baja sigue existiendo

#### Scenario: Baja inexistente
- **WHEN** se intenta anular una baja con un identificador que no existe
- **THEN** la API responde 404

### Requirement: Bajas de prueba en desarrollo
El proyecto SHALL incluir un seeder que, solo en los entornos de desarrollo y pruebas, da de baja algunos animales de prueba (al menos una venta, una muerte con causa y un sacrificio, alguno de ellos dentro de un lote) y crea alguna alta histórica con crotal de prueba, fecha de baja aproximada y datos sin saber. MUST NOT contener datos reales, MUST NOT duplicar bajas ni animales si se ejecuta más de una vez y MUST NOT dar de baja animales que ya hayan tenido alguna baja, aunque esté anulada.

#### Scenario: Ejecutar el seeder
- **WHEN** se ejecutan los seeders en el entorno de desarrollo
- **THEN** hay animales de prueba de baja por venta, por muerte y por sacrificio, y al menos un alta histórica

#### Scenario: Ejecutarlo dos veces
- **WHEN** se ejecuta el seeder de bajas una segunda vez
- **THEN** no se crea ninguna baja ni ningún animal nuevo

#### Scenario: Baja anulada a mano
- **WHEN** en desarrollo se anula la baja de prueba de un animal y se vuelven a ejecutar los seeders
- **THEN** ese animal sigue activo

#### Scenario: Entorno de uso
- **WHEN** se ejecutan los seeders en un entorno que no es de desarrollo ni de pruebas
- **THEN** no se crea ninguna baja

