# Ovidex

Aplicación web para la gestión de una explotación de ganado ovino: censo de animales, lotes, conteo diario, altas y bajas, inventario de material, alimentación, sanidad y reproducción.

> Proyecto en desarrollo. Por ahora contiene la estructura base, la base visual de la app (navegación, pantallas vacías, modo claro y oscuro) y el inicio de sesión. En *Más › Estado de la conexión* se comprueba la conexión entre el frontend, la API y la base de datos.

## Estructura

| Carpeta / archivo | Contenido |
|---|---|
| `backend/` | API REST con Laravel, Sanctum y MariaDB |
| `frontend/` | Aplicación React con Vite (JavaScript) |
| `docs/mejoras-pendientes.md` | Mejoras anotadas fuera de los cambios de OpenSpec |
| `docker-compose.yml` | Base de datos de desarrollo: MariaDB y Adminer |
| `openspec/` | Especificaciones y cambios (OpenSpec) |

## Requisitos

- PHP 8.3 o superior, con las extensiones `pdo_mysql`, `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo` y `gd` (y, opcionalmente, `intl`, que necesitan algunos comandos de Artisan como `db:table`). `gd` solo la usan las pruebas, para generar imágenes; en Windows se activa quitando el `;` de la línea `extension=gd` del `php.ini`.
- En el `php.ini`, `upload_max_filesize = 4M` o más y `post_max_size = 8M` o más, para poder subir fotos (cada foto puede ocupar hasta 3 MB). El valor de fábrica de `upload_max_filesize` (2M) no basta. Después de cambiarlo hay que reiniciar `php artisan serve`.
- Composer 2
- Node.js 20 o superior y npm
- Docker Desktop

En desarrollo, Laravel y React se ejecutan directamente en el sistema. Docker se usa solo para la base de datos.

## Arrancar el entorno de desarrollo

Los comandos son de PowerShell y se lanzan desde la raíz del repositorio salvo que se indique otra carpeta.

### 1. Base de datos (Docker)

```powershell
Copy-Item .env.example .env
notepad .env        # rellena DB_PASSWORD y DB_ROOT_PASSWORD
docker compose -p ovidex-dev up -d
```

- MariaDB queda en `127.0.0.1:3307` y Adminer en http://localhost:8081 (sistema *MySQL*, servidor `mariadb`).
- Los contenedores no arrancan solos: hay que volver a ejecutar `up -d` (o `start`) cada vez.

### 2. Backend (Laravel)

