# pantallas-lotes Specification

## Purpose
Consultar y gestionar los lotes desde el móvil: lista de lotes con el número de ovejas y carneros de cada uno, pantalla de cada lote con sus animales, archivado y reactivación, y formulario para crearlos y editarlos.
## Requirements
### Requirement: Lista de lotes
La pestaña Lotes del Rebaño (`/rebano/lotes`) SHALL mostrar los lotes con un filtro Activos / Archivados (Activos por defecto) y un botón "Nuevo lote" que lleva al formulario de alta de lote. Cada lote MUST mostrarse como un enlace a su pantalla con su nombre, el número de ovejas (hembras) y de carneros (machos) activos que tiene según el censo ("12 ovejas · 1 carnero") y la etiqueta "Corderos" si en él se cuentan corderos. Los lotes MUST ordenarse por nombre. Con el filtro Activos, al final de la lista MUST aparecer una tarjeta "Sin lote" con el número de ovejas y carneros activos que no están en ningún lote, que lleva a la pestaña Animales filtrada por "Sin lote". El filtro MUST guardarse en la dirección.

#### Scenario: Ver los lotes activos
- **WHEN** el usuario entra en la pestaña Lotes
- **THEN** ve los lotes activos ordenados por nombre, cada uno con su número de ovejas y carneros, y no ve los archivados

#### Scenario: Ver los archivados
- **WHEN** el usuario elige "Archivados"
- **THEN** ve solo los lotes archivados y no aparece la tarjeta "Sin lote"

#### Scenario: Recuento sin bajas
- **WHEN** un lote tiene tres hembras activas, un macho activo y una hembra de baja
- **THEN** su tarjeta indica "3 ovejas · 1 carnero"

#### Scenario: Animales sin lote
- **WHEN** hay animales activos sin lote y el usuario pulsa la tarjeta "Sin lote"
- **THEN** se abre la pestaña Animales con el filtro de lote "Sin lote"

#### Scenario: Recuento al momento
- **WHEN** el usuario mueve dos ovejas del lote A al lote B y vuelve a la lista de lotes
- **THEN** los recuentos de A y B ya reflejan el cambio, sin recargar la página

### Requirement: Carga de la lista de lotes
La app SHALL obtener la lista completa de lotes (activos y archivados) una sola vez y conservarla mientras se navega, igual que el censo. Cada vez que se entra en una pantalla de lotes o en Rebaño, MUST volver a pedirse en segundo plano sin vaciar la lista. Un lote recién creado, editado, archivado o reactivado MUST aparecer con sus datos nuevos sin esperar a esa recarga. Los recuentos de animales MUST calcularse en el navegador a partir del censo ya cargado. Las pantallas MUST obtener los datos mediante funciones propias de la API de lotes, no llamando directamente al cliente de la API.

#### Scenario: Lote recién creado
- **WHEN** el usuario crea un lote y vuelve a la lista de lotes
- **THEN** el lote nuevo aparece en la lista

#### Scenario: Volver a la lista
- **WHEN** el usuario abre un lote desde la lista y vuelve
- **THEN** la lista aparece al momento, sin el mensaje de carga

### Requirement: Estados de la lista de lotes
La lista de lotes SHALL indicar mientras carga por primera vez, cuando no hay ningún lote (con el mensaje "Todavía no hay lotes" y un botón para crear uno), cuando no hay lotes archivados ("No hay lotes archivados") y cuando no se puede conectar con el servidor (con un botón "Reintentar"). Un error de conexión MUST NOT cerrar la sesión.

#### Scenario: Sin lotes
- **WHEN** no hay ningún lote y el usuario entra en la pestaña Lotes
- **THEN** ve "Todavía no hay lotes" y un botón para crear uno

#### Scenario: Sin conexión
- **WHEN** no se puede conectar con el servidor al cargar los lotes
- **THEN** ve un aviso de error con el botón "Reintentar" y sigue con la sesión iniciada

### Requirement: Pantalla de un lote
La pantalla de un lote (`/rebano/lotes/:loteId`) SHALL mostrar un enlace "Lotes" para volver a la lista, el nombre del lote como título, la etiqueta "Archivado" si lo está, la etiqueta "Se cuentan corderos" si es el caso, los recuentos de ovejas, carneros y total de animales activos, las notas si las hay y la lista de sus animales activos con las mismas tarjetas que la pestaña Animales (sin la etiqueta de lote). MUST tener los botones "Editar", "Mover animales" (que abre la pestaña Animales filtrada por ese lote) y "Archivar" o "Reactivar" según su estado. Al pie MUST mostrarse "Modificado por {nombre} · dd/mm/aaaa". Si el lote no tiene animales activos, MUST indicarse "Este lote no tiene animales".

