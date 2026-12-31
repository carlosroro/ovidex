## 1. Tablas y modelos

- [x] 1.1 Crear las enumeraciones `CategoriaMaterial` y `EstadoMaterial`, cada una con sus valores, su `texto()` y el orden en que se muestran, y `TipoOperacionMaterial`
- [x] 1.2 Crear la migración de `materiales` (columnas de la decisión 1, `precio_unitario` DECIMAL(13,6), `foto_principal_id` con `nullOnDelete`), con su `down()`
- [x] 1.3 Crear las migraciones de `operaciones_material` y `cambios_material` (decisión 4), con el índice por material y hora, el único por operación y campo, y su `down()`
- [x] 1.4 Crear el modelo `Material` (normalización de nombre y ubicación, `casts` con el precio como texto de 6 decimales, relaciones, `TieneFotos` y `carpetaFotos()`), añadirlo al `morphMap` y crear su factoría con datos inventados
- [x] 1.5 Crear los modelos `OperacionMaterial` y `CambioMaterial` con sus relaciones
- [x] 1.6 Pruebas de los modelos: precio guardado y leído sin perder decimales, normalización, y nombre de la carpeta (tildes, símbolos, nombre sin caracteres válidos y nombres repetidos)
- [x] 1.7 Ejecutar `php artisan migrate` en desarrollo y comprobar en MariaDB las tablas y que el precio conserva sus 6 decimales

## 2. Hora del móvil

- [x] 2.1 Extraer de `Conteos` a `App\Utilidades\HoraDelMovil` el margen de 2 minutos y el cálculo de `ordenado_el`, incluida la excepción de las correcciones, con sus pruebas
- [x] 2.2 Usarla en `Conteos` sin cambiar ninguna de sus pruebas, y repetir `concurrencia-conteos.php` en MariaDB

## 3. Servicio de materiales

- [x] 3.1 Crear `app/Servicios/Materiales.php` con `crear()`: material, operación de alta con una fila por campo, reenvío reconocido por sus datos, 422 con otros datos y repetición única con la clave repetida o el error 1020
- [x] 3.2 Añadir `cambiar()`: bloqueo del material como primera instrucción, reenvíos, comparación campo a campo, historial, `ultimo_cambio_el` y `modificado_por`
- [x] 3.3 Añadir a `cambiar()` el renombrado de la carpeta, al final y solo si el nombre se ha aplicado y ha cambiado, y hacer genérico el mensaje de `CarpetaFotosNoRenombrable`
- [x] 3.4 Añadir a `cambiar()` la foto principal: foto de otro material o inexistente (422) y foto borrada entretanto (sin aplicar)
- [x] 3.5 Pruebas de `crear()`: datos mínimos, reenvío, reenvío tras una edición, mismo UUID con otros datos y nada guardado si falla el historial
- [x] 3.6 Pruebas de `cambiar()`: campos distintos, mismo campo en orden y al revés, aplicado en parte, confirmar el mismo valor, empate de hora, edición con hora anterior a la del alta, fecha y precisión juntas, reenvío con `sin_aplicar`, y hora adelantada dentro y fuera del margen
- [x] 3.7 Prueba de que el resultado final es el mismo con los mismos cambios en todos los órdenes de llegada posibles

## 4. API

- [x] 4.1 Crear las reglas comunes de los campos y los Form Requests de alta y de cambio (precio como texto, hora con diferencia horaria, campos desconocidos rechazados, al menos un campo), con mensajes en castellano
- [x] 4.2 Crear `MaterialResource` (listado y ficha), con la foto principal elegida y la que se muestra, y el recurso de las operaciones del historial
- [x] 4.3 Crear `MaterialController` con `index`, `opciones`, `show`, `store` (201 o 200) y `cambiar`, y sus rutas dentro de `auth:sanctum` restringidas a UUID
- [x] 4.4 Pruebas de alta y de cambios por la API: validación de cada campo, precio como número, demasiados decimales, precio vacío y cero, fecha de compra, autor de la sesión y códigos de respuesta
- [x] 4.5 Pruebas de consulta: listado completo con archivados, ficha con fotos e historial, y opciones iguales a las enumeraciones
- [x] 4.6 Pruebas de rutas: 401 sin sesión en todas, 404 y 405 en `PUT` y `DELETE`

## 5. Fotos del material

- [x] 5.1 Añadir a `Materiales` `subirFoto()` y `borrarFoto()`: bloqueo del material, material releído para calcular la carpeta, operación en el historial y archivos al final
- [x] 5.2 Cambiar `AlmacenFotos::borrar()` para borrar los archivos con `DB::afterCommit()`, sin cambiar las pruebas de fotos de animales
- [x] 5.3 Crear la petición de subida que solo admite `galeria` y la ruta `POST /api/materiales/{material}/fotos`, y hacer que `FotoController::destroy()` delegue en `Materiales` si la foto es de un material
- [x] 5.4 Pruebas: subir, tipo no permitido, UUID repetido, archivado, borrar, historial, foto principal (más reciente, elegida y borrada), carpeta, cambio de nombre, 409 sin guardar nada y cambio de nombre no aplicado

## 6. Concurrencia en MariaDB

- [x] 6.1 Crear `tests/Manual/concurrencia-material.php` y su proceso hijo: la misma alta a la vez, el mismo cambio a la vez, cambios de campos distintos a la vez, mismo campo con el orden de llegada invertido, y foto que llega mientras se cambia el nombre. Limpiar solo lo creado por la prueba
- [x] 6.2 Documentarlo en `tests/Manual/README.md` con el resultado correcto y sus contrapruebas: sin repetir el alta, sin bloquear el material y calculando la carpeta con el material sin releer
- [x] 6.3 Ejecutar el script y cada contraprueba, y dejar el código como estaba

