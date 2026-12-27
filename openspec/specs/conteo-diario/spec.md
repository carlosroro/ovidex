# conteo-diario Specification

## Purpose
Guardar cuántos adultos y corderos se cuentan cada día en cada lote, junto a los adultos que esperaba el censo en ese momento; decidir cuál vale cuando hay varios conteos del mismo lote y día, conservar los sustituidos al corregir, admitir reenvíos sin duplicar y ofrecerlo mediante una API protegida por la sesión.
## Requirements
### Requirement: Datos de un conteo
El sistema SHALL guardar los conteos de cada lote. Cada conteo MUST tener: identificador UUID, lote, fecha (el día al que pertenece), momento en que se contó según el dispositivo, momento que se usa para decidir cuál vale, número de adultos (ovejas y carneros juntos, entero de 0 a 9999), número de corderos (entero de 0 a 9999, o ninguno si no se contaron), número de adultos esperados según el censo en ese momento (entero, 0 o más), número de lotes previstos ese día (entero, 1 o más), quién lo hizo y cuándo llegó al servidor. El autor MUST ser el usuario de la sesión y MUST NOT poder fijarse desde la petición.

#### Scenario: Conteo sin corderos
- **WHEN** se guarda un conteo de un lote con 10 adultos y sin indicar corderos
- **THEN** queda guardado con 10 adultos y los corderos sin contar, no como cero

#### Scenario: Cero corderos
- **WHEN** se guarda un conteo con 0 corderos
- **THEN** queda guardado con 0 corderos, distinto de "sin contar"

#### Scenario: Sin adultos
- **WHEN** se envía un conteo sin número de adultos
- **THEN** la API responde 422 con el mensaje "Escribe el número de adultos"

#### Scenario: Número no válido
- **WHEN** se envía un conteo con -1 adultos o con 10000
- **THEN** la API responde 422 con un error en los adultos

#### Scenario: Autor enviado en la petición
- **WHEN** un usuario envía un conteo indicando como autor a otro usuario
- **THEN** el conteo queda a nombre del usuario de la sesión

### Requirement: Conteo que vale
De los conteos de un mismo lote y fecha, SHALL valer (ser el vigente) el que se contó más tarde según la hora del dispositivo o, en los que llegaron con la hora adelantada más de 2 minutos, según la hora del servidor al llegar. En caso de empate, MUST valer el de hora del dispositivo más tarde y, si también empatan, el de identificador mayor. Entre conteos sin la hora adelantada, el orden de llegada al servidor MUST NOT influir. Los demás MUST conservarse como sustituidos.

#### Scenario: El más tardío llega el último
- **WHEN** llega un conteo del lote A hecho a las 20:00 y después otro del mismo día hecho a las 20:10
- **THEN** vale el de las 20:10 y el de las 20:00 se conserva como sustituido

#### Scenario: El más tardío llega el primero
- **WHEN** llega un conteo del lote A hecho a las 20:10 y después otro del mismo día hecho a las 20:00
- **THEN** sigue valiendo el de las 20:10 y el de las 20:00 se guarda como sustituido

#### Scenario: Lotes distintos
- **WHEN** un usuario cuenta el lote A y otro cuenta el lote B el mismo día
- **THEN** los dos conteos valen y forman parte del mismo día

#### Scenario: Misma hora
- **WHEN** hay dos conteos del mismo lote y día con el mismo momento de conteo
- **THEN** vale siempre el mismo, sea cual sea el orden en que llegaron

### Requirement: Los conteos no se modifican ni se borran
Un conteo guardado MUST NOT cambiar nunca. Corregirlo SHALL consistir en guardar otro conteo del mismo lote y fecha, con su propio identificador y su momento. MUST NOT existir ninguna forma de editar ni de borrar un conteo.

#### Scenario: Corregir
- **WHEN** se guarda un conteo del lote A con 10 adultos y más tarde otro del mismo día con 11
- **THEN** vale el de 11 y el de 10 se conserva sin cambios

#### Scenario: Intentar editar o borrar
- **WHEN** se envía una petición `PUT` o `DELETE` a `/api/conteos/{fecha}`
- **THEN** la API responde 405 y no cambia nada

### Requirement: Fecha y hora de un conteo
El momento del conteo SHALL enviarse con su desfase horario, y la fecha MUST compararse con el día de ese momento en la hora del dispositivo, no con el día actual del servidor. Si coinciden, el conteo MUST admitirse aunque llegue días después. Si la fecha es anterior, MUST admitirse solo si ese lote ya tiene algún conteo en esa fecha o si la hora del conteo está adelantada. Si es posterior, MUST rechazarse.

#### Scenario: Conteo que llega días después
- **WHEN** llega un conteo con fecha del lunes, hecho el lunes, tres días más tarde
- **THEN** se guarda en el lunes

#### Scenario: Cerca de medianoche
- **WHEN** se cuenta a las 00:30 del día 11 en un dispositivo con desfase +01:00
- **THEN** se guarda en el día 11, aunque en UTC todavía sea el día 10

