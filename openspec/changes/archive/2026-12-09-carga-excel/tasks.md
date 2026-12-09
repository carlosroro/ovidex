## 1. Dependencias

- [x] 1.1 Instalar en `frontend/` `read-excel-file`, `papaparse` y `fflate` con `--save-exact`, ejecutar `npm audit` y anotar en el diseño las versiones instaladas; si aparece algún aviso, parar y comentarlo antes de seguir

## 2. Fecha de compra con precisión (backend)

- [x] 2.1 Crear la migración que añade `precision_compra` (string(12), nulo) a `animales`, pone `exacta` en las filas que tienen `fecha_compra`, y su `down()`; ejecutarla en desarrollo y comprobarla en Adminer
- [x] 2.2 Añadir `precision_compra` a `Animal` (asignable y `cast` a `PrecisionFecha`), a `AnimalResource` (listado y ficha), a la factoría (estado `comprada` con precisión `exacta`) y a los seeders de prueba (alguna compra inventada de mes o de año)
- [x] 2.3 En `DatosAnimalRequest`: regla de `precision_compra` (`exacta`, `mes` o `anio`; obligatoria si hay fecha de compra y prohibida si no la hay o si el origen no es comprada), normalización de la fecha de compra según su precisión, y mensajes en castellano
- [x] 2.4 Pasar la precisión de la compra a `FechaAproximada::desde()` en las comprobaciones de orden de `DatosAnimalRequest` (compra frente a nacimiento y a la baja) y de `DatosBajaRequest` (baja frente a la compra)
- [x] 2.5 Pruebas: compra de mes y de año normalizadas, fecha sin precisión, precisión `desconocida`, precisión sin fecha, precisión con origen nacida, compra aproximada en el año del nacimiento (aceptada), baja anterior a una compra aproximada (422), alta histórica comprada sin fecha, compra antigua tratada como exacta tras la migración y precisión en el listado y la ficha; y que todas las pruebas actuales de compra y de bajas siguen pasando

## 3. Reglas del animal reutilizables (backend)

- [x] 3.1 Crear `app/Http/Requests/ReglasAnimal.php` (como `ReglasBaja`) con la normalización, las reglas por campo, los mensajes y las comprobaciones entre campos que no dependen de la base de datos (precisión de las fechas de nacimiento y compra, datos de compra, reproductor solo en machos, campos opcionales en el alta histórica, orden de las fechas)
- [x] 3.2 Hacer que `DatosAnimalRequest` use `ReglasAnimal`, sin cambiar su comportamiento, y comprobar que pasan todas las pruebas actuales del censo, los lotes y las bajas antes de seguir

## 4. Interpretación y validación de las filas (backend)

- [x] 4.1 Crear `app/Servicios/CargaCenso/Columnas.php` con las columnas admitidas, sus títulos, la normalización de títulos (mayúsculas, tildes, espacios), la relación título ↔ campo para los mensajes de error y la constante del límite de filas (2000)
- [x] 4.2 Crear el intérprete de valores: listas sin mayúsculas ni tildes, Reproductor vacío como No, fechas de nacimiento, compra y baja en `dd/mm/aaaa`, `aaaa-mm-dd`, `mm/aaaa` y `aaaa` con su precisión, vacío según la columna, y celdas vacías como no indicadas; con pruebas unitarias de cada formato y de fechas imposibles como `31/02/2021`
- [x] 4.3 Crear `app/Servicios/CargaCenso/CargaCenso.php` con `validar(filas)`: interpretar cada fila, decidir si es activa o alta histórica y aplicar `ReglasAnimal` y `ReglasBaja`, agrupando los errores por título de columna
- [x] 4.4 Añadir las comprobaciones contra el archivo y el censo con consultas por lotes (no una por fila): índice previo de todos los crotales del archivo, crotales que ya existen (`ya_existe`), crotales repetidos en el archivo, madre y padre por crotal en cualquier fila del archivo o en el censo con su sexo, genealogía circular, y lote por nombre (existe, activo, no en altas históricas); con una prueba que cuenta las consultas de un archivo de 2000 filas
- [x] 4.5 Calcular el resumen (total, nuevas, activas, bajas, ya existen, con errores)

## 5. Importación (backend)

- [x] 5.1 Añadir a `CargaCenso` el método `importar(filas, usuario)`: vuelve a validar y, si no hay errores, en una transacción bloquea primero los lotes del archivo (ordenados por id, como `CambiosLote`), vuelve a analizar (los lotes siguen activos), crea los animales nuevos sin la madre ni el padre del archivo, les asigna madre y padre, registra las bajas con `Bajas::registrarHistorica()` y mete los activos en su lote con `CambiosLote::mover()` (un identificador de operación por lote)
- [x] 5.2 Convertir la violación del índice único del código oficial al guardar en una excepción que se responde con 409 y el mensaje "El censo ha cambiado mientras se cargaba. Vuelve a comprobar el archivo"

