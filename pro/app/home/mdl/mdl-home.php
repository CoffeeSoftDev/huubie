<?php
require_once __DIR__ . '/../../../core/database/_CRUD.php';
require_once __DIR__ . '/../../../core/helpers/_Utileria.php';

/*  Lo que enseña el inicio de una empresa. Todo se pide por company_id: nada
    de aqui cruza de una empresa a otra.

    Las personas son las cuentas de la empresa (users): su telefono y su
    cumpleaños tambien viven ahi. */
class mdl extends CRUD {
    public $util;
    public $bd;

    public function __construct() {
        $this->util = new Utileria;
        // Sin prefijo: las tablas viven en la base del .env (DB_NAME).
        $this->bd   = '';
    }

    function getCompanyById($array) {
        $query = "
            SELECT
                c.id,
                c.name,
                c.ubication,
                c.rfc,
                c.logo,
                c.status,
                (SELECT COUNT(*) FROM {$this->bd}branches b WHERE b.company_id = c.id AND b.is_active = 1)     AS branches,
                (SELECT COUNT(*) FROM {$this->bd}users u    WHERE u.company_id = c.id AND u.status = 'active') AS users
            FROM {$this->bd}companies c
            WHERE c.id = ?
            LIMIT 1
        ";

        $sql = $this->_Read($query, $array);
        return empty($sql) ? null : $sql[0];
    }

    function getUserById($array) {
        $query = "
            SELECT u.id, u.name, u.last_name, u.email, u.photo, u.color
            FROM {$this->bd}users u
            WHERE u.id = ?
            LIMIT 1
        ";

        $sql = $this->_Read($query, $array);
        return empty($sql) ? null : $sql[0];
    }

    // A quien acudir dentro de la empresa: su dueño.
    function getOwnerByCompany($array) {
        $query = "
            SELECT
                u.id,
                TRIM(CONCAT(COALESCE(u.name, ''), ' ', COALESCE(u.last_name, ''))) AS name,
                u.email,
                u.photo,
                u.color,
                u.phone
            FROM {$this->bd}users u
            WHERE u.company_id = ? AND u.is_owner = 1 AND u.status = 'active'
            ORDER BY u.id ASC
            LIMIT 1
        ";

        $sql = $this->_Read($query, $array);
        return empty($sql) ? null : $sql[0];
    }

