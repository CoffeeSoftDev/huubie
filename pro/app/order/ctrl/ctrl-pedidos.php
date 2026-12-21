<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-order.php';
require_once __DIR__ . '/../mdl/mdl-whatsapp.php';

/*  Pedidos › lista, detalle y captura (Etapas 1 y 2).

    Reglas que no se ven en el codigo de un vistazo:
      - Buscar "1557", "P1557" o "P1557-04" encuentra el pedido 1557.
      - Con busqueda se ignoran el periodo y el estado; el tipo se respeta.
      - Saldo = total - pagado (sale.total ya es neto).
      - Punto verde = el pedido es del turno abierto de la sucursal.

    Captura:
      - Un pedido nuevo nace como Cotizacion y exige el turno de HOY abierto.
        Editar tambien lo exige, como alpha (core::needEditTurn).
        Capturar no mueve dinero: el estado lo cambia el cobro (ctrl-cobro).
      - La cajera en un pendiente de un corte cerrado (como alpha): agrega
        productos, pero los de dias anteriores quedan fijos (fixedBlock).
      - Cancelar con abonos deja lo pagado como saldo a favor del cliente
        (customer.wallet): no hay devolucion. Cancelar pide la contraseña de
        quien opera (core::needKey), antes de tocar la base. Dueño y
        Supervisor cancelan cualquier pedido; la cajera, solo cotizaciones.
      - «Editar entrega» cambia solo fecha, hora, tipo, direccion y nota
        (core::editDelivery). Sirve tambien en un pagado: ahi lo autoriza Dueño
        o Supervisor con su contraseña.
      - «Editar» un pagado (como alpha › editOrderPaid): antes de abrir, un
        Dueño o Supervisor lo autoriza con SU contraseña (verifyPaidEdit) y
        queda un pase para ese pedido (core::paidPass). Sin entregar se edita en la captura: el
        cliente queda fijo; se agregan productos y lo ya cobrado se quita o
        cambia con motivo, sin bajar de lo cobrado. Si sube el total, vuelve a
        Pendiente (editOrder). El entregado ya no se edita. La bitácora dice
        quién lo autorizó y el motivo.
      - Nombre y precio de un producto del catalogo, y precio de cada opcion del
        pastel, salen de la base: lo que mande el navegador no cuenta.
      - Una linea ya guardada conserva su producto y su precio.
      - Editar y cancelar validan DESPUES de bloquear el pedido (FOR UPDATE).
      - Cada cambio deja su renglon en history_log con quien lo hizo.
      - WhatsApp (como alpha): el pedido que se termina Pendiente sin anticipo
        avisa al guardarse (con anticipo avisa ctrl-cobro). El detalle lo puede
        mandar otra vez (resendOrderNotice), solo Dueño o Supervisor. */
class ctrl extends core {
    use WhatsAppNotices;

    const MAX_LINES  = 100;
    const MAX_PHOTOS = 10;
    const IMAGE_MAX  = 5242880;

