## ADDED Requirements

### Requirement: Contenido de Inicio
La pantalla de Inicio SHALL mostrar, en este orden: la fecha de hoy y un saludo según la hora del móvil, el buscador de animales, las cifras del rebaño, el conteo de hoy y la actividad reciente. MUST mostrar solo datos de módulos que ya existen: MUST NOT mostrar huecos, cifras ni textos de alimentación, sanidad o reproducción. Cada bloque MUST cargar y fallar por separado.

#### Scenario: Abrir Inicio por la mañana
- **WHEN** el usuario abre Inicio a las 9:00
- **THEN** ve la fecha con el día de la semana y "Buenos días"

#### Scenario: Módulos que no existen
- **WHEN** el usuario abre Inicio
- **THEN** no aparece nada sobre corderos, partos, tratamientos, tiempos de espera ni pienso

#### Scenario: Falla solo la actividad
- **WHEN** se carga el rebaño pero la actividad no se puede cargar
- **THEN** las cifras se ven, y en la actividad aparecen un aviso de error y un botón para reintentar

### Requirement: Buscador de Inicio
Inicio SHALL tener un buscador por crotal o nombre con las mismas reglas que el de Rebaño. Al escribir, MUST mostrar debajo hasta 5 animales activos que coincidan, cada uno con enlace a su ficha, y un enlace para ver todos los resultados en Rebaño con esa búsqueda. MUST poder usarse sin pulsar Intro.

#### Scenario: Buscar por los últimos dígitos
- **WHEN** el usuario escribe `0001` y existe el animal activo `ES 0000 0000 0001`
- **THEN** ese animal aparece debajo y al pulsarlo se abre su ficha

#### Scenario: Muchos resultados
- **WHEN** 12 animales coinciden con lo escrito
- **THEN** se ven 5 y un enlace que abre Rebaño con esa búsqueda y los 12

#### Scenario: Sin resultados
- **WHEN** ningún animal activo coincide
- **THEN** se indica, con un enlace para buscar en Rebaño

### Requirement: Cifras del rebaño
Inicio SHALL mostrar cuántas ovejas (hembras) y cuántos carneros (machos) activos hay en el censo. Cada cifra MUST enlazar a Rebaño con el filtro correspondiente. Mientras el censo no se haya cargado, MUST NOT mostrarse un cero ni ningún otro número.

#### Scenario: Cifras
- **WHEN** en el censo hay 3 hembras activas, 1 macho activo y 2 hembras de baja
- **THEN** Inicio muestra 3 ovejas y 1 carnero

#### Scenario: Abrir las ovejas
- **WHEN** el usuario pulsa la cifra de ovejas
- **THEN** se abre Rebaño con las hembras activas

#### Scenario: Cargando
- **WHEN** el censo todavía no ha llegado
- **THEN** se indica que se está cargando, sin ningún número

### Requirement: Conteo de hoy en Inicio
Inicio SHALL mostrar en Avisos el estado del conteo de hoy, con enlace a la pantalla de conteo: sin contar, incompleto (con cuántos lotes faltan), cuadra, o cuántos faltan o sobran. MUST calcularse con las mismas reglas que la pantalla de conteo y solo con lo guardado. Solo MUST destacarse como aviso si faltan o sobran animales, y el estado MUST distinguirse también por el texto y el icono. Si no hay ningún lote que contar, la sección MUST NOT aparecer.

#### Scenario: Sin contar
- **WHEN** hay tres lotes que contar y hoy no se ha contado ninguno
- **THEN** se ve "Sin contar" sin color de aviso, y al pulsarlo se abre el conteo

#### Scenario: Incompleto
- **WHEN** se han contado dos de los tres lotes
- **THEN** se ve que están contados 2 de 3 lotes

#### Scenario: Faltan animales
- **WHEN** están contados todos los lotes y en uno faltan 2
- **THEN** se ve "Faltan 2" destacado como aviso

#### Scenario: Sin lotes
- **WHEN** no hay lotes que contar
- **THEN** no aparece la sección Avisos

### Requirement: Actividad reciente en Inicio
Inicio SHALL mostrar las 8 entradas más recientes de la actividad y un enlace a la pantalla con toda la actividad. Si no hay ninguna, MUST indicarlo. La actividad MUST actualizarse al entrar en la pantalla y al volver a la app.

#### Scenario: Ver lo que ha hecho la otra persona
- **WHEN** otro usuario da de baja un animal y el primero vuelve a abrir Inicio
- **THEN** ve arriba la entrada de esa baja con el nombre del otro usuario

#### Scenario: Sin actividad
- **WHEN** todavía no hay ninguna entrada
- **THEN** se indica que la actividad aparecerá ahí, sin ejemplos inventados

