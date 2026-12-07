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
