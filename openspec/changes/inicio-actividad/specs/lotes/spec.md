## ADDED Requirements

### Requirement: Editar solo los campos enviados del lote
Al editar un lote con `PATCH` o `PUT /api/lotes/{id}`, la API SHALL cambiar solo los campos recibidos; los demás MUST conservar el valor que tengan en ese momento, también si en el lote se cuentan corderos. Las notas MUST vaciarse enviándolas vacías. Si dos personas cambian el mismo campo, MUST valer el último cambio en llegar. Si nada cambia, MUST responder 200 sin actualizar el último en modificarlo.

#### Scenario: Formulario abierto desde antes
- **WHEN** dos usuarios abren el mismo lote, el primero cambia el nombre y el segundo, después, solo las notas
- **THEN** el lote queda con el nombre del primero y las notas del segundo

#### Scenario: Sin enviar si se cuentan corderos
- **WHEN** en un lote se cuentan corderos y se edita enviando solo el nombre
- **THEN** en el lote se siguen contando corderos

#### Scenario: Nombre vacío
- **WHEN** se edita un lote enviando el nombre vacío
- **THEN** la API responde 422 con el mensaje "Escribe el nombre del lote"

#### Scenario: A la vez
- **WHEN** dos peticiones que cambian campos distintos del mismo lote llegan al mismo tiempo
- **THEN** las dos responden 200 y se conservan los dos cambios
