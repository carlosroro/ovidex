# Comprobaciones manuales

Scripts que se ejecutan a mano contra la base de datos de **desarrollo**. No forman parte de las pruebas automáticas: PHPUnit solo busca en `tests/Unit` y `tests/Feature`.

## Concurrencia de lotes (`concurrencia-lotes.php`)

### Qué comprueba

Que dos personas que actúan a la vez nunca dejan un lote **archivado con animales activos**:

1. Una persona está moviendo un animal a un lote y otra intenta archivarlo: archivar espera y, al final, se rechaza.
2. Una persona está archivando un lote y otra intenta mover un animal a él: mover espera y, al final, se rechaza.
3. Una persona está archivando un lote y otra **da de alta un animal en ese lote** desde el formulario: el alta espera y, al final, se rechaza con un 422 y el mensaje "No se puede asignar un animal a un lote archivado".
4. Una persona está archivando un lote y otra **edita un animal para ponerlo en ese lote**: igual que el 3.
5. Una persona está archivando un lote y otra **confirma una carga desde una hoja de cálculo** con una fila en ese lote: la carga espera y, al final, se rechaza entera con el error de la fila ("Ese lote está archivado", un 422), sin guardar el animal.
6. Dos personas **confirman a la vez dos cargas con un crotal nuevo en común** (este no va de lotes). La primera se guarda entera; la segunda espera a que termine la primera, recibe un 409 con el mensaje "El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo" y no guarda nada, ni siquiera la fila que había creado antes de llegar al crotal común.

En el escenario 5, la persona 2 usa el servicio `CargaCenso` (el mismo que usa la API de la carga) y el script traduce el resultado a la respuesta que daría la API: 422 si una fila tiene errores, 409 si el censo cambió y 500 si es un fallo.

En los escenarios 3, 4 y 6, la persona 2 hace la petición **a la API de verdad** (rutas, validación y `AnimalController`), con la sesión del usuario de prueba, y el script comprueba también la respuesta: tiene que ser un 422 con su mensaje, nunca un error 500 de la base de datos. En los escenarios 3 y 4, la persona 1 archiva con el servicio `CambiosLote` de verdad, dentro de una transacción que el script deja abierta. En el 6, la persona 1 confirma su carga con el servicio `CargaCenso`, también dentro de una transacción abierta: sus animales están creados pero aún no guardados del todo, y el índice único del crotal hace esperar a la persona 2 cuando intenta insertar el mismo.

Las pruebas automáticas usan SQLite, que ignora los bloqueos (`lockForUpdate()`), así que esto solo se puede comprobar en MariaDB. El script lanza un segundo proceso de PHP (`concurrencia-lotes-hijo.php`) para que las dos operaciones ocurran a la vez de verdad.

### Cómo se ejecuta

Con la base de datos de desarrollo en marcha (`docker compose -p ovidex-dev up -d`), desde la carpeta `backend`:

```powershell
php artisan tinker --execute="require 'tests/Manual/concurrencia-lotes.php';"
```

Tarda unos segundos. El resultado correcto es:

```
1. Persona 2 esperando el bloqueo del lote: sí
   Persona 2 al archivar: RESULTADO: rechazado (No se puede archivar un lote con animales activos.)
   Final: lote activo con 1 animal(es) activo(s) → OK
2. Persona 2 esperando el bloqueo del lote: sí
   Persona 2 al mover: RESULTADO: rechazado (No se puede asignar un animal a un lote archivado.)
   Final: lote archivado con 0 animal(es) activo(s) → OK
3. Persona 2 esperando el bloqueo del lote: sí
   Persona 2 al crear: RESULTADO: rechazado (422: No se puede asignar un animal a un lote archivado.)
   Respuesta clara: sí → OK
   Final: lote archivado con 0 animal(es) activo(s) → OK
4. Persona 2 esperando el bloqueo del lote: sí
   Persona 2 al editar: RESULTADO: rechazado (422: No se puede asignar un animal a un lote archivado.)
   Respuesta clara: sí → OK
   Final: lote archivado con 0 animal(es) activo(s) → OK
5. Persona 2 esperando el bloqueo del lote: sí
   Persona 2 al cargar: RESULTADO: rechazado (422: Ese lote está archivado.)
   Respuesta clara: sí → OK
   Animal de la carga guardado: no → OK
   Final: lote archivado con 0 animal(es) activo(s) → OK
6. Persona 2 esperando al guardar el crotal común: sí
   Persona 2 al cargar: RESULTADO: rechazado (409: El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo.)
   Respuesta clara: sí → OK
   Final: crotal común guardado 1 vez/veces; carga de la persona 1: 2 de 2 animales; de la persona 2: 0 de 2 → OK
```

