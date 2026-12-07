## 1. Tablas, enumeraciones y modelos

- [x] 1.1 Crear las enumeraciones `MotivoBaja` (`venta`, `muerte`, `sacrificio`) y `CausaMuerte` (`enfermedad`, `parto`, `accidente`, `ataque_animales`, `vejez`, `desconocida`, `otra`) en `app/Enums`
- [x] 1.2 Sacar la normalización de fechas con precisión (día 1 del mes, 1 de enero) a un método de `PrecisionFecha` y usarlo en `DatosAnimalRequest`, sin cambiar su comportamiento (las pruebas actuales siguen pasando)
- [x] 1.3 Crear la migración que añade `fecha_compra` (date, nulo) y `procedencia` (string(100), nulo) a `animales` y deja `tipo_electronico` y `origen` admitiendo nulo, con su `down()`
- [x] 1.4 Crear la migración de `bajas` (UUID, `animal_id` con `restrictOnDelete` e índice, `motivo`, `fecha`, `precision_fecha`, `causa` y `detalle` nulos, `anulada_el`, `anulada_por`, `creado_por` y `modificado_por` con `nullOnDelete`, timestamps, y la columna generada `animal_vigente_id` con índice único)
- [x] 1.5 Comprobar que la columna generada y su índice único funcionan en SQLite (pruebas) y en MariaDB (desarrollo); si no, quitarla y anotarlo en el diseño
- [x] 1.6 Crear el modelo `Baja` (`HasUuids`, campos asignables sin anulación ni auditoría, `casts`, relaciones `animal()`, `creador()`, `modificador()` y `anulador()`, y `estaVigente()`) y su factoría (con un estado `anulada`)
- [x] 1.7 Añadir a `Animal` las relaciones `bajas()` y `bajaVigente()`, `fecha_compra` y `procedencia` como asignables y el `cast` de `fecha_compra`; añadir a `AnimalFactory` los estados `comprada` (con fecha de compra) e `historico` (sin identificador electrónico ni origen) y que `deBaja()` cree también su baja
- [x] 1.8 Ejecutar `php artisan migrate` en desarrollo y comprobar las tablas en Adminer

## 2. Datos de compra y datos sin saber en el censo (backend)

- [x] 2.1 En `DatosAnimalRequest`, reglas de `fecha_compra` y `procedencia` (solo con origen comprada; fecha obligatoria si el animal será activo; no posterior a hoy) y `tipo_electronico` y `origen` obligatorios solo si el animal será activo, con los mensajes en castellano
- [x] 2.2 Crear la comprobación de orden de fechas con precisión (final del periodo de la posterior contra principio del periodo de la anterior) en un sitio reutilizable, con pruebas unitarias de los casos exactos y aproximados
- [x] 2.3 Aplicarla en `DatosAnimalRequest`: compra no anterior al nacimiento y, al editar un animal de baja, nacimiento y compra no posteriores a su baja vigente
- [x] 2.4 En `AnimalResource`, añadir `fecha_compra`, `procedencia` y `baja` (datos propios en el listado; con `creado_por` en la ficha), y tratar `tipo_electronico` y `origen` como opcionales; cargar `bajaVigente` en `index()` y en `conDetalle()`
- [x] 2.5 Crear en `tests/` la comprobación reutilizable `assertEstadoYBajasCoinciden()`: en toda la base de datos, ningún animal de baja sin baja vigente y ningún animal activo con baja vigente
- [x] 2.6 Pruebas: compra con y sin fecha, fecha de compra con origen nacida, compra anterior al nacimiento, procedencia larga, identificador electrónico obligatorio en un activo, editar una baja sin origen, editar un reactivado sin identificador (422), nacimiento posterior a la baja, compra y baja en el listado y en la ficha, y que editar un animal (activo o de baja, enviando o no `estado`) mantiene estado y baja de acuerdo

## 3. Servicio de bajas

- [x] 3.1 Crear la excepción `BajaNoPermitida` (mensaje y campo, convertida en 422 como `CambioLoteNoPermitido`)
- [x] 3.2 Crear `app/Servicios/Bajas.php` con `darDeBaja()`: transacción, bloqueo de la fila del animal, comprobación de que sigue activo, creación de la baja con auditoría y cambio de estado y `modificado_por` del animal
- [x] 3.3 Añadir `corregir()` (rechaza las anuladas, actualiza `modificado_por` de la baja) y `registrarHistorica()` (crea la baja de un animal recién creado de baja)
- [x] 3.4 Añadir `anular()`: transacción, bloqueo del animal y de su lote, sin cambios si ya estaba anulada, anulación con fecha y usuario, animal activo y, si su lote está archivado, salida del lote con `CambiosLote`
- [x] 3.5 Pruebas del servicio: baja con estado y auditoría, animal ya de baja, el animal conserva su lote, corregir y no corregir una anulada, anular con lote activo (sin movimiento), con lote archivado (con movimiento), sin lote y dos veces, y volver a dar de baja tras anular, comprobando con `assertEstadoYBajasCoinciden()` después de cada operación
- [x] 3.6 Pruebas de fallo a mitad: si falla la escritura de la baja al dar de baja, el animal sigue activo; si falla el cambio del animal al anular, la baja sigue vigente; si falla la salida del lote archivado al anular, no cambia nada

