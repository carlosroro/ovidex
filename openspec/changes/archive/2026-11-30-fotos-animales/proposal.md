## Why

La ficha tipo DNI ya tiene los huecos de las fotos de cara y de costado, pero vacíos. Las fotos son la forma más rápida de reconocer un animal en el campo y de dejar constancia de su evolución (heridas, estado, partos), y ahora que el censo está terminado es el momento de completarlo: después de la carga inicial habrá que ir haciendo las fotos de identificación de todo el rebaño sobre el terreno.

## What Changes

- **Modelo de fotos reutilizable**: una tabla `fotos` que puede pertenecer a cualquier tipo de ficha (ahora animales; más adelante material y partos), con UUID generado en el frontend, tipo (`cara`, `costado` o `galeria`), fecha en que se hizo la foto, autor y dimensiones.
- **Preparación de la foto en el móvil antes de subirla**: se respeta la orientación con la que se hizo, se reduce a un tamaño máximo, se genera una miniatura y se eliminan todos los metadatos (incluida la ubicación GPS). La fecha en que se hizo la foto se lee antes de borrar los metadatos.
- **Hacer la foto o elegirla**: cada hueco y la galería ofrecen "Hacer foto" (abre la cámara del móvil) y "Elegir del móvil". En la galería se pueden elegir varias a la vez; se suben una a una mostrando su progreso.
- **Huecos de cara y costado en la ficha**: muestran la foto actual. Al sustituirla, la anterior **pasa a la galería con su fecha original**; las fotos de cara y costado nunca se borran.
- **Galería en la ficha**, según el mockup: título con el número de fotos, botón "+ Añadir foto" y cuadrícula de miniaturas. Al pulsar una foto (también las de cara y costado) se abre un **visor a pantalla completa** con su fecha y su autor, para pasar a la anterior o la siguiente. Las fotos de la galería se pueden borrar, pidiendo confirmación.
- **Almacenamiento privado en Laravel**: las fotos se guardan fuera de la carpeta pública, en una carpeta configurable por variable de entorno, y solo se sirven a usuarios con sesión mediante rutas protegidas.
- **Carpetas legibles por ficha**: `fotos/ovejas/<código oficial>/` con `AAAA-MM-DD_cara.jpg`, `AAAA-MM-DD_costado.jpg` y una subcarpeta `galeria/`. Si se corrige el código oficial de un animal, su carpeta se renombra.
- **Validación en el backend**: solo imágenes JPEG, con tamaño y dimensiones máximos, para la foto y para la miniatura.
- **Rebaño**: cada animal activo al que le falta la foto de cara o de costado lleva una etiqueta que lo indica, y un atajo **"Ovejas sin fotos"** recorre una a una las que faltan para completarlas.
- **Pruebas** del backend (subida, permisos, sustitución, borrado, carpetas y renombrado) y del frontend (preparación de la imagen, huecos, galería, visor y recorrido), siempre con imágenes generadas en las propias pruebas.

## Capabilities

### New Capabilities
- `fotos`: modelo de fotos asociado a cualquier ficha, almacenamiento privado con carpetas legibles, renombrado de la carpeta al corregir el código oficial, validación de los archivos y API para subir, servir y borrar fotos (con la sustitución de cara y costado).
- `fotos-ficha`: en el frontend, preparación de la imagen antes de subirla, hacer o elegir fotos, huecos de cara y costado, galería, visor a pantalla completa y borrado con confirmación.
- `recorrido-sin-fotos`: atajo "Ovejas sin fotos" que recorre una a una las ovejas activas a las que les falta alguna foto de identificación.

### Modified Capabilities
- `censo`: la ficha de un animal en la API incluye sus fotos, y el listado del censo indica si cada animal tiene foto de cara y de costado.
- `ficha-animal`: los huecos de cara y costado dejan de estar siempre vacíos y sin acción.
- `rebano`: etiqueta de fotos pendientes en cada animal y acceso al atajo "Ovejas sin fotos".
- `navegacion`: nueva subpantalla del Rebaño para el recorrido de ovejas sin fotos.

## Impact

- **Backend**: migración de la tabla `fotos`, modelo `Foto` con relación polimórfica, enumeración del tipo de foto, disco de almacenamiento `fotos`, servicio que coloca, mueve y renombra los archivos, Form Request de subida, `FotoResource`, `FotoController`, cambios en `Animal`, `AnimalResource` y `AnimalController` (fotos en la ficha, indicadores en el listado y renombrado de carpeta al editar), rutas nuevas y pruebas.
- **API**: nuevas rutas `POST /api/animales/{id}/fotos`, `GET /api/fotos/{id}`, `GET /api/fotos/{id}/miniatura` y `DELETE /api/fotos/{id}`. `GET /api/animales` y `GET /api/animales/{id}` añaden campos.
- **Frontend**: envío de archivos en el cliente de API, utilidades para preparar la imagen y leer su fecha, módulo de API de fotos, componentes de hueco de foto, selector de foto, galería y visor, cambios en la Ficha, en Rebaño y en la tarjeta del animal, y pantalla nueva del recorrido.
- **Configuración**: variable de entorno nueva para la carpeta de las fotos en `backend/.env.example`.
- **Dependencias**: ninguna nueva.
- **Base de datos de desarrollo**: hay que ejecutar la migración nueva (`php artisan migrate`).

## Fuera de este cambio

- Fotos del material y su foto principal.
- Fotos de los partos y elegir una como primera foto de un cordero de reposición.
- Recortar, girar a mano o editar fotos.
- Acción "Foto" del menú ➕ (necesita elegir antes el animal).
- Fotos en la actividad reciente de Inicio.
- Fotos en los datos de prueba del seeder.
- Funcionamiento sin conexión: copia local de las fotos y subidas pendientes (fase 2).
