# fotos-ficha Specification

## Purpose
Hacer y ver las fotos desde la ficha del animal: preparar cada foto en el móvil antes de subirla (tamaño, miniatura, sin metadatos), huecos de cara y costado, galería, visor a pantalla completa y borrado con confirmación.
## Requirements
### Requirement: Preparación de la foto antes de subirla
Antes de subir una foto, la app SHALL prepararla en el propio móvil: respetar la orientación con la que se hizo, reducirla a un máximo de 1920 píxeles en su lado mayor (sin ampliar las más pequeñas), generar una miniatura de un máximo de 480 píxeles en su lado mayor y exportar las dos en JPEG sin ningún metadato (incluida la ubicación GPS). La fecha en que se hizo la foto MUST leerse de sus metadatos antes de eliminarlos; si no la tiene, MUST usarse la fecha de modificación del archivo y, si tampoco la hay, la fecha y hora actuales. Si el navegador no puede leer la imagen, la app MUST mostrar "Este formato de imagen no se puede usar" y no subir nada.

#### Scenario: Reducir una foto grande
- **WHEN** el usuario elige una foto de 4000 × 3000 píxeles
- **THEN** se sube una foto de 1920 × 1440 píxeles y una miniatura de 480 × 360 píxeles

#### Scenario: Foto pequeña
- **WHEN** el usuario elige una foto de 1200 × 900 píxeles
- **THEN** se sube con 1200 × 900 píxeles, sin ampliarla

#### Scenario: Foto vertical
- **WHEN** el usuario elige una foto hecha con el móvil en vertical
- **THEN** la foto subida se ve en vertical, no girada

#### Scenario: Sin metadatos
- **WHEN** el usuario elige una foto con ubicación GPS en sus metadatos
- **THEN** la foto y la miniatura subidas no contienen metadatos

#### Scenario: Fecha de la foto
- **WHEN** el usuario elige una foto cuyos metadatos dicen que se hizo el 10/05/2026
- **THEN** la foto se sube con fecha 10/05/2026

#### Scenario: Formato no compatible
- **WHEN** el usuario elige un archivo que el navegador no puede leer como imagen
- **THEN** ve "Este formato de imagen no se puede usar" y no se sube nada

### Requirement: Hacer o elegir la foto
Al añadir una foto, la app SHALL ofrecer dos opciones: "Hacer foto", que abre la cámara trasera del móvil, y "Elegir del móvil", que abre las fotos guardadas en el móvil. En la galería, "Elegir del móvil" MUST permitir seleccionar varias fotos a la vez; en los huecos de cara y costado, una sola.

#### Scenario: Hacer foto
- **WHEN** el usuario pulsa el hueco vacío de la cara y elige "Hacer foto"
- **THEN** el móvil abre la cámara y, al hacer la foto, se sube como foto de cara

#### Scenario: Varias de la galería
- **WHEN** el usuario pulsa "+ Añadir foto" en la galería, elige "Elegir del móvil" y selecciona tres fotos
- **THEN** se suben las tres a la galería

### Requirement: Subida de las fotos
Las fotos SHALL subirse de una en una. Mientras se sube, MUST verse su vista previa con un indicador de que se está subiendo y, si hay varias, cuál se está subiendo de cuántas ("Subiendo 2 de 3"). Si una subida falla, MUST mostrarse un aviso con un botón "Reintentar" para esa foto sin perder las demás, y la sesión MUST NOT cerrarse por un fallo de conexión. Al terminar cada subida, la ficha MUST mostrar las fotos tal como han quedado en el servidor.

#### Scenario: Varias fotos
- **WHEN** el usuario elige tres fotos para la galería
- **THEN** ve las tres en la galería con su estado de subida, y al terminar quedan las tres como fotos normales

#### Scenario: Fallo de conexión
- **WHEN** falla la conexión al subir una foto
- **THEN** esa foto muestra un aviso con "Reintentar", las demás siguen subiéndose y la sesión sigue iniciada

#### Scenario: Reintentar
- **WHEN** el usuario pulsa "Reintentar" en una foto que falló y la conexión ha vuelto
- **THEN** la foto se sube y aparece en la galería

