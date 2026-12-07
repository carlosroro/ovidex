## MODIFIED Requirements

### Requirement: Lista del rebaño
La pantalla Rebaño (`/rebano`) SHALL mostrar, en la pestaña Animales, la lista de animales del censo con el título "Rebaño", el número total de animales que cumplen la búsqueda y los filtros, y un botón "Alta" que lleva al formulario de alta. Cada animal MUST mostrarse como un enlace a su ficha con su nombre o número (o "Sin nombre"), su código oficial agrupado (`ES 0000 0000 0001`) con los últimos 4 dígitos resaltados, y etiquetas de sexo, de reproductor (si lo es), de edad (si se conoce), de baja (si lo está) y con el nombre de su lote (si tiene). Los animales activos a los que les falta alguna foto de identificación MUST llevar además una etiqueta de aviso: "Sin fotos" si les faltan las dos, "Falta cara" o "Falta costado" si les falta una. Los animales de baja MUST NOT llevar esta etiqueta.

#### Scenario: Ver la lista
- **WHEN** el usuario entra en Rebaño y hay animales activos
- **THEN** ve cada animal con su nombre o número, su código oficial agrupado y sus etiquetas, y el total de animales

#### Scenario: Etiqueta del lote
- **WHEN** un animal está en el lote "Lote de prueba A"
- **THEN** su tarjeta muestra la etiqueta "Lote de prueba A"

#### Scenario: Animal sin lote
- **WHEN** un animal no está en ningún lote
- **THEN** su tarjeta no muestra ninguna etiqueta de lote

#### Scenario: Abrir una ficha
- **WHEN** el usuario pulsa un animal de la lista
- **THEN** se abre la ficha de ese animal

#### Scenario: Ir al alta
- **WHEN** el usuario pulsa "Alta"
- **THEN** se abre el formulario de alta

#### Scenario: Animal sin ninguna foto
- **WHEN** un animal activo no tiene foto de cara ni de costado
- **THEN** su tarjeta muestra la etiqueta "Sin fotos"

#### Scenario: Animal sin foto de costado
- **WHEN** un animal activo tiene foto de cara pero no de costado
- **THEN** su tarjeta muestra la etiqueta "Falta costado"

#### Scenario: Animal con sus dos fotos
- **WHEN** un animal activo tiene foto de cara y de costado
- **THEN** su tarjeta no muestra ninguna etiqueta de fotos

#### Scenario: Animal de baja sin fotos
- **WHEN** un animal de baja no tiene fotos y se muestran las bajas
- **THEN** su tarjeta no muestra ninguna etiqueta de fotos

#### Scenario: Foto recién subida
- **WHEN** el usuario sube la foto de costado que le faltaba a un animal y vuelve a Rebaño
- **THEN** la tarjeta de ese animal ya no muestra la etiqueta, sin recargar la página

### Requirement: Filtros por sexo y estado
La pantalla Rebaño SHALL tener filtros de sexo (Todos, Hembras, Machos), de estado (Activas, Bajas, Todas) y de lote (descrito en su propio requisito). Por defecto MUST mostrarse Todos, Activas y todos los lotes. La búsqueda y los filtros MUST conservarse al volver a la lista desde una ficha con el botón atrás o al recargar la página.

#### Scenario: Filtro por defecto
- **WHEN** el usuario entra en Rebaño por primera vez
- **THEN** solo ve animales activos de los dos sexos y de todos los lotes

#### Scenario: Filtrar machos
- **WHEN** el usuario elige "Machos"
- **THEN** la lista muestra solo los machos activos

#### Scenario: Volver de una ficha
- **WHEN** el usuario busca `12`, elige "Hembras", elige un lote, abre una ficha y pulsa atrás
- **THEN** la lista sigue con la búsqueda `12`, el filtro "Hembras" y el lote elegido

## ADDED Requirements

### Requirement: Pestañas Animales y Lotes
La sección Rebaño SHALL mostrar bajo su cabecera dos pestañas, "Animales" (`/rebano`) y "Lotes" (`/rebano/lotes`), como enlaces de navegación con la pestaña actual destacada y marcada como página actual para los lectores de pantalla. Cada pestaña MUST tener su propia dirección, de modo que el botón atrás, recargar y abrir la dirección directamente muestren la pestaña correspondiente.

#### Scenario: Ir a Lotes
- **WHEN** el usuario está en Rebaño y pulsa la pestaña "Lotes"
- **THEN** ve la lista de lotes y "Lotes" aparece como pestaña actual

#### Scenario: Volver con el botón atrás
- **WHEN** el usuario pasa de Animales a Lotes y pulsa atrás
- **THEN** vuelve a la pestaña Animales

#### Scenario: Recargar en Lotes
- **WHEN** el usuario está en la pestaña Lotes y recarga la página
- **THEN** sigue viendo la pestaña Lotes

### Requirement: Filtro por lote
La pestaña Animales SHALL tener un desplegable "Lote" con las opciones "Todos los lotes" (por defecto), "Sin lote", los lotes activos ordenados por nombre y, si existen, los lotes archivados en un grupo "Archivados". El filtro MUST combinarse con la búsqueda y con el resto de filtros, MUST guardarse en la dirección como ellos y, si la dirección indica un lote que no existe, MUST tratarse como "Todos los lotes".

#### Scenario: Filtrar por un lote
- **WHEN** el usuario elige "Lote de prueba A" en el desplegable
- **THEN** la lista muestra solo los animales activos de ese lote y el total se actualiza

#### Scenario: Sin lote
- **WHEN** el usuario elige "Sin lote"
- **THEN** la lista muestra solo los animales activos que no están en ningún lote

#### Scenario: Lote y búsqueda juntos
- **WHEN** el usuario elige "Lote de prueba A" y escribe `47`
- **THEN** la lista muestra solo los animales de ese lote cuyo crotal termina en 47 o cuyo nombre contiene 47

#### Scenario: Lote desconocido en la dirección
- **WHEN** el usuario abre Rebaño con un lote en la dirección que no corresponde a ningún lote
- **THEN** la lista muestra los animales de todos los lotes

#### Scenario: Llegar desde la pantalla de un lote
- **WHEN** el usuario pulsa "Mover animales" en la pantalla de un lote
- **THEN** se abre la pestaña Animales con ese lote elegido en el desplegable
