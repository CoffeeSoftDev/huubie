<?php
require_once __DIR__ . '/../../developer/ctrl/core-developer.php';

/*  Las consultas de Configuración que no estaban ya en el modelo compartido.

    Cuelga de `core` (app/developer): ahi viven las de sucursales, usuarios,
    roles y permisos (qBranch, qInsertUser, qRolePermissions...), que son las
    mismas tablas que Developer administra para todas las empresas. Aqui solo
    va lo propio de esta pagina, y TODO se pide por la empresa de la sesion:
    nada de aqui cruza de una empresa a otra. */
class configMdl extends core {

    // Los datos fiscales (migracion 2026-11-13_datos-fiscales-empresa). Mientras
    // no se corra, la pagina trabaja sin ellos.
    const FISCAL = ['legal_name', 'tax_regime', 'zip_code', 'phone', 'email'];

    function hasFiscalColumns() {
        $r = $this->_Read("SHOW COLUMNS FROM {$this->bd}companies LIKE 'legal_name'");
        return is_array($r) && !empty($r);
    }

    // SELECT *: asi trae las columnas fiscales si existen, sin nombrarlas.
    function getCompany($array) {
        // [company_id]
        $r = $this->_Read("SELECT * FROM {$this->bd}companies WHERE id = ? LIMIT 1", $array);
        return is_array($r) && !empty($r) ? $r[0] : null;
    }

    // $fields: columna => valor, ya validados. Marca la empresa como configurada.
    function updateCompany($fields, $companyId) {
        $set = [];
        foreach (array_keys($fields) as $column) $set[] = "{$column} = ?";

        $query = "
            UPDATE {$this->bd}companies
               SET " . implode(', ', $set) . ", setup_done_at = COALESCE(setup_done_at, NOW())
             WHERE id = ?
        ";

        return $this->_CUD($query, array_merge(array_values($fields), [$companyId]));
    }

    // [turn_mode, day_start, company_id] — Turnos de caja (migracion 2026-12-21_horario-turnos).
    function updateCompanyTurns($array) {
        return $this->_CUD("UPDATE {$this->bd}companies SET turn_mode = ?, day_start = ? WHERE id = ?", $array);
    }

    function updateCompanyLogo($array) {
        // [logo, company_id]
        return $this->_CUD("UPDATE {$this->bd}companies SET logo = ? WHERE id = ?", $array);
    }

    function updateUserPhoto($array) {
        // [photo, user_id] — el ctrl ya reviso que el usuario sea de la empresa (companyUser)
        return $this->_CUD("UPDATE {$this->bd}users SET photo = ?, updated_at = NOW() WHERE id = ?", $array);
    }

