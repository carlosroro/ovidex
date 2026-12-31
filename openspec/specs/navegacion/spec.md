# navegacion Specification

## Purpose
Permitir moverse entre las secciones principales de la app con rutas propias, una barra de navegación inferior y un menú de acciones frecuentes, con el conteo, el alta y la baja ya disponibles; la sección Almacén se divide en Material y Alimentación (todavía sin contenido), y la sección Más reúne la carga del censo desde una hoja de cálculo, los ajustes y el estado de la conexión.
## Requirements
### Requirement: Rutas de las secciones principales
La app SHALL tener una dirección (ruta) propia para cada sección principal: Inicio (`/`), Rebaño (`/rebano`), Almacén (`/almacen`) y Más (`/mas`). Con la sesión iniciada, abrir o recargar cualquiera de esas direcciones MUST mostrar directamente su pantalla. Sin sesión, MUST llevar antes al login.

#### Scenario: Abrir la app
- **WHEN** el usuario con sesión abre la app en la dirección raíz
- **THEN** se muestra la pantalla de Inicio

#### Scenario: Recargar una sección
- **WHEN** el usuario con sesión está en Almacén y recarga la página
- **THEN** sigue viendo la pantalla de Almacén

#### Scenario: Botón atrás
- **WHEN** el usuario va de Inicio a Rebaño y pulsa el botón atrás del navegador o del móvil
- **THEN** vuelve a la pantalla de Inicio

#### Scenario: Abrir una sección sin sesión
- **WHEN** el usuario sin sesión abre la dirección de una sección
- **THEN** se muestra el login y, tras entrar, la sección que había abierto

### Requirement: Pantallas vacías preparadas
Las pantallas que aún no tienen contenido (Inicio y la pestaña Alimentación del Almacén) SHALL mostrar su cabecera con el título de la sección y un mensaje de que el contenido llegará más adelante. Estas pantallas MUST NOT mostrar datos reales ni de ejemplo.

#### Scenario: Pestaña Alimentación vacía
- **WHEN** el usuario entra en la pestaña Alimentación del Almacén
- **THEN** ve el título "Almacén" y un mensaje indicando que la alimentación llegará más adelante

### Requirement: Barra de navegación inferior
La app SHALL mostrar en todas las pantallas, excepto en la de login, una barra de navegación fija en la parte inferior con, en este orden: Inicio, Rebaño, el botón central "Registrar", Almacén y Más. Cada sección MUST ser un enlace con icono y texto, y la sección actual MUST destacarse visualmente y marcarse como página actual para los lectores de pantalla.

#### Scenario: Ir a una sección
- **WHEN** el usuario pulsa "Almacén" en la barra inferior
- **THEN** se muestra la pantalla de Almacén y "Almacén" aparece destacado en la barra

#### Scenario: Sección actual en subpantallas
- **WHEN** el usuario está en una subpantalla de Más (por ejemplo, Ajustes)
- **THEN** "Más" aparece destacado en la barra

#### Scenario: Zona segura del móvil
- **WHEN** la app se usa en un móvil con barra de gestos en la parte inferior
- **THEN** la barra de navegación no queda tapada por ella

#### Scenario: El contenido no queda oculto
- **WHEN** una pantalla tiene contenido hasta el final
- **THEN** el último elemento se puede ver por completo sin quedar debajo de la barra

#### Scenario: Sin barra en el login
- **WHEN** se muestra la pantalla de login
- **THEN** no aparece la barra de navegación inferior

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

### Requirement: Ruta no encontrada
La app SHALL mostrar una pantalla de "página no encontrada" cuando la dirección no corresponda a ninguna pantalla, con un enlace para ir a Inicio.

#### Scenario: Dirección desconocida
- **WHEN** el usuario abre una dirección que no existe
- **THEN** ve un mensaje de página no encontrada y un enlace a Inicio, con la barra de navegación visible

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

