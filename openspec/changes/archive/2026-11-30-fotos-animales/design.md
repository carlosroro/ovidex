## Context

Estado actual:
- **Backend**: Laravel 13 con Sanctum (cookie de sesión). Modelo `Animal` con UUID, `AnimalController` (listar, ver, crear, editar) y `AnimalResource`. Rutas protegidas en el grupo `auth:sanctum` de `routes/api.php`. El disco `local` apunta a `storage/app/private`. Pruebas con PHPUnit y SQLite en memoria.
- **El PHP de desarrollo tiene activada la extensión GD**, que se usa solo en las pruebas para generar imágenes reales (`UploadedFile::fake()->image()`). La app no la usa para procesar las fotos (decisión 2).
- **Frontend**: la ficha (`FichaAnimal.jsx`) pinta los huecos de cara y costado vacíos. El cliente de API (`peticion()`) solo envía JSON. El censo completo vive en `CensoProvider` y se actualiza al crear o editar un animal. Hay componente de pestañas, pero no de diálogo.
- En desarrollo, Vite hace de proxy de `/api` hacia Laravel: el navegador ve un único origen, así que las cookies de sesión viajan también en las peticiones de imágenes (`<img src="/api/...">`).

Restricciones del documento de diseño:
- Las fotos se hacen siempre desde una ficha: siempre tienen dueño.
- La foto de cara o costado sustituida pasa a la galería con su fecha original; no se borra.
- Fotos comprimidas en el móvil, guardadas en almacenamiento privado y servidas solo con sesión.
- Carpetas legibles por ficha: `fotos/ovejas/<codigo_oficial>/AAAA-MM-DD_cara.jpg`, `AAAA-MM-DD_costado.jpg` y `galeria/`.
- Los datos reales (y las fotos) se guardarán fuera de la carpeta del proyecto en la instalación de uso.

## Goals / Non-Goals

**Goals:**
- Un modelo de fotos que sirva tal cual para material y partos, solo añadiendo la relación en el nuevo modelo.
- Que ninguna foto salga del móvil con su ubicación GPS ni con otros metadatos.
- Carpetas que se puedan entender abriendo el explorador de Windows, sin consultar la base de datos.
- Hacer las fotos de identificación de todo el rebaño en pocos toques por animal.
- Que un fallo a mitad de una subida o de una sustitución no deje la base de datos y los archivos desincronizados.

**Non-Goals:**
- Recortar, girar a mano o editar fotos.
- Procesar imágenes en el servidor (redimensionar, recodificar).
- Subidas sin conexión, copia local de fotos y cola de pendientes (fase 2; ver decisión 12).
- Fotos de material y de partos, y la acción "Foto" del menú ➕.

## Decisions

### 1. Tabla `fotos` con relación polimórfica

Una sola tabla para las fotos de cualquier ficha. Laravel lo resuelve con una **relación polimórfica**: cada foto guarda el tipo de su dueño y su identificador (`ficha_type` + `ficha_id`), y el modelo `Animal` tiene `fotos()` (`morphMany`). Material y partos solo tendrán que añadir esa misma relación.

| Columna | Tipo | Notas |
|---|---|---|
| `id` | UUID, clave primaria | Lo genera el cliente |
| `ficha_type`, `ficha_id` | string(20) + UUID | Dueño de la foto (columnas a mano, sin el índice extra de `uuidMorphs`) |
| `tipo` | string(10) | `cara` \| `costado` \| `galeria` (enumeración `TipoFoto`) |
| `archivo` | string | Ruta **relativa a la carpeta de la ficha** (ver decisión 4) |
| `tomada_el` | datetime | Cuándo se hizo la foto (no cuándo se subió) |
| `ancho`, `alto` | entero | Dimensiones de la foto en píxeles |
| `tamano` | entero | Bytes de la foto |
| `creado_por` | UUID, nulo, FK a `users` | Autor (`nullOnDelete`) |
| `modificado_por` | UUID, nulo, FK a `users` | Quién la pasó a la galería (`nullOnDelete`) |
| `created_at`, `updated_at` | timestamps | |

