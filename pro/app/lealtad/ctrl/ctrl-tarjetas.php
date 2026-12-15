<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

// La base (empresa, sucursal, respuestas) y el modelo son los de Pedidos: Vender e Historial usan el mismo trait.
require_once __DIR__ . '/../../order/ctrl/core-order.php';
require_once __DIR__ . '/../../order/mdl/mdl-lealtad.php';

// Tarjeta digital por WhatsApp: el chat y la plantilla de Meta de Ventas › WhatsApp (los mismos de los recordatorios).
require_once __DIR__ . '/../../order/mdl/mdl-whatsapp-agente.php';
require_once __DIR__ . '/../../order/mdl/mdl-whatsapp-recordatorios.php';
require_once __DIR__ . '/../../../core/helpers/_WhatsAppMeta.php';
require_once __DIR__ . '/../../../core/helpers/_GoogleWallet.php';
require_once __DIR__ . '/../../order/mdl/mdl-lealtad-programa.php';
require_once __DIR__ . '/../../order/mdl/mdl-lealtad-whatsapp.php';
require_once __DIR__ . '/../../order/mdl/mdl-lealtad-cumple.php';
require_once __DIR__ . '/../../order/mdl/mdl-lealtad-regreso.php';
require_once __DIR__ . '/../../order/mdl/mdl-lealtad-niveles.php';

/*  Lealtad › Tarjetas (antes Ventas › Puntos, V4 del plan de Ventas):
    tipos de tarjeta y tarjetas.

    Reglas que no se ven en el codigo de un vistazo:
      - La seccion sigue siendo pos-puntos (los codes no cambian) y hoy solo la
        tiene el Dueño (show, create, update). No hay permiso 'delete':
        activar o desactivar pide 'update'.
      - La seccion es del modulo lealtad: la abre solo la empresa que tenga
        Lealtad en su plan (Plan::allows mira el modulo de la seccion).
      - No se borra: se desactiva. Una tarjeta inactiva, o con su tipo inactivo,
        deja de leerse en «Vender»; las ventas que ya la usaron siguen igual.
      - Tarjetas y tipos son de toda la empresa (como los clientes): se ven y
        se usan en cualquier sucursal. branch_id solo dice donde se dieron de alta.
      - El numero es la llave: mayusculas, sin espacios, unico en la empresa
        (cuentan tambien las inactivas, asi reactivar nunca choca).
      - El tipo da UN beneficio: descuento, puntos, sellos o niveles (typeFields
        rechaza dos). Un tipo guardado antes de esta regla puede traer descuento
        y puntos: se sigue leyendo, y al editarlo hay que dejarle uno.
      - Niveles VIP: el tipo trae su escalera (card_level, de 2 a MAX_LEVELS
        niveles; el primero en 0 compras = al darse de alta, o con las que pida:
        antes la tarjeta queda sin nivel y no da nada). Cada nivel tiene nombre, color y da
        UNA cosa: descuento, puntos o un regalo (gift_name y sus productos en
        card_level_gift; 1 = cortesia, varios = kit). El regalo se gana al
        llegar a ese nivel y se canjea en Vender (LoyaltyCards::loyaltyGrantGift).
        Al guardar el tipo, sus niveles se guardan por id (los que ya no vienen
        se apagan) y sus tarjetas se acomodan (LoyaltyLevels::loyaltyPlaceType).
        El color del tipo es el de su primer nivel.
      - Sellos (docs/plan-sellos.html): 1 sello por cada stamp_amount pagados;
        con stamp_goal sellos, el premio reward_name descuenta hasta
        reward_value. Se ganan y se canjean en Vender (etapas S2 y S3).
      - El tipo guarda el color con que se dibuja la tarjeta (card_type.color,
        #RRGGBB). Sin color va en celeste claro (CARD_COLOR).
      - La tarjeta no guarda saldo: los puntos caen en el monedero del cliente
        (customer.wallet).
      - Leer la tarjeta al vender NO pasa por aqui: lo hace ctrl-ventas con el
        permiso de vender. Esta pagina es solo para administrarlas.
      - La BD no tiene bitacora de tarjetas: una edicion no deja rastro.
      - El resumen (getSummary), la galeria de tipos (lsCardTypes) y la ficha
        (getCardDetail) solo leen. Cuentan ventas vivas (pendientes o pagadas)
        de toda la empresa; «el mes» es el de hoy, por fecha de la venta.
      - Tarjeta digital: el enlace tarjeta.php?t=<card.token> abre la tarjeta en
        el telefono del cliente, sin sesion, con un QR que lleva el NUMERO (lo
        mismo que escribe el lector en Vender). getCardLink lo crea la primera
        vez (pide 'update'); despues verlo pide 'show'. newCardLink pone otro
        token y el enlace anterior deja de abrir.
      - Tarjeta digital por WhatsApp: sale como plantilla de Meta ('tarjeta')
        por el numero de la empresa (wa_agent), como los recordatorios de
        saldo: queda en la conversacion del cliente en Ventas › WhatsApp y no
        le llega a quien escribio BAJA. Sin wa_agent no sale nada; sin
        WHATSAPP_META_TOKEN es simulada (no sale a la red). Sale al dar de alta
        una tarjeta con cliente (si se deja marcado) o con «Mandar desde el
        WhatsApp de la tienda» (sendCardWhatsApp, pide 'update'). No mira el
        horario del agente: lo dispara una persona en el mostrador.
      - Programa (docs/plan-crecimiento.html): ajustes por EMPRESA
        (loyalty_setting). Registro solo: un QR por SUCURSAL (loyalty_signup)
        abre registro.php, donde el cliente se da de alta y recibe la tarjeta
        de bienvenida. El enlace se crea la primera vez que lo pide alguien con
        'update'; newSignupLink lo cambia y el cartel impreso deja de servir.
      - Cumpleaños (mdl-lealtad-cumple.php): felicitacion por WhatsApp y regalo
        (sellos o dinero al monedero) el dia de su cumpleaños, una vez al año y
        solo a quien acepto mensajes. Sale sola con la tarea de cada hora
        (ctrl/cron-lealtad.php); «Felicitar a los de hoy» (sendBirthdays, pide
        'update') la adelanta.
      - Te extrañamos (mdl-lealtad-regreso.php): a quien lleva winback_days dias
        sin comprar, con su motivo para volver; una vez cada winback_days dias y
        con tope diario. Igual: la tarea de cada hora, o «Mandar los de hoy» (sendWinbacks).
      - Niveles (mdl-lealtad-niveles.php): cada tipo con niveles tiene su
        escalera y la tarjeta sube dentro de su tipo. Sube al cobrar (Vender,
        por LoyaltyNotifier); la revision del mes (la tarea de cada hora, desde
        el dia 1, o «Revisar niveles» con applyLevels) acomoda a todas. Un tipo
        de sellos no tiene niveles.
      - El Programa es su propia seccion (lealtad-programa, programa.php). Sus
        opc siguen aqui; ctrl-programa.php hereda esta clase, deja pasar solo
        las suyas y cambia PAGE: con eso init, needPoints y programReply
        miran el permiso de Programa y no el de Tarjetas.
      - Igual Clientes (lealtad-clientes, clientes.php, desde el 13/12/2026):
        la lista de tarjetas, su ficha y la tarjeta digital; ctrl-clientes.php
        la hereda. La pagina de esta seccion (pos-puntos) se llama «Mis
        tarjetas» y solo enseña los tipos.
      - Igual Tipos de tarjeta (lealtad-tipos, tipos.php, 13/12/2026): los
        moldes (card_template) con que nace una tarjeta en «Nueva tarjeta».
        En pantalla, card_type es «la tarjeta» (Vip Club) y card_template es
        «el tipo» (Empleados, Cliente VIP). Su alta, cambio, estado y borrado
        son protected aqui: solo ctrl-tipos.php los despacha. */
class ctrl extends core {

    use LoyaltyCards, WhatsAppInbox, WhatsAppAgentFlow, WhatsAppReminders, LoyaltyWhatsApp, LoyaltyProgram, LoyaltyBirthday, LoyaltyWinback, LoyaltyLevels;

    const POINTS     = 'pos-puntos';
    const TEMPLATES  = 'lealtad-tipos'; // Lealtad › Tipos de tarjeta (ctrl-tipos.php)
    const PAGE       = 'pos-puntos'; // la sección que pide permiso (ctrl-programa.php la cambia; se lee con static::). No es core::SECTION (Pedidos).
    const MAX_NUMBER = 40;
    const MAX_HOLDER = 150;
    const MAX_NAME   = 80;
    const CARD_COLOR = '#BAE6FD';
    const MOVES      = 10;
    const MIN_GOAL   = 2;        // sellos para el premio
    const MAX_GOAL   = 20;
    const MAX_MONEY  = 100000;   // $ por sello y valor del premio
    const MAX_GIFT   = 10000;    // $ de regalo de cumpleaños al monedero
    const BDAY_BACK  = 7;        // la lista de cumpleaños: dias atras
    const BDAY_AHEAD = 30;       // y dias adelante
    const BDAY_RUN   = 200;      // felicitaciones por clic
    const WB_RUN     = 100;      // «te extrañamos» por clic (además del tope diario)
    const WB_LIST    = 300;      // renglones de la lista de te extrañamos
    const LEVEL_RUN  = 100;      // cambios de nivel por clic (cada aviso tarda)
    const MAX_SALES  = 9999;     // compras o visitas para llegar a un nivel
    const MAX_SPEND  = 9999999;  // pesos para llegar a un nivel (si sube por lo que gasta)
    const MAX_BATCH  = 500;      // tarjetas por lote de imprenta
    const METRICS    = ['sales', 'visits', 'spend']; // con qué sube de nivel (card_type.level_metric)
    const MIN_LEVELS = 2;        // niveles de la escalera de un tipo
    const MAX_LEVELS = 8;
    const GIFT_LINES = 10;       // productos distintos en un regalo de nivel
    const GIFT_QTY   = 20;       // piezas de un mismo producto en el regalo
    const IMAGE_MAX  = 2097152;  // 2 MB por imagen del diseño (fondo, logo o encabezado); el asistente ya las achica
    const IMAGE_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    // -- Arranque --

    // Sin turno, dia ni permisos de Pedidos: esta pagina no carga el detalle, el turno ni el cobro.
    public function init() {
        $scope = $this->scope();

        return [
            'status'    => 200,
            'scope'     => ['company' => $scope['company'], 'branch' => $scope['branch']],
            'points'    => Permission::actions(static::PAGE),
            // Mis tarjetas lleva a Clientes («Ver clientes» de cada tipo) solo si el rol puede abrirla; Clientes manda a crear un tipo solo si puede.
            'clients'   => Permission::actions('lealtad-clientes'),
            'types'     => Permission::actions(self::POINTS),
            // «Nueva tarjeta» lleva a Tipos de tarjeta (administrar los tipos) solo si el rol puede abrirla.
            'templates' => Permission::actions(self::TEMPLATES),
            'cardColor' => self::CARD_COLOR,
            'whatsapp'  => $this->loyaltyWaState()
        ];
    }

    // -- Resumen --

    /*  Las cifras de arriba de la pagina. Ventas, descuento y puntos son del mes;
        tarjetas y monederos, de hoy. value ya va con formato. */
    public function getSummary() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $branchId        = $this->branchId();
            list($from, $to) = $this->monthRange();

            $cards   = $this->qLoyaltyCardCount($branchId);
            $sales   = $this->qLoyaltySales($branchId, $from, $to);
            $wallet  = $this->qLoyaltyWallet($branchId);
            $owned   = (int) $cards['owned'];
            $holders = (int) $wallet['holders'];

            // Sellos: solo si la empresa tiene algún tipo de sellos. El premio ya cuenta en «Descuento dado».
            $stamps  = null;

            if ($this->qLoyaltyHasStamps($branchId)) {
                $s       = $this->qLoyaltyStamps($branchId, $from, $to);
                $rewards = (int) $s['rewards'];
                $stamps  = [
                    'label' => 'Sellos dados',
                    'value' => (string) (int) $s['given'],
                    'hint'  => $rewards > 0 ? $this->countText($rewards, 'premio canjeado', 'premios canjeados') . ' · ' . money($s['saved']) : 'Ningún premio canjeado',
                    'icon'  => 'stamp',
                    'tone'  => 'indigo'
                ];
            }

