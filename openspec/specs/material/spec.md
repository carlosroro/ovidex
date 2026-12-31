# material Specification

## Purpose
Guardar el inventario de material de la explotación: los datos de cada material, con su precio exacto por unidad y su estado (en uso o archivado, sin borrarlo nunca); aplicar los cambios campo a campo de modo que valga el último cuando dos personas editan lo mismo, conservar en un historial quién cambió qué y cuándo, admitir reenvíos sin duplicar y ofrecerlo mediante una API protegida por la sesión.
## Requirements
### Requirement: Datos de un material
El sistema SHALL guardar el material de la explotación. Cada material MUST tener: identificador UUID, nombre (obligatorio, máximo 80 caracteres), categoría (obligatoria), cantidad (entero de 1 a 9999), ubicación (opcional, máximo 80 caracteres), estado (`nuevo`, `bueno`, `regular` o `para_reparar`; obligatorio), fecha de compra con su precisión (opcional), precio de compra por unidad (opcional), foto principal elegida (opcional), notas (opcional, máximo 2000 caracteres), si está archivado, quién lo creó, quién lo modificó por última vez y las fechas de creación y modificación. El nombre y la ubicación MUST guardarse sin espacios al principio ni al final y con los espacios seguidos reducidos a uno. El nombre MUST poder repetirse.

#### Scenario: Alta con los datos mínimos
- **WHEN** se crea un material con identificador, hora, nombre, categoría, cantidad y estado
- **THEN** se guarda sin ubicación, fecha de compra, precio, foto principal ni notas, y no está archivado

#### Scenario: Cantidad cero
- **WHEN** se intenta crear un material con cantidad 0
- **THEN** la API responde 422 con un error en la cantidad

#### Scenario: Nombre repetido
- **WHEN** existe "Comedero de prueba" y se crea otro material con el mismo nombre
- **THEN** la API responde 201 y hay dos materiales con ese nombre

#### Scenario: Nombre solo con espacios
- **WHEN** se crea un material con el nombre `"   "`
- **THEN** la API responde 422 con el mensaje "Escribe el nombre del material"

### Requirement: Categorías y estados definidos en un solo sitio
Las categorías SHALL ser Tablones, Dornajos, Comederos, Bebederos, Herramientas, Maquinaria y Otros, y los estados, Nuevo, Bueno, Regular y Para reparar. Cada lista MUST estar definida en un único lugar del backend, y la API MUST ofrecerlas con su valor y su texto, en el orden en que se muestran, en `GET /api/materiales/opciones`. El frontend MUST NOT contener su propia lista de categorías. Añadir una categoría MUST NOT requerir cambios en el frontend ni en la base de datos.

#### Scenario: Pedir las opciones
- **WHEN** un usuario con sesión pide las opciones
- **THEN** recibe las siete categorías, con "Otros" al final, y los cuatro estados

#### Scenario: Categoría no permitida
- **WHEN** se crea un material con una categoría que no está en la lista
- **THEN** la API responde 422 con un error en la categoría

### Requirement: Precio exacto por unidad
El precio SHALL guardarse siempre por unidad, como número decimal exacto con hasta 6 decimales, de 0 a 9999999,999999. MUST NOT guardarse ni enviarse como número de coma flotante: la API MUST recibirlo y devolverlo como texto y MUST rechazar un número. Un precio vacío significa que no se sabe y MUST distinguirse de un precio 0.

#### Scenario: Precio con seis decimales
- **WHEN** se guarda un material con el precio `"33.333333"`
- **THEN** la API lo devuelve como `"33.333333"`

#### Scenario: Precio como número
- **WHEN** se envía el precio como el número `33.33` en lugar de como texto
- **THEN** la API responde 422 con un error en el precio

#### Scenario: Demasiados decimales
- **WHEN** se envía el precio `"1.2345678"`
- **THEN** la API responde 422 con un error en el precio

#### Scenario: Precio negativo
- **WHEN** se envía el precio `"-5.00"`
- **THEN** la API responde 422 con un error en el precio

#### Scenario: Sin precio y precio cero
- **WHEN** se crean un material sin precio y otro con el precio `"0"`
- **THEN** el primero se devuelve sin precio y el segundo con `"0.000000"`

