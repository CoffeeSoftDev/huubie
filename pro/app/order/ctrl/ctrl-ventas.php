<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-order.php';
require_once __DIR__ . '/../mdl/mdl-credito.php';
require_once __DIR__ . '/../mdl/mdl-saldo.php';
require_once __DIR__ . '/../mdl/mdl-lealtad.php';
require_once __DIR__ . '/../mdl/mdl-ticket.php';
require_once __DIR__ . '/../mdl/mdl-promociones.php';
require_once __DIR__ . '/../mdl/mdl-kiosco.php';
require_once __DIR__ . '/../mdl/mdl-reabrir.php';

// Opcional: el aviso de «premio listo» por WhatsApp (Lealtad). Sin el archivo, Vender cobra igual y no avisa.
if (is_file(__DIR__ . '/../mdl/mdl-lealtad-whatsapp.php')) require_once __DIR__ . '/../mdl/mdl-lealtad-whatsapp.php';

/*  Ventas › vender en mostrador (V1 del plan de Ventas; credito y monedero de V3;
    tarjeta de lealtad y puntos de V4).

    Reglas que no se ven en el codigo de un vistazo:
      - Una venta nace pagada: sale_type_id 3 (POS) y sale_status_id 3 (Pagado).
        Venta, renglones y pagos se guardan en UNA transaccion; no pasa por Pedidos.
      - Si el cobro no cubre lo que se debe, llega balance (balanceInput):
          credit   el resto se carga a la cuenta del cliente (receivable 'cargo',
                   due_date opcional). Exige la casilla «Vender a crédito»
                   (core::SELL_CREDIT), el credito del cliente encendido y que
                   alcance su limite (0 = sin tope).
          layaway  apartado: anticipo >= minimo de la sucursal (branch_setting),
                   pickup_date en delivery_date, delivery_status 0, sin cargo y
                   sin salir del almacen hasta entregarse.
        Las dos piden cliente y nacen en 2 Pendiente; se pagan con abonos.
      - Monedero: se paga con el metodo de code PUNTOS, que esta oculto, y baja
        customer.wallet. Exige un cliente con saldo suficiente.
      - Credito y monedero se revisan DENTRO de la transaccion, con el cliente
        bloqueado: asi dos cajas no gastan el mismo saldo. Orden de bloqueos:
        turno y luego cliente.
      - Exige el turno de HOY abierto: la venta y sus pagos entran a ese turno.
      - El precio del catalogo sale de la base; lo que mande el navegador no cuenta.
        La linea libre trae su propio nombre y precio.
      - folio = id. En pantalla se muestra «V» + folio.
      - Se entrega en el mostrador: delivery_method 0 (recoge) y delivery_status 1
        (entregado); el apartado nace en 0. Pedidos, Calendario y Dashboard
        filtran el tipo 1: no la ven.
      - La propina va aparte del total (tip_amount): los pagos suman total + propina.
        El corte la reparte entre los pagos (qDayMethods).
      - Descuento: uno por venta, con motivo y tope (max_percent sobre el subtotal).
        Un motivo con requires_authorization (Cortesía) lo autoriza ahí mismo
        quien tiene «Autorizar descuento» en pos-ventas (hoy Dueño y Supervisor)
        con su contraseña: authorizeDiscount da un pase que viaja como auth
        (core::discountAuthorize / discountPass).
      - Descuento por producto: cada renglon puede traer el suyo, con las mismas
        reglas pero sobre su importe (precio × cantidad). Se guarda en detail_sale
        (discount_amount, discount_percent, discount_reason_id). El subtotal de la
        venta ya va neto: el descuento de la venta y el de la tarjeta se calculan
        despues, sobre ese subtotal.
      - Tarjeta de lealtad: llega card_id y se valida aqui (activa, con su tipo
        activo, de la sucursal). Si tiene dueño, la venta es de ese cliente.
        Si su tipo trae descuento, ESE es el descuento de la venta: motivo NULL y
        discount_note «Tarjeta <tipo> · <numero>». No se junta con otro descuento.
      - Puntos: el % del tipo sobre lo pagado con metodos que dan puntos
        (earns_points), sin propina, sin monedero y sin lo que queda a credito.
        Son dinero: suben el monedero del cliente de la venta y dejan una fila
        receivable 'puntos' para poder quitarlos si la venta se cancela.
        Sin cliente no hay puntos.
      - Sellos (Lealtad, plan-sellos.html): un tipo con stamp_goal da 1 sello por
        cada stamp_amount de lo pagado con metodos que dan puntos (como los
        puntos, pero sin pedir cliente: los sellos son de la tarjeta). Con
        redeem = 1 se canjea un premio: es el descuento de la venta (hasta
        reward_value, sin pasar del subtotal; nota «Premio …»), no se junta con
        otro y quita stamp_goal sellos. El saldo se revisa antes y otra vez con
        la tarjeta apartada (qLockCard): dos cajas no canjean el mismo premio.
      - Niveles (Lealtad, niveles VIP): el descuento o los puntos de una
        tarjeta con nivel son los de su nivel (cardColumns ya los trae). Ya
        guardada la venta, si la tarjeta llega a las compras de un nivel mas
        alto de su tipo, sube y se le avisa (LoyaltyNotifier::levelUp); si ese
        nivel trae regalo, queda por canjear. Si eso falla, la venta queda igual.
      - Regalo de nivel: con gift_id se canjea el regalo por canjear de la
        tarjeta. Sus productos entran al final del ticket en $0 (100 % de
        descuento «Regalo de nivel», sin promo) y salen del inventario; la
        venta tiene que traer al menos un producto suyo. Se revisa otra vez
        ya apartado (qLockGift): dos cajas no canjean el mismo.
      - Sin cliente = Público en general (customer_id NULL).
      - Inventario: al guardarse, sale del almacén por defecto de la sucursal lo
        que lleva inventario (core::invSaleOut, trait InventarioVenta). Si eso
        falla, la venta queda igual y el error va al log.
      - Promociones (trait PromoEngine, mdl-promociones.php): se calculan aquí
        con las de hoy, aunque la pantalla ya las haya pintado. La de renglón
        va en detail_sale (discount_amount + promotion_id, sin motivo); la «por
        monto» es el descuento de la venta (sale.promotion_id, nota «Promoción …»)
        y no se junta con el descuento manual, la tarjeta que descuenta ni el
        premio. Si la pantalla mandó otras promos (llega `promos`), responde
        409 con las de hoy. Los límites de uso se revisan con las promos apartadas.
      - Cuenta destino (maqueta D:\desktop\server\index.html): cada pago con una
        forma de kind 'tarjeta' o 'transferencia' (accountKinds del trait) dice
        a qué cuenta bancaria entra (payment.bank_account_id); sin ella no se
        cobra, salvo que la forma no tenga ninguna cuenta dada de alta en la
        sucursal: ahí va sin cuenta (09/12/2026, el cobro ni la pregunta).
        La cuenta tiene que ser de esa forma (bank_account_method) y
        verse en la sucursal (de toda la empresa o de esta). El efectivo y el
        monedero van sin cuenta (NULL = caja). Las cuentas se dan de alta desde
        el cobro (addBankAccount) o en Catálogo › Cuentas bancarias; las dos
        piden la casilla core::BANK_ACCOUNT (hoy Dueño y Supervisor). Bancos y
        consultas: trait BankAccounts del modelo.
      - Editar una venta (21/12/2026, trait SaleReopen): reopenKey pide la
        contraseña y deja el pase; getReopen la carga en un ticket de la caja;
        editSale la guarda con el MISMO folio. Al guardar, los pagos de antes
        se quitan (salen del corte del turno abierto), lo pagado con monedero
        regresa al monedero, el cargo y los abonos de credito se anulan, lo que
        salio del almacen regresa y los renglones viejos se desactivan; luego
        se escribe como una venta nueva (saveBody) y se cobra otra vez. Solo
        del turno abierto, sin apartar y sin tarjeta de lealtad.
      - Se valida todo ANTES de la primera escritura: transaction() solo deshace
        si algo lanza una excepcion. */
class ctrl extends core {

    use CreditLedger;
    use SaleBalance;
    use LoyaltyCards;
    use TicketLink;
    use PromoEngine;
    use KioskOrders;
    use SaleReopen;

    const SALES        = 'pos-ventas';
    const SALE_TYPE    = 3;
    const MAX_LINES    = 100;
    const MAX_PAYMENTS = 6;
    const MAX_AMOUNT   = 1000000;
    const MAX_TIP      = 999999;
    const MAX_CARD     = 40;

    // -- Arranque --

    public function init() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $scope = $this->scope();

