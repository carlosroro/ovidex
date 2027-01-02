## ADDED Requirements

### Requirement: Enviar solo lo modificado del animal
Al guardar la edición de un animal, el formulario SHALL enviar solo los campos que el usuario ha cambiado respecto a la ficha que cargó, con cada fecha junto a su precisión. Los espacios sobrantes MUST NOT contar como cambio. Si no ha cambiado nada, MUST volver a la ficha sin llamar a la API. Si un guardado anterior pudo llegar al servidor aunque no se recibiera la respuesta, sus campos MUST enviarse también en el siguiente intento. Tras guardar, la ficha MUST mostrar también lo que haya cambiado otra persona.

#### Scenario: Cambiar solo las notas
- **WHEN** el usuario edita un animal, cambia las notas y guarda
- **THEN** la petición lleva solo las notas

#### Scenario: Cambiar la precisión del nacimiento
- **WHEN** el usuario cambia el nacimiento de fecha exacta a solo el año
- **THEN** la petición lleva la fecha y la precisión, y nada más

#### Scenario: Otra persona había cambiado la raza
- **WHEN** otra persona cambia la raza mientras el usuario tiene el formulario abierto, y este guarda solo unas notas
- **THEN** la ficha se abre con la raza de la otra persona y las notas del usuario

#### Scenario: Sin cambios
- **WHEN** el usuario pulsa "Guardar" sin cambiar nada
- **THEN** vuelve a la ficha y no se llama a la API

#### Scenario: Deshacer tras un guardado dudoso
- **WHEN** se pierde la respuesta al guardar la raza B, el usuario vuelve a poner la raza A que había y guarda
- **THEN** la petición lleva la raza A