- **Mapa de tipos** (`Relation::enforceMorphMap(['animal' => Animal::class])` en `AppServiceProvider`): en `ficha_type` se guarda `animal` en lugar del nombre de la clase PHP (`App\Models\Animal`). Así, mover o renombrar una clase no rompe los datos.
- Índice compuesto (`ficha_type`, `ficha_id`, `tipo`) para buscar rápido la cara o el costado actual.
- Que solo haya una cara y un costado por ficha no se puede expresar con un índice único (la galería tiene muchas), así que lo garantiza el servicio de la decisión 5 bloqueando la ficha mientras sustituye.
- **Alternativa**: una tabla de fotos por tipo de ficha (`fotos_animales`, `fotos_material`…). Duplicaría modelo, controlador y pruebas en cada fase.
- **Alternativa**: columnas `foto_cara` y `foto_costado` en `animales`. No vale para la galería ni para el material, y sustituir obligaría a crear igualmente una fila de galería.

### 2. La imagen se prepara en el móvil

Antes de subir, `prepararFoto(archivo)` (en `src/utilidades/imagen.js`) hace:

1. **Lee la fecha** en que se hizo la foto de los metadatos EXIF (`DateTimeOriginal`, si no `DateTime`) con un lector propio y pequeño que solo busca esas etiquetas. Si no hay, usa la fecha de modificación del archivo (`lastModified`); si tampoco, la hora actual.
2. **Decodifica respetando la orientación** con `createImageBitmap(archivo, { imageOrientation: 'from-image' })`: una foto hecha con el móvil girado se ve derecha.
3. **Reduce** a un máximo de **1920 px** en el lado mayor (sin ampliar las pequeñas) y genera una **miniatura** de **480 px** en el lado mayor, dibujando en un `<canvas>`.
4. **Exporta en JPEG** con `canvas.toBlob('image/jpeg', calidad)`: 0,82 para la foto y 0,75 para la miniatura.

Al pasar por el canvas solo se conservan los píxeles: el JPEG resultante es nuevo y **no lleva ningún metadato** (ni GPS, ni modelo del móvil, ni fecha). Por eso la fecha se lee en el paso 1 y se envía aparte.

- Una foto típica queda en unos 300–700 KB y su miniatura en unos 30–60 KB.
- Si el navegador no puede decodificar el archivo (por ejemplo, un formato raro), se muestra "Este formato de imagen no se puede usar" y no se sube nada.
- Las partes puras (calcular dimensiones, leer la fecha EXIF de un `ArrayBuffer`) se separan del dibujo en canvas para poder probarlas en Vitest, que no tiene canvas real.
- **Alternativa**: librerías como `browser-image-compression` o `exifr`. Funcionan, pero el trabajo es pequeño y así no se añade ninguna dependencia ni código que el usuario no entienda.
- **Alternativa**: procesar en el servidor con GD. Habría que subir el archivo original completo (varios MB, y con el GPS dentro) por la wifi, y en la fase 2 la cola de pendientes del móvil guardaría originales enormes.

### 3. Hacer la foto o elegirla

El componente `SelectorFoto` muestra dos opciones: **"Hacer foto"** y **"Elegir del móvil"**. Cada una es un `<input type="file" accept="image/*">` oculto:
- "Hacer foto" añade `capture="environment"`: el móvil abre directamente la cámara trasera.
- "Elegir del móvil" abre la galería del móvil; en la galería de la ficha lleva `multiple` para elegir varias. En los huecos de cara y costado se elige una sola.

Esto funciona en cualquier navegador móvil sin pedir permisos de cámara a la app (lo gestiona el propio sistema). En un ordenador, "Hacer foto" se comporta como "Elegir".

- **Alternativa**: cámara en vivo dentro de la app con `getUserMedia`. Más código, permisos y peor calidad que la cámara del sistema.

### 4. Almacenamiento y carpetas legibles

