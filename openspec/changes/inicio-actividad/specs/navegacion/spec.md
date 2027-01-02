## MODIFIED Requirements

### Requirement: Pantallas vacías preparadas
Las pantallas que aún no tienen contenido (la pestaña Alimentación del Almacén) SHALL mostrar su cabecera con el título de la sección y un mensaje de que el contenido llegará más adelante. Estas pantallas MUST NOT mostrar datos reales ni de ejemplo.

#### Scenario: Pestaña Alimentación vacía
- **WHEN** el usuario entra en la pestaña Alimentación del Almacén
- **THEN** ve el título "Almacén" y un mensaje indicando que la alimentación llegará más adelante

## ADDED Requirements

### Requirement: Subpantalla de Inicio
La sección Inicio SHALL tener, además de su pantalla principal (`/`), la dirección de toda la actividad (`/actividad`), con un enlace para volver a Inicio. Con la sesión iniciada, abrirla o recargarla MUST mostrar directamente su pantalla, y MUST aparecer "Inicio" destacado en la barra de navegación.

#### Scenario: Ver toda la actividad
- **WHEN** el usuario pulsa "Ver toda la actividad" en Inicio
- **THEN** se abre `/actividad` con "Inicio" destacado en la barra, y el botón atrás vuelve a Inicio

#### Scenario: Recargar la actividad
- **WHEN** el usuario con sesión está en `/actividad` y recarga la página
- **THEN** sigue viendo la actividad

#### Scenario: Otras secciones
- **WHEN** el usuario está en Rebaño, Almacén o Más
- **THEN** "Inicio" no aparece destacado en la barra