## 4. API de bajas

- [x] 4.1 Crear `DatosBajaRequest` con las reglas comunes (motivo, fecha y precisión sin `desconocida`, normalización, no posterior a hoy, causa obligatoria solo en muertes, detalle de máximo 500, orden respecto al nacimiento y la compra del animal) y los mensajes en castellano; `GuardarBajaRequest` (con `id` UUID no repetido y `animal_id` existente) y `ActualizarBajaRequest`
- [x] 4.2 Crear `BajaController` con `store` (201), `update` y `anular` (200), que llaman al servicio y responden con el animal en formato de ficha
- [x] 4.3 Registrar las rutas dentro del grupo `auth:sanctum` con `{baja}` restringido a UUID y sin ruta de borrar
- [x] 4.4 Pruebas `BajaCrearTest`: datos mínimos, motivo no permitido, muerte sin causa, venta con causa, detalle largo, precisión de mes normalizada, precisión desconocida, fecha futura, antes del nacimiento (exacta y aproximada), antes de la compra, animal inexistente, animal ya de baja, UUID repetido y respuesta con el animal; en los casos de error, comprobar que estado y baja siguen de acuerdo
- [x] 4.5 Pruebas `BajaCorregirTest` y `BajaAnularTest`: cambiar motivo y causa, auditoría de la corrección, corregir una anulada, anular, anular dos veces, lote archivado y respuesta sin baja
- [x] 4.6 Pruebas `BajaRutasTest`: 401 sin sesión en todas las rutas, 404 con una baja inexistente y 405 al borrar
- [x] 4.7 Comprobar a mano en MariaDB, con dos procesos a la vez, que dos bajas del mismo animal dejan una sola vigente y que anular una baja mientras se archiva su lote nunca deja el lote archivado con el animal activo (SQLite ignora los bloqueos)

## 5. Alta histórica (backend)

- [x] 5.1 En `GuardarAnimalRequest`, aceptar el objeto opcional `baja` con las reglas de `DatosBajaRequest` (reutilizadas, no copiadas), hacer opcionales `tipo_electronico`, `origen` y `fecha_compra` cuando viene, y rechazar `lote_id` en ese caso
- [x] 5.2 En `AnimalController::store`, si viene la baja, crear el animal de baja y su baja con `registrarHistorica()` en la misma transacción
- [x] 5.3 Pruebas: alta histórica con los datos mínimos, con lote (422), con una baja no válida (nada guardado), con crotal repetido, estado `baja` enviado sin datos de baja (queda activa) y estado enviado al editar (sin efecto), comprobando con `assertEstadoYBajasCoinciden()` también que un alta histórica rechazada no deja ni animal ni baja
- [x] 5.4 Prueba de fallo a mitad del alta histórica: si falla la escritura de la baja, no queda el animal

## 6. Seeders

- [x] 6.1 Dar a cada animal de `CensoPruebaSeeder` un UUID fijo derivado de su número, comprobar si existe por UUID y saltar los que tengan el crotal ocupado por otro animal; añadir fecha de compra y "Procedencia de prueba" a los comprados
- [x] 6.2 Hacer que `LotesPruebaSeeder` localice los animales por su UUID fijo
- [x] 6.3 Crear `BajasPruebaSeeder` (solo en desarrollo y pruebas): bajas fijas con UUID fijo (venta, muerte con causa y detalle, sacrificio, alguna dentro de un lote) solo para animales activos que nunca han tenido baja, y altas históricas con UUID y crotales de prueba fijos (una con fecha aproximada y datos sin saber), sin duplicarlas
- [x] 6.4 Llamarlo desde `DatabaseSeeder` después de `LotesPruebaSeeder`
- [x] 6.5 Actualizar `CensoPruebaSeederTest` y `LotesPruebaSeederTest` (UUID fijos, crotal cambiado a mano sin duplicar, crotal ocupado sin error) y crear `BajasPruebaSeederTest` (bajas creadas, segunda ejecución sin cambios, baja anulada a mano que no se rehace, nada en un entorno de uso, y estado y baja de acuerdo tras ejecutar todos los seeders)
- [x] 6.6 Ejecutar todas las pruebas del backend (`php artisan test`)
- [x] 6.7 Rehacer la base de datos de desarrollo (`php artisan migrate:fresh --seed`, autorizado por el usuario) solo después de: comprobar que la conexión apunta a la base de datos de `ovidex-dev`, informar al usuario de lo que hay ahora y se va a perder (recuentos por tabla y lo que no venga de los seeders) y revisar si en la carpeta de fotos de desarrollo hay archivos que quedarían huérfanos; esperar su conformidad con ese resumen

