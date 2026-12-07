# formulario-baja Specification

## Purpose
Dar de baja un animal desde el móvil, eligiéndolo con el buscador o desde su ficha, y corregir una baja ya registrada, con validación de los datos antes de enviarlos.
## Requirements
### Requirement: Pantalla de baja
La app SHALL tener una pantalla "Dar de baja" en `/rebano/baja` (eligiendo el animal) y en `/rebano/:id/baja` (con el animal ya fijado), y una pantalla "Corregir baja" en `/rebano/:id/baja/editar`. Los campos MUST ser: animal, motivo (Venta, Muerte o Sacrificio), fecha de baja, causa (solo cuando el motivo es Muerte) y detalle (opcional). Los campos obligatorios MUST indicarlo en su etiqueta. La pantalla MUST verse correctamente en modo claro y oscuro.

#### Scenario: Abrir la baja desde la ficha
- **WHEN** el usuario abre `/rebano/:id/baja` de un animal activo
- **THEN** ve el título "Dar de baja", el animal (nombre y código agrupado) ya fijado, ningún motivo elegido y la fecha de hoy

#### Scenario: Causa solo en las muertes
- **WHEN** el usuario elige el motivo Muerte
- **THEN** aparece la causa con las opciones Enfermedad, Problemas en el parto, Accidente, Ataque de animales, Vejez, Desconocida y Otra

#### Scenario: Cambiar de Muerte a Venta
- **WHEN** el usuario elige Muerte, elige una causa y después cambia a Venta
- **THEN** la causa desaparece y la baja se envía sin causa

#### Scenario: Animal ya de baja
- **WHEN** el usuario abre `/rebano/:id/baja` de un animal que ya está de baja
- **THEN** ve que el animal ya está de baja y un enlace para corregir su baja, sin el formulario

### Requirement: Elegir el animal que se da de baja
En `/rebano/baja`, el campo Animal SHALL permitir elegir un animal mediante el buscador por crotal que se abre desde la parte inferior de la pantalla, con las mismas reglas que el buscador de Rebaño. El buscador MUST ofrecer solo animales activos, de los dos sexos. Una vez elegido, el campo MUST mostrar el animal (nombre y código agrupado) con la opción de cambiarlo.

#### Scenario: Elegir el animal
- **WHEN** el usuario pulsa "Elegir animal", escribe `47` y toca un resultado
- **THEN** el buscador se cierra y el campo Animal muestra el animal elegido con el botón "Cambiar"

#### Scenario: Sin animales de baja
- **WHEN** el usuario abre el buscador del campo Animal
- **THEN** no aparece ningún animal de baja

#### Scenario: Guardar sin animal
- **WHEN** el usuario pulsa "Dar de baja" sin haber elegido animal
- **THEN** el campo Animal muestra "Elige el animal", recibe el foco y no se llama a la API

### Requirement: Fecha de la baja en el formulario
Al dar de baja un animal, la fecha SHALL ser una fecha completa, con la de hoy como valor inicial. Al corregir una baja, la fecha MUST mostrarse con su precisión ("Fecha exacta", "Mes y año" o "Solo el año") y MUST poder cambiarse de precisión, sin la opción "Desconocida".

#### Scenario: Fecha inicial
- **WHEN** el usuario abre la pantalla para dar de baja un animal
- **THEN** la fecha de baja tiene el día de hoy

#### Scenario: Corregir una baja aproximada
- **WHEN** el usuario corrige una baja guardada con precisión de año 2019
- **THEN** ve la precisión "Solo el año" elegida y el año 2019 escrito

### Requirement: Guardar la baja
Al pulsar el botón de guardar, el formulario SHALL comprobar antes el animal, el motivo, la fecha y, en las muertes, la causa; si alguno falla, MUST marcar el error en su campo, llevar el foco al primero con error y no llamar a la API. Al dar de baja, MUST generar en el navegador un identificador UUID nuevo y el botón MUST decir "Dar de baja", con el color reservado para las acciones peligrosas; al corregir, MUST decir "Guardar". Mientras se guarda, el botón MUST desactivarse y decir "Guardando…". Al guardar correctamente, el censo en memoria MUST actualizarse con el animal devuelto y MUST abrirse la ficha del animal, sin que el botón atrás vuelva al formulario. "Cancelar" MUST volver a la pantalla anterior sin guardar nada.

#### Scenario: Baja correcta
- **WHEN** el usuario elige Muerte, la causa Enfermedad y pulsa "Dar de baja"
- **THEN** se crea la baja con un UUID generado en el navegador, se abre la ficha con los datos de la baja y en Rebaño el animal ya aparece de baja sin recargar

#### Scenario: Sin motivo
- **WHEN** el usuario pulsa "Dar de baja" sin elegir motivo
- **THEN** el campo Motivo muestra un error, recibe el foco y no se llama a la API

#### Scenario: Corrección correcta
- **WHEN** el usuario cambia la fecha de una baja y pulsa "Guardar"
- **THEN** se guarda el cambio y se abre la ficha con la fecha nueva

### Requirement: Errores al guardar la baja
Si la API rechaza los datos, el formulario SHALL mostrar cada mensaje en su campo y llevar el foco al primero con error. Los errores que no correspondan a ningún campo del formulario (incluido el animal cuando viene fijado), los errores de conexión y los del servidor MUST mostrarse en un aviso de error encima del botón de guardar, conservando lo escrito para poder reintentar, y MUST NOT cerrar la sesión.

#### Scenario: Animal dado de baja por otra persona
- **WHEN** el usuario da de baja un animal que otra persona acaba de dar de baja
- **THEN** ve el aviso "Este animal ya está de baja" y lo escrito se conserva

#### Scenario: Fecha anterior al nacimiento
- **WHEN** el usuario da de baja un animal con una fecha anterior a su nacimiento
- **THEN** el campo de la fecha muestra "La fecha de baja no puede ser anterior al nacimiento" y recibe el foco

#### Scenario: Sin conexión
- **WHEN** el usuario pulsa "Dar de baja" y no se puede conectar con el servidor
- **THEN** ve un aviso de error, los datos siguen en el formulario y la sesión sigue iniciada

