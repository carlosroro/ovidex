## MODIFIED Requirements

### Requirement: Subpantallas del Rebaño
La sección Rebaño SHALL tener, además de la lista de animales (`/rebano`), las direcciones de la ficha de un animal (`/rebano/:id`), del alta (`/rebano/nuevo`), de la edición (`/rebano/:id/editar`), del recorrido de ovejas sin fotos (`/rebano/sin-fotos`), de la lista de lotes (`/rebano/lotes`), del alta de un lote (`/rebano/lotes/nuevo`), de la pantalla de un lote (`/rebano/lotes/:loteId`) y de su edición (`/rebano/lotes/:loteId/editar`). Con la sesión iniciada, abrir o recargar cualquiera de ellas MUST mostrar directamente su pantalla, y en todas MUST aparecer "Rebaño" destacado en la barra de navegación.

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