Solo se ejecuta si `APP_ENV=local` y la conexión es MariaDB o MySQL. Usa la conexión del `.env`; no lleva credenciales escritas.

### Qué crea y qué borra

- Crea **un usuario** (`prueba_concurrencia_xxxxxx`), **un lote** (`Lote prueba concurrencia xxxxxx`) y **un animal** de prueba (crotal `ES00009…`, de la factoría), y los movimientos de lote de ese animal. Los animales que la persona 2 intenta dar de alta en el escenario 3 y cargar en el 5 (cada uno con un crotal `ES00009…` que no existe) solo se guardan si algo va mal.
- En el escenario 6, la carga de la persona 1 crea **dos animales** (crotales `ES00009…` que no existen). Los dos de la carga de la persona 2 solo se guardan si algo va mal.
- Al terminar, también si algo falla, borra **solo eso**, buscándolo por su identificador: los movimientos de esos animales, los animales que existan, el lote y el usuario. No toca ningún otro dato.

### Contrapruebas (para ver que la comprobación detecta el error)

Haz cada una por separado y **deja el código como estaba** al terminar.

**A. Sin bloquear el lote en el servicio.**

1. En `app/Servicios/CambiosLote.php`, en el método `bloquear()`, quita `->lockForUpdate()`:
   ```php
   return Lote::whereKey($lote->id)->firstOrFail();
   ```
2. Ejecuta el script. El escenario 1 debe terminar con `lote archivado con 1 animal(es) activo(s) → FALLO`. El escenario 2 puede salir `OK` o con un error 1020 de MariaDB, que a veces detecta el conflicto por su cuenta; lo importante es el escenario 1.
3. **Vuelve a poner `->lockForUpdate()`** y ejecuta el script otra vez para confirmar que todo sale `OK`.

**B. Sin bloquear el lote al principio del alta y la edición.**

1. En `app/Http/Controllers/AnimalController.php`, en el método `bloquearDestino()`, quita `->lockForUpdate()`:
   ```php
   return $loteId === null ? null : Lote::whereKey($loteId)->firstOrFail();
   ```
2. Ejecuta el script. Los escenarios 3 y 4 deben terminar con `RESULTADO: error (500: … 1020 Record has changed since last read …)` y `Respuesta clara: NO → FALLO`. El lote sigue bien (`Final: … → OK`) porque `CambiosLote` lo bloquea después, pero la persona recibe un error 500 en lugar del mensaje.
3. **Vuelve a poner `->lockForUpdate()`** y ejecuta el script otra vez para confirmar que todo sale `OK`.

**C. Sin bloquear los lotes al principio de la carga.**

1. En `app/Servicios/CargaCenso/CargaCenso.php`, en el método `importar()`, quita `->lockForUpdate()` del paso 1:
   ```php
   $lotes = $idsLotes === [] ? collect() : Lote::whereKey($idsLotes)
       ->orderBy('id')
       ->get()
       ->keyBy('id');
   ```
2. Ejecuta el script. El escenario 5 debe terminar con `RESULTADO: error (500: … 1020 Record has changed since last read in table 'lotes' …)` y `Respuesta clara: NO → FALLO`. Sin el bloqueo, la carga lee el lote como activo, no ve el error, y choca con el archivado más tarde, cuando `CambiosLote` bloquea el lote para meter al animal. El lote sigue bien (`Final: … → OK`) gracias a `CambiosLote`, pero la persona recibe un error 500 en lugar del error de la fila.
3. **Vuelve a poner `->lockForUpdate()`** y ejecuta el script otra vez para confirmar que todo sale `OK`.

