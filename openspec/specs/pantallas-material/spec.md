# pantallas-material Specification

## Purpose
Consultar y gestionar el inventario de material desde el móvil: lista con buscador, filtros y valor de lo que se ve, ficha de cada material con sus fotos y su historial contado con palabras, archivado y reactivación, y formulario para crearlo y editarlo con el precio por unidad o por el total, sin perder lo escrito ni duplicar si falla la conexión y avisando de los cambios que no se aplican.
## Requirements
### Requirement: Lista de material
La pestaña Material del Almacén (`/almacen`) SHALL mostrar los materiales no archivados ordenados por nombre y un botón "Nuevo material". Cada material MUST ser un enlace a su ficha con la miniatura de su foto principal (o un icono si no tiene fotos), su nombre, su categoría, su cantidad, su ubicación si la tiene, su valor total o "Sin precio", y una etiqueta de aviso si su estado es "Para reparar".

#### Scenario: Ver la lista
- **WHEN** el usuario entra en Almacén
- **THEN** ve los materiales no archivados ordenados por nombre y no ve los archivados

#### Scenario: Abrir una ficha
- **WHEN** el usuario pulsa un material
- **THEN** se abre su ficha

### Requirement: Búsqueda y filtros del material
La lista SHALL poder buscarse por nombre, sin distinguir mayúsculas ni tildes, y filtrarse por categoría, ubicación, estado y si están archivados. La búsqueda y los filtros MUST combinarse, aplicarse en el navegador sobre la lista completa y guardarse en la dirección. Las categorías y los estados MUST ser los que ofrece la API, y las ubicaciones, las que tienen los materiales, sin repetir las que solo se diferencian en mayúsculas o tildes. Un valor desconocido en la dirección MUST tratarse como si no hubiera filtro.

#### Scenario: Combinar filtros
- **WHEN** el usuario elige la categoría "Comederos" y la ubicación "Nave de prueba 1"
- **THEN** ve solo los comederos de esa ubicación

#### Scenario: Volver de una ficha
- **WHEN** el usuario filtra la lista, abre un material y vuelve atrás
- **THEN** la lista conserva la búsqueda y los filtros

#### Scenario: Categoría nueva en la API
- **WHEN** la API devuelve una categoría que antes no existía
- **THEN** aparece en el filtro y en el formulario sin cambiar el frontend

#### Scenario: Sin resultados
- **WHEN** ningún material cumple la búsqueda y los filtros
- **THEN** ve "Ningún material coincide" y un botón para quitar los filtros

### Requirement: Valor del inventario
La lista SHALL mostrar un valor total y, en un apartado desplegable, el valor de cada categoría que tenga materiales entre los que se cuentan. Sin búsqueda ni filtros, MUST calcularse con todos los materiales no archivados y llevar la etiqueta "Valor del inventario". Con una búsqueda o algún filtro, MUST calcularse solo con los materiales que se ven, tanto el total como las categorías, y llevar la etiqueta "Valor de lo mostrado". Los materiales archivados MUST NOT contar nunca en el valor: al ver los archivados, en lugar del importe MUST mostrarse "Los archivados no cuentan en el valor". Los materiales sin precio MUST NOT sumar como cero sin avisar: MUST indicarse cuántos hay. El total de una categoría MUST ser la suma de los valores que se muestran en sus materiales, y el total general, la suma de los de las categorías.

#### Scenario: Valor por categoría
- **WHEN** hay dos comederos, uno con valor de 100,00 € y otro de 50,50 €, y un bebedero de 20,00 €
- **THEN** se ve un total de 170,50 €, con 150,50 € en Comederos y 20,00 € en Bebederos

#### Scenario: Materiales sin precio
- **WHEN** en Herramientas hay un material de 10,00 € y dos sin precio
- **THEN** Herramientas muestra 10,00 € y "2 sin precio"

#### Scenario: Archivados fuera del valor
- **WHEN** el usuario archiva un material de 50,00 € y vuelve a la lista
- **THEN** el total baja en 50,00 € sin recargar la página

#### Scenario: Con un filtro puesto
- **WHEN** hay comederos por 150,50 € y un bebedero de 20,00 €, y el usuario filtra por la categoría Bebederos
- **THEN** ve "Valor de lo mostrado" con 20,00 €

#### Scenario: Con una búsqueda
- **WHEN** el usuario busca por nombre y solo se ve un material de 50,50 €
- **THEN** ve "Valor de lo mostrado" con 50,50 €

#### Scenario: Quitar los filtros
- **WHEN** el usuario quita la búsqueda y los filtros
- **THEN** vuelve a ver "Valor del inventario" con el valor de todos los no archivados

