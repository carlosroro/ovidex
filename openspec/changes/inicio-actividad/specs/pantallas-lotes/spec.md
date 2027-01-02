## ADDED Requirements

### Requirement: Enviar solo lo modificado del lote
Al guardar la edición de un lote, el formulario SHALL enviar solo los campos que el usuario ha cambiado respecto al lote que cargó. Si no ha cambiado nada, MUST volver a la pantalla del lote sin llamar a la API. Si un guardado anterior pudo llegar al servidor aunque no se recibiera la respuesta, sus campos MUST enviarse también en el siguiente intento.

#### Scenario: Cambiar solo las notas
- **WHEN** el usuario edita un lote, cambia las notas y guarda
- **THEN** la petición lleva solo las notas

#### Scenario: Sin cambios
- **WHEN** el usuario pulsa "Guardar" sin cambiar nada
- **THEN** vuelve a la pantalla del lote y no se llama a la API