**D. Sin convertir el crotal repetido en un 409 en la carga.**

1. En `app/Servicios/CargaCenso/CargaCenso.php`, al final de `importar()`, en el `catch (UniqueConstraintViolationException $e)`, cambia `throw new CensoCambiado($e);` por:
   ```php
   throw $e;
   ```
2. Ejecuta el script. El escenario 6 debe terminar con `RESULTADO: error (500: … 1062 Duplicate entry …)` y `Respuesta clara: NO → FALLO`. Los datos siguen bien (`Final: … → OK`), porque el **índice único del crotal** no deja guardar el repetido y la transacción deshace toda la carga de la persona 2; pero la persona recibe un error 500 en lugar del aviso de que el censo ha cambiado.
3. **Vuelve a poner `throw new CensoCambiado($e);`** y ejecuta el script otra vez para confirmar que todo sale `OK`.

### Lo que enseñó esta comprobación

Antes, el alta y la edición leían el lote de destino (`Lote::findOrFail`) **sin bloquearlo** dentro de la transacción, y después `CambiosLote` lo bloqueaba. Esa primera lectura normal fija lo que la transacción ve (en MariaDB 11.6 o posterior, ver la sección de bajas); si otra persona archivaba el lote entre medias, el bloqueo posterior fallaba con el error 1020 y la API respondía 500. Además, la edición guardaba el animal (que bloquea su fila) antes de bloquear el lote, al revés que `CambiosLote` (primero el lote, después los animales), lo que podía acabar en un *deadlock*. Ahora lo primero de la transacción es bloquear el lote de destino.

En el escenario 6, MariaDB responde al crotal repetido con el error 1062 (duplicado) y no con el 1020, aunque la persona 2 ya había leído el censo antes: la comprobación del índice único al insertar espera a que la otra transacción termine y después ve el crotal ya guardado. Ese error es el que la carga convierte en 409.

## Concurrencia de bajas (`concurrencia-bajas.php`)

### Qué comprueba

Que dos personas que actúan a la vez nunca dejan los datos de las bajas en desacuerdo:

1. Las dos dan de baja **el mismo animal**: la segunda espera y, al final, se rechaza. El animal queda con una sola baja vigente y su estado coincide con ella.
2. Una persona está **anulando la baja** de un animal y otra intenta **archivar su lote**: archivar espera y, al final, se rechaza (el animal ya vuelve a estar activo).
3. Una persona está **archivando un lote** y otra **anula la baja** de un animal de ese lote: anular espera, ve el lote ya archivado y saca al animal del lote.

En los escenarios 2 y 3, lo importante es que nunca queda un lote archivado con animales activos.

Como en el de lotes, la "persona 2" es un segundo proceso de PHP (`concurrencia-bajas-hijo.php`). La "persona 1" usa los servicios de verdad (`Bajas` y `CambiosLote`) dentro de una transacción que el script deja abierta: sus bloqueos siguen puestos hasta que el script la termina.

### Cómo se ejecuta

Con la base de datos de desarrollo en marcha (`docker compose -p ovidex-dev up -d`), desde la carpeta `backend`:

```powershell
php artisan tinker --execute="require 'tests/Manual/concurrencia-bajas.php';"
```

Tarda unos segundos. El resultado correcto es:

```
1. Persona 2 esperando: sí, en «select * from `animales` where `animales`.`id` = ? limit 1 f..»
   Persona 2 al dar de baja: RESULTADO: rechazado (Este animal ya está de baja.)
   Final: animal baja con 1 baja(s) vigente(s) → OK
2. Persona 2 esperando: sí, en «select * from `lotes` where `lotes`.`id` = ? limit 1 for upd..»
   Persona 2 al archivar: RESULTADO: rechazado (No se puede archivar un lote con animales activos.)
   Final: lote activo con 1 animal(es) activo(s); el animal, activa y en el lote → OK
3. Persona 2 esperando: sí, en «select * from `lotes` where `lotes`.`id` = ? limit 1 for upd..»
   Persona 2 al anular: RESULTADO: hecho
   Final: lote archivado con 0 animal(es) activo(s); el animal, activa y sin lote → OK
```

