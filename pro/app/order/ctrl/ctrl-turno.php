<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-order.php';
require_once __DIR__ . '/../mdl/mdl-whatsapp.php';

/*  Pedidos › turno de caja: abrir, corte Z y reabrir.

    Reglas que no se ven en el codigo de un vistazo:
      - Un solo turno abierto por sucursal. El fondo inicial es opcional: vacío = $0.
      - Esperado en caja = fondo + pagos en efectivo del turno (payment.turn_id).
      - Vendido = total de pedidos y ventas del turno en Pendiente o Pagado.
      - El corte Z congela el turno: guarda contado, esperado y vendido en turn y
        rehace sus renglones de turn_payment (por metodo, con lo contado de cada
        forma de pago en counted) y turn_status (por estado).
      - Un turno de otro dia se puede cerrar; crear y cobrar lo piden cerrado.
      - Reabrir: solo el ultimo turno de la sucursal, abierto HOY, sin otro abierto,
        con motivo. El motivo se acumula en reopen_reason con fecha y hora.
      - Dia de caja (ctrl-cierre): con el dia de hoy cerrado o un dia anterior sin
        cerrar no se abre turno; con el dia cerrado tampoco se reabre uno.
      - Un turno cerrado se lee de su foto (turn y turn_status), no en vivo: un
        pedido que se cobra, edita o cancela despues no mueve su corte. Si lo vivo
        ya no coincide, la vista lo avisa (changed) y Recalcular rehace la foto.
      - Recalcular: turno cerrado y su dia sin cerrar. Lo contado, las fechas y
        quien cerro no cambian. La nota queda en reopen_reason con fecha y hora.
      - Corregir turno (fixCount), como «Modificar datos del turno» de Soft
        Restaurant: turno cerrado, tambien con su dia cerrado (el cierre del
        dia lee lo declarado de sus turnos), sin motivo y sin reabrir.
        Sobrescribe lo declarado (turn_payment.counted y turn.counted_cash);
        lo cobrado, lo esperado, las fechas y quien cerro no cambian. Lo que
        cambio queda como una linea en reopen_reason con fecha y hora.

    Permisos: abrir y cerrar = create (la cajera). Reabrir, recalcular y
    corregir turno = «Reabrir o recalcular turno» (core::TURN_FIX; desde el
    17/12/2026 solo el Dueño, y root siempre). Eliminar un turno abierto y
    vacío (deleteTurn) = Dueño o root, como el administrador de alpha.
    La vista previa e Imprimir del módulo Cierre de turno = «Ver e imprimir el
    corte de turno» (core::TURN_PRINT; el Cajero no la tiene). Con el turno
    todavía abierto, además «Ver corte del turno abierto» (core::TURN_PREVIEW). */
class ctrl extends core {
    use WhatsAppNotices;

    const MAX_CASH = 1000000;

    // -- Lectura --

