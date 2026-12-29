## MODIFIED Requirements

### Requirement: Pantallas vacías preparadas
Las pantallas que aún no tienen contenido (Inicio y la pestaña Alimentación del Almacén) SHALL mostrar su cabecera con el título de la sección y un mensaje de que el contenido llegará más adelante. Estas pantallas MUST NOT mostrar datos reales ni de ejemplo.

#### Scenario: Pestaña Alimentación vacía
- **WHEN** el usuario entra en la pestaña Alimentación del Almacén
- **THEN** ve el título "Almacén" y un mensaje indicando que la alimentación llegará más adelante

## ADDED Requirements

### Requirement: Subpantallas del Almacén
La sección Almacén SHALL tener dos pestañas con su propia dirección, Material (`/almacen`) y Alimentación (`/almacen/alimentacion`), y las direcciones del alta de un material (`/almacen/material/nuevo`), de su ficha (`/almacen/material/:id`) y de su edición (`/almacen/material/:id/editar`). Con la sesión iniciada, abrir o recargar cualquiera de ellas MUST mostrar directamente su pantalla, y en todas MUST aparecer "Almacén" destacado en la barra de navegación. La pestaña actual MUST marcarse como página actual para los lectores de pantalla.

#### Scenario: Cambiar de pestaña
- **WHEN** el usuario está en Material y pulsa "Alimentación"
- **THEN** se abre `/almacen/alimentacion`, y el botón atrás vuelve a Material

#### Scenario: Recargar una ficha de material
- **WHEN** el usuario con sesión está en la ficha de un material y recarga la página
- **THEN** sigue viendo esa ficha y "Almacén" aparece destacado en la barra

#### Scenario: Alta de un material
- **WHEN** el usuario con sesión abre `/almacen/material/nuevo`
- **THEN** ve el formulario de alta, no la ficha de un material
