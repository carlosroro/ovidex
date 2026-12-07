## ADDED Requirements

### Requirement: Animales que vuelven de una baja
Al anular la baja de un animal, el sistema SHALL comprobar el estado de su lote dentro de la misma operación: si el lote está activo, el animal MUST conservarlo sin guardar ningún movimiento; si está archivado, el animal MUST salir del lote y MUST guardarse un movimiento con ese lote como origen y sin destino. MUST NOT quedar nunca un lote archivado con animales activos, tampoco si a la vez se archiva el lote y se anula la baja de uno de sus animales.

#### Scenario: Lote activo
- **WHEN** se anula la baja de un animal que está en el lote A, activo
- **THEN** el animal sigue en el lote A y no se guarda ningún movimiento

#### Scenario: Lote archivado
- **WHEN** se anula la baja de un animal que está en el lote B, archivado
- **THEN** el animal queda sin lote y se guarda un movimiento de B a "sin lote"

#### Scenario: Archivar mientras se anula una baja
- **WHEN** a la vez se archiva el lote A y se anula la baja de un animal del lote A
- **THEN** o bien el animal vuelve activo en el lote A y el archivado responde 422, o bien el lote queda archivado y el animal vuelve activo sin lote, pero nunca queda el lote archivado con el animal activo dentro
