## ADDED Requirements

### Requirement: Editar solo los campos enviados
Al editar un animal con `PATCH` o `PUT /api/animales/{id}`, la API SHALL cambiar solo los campos recibidos; los demás MUST conservar el valor que tengan en ese momento. Un campo MUST vaciarse enviándolo vacío. Una fecha y su precisión MUST tratarse como un solo campo. Las reglas MUST comprobarse sobre la ficha resultante, con los datos guardados en el momento de aplicar el cambio. Al recibir el sexo hembra MUST quitarse la marca de reproductor, y al recibir un origen distinto de `comprada` MUST quitarse los datos de compra, aunque no se envíen. Si dos personas cambian el mismo campo, MUST valer el último cambio en llegar. Si nada cambia, MUST responder 200 sin actualizar el último en modificarlo.

#### Scenario: Formulario abierto desde antes
- **WHEN** dos usuarios abren el mismo animal, el primero cambia la raza y el segundo, después, solo las notas
- **THEN** el animal queda con la raza del primero y las notas del segundo

#### Scenario: Mismo campo
- **WHEN** los dos cambian la raza
- **THEN** queda la raza del último en guardar

#### Scenario: A la vez
- **WHEN** dos peticiones que cambian campos distintos del mismo animal llegan al mismo tiempo
- **THEN** las dos responden 200 y se conservan los dos cambios

#### Scenario: Vaciar un campo
- **WHEN** se edita un animal enviando solo la raza, vacía
- **THEN** el animal queda sin raza y lo demás no cambia

#### Scenario: La ficha resultante no es válida
- **WHEN** un usuario cambia el origen a `nacida` y otro, que lo veía como comprado, envía solo una fecha de compra nueva
- **THEN** la segunda petición responde 422 con un error en la fecha de compra y no cambia nada

#### Scenario: Pasar a hembra
- **WHEN** se envía solo el sexo hembra de un macho sin descendencia que otra persona acaba de marcar como reproductor
- **THEN** la API responde 200 y el animal queda como hembra no reproductora

#### Scenario: Todos los campos
- **WHEN** se envían todos los campos del animal
- **THEN** el animal queda con todos los valores enviados

#### Scenario: Sin cambios
- **WHEN** un usuario envía la raza que el animal ya tiene
- **THEN** la API responde 200 y el último en modificarlo sigue siendo el de antes
