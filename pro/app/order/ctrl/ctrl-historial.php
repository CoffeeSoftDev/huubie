<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-order.php';
require_once __DIR__ . '/../mdl/mdl-credito.php';
require_once __DIR__ . '/../mdl/mdl-lealtad.php';
require_once __DIR__ . '/../mdl/mdl-ticket.php';
require_once __DIR__ . '/../mdl/mdl-saldo.php';
require_once __DIR__ . '/../mdl/mdl-producto-venta.php';
require_once __DIR__ . '/../mdl/mdl-reabrir.php';

/*  Ventas › Vendido (antes «Historial»: V2 del plan de Ventas; desde el
    27/11/2026 se llama Vendido y vive en el menu de Ventas).

    Reglas que no se ven en el codigo de un vistazo:
      - Ventas de mostrador (V: sale_type_id 3) por fecha de captura o por turno.
      - Pedidos (P: tipo 1) por LO COBRADO: sus pagos que entraron en los turnos
        de la sucursal abiertos en el periodo (la regla del Corte Z), o en el
        turno elegido. El renglon trae solo eso cobrado; su saldo, el de siempre.
      - Todos ven lo mismo. Cobrar el saldo, quitar pagos y descargar: solo
        quien cancela en pos-ventas (Dueño o Supervisor: canAll). Cancelar una
        venta: la casilla «Cancelar venta» de pos-ventas (CANCEL_SALE, al
        inicio solo el Dueño; migración 2026-12-08) y su contraseña, antes de
        abrir la ventana (cancelKey) y otra vez al cancelar (cancelSale).
        Cambiar el cliente: quien edita en pos-ventas (update), como
        «Editar pedido» en Pedidos. La Cajera solo ve, imprime y manda el ticket.
        Eliminar (09/12/2026): solo una venta ya cancelada, solo el Dueño o
        root (isOwner), con motivo y contraseña. Borrado lógico (active = 0),
        como deleteOrder. Con pagos vivos (de turnos cerrados) no se elimina:
        esos cortes cambiarían.
        Editar (21/12/2026): la casilla «Reabrir venta» (REOPEN_SALE) en una
        venta del turno abierto; la abre en la caja con el mismo folio
        (trait SaleReopen; la contraseña y el guardado van en ctrl-ventas).
      - Un pedido aqui es solo para ver (getPedido): se trabaja en Pedidos.
      - Lo cancelado sale en la lista, pero no suma.
      - Lo que se debe = total + propina (la propina va aparte del total).
      - Cancelar:
          pagos del turno abierto      -> borrado logico: salen del corte.
          pagos de un turno cerrado    -> saldo a favor del cliente (customer.wallet).
          turno cerrado sin cliente    -> 409: ese dinero no tiene a donde ir.
      - Quitar un pago deja la venta Pendiente (nunca Cotizacion) y se vuelve a
        cobrar aqui mismo, en el turno abierto. Sin descuentos en el historial.
      - Venta a credito (V3): tiene un 'cargo' vivo en receivable.
          cobrarla aqui            -> cada pago es tambien un 'abono' del cliente.
          quitar un abono          -> se anula con su pago: el cliente vuelve a deber.
          quitar el pago de origen -> 409 (el cargo ya no cuadraria): se cancela.
          cancelarla               -> se anulan cargo y abonos: ya no debe nada.
          cambiarle el cliente     -> 409: el adeudo es de quien la compro.
      - Monedero (V3): aqui no se cobra con monedero, solo en «Vender». Al quitar
        o cancelar un pago hecho con monedero, el dinero regresa al monedero.
      - Tarjeta de lealtad (V4): si la venta abono puntos (kind 'puntos' en
        receivable), cancelarla los anula y los quita del monedero sin dejarlo
        negativo. Esa venta no cambia de cliente. Quitar un pago NO recalcula
        los puntos: se quedan como se dieron al vender.
      - Apartado (plan-ventas-saldo.html, F4): venta V sin entregar
        (delivery_status 0) con su fecha para recoger en delivery_date.
          etiqueta           Apartado (resta y en plazo) · Vencido (resta y paso
                             la fecha: sigue apartado, D3b) · Listo para entregar.
          Tipo «Apartados»   todos los vivos sin entregar, sin importar el periodo.
          abonar y entregar  quien vende (pos-ventas create), como en Pedidos:
                             es terminar una venta. Entregar pide saldo $0 y
                             ahi sale del almacen (invSaleOut).
          cambiar la fecha   Dueño o Supervisor.
          cancelar           el Dueño elige en cada caso (D7), nunca al monedero:
                             devolver  lo del turno abierto sale del corte; lo de
                                       turnos cerrados sale de la caja de hoy como
                                       pago negativo «Devolución de anticipo» (pide
                                       turno abierto: el corte cerrado no cambia).
                             retener   los pagos se quedan vivos y en su corte.
                             Al devolver, lo pagado con monedero regresa al
                             monedero: era dinero del monedero.
      - Venta a credito: la abona quien vende (pos-ventas create), como Pulpos.
        Con fecha de pago (receivable.due_date, opcional) la etiqueta la dice, o
        «Venció el …». Las cuentas pendientes de antes del 06/12/2026 son un
        cargo igual que se nombra «Pendiente» (isPendingCharge).
      - Tipo «Por cobrar» (F6): las V Pendientes con saldo (credito, apartado o
        un pago quitado), de cualquier fecha y turno, la mas vieja arriba.
        Antigüedad = dias desde la venta: 0–7, 8–30, mas de 30. Vencida =
        apartado que paso su fecha para recoger o credito que paso su fecha de
        pago.
      - Se valida todo ANTES de la primera escritura: transaction() solo deshace
        si algo lanza una excepcion. */
class ctrl extends core {

    use CreditLedger;
    use LoyaltyCards;
    use TicketLink;
    use SaleBalance;
    use SaleProductSheet;
    use SaleReopen;

    const SALES        = 'pos-ventas';
    const HISTORY      = 'pos-historial';
    const SALE_TYPE    = 3;
    const ORDER_TYPE   = 1;
    const KINDS        = ['all', 'sale', 'order', 'layaway', 'due'];
    const MAX_PAYMENTS = 6;
    const MAX_AMOUNT   = 1000000;
    const MAX_NOTE     = 200;
    const MAX_REASON   = 255;
    const MAX_ROWS     = 2000;
    const SHEET_MOVES  = 5;     // «Últimos movimientos» de la ficha del producto

    // Casilla «Cancelar venta» de pos-ventas (Configuración › Roles; migración 2026-12-08_permiso-cancelar-venta).
    const CANCEL_SALE  = 'cancelar-venta';

    // Lo que dice la etiqueta de un apartado vivo (SaleBalance::layawayState).
    const LAYAWAY_STATES = ['open' => 'Apartado', 'expired' => 'Vencido', 'ready' => 'Listo para entregar'];

    // «Por cobrar» (F6): tramo de antigüedad => hasta cuantos dias desde la venta (null = sin tope).
    const AGE_BUCKETS = ['d7' => 7, 'd30' => 30, 'old' => null];

    // Filtro «Estado» de la barra (09/12/2026): sale_status_id => lo que dice la opción.
    const STATES = [self::PAID => 'Pagado', self::PENDING => 'Pendiente', self::CANCELLED => 'Cancelado'];

    // -- Arranque --

    public function init() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $scope   = $this->scope();
        $methods = [];

        foreach ($this->saleMethods() as $method) {
            $methods[] = ['id' => (int) $method['id'], 'valor' => $method['name']];
        }

        // El monedero no se cobra aqui, pero si se puede filtrar por el.
        $purse = $this->qWalletMethod($this->branchId());

        if ($purse) $methods[] = ['id' => (int) $purse['id'], 'valor' => $purse['name']];