## 7. Datos y componentes del frontend

- [ ] 7.1 Crear `src/api/bajas.js` (`darDeBaja`, `corregirBaja`, `anularBaja`) con sus pruebas
- [ ] 7.2 Añadir a `textosAnimal.js` los textos de motivos, causas, "No se sabe" y "No consta", y la forma de mostrar una fecha con precisión de la baja, con sus pruebas
- [ ] 7.3 Sacar los campos de fecha con precisión de `FormularioAnimal` a `CampoFechaPrecision` (con o sin "Desconocida"), sin cambiar el comportamiento del formulario (sus pruebas siguen pasando), y añadir pruebas propias del componente
- [ ] 7.4 Hacer que `BuscadorAnimal` acepte filtrar por estado y que el sexo sea opcional, con sus pruebas
- [ ] 7.5 Crear `src/bajas/CamposBaja.jsx` (motivo, fecha exacta o con precisión, causa solo en muertes y detalle con ayuda por motivo) con sus pruebas

## 8. Pantalla de baja

- [ ] 8.1 Añadir a `App.jsx` las rutas `/rebano/baja`, `/rebano/:id/baja` y `/rebano/:id/baja/editar`
- [ ] 8.2 Crear `FormularioBaja` para dar de baja: campo Animal (fijado o elegido con el buscador de activos), fecha de hoy por defecto, sin motivo elegido, comprobación antes de enviar, UUID generado en el navegador, botón "Dar de baja" en rojo, "Guardando…", "Cancelar", y al terminar `guardarEnCenso()` y ficha sin dejar el formulario en el historial
- [ ] 8.3 Añadir el modo "Corregir baja" (datos de la baja vigente, fecha con precisión, botón "Guardar") y el caso de un animal que ya está de baja al abrir `/rebano/:id/baja`
- [ ] 8.4 Mostrar los errores de la API en su campo y los de `animal_id`, generales, de conexión y del servidor en el aviso de encima del botón
- [ ] 8.5 Pruebas de `FormularioBaja`: animal fijado, elegir animal (sin bajas en el buscador), sin animal, sin motivo, causa solo en muertes y al cambiar a venta, fecha inicial, baja correcta, animal ya de baja, error de fecha en su campo, error de conexión y corrección de una baja aproximada

## 9. Ficha, formulario del animal, Rebaño y menú

- [ ] 9.1 En `FichaAnimal`, bloque "De baja" (motivo, fecha, causa, detalle, quién la registró, "Corregir" y "Anular baja") y botón "Dar de baja" al final de la pestaña Datos para los activos
- [ ] 9.2 Anular desde la ficha con `DialogoConfirmar`: actualizar la ficha y el censo, aviso si el animal ha salido de un lote archivado y aviso de error en el diálogo
- [ ] 9.3 En la pestaña Datos, filas de compra y procedencia para los comprados, "No consta" en el origen sin saber, y sin etiqueta de identificador electrónico si no se sabe
- [ ] 9.4 Pruebas de la ficha: baja por muerte, baja aproximada, corregir, anular, cancelar, lote archivado al anular, error al anular, botón "Dar de baja" solo en activos, animal comprado y alta histórica sin datos
- [ ] 9.5 En `FormularioAnimal`, campos "Fecha de compra" y "Procedencia" con origen comprada (vaciados al cambiar de origen) y su comprobación antes de enviar
- [ ] 9.6 En `FormularioAnimal`, pregunta "¿Sigue en el rebaño?" en el alta, sección Baja con `CamposBaja`, título "Alta histórica", Lote oculto, "No se sabe" en identificador y origen (también al editar una baja), obligatorios ajustados y envío de los dos UUID en una petición
- [ ] 9.7 Pruebas del formulario: campos de compra, compra sin fecha, volver a nacida, elegir alta histórica, alta histórica correcta, sin motivo, volver a "Sí", error de la API en la fecha de baja y edición de una baja con "No se sabe"
- [ ] 9.8 En `TarjetaAnimal`, etiqueta "Baja: venta", "Baja: muerte" o "Baja: sacrificio", con su prueba
- [ ] 9.9 En `MenuRegistrar`, la acción "Baja" enlaza a `/rebano/baja`; actualizar sus pruebas

## 10. Comprobación final

- [ ] 10.1 Ejecutar las pruebas y el linter del frontend (`npm test` y `npm run lint`) y las del backend
- [ ] 10.2 Probar a mano en el móvil (o en el modo móvil del navegador), en modo claro y oscuro: dar de baja desde la ficha y desde el menú, corregir, anular (con el lote activo y con el lote archivado), alta por compra y alta histórica con fecha aproximada
  - Revisar que el botón rojo "Dar de baja" no queda junto a "Editar" ni se pulsa por error, y el contraste del bloque "De baja" en los dos modos
  - Comprobar que el buscador del campo Animal abre el teclado numérico y no ofrece bajas
- [ ] 10.3 Revisar que no hay datos reales en el código, las pruebas ni los seeders
