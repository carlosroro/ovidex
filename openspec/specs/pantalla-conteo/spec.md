# pantalla-conteo Specification

## Purpose
Contar los lotes de hoy desde el móvil y con una mano: ver el estado de cada lote (sin contar, sin guardar o guardado), compararlo al momento con el censo, ver los totales y guardar solo al pulsar el botón, sin perder lo escrito si falla la conexión ni lo que haya contado otra persona.
## Requirements
### Requirement: Lotes para contar
La pantalla Conteo (`/rebano/conteo`) SHALL mostrar la fecha de hoy, cuántos lotes previstos se han contado y una tarjeta por cada lote activo, ordenadas por nombre. Son lotes previstos los que tienen animales activos, los que cuentan corderos y los ya contados hoy. Los demás lotes activos MUST aparecer al final en un apartado plegado "Lotes vacíos", desde el que también se pueden contar. Los lotes archivados MUST NOT aparecer.

#### Scenario: Abrir el conteo
- **WHEN** hay dos lotes activos con animales, uno activo vacío que no cuenta corderos y uno archivado
- **THEN** se ven dos tarjetas, "0 de 2 lotes" y el apartado plegado "Lotes vacíos (1)", y no aparece el archivado

#### Scenario: Sin lotes
- **WHEN** no hay ningún lote activo
- **THEN** se indica que no hay lotes para contar, con un enlace a la lista de lotes

### Requirement: Contar los adultos de un lote
Cada tarjeta SHALL mostrar el nombre del lote, los adultos que espera el censo (ovejas y carneros activos) y un campo de adultos que MUST empezar vacío si el lote no se ha contado hoy, con botones − y + y un botón "Están todos (N)" que pone el número del censo. Un lote sin tocar MUST quedar sin contar. Con el campo vacío, + MUST poner 1 y − MUST estar desactivado; el número MUST NOT bajar de 0 ni pasar de 9999.

#### Scenario: Están todos
- **WHEN** el censo espera 12 adultos y el usuario pulsa "Están todos (12)"
- **THEN** el campo muestra 12 y la tarjeta indica "Cuadra"

#### Scenario: Falta alguno
- **WHEN** después de "Están todos (12)" el usuario pulsa − dos veces
- **THEN** el campo muestra 10 y la tarjeta indica "Faltan 2"

#### Scenario: Escribir el número
- **WHEN** el usuario toca un campo que ya tiene un número y escribe 9
- **THEN** el campo muestra 9, sin tener que borrar antes

#### Scenario: Lote sin tocar
- **WHEN** el usuario cuenta solo uno de los lotes y guarda
- **THEN** los demás siguen sin contar y no se envían

### Requirement: Estado de cada lote
Cada tarjeta SHALL indicar con texto e icono, no solo con color, si el lote está sin contar, contado sin guardar o guardado. Los guardados MUST mostrar quién los contó y a qué hora. Los contados sin guardar MUST tener un botón "Deshacer" que devuelve el lote a como estaba. Tocar los botones, escribir un número o pulsar Intro MUST NOT guardar nada: solo se guarda con el botón de guardar.

#### Scenario: Los tres estados
- **WHEN** el usuario cuenta un lote y lo guarda
- **THEN** su tarjeta pasa de "Sin contar" a "Sin guardar" y, al guardar, a "Guardado" con su nombre y la hora

#### Scenario: Toque sin querer
- **WHEN** el usuario pulsa + sin querer en un lote sin contar y después "Deshacer"
- **THEN** el lote vuelve a "Sin contar" y no se ha enviado nada

#### Scenario: Deshacer una corrección
- **WHEN** el usuario cambia un lote guardado y pulsa "Deshacer"
- **THEN** la tarjeta vuelve a mostrar lo guardado

### Requirement: Comparación al momento
Al haber un número de adultos, la tarjeta SHALL indicar "Cuadra", "Falta 1", "Faltan N", "Sobra 1" o "Sobran N" respecto al censo. La diferencia MUST distinguirse también por texto e icono, no solo por el color, y MUST NOT impedir guardar.

