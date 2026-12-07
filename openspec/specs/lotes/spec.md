# lotes Specification

## Purpose
Agrupar los animales del rebaño en lotes: guardar cada lote con sus datos y su estado (activo o archivado, sin borrarlo nunca), mantener el lote de cada animal con el historial de sus movimientos y ofrecerlo mediante una API protegida por la sesión.
## Requirements
### Requirement: Datos de un lote
El sistema SHALL guardar lotes de animales. Cada lote MUST tener: identificador UUID, nombre (obligatorio, máximo 40 caracteres), notas (opcional, máximo 2000 caracteres), si en el lote se cuentan corderos (sí o no, por defecto no), estado (`activo` o `archivado`), quién lo creó, quién lo modificó por última vez y las fechas de creación y modificación.

#### Scenario: Alta con los datos mínimos
- **WHEN** se crea un lote indicando solo identificador y nombre
- **THEN** el lote se guarda activo, sin notas y sin contar corderos

#### Scenario: Nombre demasiado largo
- **WHEN** se intenta crear un lote con un nombre de 41 caracteres
- **THEN** la API responde 422 con un error en el nombre

### Requirement: Nombre de lote normalizado y único
El nombre SHALL guardarse sin espacios al principio ni al final y con los espacios seguidos reducidos a uno. Después de normalizarlo, MUST NOT quedar vacío y MUST ser único entre todos los lotes, activos y archivados, sin distinguir mayúsculas de minúsculas.

#### Scenario: Normalización al guardar
- **WHEN** se crea un lote con el nombre `"  Lote   de prueba A "`
- **THEN** se guarda como `"Lote de prueba A"`

#### Scenario: Nombre solo con espacios
- **WHEN** se crea un lote con el nombre `"   "`
- **THEN** la API responde 422 con el mensaje "Escribe el nombre del lote"

#### Scenario: Nombre repetido con otras mayúsculas
- **WHEN** existe el lote "Lote de prueba A" y se intenta crear otro llamado "lote DE prueba a"
- **THEN** la API responde 422 con el mensaje "Ya existe un lote con ese nombre"

#### Scenario: Nombre de un lote archivado
- **WHEN** existe un lote archivado llamado "Lote de prueba B" y se intenta crear otro con ese nombre
- **THEN** la API responde 422 con el mensaje "Ya existe un lote con ese nombre"

#### Scenario: Editar sin cambiar el nombre
- **WHEN** se edita un lote y se envía su mismo nombre
- **THEN** no se considera repetido y se guarda

### Requirement: Identificador del lote generado en el cliente
Al crear un lote, la API SHALL exigir un identificador UUID enviado por el cliente y guardar el lote con ese identificador. Si el identificador no es un UUID válido o ya existe, MUST responder 422 sin crear nada. El identificador MUST NOT poder cambiarse al editar.

#### Scenario: Alta con UUID del cliente
- **WHEN** el cliente crea un lote con un UUID nuevo
- **THEN** la API responde 201 y el lote queda guardado con ese mismo UUID

#### Scenario: UUID repetido
- **WHEN** el cliente envía dos veces la creación de un lote con el mismo UUID
- **THEN** la segunda petición responde 422 y solo hay un lote con ese identificador

### Requirement: Estado y auditoría del lote
Todo lote creado desde la API SHALL quedar `activo`. El estado MUST NOT poder fijarse ni cambiarse al crear o editar: solo con las acciones de archivar y reactivar. Al crear un lote, MUST guardarse el usuario con sesión como creador y como último en modificarlo; al editarlo, archivarlo o reactivarlo, MUST actualizarse solo el último en modificarlo. Estos datos MUST NOT poder fijarse desde la petición.

#### Scenario: Intento de crear archivado
- **WHEN** se crea un lote enviando el estado `archivado`
- **THEN** el lote se guarda como `activo`

#### Scenario: Edición por otro usuario
- **WHEN** un segundo usuario edita un lote creado por el primero
- **THEN** el creador sigue siendo el primero y el último en modificarlo pasa a ser el segundo

### Requirement: Archivar y reactivar un lote
Los lotes MUST NOT borrarse: SHALL archivarse. Un lote MUST poder archivarse solo si no tiene ningún animal activo; los animales de baja que sigan en él no lo impiden. Archivar un lote ya archivado MUST responder correctamente sin cambiar nada. Un lote archivado MUST poder reactivarse y MUST poder editarse.

#### Scenario: Archivar un lote vacío
- **WHEN** se archiva un lote sin animales activos
- **THEN** la API responde 200 y el lote queda archivado

#### Scenario: Archivar un lote con animales activos
- **WHEN** se intenta archivar un lote con dos animales activos
- **THEN** la API responde 422 con el mensaje "No se puede archivar un lote con animales activos" y el lote sigue activo

#### Scenario: Archivar con animales de baja
- **WHEN** se archiva un lote cuyo único animal está de baja
- **THEN** el lote queda archivado y el animal de baja conserva su lote