- **Disco nuevo `fotos`** en `config/filesystems.php`, de tipo `local`, con raíz `env('FOTOS_RUTA', storage_path('app/private/fotos'))`. En desarrollo se usa la ruta por defecto (dentro de `storage/`, que ya está en `.gitignore`); en la instalación de uso se apuntará a una carpeta fuera del proyecto. Nada de esta carpeta es accesible por URL directa.
- **Carpeta de cada ficha**: los modelos con fotos implementan una pequeña interfaz `TieneFotos` con el método `carpetaFotos()`. `Animal` devuelve `ovejas/<codigo_oficial>` (por ejemplo `ovejas/ES000000000001`), también para los carneros, como indica el diseño. El código oficial normalizado solo tiene letras y dígitos, así que es un nombre de carpeta seguro.
- **La base de datos guarda la ruta relativa a la carpeta de la ficha** (`archivo`), no la ruta completa. La ruta real se calcula: `carpetaFotos()` + `/` + `archivo`. Así, al renombrar la carpeta no hay que tocar ninguna fila.
- **Nombres de archivo** (la fecha es la de `tomada_el`; `xxxxxxxx` son los 8 primeros caracteres del UUID de la foto, para que nunca coincidan dos nombres):

| Foto | Archivo |
|---|---|
| Cara actual | `AAAA-MM-DD_cara.jpg` |
| Costado actual | `AAAA-MM-DD_costado.jpg` |
| Galería | `galeria/AAAA-MM-DD_xxxxxxxx.jpg` |
| Cara sustituida | `galeria/AAAA-MM-DD_cara_xxxxxxxx.jpg` |
| Costado sustituido | `galeria/AAAA-MM-DD_costado_xxxxxxxx.jpg` |

- **Miniaturas** en una subcarpeta `miniaturas/` con la misma ruta relativa (`miniaturas/AAAA-MM-DD_cara.jpg`, `miniaturas/galeria/…`), para que no ensucien la carpeta principal.

### 5. Servicio `AlmacenFotos`: subir, sustituir, borrar y renombrar

Toda la lógica de archivos va en `app/Servicios/AlmacenFotos.php`, para que la reutilicen los futuros controladores de material y partos y para probarla por separado.

- **Subir** (`guardar($ficha, $datos, $foto, $miniatura, $usuario)`), dentro de una transacción de base de datos:
  1. Bloquea la fila de la ficha (`lockForUpdate`) para que dos subidas a la vez no dejen dos caras.
  2. Si el tipo es `cara` o `costado` y ya hay una, la **pasa a la galería**: mueve su foto y su miniatura al nombre de "sustituida" y actualiza su `tipo`, su `archivo` y `modificado_por`. Su `tomada_el` no cambia.
  3. Escribe la foto y la miniatura nuevas y crea la fila.
  - Si algo falla, el servicio **deshace los movimientos y escrituras de archivos** que ya había hecho (lleva la cuenta en una lista) y relanza el error; la transacción deshace la base de datos. Así archivos y filas no se desincronizan.
- **Borrar** (`borrar($foto)`): solo fotos de tipo `galeria`. Borra la fila y, después, sus dos archivos.
- **Renombrar la carpeta** (`renombrarCarpeta($antes, $despues)`): si existe la carpeta antigua, la mueve entera a la nueva. Si la carpeta nueva ya existiera (restos de algo anterior), lanza un error en vez de mezclar fotos.
- **Fecha futura**: si `tomada_el` llega en el futuro (relojes del móvil y del PC desajustados), se guarda la hora actual en lugar de rechazar la foto.
- **Fecha del nombre y zona horaria**: la app trabaja en UTC, y una foto hecha a las 00:30 hora local sería del día anterior en UTC. Por eso el móvil envía `tomada_el` **con su desfase horario** (por ejemplo `2026-11-28T00:30:00+01:00`): la fecha del nombre del archivo se toma tal cual (la que veía el móvil) y en la base de datos se guarda la hora convertida a UTC. Al pasar una cara o un costado a la galería, la fecha del nombre nuevo se toma del nombre anterior, no de la base de datos, para que no cambie.
- **Nunca se sobrescribe**: si al escribir o mover un archivo ya existe otro con ese nombre, se lanza un error (y se deshace lo hecho) en lugar de pisarlo.
- **Errores con respuesta propia**: borrar una cara o un costado lanza `FotoNoBorrable` (la API responde 422) y no poder renombrar una carpeta lanza `CarpetaFotosNoRenombrable` (409). Cada excepción sabe cómo responder (`render()`), así que los controladores no tienen que capturarlas.

