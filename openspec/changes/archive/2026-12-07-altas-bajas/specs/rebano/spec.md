## MODIFIED Requirements

### Requirement: Lista del rebaño
La pantalla Rebaño (`/rebano`) SHALL mostrar, en la pestaña Animales, la lista de animales del censo con el título "Rebaño", el número total de animales que cumplen la búsqueda y los filtros, y un botón "Alta" que lleva al formulario de alta. Cada animal MUST mostrarse como un enlace a su ficha con su nombre o número (o "Sin nombre"), su código oficial agrupado (`ES 0000 0000 0001`) con los últimos 4 dígitos resaltados, y etiquetas de sexo, de reproductor (si lo es), de edad (si se conoce), de baja con su motivo ("Baja: venta", "Baja: muerte" o "Baja: sacrificio", si lo está) y con el nombre de su lote (si tiene). Los animales activos a los que les falta alguna foto de identificación MUST llevar además una etiqueta de aviso: "Sin fotos" si les faltan las dos, "Falta cara" o "Falta costado" si les falta una. Los animales de baja MUST NOT llevar esta etiqueta.

#### Scenario: Ver la lista
- **WHEN** el usuario entra en Rebaño y hay animales activos
- **THEN** ve cada animal con su nombre o número, su código oficial agrupado y sus etiquetas, y el total de animales

#### Scenario: Etiqueta del lote
- **WHEN** un animal está en el lote "Lote de prueba A"
- **THEN** su tarjeta muestra la etiqueta "Lote de prueba A"

#### Scenario: Animal sin lote
- **WHEN** un animal no está en ningún lote
- **THEN** su tarjeta no muestra ninguna etiqueta de lote

#### Scenario: Etiqueta de baja con el motivo
- **WHEN** se muestran las bajas y un animal está de baja por venta
- **THEN** su tarjeta muestra la etiqueta "Baja: venta"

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
