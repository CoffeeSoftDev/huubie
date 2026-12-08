-- =============================================================================
-- Rollback de 2026-12-08_tarjeta-debito-base.sql
-- Fecha:     08/12/2026
--
-- Tarjeta de Débito deja de ser base y vuelve a terminal de la Matriz (primera
-- sucursal activa), como estaba en local: «Tarjeta de Debito», sin clave ni
-- icono, gris, orden 0, sin puntos. Las base que van después de Tarjeta de
-- Crédito suben un lugar. Lo cobrado con ella conserva su id.
-- =============================================================================

SET @company_id = (SELECT id FROM fayxzvov_app.companies WHERE name = 'Reginas' LIMIT 1);

SET @main = (SELECT id FROM fayxzvov_app.branches
             WHERE company_id = @company_id AND IFNULL(is_active, 1) = 1
             ORDER BY id LIMIT 1);

SET @debit = (SELECT id FROM fayxzvov_pos.payment_method
              WHERE company_id = @company_id AND branch_id IS NULL AND code = 'DEBIT' LIMIT 1);

SET @debit_sort = (SELECT sort FROM fayxzvov_pos.payment_method WHERE id = @debit);

START TRANSACTION;

UPDATE fayxzvov_pos.payment_method
SET branch_id    = @main,
    name         = 'Tarjeta de Debito',
    code         = NULL,
    kind         = NULL,
    icon         = NULL,
    color        = '#64748B',
    sort         = 0,
    earns_points = 0
WHERE id = @debit
    AND @main IS NOT NULL;

UPDATE fayxzvov_pos.payment_method
SET sort = sort - 1, updated_at = updated_at
WHERE company_id = @company_id
    AND branch_id IS NULL
    AND sort > @debit_sort
    AND @debit IS NOT NULL
    AND @main IS NOT NULL;

COMMIT;

SELECT pm.id, pm.name, pm.code, pm.sort, IFNULL(b.name, 'BASE') AS sucursal
FROM fayxzvov_pos.payment_method pm
LEFT JOIN fayxzvov_app.branches b ON b.id = pm.branch_id
WHERE pm.company_id = @company_id
ORDER BY pm.branch_id IS NOT NULL, pm.branch_id, pm.sort, pm.name, pm.id;