#### Scenario: Sobran
- **WHEN** el censo espera 12 y se escriben 13
- **THEN** la tarjeta indica "Sobra 1" con el color de aviso

#### Scenario: Guardar con diferencia
- **WHEN** el usuario guarda un lote en el que faltan 2
- **THEN** se guarda sin pedir confirmación y se ve un aviso con el nombre del lote y "faltan 2"

### Requirement: Corderos en el conteo
Las tarjetas de los lotes que cuentan corderos SHALL tener además un campo de corderos con botones − y +, vacío al empezar y con el texto "Sin comparar". MUST NOT mostrar un número esperado, ni "Cuadra", ni una diferencia, ni el botón "Están todos". MUST poder guardarse el lote sin contar los corderos, que MUST quedar indicados como "Corderos sin contar".

#### Scenario: Apuntar corderos
- **WHEN** el usuario apunta 5 corderos
- **THEN** se suman a los totales y la tarjeta sigue indicando "Sin comparar"

#### Scenario: Lote que no cuenta corderos
- **WHEN** un lote no cuenta corderos
- **THEN** su tarjeta no tiene el campo de corderos

#### Scenario: Solo corderos
- **WHEN** el usuario apunta los corderos de un lote pero no los adultos y pulsa guardar
- **THEN** el campo de adultos muestra "Escribe el número de adultos", recibe el foco y no se llama a la API

### Requirement: Totales
La pantalla SHALL mostrar siempre visibles los totales de adultos, corderos y general de los lotes contados hoy y de lo escrito sin guardar, actualizados al momento. Si falta algún lote previsto o algún lote con corderos sin contar, MUST indicarse.

#### Scenario: Sumar
- **WHEN** hay 12 adultos en un lote, y 8 adultos y 5 corderos en otro
- **THEN** los totales son 20 adultos, 5 corderos y 25 en total

### Requirement: Uso en el móvil con una mano
Los botones − y + SHALL medir al menos 56 píxeles de lado y los números mostrarse a un tamaño de al menos 32 píxeles. Los campos MUST abrir el teclado numérico. Los totales y el botón de guardar MUST quedar fijos en la parte inferior, sin tapar el último lote ni quedar tapados por la barra de navegación. Los botones MUST tener un nombre accesible que incluya el lote.

#### Scenario: Pantalla estrecha
- **WHEN** se abre el conteo en una pantalla de 360 píxeles de ancho
- **THEN** los botones y los números se ven completos, sin desplazamiento horizontal

#### Scenario: Último lote
- **WHEN** el usuario baja hasta el final
- **THEN** la última tarjeta se ve entera por encima de los totales

### Requirement: Guardar el conteo
El botón de guardar SHALL indicar cuántos lotes se van a guardar, enviar solo los nuevos o cambiados y estar desactivado si no hay ninguno. Cada conteo MUST llevar un UUID generado en el navegador, el momento en que se cambió por última vez su número, la fecha de ese momento en la hora del móvil y los adultos esperados que se estaban viendo. Al terminar, MUST seguir en la pantalla con los lotes guardados y un aviso visible sin desplazarse, con el número contado y la diferencia de cada lote guardado, que MUST quedarse hasta que el usuario lo cierre o cambie otro número. Mientras se guarda, el botón MUST desactivarse y decir "Guardando…".

#### Scenario: Guardar por partes
- **WHEN** el usuario guarda un lote y después cuenta otro y guarda
- **THEN** el segundo guardado envía solo el segundo lote

#### Scenario: Móvil con la hora adelantada
- **WHEN** se guarda un conteo y la API lo devuelve marcado como de hora adelantada
- **THEN** queda guardado y se avisa de que la hora del móvil está adelantada y conviene revisarla, indicando el día en que se ha guardado si no es el del móvil

#### Scenario: Error en un lote
- **WHEN** la API rechaza uno de los conteos
- **THEN** el mensaje aparece en la tarjeta de ese lote y se conserva todo lo escrito