### Requirement: Cómo se ve una entrada
Cada entrada SHALL decir quién la hizo, qué hizo y cuándo, con un icono, y MUST enlazar a la ficha o la pantalla correspondiente: el animal, el lote o el material; el día en el historial, en un conteo; el lote de destino, al mover varios animales; Rebaño con los animales sin lote, si se sacaron varios de su lote sin llevarlos a otro; Rebaño mostrando los activos, los de baja o todos, según los que se crearon, en una carga; y Rebaño, en fotos de varios animales. La hora mostrada MUST ser aquella con la que se ordena. Si llegó al servidor más de una hora después de hacerse, MUST decir también cuándo llegó, y si la hora del móvil iba adelantada, MUST indicarlo. En una edición MUST verse el campo con su valor anterior y el nuevo o, si son más de dos, los nombres de los campos. Las marcas MUST mostrarse con texto, no solo con color. Una entrada de un tipo que la app no conoce MUST mostrarse con un texto general, su autor y su hora, sin enlace.

#### Scenario: Movimiento de un grupo
- **WHEN** un usuario ha movido 40 animales al lote "Lote de prueba A"
- **THEN** se ve una línea con su nombre, "Movió 40 animales a Lote de prueba A" y la hora, que abre ese lote

#### Scenario: Animales sacados de su lote
- **WHEN** un usuario ha sacado 5 animales del lote "Lote de prueba A" sin llevarlos a otro
- **THEN** se ve "Sacó 5 animales de Lote de prueba A", y al pulsarla se abre Rebaño con los animales que ahora no tienen lote

#### Scenario: Carga desde Excel
- **WHEN** una carga ha creado animales activos y de baja
- **THEN** la entrada dice cuántos de cada, y al pulsarla se abre Rebaño mostrando activos y bajas

#### Scenario: Carga solo de bajas
- **WHEN** una carga ha creado solo animales de baja
- **THEN** al pulsar la entrada se abre Rebaño mostrando las bajas

#### Scenario: Entrada que llegó tarde
- **WHEN** un conteo hecho ayer a las 20:00 llegó hoy a las 9:00
- **THEN** aparece en "Ayer" a las 20:00 e indica que llegó hoy a las 9:00

#### Scenario: Conteo
- **WHEN** se pulsa la entrada de un conteo de ayer
- **THEN** se abre el detalle de ayer en el historial de conteos

#### Scenario: Edición de un campo
- **WHEN** se ha cambiado la raza de un animal
- **THEN** se ven la raza anterior y la nueva

#### Scenario: Edición de muchos campos
- **WHEN** se han cambiado cuatro campos de un animal
- **THEN** se ven los nombres de los cuatro, sin sus valores

#### Scenario: Baja anulada
- **WHEN** una baja se ha anulado
- **THEN** su entrada lleva la etiqueta "Anulada"

#### Scenario: Fotos borradas después
- **WHEN** de las cuatro fotos añadidas a un animal se ha borrado una
- **THEN** la entrada dice "Añadió 4 fotos" y "1 borrada"; si se borran las cuatro, sigue en la lista y dice "todas borradas"

#### Scenario: Tipo desconocido
- **WHEN** llega una entrada de un tipo que esta versión de la app no conoce
- **THEN** se ve un texto general con su autor y su hora, y el resto de la lista se ve con normalidad

### Requirement: Pantalla con toda la actividad
La pantalla de actividad SHALL mostrar las entradas agrupadas por días ("Hoy", "Ayer" o la fecha), según la hora del móvil, de la más reciente a la más antigua. MUST cargarse por partes con un botón "Ver más", que desaparece cuando no quedan más. Si falla la carga de una parte, lo ya cargado MUST seguir a la vista y MUST poder reintentarse. Al volver desde una ficha, MUST seguir cargado lo que se había cargado, hasta 100 entradas.

#### Scenario: Ver más
- **WHEN** el usuario pulsa "Ver más"
- **THEN** se añaden al final las entradas siguientes, sin repetir ninguna

#### Scenario: Cambio de día
- **WHEN** una entrada es de las 23:50 de ayer y otra de las 00:10 de hoy, según la hora del móvil
- **THEN** la primera aparece en "Ayer" y la segunda en "Hoy"

#### Scenario: Volver de una ficha
- **WHEN** el usuario ha cargado 60 entradas, abre la ficha de una y vuelve atrás
- **THEN** siguen cargadas las 60

#### Scenario: Fallo al ver más
- **WHEN** se pierde la conexión y el usuario pulsa "Ver más"
- **THEN** las entradas cargadas siguen a la vista, con un aviso y la opción de reintentar

#### Scenario: Marca al día
- **WHEN** el usuario anula una baja desde su ficha y vuelve a la actividad
- **THEN** la entrada de la baja lleva la etiqueta "Anulada"
