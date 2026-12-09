## MODIFIED Requirements

### Requirement: Sección Más
La pantalla Más SHALL mostrar con qué usuario se ha iniciado sesión, una lista de enlaces a sus subpantallas, Cargar desde Excel (`/mas/carga`), Ajustes (`/mas/ajustes`) y Estado de la conexión (`/mas/estado`), y un botón "Cerrar sesión". Cada subpantalla MUST tener un enlace para volver a Más. Con la sesión iniciada, abrir o recargar cualquiera de las subpantallas MUST mostrar directamente su pantalla, y en todas MUST aparecer "Más" destacado en la barra de navegación.

#### Scenario: Ir a Ajustes
- **WHEN** el usuario pulsa "Ajustes" en la pantalla Más
- **THEN** se muestra la pantalla de Ajustes con un enlace para volver a Más

#### Scenario: Ir a la carga desde Excel
- **WHEN** el usuario pulsa "Cargar desde Excel" en la pantalla Más
- **THEN** se muestra la pantalla de carga con un enlace para volver a Más y "Más" destacado en la barra

#### Scenario: Recargar la pantalla de carga
- **WHEN** el usuario con sesión está en `/mas/carga` y recarga la página
- **THEN** sigue viendo la pantalla de carga

#### Scenario: Selector de apariencia en Ajustes
- **WHEN** el usuario está en Ajustes
- **THEN** ve el selector de apariencia con las opciones Automático, Claro y Oscuro, con la opción actual marcada

#### Scenario: Usuario actual
- **WHEN** el usuario entra en Más
- **THEN** ve el nombre y el usuario con los que ha iniciado sesión

#### Scenario: Cerrar sesión
- **WHEN** el usuario pulsa "Cerrar sesión"
- **THEN** se cierra la sesión en el servidor y se muestra el login

#### Scenario: Error al cerrar sesión
- **WHEN** el usuario pulsa "Cerrar sesión" y no se puede conectar con el servidor
- **THEN** se muestra un aviso de error y la sesión sigue abierta