    // Cumpleaños del mes en curso, por dia. El mes lo pone MySQL con su reloj.
    function listBirthdaysByCompany($array) {
        $query = "
            SELECT
                TRIM(CONCAT(COALESCE(u.name, ''), ' ', COALESCE(u.last_name, ''))) AS name,
                u.photo,
                u.color,
                DAY(u.birth_date) AS day,
                (DAY(u.birth_date) = DAY(CURDATE())) AS today
            FROM {$this->bd}users u
            WHERE u.company_id = ?
              AND u.status = 'active'
              AND u.birth_date IS NOT NULL
              AND MONTH(u.birth_date) = MONTH(CURDATE())
            ORDER BY DAY(u.birth_date) ASC
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    // [subscription_id]. Lo que suma un plan Personalizado, al precio contratado.
    function getSubscriptionTotal($array) {
        $query = "SELECT SUM(price) AS total FROM {$this->bd}subscription_module WHERE subscription_id = ?";

        $sql = $this->_Read($query, $array);
        return empty($sql) || $sql[0]['total'] === null ? null : (float) $sql[0]['total'];
    }

    /*  EL NEGOCIO DE HOY (inicio del dueño). Sale de fayxzvov_pos, la base de
        Punto de venta (app/order/mdl/mdl-order.php), con sus mismas reglas:
        vendido = ventas y pedidos pendientes o pagados (2 y 3), en el dia en
        que se capturaron; cobrado = pagos vivos que entraron ese dia; un NULL
        en active cuenta como activo. Todo va por sucursal ACTIVA de la
        empresa: el dueño ve todas, no solo la de su sesion. */
    const POS = 'fayxzvov_pos.';

    const IN_COMPANY = "INNER JOIN branches b ON b.company_id = ? AND b.is_active = 1 AND b.id = ";

    function listBranchesByCompany($array) {
        $sql = $this->_Read("SELECT id, name FROM {$this->bd}branches WHERE company_id = ? AND is_active = 1 ORDER BY id", $array);
        return is_array($sql) ? $sql : [];
    }

    // [company_id, desde, hasta). Tickets y lo vendido, por sucursal.
    function listSalesByBranch($array) {
        $query = "
            SELECT s.branch_id, COUNT(*) AS tickets, IFNULL(SUM(s.total), 0) AS sold
            FROM " . self::POS . "sale s
            " . self::IN_COMPANY . "s.branch_id
            WHERE s.sale_status_id IN (2, 3)
              AND IFNULL(s.active, 1) = 1
              AND s.created_at >= ? AND s.created_at < ?
            GROUP BY s.branch_id
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    // [company_id, desde, hasta). Lo que entro a caja, por sucursal. Un pago
    // sin sucursal cuenta en la de su pedido.
    function listPaidByBranch($array) {
        $query = "
            SELECT b.id AS branch_id, IFNULL(SUM(p.amount), 0) AS paid
            FROM " . self::POS . "payment p
            LEFT JOIN " . self::POS . "sale s ON s.id = p.sale_id
            " . self::IN_COMPANY . "IFNULL(p.branch_id, s.branch_id)
            WHERE IFNULL(p.active, 1) = 1
              AND p.deleted_at IS NULL
              AND IFNULL(p.paid_at, p.created_at) >= ? AND IFNULL(p.paid_at, p.created_at) < ?
            GROUP BY b.id
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    /*  [company_id, desde, hasta] por fecha de ENTREGA. Pedidos del rango, los
        que faltan por entregar (todo lo que no esta entregado: sin entregar o
        en produccion) y, de esos, cuantos traen saldo y cuanto suman. */
    function listDeliveriesByBranch($array) {
        $query = "
            SELECT
                x.branch_id,
                COUNT(*)                                                  AS total,
                IFNULL(SUM(x.pending), 0)                                 AS pending,
                IFNULL(SUM(IF(x.pending = 1 AND x.total - x.paid > 0.004, 1, 0)), 0) AS due_orders,
                IFNULL(SUM(IF(x.pending = 1, GREATEST(x.total - x.paid, 0), 0)), 0)  AS due
            FROM (
                SELECT
                    s.branch_id,
                    s.total,
                    IF(IFNULL(s.delivery_status, 0) <> 1, 1, 0) AS pending,
                    (SELECT IFNULL(SUM(p.amount), 0)
                       FROM " . self::POS . "payment p
                      WHERE p.sale_id = s.id AND IFNULL(p.active, 1) = 1 AND p.deleted_at IS NULL) AS paid
                FROM " . self::POS . "sale s
                " . self::IN_COMPANY . "s.branch_id
                WHERE s.sale_type_id = 1
                  AND s.sale_status_id IN (2, 3)
                  AND IFNULL(s.active, 1) = 1
                  AND s.delivery_date BETWEEN ? AND ?
            ) x
            GROUP BY x.branch_id
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    // [company_id]. Desde que dia tiene turno abierto cada sucursal.
    function listOpenTurnsByBranch($array) {
        $query = "
            SELECT t.branch_id, MIN(DATE(IFNULL(t.opened_at, t.created_at))) AS since
            FROM " . self::POS . "turn t
            " . self::IN_COMPANY . "t.branch_id
            WHERE t.status = 'open' AND IFNULL(t.active, 1) = 1
            GROUP BY t.branch_id
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    // [company_id, desde, hasta). Dias con turnos y sin cierre del dia vigente.
    function listUnclosedDaysByBranch($array) {
        $query = "
            SELECT t.branch_id, COUNT(DISTINCT DATE(IFNULL(t.opened_at, t.created_at))) AS days
            FROM " . self::POS . "turn t
            " . self::IN_COMPANY . "t.branch_id
            WHERE IFNULL(t.active, 1) = 1
              AND IFNULL(t.opened_at, t.created_at) >= ? AND IFNULL(t.opened_at, t.created_at) < ?
              AND NOT EXISTS (
                    SELECT 1
                    FROM " . self::POS . "daily_closure d
                    WHERE d.branch_id = t.branch_id
                      AND DATE(d.closure_date) = DATE(IFNULL(t.opened_at, t.created_at))
                      AND d.reopened_at IS NULL
                      AND IFNULL(d.active, 1) = 1
              )
            GROUP BY t.branch_id
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    // [company_id, desde, hasta). Lo vendido por dia en toda la empresa (mismas reglas que listSalesByBranch).
    function listSalesByDay($array) {
        $query = "
            SELECT DATE(s.created_at) AS day, COUNT(*) AS tickets, IFNULL(SUM(s.total), 0) AS sold
            FROM " . self::POS . "sale s
            " . self::IN_COMPANY . "s.branch_id
            WHERE s.sale_status_id IN (2, 3)
              AND IFNULL(s.active, 1) = 1
              AND s.created_at >= ? AND s.created_at < ?
            GROUP BY DATE(s.created_at)
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    /*  [company_id, desde, hasta). Los productos del catalogo que mas dinero
        dejaron, con sus piezas. El importe es el de la linea: precio x
        cantidad menos su descuento (ctrl-ventas). El nombre, el de hoy.

        Quedan fuera los que no se repiten: un pastel a la medida es un
        producto propio de un solo pedido (is_custom = 1, nombrado por su
        cliente), igual que una linea sin producto. Y lo que el catalogo marca
        como servicio no es producto.

        Por importe y no por piezas: hay cargos que se capturan a $1 por la
        cantidad del cobro («Envio a Domicilio» x 150) y por piezas saldrian
        hasta arriba. */
    function listTopProducts($array) {
        $query = "
            SELECT
                MAX(p.name)                                                            AS name,
                IFNULL(SUM(d.quantity), 0)                                             AS qty,
                IFNULL(SUM(d.price * d.quantity - IFNULL(d.discount_amount, 0)), 0)    AS amount
            FROM " . self::POS . "detail_sale d
            INNER JOIN " . self::POS . "sale s ON s.id = d.sale_id
            " . self::IN_COMPANY . "s.branch_id
            INNER JOIN " . self::POS . "product p ON p.id = d.product_id
            WHERE s.sale_status_id IN (2, 3)
              AND IFNULL(s.active, 1) = 1
              AND IFNULL(d.active, 1) = 1
              AND IFNULL(p.is_custom, 0) = 0
              AND IFNULL(p.kind, 'product') <> 'service'
              AND s.created_at >= ? AND s.created_at < ?
            GROUP BY p.id
            ORDER BY amount DESC, qty DESC
            LIMIT 10
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    // [company_id, desde, hasta). Quien mas compro, por lo vendido.
    function listTopCustomers($array) {
        $query = "
            SELECT c.id, MAX(c.name) AS name, COUNT(*) AS orders, IFNULL(SUM(s.total), 0) AS total
            FROM " . self::POS . "sale s
            " . self::IN_COMPANY . "s.branch_id
            INNER JOIN " . self::POS . "customer c ON c.id = s.customer_id
            WHERE s.sale_status_id IN (2, 3)
              AND IFNULL(s.active, 1) = 1
              AND s.created_at >= ? AND s.created_at < ?
            GROUP BY c.id
            ORDER BY total DESC, orders DESC
            LIMIT 5
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    /*  [company_id, desde, hasta] por fecha de ENTREGA. Los pedidos que faltan
        por entregar (las mismas reglas que listDeliveriesByBranch), con lo que
        llevan pagado. */
    const PENDING_DELIVERY = "
        s.sale_type_id = 1
        AND s.sale_status_id IN (2, 3)
        AND IFNULL(s.active, 1) = 1
        AND IFNULL(s.delivery_status, 0) <> 1
        AND s.delivery_date BETWEEN ? AND ?
    ";

    function listUpcomingDeliveries($array) {
        $query = "
            SELECT
                s.folio,
                s.delivery_date,
                TIME_FORMAT(s.delivery_time, '%H:%i') AS delivery_time,
                s.total,
                b.name AS branch,
                IFNULL(c.name, '') AS customer,
                (SELECT IFNULL(SUM(p.amount), 0)
                   FROM " . self::POS . "payment p
                  WHERE p.sale_id = s.id AND IFNULL(p.active, 1) = 1 AND p.deleted_at IS NULL) AS paid
            FROM " . self::POS . "sale s
            " . self::IN_COMPANY . "s.branch_id
            LEFT JOIN " . self::POS . "customer c ON c.id = s.customer_id
            WHERE " . self::PENDING_DELIVERY . "
            ORDER BY s.delivery_date ASC, s.delivery_time IS NULL, s.delivery_time ASC, s.id ASC
            LIMIT 8
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    function countUpcomingDeliveries($array) {
        $query = "
            SELECT COUNT(*) AS total
            FROM " . self::POS . "sale s
            " . self::IN_COMPANY . "s.branch_id
            WHERE " . self::PENDING_DELIVERY;

        $sql = $this->_Read($query, $array);
        return empty($sql) ? 0 : (int) $sql[0]['total'];
    }

    // [desde, company_id]. Tarjetas de lealtad activas de la empresa y cuantas se dieron desde `desde`.
    function getLoyaltyCards($array) {
        $query = "
            SELECT COUNT(*) AS cards, IFNULL(SUM(c.created_at >= ?), 0) AS new_cards
            FROM " . self::POS . "card c
            " . self::IN_COMPANY . "c.branch_id
            WHERE IFNULL(c.active, 1) = 1
        ";

        $sql = $this->_Read($query, $array);
        return empty($sql) ? ['cards' => 0, 'new_cards' => 0] : $sql[0];
    }

    // [company_id, desde, hasta). Ventas vivas que se hicieron con tarjeta.
    function getLoyaltySales($array) {
        $query = "
            SELECT COUNT(*) AS sales, IFNULL(SUM(s.total), 0) AS sold
            FROM " . self::POS . "sale s
            " . self::IN_COMPANY . "s.branch_id
            WHERE s.card_id IS NOT NULL
              AND s.sale_status_id IN (2, 3)
              AND IFNULL(s.active, 1) = 1
              AND s.created_at >= ? AND s.created_at < ?
        ";

        $sql = $this->_Read($query, $array);
        return empty($sql) ? ['sales' => 0, 'sold' => 0] : $sql[0];
    }

    /*  ============================================== REPORTES (tarjeta reportes)

        Mismas reglas que listSalesByBranch (vendido = estado 2 y 3, active
        NULL cuenta como activo, por created_at). Todas reciben
        [company_id, desde, hasta, sucursal, sucursal]: sucursal 0 = todas las
        activas de la empresa.

        $bucket es la expresion SQL del periodo (dia, semana o mes): viene de
        HomeWidgets::BUCKETS, nunca del navegador. */
    const BRANCH_FILTER = "AND (? = 0 OR s.branch_id = ?)";

    // El margen de una linea: lo que se cobro menos lo que costo (product.cost x piezas).
    const LINE_AMOUNT = "(d.price * d.quantity - IFNULL(d.discount_amount, 0))";
    const LINE_MARGIN = "(d.price * d.quantity - IFNULL(d.discount_amount, 0) - IFNULL(p.cost, 0) * d.quantity)";

    // Ventas y facturacion por periodo.
    function listReportSales($array, $bucket) {
        $query = "
            SELECT {$bucket} AS bucket, COUNT(*) AS tickets, IFNULL(SUM(s.total), 0) AS sold
            FROM " . self::POS . "sale s
            " . self::IN_COMPANY . "s.branch_id
            WHERE s.sale_status_id IN (2, 3)
              AND IFNULL(s.active, 1) = 1
              AND s.created_at >= ? AND s.created_at < ?
              " . self::BRANCH_FILTER . "
            GROUP BY bucket
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    /*  El costo de lo vendido por periodo (product.cost x piezas de las lineas
        vivas). El margen del periodo es lo facturado menos esto: asi el
        descuento a toda la venta tambien le pega al margen. */
    function listReportCost($array, $bucket) {
        $query = "
            SELECT {$bucket} AS bucket, IFNULL(SUM(IFNULL(p.cost, 0) * d.quantity), 0) AS cost
            FROM " . self::POS . "detail_sale d
            INNER JOIN " . self::POS . "sale s ON s.id = d.sale_id
            " . self::IN_COMPANY . "s.branch_id
            LEFT JOIN " . self::POS . "product p ON p.id = d.product_id
            WHERE s.sale_status_id IN (2, 3)
              AND IFNULL(s.active, 1) = 1
              AND IFNULL(d.active, 1) = 1
              AND s.created_at >= ? AND s.created_at < ?
              " . self::BRANCH_FILTER . "
            GROUP BY bucket
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    /*  Los productos del periodo, por $order ('amount' o 'margin'). Fuera los
        personalizados (is_custom: un producto propio de un solo pedido,
        nombrado por su cliente), como en listTopProducts. Una linea sin
        producto no tiene a quien sumarse. */
    function listReportProducts($array, $order) {
        $order = $order === 'margin' ? 'margin' : 'amount';

        $query = "
            SELECT
                p.id,
                MAX(p.name)                             AS name,
                MAX(p.image)                            AS image,
                IFNULL(SUM(d.quantity), 0)              AS qty,
                IFNULL(SUM(" . self::LINE_AMOUNT . "), 0) AS amount,
                IFNULL(SUM(" . self::LINE_MARGIN . "), 0) AS margin
            FROM " . self::POS . "detail_sale d
            INNER JOIN " . self::POS . "sale s ON s.id = d.sale_id
            " . self::IN_COMPANY . "s.branch_id
            INNER JOIN " . self::POS . "product p ON p.id = d.product_id
            WHERE s.sale_status_id IN (2, 3)
              AND IFNULL(s.active, 1) = 1
              AND IFNULL(d.active, 1) = 1
              AND IFNULL(p.is_custom, 0) = 0
              AND s.created_at >= ? AND s.created_at < ?
              " . self::BRANCH_FILTER . "
            GROUP BY p.id
            ORDER BY {$order} DESC, qty DESC
            LIMIT 5
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    // Las ultimas ventas del periodo.
    function listReportLastSales($array) {
        $query = "
            SELECT s.id, s.folio, s.total, s.created_at, b.name AS branch
            FROM " . self::POS . "sale s
            " . self::IN_COMPANY . "s.branch_id
            WHERE s.sale_status_id IN (2, 3)
              AND IFNULL(s.active, 1) = 1
              AND s.created_at >= ? AND s.created_at < ?
              " . self::BRANCH_FILTER . "
            ORDER BY s.created_at DESC, s.id DESC
            LIMIT 4
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }

    // Las lineas vivas de esas ventas (sus ids ya salieron de listReportLastSales).
    function listReportSaleLines(array $saleIds) {
        $ids = array_values(array_filter(array_map('intval', $saleIds)));
        if (!$ids) return [];

        $query = "
            SELECT d.sale_id, COALESCE(NULLIF(TRIM(d.name), ''), p.name, 'Producto') AS name, IFNULL(p.image, '') AS image,
                   d.quantity, " . self::LINE_AMOUNT . " AS amount
            FROM " . self::POS . "detail_sale d
            LEFT JOIN " . self::POS . "product p ON p.id = d.product_id
            WHERE d.sale_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
              AND IFNULL(d.active, 1) = 1
            ORDER BY d.sale_id, d.id
        ";

        $sql = $this->_Read($query, $ids);
        return is_array($sql) ? $sql : [];
    }

    // [company_id]. Lo ultimo que paso con los pedidos y ventas de la empresa.
    function listActivityByCompany($array) {
        $query = "
            SELECT
                h.type,
                IFNULL(h.action, '') AS action,
                h.created_at,
                s.folio,
                b.name AS branch,
                TRIM(CONCAT_WS(' ', u.name, u.last_name)) AS user
            FROM " . self::POS . "history_log h
            INNER JOIN " . self::POS . "sale s ON s.id = h.sale_id
            " . self::IN_COMPANY . "s.branch_id
            LEFT JOIN {$this->bd}users u ON u.id = h.user_id
            WHERE IFNULL(h.active, 1) = 1
            ORDER BY h.id DESC
            LIMIT 6
        ";

        $sql = $this->_Read($query, $array);
        return is_array($sql) ? $sql : [];
    }
}
?>
