## ADDED Requirements

### Requirement: Corregir solo los campos enviados
Al corregir una baja con `PATCH` o `PUT /api/bajas/{id}`, la API SHALL cambiar solo los campos recibidos; los demás MUST conservar el valor que tengan en ese momento. La fecha y su precisión MUST tratarse como un solo campo. Las reglas MUST comprobarse sobre la baja resultante. Al recibir un motivo distinto de `muerte` MUST quitarse la causa, aunque no se envíe. Si dos personas cambian el mismo campo, MUST valer el último cambio en llegar. Si nada cambia, MUST responder 200 sin actualizar el último en modificarla.

#### Scenario: Formulario abierto desde antes
- **WHEN** dos usuarios abren la corrección de la misma baja, el primero cambia la fecha y el segundo, después, solo el detalle
- **THEN** la baja queda con la fecha del primero y el detalle del segundo

#### Scenario: Cambiar solo la causa
- **WHEN** se corrige una baja por muerte enviando solo la causa
- **THEN** cambia la causa, y el motivo, la fecha y el detalle siguen igual

#### Scenario: De muerte a venta
- **WHEN** se corrige una baja por muerte enviando solo el motivo `venta`
- **THEN** la baja queda por venta y sin causa

#### Scenario: A muerte sin causa
- **WHEN** se corrige una baja por venta enviando solo el motivo `muerte`
- **THEN** la API responde 422 con el mensaje "Elige la causa de la muerte" y no cambia nada

#### Scenario: La baja resultante no es válida
- **WHEN** un usuario cambia el motivo de muerte a venta y otro, que la veía por muerte, envía solo otra causa
- **THEN** la segunda petición responde 422 con un error en la causa y no cambia nada

#### Scenario: Sin cambios
- **WHEN** un usuario envía el motivo que la baja ya tiene
- **THEN** la API responde 200 y el último en modificarla sigue siendo el de antes