"Persona 2 esperando" muestra el principio de la consulta en la que espera: así se ve si espera en el bloqueo del servicio (`… for update`) o en otro sitio.

Solo se ejecuta si `APP_ENV=local` y la conexión es MariaDB o MySQL. Usa la conexión del `.env`; no lleva credenciales escritas.

### Qué crea y qué borra

- Crea **un usuario** (`prueba_concurrencia_xxxxxx`), **dos lotes** (`Lote prueba concurrencia A xxxxxx` y `B xxxxxx`) y **tres animales** de prueba (crotal `ES00009…`, de la factoría), con sus bajas y los movimientos de lote que se generen.
- Al terminar, también si algo falla, borra **solo eso**: las bajas y los movimientos de esos tres animales, los animales, los dos lotes y el usuario. No toca ningún otro dato.

### Contrapruebas (para ver que la comprobación detecta el error)

Haz cada una por separado y **deja el código como estaba** al terminar (vuelve a ejecutar el script para confirmar que todo sale `OK`).

**A. Sin bloquear el lote.** En `app/Servicios/Bajas.php`, en el método `bloquearLote()`, quita `->lockForUpdate()`:

```php
return $id === null ? null : Lote::whereKey($id)->firstOrFail();
```

Los escenarios 2 y 3 deben terminar con `lote archivado con 1 animal(es) activo(s) … → FALLO`, y la persona 2 ya no espera (`Persona 2 esperando: NO`).

**B. Sin bloquear el animal.** En el método `bloquearAnimal()`, quita `->lockForUpdate()`:

```php
return Animal::whereKey($id)->first();
```

En el escenario 1, la persona 2 ya no espera en el bloqueo, sino en el `insert into bajas`, y termina con un error de la base de datos (1020 o 1062). El resultado final sigue siendo `OK` porque lo para la **red de seguridad**: el índice único de `animal_vigente_id`, que no admite dos bajas vigentes del mismo animal. Pero en la API eso sería un error 500 en lugar del 422 con el mensaje "Este animal ya está de baja": el bloqueo es lo que da una respuesta limpia.

### Lo que enseñó esta comprobación

La primera versión de `anular()` leía el lote del animal **dentro** de la transacción, antes de bloquearlo. En MariaDB (11.6 o posterior, con `innodb_snapshot_isolation` activado, que es lo normal), la primera lectura normal de una transacción fija lo que esa transacción ve; si después bloquea una fila que otra persona ha cambiado desde entonces, MariaDB responde con el error 1020 ("Record has changed since last read"). En el escenario 3 eso hacía fallar la anulación con un error en lugar de sacar al animal del lote archivado. Ahora el lote se lee **antes** de abrir la transacción, y lo primero que se hace dentro es bloquear. Las pruebas automáticas (SQLite) no podían detectarlo.

## Concurrencia de conteos (`concurrencia-conteos.php`)

### Qué comprueba

Que los conteos que llegan a la vez ni se duplican, ni se pierden, ni dan error:

1. **El mismo conteo llega dos veces a la vez** (el móvil lo reenvía porque no recibió respuesta). La segunda petición espera a la primera y después responde 200, como cualquier reenvío. El conteo queda guardado una sola vez.
2. **Dos personas cuentan el mismo lote** y sus conteos llegan a la vez. Ninguna espera a la otra, se guardan los dos y vale el contado más tarde según la hora del móvil, aunque sea el que se escribió antes en la base de datos.

La "petición 1" usa el servicio `Conteos` de verdad dentro de una transacción que el script deja abierta. La "petición 2" es un segundo proceso de PHP (`concurrencia-conteos-hijo.php`) que envía el conteo **a la API de verdad** (rutas, validación y `ConteoController`), con la sesión del usuario de prueba, para comprobar también la respuesta.

### Cómo se ejecuta

