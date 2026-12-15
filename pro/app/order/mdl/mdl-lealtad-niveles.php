<?php
/*  Lealtad › Niveles VIP (plan: lealtad/docs/plan-crecimiento.html, etapa L4;
    desde el 12/12/2026 por numero de compras, con regalo y DENTRO de cada tipo).

    Cada tipo de tarjeta puede tener su propia escalera: sus niveles
    (card_level) con nombre, color, compras para llegar (min_sales; el primero
    en 0 = al darse de alta, o con las compras que se pidan: 13/12/2026) y lo
    que dan (descuento, puntos o regalo: uno solo). La tarjeta no
    cambia de tipo: card.card_level_id dice en que nivel va. Las tarjetas de un
    tipo sin niveles (empleado, sellos…) no se mueven nunca.

    Va en la misma clase que LoyaltyCards, LoyaltyProgram, LoyaltyWhatsApp y los
    traits de WhatsApp: ctrl-tarjetas (la caja «Niveles», «Revisar niveles» y
    guardar un tipo), LoyaltyNotifier (mdl-lealtad-whatsapp.php: «sube al
    cobrar» desde Vender), la tarea de cada hora (lealtad/ctrl/cron-lealtad.php:
    la revision del mes) y registro.php (la tarjeta de bienvenida).

    Reglas que no se ven en el codigo de un vistazo:
      - Con que sube (card_type.level_metric, 13/12/2026): compras (sales),
        visitas (visits) o lo que gasta (spend). min_sales es la meta de cada
        nivel en esa medida. Todas miran las mismas ventas: vivas (pendientes
        o pagadas) de mas de $0 con esa tarjeta, mas las de su cliente dueño
        sin ella (pedidos incluidos). Sin fecha: cuentan todas. Una venta de
        $0 (solo el regalo) no cuenta. Compras = cuantas ventas; visitas =
        cuantos dias distintos con venta (varias el mismo dia cuentan una);
        lo que gasta = la suma de sus totales, en pesos enteros.
        qLevelCards la devuelve en «sales» (lo que lleva) y la medida en «metric».
      - Nivel que le toca: el mas alto de SU tipo cuyo minimo alcanza. Si no
        alcanza ni el primero (que pide compras), ninguno: card_level_id NULL
        y la tarjeta no da nada hasta llegar. Una que ya tiene nivel no vuelve
        a quedar sin nivel (ni al revisar ni al cambiar la escalera), salvo
        que su nivel se haya quitado.
      - Se acomoda sola, sin aviso, al darse de alta, al registrarse o al
        cambiarle el tipo (loyaltyPlaceCard), y al guardar los niveles de su
        tipo (loyaltyPlaceType). Eso no mira el interruptor de Niveles.
      - Sube al cobrar (Vender, loyaltyLevelUp): solo sube. La revision (cada
        mes con la tarea diaria, o con «Revisar niveles») acomoda a todas: baja
        solo si se cancelaron compras. Con Niveles apagado, ni una ni otra.
      - Cada cambio: card.card_level_id, una fila en card_level_log (tipo de
        la tarjeta en from/to_type_id) y, si el dueño acepto mensajes, la
        plantilla 'nivel' (fila 'nivel' en loyalty_notice). La primera vez que
        se acomoda (sin nivel antes) no deja bitacora.
      - Al llegar a un nivel con regalo (cortesia o kit), la tarjeta lo gana:
        card_gift 'pending' (LoyaltyCards::loyaltyGrantGift). Uno por tarjeta y
        nivel: bajar y volver a subir no da otro. Solo el del nivel donde
        queda, no los de los niveles que se salto.
      - El cambio va en UNA transaccion con la tarjeta apartada (FOR UPDATE) y
        vuelve a mirar su nivel: dos cobros a la vez no la suben dos veces.
      - Todo es protected o private: Permission::dispatch despacha cualquier
        metodo publico del ctrl, tambien los de un trait. */
trait LoyaltyLevels {

    // -- Consultas --

