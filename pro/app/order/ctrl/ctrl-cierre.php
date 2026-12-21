<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-order.php';
require_once __DIR__ . '/../mdl/mdl-whatsapp.php';
require_once __DIR__ . '/../mdl/mdl-cierre-z.php';

/*  Pedidos › cierre del día: ver, cerrar y reabrir.

    Reglas que no se ven en el código de un vistazo:
      - El día de un turno es el día en que se abrió. Un día = sus turnos.
      - Vendido del día = pedidos y ventas de esos turnos en Pendiente o Pagado.
      - Cobrado del día = pagos que entraron en esos turnos, de cualquier pedido.
        Origen 'venta' si el pedido es de ese mismo día; 'abono' si es de otro.
      - Cerrar pide al menos un turno y todos cerrados. Hoy no se cierra si
        falta cerrar un día anterior (ventana de 15 días, como alpha).
      - El cierre guarda una foto en daily_closure (+ _payment y _status) y
        liga turn.daily_closure_id y sale.daily_closure_id.
      - Reabrir no borra: marca reopened_at en ese renglón y suelta las ligas.
        Cerrar otra vez crea un renglón nuevo (así viene la historia de alpha).
      - Solo se reabre el último día cerrado y si no hay turnos en días posteriores.
      - total_shifts es un CONTEO de turnos (así lo dejó alpha); turns_count también.

    Permisos: cerrar = create (la cajera). Reabrir = solo root (core::isRoot). */
class ctrl extends core {
    use WhatsAppNotices;
    use DayReport;

    // -- Lectura --

    /*  Sin fecha: hoy. Un día cerrado se lee de su foto; uno abierto, en vivo.
        detail = 1 (visor de Cortes, pide pos-tickets) y full = 1 (módulo de
        cierre de Pedidos, pide 'show') traen cada folio y cada cobro del día.
        report = 1 trae el Corte Z de alpha (dayReport) en lugar de esa lista.
        Como alpha (getCierre › preview), el Corte Z y el detalle de un día SIN
        cerrar solo los ve quien tiene «Ver Corte Z sin cerrar» (core::SEE_OPEN_Z;
        hoy el Dueño, y root): los demás, al cerrarse (hidden).
        Las cifras del resumen sí viajan: las pide la pregunta de «Cerrar día». */
    public function getDay() {
        $fail = ($this->post('detail') === '1' ? $this->needTickets() : $this->need('show')) ?: $this->needBranch();
        if ($fail) return $fail;

        $today  = $this->opToday();
        $day    = $this->postDate('date', $today);
        $report = $this->post('report') === '1';
        $full   = !$report && ($this->post('detail') === '1' || $this->post('full') === '1');

        if ($day > $today) return $this->fail(422, 'No se puede ver el cierre de un día que no ha llegado.');

        return $this->attempt(function () use ($day, $today, $full, $report) {
            $branchId      = $this->branchId();
            [$from, $to]   = $this->opRange($day);    // los turnos del día de operación
            [$cFrom, $cTo] = $this->dayRange($day);   // su cierre (closure_date es la fecha)

            $closure = $this->qDayClosure($branchId, $cFrom, $cTo);
            $turns   = $this->dayTurns($branchId, $from, $to);
            $pending = $this->pendingDays();
            $hidden  = !$closure && !Permission::can(self::SECTION, self::SEE_OPEN_Z);

            // company y logo: el encabezado del ticket (el mismo formato del corte de turno).
            return [
                'status'   => 200,
                'branch'   => $this->scope()['branch'],
                'company'  => $this->scope()['company'],
                'logo'     => $this->companyLogo(),
                'today'    => $today,
                'date'     => $day,
                'closed'   => (bool) $closure,
                'closure'  => $closure ? $this->closureInfo($closure) : null,
                'summary'  => $closure ? $this->closureStats($closure) : $this->dayStats($branchId, $from, $to),
                'turns'    => $turns,
                'detail'   => $full && !$hidden ? $this->cutDetail(array_column($turns, 'id')) : null,
                'report'   => $report && !$hidden ? $this->dayReport($branchId, $to, $turns) : null,
                'hidden'   => $hidden,
                'hidden_reason' => $hidden ? 'Tu rol no ve el Corte Z de un día sin cerrar. Se verá al cerrar el día.' : '',
                'reopens'  => array_map([$this, 'closureInfo'], $this->qDayReopens($branchId, $cFrom, $cTo)),
                'pending'  => $pending,
                'warnings' => $closure ? [] : $this->dayWarnings($day, $turns),
                'can'      => $this->dayCan($day, $closure, $turns, $pending),
                'brief'    => $this->turnBrief(),
                'day'      => $this->dayBrief()
            ];
        }, 'No se pudo leer el cierre del día.');
    }