            return [
                'status' => 200,
                'note'   => ucfirst($this->monthLabel()) . ' · todas las sucursales de la empresa',
                'tiles'  => array_values(array_filter([
                    [
                        'label' => 'Tarjetas activas',
                        'value' => (string) (int) $cards['cards'],
                        'hint'  => $owned > 0 ? "{$owned} con cliente" : 'Ninguna con cliente',
                        'icon'  => 'credit-card',
                        'tone'  => 'blue'
                    ],
                    [
                        'label' => 'Ventas con tarjeta',
                        'value' => (string) (int) $sales['sales'],
                        'hint'  => 'Suman ' . money($sales['sold']) . ' en el mes',
                        'icon'  => 'receipt',
                        'tone'  => 'teal'
                    ],
                    [
                        'label' => 'Descuento dado',
                        'value' => money($sales['discount']),
                        'hint'  => 'Lo que ahorraron los clientes',
                        'icon'  => 'badge-percent',
                        'tone'  => 'orange'
                    ],
                    [
                        'label' => 'Puntos abonados',
                        'value' => money($sales['points']),
                        'hint'  => 'Al monedero de los clientes',
                        'icon'  => 'star',
                        'tone'  => 'purple'
                    ],
                    $stamps,
                    [
                        'label' => 'Saldo en monederos',
                        'value' => money($wallet['wallet']),
                        'hint'  => $holders > 0 ? 'Hoy, ' . $this->countText($holders, 'cliente con saldo', 'clientes con saldo') : 'Hoy, ningún cliente con saldo',
                        'icon'  => 'wallet',
                        'tone'  => 'green'
                    ]
                ]))
            ];
        }, 'No se pudo cargar el resumen de tarjetas.');
    }

    // -- Tarjetas: lista --

    public function lsCards() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        $active = $this->statusFilter();
        $typeId = $this->typeFilter();

        return $this->attempt(function () use ($active, $typeId) {
            $canEdit = Permission::can(static::PAGE, 'update');
            $types   = $this->qCardTypes($this->branchId());
            $rows    = [];

            foreach ($this->qCards($this->branchId(), $active, $typeId) as $card) {
                $rows[] = $this->cardRow($card, $canEdit);
            }

            return [
                'status'     => 200,
                'row'        => $rows,
                'count'      => count($rows),
                'types'      => count(array_filter($types, fn ($t) => (int) $t['active'] === 1)),
                'typeFilter' => $this->typeFilterOptions($types),
                'branch'     => $this->scope()['branch']
            ];
        }, 'No se pudo cargar la lista de tarjetas.');
    }

    // Una fila de la tabla. Las claves son los encabezados; Cliente, Tarjeta y Tipo van primero (el buscador lee esas 3).
    private function cardRow($c, $canEdit) {
        $id     = (int) $c['id'];
        $active = (int) $c['active'] === 1;

        return [
            'id'        => $id,
            'Cliente'   => $this->cellOwner($c),
            'Tarjeta'   => $this->cellCard($c['number'], $c['holder']),
            'Tipo'      => $this->cellType($c['type'], (int) $c['type_active'] === 1, $c['type_color']),
            'Beneficio' => $this->cellBenefit($c),
            'Ventas'    => $this->cellSales((int) $c['sales'], $c['last_sale']),
            'Monedero'  => $this->cellWallet($c),
            'Estado'    => $this->activePill($active, 'Activa', 'Inactiva'),
            'a'         => $this->cardActions($id, $active, $canEdit)
        ];
    }

    // -- Tarjetas: ficha --

    // Solo lectura: la tarjeta, su cliente, lo que lleva comprado y sus ultimas compras.
    public function getCardDetail() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $card = $id > 0 ? $this->qCard($id, $this->branchId()) : null;

            if (!$card) return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');

            $type   = $this->qCardType((int) $card['card_type_id'], $this->branchId());
            $totals = $this->qCardTotals($id);
            $wallet = $card['owner_id'] !== null ? $this->qCardWallet((int) $card['owner_id']) : null;
            $moves  = $this->qCardMoves($id, self::MOVES);
            $count  = (int) $totals['sales'];
            $shown  = count($moves);
            $goal   = (int) $card['stamp_goal'];
            $have   = $goal > 0 ? max($this->qCardStamps($id), 0) : 0;
            $stamps = $goal > 0 ? ['have' => $have, 'goal' => $goal] + $this->qCardStampTotals($id) : null;

            return [
                'status'   => 200,
                'birthday' => $card['owner_id'] !== null ? $this->detailBirthday((int) $card['owner_id']) : null,
                'level'    => $this->detailLevel($card),
                'gifts'    => $this->detailGifts($id),
                'card'     => $this->detailCard($card, $type) + ['stamps' => $have],
                'totals'   => $this->detailTotals($totals, $wallet, $stamps),
                'moves'    => array_map(fn ($m) => $this->moveRow($m), $moves),
                'moreText' => $count > $shown ? "Se muestran las {$shown} más recientes de {$count}." : ''
            ];
        }, 'No se pudo abrir la tarjeta.');
    }

    // -- Tarjetas: una --

    // Con id 0 solo devuelve las opciones del formulario (alta).
    public function getCard() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $card = $id > 0 ? $this->qCard($id, $this->branchId()) : null;

            if ($id > 0 && !$card) return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');

            return [
                'status'    => 200,
                'row'       => $card ? $this->cardFormRow($card) : null,
                'types'     => $this->typeOptions($card ? (int) $card['card_type_id'] : 0),
                'customers' => $this->customerOptions($card ? (int) $card['customer_id'] : 0)
            ];
        }, 'No se pudo abrir la tarjeta.');
    }

    public function addCard() {
        $fail = $this->needPoints('create') ?: $this->needBranch();
        if ($fail) return $fail;

        list($fail, $number, $holder, $typeId, $customerId) = $this->cardFields();
        if ($fail) return $fail;

        $sendWa = $this->post('send_wa') === '1';

        return $this->attempt(function () use ($number, $holder, $typeId, $customerId, $sendWa) {
            $saved = $this->transaction(function () use ($number, $holder, $typeId, $customerId) {
                $fail = $this->linksFail($typeId, $customerId, null);
                if ($fail) return $fail;

                $taken = $this->qCardNumberTaken($this->branchId(), $number, 0);

                if ($taken) return $this->fail(409, $this->takenText($taken));

                $this->must($this->qCreateCard([
                    'values' => ['number', 'holder', 'branch_id', 'card_type_id', 'customer_id', 'active'],
                    'data'   => [$number, $holder, $this->branchId(), $typeId, $customerId, 1]
                ]), 'addCard');

                $id = $this->qLastInsertId();
                if ($id <= 0) throw new RuntimeException('addCard: sin id');

                // Si su tipo tiene niveles, nace en el que le tocan las compras de su cliente; si ese da regalo, lo gana desde ya.
                $gift = $this->loyaltyPlaceCard($this->branchId(), $id);

                return $this->ok($gift > 0 ? 'Tarjeta agregada. Ganó el regalo de su nivel: se canjea en Vender.' : 'Tarjeta agregada.', ['id' => $id]);
            });

            // La tarjeta ya quedó guardada: el WhatsApp va aparte y, si falla, solo se avisa.
            if ($sendWa && (int) ($saved['status'] ?? 0) === 200) $saved['wa'] = $this->cardWaAfterAdd((int) $saved['id']);

            return $saved;
        }, 'No se pudo guardar la tarjeta.');
    }

    public function editCard() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        list($fail, $number, $holder, $typeId, $customerId) = $this->cardFields();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id, $number, $holder, $typeId, $customerId) {
            return $this->transaction(function () use ($id, $number, $holder, $typeId, $customerId) {
                $card = $this->qCard($id, $this->branchId());

                if (!$card) return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');

                $fail = $this->linksFail($typeId, $customerId, $card);
                if ($fail) return $fail;

                $taken = $this->qCardNumberTaken($this->branchId(), $number, $id);

                if ($taken) return $this->fail(409, $this->takenText($taken));

                $this->qLockCard($id);

                $this->must($this->qUpdateCard([
                    'values' => ['number', 'holder', 'card_type_id', 'customer_id', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$number, $holder, $typeId, $customerId, $id]
                ]), 'editCard');

                // Cambió de tipo: queda en el nivel que le toca del nuevo (o sin nivel); si ese da un regalo que no había ganado, lo gana.
                $gift = (int) $card['card_type_id'] !== $typeId ? $this->loyaltyPlaceCard($this->branchId(), $id) : 0;

                return $this->ok($gift > 0 ? 'Tarjeta actualizada. Ganó el regalo de su nivel: se canjea en Vender.' : 'Tarjeta actualizada.', ['id' => $id]);
            });
        }, 'No se pudo guardar la tarjeta.');
    }

    // Activa o desactiva. No borra: las ventas que la usaron se quedan.
    public function statusCard() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id     = $this->postId();
        $active = $this->post('active') === '1' ? 1 : 0;

        return $this->attempt(function () use ($id, $active) {
            return $this->transaction(function () use ($id, $active) {
                $card = $this->qCard($id, $this->branchId());

                if (!$card) return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');

                if ((int) $card['active'] === $active) {
                    return $this->ok($active === 1 ? 'La tarjeta ya estaba activa.' : 'La tarjeta ya estaba inactiva.', ['id' => $id]);
                }

                $this->must($this->qUpdateCard([
                    'values' => ['active', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$active, $id]
                ]), 'statusCard');

                if ($active === 1 && (int) $card['type_active'] !== 1) {
                    return $this->ok('Tarjeta reactivada. Su tipo sigue inactivo: no se leerá en Vender hasta activarlo.', ['id' => $id]);
                }

                return $this->ok($active === 1 ? 'Tarjeta reactivada.' : 'Tarjeta desactivada.', ['id' => $id]);
            });
        }, 'No se pudo cambiar el estado de la tarjeta.');
    }

    // -- Tarjetas: cliente nuevo --

    /*  «Dar de alta cliente» de la lista de tarjetas: el mismo cliente de Pedidos ›
        Clientes (nombre, telefono de 10 digitos unico entre los activos de la
        empresa, correo opcional), sin credito. Pide 'create' de Tarjetas. */
    public function addCustomer() {
        $fail = $this->needPoints('create') ?: $this->needBranch();
        if ($fail) return $fail;

        $name  = trim((string) preg_replace('/\s+/u', ' ', $this->post('name')));
        $phone = preg_replace('/\D/', '', $this->post('phone'));
        $email = trim((string) $this->post('email'));

        if ($name === '')               return $this->fail(422, 'Escribe el nombre del cliente.');
        if ($this->tooLong($name, 120)) return $this->fail(422, 'El nombre admite hasta 120 caracteres.');
        if (strlen($phone) !== 10)      return $this->fail(422, 'El teléfono debe tener 10 dígitos.');

        if ($email !== '') {
            if ($this->tooLong($email, 120))                return $this->fail(422, 'El correo admite hasta 120 caracteres.');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return $this->fail(422, 'El correo no tiene un formato válido.');
        }

        return $this->attempt(function () use ($name, $phone, $email) {
            return $this->transaction(function () use ($name, $phone, $email) {
                $taken = $this->qCustomerPhoneTaken($this->branchId(), $phone, 0);

                if ($taken) {
                    $label = trim((string) $taken['name']) !== '' ? trim($taken['name']) : 'otro cliente';

                    return $this->fail(409, "Ese teléfono ya es de {$label}.");
                }

                $this->must($this->qCreateCustomer([
                    'values' => ['name', 'phone', 'email', 'branch_id', 'active'],
                    'data'   => [$name, $phone, $email === '' ? null : $email, $this->branchId(), 1]
                ]), 'addCustomer');

                $id = $this->qLastInsertId();
                if ($id <= 0) throw new RuntimeException('addCustomer: sin id');

                return $this->ok('Cliente agregado. Ya puedes elegirlo al dar de alta su tarjeta.', ['id' => $id]);
            });
        }, 'No se pudo guardar el cliente.');
    }

    // -- Tarjetas: tarjeta digital --

    // El enlace de la tarjeta digital. La primera vez lo crea, y eso pide 'update'; despues basta 'show'.
    public function getCardLink() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $card = $id > 0 ? $this->qCard($id, $this->branchId()) : null;

            if (!$card) return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');

            if ($this->qCardLinkToken($id) === '' && !Permission::can(static::PAGE, 'update')) {
                return $this->fail(403, 'Esta tarjeta aún no tiene tarjeta digital. Pide a quien administra las tarjetas que la cree.');
            }

            return $this->linkReply($card, $this->loyaltyCardToken($id), '');
        }, 'No se pudo preparar la tarjeta digital.');
    }

    /*  «Mandar desde el WhatsApp de la tienda»: la plantilla 'tarjeta' al
        teléfono escrito en la ventana (10 dígitos). Pide 'update'. */
    public function sendCardWhatsApp() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id    = $this->postId();
        $phone = $this->loyaltyPhone($this->post('phone'));

        if ($phone === '') return $this->fail(422, 'Escribe el WhatsApp del cliente: 10 dígitos.');

        return $this->attempt(function () use ($id, $phone) {
            $card = $id > 0 ? $this->qCard($id, $this->branchId()) : null;

            if (!$card) return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');

            if ((int) $card['active'] !== 1 || (int) $card['type_active'] !== 1) {
                return $this->fail(409, 'La tarjeta o su tipo están inactivos: el enlace no abriría. Reactívalos primero.');
            }

            $sent = $this->loyaltySendCard($card, $phone);

            if ($sent['status'] === 'skip')   return $this->fail(409, $sent['detail']);
            if ($sent['status'] === 'failed') return $this->fail(502, $sent['detail'] !== '' ? $sent['detail'] : 'Meta no aceptó el mensaje.');

            return $this->ok($this->cardWaText($sent), ['wa' => $sent]);
        }, 'No se pudo mandar la tarjeta por WhatsApp.');
    }

    // Token nuevo: el enlace anterior deja de abrir (para cuando se mandó a otra persona).
    public function newCardLink() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $card = $id > 0 ? $this->qCard($id, $this->branchId()) : null;

            if (!$card) return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');

            $this->must($this->qSetCardToken($id, $this->loyaltyFreshToken(), false), 'newCardLink');

            $token = $this->qCardLinkToken($id);

            if ($token === '') throw new RuntimeException('newCardLink: sin token');

            return $this->linkReply($card, $token, 'Enlace nuevo listo. El anterior ya no abre.');
        }, 'No se pudo cambiar el enlace de la tarjeta.');
    }

    // -- Programa: registro solo --

    // La pestaña «Programa»: el registro de la empresa y el enlace de esta sucursal.
    public function getProgram() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            return ['status' => 200] + $this->programReply();
        }, 'No se pudo cargar el programa.');
    }

    /*  Encender o apagar el registro y elegir la tarjeta de bienvenida (un tipo
        activo de la empresa), y qué pide el registro de ESTA sucursal: estilo
        (full | discreet), nombre y teléfono (0 no / 1 opcional / 2
        obligatorio), cumpleaños (0 / 1) y su propia tarjeta (branch_type_id;
        0 = la de bienvenida de la empresa). Pide 'update'. */
    public function saveSignup() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $enabled = $this->post('signup_enabled') === '1' ? 1 : 0;
        $typeId  = $this->postId('signup_type_id');
        $form    = [
            'style'        => $this->post('style', 'full'),
            'ask_name'     => (int) $this->post('ask_name', '2'),
            'ask_phone'    => (int) $this->post('ask_phone', '2'),
            'ask_birthday' => (int) $this->post('ask_birthday', '1'),
            'card_type_id' => $this->postId('branch_type_id')
        ];

        if ($enabled === 1 && $typeId <= 0 && $form['card_type_id'] <= 0) return $this->fail(422, 'Elige la tarjeta que recibe quien se registra.');

        if (!in_array($form['style'], ['full', 'discreet'], true))                                   return $this->fail(422, 'Elige el estilo del registro: completo o discreto.');
        if (!in_array($form['ask_name'], [0, 1, 2], true) || !in_array($form['ask_phone'], [0, 1, 2], true)) return $this->fail(422, 'Elige si el registro pide el nombre y el teléfono.');
        if (!in_array($form['ask_birthday'], [0, 1], true))                                         return $this->fail(422, 'Elige si el registro pide el cumpleaños.');

        return $this->attempt(function () use ($enabled, $typeId, $form) {
            // La de la empresa que ya estaba guardada puede seguir aunque esté inactiva (guardar lo de una sucursal no obliga a cambiarla).
            $saved = (int) $this->qLoyaltySetting($this->companyId())['signup_type_id'];

            foreach ([[$typeId, 'La tarjeta de la empresa', $saved], [$form['card_type_id'], 'La tarjeta de esta sucursal', 0]] as [$id, $what, $keep]) {
                if ($id <= 0) continue;

                $type = $this->qCardType($id, $this->branchId());

                if (!$type)                                         return $this->fail(404, "{$what} no es de esta empresa o ya no existe.");
                if ((int) $type['active'] !== 1 && $id !== $keep)   return $this->fail(409, "{$what} está inactiva: actívala o elige otra.");
            }

            $branchId = $this->branchId();

            $this->transaction(function () use ($enabled, $typeId, $form, $branchId) {
                $this->must($this->qSaveLoyaltySetting($this->companyId(), [
                    'signup_enabled' => $enabled,
                    'signup_type_id' => $typeId > 0 ? $typeId : null
                ], $this->userId()), 'saveSignup');

                if (!$this->qSignupLink($branchId)) $this->must($this->qCreateSignupLink($branchId, $this->loyaltySignupToken()), 'saveSignup enlace');

                $this->must($this->qSaveSignupForm($branchId, $form), 'saveSignup sucursal');
            });

            return $this->ok($enabled === 1 ? 'Registro guardado. El QR ya da tarjetas.' : 'Registro apagado. El QR ya no da tarjetas.', $this->programReply());
        }, 'No se pudo guardar el registro.');
    }

    // Token nuevo para el QR de la sucursal: el cartel impreso antes deja de abrir.
    public function newSignupLink() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $branchId = $this->branchId();

            $this->transaction(function () use ($branchId) {
                $token = $this->loyaltySignupToken();

                $this->must($this->qSignupLink($branchId) ? $this->qRenewSignupLink($branchId, $token) : $this->qCreateSignupLink($branchId, $token), 'newSignupLink');
            });

            return $this->ok('Enlace nuevo listo. Imprime el cartel otra vez: el anterior ya no abre.', $this->programReply());
        }, 'No se pudo cambiar el enlace de registro.');
    }

    // -- Programa: cumpleaños --

    /*  Encender la felicitacion y el regalo: sellos (tarjetas de sellos) y $ al
        monedero (tarjetas de puntos); 0 = solo la felicitacion. Pide 'update'. */
    public function saveBirthday() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $enabled = $this->post('birthday_enabled') === '1' ? 1 : 0;
        $stamps  = $this->post('birthday_stamps', '0');
        $points  = $this->post('birthday_points', '0');

        if (!preg_match('/^\d{1,2}$/', $stamps === '' ? '0' : $stamps) || (int) $stamps > self::MAX_GOAL) {
            return $this->fail(422, 'Los sellos de regalo van de 0 a ' . self::MAX_GOAL . '.');
        }

        if (!preg_match('/^\d{1,5}(\.\d{1,2})?$/', $points === '' ? '0' : $points) || (float) $points > self::MAX_GIFT) {
            return $this->fail(422, 'El regalo al monedero va de $0 a ' . money(self::MAX_GIFT) . ', con hasta 2 decimales.');
        }

        return $this->attempt(function () use ($enabled, $stamps, $points) {
            $this->transaction(function () use ($enabled, $stamps, $points) {
                $this->must($this->qSaveLoyaltySetting($this->companyId(), [
                    'birthday_enabled' => $enabled,
                    'birthday_stamps'  => (int) $stamps,
                    'birthday_points'  => round((float) $points, 2)
                ], $this->userId()), 'saveBirthday');
            });

            return $this->ok($enabled === 1 ? 'Cumpleaños encendido.' : 'Cumpleaños apagado.', $this->programReply());
        }, 'No se pudo guardar Cumpleaños.');
    }

    // La lista: de 7 días atrás a 30 adelante, con el regalo y el estado de cada uno.
    public function lsBirthdays() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $setting = $this->qLoyaltySetting($this->companyId());
            $rows    = [];

            foreach ($this->loyaltyBirthdays(date('Y-m-d'), self::BDAY_BACK, self::BDAY_AHEAD, $setting) as $b) {
                $rows[] = [
                    'id'         => $b['customer_id'],
                    'Cliente'    => '<div class="font-semibold text-gray-800">' . h($b['name'] !== '' ? $b['name'] : 'Sin nombre') . '</div>'
                                  . ($b['phone'] !== '' ? '<div class="ord-sub">' . h($b['phone']) . '</div>' : ''),
                    'Cumpleaños' => '<span class="whitespace-nowrap">' . h($b['birthday']) . '</span><div class="ord-sub">' . $this->birthdayWhen($b['in']) . '</div>',
                    'Tarjeta'    => '<span class="font-semibold text-gray-800">' . h($b['type']) . '</span><div class="ord-sub">' . h($b['number']) . '</div>',
                    'Regalo'     => h($b['gift']['label']),
                    'Estado'     => $this->birthdayPill($b),
                    'a'          => [[
                        'class'      => $this->actionBtnClass('neutral', true),
                        'html'       => '<i data-lucide="eye" class="w-4 h-4"></i>',
                        'aria-label' => 'Ver tarjeta',
                        'onclick'    => "loyalty.listCard({$b['card_id']})"
                    ]]
                ];
            }

            return ['status' => 200, 'row' => $rows, 'count' => count($rows)];
        }, 'No se pudo cargar la lista de cumpleaños.');
    }

    /*  «Felicitar a los de hoy»: el regalo y el WhatsApp a quien le toca hoy.
        Pide 'update', Cumpleaños encendido y número de WhatsApp de la empresa. */
    public function sendBirthdays() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $setting = $this->qLoyaltySetting($this->companyId());

            if ((int) $setting['birthday_enabled'] !== 1) return $this->fail(409, 'Cumpleaños está apagado: enciéndelo en «Configurar».');
            if (!$this->loyaltyWaState()['ready'])          return $this->fail(409, 'La empresa no tiene número de WhatsApp: se da de alta en Ventas › WhatsApp.');

            $c    = $this->loyaltyBirthdayRun(date('Y-m-d'), $setting, self::BDAY_RUN);
            $ok   = $c['sent'] + $c['simulated'];
            $text = $ok > 0 ? $this->countText($ok, 'cliente felicitado', 'clientes felicitados') . ($c['simulated'] > 0 ? ' (simulado)' : '') . '.' : 'Nadie felicitado.';

            if ($c['failed'] + $c['skip'] > 0) $text .= ' A ' . ($c['failed'] + $c['skip']) . ' no les salió el WhatsApp; su regalo sí quedó.';
            if ($c['done'] > 0)                $text .= ' ' . $c['done'] . ' ya estaban felicitados.';

            return $this->ok($text, $this->programReply() + ['counts' => $c]);
        }, 'No se pudo felicitar a los de hoy.');
    }

    /*  El cumpleaños del dueño de la tarjeta, desde la ficha (día y mes; 0 y 0
        lo borra). Pide 'update'. */
    public function setBirthday() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id    = $this->postId();
        $day   = (int) $this->post('day', '0');
        $month = (int) $this->post('month', '0');

        if (($day || $month) && !($day && $month && checkdate($month, $day, 2000))) return $this->fail(422, 'Esa fecha no existe: revisa el día y el mes.');

        return $this->attempt(function () use ($id, $day, $month) {
            $card = $id > 0 ? $this->qCard($id, $this->branchId()) : null;

            if (!$card)                     return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');
            if ($card['owner_id'] === null) return $this->fail(409, 'La tarjeta no tiene cliente: el cumpleaños es del cliente.');

            $this->transaction(function () use ($card, $day, $month) {
                $this->must($this->qSetBirthday((int) $card['owner_id'], $day ? sprintf('2000-%02d-%02d', $month, $day) : null), 'setBirthday');
            });

            return $this->ok($day ? 'Cumpleaños guardado.' : 'Cumpleaños borrado.', ['birthday' => $this->detailBirthday((int) $card['owner_id'])]);
        }, 'No se pudo guardar el cumpleaños.');
    }

    // -- Programa: te extrañamos --

    // Encender, cuántos días sin comprar y el tope de mensajes por día. Pide 'update'.
    public function saveWinback() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $enabled = $this->post('winback_enabled') === '1' ? 1 : 0;
        $days    = $this->post('winback_days');
        $cap     = $this->post('winback_daily_cap');

        if (!preg_match('/^\d{1,3}$/', $days) || (int) $days < 7 || (int) $days > 365) return $this->fail(422, 'Los días sin comprar van de 7 a 365.');
        if (!preg_match('/^\d{1,4}$/', $cap) || (int) $cap < 1 || (int) $cap > 1000)    return $this->fail(422, 'El tope por día va de 1 a 1,000 mensajes.');

        return $this->attempt(function () use ($enabled, $days, $cap) {
            $this->transaction(function () use ($enabled, $days, $cap) {
                $this->must($this->qSaveLoyaltySetting($this->companyId(), [
                    'winback_enabled'   => $enabled,
                    'winback_days'      => (int) $days,
                    'winback_daily_cap' => (int) $cap
                ], $this->userId()), 'saveWinback');
            });

            return $this->ok($enabled === 1 ? 'Te extrañamos encendido.' : 'Te extrañamos apagado.', $this->programReply());
        }, 'No se pudo guardar Te extrañamos.');
    }

    // La lista: quien lleva los días sin comprar, su motivo y si le toca (o por qué no).
    public function lsWinbacks() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $setting = $this->qLoyaltySetting($this->companyId());
            $list    = $this->loyaltyWinbacks((int) $setting['winback_days'], time());
            $rows    = [];

            foreach (array_slice($list, 0, self::WB_LIST) as $w) {
                $rows[] = [
                    'id'           => $w['customer_id'],
                    'Cliente'      => '<div class="font-semibold text-gray-800">' . h($w['name'] !== '' ? $w['name'] : 'Sin nombre') . '</div>'
                                    . ($w['phone'] !== '' ? '<div class="ord-sub">' . h($w['phone']) . '</div>' : ''),
                    'Última compra' => $w['bought']
                                    ? '<span class="whitespace-nowrap">' . date('d/m/Y', strtotime($w['ref'])) . '</span><div class="ord-sub">Hace ' . $w['away'] . ' días</div>'
                                    : '<span class="text-gray-400">Nunca</span><div class="ord-sub">Tarjeta de hace ' . $w['away'] . ' días</div>',
                    'Tarjeta'      => '<span class="font-semibold text-gray-800">' . h($w['type']) . '</span><div class="ord-sub">' . h($w['number']) . '</div>',
                    'Motivo'       => '<span class="text-[12.5px]">' . h($w['reason']) . '</span>',
                    'Estado'       => $this->winbackPill($w),
                    'a'            => [[
                        'class'      => $this->actionBtnClass('neutral', true),
                        'html'       => '<i data-lucide="eye" class="w-4 h-4"></i>',
                        'aria-label' => 'Ver tarjeta',
                        'onclick'    => "loyalty.listCard({$w['card_id']})"
                    ]]
                ];
            }

            $more = count($list) > self::WB_LIST ? 'Se muestran ' . self::WB_LIST . ' de ' . count($list) . ': los que dejaron de venir hace menos.' : '';

            return ['status' => 200, 'row' => $rows, 'count' => count($list), 'moreText' => $more, 'days' => (int) $setting['winback_days']];
        }, 'No se pudo cargar la lista.');
    }

    /*  «Mandar los de hoy»: el WhatsApp a los que les toca, sin pasar del tope
        del día. Pide 'update', Te extrañamos encendido y número de la empresa. */
    public function sendWinbacks() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $setting = $this->qLoyaltySetting($this->companyId());

            if ((int) $setting['winback_enabled'] !== 1) return $this->fail(409, 'Te extrañamos está apagado: enciéndelo en «Configurar».');
            if (!$this->loyaltyWaState()['ready'])        return $this->fail(409, 'La empresa no tiene número de WhatsApp: se da de alta en Ventas › WhatsApp.');

            $c    = $this->loyaltyWinbackRun($setting, self::WB_RUN, time());
            $ok   = $c['sent'] + $c['simulated'];
            $text = $ok > 0 ? $this->countText($ok, 'mensaje enviado', 'mensajes enviados') . ($c['simulated'] > 0 ? ' (simulado)' : '') . '.' : 'No salió ningún mensaje.';

            if ($c['failed'] + $c['skip'] > 0) $text .= ' A ' . ($c['failed'] + $c['skip']) . ' no les salió.';
            if ($c['cap'] > 0)                 $text .= ' ' . $c['cap'] . ' se quedan para después (tope).';

            return $this->ok($text, $this->programReply() + ['counts' => $c]);
        }, 'No se pudieron mandar los mensajes.');
    }

    private function winbackPill(array $w) {
        $pill = fn ($tone, $text) => '<span class="ord-pill ' . $tone . '">' . $text . '</span>';

        switch ($w['state']) {
            case 'due':     return $pill('bg-indigo-50 text-indigo-700', 'Le toca');
            case 'sent':    return $pill('bg-emerald-50 text-emerald-700', 'Escrito el ' . date('d/m', strtotime($w['sent_at'])));
            case 'nooptin': return $pill('bg-slate-100 text-slate-600', 'No aceptó mensajes');
            case 'baja':    return $pill('bg-slate-100 text-slate-600', 'Escribió BAJA');
            case 'nophone': return $pill('bg-slate-100 text-slate-600', 'Sin WhatsApp válido');
        }

        return $pill('bg-slate-100 text-slate-600', '-');
    }

    // -- Programa: niveles --

    // Encender o apagar los niveles (la escalera se arma en los tipos). Pide 'update'.
    public function saveLevels() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $enabled = $this->post('levels_enabled') === '1' ? 1 : 0;

        return $this->attempt(function () use ($enabled) {
            $this->transaction(function () use ($enabled) {
                $this->must($this->qSaveLoyaltySetting($this->companyId(), ['levels_enabled' => $enabled], $this->userId()), 'saveLevels');
            });

            return $this->ok($enabled === 1 ? 'Niveles encendido. Revisa los niveles para acomodar las tarjetas de hoy.' : 'Niveles apagado.', $this->programReply());
        }, 'No se pudo guardar Niveles.');
    }

    // Lo que haría la revisión: cada tarjeta que cambia, sus compras y de qué nivel a cuál. Solo lee.
    public function lsLevelChanges() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $rows = [];
            $plan = $this->loyaltyLevelPlan();

            foreach ($plan as $p) {
                $r      = $p['row'];
                $name   = trim((string) $r['customer']) !== '' ? $r['customer'] : ($r['holder'] !== '' ? $r['holder'] : 'Sin cliente');
                $up     = $p['direction'] === 'sube';
                $rows[] = [
                    'id'              => (int) $r['id'],
                    'Tarjeta'         => '<div class="font-semibold text-gray-800">' . h($name) . '</div><div class="ord-sub">' . h($r['number']) . '</div>',
                    'Lleva'           => h($this->levelGoalText($r['sales'], $r['metric'])),
                    'Nivel hoy'       => h($r['level'] !== '' ? $r['level'] : 'Sin nivel') . '<div class="ord-sub">' . h($r['type']) . '</div>',
                    'Nivel nuevo'     => '<span class="font-semibold text-gray-800">' . h($p['target']['name']) . '</span>',
                    'Cambio'          => '<span class="ord-pill ' . ($up ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700') . '">' . ($up ? 'Sube' : 'Baja') . '</span>'
                ];
            }

            return ['status' => 200, 'row' => $rows, 'count' => count($plan), 'up' => count(array_filter($plan, fn ($p) => $p['direction'] === 'sube'))];
        }, 'No se pudo revisar los niveles.');
    }

    /*  «Revisar niveles»: sube y baja las tarjetas que no están en su nivel, hasta
        LEVEL_RUN por clic. Pide 'update' y Niveles encendido. */
    public function applyLevels() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $setting = $this->qLoyaltySetting($this->companyId());

            if ((int) $setting['levels_enabled'] !== 1) return $this->fail(409, 'Niveles está apagado: enciéndelo en «Configurar».');

            $c     = $this->loyaltyLevelReview(self::LEVEL_RUN);
            $moved = $c['up'] + $c['down'];
            $text  = $moved > 0 ? "{$c['up']} subieron y {$c['down']} bajaron." : 'Todas las tarjetas ya estaban en su nivel.';

            if ($c['told'] > 0) $text .= ' ' . $this->countText($c['told'], 'aviso', 'avisos') . ' por WhatsApp.';
            if ($c['left'] > 0) $text .= " Faltan {$c['left']}: vuelve a revisar.";

            return $this->ok($text, $this->programReply() + ['counts' => $c]);
        }, 'No se pudieron revisar los niveles.');
    }

    /*  Para la ficha: en qué nivel de su tipo está, cuántas compras lleva y
        cuántas le faltan para el siguiente (y qué da ese). Sin nivel todavía
        (el primero pide compras): cuántas le faltan para el primero. null = su
        tipo no tiene niveles o su nivel ya se quitó. */
    private function detailLevel($card) {
        if ((int) $card['active'] !== 1) return null;

        $levels = $this->qTypeLevels($this->branchId(), [(int) $card['card_type_id']]);
        $none   = $card['card_level_id'] === null;
        $place  = $none ? 0 : $this->levelPlace($levels, (int) $card['card_level_id']);

        if (!$levels || (!$none && !$place)) return null;

        $row    = $this->qLevelCards($this->branchId(), (int) $card['id'], false)[0] ?? null;
        $sales  = $row ? (int) $row['sales'] : 0;
        $metric = $row ? (string) $row['metric'] : 'sales';
        $above  = $none ? $levels[0] : $this->levelAbove($levels, (int) $card['card_level_id']);
        $from   = $none ? 0 : (int) $levels[$place - 1]['min_sales'];
        $show   = fn ($n) => $metric === 'spend' ? $this->levelGoalText($n, 'spend') : (string) $n;

        // La barra va de lo que pide su nivel a lo que pide el siguiente (compras, visitas o pesos); en el más alto, llena.
        $goal  = $above ? (int) $above['min_sales'] : $sales;
        $pct   = $above && $goal > $from ? max(0, min(1, ($sales - $from) / ($goal - $from))) : 1;
        $perk  = $above ? $this->levelPerk($above) : '';

        return [
            'title' => $none ? 'Aún sin nivel · 0 de ' . count($levels) : "Nivel {$card['level']} · {$place} de " . count($levels),
            'note'  => (int) $this->qLoyaltySetting($this->companyId())['levels_enabled'] === 1 ? '' : 'Niveles está apagado: no sube ni baja.',
            'next'  => $above && $perk !== '' ? "{$above['name']}: {$perk}." : '',
            'bar'   => [
                'head'  => !$above ? 'Está en el nivel más alto' : ($sales >= $goal ? "Ya alcanza {$above['name']}" : 'Le faltan ' . $this->levelGoalText($goal - $sales, $metric) . " para {$above['name']}"),
                'side'  => $above ? $show($sales) . ' de ' . $show($goal) : $this->levelGoalText($sales, $metric),
                'pct'   => round($pct * 100, 1),
                'top'   => !$above
            ]
        ];
    }

    /*  Para la ficha: los regalos de nivel de la tarjeta, el más nuevo primero.
        Cada uno: nombre, sus productos en texto, el nivel que lo dio y si ya se
        canjeó (con su venta y fecha). [] = ninguno. */
    private function detailGifts($cardId) {
        return array_map(fn ($g) => [
            'name'    => (string) $g['name'],
            'items'   => $this->giftItemsText($g['items']),
            'level'   => (string) $g['level'],
            'pending' => $g['status'] === 'pending',
            'when'    => $g['status'] === 'pending' ? 'Ganado el ' . dmy($g['created_at']) : 'Canjeado el ' . dmy($g['redeemed_at']) . ($g['sale_id'] ? ' · V' . (int) $g['sale_id'] : '')
        ], $this->qCardGifts($cardId));
    }

    // «Hoy», «Mañana», «En 3 días», «Hace 2 días».
    private function birthdayWhen($in) {
        if ($in === 0)  return 'Hoy';
        if ($in === 1)  return 'Mañana';
        if ($in === -1) return 'Ayer';

        return $in > 0 ? "En {$in} días" : 'Hace ' . abs($in) . ' días';
    }

    // El estado de un cumpleaños en la lista, como píldora.
    private function birthdayPill(array $b) {
        $pill = fn ($tone, $text) => '<span class="ord-pill ' . $tone . '">' . $text . '</span>';
        $when = $b['greeted_at'] !== '' ? ' el ' . date('d/m', strtotime($b['greeted_at'])) : '';

        switch ($b['state']) {
            case 'done':
                if ($b['greeted'] === 'sent')      return $pill('bg-emerald-50 text-emerald-700', 'Felicitado' . $when);
                if ($b['greeted'] === 'simulated') return $pill('bg-emerald-50 text-emerald-700', 'Felicitado' . $when . ' (simulado)');
                if ($b['greeted'] === 'pending')   return $pill('bg-slate-100 text-slate-600', 'Mandando…');

                return $pill('bg-amber-50 text-amber-700', 'Regalo dado; el WhatsApp no salió');
            case 'due':     return $pill('bg-indigo-50 text-indigo-700', 'Le toca hoy');
            case 'missed':  return $pill('bg-amber-50 text-amber-700', 'No se felicitó');
            case 'nooptin': return $pill('bg-slate-100 text-slate-600', 'No aceptó mensajes');
            case 'baja':    return $pill('bg-slate-100 text-slate-600', 'Escribió BAJA');
            case 'nophone': return $pill('bg-slate-100 text-slate-600', 'Sin WhatsApp válido');
        }

        return $pill('bg-slate-100 text-slate-600', 'Próximo');
    }

    /*  El cumpleaños para la ficha: el texto, día y mes (para el formulario), si
        acepta mensajes y cómo le fue este año. Null si el cliente no existe. */
    private function detailBirthday($customerId) {
        $row = $this->qCustomerBirthday($customerId, date('Y-01-01 00:00:00'));

        if (!$row) return null;

        $birthday = (string) $row['birthday'];
        $greeted  = (string) $row['greeted'];
        $status   = '';

        if ($greeted !== '') {
            list($at, $how) = array_pad(explode('|', $greeted, 2), 2, '');
            $status = 'Felicitado el ' . date('d/m/Y', strtotime($at)) . (in_array($how, ['sent', 'simulated', 'pending'], true) ? '' : ' (el WhatsApp no salió)');
        }

        return [
            'text'   => $birthday !== '' ? $this->birthdayText($birthday) : '',
            'day'    => $birthday !== '' ? (int) substr($birthday, 8, 2) : 0,
            'month'  => $birthday !== '' ? (int) substr($birthday, 5, 2) : 0,
            'optin'  => $row['whatsapp_optin_at'] !== null ? 'Acepta mensajes desde el ' . date('d/m/Y', strtotime($row['whatsapp_optin_at'])) : 'No ha aceptado mensajes de la tienda',
            'status' => $status
        ];
    }

    /*  Lo que pinta la pestaña: el registro (encendido, tipo de bienvenida y si
        sirve hoy), el enlace de esta sucursal, cuántos se registraron en el mes
        y los tipos activos para elegir. Sin enlace y con 'update', lo crea. */
    private function programReply() {
        $scope    = $this->scope();
        $branchId = $this->branchId();
        $setting  = $this->qLoyaltySetting($this->companyId());
        $canEdit  = Permission::can(static::PAGE, 'update');
        $link     = $this->qSignupLink($branchId);

        if (!$link && $canEdit) {
            $this->transaction(function () use ($branchId) {
                $this->must($this->qCreateSignupLink($branchId, $this->loyaltySignupToken()), 'programReply');
            });

            $link = $this->qSignupLink($branchId);
        }

        $typeId = (int) $setting['signup_type_id'];
        $type   = $typeId > 0 ? $this->qCardType($typeId, $branchId) : null;
        $types  = [];

        // Las tarjetas activas, con lo necesario para dibujarlas en «¿Qué tarjeta le damos?»: color, cara (formal o no) y la cifra grande.
        foreach ($this->qCardTypes($branchId, 1) as $t) {
            $levels  = (int) $t['levels'];
            $goal    = (int) $t['stamp_goal'];
            $types[] = [
                'id'      => (int) $t['id'],
                'valor'   => (string) $t['name'],
                'benefit' => $this->typeText($t),
                'color'   => $this->colorOf($t['color']),
                'face'    => $this->loyaltyLook($t)['face'],
                'big'     => $goal > 0 ? "{$goal} sellos"
                           : ($levels > 0 ? $this->countText($levels, 'nivel', 'niveles')
                           : ((float) $t['discount_percent'] > 0 ? $this->percentText($t['discount_percent'])
                           : ((float) $t['points_percent'] > 0 ? $this->percentText($t['points_percent']) . ' en puntos' : '')))
            ];
        }

        // La tarjeta que da ESTE QR: la propia de la sucursal o, sin ella, la de bienvenida de la empresa.
        $ownId = $link ? (int) $link['card_type_id'] : 0;
        $own   = $ownId > 0 ? $this->qCardType($ownId, $branchId) : null;
        $gives = $own ?: $type;

        list($from, $to) = $this->monthRange();

        $stats   = $this->qSignupStats($this->companyId(), $from, $to);
        $created = (int) $stats['created'];
        $enabled = (int) $setting['signup_enabled'] === 1;
        $usable  = $gives && (int) $gives['active'] === 1;
        $wa      = $this->loyaltyWaState();
        $form    = $this->signupFormOf($link);

        return [
            'can_edit' => $canEdit,
            'signup'   => [
                'enabled'   => $enabled,
                'type_id'   => $type ? $typeId : 0,
                'type'      => $gives ? (string) $gives['name'] : '',
                'benefit'   => $gives ? $this->typeText($gives) : '',
                'perk'      => $gives ? $this->perkText($gives) : '',
                'color'     => $gives ? $this->colorOf($gives['color']) : self::CARD_COLOR,
                'note'      => $this->signupNote($enabled, $gives, $usable),
                'live'      => $enabled && $usable,
                'url'       => $link ? $this->loyaltySignupUrl($link['token']) : '',
                // «Mis beneficios» (beneficios.php): el cliente escribe su número y ve lo que da su tarjeta. Mismo token que el QR.
                'benefits'  => $link ? $this->loyaltyPublicUrl('beneficios.php', $link['token']) : '',
                'since'     => $link ? date('d/m/Y', strtotime((string) $link['created_at'])) : '',
                'branch'    => (string) $scope['branch'],
                'company'   => (string) $scope['company'],
                'form'      => $form + ['branch_type_id' => $own ? $ownId : 0, 'own' => (bool) $own, 'asks' => $this->signupAsksText($form)],
                'month'     => $created,
                'monthText' => $created > 0 ? $this->countText($created, 'tarjeta nueva', 'tarjetas nuevas') . ' en ' . $this->monthLabel() : 'Nadie se ha registrado en ' . $this->monthLabel()
            ],
            // Si la tarjeta del cliente ofrece «Agregar a Google Wallet» (la cuenta de Google en el .env). Solo si está lista, sin valores.
            'gwallet'  => (new GoogleWallet())->ready(),
            'birthday' => $this->birthdayReply($setting, $wa),
            'winback'  => $this->winbackReply($setting, $wa),
            'levels'   => $this->levelsReply($setting),
            'messages' => $this->programMessages($setting, $type),
            'types'    => $types,
            'whatsapp' => $wa
        ];
    }

    /*  «Mensajes que salen solos» de la pestaña Programa: cada plantilla de
        lealtad con cuándo sale, cuántos salieron este mes (sent o simulated) y su
        texto con datos de ejemplo (la vista previa del teléfono).
        toggle: el ajuste que lo enciende (birthday, winback o levels); '' = sale
        siempre que la empresa tenga WhatsApp. $welcome: el tipo de bienvenida. */
    private function programMessages(array $setting, $welcome) {
        $business = trim((string) $this->scope()['company']);
        $sent     = $this->qNoticeCounts($this->companyId(), date('Y-m-01 00:00:00'));
        $link     = '…/tarjeta.php?t=…';
        $stamps   = (int) $setting['birthday_stamps'];
        $points   = round((float) $setting['birthday_points'], 2);
        $days     = max(1, (int) $setting['winback_days']);
        $cap      = (int) $setting['winback_daily_cap'];
        $prize    = null;

        // El premio de ejemplo: el del primer tipo de sellos activo de la empresa.
        foreach ($this->qCardTypes($this->branchId(), 1) as $t) {
            if ((int) $t['stamp_goal'] > 0) { $prize = $t; break; }
        }

        $goal   = $prize ? (int) $prize['stamp_goal'] : 10;
        $reward = $prize ? trim((string) $prize['reward_name']) : 'Café gratis';
        $gift   = $stamps > 0 ? 'te regalamos ' . $this->countText($stamps, 'sello', 'sellos') . ' en tu tarjeta'
                : ($points > 0 ? 'te regalamos ' . money($points) . ' en tu monedero' : 'te esperamos con tu tarjeta');

        $rows = [
            ['key' => 'tarjeta', 'icon' => 'qr-code', 'title' => 'Tu tarjeta', 'when' => 'Al registrarse o cuando se la mandas desde Tarjetas',
             'toggle' => '', 'on' => true, 'sent' => $sent['bienvenida'] ?? 0,
             'params' => ['Mariana', $welcome ? (string) $welcome['name'] : 'Cliente Frecuente', $business, $link]],
            ['key' => 'premio', 'icon' => 'gift', 'title' => 'Premio listo', 'when' => 'Al cobrar la venta que completa sus sellos',
             'toggle' => '', 'on' => true, 'sent' => $sent['premio'] ?? 0,
             'params' => ['Mariana', (string) $goal, $business, $reward, $link]],
            ['key' => 'cumple', 'icon' => 'cake', 'title' => 'Cumpleaños', 'when' => 'En su día · ' . ($stamps > 0 || $points > 0 ? 'con regalo' : 'solo la felicitación'),
             'toggle' => 'birthday', 'on' => (int) $setting['birthday_enabled'] === 1, 'sent' => $sent['cumple'] ?? 0,
             'params' => ['Mariana', $business, $gift, $link]],
            ['key' => 'regreso', 'icon' => 'heart-handshake', 'title' => 'Te extrañamos', 'when' => "Si lleva {$days} días sin comprar · tope de {$cap} al día",
             'toggle' => 'winback', 'on' => (int) $setting['winback_enabled'] === 1, 'sent' => $sent['regreso'] ?? 0,
             'params' => ['Mariana', $business, "Llevas 7 de {$goal} sellos para tu {$reward}.", $link]],
            ['key' => 'nivel', 'icon' => 'trophy', 'title' => 'Nuevo nivel', 'when' => 'Al subir al cobrar o en la revisión de cada mes',
             'toggle' => 'levels', 'on' => (int) $setting['levels_enabled'] === 1, 'sent' => $sent['nivel'] ?? 0,
             'params' => ['Mariana', $business, 'VIP', '¡Felicidades! Ahora tienes 10 % de lo que pagas en puntos.', $link]]
        ];

        return array_map(function ($r) {
            $r['text']     = $this->waTemplateFill($r['key'], $r['params']);
            $r['sentText'] = $r['sent'] > 0 ? $this->countText($r['sent'], 'enviado', 'enviados') : 'Ninguno';

            unset($r['params']);

            return $r;
        }, $rows);
    }

    /*  La caja «Te extrañamos»: ajustes, a cuántos les toca hoy (y cuánto deja el
        tope), cuántos salieron este mes y cuántos de ellos volvieron. */
    private function winbackReply(array $setting, array $wa) {
        $now     = time();
        $days    = max(1, (int) $setting['winback_days']);
        $cap     = (int) $setting['winback_daily_cap'];
        $list    = $this->loyaltyWinbacks($days, $now);
        $due     = count(array_filter($list, fn ($w) => $w['state'] === 'due'));
        $today   = $this->qWinbackCount($this->companyId(), date('Y-m-d 00:00:00', $now));
        $room    = max(0, $cap - $today);
        $month   = $this->qWinbackBack($this->companyId(), date('Y-m-01 00:00:00', $now));
        $sent    = (int) $month['sent'];
        $enabled = (int) $setting['winback_enabled'] === 1;

        $note = '';

        if (!$enabled)         $note = 'Apagado: no sale ningún «te extrañamos».';
        elseif (!$wa['ready']) $note = 'La empresa no tiene número de WhatsApp: no sale nada.';
        elseif ($room === 0)   $note = 'Hoy ya se llegó al tope de ' . $cap . ' mensajes. Mañana sigue.';
        else                   $note = $this->autoNote();

        return [
            'enabled'   => $enabled,
            'days'      => $days,
            'cap'       => $cap,
            'daysText'  => "{$days} días o más sin comprar",
            'awayText'  => count($list) > 0 ? $this->countText(count($list), 'cliente', 'clientes') . ' en total' : 'Nadie',
            'dueText'   => $due > 0 ? "A {$due} les toca" . ($due > $room ? " · hoy caben {$room}" : '') : 'A nadie le toca hoy',
            'capText'   => "{$today} de {$cap} enviados hoy",
            'monthText' => $sent > 0 ? $this->countText($sent, 'mensaje', 'mensajes') . ' · volvieron ' . (int) $month['back'] : 'Ninguno este mes',
            'back'      => (int) $month['back'],
            'due'       => min($due, $room),
            'canSend'   => $enabled && $wa['ready'] && $due > 0 && $room > 0,
            'note'      => $note
        ];
    }

    /*  La tarea de cada hora (cron-lealtad.php) no corre sin WHATSAPP_PUBLIC_URL:
        sin ella, lo dice en la caja. '' = lo automático puede correr. */
    private function autoNote() {
        return $this->loyaltyPublicBase() === '' ? 'Lo automático aún no corre en este servidor (falta su dirección pública). Mientras, usa el botón.' : '';
    }

    /*  La caja «Niveles»: la escalera de cada tipo que la tiene, cuántas
        tarjetas hay en ellas, lo que se movió este mes y la última revisión. */
    private function levelsReply(array $setting) {
        $names   = [];
        $metrics = [];
        $ladders = [];

        foreach ($this->qCardTypes($this->branchId(), 1) as $t) {
            $names[(int) $t['id']]   = (string) $t['name'];
            $metrics[(int) $t['id']] = (string) $t['level_metric'];
        }

        // Solo los tipos activos: los de un tipo inactivo no se mueven.
        foreach ($this->levelsByType($this->qTypeLevels($this->branchId())) as $typeId => $levels) {
            if (!isset($names[$typeId])) continue;

            $ladders[] = $names[$typeId] . ': ' . implode(' → ', array_map(fn ($l) => $l['name'] . ' (' . ((int) $l['min_sales'] === 0 ? 'al alta' : $this->levelGoalText($l['min_sales'], $metrics[$typeId])) . ')', $levels));
        }

        $moves   = $this->qLevelMoves($this->branchId(), date('Y-m-01 00:00:00'));
        $enabled = (int) $setting['levels_enabled'] === 1;
        $cards   = $ladders ? count($this->qLevelCards($this->branchId())) : 0;
        $up      = (int) $moves['up'];
        $down    = (int) $moves['down'];

        $note = '';

        if (!$ladders)     $note = 'Ninguna tarjeta tiene niveles: en Mis tarjetas, crea o edita una con «Niveles».';
        elseif (!$enabled) $note = 'Apagado: ninguna tarjeta sube ni baja.';
        else               $note = $this->autoNote();

        return [
            'enabled'    => $enabled,
            'count'      => count($ladders),
            'ladderText' => $ladders ? implode(' · ', $ladders) : 'Sin niveles',
            'cardsText'  => $cards > 0 ? $this->countText($cards, 'tarjeta', 'tarjetas') : 'Ninguna',
            'monthText'  => $up + $down > 0 ? "{$up} subieron · {$down} bajaron" : 'Nadie ha cambiado de nivel',
            'up'         => $up,
            'down'       => $down,
            'reviewText' => $setting['levels_reviewed_at'] ? date('d/m/Y', strtotime((string) $setting['levels_reviewed_at'])) : 'Nunca',
            'canReview'  => $enabled && (bool) $ladders,
            'note'       => $note
        ];
    }

    /*  La caja «Cumpleaños»: ajustes, quién cumple hoy y en 30 días, cuántos se
        felicitaron en el año y si se puede mandar hoy. */
    private function birthdayReply(array $setting, array $wa) {
        $list    = $this->loyaltyBirthdays(date('Y-m-d'), 0, self::BDAY_AHEAD, $setting);
        $today   = array_values(array_filter($list, fn ($b) => $b['in'] === 0));
        $due     = count(array_filter($today, fn ($b) => $b['state'] === 'due'));
        $next    = count($list) - count($today);
        $year    = $this->qBirthdayCount($this->companyId(), date('Y-01-01 00:00:00'));
        $enabled = (int) $setting['birthday_enabled'] === 1;
        $stamps  = (int) $setting['birthday_stamps'];
        $points  = round((float) $setting['birthday_points'], 2);

        $note = '';

        if (!$enabled)         $note = 'Apagado: nadie recibe felicitación ni regalo.';
        elseif (!$wa['ready']) $note = 'La empresa no tiene número de WhatsApp: no sale la felicitación ni el regalo.';
        else                   $note = $this->autoNote();

        $done      = count(array_filter($today, fn ($b) => $b['state'] === 'done'));
        $todayText = !$today ? 'Nadie cumple hoy' : implode(' · ', array_filter([
            $this->countText(count($today), 'cumple', 'cumplen') . ' hoy',
            $due > 0 && $due !== count($today) ? "a {$due} les toca" : '',
            $done > 0 ? $this->countText($done, 'felicitado', 'felicitados') : ''
        ]));

        return [
            'enabled'   => $enabled,
            'stamps'    => $stamps,
            'points'    => $points,
            'giftText'  => implode(' · ', array_filter([
                               $stamps > 0 ? $this->countText($stamps, 'sello', 'sellos') . ' en tarjetas de sellos' : '',
                               $points > 0 ? money($points) . ' al monedero en tarjetas de puntos' : ''
                           ])) ?: 'Solo la felicitación',
            'todayText' => $todayText,
            'nextText'  => $next > 0 ? $this->countText($next, 'cumpleaños', 'cumpleaños') . ' en los próximos ' . self::BDAY_AHEAD . ' días' : 'Ninguno en los próximos ' . self::BDAY_AHEAD . ' días',
            'yearText'  => $year > 0 ? $this->countText($year, 'felicitado', 'felicitados') . ' en ' . date('Y') : 'Nadie felicitado en ' . date('Y'),
            'due'       => $due,
            'canSend'   => $enabled && $wa['ready'] && $due > 0,
            'note'      => $note
        ];
    }

    /*  Lo que da la tarjeta, dicho para el cliente (el cartel): «Con 10 sellos, Café gratis: 1 sello por cada $100».
        Con niveles, lo del primero (ahí nace la tarjeta) y que sube con sus compras. */
    private function perkText($t) {
        if ((int) ($t['levels'] ?? 0) > 0) {
            $first = $this->qTypeLevels($this->branchId(), [(int) $t['id']])[0] ?? null;
            $perk  = $first ? $this->levelPerk($first) : '';

            return $first ? $first['name'] . ($perk !== '' ? ': ' . $perk : '') . '. Sube de nivel ' . $this->levelMetricPhrase($t['level_metric'] ?? 'sales') : '';
        }

        if ((int) $t['stamp_goal'] > 0) {
            return 'Con ' . (int) $t['stamp_goal'] . ' sellos, ' . trim((string) $t['reward_name']) . ': 1 sello por cada ' . $this->moneyShort($t['stamp_amount']);
        }

        $pct      = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') . ' %';
        $discount = (float) $t['discount_percent'];
        $points   = (float) $t['points_percent'];

        if ($discount > 0) return $pct($discount) . ' de descuento en cada compra';
        if ($points > 0)   return $pct($points) . ' de lo que pagas regresa a tu monedero';
        if (trim((string) ($t['gift_name'] ?? '')) !== '') return trim((string) $t['gift_name']) . ' de regalo';

        return '';
    }

    // Qué le pasa hoy a quien escanea el QR. '' = todo bien.
    // Qué pide el registro de la sucursal (qSignupLink), en números; sin QR todavía, el de siempre (completo).
    private function signupFormOf($link) {
        return [
            'style'        => $link && $link['style'] === 'discreet' ? 'discreet' : 'full',
            'ask_name'     => $link ? max(0, min(2, (int) $link['ask_name'])) : 2,
            'ask_phone'    => $link ? max(0, min(2, (int) $link['ask_phone'])) : 2,
            'ask_birthday' => $link ? min(1, max(0, (int) $link['ask_birthday'])) : 1
        ];
    }

    /*  Lo que pide, en una frase para «Cómo entran los clientes»: «Pide nombre
        y WhatsApp; cumpleaños si quiere», «No pide datos; teléfono si quiere». */
    private function signupAsksText(array $form) {
        $need = [];
        $may  = [];

        foreach ([['ask_name', 'nombre'], ['ask_phone', 'WhatsApp'], ['ask_birthday', 'cumpleaños']] as [$key, $label]) {
            $ask = $key === 'ask_birthday' && (int) $form[$key] === 1 ? 1 : (int) $form[$key];

            if ($ask === 2) $need[] = $label;
            if ($ask === 1) $may[]  = $label;
        }

        $join = fn (array $list) => count($list) > 1 ? implode(', ', array_slice($list, 0, -1)) . ' y ' . end($list) : (string) ($list[0] ?? '');
        $text = $need ? 'Pide ' . $join($need) : 'No pide datos';

        return $text . ($may ? '; ' . $join($may) . ' si quiere' : '') . '.';
    }

    private function signupNote($enabled, $type, $usable) {
        if (!$enabled) return 'Apagado: quien escanee el QR verá «Pide tu tarjeta en caja».';
        if (!$type)    return 'Falta elegir la tarjeta de bienvenida.';
        if (!$usable)  return 'La tarjeta de bienvenida está inactiva: el QR no da tarjetas hasta activarla o elegir otra.';

        return '';
    }

    // -- Tipos: galeria --

    // Cada tipo con lo necesario para dibujar su tarjeta, cuantas tiene y lo que vendio este mes. Los botones los pone el JS.
    public function lsCardTypes() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        $active = $this->statusFilter();

        return $this->attempt(function () use ($active) {
            list($from, $to) = $this->monthRange();

            $month = [];

            foreach ($this->qCardTypeSales($this->branchId(), $from, $to) as $row) {
                $month[(int) $row['card_type_id']] = $row;
            }

            $types  = [];
            $list   = $this->qCardTypes($this->branchId(), $active);
            $ladder = $this->levelsByType($this->qTypeLevels($this->branchId()));
            $counts = $this->qLevelCardCounts($this->branchId());
            $items  = [];
            $given  = [];

            // Niveles: los productos de sus regalos y, por tipo, cuántos regalos se han dado y canjeado.
            $levelIds = [];

            foreach ($ladder as $levels) foreach ($levels as $l) $levelIds[] = (int) $l['id'];

            foreach ($this->qLevelGiftItems($levelIds) as $row)          $items[(int) $row['card_level_id']][] = $row;
            foreach ($this->qTypeGiftCounts($this->branchId()) as $row) $given[(int) $row['card_type_id']] = $row;

            // El tipo que se da al registrarse no se borra (deletable).
            $signup = (int) $this->qLoyaltySetting($this->companyId())['signup_type_id'];

            foreach ($list as $type) {
                $id      = (int) $type['id'];
                $types[] = $this->typeTile($type, isset($month[$id]) ? $month[$id] : null)
                         + $this->levelsTile($type, $ladder[$id] ?? [], $counts, $items, $given[$id] ?? null)
                         + ['deletable' => (int) $type['active'] !== 1 && (int) $type['cards_ever'] === 0 && $id !== $signup];
            }

            return [
                'status' => 200,
                'types'  => $types,
                'count'  => count($types),
                'branch' => $this->scope()['branch']
            ];
        }, 'No se pudo cargar la lista de tipos de tarjeta.');
    }

    /*  La escalera de un tipo, para su tarjeta en la galeria y para «Niveles y
        beneficios»: cada nivel, del mas bajo al mas alto, con su color (sin
        color propio, el del tipo), desde cuantas compras, lo que da, los
        productos de su regalo y cuantas tarjetas activas tiene. giftGiven y
        giftRedeemed: los regalos de sus niveles dados y canjeados.
        levels [] = el tipo no tiene niveles. */
    private function levelsTile($t, array $levels, array $counts, array $items, $given) {
        return [
            'levels' => array_map(fn ($l) => [
                'id'        => (int) $l['id'],
                'name'      => (string) $l['name'],
                'color'     => $this->colorOf(trim((string) $l['color']) !== '' ? $l['color'] : $t['color']),
                'min'       => (int) $l['min_sales'],
                'from'      => (int) $l['min_sales'] === 0 ? 'Al darse de alta' : 'Desde ' . $this->levelGoalText($l['min_sales'], $t['level_metric'] ?? 'sales'),
                'benefit'   => $this->levelText($l),
                'discount'  => round((float) $l['discount_percent'], 2),
                'points'    => round((float) $l['points_percent'], 2),
                'gift'      => (string) $l['gift_name'],
                'giftItems' => $this->giftItemsText($items[(int) $l['id']] ?? []),
                'cards'     => $counts[(int) $l['id']] ?? 0
            ], $levels),
            'giftGiven'    => $given ? (int) $given['given'] : 0,
            'giftRedeemed' => $given ? (int) $given['redeemed'] : 0
        ];
    }

    // Lo que da un nivel, corto: «10 % descuento», «5 % puntos» o «Regalo: Kit VIP».
    private function levelText($l) {
        if (trim((string) $l['gift_name']) !== '') return 'Regalo: ' . trim((string) $l['gift_name']);
        if ((float) $l['discount_percent'] > 0)    return $this->percentText($l['discount_percent']) . ' descuento';
        if ((float) $l['points_percent'] > 0)      return $this->percentText($l['points_percent']) . ' puntos';

        return 'sin beneficio';
    }

    /*  Un tipo de la galeria. $month: sus ventas del mes (null = ninguna): cuantas,
        cuanto sumaron y el descuento y los puntos que dieron. Todo va como texto plano. */
    private function typeTile($t, $month) {
        return $this->stampFace($t) + [
            'id'            => (int) $t['id'],
            'name'          => (string) $t['name'],
            'color'         => $this->colorOf($t['color']),
            'discount'      => round((float) $t['discount_percent'], 2),
            'points'        => round((float) $t['points_percent'], 2),
            'benefit'       => $this->typeText($t),
            'active'        => (int) $t['active'] === 1,
            'cards'         => (int) $t['cards'],
            'sales'         => $month ? (int) $month['sales'] : 0,
            'sold'          => $month ? round((float) $month['sold'], 2) : 0,
            'discountGiven' => $month ? round((float) $month['discount'], 2) : 0,
            'pointsGiven'   => $month ? round((float) $month['points'], 2) : 0
        ];
    }

    // -- Tipos: uno --

    public function getCardType() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $type = $this->qCardType($this->postId(), $this->branchId());

            if (!$type) return $this->fail(404, 'Ese tipo de tarjeta no es de esta empresa o ya no existe.');

            return ['status' => 200, 'row' => $this->typeFormRow($type)];
        }, 'No se pudo abrir el tipo de tarjeta.');
    }

    /*  Los productos que se pueden dar de regalo: los del catálogo que vende esta
        sucursal (los mismos de Vender). Para el select del formulario del tipo. */
    public function lsGiftProducts() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $rows = $this->qCatalogProducts($this->companyId(), $this->branchId());

            return [
                'status'   => 200,
                'products' => array_map(fn ($p) => [
                    'id'    => (int) $p['id'],
                    'valor' => $p['name'] . ' · ' . money($p['price']),
                    'name'  => (string) $p['name'],
                    'price' => round((float) $p['price'], 2)
                ], $rows)
            ];
        }, 'No se pudieron cargar los productos.');
    }

    public function addCardType() {
        $fail = $this->needPoints('create') ?: $this->needBranch();
        if ($fail) return $fail;

        list($fail, $name, $discount, $points, $color, $stamps, $levels) = $this->typeFields();
        if ($fail) return $fail;

        list($fail, $look) = $this->lookInput();
        if ($fail) return $fail;

        if ($look['design'] === 'image' && !$look['bg']) return $this->fail(422, 'Sube la imagen de fondo o elige otro estilo.');

        return $this->attempt(function () use ($name, $discount, $points, $color, $stamps, $levels, $look) {
            return $this->withTypeImages(function (&$moved, &$old) use ($name, $discount, $points, $color, $stamps, $levels, $look) {
                $taken = $this->qCardTypeNameTaken($this->branchId(), $name, 0);

                if ($taken) return $this->fail(409, "Ya hay una tarjeta llamada {$taken['name']} en esta empresa.");

                $fail = $this->typeLinksFail($levels);
                if ($fail) return $fail;

                $this->must($this->qCreateCardType([
                    'values' => ['name', 'discount_percent', 'points_percent', 'stamp_amount', 'stamp_goal', 'reward_name', 'reward_value', 'stamp_icon', 'color', 'design', 'orientation', 'face', 'scan_code', 'level_metric', 'branch_id', 'active'],
                    'data'   => array_merge([$name, $discount, $points], $stamps, [$color, $look['design'], $look['orientation'], $look['face'], $look['code'], $levels ? $this->levelMetricInput() : 'sales', $this->branchId(), 1])
                ]), 'addCardType');

                $id = $this->qLastInsertId();
                if ($id <= 0) throw new RuntimeException('addCardType: sin id');

                if ($levels) $this->qSaveTypeLevels($id, $levels);

                $this->saveTypeImages($id, $look, null, $moved, $old);

                return $this->ok($this->typeSavedText('Tarjeta creada.', $levels, 0), ['id' => $id]);
            });
        }, 'No se pudo guardar la tarjeta.');
    }

    /*  El cambio vale para las ventas siguientes: las ya cobradas guardan su propio
        descuento. Los regalos ya ganados se quedan con lo que traían ese día.
        Con niveles (o al quitarlos), sus tarjetas quedan en el nivel que les toca hoy. */
    public function editCardType() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        list($fail, $name, $discount, $points, $color, $stamps, $levels) = $this->typeFields();
        if ($fail) return $fail;

        list($fail, $look) = $this->lookInput();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id, $name, $discount, $points, $color, $stamps, $levels, $look) {
            return $this->withTypeImages(function (&$moved, &$old) use ($id, $name, $discount, $points, $color, $stamps, $levels, $look) {
                $type = $this->qCardType($id, $this->branchId());

                if (!$type) return $this->fail(404, 'Ese tipo de tarjeta no es de esta empresa o ya no existe.');

                $taken = $this->qCardTypeNameTaken($this->branchId(), $name, $id);

                if ($taken) return $this->fail(409, "Ya hay una tarjeta llamada {$taken['name']} en esta empresa.");

                $fail = $this->typeLinksFail($levels);
                if ($fail) return $fail;

                $keepsBg = !$look['dropBg'] && trim((string) $type['bg_image']) !== '';

                if ($look['design'] === 'image' && !$look['bg'] && !$keepsBg) return $this->fail(422, 'Sube la imagen de fondo o elige otro estilo.');

                $this->must($this->qUpdateCardType([
                    'values' => ['name', 'discount_percent', 'points_percent', 'stamp_amount', 'stamp_goal', 'reward_name', 'reward_value', 'stamp_icon', 'color', 'design', 'orientation', 'face', 'scan_code', 'level_metric', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => array_merge([$name, $discount, $points], $stamps, [$color, $look['design'], $look['orientation'], $look['face'], $look['code'], $levels ? $this->levelMetricInput() : 'sales', $id])
                ]), 'editCardType');

                $this->qSaveTypeLevels($id, $levels);

                $this->saveTypeImages($id, $look, $type, $moved, $old);

                $placed = $this->loyaltyPlaceType($id);

                return $this->ok($this->typeSavedText('Tarjeta actualizada.', $levels, $placed), ['id' => $id]);
            });
        }, 'No se pudo guardar la tarjeta.');
    }

    // El aviso al guardar un tipo: cuántas tarjetas cambiaron de nivel y si Niveles está apagado (no suben solas).
    private function typeSavedText($text, array $levels, $moved) {
        if (!$levels) return $text;

        if ($moved > 0) $text .= ' ' . $this->countText($moved, 'tarjeta cambió', 'tarjetas cambiaron') . ' de nivel.';

        if ((int) $this->qLoyaltySetting($this->companyId())['levels_enabled'] !== 1) {
            $text .= ' Niveles está apagado en Programa: las tarjetas no suben solas hasta encenderlo.';
        }

        return $text;
    }

    /*  Lo que se revisa contra la base antes de guardar un tipo: que los
        productos de los regalos de sus niveles se vendan en esta sucursal.
        null = todo bien. */
    private function typeLinksFail(array $levels) {
        foreach ($levels as $level) {
            if (!$level['gift']) continue;

            foreach ($level['gift']['items'] as $item) {
                if (!$this->qGetCatalogProduct($item['product_id'], $this->companyId(), $this->branchId())) {
                    return $this->fail(422, "El regalo de {$level['name']} trae un producto que ya no está en el catálogo de esta sucursal. Quítalo y elige otro.");
                }
            }
        }

        return null;
    }

    // -- Tipos: el diseño (estilo, forma, fondo y logo) --

    /*  Cómo se ve el tipo: [respuesta de error | null, look]. look: design
        (solid | gradient | image), orientation (horizontal | vertical), bg,
        logo y header (la imagen subida ya revisada, ['tmp', 'ext'], o null) y
        dropBg / dropLogo / dropHeader (quitar la que tenía). Que «imagen»
        traiga fondo lo revisan addCardType y editCardType (al editar puede
        quedarse el de antes). */
    private function lookInput() {
        $design      = $this->post('design', 'solid');
        $orientation = $this->post('orientation', 'horizontal');
        $face        = $this->post('face', 'full');
        $code        = $this->post('scan_code', 'qr');

        if (!in_array($design, ['solid', 'gradient', 'image'], true))   return [$this->fail(422, 'Elige el estilo de la tarjeta: sólido, degradado o imagen.'), null];
        if (!in_array($orientation, ['horizontal', 'vertical'], true)) return [$this->fail(422, 'Elige si la tarjeta va horizontal o vertical.'), null];
        if (!in_array($face, ['full', 'formal'], true))                return [$this->fail(422, 'Elige qué enseña la tarjeta: su beneficio o formal.'), null];
        if (!in_array($code, ['qr', 'barcode', 'both'], true))         return [$this->fail(422, 'Elige el código de la tarjeta: QR, de barras o los dos.'), null];

        $look = [
            'design'      => $design,
            'orientation' => $orientation,
            'face'        => $face,
            'code'        => $code,
            'dropBg'      => $this->post('bg_drop') === '1',
            'dropLogo'    => $this->post('logo_drop') === '1',
            'dropHeader'  => $this->post('header_drop') === '1'
        ];

        foreach (['bg' => ['bg_file', 'La imagen de fondo'], 'logo' => ['logo_file', 'El logo'], 'header' => ['header_file', 'El encabezado']] as $key => [$field, $label]) {
            $image = $this->typeImageInput($field, $label);

            if (isset($image['status'])) return [$image, null];

            $look[$key] = $image;
        }

        return [null, $look];
    }

    /*  Una imagen del diseño que mandó el asistente: JPG, PNG o WebP (se lee del
        contenido, no del nombre) de hasta IMAGE_MAX. ['tmp', 'ext'], null si no
        vino o la respuesta 422. */
    private function typeImageInput($field, $label) {
        $file = $_FILES[$field] ?? null;

        if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) return null;

        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > self::IMAGE_MAX) {
            return $this->fail(422, "{$label} pesa más de 2 MB: usa una más ligera.");
        }

        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) return $this->fail(422, "{$label} no se recibió bien. Vuelve a subir el archivo.");

        $info = @getimagesize($file['tmp_name']);
        $ext  = $info ? (self::IMAGE_TYPES[$info[2]] ?? null) : null;

        if (!$ext) return $this->fail(422, "{$label} va en JPG, PNG o WebP.");

        return ['tmp' => $file['tmp_name'], 'ext' => $ext];
    }

    /*  Guarda un tipo con sus imágenes: $fn corre dentro de la transacción y
        recibe $moved (los archivos que ya subió) y $old (los que deja sin
        uso). Si truena o no se guarda, se borran los subidos; si se guarda,
        los viejos. Los dos son nombres de pro/uploads/lealtad/. */
    private function withTypeImages(callable $fn) {
        $moved = [];
        $old   = [];

        try {
            $done = $this->transaction(function () use ($fn, &$moved, &$old) {
                return $fn($moved, $old);
            });
        } catch (Throwable $e) {
            foreach ($moved as $name) $this->dropTypeImage($name);

            throw $e;
        }

        $saved = is_array($done) && (int) ($done['status'] ?? 0) === 200;

        foreach ($saved ? $old : $moved as $name) $this->dropTypeImage($name);

        return $done;
    }

    /*  El fondo, el logo y el encabezado de un tipo ya guardado: la imagen
        nueva va a pro/uploads/lealtad/ con nombre del servidor
        (t<id>-bg-<azar>.webp) y la que tenía pasa a $old; «quitar» deja la
        columna en NULL. Solo escribe las columnas que cambian. $type: la fila
        de antes (null en un alta). */
    private function saveTypeImages($id, array $look, $type, array &$moved, array &$old) {
        $set = [];

        foreach (['bg' => ['bg_image', 'dropBg'], 'logo' => ['logo_image', 'dropLogo'], 'header' => ['header_image', 'dropHeader']] as $key => [$column, $drop]) {
            $had = $type ? basename(trim((string) $type[$column])) : '';

            if ($look[$key]) {
                $dir  = $this->typeImageDir();
                $name = 't' . $id . '-' . $key . '-' . bin2hex(random_bytes(5)) . '.' . $look[$key]['ext'];

                if (!is_dir($dir) && !mkdir($dir, 0755, true))                  throw new RuntimeException("imagen del tipo: no se pudo crear {$dir}");
                if (!move_uploaded_file($look[$key]['tmp'], $dir . $name)) throw new RuntimeException("imagen del tipo: no se guardó {$name}");

                $moved[]      = $name;
                $set[$column] = $name;
            } elseif ($look[$drop] && $had !== '') {
                $set[$column] = null;
            } else {
                continue;
            }

            if ($had !== '') $old[] = $had;
        }

        if (!$set) return;

        $this->must($this->qUpdateCardType([
            'values' => array_keys($set),
            'where'  => ['id'],
            'data'   => array_merge(array_values($set), [$id])
        ]), 'imagen del tipo');
    }

    private function typeImageDir() {
        return __DIR__ . '/../../../uploads/lealtad/';
    }

    // Borra un archivo de pro/uploads/lealtad/. basename(): solo de esa carpeta.
    private function dropTypeImage($name) {
        $name = basename(trim((string) $name));

        if ($name === '') return;

        $file = $this->typeImageDir() . $name;

        if (is_file($file)) @unlink($file);
    }

    // Al desactivar un tipo, sus tarjetas dejan de leerse en Vender (no se tocan).
    public function statusCardType() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id     = $this->postId();
        $active = $this->post('active') === '1' ? 1 : 0;

        return $this->attempt(function () use ($id, $active) {
            return $this->transaction(function () use ($id, $active) {
                $type = $this->qCardType($id, $this->branchId());

                if (!$type) return $this->fail(404, 'Ese tipo de tarjeta no es de esta empresa o ya no existe.');

                if ((int) $type['active'] === $active) {
                    return $this->ok($active === 1 ? 'La tarjeta ya estaba activa.' : 'La tarjeta ya estaba inactiva.', ['id' => $id]);
                }

                $this->must($this->qUpdateCardType([
                    'values' => ['active', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$active, $id]
                ]), 'statusCardType');

                return $this->ok($active === 1 ? 'Tarjeta reactivada.' : 'Tarjeta desactivada.', ['id' => $id]);
            });
        }, 'No se pudo cambiar el estado de la tarjeta.');
    }

    /*  Borra un tipo inactivo que nunca dio una tarjeta (con sus niveles). Con
        tarjetas, aunque sean viejas, no: sus ventas y su historial lo usan.
        Tampoco el tipo que se da al registrarse. Lo pide el permiso de editar:
        Mis tarjetas no tiene uno de borrar. Sus imagenes se borran al final,
        ya confirmado el borrado. */
    public function deleteCardType() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $type = $this->qCardType($id, $this->branchId());

            if (!$type) return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');

            if ((int) $type['active'] === 1) return $this->fail(409, 'Solo se borra una tarjeta inactiva. Desactívala primero.');

            if ($this->qCardTypeCardsEver($id) > 0) {
                return $this->fail(409, 'Esta tarjeta ya la tienen clientes: no se puede borrar. Déjala inactiva.');
            }

            if ((int) $this->qLoyaltySetting($this->companyId())['signup_type_id'] === $id) {
                return $this->fail(409, 'Es la tarjeta que se da al registrarse. Cámbiala en Lealtad › Programa antes de borrarla.');
            }

            $this->transaction(function () use ($id) {
                $this->must($this->qDeleteCardType($id), 'deleteCardType');
            });

            foreach (['bg_image', 'logo_image', 'header_image'] as $col) $this->dropTypeImage($type[$col]);

            return $this->ok('Tarjeta borrada.', ['id' => $id]);
        }, 'No se pudo borrar la tarjeta.');
    }

    // -- Lotes de tarjetas para imprenta --

    /*  Los lotes de una tarjeta (card_batch): cuántas trae cada uno y cuántas
        se entregaron. Pide 'show'. */
    public function lsCardBatches() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        $typeId = $this->postId('type_id');

        return $this->attempt(function () use ($typeId) {
            $type = $this->qCardType($typeId, $this->branchId());

            if (!$type) return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');

            return [
                'status'  => 200,
                'type'    => ['id' => (int) $type['id'], 'name' => (string) $type['name'], 'active' => (int) $type['active'] === 1],
                'batches' => array_map(fn ($b) => [
                    'id'        => (int) $b['id'],
                    'qty'       => (int) $b['qty'],
                    'delivered' => (int) $b['delivered'],
                    'date'      => date('d/m/Y', strtotime((string) $b['created_at'])),
                    'branch'    => (string) $b['branch']
                ], $this->qCardBatches($typeId, $this->branchId()))
            ];
        }, 'No se pudieron cargar los lotes.');
    }

    /*  Un lote nuevo: qty tarjetas de esa tarjeta, cada una con su número de 8
        dígitos y su enlace (el QR del reverso), INACTIVAS: no sirven en Vender
        hasta que recepción las entrega (deliverBatchCard). Pide 'update'. */
    public function addCardBatch() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $typeId = $this->postId('type_id');
        $qty    = (int) $this->post('qty', '0');

        if ((string) $qty !== $this->post('qty') || $qty < 1 || $qty > self::MAX_BATCH) return $this->fail(422, 'El lote lleva de 1 a ' . self::MAX_BATCH . ' tarjetas.');

        return $this->attempt(function () use ($typeId, $qty) {
            $type = $this->qCardType($typeId, $this->branchId());

            if (!$type)                      return $this->fail(404, 'Esa tarjeta no es de esta empresa o ya no existe.');
            if ((int) $type['active'] !== 1) return $this->fail(409, 'Esa tarjeta está inactiva: actívala antes de imprimir un lote.');

            $branchId = $this->branchId();

            $batchId = $this->transaction(function () use ($typeId, $qty, $branchId) {
                $this->must($this->qCreateCardBatch([
                    'values' => ['branch_id', 'card_type_id', 'qty', 'created_user_id', 'created_at'],
                    'data'   => [$branchId, $typeId, $qty, $this->userId() ?: null, date('Y-m-d H:i:s')]
                ]), 'addCardBatch');

                $id = $this->qLastInsertId();
                if ($id <= 0) throw new RuntimeException('addCardBatch: sin id');

                for ($i = 0; $i < $qty; $i++) {
                    $this->must($this->qCreateCard([
                        'values' => ['number', 'token', 'branch_id', 'card_type_id', 'batch_id', 'active'],
                        'data'   => [$this->loyaltyFreshNumber($branchId), $this->loyaltyFreshToken(), $branchId, $typeId, $id, 0]
                    ]), 'addCardBatch tarjeta');
                }

                return $id;
            });

            return $this->ok($this->countText($qty, 'tarjeta lista', 'tarjetas listas') . ' para imprimir. Quedan inactivas hasta entregarlas.', $this->batchReply($batchId));
        }, 'No se pudo crear el lote.');
    }

    // Un lote para imprimir o descargar: sus números y el enlace de cada tarjeta. Pide 'show'.
    public function getCardBatch() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            if (!$this->qCardBatch($id, $this->branchId())) return $this->fail(404, 'Ese lote no es de esta empresa o ya no existe.');

            return ['status' => 200] + $this->batchReply($id);
        }, 'No se pudo abrir el lote.');
    }

    /*  Entregar una tarjeta de un lote: recepción lee su código de barras (o
        escribe el número). Se activa y queda con un cliente: el del WhatsApp
        que dé, si ya era cliente, o uno nuevo («Cliente 4821 7730», con ese
        WhatsApp si lo dio). Desde ahí sirve al pagar y su QR abre su tarjeta
        digital. Pide 'update'. */
    public function deliverBatchCard() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $number = strtoupper((string) preg_replace('/\s+/u', '', $this->post('number')));
        $raw    = $this->post('phone');
        $phone  = $raw !== '' ? $this->loyaltyPhone($raw) : '';

        if ($number === '')               return $this->fail(422, 'Lee el código de la tarjeta o escribe su número.');
        if ($raw !== '' && $phone === '') return $this->fail(422, 'Revisa el WhatsApp: 10 dígitos, o déjalo vacío.');

        return $this->attempt(function () use ($number, $phone) {
            $card = $this->qBatchCardByNumber($number, $this->branchId());

            if (!$card) return $this->fail(404, "La {$number} no es de un lote impreso de esta empresa.");
            if ((int) $card['active'] === 1 || $card['customer_id'] !== null) return $this->fail(409, "La tarjeta {$number} ya se entregó.");
            if ((int) $card['type_active'] !== 1) return $this->fail(409, "{$card['type']} está inactiva: actívala en Mis tarjetas para entregar sus tarjetas.");

            $branchId = $this->branchId();
            $spaced   = trim(chunk_split($number, 4, ' '));

            $this->transaction(function () use ($card, $phone, $branchId, $spaced) {
                $found = $phone !== '' ? $this->qSignupCustomer($branchId, $phone) : null;

                if ($found) {
                    $customerId = (int) $found['id'];
                } else {
                    $this->must($this->qCreateCustomer([
                        'values' => ['name', 'phone', 'branch_id', 'active'],
                        'data'   => ['Cliente ' . $spaced, $phone !== '' ? $phone : null, $branchId, 1]
                    ]), 'deliverBatchCard cliente');

                    $customerId = $this->qLastInsertId();
                    if ($customerId <= 0) throw new RuntimeException('deliverBatchCard: cliente sin id');
                }

                $this->must($this->qUpdateCard([
                    'values' => ['customer_id', 'active', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$customerId, 1, (int) $card['id']]
                ]), 'deliverBatchCard');

                $this->loyaltyPlaceCard($branchId, (int) $card['id']);
            });

            return $this->ok("Tarjeta {$spaced} entregada: ya sirve al pagar.", ['number' => $number, 'type' => (string) $card['type']]);
        }, 'No se pudo entregar la tarjeta.');
    }

    // Lo que necesita la impresión: la tarjeta (nombre, color y logo), la empresa y cada número con su enlace.
    private function batchReply($id) {
        $batch = $this->qCardBatch($id, $this->branchId());
        $type  = $this->qCardType((int) $batch['card_type_id'], $this->branchId());
        $look  = $type ? $this->loyaltyLook($type) : ['logo' => ''];
        $cards = $this->qBatchCards($id);

        return [
            'batch'   => ['id' => (int) $batch['id'], 'qty' => (int) $batch['qty'], 'date' => date('d/m/Y', strtotime((string) $batch['created_at']))],
            'type'    => ['name' => $type ? (string) $type['name'] : '', 'color' => $this->colorOf($type['color'] ?? ''), 'logo' => (string) $look['logo']],
            'company' => (string) $this->scope()['company'],
            'cards'   => array_map(fn ($c) => [
                'number'    => (string) $c['number'],
                'url'       => $c['token'] !== '' ? $this->loyaltyPublicUrl('tarjeta.php', $c['token']) : '',
                'delivered' => (int) $c['active'] === 1 || $c['customer_id'] !== null
            ], $cards)
        ];
    }

    // -- Tipos de tarjeta (Lealtad › Tipos de tarjeta) --

    /*  Los tipos de la empresa (card_template): los moldes con que nace una
        tarjeta en «Nueva tarjeta» de Mis tarjetas (cómo premia, con qué % arranca
        y su color). Ninguna tarjeta queda atada a su tipo: cambiarlo o borrarlo
        no toca las que ya nacieron de él.
        status 'all' = todos (el administrador); si no, solo los activos (el
        paso 1 del asistente). Lo demás (abrir, agregar, cambiar, activar y
        borrar) es protected: solo lo despacha ctrl-tipos.php, con el permiso
        de Tipos de tarjeta. */
    public function lsCardTemplates() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        $active = $this->post('status', '1') === 'all' ? null : 1;

        return $this->attempt(function () use ($active) {
            return [
                'status'    => 200,
                'templates' => array_map(fn ($t) => $this->templateRow($t), $this->qCardTemplates($this->branchId(), $active))
            ];
        }, 'No se pudo cargar la lista de tipos de tarjeta.');
    }

    protected function getCardTemplate() {
        $fail = $this->needPoints('show') ?: $this->needBranch();
        if ($fail) return $fail;

        return $this->attempt(function () {
            $row = $this->qCardTemplate($this->postId(), $this->branchId());

            if (!$row) return $this->fail(404, 'Ese tipo no es de esta empresa o ya no existe.');

            return ['status' => 200, 'row' => $this->templateRow($row)];
        }, 'No se pudo abrir el tipo de tarjeta.');
    }

    protected function addCardTemplate() {
        $fail = $this->needPoints('create') ?: $this->needBranch();
        if ($fail) return $fail;

        list($fail, $name, $kind, $percent, $color) = $this->templateFields();
        if ($fail) return $fail;

        return $this->attempt(function () use ($name, $kind, $percent, $color) {
            return $this->transaction(function () use ($name, $kind, $percent, $color) {
                $taken = $this->qCardTemplateNameTaken($this->branchId(), $name, 0);

                if ($taken) return $this->fail(409, "Ya hay un tipo llamado {$taken['name']} en esta empresa.");

                $this->must($this->qCreateCardTemplate([
                    'values' => ['branch_id', 'name', 'kind', 'percent', 'color', 'active', 'created_at'],
                    'data'   => [$this->branchId(), $name, $kind, $percent, $color, 1, date('Y-m-d H:i:s')]
                ]), 'addCardTemplate');

                $id = $this->qLastInsertId();
                if ($id <= 0) throw new RuntimeException('addCardTemplate: sin id');

                return $this->ok('Tipo agregado: ya sale al crear una tarjeta.', ['id' => $id]);
            });
        }, 'No se pudo guardar el tipo de tarjeta.');
    }

    // Cambiar un tipo no toca las tarjetas que ya nacieron de él: solo las que se creen después.
    protected function editCardTemplate() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        list($fail, $name, $kind, $percent, $color) = $this->templateFields();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id, $name, $kind, $percent, $color) {
            return $this->transaction(function () use ($id, $name, $kind, $percent, $color) {
                if (!$this->qCardTemplate($id, $this->branchId())) return $this->fail(404, 'Ese tipo no es de esta empresa o ya no existe.');

                $taken = $this->qCardTemplateNameTaken($this->branchId(), $name, $id);

                if ($taken) return $this->fail(409, "Ya hay un tipo llamado {$taken['name']} en esta empresa.");

                $this->must($this->qUpdateCardTemplate([
                    'values' => ['name', 'kind', 'percent', 'color', 'updated_at'],
                    'where'  => ['id'],
                    'data'   => [$name, $kind, $percent, $color, date('Y-m-d H:i:s'), $id]
                ]), 'editCardTemplate');

                return $this->ok('Tipo actualizado. Las tarjetas que ya creaste no cambian.', ['id' => $id]);
            });
        }, 'No se pudo guardar el tipo de tarjeta.');
    }

    // Un tipo inactivo ya no sale en «Nueva tarjeta»; las tarjetas que nacieron de él siguen igual.
    protected function statusCardTemplate() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id     = $this->postId();
        $active = $this->post('active') === '1' ? 1 : 0;

        return $this->attempt(function () use ($id, $active) {
            return $this->transaction(function () use ($id, $active) {
                $row = $this->qCardTemplate($id, $this->branchId());

                if (!$row) return $this->fail(404, 'Ese tipo no es de esta empresa o ya no existe.');

                if ((int) $row['active'] !== $active) {
                    $this->must($this->qUpdateCardTemplate([
                        'values' => ['active', 'updated_at'],
                        'where'  => ['id'],
                        'data'   => [$active, date('Y-m-d H:i:s'), $id]
                    ]), 'statusCardTemplate');
                }

                return $this->ok($active === 1 ? 'Tipo activado: sale al crear una tarjeta.' : 'Tipo desactivado: ya no sale al crear una tarjeta.', ['id' => $id]);
            });
        }, 'No se pudo cambiar el estado del tipo.');
    }

    // Borrar un tipo no toca ninguna tarjeta (ninguna guarda de qué tipo nació). Lo pide el permiso de cambiar, como en Mis tarjetas.
    protected function deleteCardTemplate() {
        $fail = $this->needPoints('update') ?: $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();

        return $this->attempt(function () use ($id) {
            $row = $this->qCardTemplate($id, $this->branchId());

            if (!$row) return $this->fail(404, 'Ese tipo no es de esta empresa o ya no existe.');

            $this->transaction(function () use ($id) {
                $this->must($this->qDeleteCardTemplate($id), 'deleteCardTemplate');
            });

            return $this->ok('Tipo borrado.', ['id' => $id]);
        }, 'No se pudo borrar el tipo de tarjeta.');
    }

    /*  [respuesta de error | null, nombre, kind, %, color] de un tipo. El %
        solo en descuento y puntos (mayor a 0, hasta 100); en sellos y niveles
        va NULL: esos se arman en el asistente al crear la tarjeta. */
    private function templateFields() {
        $name    = trim((string) preg_replace('/\s+/u', ' ', $this->post('name')));
        $kind    = (string) $this->post('kind');
        $percent = $this->percentOf($this->post('percent'));
        $color   = strtoupper(trim((string) $this->post('color')));
        $bad     = function ($text) { return [$this->fail(422, $text), '', '', null, '']; };

        if ($name === '')                                                  return $bad('Escribe el nombre del tipo.');
        if ($this->tooLong($name, self::MAX_NAME))                         return $bad('El nombre admite hasta ' . self::MAX_NAME . ' caracteres.');
        if (!in_array($kind, ['discount', 'points', 'stamps', 'levels'], true)) return $bad('Elige cómo premia: descuento, puntos, sellos o niveles.');
        if (!preg_match('/^#[0-9A-F]{6}$/', $color))                       return $bad('El color va como # y 6 letras o números, por ejemplo #003360.');

        if ($kind === 'discount' || $kind === 'points') {
            if ($percent === null || $percent <= 0) return $bad($kind === 'points' ? 'Pon cuánto da en puntos: mayor a 0 % y hasta 100 %.' : 'Pon cuánto descuenta: mayor a 0 % y hasta 100 %.');
        } else {
            $percent = null;
        }

        return [null, $name, $kind, $percent, $color];
    }

    // Un tipo para la pantalla: lo que pinta su tarjeta de muestra y lo que trae el asistente.
    private function templateRow($t) {
        return [
            'id'      => (int) $t['id'],
            'name'    => (string) $t['name'],
            'kind'    => (string) $t['kind'],
            'percent' => round((float) $t['percent'], 2),
            'color'   => $this->colorOf($t['color']),
            'active'  => (int) $t['active'] === 1
        ];
    }

    // -- Complements --

    private function needPoints($action) {
        if (Permission::can(static::PAGE, $action)) return null;

        $whats = [
            self::POINTS        => ['show' => 'ver tarjetas y puntos', 'create' => 'agregar tarjetas ni tipos de tarjeta', 'update' => 'editar tarjetas ni tipos de tarjeta'],
            'lealtad-clientes'  => ['show' => 'ver las tarjetas de los clientes', 'create' => 'dar de alta tarjetas ni clientes', 'update' => 'editar las tarjetas de los clientes'],
            self::TEMPLATES     => ['show' => 'ver los tipos de tarjeta', 'create' => 'agregar tipos de tarjeta', 'update' => 'cambiar los tipos de tarjeta'],
            'lealtad-programa'  => ['show' => 'ver el programa de lealtad', 'update' => 'cambiar el programa de lealtad']
        ];
        $what  = $whats[static::PAGE] ?? [];

        $text = isset($what[$action]) ? $what[$action] : 'hacer esto';

        return ['status' => 403, 'message' => "Tu rol no tiene permiso para {$text} en esta sucursal.", 'row' => []];
    }

    // Filtro «Estado» de las dos listas: 1 activos, 0 inactivos, null todos.
    private function statusFilter() {
        $status = $this->post('status', '1');

        return $status === 'all' ? null : ($status === '0' ? 0 : 1);
    }

    // Filtro «Tipo» de la lista de tarjetas: un id o null (todos).
    private function typeFilter() {
        $type = $this->post('type', 'all');

        return ctype_digit($type) && (int) $type > 0 ? (int) $type : null;
    }

    // Opciones del filtro «Tipo»: todos los tipos de la empresa, los inactivos marcados. option_select pinta valor como HTML.
    private function typeFilterOptions($types) {
        return array_map(fn ($t) => [
            'id'    => (int) $t['id'],
            'valor' => h($t['name']) . ((int) $t['active'] === 1 ? '' : ' (inactivo)')
        ], $types);
    }

    // [desde, hasta) del mes de hoy, para comparar con created_at.
    private function monthRange() {
        return [date('Y-m-01 00:00:00'), date('Y-m-01 00:00:00', strtotime('first day of next month'))];
    }

    // «noviembre de 2026»
    private function monthLabel() {
        $months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        return $months[(int) date('n') - 1] . ' de ' . date('Y');
    }

    // «1 venta» o «3 ventas».
    private function countText($count, $one, $many) {
        return $count . ' ' . ($count === 1 ? $one : $many);
    }

    // [respuesta de error | null, numero, titular, tipo, cliente] ya limpios.
    private function cardFields() {
        $number     = strtoupper((string) preg_replace('/\s+/u', '', $this->post('number')));
        $holder     = trim((string) preg_replace('/\s+/u', ' ', $this->post('holder')));
        $typeId     = $this->postId('card_type_id');
        $customerId = $this->selectOrNull('customer_id');
        $max        = self::MAX_NUMBER;

        if ($number === '') return [$this->fail(422, 'Escribe o lee el número de la tarjeta.'), '', null, 0, null];

        if (!preg_match('/^[A-Z0-9-]{3,' . $max . '}$/', $number)) {
            return [$this->fail(422, "El número lleva de 3 a {$max} letras, números o guiones (sin acentos ni otros signos)."), '', null, 0, null];
        }

        if ($this->tooLong($holder, self::MAX_HOLDER)) return [$this->fail(422, 'El titular admite hasta ' . self::MAX_HOLDER . ' caracteres.'), '', null, 0, null];
        if ($typeId <= 0)                              return [$this->fail(422, 'Elige el tipo de tarjeta.'), '', null, 0, null];

        return [null, $number, $holder === '' ? null : $holder, $typeId, $customerId];
    }

    /*  El tipo y el cliente tienen que ser de la empresa y estar activos.
        Los que la tarjeta ya traia se respetan aunque hoy esten inactivos. */
    private function linksFail($typeId, $customerId, $card) {
        $branchId = (int) $this->branchId();
        $type     = $this->qCardType($typeId, $branchId);
        $sameType = $card && (int) $card['card_type_id'] === (int) $typeId;

        if (!$type) return $this->fail(404, 'Ese tipo de tarjeta no es de esta empresa o ya no existe.');

        if ((int) $type['active'] !== 1 && !$sameType) {
            return $this->fail(409, "El tipo {$type['name']} está inactivo. Actívalo o elige otro.");
        }

        if ($customerId === null) return null;

        $customer = $this->qGetCustomer($customerId);
        $same     = $card && (int) $card['customer_id'] === (int) $customerId;

        if (!$customer) return $this->fail(404, 'Ese cliente ya no existe.');

        if ($same) return null;

        if ((int) $customer['company_id'] !== (int) $this->companyId()) return $this->fail(404, 'Ese cliente no es de esta empresa.');
        if ((int) $customer['active'] !== 1)                            return $this->fail(409, 'Ese cliente está inactivo. Reactívalo en Clientes o elige otro.');

        return null;
    }

    /*  [respuesta de error | null, nombre, descuento, puntos, color, sellos, niveles] ya limpios.
        Un solo beneficio: descuento, puntos, sellos o niveles; los otros en 0.
        sellos = [$ por sello, meta, premio, valor del premio, icono]; sin sellos, los 5 en NULL.
        Color vacio = NULL (celeste por defecto). niveles = [] (el tipo no tiene)
        o su escalera de levelsInput(); con niveles, el color del tipo es el de
        su primer nivel. Que los productos de los regalos se vendan aqui lo
        revisa typeLinksFail. */
    private function typeFields() {
        $name     = trim((string) preg_replace('/\s+/u', ' ', $this->post('name')));
        $discount = $this->percentOf($this->post('discount_percent'));
        $points   = $this->percentOf($this->post('points_percent'));
        $goal     = $this->post('stamp_goal') === '' ? 0 : $this->intOf($this->post('stamp_goal'));
        $color    = strtoupper(trim((string) $this->post('color')));
        $none     = [null, null, null, null, null];
        $bad      = function ($text) use ($none) { return [$this->fail(422, $text), '', 0, 0, null, $none, []]; };
        $levels   = $this->levelsInput();

        if (isset($levels['status'])) return [$levels, '', 0, 0, null, $none, []];

        if ($levels && ($discount > 0 || $points > 0 || $goal > 0)) return $bad('Un tipo con niveles da lo de cada nivel: deja en 0 su descuento, sus puntos y sus sellos.');

        if ($name === '')                           return $bad('Escribe el nombre de la tarjeta.');
        if ($this->tooLong($name, self::MAX_NAME))  return $bad('El nombre admite hasta ' . self::MAX_NAME . ' caracteres.');
        if ($discount === null)                     return $bad('El descuento va de 0 a 100, con hasta 2 decimales.');
        if ($points === null)                       return $bad('Los puntos van de 0 a 100, con hasta 2 decimales.');
        if ($goal === null || $goal < 0)            return $bad('Los sellos para el premio van en número entero.');

        $stamps = $none;

        if ($goal > 0) {
            $amount = $this->amountOf($this->post('stamp_amount'), 0, 2);
            $reward = trim((string) preg_replace('/\s+/u', ' ', $this->post('reward_name')));
            $value  = $this->amountOf($this->post('reward_value'), 0, 2);
            $icon   = strtolower(trim((string) $this->post('stamp_icon')));
            $max    = self::MAX_MONEY;

            if ($discount > 0 || $points > 0)                     return $bad('Una tarjeta da descuento, puntos o sellos: uno solo.');
            if ($goal < self::MIN_GOAL || $goal > self::MAX_GOAL) return $bad('Los sellos para el premio van de ' . self::MIN_GOAL . ' a ' . self::MAX_GOAL . '.');
            if ($amount === null || $amount <= 0 || $amount > $max) return $bad('Pon cuántos pesos dan un sello: más de $0.');
            if ($reward === '')                                   return $bad('Escribe el premio, por ejemplo «Café gratis».');
            if ($this->tooLong($reward, self::MAX_NAME))          return $bad('El premio admite hasta ' . self::MAX_NAME . ' caracteres.');
            if ($value === null || $value <= 0 || $value > $max)  return $bad('Pon el valor del premio (lo más que descuenta): más de $0.');

            // El icono es un nombre de Lucide («coffee», «cake-slice»). Vacío = círculo liso.
            if ($icon !== '' && !preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $icon)) return $bad('Ese icono no es válido: elígelo de la lista.');
            if (strlen($icon) > 40)                                             return $bad('Ese icono no es válido: elígelo de la lista.');

            $stamps = [$amount, $goal, $reward, $value, $icon === '' ? null : $icon];
        } elseif (!$levels) {
            if ($discount > 0 && $points > 0)   return $bad('Una tarjeta da descuento o da puntos, no los dos. Elige uno.');
            if ($discount <= 0 && $points <= 0) return $bad('Pon un porcentaje mayor a 0: si no, la tarjeta no hace nada.');
        }

        // Con niveles, la tarjeta del tipo se pinta del color de su primer nivel (ahí nace).
        if ($levels && $levels[0]['color'] !== null) $color = $levels[0]['color'];

        if ($color !== '' && !preg_match('/^#[0-9A-F]{6}$/', $color)) {
            return $bad('El color va como # y 6 letras o números, por ejemplo ' . self::CARD_COLOR . '.');
        }

        return [null, $name, $discount, $points, $color === '' ? null : $color, $stamps, $levels];
    }

    /*  La escalera que mandó el formulario (levels, JSON [{id, name, color,
        min_sales, benefit: discount | points | gift, percent, gift_name,
        gift_items: [{product_id, qty}]}]). Vacío = el tipo no tiene niveles.
        Revisa: de MIN_LEVELS a MAX_LEVELS niveles, nombres sin repetir,
        compras enteras sin repetir (la más baja puede ser 0 = al darse de
        alta, o más: antes la tarjeta no da nada), y que cada nivel dé una
        sola cosa. Devuelve los niveles del menor al
        mayor ({id, name, color, min_sales, discount, points, gift}) o la respuesta 422. */
    private function levelsInput() {
        if (trim((string) $this->post('levels')) === '') return [];

        $list   = $this->postedJson('levels');
        $broken = 'Los niveles llegaron mal. Recarga la página e intenta de nuevo.';
        $metric = $this->levelMetricInput();
        $max    = $metric === 'spend' ? self::MAX_SPEND : self::MAX_SALES;
        $unit   = ['visits' => 'las visitas', 'spend' => 'los pesos'][$metric] ?? 'las compras';

        if (!is_array($list)) return $this->fail(422, $broken);
        if (!$list)           return [];

        if (count($list) < self::MIN_LEVELS) return $this->fail(422, 'Una escalera lleva al menos ' . self::MIN_LEVELS . ' niveles.');
        if (count($list) > self::MAX_LEVELS) return $this->fail(422, 'Una escalera admite hasta ' . self::MAX_LEVELS . ' niveles.');

        $levels = [];
        $names  = [];
        $mins   = [];

        foreach (array_values($list) as $i => $raw) {
            if (!is_array($raw)) return $this->fail(422, $broken);

            $name    = trim((string) preg_replace('/\s+/u', ' ', (string) ($raw['name'] ?? '')));
            $color   = strtoupper(trim((string) ($raw['color'] ?? '')));
            $min     = $this->intOf($raw['min_sales'] ?? '');
            $benefit = (string) ($raw['benefit'] ?? '');
            $label   = $name !== '' ? "El nivel {$name}" : 'El nivel ' . ($i + 1);
            $key     = mb_strtolower($name, 'UTF-8');

            if ($name === '')                                         return $this->fail(422, 'Escribe el nombre del nivel ' . ($i + 1) . '.');
            if ($this->tooLong($name, self::MAX_NAME))                return $this->fail(422, "{$label}: el nombre admite hasta " . self::MAX_NAME . ' caracteres.');
            if (isset($names[$key]))                                  return $this->fail(422, "Hay dos niveles llamados {$name}: cada nivel lleva su propio nombre.");
            if ($color !== '' && !preg_match('/^#[0-9A-F]{6}$/', $color)) return $this->fail(422, "{$label}: el color va como # y 6 letras o números.");
            if ($min === null || $min < 0 || $min > $max)             return $this->fail(422, "{$label}: {$unit} para llegar van de 0 a " . number_format($max) . ', en número entero.');
            if (isset($mins[$min]))                                   return $this->fail(422, "{$label} y {$mins[$min]} empiezan en " . $this->levelGoalText($min, $metric) . ': dos niveles no pueden empezar igual.');

            $level = ['id' => max(0, (int) $this->intOf($raw['id'] ?? 0)), 'name' => $name, 'color' => $color === '' ? null : $color, 'min_sales' => $min, 'discount' => 0, 'points' => 0, 'gift' => null];

            if ($benefit === 'gift') {
                $giftName = trim((string) preg_replace('/\s+/u', ' ', (string) ($raw['gift_name'] ?? '')));
                $items    = $this->giftInput($raw['gift_items'] ?? []);

                if (isset($items['status']))                   return $items;
                if ($giftName === '')                          return $this->fail(422, "{$label}: escribe el nombre del regalo, por ejemplo «Pastel chico de cortesía».");
                if ($this->tooLong($giftName, self::MAX_NAME)) return $this->fail(422, "{$label}: el nombre del regalo admite hasta " . self::MAX_NAME . ' caracteres.');
                if (!$items)                                   return $this->fail(422, "{$label}: elige al menos un producto para el regalo.");

                $level['gift'] = ['name' => $giftName, 'items' => $items];
            } elseif ($benefit === 'discount' || $benefit === 'points') {
                $percent = $this->percentOf((string) ($raw['percent'] ?? ''));

                if ($percent === null || $percent <= 0) return $this->fail(422, "{$label}: pon un porcentaje mayor a 0 y hasta 100.");

                $level[$benefit] = $percent;
            } else {
                return $this->fail(422, "{$label}: elige qué da (descuento, puntos o regalo).");
            }

            $names[$key] = true;
            $mins[$min]  = "el nivel {$name}";
            $levels[]    = $level;
        }

        usort($levels, fn ($a, $b) => $a['min_sales'] <=> $b['min_sales']);

        return $levels;
    }

    // Con qué sube de nivel (level_metric): compras, visitas o lo que gasta. Otra cosa = compras.
    private function levelMetricInput() {
        $metric = (string) $this->post('level_metric', 'sales');

        return in_array($metric, self::METRICS, true) ? $metric : 'sales';
    }

    /*  Los productos del regalo de un nivel ([{product_id, qty}]): sin
        repetidos, de 1 a GIFT_QTY piezas, hasta GIFT_LINES productos.
        [] = ninguno; la respuesta 422 si llegó mal. */
    private function giftInput($list) {
        if (!is_array($list)) return $this->fail(422, 'Los productos del regalo llegaron mal. Recarga la página e intenta de nuevo.');

        $items = [];

        foreach ($list as $item) {
            $id  = is_array($item) && isset($item['product_id']) ? $this->intOf($item['product_id']) : null;
            $qty = is_array($item) && isset($item['qty']) ? $this->intOf($item['qty']) : null;

            if ($id === null || $id <= 0)                          return $this->fail(422, 'Uno de los productos del regalo llegó mal. Quítalo y elígelo otra vez.');
            if ($qty === null || $qty < 1 || $qty > self::GIFT_QTY) return $this->fail(422, 'Cada producto del regalo va de 1 a ' . self::GIFT_QTY . ' piezas.');
            if (isset($items[$id]))                                return $this->fail(422, 'Un producto está dos veces en el regalo: súmale piezas en lugar de repetirlo.');

            $items[$id] = ['product_id' => $id, 'qty' => $qty];
        }

        if (count($items) > self::GIFT_LINES) return $this->fail(422, 'El regalo admite hasta ' . self::GIFT_LINES . ' productos distintos.');

        return array_values($items);
    }

    // Un porcentaje de 0 a 100. Vacio = 0; invalido = null.
    private function percentOf($raw) {
        $value = $this->amountOf($raw, 0, 2);

        return $value === null || $value > 100 ? null : $value;
    }

    private function takenText($taken) {
        return "Ya hay una tarjeta con el número {$taken['number']} en esta empresa.";
    }

    // -- Tarjeta digital por WhatsApp (el envío y el enlace viven en LoyaltyWhatsApp) --

    // Al dar de alta: al teléfono del cliente dueño. Nunca truena: la tarjeta ya está guardada.
    private function cardWaAfterAdd($id) {
        try {
            $card  = $this->qCard($id, $this->branchId());
            $phone = $card && $card['owner_id'] !== null ? $this->loyaltyPhone($card['customer_phone']) : '';

            if (!$card || $card['owner_id'] === null) return ['status' => 'skip', 'detail' => 'La tarjeta no tiene cliente: no hay a quién mandarla.'];
            if ($phone === '')                        return ['status' => 'skip', 'detail' => 'El cliente no tiene un WhatsApp de 10 dígitos.'];

            return $this->loyaltySendCard($card, $phone);
        } catch (Throwable $e) {
            $this->writeToLog('[ TARJETA WHATSAPP ] :: ' . $e->getMessage());

            return ['status' => 'failed', 'detail' => 'No se pudo mandar.'];
        }
    }

    // El aviso de cómo salió, para la pantalla.
    private function cardWaText($sent) {
        if ($sent['status'] === 'simulated') return 'Mensaje simulado: sin token de Meta no sale a la red. Quedó en Ventas › WhatsApp.';
        if ($sent['status'] === 'sent')      return 'Tarjeta mandada por WhatsApp.';

        return (string) $sent['detail'];
    }

    /*  Lo que necesita la ventana «Tarjeta digital». name: el cliente dueño o, sin
        él, el titular. phone: 10 dígitos del dueño o ''. usable = el enlace abre. */
    private function linkReply($c, $token, $message) {
        $owner = $c['owner_id'] !== null;
        $name  = trim((string) $c['customer']);
        $phone = $owner ? substr((string) preg_replace('/\D/', '', (string) $c['customer_phone']), -10) : '';

        return $this->ok($message, [
            'id'        => (int) $c['id'],
            'link'      => $this->loyaltyHostLink($token),
            'number'    => (string) $c['number'],
            'type'      => (string) $c['type'],
            'name'      => $owner && $name !== '' ? $name : trim((string) $c['holder']),
            'phone'     => strlen($phone) === 10 ? $phone : '',
            'usable'    => (int) $c['active'] === 1 && (int) $c['type_active'] === 1,
            'can_renew' => Permission::can(static::PAGE, 'update')
        ]);
    }

    // level: su nivel de hoy (nombre, color y lo que da) o null; la vista previa lo pinta mientras no le cambien el tipo.
    private function cardFormRow($c) {
        $level = trim((string) ($c['level'] ?? '')) !== '' ? [
            'name'     => (string) $c['level'],
            'color'    => trim((string) $c['level_color']) !== '' ? $this->colorOf($c['level_color']) : '',
            'discount' => round((float) $c['discount_percent'], 2),
            'points'   => round((float) $c['points_percent'], 2),
            'gift'     => (string) $c['gift_name']
        ] : null;

        return [
            'id'           => (int) $c['id'],
            'number'       => (string) $c['number'],
            'holder'       => (string) $c['holder'],
            'card_type_id' => (int) $c['card_type_id'],
            'customer_id'  => $c['customer_id'] !== null ? (int) $c['customer_id'] : '',
            'active'       => (int) $c['active'],
            'level'        => $level
        ];
    }

    private function typeFormRow($t) {
        return [
            'id'               => (int) $t['id'],
            'name'             => (string) $t['name'],
            'discount_percent' => round((float) $t['discount_percent'], 2),
            'points_percent'   => round((float) $t['points_percent'], 2),
            'stamp_amount'     => round((float) $t['stamp_amount'], 2),
            'stamp_goal'       => (int) $t['stamp_goal'],
            'reward_name'      => (string) $t['reward_name'],
            'reward_value'     => round((float) $t['reward_value'], 2),
            'stamp_icon'       => (string) $t['stamp_icon'],
            'levels'           => $this->levelFormRows((int) $t['id']),
            'level_metric'     => in_array($t['level_metric'] ?? '', self::METRICS, true) ? $t['level_metric'] : 'sales',
            'color'            => $this->colorOf($t['color']),
            'active'           => (int) $t['active']
        ] + $this->loyaltyLook($t);
    }

    /*  La escalera de un tipo para el formulario, del menor al mayor. benefit:
        discount, points o gift; percent: el del que da. Los productos del
        regalo traen name y price de hoy ('' si el producto ya no existe). */
    private function levelFormRows($typeId) {
        $levels = $this->qTypeLevels($this->branchId(), [$typeId]);
        $items  = [];

        foreach ($this->qLevelGiftItems(array_map(fn ($l) => (int) $l['id'], $levels)) as $row) {
            $items[(int) $row['card_level_id']][] = ['product_id' => (int) $row['product_id'], 'qty' => (int) $row['qty'], 'name' => (string) $row['name'], 'price' => round((float) $row['price'], 2)];
        }

        return array_map(function ($l) use ($items) {
            $gift   = trim((string) $l['gift_name']) !== '';
            $points = !$gift && (float) $l['points_percent'] > 0;

            return [
                'id'         => (int) $l['id'],
                'name'       => (string) $l['name'],
                'color'      => trim((string) $l['color']) !== '' ? $this->colorOf($l['color']) : '',
                'min_sales'  => (int) $l['min_sales'],
                'benefit'    => $gift ? 'gift' : ($points ? 'points' : 'discount'),
                'percent'    => $gift ? 0 : round((float) ($points ? $l['points_percent'] : $l['discount_percent']), 2),
                'gift_name'  => (string) $l['gift_name'],
                'gift_items' => $items[(int) $l['id']] ?? []
            ];
        }, $levels);
    }

    /*  Lo que el dibujo necesita de un tipo (o de una tarjeta, que trae las mismas
        columnas): sus sellos y cómo se ve (design, orientation, bg y logo; loyaltyLook). */
    private function stampFace($t) {
        return [
            'goal'        => (int) $t['stamp_goal'],
            'stampAmount' => round((float) $t['stamp_amount'], 2),
            'reward'      => (string) $t['reward_name'],
            'rewardValue' => round((float) $t['reward_value'], 2),
            'icon'        => (string) $t['stamp_icon']
        ] + $this->loyaltyLook($t);
    }

    // El color guardado si es un #RRGGBB; si no (NULL o algo raro), el celeste por defecto.
    private function colorOf($raw) {
        $color = strtoupper(trim((string) $raw));

        return preg_match('/^#[0-9A-F]{6}$/', $color) ? $color : self::CARD_COLOR;
    }

    /*  Tipos activos para el formulario; $keepId conserva el que la tarjeta ya traia.
        name, discount, points, gift, level y color son para la vista previa de la tarjeta: el select solo usa id y valor.
        Con niveles, la vista previa es la de su primer nivel (ahí nace la tarjeta sin compras). */
    private function typeOptions($keepId) {
        $options = [];
        $ladder  = $this->levelsByType($this->qTypeLevels($this->branchId()));

        foreach ($this->qCardTypes($this->branchId()) as $type) {
            $active = (int) $type['active'] === 1;
            $first  = $ladder[(int) $type['id']][0] ?? null;
            $face   = $first ?: $type + ['gift_name' => ''];

            if (!$active && (int) $type['id'] !== $keepId) continue;

            $options[] = $this->stampFace($type) + [
                'id'       => (int) $type['id'],
                'valor'    => $type['name'] . ' · ' . $this->typeText($type) . ($active ? '' : ' (inactivo)'),
                'name'     => (string) $type['name'],
                'discount' => round((float) $face['discount_percent'], 2),
                'points'   => round((float) $face['points_percent'], 2),
                'gift'     => (string) $face['gift_name'],
                'level'    => $first ? (string) $first['name'] : '',
                // Lo que pide el primer nivel (0 = la tarjeta nace en él) y en qué: compras, visitas o pesos.
                'levelMin'    => $first ? (int) $first['min_sales'] : 0,
                'levelMetric' => (string) $type['level_metric'],
                'color'    => $this->colorOf($first && trim((string) $first['color']) !== '' ? $first['color'] : $type['color'])
            ];
        }

        return $options;
    }

    // name va aparte para la vista previa de la tarjeta (valor trae tambien el telefono); wa: su WhatsApp de 10 dígitos o ''.
    private function customerOptions($keepId) {
        $options = [];

        foreach ($this->qCustomerOptions($this->branchId(), $keepId) as $customer) {
            $name  = trim((string) $customer['name']) !== '' ? trim($customer['name']) : 'Sin nombre';
            $phone = trim((string) $customer['phone']);

            $options[] = ['id' => (int) $customer['id'], 'valor' => $phone !== '' ? "{$name} · {$phone}" : $name, 'name' => $name, 'wa' => $this->loyaltyPhone($phone)];
        }

        return $options;
    }

    /*  «10 % descuento», «5 % puntos», «1 sello c/$100 · 10 = Café gratis» o «3 niveles por compras» (un tipo).
        Una tarjeta en un nivel lleva el nombre del nivel y lo que da: «Oro · Regalo: Kit VIP».
        Un tipo de antes de la regla puede traer descuento y puntos. */
    private function typeText($t) {
        if ((int) ($t['levels'] ?? 0) > 0) return (int) $t['levels'] . ' niveles por ' . (['visits' => 'visitas', 'spend' => 'lo que gasta'][$t['level_metric'] ?? ''] ?? 'compras');

        if ((int) $t['stamp_goal'] > 0) {
            return '1 sello c/' . $this->moneyShort($t['stamp_amount']) . ' · ' . (int) $t['stamp_goal'] . ' = ' . trim((string) $t['reward_name']);
        }

        $level = trim((string) ($t['level'] ?? ''));

        if ($level !== '') return $level . ' · ' . $this->levelText($t);

        $parts = [];

        if ((float) $t['discount_percent'] > 0) $parts[] = $this->percentText($t['discount_percent']) . ' descuento';
        if ((float) $t['points_percent'] > 0)   $parts[] = $this->percentText($t['points_percent']) . ' puntos';

        return $parts ? implode(' · ', $parts) : 'sin beneficio';
    }

    // 10 → «10 %»; 7.5 → «7.5 %».
    private function percentText($value) {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') . ' %';
    }

    // «7 de 10 sellos»; con la meta cumplida (premio sin canjear), «12 juntados · premio listo».
    private function stampsText($have, $goal) {
        return $have >= $goal ? "{$have} juntados · premio listo" : "{$have} de {$goal} sellos";
    }

    // 100 → «$100»; 1500.5 → «$1,500.50». Sin centavos si son cero.
    private function moneyShort($value) {
        $value = round((float) $value, 2);

        return '$' . number_format($value, floor($value) == $value ? 0 : 2);
    }

    // -- Celdas --

    private function cellZero() {
        return '<span class="text-gray-400">-</span>';
    }

    // Lo que da el tipo, en una sola columna. $t trae discount_percent y points_percent (un tipo o una tarjeta).
    // Con sellos (las filas de qCards traen stamps): debajo, cuántos lleva.
    private function cellBenefit($t) {
        if (round((float) $t['discount_percent'], 2) <= 0 && round((float) $t['points_percent'], 2) <= 0 && (int) $t['stamp_goal'] <= 0 && trim((string) ($t['gift_name'] ?? '')) === '') return $this->cellZero();

        $html = '<span class="font-semibold text-gray-800 whitespace-nowrap">' . h($this->typeText($t)) . '</span>';

        if ((int) $t['stamp_goal'] > 0 && isset($t['stamps'])) {
            $html .= '<div class="ord-sub whitespace-nowrap">' . $this->stampsText(max((int) $t['stamps'], 0), (int) $t['stamp_goal']) . '</div>';
        }

        return $html;
    }

    // El nombre del tipo con la muestra de su color.
    private function typeName($name, $color) {
        return '<span class="loy-type">'
             .   '<span class="loy-dot" style="background-color:' . $this->colorOf($color) . '"></span>'
             .   '<span class="font-semibold text-gray-800">' . h($name) . '</span>'
             . '</span>';
    }

    private function cellCard($number, $holder) {
        $html = '<div class="loy-number">' . h($number) . '</div>';

        if (trim((string) $holder) !== '') $html .= '<div class="ord-sub">' . h($holder) . '</div>';

        return $html;
    }

    private function cellType($name, $active, $color) {
        if (trim((string) $name) === '') return '<span class="ord-pill bg-amber-50 text-amber-700">Sin tipo</span>';

        $html = $this->typeName($name, $color);

        if (!$active) $html .= '<div class="ord-sub text-amber-600">Tipo inactivo: no se lee en Vender</div>';

        return $html;
    }

    // El dueño de la tarjeta. Sin dueño, los puntos van a quien compre con ella.
    private function cellOwner($c) {
        if ($c['customer_id'] === null) return $this->ownerBox('<span class="text-gray-400">Sin cliente</span>', false);

        $name = trim((string) $c['customer']) !== '' ? $c['customer'] : 'Sin nombre';
        $html = '<div class="font-semibold text-gray-800"><span class="ord-cliente">' . h($name) . '</span></div>';

        if ($c['owner_id'] === null) return $this->ownerBox($html . '<div class="ord-sub text-amber-600">Inactivo o de otra empresa</div>', true);

        if (trim((string) $c['customer_phone']) !== '') $html .= '<div class="ord-sub">' . h($c['customer_phone']) . '</div>';

        return $this->ownerBox($html, true);
    }

    // Círculo con el ícono de usuario a la izquierda del texto; apagado si la tarjeta no tiene cliente.
    private function ownerBox($html, $filled) {
        $avatar = '<span class="loy-avatar' . ($filled ? '' : ' is-empty') . '"><i data-lucide="user-round" class="w-4 h-4"></i></span>';

        return '<div class="loy-owner">' . $avatar . '<div class="min-w-0">' . $html . '</div></div>';
    }

    private function activePill($active, $on, $off) {
        return $active
             ? '<span class="ord-pill bg-emerald-50 text-emerald-700">' . $on . '</span>'
             : '<span class="ord-pill bg-slate-100 text-slate-600">' . $off . '</span>';
    }

    // Cuantas compras lleva y, debajo, la ultima.
    private function cellSales($sales, $last) {
        if ($sales <= 0) return $this->cellZero();

        return '<span class="font-semibold text-gray-800">' . $sales . '</span>'
             . '<div class="ord-sub whitespace-nowrap">Última: ' . shortDate($last) . '</div>';
    }

    // El monedero de hoy del cliente. Guion si la tarjeta no tiene cliente o su cliente ya no cuenta.
    private function cellWallet($c) {
        if ($c['owner_id'] === null) return $this->cellZero();

        $wallet = round((float) $c['wallet'], 2);

        return '<span class="loy-wallet' . ($wallet > 0 ? ' is-on' : '') . '">' . money($wallet) . '</span>';
    }

    // -- Ficha --

    // La tarjeta para la ficha: lo que se dibuja, su cliente y una nota si algo impide usarla.
    private function detailCard($c, $type) {
        $owner = $c['owner_id'] !== null;
        $name  = trim((string) $c['customer']) !== '' ? trim($c['customer']) : 'Sin nombre';

        return $this->stampFace($c) + [
            'id'       => (int) $c['id'],
            'number'   => (string) $c['number'],
            'holder'   => (string) $c['holder'],
            'type'     => (string) $c['type'],
            'level'    => (string) $c['level'],
            'benefit'  => $this->typeText($c),
            'color'    => $this->colorOf(trim((string) $c['level_color']) !== '' ? $c['level_color'] : ($type ? $type['color'] : '')),
            'discount' => round((float) $c['discount_percent'], 2),
            'points'   => round((float) $c['points_percent'], 2),
            'gift'     => (string) $c['gift_name'],
            'active'   => (int) $c['active'] === 1,
            'owner'    => $owner,
            'customer' => $c['customer_id'] === null ? 'Sin cliente' : $name,
            'phone'    => $owner ? (string) $c['customer_phone'] : '',
            'note'     => $this->detailNote($c)
        ];
    }

    // Lo que impide usarla o lo que hay que saber de su cliente. Vacio = nada que avisar.
    private function detailNote($c) {
        if ((int) $c['active'] !== 1)      return 'Tarjeta inactiva: no se lee en Vender.';
        if ((int) $c['type_active'] !== 1) return 'Su tipo está inactivo: no se lee en Vender.';
        if ($c['customer_id'] === null)    return 'Sin cliente: vale para quien la presente.';
        if ($c['owner_id'] === null)       return 'Su cliente está inactivo o es de otra empresa.';

        return '';
    }

    /*  Las cifras de la ficha. tone es la clase extra de la caja (cus-tile): is-wallet = verde.
        $stamps (tarjeta de sellos): have, goal, earned, rewards, saved. El premio ya
        sale en «Premios canjeados»: no se repite como descuento. */
    private function detailTotals($t, $wallet, $stamps = null) {
        $tiles = [
            ['label' => 'Compras',        'value' => (string) (int) $t['sales'], 'tone' => ''],
            ['label' => 'Total comprado', 'value' => money($t['sold']),          'tone' => '']
        ];

        if ($stamps) {
            $ready   = $stamps['have'] >= $stamps['goal'];
            $tiles[] = ['label' => 'Sellos hoy', 'value' => $this->stampsText($stamps['have'], $stamps['goal']), 'tone' => $ready ? 'is-wallet' : ''];
            $tiles[] = ['label' => 'Premios canjeados', 'value' => (int) $stamps['rewards'] . ((float) $stamps['saved'] > 0 ? ' · ' . money($stamps['saved']) : ''), 'tone' => ''];
        }

        if ((float) $t['discount'] > 0 && !$stamps) $tiles[] = ['label' => 'Descuento recibido', 'value' => money($t['discount']), 'tone' => ''];
        if ((float) $t['points'] > 0)   $tiles[] = ['label' => 'Puntos ganados',     'value' => money($t['points']),   'tone' => 'is-wallet'];
        if ($wallet !== null)           $tiles[] = ['label' => 'Monedero hoy',       'value' => money($wallet),        'tone' => $wallet > 0 ? 'is-wallet' : ''];

        $tiles[] = ['label' => 'Última compra', 'value' => $t['last_sale'] ? dmy($t['last_sale']) : 'Ninguna', 'tone' => ''];

        return $tiles;
    }

    // Una compra de la ficha. Las claves son los encabezados.
    private function moveRow($m) {
        return [
            'id'        => (int) $m['id'],
            'Fecha'     => shortDate($m['created_at']) . '<div class="ord-sub">' . date('g:i A', strtotime($m['created_at'])) . '</div>',
            'Folio'     => 'V' . h($m['folio'] !== '' ? $m['folio'] : $m['id']),
            'Sucursal'  => h($m['branch']),
            'Total'     => money($m['total']),
            'Beneficio' => $this->cellMove($m)
        ];
    }

    // Lo que dio la tarjeta en esa compra: descuento o premio, puntos y sellos (uno por renglón).
    private function cellMove($m) {
        $parts  = [];
        $stamps = (int) $m['stamps'];

        if ((float) $m['reward'] > 0)       $parts[] = '<span class="loy-move is-discount">Premio −' . money($m['reward']) . '</span>';
        elseif ((float) $m['discount'] > 0) $parts[] = '<span class="loy-move is-discount">-' . money($m['discount']) . ' descuento</span>';

        if ((float) $m['points'] > 0) $parts[] = '<span class="loy-move is-points">+' . money($m['points']) . ' puntos</span>';
        if ($stamps > 0)              $parts[] = '<span class="loy-move is-points">+' . $stamps . ($stamps === 1 ? ' sello' : ' sellos') . '</span>';

        return $parts ? implode('<br>', $parts) : $this->cellZero();
    }

    // -- Acciones de la fila --

    private function actionBtnClass($variant, $last = false) {
        $base = 'inline-flex items-center px-2 py-1 text-sm rounded-md border transition ';
        $tone = $variant === 'danger'
              ? 'border-red-200 text-red-500 hover:bg-red-50 hover:text-red-600'
              : 'border-gray-200 text-gray-600 hover:bg-gray-50 hover:text-gray-900';

        return $base . $tone . ($last ? '' : ' me-1');
    }

    /*  Ver la ficha y la tarjeta digital siempre; editar y activar/desactivar solo con 'update'.
        aria-label y no title: en este framework title dispara un popover. */
    private function cardActions($id, $active, $canEdit) {
        $actions = [[
            'class'      => $this->actionBtnClass('neutral'),
            'html'       => '<i data-lucide="eye" class="w-4 h-4"></i>',
            'aria-label' => 'Ver tarjeta',
            'onclick'    => "loyalty.viewCard({$id})"
        ], [
            'class'      => $this->actionBtnClass('neutral', !$canEdit),
            'html'       => '<i data-lucide="qr-code" class="w-4 h-4"></i>',
            'aria-label' => 'Tarjeta digital',
            'onclick'    => "loyalty.shareCard({$id})"
        ]];

        if (!$canEdit) return $actions;

        $actions[] = [
            'class'      => $this->actionBtnClass('neutral'),
            'html'       => '<i data-lucide="pencil" class="w-4 h-4"></i>',
            'aria-label' => 'Editar',
            'onclick'    => "loyalty.editCard({$id})"
        ];

        $actions[] = [
            'class'      => $this->actionBtnClass($active ? 'danger' : 'neutral', true),
            'html'       => '<i data-lucide="' . ($active ? 'toggle-right' : 'toggle-left') . '" class="w-4 h-4"></i>',
            'aria-label' => $active ? 'Desactivar' : 'Activar',
            'onclick'    => "loyalty.statusCard({$id}, " . ($active ? 0 : 1) . ')'
        ];

        return $actions;
    }
}

// ctrl-programa.php carga esta clase sin despachar: despacha la suya.
if (!defined('LOYALTY_CTRL_LIB')) Permission::dispatch(new ctrl(), ctrl::POINTS);
