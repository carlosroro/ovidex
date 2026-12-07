## MODIFIED Requirements

### Requirement: Pestaña Datos
La pestaña Datos SHALL mostrar lote, raza, nacimiento, origen, madre y padre, con un guion cuando no hay dato, y las notas si las hay. El nacimiento MUST mostrarse como `dd/mm/aaaa` si la precisión es exacta, como "mm/aaaa (aprox.)" si es de mes, como "aaaa (aprox.)" si es de año y como "Desconocida" si no se conoce. La madre y el padre MUST ser enlaces a sus fichas. El lote MUST ser un enlace a la pantalla del lote, seguido de "(archivado)" si el lote está archivado; si el animal no tiene lote, MUST mostrarse "Sin lote".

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
