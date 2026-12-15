<?php
/*  Tarjetas de lealtad y puntos (V4 del plan de Ventas).

    Va aparte de mdl-order.php y de mdl-credito.php, que no se tocan.
    Lo usan lealtad/ctrl/ctrl-tarjetas, ctrl-ventas y ctrl-historial con `use LoyaltyCards;`,
    y lealtad/tarjeta.php (la tarjeta digital, SIN sesion: solo lee qDigitalCard,
    qCardTotals, qCardWallet y qCardMoves).

    Reglas que no se ven en el codigo de un vistazo:
      - card_type dice que da la tarjeta (descuento O puntos: uno solo, lo cuida
        ctrl-tarjetas) y de que color se dibuja; card es el plastico: un numero,
        un titular impreso y, si se quiere, un cliente dueño.
      - card_type.color solo lo lee la pagina Lealtad › Tarjetas (qCardTypes, qCardType y
        qCards). cardColumns() no lo trae: Vender e Historial no dependen de el.
      - card NO guarda saldo. Los puntos son dinero: se suman a customer.wallet
        (el monedero de V3) y se gastan pagando con «Monedero».
      - Cada abono de puntos deja una fila en receivable con kind = 'puntos' y la
        venta que los dio: con eso se sabe cuanto quitar si la venta se cancela.
        Las cuentas de credito solo leen 'cargo' y 'abono': no la ven.
      - Dan puntos los pagos con metodos que tienen earns_points = 1. El Monedero
        no da (seria ganar puntos con puntos) y lo que queda a credito tampoco.
      - Tarjetas y tipos son de toda la empresa, como los clientes: branch_id es
        la sucursal de alta y los filtros van con qSameCompany (mdl-order.php).
        Numero de tarjeta y nombre de tipo no se repiten dentro de la empresa.
      - Todo es protected: Permission::dispatch ejecuta cualquier metodo publico
        del ctrl que llegue en `opc`, y los de un trait cuentan como suyos.
      - Ningun nombre se repite con CreditLedger ni con TicketLink (ctrl-ventas y
        ctrl-historial usan los tres): dos traits en la misma clase no pueden
        traer el mismo metodo.
      - El resumen y la ficha solo leen: cuentan ventas vivas (pendientes o
        pagadas, no borradas) de toda la empresa.
      - Sellos (lealtad/docs/plan-sellos.html): un tipo con stamp_goal > 0 da
        sellos en lugar de descuento o puntos. Los sellos son de la TARJETA y
        viven en card_stamp (sello +n, canje -meta); los de hoy = la suma viva.
      - card.token es el enlace de la tarjeta digital (tarjeta.php?t=<token>).
        NULL = sin enlace. Cambiarlo deja sin efecto el anterior. El enlace abre
        solo si la tarjeta y su tipo estan activos.
      - Niveles VIP (12/12/2026): un tipo puede tener su propia escalera
        (card_level; mdl-lealtad-niveles.php). La tarjeta no cambia de tipo:
        card.card_level_id dice en que nivel va, y lo que da (descuento,
        puntos o regalo) y su color salen del nivel. cardColumns() ya lo
        resuelve: toda consulta que la use lleva cardLevelJoin().
      - Regalo de nivel: un nivel con gift_name da un regalo (card_level_gift:
        1 producto = cortesia, varios = kit) en lugar de descuento o puntos. La
        tarjeta lo gana UNA vez, la primera vez que queda en ese nivel (al
        subir, al darse de alta o al cambiarle el tipo): card_gift 'pending'
        con lo que traia (card_gift_item). Se canjea en Vender: sus productos
        entran a la venta con 100 % de descuento y salen del almacen; el regalo
        queda 'redeemed' con su venta. Cancelar la venta lo regresa a 'pending'.
      - Diseño (13/12/2026): el tipo dice cómo se ve su tarjeta (lookColumns:
        sólido, degradado o imagen; horizontal o vertical; fondo y logo
        subidos). Va en toda consulta que dibuja una tarjeta; loyaltyLook()
        lo deja listo para la pantalla. */
trait LoyaltyCards {

    // -- Tipos de tarjeta --

