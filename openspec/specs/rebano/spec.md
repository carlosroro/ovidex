# rebano Specification

## Purpose
Consultar el censo desde el móvil: lista completa del rebaño con buscador por los últimos dígitos del crotal y por nombre, filtros por sexo, estado y lote, y pestañas para pasar de los animales a los lotes.
## Requirements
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

### Requirement: Buscador por crotal y por nombre
La pantalla Rebaño SHALL tener un campo de búsqueda con etiqueta accesible que abre por defecto el teclado numérico del móvil y que tiene un botón para cambiar al teclado de letras y volver al numérico. La lista MUST filtrarse en el propio navegador a medida que se escribe, sin botón de buscar y sin esperar al servidor. Si el texto contiene solo dígitos (ignorando espacios), MUST mostrar los animales cuyo código oficial termina en esos dígitos o cuyo nombre o número los contiene. Si contiene otros caracteres, MUST mostrar los animales cuyo nombre o número contiene el texto, sin distinguir mayúsculas ni tildes, o cuyo código oficial contiene el texto sin espacios y en mayúsculas.

#### Scenario: Buscar por los últimos dígitos
- **WHEN** existen `ES000000000047` y `ES000000004712` y el usuario escribe `47` en el buscador
- **THEN** la lista muestra `ES000000000047` y no `ES000000004712`

#### Scenario: Dígitos en el nombre
- **WHEN** existe un animal con el número "Nº 47" y el usuario escribe `47`
- **THEN** ese animal aparece en la lista

#### Scenario: Buscar un crotal completo
- **WHEN** el usuario cambia al teclado de letras y escribe `ES 0000 0000 0001`
- **THEN** la lista muestra el animal con código `ES000000000001`

#### Scenario: Resultados al momento
- **WHEN** la lista ya se ha cargado y el usuario escribe en el buscador
- **THEN** los resultados cambian al momento sin hacer ninguna petición al servidor

#### Scenario: Teclado numérico por defecto
- **WHEN** el usuario toca el buscador
- **THEN** el móvil muestra el teclado numérico

#### Scenario: Cambiar a teclado de letras
- **WHEN** el usuario pulsa el botón para usar el teclado de letras y escribe `siete`
- **THEN** el campo acepta letras y la lista muestra el animal llamado "Prueba Siete"

#### Scenario: Borrar la búsqueda
- **WHEN** hay texto en el buscador y el usuario pulsa el botón de borrar
- **THEN** el campo se vacía y la lista vuelve a mostrar todos los animales según los filtros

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

### Requirement: Carga del censo completo
La pantalla Rebaño SHALL obtener el censo completo una sola vez y conservarlo mientras se navega por la app, de modo que al volver a Rebaño la lista se muestre al momento. Cada vez que se entra en Rebaño, MUST volver a pedirse en segundo plano para recoger los cambios hechos desde otro móvil, sin vaciar la lista mientras tanto. Un animal recién creado o editado MUST aparecer en la lista con sus datos nuevos sin esperar a esa recarga.

#### Scenario: Volver a la lista
- **WHEN** el usuario abre una ficha desde Rebaño y vuelve
- **THEN** la lista aparece al momento, sin el mensaje de carga

#### Scenario: Animal recién creado
- **WHEN** el usuario da de alta un animal y después vuelve a Rebaño
- **THEN** el animal nuevo aparece en la lista

### Requirement: Mostrar la lista por tramos
De los animales que cumplen la búsqueda y los filtros, la lista SHALL pintar al principio los primeros 100 y, si hay más, un botón "Ver más" que pinta otros 100 al final sin perder los ya mostrados. Al cambiar la búsqueda o los filtros, MUST volver a mostrar solo los primeros 100. El total indicado en la cabecera MUST ser siempre el de todos los resultados, no solo los pintados.

#### Scenario: Más de 100 resultados
- **WHEN** hay 150 animales activos y el usuario pulsa "Ver más"
- **THEN** la lista muestra los 150 y la cabecera indica 150 animales

### Requirement: Estados de la lista
La pantalla Rebaño SHALL indicar mientras carga el censo por primera vez, cuando el censo está vacío (con un botón para dar de alta), cuando ningún animal coincide con la búsqueda o los filtros, y cuando no se puede conectar con el servidor (con un botón "Reintentar"). Un error de conexión MUST NOT cerrar la sesión.

#### Scenario: Censo vacío
- **WHEN** no hay ningún animal y el usuario entra en Rebaño sin buscar
- **THEN** ve el mensaje "Todavía no hay animales" y un botón para dar de alta

#### Scenario: Sin resultados
- **WHEN** el usuario busca unos dígitos que no coinciden con ningún animal
- **THEN** ve el mensaje "Ningún animal coincide con la búsqueda"

#### Scenario: Sin conexión
- **WHEN** no se puede conectar con el servidor al cargar la lista
- **THEN** ve un aviso de error con el botón "Reintentar" y sigue con la sesión iniciada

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

