# ficha-animal Specification

## Purpose
Mostrar la ficha de un animal tipo DNI, con su código oficial destacado, sus datos principales (incluida la compra, con la precisión con que se conoce su fecha), su lote, su madre y su padre, y pestañas para las secciones de la ficha; si está de baja, los datos de su baja con las acciones para corregirla o anularla, y si está activo, el acceso para darlo de baja.
## Requirements
### Requirement: Ficha tipo DNI
La ficha de un animal (`/rebano/:id`) SHALL mostrar, en una tarjeta destacada: dos huecos para las fotos de cara y de costado (con la miniatura de la foto actual o, si no la hay, el texto "Sin foto", y con el funcionamiento descrito en la capacidad de fotos de la ficha), el tipo de animal, el nombre o número como encabezado principal (o los últimos 4 dígitos del crotal si no tiene), una etiqueta de estado ("Activa" o "Baja"), el código oficial agrupado (`ES 0000 0000 0001`) en un bloque destacado con el título "Código oficial", y etiquetas de sexo, edad (si se conoce), tipo de identificador electrónico (si se conoce) y reproductor (si lo es). La ficha MUST verse correctamente en modo claro y oscuro.

#### Scenario: Ficha de una oveja
- **WHEN** el usuario abre la ficha de una hembra activa con nombre, fecha exacta y bolo ruminal
- **THEN** ve su nombre como título, la etiqueta "Activa", el código oficial agrupado y las etiquetas "Hembra", su edad en años y "Bolo ruminal"

#### Scenario: Animal sin nombre
- **WHEN** el usuario abre la ficha de un animal sin nombre ni número con código `ES000000000123`
- **THEN** el título es "…0123"

#### Scenario: Carnero reproductor
- **WHEN** el usuario abre la ficha de un macho marcado como reproductor
- **THEN** ve el tipo "Carnero reproductor" y la etiqueta "Reproductor"

#### Scenario: Edad desconocida
- **WHEN** el animal tiene la fecha de nacimiento desconocida
- **THEN** no aparece la etiqueta de edad

#### Scenario: Edad aproximada
- **WHEN** el animal tiene una fecha de nacimiento con precisión de mes o de año de hace unos 5 años
- **THEN** la etiqueta de edad es "≈ 5 años"

#### Scenario: Identificador electrónico sin saber
- **WHEN** el usuario abre la ficha de un alta histórica sin identificador electrónico
- **THEN** no aparece la etiqueta del identificador electrónico

#### Scenario: Huecos de foto sin fotos
- **WHEN** el usuario abre la ficha de un animal sin fotos de identificación
- **THEN** ve los huecos "Cara" y "Costado" con el texto "Sin foto"

#### Scenario: Huecos de foto con fotos
- **WHEN** el usuario abre la ficha de un animal con foto de cara y de costado
- **THEN** los huecos "Cara" y "Costado" muestran sus miniaturas

### Requirement: Pestañas de la ficha
La ficha SHALL tener las pestañas Datos, Reproducción, Sanidad e Historial, con Datos seleccionada al abrirla. Las pestañas Reproducción, Sanidad e Historial MUST mostrar que su contenido llegará próximamente. Las pestañas MUST poder usarse con lector de pantalla y con las flechas del teclado.

#### Scenario: Pestaña por defecto
- **WHEN** el usuario abre una ficha
- **THEN** está seleccionada la pestaña Datos y se ve su contenido

#### Scenario: Pestaña sin contenido
- **WHEN** el usuario pulsa la pestaña Sanidad
- **THEN** ve un mensaje de que llegará próximamente

#### Scenario: Teclado
- **WHEN** el foco está en la pestaña Datos y el usuario pulsa la flecha derecha
- **THEN** el foco pasa a la pestaña Reproducción y se selecciona

