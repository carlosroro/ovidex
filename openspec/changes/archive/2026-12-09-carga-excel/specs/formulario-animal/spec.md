## MODIFIED Requirements

### Requirement: Campos de compra
Los campos "Fecha de compra" y "Procedencia (opcional)" SHALL mostrarse solo cuando el origen elegido es "Comprada". La fecha de compra MUST elegirse con el mismo selector de precisión que la fecha de nacimiento, con las opciones "Fecha exacta", "Mes y año" y "Solo el año", y debajo MUST mostrarse solo lo que corresponde: un campo de fecha completa, un selector de mes con un campo de año, o solo el campo de año. Al elegir "Comprada", la precisión MUST empezar en "Fecha exacta". La fecha de compra MUST indicarse como obligatoria y comprobarse antes de llamar a la API, salvo en el alta histórica y en la edición de un animal de baja; en esos dos casos el selector MUST ofrecer además la opción "Desconocida", que no muestra ningún campo de fecha y envía la fecha y la precisión de compra vacías. La fecha MUST enviarse como `AAAA-MM-DD` junto con su precisión, usando el día 1 con precisión de mes y el 1 de enero con precisión de año. En la edición, el selector MUST mostrar la precisión guardada. Si se cambia el origen a otro valor, la fecha de compra, su precisión y la procedencia MUST enviarse vacías.

#### Scenario: Elegir comprada
- **WHEN** el usuario elige el origen "Comprada"
- **THEN** aparecen el campo "Fecha de compra (obligatorio)" con la precisión "Fecha exacta" elegida y el campo "Procedencia (opcional)"

#### Scenario: Compra sin fecha
- **WHEN** el usuario elige "Comprada" y pulsa "Guardar" sin fecha de compra
- **THEN** el campo Fecha de compra muestra "Indica la fecha de compra", recibe el foco y no se llama a la API

#### Scenario: Compra con mes y año
- **WHEN** el usuario elige "Comprada", la precisión "Mes y año", selecciona marzo, escribe 2021 y guarda
- **THEN** se envía la fecha de compra `2021-03-01` con precisión `mes`

#### Scenario: Compra solo con el año
- **WHEN** el usuario elige "Comprada", la precisión "Solo el año", escribe 2021 y guarda
- **THEN** se envía la fecha de compra `2021-01-01` con precisión `anio`

#### Scenario: Sin opción desconocida en un alta normal
- **WHEN** el usuario da de alta un animal que sigue en el rebaño y elige "Comprada"
- **THEN** el selector de precisión de la compra no ofrece la opción "Desconocida"

#### Scenario: Compra desconocida en un alta histórica
- **WHEN** el usuario hace un alta histórica, elige "Comprada" y la precisión "Desconocida"
- **THEN** no se muestra ningún campo de fecha de compra y el animal se guarda comprado sin fecha de compra

#### Scenario: Editar una compra aproximada
- **WHEN** el usuario edita un animal con compra de precisión `anio` en 2021
- **THEN** el selector muestra "Solo el año" y el año 2021

#### Scenario: Volver a nacida
- **WHEN** el usuario escribe una fecha de compra y después cambia el origen a "Nacida en la explotación"
- **THEN** los campos de compra desaparecen y el animal se guarda sin fecha de compra, sin precisión de compra y sin procedencia
