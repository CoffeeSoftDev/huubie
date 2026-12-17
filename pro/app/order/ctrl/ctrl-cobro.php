<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-order.php';
require_once __DIR__ . '/../mdl/mdl-whatsapp.php';

/*  Pedidos › cobrar (Etapa 3).

    Reglas que no se ven en el codigo de un vistazo:
      - Cobrar exige el turno de HOY abierto: cada pago entra al turno abierto de
        la sucursal (payment.turn_id), no al turno en que se capturo el pedido.
      - Varios metodos en un cobro (hasta 6, sin repetir). En efectivo se guarda
        lo recibido y el cambio; en los demas lo recibido es el monto.
      - Nunca se cobra de mas: la suma no pasa del saldo.
      - El estado lo pone el dinero (statusFor): sin pagos Cotizacion, con saldo
        Pendiente, sin saldo Pagado. Lo que mande el navegador no cuenta.
      - Descuento: uno por pedido, con motivo y tope (max_percent sobre el subtotal).
        Aplicarlo = «Aplicar descuento» (core::APPLY_DISCOUNT, Dueño y Supervisor);
        cambiar o quitar el que ya tiene = «Editar descuento» (EDIT_DISCOUNT, Dueño).
        Un motivo con requires_authorization (Cortesía) lo autoriza ahí mismo
        quien tiene «Autorizar descuento» (core::AUTH_DISCOUNT) con su
        contraseña: authorizeDiscount da un pase que viaja como auth.
        El total nuevo no puede quedar por debajo de lo ya abonado.
        Si el pedido es de un turno o dia cerrado, el descuento lo autoriza quien
        tiene «Editar corte cerrado» (moneyBlock): mueve lo vendido de ese corte.
      - Quitar el descuento (como alpha): quien edita pedidos, en una cotizacion o
        un pendiente; el total vuelve al subtotal. Un pendiente de un corte
        cerrado lo autoriza Dueño o Supervisor (core::undiscountBlock).
      - Quitar un pago = borrado logico (active 0 + deleted_at) con motivo y solo
        con permiso delete. Un pago de un turno cerrado no se quita: se reabre antes.
      - Cambiar la forma de un pago (como alpha): quien tiene «Cambiar forma de
        pago» (core::PAY_METHOD), solo con el turno de ese pago abierto y con su
        contraseña. El importe no cambia.
      - La ventana de pagos (payOptions) abre aunque no se pueda cobrar: trae los
        pagos del pedido y dice en can_pay / pay_block por que no (rol, pedido o
        turno). Quien decide de verdad son payOrder y deletePayment.
      - Pedido nuevo con anticipo (payDraft): la ventana abre ANTES de guardar.
        El pedido lo crea addOrder solo al confirmar el cobro; si se cierra la
        ventana no queda nada guardado.
      - La observacion del cobro va pegada al concepto del pago
        (payment.description): «Abono · Ref. 4471».
      - Se valida todo ANTES de la primera escritura: transaction() solo deshace
        si algo lanza una excepcion. */
class ctrl extends core {
    use WhatsAppNotices;

    const MAX_PAYMENTS = 6;
    const MAX_AMOUNT   = 1000000;
    const MAX_NOTE     = 200;

    // -- Ventana de pagos --