#### Scenario: Viendo los archivados
- **WHEN** el usuario elige ver los archivados
- **THEN** ve "Los archivados no cuentan en el valor" y ningún importe total

### Requirement: Importes en formato español
Todos los importes SHALL mostrarse con coma decimal, dos decimales, punto de millares también en las cantidades de cuatro cifras, y el símbolo € al final. Los cálculos MUST ser exactos, sin coma flotante, y redondearse solo al final, al céntimo más cercano y con el medio céntimo hacia arriba. El valor de un material MUST calcularse con el precio guardado, no con el que se muestra redondeado. Si el precio por unidad tiene más de dos decimales, MUST mostrarse redondeado y precedido de "≈".

#### Scenario: Cuatro cifras
- **WHEN** un material vale 1234,5 €
- **THEN** se muestra "1.234,50 €"

#### Scenario: Total que no divide exacto
- **WHEN** el usuario guarda 3 unidades por un total de 100 €
- **THEN** la ficha muestra "≈ 33,33 € por unidad" y un valor total de "100,00 €"

#### Scenario: Cambiar después la cantidad
- **WHEN** ese material pasa de 3 a 2 unidades
- **THEN** la ficha muestra "≈ 33,33 € por unidad" y un valor total de "66,67 €"

#### Scenario: El total siempre vuelve
- **WHEN** se guarda cualquier total con céntimos y cualquier cantidad de 1 a 9999
- **THEN** el valor total que se muestra es exactamente el que se escribió

### Requirement: Ficha de un material
La ficha (`/almacen/material/:id`) SHALL mostrar un enlace para volver al Almacén, el nombre como título, la etiqueta "Archivado" si lo está, la foto principal, la categoría, la cantidad, la ubicación, el estado, la fecha de compra según su precisión, el precio por unidad, el valor total, las notas, la galería y el historial. MUST tener los botones "Editar" y "Archivar" o "Reactivar". Al pie MUST mostrarse "Modificado por {nombre} · dd/mm/aaaa". Los datos opcionales vacíos MUST indicarse con un texto, no dejarse en blanco.

#### Scenario: Ver una ficha
- **WHEN** el usuario abre un material con todos sus datos
- **THEN** ve los datos, el precio por unidad, el valor total, la galería y el historial

#### Scenario: Material inexistente
- **WHEN** el usuario abre la dirección de un material que no existe
- **THEN** ve "Este material no existe" y un enlace al Almacén

### Requirement: Archivar y reactivar desde la ficha
Al pulsar "Archivar", la app SHALL pedir confirmación en un diálogo con el nombre del material, explicando que dejará de contar en el inventario y que se puede reactivar. "Reactivar" MUST NOT pedir confirmación. Al terminar, la ficha y la lista MUST reflejar el cambio sin recargar. Si falla, MUST mostrarse un aviso de error y el material MUST seguir como estaba.

#### Scenario: Archivar
- **WHEN** el usuario pulsa "Archivar" y confirma
- **THEN** la ficha muestra "Archivado" y el material deja de aparecer en la lista por defecto

#### Scenario: Cancelar
- **WHEN** el usuario pulsa "Archivar" y después "Cancelar"
- **THEN** el material no cambia y no se hace ninguna petición

#### Scenario: Sin conexión
- **WHEN** el usuario confirma y no se puede conectar con el servidor
- **THEN** ve un aviso de error, el material sigue sin archivar y la sesión sigue iniciada

### Requirement: Galería y foto principal en la ficha
La ficha SHALL tener una galería con el mismo funcionamiento que la de los animales: hacer o elegir varias fotos, prepararlas en el móvil, subirlas de una en una con "Reintentar" si fallan, verlas a pantalla completa y borrarlas con confirmación. Ninguna foto MUST subirse con los metadatos ni la ubicación GPS del archivo original. En el visor, cada foto MUST poder marcarse como principal con "Usar como principal", salvo la que ya lo es, que MUST indicarlo. Al borrar una foto que otra persona ya había borrado, MUST tratarse como borrada, sin error.

#### Scenario: Añadir la primera foto
- **WHEN** el usuario añade una foto a un material sin fotos
- **THEN** aparece en la galería y como foto principal, también en la lista

#### Scenario: Foto con ubicación GPS
- **WHEN** el usuario añade una foto cuyo archivo lleva metadatos EXIF con GPS
- **THEN** ni la foto ni la miniatura que se envían los contienen

#### Scenario: Cambiar la principal
- **WHEN** el usuario abre otra foto y pulsa "Usar como principal"
- **THEN** esa foto pasa a ser la principal en la ficha y en la lista