### 6. Renombrado al corregir el código oficial

En `AnimalController::update`, el guardado del animal y el renombrado de su carpeta van **en la misma transacción**: se guarda el animal y, si `codigo_oficial` ha cambiado (`wasChanged`), se llama a `renombrarCarpeta()`. Si el renombrado falla, se deshace la edición y la API responde **409** con el mensaje "No se puede renombrar la carpeta de fotos de este animal". Es un caso que en la práctica no debería ocurrir, pero así nunca queda un animal apuntando a una carpeta que no existe.

- **Alternativa**: un observador del modelo (`updated`). Funciona igual, pero es "magia" menos visible para quien está aprendiendo Laravel; en el controlador se ve directamente.

### 7. API

| Ruta | Qué hace |
|---|---|
| `POST /api/animales/{animal}/fotos` | Sube una foto (multipart). Responde 201 con la foto creada |
| `GET /api/fotos/{foto}` | Devuelve la foto (JPEG) |
| `GET /api/fotos/{foto}/miniatura` | Devuelve la miniatura (JPEG) |
| `DELETE /api/fotos/{foto}` | Borra una foto de la galería. 204; 422 si es de cara o costado |

- Todas dentro del grupo `auth:sanctum` y con los parámetros restringidos a UUID. La subida cuelga del animal porque necesita saber el dueño; ver y borrar son genéricas (`/api/fotos/...`) y valdrán igual para material y partos.
- **Validación de la subida** (`SubirFotoRequest`):
  - `id`: obligatorio, UUID, no repetido en `fotos`.
  - `tipo`: obligatorio, `cara`, `costado` o `galeria`.
  - `tomada_el`: opcional, fecha válida (si falta, la hora actual).
  - `foto`: obligatoria, JPEG (`mimetypes:image/jpeg`), máximo **3 MB** y **2560 × 2560 px**.
  - `miniatura`: obligatoria, JPEG, máximo **300 KB** y **640 × 640 px**.
  - Mensajes en castellano.
- **Metadatos**: el servidor no los comprueba. Se eliminan solo en el móvil, al redibujar la foto (decisión 2); con dos usuarios que suben siempre desde la app, no hace falta una segunda barrera.
  - **Alternativa descartada**: una regla de validación que recorriera las cabeceras del JPEG y rechazara los bloques EXIF o XMP. Se quitó porque añadía complejidad sin necesidad real, y su clase de apoyo para las pruebas (que insertaba un bloque EXIF falso en un JPEG) la detectaba el antivirus del PC de desarrollo como sospechosa.
- **Sin sesión, siempre 401**: por defecto Laravel redirige a los usuarios sin sesión a una ruta `login`, que aquí no existe, y respondía 500 a las peticiones que no piden JSON (como una etiqueta `<img>` con la sesión caducada). Con `redirectGuestsTo()` en `bootstrap/app.php`, las rutas `/api` no redirigen y responden 401 en JSON.
- **Archivo descartado por PHP**: si la foto supera `upload_max_filesize` del `php.ini`, PHP la descarta antes de llegar a Laravel; la API responde 422 con "No se ha podido recibir la foto; puede que sea demasiado grande." El `php.ini` debe permitir al menos 4 MB por archivo (`upload_max_filesize`) y 8 MB por petición (`post_max_size`).
- **Servir los archivos**: `Storage::disk('fotos')->response(...)` con `Content-Type: image/jpeg` y `Cache-Control: private, max-age=31536000, immutable`. El contenido de una foto nunca cambia (al pasar a la galería solo cambia su ruta), así que el navegador puede guardarla en caché indefinidamente. Si falta el archivo, 404.
- **`FotoResource`**: `id`, `tipo`, `tomada_el`, `ancho`, `alto`, `autor` (`id` y `nombre`, o nulo), `url` y `url_miniatura` (rutas relativas, `/api/fotos/{id}` y `/api/fotos/{id}/miniatura`).
- **Cambios en el censo**:
  - `GET /api/animales/{id}` incluye `fotos`: todas las fotos del animal (con su autor), ordenadas por `tomada_el` de más reciente a más antigua.
  - `GET /api/animales` y `GET /api/animales/{id}` incluyen `tiene_foto_cara` y `tiene_foto_costado` (con `withExists`, una sola consulta adicional para toda la lista).