    // La abre quien cobra o quien ve el dinero del pedido. Sin saldo o sin turno abre en consulta.
    public function payOptions() {
        $access = $this->need('create') === null ? null : $this->need('show', 'ver los pagos de un pedido');
        $fail   = $access ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        // Pedido de otra sucursal: se abre en la suya. Cobrar o quitar pagos lo decide la regla de alpha.
        $fail = $this->adoptOrderBranch($id, null);
        if ($fail) return $fail;

        return $this->attempt(function () use ($id) {
            $order = $id > 0 ? $this->qGetOrder($id, $this->branchId()) : null;

            if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

            $foreign = $this->branchId() !== $this->homeBranchId()
                ? $this->foreignBlock('pay', $this->branchId(), $this->scope()['branch'])
                : '';

            $total    = round((float) $order['total'], 2);
            $paid     = round((float) $order['paid'], 2);
            $branches = $this->payBranches();
            $stop  = $foreign !== '' ? ['kind' => 'role', 'title' => 'Solo consulta', 'message' => $foreign, 'day' => false] : $this->payStop($order);
            $alive = (int) $order['sale_status_id'] !== self::CANCELLED;
            $given = (int) $order['delivery_status'] === 1;

            return [
                'status' => 200,
                'order'  => [
                    'id'              => (int) $order['id'],
                    'folio'           => $order['folio'] ?: $order['id'],
                    'customer'        => $order['customer'],
                    'phone'           => $order['phone'],
                    'status_id'       => (int) $order['sale_status_id'],
                    'status'          => $order['status'],
                    'cancelled'       => !$alive,
                    'delivered'       => $given,
                    'subtotal'        => round((float) $order['subtotal'], 2),
                    'discount_amount' => round((float) $order['discount_amount'], 2),
                    'discount_reason' => $order['discount_reason'],
                    // Para abrir «Cambiar descuento» con lo que tiene (EDIT_DISCOUNT).
                    'discount_reason_id' => (int) $order['discount_reason_id'],
                    'discount_percent'   => round((float) $order['discount_percent'], 2),
                    'total'           => $total,
                    'paid'            => $paid,
                    'balance'         => round($total - $paid, 2),
                    'delivery_date'   => (string) $order['delivery_date']
                ],
                'payments'      => $this->markForeignPayments($this->qPayments($id)),
                'can_pay'       => $stop === null,
                'pay_block'     => $stop,
                // La misma regla que el detalle (orderCan): entregado o cancelado no suelta pagos.
                'can_delete'    => $alive && !$given && $foreign === '' && $this->need('delete') === null,
                'methods'       => $this->qPaymentMethods($this->branchId()),
                'reasons'       => $this->qDiscountReasons($this->companyId()),
                'authorizers'   => $this->discountAuthorizers(self::SECTION),
                'user_id'       => $this->userId(),
                'self_auth'     => $this->selfAuthorizes(),   // el Dueño que cobra autoriza él mismo, sin contraseña
                'disc_block'    => $this->moneyBlock($order),
                // Aplicar = Dueño y Supervisor; cambiar el que ya tiene = el Dueño (17/12/2026).
                'can_discount'      => $this->need(self::APPLY_DISCOUNT) === null,
                'can_edit_discount' => $this->need(self::EDIT_DISCOUNT) === null,
                'turn'          => $this->turnBrief(),
                'branch_id'     => $this->branchId(),
                'branches'      => $branches,
                'pick_branch'   => count($branches) > 1,   // false = solo la de origen: no está asignado a otra
                // ¿A dónde entra el dinero? (como Ventas): los bancos de «Nueva cuenta»; las cuentas van en cada sucursal.
                'banks'           => $this->bankList(),
                'can_add_account' => $this->canAddBankAccount()
            ];
        }, 'No se pudieron abrir los pagos.');
    }