#### Scenario: Borrar una foto
- **WHEN** el usuario borra una foto y confirma
- **THEN** desaparece de la galería y el historial lo indica

### Requirement: Historial en la ficha
La ficha SHALL mostrar el historial del material, de lo más reciente a lo más antiguo, con el autor, la fecha y la hora del móvil en que se hizo, y lo que cambió escrito con palabras ("Cantidad: de 10 a 8"). MUST mostrar las 10 operaciones más recientes y un botón "Ver todo" si hay más. Los cambios no aplicados MUST distinguirse con la etiqueta "No aplicado", no solo con el color, y decir qué se quiso poner y por qué no se aplicó: quién lo cambió después, cuándo y con qué valor, o que la foto elegida ya se había borrado. Los hechos con la hora del móvil adelantada MUST llevar un aviso. Los campos enviados cuyo valor no cambió MUST NOT mostrarse.

#### Scenario: Cambio de varios campos
- **WHEN** alguien ha cambiado a la vez la cantidad y la ubicación
- **THEN** se ve una sola entrada con las dos líneas, su autor y su hora

#### Scenario: Cambio no aplicado
- **WHEN** un cambio de cantidad a 8 perdió frente a otro posterior que puso 9
- **THEN** aparece con la etiqueta "No aplicado", "Cantidad: se quiso poner 8" y el motivo, con quién puso 9 y cuándo

#### Scenario: Cambio de precio
- **WHEN** el precio pasa de 10 € a 12,50 € por unidad
- **THEN** se ve "Precio por unidad: de 10,00 € a 12,50 €"

### Requirement: Formulario de material
La app SHALL tener un formulario para crear (`/almacen/material/nuevo`, título "Nuevo material") y editar (`/almacen/material/:id/editar`, título "Editar material") con los campos nombre, categoría, cantidad, ubicación, estado, fecha de compra, precio y notas. La ubicación MUST sugerir las ya usadas y permitir escribir otra. El estado MUST empezar sin elegir en el alta. Al guardar, MUST comprobar antes los campos obligatorios, llevar el foco al primero con error y no llamar a la API. Mientras se guarda, el botón MUST desactivarse y decir "Guardando…". Al terminar MUST abrirse la ficha, y el botón atrás MUST NOT volver al formulario. Los errores de la API MUST mostrarse en su campo, y los de conexión, en un aviso que conserva lo escrito sin cerrar la sesión.

#### Scenario: Crear un material
- **WHEN** el usuario rellena nombre, categoría, cantidad y estado y pulsa "Guardar"
- **THEN** se crea con un UUID generado en el navegador y se abre su ficha

#### Scenario: Falta el estado
- **WHEN** el usuario pulsa "Guardar" sin elegir el estado
- **THEN** el campo muestra un error, recibe el foco y no se llama a la API

#### Scenario: Sugerencia de ubicación
- **WHEN** hay materiales en "Nave de prueba 1" y el usuario escribe "nav" en la ubicación
- **THEN** el campo sugiere "Nave de prueba 1"

#### Scenario: Opciones no disponibles
- **WHEN** no se pueden cargar las categorías y los estados
- **THEN** el formulario muestra un aviso de error con "Reintentar" en lugar de listas vacías

### Requirement: Precio por unidad o por el total
El formulario SHALL permitir elegir entre "Por unidad" y "Por el total" y mostrar, según se escribe, el precio por unidad y el valor total resultantes. MUST aceptar la coma como separador decimal, el punto como separador de miles y, si es el único separador y le siguen una o dos cifras, el punto como decimal. Un total MUST admitir como mucho dos decimales, y un precio por unidad, seis. Un importe que no se entienda MUST dar error sin llamar a la API. Cambiar de modo MUST NOT cambiar el importe. Al cambiar la cantidad MUST mantenerse el último importe escrito, por unidad o por el total, aunque después se haya mirado el otro modo, y recalcularse el otro. Si el usuario no toca el precio, MUST NOT enviarse, aunque cambie la cantidad.

#### Scenario: Escribir el total
- **WHEN** el usuario pone 4 unidades, elige "Por el total" y escribe "1.234,50"
- **THEN** ve "≈ 308,63 € por unidad" y se envía el precio `"308.625000"`

#### Scenario: Punto como decimal
- **WHEN** el usuario escribe "12.50"
- **THEN** se entiende como 12,50 €

#### Scenario: Punto como separador de miles
- **WHEN** el usuario escribe "1.234"
- **THEN** se entiende como 1.234,00 € y ese valor se ve bajo el campo

#### Scenario: Importe no válido
- **WHEN** el usuario escribe "12,5,0"
- **THEN** el campo muestra un error y no se llama a la API

