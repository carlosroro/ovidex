## ADDED Requirements

### Requirement: Datos de una entrada de actividad
El sistema SHALL guardar una entrada de actividad por cada operación de un usuario que cambie datos de la explotación. Cada entrada MUST tener: identificador UUID, tipo, identificador de la operación, ficha a la que se refiere (un animal, un lote o un material; opcional), los datos necesarios para contarla, la hora en que se hizo, la hora en que llegó al servidor, la hora con la que se ordena y el usuario que la hizo. MUST guardarse datos y referencias, y MUST NOT guardarse el texto que se muestra. El autor MUST ser el usuario de la sesión. Las entradas MUST NOT poder crearse, modificarse ni borrarse desde la API.

#### Scenario: Entrada de una baja
- **WHEN** un usuario da de baja por venta el animal `ES 0000 0000 0001`
- **THEN** hay una entrada de tipo `baja` con ese usuario, ese animal, el motivo y el momento

#### Scenario: Sin frases guardadas
- **WHEN** se consulta en la base de datos una entrada
- **THEN** contiene el tipo, referencias y valores, y ninguna frase para mostrar

#### Scenario: Intentar crear o borrar entradas
- **WHEN** se envía `POST` o `DELETE` a `/api/actividad`
- **THEN** la API responde 405 y no cambia nada

### Requirement: Operaciones que dejan actividad
SHALL dejar entrada: el alta, el alta histórica y la edición de un animal; la carga desde una hoja de cálculo; mover animales de lote; dar de baja, corregir una baja y anularla; crear, editar, archivar y reactivar un lote; guardar conteos; añadir y borrar fotos de animales y de material; y el alta y los cambios de un material. Iniciar y cerrar sesión y validar una carga sin importarla MUST NOT dejar entrada. Toda ruta de la API que modifique datos MUST tener decidido, y comprobado en las pruebas, qué actividad deja o que no deja ninguna.

#### Scenario: Cada operación
- **WHEN** se hace por la API cualquiera de las operaciones de la lista
- **THEN** queda exactamente una entrada con su tipo y su autor

#### Scenario: Validar una carga
- **WHEN** se valida un archivo sin importarlo
- **THEN** no hay ninguna entrada nueva

#### Scenario: Ruta nueva sin decidir
- **WHEN** se añade a la API una ruta que modifica datos sin indicar qué actividad deja
- **THEN** las pruebas fallan

### Requirement: Entrada y operación, todo o nada
La entrada SHALL guardarse en la misma transacción que la operación. Si la operación falla, MUST NOT quedar la entrada; si no se puede guardar la entrada, MUST NOT quedar la operación.

#### Scenario: Falla la operación
- **WHEN** se intentan mover tres animales y uno está de baja
- **THEN** la API responde 422, no se mueve ninguno y no hay entrada

#### Scenario: Falla la entrada
- **WHEN** al dar de baja un animal no se puede guardar su entrada
- **THEN** el animal sigue activo y no hay ninguna baja

### Requirement: Reenvíos y operaciones sin efecto
Una operación que llega dos veces SHALL dejar una sola entrada, también si llegan a la vez. Una operación que no cambia nada MUST NOT dejar entrada. En los cambios de material, MUST NOT contar como cambio un campo enviado con el valor que ya tenía.

#### Scenario: Conteo enviado dos veces
- **WHEN** llega dos veces la misma petición de conteos
- **THEN** hay una sola entrada

#### Scenario: Cambio de material enviado dos veces
- **WHEN** llega dos veces el mismo cambio de cantidad de un material
- **THEN** hay una sola entrada

#### Scenario: Guardar sin cambiar nada
- **WHEN** un usuario abre la edición de un animal y guarda sin tocar nada
- **THEN** no hay ninguna entrada nueva

#### Scenario: Animales que ya estaban en el lote
- **WHEN** se mueven al lote A dos animales que ya están en él
- **THEN** no hay ninguna entrada nueva

#### Scenario: Archivo ya cargado
- **WHEN** se importa un archivo cuyos animales ya existen todos
- **THEN** no hay ninguna entrada nueva

