## 1. Tabla y modelo

- [x] 1.1 Crear la migración de `conteos` (columnas de la decisión 1, `lote_id` con `restrictOnDelete`, `creado_por` con `nullOnDelete` e índice `fecha` + `lote_id` + `ordenado_el`), con su `down()`
- [x] 1.2 Crear el modelo `Conteo` (UUID del cliente, `casts`, relaciones `lote()` y `creador()`, autor no asignable en bloque) y su factoría con datos inventados (con los estados `adelantado` y `conCorderos`)
- [x] 1.3 Ejecutar `php artisan migrate` en desarrollo y comprobar la tabla en MariaDB

## 2. Servicio de conteos

- [x] 2.1 Crear en `app/Servicios/Conteos.php` la elección del conteo vigente (`ordenado_el`, después `contado_el` y después `id`) en un único sitio, con pruebas de orden de llegada, empates y lotes distintos
- [x] 2.2 Añadir `guardar()`: transacción, orden por `contado_el`, autor de la sesión y devolución de los vigentes de cada lote y fecha
- [x] 2.3 Añadir las reglas de fecha: día local de `contado_el`, corrección de un día pasado solo si ya hay conteo, y copia de `adultos_esperados` y `lotes_previstos` del vigente
- [x] 2.4 Añadir la hora adelantada por encima de 2 minutos: `ordenado_el` con la hora del servidor, `contado_el` sin tocar, fecha ajustada si es de un día futuro y ningún rechazo por la hora
- [x] 2.5 Añadir los reenvíos: mismo UUID con los mismos datos, mismo UUID con otros datos (422) y repetición única si otra petición se adelanta (`UniqueConstraintViolationException` o error 1020 de MariaDB)
- [x] 2.6 Pruebas del servicio: conteo que llega días después, 00:30 hora local (cae en el día del móvil y no en el de UTC), corrección de un día pasado, día olvidado, conteo y corrección en la misma petición, reenvío total y parcial, hora adelantada (dentro y justo por encima del margen, una hora, un día, no gana siempre, con su corrección y reenviada), y nada guardado si uno falla

## 3. API

- [x] 3.1 Crear `GuardarConteosRequest` (entre 1 y 100, reglas por campo, `contado_el` con desfase obligatorio y sin límite por la hora) con mensajes en castellano
- [x] 3.2 Crear `ConteoResource` (lote, autor, `vigente`, `sustituidos`, `hora_adelantada`) sin esperados ni diferencia de corderos
- [x] 3.3 Crear `ConteoController` con `store` (201 o 200), `index` (periodo de hasta 366 días) y `show` (día completo), y sus rutas dentro de `auth:sanctum`, con `{fecha}` restringida a `AAAA-MM-DD`
- [x] 3.4 Pruebas `ConteoGuardarTest`: datos mínimos, corderos nulos y cero, números no válidos, autor, lote inexistente y archivado, corderos en un lote que no los cuenta, hora adelantada guardada y marcada, errores por posición, reenvío (200) y respuesta con el conteo de otra persona
- [x] 3.5 Pruebas `ConteoConsultarTest`: periodo solo con vigentes, orden, periodo no válido, detalle con sustituidos, día vacío, y esperados sin cambios tras una baja y un movimiento posteriores
- [x] 3.6 Pruebas `ConteoRutasTest`: 401 sin sesión en todas las rutas y 405 en `PUT` y `DELETE`
- [x] 3.7 Crear en `tests/Manual` la comprobación con dos procesos en MariaDB: la misma petición a la vez no duplica ni da error, y dos personas a la vez conservan los dos conteos. Limpiar solo lo creado por la prueba

## 4. Seeder

- [x] 4.1 Crear `ConteosPruebaSeeder` (solo en desarrollo y pruebas, nada si ya hay conteos): días que cuadran, con diferencias, incompletos, corregidos y uno con la hora adelantada, y corderos donde se cuentan
- [x] 4.2 Llamarlo desde `DatabaseSeeder` después de `BajasPruebaSeeder`, y crear sus pruebas (contenido, segunda ejecución y entorno de uso)
- [x] 4.3 Ejecutar todas las pruebas del backend y lanzar solo este seeder en desarrollo

## 5. Datos y cálculos del frontend