### Requirement: Pestaña Datos
La pestaña Datos SHALL mostrar lote, raza, nacimiento, origen, madre y padre, con un guion cuando no hay dato, y las notas si las hay. Si el origen es comprada, MUST mostrar además la fecha de compra y la procedencia (con un guion si no se conoce); si el origen no se sabe, MUST mostrar "No consta". El nacimiento y la compra MUST mostrarse como `dd/mm/aaaa` si la precisión es exacta, como "mm/aaaa (aprox.)" si es de mes, como "aaaa (aprox.)" si es de año, y el nacimiento como "Desconocida" si no se conoce. La madre y el padre MUST ser enlaces a sus fichas. El lote MUST ser un enlace a la pantalla del lote, seguido de "(archivado)" si el lote está archivado; si el animal no tiene lote, MUST mostrarse "Sin lote".

#### Scenario: Nacimiento exacto
- **WHEN** el animal nació el 14/03/2021 y la precisión es exacta
- **THEN** el nacimiento se muestra como "14/03/2021"

#### Scenario: Nacimiento con precisión de mes
- **WHEN** el animal tiene la fecha 2021-03-01 con precisión de mes
- **THEN** el nacimiento se muestra como "03/2021 (aprox.)"

#### Scenario: Nacimiento con precisión de año
- **WHEN** el animal tiene la fecha 2021-01-01 con precisión de año
- **THEN** el nacimiento se muestra como "2021 (aprox.)"

#### Scenario: Ir a la madre
- **WHEN** el usuario pulsa el enlace de la madre
- **THEN** se abre la ficha de la madre con la pestaña Datos seleccionada

#### Scenario: Sin padre
- **WHEN** el animal no tiene padre
- **THEN** en Padre aparece un guion

#### Scenario: Ir al lote
- **WHEN** el animal está en "Lote de prueba A" y el usuario pulsa el enlace del lote
- **THEN** se abre la pantalla de ese lote

#### Scenario: Sin lote
- **WHEN** el animal no está en ningún lote
- **THEN** en Lote aparece "Sin lote"

#### Scenario: Lote archivado
- **WHEN** el animal es una baja que sigue en un lote archivado
- **THEN** en Lote aparece el enlace al lote seguido de "(archivado)"

#### Scenario: Animal comprado
- **WHEN** el animal se compró el 01/06/2023 con precisión exacta y la procedencia "Procedencia de prueba"
- **THEN** la pestaña Datos muestra "Comprada", la compra "01/06/2023" y la procedencia "Procedencia de prueba"

#### Scenario: Compra con precisión de mes
- **WHEN** el animal tiene la fecha de compra 2023-06-01 con precisión de mes
- **THEN** la compra se muestra como "06/2023 (aprox.)"

#### Scenario: Compra con precisión de año
- **WHEN** el animal tiene la fecha de compra 2023-01-01 con precisión de año
- **THEN** la compra se muestra como "2023 (aprox.)"

#### Scenario: Compra sin fecha
- **WHEN** el animal es un alta histórica comprada sin fecha de compra
- **THEN** en la compra aparece un guion

#### Scenario: Origen sin saber
- **WHEN** el animal es un alta histórica sin origen
- **THEN** en Origen aparece "No consta" y no aparecen la compra ni la procedencia

### Requirement: Editar desde la ficha y volver
La ficha SHALL tener un enlace "Rebaño" para volver a la lista (con la búsqueda y los filtros que tenía, si se llegó desde ella) y un botón "Editar" que lleva al formulario de edición de ese animal.

#### Scenario: Editar
- **WHEN** el usuario pulsa "Editar" en una ficha
- **THEN** se abre el formulario de edición con los datos del animal

### Requirement: Datos de modificación
Al pie de la ficha SHALL mostrarse "Modificada por {nombre} · dd/mm/aaaa" con el nombre del último usuario que la modificó y la fecha de esa modificación. Si ese usuario ya no existe, MUST mostrarse "Modificada el dd/mm/aaaa".

#### Scenario: Pie de la ficha
- **WHEN** un usuario de prueba editó la ficha el 20/11/2026
- **THEN** al pie aparece "Modificada por" seguido de su nombre y "· 20/11/2026"

### Requirement: Estados de la ficha
La ficha SHALL indicar mientras carga, mostrar "Este animal no existe" con un enlace a Rebaño si el animal no existe, y mostrar un aviso de error con un botón "Reintentar" si no se puede conectar con el servidor, sin cerrar la sesión.