    // Tipo de getimagesize() -> extension con la que se guarda.
    private $imageTypes = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];

    // -- Arranque --

    public function init() {
        $scope = $this->scope();
        $init  = [
            'status'   => 200,
            'scope'    => ['company' => $scope['company'], 'branch' => $scope['branch'], 'logo' => $this->companyLogo()],
            'actions'  => $this->actions(),
            'tickets'  => Permission::actions(self::TICKETS),
            'calendar' => Permission::actions('pos-calendario'),   // botón Pedidos | Calendario
            'statuses' => $scope['company_id'] > 0 ? $this->qStatuses($scope['company_id']) : [],
            'today'    => date('Y-m-d'),
            'turn'     => $this->turnBrief(),
            'day'      => $this->dayBrief(),
            'turns'    => $scope['company_id'] > 0 ? $this->branchTurns() : (object) [],   // selector de sucursal de la barra
            'all'      => $this->allOffer(self::SECTION)
        ];

        // Tickets/Cierre (visor = 1) trae su selector de sucursal, como alpha/order-visor:
        // las sucursales donde el rol ve pos-tickets (Dueño y root, todas) y la activa.
        if ($this->post('visor') === '1') {
            $list = $this->viewBranches(self::TICKETS);

            if ($scope['branch_id'] > 0 && !isset($list[$scope['branch_id']])) $list[$scope['branch_id']] = $scope['branch'];

            $init['visor'] = [
                'branch_id' => $scope['branch_id'],
                'branches'  => array_map(function ($id, $name) { return ['id' => $id, 'valor' => $name]; }, array_keys($list), $list)
            ];
        }

        return $init;
    }

    // -- Lista --

    /*  all = 1: los pedidos de todas las sucursales donde el rol ve Pedidos.
        Los de otra sucursal solo se ven e imprimen: para cobrarlos o
        cambiarlos se elige su sucursal en la barra. */
    public function lsOrders() {
        $fail = $this->need('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $filters = $this->listFilters();
            $turn    = $this->qOpenTurn($this->branchId());
            $turnId  = $turn ? (int) $turn['id'] : 0;
            $actions = $this->actions();

            $rows = [];

            foreach ($this->qListOrders($filters) as $order) {
                $rows[] = $this->orderRow($order, $turnId, $actions);
            }

            $answer = [
                'status' => 200,
                'row'    => $rows,
                'count'  => count($rows),
                'mode'   => $filters['search'] !== null ? 'search' : 'range',
                'branch' => $this->scope()['branch']
            ];

            if ($filters['search'] !== null) {
                $id = $filters['search']['id'];

                $answer['total'] = $this->qCountOrders($filters);
                $answer['exact'] = $id > 0 && !empty($rows) && (int) $rows[0]['id'] === $id;
            }

            return $answer;
        }, 'No se pudo cargar la lista de pedidos.');
    }

    // Filtros del POST, ya limpios.
    private function listFilters() {
        $fi = $this->postDate('fi', date('Y-m-01'));
        $ff = $this->postDate('ff', date('Y-m-t'));

        if ($fi > $ff) list($fi, $ff) = [$ff, $fi];

        $type = $this->post('order_type');

        return [
            'branches'   => $this->readBranches(self::SECTION),
            'date_type'  => $this->post('date_type') === 'delivery' ? 'delivery' : 'created',
            'fi'         => $fi,
            'ff'         => $ff,
            'status'     => $this->selectOrNull('status'),
            'order_type' => in_array($type, ['custom', 'normal'], true) ? $type : '',
            'search'     => $this->searchTerms($this->post('q'))
        ];
    }

    // -- Tablero --

    /*  La vista Tablero de Pedidos: los pedidos que se ENTREGAN entre fi y ff,
        una tarjeta por pedido. La pantalla los acomoda en una columna por
        estado (sale_status). Cada tarjeta trae su siguiente paso (step) con los
        mismos permisos y bloqueos que la fila de la lista (orderRow):
          pay      «Cobrar anticipo» o «Cobrar saldo» (orderPay.open)
          settle   «Cobrar y entregar»: con saldo y entrega de hoy o atrasada
          deliver  «Entregar» (orderDetail.deliver), sin saldo
        El de otra sucursal («Todas») trae paso solo si la regla de alpha deja (core::foreignBlock). */
    public function lsBoard() {
        $fail = $this->need('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $fi = $this->postDate('fi', date('Y-m-d', strtotime('monday this week')));
            $ff = $this->postDate('ff', date('Y-m-d', strtotime('sunday this week')));

            if ($fi > $ff) list($fi, $ff) = [$ff, $fi];

            $branches = $this->readBranches(self::SECTION);
            $actions  = $this->actions();
            $cards    = [];

            $filters = ['branches' => $branches, 'date_type' => 'delivery', 'fi' => $fi, 'ff' => $ff, 'status' => null, 'order_type' => '', 'search' => null];

            foreach ($this->qBoardOrders($filters) as $order) {
                $cards[] = $this->boardCard($order, $actions);
            }

            $today = $this->qBoardToday($branches, date('Y-m-d')) ?: [];

            return [
                'status' => 200,
                'cards'  => $cards,
                'fi'     => $fi,
                'ff'     => $ff,
                'today'  => ['date' => date('Y-m-d'), 'total' => (int) ($today['total'] ?? 0), 'done' => (int) ($today['done'] ?? 0)],
                'all'    => count($branches) > 1
            ];
        }, 'No se pudo cargar el tablero.');
    }

    private function boardCard($o, array $actions) {
        $id      = (int) $o['id'];
        $total   = round((float) $o['total'], 2);
        $paid    = round((float) $o['paid'], 2);
        $time    = (string) $o['delivery_time'];
        $foreign = (int) $o['branch_id'] !== $this->branchId();

        return [
            'id'        => $id,
            'folio'     => 'P' . ($o['folio'] !== null && $o['folio'] !== '' ? $o['folio'] : $id),
            'status'    => (int) $o['sale_status_id'],
            'customer'  => $o['customer'] !== '' ? $o['customer'] : 'Sin cliente',
            'phone'     => (string) $o['phone'],
            'what'      => $this->boardWhat($o),
            'photo'     => (string) $o['photo'],
            'date'      => (string) $o['delivery_date'],
            'hour'      => $time !== '' ? substr($time, 0, 5) : '',
            'home'      => (int) $o['delivery_method'] === 1,
            'total'     => $total,
            'paid'      => $paid,
            'balance'   => round($total - $paid, 2),
            'delivered' => (int) $o['delivery_status'] === 1,
            'delivery'  => (int) $o['delivery_status'],
            'produced'  => !empty($o['produced_at']),
            'reason'    => (string) $o['cancel_reason'],
            'branch'    => (string) $o['branch'],
            'foreign'   => $foreign,
            'step'      => $this->boardStep($o, $actions)
        ];
    }

    // El siguiente paso de la tarjeta, o '' si no hay o el rol no puede. Otra sucursal: reglas de alpha (orderMay).
    private function boardStep($o, array $actions) {
        $status  = (int) $o['sale_status_id'];
        $canPay  = in_array('create', $actions, true) && $this->payBlock($o) === '' && $this->orderMay($o, 'pay');
        $update  = in_array('update', $actions, true) && $this->orderMay($o, 'deliver');
        $dueSoon = !empty($o['delivery_date']) && $o['delivery_date'] <= date('Y-m-d');

        if ($status === self::PAID) return $update && $this->deliverBlock($o) === '' ? 'deliver' : '';

        if ($status === self::PENDING && (float) $o['paid'] > 0 && $dueSoon && $canPay && $update && $this->settleFirst($o)) return 'settle';

        return $canPay ? 'pay' : '';
    }

    // «Pastel de chocolate ×2 +1»: el primer producto, su cantidad y cuántas líneas más.
    private function boardWhat($o) {
        $name = trim((string) $o['first_item']);

        if ($name === '') return 'Sin productos';

        $qty   = (float) $o['first_qty'];
        $more  = (int) $o['line_count'] - 1;
        $text  = $name . ($qty > 1 ? ' ×' . rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.') : '');

        return $text . ($more > 0 ? " +{$more}" : '');
    }

    /*  null = sin busqueda. Dos letras minimo, salvo que sea un folio.
          "P1557" / "P1557-04"  solo folio.
          "1557"                folio, nombre o telefono (el folio exacto sale primero).
          "Ana"                 nombre o telefono (si tiene 3 digitos o mas). */
    private function searchTerms($q) {
        $q = mb_substr(trim($q), 0, 60, 'UTF-8');

        if ($q === '') return null;

        if (preg_match('/^P(\d+)(?:-\d+)?$/i', $q, $m)) {
            return ['id' => (int) $m[1], 'like' => null, 'phone' => null];
        }

        $id = preg_match('/^(\d+)(?:-\d+)?$/', $q, $m) ? (int) $m[1] : 0;

        if ($id === 0 && mb_strlen($q, 'UTF-8') < 2) return null;

        $digits = preg_replace('/\D/', '', $q);

        return [
            'id'    => $id,
            'like'  => '%' . addcslashes($q, '%_\\') . '%',
            'phone' => strlen($digits) >= 3 ? '%' . $digits . '%' : null
        ];
    }

    /*  Una fila de la tabla. Las claves son los encabezados. La de otra
        sucursal (vista «todas») sigue las reglas de alpha (core::foreignBlock):
        Dueño todo; Cajero editar y cobrar y, con turno abierto allá, entregar;
        Supervisor nada desde la fila (sus datos de entrega van en el detalle);
        los demás Ver e Imprimir. Sus importes abren los pagos solo si puede cobrar. */
    private function orderRow($o, $turnId, array $actions) {
        $id        = (int) $o['id'];
        $statusId  = (int) $o['sale_status_id'];
        $cancelled = $statusId === self::CANCELLED;
        $custom    = (int) $o['is_custom'] === 1;
        $inTurn    = $turnId > 0 && (int) $o['turn_id'] === $turnId;
        $foreign   = (int) $o['branch_id'] !== $this->branchId();
        $may       = fn ($act) => $this->orderMay($o, $act);

        $menu = [['icon' => 'icon-eye', 'text' => 'Ver', 'onclick' => "orderDetail.show({$id})"]];

        if (in_array('update', $actions, true) && $this->editBlock($o) === '' && $may('edit')) {
            $menu[] = ['icon' => 'icon-pencil', 'text' => 'Editar', 'onclick' => "orderForm.edit({$id})"];
        } elseif (in_array('update', $actions, true) && $this->paidOpenBlock($o) === '' && $may('edit')) {
            // Pagado sin entregar (como alpha): primero la contraseña y luego se agregan productos. El entregado ya no se edita.
            $menu[] = ['icon' => 'icon-lock', 'text' => 'Editar', 'onclick' => "orderDetail.editPaid({$id})"];
        }

        // Con saldo se cobra; sin saldo, los pagos ya hechos se consultan en la misma ventana.
        $canPay = in_array('create', $actions, true) && $this->payBlock($o) === '' && $may('pay');

        if ($canPay) {
            $menu[] = ['icon' => 'icon-money', 'text' => 'Cobrar', 'onclick' => "orderPay.open({$id})"];
        } elseif (abs((float) $o['paid']) >= 0.005 && $may('pay')) {
            $menu[] = ['icon' => 'icon-money', 'text' => 'Pagos', 'onclick' => "orderPay.open({$id}, false, { tab: 'history' })"];
        }

        // La entrega no va en el menú (como alpha): se cambia con el badge de la columna Entrega.
        if (in_array('print', $actions, true)) {
            $menu[] = ['icon' => 'icon-print', 'text' => 'Imprimir', 'onclick' => "orderDetail.print({$id})"];
        }

        // Como alpha (Eliminar descuento): cotización o pendiente. El corte cerrado lo revisa ctrl-cobro.
        $discounted = (float) $o['discount_amount'] > 0.005 && in_array($statusId, [self::QUOTE, self::PENDING], true);

        // Quitarlo es editarlo: «Editar descuento» (core::EDIT_DISCOUNT, el Dueño).
        if (in_array(self::EDIT_DISCOUNT, $actions, true) && $discounted && $may('discount')) {
            $menu[] = ['icon' => 'icon-percent', 'text' => 'Quitar descuento', 'onclick' => "orderDetail.removeDiscount({$id})"];
        }

        // Dueño o Supervisor cualquier pedido; la cajera, solo cotizaciones (core::cancelRole).
        if ($this->cancelRole($o, $actions) === '' && $this->cancelBlock($o) === '' && $may('cancel')) {
            $menu[] = ['icon' => 'icon-cancel', 'text' => 'Cancelar', 'onclick' => "orderForm.cancel({$id})"];
        }

        // Eliminar: root y el Dueño (core::deleteRole). Con dinero, solo el cancelado: aquí no
        // hay pagos, así que el clic (orderForm.remove) dice si de verdad se puede.
        if ($this->deleteRole($o) === '' && $this->deleteBlock($o) === '') {
            $menu[] = ['icon' => 'icon-trash', 'text' => 'Eliminar', 'onclick' => "orderForm.remove({$id})"];
        }

        // El badge de Entrega: '' = cambia de estado; si no, por qué (rol, cotización/cancelado o la regla de otra sucursal).
        $why = !in_array('update', $actions, true) ? 'Tu rol no puede cambiar la entrega.' : $this->deliveryStateBlock($o);

        if ($why === '' && $foreign) $why = $this->foreignBlock('deliver', (int) $o['branch_id'], $o['branch']);

        return $this->rowCells($o, $inTurn, $cancelled, $custom, $canPay, !$foreign || $may('pay'), $why, $menu);
    }

    // Las celdas de la fila. $open = los importes abren la ventana de pagos.
    // $deliveryWhy = '' si el badge de Entrega cambia el estado; si no, su porqué (ver cellDelivered).
    private function rowCells($o, $inTurn, $cancelled, $custom, $canPay, $open, $deliveryWhy, array $menu) {
        $id       = (int) $o['id'];
        $statusId = (int) $o['sale_status_id'];

        return [
            'id'               => $id,
            'Folio'            => $this->cellFolio($id, $o['folio'], $inTurn, $cancelled),
            'Creación'         => '<span class="text-gray-600"' . $this->sortKey($o['created_at']) . '>' . shortDate($o['created_at']) . '</span>',
            'Cliente'          => $this->cellCustomer($o['customer'], $o['phone'], $custom),
            'Abono'            => $this->cellPaid($id, $o['paid'], $open),
            'Total'            => $this->cellTotal($id, $o['total'], $o['subtotal'], $o['discount_amount'], $open),
            'Saldo'            => $this->cellBalance($id, (float) $o['total'] - (float) $o['paid'], $canPay, $open),
            'Fecha de entrega' => $this->cellDeliveryDate($o['delivery_date'], $o['delivery_time']),
            'Hora'             => '<span class="text-gray-600 whitespace-nowrap"' . $this->sortKey($o['delivery_time']) . '>' . hour12($o['delivery_time']) . '</span>',
            'Pago'             => $this->statusPill($statusId, $o['status']),
            'Entrega'          => $this->cellDelivered($id, $statusId, (int) $o['delivery_status'], $deliveryWhy),
            'Tipo de entrega'  => $this->cellMethod((int) $o['delivery_method']),
            'dropdown'         => $menu
        ];
    }

    // -- Celdas --

    // Valor con el que DataTables ordena la columna en lugar del texto ("28/oct/2026", "$1,425.00").
    // pedidos.js (lsOrders) lo sube al <td> como data-order.
    private function sortKey($value) {
        return ' data-order="' . h($value) . '"';
    }

    private function cellFolio($id, $folio, $inTurn, $cancelled) {
        $dot    = $inTurn ? '<span class="ord-dot" aria-label="Del turno abierto"></span>' : '';
        $mark   = $cancelled ? ' data-cancelled="1"' : '';
        $number = $folio !== null && $folio !== '' ? $folio : $id;

        return '<button type="button" class="ord-folio" onclick="orderDetail.show(' . (int) $id . ')"' . $mark . $this->sortKey((int) $number) . '>'
             .   $dot . 'P' . h($number)
             . '</button>';
    }

    private function cellCustomer($name, $phone, $custom) {
        $icon = $custom
              ? '<i data-lucide="cake" class="w-3.5 h-3.5 text-blue-600 shrink-0" aria-label="Pastel personalizado"></i>'
              : '';

        $html = '<div class="flex items-center gap-1.5 text-gray-800">'
              .   $icon . '<span class="ord-cliente">' . h($name !== '' ? $name : 'Sin cliente') . '</span>'
              . '</div>';

        if ($phone !== '') $html .= '<div class="ord-sub ord-phone">' . h($phone) . '</div>';

        return $html;
    }

    // Monto en cero: un guion en lugar de $0.00.
    private function cellZero() {
        return '<span class="text-gray-400"' . $this->sortKey(0) . '>-</span>';
    }

    /*  Importe que abre la ventana de pagos. Con 'history' abre directo en el
        historial. $open = false (pedido de otra sucursal): el mismo importe, sin abrir nada. */
    private function moneyBtn($id, $amount, $html, $label, $tab = '', $open = true) {
        $sort = $this->sortKey(round((float) $amount, 2));

        if (!$open) return '<span class="inline-flex flex-col items-end gap-[2px] text-right leading-tight"' . $sort . '>' . $html . '</span>';

        $click = $tab === 'history' ? "orderPay.open({$id}, false, { tab: 'history' })" : "orderPay.open({$id})";

        return '<button type="button" class="ord-money" onclick="' . $click . '" title="' . h($label) . '"' . $sort . '>' . $html . '</button>';
    }

    // Con descuento: el neto en verde y el bruto tachado debajo.
    private function cellTotal($id, $total, $subtotal, $discount, $open = true) {
        if (abs((float) $total) < 0.005) return $this->cellZero();

        $html = (float) $discount > 0
            ? '<span class="text-emerald-700 whitespace-nowrap">' . money($total) . '</span>'
              . '<span class="text-[11px] text-gray-400 line-through whitespace-nowrap">' . money($subtotal) . '</span>'
            : '<span class="text-gray-800 whitespace-nowrap">' . money($total) . '</span>';

        return $this->moneyBtn($id, $total, $html, 'Pagos del pedido', '', $open);
    }

    private function cellPaid($id, $paid, $open = true) {
        if (abs((float) $paid) < 0.005) return $this->cellZero();

        return $this->moneyBtn($id, $paid, '<span class="text-emerald-700 whitespace-nowrap">' . money($paid) . '</span>', 'Ver pagos', 'history', $open);
    }

    // Negativo = pago de mas: saldo a favor. El importe abre la ventana de pagos.
    private function cellBalance($id, $balance, $canPay, $open = true) {
        $balance = round($balance, 2);

        if ($balance > 0) {
            return $this->moneyBtn($id, $balance, '<span class="text-red-600 whitespace-nowrap">' . money($balance) . '</span>', $canPay ? 'Cobrar' : 'Pagos del pedido', '', $open);
        }

        // A favor ordena como negativo: queda debajo de los saldos en cero.
        if ($balance < 0) {
            return $this->moneyBtn($id, $balance, '<span class="text-sky-700 whitespace-nowrap">' . money(abs($balance)) . '</span><span class="ord-sub">a favor</span>', 'Ver pagos', 'history', $open);
        }

        return $this->cellZero();
    }

    // Formato de alpha (shortDate): "Hoy" ya sale en la fecha; "Mañana" en ambar debajo.
    // Ordena por fecha y hora de entrega; sin fecha queda al principio.
    private function cellDeliveryDate($date, $time) {
        if (!$date) return '<span class="text-gray-400"' . $this->sortKey('') . '>Sin fecha</span>';

        $tomorrow = date('Y-m-d', strtotime($date)) === date('Y-m-d', strtotime('+1 day'));

        return '<span class="text-gray-800 whitespace-nowrap"' . $this->sortKey(date('Y-m-d', strtotime($date)) . ' ' . $time) . '>' . shortDate($date) . '</span>'
             . ($tomorrow ? '<div class="text-[11px] font-semibold text-amber-600">Mañana</div>' : '');
    }

    private function statusPill($statusId, $name) {
        $tones = [
            self::QUOTE     => 'bg-[#EAF0FA] text-[#2A55A3]',
            self::PENDING   => 'bg-amber-50 text-amber-700',
            self::PAID      => 'bg-emerald-50 text-emerald-700',
            self::CANCELLED => 'bg-red-50 text-red-700'
        ];

        $tone = isset($tones[$statusId]) ? $tones[$statusId] : 'bg-slate-100 text-slate-600';

        return '<span class="ord-pill ' . $tone . '">' . h($name !== '' ? $name : 'Sin estado') . '</span>';
    }

    /*  Badge claro, como los de Pago (statusPill), con los textos y colores de
        alpha: verde Entregado, rosa Para producir, rojo No entregado. Encima
        lleva un <select> transparente: el clic abre la lista de los tres
        estados ahí mismo y elegir uno guarda (orderDetail.pickDelivery). Si no
        se puede ($why), el badge queda quieto y el title dice por qué.
        Cotización y cancelado: «No aplica». */
    private function cellDelivered($id, $statusId, $deliveryStatus, $why) {
        if ($statusId === self::QUOTE || $statusId === self::CANCELLED) {
            return '<span class="ord-sub">No aplica</span>';
        }

        $tones = [0 => 'bg-red-50 text-red-700', 1 => 'bg-emerald-50 text-emerald-700', 2 => 'bg-pink-50 text-pink-700'];
        $state = isset($tones[$deliveryStatus]) ? $deliveryStatus : 0;
        $text  = self::DELIVERY_STATES[$state];

        if ($why !== '') {
            return '<span class="ord-pill ' . $tones[$state] . '" title="' . h($why) . '">' . $text . '</span>';
        }

        // Mismo orden que la ventana del detalle (deliveryState): Entregado, Para producir, No entregado.
        $options = '';

        foreach ([1, 2, 0] as $s) {
            $options .= '<option value="' . $s . '"' . ($s === $state ? ' selected' : '') . '>' . self::DELIVERY_STATES[$s] . '</option>';
        }

        // sortKey: sin él, DataTables ordenaría por el texto de las tres opciones.
        return '<span class="ord-deliv-pick" title="Cambiar el estado de entrega"' . $this->sortKey($text) . '>'
             .   '<span class="ord-pill ' . $tones[$state] . '">' . $text . '<i data-lucide="chevron-down" class="w-3 h-3 opacity-70"></i></span>'
             .   '<select aria-label="Estado de entrega" data-now="' . $state . '" onchange="orderDetail.pickDelivery(this, ' . (int) $id . ')">' . $options . '</select>'
             . '</span>';
    }

    private function cellMethod($method) {
        list($icon, $text) = $method === 1 ? ['truck', 'Envío a domicilio'] : ['package', 'Recoge en tienda'];

        return '<span class="inline-flex items-center gap-1.5 text-gray-600 whitespace-nowrap">'
             .   '<i data-lucide="' . $icon . '" class="w-4 h-4 text-gray-400"></i>' . $text
             . '</span>';
    }

    // -- Detalle --

    public function getOrder() {
        $fail = $this->need('show') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        // producer: el mismo «Ya se elaboró» que el detalle del calendario (ctrl-calendario › getOrder).
        return $this->attempt(function () use ($id) {
            $bundle = $this->orderBundle($id);

            if ($bundle['status'] === 200) $bundle['producer'] = !$bundle['foreign'] && $this->producer();

            return $bundle;
        }, 'No se pudo abrir el pedido.');
    }

    // -- Bitácora --

    /*  Un comentario en la Bitácora del detalle. Lo escribe quien la ve (SEE_LOG:
        Dueño y Supervisor). No cambia el pedido: sirve en cualquier estado y
        también en el de otra sucursal. Devuelve la bitácora para repintarla. */
    public function addComment() {
        $fail = $this->need(self::SEE_LOG, 'escribir en la bitácora') ?: $this->needBranch();
        if ($fail) return $fail;

        $id      = $this->postId();
        $comment = trim((string) preg_replace('/\s+/u', ' ', $this->post('comment')));

        if ($id <= 0)                      return $this->fail(422, 'Falta el pedido.');
        if ($comment === '')               return $this->fail(422, 'Escribe el comentario.');
        if ($this->tooLong($comment, 255)) return $this->fail(422, 'El comentario admite hasta 255 caracteres.');

        $fail = $this->adoptOrderBranch($id, null);
        if ($fail) return $fail;

        return $this->attempt(function () use ($id, $comment) {
            return $this->transaction(function () use ($id, $comment) {
                if (!$this->qGetOrder($id, $this->branchId())) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                $this->log($id, 'comment', 'Comentario', $comment);

                return $this->ok('Comentario guardado.', ['id' => $id, 'history' => $this->qHistory($id)]);
            });
        }, 'No se pudo guardar el comentario.');
    }

    // -- WhatsApp --

    /*  «Enviar por WhatsApp» del detalle (el «Reenviar» de alpha): manda otra vez
        el aviso del pedido, con sus datos de hoy, a los destinatarios de
        WhatsApp › Avisos. Quién y cuándo lo decide core::noticeBlock. */
    public function resendOrderNotice() {
        $fail = $this->need('cancel', 'enviar avisos de WhatsApp') ?: $this->needBranch();
        if ($fail) return $fail;

        $id    = $this->postId();
        $order = $id > 0 ? $this->qGetOrder($id, $this->branchId()) : null;

        if (!$order) return $this->fail(404, "El pedido {$id} no existe en " . $this->scope()['branch'] . '.');

        $block = $this->noticeBlock($order);
        if ($block !== '') return $this->fail(409, $block);

        // Cada envío tarda unos segundos: se suelta la sesión para no frenar a la cajera.
        session_write_close();

        $sent = $this->notifyOrder($id, true);

        if (!$sent) return $this->fail(500, 'No se pudo enviar el aviso. Vuelve a intentar.');

        return ['status' => 200, 'message' => $this->noticeText($sent), 'sent' => $sent];
    }

    // Lo que pasó con el envío, en una frase (waSend no lo dice).
    private function noticeText(array $sent) {
        $ok = (int) $sent['sent'] + (int) $sent['simulated'];

        if ($sent['skipped'] === 'paused') return 'El aviso «Pedido nuevo» está pausado en WhatsApp › Avisos.';
        if ($sent['skipped'] === 'nobody') return 'Nadie recibe el aviso «Pedido nuevo». Agrega destinatarios en WhatsApp › Avisos.';
        if ($sent['skipped'] === 'error')  return 'No se pudo enviar el aviso. Vuelve a intentar.';

        if ($ok === 0) return "No llegó a ningún destinatario ({$sent['failed']} con error).";

        $text = "Aviso enviado a {$ok} destinatario" . ($ok === 1 ? '' : 's');
        $text .= (int) $sent['simulated'] > 0 ? ' (simulado: falta el proveedor de WhatsApp)' : '';

        return $text . ((int) $sent['failed'] > 0 ? "; {$sent['failed']} con error." : '.');
    }

    // -- Entrega --

    // «Entregar» del tablero y del cobro («Cobrar y entregar»). Las reglas viven en core.
    public function deliverOrder() {
        return $this->deliver($this->postId());
    }

    // Entregado, Para producir o No entregado (como alpha): badge de la columna Entrega y detalle.
    public function deliveryStateOrder() {
        return $this->setDeliveryState($this->postId());
    }

    /*  Tablero: la cotización pasa a Pendiente sin anticipo, con todo el total
        por cobrar. La misma regla que «¿Cómo se guarda?» › Pendiente de la
        captura (editOrder status = 'pending'): rol que edita, turno de hoy y
        total mayor a $0. Queda en la bitácora y sale su aviso de pedido nuevo. */
    public function statusOrder() {
        $fail = $this->need('update', 'confirmar pedidos') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();
        if ($id <= 0) return $this->fail(422, 'Falta el pedido.');

        $fail = $this->adoptOrderBranch($id, 'edit') ?: $this->needEditTurn();
        if ($fail) return $fail;

        $answer = $this->attempt(function () use ($id) {
            return $this->transaction(function () use ($id) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                $block = $this->editBlock($order);
                if ($block !== '') return $this->fail(409, $block);

                if ((int) $order['sale_status_id'] !== self::QUOTE) return $this->fail(409, "El pedido P{$id} ya no es cotización.");
                if ((float) $order['total'] <= 0.005) return $this->fail(422, 'Una cotización en $0 no pasa a Pendiente: agrega sus productos primero.');

                $this->must($this->qUpdateOrder([
                    'values' => ['sale_status_id', 'edit_user_id', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [self::PENDING, $this->userId() ?: null, $id]
                ]), 'statusOrder');

                $this->log($id, 'edition', 'Pedido confirmado', 'Estado: Cotización » Pendiente, sin anticipo. Por cobrar ' . money($order['total']) . '.');

                return $this->ok("Pedido P{$id} pasó a Pendiente sin anticipo.", ['id' => $id, 'pending' => true]);
            });
        }, 'No se pudo cambiar el pedido.');

        // Como editOrder: la cotización que pasa a Pendiente es un pedido terminado. Nunca tumba el cambio.
        if (!empty($answer['pending'])) {
            session_write_close();
            $this->notifyOrder($id);
        }

        return $answer;
    }

    // Capturar = crear o editar: con una de las dos se abre el formulario.
    private function needCapture() {
        if ($this->need('create') === null || $this->need('update') === null) return null;

        return ['status' => 403, 'message' => 'Tu rol no tiene permiso para capturar pedidos en esta sucursal.', 'row' => []];
    }

    // -- Captura: opciones --

    // «Nuevo pedido» de la lista: el turno se revisa ANTES de ir a pedido.php,
    // con la misma regla que formOptions (is_new). 200 = se puede capturar.
    public function getNewOrderTurn() {
        $fail = $this->need('create') ?: $this->needBranch() ?: $this->needTurn();

        return $fail ?: ['status' => 200];
    }

    // order_id: editar un pedido de otra sucursal trae el catálogo y los clientes de la suya.
    // Crear y editar piden el turno de hoy abierto, como alpha (editar: core::needEditTurn).
    public function formOptions() {
        $orderId = $this->postId('order_id');

        $fail = $this->needCapture() ?: $this->needBranch();
        if (!$fail && $this->post('is_new') === '1') $fail = $this->needTurn();
        if (!$fail && $this->post('is_new') !== '1') $fail = $this->adoptOrderBranch($orderId, 'edit') ?: ($orderId > 0 ? $this->needEditTurn() : null);
        if ($fail) return $fail;

        return $this->attempt(function () {
            $customers  = [];
            $products   = [];
            $categories = [];
            $groups     = [];

            foreach ($this->qCustomerOptions($this->branchId(), $this->postId('customer_id')) as $c) {
                $customers[] = ['id' => (int) $c['id'], 'valor' => $this->customerLabel($c['name'], $c['phone'])];
            }

            foreach ($this->qCatalogProducts($this->companyId(), $this->branchId()) as $p) {
                $category = $p['category'] !== '' ? $p['category'] : 'Sin categoría';
                $key      = mb_strtolower($category, 'UTF-8');

                if (!isset($categories[$key])) {
                    $categories[$key] = ['id' => (int) $p['category_id'], 'name' => $category, 'icon' => '', 'color' => '', 'total' => 0];
                }

                // Ícono y color elegidos en Catálogo › Categorías; '' = la pantalla lo elige por el nombre / gris.
                if ($categories[$key]['icon'] === '')  $categories[$key]['icon']  = $p['category_icon'];
                if ($categories[$key]['color'] === '') $categories[$key]['color'] = $p['category_color'];

                $categories[$key]['total']++;
                $categoryId = $categories[$key]['id'];

                $products[] = [
                    'id'          => (int) $p['id'],
                    'valor'       => $p['name'] . ' · ' . money($p['price']),
                    'name'        => $p['name'],
                    'price'       => (float) $p['price'],
                    'category_id' => $categoryId,
                    'category'    => $category,
                    'image'       => $p['image'],
                    'sku'         => $p['sku'],
                    'barcode'     => $p['barcode']
                ];
            }

            usort($categories, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

            foreach ($this->qModifierOptions($this->companyId()) as $m) {
                $groupId = (int) $m['group_id'];

                if (!isset($groups[$groupId])) {
                    $groups[$groupId] = [
                        'id'       => $groupId,
                        'name'     => $m['group_name'],
                        'multiple' => $this->isMultiple($m['is_extra'], $m['group_name'], $groupId),
                        'options'  => []
                    ];
                }

                $groups[$groupId]['options'][] = [
                    'id'    => (int) $m['id'],
                    'valor' => $m['name'] . ' · ' . money($m['price']),
                    'name'  => $m['name'],
                    'price' => (float) $m['price']
                ];
            }

            return [
                'status'     => 200,
                'branch'     => $this->scope()['branch'],
                'today'      => date('Y-m-d'),
                'customers'  => $customers,
                'products'   => $products,
                'categories' => $categories,
                'groups'     => array_values($groups),
                'turns'      => $this->post('is_new') === '1' ? $this->branchTurns() : (object) [],
                'actions'    => $this->actions()
            ];
        }, 'No se pudieron cargar las opciones del pedido.');
    }

    private function customerLabel($name, $phone) {
        $name = trim((string) $name) !== '' ? trim($name) : 'Sin nombre';

        return trim((string) $phone) !== '' ? $name . ' · ' . trim($phone) : $name;
    }

    // -- Captura: cliente nuevo --

    // Un telefono que ya existe en la sucursal no duplica: se devuelve ese cliente.
    // order_id: al editar un pedido de otra sucursal, el cliente nace en la suya.
    public function addCustomer() {
        $fail = $this->needCapture() ?: $this->needBranch() ?: $this->adoptOrderBranch($this->postId('order_id'), 'edit');
        if ($fail) return $fail;

        // 'mora marin' -> 'Mora Marin' (lista del 21/12/2026): la base guarda cada palabra con mayúscula inicial.
        $name  = mb_convert_case(trim((string) preg_replace('/\s+/u', ' ', $this->post('name'))), MB_CASE_TITLE, 'UTF-8');
        $phone = preg_replace('/\D/', '', $this->post('phone'));

        if ($name === '')               return $this->fail(422, 'Escribe el nombre del cliente.');
        if ($this->tooLong($name, 120)) return $this->fail(422, 'El nombre admite hasta 120 caracteres.');
        if (strlen($phone) !== 10)      return $this->fail(422, 'El teléfono debe tener 10 dígitos.');

        return $this->attempt(function () use ($name, $phone) {
            return $this->transaction(function () use ($name, $phone) {
                $found = $this->qFindCustomerByPhone($this->branchId(), $phone);

                if ($found) {
                    $label = $found['name'] !== '' ? $found['name'] : 'otro cliente';

                    return $this->ok("Ese teléfono ya es de {$label}. Se eligió ese cliente.", [
                        'existing' => true,
                        'customer' => ['id' => (int) $found['id'], 'valor' => $this->customerLabel($found['name'], $found['phone'])]
                    ]);
                }

                $this->must($this->qCreateCustomer([
                    'values' => ['name', 'phone', 'branch_id', 'active'],
                    'data'   => [$name, $phone, $this->branchId(), 1]
                ]), 'addCustomer');

                $id = $this->qLastInsertId();
                if ($id <= 0) throw new RuntimeException('addCustomer: sin id');

                return $this->ok('Cliente agregado.', [
                    'existing' => false,
                    'customer' => ['id' => $id, 'valor' => $this->customerLabel($name, $phone)]
                ]);
            });
        }, 'No se pudo guardar el cliente.');
    }

    // -- Captura: fotos --

    /*  Las fotos se suben al elegirlas y se ligan al guardar el pedido. Las que
        nunca se guardan se quedan en la carpeta sin registro (aceptado). */
    public function uploadImages() {
        $fail = $this->needCapture() ?: $this->needBranch();
        if ($fail) return $fail;

        $files = isset($_FILES['archivos']) && is_array($_FILES['archivos']['name']) ? $_FILES['archivos'] : null;

        if (!$files || count($files['name']) === 0) return $this->fail(422, 'No llegó ninguna foto.');
        if (count($files['name']) > self::MAX_PHOTOS) return $this->fail(422, 'Sube hasta ' . self::MAX_PHOTOS . ' fotos a la vez.');

        return $this->attempt(function () use ($files) {
            $folder = $this->imageFolder();
            $disk   = $this->diskPath($folder);

            if (!is_dir($disk) && !@mkdir($disk, 0775, true) && !is_dir($disk)) {
                throw new RuntimeException('uploadImages: no se pudo crear ' . $disk);
            }

            $images = [];
            $errors = [];

            foreach ($files['name'] as $i => $original) {
                $original = trim(basename((string) $original));
                $label    = $original !== '' ? $original : 'Foto ' . ($i + 1);

                if ((int) $files['error'][$i] !== UPLOAD_ERR_OK) { $errors[] = "{$label}: no se pudo subir."; continue; }
                if ((int) $files['size'][$i] > self::IMAGE_MAX)  { $errors[] = "{$label}: pesa más de 5 MB."; continue; }

                $info = @getimagesize($files['tmp_name'][$i]);

                if ($info === false || !isset($this->imageTypes[$info[2]])) {
                    $errors[] = "{$label}: solo se aceptan JPG, PNG, WEBP o GIF.";
                    continue;
                }

                $name = 'cake_' . bin2hex(random_bytes(8)) . '.' . $this->imageTypes[$info[2]];

                if (!move_uploaded_file($files['tmp_name'][$i], $disk . $name)) {
                    $errors[] = "{$label}: no se pudo guardar.";
                    continue;
                }

                $images[] = ['path' => $folder . $name, 'name' => $name, 'original_name' => mb_substr($label, 0, 255, 'UTF-8')];
            }

            if (empty($images)) {
                return ['status' => 422, 'message' => implode(' ', $errors), 'images' => [], 'errors' => $errors];
            }

            $message = count($images) === 1 ? 'Foto agregada.' : count($images) . ' fotos agregadas.';

            return $this->ok($message, ['images' => $images, 'errors' => $errors]);
        }, 'No se pudieron subir las fotos.');
    }

    // Relativa a la raiz del sitio, como las de alpha ("alpha_files/..."): el detalle la pinta con "/".
    private function imageFolder() {
        return 'pro_files/' . $this->companyId() . '/' . $this->branchId() . '/order/custom/';
    }

    private function diskPath($relative) {
        $root = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']) : '';

        return rtrim($root, '/') . '/' . $relative;
    }

    // -- Captura: guardar --

    public function addOrder() {
        $fail = $this->need('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $token = $this->post('token');
        $again = $this->tokenResult($token);
        if ($again) return $again;

        $closed = $this->needTurn();
        if ($closed) return $closed;

        $answer = $this->attempt(function () {
            $in = $this->orderInput(null);
            if (isset($in['status'])) return $in;

            $lines = $this->resolveLines($in['lines'], null);
            if (isset($lines['status'])) return $lines;

            $subtotal = $this->linesTotal($lines);

            // status = 'pending': se eligio Pendiente sin anticipo («¿Cómo se guarda?»
            // de la captura). Nace confirmado, con todo el saldo por cobrar. Sin
            // importe no hay saldo: queda cotizacion.
            $pending = $this->post('status') === 'pending' && $subtotal > 0.005;

            return $this->transaction(function () use ($in, $lines, $subtotal, $pending) {
                $turn = $this->qOpenTurn($this->branchId());

                $this->must($this->qCreateOrder([
                    'values' => [
                        'branch_id', 'customer_id', 'user_id', 'turn_id', 'sale_type_id', 'sale_status_id',
                        'delivery_method', 'delivery_status', 'delivery_date', 'delivery_time', 'location', 'note',
                        'subtotal', 'discount_amount', 'total', 'active'
                    ],
                    'data' => [
                        $this->branchId(), $in['customer_id'], $this->userId() ?: null, $turn ? (int) $turn['id'] : null, 1, $pending ? self::PENDING : self::QUOTE,
                        $in['delivery_method'], 0, $in['delivery_date'], $in['delivery_time'], $in['location'], $in['note'],
                        $subtotal, 0, $subtotal, 1
                    ]
                ]), 'addOrder');

                $id = $this->qLastInsertId();
                if ($id <= 0) throw new RuntimeException('addOrder: sin id');

                $this->must($this->qUpdateOrder(['values' => ['folio'], 'where' => ['id'], 'data' => [(string) $id, $id]]), 'addOrder folio');

                foreach ($lines as $line) {
                    $this->createLine($id, $line);
                }

                $as = $pending ? 'pendiente' : 'cotización';

                $this->log($id, 'event', 'Pedido creado',
                    "Pedido creado como {$as} — total " . money($subtotal) . ', ' . $this->productsText(count($lines)));

                return $this->ok("Pedido P{$id} guardado como {$as}.", ['id' => $id, 'pending' => $pending]);
            });
        }, 'No se pudo guardar el pedido.');

        $this->rememberToken($token, $answer);

        // Pendiente sin anticipo = pedido terminado: su aviso de WhatsApp (nunca tumba el guardado).
        // La cotización avisa hasta su primer cobro (ctrl-cobro).
        if (!empty($answer['pending'])) {
            session_write_close();
            $this->notifyOrder((int) $answer['id']);
        }

        return $answer;
    }

    public function editOrder() {
        $fail = $this->need('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();
        if ($id <= 0) return $this->fail(422, 'Falta el pedido.');

        $fail = $this->adoptOrderBranch($id, 'edit') ?: $this->needEditTurn();
        if ($fail) return $fail;

        $token = $this->post('token');
        $again = $this->tokenResult($token);
        if ($again) return $again;

        // Lo que cambió, para el aviso «Pedido editado» (notifyOrderEdit): lo mismo que la bitácora, sin la nota del corte.
        $notice = [];

        // Un pagado sin entregar, con el pase de la contraseña (verifyPaidEdit): como alpha › paidOpen.
        $paidEdit = false;

        $answer = $this->attempt(function () use ($id, &$notice, &$paidEdit) {
            return $this->transaction(function () use ($id, &$notice, &$paidEdit) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                $paidEdit = (int) $order['sale_status_id'] === self::PAID;

                $block = $paidEdit ? $this->paidEditBlock($order, $id) : $this->editBlock($order);
                if ($block !== '') return $this->fail(409, $block);

                $in = $this->orderInput($order);
                if (isset($in['status'])) return $in;

                // El cliente ya quedó ligado a lo cobrado (como alpha › lockPaidOrderForm).
                if ($paidEdit && (int) $in['customer_id'] !== (int) $order['customer_id']) {
                    return $this->fail(409, 'El cliente de un pedido pagado no cambia.');
                }

                $current = $this->currentLines($id);
                $lines   = $this->resolveLines($in['lines'], $current);
                if (isset($lines['status'])) return $lines;

                $subtotal = $this->linesTotal($lines);
                $total    = round($subtotal - (float) $order['discount_amount'], 2);

                if ($total < 0) {
                    return $this->fail(422, 'El total no puede quedar por debajo del descuento de ' . money($order['discount_amount']) . '.');
                }

                if ($total < round((float) $order['paid'], 2)) {
                    return $this->fail(422, 'El total (' . money($total) . ') quedaría por debajo de lo abonado (' . money($order['paid']) . ').');
                }

                // Antes de escribir: transaction() confirma lo hecho aunque se devuelva un fail.
                // La cajera en un pendiente de corte cerrado (como alpha): lo de días anteriores queda fijo.
                $fixed = !$paidEdit && $this->lockOld($order) ? $this->fixedBlock($current, $lines) : '';
                if ($fixed !== '') return $this->fail(403, $fixed);

                // Un pagado (como alpha › baja con motivo): con la autorización, lo ya cobrado se quita o cambia, con motivo.
                $reason = $paidEdit ? trim((string) preg_replace('/\s+/u', ' ', $this->post('reason'))) : '';

                if ($paidEdit && $this->touchesPaid($current, $lines) && mb_strlen($reason, 'UTF-8') < 5) {
                    return ['status' => 422, 'message' => 'Escribe el motivo de la corrección (mínimo 5 caracteres).', 'reason' => true];
                }

                if ($this->tooLong($reason, 200)) return $this->fail(422, 'El motivo admite hasta 200 caracteres.');

                $retotal = round((float) $order['total'], 2) !== $total;

                // status = 'pending': la cotización se eligió Pendiente sin anticipo («¿Cómo se
                // guarda?» de la ventana de pagos, como addOrder). Sin importe sigue cotización.
                $pending = $this->post('status') === 'pending' && (int) $order['sale_status_id'] === self::QUOTE && $total > 0.005;

                // Un pagado al que se le agregó algo (como alpha): con saldo vuelve a Pendiente.
                $due    = round($total - (float) $order['paid'], 2);
                $reopen = $paidEdit && $due > 0.005;

                $changes = $this->headerChanges($order, $in);
                $kept    = [];

                foreach ($lines as $line) {
                    if ($line['id'] > 0) {
                        $kept[$line['id']] = true;
                        $changes = array_merge($changes, $this->updateLine($line, $current));
                    } else {
                        $this->createLine($id, $line);
                        $changes[] = 'Agregó ' . $line['name'] . ' ×' . $line['quantity'];
                    }
                }

                foreach ($current['lines'] as $lineId => $old) {
                    if (isset($kept[$lineId])) continue;

                    $this->must($this->qUpdateLine([
                        'values' => ['active', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        'data'   => [0, $lineId]
                    ]), 'editOrder quitar linea');

                    $changes[] = 'Quitó ' . $old['name'];
                }

                if ($pending) $changes[] = 'Estado: Cotización » Pendiente';
                if ($reopen)  $changes[] = 'Estado: Pagado » Pendiente';

                if (empty($changes)) return $this->ok('Sin cambios.', ['id' => $id, 'unchanged' => true]);

                if ($retotal) {
                    $changes[] = 'Total: ' . money($order['total']) . ' » ' . money($total);

                    if ($this->cutNote($order) !== '' && in_array((int) $order['sale_status_id'], [self::PENDING, self::PAID], true)) $changes[] = $this->cutNote($order);
                }

                $this->must($this->qUpdateOrder([
                    'values' => [
                        'customer_id', 'delivery_method', 'delivery_date', 'delivery_time', 'location', 'note',
                        'subtotal', 'total', 'edit_user_id', 'updated_at = NOW()'
                    ],
                    'where' => ['id'],
                    'data'  => [
                        $in['customer_id'], $in['delivery_method'], $in['delivery_date'], $in['delivery_time'], $in['location'], $in['note'],
                        $subtotal, $total, $this->userId() ?: null, $id
                    ]
                ]), 'editOrder');

                if ($pending || $reopen) {
                    $this->must($this->qUpdateOrder([
                        'values' => ['sale_status_id'],
                        'where'  => ['id'],
                        'data'   => [self::PENDING, $id]
                    ]), 'editOrder pendiente');
                }

                // Como alpha (logOrderEditionDiff): el pagado dice quién lo autorizó con su contraseña y, si se corrigió lo cobrado, el motivo.
                $this->log($id, 'edition', 'Pedido editado', implode(' · ', $changes) . ($paidEdit ? $this->paidPassNote($id) : '') . ($reason !== '' ? " — Motivo: {$reason}" : ''));

                $cut    = $this->cutNote($order);
                $notice = array_values(array_filter($changes, fn ($change) => $cut === '' || $change !== $cut));

                $message = $pending ? "Pedido P{$id} guardado como pendiente."
                         : ($reopen ? "Pedido P{$id} actualizado: queda pendiente con saldo de " . money($due) . '.' : "Pedido P{$id} actualizado.");

                return $this->ok($message, ['id' => $id, 'pending' => $pending]);
            });
        }, 'No se pudo guardar el pedido.');

        $this->rememberToken($token, $answer);

        // Guardado: el pase de la contraseña se gasta. Otra edición la vuelve a pedir.
        if ($paidEdit && (int) ($answer['status'] ?? 0) === 200) $this->dropPaidPass($id);

        // La cotización que pasa a Pendiente sin anticipo = pedido terminado: su aviso, como addOrder.
        // Un pedido que ya se avisó: «Pedido editado» con lo que cambió (solo si ya salió «Pedido nuevo»). Nunca tumba el guardado.
        if (!empty($answer['pending'])) {
            session_write_close();
            $this->notifyOrder((int) $answer['id']);
        } elseif ((int) ($answer['status'] ?? 0) === 200 && empty($answer['unchanged']) && $notice) {
            session_write_close();
            $this->notifyOrderEdit($id, $notice);
        }

        return $answer;
    }

    // Solo fecha, hora, tipo de entrega, dirección y nota. Lo mismo que en el calendario.
    public function editOrderDelivery() {
        $notice = [];
        $answer = $this->editDelivery($this->postId(), false, $notice);

        return $this->deliveryNotice($answer, $notice);
    }

    /*  «Editar» un pedido pagado y entregado (alpha › editOrderPaid): quien
        edita pedidos, con el pase de su contraseña (verifyPaidEdit) y el turno
        de hoy abierto. Solo cambian fecha, hora, tipo de entrega, dirección y
        nota; productos, cliente y pagos quedan. Guardado, el pase se gasta. */
    public function editPaidOrder() {
        $notice = [];
        $answer = $this->editDelivery($this->postId(), true, $notice);

        if ((int) ($answer['status'] ?? 0) === 200) $this->dropPaidPass($this->postId());

        return $this->deliveryNotice($answer, $notice);
    }

    /*  «Quién autoriza» de la ventana «Pedido liquidado»: el Dueño y los
        Supervisores de la sucursal del pedido, con contraseña. me = quien
        opera, para dejarlo elegido si está en la lista. */
    public function lsPaidAuthorizers() {
        $fail = $this->need('update', 'editar pedidos') ?: $this->needBranch();
        if ($fail) return $fail;

        $fail = $this->adoptOrderBranch($this->postId(), 'edit');
        if ($fail) return $fail;

        return ['status' => 200, 'authorizers' => $this->paidEditAuthorizers(), 'me' => (int) $this->userId()];
    }

    /*  «Editar» un pagado, paso 1 (como alpha › verifyOrderEditKey): lo
        autoriza un Dueño o Supervisor con SU contraseña, ANTES de abrir nada,
        para no descubrir una mal escrita después de capturar. Correcta, deja
        el pase de ese pedido con quién autorizó (core::grantPaidPass), que
        revisan editOrder y editPaidOrder al guardar. El entregado ya no se
        edita (core::paidOpenBlock). */
    public function verifyPaidEdit() {
        $fail = $this->need('update', 'editar pedidos') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();
        if ($id <= 0) return $this->fail(422, 'Falta el pedido.');

        $fail = $this->adoptOrderBranch($id, 'edit') ?: $this->needEditTurn();
        if ($fail) return $fail;

        $order = $this->qGetOrder($id, $this->branchId());

        if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');
        if ((int) $order['sale_status_id'] !== self::PAID) return $this->fail(409, 'El pedido ya no está pagado: vuelve a abrirlo para editarlo.');

        $block = $this->paidOpenBlock($order);
        if ($block !== '') return $this->fail(409, $block);

        $user = $this->needBossKey('editar el pedido');
        if (isset($user['status'])) return $user;

        $this->grantPaidPass($id, $user);

        return $this->ok("Autorizó {$user['name']}.", ['id' => $id]);
    }

    // «Pedido editado» por WhatsApp con lo que cambió de la entrega, como editOrder (solo si ya salió «Pedido nuevo»). Nunca tumba el guardado.
    private function deliveryNotice($answer, array $notice) {
        if ((int) ($answer['status'] ?? 0) === 200 && empty($answer['unchanged']) && $notice) {
            session_write_close();
            $this->notifyOrderEdit($this->postId(), $notice);
        }

        return $answer;
    }

    /*  Cancelar no borra: el pedido queda en la lista como Cancelado. Lo
        autoriza Dueño o Supervisor (permiso cancel) con su contraseña; la
        cajera (permiso update) cancela cotizaciones, como alpha (core::cancelRole).
        Un pagado también se cancela: sus pagos del turno abierto (los del día)
        se desactivan y salen del corte; lo cobrado en turnos cerrados queda
        como saldo a favor (cancelSplit). Todo queda en la bitácora. */
    public function cancelOrder() {
        $fail = ($this->need('cancel') === null || $this->need('update') === null ? null : $this->need('cancel')) ?: $this->needBranch();
        if ($fail) return $fail;

        $id     = $this->postId();
        $reason = trim((string) preg_replace('/\s+/u', ' ', $this->post('reason')));

        if ($id <= 0)                     return $this->fail(422, 'Falta el pedido.');
        if ($reason === '')               return $this->fail(422, 'Escribe el motivo de la cancelación.');
        if ($this->tooLong($reason, 255)) return $this->fail(422, 'El motivo admite hasta 255 caracteres.');

        $fail = $this->adoptOrderBranch($id, 'cancel');
        if ($fail) return $fail;

        // El rol se revisa antes de la contraseña: un intento que no podía pasar no gasta intentos.
        $peek = $this->qGetOrder($id, $this->branchId());
        $role = $peek ? $this->cancelRole($peek) : '';
        if ($role !== '') return $this->fail(403, $role);

        $fail = $this->needKey('cancelar');
        if ($fail) return $fail;

        return $this->attempt(function () use ($id, $reason) {
            return $this->transaction(function () use ($id, $reason) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                // Todo se valida antes de escribir: transaction() confirma lo hecho aunque se devuelva un fail.
                $role = $this->cancelRole($order);
                if ($role !== '') return $this->fail(403, $role);

                $isPaid   = (int) $order['sale_status_id'] === self::PAID;
                $payments = $isPaid ? $this->qPayments($id) : [];

                $block = $this->cancelBlock($order, $isPaid ? $payments : null);
                if ($block !== '') return $this->fail(409, $block);

                $split = $isPaid ? $this->cancelSplit($order, $payments) : ['undo' => [], 'undone' => 0, 'kept' => round((float) $order['paid'], 2)];

                $this->must($this->qUpdateOrder([
                    'values' => ['sale_status_id', 'cancel_reason', 'cancelled_at = NOW()', 'cancel_user_id', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [self::CANCELLED, $reason, $this->userId() ?: null, $id]
                ]), 'cancelOrder');

                foreach ($split['undo'] as $payment) {
                    $this->must($this->qUpdatePayment([
                        'values' => ['active', 'deleted_at = NOW()', 'deleted_user_id', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        'data'   => [0, $this->userId() ?: null, (int) $payment['id']]
                    ]), 'cancelOrder payment');

                    $this->log($id, 'deletion', 'Pago anulado', ($payment['method'] ?: 'Sin método') . ' ' . money($payment['amount'])
                        . ' del turno ' . $payment['turn_folio'] . ' · por la cancelación del pedido. Sale del corte del turno.');
                }

                $cutNote = $this->cutNote($order);
                $undone  = $split['undone'] > 0
                    ? (count($split['undo']) === 1 ? 'Se anuló 1 pago' : 'Se anularon ' . count($split['undo']) . ' pagos') . ' del turno abierto por ' . money($split['undone']) . '.'
                    : '';

                $this->log($id, 'cancellation', $isPaid ? 'Pedido pagado cancelado' : 'Pedido cancelado',
                    'Motivo: ' . $reason . ($undone !== '' ? ' · ' . $undone : '') . ($cutNote !== '' ? ' · ' . $cutNote : ''));

                $paid    = $split['kept'];
                $message = "Pedido P{$id} cancelado." . ($undone !== '' ? ' ' . $undone : '') . ($cutNote !== '' ? ' ' . $cutNote : '');

                if ($paid > 0) {
                    $customerId = (int) $order['customer_id'];

                    $this->must($this->qUpdateCustomer([
                        'values' => ['wallet = IFNULL(wallet, 0) + ?', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        'data'   => [$paid, $customerId]
                    ]), 'cancelOrder wallet');

                    $name    = $this->qCustomerName($customerId) ?: 'el cliente';
                    $wallet  = ($isPaid ? 'Lo cobrado en turnos cerrados (' . money($paid) . ')' : 'El anticipo de ' . money($paid))
                             . ' queda como saldo a favor de ' . $name . '.';
                    $message = "Pedido P{$id} cancelado." . ($undone !== '' ? ' ' . $undone : '') . ' ' . $wallet . ($cutNote !== '' ? ' ' . $cutNote : '');

                    $this->log($id, 'payment', 'Saldo a favor', $wallet);
                }

                return $this->ok($message, ['id' => $id, 'wallet' => $paid, 'undone' => $split['undone']]);
            });
        }, 'No se pudo cancelar el pedido.');
    }

    /*  root (Developer) y el Dueño (core::deleteRole). Con motivo y su contraseña. Es borrado lógico (active = 0): el pedido sale
        de las listas y la bitácora guarda quién y por qué. Un cancelado con dinero
        (15/12/2026, core::deleteBlock): sus pagos del turno abierto se anulan y
        salen del corte, y se le quita al cliente el saldo a favor que dejó la
        cancelación; la caja le devuelve el dinero. */
    public function deleteOrder() {
        if (!$this->isOwner()) return ['status' => 403, 'message' => 'Solo el Dueño o root (Developer) pueden eliminar pedidos.', 'row' => []];

        $fail = $this->needBranch();
        if ($fail) return $fail;

        $id     = $this->postId();
        $reason = trim((string) preg_replace('/\s+/u', ' ', $this->post('reason')));

        if ($id <= 0)                        return $this->fail(422, 'Falta el pedido.');
        if (mb_strlen($reason, 'UTF-8') < 5) return $this->fail(422, 'Escribe el motivo de la eliminación (mínimo 5 caracteres).');
        if ($this->tooLong($reason, 255))    return $this->fail(422, 'El motivo admite hasta 255 caracteres.');

        $fail = $this->adoptOrderBranch($id, 'delete');
        if ($fail) return $fail;

        // Rol y dinero se revisan antes de la contraseña: un intento que no podía pasar no gasta intentos.
        $peek = $this->qGetOrder($id, $this->branchId());
        $role = $peek ? ($this->deleteRole($peek) ?: $this->deleteBlock($peek, $this->qPayments($id))) : '';
        if ($role !== '') return $this->fail(409, $role);

        $fail = $this->needKey('eliminar');
        if ($fail) return $fail;

        return $this->attempt(function () use ($id, $reason) {
            return $this->transaction(function () use ($id, $reason) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                // Todo se valida antes de escribir: transaction() confirma lo hecho aunque se devuelva un fail.
                $payments   = $this->qPayments($id);
                $customerId = (int) $order['customer_id'];
                $wallet     = $customerId > 0 ? $this->qCustomerWallet($customerId, true) : 0.0;

                $block = $this->deleteRole($order) ?: $this->deleteBlock($order, $payments, $wallet);
                if ($block !== '') return $this->fail(409, $block);

                foreach ($payments as $payment) {
                    $this->must($this->qUpdatePayment([
                        'values' => ['active', 'deleted_at = NOW()', 'deleted_user_id', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        'data'   => [0, $this->userId() ?: null, (int) $payment['id']]
                    ]), 'deleteOrder payment');

                    $this->log($id, 'deletion', 'Pago anulado', ($payment['method'] ?: 'Sin método') . ' ' . money($payment['amount'])
                        . ' del turno ' . $payment['turn_folio'] . ' · por la eliminación del pedido. Sale del corte del turno.');
                }

                $refund = $this->deleteRefund($payments);
                $back   = '';

                if ($refund > 0) {
                    $this->must($this->qUpdateCustomer([
                        'values' => ['wallet = IFNULL(wallet, 0) - ?', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        'data'   => [$refund, $customerId]
                    ]), 'deleteOrder wallet');

                    $name = $this->qCustomerName($customerId) ?: 'el cliente';
                    $back = 'Se quitan ' . money($refund) . ' del saldo a favor de ' . $name . ': la caja se los devuelve.';

                    $this->log($id, 'payment', 'Saldo a favor', $back);
                }

                $this->log($id, 'deletion', 'Pedido eliminado', 'Motivo: ' . $reason);

                $this->must($this->qUpdateOrder([
                    'values' => ['active', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [0, $id]
                ]), 'deleteOrder');

                // Un pedido entregado sin cobro (total 0) ya había salido del almacén: regresa.
                $this->invSaleBack($id, "Pedido P{$id} eliminado: {$reason}");

                return $this->ok("Pedido P{$id} eliminado." . ($back !== '' ? ' ' . $back : ''), ['id' => $id, 'refund' => $refund]);
            });
        }, 'No se pudo eliminar el pedido.');
    }

    // -- Captura: lectura y validacion --

    /*  El encabezado del pedido, limpio. $current = el pedido bloqueado (editar)
        o null (nuevo). Devuelve los campos o la respuesta 422. */
    private function orderInput($current) {
        $customerId = $this->postId('customer_id');
        $method     = $this->post('delivery_method') === '1' ? 1 : 0;
        $date       = $this->postDate('delivery_date', null);
        $time       = $this->postTime('delivery_time');
        $location   = $method === 1 ? trim((string) preg_replace('/\s+/u', ' ', $this->post('location'))) : '';
        $note       = $this->textOrNull('note');
        $lines      = $this->postedJson('lines');

        if ($customerId <= 0) return $this->fail(422, 'Elige el cliente.');

        $customer = $this->qGetCustomer($customerId);
        $isSame   = $current !== null && (int) $current['customer_id'] === $customerId;
        $isLocal  = $customer && (int) $customer['company_id'] === $this->companyId() && (int) $customer['active'] === 1;

        if (!$customer || (!$isLocal && !$isSame)) return $this->fail(422, 'Ese cliente no está disponible en esta empresa.');

        if ($date === null) return $this->fail(422, 'Elige la fecha de entrega.');
        if ($time === null) return $this->fail(422, 'Elige la hora de entrega.');

        $dateChanged = $current === null || (string) $current['delivery_date'] !== $date;

        if ($dateChanged && $date < date('Y-m-d')) return $this->fail(422, 'La fecha de entrega no puede ser anterior a hoy.');

        // Con envío a domicilio la dirección y la nota son opcionales.
        if ($this->tooLong($location, 255))       return $this->fail(422, 'La dirección admite hasta 255 caracteres.');
        if ($this->tooLong($note, 2000))          return $this->fail(422, 'La nota admite hasta 2,000 caracteres.');

        if (!is_array($lines) || count($lines) === 0) return $this->fail(422, 'Agrega al menos un producto.');
        if (count($lines) > self::MAX_LINES)          return $this->fail(422, 'Un pedido admite hasta ' . self::MAX_LINES . ' productos.');

        return [
            'customer_id'     => $customerId,
            'customer'        => $customer['name'],
            'delivery_method' => $method,
            'delivery_date'   => $date,
            'delivery_time'   => $time,
            'location'        => $location === '' ? null : $location,
            'note'            => $note,
            'lines'           => array_values($lines)
        ];
    }

    // Lo guardado del pedido, por id: lineas, fotos por linea y opciones por producto.
    private function currentLines($saleId) {
        $lines    = [];
        $products = [];

        foreach ($this->qOrderLines($saleId) as $line) {
            $lines[(int) $line['id']] = $line;

            if ((int) $line['is_custom'] === 1) $products[] = (int) $line['product_id'];
        }

        $images = [];

        foreach ($this->qLineImages(array_keys($lines)) as $image) {
            $images[(int) $image['detail_sale_id']][(int) $image['id']] = $image;
        }

        $modifiers = [];

        foreach ($this->qProductModifiers(array_values(array_unique($products))) as $modifier) {
            $modifiers[(int) $modifier['product_id']][(int) $modifier['modifier_id']] = $modifier;
        }

        return ['lines' => $lines, 'images' => $images, 'modifiers' => $modifiers];
    }

    /*  Cada linea del navegador, validada y con los datos que mandan desde la
        base. $current = currentLines() al editar, null en un pedido nuevo.
        Devuelve la lista o la respuesta de error. */
    private function resolveLines(array $raw, $current) {
        $resolved = [];
        $seen     = [];

        foreach ($raw as $n => $item) {
            $pos = 'Producto ' . ($n + 1);

            if (!is_array($item)) return $this->fail(422, "{$pos}: llegó vacío.");

            $id   = isset($item['id']) ? (int) $item['id'] : 0;
            $type = isset($item['type']) ? (string) $item['type'] : '';

            if (!in_array($type, ['product', 'free', 'custom'], true)) return $this->fail(422, "{$pos}: tipo desconocido.");

            $old = null;

            if ($id > 0) {
                if ($current === null || !isset($current['lines'][$id]) || isset($seen[$id])) {
                    return $this->fail(409, "{$pos}: ya no es parte del pedido. Vuelve a abrirlo.");
                }

                $old  = $current['lines'][$id];
                $seen[$id] = true;

                if ($this->lineType($old) !== $type) return $this->fail(409, "{$pos}: no coincide con lo guardado. Vuelve a abrir el pedido.");
            }

            $quantity   = $this->intOf(isset($item['quantity']) ? $item['quantity'] : '');
            $details    = $this->cleanText(isset($item['details']) ? $item['details'] : '');
            $dedication = $this->cleanText(isset($item['dedication']) ? $item['dedication'] : '');

            if ($quantity === null || $quantity < 1 || $quantity > 9999) return $this->fail(422, "{$pos}: la cantidad va de 1 a 9,999.");
            if ($this->tooLong($details, 255))    return $this->fail(422, "{$pos}: los detalles admiten hasta 255 caracteres.");
            if ($this->tooLong($dedication, 255)) return $this->fail(422, "{$pos}: la dedicatoria admite hasta 255 caracteres.");

            $line = [
                'id'         => $id,
                'type'       => $type,
                'product_id' => null,
                'name'       => '',
                'price'      => 0,
                'quantity'   => $quantity,
                'details'    => $details,
                'dedication' => $dedication,
                'portions'   => null,
                'suggested'  => null,
                'modifiers'  => [],
                'images'     => []
            ];

            if ($type === 'product') {
                if ($old) {
                    $line['product_id'] = (int) $old['product_id'];
                    $line['name']       = $old['name'];
                    $line['price']      = (float) $old['price'];
                } else {
                    $productId = isset($item['product_id']) ? (int) $item['product_id'] : 0;
                    $product   = $productId > 0 ? $this->qGetCatalogProduct($productId, $this->companyId(), $this->branchId()) : null;

                    if (!$product) return $this->fail(422, "{$pos}: ese producto ya no está en el catálogo.");

                    $line['product_id'] = (int) $product['id'];
                    $line['name']       = $product['name'];
                    $line['price']      = (float) $product['price'];
                }
            }

            if ($type === 'free') {
                $name  = $this->cleanText(isset($item['name']) ? $item['name'] : '');
                $price = $this->amountOf(isset($item['price']) ? $item['price'] : '', null);

                if ($name === null)                         return $this->fail(422, "{$pos}: escribe el nombre.");
                if ($this->tooLong($name, 150))             return $this->fail(422, "{$pos}: el nombre admite hasta 150 caracteres.");
                if ($price === null || $price > 999999)     return $this->fail(422, "{$pos}: escribe un precio válido.");

                $line['name']  = $name;
                $line['price'] = $price;
            }

            if ($type === 'custom') {
                $cake = $this->resolveCake($item, $old, $current, $pos);
                if (isset($cake['status'])) return $cake;

                $line = array_merge($line, $cake);
            }

            $resolved[] = $line;
        }

        return $resolved;
    }

    // Pastel personalizado: nombre, porciones, opciones con precio de la base y fotos.
    private function resolveCake(array $item, $old, $current, $pos) {
        $name     = $this->cleanText(isset($item['name']) ? $item['name'] : '');
        $portions = $this->intOf(isset($item['portions']) ? $item['portions'] : '');
        $wanted   = isset($item['modifiers']) && is_array($item['modifiers']) ? $item['modifiers'] : [];
        $photos   = isset($item['images']) && is_array($item['images']) ? $item['images'] : [];

        if ($name === null)                                   return $this->fail(422, "{$pos}: escribe el nombre del pastel.");
        if ($this->tooLong($name, 150))                       return $this->fail(422, "{$pos}: el nombre admite hasta 150 caracteres.");
        if ($portions === null || $portions < 1 || $portions > 999) return $this->fail(422, "{$pos}: las porciones van de 1 a 999.");
        if (count($photos) > self::MAX_PHOTOS)                return $this->fail(422, "{$pos}: admite hasta " . self::MAX_PHOTOS . ' fotos.');

        $productId = $old ? (int) $old['product_id'] : 0;
        $saved     = ($old && isset($current['modifiers'][$productId])) ? $current['modifiers'][$productId] : [];

        $ids = [];

        foreach ($wanted as $m) {
            $modifierId = is_array($m) && isset($m['id']) ? (int) $m['id'] : 0;

            if ($modifierId <= 0 || isset($ids[$modifierId])) return $this->fail(422, "{$pos}: hay una opción repetida o vacía.");

            $ids[$modifierId] = is_array($m) && isset($m['quantity']) ? $m['quantity'] : 1;
        }

        if (empty($ids)) return $this->fail(422, "{$pos}: elige al menos una opción del pastel.");

        $catalog = [];

        foreach ($this->qModifiersByIds(array_keys($ids), $this->companyId()) as $row) {
            $catalog[(int) $row['id']] = $row;
        }

        $modifiers = [];
        $perGroup  = [];
        $base      = 0;
        $extras    = 0;

        foreach ($ids as $modifierId => $rawQty) {
            if (isset($saved[$modifierId])) {
                $source   = $saved[$modifierId];
                $price    = (float) $source['price'];
                $groupId  = (int) $source['modifier_group_id'];
                $multiple = $this->isMultiple($source['is_extra'], $source['group_name'], $groupId);
                $label    = $source['group_name'];
            } elseif (isset($catalog[$modifierId]) && (int) $catalog[$modifierId]['alive'] === 1) {
                $source   = $catalog[$modifierId];
                $price    = (float) $source['price'];
                $groupId  = (int) $source['group_id'];
                $multiple = $this->isMultiple($source['is_extra'], $source['group_name'], $groupId);
                $label    = $source['group_name'];
            } else {
                return $this->fail(422, "{$pos}: una de las opciones ya no existe. Quítala y elige otra.");
            }

            $quantity = $multiple ? $this->intOf($rawQty) : 1;

            if ($quantity === null || $quantity < 1 || $quantity > 999) return $this->fail(422, "{$pos}: la cantidad de cada extra va de 1 a 999.");

            if (!$multiple) {
                if (isset($perGroup[$groupId])) return $this->fail(422, "{$pos}: elige solo una opción de «{$label}».");

                $perGroup[$groupId] = true;
                $base += $price;
            } else {
                $extras += $price * $quantity;
            }

            $modifiers[] = ['modifier_id' => $modifierId, 'quantity' => $quantity, 'price' => $price];
        }

        $suggested = round($base * $portions + $extras, 2);
        $price     = $this->amountOf(isset($item['price']) ? $item['price'] : '', $suggested);

        if ($price === null || $price > 999999) return $this->fail(422, "{$pos}: escribe un precio válido o déjalo vacío para usar el sugerido.");

        $savedImages = ($old && isset($current['images'][(int) $old['id']])) ? $current['images'][(int) $old['id']] : [];
        $folder      = $this->imageFolder();
        $images      = [];
        $paths       = [];

        foreach ($photos as $photo) {
            if (!is_array($photo)) return $this->fail(422, "{$pos}: una foto llegó vacía.");

            if (!empty($photo['id'])) {
                if (!isset($savedImages[(int) $photo['id']])) return $this->fail(409, "{$pos}: una foto ya no es parte del pedido. Vuelve a abrirlo.");

                $images[] = ['id' => (int) $photo['id']];
                continue;
            }

            $file = isset($photo['name']) ? (string) $photo['name'] : '';
            $path = isset($photo['path']) ? (string) $photo['path'] : '';

            $valid = preg_match('/^cake_[a-f0-9]{16}\.(jpe?g|png|webp|gif)$/', $file)
                  && $path === $folder . $file
                  && !isset($paths[$path])
                  && is_file($this->diskPath($path));

            if (!$valid) return $this->fail(422, "{$pos}: una foto no se encontró. Vuelve a subirla.");

            $paths[$path] = true;
            $original     = $this->cleanText(isset($photo['original_name']) ? $photo['original_name'] : '');

            $images[] = ['id' => 0, 'path' => $path, 'name' => $file, 'original_name' => $original !== null ? mb_substr($original, 0, 255, 'UTF-8') : $file];
        }

        return [
            'product_id' => $productId > 0 ? $productId : null,
            'name'       => $name,
            'price'      => $price,
            'portions'   => $portions,
            'suggested'  => $suggested,
            'modifiers'  => $modifiers,
            'images'     => $images
        ];
    }

    private function lineType($line) {
        if ((int) $line['is_custom'] === 1) return 'custom';

        return $line['product_id'] === null || $line['product_id'] === '' ? 'free' : 'product';
    }

    // Texto de una sola linea, sin espacios de mas. Vacio = null.
    private function cleanText($value) {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }

    private function linesTotal(array $lines) {
        $total = 0;

        foreach ($lines as $line) {
            $total += $line['price'] * $line['quantity'];
        }

        return round($total, 2);
    }

    private function productsText($count) {
        return $count === 1 ? '1 producto' : "{$count} productos";
    }

    /*  La cajera en un pendiente de un corte cerrado (core::lockOld), como
        alpha: las líneas agregadas antes de hoy no se quitan ni cambian de
        cantidad o precio; las de hoy y las nuevas, sí. '' = puede guardar. */
    private function fixedBlock(array $current, array $lines) {
        $today = date('Y-m-d');
        $sent  = $this->sentLines($lines);

        foreach ($current['lines'] as $lineId => $old) {
            if (substr((string) $old['created_at'], 0, 10) >= $today) continue;

            if (!isset($sent[$lineId])) return "«{$old['name']}» es de un día anterior: quitarlo lo autoriza Dueño o Supervisor.";

            if (!$this->sameLine($sent[$lineId], $old)) {
                return "«{$old['name']}» es de un día anterior: su cantidad y su precio quedan fijos. Cambiarlos lo autoriza Dueño o Supervisor.";
            }
        }

        return '';
    }

    /*  «Editar» un pagado (como alpha › baja con motivo): true = algo que ya
        estaba cobrado se quita, baja de cantidad o cambia de precio. Con la
        autorización de Dueño o Supervisor se puede, con motivo; el total no
        baja de lo cobrado (editOrder). Agregar o subir cantidad, sin motivo. */
    private function touchesPaid(array $current, array $lines) {
        $sent = $this->sentLines($lines);

        foreach ($current['lines'] as $lineId => $old) {
            if (!isset($sent[$lineId])) return true;

            $now = $sent[$lineId];

            if ($now['quantity'] < (int) round((float) $old['quantity'])) return true;
            if (round($now['price'], 2) !== round((float) $old['price'], 2)) return true;
        }

        return false;
    }

    // Las líneas guardadas que vienen del navegador, por id.
    private function sentLines(array $lines) {
        $sent = [];

        foreach ($lines as $line) {
            if ($line['id'] > 0) $sent[$line['id']] = $line;
        }

        return $sent;
    }

    // Misma cantidad y mismo precio que lo guardado.
    private function sameLine(array $now, array $old) {
        return $now['quantity'] === (int) round((float) $old['quantity'])
            && round($now['price'], 2) === round((float) $old['price'], 2);
    }

    // -- Captura: escritura de lineas --

    private function createLine($saleId, array $line) {
        $productId = $line['product_id'];

        if ($line['type'] === 'custom') {
            $this->must($this->qCreateProduct([
                'values' => ['name', 'kind', 'price', 'suggested_price', 'portion_qty', 'is_custom', 'sell_pos', 'in_catalog', 'company_id', 'branch_id', 'active'],
                'data'   => [$line['name'], 'product', $line['price'], $line['suggested'], $line['portions'], 1, 0, 0, $this->companyId(), $this->branchId(), 1]
            ]), 'createLine pastel');

            $productId = $this->qLastInsertId();
            if ($productId <= 0) throw new RuntimeException('createLine: pastel sin id');

            $this->createModifiers($productId, $line['modifiers']);
        }

        $this->must($this->qCreateLine([
            'values' => ['sale_id', 'product_id', 'name', 'price', 'quantity', 'details', 'dedication', 'active'],
            'data'   => [$saleId, $productId, $line['name'], $line['price'], $line['quantity'], $line['details'], $line['dedication'], 1]
        ]), 'createLine');

        $lineId = $this->qLastInsertId();
        if ($lineId <= 0) throw new RuntimeException('createLine: linea sin id');

        $this->createImages($lineId, $line['images']);
    }

    // Cambios de una linea guardada: escribe solo lo que cambio y devuelve el texto.
    private function updateLine(array $line, array $current) {
        $old     = $current['lines'][$line['id']];
        $label   = $old['name'];
        $changes = [];
        $fields  = [];
        $data    = [];

        if ($line['name'] !== $old['name']) {
            $changes[] = "{$label}: nombre » {$line['name']}";
            $fields[]  = 'name';
            $data[]    = $line['name'];
        }

        if (round($line['price'], 2) !== round((float) $old['price'], 2)) {
            $changes[] = "{$label}: precio " . money($old['price']) . ' » ' . money($line['price']);
            $fields[]  = 'price';
            $data[]    = $line['price'];
        }

        if ($line['quantity'] !== (int) round((float) $old['quantity'])) {
            $changes[] = "{$label}: cantidad " . (int) round((float) $old['quantity']) . " » {$line['quantity']}";
            $fields[]  = 'quantity';
            $data[]    = $line['quantity'];
        }

        if ($line['details'] !== $this->cleanText($old['details'])) {
            $changes[] = "{$label}: detalles actualizados";
            $fields[]  = 'details';
            $data[]    = $line['details'];
        }

        if ($line['dedication'] !== $this->cleanText($old['dedication'])) {
            $changes[] = "{$label}: dedicatoria actualizada";
            $fields[]  = 'dedication';
            $data[]    = $line['dedication'];
        }

        if ($line['type'] === 'custom') {
            $changes = array_merge($changes, $this->updateCake($line, $old, $current));
        }

        if (!empty($fields)) {
            $fields[] = 'updated_at = NOW()';
            $data[]   = $line['id'];

            $this->must($this->qUpdateLine(['values' => $fields, 'where' => ['id'], 'data' => $data]), 'updateLine');
        }

        return $changes;
    }

    // El producto del pastel, sus opciones (si cambio el conjunto) y sus fotos.
    private function updateCake(array $line, array $old, array $current) {
        $productId = (int) $old['product_id'];
        $label     = $old['name'];
        $changes   = [];

        if ((int) $old['portion_qty'] !== $line['portions']) {
            $changes[] = "{$label}: porciones " . (int) $old['portion_qty'] . " » {$line['portions']}";
        }

        $saved = isset($current['modifiers'][$productId]) ? $current['modifiers'][$productId] : [];
        $was   = [];
        $now   = [];

        foreach ($saved as $modifierId => $m) {
            $was[$modifierId] = (int) round((float) $m['quantity']);
        }

        foreach ($line['modifiers'] as $m) {
            $now[$m['modifier_id']] = $m['quantity'];
        }

        ksort($was);
        ksort($now);

        if ($was !== $now) {
            $this->must($this->qUpdateProductModifier([
                'values' => ['active', 'updated_at = NOW()'],
                'where'  => ['product_id', 'active = 1'],
                'data'   => [0, $productId]
            ]), 'updateCake opciones');

            $this->createModifiers($productId, $line['modifiers']);

            $changes[] = "{$label}: opciones actualizadas";
        }

        $productChanged = $was !== $now
            || $line['name'] !== $old['product_name']
            || (int) $old['portion_qty'] !== $line['portions']
            || round($line['price'], 2) !== round((float) $old['price'], 2);

        if ($productChanged) {
            $this->must($this->qUpdateProduct([
                'values' => ['name', 'price', 'suggested_price', 'portion_qty', 'updated_at = NOW()'],
                'where'  => ['id'],
                'data'   => [$line['name'], $line['price'], $line['suggested'], $line['portions'], $productId]
            ]), 'updateCake producto');
        }

        $savedImages = isset($current['images'][$line['id']]) ? $current['images'][$line['id']] : [];
        $keep        = [];
        $added       = [];

        foreach ($line['images'] as $image) {
            if ($image['id'] > 0) $keep[$image['id']] = true;
            else $added[] = $image;
        }

        $removed = 0;

        foreach ($savedImages as $imageId => $image) {
            if (isset($keep[$imageId])) continue;

            $this->must($this->qUpdateImage([
                'values' => ['active', 'updated_at = NOW()'],
                'where'  => ['id'],
                'data'   => [0, $imageId]
            ]), 'updateCake quitar foto');

            $removed++;
        }

        $this->createImages($line['id'], $added);

        if (count($added) > 0 || $removed > 0) {
            $changes[] = "{$label}: fotos (+" . count($added) . ", −{$removed})";
        }

        return $changes;
    }

    private function createModifiers($productId, array $modifiers) {
        if (empty($modifiers)) return;

        $rows = [];

        foreach ($modifiers as $m) {
            $rows[] = [$productId, $m['modifier_id'], $m['quantity'], $m['price'], 1];
        }

        $this->must($this->qCreateProductModifier([
            'values' => ['product_id', 'modifier_id', 'quantity', 'price', 'active'],
            'data'   => $rows
        ]), 'createModifiers');
    }

    private function createImages($lineId, array $images) {
        $rows = [];

        foreach ($images as $image) {
            if ($image['id'] > 0) continue;

            $rows[] = [$image['path'], $image['name'], $image['original_name'], $lineId, 1];
        }

        if (empty($rows)) return;

        $this->must($this->qCreateImage([
            'values' => ['path', 'name', 'original_name', 'detail_sale_id', 'active'],
            'data'   => $rows
        ]), 'createImages');
    }

    // Los cambios del encabezado, en texto para la bitacora.
    private function headerChanges($order, array $in) {
        $changes = [];

        if ((int) $order['customer_id'] !== $in['customer_id']) {
            $before    = $this->qGetCustomer((int) $order['customer_id']);
            $changes[] = 'Cliente: ' . ($before ? $before['name'] : 'sin cliente') . ' » ' . $in['customer'];
        }

        if ((string) $order['delivery_date'] !== $in['delivery_date']) {
            $changes[] = 'Fecha de entrega: ' . (dmy($order['delivery_date']) ?: 'sin fecha') . ' » ' . dmy($in['delivery_date']);
        }

        if (substr((string) $order['delivery_time'], 0, 5) !== substr($in['delivery_time'], 0, 5)) {
            $changes[] = 'Hora: ' . (hour12($order['delivery_time']) ?: 'sin hora') . ' » ' . hour12($in['delivery_time']);
        }

        if ((int) $order['delivery_method'] !== $in['delivery_method']) {
            $names     = ['Recoge en tienda', 'Envío a domicilio'];
            $changes[] = 'Entrega: ' . $names[(int) $order['delivery_method'] === 1 ? 1 : 0] . ' » ' . $names[$in['delivery_method']];
        }

        if ($this->cleanText($order['location']) !== $in['location'] && $in['location'] !== null) {
            $changes[] = 'Dirección: ' . $in['location'];
        }

        if (trim((string) $order['note']) !== (string) $in['note']) {
            $changes[] = 'Nota actualizada';
        }

        return $changes;
    }
}

Permission::dispatch(new ctrl(), core::SECTION);