- **Alternativa**: devolver las fotos como datos en base64 dentro del JSON. Respuestas enormes y sin caché del navegador.
- **Alternativa**: URLs firmadas temporales. Innecesarias: todo pasa por la sesión y el mismo origen.

### 8. Mostrar las fotos en el frontend

- Las imágenes se pintan con `<img src="/api/fotos/{id}/miniatura" loading="lazy">`: el navegador envía la cookie de sesión porque es el mismo origen, y aprovecha la caché.
- `peticion()` acepta un `FormData` como cuerpo: en ese caso no lo convierte a JSON ni fija `Content-Type` (lo pone el navegador con el separador del multipart), y admite un tiempo de espera mayor para las subidas (60 s).
- Módulo `src/api/fotos.js`: `subirFoto(animalId, { id, tipo, tomadaEl, foto, miniatura })` y `borrarFoto(id)`.

### 9. Componentes de la ficha

- **`HuecoFoto`** (cara y costado): sin foto, muestra el icono, "Sin foto" y la etiqueta del tipo; al pulsarlo se abre `SelectorFoto`. Con foto, muestra la miniatura y al pulsarla se abre el visor. Mientras sube, muestra la vista previa local (`URL.createObjectURL`) con un indicador "Subiendo…"; si falla, un aviso con "Reintentar".
- **`GaleriaFotos`**: título "Galería (n)", botón "+ Añadir foto" (abre `SelectorFoto` con selección múltiple) y cuadrícula de 3 columnas con las miniaturas, de más reciente a más antigua. Las fotos que se están subiendo aparecen al principio con su estado ("Subiendo 2 de 5", error con "Reintentar"). Va en la pestaña Datos, después de la lista de datos y antes de las notas, como en el mockup.
- **`VisorFotos`**: diálogo a pantalla completa (`<dialog>` nativo en modo modal, que ya gestiona el foco y la tecla Escape). Muestra la foto completa, su tipo, su fecha (`dd/mm/aaaa`) y su autor, con botones de anterior y siguiente (también con las flechas del teclado y deslizando el dedo) y de cerrar. El orden es: cara, costado y galería. En cara y costado hay un botón "Sustituir"; en la galería, un botón "Borrar" que pide confirmación dentro del propio visor ("¿Borrar esta foto? No se puede deshacer.", botones "Cancelar" y "Borrar" en rojo).
- **Cola de subidas** (hook `useSubidasFotos`): prepara y sube las fotos **una a una** para no saturar el móvil ni la wifi. Tras cada subida correcta vuelve a pedir la ficha (`GET /api/animales/{id}`), que trae las fotos ya colocadas por el servidor (incluida la cara anterior pasada a la galería), y actualiza `tiene_foto_cara` y `tiene_foto_costado` en el censo de `CensoProvider` para que Rebaño lo refleje sin recargar. Así la regla de sustitución vive solo en el servidor.

### 10. Rebaño y recorrido "Ovejas sin fotos"

