## Why

Hoy el censo solo sabe dar de alta animales activos: no hay forma de registrar que un animal se ha vendido, ha muerto o se ha sacrificado, ni de guardar las ovejas que ya no están en el rebaño pero cuyo historial interesa conservar. Las altas y bajas son parte de la fase 1 y las necesitan el conteo diario (que compara con los animales activos), el filtro de bajas de Rebaño y, más adelante, la actividad reciente y las estadísticas.

## What Changes

- **Baja de un animal**, uno a uno: motivo (`venta`, `muerte` o `sacrificio`), fecha y, en las muertes, una causa elegida de una lista fija (enfermedad, problemas en el parto, accidente, ataque de animales, vejez, desconocida u otra). Todas las bajas admiten un detalle opcional en texto libre. El animal no se borra: pasa a estado `baja` y conserva su ficha, sus fotos, su genealogía y su lote como dato histórico.
- **Corregir y anular una baja**: se pueden cambiar sus datos, y una baja registrada por error se puede anular, con lo que el animal vuelve a estar activo. La baja anulada no se borra: queda guardada con quién y cuándo la anuló.
- **Alta por compra con fecha y procedencia**: al elegir el origen "Comprada", el animal guarda la fecha de compra (obligatoria en los animales activos) y la procedencia (opcional, texto libre).
- **Alta histórica**: el formulario de alta pregunta si el animal sigue en el rebaño. Si ya no está, se rellenan además los datos de su baja (con la fecha exacta o aproximada: mes y año, o solo el año) y la mayoría de los campos pasan a ser opcionales, porque se rellenan de memoria. El código oficial y el sexo siguen siendo obligatorios.
- **API REST protegida** para dar de baja, corregir y anular bajas. El alta histórica usa la misma ruta que el alta normal y crea el animal y su baja en una sola operación. Las bajas llevan UUID generado en el navegador, preparadas para la fase 2.
- **Ficha del animal**: si está de baja, muestra el motivo, la fecha, la causa y el detalle, con botones para corregir y anular la baja. Si está activo, un botón "Dar de baja". La pestaña Datos muestra la fecha de compra y la procedencia de los animales comprados.
- **Pantalla de baja**: formulario de baja accesible desde la ficha y desde la acción "Baja" del botón ➕ Registrar (que deja de estar marcada como "Próximamente"); desde el menú, primero se elige el animal con el buscador por crotal.
- **Rebaño**: la etiqueta de baja de cada tarjeta indica el motivo.
- **Seeder de desarrollo** con bajas inventadas de cada motivo y alguna alta histórica. De paso, los animales de prueba pasan a tener UUID fijos (mejora pendiente del cambio de lotes), para que los seeders los encuentren aunque se cambie su crotal a mano.
- **Pruebas** del backend (validaciones, reglas de fechas, baja, corrección, anulación, alta histórica, concurrencia con el archivado de lotes y seeders) y del frontend (formulario de baja, alta histórica, campos de compra, ficha y menú Registrar).

## Capabilities

### New Capabilities
- `bajas`: modelo de bajas (motivo, fecha con precisión, causa de muerte, detalle), reglas de fechas, dar de baja, corregir y anular, auditoría, API y bajas de prueba en el seeder.
- `formulario-baja`: en el frontend, la pantalla para dar de baja un animal (eligiéndolo o desde su ficha) y para corregir su baja.

### Modified Capabilities
- `censo`: fecha de compra y procedencia; identificador electrónico y origen opcionales en los animales de baja; el estado deja de ser siempre `activa` al crear (alta histórica); el listado y la ficha de la API incluyen la baja vigente; UUID fijos en el seeder de animales de prueba.
- `formulario-animal`: pregunta "¿Sigue en el rebaño?" en el alta, campos de la baja en el alta histórica con los demás campos opcionales, y campos de fecha de compra y procedencia.
- `ficha-animal`: bloque con los datos de la baja y botones para corregirla o anularla; botón "Dar de baja"; fecha de compra y procedencia en la pestaña Datos; datos que pueden faltar en un alta histórica.
- `rebano`: la etiqueta de baja indica el motivo.
- `navegacion`: la acción "Baja" del menú Registrar ya funciona, y nuevas subpantallas del Rebaño para la baja.
- `lotes`: anular una baja no puede dejar un animal activo en un lote archivado.

## Impact

- **Backend**: migraciones nuevas (tabla `bajas`; columnas `fecha_compra` y `procedencia` en `animales`, y `tipo_electronico` y `origen` que admiten vacío), modelo `Baja`, enumeraciones del motivo y de la causa, servicio que aplica las bajas, controlador, Form Requests y Resource nuevos, cambios en `AnimalController`, `DatosAnimalRequest`, `GuardarAnimalRequest` y `AnimalResource`, rutas nuevas dentro del grupo `auth:sanctum`, seeders (UUID fijos y bajas de prueba) y pruebas.
- **Frontend**: `api/bajas.js`, pantalla de baja, campos de baja reutilizables, cambios en `FormularioAnimal`, `FichaAnimal`, `TarjetaAnimal`, `BuscadorAnimal`, `MenuRegistrar`, textos del animal y rutas de `App.jsx`, y pruebas.
- **Base de datos**: tabla y columnas nuevas. No hay datos reales que migrar; en desarrollo, los animales de prueba creados antes de este cambio no tienen los UUID fijos (ver el plan de migración del diseño).
- Sin dependencias nuevas.

## Fuera de este cambio

- Carga inicial desde una hoja de cálculo (CSV o Excel), también para las ovejas muertas.
- Bajas en grupo (vender o dar por muertos varios animales a la vez) y bajas de corderos.
- Alta por nacimiento desde un parto (llega con la reproducción).
- Aviso al vender un animal en tiempo de espera (llega con la sanidad).
- Mostrar el historial de bajas anuladas y los movimientos en la pestaña Historial de la ficha.
- Actividad reciente en Inicio.
- Precios de compra o de venta de animales.
- Funcionamiento sin conexión (copia local y cola de pendientes).
- La otra mejora pendiente del cambio de lotes (distinguir los motivos de un 422 al archivar): este cambio no añade ningún motivo nuevo para rechazar el archivado, así que no hace falta todavía.
