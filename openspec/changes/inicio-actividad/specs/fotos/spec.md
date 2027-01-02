## ADDED Requirements

### Requirement: Tanda de una foto
Al subir una foto a un animal o a un material, la petición SHALL admitir un `tanda_id` opcional: un UUID generado en el cliente, común a las fotos que se suben juntas. La foto MUST guardarse con su tanda; sin `tanda_id`, MUST ser su propia tanda. Un `tanda_id` que no sea un UUID MUST responder 422 sin guardar nada. La app MUST usar la misma tanda para las fotos de una misma visita a una ficha y para las de un recorrido completo de ovejas sin fotos.

#### Scenario: Dos fotos de la misma tanda
- **WHEN** se suben dos fotos al mismo animal con el mismo `tanda_id`
- **THEN** la API responde 201 a las dos y las dos quedan en esa tanda

#### Scenario: Sin tanda
- **WHEN** se sube una foto sin `tanda_id`
- **THEN** la API responde 201 y la foto es la única de su tanda

#### Scenario: Tanda no válida
- **WHEN** se sube una foto con un `tanda_id` que no es un UUID
- **THEN** la API responde 422 y no se guarda nada

#### Scenario: Visitas distintas
- **WHEN** el usuario sube una foto, sale de la ficha, vuelve a entrar y sube otra
- **THEN** cada foto pertenece a una tanda distinta

#### Scenario: Recorrido
- **WHEN** el usuario completa las fotos de varios animales en el recorrido de ovejas sin fotos
- **THEN** todas pertenecen a la misma tanda