#### Scenario: Ver un lote
- **WHEN** el usuario abre un lote activo con dos ovejas y un carnero
- **THEN** ve su nombre, los recuentos 2 ovejas, 1 carnero y 3 en total, y las tarjetas de los tres animales

#### Scenario: Abrir un animal del lote
- **WHEN** el usuario pulsa la tarjeta de un animal en la pantalla del lote
- **THEN** se abre la ficha de ese animal

#### Scenario: Mover animales
- **WHEN** el usuario pulsa "Mover animales"
- **THEN** se abre la pestaña Animales con el filtro de ese lote

#### Scenario: Lote vacío
- **WHEN** el usuario abre un lote sin animales activos
- **THEN** ve "Este lote no tiene animales" y los recuentos a cero

#### Scenario: Lote inexistente
- **WHEN** el usuario abre la dirección de un lote que no existe
- **THEN** ve "Este lote no existe" y un enlace a la lista de lotes

### Requirement: Archivar y reactivar desde la pantalla del lote
Si el lote activo tiene animales activos, el botón "Archivar" SHALL mostrarse desactivado con la explicación "Para archivarlo, saca antes sus animales". Si no tiene, al pulsarlo MUST pedirse confirmación en un diálogo con el nombre del lote y los botones "Archivar" y "Cancelar". Al archivar o reactivar correctamente, la pantalla MUST mostrar el nuevo estado sin recargar. Si el servidor rechaza la acción o no hay conexión, MUST mostrarse un aviso de error y el lote MUST seguir como estaba.

#### Scenario: Archivar con confirmación
- **WHEN** el usuario pulsa "Archivar" en un lote sin animales activos y confirma
- **THEN** el lote aparece con la etiqueta "Archivado" y el botón "Reactivar"

#### Scenario: Cancelar el archivado
- **WHEN** el usuario pulsa "Archivar" y después "Cancelar"
- **THEN** el diálogo se cierra y el lote sigue activo

#### Scenario: Lote con animales
- **WHEN** el usuario abre un lote con animales activos
- **THEN** el botón "Archivar" está desactivado y se ve "Para archivarlo, saca antes sus animales"

#### Scenario: Reactivar
- **WHEN** el usuario pulsa "Reactivar" en un lote archivado
- **THEN** el lote vuelve a mostrarse activo y aparece en la lista de lotes activos

### Requirement: Formulario de lote
La app SHALL tener un formulario para crear un lote (`/rebano/lotes/nuevo`, título "Nuevo lote") y para editarlo (`/rebano/lotes/:loteId/editar`, título "Editar lote") con los campos nombre (obligatorio), la casilla "Se cuentan corderos en este lote" y notas. Al pulsar "Guardar", MUST comprobar antes que el nombre no está vacío; en el alta MUST generar en el navegador un identificador UUID nuevo. Mientras se guarda, el botón MUST desactivarse y decir "Guardando…". Al guardar correctamente MUST abrirse la pantalla del lote y el botón atrás MUST NOT volver al formulario. Si la API rechaza los datos, MUST mostrarse cada mensaje en su campo y llevar el foco al primero con error; los errores de conexión y del servidor MUST mostrarse en un aviso conservando lo escrito, sin cerrar la sesión. "Cancelar" MUST volver a la pantalla de la que se venía sin guardar.

#### Scenario: Crear un lote
- **WHEN** el usuario escribe un nombre, marca "Se cuentan corderos en este lote" y pulsa "Guardar"
- **THEN** se crea el lote con un UUID generado en el navegador y se abre su pantalla

#### Scenario: Nombre vacío
- **WHEN** el usuario pulsa "Guardar" sin escribir el nombre
- **THEN** el campo Nombre muestra un error, recibe el foco y no se llama a la API

#### Scenario: Nombre repetido
- **WHEN** el usuario guarda un lote con el nombre de otro que ya existe
- **THEN** el campo Nombre muestra "Ya existe un lote con ese nombre" y recibe el foco

#### Scenario: Editar
- **WHEN** el usuario abre la edición de un lote, cambia las notas y guarda
- **THEN** se abre la pantalla del lote con las notas nuevas