#### Scenario: Reactivar
- **WHEN** se reactiva un lote archivado
- **THEN** la API responde 200 y el lote vuelve a estar activo

#### Scenario: Editar un lote archivado
- **WHEN** se cambia el nombre de un lote archivado
- **THEN** se guarda el nombre nuevo y el lote sigue archivado

#### Scenario: Archivar mientras se mueven animales
- **WHEN** a la vez se archiva un lote y se mueven animales activos a ese mismo lote
- **THEN** o bien el movimiento se aplica y el archivado responde 422, o bien el lote queda archivado y el movimiento responde 422, pero nunca queda un lote archivado con animales activos

### Requirement: Un animal está como mucho en un lote
Cada animal SHALL estar en un único lote o en ninguno. MUST NOT poder asignarse un animal a un lote archivado, y MUST NOT poder cambiarse de lote un animal de baja. Estas reglas MUST comprobarse solo cuando el lote del animal cambia.

#### Scenario: Cambiar de lote
- **WHEN** un animal del lote A se pasa al lote B
- **THEN** el animal queda solo en el lote B

#### Scenario: Lote archivado como destino
- **WHEN** se intenta pasar un animal a un lote archivado
- **THEN** la API responde 422 con el mensaje "No se puede asignar un animal a un lote archivado" y el animal sigue en su lote

#### Scenario: Animal de baja
- **WHEN** se intenta cambiar de lote un animal de baja
- **THEN** la API responde 422 con el mensaje "Un animal de baja no se puede cambiar de lote"

#### Scenario: Sin cambio de lote
- **WHEN** se edita la raza de un animal de baja que sigue en un lote archivado, sin cambiar su lote
- **THEN** se guarda el cambio sin error

### Requirement: Historial de movimientos
Cada vez que cambia el lote de un animal, el sistema SHALL guardar un movimiento con el animal, el lote de origen (o ninguno), el lote de destino (o ninguno), el momento en que se hizo, el usuario que lo hizo y el identificador de la operación a la que pertenece. Dar de alta un animal en un lote MUST guardar un movimiento sin lote de origen. Si el lote no cambia, MUST NOT guardarse ningún movimiento. Los movimientos MUST NOT poder crearse, editarse ni borrarse directamente desde la API.

#### Scenario: Cambio desde la edición del animal
- **WHEN** un usuario edita un animal del lote A y lo pasa al lote B
- **THEN** se guarda un movimiento de A a B con ese usuario y el momento del cambio

#### Scenario: Alta en un lote
- **WHEN** se da de alta un animal en el lote A
- **THEN** se guarda un movimiento sin origen y con destino A

#### Scenario: Alta sin lote
- **WHEN** se da de alta un animal sin lote
- **THEN** no se guarda ningún movimiento

#### Scenario: Sacar de un lote
- **WHEN** se saca de su lote un animal del lote A
- **THEN** se guarda un movimiento con origen A y sin destino

#### Scenario: Editar sin cambiar el lote
- **WHEN** se edita la raza de un animal sin cambiar su lote
- **THEN** no se guarda ningún movimiento

### Requirement: Mover varios animales en una operación
La API SHALL permitir mover uno o varios animales a un lote, o sacarlos de su lote, con `POST /api/movimientos-lote`, indicando un identificador UUID de la operación generado por el cliente, la lista de animales (entre 1 y 500, sin repetir) y el lote de destino (o ninguno para sacarlos de su lote). Todos los animales MUST existir y estar activos, y el lote de destino, si se indica, MUST existir y estar activo. La operación MUST aplicarse entera o no aplicarse: si falla cualquier comprobación o cualquier escritura, MUST NOT moverse ningún animal ni guardarse ningún movimiento. Los animales que ya están en el lote de destino MUST NOT cambiar ni generar movimiento. Si el identificador de la operación ya se ha usado, MUST responder 422 sin cambiar nada. Cada animal movido MUST quedar con el usuario de la sesión como último en modificarlo. La respuesta MUST incluir todos los animales indicados, con sus datos de listado ya actualizados, y el número de animales que han cambiado de lote.

#### Scenario: Mover varios a un lote
- **WHEN** se mueven tres animales sin lote al lote A
- **THEN** la API responde 200, los tres quedan en el lote A, se guardan tres movimientos con el mismo identificador de operación y la respuesta indica 3 movidos

#### Scenario: Sacar de su lote
- **WHEN** se sacan de su lote dos animales que están en lotes distintos
- **THEN** los dos quedan sin lote y cada movimiento guarda su propio lote de origen

#### Scenario: Alguno ya está en el destino
- **WHEN** se mueven al lote A tres animales, uno de ellos ya en el lote A
- **THEN** la respuesta incluye los tres animales e indica 2 movidos, y solo se guardan dos movimientos

#### Scenario: Un animal de baja en la lista
- **WHEN** se intenta mover tres animales y uno de ellos está de baja
- **THEN** la API responde 422 con un error en los animales y ninguno de los tres cambia de lote

