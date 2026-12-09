# formulario-animal Specification

## Purpose
Dar de alta y editar animales del censo con un formulario pensado para el móvil, con validación de los datos, elección de la madre y el padre entre los animales del censo, elección de su lote y datos de compra con una fecha exacta, por mes o por año; y registrar en el mismo formulario el alta histórica de un animal que ya no está en el rebaño, junto con su baja.
## Requirements
### Requirement: Formulario de alta y edición
La app SHALL tener un formulario para dar de alta un animal (`/rebano/nuevo`, título "Alta de animal", o "Alta histórica" si se indica que el animal ya no está en el rebaño) y para editarlo (`/rebano/:id/editar`, título "Editar animal") con estos campos: código oficial, identificador electrónico, nombre o número, sexo, reproductor, raza, fecha de nacimiento con su precisión, origen, fecha de compra y procedencia (solo con origen "Comprada"), madre, padre, lote y notas. Los campos obligatorios MUST indicarlo en su etiqueta. En la edición, el formulario MUST mostrar los datos actuales del animal.

#### Scenario: Abrir el alta
- **WHEN** el usuario abre el formulario de alta
- **THEN** ve la pregunta "¿Sigue en el rebaño?" con "Sí" elegido, todos los campos vacíos, con la precisión de nacimiento "Fecha exacta", el origen "Nacida en la explotación" y el lote "Sin lote" elegidos y sin ningún identificador electrónico elegido

#### Scenario: Abrir la edición
- **WHEN** el usuario abre la edición de un animal
- **THEN** ve el formulario con los datos actuales del animal, incluidos su madre, su padre, su lote y, si es comprado, su fecha de compra y su procedencia, y sin la pregunta "¿Sigue en el rebaño?"

### Requirement: Campo del código oficial
El campo del código oficial SHALL mostrar el prefijo `ES` fijo y pedir los 12 dígitos con el teclado numérico del móvil. Al escribir o pegar, MUST quitar los espacios y un `ES` inicial, y mostrar los dígitos agrupados de 4 en 4. Al guardar, MUST enviarse a la API como `ES` seguido de los 12 dígitos.

#### Scenario: Pegar un crotal completo
- **WHEN** el usuario pega `ES 0000 0000 0001` en el campo
- **THEN** el campo muestra `0000 0000 0001` tras el prefijo y al guardar se envía `ES000000000001`

#### Scenario: Menos de 12 dígitos
- **WHEN** el usuario escribe 8 dígitos y pulsa "Guardar"
- **THEN** el campo muestra el error "El código oficial debe ser ES seguido de 12 dígitos" y no se llama a la API

### Requirement: Campos que dependen de otros
La casilla "Carnero reproductor" SHALL mostrarse solo cuando el sexo elegido es Macho; si se cambia a Hembra, MUST enviarse como no reproductor. La precisión de la fecha de nacimiento MUST elegirse entre "Fecha exacta", "Mes y año", "Solo el año" y "Desconocida", y debajo MUST mostrarse solo lo que corresponde: un campo de fecha completa, un selector de mes con un campo de año, solo el campo de año, o nada. La fecha MUST enviarse como `AAAA-MM-DD`, usando el día 1 con precisión de mes y el 1 de enero con precisión de año; con precisión desconocida no se envía ninguna fecha.

#### Scenario: Elegir macho
- **WHEN** el usuario elige el sexo Macho
- **THEN** aparece la casilla "Carnero reproductor"

#### Scenario: Volver a hembra
- **WHEN** el usuario marca "Carnero reproductor" y después cambia el sexo a Hembra
- **THEN** la casilla desaparece y el animal se guarda como no reproductor

#### Scenario: Fecha desconocida
- **WHEN** el usuario elige la precisión "Desconocida"
- **THEN** no se muestra ningún campo de fecha

#### Scenario: Mes y año
- **WHEN** el usuario elige "Mes y año", selecciona marzo, escribe 2021 y guarda
- **THEN** se envía la fecha `2021-03-01` con precisión `mes`

