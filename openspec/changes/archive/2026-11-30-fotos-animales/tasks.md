## 1. Tabla, modelo y almacenamiento

- [x] 1.1 Crear la enumeración `TipoFoto` (`cara`, `costado`, `galeria`) en `app/Enums`
- [x] 1.2 Crear la migración de `fotos` con `ficha_type` y `ficha_id` (sin `uuidMorphs`), `tipo`, `archivo`, `tomada_el`, `ancho`, `alto`, `tamano`, `creado_por`, `modificado_por` (`nullOnDelete`), el índice (`ficha_type`, `ficha_id`, `tipo`) y timestamps
- [x] 1.3 Crear el modelo `Foto` (`HasUuids`, campos asignables, `casts`, relación `ficha()` con `morphTo`, `creador()` y `modificador()`)
- [x] 1.4 Registrar el mapa de tipos polimórficos (`animal` → `Animal`) en `AppServiceProvider`
- [x] 1.5 Crear la interfaz `TieneFotos` con `carpetaFotos()`; implementarla en `Animal` (`ovejas/<codigo_oficial>`) y añadirle la relación `fotos()` (`morphMany`)
- [x] 1.6 Añadir el disco `fotos` en `config/filesystems.php` con raíz `FOTOS_RUTA` (por defecto `storage/app/private/fotos`) y añadir `FOTOS_RUTA=` sin valor a `backend/.env.example`
- [x] 1.7 Ejecutar `php artisan migrate` y comprobar la tabla en Adminer

## 2. Validación de los archivos

- [x] 2.1 Crear `SubirFotoRequest` con las reglas de `id`, `tipo`, `tomada_el`, `foto` y `miniatura` (JPEG, tamaño y dimensiones) y los mensajes en castellano
- [x] 2.2 Comprobar las reglas con imágenes generadas con `UploadedFile::fake()->image()` (válida, demasiado grande, demasiado pesada, no imagen, sin miniatura); las pruebas automáticas llegan con la API en el bloque 4

## 3. Servicio `AlmacenFotos`

- [x] 3.1 Calcular los nombres de archivo (cara, costado, galería, sustituida y miniatura) a partir del tipo, la fecha y el UUID
- [x] 3.2 `guardar()`: transacción, bloqueo de la ficha, fecha futura → hora actual, fecha del nombre con el desfase del móvil y guardada en UTC, escritura de foto y miniatura sin sobrescribir y creación de la fila con autor
- [x] 3.3 Sustitución en `guardar()`: pasar la cara o el costado anterior a la galería (mover archivos, cambiar tipo, archivo y `modificado_por`, conservar la fecha)
- [x] 3.4 Deshacer los movimientos y escrituras de archivos si algo falla, y relanzar el error
- [x] 3.5 `borrar()`: solo galería (si no, `FotoNoBorrable`, 422); borrar la fila y después sus dos archivos, registrando en el log si no se pueden borrar
- [x] 3.6 `renombrarCarpeta()`: mover la carpeta entera si existe; `CarpetaFotosNoRenombrable` (409) si la de destino ya existe o no se puede mover
- [x] 3.7 Pruebas del servicio con el disco `fotos` en la carpeta temporal del sistema (preparado en `Tests\TestCase` para todas las pruebas): nombres y carpetas, fechas, sustitución, conservación de fecha y autor, deshacer ante un fallo de disco y de base de datos, borrado y renombrado (con y sin carpeta, destino ocupado)

## 4. API de fotos

- [x] 4.1 Crear `FotoResource` (`id`, `tipo`, `tomada_el`, `ancho`, `alto`, `autor`, `url`, `url_miniatura`)
- [x] 4.2 Crear `FotoController` con `store` (subir a un animal, 201), `show` y `miniatura` (servir el JPEG con caché privada; 404 si falta el archivo) y `destroy` (204; 422 en cara y costado); mensaje propio cuando PHP descarta el archivo
- [x] 4.3 Registrar las rutas dentro del grupo `auth:sanctum`, con los parámetros restringidos a UUID, y responder 401 (no redirigir a `login`) a las peticiones sin sesión de la API que no piden JSON
- [x] 4.4 Pruebas `FotoSubirTest`: subida correcta, autor, sin fecha, fecha futura, animal de baja, animal inexistente, UUID repetido y archivos no válidos (no imagen, demasiado grande, demasiado pesada, descartado por PHP, sin miniatura)
- [x] 4.5 Pruebas `FotoSustituirTest`: la cara anterior pasa a la galería con su fecha y su autor, el costado no cambia y sigue sirviéndose en la misma dirección
- [x] 4.6 Pruebas `FotoVerTest`, `FotoBorrarTest` y `FotoRutasTest`: servir con sesión y cabecera de caché, 401 sin sesión en todas las rutas (también sin pedir JSON), 404, borrar de la galería (archivos eliminados) y 422 al borrar cara o costado

## 5. Cambios en el censo (backend)

- [x] 5.1 Añadir `tiene_foto_cara` y `tiene_foto_costado` con `withExists` en `index` y `show` de `AnimalController`, y en `AnimalResource`
- [x] 5.2 Cargar las fotos con su autor en `show` (de más reciente a más antigua) e incluirlas en `AnimalResource` solo cuando se han cargado
- [x] 5.3 Renombrar la carpeta en `update` dentro de la misma transacción cuando cambia el código oficial; responder 409 si falla
- [x] 5.4 Pruebas: indicadores en el listado sin la lista de fotos, fotos ordenadas en la ficha, renombrado al corregir el código, sin renombrado al editar otro campo, animal sin fotos y 409 con destino ocupado (el animal conserva su código)
- [x] 5.5 Ejecutar `php artisan test` y comprobar que pasan todas las pruebas

## 6. Preparación de la imagen en el frontend