## 6. API de la carga (backend)

- [x] 6.1 Crear `CargaCensoRequest`: lista `filas` de 1 a 2000 elementos (mensaje "La carga tiene más de 2000 filas. Divide el archivo en varios"), cada una con número de fila, UUID del animal, UUID de la baja y un objeto de celdas de texto con longitudes máximas, con los mensajes en castellano
- [x] 6.2 Crear `CargaCensoController` con `validar` (200) e `importar` (201 con el resumen, 200 si todo ya existía, 422 con las filas si hay errores)
- [x] 6.3 Registrar `POST /api/carga-censo/validar` y `POST /api/carga-censo/importar` dentro del grupo `auth:sanctum`

## 7. Pruebas del backend

- [x] 7.1 Crear en `tests/` un ayudante que construye filas de prueba con datos inventados (`ES 0000 0000 0001`…, "Lote de prueba A") para no repetirlas en cada prueba
- [x] 7.2 (Hecho en `CargaCensoAnalisisTest`, contra el servicio, junto con 7.3 y 7.4) títulos escritos de otra forma, valores de lista, fechas de mes y de año, compra solo con el año, compra aproximada en el año del nacimiento, activa comprada sin fecha de compra, fecha mal escrita, crotal con formato incorrecto, activa sin identificador electrónico, alta histórica con datos mínimos, datos de baja sin motivo, varios errores en una fila, y que validar no guarda nada
- [x] 7.3 Relaciones: madre en el archivo más abajo, padre en el archivo más abajo, madre en el censo, madre inexistente, madre del censo que es macho, madre de baja aceptada, genealogía circular, lote con otras mayúsculas, lote inexistente, lote archivado y alta histórica con lote
- [x] 7.4 Repetidos: crotal del censo escrito de otra forma (`ya_existe`), crotal del censo de baja (`ya_existe`), crotal repetido en el archivo con el número de la otra fila
- [x] 7.5 `CargaCensoImportarTest` (contra el servicio): carga correcta (identificadores enviados, madre y padre en filas posteriores, lote con movimiento, baja, compra aproximada, creador), una fila con errores no guarda nada, el mismo archivo dos veces (200 y sin repetidos), confirmación enviada dos veces, lote archivado entre validar e importar, y que estado y baja coinciden (`assertEstadoYBajasCoinciden()`)
- [x] 7.6 `CargaCensoRutasTest`: formato de la respuesta de validar por la API (errores como objeto), 401 sin sesión, carga vacía, 2000 filas aceptadas y 2001 filas (422 con el mensaje del límite)
- [x] 7.7 Comprobar a mano en MariaDB con `tests/Manual/concurrencia-lotes.php` (SQLite no lo reproduce): escenario 5 (archivar un lote mientras se confirma una carga, contraprueba C) y escenario 6 (dos importaciones a la vez con un crotal nuevo en común: una se guarda entera y la otra recibe 409 por la API sin guardar nada, contraprueba D)

## 8. Fecha de compra con precisión (frontend)

- [x] 8.1 Permitir en `CampoFechaPrecision` elegir qué precisiones se ofrecen (para quitar "Desconocida" en una compra obligatoria), sin cambiar su uso actual en el nacimiento ni en la baja (ya existía: la prop `conDesconocida`, que usa la baja; no ha hecho falta cambiar el componente)
- [x] 8.2 En `FormularioAnimal`, usar `CampoFechaPrecision` para la compra ("Desconocida" solo en el alta histórica y en la edición de una baja), cargar la precisión guardada al editar, enviar `fecha_compra` y `precision_compra`, vaciarlas al cambiar de origen y comprobar la fecha obligatoria antes de llamar a la API
- [x] 8.3 En `FichaAnimal`, mostrar la compra con el mismo formato que el nacimiento ("06/2023 (aprox.)", "2023 (aprox.)", guion si no hay fecha)
- [x] 8.4 Pruebas del formulario y de la ficha: elegir comprada (precisión exacta), compra sin fecha, compra de mes y de año, sin "Desconocida" en un alta normal, compra desconocida en un alta histórica, editar una compra aproximada, volver a nacida, y compra exacta, de mes, de año y sin fecha en la ficha

## 9. Plantilla y lectura del archivo (frontend)

