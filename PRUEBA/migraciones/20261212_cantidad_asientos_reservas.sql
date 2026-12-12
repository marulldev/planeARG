-- Ejecutar una sola vez en la base activa antes de reservar múltiples asientos.
-- Las reservas existentes conservarán la cantidad predeterminada de 1.
ALTER TABLE reservas
  ADD COLUMN cantidadAsientos INT NOT NULL DEFAULT 1 AFTER codVuelo;
