-- =============================================================================
-- Rollback de 2026-12-21_horario-turnos.sql
-- Todas las empresas vuelven a cambiar de día a las 12:00 AM (como alpha).
-- =============================================================================

ALTER TABLE companies
    DROP COLUMN turn_mode,
    DROP COLUMN day_start;
