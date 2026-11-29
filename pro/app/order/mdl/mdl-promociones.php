<?php
/*  Promociones automáticas del POS (propuesta-promociones.html, fases P2 a P5).

    Lo usa ctrl-ventas con `use PromoEngine;`. La pantalla Vender hace la MISMA
    cuenta con pro/assets/components/promo-engine.js para pintar el ticket
    mientras se arma: si cambia una regla aquí, cambia allá. Manda el
    servidor: si la pantalla calculó otra cosa, addSale responde 409 con las
    promociones al día y la pantalla se refresca.

    Reglas que no se ven en el código de un vistazo:
      - Todo en centavos enteros. promoCents y promoRound redondean con
        floor(x + 0.5): round() de PHP y Math.round() de JS no dan lo mismo en
        algunos .5, y la pantalla tiene que llegar al mismo centavo.
      - Una promo vale si: está activa, es de la empresa, sale en mostrador
        (on_pos), es de la sucursal (all_branches o promotion_branch), la fecha
        está en su vigencia, hoy es uno de sus días y la hora está en su
        horario. Un horario que cruza la medianoche (22:00 a 02:00) vale de
        noche y de madrugada. La hora es la del cobro, en el servidor.
      - Cupón (code): solo vale si la cajera escribió esa clave.
      - Límite por cliente: sin cliente no vale. Límite total alcanzado: no vale.
      - Renglones que pueden llevar promo: de catálogo, sin descuento manual y
        sin «Quitar promoción». La línea libre nunca.
      - Si dos promos tocan el mismo renglón gana la que más ahorra; en empate,
        la creada primero (id menor). Un renglón entra a una sola promo.
      - «Lleva N, paga M» y «N-ésima al X %» juntan las piezas de todos los
        renglones que entran. Las que salen gratis (o con descuento) son SIEMPRE
        las más baratas. Todos esos renglones quedan dentro de la promo, aunque
        alguno no baje (es la pieza que se paga).
      - Por monto (kind 'order'): sobre el subtotal ya con las de renglón. Es
        el descuento de la venta: no se junta con el descuento manual, con la
        tarjeta que descuenta ni con el premio de sellos (eso lo decide ctrl-ventas).
      - Tarjeta: si la promo no se acumula (stacks_card 0), el % de la tarjeta
        no toca los renglones de esa promo (promoCardBase).
      - Usos: ventas vivas y no canceladas (estado 4) que la traen en un
        renglón o en la venta.
      - Todo es protected: Permission::dispatch ejecuta cualquier método público
        del ctrl que llegue en `opc`, y los de un trait cuentan como suyos.
      - Ningún nombre se repite con CreditLedger, LoyaltyCards ni TicketLink. */
trait PromoEngine {

    // -- Consultas --