- **Etiqueta en la tarjeta**: los animales activos sin foto de cara o de costado muestran una etiqueta de aviso: "Sin fotos" si faltan las dos, "Falta cara" o "Falta costado" si falta una. Los animales de baja no la muestran (no tiene sentido ir a fotografiarlos).
- **Atajo**: en la cabecera de Rebaño, un botón "Ovejas sin fotos (n)" con el número de animales activos a los que les falta alguna; no aparece si no falta ninguno.
- **Pantalla `/rebano/sin-fotos`** (`RecorridoSinFotos`): al entrar toma la lista de animales activos a los que les falta alguna foto, ordenada por código oficial, y la recorre de uno en uno. Para cada animal muestra su nombre o número, su código oficial destacado, la posición ("3 de 12"), los dos huecos de foto (los mismos `HuecoFoto` de la ficha) y los botones "Siguiente" y "Ver ficha". Al terminar la lista muestra un mensaje y un botón para volver a Rebaño.
  - La lista se fija al entrar: completar un animal no lo saca de la lista mientras se está en él, para no saltar de golpe al siguiente.
  - Si se recarga la página, el recorrido empieza de nuevo con los que siguen pendientes (los ya completados ya no aparecen).
- **Alternativa**: recorrer las fichas completas con una barra de "siguiente". Más pantalla de la necesaria; en el campo solo hacen falta los dos huecos y el crotal bien visible.

### 11. Imágenes de prueba

- **Backend**: imágenes JPEG reales generadas con GD mediante `UploadedFile::fake()->image('foto.jpg', ancho, alto)`. Son imágenes dibujadas al vuelo (un rectángulo de color), nunca fotos reales, y GD no les pone metadatos.
  - Se generan directamente en cada prueba, sin clase de apoyo ni manipular los bytes del archivo.
  - Las pruebas usan el canal de log `null` (en `phpunit.xml`): los errores esperados, como el de la carpeta de destino ocupada, no se escriben en `storage/logs/laravel.log`.
  - Para la foto **demasiado pesada** se usa `->size(kilobytes)`, que hace que Laravel vea el archivo con ese tamaño sin tener que generar varios MB.
  - En **todas** las pruebas, la clase base `Tests\TestCase` apunta el disco `fotos` a una carpeta nueva dentro de la carpeta temporal del sistema (`sys_get_temp_dir()`) y la borra al terminar. No se usa `Storage::fake('fotos')` porque siempre escribe dentro del proyecto (`storage/framework/testing`), y en Windows, con el proyecto en Documentos, la protección contra ransomware del antivirus bloquea que se muevan o borren imágenes ahí. Así ninguna prueba escribe en el proyecto ni en la carpeta de fotos de desarrollo, y el disco conserva el resto de su configuración real (`throw: true`).
- **Frontend**: los `ArrayBuffer` con EXIF para probar la lectura de la fecha se construyen en las propias pruebas; `createImageBitmap` y el canvas se simulan, porque Vitest (jsdom) no tiene canvas real.
- GD es un requisito solo del entorno de desarrollo para las pruebas: la app no lo usa, así que no hace falta en la imagen de Docker de la instalación de uso.

### 12. Pendiente para la fase 2 (sin conexión)

Este cambio funciona solo con conexión al PC. Queda anotado lo que habrá que añadir en la fase 2:

- [ ] **Fotos y miniaturas guardadas en el móvil** (IndexedDB con Dexie, como `Blob`) para poder verlas sin conexión: las miniaturas de todo el rebaño y las fotos completas que se hayan abierto o descargado, pidiendo almacenamiento persistente al navegador.
- [ ] **Fotos hechas sin cobertura a la cola de pendientes**: se preparan igual (tamaño, miniatura, sin metadatos), se guardan en el móvil con su UUID, su tipo, su fecha y su ficha, se muestran en la ficha marcadas como *pendientes* y se suben al sincronizar. No se borran del móvil hasta que el PC confirma que las ha guardado.
- [ ] **Sustituciones y borrados pendientes**: la sustitución de cara o costado y el borrado de fotos de la galería hechos sin conexión también tendrán que ir a la cola. La regla de sustitución seguirá aplicándose en el servidor al sincronizar.
- [ ] **Prueba en el móvil real** (con la app instalada como PWA): en este cambio solo se ha comprobado desde el PC. Queda por probar en el móvil:
  - **Cámara**: que "Hacer foto" abre la cámara trasera, que "Elegir del móvil" permite elegir varias, y que una foto hecha en vertical se ve y se guarda derecha.
  - **Uso con el dedo**: tamaño de los botones, deslizar en el visor, menús inferiores y la cola de subidas con varias fotos.
  - **Sesión desde la wifi**: que las fotos y miniaturas (`<img src="/api/fotos/…">`) se cargan con la sesión del móvil a través de la wifi de casa (riesgo de Sanctum con la cabecera `Referer`, ver Riesgos).
  - El recorrido "Ovejas sin fotos" completo sobre el terreno.