- [x] 5.1 Crear `src/api/conteos.js` (`guardarConteos`, `listarConteos`, `obtenerConteosDelDia`) con sus pruebas
- [x] 5.2 Crear `src/conteos/resumen.js`: diferencia y su texto, totales, faltan y sobran por separado, y día incompleto, con sus pruebas
- [x] 5.3 Crear `src/conteos/lotesPrevistos.js`: separar previstos y vacíos a partir de lotes, recuentos y conteos de hoy, con sus pruebas
- [x] 5.4 Crear `src/conteos/borrador.js`: UUID y momento nuevos al cambiar un número, los mismos al reintentar, momento posterior al del conteo corregido, fecha del momento y esperado que se mantiene si solo cambian los corderos, con sus pruebas
- [x] 5.5 Crear `ConteosProvider` con los conteos de hoy, el borrador y el guardado; recargar al entrar y al volver a la app sin borrar el borrador; añadirlo a `App.jsx` dentro de `LotesProvider`, con sus pruebas

## 6. Pantalla de conteo

- [x] 6.1 Crear `CampoNumero` (− / número / +, botones de 56 px, número de 32 px, teclado numérico, selección al enfocar, límites y nombre accesible) con sus pruebas
- [x] 6.2 Crear `TarjetaConteo`: censo, "Están todos", resultado, corderos "Sin comparar", autor y hora, conteo de otra persona y error, con sus pruebas
- [x] 6.3 Crear la pantalla `Conteo` con fecha, progreso, tarjetas, "Lotes vacíos", aviso de animales sin lote y estados de carga, error y sin lotes
- [x] 6.4 Añadir la barra fija con los totales y el botón de guardar, respetando la barra de navegación y el botón ➕
- [x] 6.5 Conectar el guardado: solo lo cambiado, adultos obligatorios, "Guardando…", aviso con las diferencias, errores por lote, error de conexión, aviso si vale el conteo de otra persona y aviso de hora del móvil adelantada
- [x] 6.6 Añadir la ruta `/rebano/conteo`, enlazar "Conteo" en `MenuRegistrar` y actualizar sus pruebas
- [x] 6.7 Pruebas de la pantalla: lote sin tocar, guardar por partes, corregir hoy, corregir solo corderos, reintento con el mismo UUID, cambio tras un fallo, salir y volver, medianoche y animales sin lote

## 7. Historial

- [x] 7.1 Crear las utilidades del periodo (30 días, 3 meses, 1 año, anterior y siguiente) con sus pruebas
- [x] 7.2 Crear `HistorialConteos` con la lista de días, el selector de periodo en la dirección y los estados de carga, error y vacío, con sus pruebas
- [x] 7.3 Comprobar que Recharts está mantenida (publicaciones recientes, sin avisos de abandono) y es compatible con la versión de React del proyecto; instalarla con versión exacta (`npm install --save-exact`) y pasar `npm audit`, informando del resultado
- [x] 7.4 Crear `GraficoConteos`: dos series distinguibles sin color, huecos en los días incompletos, modo claro y oscuro, y mensaje con pocos datos
- [x] 7.5 Crear `DiaConteo` con los totales, los lotes, la marca de hora adelantada, los conteos sustituidos desplegables y el caso de un día sin conteos, con sus pruebas
- [x] 7.6 Crear la hoja "Corregir" con `CampoNumero`, comparando con lo esperado aquel día; si el día es hoy, actualizar también `ConteosProvider`. Añadir sus pruebas
- [x] 7.7 Añadir las rutas del historial con `lazy()` y el enlace "Historial" en la pantalla de conteo; comprobar con `npm run build` que Recharts queda en un archivo aparte

## 8. Comprobación final

- [x] 8.1 Ejecutar `npm test`, `npm run lint`, `npm run format:check` y `php artisan test`
- [x] 8.2 Probar a mano en el navegador del PC, en modo claro y oscuro: contar con "Están todos", con diferencia, con corderos, por partes, corregir hoy y un día pasado, y ver el historial
- [x] 8.3 Probar con dos usuarios a la vez: lotes distintos y el mismo lote
- [x] 8.4 Probar un guardado con el servidor parado y reintentar al encenderlo, comprobando que no se duplica
- [x] 8.5 Revisar que no hay datos reales en el código, las pruebas ni los seeders
- [x] 8.6 Anotar en `docs/comprobaciones-movil.md` lo que hay que probar en un móvil real (fase 2)
- [x] 8.7 Tratar 502, 503 y 504 como error de conexión en el cliente de la API, con sus pruebas, y repetir las comprobaciones del frontend