    /*  Las promociones que pueden valer HOY en la sucursal, con sus productos,
        categorías y usos. El día de la semana y la hora los revisa promoLive:
        así la pantalla prende y apaga sola las de horario. */
    protected function qPromotionsToday($companyId, $branchId, $date) {
        $rows = $this->qRows("
            SELECT
                p.id,
                p.name,
                p.kind,
                p.scope,
                IFNULL(p.code, '')       AS code,
                p.buy_qty,
                p.pay_qty,
                p.percent,
                p.amount,
                p.min_amount,
                p.max_discount,
                p.max_uses,
                p.max_per_customer,
                p.weekdays,
                IFNULL(p.start_time, '') AS start_time,
                IFNULL(p.end_time, '')   AS end_time,
                IFNULL(p.start_date, '') AS start_date,
                IFNULL(p.end_date, '')   AS end_date,
                p.stacks_card
            FROM {$this->pos}promotion p
            WHERE p.company_id = ?
                AND p.active = 1
                AND p.on_pos = 1
                AND (p.start_date IS NULL OR p.start_date <= ?)
                AND (p.end_date IS NULL OR p.end_date >= ?)
                AND (
                    p.all_branches = 1
                    OR EXISTS (
                        SELECT 1
                        FROM {$this->pos}promotion_branch pb
                        WHERE pb.promotion_id = p.id
                            AND pb.branch_id = ?
                    )
                )
            ORDER BY p.id
        ", [$companyId, $date, $date, $branchId]);

        if (!$rows) return [];

        $ids        = array_map(fn ($r) => (int) $r['id'], $rows);
        $in         = $this->qIn($ids);
        $products   = [];
        $categories = [];

        foreach ($this->qRows("SELECT promotion_id, product_id FROM {$this->pos}promotion_product WHERE promotion_id IN ({$in})", $ids) as $r) {
            $products[(int) $r['promotion_id']][] = (int) $r['product_id'];
        }

        foreach ($this->qRows("SELECT promotion_id, category_id FROM {$this->pos}promotion_category WHERE promotion_id IN ({$in})", $ids) as $r) {
            $categories[(int) $r['promotion_id']][] = (int) $r['category_id'];
        }

        $uses = $this->qPromotionUses($ids);

        return array_map(function ($r) use ($products, $categories, $uses) {
            $id = (int) $r['id'];

            return $this->promoShape($r, $products[$id] ?? [], $categories[$id] ?? [], $uses[$id] ?? 0);
        }, $rows);
    }

    // Ventas que ya usaron cada promo: [promotion_id => ventas]. Con $customerId, solo las de ese cliente.
    protected function qPromotionUses(array $ids, $customerId = null) {
        if (!$ids) return [];

        $in     = $this->qIn($ids);
        $data   = array_merge($ids, $ids);
        $filter = '';

        if ($customerId !== null) {
            $filter = 'AND s.customer_id = ?';
            $data[] = (int) $customerId;
        }

        $out = [];

        foreach ($this->qRows("
            SELECT x.promotion_id, COUNT(DISTINCT x.sale_id) AS uses
            FROM (
                SELECT d.promotion_id, d.sale_id
                FROM {$this->pos}detail_sale d
                WHERE d.promotion_id IN ({$in})
                    AND IFNULL(d.active, 1) = 1
                UNION ALL
                SELECT s.promotion_id, s.id
                FROM {$this->pos}sale s
                WHERE s.promotion_id IN ({$in})
            ) x
            INNER JOIN {$this->pos}sale s ON s.id = x.sale_id
            WHERE IFNULL(s.active, 1) = 1
                AND IFNULL(s.sale_status_id, 0) <> 4
                {$filter}
            GROUP BY x.promotion_id
        ", $data) as $r) {
            $out[(int) $r['promotion_id']] = (int) $r['uses'];
        }

        return $out;
    }

    // Aparta las promos con límite (dos cajas no gastan el último uso). Solo dentro de transaction().
    protected function qLockPromotions(array $ids) {
        if (!$ids) return;

        $this->qRows("SELECT id FROM {$this->pos}promotion WHERE id IN ({$this->qIn($ids)}) FOR UPDATE", $ids);
    }

    // Una promo con cupón por su clave, si hoy puede valer en la sucursal. null = no existe o no aplica.
    protected function qCouponPromotion($companyId, $branchId, $date, $code) {
        foreach ($this->qPromotionsToday($companyId, $branchId, $date) as $p) {
            if ($p['code'] !== '' && $p['code'] === $code) return $p;
        }

        return null;
    }

    // -- Forma --

    // La fila con sus tipos: la misma forma que lee promo-engine.js.
    protected function promoShape(array $r, array $products, array $categories, $uses) {
        $maxUses = $r['max_uses'] === null ? null : (int) $r['max_uses'];
        $days    = array_values(array_filter(array_map('intval', explode(',', (string) $r['weekdays'])), fn ($d) => $d >= 1 && $d <= 7));

        return [
            'id'               => (int) $r['id'],
            'name'             => (string) $r['name'],
            'kind'             => (string) $r['kind'],
            'scope'            => (string) $r['scope'],
            'code'             => strtoupper(trim((string) $r['code'])),
            'buy_qty'          => (int) $r['buy_qty'],
            'pay_qty'          => (int) $r['pay_qty'],
            'percent'          => (float) $r['percent'],
            'amount'           => (float) $r['amount'],
            'min_amount'       => (float) $r['min_amount'],
            'max_discount'     => $r['max_discount'] === null ? null : (float) $r['max_discount'],
            'max_uses'         => $maxUses,
            'max_per_customer' => $r['max_per_customer'] === null ? null : (int) $r['max_per_customer'],
            'weekdays'         => $days,
            'start_time'       => substr((string) $r['start_time'], 0, 5),
            'end_time'         => substr((string) $r['end_time'], 0, 5),
            'start_date'       => (string) $r['start_date'],
            'end_date'         => (string) $r['end_date'],
            'stacks_card'      => (int) $r['stacks_card'],
            'products'         => $products,
            'categories'       => $categories,
            'uses'             => (int) $uses,
            'exhausted'        => $maxUses !== null && (int) $uses >= $maxUses,
            'label'            => $this->promoLabel($r)
        ];
    }

    // La etiqueta corta del renglón: «2x1», «−20 %», «$29», «2.ª −50 %», «−$50».
    protected function promoLabel(array $p) {
        $num = function ($n) {
            return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
        };

        switch ((string) $p['kind']) {
            case 'percent': return '−' . $num($p['percent']) . ' %';
            case 'price':   return '$' . $num($p['amount']);
            case 'nxm':     return (int) $p['buy_qty'] . 'x' . (int) $p['pay_qty'];
            case 'nth':     return (int) $p['buy_qty'] . '.ª −' . $num($p['percent']) . ' %';
            case 'order':   return (float) $p['percent'] > 0 ? '−' . $num($p['percent']) . ' %' : '−$' . $num($p['amount']);
        }

        return 'Promo';
    }

    // -- Cuentas --

    protected function promoCents($pesos) {
        return (int) floor((float) $pesos * 100 + 0.5);
    }

    protected function promoRound($value) {
        return (int) floor($value + 0.5 + 1e-9);
    }

    // Fecha, día de la semana (1 = lunes) y hora del servidor.
    protected function promoNow() {
        return ['date' => date('Y-m-d'), 'weekday' => (int) date('N'), 'time' => date('H:i')];
    }

    /*  ¿Vale ahora? $ctx: date, weekday, time (de promoNow) + codes (claves
        escritas, en mayúsculas), customer (hay cliente) y blocked (ids que ese
        cliente ya agotó). */
    protected function promoLive(array $p, array $ctx) {
        if ($p['exhausted']) return false;
        if ($p['code'] !== '' && !in_array($p['code'], $ctx['codes'] ?? [], true)) return false;
        if ($p['max_per_customer'] !== null && empty($ctx['customer'])) return false;
        if (in_array($p['id'], $ctx['blocked'] ?? [], true)) return false;
        if ($p['start_date'] !== '' && $p['start_date'] > $ctx['date']) return false;
        if ($p['end_date'] !== '' && $p['end_date'] < $ctx['date']) return false;
        if (!in_array($ctx['weekday'], $p['weekdays'], true)) return false;

        $from = $p['start_time'];
        $to   = $p['end_time'];

        if ($from === '' || $to === '') return true;

        $now = $ctx['time'];

        return $from < $to ? ($now >= $from && $now < $to) : ($now >= $from || $now < $to);
    }

    protected function promoMatches(array $p, array $line) {
        if ($p['scope'] === 'all')      return true;
        if ($p['scope'] === 'category') return in_array($line['category_id'], $p['categories'], true);

        return in_array($line['product_id'], $p['products'], true);
    }

    /*  Lo que baja una promo de renglón en sus candidatos ($cand: i, price en
        centavos, qty), en el orden de los renglones. Devuelve total, amounts
        [i => centavos] y members (los renglones que quedan dentro). */
    protected function promoCompute(array $p, array $cand) {
        $amounts = [];
        $members = [];
        $kind    = $p['kind'];

        if ($kind === 'percent' || $kind === 'price') {
            $special = $this->promoCents($p['amount']);

            foreach ($cand as $l) {
                $cut = $kind === 'percent'
                    ? $this->promoRound($l['price'] * $l['qty'] * $p['percent'] / 100)
                    : ($special < $l['price'] ? ($l['price'] - $special) * $l['qty'] : 0);

                if ($cut <= 0) continue;

                $amounts[$l['i']] = $cut;
                $members[]        = $l['i'];
            }
        } elseif ($kind === 'nxm' || $kind === 'nth') {
            $n = (int) $p['buy_qty'];
            $m = (int) $p['pay_qty'];

            if ($n < 2 || ($kind === 'nxm' && ($m < 1 || $m >= $n))) return ['total' => 0, 'amounts' => [], 'members' => []];

            $units = 0;

            foreach ($cand as $l) $units += $l['qty'];

            /*  Grupos completos de N piezas. Bajan las más baratas: gratis (nxm)
                o con su % (nth). Dentro de la promo quedan solo los renglones de
                las piezas de esos grupos (las N × grupos más baratas): la pieza
                que sobra queda libre para otra promo. */
            $groups = intdiv($units, $n);
            $left   = $kind === 'nxm' ? $groups * ($n - $m) : $groups;
            $part   = $groups * $n;
            $asc    = $cand;

            usort($asc, fn ($a, $b) => ($a['price'] <=> $b['price']) ?: ($a['i'] <=> $b['i']));

            foreach ($asc as $l) {
                if ($part <= 0) break;

                $members[] = $l['i'];
                $part     -= min($l['qty'], $part);

                if ($left <= 0) continue;

                $take  = min($l['qty'], $left);
                $left -= $take;
                $cut   = $kind === 'nxm' ? $take * $l['price'] : $this->promoRound($take * $l['price'] * $p['percent'] / 100);

                if ($cut > 0) $amounts[$l['i']] = $cut;
            }
        }

        // Tope por venta: se reparte en el orden de los renglones.
        if ($p['max_discount'] !== null) {
            $room = $this->promoCents($p['max_discount']);

            foreach ($cand as $l) {
                if (!isset($amounts[$l['i']])) continue;

                $amounts[$l['i']] = min($amounts[$l['i']], $room);
                $room            -= $amounts[$l['i']];
            }
        }

        return ['total' => array_sum($amounts), 'amounts' => $amounts, 'members' => $members];
    }

    /*  Las promos de renglón sobre la venta. $lines: [i => product_id,
        category_id, price (pesos), quantity, blocked]. Devuelve [i =>
        promotion_id, name, label, stacks_card, amount (pesos), percent]. */
    protected function promoApplyLines(array $promos, array $lines, array $ctx) {
        $kinds     = ['percent', 'price', 'nxm', 'nth'];
        $remaining = [];

        foreach ($lines as $i => $l) {
            if (!empty($l['blocked']) || empty($l['product_id'])) continue;

            $remaining[$i] = [
                'i'           => (int) $i,
                'price'       => $this->promoCents($l['price']),
                'qty'         => (int) $l['quantity'],
                'product_id'  => (int) $l['product_id'],
                'category_id' => (int) $l['category_id']
            ];
        }

        $live = array_values(array_filter($promos, fn ($p) => in_array($p['kind'], $kinds, true) && $this->promoLive($p, $ctx)));
        $out  = [];
        $used = [];

        while ($remaining) {
            $best = null;

            foreach ($live as $p) {
                if (isset($used[$p['id']])) continue;

                $cand = array_values(array_filter($remaining, fn ($l) => $this->promoMatches($p, $l)));

                if (!$cand) continue;

                $calc = $this->promoCompute($p, $cand);

                if ($calc['total'] <= 0) continue;

                $better = !$best
                    || $calc['total'] > $best['calc']['total']
                    || ($calc['total'] === $best['calc']['total'] && $p['id'] < $best['p']['id']);

                if ($better) $best = ['p' => $p, 'calc' => $calc];
            }

            if (!$best) break;

            $p              = $best['p'];
            $used[$p['id']] = true;

            foreach ($best['calc']['members'] as $i) {
                $gross = $remaining[$i]['price'] * $remaining[$i]['qty'];
                $cut   = $best['calc']['amounts'][$i] ?? 0;

                $out[$i] = [
                    'promotion_id' => $p['id'],
                    'name'         => $p['name'],
                    'label'        => $p['label'],
                    'stacks_card'  => $p['stacks_card'],
                    'amount'       => $cut / 100,
                    'percent'      => $gross > 0 ? round($cut / $gross * 100, 2) : 0
                ];

                unset($remaining[$i]);
            }
        }

        return $out;
    }

    /*  La mejor promo por monto sobre $base (subtotal ya con las de renglón).
        null = ninguna. Quien llama decide si se puede (sin descuento manual,
        sin tarjeta que descuenta y sin premio). */
    protected function promoOrderBest(array $promos, $base, array $ctx) {
        $cents = $this->promoCents($base);
        $best  = null;

        if ($cents <= 0) return null;

        foreach ($promos as $p) {
            if ($p['kind'] !== 'order' || !$this->promoLive($p, $ctx)) continue;
            if ($cents < $this->promoCents($p['min_amount'])) continue;

            $cut = $p['percent'] > 0 ? $this->promoRound($cents * $p['percent'] / 100) : min($this->promoCents($p['amount']), $cents);

            if ($p['max_discount'] !== null) $cut = min($cut, $this->promoCents($p['max_discount']));
            if ($cut <= 0) continue;

            if (!$best || $cut > $best['cut'] || ($cut === $best['cut'] && $p['id'] < $best['p']['id'])) $best = ['p' => $p, 'cut' => $cut];
        }

        if (!$best) return null;

        return [
            'promotion_id' => $best['p']['id'],
            'name'         => $best['p']['name'],
            'label'        => $best['p']['label'],
            'amount'       => $best['cut'] / 100,
            'percent'      => round($best['cut'] / $cents * 100, 2)
        ];
    }

    // Lo que la tarjeta puede descontar: el neto de los renglones fuera de una promo que no se acumula.
    protected function promoCardBase(array $lines) {
        $base = 0;

        foreach ($lines as $line) {
            if (!empty($line['promo']) && (int) $line['promo']['stacks_card'] === 0) continue;

            $base += $line['price'] * $line['quantity']
                - ($line['discount'] ? $line['discount']['amount'] : 0)
                - (!empty($line['promo']) ? $line['promo']['amount'] : 0);
        }

        return round($base, 2);
    }

    /*  Límites de uso con las promos ya apartadas (qLockPromotions). $used:
        promotion_id => nombre. null = alcanza; si no, la respuesta 409 con
        promo_blocked (las que ese cliente ya agotó) o promotions (al día). */
    protected function promoLimitFail(array $used, array $promos, $customerId) {
        $byId = [];

        foreach ($promos as $p) $byId[$p['id']] = $p;

        $total = $this->qPromotionUses(array_keys($used));
        $mine  = $customerId ? $this->qPromotionUses(array_keys($used), $customerId) : [];

        foreach ($used as $id => $name) {
            $p = $byId[$id] ?? null;

            if (!$p) continue;

            if ($p['max_uses'] !== null && ($total[$id] ?? 0) >= $p['max_uses']) {
                return [
                    'status'     => 409,
                    'message'    => "La promoción «{$name}» ya se usó las {$p['max_uses']} veces que permite. Se quitó del ticket: revisa el total y cobra otra vez.",
                    'promo_code' => 'promo_changed'
                ];
            }

            if ($p['max_per_customer'] !== null && $customerId && ($mine[$id] ?? 0) >= $p['max_per_customer']) {
                $times = (int) $p['max_per_customer'] === 1 ? 'la única vez que permite' : "las {$p['max_per_customer']} veces que permite";

                return [
                    'status'        => 409,
                    'message'       => "Este cliente ya usó la promoción «{$name}» {$times}. Se quitó del ticket: revisa el total y cobra otra vez.",
                    'promo_code'    => 'promo_changed',
                    'promo_blocked' => [$id]
                ];
            }
        }

        return null;
    }
}