#### Scenario: Corregir un día pasado
- **WHEN** el lote A tiene un conteo de ayer y hoy se envía otro con fecha de ayer
- **THEN** se guarda y pasa a ser el que vale en ayer

#### Scenario: Día olvidado
- **WHEN** el lote A no tiene conteo de ayer y hoy se envía uno con fecha de ayer
- **THEN** la API responde 422 con el mensaje "Ese día no se contó este lote y ya no se puede añadir"

### Requirement: Hora del móvil adelantada
Un conteo MUST NOT rechazarse nunca porque su momento sea posterior a la hora del servidor. Si el adelanto es de 2 minutos o menos, el sistema SHALL usar la hora y la fecha del dispositivo sin marcar el conteo. Si es de más de 2 minutos, MUST guardarlo conservando la hora original del dispositivo, usar la hora del servidor al llegar para decidir cuál vale (sin quedar por ello detrás de otro conteo del mismo lote y día hecho antes según el dispositivo y admitido dentro del margen) y devolverlo marcado como de hora adelantada. Si además su fecha es posterior al día del servidor en el desfase horario del dispositivo, MUST guardarse en ese día. Un reenvío posterior del mismo conteo MUST darse por bueno sin cambiar esos datos.

#### Scenario: Una hora adelantado
- **WHEN** a las 20:00 del servidor llega un conteo hecho a las 21:00 según el móvil
- **THEN** se guarda, conserva las 21:00 como hora del móvil, se ordena por las 20:00 y queda marcado

#### Scenario: No gana siempre
- **WHEN** a las 20:00 llega un conteo adelantado de las 23:00 y a las 20:10 llega otro del mismo lote hecho a las 20:10
- **THEN** vale el de las 20:10

#### Scenario: Un día adelantado
- **WHEN** llega un conteo cuya fecha, según el móvil, es la de mañana
- **THEN** se guarda en el día de hoy y queda marcado

#### Scenario: Conteo y corrección adelantados
- **WHEN** llegan juntos un conteo y su corrección, los dos con la hora adelantada
- **THEN** se guardan los dos y vale la corrección

#### Scenario: Reenvío de un conteo adelantado
- **WHEN** se reenvía un conteo adelantado ya guardado
- **THEN** la API responde 200, no se duplica y conserva la misma marca y las mismas horas

#### Scenario: Hora correcta
- **WHEN** llega un conteo con una hora anterior o igual a la del servidor
- **THEN** no queda marcado

#### Scenario: Dentro del margen
- **WHEN** a las 20:00:00 del servidor llega un conteo hecho a las 20:02:00 según el móvil
- **THEN** se ordena por las 20:02:00 y no queda marcado

#### Scenario: Justo por encima del margen
- **WHEN** a las 20:00:00 del servidor llega un conteo hecho a las 20:02:01 según el móvil
- **THEN** se ordena por las 20:00:00 y queda marcado

#### Scenario: Corrección que pasa del margen
- **WHEN** llegan juntos un conteo adelantado 90 segundos y su corrección adelantada 150 segundos
- **THEN** vale la corrección, que queda marcada

### Requirement: Comparación guardada con el censo
Cada conteo SHALL conservar los adultos esperados del momento en que se hizo, y su diferencia MUST ser los adultos contados menos esos esperados. Las altas, bajas y movimientos posteriores MUST NOT cambiarla. Guardar un conteo que no cuadra MUST NOT rechazarse ni modificar el censo. Al corregir un día anterior al del momento del conteo, el sistema MUST copiar los adultos esperados y los lotes previstos del conteo que valía, ignorando los enviados.

#### Scenario: No cuadra
- **WHEN** se guarda un conteo con 10 adultos y 12 esperados
- **THEN** se guarda, su diferencia es -2 y ningún animal del censo cambia

#### Scenario: Baja posterior
- **WHEN** después de ese conteo se da de baja un animal del lote
- **THEN** el conteo sigue teniendo 12 esperados y una diferencia de -2

#### Scenario: Corregir un día pasado
- **WHEN** el conteo de ayer tenía 12 esperados y hoy se corrige a 11 adultos enviando 9 esperados
- **THEN** el conteo nuevo queda con 11 adultos y 12 esperados

### Requirement: Corderos sin comparar
El sistema SHALL guardar los corderos contados sin compararlos con nada, y la API MUST NOT devolver para ellos ni esperados ni diferencia. MUST admitirse un conteo con corderos aunque el lote ya no los cuente, y un conteo sin corderos en un lote que los cuenta.

#### Scenario: Lote con corderos
- **WHEN** se guarda un conteo con 8 adultos, 8 esperados y 5 corderos
- **THEN** la respuesta incluye los 5 corderos, sin esperados ni diferencia de corderos

#### Scenario: Opción cambiada antes de llegar
- **WHEN** llega un conteo con corderos de un lote que ha dejado de contarlos
- **THEN** se guarda con sus corderos

