## Why

Contar los animales de cada lote al encerrarlos es la tarea más frecuente en la explotación, y hoy la app no permite apuntarla. El censo ya sabe cuántos animales activos hay en cada lote (con las altas, las bajas y los movimientos), así que se puede comparar con lo contado y avisar en el momento si falta o sobra alguno.

## What Changes

- **Pantalla de conteo** desde el botón ➕ → Conteo, pensada para el móvil y para usarla con una mano: una tarjeta por lote con números grandes, botones − / + y un botón "Están todos" que pone el número del censo con un toque. Los campos empiezan vacíos: un lote sin tocar queda "sin contar", nunca como si cuadrara.
- **Comparación de adultos con el censo** (ovejas y carneros activos del lote): cada tarjeta indica "Cuadra", "Faltan N" o "Sobran N". Una diferencia no impide guardar ni cambia el censo.
- **Se guarda la foto del momento**: junto a lo contado se guarda cuántos adultos esperaba el censo entonces. Las altas, bajas y movimientos posteriores no cambian las diferencias de los conteos ya guardados.
- **Corderos sin comparar**: en los lotes que cuentan corderos se apuntan aparte y suman en los totales, pero se muestran como "sin comparar". Sin apuntar significa "sin contar", que no es lo mismo que cero.
- **Totales automáticos** de adultos, corderos y general, indicando los lotes que faltan por contar.
- **Dos personas a la vez**: se guarda lote a lote, así que los lotes contados por cada una se juntan en el mismo día. Si las dos cuentan el mismo lote, vale el conteo hecho más tarde según la hora del móvil, no el que llega más tarde al servidor. El otro se conserva y se puede consultar.
- **Un conteo nunca se rechaza por la hora del móvil**: si llega con más de 2 minutos de adelanto respecto a la del servidor, se guarda igual, se usa la hora del servidor para decidir cuál vale y el detalle del día lo indica con una marca.
- **Correcciones sin perder nada**: corregir guarda un conteo nuevo que sustituye al anterior. Se puede corregir un lote ya contado otro día, pero no crear el conteo de un día olvidado.
- **Reenvíos sin duplicados**: cada conteo lleva un UUID y su hora, generados en el navegador. Si llega dos veces, la segunda se da por buena sin guardar nada más.
- **Aviso de animales sin lote**: no se cuentan, pero la pantalla indica cuántos quedan fuera y enlaza a ellos.
- **Historial**: lista de días con sus totales y las diferencias marcadas, detalle de cada día con los conteos sustituidos, y gráfico de la evolución de los totales.

## Capabilities

### New Capabilities
- `conteo-diario`: datos de un conteo, cuál vale cuando hay varios del mismo lote y día, correcciones, reenvíos sin duplicar, comparación guardada con el censo y API protegida; conteos de prueba en desarrollo.
- `pantalla-conteo`: pantalla para contar los lotes de hoy desde el móvil, con comparación al momento, totales, borrador, guardado y avisos.
- `historial-conteos`: lista de días, gráfico de evolución, detalle de un día y corrección de conteos ya guardados.

### Modified Capabilities
- `navegacion`: la acción "Conteo" del menú Registrar ya funciona, y nuevas subpantallas del Rebaño para el conteo y su historial.
- `autenticacion`: en todas las pantallas, un 502, 503 o 504 (la API está parada) se trata como que no se puede conectar con el servidor, sin cerrar la sesión.

## Impact

- **Backend**: tabla nueva `conteos`, modelo, servicio que guarda los conteos, controlador, Form Requests, Resource, rutas dentro del grupo `auth:sanctum`, seeder de conteos de prueba y pruebas.
- **Frontend**: `api/conteos.js`, `ConteosProvider` (conteos de hoy y borrador), funciones de cálculo, pantallas de conteo, historial y detalle de un día, cambios en `MenuRegistrar` y rutas de `App.jsx`, y pruebas.
- **Dependencia nueva**: Recharts, ya prevista en el stack. Se descarga solo al abrir el historial. Antes de instalarla se comprueba que está mantenida; se instala con versión exacta y se pasa `npm audit`.
- **Base de datos**: solo una tabla nueva; no cambia ninguna existente.

## Fuera de este cambio

- Comparar los corderos con los partos (llega con la fase de reproducción).
- Funcionamiento sin conexión: copia local, cola de pendientes y sincronización (fase 2). Aquí solo se deja preparado; hasta entonces, para guardar hace falta conexión con el servidor.
- Conservar el borrador al recargar o cerrar la app (llega con la copia local de la fase 2).
- Crear el conteo de un día olvidado y borrar conteos.
- Identificar qué animal falta, o dar de baja o mover animales desde el propio conteo.
- Notas en los conteos.
- Recordatorio si no se ha contado, y conteos en la actividad reciente de Inicio.
- Exportar el historial.