    // Sin id: el turno abierto; si no hay, el ultimo cerrado.
    public function getTurn() {
        $fail = ($this->post('detail') === '1' ? $this->needTickets() : $this->need('show')) ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $branchId = $this->branchId();
            $open     = $this->qOpenTurn($branchId);

            if ($id > 0) {
                $turn = $this->qGetTurn($id, $branchId);

                if (!$turn) return $this->fail(404, "El turno {$id} no existe en " . $this->scope()['branch'] . '.');
            } else {
                $turn = $open ? $this->qGetTurn((int) $open['id'], $branchId) : $this->qLastTurn($branchId);
            }

            // company y logo: el encabezado del ticket del corte (formato de alpha).
            // shift: el modo Detallado de ese ticket (lo piden el módulo de cierre y el visor).
            // En el módulo (shift=1), solo con TURN_PRINT; el de un turno abierto, además con TURN_PREVIEW.
            $preview = $turn && $this->need(self::TURN_PRINT) === null && ($turn['status'] !== 'open' || $this->need(self::TURN_PREVIEW) === null);
            $shift   = $turn && (($this->post('shift') === '1' && $preview) || $this->post('detail') === '1');
            $can     = $this->turnCan($turn, $open);
            $view    = $turn ? $this->turnView($turn) : null;

            // fix_rows: lo que abre «Corregir turno» (lo declarado y lo esperado); solo a quien lo puede corregir.
            if ($view && $can['fix_count']) $view['fix_rows'] = $this->fixRows($turn);

            return [
                'status'  => 200,
                'branch'  => $this->scope()['branch'],
                'company' => $this->scope()['company'],
                'logo'    => $this->companyLogo(),
                'user'    => isset($_SESSION['user']) ? trim((string) $_SESSION['user']) : '',
                'today'  => $this->opToday(),
                'turn'   => $view,
                'detail' => $turn && $this->post('detail') === '1' ? $this->cutDetail([(int) $turn['id']]) : null,
                'shift'  => $shift ? $this->shiftDetail($turn) : null,
                'brief'  => $this->turnBrief(),
                'day'    => $this->dayBrief(),
                'can'    => $can
            ];
        }, 'No se pudo leer el turno.');
    }

    // Solo el turno abierto y el día: la franja de caja lo pide tras cada guardado
    // para que «Vendido» y los conteos no se queden viejos. Sin el corte completo.
    public function getBrief() {
        $fail = $this->need('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            return ['status' => 200, 'brief' => $this->turnBrief(), 'day' => $this->dayBrief()];
        }, 'No se pudo leer el turno.');
    }

    // -- Lista de turnos (visor de Cortes) --

    public function lsTurns() {
        $fail = $this->needTickets() ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            [$from, $to] = $this->postRange(true);

            $items   = array_map([$this, 'turnItem'], $this->qTurnList($this->branchId(), $from, $to, $this->dayShift()));
            $changed = count(array_filter($items, function ($t) { return $t['changed']; }));

            return ['status' => 200, 'items' => $items, 'count' => count($items), 'changed' => $changed, 'branch' => $this->scope()['branch']];
        }, 'No se pudieron leer los turnos.');
    }

    // -- Turnos de un día (módulo «Cierre de turno», como alpha) --

    // El selector de turnos del módulo. Lo usa la cajera: pide 'show' de Pedidos, no 'pos-tickets'.
    public function lsDayTurns() {
        $fail = $this->need('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            // Fecha = día de operación (Configuración › Turnos de caja): con el de 6:00 AM, el turno de la 1:00 AM es de ayer.
            $today = $this->opToday();
            $day   = $this->postDate('date', $today);

            if ($day > $today) $day = $today;

            [$from, $to] = $this->opRange($day);

            $items = array_map([$this, 'turnItem'], $this->qTurnList($this->branchId(), $from, $to, $this->dayShift()));

            return ['status' => 200, 'date' => $day, 'today' => $today, 'items' => $items, 'day' => $this->dayBrief()];
        }, 'No se pudieron leer los turnos.');
    }

    /*  Un turno cerrado muestra lo vendido de su corte; 'live' es lo de hoy.
        changed: lo vivo ya no cuadra con el corte (aviso rápido; el modal compara todo). */
    private function turnItem($t) {
        $closed = $t['status'] !== 'open';
        $live   = round((float) $t['sold'], 2);
        $cut    = round((float) $t['total_sales'], 2);

        return [
            'id'           => (int) $t['id'],
            'folio'        => (string) $t['folio'],
            'closed'       => $closed,
            'op_day'       => $this->opDate($t['opened_at']),   // el día de operación al que pertenece
            'opened_at'    => $t['opened_at'],
            'closed_at'    => $t['closed_at'],
            'opened_by'    => trim((string) $t['opened_by']),
            'closed_by'    => trim((string) $t['closed_by']),
            'opening_cash' => round((float) $t['opening_cash'], 2),
            'sold'         => $closed ? $cut : $live,
            'live'         => $live,
            'tickets'      => (int) $t['tickets'],
            'changed'      => $closed && abs($live - $cut) >= 0.005,
            'difference'   => $closed ? round((float) $t['counted_cash'] - (float) $t['expected_cash'], 2) : null,
            'reopened'     => !empty($t['reopened_at']),
            'day_closed'   => (int) $t['day_closed'] > 0
        ];
    }

    private function turnView($turn) {
        $id      = (int) $turn['id'];
        $closed  = $turn['status'] !== 'open';
        $opening = (float) $turn['opening_cash'];
        $stats   = $this->turnStats($id, $opening);

        $totals = $closed
            ? ['total_sales' => (float) $turn['total_sales'], 'orders_count' => (int) $turn['orders_count'], 'sales_count' => (int) $turn['sales_count']]
            : $stats['totals'];

        $expected = $closed ? (float) $turn['expected_cash'] : $stats['expected'];
        $counted  = $closed ? (float) $turn['counted_cash'] : null;
        $cut      = $closed ? $this->cutStatuses($id) : [];
        $changed  = $closed ? $this->turnDrift($turn, $stats, $cut) : null;
        $prev     = $this->prevSales($turn);
        $settled  = count(array_filter($prev, function ($s) { return $s['left'] <= 0; }));

        return [
            'id'            => $id,
            'folio'         => (string) $turn['folio'],
            'status'        => (string) $turn['status'],
            'closed'        => $closed,
            'old'           => $this->turnOld($turn['opened_at']),
            'op_day'        => $this->opDate($turn['opened_at']),   // su día de operación: el que elige el módulo
            'opened_at'     => $turn['opened_at'],
            'closed_at'     => $turn['closed_at'],
            'reopened_at'   => $turn['reopened_at'],
            'opened_by'     => trim((string) $turn['opened_by']),
            'closed_by'     => trim((string) $turn['closed_by']),
            'reopened_by'   => trim((string) $turn['reopened_by']),
            'reopen_reason' => (string) $turn['reopen_reason'],
            'opening_cash'  => $opening,
            'cash_sales'    => $stats['cash_sales'],
            'collected'     => $stats['collected'],
            'expected_cash' => $expected,
            'counted_cash'  => $counted,
            'difference'    => $closed ? round($counted - $expected, 2) : null,
            'total_sales'   => round((float) $totals['total_sales'], 2),
            'orders_count'  => (int) $totals['orders_count'],
            'sales_count'   => (int) $totals['sales_count'],
            'methods'       => $stats['methods'],
            'counts'        => $this->turnCounts($turn, $stats),
            'statuses'      => $changed ? $cut : $stats['statuses'],
            'changed'       => $changed,
            // Abonos a pedidos de otros turnos: cuántos, cuánto y cuántos quedaron liquidados (ticket de alpha).
            'prev'          => [
                'orders'  => count($prev),
                'amount'  => round(array_sum(array_column($prev, 'paid')), 2),
                'settled' => $settled,
                'pending' => count($prev) - $settled
            ]
        ];
    }

    // -- Ticket de alpha: modo Detallado --

    /*  Lo que alpha detalla en su «Cierre x turno»: los pedidos del turno con lo
        cobrado de cada uno en él, los abonos a pedidos de otros turnos (debía,
        abonó, quedó) y lo que otra sucursal cobró de pedidos de este turno.
        Es en vivo, como en alpha: la foto del corte Z solo guarda totales. */
    private function shiftDetail($turn) {
        $id = (int) $turn['id'];

        $orders = array_map(function ($s) {
            return [
                'folio'     => $this->saleFolio($s['sale_type_id'], $s['folio'], $s['id']),
                'customer'  => trim((string) $s['customer']),
                'order'     => (int) $s['sale_type_id'] === 1,
                'status_id' => (int) $s['sale_status_id'],
                'subtotal'  => round((float) $s['subtotal'], 2),
                'discount'  => round(abs((float) $s['discount']), 2),
                'total'     => round((float) $s['total'], 2),
                'paid'      => round((float) $s['paid'], 2)
            ];
        }, $this->qShiftSales($id));

        $cross = array_map(function ($p) {
            return [
                'folio'    => $this->saleFolio($p['sale_type_id'], $p['folio'], $p['id']),
                'customer' => trim((string) $p['customer']),
                'branch'   => trim((string) $p['branch']),
                'amount'   => round((float) $p['amount'], 2)
            ];
        }, $this->qShiftCrossPayments($id, $this->branchId()));

        return ['orders' => $orders, 'prev' => $this->prevSales($turn), 'cross' => $cross];
    }

    /*  Un renglón por pedido de otro turno abonado aquí (folio con su P o V). left = el saldo que le
        quedó al cierre (o ahora, si sigue abierto); owed = lo que debía antes de
        este abono. origin solo cuando el pedido es de otra sucursal. */
    private function prevSales($turn) {
        $until = $turn['status'] !== 'open' && !empty($turn['closed_at']) ? (string) $turn['closed_at'] : date('Y-m-d H:i:s');
        $home  = $this->branchId();

        return array_map(function ($s) use ($home) {
            $paid = round((float) $s['paid'], 2);
            $left = max(0, round((float) $s['total'] - (float) $s['paid_upto'], 2));

            return [
                'folio'    => $this->saleFolio($s['sale_type_id'], $s['folio'], $s['id']),
                'customer' => trim((string) $s['customer']),
                'origin'   => (int) $s['branch_id'] !== $home ? trim((string) $s['origin']) : '',
                'total'    => round((float) $s['total'], 2),
                'paid'     => $paid,
                'owed'     => round($left + $paid, 2),
                'left'     => $left
            ];
        }, $this->qShiftPrevSales((int) $turn['id'], $until));
    }

    // La foto por estado del corte Z. orders = null: turn_status no guarda cuántos.
    private function cutStatuses($turnId) {
        return array_map(function ($row) {
            return ['id' => $row['id'], 'name' => $row['name'], 'orders' => null, 'amount' => round((float) $row['amount'], 2)];
        }, $this->qTurnCutStatuses($turnId));
    }

    /*  null = el corte coincide con sus pedidos. Si no, las cifras en vivo
        (vendido, conteos y esperado) para avisar y para recalcular. */
    private function turnDrift($turn, $stats, $cut) {
        $live = [
            'total_sales'   => round((float) $stats['totals']['total_sales'], 2),
            'orders_count'  => (int) $stats['totals']['orders_count'],
            'sales_count'   => (int) $stats['totals']['sales_count'],
            'expected_cash' => $stats['expected']
        ];

        $same = abs($live['total_sales'] - (float) $turn['total_sales']) < 0.005
            && $live['orders_count'] === (int) $turn['orders_count']
            && $live['sales_count'] === (int) $turn['sales_count']
            && abs($live['expected_cash'] - (float) $turn['expected_cash']) < 0.005
            && $this->amountsById($stats['statuses']) == $this->amountsById($cut);

        return $same ? null : $live;
    }

    // [estado => importe] sin renglones en cero, para comparar la foto con lo vivo.
    private function amountsById($rows) {
        $amounts = [];

        foreach ($rows as $row) {
            if (abs((float) $row['amount']) >= 0.005) $amounts[(int) $row['id']] = round((float) $row['amount'], 2);
        }

        ksort($amounts);

        return $amounts;
    }

    // Lo que se calcula en vivo de payment y sale.
    private function turnStats($turnId, $opening) {
        $methods   = $this->qTurnMethods($turnId);
        $cash      = 0;
        $collected = 0;

        foreach ($methods as &$method) {
            $method['amount']   = round((float) $method['amount'], 2);
            $method['payments'] = (int) $method['payments'];
            $collected += $method['amount'];

            if ((int) $method['is_cash'] === 1) $cash += $method['amount'];
        }
        unset($method);

        $statuses = $this->qTurnStatuses($turnId);

        foreach ($statuses as &$status) {
            $status['amount'] = round((float) $status['amount'], 2);
            $status['orders'] = (int) $status['orders'];
        }
        unset($status);

        $totals = $this->qTurnTotals($turnId) ?: ['total_sales' => 0, 'orders_count' => 0, 'sales_count' => 0];

        return [
            'methods'    => $methods,
            'statuses'   => $statuses,
            'totals'     => $totals,
            'cash_sales' => round($cash, 2),
            'collected'  => round($collected, 2),
            'expected'   => round($opening + $cash, 2)
        ];
    }

    // -- Conteo de caja --

    /*  Un renglón por forma de pago dada de alta en la sucursal (más las que se
        cobraron en el turno sin estar en la lista), con lo esperado: lo cobrado y,
        en efectivo, también el fondo. Monedero (PUNTOS) no se cuenta: no es dinero
        en caja. Un turno cerrado lee lo que guardó su corte (turn_payment.counted);
        si no se contó nada, [] y el ticket se queda con el esperado de efectivo. */
    private function turnCounts($turn, $stats) {
        $opening = round((float) $turn['opening_cash'], 2);

        if ($turn['status'] !== 'open') {
            $rows = array_values(array_filter($this->qTurnCutPayments((int) $turn['id']), function ($row) {
                return $row['id'] !== null && $row['code'] !== 'PUNTOS';
            }));

            $counted = array_filter($rows, function ($row) { return $row['counted'] !== null; });

            $rows = array_map(function ($row) { return array_merge($row, $this->methodLook($row)); }, $rows);

            return $counted ? $this->countRows($rows, $opening) : [];
        }

        $list = [];

        foreach ($this->qPaymentMethods($this->branchId()) as $method) {
            $list[(int) $method['id']] = ['id' => $method['id'], 'name' => $method['name'], 'is_cash' => $method['is_cash'], 'amount' => 0, 'counted' => null] + $this->methodLook($method);
        }

        foreach ($stats['methods'] as $method) {
            if ($method['id'] === null || $method['code'] === 'PUNTOS') continue;

            $id = (int) $method['id'];

            if (!isset($list[$id])) $list[$id] = ['id' => $id, 'name' => $method['name'], 'is_cash' => $method['is_cash'], 'amount' => 0, 'counted' => null];

            $list[$id]['amount'] = (float) $method['amount'];
        }

        return $this->countRows(array_values($list), $opening);
    }

    /*  Lo que abre «Corregir turno» en un turno cerrado: las formas de su corte
        con lo declarado y lo esperado, y las de la sucursal que no están en él
        (esperado $0, sin declarar). Sin Monedero. El orden de la declaración al
        cerrar (turnCounts): las de la sucursal y después las que solo están en
        el corte. El fondo va al primer efectivo (countRows). */
    private function fixRows($turn) {
        $cut = [];

        foreach ($this->qTurnCutPayments((int) $turn['id']) as $row) {
            if ($row['id'] !== null && $row['code'] !== 'PUNTOS') $cut[(int) $row['id']] = $row;
        }

        $list = [];

        foreach ($this->qPaymentMethods($this->branchId()) as $method) {
            $id     = (int) $method['id'];
            $row    = $cut[$id] ?? ['id' => $id, 'name' => $method['name'], 'is_cash' => $method['is_cash'], 'amount' => 0, 'counted' => null];
            $list[] = array_merge($row, $this->methodLook($method));

            unset($cut[$id]);
        }

        foreach ($cut as $row) $list[] = array_merge($row, $this->methodLook($row));

        return $this->countRows($list, round((float) $turn['opening_cash'], 2));
    }

    /*  Lo declarado contra la lista de formas ($list: id, is_cash, expected y
        counted vigente). Una forma que no llega en $counts se queda como estaba.
        rows: cada forma con lo nuevo y su diferencia. counted_cash: el efectivo
        declarado (un efectivo vacío cuenta lo esperado; todo vacío = lo
        esperado, la regla de siempre). gap: declarado - esperado de las formas
        declaradas. any: se declaró al menos una. */
    private function declareMath(array $list, array $counts, $expectedCash) {
        $rows  = [];
        $cash  = 0;
        $blind = true;
        $gap   = 0;
        $any   = false;

        foreach ($list as $row) {
            $value = array_key_exists($row['id'], $counts) ? $counts[$row['id']] : $row['counted'];

            $rows[] = array_merge($row, ['counted' => $value, 'difference' => $value === null ? null : round($value - $row['expected'], 2)]);

            if ($value !== null) {
                $any  = true;
                $gap += $value - $row['expected'];
            }

            if (!$row['is_cash']) continue;

            $cash += $value ?? $row['expected'];

            if ($value !== null) $blind = false;
        }

        return [
            'rows'         => $rows,
            'counted_cash' => $blind ? round((float) $expectedCash, 2) : round($cash, 2),
            'gap'          => round($gap, 2),
            'any'          => $any
        ];
    }

    /*  Ícono y color de la forma de pago como en Catálogo › Formas de pago
        (ctrl-metodos-pago › iconFor/methodCell): sin ícono elegido, el de su tipo;
        color solo si es #RRGGBB. Vacío = la declaración pone el suyo. */
    private function methodLook($method) {
        $kinds = ['efectivo' => 'banknote', 'tarjeta' => 'credit-card', 'transferencia' => 'arrow-left-right', 'vales' => 'ticket', 'puntos' => 'star'];
        $icon  = trim((string) ($method['icon'] ?? ''));
        $kind  = trim((string) ($method['kind'] ?? ''));
        $color = trim((string) ($method['color'] ?? ''));

        if ($icon === '' && isset($kinds[$kind])) $icon = $kinds[$kind];

        return ['icon' => $icon, 'color' => preg_match('/^#[0-9A-Fa-f]{6}$/', $color) ? strtoupper($color) : ''];
    }

    // El fondo va al primer efectivo. difference solo con contado (null = sin contar).
    private function countRows(array $rows, $opening) {
        $fund = $opening;
        $list = [];

        foreach ($rows as $row) {
            $cash     = (int) $row['is_cash'] === 1;
            $expected = round((float) $row['amount'] + ($cash ? $fund : 0), 2);
            $counted  = $row['counted'] === null ? null : round((float) $row['counted'], 2);

            if ($cash) $fund = 0;

            $list[] = [
                'id'         => (int) $row['id'],
                'name'       => trim((string) $row['name']),
                'is_cash'    => $cash,
                'expected'   => $expected,
                'counted'    => $counted,
                'difference' => $counted === null ? null : round($counted - $expected, 2),
                'icon'       => isset($row['icon']) ? $row['icon'] : '',
                'color'      => isset($row['color']) ? $row['color'] : ''
            ];
        }

        return $list;
    }

    /*  counts: JSON {id de la forma: "123.45" | ""}. Vacío = sin contar (null).
        false si algo no es una cantidad de $0 a MAX_CASH. */
    private function postCounts() {
        $raw = json_decode($this->post('counts', '{}'), true);

        if (!is_array($raw)) return false;

        $counts = [];

        foreach ($raw as $id => $value) {
            $text = is_scalar($value) ? trim((string) $value) : '';

            if ($text === '') {
                $counts[(int) $id] = null;
                continue;
            }

            $amount = $this->amountOf($text, null);

            if ($amount === null || $amount > self::MAX_CASH) return false;

            $counts[(int) $id] = $amount;
        }

        return $counts;
    }

    private function turnCan($turn, $open) {
        $create = $this->need('create') === null;
        $boss   = $this->need(self::TURN_FIX) === null;
        $reopen = $boss ? $this->reopenBlock($turn, $open) : 'Tu rol no puede reabrir turnos.';
        $recalc = $boss ? $this->recalcBlock($turn) : 'Tu rol no puede recalcular turnos.';
        $fix    = $boss ? $this->fixBlock($turn) : 'Tu rol no puede corregir turnos.';
        $day    = $create && !$open ? $this->dayBlock() : '';
        $drop   = $this->dropBlock($turn);

        // print_cut: la vista previa y el Imprimir del módulo Cierre de turno (sin ella no se ven nunca).
        // preview: además, verlos con el turno todavía abierto.
        return [
            'open'          => $create && !$open && $day === '',
            'open_reason'   => $day,
            'close'         => $create && $turn && $turn['status'] === 'open',
            'print_cut'     => $this->need(self::TURN_PRINT) === null,
            'preview'       => $this->need(self::TURN_PREVIEW) === null,
            'reopen'        => $reopen === '',
            'reopen_reason' => $reopen,
            'recalc'        => $recalc === '',
            'recalc_reason' => $recalc,
            'fix_count'     => $fix === '',
            'fix_reason'    => $fix,
            // Eliminar el turno vacío (como alpha): solo el Dueño o root; si no se puede, ni se ofrece.
            'delete'        => $drop === ''
        ];
    }

    /*  '' = se puede eliminar el turno (como alpha › deleteShift): abierto y
        sin ningún movimiento, p. ej. abierto por error. Solo el Dueño o root. */
    private function dropBlock($turn) {
        if (!$this->isOwner())          return 'Solo el Dueño o root (Developer) eliminan turnos.';
        if (!$turn)                     return 'No hay turno elegido.';
        if ($turn['status'] !== 'open') return 'Solo se elimina un turno abierto; uno cerrado ya tiene su corte.';

        if ($this->qTurnActivity((int) $turn['id']) > 0) return 'El turno tiene pedidos o cobros: ciérralo en lugar de eliminarlo.';

        return '';
    }

    // '' = se puede corregir el turno. Como Soft, también con su día cerrado: el cierre del día lee lo declarado de sus turnos.
    private function fixBlock($turn) {
        if (!$turn)                       return 'No hay turno elegido.';
        if ($turn['status'] !== 'closed') return 'La declaración se hace al cerrar el turno.';

        return '';
    }

    // '' = se puede recalcular. Con el día cerrado su foto manda: primero se reabre el día.
    private function recalcBlock($turn) {
        if (!$turn || $turn['status'] !== 'closed') return 'El turno no está cerrado.';

        $day = $this->opDate($turn['opened_at']);

        if ($this->dayClosedOn($day)) return 'El día ' . dmy($day) . ' ya se cerró: para recalcular este turno reabre primero el día.';

        return '';
    }

    // '' = se puede reabrir. Si no, el motivo en una frase.
    private function reopenBlock($turn, $open) {
        if (!$turn || $turn['status'] !== 'closed') return 'El turno no está cerrado.';
        if ($open) return 'Ya hay un turno abierto en esta sucursal.';
        if ((int) $turn['id'] !== $this->qLastTurnId($this->branchId())) return 'Solo se reabre el último turno de la sucursal.';
        if ($this->turnOld($turn['opened_at'])) return 'Solo se reabre un turno que se abrió hoy.';
        if ($this->dayClosedToday()) return 'El día de hoy ya se cerró: reabre primero el día.';

        return '';
    }

    // -- Abrir --

    public function openTurn() {
        $fail = $this->need('create', 'abrir turnos') ?: $this->needBranch();
        if ($fail) return $fail;

        $token = $this->post('token');
        $again = $this->tokenResult($token);
        if ($again) return $again;

        $cash = $this->amountOf($this->post('opening_cash'), 0);

        if ($cash === null)          return $this->fail(422, 'El fondo inicial no es una cantidad válida.');
        if ($cash > self::MAX_CASH) return $this->fail(422, 'El fondo inicial no puede pasar de ' . money(self::MAX_CASH) . '.');

        $answer = $this->attempt(function () use ($cash) {
            return $this->transaction(function () use ($cash) {
                $open = $this->qLockOpenTurn($this->branchId());

                if ($open) return $this->fail(409, 'Ya hay un turno abierto en esta sucursal (turno ' . $open['folio'] . ').');

                $day = $this->dayBlock();
                if ($day !== '') return $this->fail(409, $day);

                $this->must($this->qCreateTurn([
                    'values' => ['branch_id', 'user_id', 'opening_cash', 'status', 'active'],
                    'data'   => [$this->branchId(), $this->userId() ?: null, $cash, 'open', 1]
                ]), 'openTurn');

                $id = $this->qLastInsertId();

                $this->must($this->qUpdateTurn([
                    'values' => ['folio', 'opened_at = NOW()', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [(string) $id, $id]
                ]), 'openTurn folio');

                return $this->ok("Turno {$id} abierto con " . money($cash) . ' de fondo.', ['id' => $id]);
            });
        }, 'No se pudo abrir el turno.');

        // day: abrir suma un turno al día y la franja lo cuenta para «Cierre del día».
        if ($answer['status'] === 200) {
            $answer['brief'] = $this->turnBrief();
            $answer['day']   = $this->dayBrief();
        }

        $this->rememberToken($token, $answer);

        return $answer;
    }

    // -- Cerrar (corte Z) --

    public function closeTurn() {
        $fail = $this->need('create', 'cerrar turnos') ?: $this->needBranch();
        if ($fail) return $fail;

        $id    = $this->postId();
        $token = $this->post('token');

        $again = $this->tokenResult($token);
        if ($again) return $again;

        /*  El conteo de caja va por forma de pago (counts) y es opcional, como alpha,
            que no contaba la caja. Lo contado queda en turn_payment.counted (NULL =
            sin contar). counted_cash = el efectivo contado; sin contarlo guarda lo
            esperado y la diferencia queda en $0: la misma regla con la que se
            migraron los turnos de alpha (foto-cortes-alpha). */
        $counts = $this->postCounts();

        if ($id <= 0)          return $this->fail(422, 'Falta el turno.');
        if ($counts === false) return $this->fail(422, 'Revisa el conteo: cada forma de pago lleva una cantidad de $0.00 a ' . money(self::MAX_CASH) . '.');

        $answer = $this->attempt(function () use ($id, $counts) {
            return $this->transaction(function () use ($id, $counts) {
                $turn = $this->qLockTurn($id, $this->branchId());

                if (!$turn)                     return $this->fail(404, "El turno {$id} no existe en " . $this->scope()['branch'] . '.');
                if ($turn['status'] !== 'open') return $this->fail(409, 'El turno ' . $turn['folio'] . ' ya está cerrado.');

                $stats  = $this->turnStats($id, (float) $turn['opening_cash']);
                $totals = $stats['totals'];

                // Solo cuentan las formas de la lista del módulo (turnCounts); lo demás se ignora.
                // Efectivo: lo contado, y lo esperado de un efectivo que se dejó vacío.
                $math     = $this->declareMath($this->turnCounts($turn, $stats), $counts, $stats['expected']);
                $declared = $math['rows'];
                $byMethod = [];

                foreach ($declared as $row) $byMethod[$row['id']] = $row['counted'];

                $counted    = $math['counted_cash'];
                $difference = round($counted - $stats['expected'], 2);
                $gap        = $math['gap'];
                $any        = $math['any'];

                $this->saveCutRows($id, $stats, $byMethod);

                $this->must($this->qUpdateTurn([
                    'values' => [
                        'counted_cash', 'expected_cash', 'total_sales', 'orders_count', 'sales_count',
                        'status', 'closed_at = NOW()', 'close_user_id', 'updated_at = NOW()'
                    ],
                    'where'  => ['id'],
                    'data'   => [
                        $counted, $stats['expected'], round((float) $totals['total_sales'], 2), (int) $totals['orders_count'], (int) $totals['sales_count'],
                        'closed', $this->userId() ?: null, $id
                    ]
                ]), 'closeTurn');

                $text = $any ? $this->differenceText($gap) : 'Se cerró sin contar la caja.';

                // counted: se contó al menos una forma de pago; gap = contado - esperado de las contadas.
                // difference: la del efectivo (counted_cash - expected_cash).
                // counts: cada forma con lo esperado al cerrar y lo declarado; el aviso de cerrado
                // enseña su faltante o sobrante (la declaración es a ciegas).
                return $this->ok('Turno ' . $turn['folio'] . ' cerrado. ' . $text, [
                    'id'         => $id,
                    'difference' => $difference,
                    'gap'        => $gap,
                    'counted'    => $any,
                    'counts'     => $declared
                ]);
            });
        }, 'No se pudo cerrar el turno.');

        // day: cerrar suma un turno cerrado al día y la franja enciende «Cierre del día» (orderTurn.dayReady).
        if ($answer['status'] === 200) {
            $answer['brief'] = $this->turnBrief();
            $answer['day']   = $this->dayBrief();
        }

        $this->rememberToken($token, $answer);

        // Corte Z por WhatsApp, ya con el turno guardado (nunca tumba el cierre).
        if ($answer['status'] === 200) {
            session_write_close();
            $this->notifyTurn((int) $answer['id']);
        }

        return $answer;
    }

    private function differenceText($difference) {
        if (abs($difference) < 0.005) return 'La caja cuadra.';

        return ($difference > 0 ? 'Sobran ' : 'Faltan ') . money(abs($difference)) . '.';
    }

    /*  Rehace los renglones de la foto: apaga los de antes y escribe por método y por estado.
        $counted: [id de la forma => contado | null]. null (recalcular) = conserva lo
        contado al cerrar. Una forma contada sin cobros en el turno queda con amount 0. */
    private function saveCutRows($id, $stats, $counted = null) {
        if ($counted === null) {
            $counted = [];

            foreach ($this->qTurnCutPayments($id) as $row) {
                if ($row['id'] !== null) $counted[(int) $row['id']] = $row['counted'] === null ? null : (float) $row['counted'];
            }
        }

        $this->must($this->qUpdateTurnPayment([
            'values' => ['active', 'updated_at = NOW()'],
            'where'  => ['turn_id'],
            'data'   => [0, $id]
        ]), 'saveCutRows turn_payment');

        $this->must($this->qUpdateTurnStatus([
            'values' => ['active', 'updated_at = NOW()'],
            'where'  => ['turn_id'],
            'data'   => [0, $id]
        ]), 'saveCutRows turn_status');

        $byMethod = [];
        $seen     = [];

        foreach ($stats['methods'] as $method) {
            $mid = $method['id'] !== null ? (int) $method['id'] : null;

            $byMethod[] = [$id, $mid, $method['amount'], $mid !== null && isset($counted[$mid]) ? $counted[$mid] : null, 1];

            if ($mid !== null) $seen[$mid] = true;
        }

        foreach ($counted as $mid => $value) {
            if ($value !== null && !isset($seen[$mid])) $byMethod[] = [$id, (int) $mid, 0, $value, 1];
        }

        if ($byMethod) {
            $this->must($this->qCreateTurnPayment([
                'values' => ['turn_id', 'payment_method_id', 'amount', 'counted', 'active'],
                'data'   => $byMethod
            ]), 'saveCutRows turn_payment insert');
        }

        $byStatus = [];

        foreach ($stats['statuses'] as $status) {
            $byStatus[] = [$id, $status['id'] !== null ? (int) $status['id'] : null, $status['amount'], 1];
        }

        if ($byStatus) {
            $this->must($this->qCreateTurnStatus([
                'values' => ['turn_id', 'sale_status_id', 'amount', 'active'],
                'data'   => $byStatus
            ]), 'saveCutRows turn_status insert');
        }
    }

    // -- Corregir turno --

    /*  «Corregir turno» (TURN_FIX: Dueño y Supervisor), como «Modificar datos
        del turno» de Soft Restaurant: sobrescribe lo declarado de un turno
        cerrado, sin motivo, sin reabrir y también con su día cerrado. counts
        como closeTurn; una forma que no llega se queda como estaba. Lo nuevo
        queda en turn_payment.counted y turn.counted_cash; lo que cambió, como una
        línea en reopen_reason («Reaperturas y recálculos» del corte). Lo
        cobrado, lo esperado, las fechas y quien cerró no cambian. */
    public function fixCount() {
        $fail = $this->need(self::TURN_FIX, 'corregir turnos') ?: $this->needBranch();
        if ($fail) return $fail;

        $id    = $this->postId();
        $token = $this->post('token');

        $again = $this->tokenResult($token);
        if ($again) return $again;

        $counts = $this->postCounts();

        if ($id <= 0)          return $this->fail(422, 'Falta el turno.');
        if ($counts === false) return $this->fail(422, 'Revisa lo declarado: cada forma de pago lleva una cantidad de $0.00 a ' . money(self::MAX_CASH) . '.');

        $answer = $this->attempt(function () use ($id, $counts) {
            return $this->transaction(function () use ($id, $counts) {
                $turn = $this->qLockTurn($id, $this->branchId());

                if (!$turn) return $this->fail(404, "El turno {$id} no existe en " . $this->scope()['branch'] . '.');

                $block = $this->fixBlock($turn);
                if ($block !== '') return $this->fail(409, $block);

                $expected = (float) $turn['expected_cash'];
                $list     = $this->fixRows($turn);
                $after    = $this->declareMath($list, $counts, $expected);
                $changes  = [];

                // Mismo orden que $list: renglón por renglón, lo que cambió.
                foreach ($after['rows'] as $i => $row) {
                    $old = $list[$i]['counted'];
                    $new = $row['counted'];

                    if ($old === null && $new === null) continue;
                    if ($old !== null && $new !== null && abs($old - $new) < 0.005) continue;

                    $changes[] = ['id' => $row['id'], 'name' => $row['name'], 'before' => $old, 'after' => $new];
                }

                if (!$changes) return $this->fail(422, 'No cambiaste nada: escribe lo correcto en la forma de pago que estaba mal.');

                // Lo nuevo en el renglón de la forma en el corte; si no tiene (no se cobró ni se declaró), uno con cobrado $0.
                $cut = [];

                foreach ($this->qTurnCutPayments($id) as $row) {
                    if ($row['id'] !== null) $cut[(int) $row['id']] = true;
                }

                foreach ($changes as $change) {
                    if (isset($cut[$change['id']])) {
                        $this->must($this->qUpdateTurnPayment([
                            'values' => ['counted', 'updated_at = NOW()'],
                            'where'  => ['turn_id', 'payment_method_id', 'active = 1'],
                            'data'   => [$change['after'], $id, $change['id']]
                        ]), 'fixCount turn_payment');

                        continue;
                    }

                    $this->must($this->qCreateTurnPayment([
                        'values' => ['turn_id', 'payment_method_id', 'amount', 'counted', 'active'],
                        'data'   => [$id, $change['id'], 0, $change['after'], 1]
                    ]), 'fixCount turn_payment insert');
                }

                // El rastro, como Recalcular: «02/12/2026 9:40 AM · Corregido por …: Efectivo $4,500.00 » $450.00».
                $stamp = date('d/m/Y g:i A') . ' · ' . $this->fixNote($changes);
                $prior = trim((string) $turn['reopen_reason']);
                $notes = $prior === '' ? $stamp : $prior . "\n" . $stamp;

                $this->must($this->qUpdateTurn([
                    'values' => ['counted_cash', 'reopen_reason', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$after['counted_cash'], $notes, $id]
                ]), 'fixCount turn');

                // Las palabras de Soft al guardar. counted: quedó declarada al menos una forma;
                // gap = declarado - esperado de las declaradas (la regla del cierre).
                return $this->ok('Datos del turno actualizados', [
                    'id'      => $id,
                    'folio'   => (string) $turn['folio'],
                    'gap'     => $after['gap'],
                    'counted' => $after['any'],
                    'counts'  => $after['rows']
                ]);
            });
        }, 'No se pudo corregir el turno.');

        $this->rememberToken($token, $answer);

        return $answer;
    }

    // La línea del rastro: quién corrigió y cada forma que cambió, lo de antes » lo de ahora.
    private function fixNote(array $changes) {
        $amount = function ($value) { return $value === null ? 'sin declarar' : money($value); };
        $lines  = array_map(function ($c) use ($amount) {
            return $c['name'] . ' ' . $amount($c['before']) . ' » ' . $amount($c['after']);
        }, $changes);
        $who    = isset($_SESSION['user']) ? trim((string) $_SESSION['user']) : '';

        return ($who !== '' ? 'Corregido por ' . $who : 'Corregido') . ': ' . implode(' · ', $lines);
    }

    // -- Recalcular --

    public function recalcTurn() {
        $fail = $this->need(self::TURN_FIX, 'recalcular turnos') ?: $this->needBranch();
        if ($fail) return $fail;

        $id    = $this->postId();
        $token = $this->post('token');

        $again = $this->tokenResult($token);
        if ($again) return $again;

        if ($id <= 0) return $this->fail(422, 'Falta el turno.');

        $answer = $this->attempt(function () use ($id) {
            return $this->transaction(function () use ($id) {
                $turn = $this->qLockTurn($id, $this->branchId());

                if (!$turn) return $this->fail(404, "El turno {$id} no existe en " . $this->scope()['branch'] . '.');

                $block = $this->recalcBlock($turn);
                if ($block !== '') return $this->fail(409, $block);

                $stats = $this->turnStats($id, (float) $turn['opening_cash']);
                $live  = $this->turnDrift($turn, $stats, $this->cutStatuses($id));

                if (!$live) return $this->ok('El turno ' . $turn['folio'] . ' ya coincide con sus pedidos.', ['id' => $id, 'unchanged' => true]);

                $this->saveCutRows($id, $stats);

                $note  = 'Recalculado: vendido ' . money($turn['total_sales']) . ' » ' . money($live['total_sales']);
                $note .= abs($live['expected_cash'] - (float) $turn['expected_cash']) >= 0.005
                    ? ' · esperado ' . money($turn['expected_cash']) . ' » ' . money($live['expected_cash'])
                    : '';

                $stamp = date('d/m/Y g:i A') . ' · ' . $note;
                $prior = trim((string) $turn['reopen_reason']);
                $notes = $prior === '' ? $stamp : $prior . "\n" . $stamp;

                $this->must($this->qUpdateTurn([
                    'values' => ['expected_cash', 'total_sales', 'orders_count', 'sales_count', 'reopen_reason', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$live['expected_cash'], $live['total_sales'], $live['orders_count'], $live['sales_count'], $notes, $id]
                ]), 'recalcTurn');

                return $this->ok('Turno ' . $turn['folio'] . ' recalculado. ' . $note . '.', ['id' => $id]);
            });
        }, 'No se pudo recalcular el turno.');

        $this->rememberToken($token, $answer);

        return $answer;
    }

    // -- Reabrir --

    public function reopenTurn() {
        $fail = $this->need(self::TURN_FIX, 'reabrir turnos') ?: $this->needBranch();
        if ($fail) return $fail;

        $id     = $this->postId();
        $reason = trim((string) preg_replace('/\s+/u', ' ', $this->post('reason')));

        if ($id <= 0)                     return $this->fail(422, 'Falta el turno.');
        if ($reason === '')               return $this->fail(422, 'Escribe por qué se reabre el turno.');
        if ($this->tooLong($reason, 200)) return $this->fail(422, 'El motivo admite hasta 200 caracteres.');

        $answer = $this->attempt(function () use ($id, $reason) {
            return $this->transaction(function () use ($id, $reason) {
                $turn = $this->qLockTurn($id, $this->branchId());

                if (!$turn) return $this->fail(404, "El turno {$id} no existe en " . $this->scope()['branch'] . '.');

                $block = $this->reopenBlock($turn, $this->qLockOpenTurn($this->branchId()));
                if ($block !== '') return $this->fail(409, $block);

                $stamp = date('d/m/Y g:i A') . ' · ' . $reason;
                $prior = trim((string) $turn['reopen_reason']);
                $notes = $prior === '' ? $stamp : $prior . "\n" . $stamp;

                $this->must($this->qUpdateTurn([
                    'values' => ['status', 'reopened_at = NOW()', 'reopened_user_id', 'reopen_reason', 'closed_at', 'close_user_id', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => ['open', $this->userId() ?: null, $notes, null, null, $id]
                ]), 'reopenTurn');

                return $this->ok('Turno ' . $turn['folio'] . ' reabierto.', ['id' => $id]);
            });
        }, 'No se pudo reabrir el turno.');

        if ($answer['status'] === 200) $answer['brief'] = $this->turnBrief();

        return $answer;
    }

    // -- Eliminar un turno vacío --

    /*  Como alpha (deleteShift): el turno abierto sin pedidos ni cobros (abierto
        por error) se elimina en lugar de cerrarlo en $0. Borrado lógico
        (active = 0): sale de las listas y del selector; quién y cuándo quedan en
        reopen_reason. Solo el Dueño o root (dropBlock), aunque la pantalla ya
        esconda el botón. */
    public function deleteTurn() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        if (!$this->isOwner()) return $this->fail(403, 'Solo el Dueño o root (Developer) eliminan turnos.');

        $id = $this->postId();
        if ($id <= 0) return $this->fail(422, 'Falta el turno.');

        $answer = $this->attempt(function () use ($id) {
            return $this->transaction(function () use ($id) {
                $turn = $this->qLockTurn($id, $this->branchId());

                if (!$turn) return $this->fail(404, "El turno {$id} no existe en " . $this->scope()['branch'] . '.');

                $block = $this->dropBlock($turn);
                if ($block !== '') return $this->fail(409, $block);

                $who   = isset($_SESSION['user']) ? trim((string) $_SESSION['user']) : '';
                $stamp = date('d/m/Y g:i A') . ' · Eliminado (turno vacío)' . ($who !== '' ? ' por ' . $who : '');
                $prior = trim((string) $turn['reopen_reason']);

                $this->must($this->qUpdateTurn([
                    'values' => ['active', 'reopen_reason', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [0, $prior === '' ? $stamp : $prior . "\n" . $stamp, $id]
                ]), 'deleteTurn');

                return $this->ok('Turno ' . $turn['folio'] . ' eliminado.', ['id' => $id]);
            });
        }, 'No se pudo eliminar el turno.');

        // Sin ese turno la sucursal queda sin turno: la franja y «Cierre del día» lo ven.
        if ($answer['status'] === 200) {
            $answer['brief'] = $this->turnBrief();
            $answer['day']   = $this->dayBrief();
        }

        return $answer;
    }
}

// La lista y el modo Detallado son del visor de Cortes: entran por pos-tickets.
$opc   = isset($_POST['opc']) ? (string) $_POST['opc'] : '';
$visor = $opc === 'lsTurns' || ($opc === 'getTurn' && ($_POST['detail'] ?? '') === '1');

Permission::dispatch(new ctrl(), $visor ? core::TICKETS : core::SECTION);
