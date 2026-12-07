# mover-animales Specification

## Purpose
Mover varios animales de lote a la vez desde el móvil: elegirlos en la lista del rebaño con el modo Seleccionar y aplicar el cambio en una sola operación, que se hace entera o no se hace.
## Requirements
### Requirement: Modo Seleccionar
La pestaña Animales del Rebaño SHALL tener un botón "Seleccionar" que activa un modo en el que cada tarjeta deja de abrir la ficha y pasa a ser una casilla que ocupa toda la tarjeta, con una marca de selección visible y el fondo destacado cuando está marcada. Los animales de baja MUST mostrarse desactivados y MUST NOT poder marcarse. Las casillas MUST poder usarse con lector de pantalla (nombre accesible con el nombre o número y el código del animal). Mientras el modo está activo, MUST mostrarse una barra fija encima de la navegación inferior con el número de animales seleccionados (anunciado al lector de pantalla), el botón "Mover a lote" (desactivado si no hay ninguno) y el botón "Cancelar", que sale del modo y vacía la selección.

#### Scenario: Activar el modo
- **WHEN** el usuario pulsa "Seleccionar"
- **THEN** las tarjetas pasan a ser casillas y aparece la barra con "0 seleccionados"

#### Scenario: Marcar animales
- **WHEN** el usuario toca dos tarjetas de animales activos
- **THEN** las dos aparecen marcadas y la barra indica "2 seleccionados"

#### Scenario: Desmarcar
- **WHEN** el usuario toca una tarjeta ya marcada
- **THEN** se desmarca y el contador baja en uno

#### Scenario: Animal de baja
- **WHEN** el filtro de estado muestra las bajas y el usuario toca un animal de baja
- **THEN** no se marca

#### Scenario: Tocar una tarjeta no abre la ficha
- **WHEN** el modo está activo y el usuario toca una tarjeta
- **THEN** no se abre la ficha del animal

#### Scenario: Cancelar
- **WHEN** hay animales marcados y el usuario pulsa "Cancelar"
- **THEN** se sale del modo, las tarjetas vuelven a abrir la ficha y la selección se vacía

### Requirement: Seleccionar todos y conservar la selección
En el modo Seleccionar, SHALL mostrarse "Seleccionar todos (n)", donde n es el número de animales activos que cumplen la búsqueda y los filtros (también los que aún no se han pintado por el tramo de "Ver más"), y "Quitar selección" cuando hay alguno marcado. La selección MUST conservarse al cambiar la búsqueda o los filtros, y el contador MUST incluir los animales marcados que ya no se ven.

#### Scenario: Seleccionar todos
- **WHEN** hay 150 animales activos en el filtro y el usuario pulsa "Seleccionar todos (150)"
- **THEN** la barra indica "150 seleccionados" aunque solo se vean 100 tarjetas

#### Scenario: Buscar y seguir marcando
- **WHEN** el usuario busca `47`, marca el resultado, busca `52` y marca el resultado
- **THEN** la barra indica "2 seleccionados"

#### Scenario: Quitar selección
- **WHEN** hay animales marcados y el usuario pulsa "Quitar selección"
- **THEN** la barra indica "0 seleccionados" y sigue en el modo Seleccionar

### Requirement: Mover los seleccionados a un lote
Al pulsar "Mover a lote", SHALL abrirse desde la parte inferior de la pantalla una lista con los lotes activos ordenados por nombre y la opción "Sacar de su lote", como opciones grandes de una sola elección, y un botón "Mover n animales" (o "Sacar n animales de su lote") que solo se activa al elegir una opción. Al pulsarlo, MUST enviarse una sola operación con un identificador UUID generado en el navegador; mientras se envía, el botón MUST desactivarse y decir "Moviendo…". Al terminar correctamente, la lista se cierra, se sale del modo Seleccionar, el censo en memoria se actualiza con los animales devueltos sin descargarlo entero y MUST mostrarse un aviso con el resultado ("n animales movidos a {lote}" o "n animales sacados de su lote"). Si la operación falla, MUST mostrarse un aviso de error en la propia lista, MUST NOT cambiar ningún animal y la selección MUST conservarse para reintentar, sin cerrar la sesión.

#### Scenario: Mover a un lote
- **WHEN** el usuario tiene tres animales seleccionados, pulsa "Mover a lote", elige "Lote de prueba A" y pulsa "Mover 3 animales"
- **THEN** se ve el aviso "3 animales movidos a Lote de prueba A", se sale del modo y las tarjetas de los tres muestran ese lote

#### Scenario: Sacar de su lote
- **WHEN** el usuario elige "Sacar de su lote" y confirma con dos animales seleccionados
- **THEN** se ve el aviso "2 animales sacados de su lote" y los dos quedan sin lote

#### Scenario: Algunos ya estaban en el lote
- **WHEN** el usuario mueve tres animales al lote A y uno ya estaba en él
- **THEN** el aviso indica "2 animales movidos a Lote A"

#### Scenario: Sin elegir destino
- **WHEN** el usuario abre la lista de lotes sin elegir ninguna opción
- **THEN** el botón para mover está desactivado

#### Scenario: Filtro por lote tras mover
- **WHEN** la lista está filtrada por el lote A, el usuario mueve dos de sus animales al lote B
- **THEN** esos dos animales dejan de aparecer en la lista filtrada

#### Scenario: Error al mover
- **WHEN** el usuario confirma el movimiento y no se puede conectar con el servidor
- **THEN** ve un aviso de error en la lista, los animales siguen seleccionados y ninguno ha cambiado de lote

#### Scenario: Lote archivado por otra persona
- **WHEN** otra persona ha archivado el lote elegido y el usuario confirma el movimiento
- **THEN** ve el aviso "No se puede asignar un animal a un lote archivado" y la selección se conserva