    /*  Un turno cerrado muestra lo vendido de su corte; 'live' es lo de hoy si ya no cuadra.
        Esperado y contado solo existen en un turno cerrado (los guarda el corte Z). */
    private function dayTurns($branchId, $from, $to) {
        return array_map(function ($t) {
            $closed = $t['status'] !== 'open';
            $live   = round((float) $t['sold'], 2);
            $cut    = round((float) $t['total_sales'], 2);

            return [
                'id'            => (int) $t['id'],
                'folio'         => (string) $t['folio'],
                'closed'        => $closed,
                'opened_at'     => $t['opened_at'],
                'closed_at'     => $t['closed_at'],
                'opened_by'     => trim((string) $t['opened_by']),
                'sold'          => $closed ? $cut : $live,
                'live'          => $live,
                'changed'       => $closed && abs($live - $cut) >= 0.005,
                'collected'     => round((float) $t['collected'], 2),
                'opening_cash'  => round((float) $t['opening_cash'], 2),
                'expected_cash' => $closed ? round((float) $t['expected_cash'], 2) : null,
                'counted_cash'  => $closed ? round((float) $t['counted_cash'], 2) : null,
                'difference'    => $closed ? round((float) $t['counted_cash'] - (float) $t['expected_cash'], 2) : null
            ];
        }, $this->qDayTurns($branchId, $from, $to));
    }

    // -- Corte Z (el reporte de alpha) --