    // Los niveles activos de los tipos de la empresa, del menor al mayor dentro de cada tipo. $typeIds [] = de todos sus tipos.
    protected function qTypeLevels($branchId, array $typeIds = []) {
        $ids  = array_values(array_map('intval', $typeIds));
        $only = $ids ? 'AND l.card_type_id IN (' . $this->qIn($ids) . ')' : '';

        return $this->qRows("
            SELECT
                l.id,
                l.card_type_id,
                l.name,
                IFNULL(l.color, '')       AS color,
                l.min_sales,
                l.discount_percent,
                l.points_percent,
                IFNULL(l.gift_name, '')   AS gift_name
            FROM {$this->crm}card_level l
            INNER JOIN {$this->crm}card_type t ON t.id = l.card_type_id
            WHERE {$this->qSameCompany('t.branch_id')}
                AND l.active = 1
                {$only}
            ORDER BY l.card_type_id, l.min_sales, l.id
        ", array_merge([$branchId], $ids));
    }

    // Los niveles agrupados por tipo: [card_type_id => [del menor al mayor]].
    protected function levelsByType(array $rows) {
        $out = [];

        foreach ($rows as $row) $out[(int) $row['card_type_id']][] = $row;

        return $out;
    }

    /*  Lo que lleva la tarjeta $alias en la medida de su tipo ($type: alias de
        card_type): compras, visitas o pesos. No lleva ?. */
    protected function qLevelProgressSql($alias, $type) {
        $mine = "(s.card_id = {$alias}.id OR ({$alias}.customer_id IS NOT NULL AND s.customer_id = {$alias}.customer_id))
                 AND {$this->qLiveSaleSql('s')} AND s.total > 0";

        return "(CASE IFNULL({$type}.level_metric, 'sales')
                    WHEN 'visits' THEN (SELECT COUNT(DISTINCT DATE(s.created_at)) FROM {$this->pos}sale s WHERE {$mine})
                    WHEN 'spend'  THEN (SELECT IFNULL(FLOOR(SUM(s.total)), 0) FROM {$this->pos}sale s WHERE {$mine})
                    ELSE {$this->qLevelSalesSql($alias)}
                END)";
    }