        return [
            'status'    => 200,
            // logo: el del ticket impreso (ordPrintTicket, pedido-detalle.js).
            'scope'     => ['company' => $scope['company'], 'branch' => $scope['branch'], 'logo' => $this->companyLogo()],
            'actions'   => $this->actions(),
            'sales'     => Permission::actions(self::SALES),
            'tickets'   => Permission::actions(self::TICKETS),
            'today'     => date('Y-m-d'),
            'turn'      => $this->turnBrief(),
            'day'       => $this->dayBrief(),
            'turns'     => $this->branchTurns(),   // selector de sucursal de la barra
            'user'      => ['id' => $this->userId(), 'name' => $this->userName()],
            'branch_id' => $this->branchId()
        ];
    }

    // -- Opciones de la pantalla --

    public function saleOptions() {
        $fail = $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $customers  = [];
            $products   = [];
            $categories = [];
            $accounts   = [];

            foreach ($this->qCreditCustomers($this->branchId()) as $a) {
                $accounts[(int) $a['id']] = $this->creditBrief($a, $a['debt']);
            }

            foreach ($this->qCustomerOptions($this->branchId(), 0) as $c) {
                $id      = (int) $c['id'];
                $account = isset($accounts[$id]) ? $accounts[$id] : null;

                $customers[] = ['id' => $id, 'valor' => $this->customerLabel($c['name'], $c['phone'])] + $this->accountView($account);
            }

            // El monedero va aparte de los metodos: la pantalla lo ofrece solo si el cliente tiene saldo.
            $purse   = $this->qWalletMethod($this->branchId());
            $methods = array_values(array_filter(
                $this->qPaymentMethods($this->branchId()),
                fn ($m) => !$this->isWalletCode($m['code'])
            ));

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

                $products[] = [
                    'id'          => (int) $p['id'],
                    'valor'       => $p['name'] . ' · ' . money($p['price']),
                    'name'        => $p['name'],
                    'price'       => (float) $p['price'],
                    'category_id' => $categories[$key]['id'],
                    // La categoría del producto tal cual (category_id es la del grupo por nombre): la comparan las promociones.
                    'category_own' => (int) $p['category_id'],
                    'category'    => $category,
                    'image'       => $p['image'],
                    'sku'         => $p['sku'],
                    'barcode'     => $p['barcode']
                ];
            }

            usort($categories, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

            return [
                'status'        => 200,
                'branch'        => $this->scope()['branch'],
                'today'         => date('Y-m-d'),
                'customers'     => $customers,
                'products'      => $products,
                'categories'    => $categories,
                'groups'        => [],
                'methods'       => $methods,
                'wallet_method' => $purse ? ['id' => (int) $purse['id'], 'name' => $purse['name'], 'code' => $purse['code'], 'is_cash' => 0] : null,
                'reasons'       => $this->qDiscountReasons($this->companyId()),
                // Quién puede autorizar Cortesía (y todo motivo que pide autorización) con su contraseña; user_id: quien cobra, sale elegido si autoriza.
                'authorizers'   => $this->discountAuthorizers(self::SALES),
                'user_id'       => $this->userId(),
                // El Dueño que cobra autoriza él mismo: no se le pide contraseña.
                'self_auth'     => $this->selfAuthorizes(),
                // Formas de dejar saldo (plan-ventas-saldo.html): el anticipo mínimo y si este rol puede vender a crédito.
                'balance'       => [
                    'layaway_min' => $this->qLayawayMinPercent($this->branchId()),
                    'can_credit'  => $this->needSales(self::SELL_CREDIT) === null
                ],
                'promotions'    => $this->qPromotionsToday($this->companyId(), $this->branchId(), date('Y-m-d')),
                'clock'         => $this->promoClock(),
                'turn'          => $this->turnBrief(),
                'day'           => $this->dayBrief(),
                // ¿A dónde entra el dinero? (cobro): los bancos para «Nueva cuenta» y las cuentas de la empresa.
                'banks'         => $this->bankList(),
                'bank_accounts' => array_map(fn ($a) => $this->bankAccountView($a), $this->qBankAccounts($this->companyId(), $this->branchId())),
                // «Nueva cuenta» solo para quien tiene la casilla (Dueño y Supervisor); el Cajero elige de las que hay.
                'can_add_account' => $this->needSales(self::BANK_ACCOUNT) === null
            ];
        }, 'No se pudo abrir la venta.');
    }

    // -- Cuentas destino --

    // Nueva cuenta bancaria desde el cobro: la misma de Pedidos (core::bankAccountCreate). Solo con la casilla BANK_ACCOUNT (Dueño y Supervisor).
    public function addBankAccount() {
        $fail = $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        if ($this->needSales(self::BANK_ACCOUNT) !== null) {
            return $this->fail(403, 'Solo el Dueño o el Supervisor dan de alta cuentas bancarias.');
        }

        return $this->bankAccountCreate($this->branchId());
    }

    // -- Cupón --

    // Revisa una clave de cupón: la promo si hoy vale en esta sucursal (el día y la hora los revisa la pantalla).
    public function checkCoupon() {
        $fail = $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $code = $this->couponCode($this->post('code'));

        if ($code === '') return $this->fail(422, 'Escribe la clave del cupón.');

        return $this->attempt(function () use ($code) {
            $promo = $this->qCouponPromotion($this->companyId(), $this->branchId(), date('Y-m-d'), $code);

            if (!$promo)             return $this->fail(404, "No hay un cupón «{$code}» vigente en esta sucursal.");
            if ($promo['exhausted']) return $this->fail(409, "El cupón «{$code}» ya se usó las {$promo['max_uses']} veces que permite.");

            return ['status' => 200, 'promotion' => $promo, 'clock' => $this->promoClock()];
        }, 'No se pudo revisar el cupón.');
    }

    // -- Cliente nuevo --

    public function addCustomer() {
        $fail = $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $name  = trim((string) preg_replace('/\s+/u', ' ', $this->post('name')));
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
                            + $this->accountOf((int) $found['id'])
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
                    'customer' => ['id' => $id, 'valor' => $this->customerLabel($name, $phone)] + $this->accountView(null)
                ]);
            });
        }, 'No se pudo guardar el cliente.');
    }

    // -- Tarjeta de lealtad --

    // Lee una tarjeta por su numero: lo que descuenta, los puntos que da y su dueño.
    public function getCard() {
        $fail = $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $number = strtoupper((string) preg_replace('/\s+/u', '', $this->post('number')));

        if ($number === '') return $this->fail(422, 'Escribe o lee el número de la tarjeta.');

        if (!preg_match('/^[A-Z0-9-]{3,' . self::MAX_CARD . '}$/', $number)) {
            return $this->fail(422, 'Ese número de tarjeta no es válido: lleva letras, números o guiones.');
        }

        return $this->attempt(function () use ($number) {
            $card = $this->qCardByNumber($this->branchId(), $number);

            if (!$card) return $this->fail(404, "No hay una tarjeta activa con el número {$number} en esta empresa.");

            $brief = $this->cardBrief($card);
            $owner = null;

            if ($brief['customer_id']) {
                $owner = ['id' => $brief['customer_id'], 'valor' => $this->customerLabel($card['customer'], $card['customer_phone'])]
                    + $this->accountOf($brief['customer_id']);
            }

            return ['status' => 200, 'card' => $brief, 'customer' => $owner];
        }, 'No se pudo leer la tarjeta.');
    }

    // -- Ticket del kiosco (K1) --

    /*  Abre el ticket impreso en el kiosco por su folio («K15», «k15» o «15», escrito
        o leido con el escaner) para cobrarlo aqui. Solo de esta sucursal, de hoy y
        por cobrar. Devuelve sus renglones; la pantalla los pone en la venta y al
        cobrar manda kiosk_id (addSale lo marca cobrado). */
    public function getKioskTicket() {
        $fail = $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->kioskFolio($this->post('folio'));
        if ($id <= 0) return $this->fail(422, 'Escribe o lee el folio del ticket del kiosco (por ejemplo K15).');

        return $this->attempt(function () use ($id) {
            $ticket = $this->qKioskTicket($id, $this->branchId());

            $wrong = $this->kioskTicketFail($ticket, $id);
            if ($wrong) return $wrong;

            $lines = array_map(fn ($l) => [
                'product_id' => (int) $l['product_id'],
                'name'       => (string) $l['name'],
                'price'      => round((float) $l['price'], 2),
                'quantity'   => (int) $l['quantity']
            ], $this->qKioskTicketLines($id));

            return [
                'status' => 200,
                'ticket' => [
                    'id'          => $id,
                    'folio'       => 'K' . $id,
                    'call_number' => (int) $ticket['call_number'],
                    'service'     => (string) $ticket['service'],
                    'total'       => round((float) $ticket['total'], 2),
                    'lines'       => $lines
                ]
            ];
        }, 'No se pudo abrir el ticket del kiosco.');
    }

    // «K15» / «k15» / «15» → 15. Cualquier otra cosa → 0.
    private function kioskFolio($raw) {
        $raw = strtoupper((string) preg_replace('/\s+/u', '', (string) $raw));

        return preg_match('/^K?(\d{1,9})$/', $raw, $m) ? (int) $m[1] : 0;
    }

    // Por qué un ticket del kiosco no se puede cobrar (null = sí se puede).
    private function kioskTicketFail($ticket, $id) {
        if (!$ticket) return $this->fail(404, "No hay un ticket K{$id} del kiosco en esta sucursal.");

        if ((string) $ticket['status'] === 'paid') {
            return $this->fail(409, "El ticket K{$id} ya se cobró" . ($ticket['sale_id'] ? ' en la venta V' . (int) $ticket['sale_id'] : '') . '.');
        }

        if ((string) $ticket['status'] !== 'open') return $this->fail(409, "El ticket K{$id} se canceló: ya no se cobra.");

        if (substr((string) $ticket['created_at'], 0, 10) !== date('Y-m-d')) {
            return $this->fail(409, "El ticket K{$id} es del " . date('d/m/Y', strtotime((string) $ticket['created_at'])) . '. Solo se cobran los de hoy: pide al cliente que ordene otra vez.');
        }

        return null;
    }

    // -- Autorizar un descuento (Cortesía) --

    // Un Dueño o Supervisor con su contraseña, desde «Aplicar descuento» (core::discountAuthorize).
    public function authorizeDiscount() {
        $fail = $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->discountAuthorize(self::SALES);
    }

    // -- Cobrar la venta --

    public function addSale() {
        $fail = $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $token = $this->post('token');
        $again = $this->tokenResult($token);
        if ($again) return $again;

        $closed = $this->needTurn();
        if ($closed) return $closed;

        $answer = $this->attempt(function () {
            $sale = $this->buildSale();
            if (isset($sale['status'])) return $sale;

            $change = $sale['change'];

            $done = $this->transaction(function () use ($sale, $change) {
                $turn = $this->qLockOpenTurn($this->branchId());

                if (!$turn) {
                    return ['status' => 423, 'title' => 'Sin turno abierto', 'message' => 'El turno se cerró mientras cobrabas. Abre uno nuevo e intenta otra vez.'];
                }

                // Ticket del kiosco apartado: dos cajas no cobran el mismo (nada se ha escrito).
                if ($sale['kiosk'] > 0) {
                    $wrong = $this->kioskTicketFail($this->qKioskTicket($sale['kiosk'], $this->branchId(), true), $sale['kiosk']);
                    if ($wrong) return $wrong;
                }

                // Promos con límite de usos: apartadas antes que tarjeta y cliente (siempre el mismo orden de bloqueos).
                $fail = $this->promoLimitCheck($sale);
                if ($fail) return $fail;

                // Con sellos, premio o regalo, la tarjeta queda apartada; premio y regalo se revisan otra vez ya apartados (nada se ha escrito).
                if ($sale['stamps'] > 0 || $sale['reward'] || $sale['gift']) {
                    $this->qLockCard((int) $sale['card']['id']);

                    if ($sale['reward'] && $this->qCardStamps((int) $sale['card']['id']) < (int) $sale['card']['stamp_goal']) {
                        return $this->fail(409, 'Ese premio ya se canjeó en otra venta. Quita el premio y cobra otra vez.');
                    }

                    if ($sale['gift']) {
                        $held = $this->qLockGift((int) $sale['gift']['id']);

                        if (!$held || $held['status'] !== 'pending' || (int) $held['card_id'] !== (int) $sale['card']['id']) {
                            return $this->fail(409, 'Ese regalo ya se canjeó en otra venta. Quita el regalo y cobra otra vez.');
                        }
                    }
                }

                $usesAccount = $sale['credit'] > 0 || $sale['wallet'] > 0;
                $earns       = $sale['points'] > 0;

                // Todavia no se escribio nada: un rechazo aqui no deja la venta a medias.
                if ($usesAccount) {
                    $fail = $this->accountCheck($this->qCreditCustomer($sale['in']['customer_id'], true), $sale);
                    if ($fail) return $fail;
                } elseif ($earns) {
                    // Mismo orden de bloqueos que el credito: turno y luego cliente.
                    $this->qCreditCustomer($sale['in']['customer_id'], true);
                }

                $id      = $this->saveSale($sale, (int) $turn['id']);
                $message = $this->balanceMessage($id, $sale);

                if ($sale['kiosk'] > 0) $this->must($this->qMarkKioskPaid($sale['kiosk'], $id), 'addSale ticket del kiosco');

                // Lo que quedó en la tarjeta (ya con lo de esta venta): para la pantalla y el ticket.
                $sale['stamps_info'] = $this->stampsInfo($sale);

                return $this->ok($message, [
                    'id'       => $id,
                    'folio'    => (string) $id,
                    'change'   => round($change, 2),
                    'credit'   => $sale['credit'],
                    'balance'  => $this->balanceBrief($sale),
                    'points'   => $sale['points'],
                    'stamps'   => $sale['stamps_info'],
                    'gift'     => $sale['gift'] ? ['name' => (string) $sale['gift']['name'], 'text' => $this->giftItemsText($sale['gift']['items'])] : null,
                    'customer' => $usesAccount || $earns ? ['id' => $sale['in']['customer_id']] + $this->accountOf($sale['in']['customer_id']) : null,
                    'ticket'   => $this->ticketData($id, $sale),
                    // V7: el enlace al ticket va con el mismo permiso que imprimirlo.
                    'share'    => Permission::can(self::SALES, 'print') ? $this->ticketShare($id, $sale['in']['phone']) : null
                ]);
            });

            // Premio listo: el aviso va con la venta ya guardada; si no sale, solo se informa.
            if ((int) ($done['status'] ?? 0) === 200 && !empty($done['stamps'])) {
                $done['stamps']['whatsapp'] = $this->rewardNotice($sale, $done['stamps']);
            }

            // Nivel (Lealtad › Programa › Niveles): con esta venta la tarjeta puede subir. La venta ya quedó.
            if ((int) ($done['status'] ?? 0) === 200 && !empty($sale['card'])) {
                $level = $this->levelNotice((int) $sale['card']['id']);

                if ($level) $done['level'] = $level;
            }

            return $done;
        }, 'No se pudo registrar la venta.');

        // La venta quedó: las autorizaciones que usó (Cortesía) ya no sirven para otra.
        if ((int) ($answer['status'] ?? 0) === 200) $this->passSpend();

        $this->rememberToken($token, $answer);

        return $answer;
    }

    /*  La venta que llega de la pantalla, calculada y revisada sin escribir
        nada: renglones con promociones, descuentos, tarjeta, pagos y cómo
        queda el saldo. Devuelve la venta (con change) o la respuesta de
        error. $editing: es una venta reabierta (editSale), que no lleva
        tarjeta de lealtad, premio, regalo ni ticket del kiosco. */
    private function buildSale($editing = false) {
        $in = $this->saleInput();
        if (isset($in['status'])) return $in;

        if ($editing && ((int) $this->post('kiosk_id') > 0 || (int) $this->post('card_id') > 0 || $this->post('redeem') === '1' || (int) $this->post('gift_id') > 0)) {
            return $this->fail(422, 'Una venta que se edita no lleva tarjeta de lealtad ni ticket del kiosco. Quítalos y cobra otra vez.');
        }

        // Ticket del kiosco que se cobra con esta venta (K1). Se vuelve a revisar ya apartado.
        $kioskId = (int) $this->post('kiosk_id');

        if ($kioskId > 0) {
            $wrong = $this->kioskTicketFail($this->qKioskTicket($kioskId, $this->branchId()), $kioskId);
            if ($wrong) return $wrong;
        }

        $card = $this->cardInput($in);
        if (isset($card['status'])) return $card;

        $redeem = $this->post('redeem') === '1';
        $wrong  = $redeem ? $this->rewardFail($card) : null;
        if ($wrong) return $wrong;

        // Regalo de nivel (cortesía o kit) que se canjea con esta venta. null = ninguno.
        $gift = $this->giftInput($card);
        if (isset($gift['status'])) return $gift;

        $lines = $this->resolveLines($in['lines']);
        if (isset($lines['status'])) return $lines;

        // Promociones de renglón: las de hoy, con la hora del cobro.
        $promos = $this->qPromotionsToday($this->companyId(), $this->branchId(), date('Y-m-d'));
        $ctx    = $this->saleContext($promos, $in['customer_id']);
        $lines  = $this->withPromos($lines, $promos, $ctx);

        // Los productos del regalo entran al final en $0: después de las promos, no entran a ninguna ni cambian el total.
        if ($gift) $lines = array_merge($lines, $this->giftLines($gift));

        $subtotal = $this->linesTotal($lines);
        $total    = $subtotal;
        $applied  = null;

        $discount = $this->discountInput();
        if (isset($discount['status'])) return $discount;

        $cardOff = $card ? ($redeem ? $this->rewardDiscount($subtotal, $card) : $this->cardDiscount($subtotal, $card, $this->promoCardBase($lines))) : null;

        if ($cardOff && $discount !== null) {
            return $this->fail(422, $redeem
                ? 'El premio ya es el descuento de la venta. Quita el otro descuento o no canjees el premio.'
                : 'La tarjeta ya trae su descuento. Quita el otro descuento o quita la tarjeta.');
        }

        if ($discount !== null) {
            $applied = $this->discountCheck($subtotal, $discount);
            if (isset($applied['status'])) return $applied;

            $total = $applied['total'];
        }

        if ($cardOff) {
            $applied = $cardOff;
            $total   = $cardOff['total'];
        }

        // Por monto: solo sin descuento manual, sin tarjeta que descuenta y sin premio.
        $orderPromo = null;
        $cardTakes  = $card && ($redeem || (float) $card['discount_percent'] > 0);

        if ($discount === null && !$cardTakes) {
            $orderPromo = $this->promoOrderBest($promos, $subtotal, $ctx);

            if ($orderPromo) {
                $applied = $this->orderPromoDiscount($subtotal, $orderPromo);
                $total   = $applied['total'];
            }
        }

        $changed = $this->promoMismatch($lines, $orderPromo, $promos, $ctx);
        if ($changed) return $changed;

        $due = round($total + $in['tip'], 2);

        $payments = $this->paymentsInput();
        if (isset($payments['status'])) return $payments;

        $rows = $this->paymentRows($payments, $due);
        if (isset($rows['status'])) return $rows;

        $paid   = 0;
        $change = 0;
        $wallet = 0;

        foreach ($rows as $row) {
            $paid   += $row['amount'];
            $change += $row['change'];

            if ($row['wallet']) $wallet += $row['amount'];
        }

        $paid   = round($paid, 2);
        $wallet = round($wallet, 2);
        $rest   = $paid + 0.005 < $due ? round($due - $paid, 2) : 0.0;

        // Cómo queda lo que no se pagó: crédito o apartado (SaleBalance). Si pagó todo, es una venta normal.
        $balance = $this->balanceInput($rest, $paid, $due, $in);
        if (isset($balance['status'])) return $balance;

        $mode   = $balance['mode'];
        $credit = $mode === 'credit' ? $rest : 0.0;

        if ($wallet > 0 && !$in['customer_id']) return $this->fail(422, 'Elige un cliente para pagar con su monedero.');

        // Puntos: solo con cliente, y solo sobre lo pagado con metodos que dan puntos (el monedero nunca da).
        $points = 0.0;

        if ($card && $in['customer_id'] && (float) $card['points_percent'] > 0) {
            $earning = array_values(array_filter($rows, fn ($row) => !$row['wallet']));
            $points  = $this->pointsOf($earning, $total, $card['points_percent'], $this->qEarningMethodIds($this->branchId()));
        }

        // Sellos: sin pedir cliente (son de la tarjeta), sobre la misma base que los puntos.
        $stamps = 0;

        if ($card && (int) $card['stamp_goal'] > 0) {
            $earning = array_values(array_filter($rows, fn ($row) => !$row['wallet']));
            $stamps  = $this->stampsOf($earning, $total, $card['stamp_amount'], $this->qEarningMethodIds($this->branchId()));
        }

        return [
            'in' => $in, 'lines' => $lines, 'subtotal' => $subtotal, 'total' => $total, 'due' => $due,
            'applied' => $applied, 'rows' => $rows, 'credit' => $credit, 'wallet' => $wallet, 'rest' => $rest, 'balance' => $balance,
            'card' => $card, 'points' => $points, 'stamps' => $stamps, 'reward' => $redeem ? $cardOff : null, 'gift' => $gift,
            'promos' => $promos, 'order_promo' => $orderPromo, 'kiosk' => $kioskId, 'change' => $change
        ];
    }

    // Promos con límite de usos, apartadas (dentro de la transacción). null = alcanzan; si no, el 409 con las promos al día.
    private function promoLimitCheck(array $sale) {
        $limited = $this->limitedPromos($sale);

        if (!$limited) return null;

        $this->qLockPromotions(array_keys($limited));

        $fail = $this->promoLimitFail($limited, $sale['promos'], $sale['in']['customer_id']);

        if (!$fail) return null;

        return $fail + [
            'promotions'    => $this->qPromotionsToday($this->companyId(), $this->branchId(), date('Y-m-d')),
            'clock'         => $this->promoClock(),
            'promo_blocked' => $fail['promo_blocked'] ?? []
        ];
    }

    // -- Editar una venta (reabrirla en la caja) --

    /*  Antes de abrirla: la casilla «Reabrir venta», que la venta se pueda
        editar y la contraseña de quien edita (needKey, con su freno de
        intentos). Correcta, deja el pase de esa venta (SaleReopen) que
        getReopen y editSale revisan sin volver a pedirla. La regla va antes
        que la contraseña: un intento que no podía pasar no gasta intentos. */
    public function reopenKey() {
        $fail = $this->needReopen() ?: $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();
        if ($id <= 0) return $this->fail(422, 'Falta la venta.');

        $block = $this->saleReopenBlock($this->qReopenSale($id), $this->reopenTurnId());
        if ($block !== '') return $this->fail(409, $block);

        $fail = $this->needKey('editar ventas');
        if ($fail) return $fail;

        $this->grantReopenPass($id);

        return $this->ok('Contraseña correcta.', ['id' => $id]);
    }

    /*  La venta para armar su ticket en la caja: renglones (descuento manual en
        pesos; las promociones las vuelve a calcular la pantalla), cliente,
        nota, descuento de la venta, cupón y lo que se cobró antes. version =
        su foto: editSale no guarda si cambió. */
    public function getReopen() {
        $fail = $this->needReopen() ?: $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();
        if ($id <= 0) return $this->fail(422, 'Falta la venta.');

        if (!$this->reopenPass($id)) return $this->reopenKeyFail($id);

        return $this->attempt(function () use ($id) {
            $sale  = $this->qReopenSale($id);
            $block = $this->saleReopenBlock($sale, $this->reopenTurnId());

            if ($block !== '') return $this->fail(409, $block);

            $undo  = $this->reopenUndo($sale);
            $lines = [];

            foreach ($this->qReopenLines($id) as $l) {
                // Descuento manual (con motivo) en pesos; el de una promoción no se copia: la pantalla lo calcula.
                $off  = (int) $l['discount_reason_id'] > 0 && (float) $l['discount_amount'] > 0
                      ? ['reason_id' => (int) $l['discount_reason_id'], 'mode' => 'amount', 'value' => round((float) $l['discount_amount'], 2)]
                      : null;
                $line = (int) $l['product_id'] > 0
                      ? ['type' => 'product', 'product_id' => (int) $l['product_id']]
                      : ['type' => 'free', 'name' => (string) $l['name'], 'price' => round((float) $l['price'], 2)];

                $lines[] = $line + ['quantity' => (int) round((float) $l['quantity']), 'details' => (string) $l['details'], 'discount' => $off];
            }

            // Descuento de la venta: solo el manual (con motivo). El de una promoción por monto lo vuelve a calcular la pantalla.
            $discount = (int) $sale['discount_reason_id'] > 0 && (float) $sale['discount_amount'] > 0
                      ? ['reason_id' => (int) $sale['discount_reason_id'], 'mode' => 'amount', 'value' => round((float) $sale['discount_amount'], 2)]
                      : null;

            return [
                'status' => 200,
                'sale'   => [
                    'id'            => $id,
                    'folio'         => (string) ($sale['folio'] ?: $id),
                    'version'       => $this->reopenVersion($sale),
                    'customer_id'   => (int) $sale['customer_id'] > 0 ? (string) (int) $sale['customer_id'] : '',
                    'note'          => (string) $sale['note'],
                    'due'           => $undo['due'],
                    'paid'          => $undo['paid'],
                    'methods'       => $undo['methods'],
                    'purse'         => $undo['purse'],
                    'debt'          => $undo['debt'],
                    'debt_customer' => $undo['debt_customer'],
                    'lines'         => $lines,
                    'discount'      => $discount,
                    'coupon'        => $this->qReopenCoupon($id)
                ]
            ];
        }, 'No se pudo abrir la venta.');
    }

    /*  Guarda la venta reabierta con el MISMO folio. Llega lo mismo que en
        addSale más id y version. Todo se revisa antes de escribir (venta,
        turno, version, promos, crédito y monedero contando lo que la venta de
        antes devuelve); luego rewriteSale deshace lo de antes y escribe lo de
        ahora en la misma transacción. */
    public function editSale() {
        $fail = $this->needReopen() ?: $this->needSales('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $id      = $this->postId();
        $version = $this->post('version');

        if ($id <= 0) return $this->fail(422, 'Falta la venta.');

        $token = $this->post('token');
        $again = $this->tokenResult($token);
        if ($again) return $again;

        $closed = $this->needTurn();
        if ($closed) return $closed;

        if (!$this->reopenPass($id)) return $this->reopenKeyFail($id);

        $answer = $this->attempt(function () use ($id, $version) {
            $sale = $this->buildSale(true);
            if (isset($sale['status'])) return $sale;

            $change = $sale['change'];

            return $this->transaction(function () use ($id, $version, $sale, $change) {
                $turn = $this->qLockOpenTurn($this->branchId());

                if (!$turn) {
                    return ['status' => 423, 'title' => 'Sin turno abierto', 'message' => 'El turno se cerró mientras editabas. Abre uno nuevo e intenta otra vez.'];
                }

                $old   = $this->qReopenSale($id, true);
                $block = $this->saleReopenBlock($old, (int) $turn['id']);

                if ($block !== '') return $this->fail(409, $block);

                if ($version === '' || !hash_equals($this->reopenVersion($old), $version)) {
                    return $this->fail(409, "La venta V{$id} cambió mientras la editabas (un cobro, un abono o un pago quitado). Cierra este ticket y ábrela otra vez desde Ventas.") + ['reopen_stale' => true];
                }

                $fail = $this->promoLimitCheck($sale);
                if ($fail) return $fail;

                $undo   = $this->reopenUndo($old);
                $newId  = (int) $sale['in']['customer_id'];
                $usesAc = $sale['credit'] > 0 || $sale['wallet'] > 0;

                // Clientes que cambian de saldo, bloqueados en orden de id (turno, venta y luego clientes).
                $touch = array_filter([
                    $undo['purse'] > 0.005 ? $undo['customer_id'] : 0,
                    $undo['debt'] > 0.005 ? $undo['debt_customer'] : 0,
                    $usesAc ? $newId : 0
                ]);
                $touch = array_values(array_unique($touch));
                sort($touch);

                $locked = [];

                foreach ($touch as $customerId) $locked[$customerId] = $this->qCreditCustomer($customerId, true);

                // Todavía no se escribió nada: un rechazo aquí no deja la venta a medias.
                if ($usesAc) {
                    $fail = $this->accountCheck($locked[$newId] ?? null, $sale, $undo);
                    if ($fail) return $fail;
                }

                $this->rewriteSale($id, $sale, (int) $turn['id'], $old, $undo);

                $message = str_replace(["Venta V{$id} cobrada.", "Venta V{$id} registrada:"], ["Venta V{$id} editada y cobrada.", "Venta V{$id} editada:"], $this->balanceMessage($id, $sale));

                $sale['stamps_info'] = null;

                // Los clientes con otro saldo (el de antes y el de ahora), para la pantalla.
                $accounts = array_map(fn ($customerId) => ['id' => $customerId] + $this->accountOf($customerId), $touch);

                return $this->ok($message, [
                    'id'       => $id,
                    'folio'    => (string) ($old['folio'] ?: $id),
                    'edited'   => true,
                    'change'   => round($change, 2),
                    'credit'   => $sale['credit'],
                    'balance'  => $this->balanceBrief($sale),
                    'points'   => 0,
                    'stamps'   => null,
                    'gift'     => null,
                    'customer' => $usesAc ? ['id' => $newId] + $this->accountOf($newId) : null,
                    'accounts' => $accounts,
                    'ticket'   => $this->ticketData($id, $sale),
                    'share'    => Permission::can(self::SALES, 'print') ? $this->ticketShare($id, $sale['in']['phone']) : null
                ]);
            });
        }, 'No se pudieron guardar los cambios de la venta.');

        if ((int) ($answer['status'] ?? 0) === 200) {
            $this->passSpend();
            $this->dropReopenPass($id);
        }

        $this->rememberToken($token, $answer);

        return $answer;
    }

    // Sin pase (nunca se pidió o venció): la pantalla pide la contraseña y vuelve a intentar.
    private function reopenKeyFail($id) {
        return ['status' => 401, 'message' => "Para editar la venta V{$id} escribe tu contraseña.", 'reopen_key' => true, 'id' => (int) $id];
    }

    /*  Lo que la venta de antes deja al reabrirse: sus pagos vivos (salen del
        corte), lo pagado con monedero (regresa al monedero de su cliente) y lo
        que debía a crédito (cargo - abonos = lo que se debe - lo pagado; se
        anula). $old de qReopenSale. */
    private function reopenUndo(array $old) {
        $id      = (int) $old['id'];
        $charge  = $this->qSaleChargeInfo($id);
        $ids     = [];
        $methods = [];
        $paid    = 0;
        $purse   = 0;

        foreach ($this->qPayments($id) as $p) {
            $ids[] = (int) $p['id'];
            $paid += (float) $p['amount'];

            if ($this->isWalletCode($p['method_code'])) $purse += (float) $p['amount'];
            if ($p['method'] !== '')                    $methods[$p['method']] = true;
        }

        $due  = round((float) $old['total'] + (float) $old['tip_amount'], 2);
        $paid = round($paid, 2);

        return [
            'customer_id'   => (int) $old['customer_id'],
            'payments'      => $ids,
            'paid'          => $paid,
            'purse'         => (int) $old['customer_id'] > 0 ? round($purse, 2) : 0.0,
            'charge'        => $charge,
            'debt_customer' => $charge ? (int) $charge['customer_id'] : 0,
            'debt'          => $charge ? max(round($due - $paid, 2), 0) : 0.0,
            'methods'       => implode(', ', array_keys($methods)),
            'due'           => $due,
            'lines'         => count($this->qReopenLines($id))
        ];
    }

    /*  Dentro de la transacción de editSale, ya revisado todo. Primero deshace
        lo de antes (como cancelSale con lo del turno abierto): pagos fuera del
        corte, monedero de regreso, cargo y abonos anulados, almacén de regreso
        y renglones desactivados. Luego la venta de ahora sobre el mismo id:
        encabezado (saleHead) y lo demás como una nueva (saveBody). */
    private function rewriteSale($id, array $sale, $turnId, array $old, array $undo) {
        $userId = $this->userId() ?: null;

        foreach ($undo['payments'] as $paymentId) {
            $this->must($this->qUpdatePayment([
                'values' => ['active', 'deleted_at = NOW()', 'deleted_user_id', 'updated_at = NOW()'],
                'where'  => ['id'],
                'data'   => [0, $userId, $paymentId]
            ]), 'editSale payment');
        }

        if ($undo['purse'] > 0.005) $this->moveWallet($undo['customer_id'], $undo['purse'], 'editSale purse');
        if ($undo['charge'])        $this->voidSaleLedger($id, 'editSale ledger');

        // Lo que la venta sacó del almacén regresa; saveBody saca lo de ahora (folio V…-2).
        $this->invSaleBack($id, "Venta V{$id} editada");

        $this->must($this->qUpdateLine([
            'values' => ['active', 'updated_at = NOW()'],
            'where'  => ['sale_id', 'IFNULL(active, 1) = 1'],
            'data'   => [0, $id]
        ]), 'editSale lines');

        $head = $this->saleHead($sale) + ['edit_user_id' => $userId];

        $this->must($this->qUpdateOrder([
            'values' => array_merge(array_keys($head), ['updated_at = NOW()']),
            'where'  => ['id'],
            'data'   => array_merge(array_values($head), [$id])
        ]), 'editSale');

        $this->saveBody($id, $sale, $turnId, $this->editText($undo, $sale));
    }

    // La línea «Venta editada» de la bitácora: cómo estaba y qué pasó con lo de antes.
    private function editText(array $undo, array $sale) {
        $tip   = $sale['in']['tip'] > 0 ? ' + propina ' . money($sale['in']['tip']) : '';
        $parts = ['Antes: total ' . money($undo['due']) . ', ' . $this->productsText($undo['lines']) . '.'];

        if ($undo['paid'] > 0.005)  $parts[] = 'Los pagos de antes (' . money($undo['paid']) . ($undo['methods'] !== '' ? ' en ' . $undo['methods'] : '') . ') salen del corte y se cobra otra vez.';
        if ($undo['purse'] > 0.005) $parts[] = money($undo['purse']) . ' regresan al monedero del cliente.';
        if ($undo['debt'] > 0.005)  $parts[] = 'Se anula el adeudo a crédito de ' . money($undo['debt']) . '.';

        $parts[] = 'Ahora: total ' . money($sale['total']) . $tip . ', ' . $this->productsText(count($sale['lines'])) . '.';

        return implode(' ', $parts);
    }

    // -- Escritura (dentro de la transaccion) --

    private function saveSale(array $sale, $turnId) {
        $head = ['branch_id' => $this->branchId(), 'user_id' => $this->userId() ?: null, 'turn_id' => $turnId, 'sale_type_id' => self::SALE_TYPE, 'delivery_method' => 0]
              + $this->saleHead($sale)
              + ['card_id' => $sale['card'] ? (int) $sale['card']['id'] : null, 'active' => 1];

        $this->must($this->qCreateOrder(['values' => array_keys($head), 'data' => array_values($head)]), 'addSale');

        $id = $this->qLastInsertId();

        if ($id <= 0) throw new RuntimeException('addSale: sin id');

        $this->must($this->qUpdateOrder(['values' => ['folio'], 'where' => ['id'], 'data' => [(string) $id, $id]]), 'addSale folio');

        $this->saveBody($id, $sale, $turnId);

        return $id;
    }

    // Las columnas de sale que salen de lo cobrado: las mismas al crearla (saveSale) y al guardarla editada (rewriteSale).
    private function saleHead(array $sale) {
        $in      = $sale['in'];
        $applied = $sale['applied'];
        $userId  = $this->userId() ?: null;

        // Apartado: no se entrega hasta liquidar; la fecha para recoger va en delivery_date.
        $layaway = $sale['balance']['mode'] === 'layaway';

        return [
            'customer_id'        => $in['customer_id'],
            'sale_status_id'     => $sale['rest'] > 0 ? self::PENDING : self::PAID,
            'delivery_status'    => $layaway ? 0 : 1,
            'delivery_date'      => $layaway ? $sale['balance']['pickup_date'] : null,
            'note'               => $in['note'],
            'subtotal'           => $sale['subtotal'],
            'discount_amount'    => $applied ? $applied['amount'] : 0,
            'discount_percent'   => $applied ? $applied['percent'] : 0,
            'discount_reason_id' => $applied ? $applied['reason_id'] : null,
            'discount_note'      => $applied ? $applied['note'] : null,
            // La promo por monto la pone el sistema: nadie la autorizó. Cortesía: quien la autorizó con su contraseña.
            'discount_user_id'   => $applied && empty($applied['promotion_id']) ? (!empty($applied['auth']) ? $applied['auth']['user_id'] : $userId) : null,
            'promotion_id'       => $applied['promotion_id'] ?? null,
            'tip_amount'         => $in['tip'],
            'total'              => $sale['total']
        ];
    }

    /*  Lo que sigue al encabezado, igual en una venta nueva y en una editada:
        renglones, pagos, monedero, crédito, puntos, sellos, regalo, bitácora y
        salida del almacén. $edited: el texto de «Venta editada» (null = nueva). */
    private function saveBody($id, array $sale, $turnId, $edited = null) {
        $in      = $sale['in'];
        $applied = $sale['applied'];
        $credit  = $sale['credit'];
        $mode    = $sale['balance']['mode'];
        $userId  = $this->userId() ?: null;
        $layaway = $mode === 'layaway';

        $cuts   = [];
        $promos = [];

        foreach ($sale['lines'] as $line) {
            // Un renglón lleva descuento manual O promoción, nunca los dos (withPromos).
            $off   = $line['discount'];
            $promo = $line['promo'];
            $cut   = $off ?: $promo;

            $this->must($this->qCreateLine([
                'values' => ['sale_id', 'product_id', 'name', 'price', 'quantity', 'details', 'discount_amount', 'discount_percent', 'discount_reason_id', 'promotion_id', 'active'],
                'data'   => [
                    $id, $line['product_id'], $line['name'], $line['price'], $line['quantity'], $line['details'],
                    $cut ? $cut['amount'] : 0,
                    $cut ? $cut['percent'] : 0,
                    $off ? $off['reason_id'] : null,
                    $promo ? $promo['promotion_id'] : null,
                    1
                ]
            ]), 'addSale line');

            // El regalo de nivel va en la bitácora de la tarjeta (cardText), no como descuento.
            if ($off && empty($line['gift'])) $cuts[] = $line['name'] . ' −' . money($off['amount']) . ' (' . $off['percent'] . ' %) · Motivo: ' . $off['reason'] . (!empty($off['auth']) ? ' · Autorizó: ' . $off['auth']['name'] : '');

            if ($promo && $promo['amount'] > 0) $promos[$promo['name']][] = $line['name'] . ' −' . money($promo['amount']);
        }

        $this->savePayments($id, $turnId, $sale['rows']);

        if ($sale['wallet'] > 0) $this->moveWallet($in['customer_id'], -$sale['wallet'], 'addSale wallet');
        if ($credit > 0)         $this->saveCreditCharge($id, $in['customer_id'], $turnId, $credit, $sale['balance']['due_date']);

        // Los puntos son dinero: suben el monedero y dejan su fila para poder quitarlos al cancelar.
        if ($sale['points'] > 0) {
            $this->savePoints($id, $in['customer_id'], $turnId, $sale['points'], "Puntos de la venta V{$id}");
            $this->moveWallet($in['customer_id'], $sale['points'], 'addSale points');
        }

        // Sellos: el premio quita la meta y lo que se pagó suma los suyos. Cada uno deja su fila (cancelar la anula).
        if ($sale['reward']) $this->saveStamp($id, 'canje', -(int) $sale['card']['stamp_goal'], $sale['reward']['amount'], $sale);
        if ($sale['stamps'] > 0) $this->saveStamp($id, 'sello', (int) $sale['stamps'], 0, $sale);

        // Regalo de nivel: queda canjeado en esta venta (cancelarla lo regresa a la tarjeta).
        if ($sale['gift']) $this->must($this->qRedeemGift((int) $sale['gift']['id'], $id, $userId), 'addSale regalo');

        $tip    = $in['tip'] > 0 ? ' + propina ' . money($in['tip']) : '';
        $titles = ['credit' => 'Venta a crédito', 'layaway' => 'Apartado'];
        $title  = isset($titles[$mode]) ? $titles[$mode] : 'Venta cobrada';

        // Editada: cómo estaba y qué pasó con lo de antes; lo de ahora sigue en las líneas de abajo.
        if ($edited !== null) $this->log($id, 'event', 'Venta editada', $edited);
        else                  $this->log($id, 'event', $title, 'Venta de mostrador — total ' . money($sale['total']) . $tip . ', ' . $this->productsText(count($sale['lines'])) . '.');

        if ($cuts)    $this->log($id, 'discount', 'Descuento por producto', implode('; ', $cuts) . '.');

        foreach ($promos as $name => $items) {
            $this->log($id, 'discount', 'Promoción', "«{$name}»: " . implode('; ', $items) . '.');
        }

        if ($applied) $this->log($id, 'discount', empty($applied['promotion_id']) ? 'Descuento' : 'Promoción', $applied['text'] . ' Total: ' . money($sale['total']) . '.');
        if ($sale['rows']) $this->log($id, 'payment', 'Venta', $this->paymentsText($sale['rows']));

        if ($mode !== '') $this->log($id, 'payment', $mode === 'credit' ? 'A crédito' : $title, $this->balanceLogText($sale));

        if ($sale['card']) $this->log($id, 'event', 'Tarjeta', $this->cardText($sale));

        // Se entrega en el mostrador: sale del almacén lo que lleva inventario, aunque no haya existencia.
        // El apartado sale hasta que se entrega (Vendido › Entregar).
        if (!$layaway) $this->invSaleOut($id);

        return $id;
    }

    private function savePayments($saleId, $turnId, array $rows) {
        if (!$rows) return;

        $now  = date('Y-m-d H:i:s');
        $data = [];

        foreach ($rows as $row) {
            $data[] = [
                $saleId, $this->branchId(), $this->userId() ?: null, $turnId, $row['method_id'], $row['account_id'],
                $row['amount'], $row['tendered'], $row['change'], 'Venta', $now, 1
            ];
        }

        $this->must($this->qCreatePayment([
            'values' => ['sale_id', 'branch_id', 'user_id', 'turn_id', 'payment_method_id', 'bank_account_id', 'amount', 'tendered_amount', 'change_amount', 'description', 'paid_at', 'active'],
            'data'   => $data
        ]), 'addSale payment');
    }

    // Lo que el navegador imprime como ticket, con lo que quedo guardado.
    private function ticketData($id, array $sale) {
        $applied = $sale['applied'];
        $card    = $sale['card'];

        return [
            'card'     => $card ? ['type' => (string) $card['type'], 'number' => (string) $card['number']] : null,
            'points'   => $sale['points'],
            'stamps'   => $sale['stamps_info'] ?? null,
            'folio'    => (string) $id,
            'branch'   => $this->scope()['branch'],
            'date'     => date('Y-m-d H:i:s'),
            'user'     => $this->userName(),
            'customer' => $sale['in']['customer'] !== '' ? $sale['in']['customer'] : 'Público en general',
            // amount ya va neto del descuento del renglon (manual o promoción).
            'lines'    => array_map(fn ($l) => [
                'name'     => $l['name'],
                'quantity' => $l['quantity'],
                'price'    => $l['price'],
                'details'  => (string) $l['details'],
                'discount' => $this->lineCut($l),
                'reason'   => $l['discount'] ? $l['discount']['reason'] : ($this->lineCut($l) > 0 ? $l['promo']['name'] : ''),
                'amount'   => round($l['price'] * $l['quantity'] - $this->lineCut($l), 2)
            ], $sale['lines']),
            'subtotal' => $sale['subtotal'],
            'discount' => $applied ? ['amount' => $applied['amount'], 'reason' => $applied['reason']] : null,
            'tip'      => $sale['in']['tip'],
            'total'    => $sale['total'],
            'charged'  => round($sale['due'] - $sale['rest'], 2),
            'credit'   => $sale['credit'],
            'balance'  => $this->balanceBrief($sale),
            'payments' => array_map(fn ($r) => [
                'method'   => $r['method'],
                'cash'     => $r['cash'],
                'amount'   => $r['amount'],
                'tendered' => $r['tendered'],
                'change'   => $r['change']
            ], $sale['rows'])
        ];
    }

    // -- Lectura y validacion --

    // {customer_id, customer, note, tip, lines} limpio, o la respuesta 422.
    private function saleInput() {
        $customerId = $this->postId('customer_id');
        $customer   = null;

        if ($customerId > 0) {
            // El cliente es de toda la empresa: vale el de cualquiera de sus sucursales.
            $customer = $this->qGetCustomer($customerId);
            $isLocal  = $customer && (int) $customer['company_id'] === $this->companyId() && (int) $customer['active'] === 1;

            if (!$isLocal) return $this->fail(422, 'Ese cliente no está disponible en esta empresa.');
        }

        $note = $this->textOrNull('note');
        $tip  = $this->amountOf($this->post('tip'), 0);

        if ($this->tooLong($note, 255))                return $this->fail(422, 'La nota admite hasta 255 caracteres.');
        if ($tip === null || $tip > self::MAX_TIP)     return $this->fail(422, 'Escribe una propina válida.');

        $lines = $this->postedJson('lines');

        if (!$lines)                          return $this->fail(422, 'Agrega al menos un producto.');
        if (count($lines) > self::MAX_LINES)  return $this->fail(422, 'Una venta admite hasta ' . self::MAX_LINES . ' productos.');

        return [
            'customer_id' => $customer ? (int) $customer['id'] : null,
            'customer'    => $customer ? trim((string) $customer['name']) : '',
            'phone'       => $customer ? (string) $customer['phone'] : '',
            'note'        => $note,
            'tip'         => $tip,
            'lines'       => array_values($lines)
        ];
    }

    // Renglones con nombre y precio de la base (catalogo) o los suyos (linea libre),
    // cada uno con su descuento ya validado (o null).
    private function resolveLines(array $raw) {
        $lines   = [];
        $reasons = null;

        foreach ($raw as $n => $item) {
            $pos = 'Producto ' . ($n + 1);

            if (!is_array($item)) return $this->fail(422, "{$pos}: llegó vacío.");

            $type     = isset($item['type']) ? (string) $item['type'] : '';
            $quantity = $this->intOf(isset($item['quantity']) ? $item['quantity'] : '');
            $details  = $this->cleanText(isset($item['details']) ? $item['details'] : '');

            if (!in_array($type, ['product', 'free'], true))             return $this->fail(422, "{$pos}: tipo desconocido.");
            if ($quantity === null || $quantity < 1 || $quantity > 9999) return $this->fail(422, "{$pos}: la cantidad va de 1 a 9,999.");
            if ($this->tooLong($details, 255))                           return $this->fail(422, "{$pos}: los detalles admiten hasta 255 caracteres.");

            if ($type === 'product') {
                $productId = isset($item['product_id']) ? (int) $item['product_id'] : 0;
                $product   = $productId > 0 ? $this->qGetCatalogProduct($productId, $this->companyId(), $this->branchId()) : null;

                if (!$product) return $this->fail(422, "{$pos}: ese producto ya no está en el catálogo.");

                $line = [
                    'product_id'  => (int) $product['id'],
                    'category_id' => (int) $product['category_id'],
                    'name'        => $product['name'],
                    'price'       => round((float) $product['price'], 2),
                    'quantity'    => $quantity,
                    'details'     => $details,
                    // «Quitar promoción» en la pantalla: este renglón no entra a ninguna.
                    'promo_off'   => !empty($item['promo_off'])
                ];
            } else {
                $name  = $this->cleanText(isset($item['name']) ? $item['name'] : '');
                $price = $this->amountOf(isset($item['price']) ? $item['price'] : '', null);

                if ($name === null)                     return $this->fail(422, "{$pos}: escribe el nombre.");
                if ($this->tooLong($name, 150))         return $this->fail(422, "{$pos}: el nombre admite hasta 150 caracteres.");
                if ($price === null || $price > 999999) return $this->fail(422, "{$pos}: escribe un precio válido.");

                $line = ['product_id' => null, 'category_id' => 0, 'name' => $name, 'price' => $price, 'quantity' => $quantity, 'details' => $details, 'promo_off' => true];
            }

            $line['discount'] = null;
            $line['promo']    = null;

            if (isset($item['discount']) && $item['discount'] !== '' && $item['discount'] !== null) {
                if ($reasons === null) $reasons = $this->qDiscountReasons($this->companyId());

                $gross    = round($line['price'] * $line['quantity'], 2);
                $discount = $this->lineDiscount($item['discount'], $gross, $pos, $reasons);

                if (isset($discount['status'])) return $discount;

                $line['discount'] = $discount;
            }

            $lines[] = $line;
        }

        return $lines;
    }

    // Descuento de un renglon: {reason_id, reason, amount, percent} o la respuesta de error.
    // El monto se recalcula aqui; del navegador solo cuentan motivo, modo y valor.
    private function lineDiscount($raw, $gross, $pos, array $reasons) {
        if (!is_array($raw)) return $this->fail(422, "{$pos}: el descuento llegó mal. Recarga la página e intenta de nuevo.");

        $reasonId = isset($raw['reason_id']) ? $this->intOf($raw['reason_id']) : null;
        $mode     = isset($raw['mode']) ? (string) $raw['mode'] : '';
        $value    = isset($raw['value']) ? $this->amountOf($raw['value'], null) : null;
        $reason   = null;

        if ($reasonId === null || $reasonId <= 0)            return $this->fail(422, "{$pos}: elige el motivo del descuento.");
        if (!in_array($mode, ['percent', 'amount'], true))   return $this->fail(422, "{$pos}: el descuento va en % o en pesos.");
        if ($value === null || $value <= 0)                  return $this->fail(422, "{$pos}: el descuento tiene que ser mayor a 0.");
        if ($mode === 'percent' && $value > 100)             return $this->fail(422, "{$pos}: el descuento no puede pasar de 100 %.");

        foreach ($reasons as $row) {
            if ((int) $row['id'] === $reasonId) $reason = $row;
        }

        if (!$reason) return $this->fail(422, "{$pos}: ese motivo de descuento ya no existe.");

        $amount = $mode === 'percent' ? round($gross * $value / 100, 2) : $value;
        $cap    = round($gross * (float) $reason['max_percent'] / 100, 2);

        if ($amount <= 0)          return $this->fail(422, "{$pos}: el descuento tiene que ser mayor a \$0.");
        if ($amount > $cap + 0.005) {
            return $this->fail(422, "{$pos}: el motivo «{$reason['name']}» permite hasta " . (float) $reason['max_percent'] . ' % (' . money($cap) . ').');
        }
        if ($amount > $gross + 0.005) return $this->fail(422, "{$pos}: el descuento no puede ser mayor que el importe.");

        // Cortesía (o el motivo que pida autorización): el pase de quien autorizó, hasta el monto que autorizó.
        $auth = null;

        if ((int) $reason['requires_authorization'] === 1) {
            $auth = $this->discountPass($raw['auth'] ?? '', $reason, $amount, $pos);
            if (isset($auth['status'])) return $auth;
        }

        return [
            'reason_id' => (int) $reason['id'],
            'reason'    => $reason['name'],
            'amount'    => $amount,
            'percent'   => $gross > 0 ? round($amount / $gross * 100, 2) : 0,
            'auth'      => $auth
        ];
    }

    // [{method_id, amount, tendered, account_id}] limpio, o la respuesta 422. Sin pagos = []. account_id null = sin cuenta.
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
            $account  = is_array($item) && isset($item['account_id']) ? $this->intOf($item['account_id']) : null;

            if ($methodId === null || $methodId <= 0) return $this->fail(422, 'Elige el método de cada pago.');
            if ($amount === null || $amount <= 0)     return $this->fail(422, 'Cada pago necesita un monto mayor a $0.');

            if ($amount > self::MAX_AMOUNT || $tendered === null || $tendered > self::MAX_AMOUNT) {
                return $this->fail(422, 'Un pago no puede pasar de ' . money(self::MAX_AMOUNT) . '.');
            }

            if (isset($seen[$methodId])) return $this->fail(422, 'Usa cada método una sola vez por cobro.');

            $seen[$methodId] = true;
            $clean[]         = ['method_id' => $methodId, 'amount' => $amount, 'tendered' => $tendered, 'account_id' => $account > 0 ? $account : null];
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

        if ($reasonId === null || $reasonId <= 0)  return $this->fail(422, 'Elige el motivo del descuento.');
        if ($percent === null && $amount === null) return $this->fail(422, 'Escribe el descuento en % o en pesos.');
        if ($percent !== null && $percent > 100)   return $this->fail(422, 'El descuento no puede pasar de 100 %.');
        if ($this->tooLong($note, 255))            return $this->fail(422, 'La nota del descuento admite hasta 255 caracteres.');

        return [
            'reason_id' => $reasonId, 'percent' => $percent, 'amount' => $amount, 'note' => $note === '' ? null : $note,
            'auth'      => isset($raw['auth']) ? (string) $raw['auth'] : ''
        ];
    }

    // El descuento contra su motivo y su tope, o la respuesta de error.
    private function discountCheck($subtotal, array $discount) {
        $reason = null;

        foreach ($this->qDiscountReasons($this->companyId()) as $row) {
            if ((int) $row['id'] === $discount['reason_id']) $reason = $row;
        }

        if (!$reason) return $this->fail(422, 'Ese motivo de descuento ya no existe.');

        $amount = $discount['percent'] !== null ? round($subtotal * $discount['percent'] / 100, 2) : $discount['amount'];
        $cap    = round($subtotal * (float) $reason['max_percent'] / 100, 2);

        if ($amount <= 0) return $this->fail(422, 'El descuento tiene que ser mayor a $0.');

        if ($amount > $cap + 0.005) {
            return $this->fail(422, 'El motivo «' . $reason['name'] . '» permite hasta ' . (float) $reason['max_percent'] . ' % (' . money($cap) . ').');
        }

        $total = round($subtotal - $amount, 2);

        if ($total < 0) return $this->fail(422, 'El descuento no puede ser mayor que el total.');

        // Cortesía (o el motivo que pida autorización): el pase de quien autorizó, hasta el monto que autorizó.
        $auth = null;

        if ((int) $reason['requires_authorization'] === 1) {
            $auth = $this->discountPass($discount['auth'], $reason, $amount);
            if (isset($auth['status'])) return $auth;
        }

        $percent = $subtotal > 0 ? round($amount / $subtotal * 100, 2) : 0;
        $text    = 'Descuento de ' . money($amount) . ' (' . $percent . ' %) · Motivo: ' . $reason['name'] . '.';

        if ($auth) $text .= ' Autorizó: ' . $auth['name'] . '.';
        if ($discount['note'] !== null) $text .= ' Nota: ' . $discount['note'] . '.';

        return [
            'reason_id' => (int) $reason['id'],
            'reason'    => $reason['name'],
            'amount'    => $amount,
            'percent'   => $percent,
            'note'      => $discount['note'],
            'total'     => $total,
            'text'      => $text,
            'auth'      => $auth
        ];
    }

    // null = venta sin tarjeta. Si no: la tarjeta (activa, con tipo activo, de la empresa) o la respuesta de error.
    private function cardInput(array $in) {
        $cardId = $this->postId('card_id');

        if ($cardId <= 0) return null;

        $card = $this->qSaleCard($cardId, $this->branchId());

        if (!$card) return $this->fail(422, 'Esa tarjeta ya no está activa en esta empresa. Quítala del ticket o lee otra.');

        $owner = $card['owner_id'] !== null ? (int) $card['owner_id'] : 0;

        // Los puntos van al cliente de la venta: con dueño, la venta tiene que ser suya.
        if ($owner > 0 && $owner !== (int) $in['customer_id']) {
            $name = trim((string) $card['customer']) !== '' ? trim((string) $card['customer']) : 'su dueño';

            return $this->fail(422, "La tarjeta {$card['number']} es de {$name}. Elige a ese cliente o quita la tarjeta.");
        }

        return $card;
    }

    /*  El descuento que trae el tipo de la tarjeta, con la forma de discountCheck. null = no descuenta.
        $base: sobre cuánto se calcula. Sin promociones es el subtotal; con una que no
        se acumula, el subtotal sin sus renglones (promoCardBase). */
    private function cardDiscount($subtotal, array $card, $base = null) {
        $base   = $base === null ? $subtotal : $base;
        $amount = round($base * (float) $card['discount_percent'] / 100, 2);

        if ($amount <= 0) return null;

        $percent = $subtotal > 0 ? round($amount / $subtotal * 100, 2) : 0;
        $label   = 'Tarjeta ' . $card['type'];
        $note    = $label . ' · ' . $card['number'];
        $over    = $base + 0.005 < $subtotal ? ' sobre ' . money($base) . ' (sin los productos en promoción)' : '';

        return [
            'reason_id' => null,
            'reason'    => $label,
            'amount'    => $amount,
            'percent'   => $percent,
            'note'      => $note,
            'total'     => round($subtotal - $amount, 2),
            'text'      => 'Descuento de ' . money($amount) . ' (' . $percent . ' %)' . $over . ' · ' . $note . '.'
        ];
    }

    // -- Promociones --

    // Lo que necesita promoLive con la hora del cobro: cupón escrito, si hay cliente y lo que ese cliente ya agotó.
    private function saleContext(array $promos, $customerId) {
        $coupon = $this->couponCode($this->post('coupon'));

        return $this->promoNow() + [
            'codes'    => $coupon !== '' ? [$coupon] : [],
            'customer' => (bool) $customerId,
            'blocked'  => $this->customerBlocked($promos, $customerId)
        ];
    }

    // Promos con límite por cliente que ese cliente ya usó todas las veces. [] sin cliente.
    private function customerBlocked(array $promos, $customerId) {
        if (!$customerId) return [];

        $limited = array_values(array_filter($promos, fn ($p) => $p['max_per_customer'] !== null));

        if (!$limited) return [];

        $mine    = $this->qPromotionUses(array_map(fn ($p) => $p['id'], $limited), $customerId);
        $blocked = [];

        foreach ($limited as $p) {
            if (($mine[$p['id']] ?? 0) >= $p['max_per_customer']) $blocked[] = $p['id'];
        }

        return $blocked;
    }

    // Cada renglón con su promo (o null). Con descuento manual, línea libre o «Quitar promoción» no entra.
    private function withPromos(array $lines, array $promos, array $ctx) {
        if (!$promos) return $lines;

        $rows = array_map(fn ($l) => [
            'product_id'  => $l['product_id'],
            'category_id' => $l['category_id'],
            'price'       => $l['price'],
            'quantity'    => $l['quantity'],
            'blocked'     => $l['product_id'] === null || $l['discount'] !== null || $l['promo_off']
        ], $lines);

        $applied = $this->promoApplyLines($promos, $rows, $ctx);

        foreach ($lines as $i => $line) $lines[$i]['promo'] = $applied[$i] ?? null;

        return $lines;
    }

    // La promo por monto con la forma de discountCheck: es el descuento de la venta.
    private function orderPromoDiscount($subtotal, array $promo) {
        $note = 'Promoción ' . $promo['name'];

        return [
            'reason_id'    => null,
            'reason'       => $promo['name'],
            'amount'       => $promo['amount'],
            'percent'      => $promo['percent'],
            'note'         => mb_substr($note, 0, 255, 'UTF-8'),
            'total'        => round($subtotal - $promo['amount'], 2),
            'text'         => 'Descuento de ' . money($promo['amount']) . ' (' . $promo['percent'] . ' %) · ' . $note . '.',
            'promotion_id' => $promo['promotion_id']
        ];
    }

    /*  ¿La pantalla calculó lo mismo? Llega `promos` = {lines: {i: id}, order: id|null}.
        Si no coincide, 409 con las promociones de hoy para que la pantalla se refresque.
        null = coincide. */
    private function promoMismatch(array $lines, $orderPromo, array $promos, array $ctx) {
        $mine = ['lines' => [], 'order' => $orderPromo ? (int) $orderPromo['promotion_id'] : 0];

        foreach ($lines as $i => $line) {
            if ($line['promo']) $mine['lines'][(int) $i] = (int) $line['promo']['promotion_id'];
        }

        $sent  = $this->postedJson('promos') ?: [];
        $theirs = ['lines' => [], 'order' => isset($sent['order']) ? (int) $sent['order'] : 0];

        foreach ((array) ($sent['lines'] ?? []) as $i => $id) $theirs['lines'][(int) $i] = (int) $id;

        ksort($mine['lines']);
        ksort($theirs['lines']);

        if ($mine === $theirs) return null;

        return [
            'status'        => 409,
            'promo_code'    => 'promo_changed',
            'title'         => 'Las promociones cambiaron',
            'message'       => 'Mientras armabas la venta cambió alguna promoción (empezó, terminó o se editó). Ya se actualizó el ticket: revisa el total y cobra otra vez.',
            'promotions'    => $promos,
            'clock'         => $this->promoClock(),
            'promo_blocked' => $ctx['blocked']
        ];
    }

    // Las promos que usa la venta y tienen algún límite de usos: [id => nombre].
    private function limitedPromos(array $sale) {
        $byId = [];

        foreach ($sale['promos'] as $p) {
            if ($p['max_uses'] !== null || $p['max_per_customer'] !== null) $byId[$p['id']] = $p['name'];
        }

        $used = [];

        foreach ($sale['lines'] as $line) {
            $id = $line['promo'] ? (int) $line['promo']['promotion_id'] : 0;

            if ($id && isset($byId[$id])) $used[$id] = $byId[$id];
        }

        $order = $sale['order_promo'] ? (int) $sale['order_promo']['promotion_id'] : 0;

        if ($order && isset($byId[$order])) $used[$order] = $byId[$order];

        return $used;
    }

    // La hora del servidor para la pantalla (PromoEngine.clock): milisegundos y minutos al este de UTC.
    private function promoClock() {
        return ['epoch' => (int) round(microtime(true) * 1000), 'offset' => intdiv((int) date('Z'), 60)];
    }

    // 'buen fin' -> 'BUEN_FIN': la misma forma con que Catálogo guarda la clave (core::code).
    private function couponCode($raw) {
        $value = mb_strtoupper(trim((string) $raw), 'UTF-8');
        $value = strtr($value, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        $value = preg_replace('/\s+/', '_', $value);

        return (string) preg_replace('/[^A-Z0-9_]/', '', $value);
    }

    // Lo que baja el renglón: su descuento manual o su promoción.
    private function lineCut(array $line) {
        if ($line['discount']) return $line['discount']['amount'];

        return !empty($line['promo']) ? $line['promo']['amount'] : 0;
    }

    // Lo que hizo la tarjeta en la venta, para la bitacora.
    private function cardText(array $sale) {
        $card = $sale['card'];
        $text = 'Tarjeta ' . $card['type'] . ' · ' . $card['number'] . '.';

        if ($sale['points'] > 0) {
            $name  = $sale['in']['customer'] !== '' ? $sale['in']['customer'] : 'el cliente';
            $text .= ' Abonó ' . money($sale['points']) . " en puntos al monedero de {$name}.";
        }

        if ($sale['reward']) $text .= ' Canjeó el premio ' . $card['reward_name'] . ' (−' . money($sale['reward']['amount']) . ').';
        if ($sale['stamps'] > 0) $text .= ' Sumó ' . $sale['stamps'] . ($sale['stamps'] === 1 ? ' sello.' : ' sellos.');
        if (!empty($sale['gift'])) $text .= ' Canjeó el regalo «' . $sale['gift']['name'] . '»: ' . $this->giftItemsText($sale['gift']['items']) . ' (en $0).';

        return $text;
    }

    // -- Regalo de nivel --

    /*  El regalo de nivel que pide canjear la pantalla (gift_id): el que la
        tarjeta tiene por canjear (el más viejo, el que ofrece Vender) con sus
        productos. null = no se canjea; si no se puede, la respuesta de error. */
    private function giftInput($card) {
        $giftId = $this->postId('gift_id');

        if ($giftId <= 0) return null;
        if (!$card)       return $this->fail(422, 'El regalo es de una tarjeta: léela primero o quita el regalo.');

        $gift = $this->qCardGiftPending((int) $card['id']);

        if (!$gift || (int) $gift['id'] !== $giftId) {
            return $this->fail(409, "La tarjeta {$card['number']} ya no tiene ese regalo por canjear. Quita el regalo y cobra otra vez.");
        }

        if (!$gift['items']) return $this->fail(422, 'Ese regalo no trae productos. Revísalo en Lealtad › Mis tarjetas.');

        return $gift;
    }

    /*  Los renglones del regalo: cada producto a su precio de hoy con 100 % de
        descuento («Regalo de nivel»), sin promoción. Sale del inventario como
        cualquier venta. Si el producto ya no está en el catálogo de la sucursal,
        entra como línea libre en $0 con el nombre que tenía. */
    private function giftLines(array $gift) {
        $lines = [];
        $note  = mb_substr('Regalo: ' . trim((string) $gift['name']), 0, 255, 'UTF-8');

        foreach ($gift['items'] as $item) {
            $product = (int) $item['product_id'] > 0 ? $this->qGetCatalogProduct((int) $item['product_id'], $this->companyId(), $this->branchId()) : null;
            $qty     = max(1, (int) $item['qty']);
            $price   = $product ? round((float) $product['price'], 2) : 0.0;
            $gross   = round($price * $qty, 2);

            $lines[] = [
                'product_id'  => $product ? (int) $product['id'] : null,
                'category_id' => $product ? (int) $product['category_id'] : 0,
                'name'        => $product ? $product['name'] : trim((string) $item['name']),
                'price'       => $price,
                'quantity'    => $qty,
                'details'     => $note,
                'promo_off'   => true,
                'gift'        => true,
                'discount'    => $gross > 0 ? ['reason_id' => null, 'reason' => 'Regalo de nivel', 'amount' => $gross, 'percent' => 100] : null,
                'promo'       => null
            ];
        }

        return $lines;
    }

    // -- Sellos --

    // null = se puede canjear. Si no, la respuesta de error (antes de calcular nada).
    private function rewardFail($card) {
        if (!$card || (int) $card['stamp_goal'] <= 0) return $this->fail(422, 'Esa tarjeta no junta sellos: no hay premio que canjear.');

        if ($this->qCardStamps((int) $card['id']) < (int) $card['stamp_goal']) {
            return $this->fail(409, "La tarjeta {$card['number']} todavía no completa sus sellos: no hay premio que canjear.");
        }

        return null;
    }

    // El premio como descuento de la venta, con la forma de discountCheck: hasta su valor, sin pasar del subtotal.
    private function rewardDiscount($subtotal, array $card) {
        $amount = round(min((float) $card['reward_value'], (float) $subtotal), 2);

        if ($amount <= 0) return null;

        $percent = $subtotal > 0 ? round($amount / $subtotal * 100, 2) : 0;
        $label   = 'Premio ' . $card['reward_name'];
        $note    = $label . ' · ' . $card['type'] . ' · ' . $card['number'];

        return [
            'reason_id' => null,
            'reason'    => $label,
            'amount'    => $amount,
            'percent'   => $percent,
            'note'      => mb_substr($note, 0, 255, 'UTF-8'),
            'total'     => round($subtotal - $amount, 2),
            'text'      => 'Premio de la tarjeta: ' . money($amount) . ' (' . $percent . ' %) · ' . $note . '.'
        ];
    }

    private function saveStamp($saleId, $kind, $qty, $amount, array $sale) {
        $this->must($this->qCreateStamp([
            'values' => ['card_id', 'sale_id', 'kind', 'qty', 'amount', 'branch_id', 'user_id', 'created_at'],
            'data'   => [(int) $sale['card']['id'], $saleId, $kind, $qty, round((float) $amount, 2), $this->branchId(), $this->userId() ?: null, date('Y-m-d H:i:s')]
        ]), 'addSale ' . $kind);
    }

    /*  Si con esta venta la tarjeta completó un premio y su dueño tiene WhatsApp
        de 10 dígitos, le avisa con la plantilla 'premio' (LoyaltyNotifier). Se
        compara contra lo que tenía después de canjear y antes de sumar: un premio
        que ya estaba listo no se vuelve a avisar. null = no tocaba avisar. */
    private function rewardNotice(array $sale, array $info) {
        $card = $sale['card'];
        $goal = (int) $info['goal'];

        if ($goal <= 0 || (int) $info['earned'] <= 0 || $card['owner_id'] === null) return null;

        if (intdiv(max((int) $info['balance'], 0), $goal) <= intdiv(max((int) $info['balance'] - (int) $info['earned'], 0), $goal)) return null;

        $digits = (string) preg_replace('/\D/', '', (string) $card['customer_phone']);
        $phone  = strlen($digits) === 12 && strpos($digits, '52') === 0 ? substr($digits, 2) : $digits;

        if (strlen($phone) !== 10) return null;

        $notifier = $this->loyaltyNotifier();

        if (!$notifier) return null;

        try {
            return $notifier->rewardReady($card, $phone);
        } catch (Throwable $e) {
            $this->writeToLog('[ PREMIO WHATSAPP ] :: ' . $e->getMessage());

            return ['status' => 'failed', 'detail' => 'No se pudo mandar.'];
        }
    }

    /*  Si con esta venta la tarjeta ya alcanza un nivel más alto, sube y avisa
        (LoyaltyNotifier). null = no cambió, Niveles apagado o no está en el servidor. */
    private function levelNotice($cardId) {
        $notifier = $this->loyaltyNotifier();

        if (!$notifier || !method_exists($notifier, 'levelUp')) return null;

        try {
            return $notifier->levelUp($cardId);
        } catch (Throwable $e) {
            $this->writeToLog('[ NIVEL ] :: ' . $e->getMessage());

            return null;
        }
    }

    // El que manda el aviso (mdl-lealtad-whatsapp.php). null si el WhatsApp no está en el servidor.
    protected function loyaltyNotifier() {
        return class_exists('LoyaltyNotifier') ? new LoyaltyNotifier() : null;
    }

    // Los sellos de la tarjeta despues de la venta. null = la tarjeta no junta sellos.
    private function stampsInfo(array $sale) {
        $card = $sale['card'];

        if (!$card || (int) $card['stamp_goal'] <= 0) return null;

        $goal = (int) $card['stamp_goal'];
        $have = max($this->qCardStamps((int) $card['id']), 0);

        // type, color, look (el diseño del tipo), icon y prize: para dibujar la tarjeta chica en «Venta cobrada» (el sello que cae).
        return [
            'earned'  => (int) $sale['stamps'],
            'balance' => $have,
            'goal'    => $goal,
            'rewards' => intdiv($have, $goal),
            'reward'  => $sale['reward'] ? ['name' => (string) $card['reward_name'], 'amount' => $sale['reward']['amount']] : null,
            'type'    => (string) $card['type'],
            'color'   => preg_match('/^#[0-9A-F]{6}$/i', (string) ($card['color'] ?? '')) ? strtoupper($card['color']) : '',
            'look'    => $this->loyaltyLook($card),
            'icon'    => (string) $card['stamp_icon'],
            'prize'   => (string) $card['reward_name']
        ];
    }

    // Pagos contra los metodos de la base y lo que se cobra. Devuelve los renglones o la respuesta de error.
    private function paymentRows(array $payments, $due) {
        if (!$payments) return [];

        $methods = [];

        foreach ($this->qPaymentMethods($this->branchId()) as $method) {
            $methods[(int) $method['id']] = $method;
        }

        // El monedero va aparte: qPaymentMethods no lo trae.
        $purse = $this->qWalletMethod($this->branchId());

        if ($purse) $methods[(int) $purse['id']] = $purse;

        // Las cuentas que ve la sucursal (de la empresa y suyas), con sus formas: tarjeta y transferencia entran a una de ellas.
        $accounts = [];
        $covered  = [];   // forma de pago (id) => tiene al menos una cuenta en la sucursal

        foreach ($this->qBankAccounts($this->companyId(), $this->branchId()) as $a) {
            $accounts[(int) $a['id']] = $a + ['method_ids' => $this->bankAccountView($a)['methods']];

            foreach ($accounts[(int) $a['id']]['method_ids'] as $methodId) $covered[(int) $methodId] = true;
        }

        $rows = [];
        $sum  = 0;

        foreach ($payments as $payment) {
            if (!isset($methods[$payment['method_id']])) return $this->fail(422, 'Uno de los métodos de pago ya no está disponible.');

            $method  = $methods[$payment['method_id']];
            $cash    = (int) $method['is_cash'] === 1;
            // Sin ninguna cuenta dada de alta para esa forma, el pago va sin cuenta.
            $needs   = $this->needsAccount($method) && isset($covered[(int) $payment['method_id']]);
            $account = $needs && isset($accounts[$payment['account_id']]) ? $accounts[$payment['account_id']] : null;

            // La cuenta tiene que ser de esa forma de pago (Catálogo › Cuentas bancarias).
            if ($account && !in_array((int) $payment['method_id'], $account['method_ids'], true)) $account = null;

            if ($needs && !$account) return $this->fail(422, "Elige a qué cuenta entra el pago con {$method['name']}.");

            if ($cash && $payment['tendered'] + 0.005 < $payment['amount']) {
                return $this->fail(422, 'Lo recibido en efectivo (' . money($payment['tendered']) . ') no alcanza para ' . money($payment['amount']) . '.');
            }

            $tendered = $cash ? $payment['tendered'] : $payment['amount'];
            $sum     += $payment['amount'];

            $rows[] = [
                'method_id'  => $payment['method_id'],
                'method'     => $method['name'],
                'cash'       => $cash,
                'wallet'     => $this->isWalletCode($method['code']),
                'amount'     => $payment['amount'],
                'tendered'   => $tendered,
                'change'     => round($tendered - $payment['amount'], 2),
                'account_id' => $account ? (int) $account['id'] : null,
                'account'    => $account ? $this->bankAccountLabel($account) : ''
            ];
        }

        if (round($sum, 2) > $due + 0.005) {
            return $this->fail(422, 'Estás cobrando ' . money($sum) . ' y la venta es de ' . money($due) . '.');
        }

        return $rows;
    }

    // -- Credito y monedero --

    /*  El monedero y el credito del cliente contra lo que pide la venta.
        $account llega bloqueado (qCreditCustomer con $lock). null = alcanza.
        $undo (editSale › reopenUndo): lo que la venta de antes debía a crédito
        ya no cuenta y lo que pagó con monedero regresa, si es de este cliente. */
    private function accountCheck($account, array $sale, $undo = null) {
        $isLocal = $account && (int) $account['company_id'] === $this->companyId() && (int) $account['active'] === 1;

        if (!$isLocal) return $this->fail(422, 'Ese cliente no está disponible en esta empresa.');

        $id    = (int) $account['id'];
        $back  = $undo && (int) $undo['debt_customer'] === $id ? (float) $undo['debt'] : 0;
        $purse = $undo && (int) $undo['customer_id'] === $id ? (float) $undo['purse'] : 0;
        $name  = trim($account['name']) !== '' ? trim($account['name']) : 'el cliente';
        $debt  = $sale['credit'] > 0 ? max(round($this->qCreditDebt($id) - $back, 2), 0) : 0;
        $brief = $this->creditBrief($account, $debt);

        $brief['wallet'] = round($brief['wallet'] + $purse, 2);

        if ($sale['wallet'] > $brief['wallet'] + 0.005) {
            return $this->fail(422, "El monedero de {$name} solo tiene " . money($brief['wallet']) . '.');
        }

        if ($sale['credit'] <= 0) return null;

        if (!$brief['enabled']) return $this->fail(422, "{$name} no puede comprar a crédito. Enciéndelo en su ficha de Clientes.");

        if (!$brief['unlimited'] && $sale['credit'] > $brief['available'] + 0.005) {
            return $this->fail(422, "El crédito disponible de {$name} es " . money($brief['available']) . ' y faltan ' . money($sale['credit']) . '.');
        }

        return null;
    }

    // -- Saldo: credito o apartado (plan-ventas-saldo.html) --

    /*  Como queda lo que no se pago. Llega balance = credit | layaway. Las
        pantallas de antes mandan credit = 1 sin balance, o pending: es credito.
        Devuelve {mode, pickup_date, due_date, percent, minimum} o la respuesta
        de error. mode '' = se pago todo (o no hay saldo que dejar). */
    private function balanceInput($rest, $paid, $due, array $in) {
        $mode = $this->post('balance');

        if ($mode === 'pending' || ($mode === '' && $this->post('credit') === '1')) $mode = 'credit';

        $none = ['mode' => '', 'pickup_date' => null, 'due_date' => null, 'percent' => 0.0, 'minimum' => 0.0];
        $what = ['credit' => 'vender a crédito', 'layaway' => 'apartar'];

        if ($mode !== '' && !isset($what[$mode])) return $this->fail(422, 'La forma de dejar el saldo no es válida.');
        if ($rest <= 0)                           return $none;
        if ($mode === '')                         return $this->fail(422, 'Faltan ' . money($rest) . ' por cobrar.');
        if (!$in['customer_id'])                  return $this->fail(422, "Elige un cliente para {$what[$mode]}.");

        $out   = ['mode' => $mode] + $none;
        $today = date('Y-m-d');

        if ($mode === 'layaway') {
            $percent = $this->qLayawayMinPercent($this->branchId());
            $minimum = $this->layawayMinimum($due, $percent);
            $pickup  = $this->postDate('pickup_date', null);

            if ($paid + 0.005 < $minimum) {
                return $this->fail(422, 'El anticipo mínimo es ' . money($minimum) . ' (' . (float) $percent . ' % del total). Faltan ' . money(round($minimum - $paid, 2)) . '.');
            }

            if ($pickup === null)  return $this->fail(422, 'Elige hasta qué día se aparta.');
            if ($pickup < $today)  return $this->fail(422, 'La fecha para recoger no puede ser de un día pasado.');
            if ($pickup > date('Y-m-d', strtotime('+1 year'))) return $this->fail(422, 'Un apartado dura a lo más un año.');

            $out['percent']     = $percent;
            $out['minimum']     = $minimum;
            $out['pickup_date'] = $pickup;
        }

        if ($mode === 'credit') {
            $fail = $this->needSales(self::SELL_CREDIT);
            if ($fail) return $fail;

            // La fecha de pago es opcional (D5): vacía = sin fecha.
            if ($this->post('due_date') !== '') {
                $date = $this->postDate('due_date', null);

                if ($date === null)  return $this->fail(422, 'La fecha de pago no es válida.');
                if ($date < $today)  return $this->fail(422, 'La fecha de pago no puede ser de un día pasado.');

                $out['due_date'] = $date;
            }
        }

        return $out;
    }

    // Lo que la pantalla y el ticket necesitan del apartado. null = cobrada o a crédito.
    private function balanceBrief(array $sale) {
        $b = $sale['balance'];

        if ($b['mode'] !== 'layaway' || $sale['rest'] <= 0) return null;

        return ['mode' => $b['mode'], 'rest' => $sale['rest'], 'date' => $b['pickup_date']];
    }

    private function balanceMessage($id, array $sale) {
        switch ($sale['balance']['mode']) {
            case 'credit':  return "Venta V{$id} registrada: " . money($sale['credit']) . ' a crédito.';
            case 'layaway': return "Venta V{$id} apartada: resta " . money($sale['rest']) . '.';
        }

        return "Venta V{$id} cobrada.";
    }

    // La línea de la bitácora del apartado o del crédito.
    private function balanceLogText(array $sale) {
        $b    = $sale['balance'];
        $name = $sale['in']['customer'] !== '' ? $sale['in']['customer'] : 'el cliente';
        $day  = fn ($d) => date('d/m/Y', strtotime($d));

        if ($b['mode'] === 'layaway') {
            return 'Anticipo ' . money(round($sale['due'] - $sale['rest'], 2)) . ' (mínimo ' . (float) $b['percent'] . ' %). Resta ' . money($sale['rest'])
                 . '. Recoger antes del ' . $day($b['pickup_date']) . '. Sale del almacén al entregarse.';
        }

        return money($sale['rest']) . " a la cuenta de {$name}. Lo dejó " . $this->userName() . '.'
             . ($b['due_date'] ? ' Fecha de pago: ' . $day($b['due_date']) . '.' : '');
    }

    // Monedero y credito de un cliente, como los espera la pantalla.
    private function accountOf($customerId) {
        return $this->accountView($this->creditBrief($this->qCreditCustomer($customerId), $this->qCreditDebt($customerId)));
    }

    // De creditBrief (null = cliente nuevo): credit_on = puede comprar a crédito, credit_open = sin tope, credit = lo que le queda si tiene tope.
    private function accountView($brief) {
        return [
            'wallet'      => $brief ? $brief['wallet'] : 0,
            'credit'      => $brief ? $brief['available'] : 0,
            'credit_on'   => $brief && $brief['enabled'] ? 1 : 0,
            'credit_open' => $brief && $brief['unlimited'] ? 1 : 0
        ];
    }

    // -- Complements --

    // null si puede; si no, la respuesta 403 con la frase completa.
    private function needSales($action) {
        if (Permission::can(self::SALES, $action)) return null;

        $what = [
            'show'   => 'ver ventas',
            'create' => 'cobrar ventas',
            self::AUTH_DISCOUNT => 'autorizar descuentos',
            self::SELL_CREDIT   => 'vender a crédito',
            'print'  => 'imprimir tickets'
        ];

        $text = isset($what[$action]) ? $what[$action] : 'hacer esto';

        return ['status' => 403, 'message' => "Tu rol no tiene permiso para {$text} en esta sucursal.", 'row' => []];
    }

    private function userName() {
        return isset($_SESSION['user']) ? trim((string) $_SESSION['user']) : '';
    }

    private function customerLabel($name, $phone) {
        $name = trim((string) $name) !== '' ? trim($name) : 'Sin nombre';

        return trim((string) $phone) !== '' ? $name . ' · ' . trim($phone) : $name;
    }

    private function cleanText($value) {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }

    private function linesTotal(array $lines) {
        $total = 0;

        // Neto: el descuento o la promoción de cada renglon ya va restado.
        foreach ($lines as $line) {
            $total += $line['price'] * $line['quantity'] - $this->lineCut($line);
        }

        return round($total, 2);
    }

    private function productsText($count) {
        return $count === 1 ? '1 producto' : "{$count} productos";
    }

    private function paymentsText(array $rows) {
        $parts = [];

        foreach ($rows as $row) {
            $text = $row['method'] . ' ' . money($row['amount']);

            if ($row['account'] !== '') $text .= ' → ' . $row['account'];

            if ($row['cash'] && $row['change'] > 0) {
                $text .= ' (recibió ' . money($row['tendered']) . ', cambio ' . money($row['change']) . ')';
            }

            $parts[] = $text;
        }

        return implode(' + ', $parts) . '.';
    }
}

Permission::dispatch(new ctrl(), ctrl::SALES);