El diseño de este cambio ya lo facilita: UUID generado en el cliente, preparación de la imagen en el móvil y subida de una en una.

## Risks / Trade-offs

- [Sanctum decide si una petición usa la sesión mirando las cabeceras `Referer` u `Origin`; una etiqueta `<img>` no envía `Origin`] → El navegador sí envía `Referer` en las peticiones de imágenes del mismo origen. **Comprobado en el navegador del PC**: dentro de la app las fotos y miniaturas se cargan con la sesión. Falta comprobarlo en el móvil (fase 2); si fallara, se cargarían las imágenes con `peticion()` como `Blob` y `URL.createObjectURL`.
- **Comportamiento conocido y aceptado: las fotos solo se ven dentro de la app.** Abrir la dirección de una foto (`/api/fotos/{id}`) suelta en una pestaña, o recargarla, responde 401 aunque haya sesión iniciada. Al escribir la dirección o recargar, el navegador no envía `Referer` ni `Origin`, así que Sanctum (`EnsureFrontendRequestsAreStateful::fromFrontend()`) no trata la petición como del frontend, no usa la cookie de sesión y la ruta protegida la rechaza. La primera vez puede verse la foto porque sale de la caché del navegador. No se cambia: la app no necesita abrir fotos sueltas y así la protección es más estricta.
- [El servidor no comprueba los metadatos: una foto subida sin pasar por la preparación de la app (por ejemplo, llamando a la API a mano) se guardaría con su GPS] → Solo pueden subir los dos usuarios con sesión, siempre desde la app, y las fotos nunca salen del PC de casa; se acepta. La verificación manual con el móvil comprueba que la foto guardada no tiene metadatos.
- [Fotos HEIC de iPhone] → Al elegir con `accept="image/*"`, iOS las convierte a JPEG; si un navegador no puede decodificar el archivo, se avisa sin subir nada.
- [Móviles con poca memoria al preparar varias fotos grandes] → La cola prepara y sube de una en una y libera cada `ImageBitmap` y cada URL temporal al terminar.
- [Un fallo al borrar los archivos de una foto ya borrada en la base de datos deja un archivo huérfano] → Se registra en el log; no afecta a la app. Es preferible a lo contrario (una fila sin archivo).
- [En Windows, la protección contra ransomware del antivirus bloquea mover, renombrar o borrar imágenes dentro de Documentos, donde está el proyecto] → Las pruebas usan la carpeta temporal del sistema, y el README recomienda poner `FOTOS_RUTA` fuera de Documentos en desarrollo.
- [El renombrado de la carpeta falla (archivo abierto en Windows, carpeta destino existente)] → La edición se deshace entera y se avisa con un 409; se puede reintentar.
- [La fecha leída de `lastModified` puede ser la de la copia del archivo y no la de la foto] → Solo se usa si la foto no tiene fecha EXIF, que es poco habitual en fotos de móvil.

## Migration Plan

- Ejecutar `php artisan migrate` para crear la tabla `fotos`. No modifica tablas existentes.
- Añadir `FOTOS_RUTA` (vacía) a `backend/.env.example`; en desarrollo se puede dejar sin definir.
- Vuelta atrás: `php artisan migrate:rollback` borra la tabla `fotos`; las fotos de prueba de desarrollo quedan en `storage/app/private/fotos` y se pueden borrar a mano.

## Open Questions

- Ninguna bloqueante. Los tamaños (1920 px, 480 px, calidades, límites del servidor) son un punto de partida y se pueden ajustar tras probar con el móvil.
