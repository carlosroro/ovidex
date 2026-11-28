## MODIFIED Requirements

### Requirement: Subpantallas del Rebaño
La sección Rebaño SHALL tener, además de la lista (`/rebano`), las direcciones de la ficha de un animal (`/rebano/:id`), del alta (`/rebano/nuevo`), de la edición (`/rebano/:id/editar`) y del recorrido de ovejas sin fotos (`/rebano/sin-fotos`). Con la sesión iniciada, abrir o recargar cualquiera de ellas MUST mostrar directamente su pantalla, y en todas MUST aparecer "Rebaño" destacado en la barra de navegación.

#### Scenario: Recargar una ficha
- **WHEN** el usuario con sesión está en la ficha de un animal y recarga la página
- **THEN** sigue viendo la ficha de ese animal

#### Scenario: Sección actual en la ficha
- **WHEN** el usuario está en la ficha, el alta o la edición de un animal
- **THEN** "Rebaño" aparece destacado en la barra

#### Scenario: Recorrido de ovejas sin fotos
- **WHEN** el usuario con sesión abre `/rebano/sin-fotos`
- **THEN** ve el recorrido de ovejas sin fotos, no la ficha de un animal, y "Rebaño" aparece destacado en la barra
