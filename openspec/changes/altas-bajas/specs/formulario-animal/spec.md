## MODIFIED Requirements

### Requirement: Formulario de alta y edición
La app SHALL tener un formulario para dar de alta un animal (`/rebano/nuevo`, título "Alta de animal", o "Alta histórica" si se indica que el animal ya no está en el rebaño) y para editarlo (`/rebano/:id/editar`, título "Editar animal") con estos campos: código oficial, identificador electrónico, nombre o número, sexo, reproductor, raza, fecha de nacimiento con su precisión, origen, fecha de compra y procedencia (solo con origen "Comprada"), madre, padre, lote y notas. Los campos obligatorios MUST indicarlo en su etiqueta. En la edición, el formulario MUST mostrar los datos actuales del animal.

#### Scenario: Abrir el alta
- **WHEN** el usuario abre el formulario de alta
- **THEN** ve la pregunta "¿Sigue en el rebaño?" con "Sí" elegido, todos los campos vacíos, con la precisión de nacimiento "Fecha exacta", el origen "Nacida en la explotación" y el lote "Sin lote" elegidos y sin ningún identificador electrónico elegido

#### Scenario: Abrir la edición
- **WHEN** el usuario abre la edición de un animal
- **THEN** ve el formulario con los datos actuales del animal, incluidos su madre, su padre, su lote y, si es comprado, su fecha de compra y su procedencia, y sin la pregunta "¿Sigue en el rebaño?"

## ADDED Requirements

### Requirement: Campos de compra
Los campos "Fecha de compra" y "Procedencia (opcional)" SHALL mostrarse solo cuando el origen elegido es "Comprada". La fecha de compra MUST indicarse como obligatoria, y comprobarse antes de llamar a la API, salvo en el alta histórica y en la edición de un animal de baja. Si se cambia el origen a otro valor, la fecha de compra y la procedencia MUST enviarse vacías.

#### Scenario: Elegir comprada
- **WHEN** el usuario elige el origen "Comprada"
- **THEN** aparecen los campos "Fecha de compra (obligatorio)" y "Procedencia (opcional)"

#### Scenario: Compra sin fecha
- **WHEN** el usuario elige "Comprada" y pulsa "Guardar" sin fecha de compra
- **THEN** el campo Fecha de compra muestra "Indica la fecha de compra", recibe el foco y no se llama a la API

#### Scenario: Volver a nacida
- **WHEN** el usuario escribe una fecha de compra y después cambia el origen a "Nacida en la explotación"
- **THEN** los campos de compra desaparecen y el animal se guarda sin fecha de compra ni procedencia

### Requirement: Alta histórica en el formulario
En el alta, el formulario SHALL empezar con la pregunta "¿Sigue en el rebaño?" con las opciones "Sí" (por defecto) y "No, ya no está (alta histórica)". Con "No", MUST mostrarse una sección "Baja" con el motivo, la fecha de baja (con su precisión: "Fecha exacta", "Mes y año" o "Solo el año"), la causa (solo si el motivo es Muerte) y el detalle; el campo Lote MUST ocultarse; el identificador electrónico y el origen MUST ofrecer además la opción "No se sabe", y solo MUST indicarse como obligatorios el código oficial, el sexo, la precisión del nacimiento, el motivo, la fecha de baja y, en las muertes, la causa. Al guardar, MUST generar en el navegador un UUID para el animal y otro para la baja, y enviarlos en una sola petición. En la edición de un animal de baja, el identificador electrónico y el origen MUST ofrecer también "No se sabe".

#### Scenario: Elegir alta histórica
- **WHEN** el usuario elige "No, ya no está (alta histórica)"
- **THEN** el título pasa a "Alta histórica", aparece la sección Baja, desaparece el campo Lote y el identificador electrónico deja de indicarse como obligatorio

#### Scenario: Alta histórica correcta
- **WHEN** el usuario elige alta histórica, escribe el código, elige el sexo, el motivo Muerte, la causa Desconocida y la fecha "Solo el año" 2019, y pulsa "Guardar"
- **THEN** se crea el animal de baja, sin identificador electrónico, con su baja, y se abre su ficha

#### Scenario: Alta histórica sin motivo
- **WHEN** el usuario elige alta histórica y pulsa "Guardar" sin elegir motivo
- **THEN** el campo Motivo muestra un error, recibe el foco y no se llama a la API

#### Scenario: Volver a "Sí"
- **WHEN** el usuario elige alta histórica, rellena la baja y después vuelve a "Sí"
- **THEN** desaparece la sección Baja, vuelve el campo Lote y el animal se crea activo y sin baja

#### Scenario: Error de la API en la baja
- **WHEN** el usuario guarda un alta histórica con una fecha de baja anterior al nacimiento
- **THEN** el campo de la fecha de baja muestra el mensaje de la API y recibe el foco
