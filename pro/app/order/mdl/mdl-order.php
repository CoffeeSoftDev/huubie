<?php
require_once __DIR__ . '/../../../core/database/_CRUD.php';
require_once __DIR__ . '/../../../core/helpers/_Utileria.php';
require_once __DIR__ . '/trait-cuentas-bancarias.php';

/*  Modelo de Pedidos. Lee la lista y el detalle; escribe la captura (Etapa 2).
    Las escrituras (qCreate*, qUpdate*) solo se llaman dentro de transaction().

    Tres bases en el mismo servidor (y en la misma conexion: una transaccion
    puede escribir en las tres):
      fayxzvov_app  (la del .env) empresas, sucursales y usuarios. Sin prefijo: $this->bd.
      fayxzvov_pos  los pedidos, ventas y clientes. Con prefijo: $this->pos.
      fayxzvov_crm  lealtad (card*, loyalty_*) y WhatsApp (wa_*). Con prefijo: $this->crm.
                    Las tablas van en CRM_TABLES: qInsertInto y qUpdateIn eligen la base solos.

    Un pedido es una venta con sale_type_id = 1 (sale_type "Pedido").
      sale.total            ya es NETO (subtotal - descuento).
      pagado                suma de payment vivos (active y sin deleted_at).
      saldo                 total - pagado. Negativo = pago de mas ("a favor").
      delivery_method       0 recoge en tienda, 1 envio a domicilio.
      delivery_status       0 sin entregar, 1 entregado, 2 en produccion.
      folio                 hoy es el mismo id. Se busca por s.id, nunca
                            comparando folio contra texto (collations).

    "Activo" se lee con IFNULL(active, 1): un NULL cuenta como activo. */
class mdl extends CRUD {

    // Cuentas bancarias a donde entra lo cobrado con tarjeta o transferencia (las comparte con Catálogo).
    use BankAccounts;

    public $util;
    public $bd;
    public $pos;
    public $crm;

    // Tablas que viven en fayxzvov_crm (migra 2026-11-19_base-crm.sql).
    const CRM_TABLES = [
        'card', 'card_type', 'card_template', 'card_batch', 'card_stamp', 'card_level_log', 'card_level', 'card_level_gift', 'card_gift', 'card_gift_item',
        'loyalty_setting', 'loyalty_signup', 'loyalty_signup_log', 'loyalty_notice',
        'wa_agent', 'wa_agent_product', 'wa_chat', 'wa_message', 'wa_proposal',
        'wa_reminder', 'wa_notice', 'wa_recipient', 'wa_log'
    ];

    public function __construct() {
        $this->util = new Utileria;
        $this->bd   = '';
        $this->pos  = 'fayxzvov_pos.';
        $this->crm  = 'fayxzvov_crm.';
    }

    // 'base.tabla' para una tabla del POS o del CRM.
    protected function qTable($table) {
        return (in_array($table, self::CRM_TABLES, true) ? $this->crm : $this->pos) . $table;
    }

    // -- Ayudantes --

    protected function qRows($query, $data = []) {
        $sql = $this->_Read($query, $data);
        return is_array($sql) ? $sql : [];
    }

    protected function qRow($query, $data = []) {
        $sql = $this->qRows($query, $data);
        return empty($sql) ? null : $sql[0];
    }

    protected function qCount($query, $data = []) {
        $row = $this->qRow($query, $data);
        return $row === null ? 0 : (int) reset($row);
    }

    // '?,?,?' para un IN (...). Nunca con un arreglo vacio.
    protected function qIn(array $ids) {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    /*  Clientes, tarjetas y tipos de tarjeta son de toda la empresa: su branch_id
        solo dice en que sucursal se dieron de alta. Filtra $column (con su alias)
        a las sucursales de la empresa de la sucursal que llega en el UNICO ?. */
    protected function qSameCompany($column) {
        return "{$column} IN (
                    SELECT sc.id
                    FROM {$this->bd}branches sc
                    WHERE sc.company_id = (SELECT sb.company_id FROM {$this->bd}branches sb WHERE sb.id = ?)
                )";
    }