#### Scenario: Un animal inexistente
- **WHEN** la lista incluye un identificador que no corresponde a ningún animal
- **THEN** la API responde 422 y ningún animal cambia de lote

#### Scenario: Destino archivado
- **WHEN** se intenta mover animales a un lote archivado
- **THEN** la API responde 422 con el mensaje "No se puede asignar un animal a un lote archivado" y ninguno cambia de lote

#### Scenario: Lista vacía
- **WHEN** se envía la operación sin ningún animal
- **THEN** la API responde 422 con un error en los animales

#### Scenario: Operación repetida
- **WHEN** se envía dos veces la misma operación con el mismo identificador
- **THEN** la segunda responde 422 y no se guarda ningún movimiento más

#### Scenario: Fallo a mitad
- **WHEN** falla la escritura del movimiento de uno de los animales
- **THEN** ningún animal cambia de lote y no queda ningún movimiento de esa operación

### Requirement: API de lotes
La API SHALL ofrecer, solo con sesión iniciada: listar lotes (`GET /api/lotes`), ver uno (`GET /api/lotes/{id}`), crearlo (`POST /api/lotes`, responde 201), editarlo (`PUT /api/lotes/{id}`), archivarlo (`POST /api/lotes/{id}/archivar`) y reactivarlo (`POST /api/lotes/{id}/reactivar`). MUST NOT existir ninguna forma de borrar un lote. El listado MUST devolver todos los lotes, activos y archivados, ordenados por nombre, sin paginar ni filtrar, con todos sus datos propios. Al ver un lote, la respuesta MUST incluir además el identificador y nombre del creador y del último en modificarlo. Los errores de validación MUST devolverse con código 422 y un mensaje en castellano por campo.

#### Scenario: Sin sesión
- **WHEN** se llama a cualquiera de las rutas de lotes o de movimientos sin sesión iniciada
- **THEN** la API responde 401

#### Scenario: Borrar
- **WHEN** se envía una petición `DELETE /api/lotes/{id}`
- **THEN** la API responde 405 y el lote sigue existiendo

#### Scenario: Lote inexistente
- **WHEN** se pide un lote con un identificador que no existe
- **THEN** la API responde 404

#### Scenario: Listado completo
- **WHEN** hay lotes activos y archivados y se pide el listado
- **THEN** aparecen todos, ordenados por nombre

#### Scenario: Ver un lote
- **WHEN** se pide un lote
- **THEN** la respuesta incluye sus datos y el nombre del último usuario que lo modificó

### Requirement: Lotes de prueba en desarrollo
El proyecto SHALL incluir un seeder que, solo en los entornos de desarrollo y pruebas, crea lotes con nombres claramente inventados (al menos uno que cuenta corderos y uno archivado sin animales activos) y reparte en ellos los animales activos de prueba, dejando algunos sin lote y guardando sus movimientos. MUST NOT contener datos reales, MUST NOT duplicar lotes si se ejecuta más de una vez y MUST NOT cambiar de lote a los animales que ya tienen algún movimiento.

#### Scenario: Ejecutar el seeder
- **WHEN** se ejecutan los seeders en el entorno de desarrollo
- **THEN** hay lotes de prueba activos con animales, un lote archivado sin animales activos y algunos animales activos sin lote

#### Scenario: Ejecutarlo dos veces
- **WHEN** se ejecuta el seeder de lotes una segunda vez
- **THEN** no se crea ningún lote repetido ni ningún movimiento nuevo

#### Scenario: Entorno de uso
- **WHEN** se ejecutan los seeders en un entorno que no es de desarrollo ni de pruebas
- **THEN** no se crea ningún lote

### Requirement: Animales que vuelven de una baja
Al anular la baja de un animal, el sistema SHALL comprobar el estado de su lote dentro de la misma operación: si el lote está activo, el animal MUST conservarlo sin guardar ningún movimiento; si está archivado, el animal MUST salir del lote y MUST guardarse un movimiento con ese lote como origen y sin destino. MUST NOT quedar nunca un lote archivado con animales activos, tampoco si a la vez se archiva el lote y se anula la baja de uno de sus animales.

#### Scenario: Lote activo
- **WHEN** se anula la baja de un animal que está en el lote A, activo
- **THEN** el animal sigue en el lote A y no se guarda ningún movimiento

#### Scenario: Lote archivado
- **WHEN** se anula la baja de un animal que está en el lote B, archivado
- **THEN** el animal queda sin lote y se guarda un movimiento de B a "sin lote"

#### Scenario: Archivar mientras se anula una baja
- **WHEN** a la vez se archiva el lote A y se anula la baja de un animal del lote A
- **THEN** o bien el animal vuelve activo en el lote A y el archivado responde 422, o bien el lote queda archivado y el animal vuelve activo sin lote, pero nunca queda el lote archivado con el animal activo dentro