#### Scenario: Fallo de conexión y reintento
- **WHEN** falla la conexión al guardar y el usuario vuelve a pulsar guardar sin cambiar nada
- **THEN** se envían los mismos conteos con los mismos identificadores y momentos

#### Scenario: Cambiar después del fallo
- **WHEN** falla la conexión y el usuario cambia el número de un lote antes de reintentar
- **THEN** ese lote se envía con un identificador y un momento nuevos

### Requirement: Lotes ya contados hoy
Un lote ya contado hoy SHALL aparecer con su número, quién lo contó y a qué hora. Cambiarlo y guardar MUST corregirlo. Al corregir los adultos, MUST compararse con el censo actual; al corregir solo los corderos, MUST mantenerse el número esperado que tenía. El momento de una corrección MUST ser posterior al que decidió que valía el conteo corregido, aunque el reloj del móvil vaya atrasado.

#### Scenario: Corregir hoy
- **WHEN** el lote A se guardó con 10 adultos y el usuario lo cambia a 11 y guarda
- **THEN** la tarjeta muestra 11, con su nombre y la hora nueva

#### Scenario: Corregir solo los corderos
- **WHEN** un lote se contó con 8 adultos y 8 esperados, después se movieron 3 animales y el usuario corrige los corderos
- **THEN** el conteo nuevo mantiene 8 adultos y 8 esperados

#### Scenario: Reloj atrasado
- **WHEN** el conteo que se corrige tiene una hora posterior a la del móvil
- **THEN** la corrección se envía con una hora posterior a la de ese conteo y pasa a valer

### Requirement: Contar a la vez que otra persona
Al entrar en la pantalla y al volver a la app, SHALL pedirse de nuevo los conteos de hoy sin borrar lo escrito sin guardar. Si otra persona ya ha contado un lote que el usuario tiene a medias, la tarjeta MUST mostrar también lo que contó. Si al guardar vale el conteo de la otra persona por ser posterior, MUST indicarse con su nombre y su número.

#### Scenario: Lotes repartidos
- **WHEN** otra persona ha guardado el lote B y el usuario vuelve a la app con el lote A sin guardar
- **THEN** el lote B aparece contado por ella y el número del lote A sigue escrito

#### Scenario: Vale el de la otra persona
- **WHEN** el usuario guarda un conteo de las 20:00 y otra persona contó el mismo lote a las 20:10
- **THEN** se indica que vale el conteo de la otra persona y se muestra su número

### Requirement: Conservar lo escrito
Lo escrito sin guardar SHALL conservarse al ir a otra pantalla de la app y volver, y MUST olvidarse al cerrar la sesión. Si cambia el día con conteos sin guardar, cada uno MUST guardarse en el día en que se contó.

#### Scenario: Ir a otra pantalla
- **WHEN** el usuario escribe un número, abre la ficha de un animal y vuelve al conteo
- **THEN** el número sigue escrito

#### Scenario: Pasada la medianoche
- **WHEN** el usuario cuenta a las 23:55 y guarda a las 00:05
- **THEN** el conteo se guarda en el día en que contó

### Requirement: Aviso de animales sin lote
Si hay animales activos sin lote, la pantalla SHALL mostrar un aviso con cuántos son y que no entran en el conteo, que lleva a la pestaña Animales filtrada por "Sin lote". MUST NOT impedir guardar ni sumarse a los totales.

#### Scenario: Hay animales sin lote
- **WHEN** hay 2 animales activos sin lote
- **THEN** se ve el aviso con el número 2 y, al pulsarlo, se abren esos animales

#### Scenario: Todos tienen lote
- **WHEN** todos los animales activos están en un lote
- **THEN** no aparece el aviso

### Requirement: Estados de la pantalla de conteo
Mientras se cargan los lotes, el censo y los conteos de hoy, la pantalla SHALL indicarlo. Si alguno no se puede cargar, MUST mostrar un error con el botón "Reintentar" en lugar de ceros, sin cerrar la sesión.

#### Scenario: Sin conexión al abrir
- **WHEN** no se puede cargar el censo por primera vez
- **THEN** se ve el error con "Reintentar" y no se puede contar