        return [
            'status'    => 200,
            // logo: el del ticket impreso (ordPrintTicket, pedido-detalle.js).
            'scope'     => ['company' => $scope['company'], 'branch' => $scope['branch'], 'logo' => $this->companyLogo()],
            'actions'   => $this->actions(),
            'history'   => Permission::actions(self::HISTORY),
            'tickets'   => Permission::actions(self::TICKETS),
            'today'     => date('Y-m-d'),
            'turn'      => $this->turnBrief(),
            'day'       => $this->dayBrief(),
            'user'      => ['id' => $this->userId(), 'name' => $this->userName()],
            'branch_id' => $this->branchId(),
            'can_all'   => $this->canAll(),
            // Descargar: solo Dueño o Supervisor (lsExport lo vuelve a revisar).
            'can_export' => $this->canAll(),
            'methods'   => $methods,
            'statuses'  => array_map(fn ($id, $name) => ['id' => $id, 'valor' => $name], array_keys(self::STATES), self::STATES),
            // «Todas las sucursales» en el selector de la barra (navbar.offerAll): las que el rol ve en Vendido.
            'all'       => $this->allOffer(self::HISTORY)
        ];
    }

    // -- Lista --

    public function lsSales() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $filters = $this->listFilters();
            $items   = $this->listItems($filters);
            $many    = count($filters['branches']) > 1;
            $print   = Permission::can(self::HISTORY, 'print');
            $cancel  = $this->canCancel();
            $sell    = Permission::can(self::SALES, 'create');
            $remove  = $this->isOwner();
            $due     = $filters['kind'] === 'due';
            // «Editar»: el turno abierto de la sucursal si el rol reabre ventas (0 = no sale).
            $reopen  = $this->canReopen() ? $this->reopenTurnId() : 0;
            $rows    = [];

            foreach ($items as $item) {
                $rows[] = $item['kind'] === 'P'
                        ? $this->orderRow($item['data'], $print)
                        : $this->saleRow($item['data'], $print, $cancel, $sell, $due, $remove, $reopen);
            }

            $turns = [];

            // Con «Todas», cada turno dice de qué sucursal es.
            foreach ($this->qTurnsInRange($filters['branches'], $filters['from'], $filters['to']) as $turn) {
                $opened  = strtotime($turn['opened_at']);
                $turns[] = [
                    'id'    => (int) $turn['id'],
                    'valor' => 'Turno ' . $turn['folio'] . ($many ? ' · ' . $turn['branch'] : '') . ' · ' . date('d/m', $opened) . ' ' . date('g:i A', $opened) . ($turn['status'] === 'open' ? ' (abierto)' : '')
                ];
            }

            return [
                'status'  => 200,
                'row'     => $rows,
                'summary' => $this->summaryOf($items, $filters),
                'turns'   => $turns,
                'branch'  => $this->scope()['branch']
            ];
        }, 'No se pudo cargar lo vendido.');
    }

    // Lo que se ve en la lista, sin HTML, para el Excel. Solo Dueño o Supervisor.
    public function lsExport() {
        $fail = $this->needAll('descargar las ventas') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $filters = $this->listFilters();
            $many    = count($filters['branches']) > 1;
            $rows    = array_map(fn ($item) => $this->exportRow($item, $filters['kind'] === 'due', $many), $this->listItems($filters));

            return ['status' => 200, 'row' => $rows];
        }, 'No se pudo preparar la descarga.');
    }

    /*  Periodo, turno, metodo, tipo (Todo · Ventas · Pedidos) y estado de la barra de filtros.
        branches: la activa y, con all = 1 («Todas las sucursales»), las demas
        donde el rol ve Vendido. Solo para ver: lo que se escribe sigue en la activa.
        status_id: uno de STATES o 0 (todos). */
    private function listFilters() {
        $fi = $this->postDate('fi', date('Y-m-d'));
        $ff = $this->postDate('ff', date('Y-m-d'));

        if ($fi > $ff) list($fi, $ff) = [$ff, $fi];

        $kind   = (string) $this->post('kind');
        $status = $this->postId('status_id');

        return [
            'branches'  => $this->readBranches(self::HISTORY),
            'from'      => $fi . ' 00:00:00',
            'to'        => $this->dayRange($ff)[1],
            'turn_id'   => max(0, $this->postId('turn_id')),
            'method_id' => max(0, $this->postId('method_id')),
            'kind'      => in_array($kind, self::KINDS, true) ? $kind : 'all',
            'status_id' => isset(self::STATES[$status]) ? $status : 0
        ];
    }

    /*  Ventas (por captura) y pedidos (por cobro) en una sola lista, lo mas
        nuevo arriba. at = cuando se vendio la V o cuando se cobro la P.
        «Apartados»: solo las V sin entregar (qListSales ignora el periodo).
        «Por cobrar»: las V con saldo, la mas vieja arriba. */
    private function listItems(array $f) {
        $items = [];
        $due   = $f['kind'] === 'due';

        if ($f['kind'] !== 'order') {
            foreach ($this->qListSales($f) as $sale) {
                if ($due && $this->dueOf($sale) - (float) $sale['paid'] <= 0.005) continue;

                $items[] = ['kind' => 'V', 'id' => (int) $sale['id'], 'at' => (string) $sale['created_at'], 'data' => $sale];
            }
        }

        if (in_array($f['kind'], ['all', 'order'], true)) {
            foreach ($this->qListOrderCharges($f) as $order) {
                $items[] = ['kind' => 'P', 'id' => (int) $order['id'], 'at' => (string) $order['charged_at'], 'data' => $order];
            }
        }

        if ($due) usort($items, fn ($a, $b) => strcmp($a['at'], $b['at']) ?: $a['id'] <=> $b['id']);
        else      usort($items, fn ($a, $b) => strcmp($b['at'], $a['at']) ?: $b['id'] <=> $a['id']);

        return array_slice($items, 0, self::MAX_ROWS);
    }

    /*  Los indicadores de arriba. Vendido = total de las V vivas + lo cobrado de
        las P vivas: un apartado cuenta al venderse, como un pedido al crearse.
        methods = lo cobrado por forma de pago (con propina: es lo que entra a
        caja). credit = lo que las V dejaron a credito. layaway = los apartados
        de la lista: cuantos, lo que resta, vencidos y listos para entregar.
        due = las V con saldo por antigüedad (F6): cuantas y cuanto en cada
        tramo, y las vencidas. */
    private function summaryOf(array $items, array $f) {
        $sum   = ['count' => 0, 'sales' => 0, 'orders' => 0, 'total' => 0, 'tips' => 0, 'credit' => 0, 'cancelled' => 0, 'methods' => []];
        $lay   = ['count' => 0, 'rest' => 0, 'expired' => 0, 'ready' => 0];
        $due   = ['count' => 0, 'rest' => 0, 'overdue' => 0, 'overdue_rest' => 0];
        $sales = [];
        $paid  = [];

        foreach (array_keys(self::AGE_BUCKETS) as $bucket) $due[$bucket] = ['count' => 0, 'rest' => 0];

        foreach ($items as $item) {
            $d = $item['data'];

            if ((int) $d['sale_status_id'] === self::CANCELLED) {
                $sum['cancelled']++;
                continue;
            }

            $sum['count']++;

            if ($item['kind'] === 'P') {
                $sum['orders']++;
                $sum['total'] += (float) $d['charged'];
                $paid[]        = $item['id'];
                continue;
            }

            $sum['sales']++;
            $sum['total'] += (float) $d['total'];
            $sum['tips']  += (float) $d['tip_amount'];
            $sales[]       = $item['id'];

            if ((int) $d['on_credit'] > 0) $sum['credit'] += max($this->dueOf($d) - (float) $d['paid'], 0);

            if ($this->isLayaway($d)) {
                $rest  = max(round($this->dueOf($d) - (float) $d['paid'], 2), 0);
                $state = $this->layawayState($d['delivery_date'], $rest);

                $lay['count']++;
                $lay['rest'] += $rest;

                if ($state === 'expired') $lay['expired']++;
                if ($state === 'ready')   $lay['ready']++;
            }

            $owed = round($this->dueOf($d) - (float) $d['paid'], 2);

            if ((int) $d['sale_status_id'] === self::PENDING && $owed > 0.005) {
                $bucket = $this->ageBucket($this->ageDays($d['created_at']));

                $due['count']++;
                $due['rest']            += $owed;
                $due[$bucket]['count']++;
                $due[$bucket]['rest']   += $owed;

                if ($this->isOverdue($d, $owed)) {
                    $due['overdue']++;
                    $due['overdue_rest'] += $owed;
                }
            }
        }

        $lay['rest']    = round($lay['rest'], 2);
        $sum['layaway'] = $lay;

        $due['rest']         = round($due['rest'], 2);
        $due['overdue_rest'] = round($due['overdue_rest'], 2);

        foreach (array_keys(self::AGE_BUCKETS) as $bucket) $due[$bucket]['rest'] = round($due[$bucket]['rest'], 2);

        $sum['due'] = $due;

        $methods = [];

        foreach (array_merge($this->qSaleMethodTotals($sales), $this->qChargeMethodTotals($paid, $f)) as $m) {
            $key = (int) $m['id'];

            if (!isset($methods[$key])) $methods[$key] = ['name' => $m['name'], 'is_cash' => (int) $m['is_cash'], 'sort' => (int) $m['sort'], 'amount' => 0];

            $methods[$key]['amount'] += (float) $m['amount'];
        }

        usort($methods, fn ($a, $b) => $a['sort'] <=> $b['sort'] ?: strcmp($a['name'], $b['name']));

        $sum['methods'] = array_map(fn ($m) => ['name' => $m['name'], 'is_cash' => $m['is_cash'], 'amount' => round($m['amount'], 2)], $methods);
        $sum['total']   = round($sum['total'], 2);
        $sum['tips']    = round($sum['tips'], 2);
        $sum['credit']  = round($sum['credit'], 2);

        return $sum;
    }

    /*  Un renglon del Excel: texto plano, los importes como «$1,234.00» (createExcel los vuelve numero).
        $due: «Por cobrar» suma Días. $many: «Todas las sucursales» suma Sucursal al final
        (al final: historial.js › download alinea por posicion). */
    private function exportRow(array $item, $due = false, $many = false) {
        $d       = $item['data'];
        $isOrder = $item['kind'] === 'P';
        $status  = (int) $d['sale_status_id'];
        $balance = $status === self::CANCELLED ? 0 : max(round($this->dueOf($d) - (float) $d['paid'], 2), 0);
        $seller  = trim((string) $d['seller']);
        $state   = trim((string) $d['status']) !== '' ? $d['status'] : 'Sin estado';

        $layaway = !$isOrder && $this->isLayaway($d);

        if ($layaway) $state = self::LAYAWAY_STATES[$this->layawayState($d['delivery_date'], $balance)];
        elseif (!$isOrder && $status !== self::CANCELLED && $balance > 0.005 && (int) $d['on_credit'] > 0) $state = (int) $d['on_pending'] > 0 ? 'Cuenta pendiente' : 'A crédito';

        // El apartado ya dice «Vencido»; el crédito lo lleva entre paréntesis.
        if ($due && !$layaway && $this->isOverdue($d, $balance)) $state .= ' (vencida)';

        $row = [
            'id'      => $item['id'],
            'Tipo'    => $isOrder ? 'Pedido' : 'Venta',
            'Folio'   => $this->saleFolio($isOrder ? self::ORDER_TYPE : self::SALE_TYPE, $d['folio'], $d['id']),
            'Fecha'   => date('d/m/Y g:i A', strtotime($item['at'])),
            'Cliente' => trim((string) $d['customer']) !== '' ? trim($d['customer']) : '-',
            'Atendió' => $seller !== '' ? $seller : 'Sin registro',
            'Turno'   => (string) ($isOrder ? $d['turns'] : $d['turn_folio']),
            'Métodos' => trim((string) $d['methods']),
            'Total'   => money($isOrder ? $d['charged'] : $d['total']),
            'Propina' => money($isOrder ? 0 : $d['tip_amount']),
            'Saldo'   => money($balance),
            'Estado'  => $state
        ];

        if ($due)  $row['Días']     = (string) $this->ageDays($d['created_at']);
        if ($many) $row['Sucursal'] = (string) $d['branch'];

        return $row;
    }

    /*  Una fila de la tabla. Las claves son los encabezados. $cancel: el rol
        tiene «Cancelar venta». $sell: el rol vende (abona y entrega apartados).
        $due: «Por cobrar», donde la Antigüedad va bajo la Fecha. $remove: es el
        Dueño o root (Eliminar una cancelada; deleteSale dice si se puede).
        $reopen: el turno abierto si el rol tiene «Reabrir venta» (0 = no);
        «Editar» sale en las vivas de ese turno, sin apartar y sin tarjeta
        (SaleReopen::saleReopenBlock). La venta de otra sucursal («Todas las
        sucursales») solo se ve e imprime (se cambia eligiendo su sucursal en la barra). */
    private function saleRow($s, $print, $cancel, $sell = false, $due = false, $remove = false, $reopen = 0) {
        $id        = (int) $s['id'];
        $statusId  = (int) $s['sale_status_id'];
        $cancelled = $statusId === self::CANCELLED;
        $own       = (int) $s['branch_id'] === $this->branchId();
        $stamp     = strtotime($s['created_at']);
        $seller    = trim((string) $s['seller']);
        $methods   = trim((string) $s['methods']);
        $balance   = round($this->dueOf($s) - (float) $s['paid'], 2);
        $layaway   = $this->isLayaway($s);
        $charge    = (int) $s['on_credit'] > 0 ? ((int) $s['on_pending'] > 0 ? 'pending' : 'credit') : '';

        $menu = [['icon' => 'icon-eye', 'text' => 'Ver', 'onclick' => "orderDetail.show({$id})"]];

        if ($print)                                    $menu[] = ['icon' => 'icon-print', 'text' => 'Imprimir', 'onclick' => "orderDetail.print({$id})"];
        if ($own && $layaway && $sell && $balance <= 0.005) $menu[] = ['icon' => 'icon-ok', 'text' => 'Entregar', 'onclick' => "orderDetail.deliver({$id})"];
        if ($own && $reopen > 0 && $this->saleReopenBlock($s, $reopen) === '') $menu[] = ['icon' => 'icon-pencil', 'text' => 'Editar', 'onclick' => "orderDetail.reopen({$id})"];
        if ($own && $cancel && !$cancelled)                 $menu[] = ['icon' => 'icon-cancel', 'text' => 'Cancelar', 'onclick' => "orderDetail.cancel({$id})"];
        if ($own && $remove && $cancelled)                  $menu[] = ['icon' => 'icon-trash', 'text' => 'Eliminar', 'onclick' => "orderDetail.deleteSale({$id})"];

        // Orden de columnas pedido por el usuario (08/12/2026): folio, sucursal, fecha, cliente, pago, total, deuda, atendió, tipo, estado.
        return [
            'id'       => $id,
            'Folio'    => $this->cellFolio($id, $s['folio'], $cancelled, 'V'),
            'Sucursal' => $this->cellBranch($s['branch']),
            'Fecha'    => $this->cellDate($stamp, $due ? $this->cellAge($s['created_at']) : ''),
            'Cliente'  => $this->cellCustomer($s['customer'], $s['phone']),
            'Pago'     => $methods !== '' ? '<span class="text-gray-600">' . h($methods) . '</span>' : $this->cellZero(),
            'Total'    => $this->cellTotal($s['total'], $s['subtotal'], $s['discount_amount']),
            'Deuda'    => $this->cellDebt($cancelled ? 0 : $balance),
            'Atendió'  => $seller !== '' ? '<span class="text-gray-700">' . h($seller) . '</span>' : '<span class="text-gray-400">Sin registro</span>',
            'Tipo'     => $this->cellKind('V'),
            'Estado'   => $layaway ? $this->layawayPill($s['delivery_date'], $balance) : $this->statusPill($statusId, $s['status'], $balance, $charge, $charge !== '' ? $s['due_date'] : null),
            'dropdown' => $menu
        ];
    }

    /*  Un pedido cobrado en el periodo. Fecha = la de su último cobro del
        periodo («cobro» debajo); Sucursal = donde se cobró; Atendió = quien lo
        cobro (si el pago no lo guardo, quien lo capturo); Total = lo cobrado en
        el periodo y, debajo, el total del pedido; Deuda = lo que le falta al pedido. */
    private function orderRow($o, $print) {
        $id        = (int) $o['id'];
        $statusId  = (int) $o['sale_status_id'];
        $cancelled = $statusId === self::CANCELLED;
        $seller    = trim((string) $o['seller']);
        $methods   = trim((string) $o['methods']);
        $balance   = round($this->dueOf($o) - (float) $o['paid'], 2);

        $menu = [['icon' => 'icon-eye', 'text' => 'Ver', 'onclick' => "orderDetail.showOrder({$id})"]];

        if ($print) $menu[] = ['icon' => 'icon-print', 'text' => 'Imprimir', 'onclick' => "orderDetail.print({$id}, 'order')"];

        return [
            'id'       => $id,
            'Folio'    => $this->cellFolio($id, $o['folio'], $cancelled, 'P'),
            'Sucursal' => $this->cellBranch($o['branch']),
            'Fecha'    => $this->cellDate(strtotime($o['charged_at']), 'cobro'),
            'Cliente'  => $this->cellCustomer($o['customer'], $o['phone']),
            'Pago'     => $methods !== '' ? '<span class="text-gray-600">' . h($methods) . '</span>' : $this->cellZero(),
            'Total'    => $this->cellCharged($o['charged'], $o['total']),
            'Deuda'    => $this->cellDebt($cancelled ? 0 : $balance),
            'Atendió'  => $seller !== '' ? '<span class="text-gray-700">' . h($seller) . '</span>' : '<span class="text-gray-400">Sin registro</span>',
            'Tipo'     => $this->cellKind('P'),
            'Estado'   => $this->statusPill($statusId, $o['status'], $balance),
            'dropdown' => $menu
        ];
    }

    // -- Celdas («V» venta, «P» pedido) --

    // Columna «Tipo», la última antes de las acciones (08/12/2026: el folio ya no dice «Pedido»).
    private function cellKind($kind) {
        return $kind === 'P'
            ? '<span class="ord-kind">Pedido</span>'
            : '<span class="ord-kind ord-kind-sale">Venta</span>';
    }

    /*  El folio es el enlace al detalle (Ver detalles): order.css › #tbSaleHistory
        lo pinta como enlace. La sucursal va en su propia columna (cellBranch).
        Sin el punto verde del turno abierto (lista del 08/12/2026).
        Se ve «#123», sin V ni P (lista del 08/12/2026): la columna Tipo dice si es venta o pedido. */
    private function cellFolio($id, $folio, $cancelled, $kind = 'V') {
        $mark   = $cancelled ? ' data-cancelled="1"' : '';
        $number = $folio !== null && $folio !== '' ? $folio : $id;
        $open   = $kind === 'P' ? 'orderDetail.showOrder(' . (int) $id . ')' : 'orderDetail.show(' . (int) $id . ')';

        return '<button type="button" class="ord-folio" onclick="' . $open . '" title="Ver detalles"' . $mark . '>'
             .   '#' . h($number)
             . '</button>';
    }

    // «Sucursal»: la de la venta; en un pedido, donde se cobró.
    private function cellBranch($branch) {
        $branch = trim((string) $branch);

        return $branch !== '' ? '<span class="text-gray-600 whitespace-nowrap">' . h($branch) . '</span>' : $this->cellZero();
    }

    /*  «Fecha»: el día y la hora en una sola columna. $sub debajo: «cobro» en los
        pedidos (es cuando se cobró) o la antigüedad en «Por cobrar». */
    private function cellDate($stamp, $sub = '') {
        if (!$stamp) return $this->cellZero();

        return '<span class="text-gray-600 whitespace-nowrap">' . shortDate(date('Y-m-d H:i:s', $stamp)) . ' ' . date('g:i A', $stamp) . '</span>'
             . ($sub !== '' ? '<div class="ord-sub">' . $sub . '</div>' : '');
    }

    // «Deuda»: lo que falta por cobrar. Pagada, con saldo a favor o cancelada: «-».
    private function cellDebt($balance) {
        if ($balance <= 0.005) return $this->cellZero();

        return '<span class="text-red-600 whitespace-nowrap">' . money($balance) . '</span>';
    }

    // Lo cobrado del pedido en el periodo y, si no es todo, de cuanto es el pedido.
    private function cellCharged($charged, $total) {
        $charged = round((float) $charged, 2);
        $total   = round((float) $total, 2);
        $html    = '<span class="text-gray-800 whitespace-nowrap">' . money($charged) . '</span>';

        if (abs($total - $charged) > 0.005) {
            $html .= '<div class="text-[11px] text-gray-400 whitespace-nowrap">de ' . money($total) . '</div>';
        }

        return $html;
    }

    // El nombre sin avatar ni negritas (lista del usuario, 30/11/2026); el teléfono debajo. Público en general: «-» (18/12/2026).
    private function cellCustomer($name, $phone) {
        if (trim((string) $name) === '') return $this->cellZero();

        $html = '<div class="text-gray-800"><span class="ord-cliente">' . h($name) . '</span></div>';

        if ($phone !== '') $html .= '<div class="ord-sub">' . h($phone) . '</div>';

        return $html;
    }

    private function cellZero() {
        return '<span class="text-gray-400">-</span>';
    }

    // Con descuento: el neto en verde y el bruto tachado debajo. Sin negritas (30/11/2026).
    private function cellTotal($total, $subtotal, $discount) {
        if (abs((float) $total) < 0.005) return $this->cellZero();

        if ((float) $discount > 0) {
            return '<span class="text-emerald-700 whitespace-nowrap">' . money($total) . '</span>'
                 . '<div class="text-[11px] text-gray-400 line-through whitespace-nowrap">' . money($subtotal) . '</div>';
        }

        return '<span class="text-gray-800 whitespace-nowrap">' . money($total) . '</span>';
    }

    /*  Un apartado vivo: Apartado (violeta), Vencido (rojo) o Listo para
        entregar (verde). Debajo, lo que resta y la fecha para recoger. */
    private function layawayPill($pickup, $balance) {
        $state = $this->layawayState($pickup, $balance);
        $tones = ['open' => 'bg-violet-50 text-violet-700', 'expired' => 'bg-red-50 text-red-700', 'ready' => 'bg-emerald-50 text-emerald-700'];
        $day   = (string) $pickup !== '' ? date('d/m/Y', strtotime($pickup)) : '';
        $late  = $day !== '' && $pickup < date('Y-m-d');
        $html  = '<span class="ord-pill ' . $tones[$state] . '">' . self::LAYAWAY_STATES[$state] . '</span>';

        if ($balance > 0.005) {
            $html .= '<div class="text-[11px] font-semibold ' . ($state === 'expired' ? 'text-red-600' : 'text-violet-700') . ' whitespace-nowrap">Resta ' . money($balance) . '</div>';
        }

        if ($day !== '') {
            $html .= '<div class="ord-sub whitespace-nowrap' . ($late && $state === 'expired' ? ' is-late' : '') . '">' . ($late ? 'Venció el ' : 'Recoger antes del ') . $day . '</div>';
        }

        return $html;
    }

    /*  Con saldo lo dice debajo: «A crédito» o «Pendiente» si se vendio asi
        ($charge 'credit' | 'pending'), «Saldo» si se quito un pago. $payBy: la
        fecha de pago del credito (debajo, roja si ya paso). */
    private function statusPill($statusId, $name, $balance, $charge = '', $payBy = null) {
        $tones = [
            self::QUOTE     => 'bg-[#EAF0FA] text-[#2A55A3]',
            self::PENDING   => 'bg-amber-50 text-amber-700',
            self::PAID      => 'bg-emerald-50 text-emerald-700',
            self::CANCELLED => 'bg-red-50 text-red-700'
        ];

        $tone = isset($tones[$statusId]) ? $tones[$statusId] : 'bg-slate-100 text-slate-600';
        $owes = '';

        if ($statusId !== self::CANCELLED && $balance > 0.005) {
            $owes = $charge !== ''
                  ? '<div class="text-[11px] font-semibold text-amber-700 whitespace-nowrap">' . ($charge === 'pending' ? 'Pendiente ' : 'A crédito ') . money($balance) . '</div>'
                  : '<div class="text-[11px] font-semibold text-red-600 whitespace-nowrap">Saldo ' . money($balance) . '</div>';

            if ((string) $payBy !== '') {
                $late  = substr((string) $payBy, 0, 10) < date('Y-m-d');
                $owes .= '<div class="ord-sub whitespace-nowrap' . ($late ? ' is-late' : '') . '">' . ($late ? 'Venció el ' : 'Pagar antes del ') . date('d/m/Y', strtotime($payBy)) . '</div>';
            }
        }

        return '<span class="ord-pill ' . $tone . '">' . h($name !== '' ? $name : 'Sin estado') . '</span>' . $owes;
    }

    // La antigüedad en Por cobrar (bajo la Fecha): los dias desde la venta, en el tono de su tramo.
    private function cellAge($createdAt) {
        $days  = $this->ageDays($createdAt);
        $tones = ['d7' => 'text-gray-700', 'd30' => 'text-amber-700', 'old' => 'text-red-600'];
        $text  = $days === 0 ? 'Hoy' : ($days === 1 ? '1 día' : "{$days} días");

        return '<span class="font-semibold whitespace-nowrap ' . $tones[$this->ageBucket($days)] . '">' . $text . '</span>';
    }

    // -- Detalle --

    public function getOrder() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        // Con «Todas las sucursales» abre también la de otra sucursal que el rol ve (saleBundle: solo ver).
        return $this->attempt(function () use ($id) {
            $sale = $id > 0 ? $this->qGetSale($id, $this->readBranches(self::HISTORY)) : null;

            if (!$sale) return $this->fail(404, $this->missing($id));

            return $this->saleBundle($sale);
        }, 'No se pudo abrir la venta.');
    }

    /*  Un pedido desde Vendido: el detalle de Pedidos (orderBundle), solo para
        ver. Sin acciones: el pedido se cobra, entrega o cancela en Pedidos.
        Imprimir va con el permiso de esta seccion. El de otra sucursal (se
        cobro aqui) se abre si el rol ve Vendido alla. */
    public function getPedido() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $bundle = $this->orderBundle($id, self::HISTORY);

            if ($bundle['status'] !== 200) return $bundle;

            $bundle['can']     = ['foreign_reason' => ''];
            $bundle['actions'] = Permission::actions(self::HISTORY);

            return $bundle;
        }, 'No se pudo abrir el pedido.');
    }

    // -- Ficha del producto (dentro del detalle de la venta) --

    /*  Lo que se ve al tocar un producto de la venta (08/12/2026, como el
        «Detalle del Producto» de Pulpos): sus datos, lo que hay en cada
        sucursal, su precio con margen y sus últimos 5 movimientos (ventas e
        Inventarios). Costo, margen y ganancia solo para Dueño o Supervisor
        (canAll): la Cajera solo ve el precio. */
    public function getProductInfo() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $p = $id > 0 ? $this->qSheetProduct($id, $this->companyId()) : null;

            if (!$p) return $this->fail(404, 'Ese producto ya no está en el catálogo de la empresa.');

            $productId = (int) $p['id'];
            $inv       = $this->qSheetInventory($productId, (int) $p['unit_id']) ?: [];
            $tracked   = $p['kind'] === 'supply' || ($p['kind'] === 'product' && (int) $p['is_inventoriable'] === 1);
            $costs     = $this->canAll();
            $price     = round((float) $p['price'], 2);
            $cost      = round((float) $p['cost'], 2);
            $min       = round((float) ($inv['stock_min'] ?? 0), 4);
            $branches  = [];
            $total     = 0.0;

            foreach ($tracked ? $this->qSheetStock($productId, $this->companyId()) : [] as $b) {
                $qty        = round((float) $b['quantity'], 4);
                $total     += $qty;
                $branches[] = ['name' => $b['name'], 'stock' => $qty, 'min' => $min];
            }

            return [
                'status'   => 200,
                'product'  => [
                    'id'       => $productId,
                    'name'     => $p['name'],
                    'sku'      => $p['sku'],
                    'barcode'  => $p['barcode'],
                    'image'    => $p['image'],
                    'category' => $p['category'],
                    'unit'     => (string) ($inv['unit'] ?? ''),
                    'tracked'  => $tracked,
                    'stock'    => round($total, 4),
                    'price'    => $price,
                    'cost'     => $costs ? $cost : null
                ],
                'branches' => $branches,
                // Hoy hay una sola lista: el precio del Catálogo. Margen = ganancia sobre el precio.
                // Costo en 0 = falta el dato (como en el Catálogo, que pinta «—»): sin margen ni ganancia.
                'prices'   => [[
                    'list'   => 'Público',
                    'price'  => $price,
                    'margin' => $costs && $cost > 0 && $price > 0 ? round(($price - $cost) / $price * 100, 1) : null,
                    'profit' => $costs && $cost > 0 ? round($price - $cost, 2) : null
                ]],
                'moves'    => $this->sheetMoves($productId)
            ];
        }, 'No se pudo abrir el producto.');
    }

    /*  Los últimos movimientos, del más nuevo al más viejo: los de Inventarios
        y las ventas o pedidos que no dejaron salida en el almacén (la de un
        producto con inventario ya está en Inventarios). prev/post null = esa
        venta no mueve existencias. */
    private function sheetMoves($productId) {
        $types = ['ENTRADA' => 'Entrada', 'SALIDA' => 'Salida', 'TRANSFERENCIA' => 'Traspaso', 'AJUSTE' => 'Ajuste', 'CANCELACION' => 'Cancelación'];
        $moves = [];

        foreach ($this->qSheetStockMoves($productId, $this->companyId(), self::SHEET_MOVES) as $m) {
            $moves[] = [
                'at'    => (string) $m['occurred_at'],
                'sort'  => (string) $m['sort_at'],
                'what'  => trim(trim((string) $m['concept']) . ' · ' . trim((string) $m['folio']), ' ·'),
                'type'  => $types[$m['movement_type']] ?? (string) $m['movement_type'],
                'qty'   => (float) $m['quantity'],
                'prev'  => $m['stock_prev'] === null ? null : (float) $m['stock_prev'],
                'post'  => $m['stock_post'] === null ? null : (float) $m['stock_post'],
                'place' => $m['branch'] !== '' ? $m['branch'] : $m['warehouse']
            ];
        }

        $sales   = $this->qSheetSales($productId, $this->companyId(), self::SHEET_MOVES);
        $covered = $this->qSheetSalesWithOutflow($productId, array_map('intval', array_column($sales, 'sale_id')));

        foreach ($sales as $s) {
            if (in_array((int) $s['sale_id'], $covered, true)) continue;

            $isOrder = !in_array((int) $s['sale_type_id'], [2, 3], true);

            $moves[] = [
                'at'    => (string) $s['created_at'],
                'sort'  => (string) $s['created_at'],
                'what'  => ($isOrder ? 'Pedido ' : 'Venta ') . $this->saleFolio($s['sale_type_id'], $s['folio'], $s['sale_id']),
                'type'  => $isOrder ? 'Pedido' : 'Venta',
                'qty'   => -(float) $s['quantity'],
                'prev'  => null,
                'post'  => null,
                'place' => $s['branch']
            ];
        }

        usort($moves, fn ($a, $b) => strcmp($b['sort'], $a['sort']));

        return array_map(function ($m) {
            unset($m['sort']);
            return $m;
        }, array_slice($moves, 0, self::SHEET_MOVES));
    }

    // La forma de orderBundle (lo que pinta OrderDetail) mas el ticket.
    private function saleBundle($sale) {
        $id       = (int) $sale['id'];
        $lines    = $this->qOrderLines($id);
        $payments = $this->qPayments($id);
        $alive    = (int) $sale['sale_status_id'] !== self::CANCELLED;
        $due      = $this->dueOf($sale);
        $rest     = max(round($due - (float) $sale['paid'], 2), 0);
        $owes     = $rest > 0.005;
        $charge   = $alive ? $this->qSaleChargeInfo($id) : null;
        $pending  = $this->isPendingCharge($charge);
        // Lo que sigue a credito o en la cuenta pendiente: se anula al cancelar.
        $debt     = $charge ? $rest : 0;
        $layaway  = $this->isLayaway($sale);
        $sell     = Permission::can(self::SALES, 'create');
        $points   = $alive ? $this->qSalePoints($id) : null;
        // El adeudo, el monedero y los puntos son de quien compro: esa venta ya no cambia de cliente.
        $tied     = $charge || $points || $this->paidWithWallet($payments);

        foreach ($lines as &$line) {
            $line['images']    = [];
            $line['modifiers'] = [];
        }
        unset($line);

        $sale['tip_amount']    = round((float) $sale['tip_amount'], 2);
        $sale['due']           = $due;
        $sale['rest']          = $rest;
        $sale['on_credit']     = $charge && !$pending ? 1 : 0;
        $sale['credit']        = $charge && !$pending ? $debt : 0;
        $sale['on_pending']    = $pending ? 1 : 0;
        $sale['pending']       = $pending ? $debt : 0;
        $sale['due_date']      = $charge ? $charge['due_date'] : null;
        $sale['layaway']       = $layaway ? 1 : 0;
        $sale['layaway_state'] = $layaway ? $this->layawayState($sale['delivery_date'], $rest) : '';
        $foreign               = (int) $sale['branch_id'] !== $this->branchId();

        // El apartado y la cuenta pendiente salen en el ticket con lo que resta y su fecha (ordPrintTicket › t.balance).
        $balance = !$owes ? null
                 : ($layaway ? ['mode' => 'layaway', 'rest' => $rest, 'date' => $sale['delivery_date']]
                 : ($pending ? ['mode' => 'pending', 'rest' => $rest, 'date' => $charge['due_date']] : null));

        $actions = Permission::actions(self::HISTORY);

        $can = [
            'pay'            => $alive && $owes && $sell && ($layaway || $charge || $this->canAll()),
            'pay_reason'     => '',
            'delete_payment' => $alive && $this->canAll(),
            'cancel'         => $alive && $this->canCancel(),
            'cancel_reason'  => $alive ? '' : 'La venta ya está cancelada.',
            'customer'       => $alive && !$tied && Permission::can(self::SALES, 'update'),
            'edit'           => false,
            'edit_reason'    => '',
            'money'          => true,
            'money_reason'   => '',
            'deliver'        => $layaway && !$owes && $sell,
            'deliver_reason' => $layaway && $owes ? 'Resta ' . money($rest) . ': cóbralo antes de entregar.' : '',
            'pickup'         => $layaway && $this->canAll(),
            'settle'         => false,
            'delivery_state' => false
        ];

        // Eliminar: la cancelada, el Dueño o root y sin pagos vivos (deleteSaleBlock).
        $removeWhy            = $alive ? 'Solo se elimina una venta cancelada: primero cancélala.' : ($this->isOwner() ? $this->deleteSaleBlock($payments) : 'Solo el Dueño puede eliminar ventas.');
        $can['delete']        = $removeWhy === '';
        $can['delete_reason'] = $removeWhy;

        // Editar (reabrir en la caja con el mismo folio): la casilla «Reabrir venta» y una venta del turno abierto (SaleReopen).
        $reopenWhy            = $this->canReopen() && $alive ? $this->saleReopenBlock($sale, $this->reopenTurnId()) : 'no';
        $can['reopen']        = $reopenWhy === '';
        $can['reopen_reason'] = $reopenWhy === 'no' ? '' : $reopenWhy;

        // De otra sucursal («Todas las sucursales»): solo ver e imprimir. Se cambia eligiendo su sucursal en la barra.
        if ($foreign) {
            $why = 'Es de ' . $sale['branch'] . ': para cambiarla, elige esa sucursal en la barra.';
            $can = array_merge($can, ['pay' => false, 'delete_payment' => false, 'cancel' => false, 'cancel_reason' => $why, 'customer' => false, 'deliver' => false, 'deliver_reason' => '', 'pickup' => false, 'delete' => false, 'delete_reason' => $why, 'reopen' => false, 'reopen_reason' => '']);
        }

        return [
            'status'   => 200,
            'branch'   => $sale['branch'],
            'order'    => $sale,
            'lines'    => $lines,
            'payments' => $payments,
            'history'  => $this->qHistory($id),
            'actions'  => $actions,
            /*  La regla de cada boton es la de Pedidos: Enviar ticket = imprimir,
                Cambiar cliente = editar (update, como «Editar pedido») y
                Cancelar = «Cancelar venta» (CANCEL_SALE). Con los roles de hoy, la Cajera solo ve, imprime y manda el ticket,
                salvo en un apartado (lo abona y lo entrega) o una venta a
                credito (la abona): eso lo hace quien vende (create). */
            'can'      => $can,
            'limited'  => false,
            'ticket'   => $this->ticketOf($sale, $lines, $payments, $sale['credit'], $points ? (float) $points['amount'] : 0, $balance) + ['stamps' => $alive ? $this->saleStampsInfo($id) : null],
            // V7: el enlace al ticket va con el mismo permiso que imprimirlo.
            'share'    => in_array('print', (array) $actions, true) ? $this->ticketShare($id, $sale['phone']) : null
        ];
    }

    /*  Los sellos que sumo la venta, para la reimpresion. Solo lo de esta compra:
        cuantos tenia la tarjeta en ese momento no se guarda (balance null). */
    private function saleStampsInfo($saleId) {
        $rows   = $this->qSaleStamps($saleId);
        $earned = array_sum(array_map(fn ($r) => $r['kind'] === 'sello' ? (int) $r['qty'] : 0, $rows));

        return $earned > 0 ? ['earned' => $earned, 'balance' => null, 'goal' => null, 'rewards' => 0, 'reward' => null] : null;
    }

    /*  La forma de ticketData de ctrl-ventas, con lo guardado. $credit = lo que
        sigue a credito; $points = abonado al monedero; $balance = {mode, rest,
        date} del apartado o de la cuenta pendiente (null = ninguno). */
    private function ticketOf($s, array $lines, array $payments, $credit = 0, $points = 0, $balance = null) {
        $tip      = round((float) $s['tip_amount'], 2);
        $total    = round((float) $s['total'], 2);
        $discount = round((float) $s['discount_amount'], 2);
        $cardType = (string) ($s['card_type'] ?? '');
        $cardNum  = (string) ($s['card_number'] ?? '');
        // El descuento de una tarjeta no tiene motivo: se nombra por su tipo, como al vender; el premio de sellos, por su nota («Premio Café gratis · …»).
        // La promoción por monto, por su nota («Promoción $50 menos»): se ve el nombre que tenía al vender.
        $note     = (string) ($s['discount_note'] ?? '');
        $prize    = strpos($note, 'Premio ') === 0 ? trim(explode(' · ', $note)[0]) : '';
        $promo    = strpos($note, 'Promoción ') === 0 ? trim(mb_substr($note, 10, null, 'UTF-8')) : '';
        $reason   = (string) $s['discount_reason'] !== '' ? $s['discount_reason'] : ($prize !== '' ? $prize : ($promo !== '' ? $promo : ($cardType !== '' ? 'Tarjeta ' . $cardType : '')));

        return [
            'folio'         => (string) ($s['folio'] ?: $s['id']),
            'branch'        => (string) ($s['branch'] ?? '') !== '' ? $s['branch'] : $this->scope()['branch'],
            'date'          => $s['created_at'],
            'user'          => trim((string) $s['created_by']),
            'customer'      => trim((string) $s['customer']) !== '' ? $s['customer'] : 'Público en general',
            'card'          => $cardNum !== '' ? ['type' => $cardType, 'number' => $cardNum] : null,
            'points'        => round((float) $points, 2),
            'lines'         => array_map(fn ($l) => [
                'name'     => $l['name'] !== '' && $l['name'] !== null ? $l['name'] : $l['product_name'],
                'quantity' => (float) $l['quantity'],
                'price'    => round((float) $l['price'], 2),
                'details'  => (string) $l['details'],
                // Neto: el descuento del renglon (Ventas) ya va restado.
                'discount' => round((float) $l['discount_amount'], 2),
                'reason'   => (float) $l['discount_amount'] > 0 ? (string) (($l['promotion'] ?? '') !== '' ? $l['promotion'] : ($l['discount_reason'] ?? '')) : '',
                'amount'   => round((float) $l['price'] * (float) $l['quantity'] - (float) $l['discount_amount'], 2)
            ], $lines),
            'subtotal'      => round((float) $s['subtotal'], 2),
            'discount'      => $discount > 0 ? ['amount' => $discount, 'reason' => $reason] : null,
            'tip'           => $tip,
            'total'         => $total,
            'charged'       => round($total + $tip - $credit - ($balance ? (float) $balance['rest'] : 0), 2),
            'credit'        => round((float) $credit, 2),
            'balance'       => $balance,
            'payments'      => array_map(fn ($p) => [
                'method'   => $p['method'] !== '' ? $p['method'] : 'Sin método',
                'cash'     => (int) $p['is_cash'] === 1,
                'amount'   => round((float) $p['amount'], 2),
                'tendered' => round((float) $p['tendered_amount'], 2),
                'change'   => round((float) $p['change_amount'], 2)
            ], $payments),
            'cancelled'     => (int) $s['sale_status_id'] === self::CANCELLED,
            'cancel_reason' => (string) $s['cancel_reason']
        ];
    }

    // -- Ventana de pagos (la de OrderPay) --

    public function payOptions() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $sale = $id > 0 ? $this->qGetSale($id) : null;

            if (!$sale) return $this->fail(404, $this->missing($id));

            $due     = $this->dueOf($sale);
            $tip     = round((float) $sale['tip_amount'], 2);
            $paid    = round((float) $sale['paid'], 2);
            $stop    = $this->payStop($sale);
            $alive   = (int) $sale['sale_status_id'] !== self::CANCELLED;
            $layaway = $this->isLayaway($sale);

            return [
                'status' => 200,
                'order'  => [
                    'id'              => (int) $sale['id'],
                    'folio'           => $sale['folio'] ?: $sale['id'],
                    'customer'        => $sale['customer'] !== '' ? $sale['customer'] : 'Público en general',
                    'phone'           => $sale['phone'],
                    'status_id'       => (int) $sale['sale_status_id'],
                    'status'          => $sale['status'],
                    'cancelled'       => !$alive,
                    // Un apartado al liquidarse pregunta si ya se entrega (SalePayments.asksDeliver).
                    'delivered'       => !$layaway,
                    'layaway'         => $layaway ? 1 : 0,
                    'can_deliver'     => $layaway && Permission::can(self::SALES, 'create'),
                    // La ventana compara contra total: aqui total = lo que se debe (con propina).
                    'subtotal'        => round((float) $sale['subtotal'] + $tip, 2),
                    'discount_amount' => round((float) $sale['discount_amount'], 2),
                    'discount_reason' => $sale['discount_reason'],
                    'total'           => $due,
                    'tip_amount'      => $tip,
                    'paid'            => $paid,
                    'balance'         => round($due - $paid, 2)
                ],
                'payments'      => $this->qPayments($id),
                'can_pay'       => $stop === null,
                'pay_block'     => $stop,
                'can_delete'    => $alive && $this->canAll(),
                'methods'       => $this->saleMethods(),
                'reasons'       => [],
                'can_authorize' => false,
                'disc_block'    => '',
                'turn'          => $this->turnBrief(),
                // Una sola sucursal: la ventana la muestra, pero aquí no se cobra en otra.
                'branch_id'     => $this->branchId(),
                'branch_name'   => $this->scope()['branch']
            ];
        }, 'No se pudieron abrir los pagos.');
    }

    // null = se puede cobrar. Si no, quien lo impide: el rol, la venta o el turno.
    private function payStop($sale) {
        $role = $this->payRoleBlock($sale);

        if ($role !== '') {
            return ['kind' => 'role', 'title' => 'Solo ver', 'message' => $role, 'day' => false];
        }

        $block = $this->saleBlock($sale);

        if ($block !== '') {
            return ['kind' => 'order', 'title' => 'No se puede cobrar', 'message' => $block, 'day' => false];
        }

        $closed = $this->needTurn();

        if ($closed) {
            return ['kind' => 'turn', 'title' => $closed['title'], 'message' => $closed['message'], 'day' => !empty($closed['day'])];
        }

        return null;
    }

    // '' = el rol cobra aqui el saldo: Dueño o Supervisor; un apartado o una venta a credito, quien vende.
    private function payRoleBlock($sale) {
        if (!Permission::can(self::SALES, 'create')) return 'Tu rol no cobra ventas en esta sucursal.';
        if ($this->isLayaway($sale) || $this->canAll() || $this->qSaleCharge((int) $sale['id'])) return '';

        return 'Aquí el saldo lo cobra Dueño o Supervisor.';
    }

    // '' = se puede cobrar.
    private function saleBlock($s) {
        if ((int) $s['sale_status_id'] === self::CANCELLED) return 'Una venta cancelada no se cobra.';
        if ($this->dueOf($s) - round((float) $s['paid'], 2) <= 0.005) return 'La venta no tiene saldo pendiente.';

        return '';
    }

    // -- Cobrar el saldo --

    // El rol se revisa con la venta bloqueada (payRoleBlock): un apartado o una venta a credito los cobra quien vende.
    public function payOrder() {
        $fail = $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $id    = $this->postId();
        $token = $this->post('token');

        $again = $this->tokenResult($token);
        if ($again) return $again;

        if ($id <= 0) return $this->fail(422, 'Falta la venta.');

        $payments = $this->paymentsInput();
        if (isset($payments['status'])) return $payments;

        if ($this->post('discount') !== '') return $this->fail(422, 'En el historial no se aplican descuentos.');

        $note = trim((string) preg_replace('/\s+/u', ' ', $this->post('note')));

        if ($this->tooLong($note, self::MAX_NOTE)) return $this->fail(422, 'La observación admite hasta ' . self::MAX_NOTE . ' caracteres.');
        if (empty($payments))                      return $this->fail(422, 'Escribe cuánto paga el cliente.');

        $closed = $this->needTurn();
        if ($closed) return $closed;

        $answer = $this->attempt(function () use ($id, $payments, $note) {
            return $this->transaction(function () use ($id, $payments, $note) {
                $sale = $this->qLockSale($id);

                if (!$sale) return $this->fail(404, $this->missing($id));

                $role = $this->payRoleBlock($sale);
                if ($role !== '') return $this->fail(403, $role);

                $block = $this->saleBlock($sale);
                if ($block !== '') return $this->fail(409, $block);

                $layaway = $this->isLayaway($sale);

                $turn = $this->qLockOpenTurn($this->branchId());

                if (!$turn) {
                    return ['status' => 423, 'title' => 'Sin turno abierto', 'message' => 'El turno se cerró mientras cobrabas. Abre uno nuevo e intenta otra vez.'];
                }

                $due        = $this->dueOf($sale);
                $paidBefore = round((float) $sale['paid'], 2);

                $rows = $this->paymentRows($payments, round($due - $paidBefore, 2));
                if (isset($rows['status'])) return $rows;

                // Venta a credito: lo que se cobre aqui tambien baja la cuenta del cliente.
                $charge = $this->qSaleCharge($id);

                $paidNow = 0;
                $change  = 0;

                foreach ($rows as $row) {
                    $paidNow += $row['amount'];
                    $change  += $row['change'];
                }

                $paidNow     = round($paidNow, 2);
                $left        = round($due - ($paidBefore + $paidNow), 2);
                $status      = $left <= 0.005 ? self::PAID : self::PENDING;
                $description = ($left <= 0.005 ? 'Liquidación' : 'Abono') . ($layaway ? ' de apartado' : '');
                $concept     = $note !== '' ? $description . ' · ' . $note : $description;
                $now         = date('Y-m-d H:i:s');
                $data        = [];

                foreach ($rows as $row) {
                    $data[] = [
                        $id, $this->branchId(), $this->userId() ?: null, (int) $turn['id'], $row['method_id'],
                        $row['amount'], $row['tendered'], $row['change'], $concept, $now, 1
                    ];
                }

                $this->must($this->qCreatePayment([
                    'values' => ['sale_id', 'branch_id', 'user_id', 'turn_id', 'payment_method_id', 'amount', 'tendered_amount', 'change_amount', 'description', 'paid_at', 'active'],
                    'data'   => $data
                ]), 'payOrder payment');

                if ($charge) {
                    $this->saveCreditPayments($id, (int) $charge['customer_id'], (int) $turn['id'], $rows, $now, 'Abono a crédito');
                }

                $remark =$note !== '' ? ' Observación: ' . $note . (preg_match('/[.!?]$/u', $note) ? '' : '.') : '';

                $this->log($id, 'payment', $description, $this->paymentsText($rows) . ' ' . $this->leftText($left) . $remark);

                if ($status !== (int) $sale['sale_status_id']) {
                    $this->must($this->qUpdateOrder([
                        'values' => ['sale_status_id', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        'data'   => [$status, $id]
                    ]), 'payOrder status');
                }

                $message = !$layaway ? 'Cobro de ' . money($paidNow) . " registrado en V{$id}."
                         : ($left <= 0.005 ? "Apartado V{$id} liquidado: listo para entregar." : 'Abono de ' . money($paidNow) . " al apartado V{$id}: resta " . money($left) . '.');

                return $this->ok($message, [
                    'id'          => $id,
                    'paid'        => $paidNow,
                    'change'      => round($change, 2),
                    'balance'     => $left,
                    'sale_status' => $status
                ]);
            });
        }, 'No se pudo registrar el cobro.');

        $this->rememberToken($token, $answer);

        return $answer;
    }

    // -- Apartado: entregar y cambiar la fecha --

    /*  Entregar un apartado: solo con saldo $0. Al entregarse sale del almacen
        (invSaleOut), como un pedido. Lo hace quien vende (create), sin
        contraseña: la pantalla confirma. Se llama deliverOrder porque la
        ventana de OrderDetail (deliverNow) manda ese opc. */
    public function deliverOrder() {
        $fail = $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        if ($id <= 0) return $this->fail(422, 'Falta la venta.');

        return $this->attempt(function () use ($id) {
            return $this->transaction(function () use ($id) {
                $sale = $this->qLockSale($id);

                if (!$sale) return $this->fail(404, $this->missing($id));

                if ((int) $sale['sale_status_id'] === self::CANCELLED) return $this->fail(409, 'Una venta cancelada no se entrega.');
                if (!$this->isLayaway($sale))                         return $this->fail(409, "La venta V{$id} ya se entregó.");

                $rest = round($this->dueOf($sale) - (float) $sale['paid'], 2);

                if ($rest > 0.005) return $this->fail(409, 'Resta ' . money($rest) . ': cóbralo antes de entregar.');

                $this->must($this->qUpdateOrder([
                    'values' => ['delivery_status', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [1, $id]
                ]), 'deliverOrder');

                $this->log($id, 'delivery', 'Apartado entregado', 'Entregado el ' . date('d/m/Y') . ' a las ' . hour12(date('H:i:s')) . '.');

                // Al entregarse sale del almacén lo que lleva inventario (en el apartado no salió al venderse).
                $this->invSaleOut($id);

                return $this->ok("Apartado V{$id} entregado.", ['id' => $id]);
            });
        }, 'No se pudo entregar el apartado.');
    }

    // Otra fecha para recoger: Dueño o Supervisor, vencido o no (D3b: el Dueño decide).
    public function setPickupDate() {
        $fail = $this->needAll('cambiar la fecha de un apartado') ?: $this->needBranch();
        if ($fail) return $fail;

        $id     = $this->postId();
        $pickup = $this->postDate('pickup_date', null);

        if ($id <= 0) return $this->fail(422, 'Falta la venta.');

        $problem = $this->pickupProblem($pickup);
        if ($problem !== '') return $this->fail(422, $problem);

        return $this->attempt(function () use ($id, $pickup) {
            return $this->transaction(function () use ($id, $pickup) {
                $sale = $this->qLockSale($id);

                if (!$sale) return $this->fail(404, $this->missing($id));

                if (!$this->isLayaway($sale)) return $this->fail(409, "La venta V{$id} no es un apartado vivo: ya se entregó o se canceló.");

                $before = (string) $sale['delivery_date'];

                if ($before === $pickup) return $this->ok('La fecha no cambió.', ['id' => $id]);

                $this->must($this->qUpdateOrder([
                    'values' => ['delivery_date', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$pickup, $id]
                ]), 'setPickupDate');

                $day = fn ($d) => $d !== '' ? date('d/m/Y', strtotime($d)) : 'sin fecha';

                $this->log($id, 'edition', 'Fecha del apartado', 'Recoger antes del: ' . $day($before) . ' → ' . $day($pickup) . '.');

                return $this->ok("Apartado V{$id}: recoger antes del " . $day($pickup) . '.', ['id' => $id, 'pickup_date' => $pickup]);
            });
        }, 'No se pudo cambiar la fecha.');
    }

    // -- Quitar un pago --

    public function deletePayment() {
        $fail = $this->needAll('quitar pagos de una venta') ?: $this->needBranch();
        if ($fail) return $fail;

        $id        = $this->postId();
        $paymentId = $this->postId('payment_id');
        $reason    = trim((string) preg_replace('/\s+/u', ' ', $this->post('reason')));

        if ($id <= 0 || $paymentId <= 0)          return $this->fail(422, 'Falta el pago.');
        if ($reason === '')                       return $this->fail(422, 'Escribe por qué se quita el pago.');
        if ($this->tooLong($reason, self::MAX_NOTE)) return $this->fail(422, 'El motivo admite hasta ' . self::MAX_NOTE . ' caracteres.');

        return $this->attempt(function () use ($id, $paymentId, $reason) {
            return $this->transaction(function () use ($id, $paymentId, $reason) {
                $sale = $this->qLockSale($id);

                if (!$sale) return $this->fail(404, $this->missing($id));

                if ((int) $sale['sale_status_id'] === self::CANCELLED) {
                    return $this->fail(409, 'La venta está cancelada: sus pagos ya no se mueven.');
                }

                $payment = $this->qGetPayment($paymentId, $id);

                if (!$payment) return $this->fail(404, 'Ese pago ya no existe o ya se quitó.');

                if ($payment['turn_status'] === 'closed') {
                    return $this->fail(409, 'Ese pago es del turno ' . $payment['turn_folio'] . ', que ya cerró. Reábrelo para quitarlo.');
                }

                // Credito y monedero: se decide todo antes de escribir.
                $ledger     = $this->qPaymentLedger($paymentId);
                $charge     = $this->qSaleCharge($id);
                $customerId = (int) $sale['customer_id'];
                $abono      = null;
                $purse      = !$charge && $customerId > 0 && $ledger && $this->isWalletCode($ledger['method_code']);

                if ($charge) {
                    $abono = $ledger
                           ? $this->qCreditPaymentOf($id, (int) $ledger['payment_method_id'], (float) $ledger['amount'], $ledger['paid_at'])
                           : null;

                    // Sin abono es el pago con el que se vendio: quitarlo descuadra el cargo.
                    if (!$abono) {
                        return $this->fail(409, 'Ese pago es de cuando se vendió a crédito: quitarlo descuadra lo que el cliente debe. Si hubo un error, cancela la venta.');
                    }
                }

                $this->must($this->qUpdatePayment([
                    'values' => ['active', 'deleted_at = NOW()', 'deleted_user_id', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [0, $this->userId() ?: null, $paymentId]
                ]), 'deletePayment');

                $extra = '';

                if ($abono) {
                    $this->voidReceivable((int) $abono['id'], 'deletePayment credit');

                    $extra = ' El abono se anuló: el cliente vuelve a deber ese monto.';
                }

                if ($purse) {
                    $this->moveWallet($customerId, (float) $payment['amount'], 'deletePayment wallet');

                    $extra = ' ' . money($payment['amount']) . ' regresan al monedero de ' . ($this->qCustomerName($customerId) ?: 'el cliente') . '.';
                }

                $due    = $this->dueOf($sale);
                $paid   = round((float) $sale['paid'] - (float) $payment['amount'], 2);
                $left   = round($due - $paid, 2);
                $status = $left <= 0.005 ? self::PAID : self::PENDING;

                if ($status !== (int) $sale['sale_status_id']) {
                    $this->must($this->qUpdateOrder([
                        'values' => ['sale_status_id', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        'data'   => [$status, $id]
                    ]), 'deletePayment status');
                }

                $this->log($id, 'deletion', 'Pago quitado', $payment['method'] . ' ' . money($payment['amount']) . ' · Motivo: ' . $reason . '. ' . $this->leftText($left) . $extra);

                return $this->ok('Pago quitado. ' . $this->leftText($left) . $extra, ['id' => $id, 'balance' => $left, 'sale_status' => $status]);
            });
        }, 'No se pudo quitar el pago.');
    }

    // -- Cancelar --

    /*  Antes de abrir la ventana de Cancelar: la casilla «Cancelar venta» y la
        contraseña de quien cancela (needKey: la misma con la que entra, con su
        freno de intentos). El rol se revisa antes: un intento que no podía
        pasar no gasta intentos. cancelSale la vuelve a pedir al cancelar. */
    public function cancelKey() {
        $fail = $this->needCancel() ?: $this->needBranch();
        if ($fail) return $fail;

        if ($this->postId() <= 0) return $this->fail(422, 'Falta la venta.');

        return $this->needKey('cancelar ventas') ?: $this->ok('Contraseña correcta.');
    }

    public function cancelSale() {
        $fail = $this->needCancel() ?: $this->needBranch();
        if ($fail) return $fail;

        $id      = $this->postId();
        $reason  = trim((string) preg_replace('/\s+/u', ' ', $this->post('reason')));
        // Solo apartados (D7): 'return' = se devuelve el anticipo · 'keep' = se queda en la tienda.
        $deposit = (string) $this->post('deposit');

        if ($id <= 0)                                 return $this->fail(422, 'Falta la venta.');
        if ($reason === '')                           return $this->fail(422, 'Escribe el motivo de la cancelación.');
        if ($this->tooLong($reason, self::MAX_REASON)) return $this->fail(422, 'El motivo admite hasta ' . self::MAX_REASON . ' caracteres.');
        if ($deposit !== '' && !in_array($deposit, ['return', 'keep'], true)) return $this->fail(422, 'Elige si el anticipo se devuelve o se queda en la tienda.');

        // La contraseña que se escribió antes de abrir la ventana (cancelKey), otra vez: aquí se escribe.
        $fail = $this->needKey('cancelar ventas');
        if ($fail) return $fail;

        return $this->attempt(function () use ($id, $reason, $deposit) {
            return $this->transaction(function () use ($id, $reason, $deposit) {
                $sale = $this->qLockSale($id);

                if (!$sale) return $this->fail(404, $this->missing($id));

                if ((int) $sale['sale_status_id'] === self::CANCELLED) {
                    return $this->fail(409, "La venta V{$id} ya estaba cancelada.");
                }

                if ($this->isLayaway($sale)) {
                    $paid = round((float) $sale['paid'], 2);

                    if ($paid > 0.005 && $deposit === '') {
                        return $this->fail(422, 'Elige si el anticipo de ' . money($paid) . ' se devuelve al cliente o se queda en la tienda.');
                    }

                    return $this->cancelLayaway($sale, $reason, $deposit === 'return');
                }

                /*  Lo cobrado en el turno abierto se devuelve; lo de un turno cerrado no
                    se toca y queda como saldo a favor. Lo pagado con monedero en el turno
                    abierto no es dinero de la caja: regresa al monedero. */
                $openIds = [];
                $open    = 0;
                $purse   = 0;
                $closed  = 0;

                foreach ($this->qPayments($id) as $payment) {
                    if ($payment['turn_status'] === 'closed') {
                        $closed += (float) $payment['amount'];
                        continue;
                    }

                    $openIds[] = (int) $payment['id'];

                    if ($this->isWalletCode($payment['method_code'])) $purse += (float) $payment['amount'];
                    else                                              $open  += (float) $payment['amount'];
                }

                $open       = round($open, 2);
                $closed     = round($closed, 2);
                $customerId = (int) $sale['customer_id'];
                $purse      = $customerId > 0 ? round($purse, 2) : 0;

                // Venta a credito o cuenta pendiente: al cancelarla se anulan su cargo y sus abonos.
                $charge = $this->qSaleChargeInfo($id);
                $debt   = $charge ? max(round($this->dueOf($sale) - (float) $sale['paid'], 2), 0) : 0;

                if ($closed > 0.005 && $customerId <= 0) {
                    return $this->fail(409, 'La venta tiene ' . money($closed) . ' cobrados en un turno que ya cerró y es de Público en general: ese dinero no tiene a dónde ir. Asígnale un cliente para dejarlo como saldo a favor.');
                }

                // Puntos y sellos: el monedero recibe lo del turno abierto pagado con monedero y el saldo a favor de turnos cerrados.
                $loyalty = $this->loyaltyUndo($id, $customerId, $purse + $closed);

                foreach ($openIds as $paymentId) {
                    $this->must($this->qUpdatePayment([
                        'values' => ['active', 'deleted_at = NOW()', 'deleted_user_id', 'updated_at = NOW()'],
                        'where'  => ['id'],
                        'data'   => [0, $this->userId() ?: null, $paymentId]
                    ]), 'cancelSale payment');
                }

                $this->must($this->qUpdateOrder([
                    'values' => ['sale_status_id', 'cancel_reason', 'cancelled_at = NOW()', 'cancel_user_id', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [self::CANCELLED, $reason, $this->userId() ?: null, $id]
                ]), 'cancelSale');

                if ($charge) $this->voidSaleLedger($id, 'cancelSale ledger');

                $cutNote = $this->cutNote($sale);
                $name    = $customerId > 0 ? ($this->qCustomerName($customerId) ?: 'el cliente') : '';
                $notes   = [];

                if ($open > 0.005)  $notes[] = 'Se devuelven ' . money($open) . ' del turno abierto: salen del corte.';
                if ($purse > 0.005) $notes[] = money($purse) . ' regresan al monedero de ' . $name . '.';
                if ($debt > 0.005)  $notes[] = ($this->isPendingCharge($charge) ? 'Se anula la cuenta pendiente de ' : 'Se anula el adeudo a crédito de ') . money($debt) . '.';

                $returned = implode(' ', array_merge($notes, $loyalty['notes']));

                $this->log($id, 'cancellation', 'Venta cancelada', trim('Motivo: ' . $reason . '. ' . $returned . ($cutNote !== '' ? ' ' . $cutNote : '')));

                $message = trim("Venta V{$id} cancelada. " . $returned);

                if ($purse > 0.005) $this->moveWallet($customerId, $purse, 'cancelSale purse');

                if ($closed > 0.005) {
                    $this->moveWallet($customerId, $closed, 'cancelSale wallet');

                    $wallet = 'Lo cobrado en turnos cerrados (' . money($closed) . ') queda como saldo a favor de ' . $name . '.';

                    $this->log($id, 'payment', 'Saldo a favor', $wallet);

                    $message .= ' ' . $wallet;
                }

                // Despues de lo que regresa al monedero: quitar los puntos no lo deja negativo.
                $this->loyaltyApply($id, $loyalty);

                // Lo que la venta sacó del almacén regresa (core::invSaleBack).
                $this->invSaleBack($id, "Venta V{$id} cancelada: {$reason}");

                return $this->ok($message, ['id' => $id, 'returned' => $open, 'wallet' => round($closed + $purse, 2), 'credit' => $debt, 'points' => $loyalty['clawed']]);
            });
        }, 'No se pudo cancelar la venta.');
    }

    /*  Cancelar un apartado (D7, dentro de la transaccion de cancelSale). El
        Dueño eligio que pasa con el anticipo:
          retener   los pagos siguen vivos y en su corte: es ingreso de la tienda.
          devolver  lo del turno abierto se desactiva (sale del corte); lo de
                    turnos cerrados sale de la caja de hoy como pago negativo
                    (pide turno abierto); lo pagado con monedero regresa al monedero.
        Lo pagado con dinero nunca pasa al monedero (D3). El almacen no se mueve:
        el apartado no salio. Puntos y sellos se anulan como en cualquier venta. */
    private function cancelLayaway($sale, $reason, $giveBack) {
        $id         = (int) $sale['id'];
        $customerId = (int) $sale['customer_id'];
        $openIds    = [];
        $refunds    = [];
        $open       = 0;
        $refund     = 0;
        $purse      = 0;
        $kept       = 0;

        foreach ($this->qPayments($id) as $p) {
            $amount = round((float) $p['amount'], 2);

            if ($amount <= 0) continue;

            if (!$giveBack) {
                $kept += $amount;
                continue;
            }

            $closed = $p['turn_status'] === 'closed';

            if ($this->isWalletCode($p['method_code'])) {
                $purse += $amount;

                if (!$closed) $openIds[] = (int) $p['id'];
                continue;
            }

            if ($closed) {
                $refunds[] = $p;
                $refund   += $amount;
                continue;
            }

            $openIds[] = (int) $p['id'];
            $open     += $amount;
        }

        $open   = round($open, 2);
        $refund = round($refund, 2);
        $purse  = $customerId > 0 ? round($purse, 2) : 0;
        $kept   = round($kept, 2);
        $turn   = null;

        if ($refund > 0.005) {
            $turn = $this->qLockOpenTurn($this->branchId());

            if (!$turn) {
                return ['status' => 423, 'title' => 'Sin turno abierto', 'message' => 'Para devolver los ' . money($refund) . ' cobrados en turnos que ya cerraron abre un turno: el dinero sale de la caja de hoy.'];
            }
        }

        $loyalty = $this->loyaltyUndo($id, $customerId, $purse);
        $charge  = $this->qSaleCharge($id);
        $now     = date('Y-m-d H:i:s');

        foreach ($openIds as $paymentId) {
            $this->must($this->qUpdatePayment([
                'values' => ['active', 'deleted_at = NOW()', 'deleted_user_id', 'updated_at = NOW()'],
                'where'  => ['id'],
                'data'   => [0, $this->userId() ?: null, $paymentId]
            ]), 'cancelLayaway payment');
        }

        // La devolucion de un turno cerrado: el mismo metodo y monto, en negativo, en el turno de hoy.
        if ($refunds) {
            $data = [];

            foreach ($refunds as $p) {
                $amount = round((float) $p['amount'], 2);
                $data[] = [
                    $id, $this->branchId(), $this->userId() ?: null, (int) $turn['id'], (int) $p['method_id'] ?: null,
                    -$amount, -$amount, 0, 'Devolución de anticipo (turno ' . $p['turn_folio'] . ')', $now, 1
                ];
            }

            $this->must($this->qCreatePayment([
                'values' => ['sale_id', 'branch_id', 'user_id', 'turn_id', 'payment_method_id', 'amount', 'tendered_amount', 'change_amount', 'description', 'paid_at', 'active'],
                'data'   => $data
            ]), 'cancelLayaway refund');
        }

        $this->must($this->qUpdateOrder([
            'values' => ['sale_status_id', 'cancel_reason', 'cancelled_at = NOW()', 'cancel_user_id', 'updated_at = NOW()'],
            'where'  => ['id'],
            'data'   => [self::CANCELLED, $reason, $this->userId() ?: null, $id]
        ]), 'cancelLayaway');

        if ($charge) $this->voidSaleLedger($id, 'cancelLayaway ledger');

        $name  = $customerId > 0 ? ($this->qCustomerName($customerId) ?: 'el cliente') : 'el cliente';
        $notes = [];

        if (!$giveBack) {
            $notes[] = $kept > 0.005 ? 'El anticipo de ' . money($kept) . ' se queda en la tienda: sigue en su corte.' : 'No tenía pagos.';
        }

        if ($open > 0.005)   $notes[] = 'Se devuelven ' . money($open) . ' del turno abierto: salen del corte.';
        if ($refund > 0.005) $notes[] = 'Se devuelven ' . money($refund) . ' cobrados en turnos ya cerrados: salen de la caja del turno ' . $turn['folio'] . '.';
        if ($purse > 0.005)  $notes[] = money($purse) . ' pagados con monedero regresan al monedero de ' . $name . '.';

        $text    = implode(' ', array_merge($notes, $loyalty['notes']));
        $cutNote = $this->cutNote($sale);

        $this->log($id, 'cancellation', 'Apartado cancelado', trim('Motivo: ' . $reason . '. ' . ($giveBack ? 'Anticipo devuelto. ' : 'Anticipo retenido. ') . $text . ($cutNote !== '' ? ' ' . $cutNote : '')));

        if ($purse > 0.005) $this->moveWallet($customerId, $purse, 'cancelLayaway purse');

        $this->loyaltyApply($id, $loyalty);

        // El apartado no salio del almacen; si algo salio, regresa (core::invSaleBack no hace nada sin salida).
        $this->invSaleBack($id, "Apartado V{$id} cancelado: {$reason}");

        return $this->ok(trim("Apartado V{$id} cancelado. " . $text), [
            'id'       => $id,
            'returned' => round($open + $refund, 2),
            'kept'     => $kept,
            'wallet'   => $purse,
            'points'   => $loyalty['clawed']
        ]);
    }

    /*  Puntos de la tarjeta (V4) y sellos (Lealtad) de una venta que se cancela;
        se decide antes de escribir. Los puntos se quitan del monedero sin dejarlo
        negativo: si es del mismo cliente, cuenta $back (lo que esta cancelacion
        le regresa al monedero). Los sellos que dio se anulan y regresa el premio
        que canjeo. */
    private function loyaltyUndo($id, $customerId, $back) {
        $points   = $this->qSalePoints($id);
        $pointsTo = $points ? (int) $points['customer_id'] : 0;
        $holder   = $pointsTo > 0 ? $this->qCreditCustomer($pointsTo, true) : null;
        $clawed   = 0;
        $rows     = $this->qSaleStamps($id);
        $out      = array_sum(array_map(fn ($s) => $s['kind'] === 'sello' ? (int) $s['qty'] : 0, $rows));
        $in       = array_sum(array_map(fn ($s) => $s['kind'] === 'canje' ? -(int) $s['qty'] : 0, $rows));
        $notes    = [];

        if ($holder) {
            $room   = (float) $holder['wallet'] + ($pointsTo === (int) $customerId ? $back : 0);
            $clawed = round(min((float) $points['amount'], max($room, 0)), 2);
        }

        if ($points) {
            $earned = round((float) $points['amount'], 2);
            $owner  = $holder ? (trim((string) $holder['name']) ?: 'el cliente') : 'el cliente';

            if ($clawed >= $earned - 0.005) $notes[] = 'Se quitan ' . money($earned) . ' de puntos del monedero de ' . $owner . '.';
            elseif ($clawed > 0.005)        $notes[] = 'De los ' . money($earned) . ' en puntos solo se quitan ' . money($clawed) . ': el monedero de ' . $owner . ' ya no tenía más.';
            else                            $notes[] = 'Los ' . money($earned) . ' en puntos no se quitan: el monedero de ' . $owner . ' ya estaba en cero.';
        }

        if ($out > 0) $notes[] = 'Se quitan ' . $out . ($out === 1 ? ' sello' : ' sellos') . ' de la tarjeta.';
        if ($in > 0)  $notes[] = 'Regresan a la tarjeta los ' . $in . ' sellos del premio que se canjeó.';

        // Regalo de nivel canjeado en la venta: vuelve a quedar por canjear (sus productos regresan con el inventario de la venta).
        $gift = $this->qSaleGift($id);

        if ($gift) $notes[] = 'Regresa a la tarjeta el regalo «' . $gift['name'] . '»: se puede canjear otra vez.';

        return ['points' => $points, 'to' => $pointsTo, 'clawed' => $clawed, 'stamps' => (bool) $rows, 'gift' => (bool) $gift, 'notes' => $notes];
    }

    // Escribe lo que decidio loyaltyUndo. Va despues de lo que regresa al monedero.
    private function loyaltyApply($id, array $undo) {
        if ($undo['points'])         $this->voidPoints((int) $undo['points']['id'], 'cancelSale points');
        if ($undo['stamps'])         $this->voidSaleStamps($id, 'cancelSale stamps');
        if ($undo['gift'])           $this->must($this->qRestoreSaleGift($id), 'cancelSale regalo');
        if ($undo['clawed'] > 0.005) $this->moveWallet($undo['to'], -$undo['clawed'], 'cancelSale points');
    }

    // -- Eliminar --

    /*  Una venta ya cancelada (09/12/2026): solo el Dueño o root, con motivo y
        su contraseña. Borrado lógico (active = 0), como deleteOrder: sale de
        las listas y la bitácora guarda quién y por qué. Al cancelarse ya se
        devolvió el almacén y se anularon cargo, puntos y sellos: aquí no se
        mueve nada más. */
    public function deleteSale() {
        if (!$this->isOwner()) return ['status' => 403, 'message' => 'Solo el Dueño puede eliminar ventas.', 'row' => []];

        $fail = $this->needBranch();
        if ($fail) return $fail;

        $id     = $this->postId();
        $reason = trim((string) preg_replace('/\s+/u', ' ', $this->post('reason')));

        if ($id <= 0)                                  return $this->fail(422, 'Falta la venta.');
        if (mb_strlen($reason, 'UTF-8') < 5)           return $this->fail(422, 'Escribe el motivo de la eliminación (mínimo 5 caracteres).');
        if ($this->tooLong($reason, self::MAX_REASON)) return $this->fail(422, 'El motivo admite hasta ' . self::MAX_REASON . ' caracteres.');

        $fail = $this->needKey('eliminar ventas');
        if ($fail) return $fail;

        return $this->attempt(function () use ($id, $reason) {
            return $this->transaction(function () use ($id, $reason) {
                $sale = $this->qLockSale($id);

                if (!$sale) return $this->fail(404, $this->missing($id));

                if ((int) $sale['sale_status_id'] !== self::CANCELLED) {
                    return $this->fail(409, "La venta V{$id} no está cancelada: primero cancélala.");
                }

                $block = $this->deleteSaleBlock($this->qPayments($id));
                if ($block !== '') return $this->fail(409, $block);

                $this->log($id, 'deletion', 'Venta eliminada', 'Motivo: ' . $reason);

                $this->must($this->qUpdateOrder([
                    'values' => ['active', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [0, $id]
                ]), 'deleteSale');

                return $this->ok("Venta V{$id} eliminada.", ['id' => $id]);
            });
        }, 'No se pudo eliminar la venta.');
    }

    /*  '' = se puede eliminar. Tras cancelar, lo cobrado en turnos cerrados
        (saldo a favor) o el anticipo retenido sigue vivo: su corte lo cuenta y
        cambiaría si la venta desaparece. $payments = los pagos vivos (qPayments). */
    private function deleteSaleBlock(array $payments) {
        if (!$payments) return '';

        $sum = round(array_sum(array_map(fn ($p) => (float) $p['amount'], $payments)), 2);
        $n   = count($payments);

        return ($n === 1 ? 'Tiene 1 pago que sigue' : "Tiene {$n} pagos que siguen") . ' en el corte (' . money($sum) . '): no se elimina para que el corte no cambie.';
    }

    // -- Cambiar el cliente --

    public function customerOptions() {
        $fail = $this->needSales('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $sale = $id > 0 ? $this->qGetSale($id) : null;

            if (!$sale) return $this->fail(404, $this->missing($id));

            $customers = [];

            foreach ($this->qCustomerOptions($this->branchId(), (int) $sale['customer_id']) as $c) {
                $customers[] = ['id' => (int) $c['id'], 'valor' => $this->customerLabel($c['name'], $c['phone'])];
            }

            return ['status' => 200, 'customers' => $customers, 'customer_id' => (int) $sale['customer_id']];
        }, 'No se pudieron cargar los clientes.');
    }

    public function setCustomer() {
        $fail = $this->needSales('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id         = $this->postId();
        $customerId = $this->selectOrNull('customer_id');
        $customer   = null;

        if ($id <= 0) return $this->fail(422, 'Falta la venta.');

        if ($customerId !== null) {
            $customer = $this->qGetCustomer($customerId);
            $isLocal  = $customer && (int) $customer['company_id'] === $this->companyId() && (int) $customer['active'] === 1;

            if (!$isLocal) return $this->fail(422, 'Ese cliente no está disponible en esta empresa.');
        }

        return $this->attempt(function () use ($id, $customerId, $customer) {
            return $this->transaction(function () use ($id, $customerId, $customer) {
                $sale = $this->qLockSale($id);

                if (!$sale) return $this->fail(404, $this->missing($id));

                if ((int) $sale['sale_status_id'] === self::CANCELLED) {
                    return $this->fail(409, 'Una venta cancelada no cambia de cliente.');
                }

                $before = (int) $sale['customer_id'];

                if ($before === (int) $customerId) return $this->ok('El cliente no cambió.', ['id' => $id]);

                // Un apartado se guarda a nombre de alguien: cambia de cliente, pero no a Público en general.
                if ($customerId === null && $this->isLayaway($sale)) {
                    return $this->fail(422, "La venta V{$id} es un apartado: necesita cliente. Elige a quién se le aparta.");
                }

                if ($this->qSaleCharge($id)) {
                    return $this->fail(409, "La venta V{$id} se vendió a crédito: el adeudo es de quien la compró y no cambia de cliente. Si el cliente está mal, cancélala y véndela de nuevo.");
                }

                if ($this->paidWithWallet($this->qPayments($id))) {
                    return $this->fail(409, "La venta V{$id} se pagó con el monedero de su cliente y no cambia de cliente. Si está mal, cancélala y véndela de nuevo.");
                }

                if ($this->qSalePoints($id)) {
                    return $this->fail(409, "La venta V{$id} abonó puntos de tarjeta al monedero de su cliente y no cambia de cliente. Si está mal, cancélala y véndela de nuevo.");
                }

                $this->must($this->qUpdateOrder([
                    'values' => ['customer_id', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$customerId, $id]
                ]), 'setCustomer');

                $from = $before > 0 ? ($this->qCustomerName($before) ?: 'Sin nombre') : 'Público en general';
                $to   = $customer ? (trim((string) $customer['name']) ?: 'Sin nombre') : 'Público en general';

                $this->log($id, 'edition', 'Cliente cambiado', "Cliente: {$from} → {$to}.");

                return $this->ok("Venta V{$id}: ahora es de {$to}.", ['id' => $id, 'customer_id' => $customerId]);
            });
        }, 'No se pudo cambiar el cliente.');
    }

    // -- Quien ve que --

    /*  Dueño o Supervisor: quien puede cancelar en pos-ventas. Todos ven todo;
        solo ellos cambian algo o descargan (la Cajera solo ve). */
    private function canAll() {
        return Permission::can(self::SALES, 'cancel');
    }

    private function needAll($text) {
        if ($this->canAll()) return null;

        return ['status' => 403, 'message' => "Tu rol no tiene permiso para {$text}: lo autoriza Dueño o Supervisor.", 'row' => []];
    }

    // Casilla «Cancelar venta» (al inicio solo el Dueño; se da a otro rol en Configuración › Roles).
    private function canCancel() {
        return Permission::can(self::SALES, self::CANCEL_SALE);
    }

    private function needCancel() {
        if ($this->canCancel()) return null;

        return ['status' => 403, 'message' => 'Tu rol no tiene permiso para cancelar ventas: lo autoriza el Dueño.', 'row' => []];
    }

    private function needSales($action) {
        if (Permission::can(self::SALES, $action)) return null;

        $what = ['show' => 'ver ventas', 'create' => 'cobrar ventas', 'update' => 'cambiar el cliente de una venta', 'cancel' => 'cancelar ventas', 'print' => 'imprimir tickets'];
        $text = isset($what[$action]) ? $what[$action] : 'hacer esto';

        return ['status' => 403, 'message' => "Tu rol no tiene permiso para {$text} en esta sucursal.", 'row' => []];
    }

    // -- Ayudantes --

    // Lo que se debe: el total mas la propina.
    private function dueOf($s) {
        return round((float) $s['total'] + (float) $s['tip_amount'], 2);
    }

    // Dias de calendario desde la venta (0 = hoy).
    private function ageDays($createdAt) {
        $day = strtotime(substr((string) $createdAt, 0, 10));

        return $day ? max(0, (int) round((strtotime(date('Y-m-d')) - $day) / 86400)) : 0;
    }

    // El tramo de AGE_BUCKETS de esos dias.
    private function ageBucket($days) {
        foreach (self::AGE_BUCKETS as $bucket => $max) {
            if ($max === null || $days <= $max) return $bucket;
        }

        return 'old';
    }

    /*  Vencida: un apartado con saldo que paso su fecha para recoger o una venta
        a credito que paso su fecha de pago. $s trae delivery_status,
        delivery_date, on_credit y due_date (qListSales). */
    private function isOverdue($s, $owed) {
        if ($owed <= 0.005 || (int) $s['sale_status_id'] === self::CANCELLED) return false;

        $today = date('Y-m-d');

        if ($this->isLayaway($s)) return (string) $s['delivery_date'] !== '' && substr((string) $s['delivery_date'], 0, 10) < $today;

        return (int) $s['on_credit'] > 0 && (string) $s['due_date'] !== '' && substr((string) $s['due_date'], 0, 10) < $today;
    }

    private function missing($id) {
        return "La venta V{$id} no existe en " . $this->scope()['branch'] . '.';
    }

    private function userName() {
        return isset($_SESSION['user']) ? trim((string) $_SESSION['user']) : '';
    }

    private function customerLabel($name, $phone) {
        $name = trim((string) $name) !== '' ? trim($name) : 'Sin nombre';

        return trim((string) $phone) !== '' ? $name . ' · ' . trim($phone) : $name;
    }

    // Los metodos con los que se cobra aqui: los visibles, sin el monedero (solo se usa al vender).
    private function saleMethods() {
        return array_values(array_filter(
            $this->qPaymentMethods($this->branchId()),
            fn ($m) => !$this->isWalletCode($m['code'])
        ));
    }

    // Algun pago vivo de la venta se hizo con el monedero del cliente.
    private function paidWithWallet(array $payments) {
        foreach ($payments as $payment) {
            if ($this->isWalletCode($payment['method_code'])) return true;
        }

        return false;
    }

    // [{method_id, amount, tendered}] limpio, o la respuesta 422. Sin pagos = [].
    private function paymentsInput() {
        if ($this->post('payments') === '') return [];

        $list = $this->postedJson('payments');

        if ($list === null)                    return $this->fail(422, 'Los pagos llegaron mal. Recarga la página e intenta de nuevo.');
        if (count($list) > self::MAX_PAYMENTS) return $this->fail(422, 'Un cobro admite hasta ' . self::MAX_PAYMENTS . ' métodos de pago.');

        $clean = [];
        $seen  = [];

        foreach ($list as $item) {
            $methodId = is_array($item) && isset($item['method_id']) ? $this->intOf($item['method_id']) : null;
            $amount   = is_array($item) && isset($item['amount']) ? $this->amountOf($item['amount'], null) : null;
            $tendered = is_array($item) && isset($item['tendered']) ? $this->amountOf($item['tendered'], $amount) : $amount;

            if ($methodId === null || $methodId <= 0) return $this->fail(422, 'Elige el método de cada pago.');
            if ($amount === null || $amount <= 0)     return $this->fail(422, 'Cada pago necesita un monto mayor a $0.');
            if ($amount > self::MAX_AMOUNT || $tendered === null || $tendered > self::MAX_AMOUNT) {
                return $this->fail(422, 'Un pago no puede pasar de ' . money(self::MAX_AMOUNT) . '.');
            }

            if (isset($seen[$methodId])) return $this->fail(422, 'Usa cada método una sola vez por cobro.');

            $seen[$methodId] = true;
            $clean[]         = ['method_id' => $methodId, 'amount' => $amount, 'tendered' => $tendered];
        }

        return $clean;
    }

    // Pagos contra los metodos de la base y el saldo. Devuelve los renglones o la respuesta de error.
    private function paymentRows(array $payments, $balance) {
        $methods = [];

        foreach ($this->saleMethods() as $method) {
            $methods[(int) $method['id']] = $method;
        }

        $purse   = $this->qWalletMethod($this->branchId());
        $purseId = $purse ? (int) $purse['id'] : 0;

        $rows = [];
        $sum  = 0;

        foreach ($payments as $payment) {
            if ($purseId > 0 && (int) $payment['method_id'] === $purseId) {
                return $this->fail(422, 'El monedero solo se usa al vender: aquí cobra con otro método.');
            }

            if (!isset($methods[$payment['method_id']])) return $this->fail(422, 'Uno de los métodos de pago ya no está disponible.');

            $method = $methods[$payment['method_id']];
            $cash   = (int) $method['is_cash'] === 1;

            if ($cash && $payment['tendered'] + 0.005 < $payment['amount']) {
                return $this->fail(422, 'Lo recibido en efectivo (' . money($payment['tendered']) . ') no alcanza para ' . money($payment['amount']) . '.');
            }

            $tendered = $cash ? $payment['tendered'] : $payment['amount'];
            $sum     += $payment['amount'];

            $rows[] = [
                'method_id' => $payment['method_id'],
                'method'    => $method['name'],
                'cash'      => $cash,
                'amount'    => $payment['amount'],
                'tendered'  => $tendered,
                'change'    => round($tendered - $payment['amount'], 2)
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

    // -- Consultas de ventas (tipo 3) --

    // La de qGetOrder con propina, vendedor y sucursal. $branches: donde buscarla (sin ellas, la activa).
    private function qGetSale($id, array $branches = []) {
        $branches = $branches ?: [$this->branchId()];

        return $this->qRow("
            SELECT
                s.id,
                s.branch_id,
                IFNULL(b.name, '') AS branch,
                s.folio,
                s.note,
                s.cancel_reason,
                s.discount_note,
                s.subtotal,
                s.discount_amount,
                s.discount_percent,
                IFNULL(s.tip_amount, 0) AS tip_amount,
                s.total,
                s.delivery_method,
                s.delivery_status,
                s.delivery_date,
                s.cancelled_at,
                s.created_at,
                s.sale_status_id,
                s.customer_id,
                s.user_id,
                s.turn_id,
                s.daily_closure_id,
                {$this->qCutSql('s')},
                IFNULL(st.name, '')  AS status,
                IFNULL(c.name, '')   AS customer,
                IFNULL(c.phone, '')  AS phone,
                IFNULL(c.email, '')  AS email,
                IFNULL(dr.name, '')  AS discount_reason,
                s.card_id,
                IFNULL(cd.number, '') AS card_number,
                IFNULL(ct.name, '')   AS card_type,
                CONCAT_WS(' ', uc.name, uc.last_name) AS created_by,
                CONCAT_WS(' ', ux.name, ux.last_name) AS cancelled_by,
                {$this->qPaidSql('s')} AS paid
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}sale_status st     ON st.id = s.sale_status_id
            LEFT JOIN {$this->pos}customer c         ON c.id  = s.customer_id
            LEFT JOIN {$this->pos}discount_reason dr ON dr.id = s.discount_reason_id
            LEFT JOIN {$this->crm}card cd            ON cd.id = s.card_id
            LEFT JOIN {$this->crm}card_type ct       ON ct.id = cd.card_type_id
            LEFT JOIN {$this->bd}users uc            ON uc.id = s.user_id
            LEFT JOIN {$this->bd}users ux            ON ux.id = s.cancel_user_id
            LEFT JOIN {$this->bd}branches b          ON b.id  = s.branch_id
            WHERE s.id = ?
                AND s.branch_id IN ({$this->qIn($branches)})
                AND s.sale_type_id = ?
                AND IFNULL(s.active, 1) = 1
            LIMIT 1
        ", array_merge([$id], $branches, [self::SALE_TYPE]));
    }

    // La venta bloqueada hasta el commit. Solo dentro de transaction().
    private function qLockSale($id) {
        return $this->qRow("
            SELECT
                s.id,
                s.customer_id,
                s.sale_status_id,
                s.subtotal,
                s.discount_amount,
                IFNULL(s.tip_amount, 0) AS tip_amount,
                s.total,
                s.delivery_status,
                s.delivery_date,
                s.turn_id,
                s.daily_closure_id,
                {$this->qCutSql('s')},
                {$this->qPaidSql('s')} AS paid
            FROM {$this->pos}sale s
            WHERE s.id = ?
                AND s.branch_id = ?
                AND s.sale_type_id = ?
                AND IFNULL(s.active, 1) = 1
            LIMIT 1
            FOR UPDATE
        ", [$id, $this->branchId(), self::SALE_TYPE]);
    }

    /*  La lista. Con turno se ignoran las fechas; con metodo, las ventas que
        tengan un pago vivo con ese metodo. «Apartados» ignora fechas y turno:
        todos los vivos sin entregar; «Por cobrar» tambien: todas las
        Pendientes. on_pending = su cargo es de una cuenta pendiente de antes
        (isPendingCharge), no de un credito; due_date = la fecha de pago del cargo. */
    private function qListSales(array $f) {
        $data  = array_merge($f['branches'], [self::SALE_TYPE]);
        $where = '';

        if ($f['kind'] === 'layaway') {
            $where .= ' AND s.delivery_status = 0 AND s.sale_status_id <> ?';
            $data[] = self::CANCELLED;
        } elseif ($f['kind'] === 'due') {
            // Por cobrar: toda V Pendiente, de cualquier fecha y turno (listItems quita las de saldo $0).
            $where .= ' AND s.sale_status_id = ?';
            $data[] = self::PENDING;
        } elseif ($f['turn_id'] !== 0) {
            $where .= ' AND s.turn_id = ?';
            $data[] = $f['turn_id'];
        } else {
            $where .= ' AND s.created_at >= ? AND s.created_at < ?';
            $data[] = $f['from'];
            $data[] = $f['to'];
        }

        if ($f['status_id'] > 0) {
            $where .= ' AND s.sale_status_id = ?';
            $data[] = $f['status_id'];
        }

        if ($f['method_id'] > 0) {
            $where .= " AND EXISTS (SELECT 1 FROM {$this->pos}payment pf
                                     WHERE pf.sale_id = s.id
                                       AND pf.payment_method_id = ?
                                       AND IFNULL(pf.active, 1) = 1
                                       AND pf.deleted_at IS NULL)";
            $data[] = $f['method_id'];
        }

        return $this->qRows("
            SELECT
                s.id,
                s.branch_id,
                IFNULL(b.name, '') AS branch,
                s.folio,
                s.created_at,
                s.sale_status_id,
                s.turn_id,
                s.subtotal,
                s.discount_amount,
                s.total,
                s.delivery_status,
                s.delivery_date,
                s.card_id,
                IFNULL(s.tip_amount, 0) AS tip_amount,
                IFNULL(st.name, '')     AS status,
                IFNULL(c.name, '')      AS customer,
                IFNULL(c.phone, '')     AS phone,
                CONCAT_WS(' ', u.name, u.last_name) AS seller,
                IFNULL(t.folio, '')     AS turn_folio,
                (SELECT GROUP_CONCAT(DISTINCT IFNULL(pm.name, 'Sin método') SEPARATOR ', ')
                   FROM {$this->pos}payment p
                   LEFT JOIN {$this->pos}payment_method pm ON pm.id = p.payment_method_id
                  WHERE p.sale_id = s.id
                    AND IFNULL(p.active, 1) = 1
                    AND p.deleted_at IS NULL) AS methods,
                (SELECT COUNT(*)
                   FROM {$this->pos}receivable r
                  WHERE r.sale_id = s.id
                    AND r.kind = 'cargo'
                    AND IFNULL(r.active, 1) = 1
                    AND r.deleted_at IS NULL) AS on_credit,
                (SELECT COUNT(*)
                   FROM {$this->pos}receivable r
                  WHERE r.sale_id = s.id
                    AND r.kind = 'cargo'
                    AND r.description LIKE 'Pendiente venta %'
                    AND IFNULL(r.active, 1) = 1
                    AND r.deleted_at IS NULL) AS on_pending,
                (SELECT r.due_date
                   FROM {$this->pos}receivable r
                  WHERE r.sale_id = s.id
                    AND r.kind = 'cargo'
                    AND IFNULL(r.active, 1) = 1
                    AND r.deleted_at IS NULL
                  ORDER BY r.id
                  LIMIT 1) AS due_date,
                {$this->qPaidSql('s')} AS paid
            FROM {$this->pos}sale s
            LEFT JOIN {$this->pos}sale_status st ON st.id = s.sale_status_id
            LEFT JOIN {$this->pos}customer c     ON c.id  = s.customer_id
            LEFT JOIN {$this->bd}users u         ON u.id  = s.user_id
            LEFT JOIN {$this->pos}turn t         ON t.id  = s.turn_id
            LEFT JOIN {$this->bd}branches b      ON b.id  = s.branch_id
            WHERE s.branch_id IN ({$this->qIn($f['branches'])})
                AND s.sale_type_id = ?
                AND IFNULL(s.active, 1) = 1
                {$where}
            ORDER BY s.id DESC
            LIMIT " . self::MAX_ROWS, $data);
    }

    // -- Consultas de pedidos cobrados (tipo 1) --

    /*  Los pagos que cuentan: los de los turnos de la sucursal abiertos en el
        periodo (qDayTurnWhere, la regla del Corte Z) o los del turno elegido.
        Un pago sin turno (los viejos de alpha) no entra. Agrega sus valores a $data.
        Con «Todas las sucursales», los turnos de todas las de la consulta. */
    private function chargeWhere(array $f, array &$data) {
        if ($f['turn_id'] !== 0) {
            array_push($data, $f['turn_id'], ...$f['branches']);

            return "t.id = ? AND t.branch_id IN ({$this->qIn($f['branches'])})";
        }

        array_push($data, ...$f['branches']);
        array_push($data, $f['from'], $f['to']);

        return $this->qDayTurnWhere('t', count($f['branches']));
    }

    /*  Un renglon por pedido con lo cobrado en el periodo: cuanto, el ultimo
        cobro, con que metodos, en que turnos y quien cobro al ultimo
        (receiver_id; vacio si el pago no lo guardo). Con metodo, los pedidos
        que tengan un cobro del periodo con ese metodo. */
    private function qListOrderCharges(array $f) {
        $data   = [];
        $where  = $this->chargeWhere($f, $data);
        $having = '';
        $status = '';

        if ($f['method_id'] > 0) {
            $having = 'HAVING SUM(p.payment_method_id = ?) > 0';
            $data[] = $f['method_id'];
        }

        // Va en el WHERE de afuera: sus valores, después de los del subquery.
        if ($f['status_id'] > 0) {
            $status = 'AND s.sale_status_id = ?';
            $data[] = $f['status_id'];
        }

        return $this->qRows("
            SELECT
                s.id,
                s.folio,
                s.sale_status_id,
                s.subtotal,
                s.discount_amount,
                s.total,
                IFNULL(s.tip_amount, 0) AS tip_amount,
                IFNULL(st.name, '')     AS status,
                IFNULL(c.name, '')      AS customer,
                IFNULL(c.phone, '')     AS phone,
                s.created_at,
                ch.charged,
                ch.charged_at,
                ch.methods,
                ch.turns,
                ch.turn_ids,
                ch.branch,
                COALESCE(NULLIF(CONCAT_WS(' ', ur.name, ur.last_name), ''), CONCAT_WS(' ', u.name, u.last_name)) AS seller,
                {$this->qPaidSql('s')} AS paid
            FROM (
                SELECT
                    p.sale_id,
                    ROUND(SUM(p.amount), 2)                        AS charged,
                    MAX(COALESCE(p.paid_at, p.created_at))         AS charged_at,
                    GROUP_CONCAT(DISTINCT IFNULL(pm.name, 'Sin método') SEPARATOR ', ') AS methods,
                    GROUP_CONCAT(DISTINCT t.folio ORDER BY t.id SEPARATOR ', ')       AS turns,
                    GROUP_CONCAT(DISTINCT t.id ORDER BY t.id)                          AS turn_ids,
                    GROUP_CONCAT(DISTINCT IFNULL(bt.name, '') ORDER BY bt.name SEPARATOR ', ') AS branch,
                    SUBSTRING_INDEX(GROUP_CONCAT(p.user_id ORDER BY COALESCE(p.paid_at, p.created_at) DESC, p.id DESC), ',', 1) AS receiver_id
                FROM {$this->pos}payment p
                JOIN {$this->pos}turn t                 ON t.id  = p.turn_id
                JOIN {$this->pos}sale sx                ON sx.id = p.sale_id AND sx.sale_type_id = " . self::ORDER_TYPE . "
                LEFT JOIN {$this->pos}payment_method pm ON pm.id = p.payment_method_id
                LEFT JOIN {$this->bd}branches bt        ON bt.id = t.branch_id
                WHERE {$where}
                    AND IFNULL(p.active, 1) = 1
                    AND p.deleted_at IS NULL
                GROUP BY p.sale_id
                {$having}
            ) ch
            JOIN {$this->pos}sale s              ON s.id  = ch.sale_id
            LEFT JOIN {$this->pos}sale_status st ON st.id = s.sale_status_id
            LEFT JOIN {$this->pos}customer c     ON c.id  = s.customer_id
            LEFT JOIN {$this->bd}users ur        ON ur.id = ch.receiver_id
            LEFT JOIN {$this->bd}users u         ON u.id  = s.user_id
            WHERE IFNULL(s.active, 1) = 1
                {$status}
            ORDER BY ch.charged_at DESC, s.id DESC
            LIMIT " . self::MAX_ROWS, $data);
    }

    // Lo cobrado por metodo de las ventas de la lista (todos sus pagos vivos).
    private function qSaleMethodTotals(array $ids) {
        if (!$ids) return [];

        return $this->qRows("
            SELECT
                IFNULL(pm.id, 0)              AS id,
                IFNULL(pm.name, 'Sin método') AS name,
                IFNULL(pm.is_cash, 0)         AS is_cash,
                IFNULL(pm.sort, 99)           AS sort,
                IFNULL(SUM(p.amount), 0)      AS amount
            FROM {$this->pos}payment p
            LEFT JOIN {$this->pos}payment_method pm ON pm.id = p.payment_method_id
            WHERE p.sale_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
                AND IFNULL(p.active, 1) = 1
                AND p.deleted_at IS NULL
            GROUP BY pm.id, pm.name, pm.is_cash, pm.sort
        ", array_values($ids));
    }

    // Lo cobrado por metodo de los pedidos de la lista, solo en el periodo (chargeWhere).
    private function qChargeMethodTotals(array $ids, array $f) {
        if (!$ids) return [];

        $data  = array_values($ids);
        $where = $this->chargeWhere($f, $data);

        return $this->qRows("
            SELECT
                IFNULL(pm.id, 0)              AS id,
                IFNULL(pm.name, 'Sin método') AS name,
                IFNULL(pm.is_cash, 0)         AS is_cash,
                IFNULL(pm.sort, 99)           AS sort,
                IFNULL(SUM(p.amount), 0)      AS amount
            FROM {$this->pos}payment p
            JOIN {$this->pos}turn t                 ON t.id  = p.turn_id
            LEFT JOIN {$this->pos}payment_method pm ON pm.id = p.payment_method_id
            WHERE p.sale_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")
                AND {$where}
                AND IFNULL(p.active, 1) = 1
                AND p.deleted_at IS NULL
            GROUP BY pm.id, pm.name, pm.is_cash, pm.sort
        ", $data);
    }

    // Los turnos abiertos en el periodo, para el filtro, de las sucursales de la consulta.
    private function qTurnsInRange(array $branches, $from, $to) {
        return $this->qRows("
            SELECT t.id, t.folio, t.status, IFNULL(t.opened_at, t.created_at) AS opened_at, IFNULL(b.name, '') AS branch
            FROM {$this->pos}turn t
            LEFT JOIN {$this->bd}branches b ON b.id = t.branch_id
            WHERE " . $this->qDayTurnWhere('t', count($branches)) . "
            ORDER BY t.id DESC
            LIMIT 100
        ", array_merge($branches, [$from, $to]));
    }
}

Permission::dispatch(new ctrl(), ctrl::HISTORY);