### Requirement: Guardar conteos
La API SHALL permitir guardar entre 1 y 100 conteos con `POST /api/conteos`. MUST guardarse todos o ninguno, y los errores MUST indicar la posición del conteo afectado. El lote de cada conteo MUST existir, aunque esté archivado. Los conteos de una petición MUST procesarse por orden de su momento. La respuesta MUST ser el conteo que vale para cada lote y fecha enviados, con código 201 si se ha guardado alguno.

#### Scenario: Varios lotes
- **WHEN** se envían los conteos de tres lotes
- **THEN** la API responde 201 con los tres conteos

#### Scenario: Uno con error
- **WHEN** se envían tres conteos y el segundo no tiene adultos
- **THEN** la API responde 422 con el error en la posición del segundo y no se guarda ninguno

#### Scenario: Vale el de otra persona
- **WHEN** un usuario envía un conteo de las 20:00 y ya hay otro del mismo lote y día de las 20:10
- **THEN** el suyo se guarda y la respuesta contiene el de las 20:10

#### Scenario: Lote archivado
- **WHEN** llega el conteo de un lote que se archivó después de contarlo
- **THEN** se guarda

#### Scenario: Lote inexistente
- **WHEN** se envía un conteo con un lote que no existe
- **THEN** la API responde 422 con un error en el lote

#### Scenario: Conteo y corrección juntos
- **WHEN** en la misma petición van un conteo del lunes hecho el lunes y su corrección hecha el martes
- **THEN** se guardan los dos y vale la corrección

### Requirement: Reenviar un conteo no lo duplica
Si llega un conteo con un identificador ya guardado y el mismo lote, fecha, momento, adultos y corderos, el sistema SHALL darlo por bueno sin guardar nada más. Si todos los de la petición ya estaban guardados, MUST responder 200. Si el identificador ya existe con datos distintos, MUST responder 422 sin cambiar nada. Lo mismo MUST cumplirse si las dos peticiones llegan a la vez.

#### Scenario: Petición repetida
- **WHEN** se envía dos veces la misma petición con dos conteos
- **THEN** la segunda responde 200 con los mismos conteos y siguen siendo dos

#### Scenario: Reenvío con uno nuevo
- **WHEN** se envía un conteo ya guardado junto con otro nuevo
- **THEN** la API responde 201 y solo se añade el nuevo

#### Scenario: Mismo identificador con otros datos
- **WHEN** se envía un identificador ya guardado con otro número de adultos
- **THEN** la API responde 422 y el conteo guardado no cambia

#### Scenario: Dos envíos a la vez
- **WHEN** la misma petición llega dos veces al mismo tiempo
- **THEN** las dos responden correctamente y cada conteo queda guardado una sola vez

### Requirement: Consultar conteos
La API SHALL ofrecer los conteos vigentes de un periodo con `GET /api/conteos?desde=&hasta=`, ordenados de la fecha más reciente a la más antigua y por nombre de lote, cada uno con cuántos conteos sustituye. Las dos fechas MUST ser obligatorias y el periodo MUST NOT superar 366 días. Con `GET /api/conteos/{fecha}` MUST devolver todos los conteos de ese día, indicando cuáles valen. Cada conteo MUST incluir el nombre del lote y el de su autor.

#### Scenario: Periodo
- **WHEN** se piden los conteos de un periodo en el que el lote A se contó dos veces el mismo día
- **THEN** ese día aparece solo el que vale, indicando que sustituye a uno

#### Scenario: Detalle de un día
- **WHEN** se pide ese día
- **THEN** aparecen los dos conteos del lote A, y solo uno marcado como vigente

#### Scenario: Día sin conteos
- **WHEN** se pide un día en el que no se contó
- **THEN** la API responde 200 con una lista vacía

#### Scenario: Periodo no válido
- **WHEN** se pide un periodo de más de 366 días o con la fecha final anterior a la inicial
- **THEN** la API responde 422 con un mensaje en castellano

### Requirement: Acceso a los conteos
Todas las rutas de conteos SHALL requerir sesión iniciada. Los errores de validación MUST devolverse con código 422 y mensajes en castellano.

#### Scenario: Sin sesión
- **WHEN** se llama a cualquiera de las rutas de conteos sin sesión iniciada
- **THEN** la API responde 401

### Requirement: Conteos de prueba en desarrollo
El proyecto SHALL incluir un seeder que, solo en los entornos de desarrollo y pruebas, crea conteos inventados de varios días pasados en los lotes de prueba, con al menos un día que cuadra, uno con diferencias, uno incompleto y uno corregido, y con corderos en los lotes que los cuentan. Si ya existe algún conteo, MUST NOT crear ninguno. MUST NOT contener datos reales.

#### Scenario: Ejecutar el seeder
- **WHEN** se ejecutan los seeders en desarrollo sin ningún conteo guardado
- **THEN** hay días de prueba que cuadran, con diferencias, incompletos y corregidos

#### Scenario: Ejecutarlo dos veces
- **WHEN** se ejecuta el seeder otra vez
- **THEN** no se crea ningún conteo nuevo

#### Scenario: Entorno de uso
- **WHEN** se ejecutan los seeders en un entorno que no es de desarrollo ni de pruebas
- **THEN** no se crea ningún conteo

