# historial-conteos Specification

## Purpose
Consultar los conteos de días pasados: lista de días con sus totales y diferencias, gráfico de su evolución, detalle de cada día con los conteos sustituidos, y corrección de un lote ya contado dejando claro qué día se corrige.
## Requirements
### Requirement: Lista de días
El historial (`/rebano/conteo/historial`), accesible desde la pantalla Conteo, SHALL mostrar los días con conteos del periodo elegido, del más reciente al más antiguo. Cada día MUST mostrar la fecha, los totales de adultos, corderos y general de los conteos que valen, y su resultado, y MUST llevar a su detalle. Los días sin conteos MUST NOT aparecer en la lista.

#### Scenario: Día que cuadra
- **WHEN** todos los lotes de un día completo coinciden con lo esperado
- **THEN** el día indica "Cuadra"

#### Scenario: Sin conteos
- **WHEN** no hay conteos en el periodo
- **THEN** se indica que no hay conteos en esas fechas

### Requirement: Diferencias marcadas
Un día con diferencias SHALL marcarse con el color de aviso, un icono y el texto de cuántos faltan y cuántos sobran, sumados por separado. Lo que falta en un lote MUST NOT compensarse con lo que sobra en otro.

#### Scenario: Faltan en un lote y sobran en otro
- **WHEN** en un lote faltan 2 y en otro sobran 2
- **THEN** el día indica "Faltan 2 · Sobran 2", no "Cuadra"

#### Scenario: Baja registrada después
- **WHEN** en un día faltaba 1 y al día siguiente se registra la baja de ese animal
- **THEN** el día sigue indicando "Falta 1"

### Requirement: Días incompletos
Un día SHALL considerarse incompleto si tiene menos lotes contados que el mayor número de lotes previstos de sus conteos vigentes. MUST indicarse cuántos se contaron y MUST NOT mostrar "Cuadra", aunque los contados coincidan. Si hay corderos sin contar en un lote que cuenta corderos, MUST indicarse en el detalle.

#### Scenario: Falta un lote
- **WHEN** en un día se contaron 2 de 3 lotes previstos y los dos coinciden
- **THEN** el día indica "Incompleto: 2 de 3 lotes"

### Requirement: Periodo del historial
El usuario SHALL poder elegir entre 30 días, 3 meses y 1 año, con 30 días por defecto, y pasar al periodo anterior o al siguiente. MUST NOT poder pasarse a un periodo futuro. El periodo MUST guardarse en la dirección.

#### Scenario: Volver del detalle
- **WHEN** el usuario elige 3 meses, abre un día y vuelve atrás
- **THEN** el historial sigue mostrando 3 meses

#### Scenario: Periodo actual
- **WHEN** el periodo mostrado termina hoy
- **THEN** el botón "Siguiente" está desactivado

### Requirement: Gráfico de evolución
El historial SHALL mostrar un gráfico con la evolución de los totales de adultos y de corderos en el periodo elegido. Los días incompletos o sin conteos MUST dejar un hueco y MUST NOT dibujarse como cero ni como una caída. Los días en que no se contó ningún cordero MUST quedar igualmente sin valor de corderos. Las dos series MUST distinguirse por algo más que el color, y el gráfico MUST leerse en modo claro y oscuro, con los colores del tema. Todos los números del gráfico MUST estar también en texto en la lista de días, y el gráfico MUST tener un resumen para el lector de pantalla.

#### Scenario: Día incompleto
- **WHEN** un día del periodo está incompleto
- **THEN** el gráfico deja un hueco en ese día y la lista lo indica como incompleto

#### Scenario: Leer los datos sin el gráfico
- **WHEN** el usuario no puede ver el gráfico
- **THEN** encuentra en la lista los adultos, los corderos, el total y el resultado de cada día

#### Scenario: Pocos datos
- **WHEN** el periodo tiene menos de dos días completos
- **THEN** en lugar del gráfico se indica que hacen falta más conteos

### Requirement: Detalle de un día
El detalle (`/rebano/conteo/historial/:fecha`) SHALL mostrar los totales del día y, por cada lote contado, los adultos contados y los esperados por el censo en aquel momento, la diferencia, los corderos con "Sin comparar", quién lo contó y a qué hora. Si un lote tiene conteos sustituidos, MUST poder desplegarse la lista con el número, el autor y la hora de cada uno. Los conteos que llegaron con la hora del móvil adelantada, valgan o estén sustituidos, MUST llevar una marca visible, con icono y texto, que indique la hora que marcaba el móvil y la que se ha usado.

#### Scenario: Lote con diferencia
- **WHEN** en un lote se contaron 10 adultos y se esperaban 12
- **THEN** se ve "10 contados · 12 en el censo" y "Faltan 2"

#### Scenario: Dos personas contaron el mismo lote
- **WHEN** dos personas contaron el mismo lote ese día
- **THEN** se ve el conteo hecho más tarde y, al desplegar los sustituidos, el de la otra persona con su nombre y su hora

#### Scenario: Hora adelantada
- **WHEN** un conteo llegó a las 20:00 con las 21:00 como hora del móvil
- **THEN** el detalle lo muestra con la marca "Hora del móvil adelantada", las 21:00 que marcaba y las 20:00 que se han usado

#### Scenario: Día sin conteos
- **WHEN** se abre la dirección de un día sin conteos o con una fecha no válida
- **THEN** se indica que ese día no hay conteos, con un enlace al historial

### Requirement: Corregir desde el historial
Cada lote contado del detalle SHALL tener un botón "Corregir" que abre sus adultos y, si el lote cuenta corderos o ese conteo los tiene, sus corderos. El día que se corrige MUST verse destacado al abrir la corrección, con el día de la semana y la fecha, y también en el botón de guardar y en el aviso posterior. La comparación de un día pasado MUST hacerse con los adultos esperados de aquel día, indicándolo. MUST NOT ofrecerse contar un lote que ese día no se contó. Si falla el guardado, MUST conservarse lo escrito.

#### Scenario: Qué día se corrige
- **WHEN** el usuario abre la corrección de un lote de ayer y cambia el número
- **THEN** ve "Ayer" con el día de la semana y la fecha, y el botón "Guardar en el" con esa fecha

#### Scenario: Corregir un día pasado
- **WHEN** el usuario corrige de 10 a 12 los adultos de un lote de ayer en el que se esperaban 12
- **THEN** el lote indica "Cuadra" y el conteo de 10 aparece entre los sustituidos

#### Scenario: Cancelar
- **WHEN** el usuario abre la corrección, cambia el número y cancela
- **THEN** no se guarda nada

#### Scenario: Lote no contado
- **WHEN** un día está incompleto
- **THEN** se indica cuántos lotes faltaron, sin opción de añadirlos