    /*  Compras de la tarjeta $alias: sus ventas vivas de mas de $0 y las de su
        dueño sin ella. No lleva ?. */
    protected function qLevelSalesSql($alias) {
        return "(
                (SELECT COUNT(*) FROM {$this->pos}sale s
                  WHERE s.card_id = {$alias}.id AND {$this->qLiveSaleSql('s')} AND s.total > 0)
              + IF({$alias}.customer_id IS NULL, 0,
                (SELECT COUNT(*) FROM {$this->pos}sale s
                  WHERE s.customer_id = {$alias}.customer_id
                    AND (s.card_id IS NULL OR s.card_id <> {$alias}.id)
                    AND {$this->qLiveSaleSql('s')}
                    AND s.total > 0))
            )";
    }

    /*  Las tarjetas de la empresa cuyo tipo tiene niveles, con sus compras, su
        nivel de hoy y lo necesario para el aviso. $live: solo las activas con
        su tipo activo (las que suben y bajan); false = todas (para acomodarlas).
        $cardId > 0 = solo esa; $typeId > 0 = solo las de ese tipo.
        level_min: las compras de su nivel de hoy (aunque se haya quitado); null = sin nivel. */
    protected function qLevelCards($branchId, $cardId = 0, $live = true, $typeId = 0) {
        $where = '';
        $data  = [$branchId];

        if ($cardId > 0) {
            $where .= ' AND c.id = ?';
            $data[] = $cardId;
        }

        if ($typeId > 0) {
            $where .= ' AND c.card_type_id = ?';
            $data[] = $typeId;
        }

        if ($live) $where .= ' AND IFNULL(c.active, 1) = 1 AND IFNULL(t.active, 1) = 1';

        return $this->qRows("
            SELECT
                c.id,
                c.number,
                IFNULL(c.holder, '')        AS holder,
                c.card_type_id,
                c.card_level_id,
                c.customer_id,
                IFNULL(cu.name, '')         AS customer,
                IFNULL(cu.phone, '')        AS phone,
                cu.whatsapp_optin_at,
                t.name                      AS type,
                IFNULL(t.color, '')         AS type_color,
                {$this->lookColumns('t')},
                IFNULL(cl.name, '')         AS level,
                cl.min_sales                AS level_min,
                IFNULL(t.level_metric, 'sales') AS metric,
                {$this->qLevelProgressSql('c', 't')} AS sales
            FROM {$this->crm}card c
            INNER JOIN {$this->crm}card_type t   ON t.id = c.card_type_id
            LEFT JOIN {$this->crm}card_level cl  ON cl.id = c.card_level_id AND cl.card_type_id = c.card_type_id
            LEFT JOIN {$this->pos}customer cu    ON cu.id = c.customer_id AND IFNULL(cu.active, 1) = 1
            WHERE {$this->qSameCompany('c.branch_id')}
                AND EXISTS (SELECT 1 FROM {$this->crm}card_level l WHERE l.card_type_id = c.card_type_id AND l.active = 1)
                {$where}
            ORDER BY c.id
        ", $data);
    }

    // Cuantas tarjetas activas hay en cada nivel: [card_level_id => n].
    protected function qLevelCardCounts($branchId) {
        $out = [];

        foreach ($this->qRows("
            SELECT c.card_level_id, COUNT(*) AS cards
            FROM {$this->crm}card c
            WHERE {$this->qSameCompany('c.branch_id')}
                AND IFNULL(c.active, 1) = 1
                AND c.card_level_id IS NOT NULL
            GROUP BY c.card_level_id
        ", [$branchId]) as $row) {
            $out[(int) $row['card_level_id']] = (int) $row['cards'];
        }

        return $out;
    }

    // Subidas y bajadas de la empresa desde $since.
    protected function qLevelMoves($branchId, $since) {
        return $this->qRow("
            SELECT
                IFNULL(SUM(l.direction = 'sube'), 0) AS up,
                IFNULL(SUM(l.direction = 'baja'), 0) AS down
            FROM {$this->crm}card_level_log l
            INNER JOIN {$this->crm}card c ON c.id = l.card_id
            WHERE {$this->qSameCompany('c.branch_id')}
                AND l.created_at >= ?
        ", [$branchId, $since]) ?: ['up' => 0, 'down' => 0];
    }

    // Dentro de transaction(): la tarjeta apartada con su tipo y su nivel de hoy.
    protected function qLockCardLevel($cardId) {
        return $this->qRow("SELECT id, card_type_id, card_level_id FROM {$this->crm}card WHERE id = ? LIMIT 1 FOR UPDATE", [$cardId]);
    }

    // $levelId null = sin nivel.
    protected function qMoveCardLevel($cardId, $levelId) {
        return $this->_CUD("UPDATE {$this->crm}card SET card_level_id = ?, updated_at = NOW() WHERE id = ?", [$levelId, $cardId]);
    }

    // La tarjeta no cambia de tipo: from_type_id y to_type_id llevan el suyo. $fromId 0 = no tenia nivel.
    protected function qLogLevel($cardId, $typeId, $fromId, $toId, $sales, $direction, $userId) {
        return $this->_CUD("
            INSERT INTO {$this->crm}card_level_log (card_id, from_type_id, to_type_id, from_level_id, to_level_id, sales, direction, user_id, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ", [$cardId, $typeId, $typeId, $fromId ?: null, $toId, (int) $sales, $direction, $userId ?: null, date('Y-m-d H:i:s')]);
    }

    /*  Guarda la escalera de un tipo: cada nivel por su id (si es de este tipo y
        sigue activo) o como nuevo; los que ya no vienen se apagan (active = 0:
        las tarjetas y los regalos viejos los siguen nombrando). Con los
        productos de su regalo. $levels [] = el tipo se queda sin niveles.
        Cada nivel: id, name, color, min_sales, discount, points y gift
        ({name, items} o null). Dentro de transaction(). */
    protected function qSaveTypeLevels($typeId, array $levels) {
        $have = [];
        $keep = [];
        $now  = date('Y-m-d H:i:s');

        foreach ($this->qRows("SELECT id FROM {$this->crm}card_level WHERE card_type_id = ? AND active = 1", [$typeId]) as $row) {
            $have[(int) $row['id']] = true;
        }

        foreach ($levels as $level) {
            $id     = (int) $level['id'];
            $values = [$level['name'], $level['color'], (int) $level['min_sales'], $level['discount'], $level['points'], $level['gift'] ? $level['gift']['name'] : null];

            if ($id > 0 && isset($have[$id])) {
                $this->must($this->_CUD("
                    UPDATE {$this->crm}card_level
                    SET name = ?, color = ?, min_sales = ?, discount_percent = ?, points_percent = ?, gift_name = ?, updated_at = ?
                    WHERE id = ?
                ", array_merge($values, [$now, $id])), 'nivel');
            } else {
                $this->must($this->_CUD("
                    INSERT INTO {$this->crm}card_level (card_type_id, name, color, min_sales, discount_percent, points_percent, gift_name, active, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?)
                ", array_merge([$typeId], $values, [$now])), 'nivel');

                $id = $this->qLastInsertId();

                if ($id <= 0) throw new RuntimeException('nivel: sin id');
            }

            $keep[$id] = true;

            $this->qSaveLevelGift($id, $level['gift'] ? $level['gift']['items'] : []);
        }

        foreach (array_keys($have) as $id) {
            if (!isset($keep[$id])) $this->must($this->_CUD("UPDATE {$this->crm}card_level SET active = 0, updated_at = ? WHERE id = ?", [$now, $id]), 'nivel');
        }
    }

    // Guarda cuándo se reviso la escalera completa (la tarea diaria la corre una vez al mes).
    protected function qLevelsReviewed($companyId) {
        return $this->qSaveLoyaltySetting($companyId, ['levels_reviewed_at' => date('Y-m-d H:i:s')], $this->userId());
    }

    // -- Reglas --

    // El nivel que le toca a unas compras: el mas alto cuyo minimo alcanza. null = aun no llega al primero. $levels ya ordenados.
    protected function levelFor(array $levels, $sales) {
        $pick = null;

        foreach ($levels as $level) {
            if ((int) $sales >= (int) $level['min_sales']) $pick = $level;
        }

        return $pick;
    }

    // El que sigue arriba de $levelId en su escalera. null = ya es el mas alto (o no esta).
    protected function levelAbove(array $levels, $levelId) {
        foreach ($levels as $i => $level) {
            if ((int) $level['id'] === (int) $levelId) return $levels[$i + 1] ?? null;
        }

        return null;
    }

    // Su lugar en la escalera (1 = el mas bajo). 0 = no esta.
    protected function levelPlace(array $levels, $levelId) {
        foreach ($levels as $i => $level) {
            if ((int) $level['id'] === (int) $levelId) return $i + 1;
        }

        return 0;
    }

    // Lo que da un nivel, dicho para el cliente: «10 % de descuento en cada compra» o «Kit VIP de regalo».
    protected function levelPerk(array $level) {
        $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') . ' %';

        if ((float) $level['discount_percent'] > 0) return $pct($level['discount_percent']) . ' de descuento en cada compra';
        if ((float) $level['points_percent'] > 0)   return 'el ' . $pct($level['points_percent']) . ' de lo que pagas de regreso en tu monedero';
        if (trim((string) ($level['gift_name'] ?? '')) !== '') return trim((string) $level['gift_name']) . ' de regalo';

        return '';
    }

    // «1 compra», «3 compras».
    protected function levelSalesText($count) {
        $count = (int) $count;

        return $count . ($count === 1 ? ' compra' : ' compras');
    }

    // Una meta en la medida de su tarjeta: «3 compras», «1 visita», «$5,000».
    protected function levelGoalText($count, $metric = 'sales') {
        $count = (int) $count;

        if ($metric === 'spend')  return '$' . number_format($count);
        if ($metric === 'visits') return $count . ($count === 1 ? ' visita' : ' visitas');

        return $this->levelSalesText($count);
    }

    // Con qué sube, dicho para el cliente: «con tus compras», «con tus visitas», «con lo que compras».
    protected function levelMetricPhrase($metric = 'sales') {
        return ['visits' => 'con tus visitas', 'spend' => 'con lo que compras'][$metric] ?? 'con tus compras';
    }

    // 'sube' si $target esta arriba del nivel de hoy (o la tarjeta no tenia nivel); 'baja' si no.
    private function levelDirection(array $row, array $target) {
        return $row['level_min'] === null || (int) $target['min_sales'] >= (int) $row['level_min'] ? 'sube' : 'baja';
    }

    // -- Acomodar --

    /*  Deja la tarjeta en el nivel que le toca por sus compras, sin aviso ni
        bitacora: al darse de alta, al registrarse o al cambiarle el tipo. Si
        su tipo no tiene niveles, o aun no llega al primero, queda sin nivel. Dentro de transaction(), con
        la tarjeta ya guardada. Devuelve el id del regalo que gano o 0. */
    protected function loyaltyPlaceCard($branchId, $cardId) {
        $row    = $this->qLevelCards((int) $branchId, (int) $cardId, false)[0] ?? null;
        $levels = $row ? $this->qTypeLevels((int) $branchId, [(int) $row['card_type_id']]) : [];
        $target = $levels ? $this->levelFor($levels, $row['sales']) : null;

        $this->must($this->qMoveCardLevel((int) $cardId, $target ? (int) $target['id'] : null), 'nivel tarjeta');

        return $target ? $this->loyaltyGrantGift((int) $cardId, (int) $target['id']) : 0;
    }

    /*  Despues de guardar los niveles de un tipo: cada tarjeta suya queda en el
        nivel que le toca (bitacora a nombre de quien guardo y el regalo si
        llega a uno que lo da; sin WhatsApp). Sin niveles, todas quedan sin
        nivel. Dentro de transaction(). Devuelve cuantas cambiaron de nivel. */
    protected function loyaltyPlaceType($typeId) {
        $branchId = (int) $this->branchId();
        $levels   = $this->qTypeLevels($branchId, [(int) $typeId]);

        if (!$levels) {
            $this->must($this->_CUD("UPDATE {$this->crm}card SET card_level_id = NULL WHERE card_type_id = ? AND card_level_id IS NOT NULL", [$typeId]), 'niveles del tipo');

            return 0;
        }

        $moved = 0;

        foreach ($this->qLevelCards($branchId, 0, false, (int) $typeId) as $row) {
            $target = $this->levelFor($levels, $row['sales']);

            // Aún no llega al primero: si no tiene nivel, sigue igual; si tiene uno que ya se quitó, queda sin nivel; si no, conserva el suyo.
            if (!$target) {
                if ($row['card_level_id'] !== null && !$this->levelPlace($levels, (int) $row['card_level_id'])) {
                    $this->must($this->qMoveCardLevel((int) $row['id'], null), 'nivel tarjeta');
                }

                continue;
            }

            if ((int) $target['id'] === (int) $row['card_level_id']) continue;

            $direction = $this->levelDirection($row, $target);

            $this->must($this->qMoveCardLevel((int) $row['id'], (int) $target['id']), 'nivel tarjeta');

            if ($row['level_min'] !== null) {
                $this->must($this->qLogLevel((int) $row['id'], (int) $typeId, (int) $row['card_level_id'], (int) $target['id'], $row['sales'], $direction, $this->userId()), 'nivel bitacora');

                $moved++;
            }

            if ($direction === 'sube') $this->loyaltyGrantGift((int) $row['id'], (int) $target['id']);
        }

        return $moved;
    }

    // -- Cambios --

    /*  Despues de un cobro en Vender: si la tarjeta ya alcanza un nivel mas alto
        de su tipo, sube. Solo sube. null = no cambio (o Niveles apagado). */
    protected function loyaltyLevelUp($cardId) {
        $setting = $this->qLoyaltySetting((int) $this->companyId());

        if ((int) $setting['levels_enabled'] !== 1) return null;

        $row = $this->qLevelCards((int) $this->branchId(), $cardId)[0] ?? null;

        if (!$row) return null;

        $levels = $this->qTypeLevels((int) $this->branchId(), [(int) $row['card_type_id']]);

        if (!$levels) return null;

        $target = $this->levelFor($levels, $row['sales']);

        if (!$target) return null;
        if ((int) $target['id'] === (int) $row['card_level_id']) return null;
        if ($row['level_min'] !== null && (int) $target['min_sales'] <= (int) $row['level_min']) return null;

        return $this->levelChange($row, $target);
    }

    /*  La revision: cada tarjeta con niveles en el que le toca hoy dentro de su
        tipo. Devuelve solo las que cambian, con direction 'sube' | 'baja'. */
    protected function loyaltyLevelPlan() {
        $plan   = [];
        $ladder = $this->levelsByType($this->qTypeLevels((int) $this->branchId()));

        foreach ($this->qLevelCards((int) $this->branchId()) as $row) {
            $levels = $ladder[(int) $row['card_type_id']] ?? [];

            if (!$levels) continue;

            $target = $this->levelFor($levels, $row['sales']);

            // Aún no llega al primero: la revisión no la deja sin nivel (si ya tenía uno, lo conserva).
            if (!$target || (int) $target['id'] === (int) $row['card_level_id']) continue;

            $plan[] = ['row' => $row, 'target' => $target, 'direction' => $this->levelDirection($row, $target)];
        }

        return $plan;
    }

    /*  Aplica la revision, hasta $limit cambios por vuelta (cada aviso tarda).
        Devuelve up, down, told (avisados), left (los que faltan). Al terminar
        sin pendientes, guarda levels_reviewed_at. */
    protected function loyaltyLevelReview($limit) {
        $plan  = $this->loyaltyLevelPlan();
        $count = ['up' => 0, 'down' => 0, 'told' => 0, 'left' => 0];

        foreach ($plan as $i => $change) {
            if ($i >= $limit) {
                $count['left'] = count($plan) - $limit;
                break;
            }

            $done = $this->levelChange($change['row'], $change['target']);

            if (!$done) continue;

            $count[$done['direction'] === 'sube' ? 'up' : 'down']++;

            if ($done['whatsapp'] && in_array($done['whatsapp']['status'], ['sent', 'simulated'], true)) $count['told']++;
        }

        if ($count['left'] === 0) $this->qLevelsReviewed((int) $this->companyId());

        return $count;
    }

    /*  Mueve una tarjeta a $target (un nivel de su tipo): el cambio, su
        bitacora, el regalo del nivel (si sube a uno que lo da) y la fila del
        aviso en una transaccion; despues, el WhatsApp. null si otro ya la movio. */
    private function levelChange(array $row, array $target) {
        $cardId    = (int) $row['id'];
        $typeId    = (int) $row['card_type_id'];
        $fromId    = (int) $row['card_level_id'];
        $toId      = (int) $target['id'];
        $direction = $this->levelDirection($row, $target);
        $up        = $direction === 'sube';
        $phone     = $this->loyaltyPhone($row['phone']);
        $tell      = $row['customer_id'] !== null && $row['whatsapp_optin_at'] !== null && $phone !== '';
        $change    = $this->levelChangeText($row, $target, $up);

        $done = $this->transaction(function () use ($cardId, $typeId, $fromId, $toId, $row, $direction, $up, $tell, $phone, $change) {
            $card = $this->qLockCardLevel($cardId);

            if (!$card || (int) $card['card_type_id'] !== $typeId || (int) $card['card_level_id'] !== $fromId) return ['notice' => -1, 'gift' => 0];

            $this->must($this->qMoveCardLevel($cardId, $toId), 'nivel tarjeta');
            $this->must($this->qLogLevel($cardId, $typeId, $fromId, $toId, $row['sales'], $direction, $this->userId()), 'nivel bitacora');

            $gift   = $up ? $this->loyaltyGrantGift($cardId, $toId) : 0;
            $notice = $tell ? (int) $this->qClaimNotice((int) $this->companyId(), (int) $this->branchId(), (int) $row['customer_id'], $cardId, $phone, 'nivel', $change, $this->userId()) : 0;

            return ['notice' => $notice, 'gift' => (int) $gift];
        });

        $noticeId = (int) ($done['notice'] ?? -1);

        if ($noticeId < 0) return null;

        // color, look (el diseño del tipo) y perk: para la tarjeta chica de «Venta cobrada» en Vender (sin color propio, el del tipo). gift: el regalo que acaba de ganar.
        $out = ['from' => (string) $row['level'], 'to' => (string) $target['name'], 'direction' => $direction, 'whatsapp' => null,
                'color' => trim((string) $target['color']) !== '' ? (string) $target['color'] : (string) $row['type_color'],
                'look'  => $this->loyaltyLook($row),
                'perk' => $this->levelPerk($target),
                'gift' => (int) $done['gift'] > 0 ? trim((string) $target['gift_name']) : ''];

        if ($noticeId === 0) return $out;

        try {
            $card = $this->qCard($cardId, $this->branchId());

            $out['whatsapp'] = $card ? $this->loyaltySendLevel($card, $phone, $target['name'], $change, $noticeId) : ['status' => 'skip', 'detail' => ''];
        } catch (Throwable $e) {
            $this->qFinishNotice($noticeId, 'failed', 'No salió: ' . $e->getMessage());

            $out['whatsapp'] = ['status' => 'failed', 'detail' => 'No se pudo mandar.'];
        }

        return $out;
    }

    // El {{4}} de la plantilla: lo nuevo que da al subir (o el regalo que ganó), o cuántas compras le faltan para volver al bajar.
    private function levelChangeText(array $row, array $target, $up) {
        if ($up) {
            $gift = trim((string) ($target['gift_name'] ?? ''));

            if ($gift !== '') return "¡Felicidades! Te ganaste {$gift}: pídelo en caja en tu próxima compra.";

            $perk = $this->levelPerk($target);

            return $perk !== '' ? "¡Felicidades! Ahora tienes {$perk}." : '¡Felicidades por subir de nivel!';
        }

        $missing = max(0, (int) $row['level_min'] - (int) $row['sales']);

        return 'Con ' . $this->levelGoalText($missing, $row['metric'] ?? 'sales') . ' más vuelves a ' . $row['level'] . '.';
    }
}