- [x] 6.1 Permitir `FormData` como cuerpo en `peticion()` (sin convertir a JSON ni fijar `Content-Type`) y un tiempo de espera configurable; pruebas en `cliente.test.js`
- [x] 6.2 Crear `src/utilidades/imagen.js` con `calcularDimensiones(ancho, alto, ladoMaximo)` y sus pruebas (grande, pequeña, vertical, cuadrada)
- [x] 6.3 Añadir `leerFechaExif(arrayBuffer)` (`DateTimeOriginal`, si no `DateTime`; nulo si no hay o el archivo no es JPEG) con pruebas sobre bytes construidos en la propia prueba
- [x] 6.4 Añadir `prepararFoto(archivo)`: fecha (EXIF → `lastModified` → ahora), devuelta como texto ISO con el desfase horario del móvil (por ejemplo `2026-11-28T00:30:00+01:00`), `createImageBitmap` con orientación, foto de 1920 px y miniatura de 480 px en JPEG, liberando el `ImageBitmap`; error "Este formato de imagen no se puede usar" si no se puede decodificar
- [x] 6.5 Pruebas de `prepararFoto` con `createImageBitmap` y canvas simulados: tamaños, calidad, formato JPEG, orden de las fechas y error de formato
- [x] 6.6 Crear `src/api/fotos.js` con `subirFoto()` y `borrarFoto()`

## 7. Componentes de fotos

- [x] 7.1 Crear `SelectorFoto` ("Hacer foto" con `capture="environment"` y "Elegir del móvil", con selección múltiple opcional) sobre `MenuInferior`
- [x] 7.2 Crear el hook `useSubidasFotos`: cola de una en una, vista previa local, estados (pendiente, subiendo, error), reintentar, liberar las URL temporales, recargar la ficha y actualizar los indicadores en el censo
- [x] 7.3 Crear `HuecoFoto` (vacío con "Sin foto", miniatura, subiendo y error con "Reintentar")
- [x] 7.4 Crear `GaleriaFotos` ("Galería (n)", "+ Añadir foto", cuadrícula de 3 columnas, subidas en curso con "Subiendo 2 de 5" y estado vacío)
- [x] 7.5 Crear `VisorFotos` con `<dialog>` modal: foto, tipo, fecha, autor, anterior y siguiente (botones, flechas y deslizar), cerrar con foco devuelto, "Sustituir" en cara y costado y "Borrar" con confirmación en la galería
- [x] 7.6 Actualizar los indicadores de fotos en el censo reutilizando `guardarEnCenso()` de `CensoProvider` con la ficha recargada (sin su lista de fotos), sin añadir funciones nuevas
- [x] 7.7 Revisar los componentes en modo claro y oscuro y en ancho de móvil
- [x] 7.8 Pruebas: `SelectorFoto` (atributos de los dos campos, múltiple solo cuando toca), `HuecoFoto`, `GaleriaFotos` (orden, contador, vacío, varias subidas, error y reintentar) y `VisorFotos` (navegación, Escape, sin "Borrar" en cara, confirmar, cancelar sin petición y error al borrar)

## 8. Ficha del animal

- [x] 8.1 Sustituir los huecos vacíos de `FichaAnimal` por `HuecoFoto` de cara y costado
- [x] 8.2 Añadir `GaleriaFotos` en la pestaña Datos, entre los datos y las notas, y el visor compartido por huecos y galería
- [x] 8.3 Pruebas en `FichaAnimal.test.jsx`: huecos con y sin foto, sustituir (la anterior aparece en la galería tras recargar la ficha) y galería

## 9. Rebaño y recorrido "Ovejas sin fotos"

- [x] 9.1 Añadir en `TarjetaAnimal` la etiqueta de aviso "Sin fotos", "Falta cara" o "Falta costado" solo en animales activos
- [x] 9.2 Añadir en Rebaño el botón "Ovejas sin fotos (n)", calculado sobre todo el censo y oculto si n es 0
- [x] 9.3 Añadir la ruta `/rebano/sin-fotos` en `App.jsx` (antes de `/rebano/:id`) y comprobar que "Rebaño" queda destacado
- [x] 9.4 Crear `RecorridoSinFotos`: lista fijada al entrar, animal actual con crotal destacado, "3 de 12", huecos de foto, "Siguiente", "Ver ficha" y mensajes de final
- [x] 9.5 Pruebas en `Rebano.test.jsx`: etiquetas (dos fotos, una, ninguna, baja), contador con filtros, botón oculto y etiqueta que desaparece tras subir
- [x] 9.6 Pruebas `RecorridoSinFotos.test.jsx`: orden, posición, completar sin salir de la lista, saltar, ver ficha, bajas excluidas, los dos mensajes de final y recarga

## 10. Comprobación final

- [x] 10.1 Ejecutar `npm test`, `npm run lint` y `npm run format:check` en el frontend y `php artisan test` en el backend
- [x] 10.2 Probar en el navegador del PC: subir, sustituir, ver en el visor, borrar y corregir un código oficial (comprobando la carpeta en el explorador), usando imágenes inventadas
- [x] 10.3 Comprobar desde el PC, con una foto vertical hecha con el móvil (con la ubicación activada) y pasada al PC: subirla desde la ficha y verificar que el archivo guardado no lleva metadatos EXIF ni GPS y que se guarda derecho (más alto que ancho). La prueba en el móvil real queda para la fase 2 (ver design.md)
- [x] 10.4 Borrar las fotos de prueba creadas durante la comprobación manual
- [x] 10.5 Actualizar el README con `FOTOS_RUTA` (fuera de Documentos en Windows, y por qué), dónde se guardan las fotos en desarrollo, la carpeta temporal de las pruebas y que las pruebas del backend necesitan la extensión GD activada en `php.ini`
