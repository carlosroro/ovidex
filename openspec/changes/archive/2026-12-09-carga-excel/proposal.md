## Why

Dar de alta a mano un rebaño de cientos de animales, uno a uno desde el móvil, no es viable para empezar a usar la app. La carga inicial desde una hoja de cálculo forma parte de la fase 1 y es el paso que permite pasar del registro que ya se lleva en Excel al censo de la app, incluidas las ovejas que ya no están (altas históricas). Ahora que existen el alta histórica, las fechas con precisión, los datos de compra y los lotes, la carga puede apoyarse en todas esas reglas.

Al preparar la carga se ve además que la fecha de compra exacta muchas veces no se sabe (sobre todo en las ovejas compradas hace años), igual que pasa con el nacimiento. Exigirla completa obligaría a inventarla, así que pasa a admitir la misma precisión que el nacimiento, tanto en la carga como en el alta y la edición a mano.

## What Changes

- **Fecha de compra con precisión** (también en el alta y la edición a mano): la fecha de compra se puede indicar exacta, con mes y año o solo con el año, con el mismo selector que el nacimiento. La ficha la muestra como "03/2021 (aprox.)" o "2021 (aprox.)". Las compras que ya están guardadas pasan a tener precisión exacta. Las comprobaciones de orden de fechas (compra no anterior al nacimiento, baja no anterior a la compra) ya admiten fechas aproximadas y se aplican también a la compra.
- **Pantalla "Cargar desde Excel"** en la sección Más (`/mas/carga`), pensada para usarla desde el PC:
  - **Descargar la plantilla**: un `.xlsx` que genera la propia app, con una hoja para rellenar (solo la fila de títulos), las columnas de códigos y fechas en formato texto, desplegables en los campos con valores fijos (sexo, identificador electrónico, origen, motivo y causa de baja, lote…) y una hoja de ayuda con la explicación de cada columna y una fila de ejemplo inventada que no se carga.
  - **Elegir un archivo** `.xlsx` o `.csv`. El CSV admite separador punto y coma (o coma) y UTF-8 con o sin BOM, que es como lo guarda Excel en español.
  - **Vista previa fila a fila** antes de guardar nada: resumen (animales nuevos, activos, de baja, que ya están en el censo y filas con errores) y, en cada fila, su número en el archivo, el crotal y los errores de cada columna.
  - **Confirmar la carga**: solo se puede si no hay ninguna fila con errores (todo o nada). Se guardan todos los animales nuevos en una sola operación.
- **Reglas de la carga** (las mismas que el alta a mano, más las propias de un archivo):
  - Cada fila es un alta normal o, si lleva motivo de baja, un **alta histórica** con los mismos campos opcionales.
  - **Fechas aproximadas** (nacimiento, compra y baja): la precisión se deduce de cómo está escrita la fecha (`dd/mm/aaaa`, `mm/aaaa`, `aaaa` o vacía).
  - **Límite de 2000 filas con datos por archivo**, con un mensaje que dice cuántas tiene y propone dividirlo (como las filas que ya están en el censo se omiten, los archivos se pueden cargar uno detrás de otro).
  - **Crotal que ya está en el censo**: la fila se **omite con un aviso** y no bloquea la carga. Así, subir dos veces el mismo archivo no duplica ningún animal y se puede cargar el rebaño por partes. Los datos del animal que ya existe no se cambian.
  - **Crotal repetido dentro del archivo**: error en todas las filas que lo repiten.
  - **Madre y padre por su crotal**: se buscan en el censo y en el mismo archivo, en cualquier fila (también en una posterior a la del hijo). Si no están en ninguno de los dos, es un error.
  - **Lote por su nombre**: tiene que existir y estar activo; si no, es un error. Los animales de baja no pueden llevar lote.
- **API REST protegida** con dos rutas: una que valida las filas sin guardar nada y otra que las vuelve a validar y las guarda en una sola transacción.
- **Reglas del animal reutilizables**: las comprobaciones del alta se sacan a una clase común para que el formulario y la carga apliquen exactamente las mismas reglas.
- **Pruebas** del backend (interpretación de los valores, cada tipo de error, repetidos, madres en el archivo, todo o nada, carga repetida) y del frontend (lectura de `.xlsx` y `.csv`, plantilla, vista previa y confirmación). Los archivos de prueba se generan desde el código de las pruebas con datos inventados; no se guarda ningún `.xlsx` ni `.csv` en el repositorio.

## Capabilities

### New Capabilities
- `carga-censo`: en el backend, columnas admitidas y cómo se interpretan sus valores, validación fila a fila contra el censo y contra el propio archivo, crotales que ya existen, todo o nada, y API para validar e importar.
- `pantalla-carga-censo`: en el frontend, la plantilla descargable, la lectura del archivo en el navegador, la vista previa con los errores fila a fila y la confirmación.

### Modified Capabilities
- `censo`: la fecha de compra se guarda con su precisión (`exacta`, `mes` o `anio`), y la API la recibe y la devuelve.
- `formulario-animal`: la fecha de compra se elige con el mismo selector de precisión que el nacimiento.
- `ficha-animal`: la fecha de compra se muestra según su precisión.
- `navegacion`: la sección Más enlaza a la nueva subpantalla "Cargar desde Excel" (`/mas/carga`).

## Impact

- **Backend**: migración que añade `precision_compra` a `animales` (las compras guardadas pasan a `exacta`); cambios en `DatosAnimalRequest`, `DatosBajaRequest` (orden de fechas con la precisión de la compra), `Animal`, `AnimalResource`, la factoría y los seeders; servicio nuevo que interpreta y valida las filas y las guarda; Form Request y controlador de la carga; rutas nuevas dentro del grupo `auth:sanctum`; extracción de las reglas del animal desde `DatosAnimalRequest` a una clase reutilizable (sin cambiar su comportamiento); pruebas.
- **Frontend**: fecha de compra con `CampoFechaPrecision` en `FormularioAnimal` y con su precisión en `FichaAnimal`; pantalla de carga, lectura de `.xlsx` y `.csv`, generador de la plantilla, cliente de la API de carga, enlace en Más, ruta en `App.jsx` y pruebas.
- **Dependencias nuevas (solo frontend)**: `read-excel-file` (leer `.xlsx`), `papaparse` (leer `.csv`) y `fflate` (comprimir la plantilla `.xlsx`; ya viene como dependencia de `read-excel-file`). Las tres están mantenidas y sin avisos de seguridad conocidos (comprobado con `npm audit`; detalles en el diseño).
- **Base de datos**: una columna nueva (`precision_compra`). No hay datos reales que convertir; en desarrollo, las compras de prueba pasan a precisión exacta.

## Fuera de este cambio

- Actualizar con el archivo los datos de animales que ya están en el censo (la fila se omite).
- Importar solo las filas correctas dejando fuera las erróneas.
- Crear lotes desde el archivo (hay que crearlos antes en la app).
- El formato antiguo `.xls` y las hojas de cálculo de otros programas (`.ods`): se pueden guardar como `.xlsx` o `.csv`.
- Fotos: se añaden después desde cada ficha o con el recorrido "Ovejas sin fotos".
- Partos, cubriciones, tratamientos u otros datos que no son la ficha del animal y su baja.
- Exportar el censo a Excel (fase 6).
- Guardar un registro de las cargas realizadas (quién y cuándo); cada animal ya guarda quién lo creó.
- Cargar sin conexión: la carga necesita el servidor.
