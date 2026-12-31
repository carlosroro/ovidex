# Comprobaciones pendientes en un móvil real

Puntos que no se pueden comprobar desde el PC, ni siquiera con el modo dispositivo del navegador, y que quedan para probar en un móvil real con la app instalada como PWA (fase 2).

Cómo usar este archivo:

- Cada cambio añade su propia sección con lo que no se ha podido comprobar desde el PC.
- Al probarlo en el móvil, marca cada punto (`- [x]`) y, si algo falla, anota el problema debajo para abrir un cambio que lo arregle.
- Este archivo se sube al repositorio: describe las comprobaciones de forma genérica, sin datos reales de la explotación.

## Lotes

Cambio de OpenSpec `lotes`. Desde el PC se probó con el modo dispositivo de Chrome, en modo claro y oscuro.

- [ ] **Selector del sistema**: al tocar un desplegable (filtro "Lote" de Rebaño y campo "Lote" del formulario del animal) se abre el selector propio del móvil, se lee bien en modo claro y oscuro, y el grupo "Archivados" del filtro se distingue.
- [ ] **Sin zoom al enfocar**: en iPhone, al tocar un desplegable o un campo de texto la página no se amplía (los campos usan letra de 18 px para evitarlo).
- [ ] **Zona de la barra de gestos**: la barra de selección del modo Seleccionar, la hoja "Mover a lote" y la barra inferior respetan la zona segura, con y sin barra de gestos (en el PC esa zona mide 0).
- [ ] **Barra de selección y botón ➕**: la barra fija no tapa la última tarjeta, el botón ➕ central no la tapa a ella, y no se pulsa el ➕ sin querer al usar "Cancelar" o "Mover a lote".
- [ ] **Teclado virtual**: con el modo Seleccionar activo, al escribir en el buscador la barra fija no tapa el campo; en el formulario de lote, el teclado no tapa el campo en el que se escribe.
- [ ] **Uso con el dedo**: marcar y desmarcar tarjetas en el modo Seleccionar sin abrir fichas por error, elegir el destino en la hoja "Mover a lote" y usar los botones de la pantalla del lote.
- [ ] **Botón o gesto atrás del sistema** (Android): con el diálogo de archivar o la hoja "Mover a lote" abiertos, el gesto atrás los cierra sin salir de la pantalla ni dejar la app en un estado raro.

## Fotos de los animales

Cambio de OpenSpec `fotos-animales` (archivado). Desde el PC se comprobó con fotos hechas con un móvil y pasadas al PC; lo siguiente quedó anotado en su diseño (sección 12) para el móvil real.

- [ ] **Cámara**: "Hacer foto" abre la cámara trasera, "Elegir del móvil" permite elegir varias fotos, y una foto hecha en vertical se ve y se guarda derecha.
- [ ] **Uso con el dedo**: tamaño de los botones, deslizar entre fotos en el visor, menús inferiores y la cola de subidas con varias fotos.
- [ ] **Sesión desde la red local**: las fotos y las miniaturas (`<img src="/api/fotos/…">`) se cargan con la sesión del móvil a través de la red local (riesgo de Sanctum con la cabecera `Referer`, descrito en los riesgos de ese diseño).
- [ ] **Recorrido "Ovejas sin fotos"** completo, hecho sobre el terreno.

## Altas y bajas

Cambio de OpenSpec `altas-bajas`. Desde el PC se probó con el modo dispositivo de Chrome, en modo claro y oscuro.

- [ ] **Selectores de fecha del sistema**: la fecha de baja y la fecha de compra abren el calendario propio del móvil, no dejan elegir un día posterior a hoy y se leen bien en modo claro y oscuro. El desplegable del mes (fechas de "Mes y año") abre el selector del sistema.
- [ ] **Teclado numérico**: el buscador del campo Animal de la pantalla de baja y los campos de año (nacimiento y fecha de baja) abren el teclado numérico.
- [ ] **Sin zoom al enfocar**: en iPhone, al tocar los campos de fecha, de año, de detalle o de procedencia la página no se amplía.
- [ ] **Teclado virtual**: en la pantalla de baja y en el alta histórica (el formulario más largo), el teclado no tapa el campo en el que se escribe, y los botones "Dar de baja" o "Guardar" se alcanzan sin cerrar el teclado de forma rara.
- [ ] **Uso con el dedo**: el botón rojo "Dar de baja" del final de la ficha no se pulsa sin querer al desplazarse, las siete causas de muerte se eligen sin tocar la de al lado, y los botones "Corregir" y "Anular baja" del bloque "De baja" tienen tamaño suficiente.
- [ ] **Zona de la barra de gestos**: los botones del final del formulario de baja y del alta histórica no quedan tapados por la barra inferior ni por la barra de gestos.
- [ ] **Botón o gesto atrás del sistema** (Android): con el diálogo "¿Anular la baja?" abierto, el gesto atrás lo cierra sin anular; tras dar de baja o anular, atrás no vuelve al formulario ya enviado; tras abrir "Baja" desde el menú "Registrar", atrás vuelve a la pantalla anterior.

## Carga desde una hoja de cálculo

Cambio de OpenSpec `carga-excel`. Desde el PC se prueba en el navegador, en modo claro y oscuro, con archivos inventados (`.xlsx` y `.csv`) (tareas 11.3 y 11.4); la plantilla se abrió en LibreOffice Calc (tarea 11.2).

