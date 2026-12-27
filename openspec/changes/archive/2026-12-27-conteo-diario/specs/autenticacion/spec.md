## MODIFIED Requirements

### Requirement: Sesión caducada solo por respuesta del servidor
El cliente de API del frontend SHALL dar la sesión por caducada, y llevar al usuario al login, únicamente cuando el servidor responda 401, o 419 tras haber renovado el token CSRF y repetido la petición una vez. Las respuestas 502, 503 y 504 (el servidor web está en marcha, pero la API no responde) MUST tratarse en todas las pantallas como un error de red, es decir, como que no se puede conectar con el servidor. Un fallo de red, un tiempo de espera agotado o un error del servidor (5xx) MUST NOT dar la sesión por caducada ni sacar al usuario de la pantalla en la que está; en esos casos la petición MUST fallar con un error que la pantalla pueda mostrar.

#### Scenario: El servidor responde 401
- **WHEN** una petición a una ruta protegida recibe un 401
- **THEN** la app da la sesión por caducada y muestra el login

#### Scenario: Token CSRF caducado
- **WHEN** una petición que modifica datos recibe un 419
- **THEN** el cliente pide un token CSRF nuevo y repite la petición una vez, sin sacar al usuario de la app

#### Scenario: El 419 se repite
- **WHEN** la petición repetida tras renovar el token CSRF vuelve a recibir un 419
- **THEN** la app da la sesión por caducada y muestra el login

#### Scenario: Fallo de red
- **WHEN** una petición falla porque no hay conexión con el servidor
- **THEN** la petición termina con un error de red, el usuario sigue en la misma pantalla y la sesión no se da por caducada

#### Scenario: Tiempo de espera agotado
- **WHEN** el servidor no responde dentro del tiempo máximo de espera
- **THEN** la petición termina con un error de red, el usuario sigue en la misma pantalla y la sesión no se da por caducada

#### Scenario: La API está parada
- **WHEN** una petición recibe un 502, 503 o 504
- **THEN** la petición termina con un error de red, la pantalla indica que no se puede conectar con el servidor y la sesión no se da por caducada

#### Scenario: Error del servidor
- **WHEN** una petición recibe un error 500
- **THEN** la petición termina con un error, el usuario sigue en la misma pantalla y la sesión no se da por caducada