#### Scenario: Animal inexistente
- **WHEN** el usuario abre la dirección de un animal que no existe
- **THEN** ve "Este animal no existe" y un enlace a Rebaño

### Requirement: Datos de la baja en la ficha
Si el animal está de baja, la ficha SHALL mostrar, debajo de la tarjeta principal, un bloque "De baja" con el motivo ("Venta", "Muerte" o "Sacrificio"), la fecha (como `dd/mm/aaaa`, o con "(aprox.)" si es de mes o de año), la causa (en las muertes), el detalle (si lo hay) y "Registrada por {nombre}", junto con los botones "Corregir" (que abre la pantalla para corregir la baja) y "Anular baja".

#### Scenario: Ficha de una baja por muerte
- **WHEN** el usuario abre la ficha de un animal muerto el 03/12/2026 por enfermedad
- **THEN** ve el bloque "De baja" con "Muerte", "03/12/2026", "Enfermedad", quién la registró y los botones "Corregir" y "Anular baja"

#### Scenario: Baja aproximada
- **WHEN** el usuario abre la ficha de un alta histórica con la fecha de baja de precisión de año 2019
- **THEN** la fecha de baja aparece como "2019 (aprox.)"

#### Scenario: Corregir
- **WHEN** el usuario pulsa "Corregir" en el bloque de la baja
- **THEN** se abre la pantalla "Corregir baja" con los datos de la baja

### Requirement: Anular la baja desde la ficha
Al pulsar "Anular baja", la ficha SHALL pedir confirmación con el título "¿Anular la baja?", un texto que explique qué va a pasar y los botones "Anular baja" y "Cancelar". El texto MUST decir que el animal volverá al rebaño como activo y, según su lote: si está en un lote archivado, que volverá sin lote porque ese lote está archivado; si está en un lote activo, que seguirá en ese lote; si no tiene lote, que seguirá sin lote. Al confirmar, MUST anularse la baja y la ficha y el censo en memoria MUST actualizarse con el animal devuelto, ya activo. Después MUST mostrarse en la ficha un mensaje de resultado que diga que la baja se ha anulado y, según el animal devuelto, si ha quedado sin lote porque su lote estaba archivado, si sigue en su lote o si sigue sin lote. Si falla, MUST mostrarse un aviso de error en el diálogo, sin cerrar la sesión.

#### Scenario: Anular
- **WHEN** el usuario pulsa "Anular baja" en un animal de un lote activo y confirma
- **THEN** desaparece el bloque "De baja", la etiqueta de estado pasa a "Activa", un mensaje dice que la baja se ha anulado y que sigue en su lote, y en Rebaño el animal aparece entre los activos sin recargar

#### Scenario: Explicación antes de anular con el lote archivado
- **WHEN** el usuario pulsa "Anular baja" en un animal cuyo lote está archivado
- **THEN** el diálogo explica que el animal volverá al rebaño como activo y que volverá sin lote porque su lote está archivado

#### Scenario: Cancelar
- **WHEN** el usuario pulsa "Anular baja" y después "Cancelar"
- **THEN** el diálogo se cierra y la baja sigue igual

#### Scenario: Lote archivado
- **WHEN** el usuario anula la baja de un animal cuyo lote está archivado
- **THEN** el animal queda activo y sin lote, y el mensaje de resultado dice que ha quedado sin lote porque su lote estaba archivado

#### Scenario: Error al anular
- **WHEN** el usuario confirma la anulación y no se puede conectar con el servidor
- **THEN** ve un aviso de error en el diálogo y la ficha sigue mostrando la baja

### Requirement: Dar de baja desde la ficha
Si el animal está activo, la pestaña Datos SHALL mostrar al final un botón "Dar de baja", con el color reservado para las acciones peligrosas, que abre la pantalla de baja con ese animal ya fijado. Si el animal está de baja, el botón MUST NOT mostrarse.

#### Scenario: Animal activo
- **WHEN** el usuario pulsa "Dar de baja" en la ficha de un animal activo
- **THEN** se abre la pantalla "Dar de baja" con ese animal fijado

#### Scenario: Animal de baja
- **WHEN** el usuario abre la ficha de un animal de baja
- **THEN** no aparece el botón "Dar de baja"