### Requirement: Fecha de compra del material
La fecha de compra SHALL ser opcional y llevar su precisión (`exacta`, `mes` o `anio`). La fecha y la precisión MUST indicarse juntas o no indicarse ninguna. Con precisión `mes` MUST guardarse el día 1 de ese mes y con `anio`, el 1 de enero. MUST NOT ser posterior al día actual. La precisión `desconocida` MUST NOT admitirse.

#### Scenario: Solo el año
- **WHEN** se guarda un material con precisión `anio` y la fecha `2021-03-14`
- **THEN** se guarda `2021-01-01` con precisión `anio`

#### Scenario: Fecha sin precisión
- **WHEN** se envía una fecha de compra sin precisión
- **THEN** la API responde 422 con un error en la precisión de la fecha de compra

#### Scenario: Fecha futura
- **WHEN** se envía una fecha de compra exacta posterior a hoy
- **THEN** la API responde 422 con un error en la fecha de compra

### Requirement: Alta sin duplicados
Al crear un material, la API SHALL exigir un identificador UUID y la hora del alta con su diferencia horaria, ambos generados en el cliente. Si llega otra vez la misma alta, con el mismo identificador y los mismos datos, MUST responder 200 con el material tal como está ahora, sin guardar nada más. Si llega el mismo identificador con otros datos, MUST responder 422 con un error en el identificador. Dos envíos simultáneos de la misma alta MUST NOT duplicar el material ni dar error.

#### Scenario: Alta nueva
- **WHEN** se crea un material con un UUID nuevo
- **THEN** la API responde 201 y queda guardado con ese UUID

#### Scenario: Reenvío
- **WHEN** se envía dos veces la misma alta
- **THEN** la segunda responde 200 y solo hay un material y una operación de alta

#### Scenario: Reenvío después de una edición
- **WHEN** se crea un material con cantidad 10, se cambia a 8 y vuelve a llegar el alta original
- **THEN** la API responde 200 y la cantidad sigue siendo 8

#### Scenario: Mismo identificador con otros datos
- **WHEN** llega un alta con un UUID ya usado y otro nombre
- **THEN** la API responde 422 y el material no cambia

#### Scenario: Las dos a la vez
- **WHEN** la misma alta llega dos veces a la vez
- **THEN** una responde 201 y la otra 200, y solo hay un material

### Requirement: Cambios campo a campo
Un material SHALL modificarse con `POST /api/materiales/{id}/cambios`, indicando un identificador UUID del cambio, la hora en que se hizo con su diferencia horaria y solo los campos que cambian: nombre, categoría, cantidad, ubicación, estado, fecha de compra con su precisión, precio, notas, foto principal o si está archivado. Los campos no enviados MUST NOT cambiar. La fecha de compra y su precisión MUST tratarse como un solo campo. Un cambio sin campos o con un campo desconocido MUST responder 422 sin guardar nada. El cambio MUST guardarse entero o no guardarse.

#### Scenario: Cambiar solo la cantidad
- **WHEN** se envía un cambio con la cantidad 8
- **THEN** la cantidad pasa a ser 8 y el resto de los datos sigue igual

#### Scenario: Cambiar la cantidad no cambia el precio por unidad
- **WHEN** un material tiene 3 unidades a `"33.333333"` y se cambia la cantidad a 2
- **THEN** el precio por unidad sigue siendo `"33.333333"`

#### Scenario: Campo desconocido
- **WHEN** se envía un cambio con un campo que no existe
- **THEN** la API responde 422 y no se guarda nada

#### Scenario: Un campo no válido
- **WHEN** se envía un cambio con una ubicación correcta y una cantidad de 0
- **THEN** la API responde 422 y la ubicación tampoco cambia

#### Scenario: Material inexistente
- **WHEN** se envía un cambio de un material que no existe
- **THEN** la API responde 404

### Requirement: Dos personas cambian el mismo material
Si dos cambios tocan campos distintos, SHALL conservarse los dos. Si tocan el mismo campo, MUST valer el que se hizo más tarde según la hora del móvil, sea cual sea el orden en que lleguen; si empatan, la elección MUST ser siempre la misma. El cambio que no vale MUST guardarse en el historial marcado como no aplicado, y la respuesta MUST indicar qué campos no se han aplicado. Una edición MUST valer siempre por encima de los datos del alta. El último en modificar el material MUST ser el autor del alta o la edición más reciente según ese mismo orden.