### Requirement: Huecos de cara y costado
La ficha SHALL mostrar dos huecos, "Cara" y "Costado". Un hueco sin foto MUST mostrar el texto "Sin foto" y, al pulsarlo, ofrecer hacer o elegir la foto. Un hueco con foto MUST mostrar su miniatura y, al pulsarla, abrir el visor en esa foto. Desde el visor, las fotos de cara y costado MUST poder sustituirse con el botón "Sustituir", y MUST NOT poder borrarse. Al sustituir una foto, la anterior MUST aparecer en la galería con su fecha original.

#### Scenario: Hueco vacío
- **WHEN** el usuario abre la ficha de un animal sin foto de costado
- **THEN** el hueco "Costado" muestra "Sin foto" y al pulsarlo se ofrecen "Hacer foto" y "Elegir del móvil"

#### Scenario: Hueco con foto
- **WHEN** el animal tiene foto de cara y el usuario la pulsa
- **THEN** se abre el visor con la foto de cara

#### Scenario: Sustituir
- **WHEN** el usuario pulsa "Sustituir" en el visor de la foto de cara del 10/05/2026 y hace una foto nueva
- **THEN** el hueco "Cara" muestra la nueva y la del 10/05/2026 aparece en la galería

#### Scenario: Sin botón de borrar
- **WHEN** el visor muestra la foto de cara o de costado
- **THEN** no hay botón "Borrar"

### Requirement: Galería de la ficha
La pestaña Datos de la ficha SHALL mostrar, después de los datos y antes de las notas, una sección con el título "Galería (n)", donde n es el número de fotos de la galería, un botón "+ Añadir foto" y una cuadrícula de miniaturas ordenadas de la más reciente a la más antigua según la fecha en que se hicieron. Si no hay fotos en la galería, MUST mostrarse "Todavía no hay fotos en la galería".

#### Scenario: Ver la galería
- **WHEN** el animal tiene tres fotos de galería
- **THEN** la ficha muestra "Galería (3)" y las tres miniaturas, la más reciente primero

#### Scenario: Galería vacía
- **WHEN** el animal no tiene fotos de galería
- **THEN** la ficha muestra "Galería (0)" y "Todavía no hay fotos en la galería"

### Requirement: Visor a pantalla completa
Al pulsar cualquier foto de la ficha, la app SHALL abrir un visor a pantalla completa con la foto en grande, su tipo, la fecha en que se hizo (`dd/mm/aaaa`) y el nombre de su autor. El visor MUST permitir pasar a la foto anterior y a la siguiente con botones, con las flechas del teclado y deslizando el dedo, en el orden cara, costado y galería, y MUST cerrarse con un botón "Cerrar" o con la tecla Escape, devolviendo el foco a la foto que se pulsó.

#### Scenario: Abrir una foto
- **WHEN** el usuario pulsa una miniatura de la galería subida por otro usuario el 15/11/2026
- **THEN** se abre el visor con esa foto, "15/11/2026" y el nombre de ese usuario

#### Scenario: Siguiente
- **WHEN** el visor muestra la foto de costado y el usuario pulsa "Siguiente"
- **THEN** se muestra la primera foto de la galería

#### Scenario: Cerrar con Escape
- **WHEN** el visor está abierto y el usuario pulsa Escape
- **THEN** el visor se cierra y el foco vuelve a la foto que se había pulsado

### Requirement: Borrar fotos de la galería con confirmación
En el visor, las fotos de la galería SHALL tener un botón "Borrar". Al pulsarlo, MUST pedirse confirmación dentro del propio visor con el texto "¿Borrar esta foto? No se puede deshacer." y los botones "Cancelar" y "Borrar". Solo al confirmar MUST borrarse la foto; después, el visor MUST mostrar la foto siguiente (o cerrarse si no quedan) y la galería MUST actualizarse. Si el borrado falla, MUST mostrarse un aviso de error y la foto MUST seguir en la galería.

#### Scenario: Confirmar el borrado
- **WHEN** el usuario pulsa "Borrar" en una foto de la galería y confirma
- **THEN** la foto desaparece de la galería y el contador baja en uno

#### Scenario: Cancelar
- **WHEN** el usuario pulsa "Borrar" y después "Cancelar"
- **THEN** la foto sigue en la galería y no se ha hecho ninguna petición de borrado

#### Scenario: Error al borrar
- **WHEN** el usuario confirma el borrado y no se puede conectar con el servidor
- **THEN** ve un aviso de error y la foto sigue en la galería