- [ ] **Elegir el archivo**: "Elegir archivo" abre el selector del móvil y deja elegir un `.xlsx` o un `.csv` guardado en el móvil o en la nube; los demás archivos aparecen desactivados o dan el aviso de formato.
- [ ] **Descargar la plantilla**: "Descargar plantilla" la guarda en las descargas del móvil (en iPhone, Safari puede mostrar antes una vista previa con el botón de descargar) y se abre con la hoja de cálculo del móvil.
- [ ] **Rendimiento**: leer y comprobar un archivo de unas 2000 filas no deja la pantalla colgada, y la vista previa con el filtro "Todas" se desplaza con fluidez.
- [ ] **Uso con el dedo**: el filtro "Con errores · Se omiten · Todas", los errores largos de cada fila y los botones "Cargar N animales" y "Elegir otro archivo" se leen y se pulsan bien; el botón de cargar no queda tapado por la barra inferior ni por la barra de gestos.
- [ ] **Sin conexión**: con la app ya abierta, apaga la wifi, sal a Más y vuelve a entrar en la carga (sin recargar la app: al recargar sin conexión sale el aviso general de la app, no el de esta pantalla). La pantalla avisa de que la carga necesita conexión y no deja elegir archivo; al volver la wifi, "Volver a comprobar la conexión" lo permite. Con la app instalada como PWA, la pantalla se abre también sin conexión (se descarga aparte del resto de la app: comprobar que queda guardada).
- [ ] **Botón o gesto atrás del sistema** (Android): en la vista previa o tras terminar la carga, atrás vuelve a Más sin repetir la carga.

## Conteo diario

Cambio de OpenSpec `conteo-diario`. Desde el PC se prueba en el navegador, en modo claro y oscuro y con dos usuarios a la vez (tareas 8.2 a 8.4).

- [ ] **Con una mano**: contar todos los lotes sujetando el móvil con una sola mano. Los botones − y +, "Están todos" y "Guardar" se alcanzan con el pulgar y no se pulsa el de al lado.
- [ ] **Toques rápidos**: pulsar + o − varias veces seguidas suma o resta todas y no amplía la página.
- [ ] **Teclado numérico**: al tocar el número se abre el teclado numérico con todo seleccionado; se escribe encima, el teclado no tapa el campo e Intro lo cierra sin guardar nada. También en la hoja "Corregir".
- [ ] **Sin zoom al enfocar**: en iPhone, al tocar un número la página no se amplía.
- [ ] **Barra de totales**: no tapa el final del último lote (tampoco con el aviso de guardado o de error abierto), respeta la barra de gestos y no se pulsa el ➕ sin querer al ir a "Guardar".
- [ ] **A pleno sol y de noche**: los tres estados ("Sin contar", "Sin guardar" y "Guardado"), las diferencias y el gráfico se distinguen bien en modo claro y oscuro.
- [ ] **Gráfico con el dedo**: al tocar un día aparecen sus números, y al deslizar en vertical sobre el gráfico la página se desplaza.
- [ ] **Salir y volver a la app**: con un lote sin guardar, cambiar a otra app o bloquear el móvil un rato y volver. Lo escrito sigue ahí y se ve lo que haya contado la otra persona.
- [ ] **Guardar sin cobertura**: perder la wifi con lotes sin guardar, pulsar "Guardar" y repetirlo al recuperarla. No se pierde ni se duplica ningún conteo.
- [ ] **Botón o gesto atrás del sistema** (Android): con la hoja "Corregir" abierta, atrás la cierra sin guardar; desde un día del historial, atrás vuelve al mismo periodo.

## Material

Cambio de OpenSpec `material`. Desde el PC se prueba en el navegador, en modo claro y oscuro, con dos usuarios a la vez y con el servidor parado (tareas 13.2 a 13.4).

- [ ] **Teclado del precio**: al tocar el importe se abre el teclado numérico con decimales. Si solo ofrece el punto, `12.50` se entiende como 12,50 €; con coma, también.
- [ ] **Cantidad**: al tocar el número se abre el teclado numérico con todo seleccionado, y al pulsar − o + varias veces seguidas cuenta todas y no amplía la página.
- [ ] **Sugerencias de ubicación**: al escribir en "Ubicación" aparecen las ya usadas (cada móvil las enseña a su manera, encima del teclado o debajo del campo), se eligen con el dedo y se puede escribir otra distinta.
- [ ] **Teclado virtual**: no tapa el campo en el que se escribe, tampoco "Notas", y "Guardar" se alcanza sin cerrar el teclado de forma rara.
- [ ] **Sin zoom al enfocar**: en iPhone, al tocar cualquier campo del formulario o el buscador la página no se amplía.
- [ ] **Cámara**: "Hacer foto" abre la cámara trasera, "Elegir del móvil" permite elegir varias, y una foto hecha en vertical se ve derecha en la ficha y en la lista.
- [ ] **Foto con ubicación**: con la ubicación de la cámara activada, hacer una foto de prueba (en un sitio que no sea la explotación) y subirla. Al mirar en el PC las propiedades del archivo guardado, no aparece el GPS.
- [ ] **Visor con el dedo**: deslizar entre fotos, y pulsar "Usar como principal" sin tocar "Borrar" por error.
- [ ] **A pleno sol y de noche**: se distinguen la etiqueta "Para reparar", el aviso de cambios no aplicados y el recuadro "No aplicado" del historial, en modo claro y oscuro.
- [ ] **Guardar sin cobertura**: perder la wifi con el formulario relleno, pulsar "Guardar" y repetirlo al recuperarla. No se pierde lo escrito ni se duplica el material.
- [ ] **Botón o gesto atrás del sistema** (Android): con el diálogo de archivar o el visor abiertos, atrás los cierra sin archivar ni salir de la ficha; tras guardar, atrás no vuelve al formulario; desde la ficha, atrás vuelve a la lista con los mismos filtros.
