## MODIFIED Requirements

### Requirement: Datos de un animal
El sistema SHALL guardar ovejas y carneros en el mismo censo. Cada animal MUST tener: identificador UUID, código oficial (obligatorio y único), tipo de identificador electrónico (`bolo`, `crotal_electronico` o `ninguno`; obligatorio en los animales activos), nombre o número (opcional, máximo 40 caracteres), sexo (`hembra` o `macho`, obligatorio), si es reproductor (sí o no), raza (opcional, máximo 50 caracteres), fecha de nacimiento con su precisión (`exacta`, `mes`, `anio` o `desconocida`), origen (`nacida` o `comprada`; obligatorio en los animales activos), fecha de compra con su precisión y procedencia (solo en los comprados), madre y padre (opcionales, otros animales del censo), lote (opcional, un lote existente), estado (`activa` o `baja`), notas (opcional, máximo 2000 caracteres), quién lo creó, quién lo modificó por última vez y las fechas de creación y modificación.

#### Scenario: Alta con los datos mínimos
- **WHEN** se crea un animal indicando solo identificador, código oficial, tipo de identificador electrónico, sexo, precisión de nacimiento desconocida y origen `nacida`
- **THEN** el animal se guarda sin nombre, raza, fecha, compra, madre, padre, lote ni notas, y no es reproductor

#### Scenario: Valor no permitido
- **WHEN** se intenta crear un animal con un sexo, tipo de identificador, precisión u origen que no está en la lista permitida
- **THEN** la API responde 422 con un mensaje en el campo correspondiente

#### Scenario: Activo sin identificador electrónico
- **WHEN** se crea un animal activo sin tipo de identificador electrónico
- **THEN** la API responde 422 con el mensaje "Elige el identificador electrónico"

### Requirement: Datos de compra
Con origen `comprada`, el animal SHALL guardar la fecha de compra con su precisión (`exacta`, `mes` o `anio`) y la procedencia (opcional, texto de máximo 100 caracteres). La fecha y la precisión de la compra MUST indicarse juntas o no indicarse ninguna de las dos. Con precisión `mes`, la fecha MUST guardarse como el día 1 de ese mes, y con precisión `anio`, como el 1 de enero de ese año; la fecha guardada MUST NOT ser posterior al día actual. La precisión `desconocida` MUST NOT admitirse en la compra: si no se sabe, la fecha de compra se deja vacía. En los animales activos, la fecha de compra MUST ser obligatoria cuando el origen es `comprada`; en los de baja, MUST ser opcional. Con otro origen, la fecha de compra, su precisión y la procedencia MUST NOT indicarse. Las compras guardadas antes de existir la precisión MUST tratarse como exactas.

#### Scenario: Compra sin fecha
- **WHEN** se crea un animal activo con origen `comprada` sin fecha de compra
- **THEN** la API responde 422 con el mensaje "Indica la fecha de compra"

#### Scenario: Compra con procedencia
- **WHEN** se crea un animal con origen `comprada`, una fecha de compra exacta y la procedencia "Procedencia de prueba"
- **THEN** el animal se guarda con esa fecha, precisión `exacta` y esa procedencia

#### Scenario: Compra con precisión de mes
- **WHEN** se crea un animal con origen `comprada`, precisión de compra `mes` y la fecha `2021-03-14`
- **THEN** se guarda la fecha de compra `2021-03-01` con precisión `mes`

#### Scenario: Compra con precisión de año
- **WHEN** se crea un animal con origen `comprada`, precisión de compra `anio` y la fecha `2021-03-14`
- **THEN** se guarda la fecha de compra `2021-01-01` con precisión `anio`

#### Scenario: Fecha de compra sin precisión
- **WHEN** se crea un animal con origen `comprada` y una fecha de compra sin precisión
- **THEN** la API responde 422 con el mensaje "Elige la precisión de la fecha de compra"

#### Scenario: Precisión desconocida en la compra
- **WHEN** se crea un animal con origen `comprada` y precisión de compra `desconocida`
- **THEN** la API responde 422 con un error en la precisión de la fecha de compra

#### Scenario: Fecha de compra en un animal nacido en la explotación
- **WHEN** se crea un animal con origen `nacida` y una fecha de compra
- **THEN** la API responde 422 con un error en la fecha de compra

#### Scenario: Compra antes del nacimiento
- **WHEN** se crea un animal nacido el 10/05/2021 con fecha de compra exacta 01/05/2021
- **THEN** la API responde 422 con el mensaje "La fecha de compra no puede ser anterior al nacimiento"

#### Scenario: Compra aproximada en el año del nacimiento
- **WHEN** se crea un animal nacido el 10/05/2021 con fecha de compra de precisión `anio` y el año 2021
- **THEN** se acepta

#### Scenario: Baja anterior a una compra aproximada
- **WHEN** un animal tiene compra de precisión `anio` en 2023 y se le da de baja con fecha exacta 01/05/2022
- **THEN** la API responde 422 con el mensaje "La fecha de baja no puede ser anterior a la compra"

#### Scenario: Compra antigua sin precisión guardada
- **WHEN** un animal tenía guardada una fecha de compra antes de este cambio
- **THEN** su precisión de compra es `exacta`

#### Scenario: Precisión en la respuesta
- **WHEN** se pide un animal comprado, en el listado o en la ficha
- **THEN** la respuesta incluye la fecha de compra y su precisión