#### Scenario: Campos distintos
- **WHEN** una persona cambia la cantidad y otra, sin haber visto ese cambio, la ubicación
- **THEN** el material queda con la cantidad de la primera y la ubicación de la segunda

#### Scenario: Mismo campo, llegan en orden
- **WHEN** una persona pone la cantidad 8 a las 10:00, otra pone 9 a las 10:05, y llegan en ese orden
- **THEN** la cantidad es 9 y los dos cambios constan como aplicados

#### Scenario: Mismo campo, llegan al revés
- **WHEN** llega primero la cantidad 9 de las 10:05 y después la cantidad 8 de las 10:00
- **THEN** la cantidad es 9, el cambio de las 10:00 queda en el historial como no aplicado y su respuesta indica que la cantidad no se ha aplicado

#### Scenario: Aplicado en parte
- **WHEN** llega un cambio de cantidad y ubicación hecho a las 10:00, y ya hay uno de cantidad de las 10:05
- **THEN** se aplica la ubicación y no la cantidad

#### Scenario: Confirmar el mismo valor
- **WHEN** la cantidad es 8, alguien envía un cambio con cantidad 8 hecho a las 10:05, y después llega otro con cantidad 5 hecho a las 10:02
- **THEN** la cantidad sigue siendo 8

#### Scenario: Los dos a la vez
- **WHEN** dos cambios de campos distintos del mismo material llegan a la vez
- **THEN** los dos responden 200 y se aplican los dos

### Requirement: Reenvío de un cambio
Si llega un cambio con un identificador ya guardado y los mismos datos, la API SHALL responder 200 con el material tal como está ahora y con los campos que no se aplicaron la primera vez, sin guardar nada más. Si llega ese identificador con otros datos o para otro material, MUST responder 422 sin cambiar nada.

#### Scenario: Cambio enviado dos veces
- **WHEN** llega dos veces el mismo cambio de cantidad
- **THEN** la segunda responde 200 y el historial tiene un solo cambio

#### Scenario: Reenvío tras un cambio posterior
- **WHEN** se pone la cantidad 8, después otra persona pone 9 y vuelve a llegar el primer cambio
- **THEN** la API responde 200 y la cantidad sigue siendo 9

#### Scenario: Mismo identificador con otros datos
- **WHEN** llega un cambio con un identificador ya usado y otra cantidad
- **THEN** la API responde 422 y la cantidad no cambia

### Requirement: Hora del móvil adelantada en el material
Un alta o un cambio MUST NOT rechazarse por la hora del móvil. Si su hora supera en más de 2 minutos la del servidor, SHALL guardarse con su hora original, ordenarse con la hora del servidor y quedar marcado en el historial. Un cambio hecho después de otro según la hora del móvil MUST NOT quedar por detrás de él a causa de este margen.

#### Scenario: Cambio con una hora de adelanto
- **WHEN** llega un cambio cuya hora va una hora por delante de la del servidor
- **THEN** se aplica, queda marcado con la hora adelantada, y un cambio posterior hecho con la hora correcta vale por encima de él

#### Scenario: Dentro del margen
- **WHEN** llega un cambio adelantado 1 minuto
- **THEN** se ordena con la hora del móvil y no se marca

### Requirement: Archivar un material
Un material MUST NOT borrarse: SHALL archivarse, enviando el cambio del campo `archivado`. Un material archivado MUST conservar sus datos, sus fotos y su historial, MUST poder reactivarse y MUST poder editarse.

#### Scenario: Archivar
- **WHEN** se envía un cambio con `archivado` verdadero
- **THEN** el material queda archivado y sigue apareciendo en el listado, marcado como archivado

#### Scenario: Editar mientras otra persona archiva
- **WHEN** una persona archiva un material y otra, sin haberlo visto, cambia su cantidad
- **THEN** el material queda archivado y con la cantidad nueva

#### Scenario: Intento de borrar
- **WHEN** se envía `DELETE /api/materiales/{id}`
- **THEN** la API responde 405 y el material sigue existiendo