Con la base de datos de desarrollo en marcha (`docker compose -p ovidex-dev up -d`), desde la carpeta `backend`:

```powershell
php artisan tinker --execute="require 'tests/Manual/concurrencia-conteos.php';"
```

Tarda unos segundos. El resultado correcto es:

```
1. Petición 2 esperando: sí, en «insert into `conteos` (`id`, `lote_id`,..»
   Petición 2 al reenviar: RESULTADO: hecho (200)
   Respuesta de reenvío (200): OK
   Final: el conteo está guardado 1 vez/veces → OK
2. Petición 2 esperando: no (no hace falta) → OK
   Petición 2 al guardar: RESULTADO: hecho (201) → OK
   Final: 2 conteos guardados; vale el de las 19:50 → OK
```

En el escenario 1 la espera es necesaria para que la comprobación valga: si sale `NO → FALLO`, las dos peticiones no han coincidido.

Solo se ejecuta si `APP_ENV=local` y la conexión es MariaDB o MySQL. Usa la conexión del `.env`; no lleva credenciales escritas.

### Qué crea y qué borra

- Crea **un usuario** (`prueba_concurrencia_xxxxxx`), **dos lotes** (`Lote prueba concurrencia A xxxxxx` y `B xxxxxx`) y **tres conteos** con fecha de ayer.
- Al terminar, también si algo falla, borra **solo eso**, buscándolo por su identificador: los tres conteos, los dos lotes y el usuario. No toca ningún otro dato.

### Contrapruebas (para ver que la comprobación detecta el error)

Haz cada una por separado y **deja el código como estaba** al terminar (vuelve a ejecutar el script para confirmar que todo sale `OK`).

**A. Sin repetir la operación cuando otra petición se adelanta.** En `app/Servicios/Conteos.php`, en el método `guardar()`, cambia la condición del `catch` para que lance siempre el error:

```php
if (true) {
    throw $e;
}
```

El escenario 1 debe terminar con `RESULTADO: error (500: … 1020 Record has changed since last read …)` y `Respuesta de reenvío (200): FALLO`. El conteo sigue guardado una sola vez (`Final: … → OK`) gracias a la **clave primaria**, pero el móvil recibiría un error por un conteo que sí está guardado.

**B. Decidir cuál vale por el orden de llegada.** En el método `comparar()`, cambia los dos `ordenado_el` por `created_at`:

```php
return [$a->created_at->getTimestamp(), $a->contado_el->getTimestamp()]
    <=> [$b->created_at->getTimestamp(), $b->contado_el->getTimestamp()]
```

El escenario 2 debe terminar con `vale el de las 19:40 → FALLO`: ganaría el que llegó más tarde, no el que se contó más tarde.

### Lo que enseñó esta comprobación

La primera versión solo repetía la operación con el error de clave repetida (`UniqueConstraintViolationException`, 1062). Pero el servicio busca primero si el UUID ya existe, y esa lectura fija lo que la transacción ve (ver la sección de bajas). Al insertar después de esperar, MariaDB no responde con el 1062, sino con el **1020** ("Record has changed since last read"), y la API devolvía un 500. Ahora el servicio repite la operación una vez con cualquiera de los dos. La repetición es una transacción nueva, que ya ve la fila guardada y la trata como un reenvío.

## Concurrencia de material (`concurrencia-material.php`)

### Qué comprueba

Que las peticiones de material que llegan a la vez ni se duplican, ni se pierden, ni dan error:

1. **La misma alta llega dos veces** (un reenvío). La segunda espera, responde 200 y hay un solo material.
2. **El mismo cambio llega dos veces**. La segunda espera, responde 200 y el historial tiene un solo cambio.
3. **Dos personas cambian campos distintos**. Se quedan los dos cambios.
4. **Dos personas cambian el mismo campo y llega primero el que se hizo más tarde**. Vale ese, y la segunda petición indica que el suyo no se ha aplicado.
5. **Una foto llega mientras otra persona cambia el nombre**. La foto queda en la carpeta del nombre nuevo y se ve, igual que la que ya había.