#### Scenario: Solo el año
- **WHEN** el usuario elige "Solo el año", escribe 2021 y guarda
- **THEN** se envía la fecha `2021-01-01` con precisión `anio`

#### Scenario: Cambiar de precisión
- **WHEN** el usuario ha escrito una fecha exacta del 14/03/2021 y cambia a "Mes y año"
- **THEN** el selector muestra marzo y el año 2021 ya escritos

### Requirement: Elegir madre y padre
Los campos Madre y Padre SHALL permitir elegir un animal del censo mediante un buscador por crotal, que busca en el censo ya cargado en el navegador y con las mismas reglas que el buscador de Rebaño, que se abre desde la parte inferior de la pantalla con teclado numérico. El buscador de la madre MUST ofrecer solo hembras y el del padre solo machos, de cualquier estado, y ninguno MUST ofrecer el propio animal que se está editando. Una vez elegido, el campo MUST mostrar el animal (nombre y código agrupado) con opciones para cambiarlo o quitarlo.

#### Scenario: Elegir madre
- **WHEN** el usuario pulsa "Elegir madre", escribe `12` y toca un resultado
- **THEN** el buscador se cierra y el campo Madre muestra el animal elegido con los botones "Cambiar" y "Quitar"

#### Scenario: Solo machos en el padre
- **WHEN** el usuario abre el buscador del padre
- **THEN** solo aparecen machos

#### Scenario: Sin el propio animal
- **WHEN** el usuario edita una hembra y abre el buscador de la madre
- **THEN** esa hembra no aparece en los resultados

#### Scenario: Quitar la madre
- **WHEN** el campo Madre tiene un animal elegido y el usuario pulsa "Quitar"
- **THEN** el campo vuelve a mostrar "Elegir madre" y al guardar el animal queda sin madre

### Requirement: Guardar el formulario
Al pulsar "Guardar", el formulario SHALL comprobar antes los campos obligatorios y el formato del código oficial; si alguno falla, MUST marcar el error en su campo, llevar el foco al primero con error y no llamar a la API. En el alta, MUST generar en el navegador un identificador UUID nuevo y enviarlo con los datos. Mientras se guarda, el botón MUST desactivarse y decir "Guardando…". Al guardar correctamente, MUST abrirse la ficha del animal, y el botón atrás MUST NOT volver al formulario.

#### Scenario: Campos obligatorios vacíos
- **WHEN** el usuario pulsa "Guardar" sin elegir sexo
- **THEN** el campo Sexo muestra un error, recibe el foco y no se llama a la API

#### Scenario: Alta correcta
- **WHEN** el usuario rellena los obligatorios y pulsa "Guardar"
- **THEN** se crea el animal con un UUID generado en el navegador y se abre su ficha

#### Scenario: Edición correcta
- **WHEN** el usuario cambia la raza de un animal y pulsa "Guardar"
- **THEN** se guarda el cambio y se abre la ficha con la raza nueva

#### Scenario: Cancelar
- **WHEN** el usuario pulsa "Cancelar"
- **THEN** vuelve a la pantalla de la que venía sin guardar nada

### Requirement: Errores al guardar
Si la API rechaza los datos, el formulario SHALL mostrar cada mensaje en su campo y llevar el foco al primero con error. Los errores que no correspondan a ningún campo, los errores de conexión y los del servidor MUST mostrarse en un aviso de error encima del botón "Guardar", conservando lo escrito para poder reintentar, y MUST NOT cerrar la sesión.

#### Scenario: Crotal repetido
- **WHEN** el usuario guarda un animal con un código oficial que ya existe
- **THEN** el campo del código oficial muestra "Ya existe un animal con ese código oficial" y recibe el foco

#### Scenario: Sin conexión al guardar
- **WHEN** el usuario pulsa "Guardar" y no se puede conectar con el servidor
- **THEN** ve un aviso de error, los datos escritos siguen en el formulario y la sesión sigue iniciada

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

