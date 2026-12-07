## MODIFIED Requirements

### Requirement: Formulario de alta y edición
La app SHALL tener un formulario para dar de alta un animal (`/rebano/nuevo`, título "Alta de animal") y para editarlo (`/rebano/:id/editar`, título "Editar animal") con estos campos: código oficial, identificador electrónico, nombre o número, sexo, reproductor, raza, fecha de nacimiento con su precisión, origen, madre, padre, lote y notas. Los campos obligatorios MUST indicarlo en su etiqueta. En la edición, el formulario MUST mostrar los datos actuales del animal.

#### Scenario: Abrir el alta
- **WHEN** el usuario abre el formulario de alta
- **THEN** ve todos los campos vacíos, con la precisión de nacimiento "Fecha exacta", el origen "Nacida en la explotación" y el lote "Sin lote" elegidos y sin ningún identificador electrónico elegido

#### Scenario: Abrir la edición
- **WHEN** el usuario abre la edición de un animal
- **THEN** ve el formulario con los datos actuales del animal, incluidos su madre, su padre y su lote

## ADDED Requirements

### Requirement: Elegir el lote
El campo Lote SHALL ser un desplegable con la opción "Sin lote" y los lotes activos ordenados por nombre, tomados de la lista de lotes ya cargada en el navegador. Si el animal que se edita está en un lote archivado, ese lote MUST aparecer también como opción, con "(archivado)" tras su nombre, para que el campo muestre su valor real. Al guardar, el lote elegido MUST enviarse a la API, y "Sin lote" MUST enviarse como vacío. Si la API rechaza el lote, el mensaje MUST mostrarse en el campo Lote y recibir el foco.

#### Scenario: Alta en un lote
- **WHEN** el usuario rellena los obligatorios, elige "Lote de prueba A" en el campo Lote y guarda
- **THEN** el animal se crea en ese lote y su ficha muestra "Lote de prueba A"

#### Scenario: Sacar del lote desde el formulario
- **WHEN** el usuario edita un animal del lote A, elige "Sin lote" y guarda
- **THEN** el animal queda sin lote

#### Scenario: Lotes archivados
- **WHEN** el usuario abre el campo Lote en el alta y existe un lote archivado
- **THEN** el lote archivado no aparece entre las opciones

#### Scenario: Animal en un lote archivado
- **WHEN** el usuario edita un animal de baja que está en un lote archivado
- **THEN** el campo Lote muestra ese lote con "(archivado)"

#### Scenario: Lote archivado por otra persona
- **WHEN** el usuario elige un lote que otra persona acaba de archivar y guarda
- **THEN** el campo Lote muestra "No se puede asignar un animal a un lote archivado" y recibe el foco