### Requirement: Operaciones en grupo
Una operación sobre varios animales, lotes o fotos SHALL dejar una sola entrada con el número de elementos. Las operaciones que forman parte de otra MUST NOT dejar su propia entrada. Los conteos MUST agruparse por envío y día. Las fotos MUST agruparse por tanda.

#### Scenario: Carga desde Excel
- **WHEN** se importan 100 animales, algunos con lote y otros de baja
- **THEN** hay una sola entrada, con 100 animales creados, y ninguna de movimientos ni de bajas

#### Scenario: Mover muchos animales
- **WHEN** se mueven 40 animales al lote A, de los que 2 ya estaban en él
- **THEN** hay una sola entrada, con 38 animales y el lote A

#### Scenario: Sacar un grupo de su lote
- **WHEN** se sacan de su lote 5 animales del lote A, sin lote de destino
- **THEN** hay una sola entrada, con 5 animales, el lote A como origen y ningún destino

#### Scenario: Contar varios lotes
- **WHEN** se guardan en un envío los conteos de tres lotes de hoy
- **THEN** hay una sola entrada con los tres

#### Scenario: Editar un animal y su lote a la vez
- **WHEN** en la misma edición se cambian la raza y el lote de un animal
- **THEN** hay una sola entrada, con los dos cambios

#### Scenario: Varias fotos en una tanda
- **WHEN** se suben a un animal cuatro fotos con la misma tanda
- **THEN** hay una sola entrada con cuatro fotos, a la hora de la primera

#### Scenario: Recorrido de ovejas sin fotos
- **WHEN** se suben con la misma tanda las fotos de 12 animales
- **THEN** hay una sola entrada con 12 animales

#### Scenario: Dos fotos de la misma tanda a la vez
- **WHEN** dos fotos de una tanda nueva llegan al mismo tiempo
- **THEN** las dos se guardan y hay una sola entrada

### Requirement: Detalle de las ediciones
Al editar un animal o un lote y al corregir una baja, la entrada SHALL incluir cada campo que ha cambiado con su valor anterior y el nuevo. Una fecha y su precisión MUST tratarse como un solo campo. De las notas y del detalle de una baja MUST guardarse solo que han cambiado, sin su contenido. El valor anterior MUST ser el que había justo antes de guardar, aunque otra persona lo haya cambiado mientras se editaba. Los campos que se vacían solos como consecuencia de otro (la marca de reproductor, los datos de compra o la causa de la muerte) MUST constar también, con su valor anterior.

#### Scenario: Cambiar la raza
- **WHEN** se cambia la raza de un animal de "Raza de prueba A" a "Raza de prueba B"
- **THEN** la entrada tiene solo el campo raza, con los dos valores

#### Scenario: Cambiar las notas
- **WHEN** se cambian las notas de un animal
- **THEN** la entrada dice que han cambiado las notas y no contiene ni las anteriores ni las nuevas

#### Scenario: Corregir una baja
- **WHEN** se corrige el motivo de una baja de venta a muerte por accidente
- **THEN** la entrada tiene el motivo y la causa, cada uno con su valor anterior y el nuevo

#### Scenario: Reproductor que se quita solo
- **WHEN** se edita un carnero reproductor enviando solo el sexo hembra
- **THEN** la entrada tiene el sexo y la marca de reproductor, que pasa de sí a no

#### Scenario: Compra que se vacía sola
- **WHEN** se edita un animal comprado enviando solo el origen `nacida`
- **THEN** la entrada tiene el origen, la fecha de compra con su precisión y la procedencia, cada uno con el valor que tenía

#### Scenario: Causa que se quita sola
- **WHEN** se corrige una baja por muerte enviando solo el motivo `venta`
- **THEN** la entrada tiene el motivo y la causa, con la causa que tenía

#### Scenario: Dos ediciones a la vez
- **WHEN** dos usuarios que habían abierto el mismo animal con la raza A guardan a la vez, uno la raza B y otro la raza C
- **THEN** hay dos entradas, y el valor anterior de la segunda es el que dejó la primera

