## MODIFIED Requirements

### Requirement: Pestaña Datos
La pestaña Datos SHALL mostrar lote, raza, nacimiento, origen, madre y padre, con un guion cuando no hay dato, y las notas si las hay. Si el origen es comprada, MUST mostrar además la fecha de compra y la procedencia (con un guion si no se conoce); si el origen no se sabe, MUST mostrar "No consta". El nacimiento y la compra MUST mostrarse como `dd/mm/aaaa` si la precisión es exacta, como "mm/aaaa (aprox.)" si es de mes, como "aaaa (aprox.)" si es de año, y el nacimiento como "Desconocida" si no se conoce. La madre y el padre MUST ser enlaces a sus fichas. El lote MUST ser un enlace a la pantalla del lote, seguido de "(archivado)" si el lote está archivado; si el animal no tiene lote, MUST mostrarse "Sin lote".

#### Scenario: Nacimiento exacto
- **WHEN** el animal nació el 14/03/2021 y la precisión es exacta
- **THEN** el nacimiento se muestra como "14/03/2021"

#### Scenario: Nacimiento con precisión de mes
- **WHEN** el animal tiene la fecha 2021-03-01 con precisión de mes
- **THEN** el nacimiento se muestra como "03/2021 (aprox.)"

#### Scenario: Nacimiento con precisión de año
- **WHEN** el animal tiene la fecha 2021-01-01 con precisión de año
- **THEN** el nacimiento se muestra como "2021 (aprox.)"

#### Scenario: Ir a la madre
- **WHEN** el usuario pulsa el enlace de la madre
- **THEN** se abre la ficha de la madre con la pestaña Datos seleccionada

#### Scenario: Sin padre
- **WHEN** el animal no tiene padre
- **THEN** en Padre aparece un guion

#### Scenario: Ir al lote
- **WHEN** el animal está en "Lote de prueba A" y el usuario pulsa el enlace del lote
- **THEN** se abre la pantalla de ese lote

#### Scenario: Sin lote
- **WHEN** el animal no está en ningún lote
- **THEN** en Lote aparece "Sin lote"

#### Scenario: Lote archivado
- **WHEN** el animal es una baja que sigue en un lote archivado
- **THEN** en Lote aparece el enlace al lote seguido de "(archivado)"

#### Scenario: Animal comprado
- **WHEN** el animal se compró el 01/06/2023 con precisión exacta y la procedencia "Procedencia de prueba"
- **THEN** la pestaña Datos muestra "Comprada", la compra "01/06/2023" y la procedencia "Procedencia de prueba"

#### Scenario: Compra con precisión de mes
- **WHEN** el animal tiene la fecha de compra 2023-06-01 con precisión de mes
- **THEN** la compra se muestra como "06/2023 (aprox.)"

#### Scenario: Compra con precisión de año
- **WHEN** el animal tiene la fecha de compra 2023-01-01 con precisión de año
- **THEN** la compra se muestra como "2023 (aprox.)"

#### Scenario: Compra sin fecha
- **WHEN** el animal es un alta histórica comprada sin fecha de compra
- **THEN** en la compra aparece un guion

#### Scenario: Origen sin saber
- **WHEN** el animal es un alta histórica sin origen
- **THEN** en Origen aparece "No consta" y no aparecen la compra ni la procedencia
