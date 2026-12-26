## MODIFIED Requirements

### Requirement: Menú de acciones del botón Registrar
El botón central "Registrar" SHALL abrir un menú que aparece desde la parte inferior con las acciones Conteo, Parto, Tratamiento, Alta, Baja, Foto y Compra de alimento, cada una con icono y texto. La acción "Conteo" MUST ser un enlace que cierra el menú y abre la pantalla de conteo de hoy, la acción "Alta" MUST ser un enlace que cierra el menú y abre el formulario de alta de un animal, y la acción "Baja" MUST ser un enlace que cierra el menú y abre la pantalla para dar de baja un animal eligiéndolo. Mientras el resto de acciones no estén implementadas, MUST indicarse que llegarán próximamente y pulsarlas MUST NOT tener ningún efecto.

#### Scenario: Abrir el menú
- **WHEN** el usuario pulsa el botón "Registrar"
- **THEN** aparece el menú con las siete acciones y el resto de la pantalla queda atenuado y bloqueado

#### Scenario: Acción Conteo
- **WHEN** el usuario pulsa la acción "Conteo"
- **THEN** el menú se cierra y se abre la pantalla de conteo de hoy

#### Scenario: Acción Alta
- **WHEN** el usuario pulsa la acción "Alta"
- **THEN** el menú se cierra y se abre el formulario de alta de un animal

#### Scenario: Acción Baja
- **WHEN** el usuario pulsa la acción "Baja"
- **THEN** el menú se cierra y se abre la pantalla "Dar de baja" con el campo para elegir el animal

#### Scenario: Acción aún no disponible
- **WHEN** el usuario pulsa la acción "Parto"
- **THEN** no ocurre nada y la acción se ve marcada como "Próximamente"

#### Scenario: Cerrar el menú
- **WHEN** el menú está abierto y el usuario pulsa "Cerrar", toca fuera del menú o pulsa la tecla Escape
- **THEN** el menú se cierra y el foco vuelve al botón "Registrar"

#### Scenario: Foco dentro del menú
- **WHEN** el menú está abierto y el usuario usa el tabulador
- **THEN** el foco se mueve solo entre los elementos del menú

### Requirement: Subpantallas del Rebaño
La sección Rebaño SHALL tener, además de la lista de animales (`/rebano`), las direcciones de la ficha de un animal (`/rebano/:id`), del alta (`/rebano/nuevo`), de la edición (`/rebano/:id/editar`), de la baja eligiendo el animal (`/rebano/baja`), de la baja de un animal (`/rebano/:id/baja`), de la corrección de su baja (`/rebano/:id/baja/editar`), del recorrido de ovejas sin fotos (`/rebano/sin-fotos`), de la lista de lotes (`/rebano/lotes`), del alta de un lote (`/rebano/lotes/nuevo`), de la pantalla de un lote (`/rebano/lotes/:loteId`), de su edición (`/rebano/lotes/:loteId/editar`), del conteo de hoy (`/rebano/conteo`), del historial de conteos (`/rebano/conteo/historial`) y del detalle de un día (`/rebano/conteo/historial/:fecha`). Con la sesión iniciada, abrir o recargar cualquiera de ellas MUST mostrar directamente su pantalla, y en todas MUST aparecer "Rebaño" destacado en la barra de navegación.

#### Scenario: Recargar una ficha
- **WHEN** el usuario con sesión está en la ficha de un animal y recarga la página
- **THEN** sigue viendo la ficha de ese animal

#### Scenario: Sección actual en la ficha
- **WHEN** el usuario está en la ficha, el alta o la edición de un animal
- **THEN** "Rebaño" aparece destacado en la barra

#### Scenario: Recorrido de ovejas sin fotos
- **WHEN** el usuario con sesión abre `/rebano/sin-fotos`
- **THEN** ve el recorrido de ovejas sin fotos, no la ficha de un animal, y "Rebaño" aparece destacado en la barra

#### Scenario: Lista de lotes
- **WHEN** el usuario con sesión abre `/rebano/lotes`
- **THEN** ve la lista de lotes, no la ficha de un animal, y "Rebaño" aparece destacado en la barra

#### Scenario: Recargar la pantalla de un lote
- **WHEN** el usuario con sesión está en la pantalla de un lote y recarga la página
- **THEN** sigue viendo la pantalla de ese lote

#### Scenario: Pantalla de baja
- **WHEN** el usuario con sesión abre `/rebano/baja`
- **THEN** ve la pantalla "Dar de baja", no la ficha de un animal, y "Rebaño" aparece destacado en la barra

#### Scenario: Recargar la corrección de una baja
- **WHEN** el usuario con sesión está corrigiendo la baja de un animal y recarga la página
- **THEN** sigue viendo la pantalla "Corregir baja" de ese animal

#### Scenario: Pantalla de conteo
- **WHEN** el usuario con sesión abre `/rebano/conteo`
- **THEN** ve la pantalla de conteo, no la ficha de un animal, y "Rebaño" aparece destacado en la barra

#### Scenario: Recargar un día del historial
- **WHEN** el usuario con sesión está en el detalle de un día del historial y recarga la página
- **THEN** sigue viendo el detalle de ese día