#### Scenario: Campos que otra persona ha cambiado
- **WHEN** un usuario cambia la raza de un animal y otro, que lo había abierto antes, cambia solo las notas
- **THEN** la entrada del primero tiene solo la raza, y la del segundo, solo las notas

### Requirement: Horas de una entrada
Cada entrada SHALL guardar la hora en que se hizo y la hora en que llegó al servidor, y la API MUST devolver las dos. La hora en que se hizo MUST ser la del móvil en las operaciones que la envían (conteos y material) y la del servidor en las demás. La actividad MUST ordenarse por la hora en que se hizo; si el móvil iba adelantado más de 2 minutos, MUST ordenarse por la hora de llegada, conservando la que marcaba el móvil. En una entrada con varios conteos, las horas MUST ser las del último.

#### Scenario: Conteo enviado más tarde
- **WHEN** llega hoy a las 9:00 un conteo hecho ayer a las 20:00
- **THEN** su entrada aparece ayer a las 20:00, por debajo de lo que otra persona hizo ayer a las 21:00, y conserva que llegó hoy a las 9:00

#### Scenario: Móvil adelantado
- **WHEN** llega un cambio de material con la hora un día adelantada
- **THEN** su entrada se ordena con la hora de llegada y conserva la que marcaba el móvil

#### Scenario: Operación sin hora del móvil
- **WHEN** se da de baja un animal
- **THEN** la hora en que se hizo y la de llegada son la del servidor

### Requirement: Marcas de lo corregido, anulado o no aplicado
Una entrada SHALL conservarse aunque después se corrija o se anule lo que cuenta, y la corrección o la anulación MUST dejar su propia entrada. La original MUST mostrar los datos de cuando se hizo y llevar una marca: `anulada` si su baja se ha anulado; `corregida` si su baja se ha corregido o ya no vale ninguno de sus conteos; `corregida_en_parte` si solo valen algunos; `no_aplicada` o `no_aplicada_en_parte` si un cambio de material no se aplicó del todo; y `borradas` si no queda ninguna de sus fotos o `borradas_en_parte` si se han borrado solo algunas. Una entrada de fotos MUST seguir diciendo cuántas se añadieron y a cuántas fichas, e indicar cuántas se han borrado. Una baja corregida y después anulada MUST llevar `anulada`. Una entrada de corrección de una baja anulada MUST llevar también `anulada`.

#### Scenario: Baja anulada
- **WHEN** un usuario da de baja un animal y otro anula esa baja
- **THEN** hay dos entradas, cada una con su autor, y la de la baja lleva la marca `anulada`

#### Scenario: Baja corregida
- **WHEN** se corrige el motivo de una baja de venta a muerte
- **THEN** la entrada original sigue diciendo venta y lleva la marca `corregida`, y hay otra con la corrección

#### Scenario: Original y corrección en partes distintas
- **WHEN** una baja y su anulación quedan en partes distintas
- **THEN** la entrada de la baja lleva igualmente la marca `anulada`

#### Scenario: Volver a dar de baja
- **WHEN** se anula una baja y se da de baja otra vez al mismo animal
- **THEN** solo la entrada de la primera baja lleva la marca `anulada`

#### Scenario: Conteo corregido
- **WHEN** se cuentan los lotes A y B, y después se corrige el conteo del lote A
- **THEN** la primera entrada lleva la marca `corregida_en_parte` y la segunda consta como corrección

#### Scenario: Conteo que llega tarde
- **WHEN** llega un conteo del lote A hecho a las 20:00 cuando ya hay uno del mismo día hecho a las 20:10
- **THEN** su entrada aparece a las 20:00 con la marca `corregida`, y la de las 20:10 sin marca

#### Scenario: Cambio de material no aplicado
- **WHEN** llega un cambio de cantidad hecho antes que otro ya guardado
- **THEN** su entrada lleva la marca `no_aplicada`

