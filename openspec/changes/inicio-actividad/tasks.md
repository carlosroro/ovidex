## 1. Editar solo lo modificado

- [x] 1.1 Animales, API: con la ficha bloqueada (lote → animal), juntar lo guardado con lo recibido, quitar lo que depende del sexo y del origen, validar con las reglas de siempre y guardar solo lo que cambia (decisión 15)
- [x] 1.2 Lotes, API: igual con su fila, sin poner «no» en los corderos si no se envía
- [x] 1.3 Bajas, API: igual al corregir, bloqueando el animal y después la baja, y quitando la causa si el motivo no es muerte
- [x] 1.4 Pruebas de animales: formulario antiguo que no deshace la raza de otra persona, mismo campo, vaciar, fecha con precisión, ficha resultante no válida, pasar a hembra, origen sin compra, lote no enviado, todos los campos y sin cambios
- [x] 1.5 Pruebas de lotes: formulario antiguo, corderos no enviados (sustituye a la prueba actual), nombre vacío y sin cambios
- [x] 1.6 Pruebas de bajas: formulario antiguo, solo la causa, de muerte a venta, a muerte sin causa, baja resultante no válida, anulada y sin cambios
- [x] 1.7 Formularios de animal, de lote y de corregir baja: enviar con `PATCH` solo lo cambiado, no llamar si no hay cambios y repetir los campos de un envío dudoso, compartiendo la comparación con material
- [x] 1.8 Pruebas de los formularios: un campo, fecha y precisión, espacios de más, sin cambios, envío dudoso y error 422 en un campo no enviado. Actualizar las que esperan la ficha entera
- [x] 1.9 Probar con dos usuarios contra la base de datos de desarrollo el caso del formulario antiguo, en animales, lotes y bajas

## 2. Tabla y registro

- [x] 2.1 Crear la enumeración `TipoActividad` con los tipos de la decisión 3
- [x] 2.2 Crear la migración de `actividades` con sus tres índices y su `down()`, y el modelo `Actividad` con sus `casts` y relaciones. Añadir `lote` al `morphMap`
- [x] 2.3 Crear la migración que añade `tanda_id` (nula, con índice) a `fotos`, con su `down()`
- [x] 2.4 Crear `app/Servicios/RegistroActividad.php`: `registrar()`, con error si no hay transacción, y el registro de una tanda con `upsert`
- [x] 2.5 Crear un ayudante que compare un modelo antes y después y devuelva la lista de cambios: fecha y precisión juntas, y notas y detalle sin valores. Con sus pruebas
- [x] 2.6 Pruebas de la tabla y del registro: tipo y operación repetidos, tanda repetida y autor sin usuario
- [x] 2.7 Ejecutar `php artisan migrate` en desarrollo y comprobar la tabla y los índices en MariaDB

## 3. Animales, lotes y carga

- [x] 3.1 Separar `CambiosLote::mover()` (registra) de `aplicarMovimiento()` (no registra) y usar este en el alta, la edición, la anulación y la carga
- [x] 3.2 Registrar el movimiento suelto: uno, varios, sacar del lote y ninguno que cambie
- [x] 3.3 Registrar el alta y el alta histórica de un animal
- [x] 3.4 Registrar la edición de un animal con sus cambios, con el lote entre ellos y con los campos que se vacían solos (reproductor y datos de compra)
- [x] 3.5 Lotes: crear dentro de una transacción, y registrar crear, editar, archivar y reactivar
- [x] 3.6 Registrar la carga desde Excel como una sola entrada
- [x] 3.7 Pruebas de cada operación, sin cambios y en grupo, y de que al enviar solo el sexo o solo el origen la entrada tiene también, con su valor anterior, lo que se ha vaciado, comprobando que las pruebas actuales pasan sin cambiar lo que comprueban

## 4. Bajas, conteos, material y fotos

- [x] 4.1 Registrar dar de baja, corregir (con sus cambios, también la causa si se vacía sola) y anular (con el lote del que sale, si estaba archivado)
- [x] 4.2 Registrar los conteos: una entrada por envío y día, solo con los nuevos y con el número de correcciones
- [x] 4.3 Registrar el alta y los cambios de material, salvo los que no cambian ningún valor
- [x] 4.4 Admitir `tanda_id` al subir fotos de animales y de material, y registrar la tanda como primera instrucción de la transacción
- [x] 4.5 Registrar el borrado de fotos de animales, dentro de una transacción, y de material
- [x] 4.6 Pruebas de cada operación: causa vaciada con su valor anterior al enviar solo el motivo, reenvíos, conteo que llega tarde, hora en que se hizo y hora de llegada, varios días en un envío, hora adelantada, fotos con y sin tanda y tanda no válida

## 5. Que no se olvide ninguna

- [x] 5.1 Prueba de todo o nada: con un registro que falla, ninguna operación guarda nada; si falla la operación, no queda entrada
- [x] 5.2 Prueba del inventario de rutas: toda ruta que modifica datos está en la lista con sus tipos o como «sin actividad», y todos los tipos aparecen en alguna ruta. Su mensaje explica qué hacer
- [x] 5.3 Comprobar que la 5.2 falla al añadir una ruta inventada, y quitarla
- [x] 5.4 Añadir a CLAUDE.md una línea con la regla para los módulos nuevos

## 6. Consulta

