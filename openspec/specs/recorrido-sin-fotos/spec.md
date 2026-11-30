# recorrido-sin-fotos Specification

## Purpose
Completar sobre el terreno las fotos de identificación que faltan, recorriendo de uno en uno los animales activos sin foto de cara o de costado.
## Requirements
### Requirement: Recorrido de ovejas sin fotos
La pantalla "Ovejas sin fotos" (`/rebano/sin-fotos`) SHALL recorrer de uno en uno los animales activos a los que les falta la foto de cara, la de costado o las dos, ordenados por código oficial. Para cada animal MUST mostrar su nombre o número (o los últimos 4 dígitos del crotal si no tiene), su código oficial agrupado y destacado, su posición en el recorrido ("3 de 12"), los huecos de cara y costado (con el mismo funcionamiento que en la ficha) y los botones "Siguiente" y "Ver ficha". La lista de animales MUST fijarse al entrar en la pantalla, de modo que completar las fotos de un animal no lo saque del recorrido mientras se está en él.

#### Scenario: Empezar el recorrido
- **WHEN** hay tres animales activos sin alguna foto de identificación y el usuario entra en "Ovejas sin fotos"
- **THEN** ve el primero por código oficial, con "1 de 3" y sus dos huecos de foto

#### Scenario: Completar y pasar al siguiente
- **WHEN** el usuario hace la foto que le faltaba al animal actual y pulsa "Siguiente"
- **THEN** el hueco muestra la foto nueva antes de pulsar, y después ve el siguiente animal con "2 de 3"

#### Scenario: Saltar un animal
- **WHEN** el usuario pulsa "Siguiente" sin hacer ninguna foto
- **THEN** pasa al siguiente animal y el anterior sigue apareciendo como pendiente en Rebaño

#### Scenario: Ver la ficha
- **WHEN** el usuario pulsa "Ver ficha"
- **THEN** se abre la ficha de ese animal

#### Scenario: Animales de baja
- **WHEN** un animal de baja no tiene fotos
- **THEN** no aparece en el recorrido

### Requirement: Fin del recorrido
Al pulsar "Siguiente" en el último animal, o al entrar si no falta ninguna foto, la pantalla SHALL mostrar el mensaje "No quedan ovejas sin fotos" si ya no falta ninguna o "Has llegado al final" si alguna sigue pendiente, junto con un botón para volver a Rebaño. Si se recarga la pantalla, el recorrido MUST empezar de nuevo con los animales que siguen pendientes.

#### Scenario: Todo completado
- **WHEN** el usuario completa las fotos del último animal pendiente y pulsa "Siguiente"
- **THEN** ve "No quedan ovejas sin fotos" y un botón para volver a Rebaño

#### Scenario: Final con pendientes
- **WHEN** el usuario se ha saltado algún animal y pulsa "Siguiente" en el último
- **THEN** ve "Has llegado al final" y un botón para volver a Rebaño

#### Scenario: Recargar
- **WHEN** el usuario completa el primer animal de tres, pasa al segundo y recarga la página
- **THEN** el recorrido empieza por el segundo animal con "1 de 2"