```powershell
cd backend
composer install
Copy-Item .env.example .env
notepad .env        # DB_PASSWORD (la misma que en el .env de la raíz), SEEDER_PASSWORD y FOTOS_RUTA
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

- En `backend/.env`, `SEEDER_PASSWORD` es la contraseña que tendrán los usuarios de prueba. Elige la que quieras; si está vacía, `--seed` se detiene con un aviso.
- `migrate --seed` crea las tablas y los datos de prueba, todos inventados. Solo se crean en desarrollo, nunca en producción:
  - Dos usuarios: **`prueba1`** y **`prueba2`**, con la contraseña de `SEEDER_PASSWORD`.
  - Un rebaño de 30 animales con crotales de prueba consecutivos (`ES 0000 0000 0001` a `ES 0000 0000 0030`): carneros reproductores, ovejas con madre y padre, y fechas de nacimiento con todas las precisiones.

La API queda en http://127.0.0.1:8000. Comprobación: http://127.0.0.1:8000/api/estado

#### Carpeta de las fotos

Las fotos de los animales se guardan en la carpeta indicada en `FOTOS_RUTA` (en `backend/.env`), con una subcarpeta por animal (`ovejas/<código oficial>/`). Las de un material van a `material/<nombre>_<código>/`. No son accesibles por ninguna dirección pública: la API solo las sirve a usuarios con sesión.

- Si `FOTOS_RUTA` está vacía, se usa `backend/storage/app/private/fotos`, que git ignora.
- **En Windows, conviene que `FOTOS_RUTA` apunte a una carpeta fuera de Documentos** (por ejemplo `C:\ovidex-dev\fotos`, con una ruta absoluta). No uses `C:\ovidex-datos`: queda reservada para los datos reales de la instalación de uso, para que nunca se mezclen fotos de prueba con las reales. Algunos antivirus, como Norton, tienen una protección contra ransomware que vigila las imágenes de Documentos y bloquea que un programa las mueva, renombre o borre. La app hace justo eso al sustituir una foto de cara o costado (la anterior se mueve a la galería), al borrar fotos de la galería y al corregir un código oficial (se renombra la carpeta del animal). Si el proyecto está en Documentos y las fotos se guardan dentro de él, esas acciones fallarían.
- Las fotos de desarrollo son de prueba; nunca uses fotos reales de la explotación en el entorno de desarrollo.

#### Añadir solo el rebaño de prueba

Si ya tienes la base de datos con usuarios y solo quieres los animales de prueba:

```powershell
cd backend
php artisan migrate
php artisan db:seed --class=CensoPruebaSeeder
```

El seeder no duplica nada: si un crotal de prueba ya existe, no lo vuelve a crear. Se puede ejecutar varias veces.

#### Si ya tenías la base de datos de antes del inicio de sesión

La tabla de usuarios ha cambiado (identificadores UUID, se entra con nombre de usuario en vez de email). Hay que recrear la base de datos de desarrollo:

```powershell
cd backend
php artisan migrate:fresh --seed
```

`migrate:fresh` **borra todas las tablas** y las vuelve a crear, con los usuarios y el rebaño de prueba. Úsalo solo en la base de datos de desarrollo, que no contiene datos reales.

### 3. Frontend (React)

En otra ventana de PowerShell:

```powershell
cd frontend
npm install
Copy-Item .env.example .env
npm run dev
```

Abre http://localhost:5173 e inicia sesión con `prueba1` y la contraseña de `SEEDER_PASSWORD`. Para comprobar que todo está conectado, ve a **Más › Estado de la conexión**: debe mostrar **Conexión correcta**.

## Cuentas de usuario

La app no tiene registro público: las cuentas se crean desde la terminal, en la carpeta `backend/`.

### Crear una cuenta

```powershell
php artisan usuarios:crear
```

El comando pide, uno a uno:

1. **Nombre**: el que se mostrará en la app.
2. **Usuario**: con el que se inicia sesión. De 3 a 30 caracteres: letras sin tildes, números, punto, guion o guion bajo. Se guarda en minúsculas.
3. **Contraseña** (dos veces): al menos 8 caracteres. No se ve mientras se escribe.

Si un dato no es válido, explica el motivo y lo vuelve a pedir.

### Si se pierde un móvil con la sesión iniciada

```powershell
php artisan usuarios:cerrar-sesiones <usuario>
```

Cierra **todas** las sesiones de ese usuario en todos sus dispositivos y anula el "Mantener la sesión". El usuario tendrá que volver a iniciar sesión en sus otros móviles. No cambia la contraseña ni afecta a los demás usuarios.

### Duración de la sesión

- Con **"Mantener la sesión en este móvil"** marcado (por defecto), la sesión dura 365 días. Se cambia con `AUTH_REMEMBER_MINUTOS` en `backend/.env`.
- Sin marcarlo, la sesión caduca tras `SESSION_LIFETIME` minutos sin usar la app (120 por defecto).

## Pruebas automáticas

| Dónde | Comando | Qué hace |
|---|---|---|
| `backend/` | `php artisan test` | Pruebas del backend (no necesitan la base de datos de Docker) |
| `frontend/` | `npm test` | Pruebas del frontend, una vez |
| `frontend/` | `npm run test:vigilar` | Pruebas del frontend, repitiéndose al guardar cambios |

Las pruebas del frontend usan Vitest y Testing Library, y no necesitan el backend arrancado ni el `.env` del frontend.

Las pruebas del backend que trabajan con fotos generan imágenes al momento (necesitan la extensión `gd`) y las guardan en una carpeta nueva dentro de la carpeta temporal del sistema, que se borra al terminar cada prueba. Nunca escriben en el proyecto ni en la carpeta de `FOTOS_RUTA`, así que no les afecta la protección contra ransomware del antivirus. Tampoco escriben en el log de desarrollo (`storage/logs/laravel.log`).

## Comandos útiles

| Comando | Para qué sirve |
|---|---|
| `docker compose -p ovidex-dev ps` | Ver el estado de los contenedores |
| `docker compose -p ovidex-dev stop` | Parar la base de datos (los datos se conservan) |
| `docker compose -p ovidex-dev start` | Volver a arrancarla |
| `php artisan test` (en `backend/`) | Ejecutar las pruebas del backend |
| `php artisan usuarios:crear` (en `backend/`) | Crear una cuenta de usuario |
| `php artisan usuarios:cerrar-sesiones <usuario>` (en `backend/`) | Cerrar todas las sesiones de un usuario |
| `php artisan db:seed --class=CensoPruebaSeeder` (en `backend/`) | Añadir el rebaño de prueba (sin duplicar) |
| `php artisan db:seed --class=MaterialPruebaSeeder` (en `backend/`) | Añadir el material de prueba (sin duplicar) |
| `npm test` (en `frontend/`) | Ejecutar las pruebas del frontend |
| `npm run lint` (en `frontend/`) | Revisar el código con Oxlint |
| `npm run format` (en `frontend/`) | Formatear el código con Prettier |
| `npm run build` (en `frontend/`) | Compilar el frontend |

Usa siempre `-p ovidex-dev` en los comandos de Docker y no uses comandos globales (`docker system prune`, `docker volume prune`…), para no afectar a otros proyectos de Docker del equipo.

## Variables de entorno

Cada parte tiene su `.env.example` sin valores reales: `.env.example` (raíz, Docker), `backend/.env.example` y `frontend/.env.example`. Los archivos `.env` nunca se suben al repositorio.