    /*  Lo que pinta OrderClosure.dayReport: los turnos del día con lo cobrado
        por método, cada pedido y venta, los abonos a pedidos de otro día, lo
        cobrado en otra sucursal y el fondo inicial. $until = inicio del día
        siguiente: el Quedó es lo que se debía al terminar el día. */
    private function dayReport($branchId, $until, array $turns) {
        $ids    = array_map('intval', array_column($turns, 'id'));
        $report = ['turns' => [], 'methods' => [], 'sales' => [], 'prev' => [], 'cross' => [], 'opening' => 0];

        if (!$ids) return $report;

        $byTurn  = [];
        $methods = [];

        foreach ($this->qZMethods($ids) as $m) {
            $id     = (int) $m['id'];
            $amount = round((float) $m['amount'], 2);
            $count  = (int) $m['payments'];
            $prev   = $m['source'] === 'abono';

            if (!isset($methods[$id])) {
                $methods[$id] = ['id' => $id, 'name' => $m['name'], 'is_cash' => (int) $m['is_cash'] === 1, 'amount' => 0, 'payments' => 0, 'sale_amount' => 0, 'prev_amount' => 0];
            }

            $methods[$id]['amount']   += $amount;
            $methods[$id]['payments'] += $count;
            $methods[$id][$prev ? 'prev_amount' : 'sale_amount'] += $amount;

            $byTurn[(int) $m['turn_id']][$id] = round(($byTurn[(int) $m['turn_id']][$id] ?? 0) + $amount, 2);
        }

        foreach ($methods as &$method) {
            foreach (['amount', 'sale_amount', 'prev_amount'] as $key) $method[$key] = round($method[$key], 2);
        }
        unset($method);

        $report['methods'] = array_values($methods);

        foreach ($turns as $t) {
            $collected = $byTurn[$t['id']] ?? [];

            $report['turns'][] = [
                'id'           => $t['id'],
                'folio'        => $t['folio'],
                'closed'       => $t['closed'],
                'opened_at'    => $t['opened_at'],
                'closed_at'    => $t['closed_at'],
                'opened_by'    => $t['opened_by'],
                'opening_cash' => $t['opening_cash'],
                'by_method'    => (object) $collected,
                'collected'    => round(array_sum($collected), 2)
            ];

            $report['opening'] += $t['opening_cash'];
        }

        $report['opening'] = round($report['opening'], 2);

        foreach ($this->qZSales($ids, $until) as $s) {
            $type = (int) $s['sale_type_id'];
            $due  = (float) $s['total'] + (float) $s['tip'];

            $report['sales'][] = [
                'id'        => (int) $s['id'],
                'folio'     => $this->saleFolio($type, $s['folio'], $s['id']),
                'kind'      => in_array($type, [2, 3], true) ? 'counter' : ($type === 4 ? 'online' : 'order'),
                'turn_id'   => (int) $s['turn_id'],
                'status_id' => (int) $s['sale_status_id'],
                'status'    => (string) $s['status'],
                'at'        => $s['created_at'],
                'customer'  => trim((string) $s['customer']),
                'subtotal'  => round((float) $s['subtotal'], 2),
                'discount'  => round(abs((float) $s['discount']), 2),
                // Informativo (ya restado): promociones de renglón y por monto, y descuentos por producto.
                'promo_lines' => round((float) $s['promo_lines'], 2),
                'promo_order' => round((float) $s['promo_order'], 2),
                'line_off'    => round((float) $s['line_off'], 2),
                'total'     => round((float) $s['total'], 2),
                'tip'       => round((float) $s['tip'], 2),
                'paid'      => round((float) $s['paid'], 2),
                'left'      => max(round($due - (float) $s['paid_upto'], 2), 0),
                'methods'   => (string) $s['methods']
            ];
        }

        foreach ($this->qZPrev($ids, $until) as $p) {
            $paid = round((float) $p['paid'], 2);
            $left = max(round((float) $p['total'] + (float) $p['tip'] - (float) $p['paid_upto'], 2), 0);

            $report['prev'][] = [
                'turn_id'    => (int) $p['turn_id'],
                'id'         => (int) $p['id'],
                'folio'      => $this->saleFolio($p['sale_type_id'], $p['folio'], $p['id']),
                'order_date' => $p['order_date'],
                'origin'     => (int) $p['branch_id'] !== $branchId ? trim((string) $p['origin']) : '',
                'customer'   => trim((string) $p['customer']),
                'total'      => round((float) $p['total'], 2),
                'paid'       => $paid,
                'owed'       => round($left + $paid, 2),
                'left'       => $left,
                'at'         => $p['paid_at'],
                'methods'    => (string) $p['methods']
            ];
        }

        foreach ($this->qZCross($ids, $branchId, $until) as $x) {
            $report['cross'][] = [
                'id'       => (int) $x['id'],
                'folio'    => $this->saleFolio($x['sale_type_id'], $x['folio'], $x['id']),
                'customer' => trim((string) $x['customer']),
                'branch'   => trim((string) $x['branch']),
                'total'    => round((float) $x['total'], 2),
                'amount'   => round((float) $x['amount'], 2),
                'left'     => max(round((float) $x['total'] - (float) $x['paid_upto'], 2), 0)
            ];
        }

        return $report;
    }

    // -- Lista de días (visor de Cortes) --

