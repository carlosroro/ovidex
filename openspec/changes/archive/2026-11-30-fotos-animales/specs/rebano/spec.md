## MODIFIED Requirements

### Requirement: Lista del rebaño
La pantalla Rebaño (`/rebano`) SHALL mostrar la lista de animales del censo con el título "Rebaño", el número total de animales que cumplen la búsqueda y los filtros, y un botón "Alta" que lleva al formulario de alta. Cada animal MUST mostrarse como un enlace a su ficha con su nombre o número (o "Sin nombre"), su código oficial agrupado (`ES 0000 0000 0001`) con los últimos 4 dígitos resaltados, y etiquetas de sexo, de reproductor (si lo es), de edad (si se conoce) y de baja (si lo está). Los animales activos a los que les falta alguna foto de identificación MUST llevar además una etiqueta de aviso: "Sin fotos" si les faltan las dos, "Falta cara" o "Falta costado" si les falta una. Los animales de baja MUST NOT llevar esta etiqueta.

#### Scenario: Ver la lista
- **WHEN** el usuario entra en Rebaño y hay animales activos
- **THEN** ve cada animal con su nombre o número, su código oficial agrupado y sus etiquetas, y el total de animales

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

## ADDED Requirements

### Requirement: Atajo "Ovejas sin fotos"
La pantalla Rebaño SHALL mostrar, junto a la cabecera, un botón "Ovejas sin fotos (n)", donde n es el número de animales activos a los que les falta alguna foto de identificación, que lleva al recorrido de ovejas sin fotos. El número MUST calcularse sobre todo el censo, sin tener en cuenta la búsqueda ni los filtros. Si a ningún animal activo le falta una foto, el botón MUST NOT mostrarse.

#### Scenario: Con fotos pendientes
- **WHEN** a cuatro animales activos les falta alguna foto y el usuario entra en Rebaño
- **THEN** ve el botón "Ovejas sin fotos (4)" y, al pulsarlo, se abre el recorrido

#### Scenario: Con un filtro aplicado
- **WHEN** a cuatro animales activos les falta alguna foto, uno de ellos macho, y el usuario elige "Hembras"
- **THEN** el botón sigue mostrando "Ovejas sin fotos (4)"

#### Scenario: Sin fotos pendientes
- **WHEN** todos los animales activos tienen foto de cara y de costado
- **THEN** no aparece el botón "Ovejas sin fotos"