    // Los topes del plan vigente (la ultima suscripcion). NULL = sin tope.
    function getPlanLimits($array) {
        // [company_id]
        $query = "
            SELECT p.max_users, p.max_branches
            FROM {$this->bd}subscriptions s
            INNER JOIN {$this->bd}plans p ON p.id = s.plan_id
            WHERE s.id = (SELECT MAX(s2.id) FROM {$this->bd}subscriptions s2 WHERE s2.company_id = ?)
            LIMIT 1
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) && !empty($r) ? $r[0] : ['max_users' => null, 'max_branches' => null];
    }

    function countActiveUsers($array) {
        // [company_id]
        $r = $this->_Read("SELECT COUNT(*) AS total FROM {$this->bd}users WHERE company_id = ? AND status = 'active'", $array);
        return is_array($r) && !empty($r) ? (int) $r[0]['total'] : 0;
    }

    // Sucursales con cuantas personas entran a cada una.
    function listBranches($array) {
        // [company_id]
        $query = "
            SELECT
                b.id, b.name, b.ubication, b.is_active,
                (SELECT COUNT(DISTINCT ub.user_id)
                   FROM {$this->bd}users_braches ub
                   INNER JOIN {$this->bd}users u ON u.id = ub.user_id AND u.status = 'active'
                  WHERE ub.branch_id = b.id) AS users
            FROM {$this->bd}branches b
            WHERE b.company_id = ?
            ORDER BY b.is_active DESC, b.name ASC
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) ? $r : [];
    }

    // Toda la gente de la empresa, activa o no. Primero los dueños; despues,
    // del ultimo que se dio de alta hacia abajo (id: los de una misma carga
    // comparten created_at).
    function listUsers($array) {
        // [company_id]
        $query = "
            SELECT u.id, u.name, u.last_name, u.email, u.status, u.is_owner, u.photo, u.color,
                   DATE_FORMAT(u.last_login_at, '%Y-%m-%d') AS last_login
            FROM {$this->bd}users u
            WHERE u.company_id = ?
            ORDER BY u.is_owner DESC, u.created_at DESC, u.id DESC
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) ? $r : [];
    }

    // A que sucursal entra cada quien y con que rol.
    function listUsersAccess($array) {
        // [company_id]
        $query = "
            SELECT ub.user_id, ub.branch_id, ub.role_id, b.name AS branch, r.name AS role
            FROM {$this->bd}users_braches ub
            INNER JOIN {$this->bd}users u    ON u.id = ub.user_id AND u.company_id = ?
            INNER JOIN {$this->bd}branches b ON b.id = ub.branch_id
            LEFT JOIN {$this->bd}roles r     ON r.id = ub.role_id
            ORDER BY b.name ASC
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) ? $r : [];
    }

    /*  Los roles que la empresa puede dar: los del sistema (de todas las
        empresas, no se editan aqui) y los suyos, activos o no. root no: darlo
        en una sucursal es dar acceso a toda la plataforma. `users` cuenta solo
        a la gente de ESTA empresa. El Dueño (owner del sistema o dueno de la
        empresa) va primero. */
    function listRoles($array) {
        // [company_id, company_id]
        $query = "
            SELECT
                r.id, r.name, r.code, r.is_system, r.is_active,
                (SELECT COUNT(DISTINCT ub.user_id)
                   FROM {$this->bd}users_braches ub
                   INNER JOIN {$this->bd}users u ON u.id = ub.user_id AND u.company_id = ?
                  WHERE ub.role_id = r.id) AS users
            FROM {$this->bd}roles r
            WHERE COALESCE(r.code, '') <> 'root'
              AND ((r.is_system = 1 AND r.is_active = 1) OR r.company_id = ?)
            ORDER BY (COALESCE(r.code, '') IN ('owner', 'dueno')) DESC, r.is_system ASC, r.is_active DESC, r.name ASC
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) ? $r : [];
    }

    function listPayments($array) {
        // [company_id]
        $query = "
            SELECT
                ph.id, ph.amount, ph.currency, ph.status, ph.gateway, ph.invoice_url,
                DATE_FORMAT(COALESCE(ph.paid_at, ph.created_at), '%Y-%m-%d') AS day
            FROM {$this->bd}payment_history ph
            WHERE ph.company_id = ?
            ORDER BY COALESCE(ph.paid_at, ph.created_at) DESC, ph.id DESC
            LIMIT 60
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) ? $r : [];
    }

    /*  Los planes que un dueño puede elegir: los de Huubie. Un plan es de
        Huubie cuando esta en una clasificacion activa cuyo code lleva "huubie"
        (plans_classification: huubie-pedidos, huubie-eventos...). Los de otras
        marcas que comparten la base (CoffeeSoft: cs-*) no se ofrecen aqui. */
    function listHuubiePlans() {
        $query = "
            SELECT p.id, p.code, p.name, p.description, p.price, p.price_before, p.currency, p.billing_cycle,
                   p.max_users, p.max_branches, p.features, p.modules_mode, p.modules_pick, p.featured
            FROM {$this->bd}plans p
            WHERE p.is_active = 1
              AND EXISTS (
                    SELECT 1
                    FROM {$this->bd}classification_plan cp
                    INNER JOIN {$this->bd}plans_classification pc ON pc.id = cp.classification_id
                    WHERE cp.plan_id = p.id AND pc.active = 1 AND LOWER(pc.code) LIKE '%huubie%'
              )
            ORDER BY (p.price IS NULL) ASC, p.price ASC, p.id ASC
        ";
        $r = $this->_Read($query, null);
        return is_array($r) ? $r : [];
    }

    // Los modulos que trae cada plan de paquete (modules_mode = included).
    function listPlanModules() {
        $query = "
            SELECT pm.plan_id, m.name
            FROM {$this->bd}plan_module pm
            INNER JOIN {$this->bd}modules m ON m.id = pm.module_id AND m.is_active = 1
            ORDER BY m.orden ASC, m.name ASC
        ";
        $r = $this->_Read($query, null);
        return is_array($r) ? $r : [];
    }

    // Los modulos que se venden sueltos, con su precio mensual sin IVA. Sin
    // precio no se pueden contratar por separado (Catálogo, Configuración).
    function listSellableModules() {
        $query = "
            SELECT id, name, icon, description, price
            FROM {$this->bd}modules
            WHERE is_active = 1 AND price IS NOT NULL AND (code IS NULL OR code <> 'developer')
            ORDER BY orden ASC, name ASC
        ";
        $r = $this->_Read($query, null);
        return is_array($r) ? $r : [];
    }

    function getSubscription($array) {
        // [company_id]: la que manda, la ultima.
        $query = "
            SELECT s.id, s.plan_id, s.status, s.stripe_subscription_id,
                   DATE_FORMAT(s.next_billing_date, '%Y-%m-%d') AS next
            FROM {$this->bd}subscriptions s
            WHERE s.id = (SELECT MAX(s2.id) FROM {$this->bd}subscriptions s2 WHERE s2.company_id = ?)
            LIMIT 1
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) && !empty($r) ? $r[0] : null;
    }

    function updateSubscriptionPlan($array) {
        // [plan_id, subscription_id, company_id]
        return $this->_CUD("UPDATE {$this->bd}subscriptions SET plan_id = ?, updated_at = NOW() WHERE id = ? AND company_id = ?", $array);
    }

    // Lo que suma un plan Personalizado, al precio con que se contrato.
    function getSubscriptionTotal($array) {
        // [subscription_id]
        $r = $this->_Read("SELECT SUM(price) AS total FROM {$this->bd}subscription_module WHERE subscription_id = ?", $array);
        return empty($r) || $r[0]['total'] === null ? null : (float) $r[0]['total'];
    }

    // ¿La empresa ya canjeo este cupon de Huubie (en cualquiera de sus suscripciones)?
    function existsCompanyCoupon($array) {
        // [coupon_id, company_id]
        $r = $this->_Read("SELECT id FROM {$this->bd}coupon_redemptions WHERE coupon_id = ? AND company_id = ? LIMIT 1", $array);
        return !empty($r);
    }

    // ============================================== Niveles y jerarquía

    /*  La migracion 2026-12-19_roles-niveles-acciones-criticas. Mientras no se
        corra, Roles trabaja como antes y las pestañas nuevas lo avisan. */
    function hasRoleLevels() {
        $r = $this->_Read("SHOW COLUMNS FROM {$this->bd}roles LIKE 'level_id'");
        return is_array($r) && !empty($r);
    }

    /*  Los niveles que ve la empresa: el Propietario (1, de Huubie) y los suyos.
        El 0 (Root) no: el cliente no lo ve. roles: cuantos roles de ESTA
        empresa estan en el nivel (el Dueño de Huubie cuenta en el 1). */
    function listLevels($array) {
        // [company_id, company_id]
        $query = "
            SELECT l.id, l.company_id, l.power, l.name, l.color, l.description, l.is_active,
                   (SELECT COUNT(*) FROM {$this->bd}roles r
                     WHERE r.level_id = l.id AND (r.company_id = ? OR r.is_system = 1)) AS roles
            FROM {$this->bd}role_levels l
            WHERE (l.company_id IS NULL AND l.power = 1) OR l.company_id = ?
            ORDER BY l.power ASC, l.id ASC
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) ? $r : [];
    }

    // Uno de la empresa (los de Huubie no se editan aqui).
    function getLevel($array) {
        // [id, company_id]
        $r = $this->_Read("SELECT id, power, name, color, description, is_active FROM {$this->bd}role_levels WHERE id = ? AND company_id = ? LIMIT 1", $array);
        return is_array($r) && !empty($r) ? $r[0] : null;
    }

    // El Propietario: el nivel minimo de una accion critica que nadie ha tocado.
    function getOwnerLevel() {
        $r = $this->_Read("SELECT id, power, name, color FROM {$this->bd}role_levels WHERE company_id IS NULL AND power = 1 LIMIT 1", []);
        return is_array($r) && !empty($r) ? $r[0] : null;
    }

    // Uno que la empresa puede dar o elegir: el Propietario o uno suyo.
    function getUsableLevel($array) {
        // [id, company_id]
        $query = "
            SELECT id, company_id, power, name, color, is_active
            FROM {$this->bd}role_levels
            WHERE id = ? AND ((company_id IS NULL AND power = 1) OR company_id = ?)
            LIMIT 1
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) && !empty($r) ? $r[0] : null;
    }

    function levelPowerTaken($array) {
        // [company_id, power, id que se excluye]
        $r = $this->_Read("SELECT id FROM {$this->bd}role_levels WHERE company_id = ? AND power = ? AND id <> ? LIMIT 1", $array);
        return is_array($r) && !empty($r);
    }

    function levelNameTaken($array) {
        // [company_id, name, id que se excluye]
        $r = $this->_Read("SELECT id FROM {$this->bd}role_levels WHERE company_id = ? AND LOWER(TRIM(name)) = LOWER(TRIM(?)) AND id <> ? LIMIT 1", $array);
        return is_array($r) && !empty($r);
    }

    function countLevelRoles($array) {
        // [level_id]
        $r = $this->_Read("SELECT COUNT(*) AS total FROM {$this->bd}roles WHERE level_id = ?", $array);
        return is_array($r) && !empty($r) ? (int) $r[0]['total'] : 0;
    }

    // Cuantas acciones criticas de la empresa piden este nivel como minimo.
    function countLevelRules($array) {
        // [level_id, company_id]
        $r = $this->_Read("SELECT COUNT(*) AS total FROM {$this->bd}critical_action_rules WHERE min_level_id = ? AND company_id = ?", $array);
        return is_array($r) && !empty($r) ? (int) $r[0]['total'] : 0;
    }

    function insertLevel($array) {
        // [company_id, power, name, color, description]
        return $this->_CUD("INSERT INTO {$this->bd}role_levels (company_id, power, name, color, description, is_active, created_at) VALUES (?, ?, ?, ?, ?, 1, NOW())", $array);
    }

    function updateLevel($array) {
        // [power, name, color, description, id, company_id]
        return $this->_CUD("UPDATE {$this->bd}role_levels SET power = ?, name = ?, color = ?, description = ? WHERE id = ? AND company_id = ?", $array);
    }

    function setLevelActive($array) {
        // [is_active, id, company_id]
        return $this->_CUD("UPDATE {$this->bd}role_levels SET is_active = ? WHERE id = ? AND company_id = ?", $array);
    }

    function removeLevel($array) {
        // [id, company_id]
        return $this->_CUD("DELETE FROM {$this->bd}role_levels WHERE id = ? AND company_id = ?", $array);
    }

    // Nivel, superior y equivalente de cada rol, con el poder de su nivel.
    function listRolePlaces($roleIds) {
        $ids = array_values(array_filter(array_map('intval', (array) $roleIds)));
        if (!$ids) return [];

        $marks = implode(',', array_fill(0, count($ids), '?'));
        $query = "
            SELECT r.id, r.level_id, r.parent_id, r.peer_id, l.power
            FROM {$this->bd}roles r
            LEFT JOIN {$this->bd}role_levels l ON l.id = r.level_id
            WHERE r.id IN ({$marks})
        ";
        $r = $this->_Read($query, $ids);

        $byId = [];
        foreach (is_array($r) ? $r : [] as $row) $byId[(int) $row['id']] = $row;

        return $byId;
    }

    // Los roles de la empresa que le reportan a este.
    function listRoleChildren($array) {
        // [parent_id, company_id]
        $query = "
            SELECT r.id, r.name, l.power
            FROM {$this->bd}roles r
            LEFT JOIN {$this->bd}role_levels l ON l.id = r.level_id
            WHERE r.parent_id = ? AND r.company_id = ?
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) ? $r : [];
    }

    function updateRolePlace($array) {
        // [level_id, parent_id, peer_id, id]
        return $this->_CUD("UPDATE {$this->bd}roles SET level_id = ?, parent_id = ?, peer_id = ? WHERE id = ?", $array);
    }

    // Quien tenia a este rol de equivalente y ya no esta en su nivel, lo suelta.
    function clearStalePeers($array) {
        // [role_id, company_id, level_id]
        return $this->_CUD("UPDATE {$this->bd}roles SET peer_id = NULL WHERE peer_id = ? AND company_id = ? AND NOT (level_id <=> ?)", $array);
    }

    // ================================================= Acciones críticas

    /*  Las de Huubie y las de la empresa, con lo que la empresa decidio de
        cada una (critical_action_rules). Sin regla: min_level_id NULL (el
        Propietario) y lo que trae la accion. */
    function listCriticalActions($array) {
        // [company_id, company_id]
        $query = "
            SELECT a.id, a.company_id, a.code, a.name, a.description, a.module_id,
                   m.name AS module_name, m.icon AS module_icon,
                   ru.min_level_id,
                   COALESCE(ru.needs_password, a.needs_password) AS needs_password,
                   COALESCE(ru.is_active, a.is_active)           AS is_active
            FROM {$this->bd}critical_actions a
            LEFT JOIN {$this->bd}critical_action_rules ru ON ru.action_id = a.id AND ru.company_id = ?
            LEFT JOIN {$this->bd}modules m ON m.id = a.module_id
            WHERE a.company_id IS NULL OR a.company_id = ?
            ORDER BY (a.company_id IS NULL) DESC, m.orden IS NULL, m.orden, a.name
        ";
        $r = $this->_Read($query, $array);
        return is_array($r) ? $r : [];
    }

    function insertCriticalAction($array) {
        // [company_id, name, description, module_id]
        return $this->_CUD("INSERT INTO {$this->bd}critical_actions (company_id, code, name, description, module_id, needs_password, is_active, created_at) VALUES (?, NULL, ?, ?, ?, 1, 1, NOW())", $array);
    }

    function updateCriticalAction($array) {
        // [name, description, module_id, id, company_id]
        return $this->_CUD("UPDATE {$this->bd}critical_actions SET name = ?, description = ?, module_id = ? WHERE id = ? AND company_id = ?", $array);
    }

    function deleteCriticalAction($array) {
        // [id, company_id]
        return $this->_CUD("DELETE FROM {$this->bd}critical_actions WHERE id = ? AND company_id = ?", $array);
    }

    function criticalNameTaken($array) {
        // [company_id, name, id que se excluye]: entre las de Huubie y las de la empresa.
        $r = $this->_Read("SELECT id FROM {$this->bd}critical_actions WHERE (company_id IS NULL OR company_id = ?) AND LOWER(TRIM(name)) = LOWER(TRIM(?)) AND id <> ? LIMIT 1", $array);
        return is_array($r) && !empty($r);
    }

    function saveCriticalRule($array) {
        // [company_id, action_id, min_level_id, needs_password, is_active, updated_by]
        $query = "
            INSERT INTO {$this->bd}critical_action_rules (company_id, action_id, min_level_id, needs_password, is_active, updated_at, updated_by)
            VALUES (?, ?, ?, ?, ?, NOW(), ?)
            ON DUPLICATE KEY UPDATE
                min_level_id = VALUES(min_level_id), needs_password = VALUES(needs_password),
                is_active = VALUES(is_active), updated_at = NOW(), updated_by = VALUES(updated_by)
        ";
        return $this->_CUD($query, $array);
    }

    function deleteCriticalRule($array) {
        // [company_id, action_id]
        return $this->_CUD("DELETE FROM {$this->bd}critical_action_rules WHERE company_id = ? AND action_id = ?", $array);
    }

    // Cuando se puso la contraseña de seguridad. null = la empresa no tiene.
    function getSecurityKey($array) {
        // [company_id]
        $r = $this->_Read("SELECT DATE_FORMAT(updated_at, '%Y-%m-%d') AS day FROM {$this->bd}company_security WHERE company_id = ? LIMIT 1", $array);
        return is_array($r) && !empty($r) ? $r[0] : null;
    }

    function storeSecurityKey($array) {
        // [company_id, password_hash, updated_by]
        $query = "
            INSERT INTO {$this->bd}company_security (company_id, password_hash, updated_at, updated_by)
            VALUES (?, ?, NOW(), ?)
            ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), updated_at = NOW(), updated_by = VALUES(updated_by)
        ";
        return $this->_CUD($query, $array);
    }

    function getUserPasswordHash($array) {
        // [user_id]
        $r = $this->_Read("SELECT password FROM {$this->bd}users WHERE id = ? LIMIT 1", $array);
        return is_array($r) && !empty($r) ? (string) $r[0]['password'] : '';
    }
}