    // Los días con turnos o con cierre en el periodo, cerrados y por cerrar, del más reciente al más viejo.
    public function lsDays() {
        $fail = $this->needTickets() ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            [$from, $to]   = $this->postRange(true);   // turnos: por día de operación
            [$cFrom, $cTo] = $this->postRange();       // cierres: por su fecha
            $branchId      = $this->branchId();
            $turns         = [];
            $closures      = [];

            foreach ($this->qTurnList($branchId, $from, $to, $this->dayShift()) as $t) {
                $turns[$this->opDate($t['opened_at'])][] = $t;
            }

            // La lista viene del cierre más nuevo al más viejo: el primero de cada fecha es el vigente.
            foreach ($this->qClosureList($branchId, $cFrom, $cTo) as $c) {
                $date = substr((string) $c['closure_date'], 0, 10);

                if (!isset($closures[$date])) $closures[$date] = $c;
            }

            $dates = array_unique(array_merge(array_keys($turns), array_keys($closures)));
            rsort($dates);

            $items = array_map(function ($date) use ($turns, $closures) {
                return $this->dayItem($date, $turns[$date] ?? [], $closures[$date] ?? null);
            }, $dates);

            $pending = count(array_filter($items, function ($d) { return !$d['closed']; }));

            return ['status' => 200, 'items' => $items, 'count' => count($items), 'pending' => $pending, 'branch' => $this->scope()['branch']];
        }, 'No se pudieron leer los días.');
    }

    /*  Un día cerrado muestra lo vendido de su cierre (la foto); uno sin cerrar, lo vivo.
        difference: lo que sobró o faltó en caja, sumando sus turnos cerrados. */
    private function dayItem($date, array $turns, $closure) {
        $live    = 0;
        $diff    = 0;
        $open    = 0;
        $counts  = 0;
        $tickets = 0;

        foreach ($turns as $t) {
            $live    += (float) $t['sold'];
            $tickets += (int) $t['tickets'];

            if ($t['status'] === 'open') {
                $open++;
                continue;
            }

            $counts++;
            $diff += (float) $t['counted_cash'] - (float) $t['expected_cash'];
        }

        $live = round($live, 2);
        $info = $closure ? $this->closureInfo($closure) : null;

        return [
            'date'       => $date,
            'closed'     => (bool) $info,
            'folio'      => $info ? $info['folio'] : '',
            'closed_at'  => $info ? $info['closed_at'] : null,
            'closed_by'  => $info ? $info['closed_by'] : '',
            'note'       => $info ? $info['note'] : '',
            'sold'       => $info ? $info['total'] : $live,
            'live'       => $live,
            'changed'    => $info && $turns && abs($live - $info['total']) >= 0.005,
            'turns'      => count($turns) ?: ($info ? $info['turns'] : 0),
            'tickets'    => $tickets,
            'open_turns' => $open,
            'difference' => $counts ? round($diff, 2) : null
        ];
    }

    // Lo del día en vivo, con la misma forma que la foto de un cierre.
    private function dayStats($branchId, $from, $to) {
        $totals = $this->qDayTotals($branchId, $from, $to) ?: [];
        $get    = function ($key) use ($totals) {
            return isset($totals[$key]) ? $totals[$key] : 0;
        };

        return $this->summaryOf(
            $this->qDayMethods($branchId, $from, $to),
            $this->qDayStatuses($branchId, $from, $to),
            [
                'subtotal'        => (float) $get('subtotal'),
                'discount'        => (float) $get('discount'),
                'tip'             => (float) $get('tip'),
                'total'           => (float) $get('total'),
                'orders_count'    => (int) $get('orders_count'),
                'sales_count'     => (int) $get('sales_count'),
                'cancelled_count' => (int) $get('cancelled_count'),
                'first_folio'     => $get('first_id') ? (string) $get('first_id') : '',
                'last_folio'      => $get('last_id') ? (string) $get('last_id') : ''
            ]
        );
    }

    private function closureStats($closure) {
        return $this->summaryOf(
            $this->qClosureMethods((int) $closure['id']),
            $this->qClosureStatuses((int) $closure['id']),
            [
                'subtotal'        => (float) $closure['subtotal'],
                'discount'        => (float) $closure['discount'],
                'tip'             => (float) $closure['tip'],
                'total'           => (float) $closure['total'],
                'orders_count'    => (int) $closure['orders_count'],
                'sales_count'     => (int) $closure['sales_count'],
                'cancelled_count' => (int) $closure['cancelled_count'],
                'first_folio'     => (string) $closure['first_folio'],
                'last_folio'      => (string) $closure['last_folio']
            ]
        );
    }

    // Cobrado y efectivo salen de los renglones por método, vivos o de la foto.
    private function summaryOf($methods, $statuses, $base) {
        $collected = 0;
        $cash      = 0;

        foreach ($methods as &$method) {
            $method['amount']   = round((float) $method['amount'], 2);
            $method['tip']      = round((float) ($method['tip'] ?? 0), 2);
            $method['payments'] = (int) $method['payments'];
            $collected += $method['amount'];

            if ((int) $method['is_cash'] === 1) $cash += $method['amount'];
        }
        unset($method);

        foreach ($statuses as &$status) {
            $status['amount'] = round((float) $status['amount'], 2);
            $status['orders'] = (int) $status['orders'];
        }
        unset($status);

        foreach (['subtotal', 'discount', 'tip', 'total'] as $key) $base[$key] = round($base[$key], 2);

        return array_merge($base, [
            'collected' => round($collected, 2),
            'cash'      => round($cash, 2),
            'methods'   => $methods,
            'statuses'  => $statuses
        ]);
    }

    private function closureInfo($closure) {
        $turns = (int) $closure['turns_count'] ?: (int) $closure['total_shifts'];

        return [
            'id'            => (int) $closure['id'],
            'folio'         => (string) $closure['folio'],
            'closed_at'     => $closure['created_at'],
            'closed_by'     => trim((string) $closure['closed_by']),
            'reopened_at'   => $closure['reopened_at'],
            'reopened_by'   => trim((string) $closure['reopened_by']),
            'reopen_reason' => (string) $closure['reopen_reason'],
            'note'          => (string) $closure['note'],
            'total'         => round((float) $closure['total'], 2),
            'turns'         => $turns
        ];
    }

    private function dayWarnings($day, $turns) {
        $warnings = [];
        $open     = array_filter($turns, function ($t) { return !$t['closed']; });

        if (!$turns) $warnings[] = 'No hubo turnos este día.';

        foreach ($open as $turn) {
            $warnings[] = 'El turno ' . $turn['folio'] . ' sigue abierto: ciérralo antes de cerrar el día.';
        }

        // Aviso, no candado: el día se cierra con lo vivo; recalcular deja turno y día iguales.
        foreach ($turns as $turn) {
            if (!$turn['changed']) continue;

            $warnings[] = 'El turno ' . $turn['folio'] . ' cambió después de su corte (' . money($turn['sold']) . ' » ' . money($turn['live']) . '): recalcúlalo para que cuadre con el día.';
        }

        $undelivered = $this->qDayUndelivered($this->branchId(), $day);

        if ($undelivered > 0) {
            $warnings[] = $undelivered . ($undelivered === 1 ? ' pedido con entrega este día sigue' : ' pedidos con entrega este día siguen') . ' sin entregar.';
        }

        return $warnings;
    }

    // root: la pantalla le enseña «Reabrir día» (apagado con su motivo si no se puede); a nadie más.
    private function dayCan($day, $closure, $turns, $pending) {
        $create = $this->need('create') === null;
        $root   = $this->isRoot();

        $close  = $create ? $this->closeBlock($day, $closure, $turns, $pending) : 'Tu rol no puede cerrar el día.';
        $reopen = $root ? $this->dayReopenBlock($closure, $day) : 'Solo root puede reabrir el día.';

        return [
            'close'         => $close === '',
            'close_reason'  => $close,
            'reopen'        => $reopen === '',
            'reopen_reason' => $reopen,
            'root'          => $root
        ];
    }

    // '' = se puede cerrar. $turns trae 'folio' y 'closed' o 'status'.
    private function closeBlock($day, $closure, $turns, $pending) {
        if ($closure) return 'El día ya está cerrado.';
        if (!$turns)  return 'No hay un turno cerrado este día: no hay nada que cerrar.';

        $open = [];

        foreach ($turns as $turn) {
            $isOpen = isset($turn['status']) ? $turn['status'] === 'open' : !$turn['closed'];

            if ($isOpen) $open[] = $turn['folio'];
        }

        if ($open) {
            return (count($open) === 1 ? 'Cierra primero el turno ' : 'Cierra primero los turnos ') . implode(', ', $open) . '.';
        }

        if ($day === $this->opToday() && $pending) {
            return 'Cierra primero el día ' . dmy($pending[0]['date']) . '.';
        }

        return '';
    }

    /*  '' = se puede reabrir. Un día pasado reabierto vuelve a «pendiente»: no frena el turno
        abierto, pero sí abrir el siguiente y cerrar hoy. Por eso solo dentro de la ventana de
        pendientes: más atrás nadie lo vería y se quedaría abierto. */
    private function dayReopenBlock($closure, $day) {
        if (!$closure) return 'El día no está cerrado.';

        $oldest = date('Y-m-d', strtotime($this->opToday() . ' -' . self::PENDING_WINDOW . ' days'));

        if ($day < $oldest) return 'Solo se reabren los días de las últimas ' . self::PENDING_WINDOW . ' jornadas: este ya es historia.';

        return '';
    }

    // -- Cerrar --

    public function closeDay() {
        $fail = $this->need('create', 'cerrar el día') ?: $this->needBranch();
        if ($fail) return $fail;

        $token = $this->post('token');
        $again = $this->tokenResult($token);
        if ($again) return $again;

        $today = $this->opToday();
        $day   = $this->postDate('date', '');
        $note  = trim((string) preg_replace('/\s+/u', ' ', $this->post('note')));
        $note  = $note === '' ? null : $note;

        if ($day === '')                return $this->fail(422, 'Falta el día que se cierra.');
        if ($day > $today)              return $this->fail(422, 'No se puede cerrar un día que no ha llegado.');
        if ($this->tooLong($note, 255)) return $this->fail(422, 'La nota admite hasta 255 caracteres.');

        $answer = $this->attempt(function () use ($day, $today, $note) {
            return $this->transaction(function () use ($day, $today, $note) {
                $branchId      = $this->branchId();
                [$from, $to]   = $this->opRange($day);    // los turnos del día de operación
                [$cFrom, $cTo] = $this->dayRange($day);   // el cierre se guarda con la fecha (closure_date = $cFrom)

                $turns = $this->qLockDayTurns($branchId, $from, $to);

                if ($this->qLockDayClosure($branchId, $cFrom, $cTo)) return $this->fail(409, 'El día ' . dmy($day) . ' ya está cerrado.');

                $block = $this->closeBlock($day, null, $turns, $day === $today ? $this->pendingDays() : []);
                if ($block !== '') return $this->fail(409, $block);

                $stats   = $this->dayStats($branchId, $from, $to);
                $turnIds = array_map(function ($t) { return (int) $t['id']; }, $turns);

                $this->must($this->qCreateClosure([
                    'values' => [
                        'note', 'first_folio', 'last_folio', 'sales_count', 'cancelled_count', 'orders_count', 'turns_count',
                        'subtotal', 'discount', 'tax', 'tip', 'total', 'total_shifts', 'total_cash', 'cash_in', 'cash_out',
                        'closure_date', 'branch_id', 'user_id', 'active'
                    ],
                    'data'   => [
                        $note, $stats['first_folio'] ?: null, $stats['last_folio'] ?: null,
                        $stats['sales_count'], $stats['cancelled_count'], $stats['orders_count'], count($turnIds),
                        $stats['subtotal'], $stats['discount'], 0, $stats['tip'], $stats['total'], count($turnIds), $stats['cash'], 0, 0,
                        $cFrom, $branchId, $this->userId() ?: null, 1
                    ]
                ]), 'closeDay');

                $id = $this->qLastInsertId();

                $this->must($this->qUpdateClosure([
                    'values' => ['folio', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [(string) $id, $id]
                ]), 'closeDay folio');

                $byMethod = [];

                foreach ($stats['methods'] as $method) {
                    $byMethod[] = [$id, $method['id'] !== null ? (int) $method['id'] : null, $method['source'], $method['payments'], $method['amount'], $method['tip'], 1];
                }

                if ($byMethod) {
                    $this->must($this->qCreateClosurePayment([
                        'values' => ['daily_closure_id', 'payment_method_id', 'source', 'payments_count', 'amount', 'tip', 'active'],
                        'data'   => $byMethod
                    ]), 'closeDay daily_closure_payment');
                }

                $byStatus = [];

                foreach ($stats['statuses'] as $status) {
                    $byStatus[] = [$id, $status['id'] !== null ? (int) $status['id'] : null, $status['amount'], 1];
                }

                if ($byStatus) {
                    $this->must($this->qCreateClosureStatus([
                        'values' => ['daily_closure_id', 'sale_status_id', 'amount', 'active'],
                        'data'   => $byStatus
                    ]), 'closeDay daily_closure_status');
                }

                $this->must($this->qLinkClosure($id, $turnIds), 'closeDay ligas');

                return $this->ok('Día ' . dmy($day) . ' cerrado: ' . money($stats['total']) . ' vendido y ' . money($stats['collected']) . ' cobrado.', [
                    'id' => $id
                ]);
            });
        }, 'No se pudo cerrar el día.');

        if ($answer['status'] === 200) {
            $answer['brief'] = $this->turnBrief();
            $answer['day']   = $this->dayBrief();
        }

        $this->rememberToken($token, $answer);

        // Cierre del dia por WhatsApp, ya guardado (nunca tumba el cierre). Con las cifras del Corte Z, como alpha.
        if ($answer['status'] === 200) {
            session_write_close();
            $this->notifyDay($day, $note, function () use ($day) {
                $branchId    = $this->branchId();
                [$from, $to] = $this->opRange($day);

                return $this->dayReport($branchId, $to, $this->dayTurns($branchId, $from, $to));
            });
        }

        return $answer;
    }

    // -- Reabrir --

    // Solo root: un día cerrado ya no lo reabre Dueño ni Supervisor.
    public function reopenDay() {
        if (!$this->isRoot()) return $this->fail(403, 'Solo root puede reabrir el día.');

        $fail = $this->needBranch();
        if ($fail) return $fail;

        $day    = $this->postDate('date', '');
        $reason = trim((string) preg_replace('/\s+/u', ' ', $this->post('reason')));

        if ($day === '')                  return $this->fail(422, 'Falta el día que se reabre.');
        if ($reason === '')               return $this->fail(422, 'Escribe por qué se reabre el día.');
        if ($this->tooLong($reason, 200)) return $this->fail(422, 'El motivo admite hasta 200 caracteres.');

        $answer = $this->attempt(function () use ($day, $reason) {
            return $this->transaction(function () use ($day, $reason) {
                [$from, $to] = $this->dayRange($day);

                $closure = $this->qLockDayClosure($this->branchId(), $from, $to);

                $block = $this->dayReopenBlock($closure, $day);
                if ($block !== '') return $this->fail(409, $block);

                $id = (int) $closure['id'];

                $this->must($this->qUpdateClosure([
                    'values' => ['reopened_at = NOW()', 'reopened_user_id', 'reopen_reason', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$this->userId() ?: null, $reason, $id]
                ]), 'reopenDay');

                $this->must($this->qUnlinkClosure($id), 'reopenDay ligas');

                $again = $day < $this->opToday() ? ' Ciérralo otra vez antes de abrir el siguiente turno.' : '';

                return $this->ok('Día ' . dmy($day) . ' reabierto.' . $again, ['id' => $id]);
            });
        }, 'No se pudo reabrir el día.');

        if ($answer['status'] === 200) {
            $answer['brief'] = $this->turnBrief();
            $answer['day']   = $this->dayBrief();
        }

        return $answer;
    }
}

// La lista y el modo Detallado son del visor de Cortes: entran por pos-tickets.
$opc   = isset($_POST['opc']) ? (string) $_POST['opc'] : '';
$visor = $opc === 'lsDays' || ($opc === 'getDay' && ($_POST['detail'] ?? '') === '1');

Permission::dispatch(new ctrl(), $visor ? core::TICKETS : core::SECTION);