- [x] 9.1 Crear `src/carga/columnas.js` con las columnas, sus títulos, los valores de las listas, la normalización de títulos (igual que en el backend) y la constante del límite de filas (2000)
- [x] 9.2 Crear `src/carga/plantillaXlsx.js`: genera con `fflate` un `.xlsx` con la hoja "Animales" (títulos en negrita e inmovilizados, columnas de texto), la hoja oculta "Listas", los desplegables hasta la fila 2000 y la hoja "Ayuda" con una fila de ejemplo inventada; recibe los nombres de los lotes activos
- [x] 9.3 Crear `src/carga/leerArchivo.js`: comprueba formato y tamaño, lee la primera hoja de un `.xlsx` con `read-excel-file` o un `.csv` con `papaparse` (UTF-8 con o sin BOM, `;` o `,`), empareja los títulos, salta filas vacías, comprueba el límite de filas con datos (mensaje con el número de filas, el máximo y la propuesta de dividir), convierte cada celda al texto esperado con `celdaATexto()` sin perder dígitos (fechas de Excel a `AAAA-MM-DD` con métodos UTC, enteros sin decimales ni notación científica, números de serie de Excel en las columnas de fecha, verdadero/falso a Sí/No), asigna número de fila y UUID, y devuelve los errores del archivo entero y las columnas desconocidas
- [x] 9.4 Crear `src/pruebas/hojaCalculo.js`, que genera `.xlsx` en memoria con datos inventados usando el generador de la plantilla, para las pruebas
- [x] 9.5 Pruebas de `leerArchivo`: `.xlsx` con títulos en otro orden, CSV con BOM y `;`, CSV sin BOM con tildes, CSV que no es UTF-8, falta la columna Crotal, columna desconocida, celda de fecha de Excel, filas vacías, plantilla sin rellenar, 2000 filas con datos y vacías intercaladas (se aceptan), 2345 filas (mensaje del límite) y archivo `.xls`
- [x] 9.6 Pruebas de `celdaATexto()`: fecha de Excel (también con el navegador en otra zona horaria, forzando `TZ` en Vitest), entero `12` y `12.0`, año `2021` numérico, número de 12 dígitos sin perder ninguno ni notación científica, número con decimales, número de serie `44269` en una columna de fecha y no en otra, verdadero/falso, texto y celda vacía
- [x] 9.7 Pruebas de la plantilla: se puede volver a leer con `leerArchivo`, tiene las hojas y los títulos, las columnas de texto y los desplegables con solo los lotes activos

## 10. Pantalla de carga (frontend)

- [x] 10.1 Crear `src/api/cargaCenso.js` con `validarCarga(filas)` e `importarCarga(filas)`, distinguiendo la respuesta 422 con filas, el 409 y los errores de conexión, con sus pruebas
- [x] 10.2 Crear la pantalla `CargaCenso` (`/mas/carga`) con el paso de inicio: explicación, "Descargar plantilla", elegir archivo y aviso sin conexión
- [x] 10.3 Añadir el paso "Leyendo y comprobando" con los avisos del archivo entero y el error del servidor con reintento
- [x] 10.4 Añadir la vista previa: resumen, filtro "Con errores · Se omiten · Todas", filas con "Fila N", crotal agrupado, tipo y errores por columna, y el botón "Cargar N animales" con sus condiciones
- [x] 10.5 Añadir la confirmación: botón desactivado mientras se envía, vuelta a la vista previa si el servidor devuelve errores o 409, y paso final con el resumen, `recargar()` del censo y enlace a Rebaño
- [x] 10.6 Añadir la ruta `mas/carga` en `App.jsx` y el enlace "Cargar desde Excel" en Más
- [x] 10.7 Pruebas de la pantalla y de Más: entrar, sin conexión, descargar la plantilla, ver los errores, filtro inicial, filas que se omiten, error del servidor, con errores no se puede confirmar, todas las filas ya existen, confirmar, doble pulsación, el censo cambió antes de confirmar, enlace en Más y recarga de `/mas/carga`

## 11. Comprobación final

- [x] 11.1 Pasar todas las pruebas del backend y del frontend, `oxlint` y `prettier`
- [x] 11.2 Abrir en Excel o LibreOffice la plantilla descargada desde la app: se abre sin ningún aviso de reparación, la hoja "Listas" está oculta, los desplegables ofrecen sus valores (también el de lotes activos), escribir `03/2021` o `ES 0000 0000 0001` en las columnas de texto se conserva tal cual, y la hoja "Ayuda" se lee bien
- [x] 11.3 Probar en el navegador con esa plantilla rellenada con datos inventados: errores en la vista previa, madre en una fila posterior, compra aproximada, carga correcta, volver a subir el mismo archivo (todo se omite) y los animales en Rebaño, con su lote, sus bajas y su compra en la ficha
- [x] 11.4 Dar de alta y editar a mano un animal comprado con fecha de compra de mes y de año, y ver la ficha
- [x] 11.5 Borrar de la base de datos de desarrollo solo los animales inventados creados en las pruebas a mano y el archivo de prueba del disco
- [x] 11.6 Revisar que no hay ningún `.xlsx` ni `.csv` en el repositorio ni datos reales en el código, las pruebas o los mensajes