- [x] 6.1 Crear la consulta por partes con `cursorPaginate()`, cargando de una vez autores, fichas y nombres de lotes, madres y padres
- [x] 6.2 Crear los detalles por módulo con sus marcas: bajas, conteos (con la regla de `Conteos`), fotos (añadidas y borradas de cada tanda) y material. Para contar las borradas, migración que añade `tanda_id` (nula, con índice) a `actividades`, usada por `foto_borrada` en lugar de `datos`
- [x] 6.3 Crear la petición (`cantidad` y `cursor` validados), el recurso, el controlador y la ruta `GET /api/actividad` dentro de `auth:sanctum`
- [x] 6.4 Pruebas de la consulta: orden, partes, mismo momento, entrada nueva entre dos partes, última parte, 401, 405 y 422
- [x] 6.5 Pruebas de todas las marcas de la decisión 7, y de que una baja corregida conserva en su entrada los datos originales. En fotos: una borrada, todas borradas, tanda de varios animales y cara sustituida
- [x] 6.6 Prueba de que el número de consultas es el mismo con 10 entradas que con 100

## 7. MariaDB

- [ ] 7.1 Crear `tests/Manual/concurrencia-actividad.php` y su proceso hijo: dos fotos de la misma tanda a la vez (en el mismo animal, en dos animales y en un material), dos ediciones a la vez del mismo animal, del mismo lote y de la misma baja, en el mismo campo y en campos distintos, y el mismo conteo a la vez. Limpiar solo lo creado por la prueba
- [ ] 7.2 Documentarlo en `tests/Manual/README.md` con el resultado correcto y sus contrapruebas: registrar la tanda al final de la transacción y editar sin bloquear
- [ ] 7.3 Ejecutar el script y cada contraprueba, y dejar el código como estaba
- [ ] 7.4 Repetir los scripts de concurrencia de lotes, bajas, conteos y material
- [ ] 7.5 Medir la consulta con 100.000 entradas inventadas, reciente y muy antigua, comprobando el índice con `EXPLAIN`. Borrar solo esas entradas al terminar

## 8. Actividad de prueba

- [ ] 8.1 Crear `ActividadPruebaSeeder` (decisión 14), llamarlo desde `DatabaseSeeder` y probar su contenido, la segunda ejecución y el entorno de uso
- [ ] 8.2 Ejecutar todas las pruebas del backend y lanzar solo este seeder en desarrollo

## 9. Datos y textos en el frontend

- [ ] 9.1 Crear `src/api/actividad.js` con sus pruebas
- [ ] 9.2 Crear `ActividadProvider`: primera parte, ver más, actualizar con las mismas que había (máximo 100) y fallos sin perder lo cargado. Con sus pruebas
- [ ] 9.3 Crear `actividad/tipos.js` con el icono, el texto y el enlace de cada tipo, las marcas, los cambios y el tipo desconocido. Reutilizar los textos de `material/historial.js`
- [ ] 9.4 Pruebas de los textos: singular y plural, grupos, uno o dos campos y más de dos, fotos con una o todas borradas, cada marca, cada enlace (también sacar un grupo de su lote y las tres cargas: activos, bajas y mezcla), llegada tardía, hora adelantada, y que todos los casos de `TipoActividad.php` tienen texto
- [ ] 9.5 Enviar la tanda desde la cola de fotos: una por visita a la ficha y una por recorrido completo. Con sus pruebas

## 10. Pantallas

- [ ] 10.1 Crear el componente de una entrada (icono, autor, texto, hora, marca y enlace) y la lista
- [ ] 10.2 Crear la pantalla `/actividad` agrupada por días, con «Ver más» y sus errores, y destacar «Inicio» en la barra
- [ ] 10.3 Crear en Inicio la cabecera con la fecha y el saludo, y las cifras con sus enlaces
- [ ] 10.4 Añadir el buscador con los resultados debajo
- [ ] 10.5 Añadir el conteo de hoy
- [ ] 10.6 Añadir la actividad reciente, con sus estados de carga, error y vacía
- [ ] 10.7 Pruebas de Inicio: cifras, cargando sin ceros, buscador, cada estado del conteo, fallo de un solo bloque y nada de módulos que no existen
- [ ] 10.8 Pruebas de la actividad: días según la hora del móvil, ver más, fallo al ver más, volver de una ficha y marca actualizada

## 11. Comprobación final

- [ ] 11.1 Ejecutar `npm test`, `npm run lint`, `npm run format:check`, `npm run build` y `php artisan test`
- [ ] 11.2 Probar a mano en el navegador, en modo claro y oscuro, todas las operaciones y su entrada, su enlace y su marca
- [ ] 11.3 Probar con dos usuarios a la vez: lo que hace uno aparece en el Inicio del otro al volver a la app
- [ ] 11.4 Probar a mano el formulario antiguo con dos pestañas, en un animal, en un lote y en la corrección de una baja: abrir la misma ficha en las dos, cambiar un campo en la primera y otro distinto en la segunda, y comprobar que quedan los dos cambios y que cada entrada tiene solo el suyo
- [ ] 11.5 Probar Inicio con el servidor parado y al recuperarlo
- [ ] 11.6 Repasar la línea de CLAUDE.md añadida en la 5.4, por si con el cambio terminado le falta algún paso de la decisión 9
- [ ] 11.7 Revisar que no hay datos reales en el código, las pruebas ni el seeder
- [ ] 11.8 Anotar en `docs/comprobaciones-movil.md` lo que hay que probar en un móvil real: teclado y resultados del buscador, lectura a pleno sol y de noche, volver con el gesto atrás y actualizar al volver a la app
