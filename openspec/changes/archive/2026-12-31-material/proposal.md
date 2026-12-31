## Why

La sección Almacén está vacía: no hay forma de saber qué material hay, dónde está, en qué estado ni cuánto vale. El inventario de material es una de las piezas que faltan de la fase 1 y deja abierta la sección Almacén para la alimentación, que llegará más adelante.

## What Changes

- **Inventario de material**: cada ficha tiene nombre, categoría, cantidad, ubicación, estado, fecha de compra, precio de compra, fotos y notas. El nombre se puede repetir; la app avisa, pero deja guardar.
- **Categorías fijas**: Tablones, Dornajos, Comederos, Bebederos, Herramientas, Maquinaria y Otros. La lista está en un solo sitio, el backend, y el frontend la pide: añadir una categoría es tocar un único archivo.
- **Estados**: Nuevo, Bueno, Regular y Para reparar. Es uno por ficha.
- **Precio exacto**: se escribe por unidad o por el total, y se guarda siempre por unidad, con hasta 6 decimales y nunca en coma flotante. Con esa precisión, el valor total vuelve a dar siempre el importe escrito, al céntimo. Se muestra en formato español (1.234,50 €) y, si el precio por unidad no es exacto, precedido de «≈».
- **Valor del inventario** total y por categoría, indicando cuántos materiales no tienen precio. Al buscar o filtrar pasa a ser el de los materiales que se ven, con la etiqueta «Valor de lo mostrado». Los archivados nunca cuentan.
- **Archivar en lugar de borrar**: un material archivado deja de contar en el inventario, conserva sus datos, sus fotos y su historial, y se puede reactivar.
- **Dos personas a la vez**: cada cambio envía solo los campos modificados. Si las dos tocan campos distintos, se conservan los dos cambios; si tocan el mismo, vale el hecho más tarde según la hora del móvil, llegue cuando llegue, y el otro queda en el historial.
- **Reenvíos sin duplicados**: cada alta y cada cambio llevan un UUID y su hora, generados en el navegador. Si llegan dos veces, la segunda se da por buena sin guardar nada más.
- **Historial** visible en la ficha: quién cambió qué, cuándo, y qué cambios no se aplicaron. Queda preparado para la actividad reciente de Inicio.
- **Fotos** en galería, con una foto principal que se puede cambiar.
- **Sección Almacén** con dos pestañas: Material, ya disponible, y Alimentación, que indica que llegará más adelante.

## Capabilities

### New Capabilities
- `material`: datos de un material, categorías y estados, precio exacto, archivado, cambios campo a campo con su historial, reenvíos sin duplicar, API protegida y materiales de prueba en desarrollo.
- `pantallas-material`: lista con búsqueda y filtros, valor por categoría, ficha con galería e historial, y formulario de alta y edición.

### Modified Capabilities
- `fotos`: las fotos pueden pertenecer también a un material, con su propia ruta de subida y su carpeta, que se renombra al cambiar el nombre.
- `navegacion`: Almacén deja de ser una pantalla vacía y tiene pestañas y subpantallas propias.

## Impact

- **Backend**: tablas nuevas `materiales`, `operaciones_material` y `cambios_material`, modelos, enumeraciones `CategoriaMaterial` y `EstadoMaterial`, servicio `Materiales`, controlador, Form Requests, Resources, rutas dentro de `auth:sanctum`, seeder y pruebas. Cambios pequeños en `AlmacenFotos`, `FotoController` y `Conteos` (la regla de la hora adelantada pasa a un sitio común, sin cambiar lo que hace).
- **Frontend**: `api/materiales.js`, `MaterialProvider`, utilidades de dinero, pantallas de Almacén y sus rutas. `useSubidasFotos` y `VisorFotos` se generalizan para servir también al material; la ficha del animal no cambia de comportamiento.
- **Base de datos**: solo tablas nuevas; no cambia ninguna existente.
- Sin dependencias nuevas.

## Fuera de este cambio

- Alimentación: productos, compras, recuentos y estadísticas.
- Actividad reciente en Inicio: aquí solo se guarda lo necesario.
- Funcionamiento sin conexión (copia local y cola de pendientes, fase 2). Hasta entonces, para guardar hace falta conexión con el servidor.
- Registrar bajas de material con motivo, fecha o número de unidades.
- Varios estados dentro de una misma ficha: para separar las unidades averiadas se crea otra ficha.
- Gestionar categorías o ubicaciones desde la app.
- Proveedor, garantía, amortización y varias compras del mismo material con precios distintos.
- Cargar el inventario desde una hoja de cálculo y exportarlo.