## 7. Seeder

- [x] 7.1 Crear `MaterialPruebaSeeder` (decisión 11) usando el servicio, llamarlo desde `DatabaseSeeder` y crear sus pruebas (contenido, segunda ejecución y entorno de uso)
- [x] 7.2 Ejecutar todas las pruebas del backend y lanzar solo este seeder en desarrollo

## 8. Dinero en el frontend

- [x] 8.1 Crear `src/utilidades/dinero.js` con `BigInt`: leer un importe escrito, formatearlo en español, convertir un total en precio por unidad, y calcular el valor y las sumas
- [x] 8.2 Pruebas: formatos admitidos y no admitidos, miles con cuatro cifras, medio céntimo hacia arriba, «≈», importes máximos y que el total vuelve exacto con todas las cantidades de 1 a 9999 y varios totales

## 9. Datos del material en el frontend

- [x] 9.1 Crear `src/api/materiales.js` (listar, opciones, obtener, crear, cambiar y subir foto) con sus pruebas
- [x] 9.2 Pasar el orden por nombre de `LotesProvider` a una utilidad común y crear `MaterialProvider` y `useMaterial()` con `useListaCompleta` y las opciones, con sus pruebas; añadirlo a `App.jsx`
- [x] 9.3 Crear las funciones de filtrado, ubicaciones sin repetir, nombre repetido y valor por categoría, con sus pruebas
- [x] 9.4 Crear las funciones del formulario: campos que han cambiado, hora posterior al último cambio visto y qué se envía al reintentar, con sus pruebas

## 10. Almacén y lista

- [x] 10.1 Sacar de `PestanasRebano` un componente común de pestañas con enlaces, y usarlo en Rebaño y en Almacén
- [x] 10.2 Añadir las rutas del Almacén en `App.jsx` y la pantalla vacía de Alimentación. Las de alta, edición y ficha se añaden con su pantalla (11.2 y 12.3)
- [x] 10.3 Crear la tarjeta de material y la lista con búsqueda, filtros en la dirección y estados de carga, error, vacío y sin resultados
- [x] 10.4 Añadir el valor total y el desplegable por categoría, con los materiales sin precio: «Valor del inventario» sin filtros, «Valor de lo mostrado» con búsqueda o filtros, y el aviso al ver los archivados
- [x] 10.5 Pruebas de la lista: filtros combinados, volver de una ficha, categoría nueva en la API, valor sin filtros, con filtro, con búsqueda y viendo los archivados

## 11. Formulario

- [x] 11.1 Crear el campo de precio (por unidad o por el total, conversión al cambiar de modo y resultado al momento) con sus pruebas
- [x] 11.2 Crear el formulario de alta y edición con los componentes existentes, sugerencias de ubicación y errores por campo, y añadir sus rutas en `App.jsx`
- [x] 11.3 Añadir el aviso de nombre repetido con `DialogoConfirmar`
- [x] 11.4 Conectar el guardado: solo lo cambiado, reintento con el mismo envío, alta corregida que sí había llegado y paso a la ficha de los campos sin aplicar (los avisa la ficha, 12.3)
- [x] 11.5 Pruebas del formulario: alta, edición de un campo, sin cambios, precio sin tocar al cambiar la cantidad, error de conexión y reintentos

## 12. Ficha, fotos e historial

- [x] 12.1 Generalizar `useSubidasFotos` para que reciba cómo subir y cómo recargar, y adaptar la ficha del animal y el recorrido sin fotos sin cambiar lo que comprueban sus pruebas
- [x] 12.2 Añadir a `VisorFotos` la acción opcional «Usar como principal», con sus pruebas
- [x] 12.3 Crear la ficha con los datos, los importes y los estados de carga, error e inexistente, y añadir su ruta en `App.jsx`. Avisar de los campos sin aplicar que pasa el formulario
- [x] 12.4 Añadir archivar, con `DialogoConfirmar`, y reactivar
- [x] 12.5 Añadir la galería y la foto principal, tratando como borrada una foto que ya no existe
- [x] 12.6 Añadir el historial con palabras, los cambios no aplicados, la hora adelantada y «Ver todo»
- [x] 12.7 Pruebas de la ficha: datos, archivar, cancelar, fallo de conexión, foto principal e historial

## 13. Comprobación final

- [x] 13.1 Ejecutar `npm test`, `npm run lint`, `npm run format:check`, `npm run build` y `php artisan test`
- [x] 13.2 Probar a mano en el navegador, en modo claro y oscuro: alta con precio por el total, cambio de cantidad, filtros, fotos, cambio de nombre con fotos, archivar y reactivar
- [x] 13.3 Probar con dos usuarios a la vez: campos distintos y el mismo campo
- [x] 13.4 Probar un guardado con el servidor parado y reintentar al encenderlo, comprobando que no se duplica
- [x] 13.5 Añadir una categoría de prueba en `CategoriaMaterial`, comprobar que aparece en toda la app sin tocar nada más, y quitarla
- [x] 13.6 Revisar que no hay datos reales en el código, las pruebas ni el seeder
- [x] 13.7 Anotar en `docs/comprobaciones-movil.md` lo que hay que probar en un móvil real: teclado del precio, sugerencias de ubicación y cámara