#### Scenario: Una foto borrada
- **WHEN** se añaden cuatro fotos en una tanda y después se borra una
- **THEN** su entrada sigue diciendo cuatro fotos, con una borrada y la marca `borradas_en_parte`, y el borrado tiene su entrada

#### Scenario: Todas las fotos borradas
- **WHEN** se borran las cuatro fotos de una tanda
- **THEN** su entrada se conserva, sigue diciendo cuatro fotos y lleva la marca `borradas`, y cada borrado tiene su entrada

#### Scenario: Cara sustituida
- **WHEN** se sustituye por otra la foto de cara añadida en una tanda
- **THEN** la entrada de esa tanda no cuenta ninguna borrada

### Requirement: Consultar la actividad por partes
La API SHALL ofrecer la actividad con `GET /api/actividad`, solo con sesión iniciada, de la más reciente a la más antigua. MUST devolver como máximo la `cantidad` pedida (de 1 a 100; por defecto, 20) y un cursor para pedir la parte siguiente, o ninguno si no hay más. Cada entrada MUST incluir su tipo, sus horas, el nombre de su autor, su ficha con el nombre o el crotal actuales, sus datos y su marca. Recorrer las partes MUST NOT repetir ni saltarse entradas, aunque varias tengan el mismo momento o lleguen otras nuevas entre medias. Una cantidad o un cursor no válidos MUST responder 422.

#### Scenario: Primera parte
- **WHEN** hay 50 entradas y se pide la actividad sin parámetros
- **THEN** la API responde con las 20 más recientes y un cursor

#### Scenario: Última parte
- **WHEN** se pide la parte que contiene la entrada más antigua
- **THEN** la respuesta no trae cursor

#### Scenario: Entrada nueva mientras se lee
- **WHEN** se pide la primera parte, otra persona hace una operación y se pide la segunda con el cursor
- **THEN** la segunda parte continúa donde acabó la primera, sin repetir ninguna

#### Scenario: Mismo momento
- **WHEN** varias entradas tienen el mismo momento y quedan repartidas entre dos partes
- **THEN** cada una aparece una sola vez

#### Scenario: Entrada que llega tarde mientras se lee
- **WHEN** entre una parte y la siguiente llega una entrada con una hora antigua
- **THEN** si su hora está en lo que falta por leer, aparece en su sitio; si está en lo ya leído, aparece al volver a pedir la actividad; y en los dos casos las demás salen una sola vez

#### Scenario: Ficha con el nombre cambiado
- **WHEN** se cambia el nombre de un lote que aparece en entradas anteriores
- **THEN** esas entradas muestran el nombre nuevo

#### Scenario: Cursor no válido
- **WHEN** se pide la actividad con un cursor inventado
- **THEN** la API responde 422

#### Scenario: Sin sesión
- **WHEN** se pide la actividad sin sesión iniciada
- **THEN** la API responde 401

### Requirement: Consulta rápida con muchos datos
El coste de pedir una parte SHALL NOT crecer con el total de entradas guardadas ni con lo antigua que sea la parte. El número de consultas a la base de datos MUST NOT depender de cuántas entradas tenga la parte.

#### Scenario: Años de datos
- **WHEN** hay 100.000 entradas y se pide una parte reciente o una muy antigua
- **THEN** la base de datos usa el índice por momento y no recorre la tabla entera

#### Scenario: Partes de distinto tamaño
- **WHEN** se piden 10 entradas y después 100 con los mismos tipos
- **THEN** el número de consultas es el mismo

### Requirement: Actividad de prueba en desarrollo
En los entornos de desarrollo y pruebas, el sistema SHALL poder crear entradas inventadas de todos los tipos, repartidas en varios meses y en número suficiente para cargar varias partes. Volver a crearlas MUST NOT duplicarlas. MUST NOT crearse en la instalación de uso.

#### Scenario: Crear dos veces
- **WHEN** se ejecuta dos veces la creación de la actividad de prueba
- **THEN** la segunda no añade ninguna entrada

#### Scenario: Instalación de uso
- **WHEN** se ejecutan los seeders en el entorno de uso
- **THEN** no se crea ninguna entrada de prueba