La "petición 1" usa el servicio `Materiales` de verdad dentro de una transacción que el script deja abierta. La "petición 2" es un segundo proceso de PHP (`concurrencia-material-hijo.php`) que llama **a la API de verdad** (rutas, validación y controladores), con la sesión del usuario de prueba.

### Cómo se ejecuta

Con la base de datos de desarrollo en marcha (`docker compose -p ovidex-dev up -d`), desde la carpeta `backend`:

```powershell
php artisan tinker --execute="require 'tests/Manual/concurrencia-material.php';"
```

Tarda menos de un minuto. El resultado correcto es:

```
1. La misma alta
   Petición 2 esperando: sí, en «insert into `materiales` (`id`, `nombre`, …»
   Petición 2: RESULTADO: hecho (200) → OK
   Final: 1 material y 1 alta en el historial → OK
2. El mismo cambio
   Petición 2 esperando: sí, en «select * from `materiales` where `materiales`.`id` = ? limit 1 for update»
   Petición 2: RESULTADO: hecho (200; sin aplicar: nada) → OK
   Final: cantidad 8, 1 cambio(s) en el historial → OK
3. Campos distintos
   Petición 2 esperando: sí, en «select * from `materiales` … for update»
   Petición 2: RESULTADO: hecho (200; sin aplicar: nada) → OK
   Final: cantidad 8, «Nave de prueba 2», 2 cambio(s) en el historial → OK
4. El mismo campo: llega primero el hecho más tarde
   Petición 2 esperando: sí, en «select * from `materiales` … for update»
   Petición 2: RESULTADO: hecho (200; sin aplicar: cantidad) → OK
   Final: cantidad 9, 2 cambio(s) en el historial → OK
5. Una foto mientras se cambia el nombre
   Petición 2 esperando: sí, en «select * from `materiales` … for update»
   Petición 2: RESULTADO: hecho (201) → OK
   Final: se ven 2 de 2 fotos, en 1 carpeta(s) → OK
```

Solo se ejecuta si `APP_ENV=local` y la conexión es MariaDB o MySQL. Usa la conexión del `.env`; no lleva credenciales escritas.

### Qué crea y qué borra

- Crea **un usuario** (`prueba_concurrencia_xxxxxx`), **cinco materiales** (`Material prueba concurrencia xxxxxx`) con su historial, y **dos fotos**, que son rectángulos de color.
- Las fotos van a una carpeta propia dentro de la temporal del sistema (`ovidex-concurrencia-xxxxxx`), nunca a la de `FOTOS_RUTA`.
- Al terminar, también si algo falla, borra **solo eso**, buscándolo por su identificador.

### Contrapruebas (para ver que la comprobación detecta el error)

Haz cada una por separado en `app/Servicios/Materiales.php` y **deja el código como estaba** al terminar (vuelve a ejecutar el script para confirmar que todo sale `OK`).

**A. Sin repetir el alta cuando otra petición se adelanta.** En `crear()`, cambia la condición del `catch` para que lance siempre el error:

```php
if (true) {
    throw $e;
}
```

En el escenario 1, la petición 2 termina con `error (500: … 1020 Record has changed since last read …) → FALLO`. El material sigue guardado una sola vez gracias a la clave primaria, pero el móvil recibiría un error por un alta que sí está guardada.

**B. Sin bloquear el material.** En `cambiar()`, quita `->lockForUpdate()`:

```php
$material = Material::whereKey($material->id)->firstOrFail();
```

En los escenarios 2, 3 y 4, la petición 2 ya no espera en el bloqueo, sino en el `update`, y termina con el error 1020. En el 3 y el 4, además, su cambio se pierde: `1 cambio(s) en el historial → FALLO`.

**C. Calcular la carpeta con el material sin releer.** En `subirFoto()`, bloquea pero no uses el resultado:

```php
Material::whereKey($material->id)->lockForUpdate()->firstOrFail();
```

El escenario 5 responde 201, pero termina con `se ven 1 de 2 fotos, en 2 carpeta(s) → FALLO`: la foto nueva se ha guardado en la carpeta del nombre antiguo.