### Requirement: Historial de un material
El sistema SHALL guardar cada alta, cada cambio, cada foto añadida y cada foto borrada de un material, con su autor, la hora en que se hizo y la hora en que llegó. En los cambios MUST guardarse cada campo con su valor anterior, su valor nuevo y si se aplicó. El autor MUST ser el usuario de la sesión y MUST NOT poder fijarse desde la petición. El historial MUST NOT poder modificarse ni borrarse desde la API.

#### Scenario: Cambio de cantidad
- **WHEN** un usuario cambia la cantidad de 10 a 8
- **THEN** el historial tiene un cambio de ese usuario con la cantidad anterior 10 y la nueva 8

#### Scenario: Foto borrada
- **WHEN** un usuario borra una foto de un material
- **THEN** el historial indica que ese usuario borró una foto y cuándo

#### Scenario: Autor enviado en la petición
- **WHEN** un usuario envía un cambio indicando como autor a otra persona
- **THEN** el cambio queda a nombre del usuario de la sesión, o la petición se rechaza, pero nunca a nombre de la otra persona

### Requirement: Foto principal del material
Cada material SHALL mostrar como foto principal la elegida por el usuario o, si no hay ninguna elegida, la más reciente según la fecha en que se hizo. La foto elegida MUST ser de ese mismo material. Si la foto elegida se borra, MUST volver a usarse la más reciente. Si se elige una foto que se ha borrado entretanto, el cambio MUST guardarse como no aplicado, sin dar error.

#### Scenario: Sin elegir
- **WHEN** un material tiene dos fotos y no se ha elegido ninguna
- **THEN** la principal es la más reciente

#### Scenario: Elegir otra
- **WHEN** se elige como principal la foto más antigua
- **THEN** la principal es esa, aunque después se añadan otras

#### Scenario: Borrar la elegida
- **WHEN** se borra la foto elegida como principal
- **THEN** la principal pasa a ser la más reciente de las que quedan

#### Scenario: Foto de otro material
- **WHEN** se elige como principal una foto de otro material
- **THEN** la API responde 422 y la principal no cambia

#### Scenario: Foto ya borrada
- **WHEN** llega un cambio que elige una foto que otra persona ya ha borrado
- **THEN** la API responde 200, indica que ese campo no se ha aplicado y la principal no cambia

### Requirement: API de material
La API SHALL ofrecer, solo con sesión iniciada: listar los materiales (`GET /api/materiales`), pedir las opciones (`GET /api/materiales/opciones`), ver uno (`GET /api/materiales/{id}`), crearlo (`POST /api/materiales`) y cambiarlo (`POST /api/materiales/{id}/cambios`). El listado MUST devolver todos los materiales, también los archivados, ordenados por nombre y sin paginar, con sus datos propios y su foto principal. Al ver un material, la respuesta MUST incluir además quién lo creó y quién lo modificó, todas sus fotos, de la más reciente a la más antigua, y su historial, de lo más reciente a lo más antiguo. Los errores de validación MUST devolverse con código 422 y un mensaje en castellano por campo.

#### Scenario: Sin sesión
- **WHEN** se llama a cualquiera de las rutas de material sin sesión iniciada
- **THEN** la API responde 401

#### Scenario: Listado completo
- **WHEN** hay materiales archivados y sin archivar y se pide el listado
- **THEN** aparecen todos, ordenados por nombre, sin la lista de fotos ni el historial

#### Scenario: Ver un material
- **WHEN** se pide un material con dos fotos y un cambio
- **THEN** la respuesta incluye las dos fotos, el alta y el cambio con sus autores

### Requirement: Materiales de prueba en desarrollo
El proyecto SHALL incluir un seeder que, solo en los entornos de desarrollo y pruebas, crea materiales con nombres y ubicaciones claramente inventados: al menos uno de cada categoría, uno sin precio, uno con un precio por unidad de más de dos decimales, dos con el mismo nombre, uno archivado y uno con un cambio no aplicado en su historial. MUST NOT contener datos reales ni duplicar nada si se ejecuta más de una vez.

#### Scenario: Ejecutarlo dos veces
- **WHEN** se ejecuta el seeder de materiales una segunda vez
- **THEN** no se crea ningún material ni ninguna operación más

#### Scenario: Entorno de uso
- **WHEN** se ejecutan los seeders en un entorno que no es de desarrollo ni de pruebas
- **THEN** no se crea ningún material