    /*  Tipos de la empresa con cuantas tarjetas activas tiene cada uno (cards) y
        cuantas tuvo alguna vez, activas o no (cards_ever: 0 = nunca se uso y se
        puede borrar). $active null = todos. */
    protected function qCardTypes($branchId, $active = null) {
        $where = '';
        $data  = [$branchId];

        if ($active !== null) {
            $where  = 'AND IFNULL(t.active, 1) = ?';
            $data[] = $active;
        }

        return $this->qRows("
            SELECT
                t.id,
                t.name,
                IFNULL(t.discount_percent, 0)  AS discount_percent,
                IFNULL(t.points_percent, 0)    AS points_percent,
                {$this->stampColumns('t')},
                {$this->lookColumns('t')},
                IFNULL(t.color, '')            AS color,
                IFNULL(t.active, 1)            AS active,
                IFNULL(t.level_metric, 'sales') AS level_metric,
                {$this->typeLevelsSql('t')}    AS levels,
                (
                    SELECT COUNT(*)
                    FROM {$this->crm}card c
                    WHERE c.card_type_id = t.id
                        AND IFNULL(c.active, 1) = 1
                ) AS cards,
                (
                    SELECT COUNT(*)
                    FROM {$this->crm}card c
                    WHERE c.card_type_id = t.id
                ) AS cards_ever
            FROM {$this->crm}card_type t
            WHERE {$this->qSameCompany('t.branch_id')}
                {$where}
            ORDER BY t.name, t.id
        ", $data);
    }

    // Cuantas tarjetas tiene o tuvo el tipo, activas o no.
    protected function qCardTypeCardsEver($id) {
        $row = $this->qRow("SELECT COUNT(*) AS total FROM {$this->crm}card WHERE card_type_id = ?", [$id]);

        return $row ? (int) $row['total'] : 0;
    }

    /*  Borra un tipo que nunca tuvo tarjetas, con sus niveles y los productos de
        sus regalos. Lo llama deleteCardType, ya validado y en transaccion. Si
        entre tanto le dieron una tarjeta, la llave foranea de card frena el
        borrado y la transaccion se revierte. Devuelve true o el aviso del CRUD. */
    protected function qDeleteCardType($id) {
        $steps = [
            "DELETE g FROM {$this->crm}card_level_gift g
                INNER JOIN {$this->crm}card_level l ON l.id = g.card_level_id
                WHERE l.card_type_id = ?",
            "DELETE FROM {$this->crm}card_level WHERE card_type_id = ?",
            "DELETE FROM {$this->crm}card_type WHERE id = ?"
        ];

        foreach ($steps as $sql) {
            $done = $this->_CUD($sql, [$id]);

            if ($done !== true) return $done;
        }

        return true;
    }

    // Un tipo de la empresa. Null si es de otra.
    protected function qCardType($id, $branchId) {
        return $this->qRow("
            SELECT
                id,
                name,
                IFNULL(discount_percent, 0)  AS discount_percent,
                IFNULL(points_percent, 0)    AS points_percent,
                {$this->stampColumns('card_type')},
                {$this->lookColumns('card_type')},
                IFNULL(color, '')            AS color,
                IFNULL(active, 1)            AS active,
                IFNULL(level_metric, 'sales') AS level_metric,
                {$this->typeLevelsSql($this->crm . 'card_type')} AS levels
            FROM {$this->crm}card_type
            WHERE id = ?
                AND {$this->qSameCompany('branch_id')}
            LIMIT 1
        ", [$id, $branchId]);
    }

    // Otro tipo de la empresa con ese nombre, activo o no.
    protected function qCardTypeNameTaken($branchId, $name, $exceptId) {
        return $this->qRow("
            SELECT id, name
            FROM {$this->crm}card_type
            WHERE {$this->qSameCompany('branch_id')}
                AND id <> ?
                AND name = ?
            ORDER BY id
            LIMIT 1
        ", [$branchId, $exceptId, $name]);
    }

    protected function qCreateCardType($array) {
        return $this->qInsertInto('card_type', $array);
    }

    protected function qUpdateCardType($array) {
        return $this->qUpdateIn('card_type', $array);
    }

    // -- Tipos de tarjeta (los moldes de Lealtad › Tipos de tarjeta; 2026-12-13_lealtad-tipos.sql) --

    /*  Los tipos de la empresa (card_template): con qué nace una tarjeta nueva
        (kind discount | points | stamps | levels, el % con que arranca y su
        color). No los usa ninguna tarjeta: borrarlos no toca nada más.
        Los activos primero, en el orden en que se crearon. $active null = todos. */
    protected function qCardTemplates($branchId, $active = null) {
        $where = '';
        $data  = [$branchId];

        if ($active !== null) {
            $where  = 'AND t.active = ?';
            $data[] = $active;
        }

        return $this->qRows("
            SELECT t.id, t.name, t.kind, IFNULL(t.percent, 0) AS percent, t.color, t.active
            FROM {$this->crm}card_template t
            WHERE {$this->qSameCompany('t.branch_id')}
                {$where}
            ORDER BY t.active DESC, t.id
        ", $data);
    }

    // Un tipo de la empresa. Null si es de otra.
    protected function qCardTemplate($id, $branchId) {
        return $this->qRow("
            SELECT id, name, kind, IFNULL(percent, 0) AS percent, color, active
            FROM {$this->crm}card_template
            WHERE id = ?
                AND {$this->qSameCompany('branch_id')}
            LIMIT 1
        ", [$id, $branchId]);
    }

    // Otro tipo de la empresa con ese nombre, activo o no.
    protected function qCardTemplateNameTaken($branchId, $name, $exceptId) {
        return $this->qRow("
            SELECT id, name
            FROM {$this->crm}card_template
            WHERE {$this->qSameCompany('branch_id')}
                AND id <> ?
                AND name = ?
            LIMIT 1
        ", [$branchId, $exceptId, $name]);
    }

    protected function qCreateCardTemplate($array) {
        return $this->qInsertInto('card_template', $array);
    }

    protected function qUpdateCardTemplate($array) {
        return $this->qUpdateIn('card_template', $array);
    }

    protected function qDeleteCardTemplate($id) {
        return $this->_CUD("DELETE FROM {$this->crm}card_template WHERE id = ?", [$id]);
    }

    // -- Tarjetas --

    /*  Los sellos del tipo (alias de la tabla card_type). stamp_goal > 0 = tipo de
        sellos: 1 sello por cada stamp_amount pagados; con stamp_goal, el premio
        reward_name, que descuenta hasta reward_value. stamp_icon: el icono de
        Lucide del sello ('' = circulo liso). */
    protected function stampColumns($alias) {
        return "IFNULL({$alias}.stamp_amount, 0)   AS stamp_amount,
                IFNULL({$alias}.stamp_goal, 0)     AS stamp_goal,
                IFNULL({$alias}.reward_name, '')   AS reward_name,
                IFNULL({$alias}.reward_value, 0)   AS reward_value,
                IFNULL({$alias}.stamp_icon, '')    AS stamp_icon";
    }

    /*  Cómo se ve el tipo (alias de card_type; 2026-12-13_tarjeta-diseno.sql):
        design solid | gradient | image, orientation horizontal | vertical,
        face full | formal (formal: solo la marca y el número), scan_code
        qr | barcode | both (el código de la tarjeta digital;
        2026-12-13_registro-discreto.sql) y los archivos de su fondo, su logo
        y su encabezado (la franja de arriba de la página del cliente) en
        pro/uploads/lealtad/ ('' = sin él). Lo vuelve datos para la pantalla
        loyaltyLook(). */
    protected function lookColumns($alias) {
        return "IFNULL({$alias}.design, 'solid')            AS design,
                IFNULL({$alias}.orientation, 'horizontal')  AS orientation,
                IFNULL({$alias}.face, 'full')               AS face,
                IFNULL({$alias}.scan_code, 'qr')            AS scan_code,
                IFNULL({$alias}.bg_image, '')               AS bg_image,
                IFNULL({$alias}.logo_image, '')             AS logo_image,
                IFNULL({$alias}.header_image, '')           AS header_image";
    }

    /*  El diseño de una fila que trae lookColumns(), listo para dibujar:
        design, orientation y las direcciones de bg, logo y header ('' = sin él).
        Una «imagen» sin archivo se dibuja sólida. $levels: cuántas carpetas
        hay del script que corre (SCRIPT_NAME) a pro/ (4 desde un ctrl,
        3 desde lealtad/tarjeta.php o registro.php). */
    protected function loyaltyLook($row, $levels = 4) {
        $design = in_array($row['design'] ?? '', ['solid', 'gradient', 'image'], true) ? $row['design'] : 'solid';
        $bg     = $this->loyaltyImageUrl($row['bg_image'] ?? '', $levels);

        return [
            'design'      => $design === 'image' && $bg === '' ? 'solid' : $design,
            'orientation' => ($row['orientation'] ?? '') === 'vertical' ? 'vertical' : 'horizontal',
            'face'        => ($row['face'] ?? '') === 'formal' ? 'formal' : 'full',
            'code'        => in_array($row['scan_code'] ?? '', ['barcode', 'both'], true) ? $row['scan_code'] : 'qr',
            'bg'          => $bg,
            'logo'        => $this->loyaltyImageUrl($row['logo_image'] ?? '', $levels),
            'header'      => $this->loyaltyImageUrl($row['header_image'] ?? '', $levels)
        ];
    }

    // La dirección de un archivo de pro/uploads/lealtad/ («/huubie/pro/uploads/lealtad/t3-bg-….webp»). basename(): solo de esa carpeta.
    protected function loyaltyImageUrl($name, $levels = 4) {
        $name = basename(trim((string) $name));

        if ($name === '') return '';

        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '', $levels)), '/');

        return $base . '/uploads/lealtad/' . rawurlencode($name);
    }

    // Cuantos niveles activos tiene el tipo $ref (alias o tabla de card_type). 0 = no tiene escalera.
    protected function typeLevelsSql($ref) {
        return "(SELECT COUNT(*) FROM {$this->crm}card_level lv0 WHERE lv0.card_type_id = {$ref}.id AND lv0.active = 1)";
    }

    // El nivel de la tarjeta (alias lv) que lee cardColumns(): va en cada consulta que la use.
    protected function cardLevelJoin() {
        return "LEFT JOIN {$this->crm}card_level lv ON lv.id = c.card_level_id AND lv.card_type_id = c.card_type_id AND lv.active = 1";
    }

    /*  Columnas de una tarjeta con su tipo, su nivel y su dueño. owner_id solo si el dueño sigue activo y es de la misma empresa.
        Con nivel (lv), lo que da sale del nivel: su descuento, sus puntos o su regalo. level: su nombre ('' = sin nivel). */
    protected function cardColumns() {
        return "
                c.id,
                c.number,
                IFNULL(c.holder, '')           AS holder,
                IFNULL(c.active, 1)            AS active,
                c.card_type_id,
                c.customer_id,
                IFNULL(t.name, '')             AS type,
                IF(lv.id IS NULL, NULL, c.card_level_id) AS card_level_id,
                IFNULL(lv.name, '')            AS level,
                IFNULL(lv.color, '')           AS level_color,
                IF(lv.id IS NULL, IFNULL(t.discount_percent, 0), lv.discount_percent) AS discount_percent,
                IF(lv.id IS NULL, IFNULL(t.points_percent, 0), lv.points_percent)     AS points_percent,
                {$this->stampColumns('t')},
                {$this->lookColumns('t')},
                IFNULL(lv.gift_name, '')       AS gift_name,
                IF(t.id IS NULL, 0, IFNULL(t.active, 1)) AS type_active,
                IFNULL(cu.name, '')            AS customer,
                IFNULL(cu.phone, '')           AS customer_phone,
                IF(cu.id IS NOT NULL AND IFNULL(cu.active, 1) = 1 AND EXISTS (
                    SELECT 1
                    FROM {$this->bd}branches ob
                    INNER JOIN {$this->bd}branches cb ON cb.company_id = ob.company_id
                    WHERE ob.id = cu.branch_id
                        AND cb.id = c.branch_id
                ), cu.id, NULL) AS owner_id";
    }

    /*  Tarjetas de la empresa con el color de su tipo, sus ventas vivas (cuantas y la
        ultima) y el monedero de hoy del cliente. $active y $typeId null = sin filtro. */
    protected function qCards($branchId, $active = null, $typeId = null) {
        $where = '';
        $data  = [$branchId];

        if ($active !== null) {
            $where .= ' AND IFNULL(c.active, 1) = ?';
            $data[] = $active;
        }

        if ($typeId !== null) {
            $where .= ' AND c.card_type_id = ?';
            $data[] = $typeId;
        }

        return $this->qRows("
            SELECT
                {$this->cardColumns()},
                IFNULL(NULLIF(lv.color, ''), IFNULL(t.color, '')) AS type_color,
                IFNULL(cu.wallet, 0)           AS wallet,
                (
                    SELECT IFNULL(SUM(cs.qty), 0)
                    FROM {$this->crm}card_stamp cs
                    WHERE cs.card_id = c.id
                        AND cs.active = 1
                        AND cs.deleted_at IS NULL
                ) AS stamps,
                (
                    SELECT COUNT(*)
                    FROM {$this->pos}sale s
                    WHERE s.card_id = c.id
                        AND {$this->qLiveSaleSql('s')}
                ) AS sales,
                (
                    SELECT MAX(s.created_at)
                    FROM {$this->pos}sale s
                    WHERE s.card_id = c.id
                        AND {$this->qLiveSaleSql('s')}
                ) AS last_sale
            FROM {$this->crm}card c
            LEFT JOIN {$this->crm}card_type t  ON t.id  = c.card_type_id
            {$this->cardLevelJoin()}
            LEFT JOIN {$this->pos}customer cu  ON cu.id = c.customer_id
            WHERE {$this->qSameCompany('c.branch_id')}
                {$where}
            ORDER BY c.number, c.id
        ", $data);
    }

    // Una tarjeta de la empresa, activa o no. Null si es de otra.
    protected function qCard($id, $branchId) {
        return $this->qRow("
            SELECT
                {$this->cardColumns()}
            FROM {$this->crm}card c
            LEFT JOIN {$this->crm}card_type t  ON t.id  = c.card_type_id
            {$this->cardLevelJoin()}
            LEFT JOIN {$this->pos}customer cu  ON cu.id = c.customer_id
            WHERE c.id = ?
                AND {$this->qSameCompany('c.branch_id')}
            LIMIT 1
        ", [$id, $branchId]);
    }

    // Otra tarjeta de la empresa con ese numero, activa o no. La columna no distingue mayusculas.
    protected function qCardNumberTaken($branchId, $number, $exceptId) {
        return $this->qRow("
            SELECT id, number
            FROM {$this->crm}card
            WHERE {$this->qSameCompany('branch_id')}
                AND id <> ?
                AND number = ?
            ORDER BY id
            LIMIT 1
        ", [$branchId, $exceptId, $number]);
    }

    // La tarjeta que se puede usar al vender: activa y con su tipo activo. Se busca por numero.
    protected function qCardByNumber($branchId, $number) {
        return $this->qRow("
            SELECT
                {$this->cardColumns()}
            FROM {$this->crm}card c
            INNER JOIN {$this->crm}card_type t ON t.id  = c.card_type_id AND IFNULL(t.active, 1) = 1
            {$this->cardLevelJoin()}
            LEFT JOIN {$this->pos}customer cu  ON cu.id = c.customer_id
            WHERE {$this->qSameCompany('c.branch_id')}
                AND c.number = ?
                AND IFNULL(c.active, 1) = 1
            ORDER BY c.id
            LIMIT 1
        ", [$branchId, $number]);
    }

    // La misma, por id: es la que valida addSale. El color (el de su nivel, si tiene) es para la tarjeta chica de «Venta cobrada».
    protected function qSaleCard($id, $branchId) {
        return $this->qRow("
            SELECT
                {$this->cardColumns()},
                IFNULL(NULLIF(lv.color, ''), IFNULL(t.color, '')) AS color
            FROM {$this->crm}card c
            INNER JOIN {$this->crm}card_type t ON t.id  = c.card_type_id AND IFNULL(t.active, 1) = 1
            {$this->cardLevelJoin()}
            LEFT JOIN {$this->pos}customer cu  ON cu.id = c.customer_id
            WHERE c.id = ?
                AND {$this->qSameCompany('c.branch_id')}
                AND IFNULL(c.active, 1) = 1
            LIMIT 1
        ", [$id, $branchId]);
    }

    protected function qCreateCard($array) {
        return $this->qInsertInto('card', $array);
    }

    protected function qUpdateCard($array) {
        return $this->qUpdateIn('card', $array);
    }

    // -- Lotes para imprenta (card_batch; 2026-12-13_registro-discreto.sql) --

    /*  Los lotes de una tarjeta de la empresa, el más nuevo primero: cuántas
        trae y cuántas ya se entregaron (activas o con cliente). */
    protected function qCardBatches($typeId, $branchId) {
        return $this->qRows("
            SELECT
                b.id,
                b.qty,
                b.created_at,
                IFNULL(br.name, '') AS branch,
                (SELECT COUNT(*) FROM {$this->crm}card c WHERE c.batch_id = b.id AND (IFNULL(c.active, 1) = 1 OR c.customer_id IS NOT NULL)) AS delivered
            FROM {$this->crm}card_batch b
            LEFT JOIN {$this->bd}branches br ON br.id = b.branch_id
            WHERE b.card_type_id = ?
                AND {$this->qSameCompany('b.branch_id')}
            ORDER BY b.id DESC
        ", [$typeId, $branchId]);
    }

    protected function qCardBatch($id, $branchId) {
        return $this->qRow("
            SELECT b.id, b.qty, b.card_type_id, b.created_at
            FROM {$this->crm}card_batch b
            WHERE b.id = ?
                AND {$this->qSameCompany('b.branch_id')}
            LIMIT 1
        ", [$id, $branchId]);
    }

    protected function qCreateCardBatch($array) {
        return $this->qInsertInto('card_batch', $array);
    }

    // Las tarjetas de un lote, en el orden en que se imprimen (por número).
    protected function qBatchCards($batchId) {
        return $this->qRows("
            SELECT c.id, c.number, IFNULL(c.token, '') AS token, IFNULL(c.active, 1) AS active, c.customer_id
            FROM {$this->crm}card c
            WHERE c.batch_id = ?
            ORDER BY c.number
        ", [$batchId]);
    }

    /*  Una tarjeta de lote de la empresa por su número (la lee el lector al
        entregarla), con su tipo. Null si no es de un lote. */
    protected function qBatchCardByNumber($number, $branchId) {
        return $this->qRow("
            SELECT c.id, c.number, IFNULL(c.active, 1) AS active, c.customer_id, c.card_type_id, IFNULL(t.name, '') AS type, IFNULL(t.active, 1) AS type_active
            FROM {$this->crm}card c
            LEFT JOIN {$this->crm}card_type t ON t.id = c.card_type_id
            WHERE c.number = ?
                AND c.batch_id IS NOT NULL
                AND {$this->qSameCompany('c.branch_id')}
            LIMIT 1
        ", [$number, $branchId]);
    }

    /*  Lo que la pantalla de Vender necesita de una tarjeta. customer_id null = sin dueño (o su dueño ya no vende aqui).
        Sellos: stamps = los de hoy (nunca menos de 0) y rewards = premios completos que puede canjear.
        gift: el regalo de nivel por canjear (el mas viejo) con sus productos; null = ninguno.
        type lleva el nivel («VIP · Oro»): Vender lo muestra tal cual. */
    protected function cardBrief($card) {
        $owner = $card['owner_id'] !== null ? (int) $card['owner_id'] : null;
        $goal  = (int) $card['stamp_goal'];
        $have  = $goal > 0 ? max($this->qCardStamps((int) $card['id']), 0) : 0;
        $gift  = $this->qCardGiftPending((int) $card['id']);
        $level = trim((string) ($card['level'] ?? ''));

        return [
            'id'               => (int) $card['id'],
            'number'           => (string) $card['number'],
            'holder'           => (string) $card['holder'],
            'type'             => $level !== '' ? $card['type'] . ' · ' . $level : (string) $card['type'],
            'level'            => $level,
            'discount_percent' => round((float) $card['discount_percent'], 2),
            'points_percent'   => round((float) $card['points_percent'], 2),
            'stamp_goal'       => $goal,
            'stamp_amount'     => round((float) $card['stamp_amount'], 2),
            'reward_name'      => (string) $card['reward_name'],
            'reward_value'     => round((float) $card['reward_value'], 2),
            'stamps'           => $have,
            'rewards'          => $goal > 0 ? intdiv($have, $goal) : 0,
            'gift'             => $gift ? $this->giftBrief($gift) : null,
            'customer_id'      => $owner,
            'customer'         => $owner ? (string) $card['customer'] : ''
        ];
    }

    // Un regalo por canjear como lo usa Vender: id, nombre, productos y el texto «1 Pastel chico · 2 Café».
    protected function giftBrief(array $gift) {
        return [
            'id'    => (int) $gift['id'],
            'name'  => (string) $gift['name'],
            'items' => array_map(fn ($i) => ['product_id' => (int) $i['product_id'], 'name' => (string) $i['name'], 'qty' => (int) $i['qty']], $gift['items']),
            'text'  => $this->giftItemsText($gift['items'])
        ];
    }

    // -- Regalos de nivel (niveles VIP) --

    // Los productos del regalo de unos niveles, con su nombre y precio de hoy. Sin ids = [].
    protected function qLevelGiftItems(array $levelIds) {
        if (!$levelIds) return [];

        return $this->qRows("
            SELECT
                g.card_level_id,
                g.product_id,
                g.qty,
                IFNULL(p.name, '')   AS name,
                IFNULL(p.price, 0)   AS price
            FROM {$this->crm}card_level_gift g
            LEFT JOIN {$this->pos}product p ON p.id = g.product_id
            WHERE g.card_level_id IN ({$this->qIn($levelIds)})
            ORDER BY g.card_level_id, g.id
        ", array_values(array_map('intval', $levelIds)));
    }

    // Cambia los productos del regalo de un nivel por $items ([{product_id, qty}]; [] = sin regalo). Dentro de transaction().
    protected function qSaveLevelGift($levelId, array $items) {
        $this->must($this->_CUD("DELETE FROM {$this->crm}card_level_gift WHERE card_level_id = ?", [$levelId]), 'productos del regalo');

        foreach ($items as $item) {
            $this->must($this->_CUD(
                "INSERT INTO {$this->crm}card_level_gift (card_level_id, product_id, qty, created_at) VALUES (?, ?, ?, ?)",
                [$levelId, (int) $item['product_id'], (int) $item['qty'], date('Y-m-d H:i:s')]
            ), 'productos del regalo');
        }
    }

    /*  Le da a la tarjeta el regalo de un nivel: solo si el nivel esta activo,
        trae regalo con productos y la tarjeta no lo habia ganado antes (uno por
        tarjeta y nivel, aunque baje y vuelva a subir). Guarda lo que traia el
        regalo ese dia. Dentro de transaction(), con la tarjeta ya apartada.
        Devuelve el id del regalo nuevo o 0. */
    protected function loyaltyGrantGift($cardId, $levelId) {
        $level = $this->qRow("SELECT id, IFNULL(gift_name, '') AS gift_name FROM {$this->crm}card_level WHERE id = ? AND active = 1 LIMIT 1", [$levelId]);

        if (!$level || trim((string) $level['gift_name']) === '') return 0;

        $items = array_values(array_filter($this->qLevelGiftItems([(int) $levelId]), fn ($i) => (int) $i['qty'] > 0));

        if (!$items) return 0;

        if ($this->qCount("SELECT COUNT(*) FROM {$this->crm}card_gift WHERE card_id = ? AND card_level_id = ?", [$cardId, $levelId]) > 0) return 0;

        $this->must($this->_CUD(
            "INSERT INTO {$this->crm}card_gift (card_id, card_level_id, name, status, created_at) VALUES (?, ?, ?, 'pending', ?)",
            [$cardId, $levelId, trim((string) $level['gift_name']), date('Y-m-d H:i:s')]
        ), 'regalo de nivel');

        $giftId = $this->qLastInsertId();

        if ($giftId <= 0) throw new RuntimeException('regalo de nivel: sin id');

        foreach ($items as $item) {
            $this->must($this->_CUD(
                "INSERT INTO {$this->crm}card_gift_item (card_gift_id, product_id, name, qty) VALUES (?, ?, ?, ?)",
                [$giftId, (int) $item['product_id'], trim((string) $item['name']) !== '' ? trim((string) $item['name']) : 'Producto', (int) $item['qty']]
            ), 'regalo de nivel');
        }

        return $giftId;
    }

    // El regalo por canjear de una tarjeta (el mas viejo) con sus productos. null = no tiene.
    protected function qCardGiftPending($cardId) {
        $gift = $this->qRow("
            SELECT id, card_level_id, name, created_at
            FROM {$this->crm}card_gift
            WHERE card_id = ? AND status = 'pending'
            ORDER BY id
            LIMIT 1
        ", [$cardId]);

        if (!$gift) return null;

        $gift['items'] = $this->qGiftItems((int) $gift['id']);

        return $gift;
    }

    // Lo que traia un regalo cuando se gano.
    protected function qGiftItems($giftId) {
        return $this->qRows("SELECT product_id, name, qty FROM {$this->crm}card_gift_item WHERE card_gift_id = ? ORDER BY id", [$giftId]);
    }

    // Dentro de transaction(): el regalo apartado hasta el commit. Dos cajas no canjean el mismo.
    protected function qLockGift($giftId) {
        return $this->qRow("SELECT id, card_id, status, name FROM {$this->crm}card_gift WHERE id = ? LIMIT 1 FOR UPDATE", [$giftId]);
    }

    protected function qRedeemGift($giftId, $saleId, $userId) {
        return $this->_CUD("
            UPDATE {$this->crm}card_gift
            SET status = 'redeemed', sale_id = ?, redeemed_at = ?, redeemed_user_id = ?
            WHERE id = ? AND status = 'pending'
        ", [$saleId, date('Y-m-d H:i:s'), $userId ?: null, $giftId]);
    }

    // El regalo que se canjeo en una venta. null = ninguno.
    protected function qSaleGift($saleId) {
        return $this->qRow("SELECT id, name FROM {$this->crm}card_gift WHERE sale_id = ? AND status = 'redeemed' LIMIT 1", [$saleId]);
    }

    // Al cancelar la venta: su regalo vuelve a estar por canjear.
    protected function qRestoreSaleGift($saleId) {
        return $this->_CUD("
            UPDATE {$this->crm}card_gift
            SET status = 'pending', sale_id = NULL, redeemed_at = NULL, redeemed_user_id = NULL
            WHERE sale_id = ? AND status = 'redeemed'
        ", [$saleId]);
    }

    // Los regalos de una tarjeta, el mas nuevo primero, con sus productos: para la ficha y la tarjeta digital.
    protected function qCardGifts($cardId) {
        $rows = $this->qRows("
            SELECT g.id, g.name, g.status, g.sale_id, g.redeemed_at, g.created_at, IFNULL(l.name, '') AS level
            FROM {$this->crm}card_gift g
            LEFT JOIN {$this->crm}card_level l ON l.id = g.card_level_id
            WHERE g.card_id = ?
            ORDER BY g.id DESC
        ", [$cardId]);

        foreach ($rows as $i => $row) $rows[$i]['items'] = $this->qGiftItems((int) $row['id']);

        return $rows;
    }

    // Por tipo: cuantos regalos de sus niveles se han dado y cuantos se canjearon (la galeria de tipos).
    protected function qTypeGiftCounts($branchId) {
        return $this->qRows("
            SELECT
                l.card_type_id,
                COUNT(*)                                AS given,
                IFNULL(SUM(g.status = 'redeemed'), 0)   AS redeemed
            FROM {$this->crm}card_gift g
            INNER JOIN {$this->crm}card_level l ON l.id = g.card_level_id
            INNER JOIN {$this->crm}card c       ON c.id = g.card_id
            WHERE {$this->qSameCompany('c.branch_id')}
            GROUP BY l.card_type_id
        ", [$branchId]);
    }

    // «1 Pastel chico · 2 Café americano».
    protected function giftItemsText(array $items) {
        return implode(' · ', array_map(fn ($i) => (int) $i['qty'] . ' ' . trim((string) $i['name']), $items));
    }

    // -- Sellos --

    /*  Los sellos de hoy de una tarjeta: la suma de sus movimientos vivos. Puede
        quedar debajo de 0 si se cancelo una venta cuyos sellos ya se canjearon;
        quien la muestra usa max(…, 0). */
    protected function qCardStamps($cardId) {
        return $this->qCount("
            SELECT IFNULL(SUM(qty), 0)
            FROM {$this->crm}card_stamp
            WHERE card_id = ? AND active = 1 AND deleted_at IS NULL
        ", [$cardId]);
    }

    // Dentro de transaction(): aparta la tarjeta hasta el commit. Dos cobros con el mismo premio se forman.
    protected function qLockCard($cardId) {
        return $this->qRow("SELECT id FROM {$this->crm}card WHERE id = ? LIMIT 1 FOR UPDATE", [$cardId]);
    }

    protected function qCreateStamp($array) {
        return $this->qInsertInto('card_stamp', $array);
    }

    // Los movimientos vivos de sellos de una venta: lo que se deshace al cancelarla.
    protected function qSaleStamps($saleId) {
        return $this->qRows("
            SELECT id, card_id, kind, qty, amount
            FROM {$this->crm}card_stamp
            WHERE sale_id = ? AND active = 1 AND deleted_at IS NULL
            ORDER BY id
        ", [$saleId]);
    }

    // Para la ficha y la tarjeta digital: sellos ganados, premios canjeados y lo que descontaron (solo movimientos vivos).
    protected function qCardStampTotals($cardId) {
        return $this->qRow("
            SELECT
                IFNULL(SUM(IF(kind = 'sello', qty, 0)), 0)     AS earned,
                IFNULL(SUM(kind = 'canje'), 0)                 AS rewards,
                IFNULL(SUM(IF(kind = 'canje', amount, 0)), 0)  AS saved
            FROM {$this->crm}card_stamp
            WHERE card_id = ? AND active = 1 AND deleted_at IS NULL
        ", [$cardId]);
    }

    // Anula los sellos de una venta (borrado logico): los que dio se quitan y los que canjeo regresan.
    protected function voidSaleStamps($saleId, $what) {
        $this->must($this->qUpdateIn('card_stamp', [
            'values' => ['active', 'deleted_at = NOW()', 'deleted_user_id'],
            'where'  => ['sale_id', 'active'],
            'data'   => [0, $this->userId() ?: null, $saleId, 1]
        ]), $what);
    }

    /*  Los sellos que da una venta: 1 por cada $amount de lo pagado con metodos
        que dan puntos (el monedero y lo que queda a credito no cuentan), sin pasar
        del total. Los pesos que no completan un sello no se guardan. */
    protected function stampsOf(array $rows, $total, $amount, array $earning) {
        $amount = (float) $amount;

        if ($amount <= 0) return 0;

        $base = 0;

        foreach ($rows as $row) {
            if (in_array((int) $row['method_id'], $earning, true)) $base += (float) $row['amount'];
        }

        $base = min(round($base, 2), round((float) $total, 2));

        return $base > 0 ? (int) floor(($base + 0.0001) / $amount) : 0;
    }

    // -- Puntos --

    // Ids de los metodos de pago que ve la sucursal (base de la empresa + sus terminales) que dan puntos.
    protected function qEarningMethodIds($branchId) {
        $rows = $this->qRows("
            SELECT pm.id
            FROM {$this->pos}payment_method pm
            INNER JOIN {$this->bd}branches sb ON sb.id = ?
            WHERE (pm.branch_id = sb.id OR (pm.branch_id IS NULL AND (pm.company_id = sb.company_id OR pm.company_id IS NULL)))
                AND IFNULL(pm.earns_points, 0) = 1
                AND IFNULL(pm.active, 1) = 1
        ", [$branchId]);

        return array_map(fn ($row) => (int) $row['id'], $rows);
    }

    /*  Los puntos de una venta, en dinero. $rows: [{method_id, amount}] ya cobrados.
        La base es lo pagado con metodos que dan puntos, sin pasar del total:
        asi la propina no cuenta. */
    protected function pointsOf(array $rows, $total, $percent, array $earning) {
        $percent = (float) $percent;

        if ($percent <= 0) return 0.0;

        $base = 0;

        foreach ($rows as $row) {
            if (in_array((int) $row['method_id'], $earning, true)) $base += (float) $row['amount'];
        }

        $base = min(round($base, 2), round((float) $total, 2));

        return $base > 0 ? round($base * $percent / 100, 2) : 0.0;
    }

    // Los puntos vivos que dio una venta. Null = no dio.
    protected function qSalePoints($saleId) {
        return $this->qRow("
            SELECT id, amount, customer_id
            FROM {$this->pos}receivable
            WHERE sale_id = ?
                AND kind = 'puntos'
                AND IFNULL(active, 1) = 1
                AND deleted_at IS NULL
            ORDER BY id
            LIMIT 1
        ", [$saleId]);
    }

    // Deja constancia de los puntos abonados. El monedero lo mueve quien llama.
    protected function savePoints($saleId, $customerId, $turnId, $amount, $description) {
        $this->must($this->qInsertInto('receivable', [
            'values' => ['kind', 'description', 'amount', 'branch_id', 'user_id', 'customer_id', 'sale_id', 'turn_id', 'active'],
            'data'   => ['puntos', $description, round((float) $amount, 2), $this->branchId(), $this->userId() ?: null, $customerId, $saleId, $turnId, 1]
        ]), 'points');
    }

    // Anula el registro de puntos (borrado logico).
    protected function voidPoints($id, $what) {
        $this->must($this->qUpdateIn('receivable', [
            'values' => ['active', 'deleted_at = NOW()', 'deleted_user_id', 'updated_at = NOW()'],
            'where'  => ['id'],
            'data'   => [0, $this->userId() ?: null, $id]
        ]), $what);
    }

    // -- Resumen y ficha (solo lectura: Lealtad › Tarjetas) --

    // Venta viva: pendiente o pagada y no borrada.
    protected function qLiveSaleSql($alias) {
        return "{$alias}.sale_status_id IN (2, 3) AND IFNULL({$alias}.active, 1) = 1";
    }

    /*  El descuento que dio la tarjeta en una venta. ctrl-ventas lo guarda sin motivo
        (discount_reason_id null) y con la nota «Tarjeta <tipo> · <numero>», o «Premio …»
        si se canjeo un premio de sellos: uno con motivo es manual. */
    protected function qCardDiscountSql($alias) {
        return "IF({$alias}.discount_reason_id IS NULL AND ({$alias}.discount_note LIKE 'Tarjeta %' OR {$alias}.discount_note LIKE 'Premio %'), IFNULL({$alias}.discount_amount, 0), 0)";
    }

    // Los puntos vivos que dio una venta, en dinero (0 si no dio).
    protected function qSalePointsSql($alias) {
        return "(SELECT IFNULL(SUM(r.amount), 0)
                   FROM {$this->pos}receivable r
                  WHERE r.sale_id = {$alias}.id
                    AND r.kind = 'puntos'
                    AND IFNULL(r.active, 1) = 1
                    AND r.deleted_at IS NULL)";
    }

    /*  Tarjetas activas de la empresa y cuantas tienen cliente. El cliente cuenta si
        esta activo y es de la empresa: la misma regla que owner_id en cardColumns(). */
    protected function qLoyaltyCardCount($branchId) {
        return $this->qRow("
            SELECT
                COUNT(*) AS cards,
                IFNULL(SUM(cu.id IS NOT NULL AND IFNULL(cu.active, 1) = 1), 0) AS owned
            FROM {$this->crm}card c
            LEFT JOIN {$this->pos}customer cu ON cu.id = c.customer_id
                AND {$this->qSameCompany('cu.branch_id')}
            WHERE {$this->qSameCompany('c.branch_id')}
                AND IFNULL(c.active, 1) = 1
        ", [$branchId, $branchId]);
    }

    // Ventas vivas con tarjeta en la empresa entre dos fechas [from, to).
    protected function qLoyaltySales($branchId, $from, $to) {
        return $this->qRow("
            SELECT
                COUNT(*)                                        AS sales,
                IFNULL(SUM(s.total), 0)                         AS sold,
                IFNULL(SUM({$this->qCardDiscountSql('s')}), 0)  AS discount,
                IFNULL(SUM({$this->qSalePointsSql('s')}), 0)    AS points
            FROM {$this->pos}sale s
            WHERE s.card_id IS NOT NULL
                AND {$this->qSameCompany('s.branch_id')}
                AND {$this->qLiveSaleSql('s')}
                AND s.created_at >= ?
                AND s.created_at < ?
        ", [$branchId, $from, $to]);
    }

    // Saldo a favor de hoy en los monederos de los clientes activos de la empresa, y cuantos lo tienen.
    protected function qLoyaltyWallet($branchId) {
        return $this->qRow("
            SELECT
                IFNULL(SUM(IF(cu.wallet > 0, cu.wallet, 0)), 0) AS wallet,
                IFNULL(SUM(cu.wallet > 0), 0)                    AS holders
            FROM {$this->pos}customer cu
            WHERE {$this->qSameCompany('cu.branch_id')}
                AND IFNULL(cu.active, 1) = 1
        ", [$branchId]);
    }

    // Si la empresa tiene algun tipo de sellos (activo o no): el resumen solo muestra sellos si los hay.
    protected function qLoyaltyHasStamps($branchId) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->crm}card_type t
            WHERE {$this->qSameCompany('t.branch_id')}
                AND IFNULL(t.stamp_goal, 0) > 0
        ", [$branchId]) > 0;
    }

    // Sellos dados y premios canjeados en la empresa entre dos fechas [from, to): solo movimientos vivos.
    protected function qLoyaltyStamps($branchId, $from, $to) {
        return $this->qRow("
            SELECT
                IFNULL(SUM(IF(cs.kind = 'sello', cs.qty, 0)), 0)     AS given,
                IFNULL(SUM(cs.kind = 'canje'), 0)                    AS rewards,
                IFNULL(SUM(IF(cs.kind = 'canje', cs.amount, 0)), 0)  AS saved
            FROM {$this->crm}card_stamp cs
            INNER JOIN {$this->crm}card c ON c.id = cs.card_id
            WHERE {$this->qSameCompany('c.branch_id')}
                AND cs.active = 1
                AND cs.deleted_at IS NULL
                AND cs.created_at >= ?
                AND cs.created_at < ?
        ", [$branchId, $from, $to]);
    }

    // Ventas vivas por tipo entre dos fechas. Cuenta por el tipo que la tarjeta tiene HOY.
    protected function qCardTypeSales($branchId, $from, $to) {
        return $this->qRows("
            SELECT
                c.card_type_id,
                COUNT(*)                                        AS sales,
                IFNULL(SUM(s.total), 0)                         AS sold,
                IFNULL(SUM({$this->qCardDiscountSql('s')}), 0)  AS discount,
                IFNULL(SUM({$this->qSalePointsSql('s')}), 0)    AS points
            FROM {$this->pos}sale s
            INNER JOIN {$this->crm}card c ON c.id = s.card_id
            WHERE {$this->qSameCompany('s.branch_id')}
                AND {$this->qLiveSaleSql('s')}
                AND s.created_at >= ?
                AND s.created_at < ?
            GROUP BY c.card_type_id
        ", [$branchId, $from, $to]);
    }

    // Totales de toda la vida de una tarjeta. Quien llama ya la valido con qCard.
    protected function qCardTotals($cardId) {
        return $this->qRow("
            SELECT
                COUNT(*)                                        AS sales,
                IFNULL(SUM(s.total), 0)                         AS sold,
                IFNULL(SUM({$this->qCardDiscountSql('s')}), 0)  AS discount,
                IFNULL(SUM({$this->qSalePointsSql('s')}), 0)    AS points,
                MAX(s.created_at)                               AS last_sale
            FROM {$this->pos}sale s
            WHERE s.card_id = ?
                AND {$this->qLiveSaleSql('s')}
        ", [$cardId]);
    }

    // Las ultimas ventas vivas de una tarjeta, la mas reciente primero.
    protected function qCardMoves($cardId, $limit) {
        $limit = max(1, (int) $limit);

        return $this->qRows("
            SELECT
                s.id,
                IFNULL(s.folio, '')             AS folio,
                s.created_at,
                IFNULL(s.total, 0)              AS total,
                {$this->qCardDiscountSql('s')}  AS discount,
                {$this->qSalePointsSql('s')}    AS points,
                (SELECT IFNULL(SUM(cs.qty), 0) FROM {$this->crm}card_stamp cs
                  WHERE cs.sale_id = s.id AND cs.kind = 'sello' AND cs.active = 1 AND cs.deleted_at IS NULL) AS stamps,
                (SELECT IFNULL(SUM(cs.amount), 0) FROM {$this->crm}card_stamp cs
                  WHERE cs.sale_id = s.id AND cs.kind = 'canje' AND cs.active = 1 AND cs.deleted_at IS NULL) AS reward,
                IFNULL(b.name, '')              AS branch
            FROM {$this->pos}sale s
            LEFT JOIN {$this->bd}branches b ON b.id = s.branch_id
            WHERE s.card_id = ?
                AND {$this->qLiveSaleSql('s')}
            ORDER BY s.created_at DESC, s.id DESC
            LIMIT {$limit}
        ", [$cardId]);
    }

    // El monedero de hoy del dueño de la tarjeta (la tarjeta no guarda saldo). 0 si no existe.
    protected function qCardWallet($customerId) {
        $row = $this->qRow("
            SELECT IFNULL(wallet, 0) AS wallet
            FROM {$this->pos}customer
            WHERE id = ?
            LIMIT 1
        ", [$customerId]);

        return $row ? round((float) $row['wallet'], 2) : 0.0;
    }

    // -- Tarjeta digital --

    // El token del enlace de una tarjeta. '' = aun no tiene. Quien llama ya la valido con qCard.
    protected function qCardLinkToken($cardId) {
        $row = $this->qRow("SELECT IFNULL(token, '') AS token FROM {$this->crm}card WHERE id = ? LIMIT 1", [$cardId]);

        return $row ? (string) $row['token'] : '';
    }

    protected function qCardTokenTaken($token) {
        return $this->qCount("SELECT COUNT(*) FROM {$this->crm}card WHERE token = ?", [$token]) > 0;
    }

    /*  Pone el token del enlace. $onlyEmpty: solo si aun no tiene (asi, si dos
        personas lo piden a la vez, gana la primera y la segunda lee el suyo).
        Devuelve true o el aviso del CRUD; el ctrl usa must(). */
    protected function qSetCardToken($cardId, $token, $onlyEmpty) {
        return $this->_CUD(
            "UPDATE {$this->crm}card SET token = ? WHERE id = ?" . ($onlyEmpty ? ' AND token IS NULL' : ''),
            [$token, $cardId]
        );
    }

    /*  La tarjeta del enlace publico, con su tipo, su dueño y la tienda donde se
        dio de alta. Null si el token no existe o la tarjeta o su tipo estan inactivos. */
    protected function qDigitalCard($token) {
        return $this->qRow("
            SELECT
                {$this->cardColumns()},
                c.branch_id,
                co.id                     AS company_id,
                IFNULL(NULLIF(lv.color, ''), IFNULL(t.color, '')) AS color,
                IFNULL(b.name, '')        AS branch,
                IFNULL(b.logo, '')        AS branch_logo,
                IFNULL(co.name, '')       AS company,
                IFNULL(co.logo, '')       AS company_logo,
                IFNULL(os.title, '')      AS title
            FROM {$this->crm}card c
            INNER JOIN {$this->crm}card_type t ON t.id = c.card_type_id AND IFNULL(t.active, 1) = 1
            {$this->cardLevelJoin()}
            LEFT JOIN {$this->pos}customer cu  ON cu.id = c.customer_id
            INNER JOIN {$this->bd}branches b   ON b.id = c.branch_id
            INNER JOIN {$this->bd}companies co ON co.id = b.company_id
            LEFT JOIN {$this->pos}online_store os ON os.branch_id = c.branch_id
            WHERE c.token = ?
                AND IFNULL(c.active, 1) = 1
            LIMIT 1
        ", [$token]);
    }
}