#### Scenario: El total escrito se mantiene
- **WHEN** en un alta el usuario escribe un total de 100 €, mira "Por unidad" y después cambia la cantidad de 1 a 3
- **THEN** el total sigue siendo 100,00 € y el precio por unidad pasa a ≈ 33,33 €

#### Scenario: Cambiar solo la cantidad
- **WHEN** el usuario edita un material guardado con un total de 100 € por 3 unidades y cambia solo la cantidad a 2
- **THEN** el total que se ve pasa a 66,67 € y solo se envía la cantidad

### Requirement: Enviar solo lo que ha cambiado
Al editar, la app SHALL enviar solo los campos cuyo valor es distinto del que se cargó. Si no ha cambiado ninguno, MUST volver a la ficha sin llamar a la API. La hora del cambio MUST ser posterior a la del último cambio que el usuario tenía delante. Si algún campo no se aplica porque otra persona lo cambió después, la ficha MUST avisarlo indicando qué campos son, qué valor ha quedado en cada uno y quién lo puso. El aviso MUST NOT volver a salir al recargar la página.

#### Scenario: Un solo campo
- **WHEN** el usuario cambia solo la ubicación y guarda
- **THEN** la petición lleva únicamente la ubicación

#### Scenario: Sin cambios
- **WHEN** el usuario abre la edición y pulsa "Guardar" sin tocar nada
- **THEN** vuelve a la ficha y no se hace ninguna petición

#### Scenario: Reloj del móvil atrasado
- **WHEN** el móvil va 5 minutos atrasado y el usuario edita un material que se acaba de cambiar
- **THEN** su cambio lleva una hora posterior a la del cambio que veía y se aplica

#### Scenario: Campo no aplicado
- **WHEN** el servidor responde que la cantidad no se ha aplicado
- **THEN** la ficha se abre con los datos actuales y un aviso como "Cantidad: ha quedado 9", con quién la cambió y cuándo

### Requirement: Reintentar sin duplicar
Si un guardado falla sin respuesta o con un error del servidor, al reintentar sin cambiar nada la app SHALL enviar el mismo identificador, la misma hora y los mismos datos. Si el usuario modifica algo antes de reintentar una edición, MUST enviarse con un identificador y una hora nuevos. Si lo modifica antes de reintentar un alta que sí había llegado, MUST enviar las diferencias como un cambio, sin crear otro material.

#### Scenario: Reintentar un alta
- **WHEN** se pierde la respuesta de un alta y el usuario pulsa "Guardar" otra vez
- **THEN** se abre la ficha y solo hay un material

#### Scenario: Corregir y reintentar un alta que sí llegó
- **WHEN** se pierde la respuesta de un alta con cantidad 10, el usuario la cambia a 12 y vuelve a guardar
- **THEN** hay un solo material, con cantidad 12

### Requirement: Aviso de nombre repetido
Al crear un material o cambiar su nombre, si ya hay otro con el mismo nombre sin distinguir mayúsculas ni tildes, la app SHALL avisarlo en un diálogo antes de guardar, con las opciones de guardar igualmente o cancelar. MUST NOT impedir guardarlo.

#### Scenario: Guardar igualmente
- **WHEN** existe "Comedero de prueba", el usuario crea "comedero de prueba" y elige "Guardar igualmente"
- **THEN** se crea el material

#### Scenario: Cancelar
- **WHEN** el usuario cancela el aviso
- **THEN** sigue en el formulario con lo escrito y no se llama a la API

### Requirement: Carga del material
La app SHALL obtener la lista completa de materiales una sola vez y conservarla mientras se navega, volviendo a pedirla en segundo plano al entrar en el Almacén sin vaciarla. Un material creado o cambiado MUST aparecer con sus datos nuevos sin esperar a esa recarga. La lista MUST indicar cuándo está cargando por primera vez, cuándo no hay ningún material ("Todavía no hay material", con un botón para añadirlo) y cuándo no se puede conectar, con "Reintentar" y sin cerrar la sesión. Las pantallas MUST obtener los datos mediante funciones propias de la API de material.

#### Scenario: Material recién creado
- **WHEN** el usuario crea un material y vuelve a la lista
- **THEN** el material aparece en su sitio y el valor total lo incluye

#### Scenario: Sin material
- **WHEN** no hay ningún material
- **THEN** ve "Todavía no hay material" y un botón para añadir el primero

#### Scenario: Sin conexión
- **WHEN** no se puede conectar con el servidor al cargar la lista
- **THEN** ve un aviso de error con "Reintentar" y sigue con la sesión iniciada