    // Pedido nuevo con anticipo: la ventana abre ANTES de guardar. Sin pedido todavía: sin pagos
    // ni descuento previo. El pedido lo crea addOrder (ctrl-pedidos) al confirmar el cobro.
    public function payDraft() {
        $fail = $this->need('create', 'cobrar pedidos') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $stop     = $this->turnStop();
            $branches = $this->payBranches();

            return [
                'status'        => 200,
                'payments'      => [],
                'can_pay'       => $stop === null,
                'pay_block'     => $stop,
                'can_delete'    => false,
                'methods'       => $this->qPaymentMethods($this->branchId()),
                'reasons'       => $this->qDiscountReasons($this->companyId()),
                'authorizers'   => $this->discountAuthorizers(self::SECTION),
                'user_id'       => $this->userId(),
                'self_auth'     => $this->selfAuthorizes(),
                'disc_block'    => '',
                'can_discount'      => $this->need(self::APPLY_DISCOUNT) === null,
                'can_edit_discount' => false,   // un pedido nuevo todavía no tiene descuento que cambiar
                'turn'          => $this->turnBrief(),
                'branch_id'     => $this->branchId(),
                'branches'      => $branches,
                'pick_branch'   => count($branches) > 1,
                'banks'           => $this->bankList(),
                'can_add_account' => $this->canAddBankAccount()
            ];
        }, 'No se pudieron abrir los pagos.');
    }

    /*  Sucursales donde se puede cobrar el pedido (como alpha): cada una con su
        turno, lo que le impide cobrar (block) y sus formas de pago. Así la
        ventana cambia de sucursal sin volver a preguntar. Solo van la del
        pedido (la de origen) y aquellas donde el usuario está asignado
        (canPickBranch): en las demás no puede cobrar. */
    // session = la de la sesión (homeBranchId), aunque el pedido sea de otra: ahí se abre turno.
    private function payBranches() {
        $session = $this->homeBranchId();
        $list    = [];

        foreach ($this->qCompanyBranches($this->companyId()) as $branch) {
            $id   = (int) $branch['id'];

            if ($id !== $this->branchId() && !$this->canPickBranch($id)) continue;

            $turn = $this->qOpenTurn($id);
            $stop = $this->needTurn($id, $branch['name']);

            $list[] = [
                'id'      => $id,
                'name'    => $branch['name'],
                'session' => $id === $session,
                'turn'    => $turn ? [
                    'id'        => (int) $turn['id'],
                    'folio'     => (string) $turn['folio'],
                    'opened_at' => (string) $turn['opened_at'],
                    'opened_by' => trim((string) $turn['opened_by']),
                    'old'       => substr((string) $turn['opened_at'], 0, 10) !== date('Y-m-d')
                ] : null,
                'block'    => $stop ? ['title' => $stop['title'], 'message' => $stop['message'], 'day' => !empty($stop['day'])] : null,
                'methods'  => $this->qPaymentMethods($id),
                // Las cuentas bancarias que ve esa sucursal: a donde entra lo de tarjeta y transferencia.
                'accounts' => $this->bankAccountsOf($id)
            ];
        }

        return $list;
    }

    // -- Cuentas destino --

    // Nueva cuenta desde el cobro, como en Ventas: de la sucursal que cobra (pay_branch). Solo Dueño y Supervisor.
    public function addBankAccount() {
        $fail = $this->need('create', 'cobrar pedidos') ?: $this->needBranch();
        if ($fail) return $fail;

        if (!$this->canAddBankAccount()) return $this->fail(403, 'Solo el Dueño o el Supervisor dan de alta cuentas bancarias.');

        $branch = $this->payBranch();
        if (isset($branch['status'])) return $branch;

        return $this->bankAccountCreate($branch['id']);
    }

    /*  Cobrar en otra sucursal (cobro cruzado) solo donde el usuario está
        asignado: su rol ahí entra a Pedidos (viewBranches). Dueño y root, en
        todas. Sin ninguna otra, la ventana deja fija la de origen y payBranch
        no acepta otra. */
    private function canPickBranch($id) {
        return isset($this->viewBranches(self::SECTION)[(int) $id]);
    }

    // La sucursal que cobra: la que eligió la pantalla si es de la empresa y está activa.
    private function payBranch() {
        $id = $this->intOf($this->post('pay_branch'));

        if ($id === null || $id <= 0 || $id === $this->branchId()) {
            return ['id' => $this->branchId(), 'name' => $this->scope()['branch'], 'cross' => false];
        }

        $branch = $this->qBranch($id);

        if (!$branch || (int) $branch['company_id'] !== $this->companyId()) {
            return $this->fail(422, 'La sucursal que cobra ya no está disponible.');
        }

        if (!$this->canPickBranch($id)) {
            return $this->fail(403, "No estás asignado a {$branch['name']}: cobra en " . $this->scope()['branch'] . ' (la del pedido) o en una sucursal donde tengas acceso.');
        }

        return ['id' => $id, 'name' => $branch['name'], 'cross' => true];
    }

    // null = se puede cobrar. Si no, quien lo impide: el rol, el pedido o el turno.
    private function payStop($order) {
        if ($this->need('create') !== null) {
            return ['kind' => 'role', 'title' => 'Solo consulta', 'message' => 'Tu rol no puede cobrar pedidos en esta sucursal.', 'day' => false];
        }

        $block = $this->payBlock($order);

        if ($block !== '') {
            return ['kind' => 'order', 'title' => 'No se puede cobrar', 'message' => $block, 'day' => false];
        }

        return $this->turnStop();
    }

    // null = hay turno de hoy abierto. Si no, el aviso de turno que muestra la ventana de pagos.
    private function turnStop() {
        $closed = $this->needTurn();

        if ($closed) {
            return ['kind' => 'turn', 'title' => $closed['title'], 'message' => $closed['message'], 'day' => !empty($closed['day'])];
        }

        return null;
    }

    // -- Autorizar un descuento (Cortesía) --

    // Un Dueño o Supervisor con su contraseña, desde la ventana de pagos (core::discountAuthorize).
    public function authorizeDiscount() {
        $fail = $this->need('create', 'cobrar pedidos') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->discountAuthorize(self::SECTION);
    }

    // -- Cobrar --

    public function payOrder() {
        $fail = $this->need('create', 'cobrar pedidos') ?: $this->needBranch();
        if ($fail) return $fail;

        $id    = $this->postId();
        $token = $this->post('token');

        $again = $this->tokenResult($token);
        if ($again) return $again;

        if ($id <= 0) return $this->fail(422, 'Falta el pedido.');

        $fail = $this->adoptOrderBranch($id, 'pay');
        if ($fail) return $fail;

        $payments = $this->paymentsInput();
        if (isset($payments['status'])) return $payments;

        $discount = $this->discountInput();
        if (isset($discount['status'])) return $discount;

        // Aplicar un descuento = «Aplicar descuento» (Dueño y Supervisor); cambiar el que ya tiene = «Editar descuento» (Dueño).
        if ($discount !== null) {
            $fail = $discount['replace']
                ? $this->need(self::EDIT_DISCOUNT, 'cambiar descuentos')
                : $this->need(self::APPLY_DISCOUNT, 'aplicar descuentos');

            if ($fail) return $fail;
        }

        $note = trim((string) preg_replace('/\s+/u', ' ', $this->post('note')));

        if ($this->tooLong($note, self::MAX_NOTE)) return $this->fail(422, 'La observación admite hasta ' . self::MAX_NOTE . ' caracteres.');

        if (empty($payments) && $discount === null) return $this->fail(422, 'Escribe cuánto paga el cliente.');

        $branch = $this->payBranch();
        if (isset($branch['status'])) return $branch;

        $closed = $this->needTurn($branch['id'], $branch['cross'] ? $branch['name'] : '');
        if ($closed) return $closed;

        $answer = $this->attempt(function () use ($id, $payments, $discount, $note, $branch) {
            return $this->transaction(function () use ($id, $payments, $discount, $note, $branch) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                $block = $this->payBlock($order);
                if ($block !== '') return $this->fail(409, $block);

                $money = $discount !== null ? $this->moneyBlock($order) : '';
                if ($money !== '') return $this->fail(409, $money);

                $turn = $this->qLockOpenTurn($branch['id']);

                if (!$turn) {
                    return ['status' => 423, 'title' => 'Sin turno abierto', 'message' => $branch['cross']
                        ? 'El turno de ' . $branch['name'] . ' se cerró mientras cobrabas. Elige otra sucursal o pide que abran uno.'
                        : 'El turno se cerró mientras cobrabas. Abre uno nuevo e intenta otra vez.'];
                }

                $paidBefore = round((float) $order['paid'], 2);
                $total      = round((float) $order['total'], 2);
                $applied    = null;

                if ($discount !== null) {
                    $applied = $this->discountCheck($order, $discount, $paidBefore);
                    if (isset($applied['status'])) return $applied;

                    $total = $applied['total'];
                }

                $balance = round($total - $paidBefore, 2);
                $rows    = $this->paymentRows($payments, $balance, $branch['id']);
                if (isset($rows['status'])) return $rows;

                $paidNow = 0;
                $change  = 0;

                foreach ($rows as $row) {
                    $paidNow += $row['amount'];
                    $change  += $row['change'];
                }

                $paidNow = round($paidNow, 2);
                $paid    = round($paidBefore + $paidNow, 2);
                $left    = round($total - $paid, 2);
                $status  = $this->statusFor($total, $paid);

                if ($applied !== null) {
                    $this->must($this->qUpdateOrder([
                        'values' => ['discount_amount', 'discount_percent', 'discount_reason_id', 'discount_note', 'discount_user_id', 'total', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        // Cortesía: queda quien la autorizó con su contraseña; si no, quien la aplicó.
                        'data'   => [$applied['amount'], $applied['percent'], $applied['reason_id'], $applied['note'], $applied['auth'] ? $applied['auth']['user_id'] : ($this->userId() ?: null), $total, $id]
                    ]), 'payOrder discount');

                    $cutNote = (int) $order['sale_status_id'] === self::PENDING ? $this->cutNote($order) : '';

                    $this->log($id, 'discount', $applied['replaced'] ? 'Descuento cambiado' : 'Descuento', $applied['text'] . ' Total: ' . money($total) . '.' . ($cutNote !== '' ? ' ' . $cutNote : ''));
                }

                if ($rows) {
                    $description = $paid + 0.005 >= $total ? 'Liquidación' : ($paidBefore <= 0 ? 'Anticipo' : 'Abono');
                    $concept     = $note !== '' ? $description . ' · ' . $note : $description;
                    $now         = date('Y-m-d H:i:s');
                    $data        = [];

                    foreach ($rows as $row) {
                        $data[] = [
                            $id, $branch['id'], $this->userId() ?: null, (int) $turn['id'], $row['method_id'], $row['account_id'],
                            $row['amount'], $row['tendered'], $row['change'], $concept, $now, 1
                        ];
                    }

                    $this->must($this->qCreatePayment([
                        'values' => ['sale_id', 'branch_id', 'user_id', 'turn_id', 'payment_method_id', 'bank_account_id', 'amount', 'tendered_amount', 'change_amount', 'description', 'paid_at', 'active'],
                        'data'   => $data
                    ]), 'payOrder payment');

                    $remark = $note !== '' ? ' Observación: ' . $note . (preg_match('/[.!?]$/u', $note) ? '' : '.') : '';
                    $where  = $branch['cross'] ? ' Cobrado en ' . $branch['name'] . ', turno ' . $turn['folio'] . '.' : '';

                    $this->log($id, 'payment', $description, $this->paymentsText($rows) . ' ' . $this->leftText($left) . $where . $remark);
                }

                if ($status !== (int) $order['sale_status_id']) {
                    $this->must($this->qUpdateOrder([
                        'values' => ['sale_status_id', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        'data'   => [$status, $id]
                    ]), 'payOrder status');
                }

                $message = $rows
                    ? 'Cobro de ' . money($paidNow) . " registrado en P{$id}" . ($branch['cross'] ? ' (caja de ' . $branch['name'] . ').' : '.')
                    : ($applied && $applied['replaced'] ? "Descuento cambiado en P{$id}." : "Descuento aplicado en P{$id}.");

                return $this->ok($message, [
                    'id'      => $id,
                    'paid'    => $paidNow,
                    'change'  => round($change, 2),
                    'balance'     => $left,
                    'sale_status' => $status,
                    'first_payment' => (int) $order['sale_status_id'] === self::QUOTE && $status !== self::QUOTE
                ]);
            });
        }, 'No se pudo registrar el cobro.');

        // El cobro quedó: la autorización que usó (Cortesía) ya no sirve para otro.
        if ((int) ($answer['status'] ?? 0) === 200) $this->passSpend();

        $this->rememberToken($token, $answer);

        // El anticipo que vuelve pedido a la cotizacion: aviso por WhatsApp (nunca tumba el cobro).
        if (!empty($answer['first_payment'])) {
            session_write_close();
            $this->notifyOrder($id);
        }

        return $answer;
    }

    // -- Cobro: lectura y validacion --

    // [{method_id, amount, tendered}] limpio, o la respuesta 422. Sin pagos = [].
    private function paymentsInput() {
        $raw = $this->post('payments');

        if ($raw === '') return [];

        $list = $this->postedJson('payments');

        if ($list === null)                     return $this->fail(422, 'Los pagos llegaron mal. Recarga la página e intenta de nuevo.');
        if (count($list) > self::MAX_PAYMENTS) return $this->fail(422, 'Un cobro admite hasta ' . self::MAX_PAYMENTS . ' métodos de pago.');

        $clean = [];
        $seen  = [];

        foreach ($list as $item) {
            $methodId = is_array($item) && isset($item['method_id']) ? $this->intOf($item['method_id']) : null;
            $amount   = is_array($item) && isset($item['amount']) ? $this->amountOf($item['amount'], null) : null;
            $tendered = is_array($item) && isset($item['tendered']) ? $this->amountOf($item['tendered'], $amount) : $amount;
            $account  = is_array($item) && isset($item['account_id']) ? (int) $this->intOf($item['account_id']) : 0;

            if ($methodId === null || $methodId <= 0) return $this->fail(422, 'Elige el método de cada pago.');
            if ($amount === null || $amount <= 0)     return $this->fail(422, 'Cada pago necesita un monto mayor a $0.');
            if ($amount > self::MAX_AMOUNT || $tendered === null || $tendered > self::MAX_AMOUNT) {
                return $this->fail(422, 'Un pago no puede pasar de ' . money(self::MAX_AMOUNT) . '.');
            }

            if (isset($seen[$methodId])) return $this->fail(422, 'Usa cada método una sola vez por cobro.');

            $seen[$methodId] = true;
            $clean[]         = ['method_id' => $methodId, 'amount' => $amount, 'tendered' => $tendered, 'account_id' => $account];
        }

        return $clean;
    }

    // null = sin descuento. Si no: {reason_id, percent|amount, note} limpio, o la respuesta 422.
    private function discountInput() {
        if ($this->post('discount') === '') return null;

        $raw = $this->postedJson('discount');

        if ($raw === null) return $this->fail(422, 'El descuento llegó mal. Recarga la página e intenta de nuevo.');

        $reasonId = isset($raw['reason_id']) ? $this->intOf($raw['reason_id']) : null;
        $percent  = isset($raw['percent']) && $raw['percent'] !== '' ? $this->amountOf($raw['percent'], null) : null;
        $amount   = isset($raw['amount']) && $raw['amount'] !== '' ? $this->amountOf($raw['amount'], null) : null;
        $note     = isset($raw['note']) ? trim((string) preg_replace('/\s+/u', ' ', (string) $raw['note'])) : '';

        if ($reasonId === null || $reasonId <= 0) return $this->fail(422, 'Elige el motivo del descuento.');
        if ($percent === null && $amount === null) return $this->fail(422, 'Escribe el descuento en % o en pesos.');
        if ($percent !== null && $percent > 100)   return $this->fail(422, 'El descuento no puede pasar de 100 %.');
        if ($this->tooLong($note, 255))             return $this->fail(422, 'La nota del descuento admite hasta 255 caracteres.');

        return [
            'reason_id' => $reasonId, 'percent' => $percent, 'amount' => $amount, 'note' => $note === '' ? null : $note,
            'auth'      => isset($raw['auth']) ? (string) $raw['auth'] : '',
            // replace: cambia el descuento que ya tiene el pedido (EDIT_DISCOUNT, lo revisa payOrder).
            'replace'   => !empty($raw['replace'])
        ];
    }

    /*  Con el pedido bloqueado: el descuento ya calculado o la respuesta de error.
        Uno por pedido. Con replace (el Dueño, «Editar descuento») el nuevo toma
        el lugar del que ya tiene: el total sale del subtotal. */
    private function discountCheck($order, $discount, $paidBefore) {
        $had = round((float) $order['discount_amount'], 2);

        if ($had > 0 && !$discount['replace']) {
            return $this->fail(409, 'El pedido ya tiene un descuento de ' . money($had) . '. Solo se aplica uno.');
        }

        $reason = null;
        $before = null;

        foreach ($this->qDiscountReasons($this->companyId()) as $row) {
            if ((int) $row['id'] === $discount['reason_id']) $reason = $row;
            if ((int) $row['id'] === (int) ($order['discount_reason_id'] ?? 0)) $before = $row;
        }

        if (!$reason) return $this->fail(422, 'Ese motivo de descuento ya no existe.');

        $subtotal = round((float) $order['subtotal'], 2);
        $amount   = $discount['percent'] !== null ? round($subtotal * $discount['percent'] / 100, 2) : $discount['amount'];
        $cap      = round($subtotal * (float) $reason['max_percent'] / 100, 2);

        if ($amount <= 0) return $this->fail(422, 'El descuento tiene que ser mayor a $0.');

        if ($amount > $cap + 0.005) {
            return $this->fail(422, 'El motivo «' . $reason['name'] . '» permite hasta ' . (float) $reason['max_percent'] . ' % (' . money($cap) . ').');
        }

        $total = round(($had > 0 ? $subtotal : (float) $order['total']) - $amount, 2);

        if ($total < 0) return $this->fail(422, 'El descuento no puede ser mayor que el total.');

        if ($total + 0.005 < $paidBefore) {
            return $this->fail(409, 'Con ese descuento el total (' . money($total) . ') queda por debajo de lo ya abonado (' . money($paidBefore) . ').');
        }

        // Cortesía (o el motivo que pida autorización): el pase de quien autorizó, hasta el monto que autorizó.
        $auth = null;

        if ((int) $reason['requires_authorization'] === 1) {
            $auth = $this->discountPass($discount['auth'], $reason, $amount);
            if (isset($auth['status'])) return $auth;
        }

        $percent = $subtotal > 0 ? round($amount / $subtotal * 100, 2) : 0;
        $text    = 'Descuento de ' . money($amount) . ' (' . $percent . ' %) · Motivo: ' . $reason['name'] . '.';

        // El que tenía, para la bitácora.
        if ($had > 0) $text = 'Antes: ' . money($had) . ($before ? ' (' . $before['name'] . ')' : '') . '. Ahora: ' . lcfirst($text);

        if ($auth) $text .= ' Autorizó: ' . $auth['name'] . '.';
        if ($discount['note'] !== null) $text .= ' Nota: ' . $discount['note'] . '.';

        return [
            'reason_id' => (int) $reason['id'],
            'amount'    => $amount,
            'percent'   => $percent,
            'note'      => $discount['note'],
            'total'     => $total,
            'text'      => $text,
            'auth'      => $auth,
            'replaced'  => $had > 0
        ];
    }

    // Pagos contra los metodos de la base y el saldo. Devuelve los renglones o la respuesta de error.
    // $branchId = la sucursal que cobra: sus formas de pago son las que valen.
    private function paymentRows(array $payments, $balance, $branchId) {
        if (!$payments) return [];

        $methods = [];

        foreach ($this->qPaymentMethods($branchId) as $method) {
            $methods[(int) $method['id']] = $method;
        }

        // Tarjeta y transferencia entran a una cuenta de la sucursal que cobra (core::paymentAccount).
        $accounts = $this->bankAccountsFor($branchId);

        $rows = [];
        $sum  = 0;

        foreach ($payments as $payment) {
            if (!isset($methods[$payment['method_id']])) return $this->fail(422, 'Uno de los métodos de pago ya no está disponible.');

            $method  = $methods[$payment['method_id']];
            $cash    = (int) $method['is_cash'] === 1;
            $account = $this->paymentAccount($payment, $method, $accounts);

            if (isset($account['status'])) return $account;

            if ($cash && $payment['tendered'] + 0.005 < $payment['amount']) {
                return $this->fail(422, 'Lo recibido en efectivo (' . money($payment['tendered']) . ') no alcanza para ' . money($payment['amount']) . '.');
            }

            $tendered = $cash ? $payment['tendered'] : $payment['amount'];
            $sum     += $payment['amount'];

            $rows[] = [
                'method_id' => $payment['method_id'],
                'method'    => $method['name'],
                'cash'      => $cash,
                'amount'     => $payment['amount'],
                'tendered'   => $tendered,
                'change'     => round($tendered - $payment['amount'], 2),
                'account_id' => $account ? (int) $account['id'] : null
            ];
        }

        if (round($sum, 2) > $balance + 0.005) {
            return $this->fail(422, 'Estás cobrando ' . money($sum) . ' y el saldo es ' . money($balance) . '.');
        }

        return $rows;
    }

    private function paymentsText(array $rows) {
        $parts = [];

        foreach ($rows as $row) {
            $text = $row['method'] . ' ' . money($row['amount']);

            if ($row['cash'] && $row['change'] > 0) {
                $text .= ' (recibió ' . money($row['tendered']) . ', cambio ' . money($row['change']) . ')';
            }

            $parts[] = $text;
        }

        return implode(' + ', $parts) . '.';
    }

    private function leftText($left) {
        return $left <= 0.005 ? 'Queda pagado.' : 'Saldo: ' . money($left) . '.';
    }

    // -- Quitar un pago --

    /*  Quitar un pago (Dueño y Supervisor, permiso delete). El de la misma
        sucursal pide su turno abierto (si cerró, se reabre). El que cobró OTRA
        sucursal (17/12/2026) se quita aunque su turno ya cerró: desde aquí no se
        puede reabrir el turno de otra caja. Queda en la bitácora con la sucursal,
        el turno y quién lo cobró; con notify = 1 sale el aviso «Pago quitado» por
        WhatsApp a esa sucursal (notifyPayRemoved). Si su turno ya cerró, su corte
        se ajusta con «Recalcular» en Cortes. */
    public function deletePayment() {
        $fail = $this->need('delete', 'eliminar pagos') ?: $this->needBranch();
        if ($fail) return $fail;

        $id        = $this->postId();
        $paymentId = $this->postId('payment_id');
        $reason    = trim((string) preg_replace('/\s+/u', ' ', $this->post('reason')));
        $notify    = $this->post('notify') === '1';
        $home      = $this->homeBranchId();

        if ($id <= 0 || $paymentId <= 0)  return $this->fail(422, 'Falta el pago.');
        if ($reason === '')               return $this->fail(422, 'Escribe por qué se quita el pago.');
        if ($this->tooLong($reason, 200)) return $this->fail(422, 'El motivo admite hasta 200 caracteres.');

        $fail = $this->adoptOrderBranch($id, 'pay');
        if ($fail) return $fail;

        $gone = null;   // el pago quitado de otra sucursal, para el aviso

        $answer = $this->attempt(function () use ($id, $paymentId, $reason, $notify, $home, &$gone) {
            return $this->transaction(function () use ($id, $paymentId, $reason, $notify, $home, &$gone) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                if ((int) $order['sale_status_id'] === self::CANCELLED) {
                    return $this->fail(409, 'El pedido está cancelado: lo pagado ya pasó a saldo a favor.');
                }

                if ((int) $order['delivery_status'] === 1) {
                    return $this->fail(409, 'El pedido ya se entregó: para quitar un pago, primero márcalo como «No entregado».');
                }

                $payment = $this->qGetPayment($paymentId, $id);

                if (!$payment) return $this->fail(404, 'Ese pago ya no existe o ya se quitó.');

                // Otra sucursal = la que cobró no es donde trabaja quien lo quita.
                $foreign = (int) $payment['branch_id'] > 0 && (int) $payment['branch_id'] !== $home;
                $closed  = $payment['turn_status'] === 'closed';

                if ($closed && !$foreign) {
                    return $this->fail(409, 'Ese pago es del turno ' . $payment['turn_folio'] . ', que ya cerró. Reábrelo para quitarlo.');
                }

                // Como alpha: con el pedido liquidado, quitar un pago pide además la contraseña.
                $settled = round((float) $order['total'] - (float) $order['paid'], 2) <= 0.005;

                if ($settled) {
                    $key = $this->needKey('quitar un pago');
                    if ($key) return $key;
                }

                $this->must($this->qUpdatePayment([
                    'values' => ['active', 'deleted_at = NOW()', 'deleted_user_id', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [0, $this->userId() ?: null, $paymentId]
                ]), 'deletePayment');

                $total  = round((float) $order['total'], 2);
                $paid   = round((float) $order['paid'] - (float) $payment['amount'], 2);
                $left   = round($total - $paid, 2);
                $status = $this->statusFor($total, $paid);

                if ($status !== (int) $order['sale_status_id']) {
                    $this->must($this->qUpdateOrder([
                        'values' => ['sale_status_id', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        'data'   => [$status, $id]
                    ]), 'deletePayment status');
                }

                $reopen = $settled && $left > 0.005 ? ' El pedido regresa a pendiente.' : '';

                // El de otra sucursal: de dónde era, quién lo cobró y si se le avisó.
                $where = '';

                if ($foreign) {
                    $who    = trim((string) $payment['received_by']);
                    $where  = ' Lo cobró ' . ($payment['branch'] !== '' ? $payment['branch'] : 'otra sucursal')
                        . ($payment['turn_folio'] !== '' ? ', turno ' . $payment['turn_folio'] . ($closed ? ' (ya cerrado: su corte se recalcula en Cortes)' : '') : '')
                        . ($who !== '' ? ', ' . $who : '') . '.';
                    $where .= $notify ? ' Se avisó por WhatsApp a esa sucursal.' : ' Sin aviso a esa sucursal.';
                }

                $this->log($id, 'deletion', 'Pago quitado', $payment['method'] . ' ' . money($payment['amount']) . ' · Motivo: ' . $reason . '. ' . $this->leftText($left) . $reopen . $where . ($settled ? ' Autorizado con contraseña.' : ''));

                if ($foreign && $notify) $gone = $payment + ['reason' => $reason, 'left' => $left];

                return $this->ok('Pago quitado. ' . $this->leftText($left), ['id' => $id, 'balance' => $left, 'sale_status' => $status]);
            });
        }, 'No se pudo quitar el pago.');

        // El aviso sale después de guardar y nunca tumba lo hecho.
        if ((int) ($answer['status'] ?? 0) === 200 && $gone) {
            session_write_close();
            $answer['notice'] = $this->notifyPayRemoved($id, $gone);
        }

        return $answer;
    }

    // -- Cambiar la forma de un pago --

    /*  alpha › editPaymentMethod: «Cambiar forma de pago» (PAY_METHOD; Dueño,
        Supervisor y Cajero) y solo mientras el turno que recibió el pago siga
        abierto (su corte aún no se guarda). Desde el 17/12/2026 pide siempre la
        contraseña de quien lo cambia (también al Dueño) y la bitácora lo dice.
        La forma nueva es de la sucursal que cobró. Lo recibido queda igual al
        importe: el cambio solo existe en efectivo y al cobrar. */
    public function changePaymentMethod() {
        $fail = $this->need(self::PAY_METHOD, 'cambiar la forma de un pago') ?: $this->needBranch();
        if ($fail) return $fail;

        $id        = $this->postId();
        $paymentId = $this->postId('payment_id');
        $methodId  = $this->postId('method_id');

        if ($id <= 0 || $paymentId <= 0) return $this->fail(422, 'Falta el pago.');
        if ($methodId <= 0)              return $this->fail(422, 'Elige la forma de pago.');

        $fail = $this->adoptOrderBranch($id, 'pay');
        if ($fail) return $fail;

        return $this->attempt(function () use ($id, $paymentId, $methodId) {
            return $this->transaction(function () use ($id, $paymentId, $methodId) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                if ((int) $order['sale_status_id'] === self::CANCELLED) {
                    return $this->fail(409, 'El pedido está cancelado: sus pagos ya no cambian.');
                }

                $payment = $this->qGetPayment($paymentId, $id);

                if (!$payment) return $this->fail(404, 'Ese pago ya no existe o ya se quitó.');

                if ($payment['turn_status'] === 'closed') {
                    return $this->fail(409, 'Ese pago es del turno ' . $payment['turn_folio'] . ', que ya cerró: su forma de pago ya no cambia.');
                }

                if ((int) $payment['payment_method_id'] === $methodId) {
                    return $this->ok('El pago ya estaba en esa forma de pago.', ['id' => $id, 'unchanged' => true]);
                }

                $branchId = (int) $payment['branch_id'] > 0 ? (int) $payment['branch_id'] : $this->branchId();
                $method   = null;

                foreach ($this->qPaymentMethods($branchId) as $row) {
                    if ((int) $row['id'] === $methodId) $method = $row;
                }

                if (!$method) return $this->fail(422, 'Esa forma de pago no está disponible en la sucursal que cobró.');

                // Lo demás ya se revisó: un intento que no podía pasar no gasta intentos de contraseña.
                $key = $this->needKey('cambiar la forma de pago');
                if ($key) return $key;

                $this->must($this->qUpdatePayment([
                    'values' => ['payment_method_id', 'tendered_amount', 'change_amount', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$methodId, round((float) $payment['amount'], 2), 0, $paymentId]
                ]), 'changePaymentMethod');

                $this->log($id, 'payment', 'Forma de pago cambiada',
                    'Pago de ' . money($payment['amount']) . ': ' . $payment['method'] . ' » ' . $method['name'] . '. Autorizado con contraseña.');

                return $this->ok('Forma de pago cambiada: ' . $payment['method'] . ' » ' . $method['name'] . '.', ['id' => $id]);
            });
        }, 'No se pudo cambiar la forma de pago.');
    }

    // -- Quitar el descuento --

    /*  alpha › deleteDiscount: quien tiene «Editar descuento» (17/12/2026, el
        Dueño; en otra sucursal, con su turno abierto), en una cotización o un
        pendiente. El total vuelve al subtotal y el estado lo pone el dinero
        (statusFor). Un pendiente de un corte cerrado sigue con core::undiscountBlock. */
    public function removeDiscount() {
        $fail = $this->need(self::EDIT_DISCOUNT, 'quitar descuentos') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();
        if ($id <= 0) return $this->fail(422, 'Falta el pedido.');

        $fail = $this->adoptOrderBranch($id, 'discount');
        if ($fail) return $fail;

        return $this->attempt(function () use ($id) {
            return $this->transaction(function () use ($id) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                $block = $this->undiscountBlock($order);
                if ($block !== '') return $this->fail(409, $block);

                $amount = round((float) $order['discount_amount'], 2);
                $total  = round((float) $order['subtotal'], 2);
                $paid   = round((float) $order['paid'], 2);
                $status = $this->statusFor($total, $paid);

                $this->must($this->qUpdateOrder([
                    'values' => ['discount_amount', 'discount_percent', 'discount_reason_id', 'discount_note', 'discount_user_id', 'total', 'sale_status_id', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [0, 0, null, null, null, $total, $status, $id]
                ]), 'removeDiscount');

                $cutNote = (int) $order['sale_status_id'] === self::PENDING ? $this->cutNote($order) : '';

                $this->log($id, 'discount', 'Descuento quitado', 'Se quitó el descuento de ' . money($amount) . '. Total: ' . money($total) . '. '
                    . $this->leftText(round($total - $paid, 2)) . ($cutNote !== '' ? ' ' . $cutNote : ''));

                return $this->ok("Descuento quitado en P{$id}. Total: " . money($total) . '.', ['id' => $id, 'total' => $total, 'sale_status' => $status]);
            });
        }, 'No se pudo quitar el descuento.');
    }
}

Permission::dispatch(new ctrl(), core::SECTION);
