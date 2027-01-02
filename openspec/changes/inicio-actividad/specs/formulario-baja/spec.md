## ADDED Requirements

### Requirement: Enviar solo lo modificado de la baja
Al guardar la corrección de una baja, el formulario SHALL enviar solo los campos que el usuario ha cambiado respecto a la baja que cargó, con la fecha junto a su precisión. Si no ha cambiado nada, MUST volver a la ficha sin llamar a la API. Si un guardado anterior pudo llegar al servidor aunque no se recibiera la respuesta, sus campos MUST enviarse también en el siguiente intento.

#### Scenario: Cambiar solo el detalle
- **WHEN** el usuario corrige una baja, cambia el detalle y guarda
- **THEN** la petición lleva solo el detalle

#### Scenario: Cambiar de muerte a venta
- **WHEN** el usuario cambia el motivo de una baja de muerte a venta y guarda
- **THEN** la petición lleva el motivo y la causa vacía

#### Scenario: Sin cambios
- **WHEN** el usuario pulsa "Guardar" sin cambiar nada
- **THEN** vuelve a la ficha y no se llama a la API
