## MODIFIED Requirements

### Requirement: Ficha tipo DNI
La ficha de un animal (`/rebano/:id`) SHALL mostrar, en una tarjeta destacada: dos huecos para las fotos de cara y de costado (con la miniatura de la foto actual o, si no la hay, el texto "Sin foto", y con el funcionamiento descrito en la capacidad de fotos de la ficha), el tipo de animal, el nombre o número como encabezado principal (o los últimos 4 dígitos del crotal si no tiene), una etiqueta de estado ("Activa" o "Baja"), el código oficial agrupado (`ES 0000 0000 0001`) en un bloque destacado con el título "Código oficial", y etiquetas de sexo, edad (si se conoce), tipo de identificador electrónico y reproductor (si lo es). La ficha MUST verse correctamente en modo claro y oscuro.

#### Scenario: Ficha de una oveja
- **WHEN** el usuario abre la ficha de una hembra activa con nombre, fecha exacta y bolo ruminal
- **THEN** ve su nombre como título, la etiqueta "Activa", el código oficial agrupado y las etiquetas "Hembra", su edad en años y "Bolo ruminal"

#### Scenario: Animal sin nombre
- **WHEN** el usuario abre la ficha de un animal sin nombre ni número con código `ES000000000123`
- **THEN** el título es "…0123"

#### Scenario: Carnero reproductor
- **WHEN** el usuario abre la ficha de un macho marcado como reproductor
- **THEN** ve el tipo "Carnero reproductor" y la etiqueta "Reproductor"

#### Scenario: Edad desconocida
- **WHEN** el animal tiene la fecha de nacimiento desconocida
- **THEN** no aparece la etiqueta de edad

#### Scenario: Edad aproximada
- **WHEN** el animal tiene una fecha de nacimiento con precisión de mes o de año de hace unos 5 años
- **THEN** la etiqueta de edad es "≈ 5 años"

#### Scenario: Huecos de foto sin fotos
- **WHEN** el usuario abre la ficha de un animal sin fotos de identificación
- **THEN** ve los huecos "Cara" y "Costado" con el texto "Sin foto"

#### Scenario: Huecos de foto con fotos
- **WHEN** el usuario abre la ficha de un animal con foto de cara y de costado
- **THEN** los huecos "Cara" y "Costado" muestran sus miniaturas