    // Lo pagado de un pedido. Se repite en lista y detalle: que no discrepen.
    protected function qPaidSql($alias) {
        return "(SELECT IFNULL(SUM(p.amount), 0)
                   FROM {$this->pos}payment p
                  WHERE p.sale_id = {$alias}.id
                    AND IFNULL(p.active, 1) = 1
                    AND p.deleted_at IS NULL)";
    }

    // La foto del pedido: la primera de referencia (pastel personalizado) o, si no hay,
    // la del primer producto del catalogo que tenga. '' = sin foto. Calendario y Tablero.
    protected function qPhotoSql($alias) {
        return "COALESCE(
                    (SELECT si.path
                       FROM {$this->pos}sale_image si
                       INNER JOIN {$this->pos}detail_sale di ON di.id = si.detail_sale_id
                      WHERE di.sale_id = {$alias}.id
                        AND IFNULL(di.active, 1) = 1
                        AND IFNULL(si.active, 1) = 1
                      ORDER BY si.id
                      LIMIT 1),
                    (SELECT NULLIF(pi.image, '')
                       FROM {$this->pos}detail_sale dp
                       INNER JOIN {$this->pos}product pi ON pi.id = dp.product_id
                      WHERE dp.sale_id = {$alias}.id
                        AND IFNULL(dp.active, 1) = 1
                        AND IFNULL(pi.image, '') <> ''
                      ORDER BY dp.id
                      LIMIT 1),
                    ''
                )";
    }

    // 1 si alguna linea viva es un pastel personalizado.
    protected function qCustomSql($alias) {
        return "EXISTS (SELECT 1
                          FROM {$this->pos}detail_sale d
                          INNER JOIN {$this->pos}product pr ON pr.id = d.product_id
                         WHERE d.sale_id = {$alias}.id
                           AND IFNULL(d.active, 1) = 1
                           AND pr.is_custom = 1)";
    }

    // -- Empresa y sucursal (fayxzvov_app) --

    public function qFirstCompany() {
        return $this->qRow("
            SELECT id, name
            FROM {$this->bd}companies
            ORDER BY (status = 'active') DESC, id
            LIMIT 1
        ");
    }

    public function qCompany($id) {
        return $this->qRow("SELECT id, name FROM {$this->bd}companies WHERE id = ? LIMIT 1", [$id]);
    }

    // Solo el logo (para el ticket impreso): scope() no lo necesita y no se toca.
    public function qCompanyLogo($id) {
        return $this->qRow("SELECT IFNULL(logo, '') AS logo FROM {$this->bd}companies WHERE id = ? LIMIT 1", [$id]);
    }

    // Turnos de caja de la empresa (turn_mode, day_start). SELECT *: sin la migración 2026-12-21 no truena.
    public function qCompanyTurns($id) {
        return $this->qRow("SELECT * FROM {$this->bd}companies WHERE id = ? LIMIT 1", [$id]);
    }

    /*  La fecha del día de operación de $expr (columna DATETIME): con el día que
        empieza a las 6:00 AM, un turno de las 2:00 AM es del día anterior.
        $shift = minutos después de medianoche (core-order › dayShift). */
    protected function qOpDay($expr, $shift) {
        $shift = (int) $shift;

        return $shift > 0 ? "DATE(DATE_SUB({$expr}, INTERVAL {$shift} MINUTE))" : "DATE({$expr})";
    }

    public function qFirstBranch($companyId) {
        return $this->qRow("
            SELECT id, name, company_id
            FROM {$this->bd}branches
            WHERE company_id = ?
                AND IFNULL(is_active, 1) = 1
            ORDER BY id
            LIMIT 1
        ", [$companyId]);
    }

    public function qBranch($id) {
        return $this->qRow("
            SELECT id, name, company_id
            FROM {$this->bd}branches
            WHERE id = ?
                AND IFNULL(is_active, 1) = 1
            LIMIT 1
        ", [$id]);
    }

    // Sucursales activas de la empresa: entre ellas se elige la que cobra un pedido.
    public function qCompanyBranches($companyId) {
        return $this->qRows("
            SELECT id, name
            FROM {$this->bd}branches
            WHERE company_id = ?
                AND IFNULL(is_active, 1) = 1
            ORDER BY name, id
        ", [$companyId]);
    }

    /*  «Todas las sucursales»: las de la empresa donde el rol del usuario
        tiene 'show' en la seccion $section (code). Con $all = 1 (Dueño o
        root) entran todas las activas, como en la barra (ctrl-nav). */
    public function qViewBranches($companyId, $all, $userId, $section) {
        return $this->qRows("
            SELECT b.id, b.name
            FROM {$this->bd}branches b
            WHERE b.company_id = ?
                AND IFNULL(b.is_active, 1) = 1
                AND (? = 1 OR EXISTS (
                        SELECT 1
                        FROM {$this->bd}users_braches ub
                        INNER JOIN {$this->bd}roles r              ON r.id = ub.role_id AND r.is_active = 1
                        INNER JOIN {$this->bd}permissions_roles pr ON pr.role_id = r.id
                        INNER JOIN {$this->bd}permissions p        ON p.id = pr.permission_id AND p.is_active = 1
                        INNER JOIN {$this->bd}type_permissions tp  ON tp.id = p.type_permission_id AND tp.is_active = 1 AND tp.code = 'show'
                        INNER JOIN {$this->bd}sections s           ON s.id = p.section_id AND s.is_active = 1
                        WHERE ub.user_id = ? AND ub.branch_id = b.id AND s.code = ?
                    ))
            ORDER BY b.name, b.id
        ", [$companyId, $all, $userId, $section]);
    }

    // De cual de esas sucursales es el pedido (null si de ninguna).
    public function qOrderBranch($id, array $branchIds) {
        return $this->qRow("
            SELECT s.branch_id, IFNULL(b.name, '') AS branch
            FROM {$this->pos}sale s
            LEFT JOIN {$this->bd}branches b ON b.id = s.branch_id
            WHERE s.id = ?
                AND s.sale_type_id = 1
                AND IFNULL(s.active, 1) = 1
                AND s.branch_id IN ({$this->qIn($branchIds)})
            LIMIT 1
        ", array_merge([$id], $branchIds));
    }

    // -- Catalogos del filtro --

    // Los de la empresa y las plantillas de Huubie (company_id NULL).
    public function qStatuses($companyId) {
        return $this->qRows("
            SELECT id, name AS valor
            FROM {$this->pos}sale_status
            WHERE (company_id = ? OR company_id IS NULL)
                AND IFNULL(active, 1) = 1
            ORDER BY id
        ", [$companyId]);
    }

    // El turno abierto de la sucursal (el mas reciente si hubiera dos).
    // Sin opened_at cuenta la fecha en que se creo el registro.
    // opening_cash y opened_by los pinta la franja de caja.
    public function qOpenTurn($branchId) {
        return $this->qRow("
            SELECT
                t.id,
                t.folio,
                IFNULL(t.opened_at, t.created_at)     AS opened_at,
                IFNULL(t.opening_cash, 0)             AS opening_cash,
                CONCAT_WS(' ', uo.name, uo.last_name) AS opened_by
            FROM {$this->pos}turn t
            LEFT JOIN {$this->bd}users uo ON uo.id = t.user_id
            WHERE t.branch_id = ?
                AND t.status = 'open'
                AND IFNULL(t.active, 1) = 1
            ORDER BY t.id DESC
            LIMIT 1
        ", [$branchId]);
    }

    // Las sucursales de la empresa con turno abierto y desde cuándo (el más reciente de cada una).
    // Lo usan los selectores de sucursal de la barra y de la captura (core-order › branchTurns).
    public function qOpenTurnsByCompany($companyId) {
        return $this->qRows("
            SELECT
                t.branch_id,
                MAX(IFNULL(t.opened_at, t.created_at)) AS opened_at
            FROM {$this->pos}turn t
            INNER JOIN {$this->bd}branches b ON b.id = t.branch_id
            WHERE b.company_id = ?
                AND t.status = 'open'
                AND IFNULL(t.active, 1) = 1
            GROUP BY t.branch_id
        ", [$companyId]);
    }

    // -- Lista --

    /*  $f: branches (ids; una sola salvo «todas»), date_type ('created'|'delivery'), fi, ff, status (int|null),
        order_type ('custom'|'normal'|''), search (null o
        ['id' => int, 'like' => '%texto%'|null, 'phone' => '%digitos%'|null]).

        Con busqueda se ignoran fecha y estado (se busca en toda la historia de
        la sucursal) y se respeta el tipo. Va con tope de 50: el exacto primero. */
    public function qListOrders(array $f) {
        list($where, $data) = $this->qOrdersWhere($f);

        if ($f['search'] !== null) {
            $order = 'ORDER BY (s.id = ?) DESC, s.id DESC LIMIT 50';
            $data[] = $f['search']['id'];
        } elseif ($f['date_type'] === 'delivery') {
            $order = 'ORDER BY s.delivery_date, s.delivery_time, s.id';
        } else {
            $order = 'ORDER BY s.id DESC';
        }

        return $this->qRows("
            SELECT
                s.id,
                s.folio,
                s.created_at,
                s.delivery_date,
                s.delivery_time,
                s.delivery_method,
                s.delivery_status,
                s.sale_status_id,
                IFNULL(st.name, '') AS status,
                s.subtotal,
                s.discount_amount,
                s.total,
                s.turn_id,
                s.customer_id,
                s.branch_id,
                IFNULL(b.name, '')  AS branch,
                IFNULL(c.name, '')  AS customer,
                IFNULL(c.phone, '') AS phone,
                {$this->qPaidSql('s')} AS paid,
                {$this->qCustomSql('s')} AS is_custom
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}sale_status st ON st.id = s.sale_status_id
            LEFT JOIN {$this->pos}customer c     ON c.id = s.customer_id
            LEFT JOIN {$this->bd}branches b      ON b.id = s.branch_id
            WHERE {$where}
            {$order}
        ", $data);
    }

    // Cuantos pedidos cumplen la busqueda, sin el tope de 50.
    public function qCountOrders(array $f) {
        list($where, $data) = $this->qOrdersWhere($f);

        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}customer c ON c.id = s.customer_id
            WHERE {$where}
        ", $data);
    }

    // -- Tablero --

    /*  Los pedidos que se entregan entre fi y ff, con lo que pinta su tarjeta:
        la marca de Produccion, el motivo de cancelacion y el primer producto
        (con su cantidad y cuantas lineas mas trae). Mismo WHERE que la lista.
        Las cotizaciones vacias ($0 y sin pagos) no salen: son borradores. */
    public function qBoardOrders(array $f) {
        list($where, $data) = $this->qOrdersWhere($f);

        $line = "FROM {$this->pos}detail_sale d WHERE d.sale_id = s.id AND IFNULL(d.active, 1) = 1";

        return $this->qRows("
            SELECT
                s.id,
                s.folio,
                s.delivery_date,
                s.delivery_time,
                s.delivery_method,
                s.delivery_status,
                s.sale_status_id,
                s.total,
                s.produced_at,
                IFNULL(s.cancel_reason, '') AS cancel_reason,
                s.branch_id,
                IFNULL(b.name, '')  AS branch,
                IFNULL(c.name, '')  AS customer,
                IFNULL(c.phone, '') AS phone,
                {$this->qPaidSql('s')} AS paid,
                {$this->qPhotoSql('s')} AS photo,
                (SELECT d.name {$line} ORDER BY d.id LIMIT 1)     AS first_item,
                (SELECT d.quantity {$line} ORDER BY d.id LIMIT 1) AS first_qty,
                (SELECT COUNT(*) {$line})                          AS line_count
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}customer c ON c.id = s.customer_id
            LEFT JOIN {$this->bd}branches b  ON b.id = s.branch_id
            WHERE {$where}
                AND NOT (s.sale_status_id = 1 AND IFNULL(s.total, 0) <= 0 AND {$this->qPaidSql('s')} <= 0)
            ORDER BY s.delivery_date, s.delivery_time, s.id
        ", $data);
    }

    // Las entregas de hoy (Pendiente y Pagado): cuántas son y cuántas ya salieron.
    public function qBoardToday(array $branchIds, $day) {
        return $this->qRow("
            SELECT
                COUNT(*)                                         AS total,
                IFNULL(SUM(IFNULL(s.delivery_status, 0) = 1), 0) AS done
            FROM {$this->pos}sale s
            WHERE s.branch_id IN ({$this->qIn($branchIds)})
                AND s.sale_type_id = 1
                AND IFNULL(s.active, 1) = 1
                AND s.sale_status_id IN (2, 3)
                AND s.delivery_date = ?
        ", array_merge(array_values($branchIds), [$day]));
    }

    // El WHERE comun de lista y conteo: [sql, datos].
    private function qOrdersWhere(array $f) {
        $where = ['s.branch_id IN (' . $this->qIn($f['branches']) . ')', 's.sale_type_id = 1', 'IFNULL(s.active, 1) = 1'];
        $data  = array_values($f['branches']);

        if ($f['search'] !== null) {
            $or     = ['s.id = ?'];
            $data[] = $f['search']['id'];

            // "P1557" o "P1557-04" son folio y nada mas: like y phone llegan en null.
            if ($f['search']['like'] !== null) {
                $or[]   = 'c.name LIKE ?';
                $data[] = $f['search']['like'];
            }

            // Telefono sin espacios ni guiones, solo con 3 digitos o mas.
            if ($f['search']['phone'] !== null) {
                $or[]   = "REPLACE(REPLACE(IFNULL(c.phone, ''), ' ', ''), '-', '') LIKE ?";
                $data[] = $f['search']['phone'];
            }

            $where[] = '(' . implode(' OR ', $or) . ')';
        } else {
            if ($f['date_type'] === 'delivery') {
                $where[] = 's.delivery_date BETWEEN ? AND ?';
            } else {
                $where[] = 's.created_at >= ? AND s.created_at < DATE_ADD(?, INTERVAL 1 DAY)';
            }

            $data[] = $f['fi'];
            $data[] = $f['ff'];

            if ($f['status'] !== null) {
                $where[] = 's.sale_status_id = ?';
                $data[]  = $f['status'];
            }
        }

        if ($f['order_type'] === 'custom') $where[] = $this->qCustomSql('s');
        if ($f['order_type'] === 'normal') $where[] = 'NOT ' . $this->qCustomSql('s');

        return [implode(' AND ', $where), $data];
    }

    // -- Calendario --

    /*  Los pedidos que se entregan entre fi y ff. La foto es la primera de
        referencia (pastel personalizado) o, si no hay, la del primer producto.
        $branchIds: la sucursal activa o, con «todas», las que el rol deja ver. */
    public function qCalendarOrders(array $branchIds, $fi, $ff) {
        return $this->qRows("
            SELECT
                s.id,
                s.folio,
                s.branch_id,
                IFNULL(b.name, '') AS branch,
                s.delivery_date,
                s.delivery_time,
                s.delivery_method,
                s.delivery_status,
                s.sale_status_id,
                s.location,
                s.total,
                s.produced_at,
                IFNULL(st.name, '') AS status,
                IFNULL(c.name, '')  AS customer,
                IFNULL(c.phone, '') AS phone,
                {$this->qPaidSql('s')} AS paid,
                {$this->qCustomSql('s')} AS is_custom,
                {$this->qPhotoSql('s')} AS photo
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}sale_status st ON st.id = s.sale_status_id
            LEFT JOIN {$this->pos}customer c     ON c.id = s.customer_id
            LEFT JOIN {$this->bd}branches b      ON b.id = s.branch_id
            WHERE s.branch_id IN ({$this->qIn($branchIds)})
                AND s.sale_type_id = 1
                AND IFNULL(s.active, 1) = 1
                AND s.delivery_date BETWEEN ? AND ?
            ORDER BY s.delivery_date, s.delivery_time, s.id
        ", array_merge(array_values($branchIds), [$fi, $ff]));
    }

    /*  En qué meses (de entrega) tiene pedidos un cliente: por mes, sucursal y
        estado, con su primer día. El ctrl quita lo que el rol no ve.
        $like = nombre; $phone = teléfono sin espacios ni guiones (o null). */
    public function qCustomerMonths(array $branchIds, $like, $phone) {
        $or   = ['c.name LIKE ?'];
        $data = [$like];

        if ($phone !== null) {
            $or[]   = "REPLACE(REPLACE(IFNULL(c.phone, ''), ' ', ''), '-', '') LIKE ?";
            $data[] = $phone;
        }

        return $this->qRows("
            SELECT
                DATE_FORMAT(s.delivery_date, '%Y-%m') AS ym,
                s.branch_id,
                s.sale_status_id,
                COUNT(*)             AS total,
                MIN(s.delivery_date) AS first_date
            FROM {$this->pos}sale s
            INNER JOIN {$this->pos}customer c ON c.id = s.customer_id
            WHERE s.branch_id IN ({$this->qIn($branchIds)})
                AND s.sale_type_id = 1
                AND IFNULL(s.active, 1) = 1
                AND s.delivery_date IS NOT NULL
                AND (" . implode(' OR ', $or) . ")
            GROUP BY ym, s.branch_id, s.sale_status_id
        ", array_merge(array_values($branchIds), $data));
    }

    // -- Detalle --

    // Solo si es un pedido de esa sucursal: el id solo no basta.
    public function qGetOrder($id, $branchId) {
        return $this->qRow("
            SELECT
                s.id,
                s.folio,
                s.note,
                s.location,
                s.delivery_method,
                s.delivery_status,
                s.cancel_reason,
                s.discount_note,
                s.subtotal,
                s.discount_amount,
                s.discount_percent,
                s.discount_reason_id,
                s.total,
                s.delivery_date,
                s.delivery_time,
                s.birthday_date,
                s.cancelled_at,
                s.produced_at,
                s.created_at,
                s.sale_status_id,
                s.customer_id,
                s.turn_id,
                s.daily_closure_id,
                {$this->qCutSql('s')},
                IFNULL(st.name, '')  AS status,
                IFNULL(c.name, '')   AS customer,
                IFNULL(c.phone, '')  AS phone,
                IFNULL(c.email, '')  AS email,
                IFNULL(dr.name, '')  AS discount_reason,
                CONCAT_WS(' ', uc.name, uc.last_name) AS created_by,
                CONCAT_WS(' ', up.name, up.last_name) AS produced_by,
                CONCAT_WS(' ', ux.name, ux.last_name) AS cancelled_by,
                {$this->qPaidSql('s')} AS paid
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}sale_status st     ON st.id = s.sale_status_id
            LEFT JOIN {$this->pos}customer c         ON c.id  = s.customer_id
            LEFT JOIN {$this->pos}discount_reason dr ON dr.id = s.discount_reason_id
            LEFT JOIN {$this->bd}users uc            ON uc.id = s.user_id
            LEFT JOIN {$this->bd}users up            ON up.id = s.produced_user_id
            LEFT JOIN {$this->bd}users ux            ON ux.id = s.cancel_user_id
            WHERE s.id = ?
                AND s.branch_id = ?
                AND s.sale_type_id = 1
                AND IFNULL(s.active, 1) = 1
            LIMIT 1
        ", [$id, $branchId]);
    }

    public function qOrderLines($saleId) {
        return $this->qRows("
            SELECT
                d.id,
                d.name,
                d.details,
                d.dedication,
                d.price,
                d.quantity,
                d.discount_amount,
                d.product_id,
                d.created_at,
                IFNULL(p.is_custom, 0)   AS is_custom,
                IFNULL(p.image, '')      AS image,
                IFNULL(p.portion_qty, 0) AS portion_qty,
                IFNULL(p.name, '')       AS product_name,
                -- Por qué bajó el renglón: su promoción o el motivo del descuento manual (Ventas).
                IFNULL(pr.name, '')      AS promotion,
                IFNULL(dr.name, '')      AS discount_reason
            FROM {$this->pos}detail_sale d
            LEFT JOIN {$this->pos}product p          ON p.id  = d.product_id
            LEFT JOIN {$this->pos}promotion pr       ON pr.id = d.promotion_id
            LEFT JOIN {$this->pos}discount_reason dr ON dr.id = d.discount_reason_id
            WHERE d.sale_id = ?
                AND IFNULL(d.active, 1) = 1
            ORDER BY d.id
        ", [$saleId]);
    }

    // Fotos de referencia de las lineas (pasteles personalizados).
    public function qLineImages(array $lineIds) {
        if (empty($lineIds)) return [];

        return $this->qRows("
            SELECT id, path, IFNULL(original_name, name) AS name, detail_sale_id
            FROM {$this->pos}sale_image
            WHERE detail_sale_id IN ({$this->qIn($lineIds)})
                AND IFNULL(active, 1) = 1
            ORDER BY detail_sale_id, id
        ", array_values($lineIds));
    }

    /*  La personalizacion de un pastel: cada pastel personalizado es su propio
        producto y sus opciones viven en product_modifier. El precio de la fila
        manda; si viene NULL, el del modificador. */
    public function qProductModifiers(array $productIds) {
        if (empty($productIds)) return [];

        return $this->qRows("
            SELECT
                pm.id,
                pm.product_id,
                pm.modifier_id,
                mo.modifier_group_id,
                IFNULL(mg.name, 'Otros')          AS group_name,
                IFNULL(mg.is_extra, 0)            AS is_extra,
                IFNULL(mo.name, '')               AS name,
                IFNULL(pm.quantity, 1)            AS quantity,
                IFNULL(pm.price, IFNULL(mo.price, 0)) AS price,
                IFNULL(pm.details, '')            AS details
            FROM {$this->pos}product_modifier pm
            INNER JOIN {$this->pos}modifier mo        ON mo.id = pm.modifier_id
            LEFT JOIN {$this->pos}modifier_group mg   ON mg.id = mo.modifier_group_id
            WHERE pm.product_id IN ({$this->qIn($productIds)})
                AND IFNULL(pm.active, 1) = 1
            ORDER BY pm.product_id, mg.id, pm.id
        ", array_values($productIds));
    }

    public function qPayments($saleId) {
        return $this->qRows("
            SELECT
                p.id,
                p.amount,
                p.tendered_amount,
                p.change_amount,
                p.description,
                p.turn_id,
                COALESCE(p.paid_at, p.created_at) AS paid_at,
                IFNULL(p.payment_method_id, 0) AS method_id,
                IFNULL(pmt.name, '')  AS method,
                IFNULL(pmt.code, '')  AS method_code,
                IFNULL(pmt.is_cash, 0) AS is_cash,
                IFNULL(t.status, '')   AS turn_status,
                IFNULL(t.folio, '')    AS turn_folio,
                t.closed_at            AS turn_closed_at,
                CONCAT_WS(' ', u.name, u.last_name) AS received_by,
                IFNULL(p.branch_id, 0) AS branch_id,
                IFNULL(b.name, '')     AS branch
            FROM {$this->pos}payment p
            LEFT JOIN {$this->pos}payment_method pmt ON pmt.id = p.payment_method_id
            LEFT JOIN {$this->pos}turn t             ON t.id = p.turn_id
            LEFT JOIN {$this->bd}users u             ON u.id = p.user_id
            LEFT JOIN {$this->bd}branches b          ON b.id = p.branch_id
            WHERE p.sale_id = ?
                AND IFNULL(p.active, 1) = 1
                AND p.deleted_at IS NULL
            ORDER BY COALESCE(p.paid_at, p.created_at), p.id
        ", [$saleId]);
    }

    // La bitacora, lo mas nuevo arriba.
    public function qHistory($saleId) {
        return $this->qRows("
            SELECT
                h.id,
                IFNULL(h.title, '')  AS title,
                IFNULL(h.action, '') AS action,
                IFNULL(h.detail, '') AS detail,
                IFNULL(h.type, '')   AS type,
                h.created_at,
                CONCAT_WS(' ', u.name, u.last_name) AS user_name
            FROM {$this->pos}history_log h
            LEFT JOIN {$this->bd}users u ON u.id = h.user_id
            WHERE h.sale_id = ?
                AND IFNULL(h.active, 1) = 1
            ORDER BY h.created_at DESC, h.id DESC
        ", [$saleId]);
    }

    // -- Captura: opciones del formulario --

    /*  Clientes vivos de la empresa de la sucursal. $keepId deja en la lista al
        cliente que ya tenia el pedido aunque sea de otra empresa o este dado de baja. */
    public function qCustomerOptions($branchId, $keepId = 0) {
        return $this->qRows("
            SELECT id, IFNULL(name, '') AS name, IFNULL(phone, '') AS phone
            FROM {$this->pos}customer
            WHERE ({$this->qSameCompany('branch_id')} AND IFNULL(active, 1) = 1)
                OR id = ?
            ORDER BY name, id
        ", [$branchId, $keepId]);
    }

    public function qGetCustomer($id) {
        return $this->qRow("
            SELECT
                id,
                IFNULL(name, '')   AS name,
                IFNULL(phone, '')  AS phone,
                branch_id,
                (SELECT b.company_id FROM {$this->bd}branches b WHERE b.id = customer.branch_id) AS company_id,
                IFNULL(active, 1)  AS active
            FROM {$this->pos}customer
            WHERE id = ?
            LIMIT 1
        ", [$id]);
    }

    // En toda la empresa. El telefono se compara sin espacios ni guiones.
    public function qFindCustomerByPhone($branchId, $phone) {
        return $this->qRow("
            SELECT id, IFNULL(name, '') AS name, IFNULL(phone, '') AS phone
            FROM {$this->pos}customer
            WHERE {$this->qSameCompany('branch_id')}
                AND IFNULL(active, 1) = 1
                AND REPLACE(REPLACE(IFNULL(phone, ''), ' ', ''), '-', '') = ?
            ORDER BY id
            LIMIT 1
        ", [$branchId, $phone]);
    }

    /*  Lo que se puede pedir: lo de la sucursal mas lo de la empresa
        (branch_id NULL: «Todas las sucursales», migra 2026-12-08_productos-de-empresa).
        Si la sucursal tiene uno con el mismo nombre, se ofrece el suyo y el de
        la empresa se esconde. Mismo filtro de Catalogo. La categoria inactiva no
        esconde el producto: cae en "Sin categoria". Params: [empresa, sucursal, sucursal]. */
    private function qSoldHere() {
        return "
            p.company_id = ?
            AND (p.branch_id = ? OR p.branch_id IS NULL)
            AND IFNULL(p.is_custom, 0) = 0
            AND p.kind IN ('product', 'service')
            AND IFNULL(p.active, 1) = 1
            AND NOT (
                p.branch_id IS NULL
                AND EXISTS (
                    SELECT 1
                    FROM {$this->pos}product o
                    WHERE o.company_id = p.company_id
                        AND o.branch_id = ?
                        AND LOWER(TRIM(o.name)) = LOWER(TRIM(p.name))
                        AND IFNULL(o.is_custom, 0) = 0
                        AND o.kind IN ('product', 'service')
                        AND IFNULL(o.active, 1) = 1
                )
            )
        ";
    }

    public function qCatalogProducts($companyId, $branchId) {
        return $this->qRows("
            SELECT
                p.id,
                p.name,
                IFNULL(p.price, 0)      AS price,
                IFNULL(c.id, 0)         AS category_id,
                IFNULL(TRIM(c.name), '') AS category,
                IFNULL(c.icon, '')      AS category_icon,
                IFNULL(c.color, '')     AS category_color,
                IFNULL(p.image, '')     AS image,
                IFNULL(p.sku, '')       AS sku,
                IFNULL(p.barcode, '')   AS barcode
            FROM {$this->pos}product p
            LEFT JOIN {$this->pos}category c
                ON c.id = p.category_id
                AND IFNULL(c.active, 1) = 1
            WHERE {$this->qSoldHere()}
            ORDER BY p.name, p.id
        ", [$companyId, $branchId, $branchId]);
    }

    public function qGetCatalogProduct($id, $companyId, $branchId) {
        return $this->qRow("
            SELECT p.id, p.name, IFNULL(p.price, 0) AS price, IFNULL(p.category_id, 0) AS category_id
            FROM {$this->pos}product p
            WHERE p.id = ?
                AND {$this->qSoldHere()}
            LIMIT 1
        ", [$id, $companyId, $branchId, $branchId]);
    }

    // Opciones vivas del pastel: grupos de la empresa y plantillas (company_id NULL).
    public function qModifierOptions($companyId) {
        return $this->qRows("
            SELECT
                mo.id,
                IFNULL(mo.name, '')    AS name,
                IFNULL(mo.price, 0)    AS price,
                mg.id                  AS group_id,
                IFNULL(mg.name, '')    AS group_name,
                IFNULL(mg.is_extra, 0) AS is_extra
            FROM {$this->pos}modifier mo
            INNER JOIN {$this->pos}modifier_group mg ON mg.id = mo.modifier_group_id
            WHERE (mg.company_id = ? OR mg.company_id IS NULL)
                AND IFNULL(mg.active, 1) = 1
                AND IFNULL(mo.active, 1) = 1
            ORDER BY mg.id, mo.id
        ", [$companyId]);
    }

    // Los modificadores pedidos, vivos o no: el ctrl decide cual acepta.
    public function qModifiersByIds(array $ids, $companyId) {
        if (empty($ids)) return [];

        $data   = array_values($ids);
        $data[] = $companyId;

        return $this->qRows("
            SELECT
                mo.id,
                IFNULL(mo.name, '')    AS name,
                IFNULL(mo.price, 0)    AS price,
                mg.id                  AS group_id,
                IFNULL(mg.name, '')    AS group_name,
                IFNULL(mg.is_extra, 0) AS is_extra,
                IF(IFNULL(mo.active, 1) = 1 AND IFNULL(mg.active, 1) = 1, 1, 0) AS alive
            FROM {$this->pos}modifier mo
            INNER JOIN {$this->pos}modifier_group mg ON mg.id = mo.modifier_group_id
            WHERE mo.id IN ({$this->qIn($ids)})
                AND (mg.company_id = ? OR mg.company_id IS NULL)
        ", $data);
    }

    // -- Captura: candado --

    /*  El pedido bloqueado hasta el commit (FOR UPDATE): dos personas editando o
        cobrando a la vez esperan turno en vez de pisarse. Solo en transaction(). */
    public function qLockOrder($id, $branchId) {
        return $this->qRow("
            SELECT
                s.id,
                s.customer_id,
                s.sale_status_id,
                s.delivery_status,
                s.delivery_method,
                s.delivery_date,
                s.delivery_time,
                s.location,
                s.note,
                s.subtotal,
                s.discount_amount,
                s.discount_reason_id,
                s.total,
                s.turn_id,
                s.daily_closure_id,
                s.produced_at,
                s.produced_user_id,
                {$this->qCutSql('s')},
                {$this->qPaidSql('s')} AS paid
            FROM {$this->pos}sale s
            WHERE s.id = ?
                AND s.branch_id = ?
                AND s.sale_type_id = 1
                AND IFNULL(s.active, 1) = 1
            LIMIT 1
            FOR UPDATE
        ", [$id, $branchId]);
    }

    /*  El corte en que cuenta el pedido: folio y estado de su turno y el día de su
        cierre. Subconsultas a proposito: dentro de FOR UPDATE no bloquean el turno. */
    protected function qCutSql($alias) {
        return "IFNULL((SELECT tc.folio FROM {$this->pos}turn tc WHERE tc.id = {$alias}.turn_id), '') AS turn_folio,
                IFNULL((SELECT tc.status FROM {$this->pos}turn tc WHERE tc.id = {$alias}.turn_id), '') AS turn_status,
                (SELECT DATE(dc.closure_date) FROM {$this->pos}daily_closure dc WHERE dc.id = {$alias}.daily_closure_id) AS closure_day";
    }

    // -- Captura: escrituras --
    // Devuelven true o el aviso del CRUD (string o false); el ctrl usa must().

    protected function qInsertInto($table, $array) {
        return $this->_Insert([
            'table'  => $this->qTable($table),
            'values' => $array['values'],
            'data'   => $array['data']
        ]);
    }

    protected function qUpdateIn($table, $array) {
        return $this->_Update([
            'table'  => $this->qTable($table),
            'values' => $array['values'],
            'where'  => $array['where'],
            'data'   => $array['data']
        ]);
    }

    // Solo dentro de transaction(): fuera, _CUD ya cerro la conexion.
    public function qLastInsertId() {
        return (int) $this->mysql->lastInsertId();
    }

    public function qCreateOrder($array) {
        return $this->qInsertInto('sale', $array);
    }

    public function qUpdateOrder($array) {
        return $this->qUpdateIn('sale', $array);
    }

    public function qCreateLine($array) {
        return $this->qInsertInto('detail_sale', $array);
    }

    public function qUpdateLine($array) {
        return $this->qUpdateIn('detail_sale', $array);
    }

    public function qCreateProduct($array) {
        return $this->qInsertInto('product', $array);
    }

    public function qUpdateProduct($array) {
        return $this->qUpdateIn('product', $array);
    }

    public function qCreateProductModifier($array) {
        return $this->qInsertInto('product_modifier', $array);
    }

    public function qUpdateProductModifier($array) {
        return $this->qUpdateIn('product_modifier', $array);
    }

    public function qCreateImage($array) {
        return $this->qInsertInto('sale_image', $array);
    }

    public function qUpdateImage($array) {
        return $this->qUpdateIn('sale_image', $array);
    }

    public function qCreateCustomer($array) {
        return $this->qInsertInto('customer', $array);
    }

    public function qCreateHistory($array) {
        return $this->qInsertInto('history_log', $array);
    }

    // -- Turno: lectura --

    protected function qTurnSelect() {
        return "
            SELECT
                t.id,
                t.folio,
                t.status,
                IFNULL(t.opening_cash, 0)  AS opening_cash,
                IFNULL(t.counted_cash, 0)  AS counted_cash,
                IFNULL(t.expected_cash, 0) AS expected_cash,
                IFNULL(t.total_sales, 0)   AS total_sales,
                IFNULL(t.orders_count, 0)  AS orders_count,
                IFNULL(t.sales_count, 0)   AS sales_count,
                IFNULL(t.opened_at, t.created_at) AS opened_at,
                t.closed_at,
                t.reopened_at,
                IFNULL(t.reopen_reason, '') AS reopen_reason,
                CONCAT_WS(' ', uo.name, uo.last_name) AS opened_by,
                CONCAT_WS(' ', uc.name, uc.last_name) AS closed_by,
                CONCAT_WS(' ', ur.name, ur.last_name) AS reopened_by
            FROM {$this->pos}turn t
            LEFT JOIN {$this->bd}users uo ON uo.id = t.user_id
            LEFT JOIN {$this->bd}users uc ON uc.id = t.close_user_id
            LEFT JOIN {$this->bd}users ur ON ur.id = t.reopened_user_id";
    }

    public function qGetTurn($id, $branchId) {
        return $this->qRow($this->qTurnSelect() . "
            WHERE t.id = ?
                AND t.branch_id = ?
                AND IFNULL(t.active, 1) = 1
            LIMIT 1
        ", [$id, $branchId]);
    }

    // El ultimo turno de la sucursal, abierto o cerrado.
    public function qLastTurn($branchId) {
        return $this->qRow($this->qTurnSelect() . "
            WHERE t.branch_id = ?
                AND IFNULL(t.active, 1) = 1
            ORDER BY t.id DESC
            LIMIT 1
        ", [$branchId]);
    }

    // Solo en transaction(): abrir, cerrar o reabrir esperan a quien llego antes.
    public function qLockTurn($id, $branchId) {
        return $this->qRow("
            SELECT id, folio, status, IFNULL(opening_cash, 0) AS opening_cash,
                   IFNULL(opened_at, created_at) AS opened_at, IFNULL(reopen_reason, '') AS reopen_reason,
                   IFNULL(expected_cash, 0) AS expected_cash, IFNULL(total_sales, 0) AS total_sales,
                   IFNULL(orders_count, 0) AS orders_count, IFNULL(sales_count, 0) AS sales_count,
                   IFNULL(counted_cash, 0) AS counted_cash, closed_at, close_user_id
            FROM {$this->pos}turn
            WHERE id = ?
                AND branch_id = ?
                AND IFNULL(active, 1) = 1
            LIMIT 1
            FOR UPDATE
        ", [$id, $branchId]);
    }

    public function qLockOpenTurn($branchId) {
        return $this->qRow("
            SELECT id, folio
            FROM {$this->pos}turn
            WHERE branch_id = ?
                AND status = 'open'
                AND IFNULL(active, 1) = 1
            ORDER BY id DESC
            LIMIT 1
            FOR UPDATE
        ", [$branchId]);
    }

    /*  ¿El turno tuvo movimiento? Pedidos o ventas, pagos (también los quitados:
        dejan rastro), abonos de crédito y comprobantes del portal. 0 = vacío. */
    public function qTurnActivity($turnId) {
        return $this->qCount("
            SELECT
                (SELECT COUNT(*) FROM {$this->pos}sale s             WHERE s.turn_id = ?)
              + (SELECT COUNT(*) FROM {$this->pos}payment p          WHERE p.turn_id = ?)
              + (SELECT COUNT(*) FROM {$this->pos}receivable r       WHERE r.turn_id = ?)
              + (SELECT COUNT(*) FROM {$this->pos}customer_receipt c WHERE c.turn_id = ?)
        ", [$turnId, $turnId, $turnId, $turnId]);
    }

    public function qLastTurnId($branchId) {
        return $this->qCount("
            SELECT IFNULL(MAX(id), 0)
            FROM {$this->pos}turn
            WHERE branch_id = ?
                AND IFNULL(active, 1) = 1
        ", [$branchId]);
    }

    // Lo cobrado en el turno por metodo (pagos vivos, de cualquier venta).
    public function qTurnMethods($turnId) {
        return $this->qRows("
            SELECT
                pm.id,
                IFNULL(pm.name, 'Sin método') AS name,
                IFNULL(pm.is_cash, 0)         AS is_cash,
                IFNULL(pm.code, '')           AS code,
                COUNT(p.id)                   AS payments,
                IFNULL(SUM(p.amount), 0)      AS amount
            FROM {$this->pos}payment p
            LEFT JOIN {$this->pos}payment_method pm ON pm.id = p.payment_method_id
            WHERE p.turn_id = ?
                AND IFNULL(p.active, 1) = 1
                AND p.deleted_at IS NULL
            GROUP BY pm.id, pm.name, pm.is_cash, pm.code, pm.sort
            ORDER BY IFNULL(pm.sort, 99), pm.id
        ", [$turnId]);
    }

    /*  El conteo de caja que guardó el corte Z: un renglón por forma de pago con
        lo cobrado (amount, sin el fondo) y lo contado. counted NULL = no se contó
        (o el turno es de antes de la migración 2026-11-29). */
    public function qTurnCutPayments($turnId) {
        return $this->qRows("
            SELECT
                x.payment_method_id           AS id,
                IFNULL(pm.name, 'Sin método') AS name,
                IFNULL(pm.is_cash, 0)         AS is_cash,
                IFNULL(pm.code, '')           AS code,
                IFNULL(pm.kind, '')           AS kind,
                IFNULL(pm.icon, '')           AS icon,
                IFNULL(pm.color, '')          AS color,
                IFNULL(x.amount, 0)           AS amount,
                x.counted
            FROM {$this->pos}turn_payment x
            LEFT JOIN {$this->pos}payment_method pm ON pm.id = x.payment_method_id
            WHERE x.turn_id = ?
                AND IFNULL(x.active, 1) = 1
            ORDER BY IFNULL(pm.sort, 99), x.payment_method_id
        ", [$turnId]);
    }

    // Las ventas y pedidos del turno por estado.
    public function qTurnStatuses($turnId) {
        return $this->qRows("
            SELECT
                s.sale_status_id             AS id,
                IFNULL(st.name, 'Sin estado') AS name,
                COUNT(s.id)                  AS orders,
                IFNULL(SUM(s.total), 0)      AS amount
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}sale_status st ON st.id = s.sale_status_id
            WHERE s.turn_id = ?
                AND IFNULL(s.active, 1) = 1
            GROUP BY s.sale_status_id, st.name
            ORDER BY s.sale_status_id
        ", [$turnId]);
    }

    // Vendido = pendientes + pagados (la cotizacion y lo cancelado no cuentan).
    public function qTurnTotals($turnId) {
        return $this->qRow("
            SELECT
                IFNULL(SUM(IF(s.sale_status_id IN (2, 3), s.total, 0)), 0)                     AS total_sales,
                IFNULL(SUM(IF(s.sale_status_id IN (2, 3) AND s.sale_type_id = 1, 1, 0)), 0)  AS orders_count,
                IFNULL(SUM(IF(s.sale_status_id IN (2, 3) AND s.sale_type_id <> 1, 1, 0)), 0) AS sales_count
            FROM {$this->pos}sale s
            WHERE s.turn_id = ?
                AND IFNULL(s.active, 1) = 1
        ", [$turnId]);
    }

    /*  Abonos cobrados en el turno a pedidos de otro turno (el «Abonos de pedidos
        anteriores» del ticket de alpha), uno por pedido: lo abonado aquí y lo
        pagado hasta $until (el cierre, o ahora) para el Debía · Abonó · Quedó.
        El dinero ya está en las formas de pago; el pedido se cuenta en su turno.
        Misma regla que qCutPayments: otro turn_id = de fuera. */
    public function qShiftPrevSales($turnId, $until) {
        return $this->qRows("
            SELECT
                s.id,
                IFNULL(s.folio, s.id)  AS folio,
                s.sale_type_id,
                IFNULL(s.branch_id, 0) AS branch_id,
                IFNULL(b.name, '')     AS origin,
                IFNULL(c.name, '')     AS customer,
                IFNULL(s.total, 0)     AS total,
                SUM(p.amount)          AS paid,
                (SELECT IFNULL(SUM(x.amount), 0)
                   FROM {$this->pos}payment x
                  WHERE x.sale_id = s.id
                    AND IFNULL(x.active, 1) = 1
                    AND x.deleted_at IS NULL
                    AND IFNULL(x.paid_at, x.created_at) <= ?) AS paid_upto
            FROM {$this->pos}payment p
            JOIN {$this->pos}sale s          ON s.id = p.sale_id
            LEFT JOIN {$this->pos}customer c ON c.id = s.customer_id
            LEFT JOIN {$this->bd}branches b  ON b.id = s.branch_id
            WHERE p.turn_id = ?
                AND IFNULL(p.active, 1) = 1
                AND p.deleted_at IS NULL
                AND IFNULL(s.turn_id, 0) <> ?
            GROUP BY s.id, s.folio, s.sale_type_id, s.branch_id, b.name, c.name, s.total
            ORDER BY MIN(IFNULL(p.paid_at, p.created_at)), s.id
        ", [$until, $turnId, $turnId]);
    }

    // Ticket de alpha, Detallado: los pedidos y ventas del turno (sin cancelados) con lo cobrado de cada uno EN el turno.
    public function qShiftSales($turnId) {
        return $this->qRows("
            SELECT
                s.id,
                IFNULL(s.folio, s.id) AS folio,
                s.sale_type_id,
                s.sale_status_id,
                IFNULL(c.name, '')    AS customer,
                IFNULL(s.subtotal, IFNULL(s.total, 0)) AS subtotal,
                IFNULL(s.discount_amount, 0)           AS discount,
                IFNULL(s.total, 0)    AS total,
                (SELECT IFNULL(SUM(p.amount), 0)
                   FROM {$this->pos}payment p
                  WHERE p.sale_id = s.id
                    AND p.turn_id = s.turn_id
                    AND IFNULL(p.active, 1) = 1
                    AND p.deleted_at IS NULL) AS paid
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}customer c ON c.id = s.customer_id
            WHERE s.turn_id = ?
                AND IFNULL(s.active, 1) = 1
                AND IFNULL(s.sale_status_id, 0) <> 4
            ORDER BY s.created_at, s.id
        ", [$turnId]);
    }

    /*  Ticket de alpha, Detallado: cobros a pedidos de ESTE turno que entraron a
        la caja de otra sucursal. Informativos: no suman a esta caja.
        Un pago sin branch_id (de antes del cobro cruzado) no cuenta como de fuera. */
    public function qShiftCrossPayments($turnId, $branchId) {
        return $this->qRows("
            SELECT
                s.id,
                IFNULL(s.folio, s.id) AS folio,
                s.sale_type_id,
                IFNULL(c.name, '')    AS customer,
                IFNULL(b.name, '')    AS branch,
                SUM(p.amount)         AS amount
            FROM {$this->pos}payment p
            JOIN {$this->pos}sale s          ON s.id = p.sale_id
            LEFT JOIN {$this->pos}customer c ON c.id = s.customer_id
            LEFT JOIN {$this->bd}branches b  ON b.id = p.branch_id
            WHERE s.turn_id = ?
                AND IFNULL(s.active, 1) = 1
                AND IFNULL(p.turn_id, 0) <> ?
                AND p.branch_id IS NOT NULL
                AND p.branch_id <> ?
                AND IFNULL(p.active, 1) = 1
                AND p.deleted_at IS NULL
            GROUP BY s.id, s.folio, s.sale_type_id, c.name, b.name, p.branch_id
            ORDER BY s.id
        ", [$turnId, $turnId, $branchId]);
    }

    // La foto por estado que guardó el corte Z (solo importe: turn_status no lleva conteo).
    public function qTurnCutStatuses($turnId) {
        return $this->qRows("
            SELECT
                x.sale_status_id              AS id,
                IFNULL(ss.name, 'Sin estado') AS name,
                IFNULL(x.amount, 0)           AS amount
            FROM {$this->pos}turn_status x
            LEFT JOIN {$this->pos}sale_status ss ON ss.id = x.sale_status_id
            WHERE x.turn_id = ?
                AND IFNULL(x.active, 1) = 1
            ORDER BY x.sale_status_id
        ", [$turnId]);
    }

    // -- Cortes: listas --

    // Turnos abiertos en [$from, $to) con su foto y lo vendido en vivo (para ver si cambió).
    // tickets: pedidos y ventas del turno que suman a lo vendido (Pendiente o Pagado).
    // $shift: la hora en que cambia el día, en minutos (day_closed busca el cierre de su día de operación).
    public function qTurnList($branchId, $from, $to, $shift = 0) {
        $turnDay = $this->qOpDay('IFNULL(t.opened_at, t.created_at)', $shift);

        return $this->qRows("
            SELECT
                t.id,
                t.folio,
                t.status,
                IFNULL(t.opened_at, t.created_at) AS opened_at,
                t.closed_at,
                t.reopened_at,
                IFNULL(t.opening_cash, 0)  AS opening_cash,
                IFNULL(t.expected_cash, 0) AS expected_cash,
                IFNULL(t.counted_cash, 0)  AS counted_cash,
                IFNULL(t.total_sales, 0)   AS total_sales,
                CONCAT_WS(' ', uo.name, uo.last_name) AS opened_by,
                CONCAT_WS(' ', uc.name, uc.last_name) AS closed_by,
                (SELECT IFNULL(SUM(s.total), 0)
                   FROM {$this->pos}sale s
                  WHERE s.turn_id = t.id
                    AND s.sale_status_id IN (2, 3)
                    AND IFNULL(s.active, 1) = 1) AS sold,
                (SELECT COUNT(*)
                   FROM {$this->pos}sale s
                  WHERE s.turn_id = t.id
                    AND s.sale_status_id IN (2, 3)
                    AND IFNULL(s.active, 1) = 1) AS tickets,
                (SELECT COUNT(*)
                   FROM {$this->pos}daily_closure d
                  WHERE d.branch_id = t.branch_id
                    AND DATE(d.closure_date) = {$turnDay}
                    AND d.reopened_at IS NULL
                    AND IFNULL(d.active, 1) = 1) AS day_closed
            FROM {$this->pos}turn t
            LEFT JOIN {$this->bd}users uo ON uo.id = t.user_id
            LEFT JOIN {$this->bd}users uc ON uc.id = t.close_user_id
            WHERE " . $this->qDayTurnWhere('t') . "
            ORDER BY t.id DESC
        ", [$branchId, $from, $to]);
    }

    // Cierres del día vigentes con closure_date en [$from, $to).
    public function qClosureList($branchId, $from, $to) {
        return $this->qRows($this->qClosureSelect() . "
            WHERE d.branch_id = ?
                AND d.closure_date >= ?
                AND d.closure_date < ?
                AND d.reopened_at IS NULL
                AND IFNULL(d.active, 1) = 1
            ORDER BY d.closure_date DESC, d.id DESC
        ", [$branchId, $from, $to]);
    }

    // -- Cortes: detalle --

    // Cada pedido y venta de esos turnos, cotizaciones y canceladas incluidas.
    public function qCutSales(array $turnIds) {
        if (!$turnIds) return [];

        $in = implode(',', array_fill(0, count($turnIds), '?'));

        return $this->qRows("
            SELECT
                s.id,
                IFNULL(s.folio, s.id)         AS folio,
                s.sale_status_id,
                s.sale_type_id,
                IFNULL(ss.name, 'Sin estado') AS status,
                IFNULL(c.name, '')            AS customer,
                IFNULL(s.subtotal, IFNULL(s.total, 0)) AS subtotal,
                IFNULL(s.discount_amount, 0)  AS discount,
                IFNULL(s.total, 0)            AS total,
                s.created_at
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}sale_status ss ON ss.id = s.sale_status_id
            LEFT JOIN {$this->pos}customer c     ON c.id = s.customer_id
            WHERE s.turn_id IN ({$in})
                AND IFNULL(s.active, 1) = 1
            ORDER BY s.id
        ", array_values($turnIds));
    }

    // Cada cobro de esos turnos. other = 1: abono de un pedido de otro turno.
    public function qCutPayments(array $turnIds) {
        if (!$turnIds) return [];

        $in = implode(',', array_fill(0, count($turnIds), '?'));

        return $this->qRows("
            SELECT
                p.id,
                IFNULL(p.amount, 0)            AS amount,
                IFNULL(p.paid_at, p.created_at) AS paid_at,
                IFNULL(pm.name, 'Sin método')  AS method,
                p.sale_id,
                s.sale_type_id,
                IFNULL(s.folio, '')            AS folio,
                IFNULL(c.name, '')             AS customer,
                IF(s.turn_id IN ({$in}), 0, 1) AS other
            FROM {$this->pos}payment p
            LEFT JOIN {$this->pos}payment_method pm ON pm.id = p.payment_method_id
            LEFT JOIN {$this->pos}sale s            ON s.id = p.sale_id
            LEFT JOIN {$this->pos}customer c        ON c.id = s.customer_id
            WHERE p.turn_id IN ({$in})
                AND IFNULL(p.active, 1) = 1
                AND p.deleted_at IS NULL
            ORDER BY IFNULL(p.paid_at, p.created_at), p.id
        ", array_merge(array_values($turnIds), array_values($turnIds)));
    }

    // -- Cobro: lectura --

    /*  Lo que cobra la sucursal: las base de su empresa (branch_id NULL, una sola
        fila para todas) y después sus terminales, cada grupo por sort: el mismo
        orden de Catálogo › Métodos de pago (qListPaymentMethods). company_id NULL
        = del sistema (hoy ninguno). Migración 2026-11-30_metodos-pago-base-empresa.
        Monedero (PUNTOS) nunca sale aqui aunque lo pongan visible: cobrarlo como metodo normal no baja el saldo. */
    public function qPaymentMethods($branchId) {
        return $this->qRows("
            SELECT pm.id, pm.name, IFNULL(pm.code, '') AS code, IFNULL(pm.is_cash, 0) AS is_cash,
                IFNULL(pm.kind, '') AS kind, IFNULL(pm.icon, '') AS icon, IFNULL(pm.color, '') AS color
            FROM {$this->pos}payment_method pm
            INNER JOIN {$this->bd}branches sb ON sb.id = ?
            WHERE (pm.branch_id = sb.id OR (pm.branch_id IS NULL AND (pm.company_id = sb.company_id OR pm.company_id IS NULL)))
                AND IFNULL(pm.active, 1) = 1
                AND IFNULL(pm.is_visible, 1) = 1
                AND IFNULL(pm.code, '') <> 'PUNTOS'
            ORDER BY pm.branch_id IS NOT NULL, pm.sort, pm.name, pm.id
        ", [$branchId]);
    }

    // Las cuentas bancarias (qBankAccounts y demás) vienen del trait BankAccounts.

    /*  Los de la empresa y las plantillas de Huubie que no ha cambiado: la copia
        que hizo en Catálogo › Descuentos (misma clave) reemplaza a la plantilla,
        activa o no, y sale en su mismo lugar de la lista. */
    public function qDiscountReasons($companyId) {
        return $this->qRows("
            SELECT d.id, IFNULL(d.code, '') AS code, d.name, IFNULL(d.max_percent, 100) AS max_percent, IFNULL(d.requires_authorization, 0) AS requires_authorization
            FROM {$this->pos}discount_reason d
            WHERE IFNULL(d.active, 1) = 1
                AND (d.company_id = ? OR (d.company_id IS NULL AND NOT EXISTS (
                    SELECT 1
                    FROM {$this->pos}discount_reason o
                    WHERE o.company_id = ? AND o.code = d.code
                )))
            ORDER BY IFNULL((
                SELECT MIN(t.id)
                FROM {$this->pos}discount_reason t
                WHERE t.company_id IS NULL AND t.code = d.code
            ), d.id), d.id
        ", [$companyId, $companyId]);
    }

    // Un pago vivo del pedido, con el estado del turno en que entro y la sucursal que lo cobro.
    public function qGetPayment($paymentId, $saleId) {
        return $this->qRow("
            SELECT
                p.id,
                p.amount,
                p.turn_id,
                IFNULL(p.payment_method_id, 0) AS payment_method_id,
                IFNULL(p.branch_id, 0)         AS branch_id,
                IFNULL(pm.name, 'Sin método') AS method,
                IFNULL(t.status, '')          AS turn_status,
                IFNULL(t.folio, '')           AS turn_folio,
                COALESCE(p.paid_at, p.created_at)   AS paid_at,
                CONCAT_WS(' ', u.name, u.last_name) AS received_by,
                IFNULL(b.name, '')                  AS branch
            FROM {$this->pos}payment p
            LEFT JOIN {$this->pos}payment_method pm ON pm.id = p.payment_method_id
            LEFT JOIN {$this->pos}turn t            ON t.id = p.turn_id
            LEFT JOIN {$this->bd}users u            ON u.id = p.user_id
            LEFT JOIN {$this->bd}branches b         ON b.id = p.branch_id
            WHERE p.id = ?
                AND p.sale_id = ?
                AND IFNULL(p.active, 1) = 1
                AND p.deleted_at IS NULL
            LIMIT 1
        ", [$paymentId, $saleId]);
    }

    public function qCustomerName($customerId) {
        $row = $this->qRow("SELECT name FROM {$this->pos}customer WHERE id = ? LIMIT 1", [$customerId]);

        return $row ? (string) $row['name'] : '';
    }

    // El saldo a favor del cliente. $lock = FOR UPDATE (dentro de la transacción que lo va a mover).
    public function qCustomerWallet($customerId, $lock = false) {
        $row = $this->qRow("SELECT IFNULL(wallet, 0) AS wallet FROM {$this->pos}customer WHERE id = ? LIMIT 1" . ($lock ? ' FOR UPDATE' : ''), [$customerId]);

        return $row ? round((float) $row['wallet'], 2) : 0.0;
    }

    /*  Quienes autorizan un descuento en la sucursal: el Dueño de la empresa y
        quien tiene ahí un rol con la casilla ($action de la sección $section).
        Activos y con contraseña (sin ella no podrían autorizar). photo y
        color: su foto o sus iniciales en «Quién autoriza» (como la barra). */
    public function qDiscountAuthorizers($companyId, $branchId, $section, $action) {
        return $this->qRows("
            SELECT u.id, TRIM(CONCAT(IFNULL(u.name, ''), ' ', IFNULL(u.last_name, ''))) AS name, IFNULL(u.photo, '') AS photo, IFNULL(u.color, '') AS color
            FROM {$this->bd}users u
            WHERE u.status = 'active'
                AND IFNULL(u.password, '') <> ''
                AND ((u.is_owner = 1 AND u.company_id = ?) OR EXISTS (
                    SELECT 1
                    FROM {$this->bd}users_braches ub
                    INNER JOIN {$this->bd}roles r             ON r.id = ub.role_id AND r.is_active = 1
                    INNER JOIN {$this->bd}permissions_roles pr ON pr.role_id = r.id
                    INNER JOIN {$this->bd}permissions p       ON p.id = pr.permission_id AND p.is_active = 1
                    INNER JOIN {$this->bd}type_permissions tp ON tp.id = p.type_permission_id AND tp.is_active = 1
                    INNER JOIN {$this->bd}sections s          ON s.id = p.section_id AND s.is_active = 1
                    WHERE ub.user_id = u.id
                        AND ub.branch_id = ?
                        AND s.code = ?
                        AND tp.code = ?
                ))
            ORDER BY u.is_owner DESC, name
        ", [$companyId, $branchId, $section, $action]);
    }

    // La contraseña cifrada de quien opera. '' = no tiene.
    public function qUserPassword($userId) {
        $row = $this->qRow("SELECT password FROM {$this->bd}users WHERE id = ? LIMIT 1", [$userId]);

        return $row ? (string) $row['password'] : '';
    }

    // El code del rol de quien opera en la sucursal ('owner', 'dueno', ...). '' = sin rol ahí.
    public function qRoleCode($userId, $branchId) {
        $row = $this->qRow("
            SELECT IFNULL(r.code, '') AS code
            FROM {$this->bd}users_braches ub
            INNER JOIN {$this->bd}roles r ON r.id = ub.role_id AND r.is_active = 1
            WHERE ub.user_id = ?
                AND ub.branch_id = ?
            LIMIT 1
        ", [$userId, $branchId]);

        return $row ? (string) $row['code'] : '';
    }

    // -- Turno y cobro: escrituras --

    public function qCreateTurn($array) {
        return $this->qInsertInto('turn', $array);
    }

    public function qUpdateTurn($array) {
        return $this->qUpdateIn('turn', $array);
    }

    public function qCreateTurnPayment($array) {
        return $this->qInsertInto('turn_payment', $array);
    }

    public function qUpdateTurnPayment($array) {
        return $this->qUpdateIn('turn_payment', $array);
    }

    public function qCreateTurnStatus($array) {
        return $this->qInsertInto('turn_status', $array);
    }

    public function qUpdateTurnStatus($array) {
        return $this->qUpdateIn('turn_status', $array);
    }

    public function qCreatePayment($array) {
        return $this->qInsertInto('payment', $array);
    }

    public function qUpdatePayment($array) {
        return $this->qUpdateIn('payment', $array);
    }

    public function qUpdateCustomer($array) {
        return $this->qUpdateIn('customer', $array);
    }

    // -- Cierre del día: lectura --

    /*  Los turnos de un día = los que se ABRIERON en [$from, $to). Pide 3 parámetros;
        con $branches > 1 (Vendido con «Todas las sucursales»), una sucursal por
        parámetro y después las 2 fechas. */
    protected function qDayTurnWhere($alias, $branches = 1) {
        $branch = $branches > 1 ? 'IN (' . implode(',', array_fill(0, $branches, '?')) . ')' : '= ?';

        return "{$alias}.branch_id {$branch}
                AND IFNULL({$alias}.opened_at, {$alias}.created_at) >= ?
                AND IFNULL({$alias}.opened_at, {$alias}.created_at) < ?
                AND IFNULL({$alias}.active, 1) = 1";
    }

    // Los turnos del día con lo vendido y lo cobrado en vivo.
    public function qDayTurns($branchId, $from, $to) {
        return $this->qRows("
            SELECT
                t.id,
                t.folio,
                t.status,
                IFNULL(t.opening_cash, 0)  AS opening_cash,
                IFNULL(t.counted_cash, 0)  AS counted_cash,
                IFNULL(t.expected_cash, 0) AS expected_cash,
                IFNULL(t.total_sales, 0)   AS total_sales,
                IFNULL(t.opened_at, t.created_at) AS opened_at,
                t.closed_at,
                CONCAT_WS(' ', uo.name, uo.last_name) AS opened_by,
                (SELECT IFNULL(SUM(s.total), 0)
                   FROM {$this->pos}sale s
                  WHERE s.turn_id = t.id
                    AND s.sale_status_id IN (2, 3)
                    AND IFNULL(s.active, 1) = 1) AS sold,
                (SELECT IFNULL(SUM(p.amount), 0)
                   FROM {$this->pos}payment p
                  WHERE p.turn_id = t.id
                    AND IFNULL(p.active, 1) = 1
                    AND p.deleted_at IS NULL) AS collected
            FROM {$this->pos}turn t
            LEFT JOIN {$this->bd}users uo ON uo.id = t.user_id
            WHERE " . $this->qDayTurnWhere('t') . "
            ORDER BY t.id
        ", [$branchId, $from, $to]);
    }

    // Cuántos turnos se abrieron ese día, abiertos o cerrados.
    public function qDayTurnCount($branchId, $from, $to) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}turn t
            WHERE " . $this->qDayTurnWhere('t') . "
        ", [$branchId, $from, $to]);
    }

    // Los turnos del día que ya tienen su corte: sin uno, el día no se cierra.
    public function qDayClosedTurnCount($branchId, $from, $to) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}turn t
            WHERE " . $this->qDayTurnWhere('t') . "
              AND t.status <> 'open'
        ", [$branchId, $from, $to]);
    }

    // Vendido del día: pedidos y ventas de sus turnos (la cotización no cuenta).
    public function qDayTotals($branchId, $from, $to) {
        return $this->qRow("
            SELECT
                IFNULL(SUM(IF(s.sale_status_id IN (2, 3), s.subtotal, 0)), 0)                AS subtotal,
                IFNULL(SUM(IF(s.sale_status_id IN (2, 3), s.discount_amount, 0)), 0)         AS discount,
                IFNULL(SUM(IF(s.sale_status_id IN (2, 3), s.tip_amount, 0)), 0)              AS tip,
                IFNULL(SUM(IF(s.sale_status_id IN (2, 3), s.total, 0)), 0)                   AS total,
                IFNULL(SUM(IF(s.sale_status_id IN (2, 3) AND s.sale_type_id = 1, 1, 0)), 0)  AS orders_count,
                IFNULL(SUM(IF(s.sale_status_id IN (2, 3) AND s.sale_type_id <> 1, 1, 0)), 0) AS sales_count,
                IFNULL(SUM(IF(s.sale_status_id = 4, 1, 0)), 0)                               AS cancelled_count,
                MIN(IF(s.sale_status_id <> 1, s.id, NULL))                                   AS first_id,
                MAX(IF(s.sale_status_id <> 1, s.id, NULL))                                   AS last_id
            FROM {$this->pos}sale s
            JOIN {$this->pos}turn t ON t.id = s.turn_id
            WHERE " . $this->qDayTurnWhere('t') . "
                AND IFNULL(s.active, 1) = 1
        ", [$branchId, $from, $to]);
    }

    /*  Cobrado del día: pagos que entraron en sus turnos, por método y origen.
        'venta' = el pedido es de ese mismo día; 'abono' = el pedido es de otro día.
        payment no guarda propina: la de cada venta se reparte entre sus pagos según el importe
        (regla de la plantilla POS). El abono lleva 0: su propina ya contó el día de la venta. */
    public function qDayMethods($branchId, $from, $to) {
        return $this->qRows("
            SELECT
                pm.id,
                IFNULL(pm.name, 'Sin método') AS name,
                IFNULL(pm.is_cash, 0)         AS is_cash,
                IF(st.id IS NULL, 'abono', 'venta') AS source,
                COUNT(p.id)                   AS payments,
                IFNULL(SUM(p.amount), 0)      AS amount,
                IFNULL(SUM(IF(st.id IS NOT NULL AND s.sale_status_id IN (2, 3) AND IFNULL(s.tip_amount, 0) > 0,
                    s.tip_amount * p.amount / NULLIF((
                        SELECT SUM(p2.amount)
                        FROM {$this->pos}payment p2
                        WHERE p2.sale_id = s.id
                            AND IFNULL(p2.active, 1) = 1
                            AND p2.deleted_at IS NULL
                    ), 0),
                    0)), 0)                   AS tip
            FROM {$this->pos}payment p
            JOIN {$this->pos}turn t                 ON t.id = p.turn_id
            LEFT JOIN {$this->pos}payment_method pm ON pm.id = p.payment_method_id
            LEFT JOIN {$this->pos}sale s            ON s.id = p.sale_id
            LEFT JOIN {$this->pos}turn st           ON st.id = s.turn_id
                AND st.branch_id = t.branch_id
                AND IFNULL(st.opened_at, st.created_at) >= ?
                AND IFNULL(st.opened_at, st.created_at) < ?
            WHERE " . $this->qDayTurnWhere('t') . "
                AND IFNULL(p.active, 1) = 1
                AND p.deleted_at IS NULL
            GROUP BY pm.id, pm.name, pm.is_cash, pm.sort, source
            ORDER BY IFNULL(pm.sort, 99), pm.id, source DESC
        ", [$from, $to, $branchId, $from, $to]);
    }

    // Los pedidos y ventas del día por estado.
    public function qDayStatuses($branchId, $from, $to) {
        return $this->qRows("
            SELECT
                s.sale_status_id              AS id,
                IFNULL(ss.name, 'Sin estado') AS name,
                COUNT(s.id)                   AS orders,
                IFNULL(SUM(s.total), 0)       AS amount
            FROM {$this->pos}sale s
            JOIN {$this->pos}turn t              ON t.id = s.turn_id
            LEFT JOIN {$this->pos}sale_status ss ON ss.id = s.sale_status_id
            WHERE " . $this->qDayTurnWhere('t') . "
                AND IFNULL(s.active, 1) = 1
            GROUP BY s.sale_status_id, ss.name
            ORDER BY s.sale_status_id
        ", [$branchId, $from, $to]);
    }

    // Pedidos con entrega ese día que siguen sin entregar (aviso, no bloquea).
    public function qDayUndelivered($branchId, $day) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}sale s
            WHERE s.branch_id = ?
                AND s.delivery_date = ?
                AND s.sale_type_id = 1
                AND s.sale_status_id IN (2, 3)
                AND IFNULL(s.delivery_status, 0) = 0
                AND IFNULL(s.active, 1) = 1
        ", [$branchId, $day]);
    }

    protected function qClosureSelect() {
        return "
            SELECT
                d.id,
                d.folio,
                d.closure_date,
                d.created_at,
                d.reopened_at,
                IFNULL(d.reopen_reason, '')  AS reopen_reason,
                IFNULL(d.note, '')           AS note,
                IFNULL(d.subtotal, 0)        AS subtotal,
                IFNULL(d.discount, 0)        AS discount,
                IFNULL(d.tip, 0)             AS tip,
                IFNULL(d.total, 0)           AS total,
                IFNULL(d.total_shifts, 0)    AS total_shifts,
                IFNULL(d.total_cash, 0)      AS total_cash,
                IFNULL(d.sales_count, 0)     AS sales_count,
                IFNULL(d.orders_count, 0)    AS orders_count,
                IFNULL(d.cancelled_count, 0) AS cancelled_count,
                IFNULL(d.turns_count, 0)     AS turns_count,
                IFNULL(d.first_folio, '')    AS first_folio,
                IFNULL(d.last_folio, '')     AS last_folio,
                CONCAT_WS(' ', uc.name, uc.last_name) AS closed_by,
                CONCAT_WS(' ', ur.name, ur.last_name) AS reopened_by
            FROM {$this->pos}daily_closure d
            LEFT JOIN {$this->bd}users uc ON uc.id = d.user_id
            LEFT JOIN {$this->bd}users ur ON ur.id = d.reopened_user_id";
    }

    // El cierre vigente del día: sin reapertura. Si hay dos (historia de alpha), el último.
    public function qDayClosure($branchId, $from, $to) {
        return $this->qRow($this->qClosureSelect() . "
            WHERE d.branch_id = ?
                AND d.closure_date >= ?
                AND d.closure_date < ?
                AND d.reopened_at IS NULL
                AND IFNULL(d.active, 1) = 1
            ORDER BY d.id DESC
            LIMIT 1
        ", [$branchId, $from, $to]);
    }

    // Los cierres del día que se reabrieron, del más viejo al más nuevo.
    public function qDayReopens($branchId, $from, $to) {
        return $this->qRows($this->qClosureSelect() . "
            WHERE d.branch_id = ?
                AND d.closure_date >= ?
                AND d.closure_date < ?
                AND d.reopened_at IS NOT NULL
                AND IFNULL(d.active, 1) = 1
            ORDER BY d.id
        ", [$branchId, $from, $to]);
    }

    public function qClosureMethods($closureId) {
        return $this->qRows("
            SELECT
                pm.id,
                IFNULL(pm.name, 'Sin método') AS name,
                IFNULL(pm.is_cash, 0)         AS is_cash,
                IFNULL(x.source, '')          AS source,
                IFNULL(x.payments_count, 0)   AS payments,
                IFNULL(x.amount, 0)           AS amount,
                IFNULL(x.tip, 0)              AS tip
            FROM {$this->pos}daily_closure_payment x
            LEFT JOIN {$this->pos}payment_method pm ON pm.id = x.payment_method_id
            WHERE x.daily_closure_id = ?
                AND IFNULL(x.active, 1) = 1
            ORDER BY IFNULL(pm.sort, 99), pm.id, x.source DESC
        ", [$closureId]);
    }

    /*  El importe es la foto del cierre; el número de pedidos sale de los turnos
        ligados al cierre. Por sale.daily_closure_id no: qLinkClosure no liga las
        cotizaciones y el ticket del día cerrado salía con «COTIZACIONES: -». */
    public function qClosureStatuses($closureId) {
        return $this->qRows("
            SELECT
                x.sale_status_id              AS id,
                IFNULL(ss.name, 'Sin estado') AS name,
                (SELECT COUNT(*)
                   FROM {$this->pos}sale s
                   JOIN {$this->pos}turn t ON t.id = s.turn_id
                  WHERE t.daily_closure_id = x.daily_closure_id
                    AND s.sale_status_id = x.sale_status_id
                    AND IFNULL(s.active, 1) = 1) AS orders,
                IFNULL(x.amount, 0)           AS amount
            FROM {$this->pos}daily_closure_status x
            LEFT JOIN {$this->pos}sale_status ss ON ss.id = x.sale_status_id
            WHERE x.daily_closure_id = ?
                AND IFNULL(x.active, 1) = 1
            ORDER BY x.sale_status_id
        ", [$closureId]);
    }

    // Días de operación en [$from, $to) con turnos y sin cierre vigente. $shift: como qTurnList.
    public function qPendingDays($branchId, $from, $to, $shift = 0) {
        $turnDay = $this->qOpDay('IFNULL(t.opened_at, t.created_at)', $shift);

        return $this->qRows("
            SELECT
                {$turnDay}                       AS day,
                COUNT(t.id)                      AS turns,
                SUM(IF(t.status = 'open', 1, 0)) AS open_turns
            FROM {$this->pos}turn t
            WHERE " . $this->qDayTurnWhere('t') . "
                AND NOT EXISTS (
                    SELECT 1
                    FROM {$this->pos}daily_closure d
                    WHERE d.branch_id = t.branch_id
                        AND DATE(d.closure_date) = {$turnDay}
                        AND d.reopened_at IS NULL
                        AND IFNULL(d.active, 1) = 1
                )
            GROUP BY {$turnDay}
            ORDER BY day
        ", [$branchId, $from, $to]);
    }

    // Solo en transaction(): cerrar y abrir turno esperan a quien llegó antes.
    public function qLockDayTurns($branchId, $from, $to) {
        return $this->qRows("
            SELECT t.id, t.folio, t.status
            FROM {$this->pos}turn t
            WHERE " . $this->qDayTurnWhere('t') . "
            ORDER BY t.id
            FOR UPDATE
        ", [$branchId, $from, $to]);
    }

    public function qLockDayClosure($branchId, $from, $to) {
        return $this->qRow("
            SELECT id, folio, closure_date
            FROM {$this->pos}daily_closure
            WHERE branch_id = ?
                AND closure_date >= ?
                AND closure_date < ?
                AND reopened_at IS NULL
                AND IFNULL(active, 1) = 1
            ORDER BY id DESC
            LIMIT 1
            FOR UPDATE
        ", [$branchId, $from, $to]);
    }

    // -- Cierre del día: escrituras --

    public function qCreateClosure($array) {
        return $this->qInsertInto('daily_closure', $array);
    }

    public function qUpdateClosure($array) {
        return $this->qUpdateIn('daily_closure', $array);
    }

    public function qCreateClosurePayment($array) {
        return $this->qInsertInto('daily_closure_payment', $array);
    }

    public function qCreateClosureStatus($array) {
        return $this->qInsertInto('daily_closure_status', $array);
    }

    // Liga los turnos del día y sus pedidos y ventas (sin cotizaciones) al cierre.
    public function qLinkClosure($closureId, array $turnIds) {
        if (!$turnIds) return true;

        $in = $this->qIn($turnIds);

        $turns = $this->_CUD("
            UPDATE {$this->pos}turn
            SET daily_closure_id = ?
            WHERE id IN ({$in})
        ", array_merge([$closureId], $turnIds));

        $sales = $this->_CUD("
            UPDATE {$this->pos}sale
            SET daily_closure_id = ?
            WHERE turn_id IN ({$in})
                AND sale_status_id <> 1
                AND IFNULL(active, 1) = 1
        ", array_merge([$closureId], $turnIds));

        return $turns === true && $sales === true;
    }

    // Al reabrir: el cierre suelta sus turnos y pedidos.
    public function qUnlinkClosure($closureId) {
        $turns = $this->_CUD("UPDATE {$this->pos}turn SET daily_closure_id = NULL WHERE daily_closure_id = ?", [$closureId]);
        $sales = $this->_CUD("UPDATE {$this->pos}sale SET daily_closure_id = NULL WHERE daily_closure_id = ?", [$closureId]);

        return $turns === true && $sales === true;
    }

    // -- Dashboard (Etapa 5) --
    // Un pedido cuenta en el mes en que se capturo (created_at), como alpha.

    // Primer pedido de la sucursal: de ahi arranca la lista de meses.
    public function qDashFirstOrder($branchId) {
        $row = $this->qRow("
            SELECT MIN(s.created_at) AS first_at
            FROM {$this->pos}sale s
            WHERE s.branch_id = ?
                AND s.sale_type_id = 1
                AND IFNULL(s.active, 1) = 1
        ", [$branchId]);

        return $row ? $row['first_at'] : null;
    }

    // Por dia: cuantos pedidos hay en cada estado, lo vendido y los clientes.
    public function qDashSales($branchId, $from, $to) {
        return $this->qRows("
            SELECT
                DATE(s.created_at)                                                     AS day,
                SUM(IF(s.sale_status_id = 1, 1, 0))                                    AS quotes,
                IFNULL(SUM(IF(s.sale_status_id = 1, s.total, 0)), 0)                   AS quotes_total,
                SUM(IF(s.sale_status_id = 2, 1, 0))                                    AS pending,
                IFNULL(SUM(IF(s.sale_status_id = 2, s.total, 0)), 0)                   AS pending_total,
                SUM(IF(s.sale_status_id = 3, 1, 0))                                    AS paid,
                IFNULL(SUM(IF(s.sale_status_id = 3, s.total, 0)), 0)                   AS paid_total,
                SUM(IF(s.sale_status_id = 4, 1, 0))                                    AS cancelled,
                IFNULL(SUM(IF(s.sale_status_id = 4, s.total, 0)), 0)                   AS cancelled_total,
                COUNT(DISTINCT IF(s.sale_status_id IN (2, 3), s.customer_id, NULL))    AS customers
            FROM {$this->pos}sale s
            WHERE s.branch_id = ?
                AND s.sale_type_id = 1
                AND IFNULL(s.active, 1) = 1
                AND s.created_at >= ?
                AND s.created_at < ?
            GROUP BY DATE(s.created_at)
            ORDER BY day
        ", [$branchId, $from, $to]);
    }

    /*  Por dia: lo que entro a la caja de la sucursal, sea del pedido que sea
        (abonos de meses pasados y cobros cruzados incluidos). Un pago sin
        sucursal cuenta en la del pedido. */
    public function qDashPaid($branchId, $from, $to) {
        return $this->qRows("
            SELECT
                DATE(IFNULL(p.paid_at, p.created_at)) AS day,
                COUNT(p.id)                           AS payments,
                IFNULL(SUM(p.amount), 0)              AS amount
            FROM {$this->pos}payment p
            LEFT JOIN {$this->pos}sale s ON s.id = p.sale_id
            WHERE IFNULL(p.branch_id, s.branch_id) = ?
                AND IFNULL(p.active, 1) = 1
                AND p.deleted_at IS NULL
                AND IFNULL(p.paid_at, p.created_at) >= ?
                AND IFNULL(p.paid_at, p.created_at) < ?
            GROUP BY DATE(IFNULL(p.paid_at, p.created_at))
            ORDER BY day
        ", [$branchId, $from, $to]);
    }

    // Saldo de HOY de los pedidos pendientes capturados en el periodo. Nunca negativo.
    public function qDashDue($branchId, $from, $to) {
        return $this->qRow("
            SELECT
                COUNT(*)                                    AS orders,
                IFNULL(SUM(GREATEST(x.total - x.paid, 0)), 0) AS due
            FROM (
                SELECT s.total, " . $this->qPaidSql('s') . " AS paid
                FROM {$this->pos}sale s
                WHERE s.branch_id = ?
                    AND s.sale_type_id = 1
                    AND s.sale_status_id = 2
                    AND IFNULL(s.active, 1) = 1
                    AND s.created_at >= ?
                    AND s.created_at < ?
            ) x
            WHERE x.total - x.paid > 0.004
        ", [$branchId, $from, $to]);
    }

    // -- Clientes (Etapa 6) --
    // Pedidos vivos = pendientes y pagados. La cotizacion y el cancelado no suman.

    /*  Clientes de la empresa con sus totales. Los pedidos cuentan en cualquier
        sucursal: el cliente se dio de alta en una, pero pudo pedir en otra.
        «Vendido» suma pedidos y ventas de mostrador (sale_type 3). Pedidos, último
        pedido, por cobrar y a favor son solo de pedidos: lo que debe una venta ya
        sale en la columna Crédito y se contaría dos veces.
        $active: 1, 0 o null (todos). $sort: una llave de $orders; otra = nombre. */
    public function qCustomerList($branchId, $active, $sort = 'name') {
        $data  = [$branchId, $branchId];
        $state = '';

        if ($active !== null) {
            $state  = 'AND IFNULL(c.active, 1) = ?';
            $data[] = $active;
        }

        $orders = [
            'name'   => 'c.name, c.id',
            'orders' => 'orders DESC, c.name, c.id',
            'sold'   => 'sold DESC, c.name, c.id',
            'due'    => 'due DESC, c.name, c.id',
            'recent' => 'x.last_order IS NULL, x.last_order DESC, c.name, c.id'
        ];

        $order = isset($orders[$sort]) ? $orders[$sort] : $orders['name'];

        return $this->qRows("
            SELECT
                c.id,
                c.name,
                IFNULL(c.phone, '')   AS phone,
                IFNULL(c.email, '')   AS email,
                IFNULL(c.active, 1)   AS active,
                IFNULL(x.orders, 0)   AS orders,
                x.last_order,
                IFNULL(x.sold, 0)     AS sold,
                IFNULL(x.due, 0)      AS due,
                IFNULL(x.credit, 0)   AS credit
            FROM {$this->pos}customer c
            LEFT JOIN (
                SELECT
                    s.customer_id,
                    SUM(IF(s.sale_type_id = 1 AND s.sale_status_id IN (2, 3), 1, 0))                                       AS orders,
                    MAX(IF(s.sale_type_id = 1 AND s.sale_status_id IN (2, 3), s.created_at, NULL))                         AS last_order,
                    SUM(IF(s.sale_status_id IN (2, 3), s.total, 0))                                                        AS sold,
                    SUM(IF(s.sale_type_id = 1 AND s.sale_status_id = 2, GREATEST(s.total - IFNULL(pp.paid, 0), 0), 0))     AS due,
                    SUM(IF(s.sale_type_id = 1 AND s.sale_status_id IN (2, 3), GREATEST(IFNULL(pp.paid, 0) - s.total, 0), 0)) AS credit
                FROM {$this->pos}sale s
                LEFT JOIN (
                    SELECT p.sale_id, SUM(p.amount) AS paid
                    FROM {$this->pos}payment p
                    WHERE IFNULL(p.active, 1) = 1
                        AND p.deleted_at IS NULL
                    GROUP BY p.sale_id
                ) pp ON pp.sale_id = s.id
                WHERE s.sale_type_id IN (1, 3)
                    AND IFNULL(s.active, 1) = 1
                    AND s.customer_id IN (SELECT id FROM {$this->pos}customer WHERE {$this->qSameCompany('branch_id')})
                GROUP BY s.customer_id
            ) x ON x.customer_id = c.id
            WHERE {$this->qSameCompany('c.branch_id')}
                {$state}
            ORDER BY {$order}
        ", $data);
    }

    // Un cliente de la empresa de la sucursal, con correo. Null si es de otra empresa.
    public function qBranchCustomer($id, $branchId) {
        return $this->qRow("
            SELECT
                id,
                name,
                IFNULL(phone, '')  AS phone,
                IFNULL(email, '')  AS email,
                IFNULL(active, 1)  AS active,
                created_at
            FROM {$this->pos}customer
            WHERE id = ?
                AND {$this->qSameCompany('branch_id')}
            LIMIT 1
        ", [$id, $branchId]);
    }

    // Otro cliente activo de la empresa con ese telefono (sin espacios ni guiones).
    public function qCustomerPhoneTaken($branchId, $phone, $exceptId) {
        return $this->qRow("
            SELECT id, name
            FROM {$this->pos}customer
            WHERE {$this->qSameCompany('branch_id')}
                AND IFNULL(active, 1) = 1
                AND id <> ?
                AND REPLACE(REPLACE(IFNULL(phone, ''), ' ', ''), '-', '') = ?
            ORDER BY id
            LIMIT 1
        ", [$branchId, $exceptId, $phone]);
    }

    // Pedidos del cliente en todas las sucursales, el mas nuevo primero.
    public function qCustomerHistory($customerId, $limit) {
        return $this->qRows("
            SELECT
                s.id,
                s.folio,
                s.created_at,
                s.delivery_date,
                s.sale_status_id,
                IFNULL(st.name, '') AS status,
                s.total,
                s.branch_id,
                IFNULL(b.name, '')  AS branch,
                {$this->qPaidSql('s')} AS paid
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}sale_status st ON st.id = s.sale_status_id
            LEFT JOIN {$this->bd}branches b       ON b.id = s.branch_id
            WHERE s.customer_id = ?
                AND s.sale_type_id = 1
                AND IFNULL(s.active, 1) = 1
            ORDER BY s.created_at DESC, s.id DESC
            LIMIT " . (int) $limit . "
        ", [$customerId]);
    }
}
