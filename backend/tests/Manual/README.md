# Comprobaciones manuales

Scripts que se ejecutan a mano contra la base de datos de **desarrollo**. No forman parte de las pruebas automáticas: PHPUnit solo busca en `tests/Unit` y `tests/Feature`.

## Concurrencia de lotes (`concurrencia-lotes.php`)

### Qué comprueba

Que dos personas que actúan a la vez nunca dejan un lote **archivado con animales activos**:

1. Una persona está moviendo un animal a un lote y otra intenta archivarlo: archivar espera y, al final, se rechaza.
2. Una persona está archivando un lote y otra intenta mover un animal a él: mover espera y, al final, se rechaza.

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
```

Solo se ejecuta si `APP_ENV=local` y la conexión es MariaDB o MySQL. Usa la conexión del `.env`; no lleva credenciales escritas.

### Qué crea y qué borra

- Crea **un usuario** (`prueba_concurrencia_xxxxxx`), **un lote** (`Lote prueba concurrencia xxxxxx`) y **un animal** de prueba (crotal `ES00009…`, de la factoría), y los movimientos de lote de ese animal.
- Al terminar, también si algo falla, borra **solo eso**: los movimientos de ese animal, el animal, el lote y el usuario. No toca ningún otro dato.

### Contraprueba (para ver que la comprobación detecta el error)

1. En `app/Servicios/CambiosLote.php`, en el método `bloquear()`, quita `->lockForUpdate()`:
   ```php
   return Lote::whereKey($lote->id)->firstOrFail();
   ```
2. Ejecuta el script. El escenario 1 debe terminar con `lote archivado con 1 animal(es) activo(s) → FALLO`. El escenario 2 puede salir `OK` o con un error 1020 de MariaDB, que a veces detecta el conflicto por su cuenta; lo importante es el escenario 1.
3. **Vuelve a poner `->lockForUpdate()`** y ejecuta el script otra vez para confirmar que todo sale `OK`.
