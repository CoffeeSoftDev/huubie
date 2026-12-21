<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
require_once __DIR__ . '/../../../core/security/_Permission.php';
require_once __DIR__ . '/../../../core/helpers/_CoffeeSoft.php';
require_once __DIR__ . '/../mdl/mdl-order.php';
require_once __DIR__ . '/../../inventarios/mdl/trait-inventario-venta.php';

/*  Base de los ctrl de Pedidos (la forma de Catalogo).

    Permission::dispatch solo ejecuta los metodos declarados en la clase ctrl de
    cada archivo. Por eso aqui todo es protected y las operaciones (ls*, get*)
    se escriben publicas en cada ctrl.

    dispatch valida que se vea la SECCION. Cada operacion pide ademas su accion
    con need(): ver no es lo mismo que imprimir o cancelar.

    Escrituras: siempre dentro de transaction() y cada _Insert/_Update pasa por
    must(), que vuelve excepcion el string o false con el que avisa el CRUD. */
class core extends mdl {

    // La venta descuenta del almacén: invSaleOut al cobrar (V) o entregar (P), invSaleBack al cancelar o des-entregar.
    use InventarioVenta;

    const SECTION = 'pos-pedidos';

    // El visor de Cortes (menú «Tickets/Cierre») tiene su propia sección.
    const TICKETS = 'pos-tickets';

    // El calendario (Producción): palomea «ya se elaboró» con su 'update'.
    const CALENDAR = 'pos-calendario';

    /*  Acciones propias de Pedidos (type_permissions, migración 2026-11-21):
        hoy las tienen Dueño y Supervisor; Configuración › Roles las da a otro
        perfil sin tocar código. */
    const SEE_LOG   = 'ver-bitacora';          // tarjeta Bitácora del detalle
    const SEE_STAFF = 'ver-capturo-produjo';   // renglones Capturó y Produjo

    /*  Migración 2026-11-22: lo que antes colgaba de 'cancel' (o del Dueño),
        cada cosa con su casilla. AUTH_DISCOUNT también existe en pos-ventas. */
    const AUTH_DISCOUNT = 'autorizar-descuento';   // motivo de descuento que pide autorización
    const PAY_METHOD    = 'cambiar-forma-pago';    // lápiz de la forma de un pago
    const SEE_OPEN_Z    = 'ver-corte-z';           // Corte Z y detalle de un día sin cerrar
    const CUT_EDIT      = 'editar-corte-cerrado';  // total de un pendiente cuyo corte ya cerró
    const TURN_FIX      = 'reabrir-turno';         // reabrir o recalcular un turno (17/12/2026: solo el Dueño)

    /*  Migración 2026-12-17_permisos-descuento-pagos: descontar ya no cuelga de
        'create' (cobrar). Aplicar = Dueño y Supervisor; cambiar o quitar el que
        ya tiene el pedido = Dueño. */
    const APPLY_DISCOUNT = 'aplicar-descuento';
    const EDIT_DISCOUNT  = 'editar-descuento';

    // Migración 2026-11-29: vista previa e impresión del corte con el turno abierto (Dueño y Supervisor; el Cajero, al cerrar).
    const TURN_PREVIEW  = 'ver-corte-turno';

    // Migración 2026-11-29_permiso-imprimir-corte-turno: vista previa e Imprimir en Cierre de turno, abierto o cerrado (sin ella, el Cajero no los ve).
    const TURN_PRINT    = 'imprimir-corte-turno';

    // Casilla «Vender a crédito» de pos-ventas (al inicio solo el Dueño). La clave es de cuando se llamaba «Dejar cuenta pendiente» (migraciones 2026-11-29_ventas-saldo y 2026-12-06_vender-a-credito).
    const SELL_CREDIT = 'dejar-pendiente';

    // Casilla «Dar de alta cuentas bancarias» de pos-ventas (Dueño y Supervisor; migración 2026-12-09_permiso-cuentas-bancarias).
    // La misma clave revisa Catálogo › Cuentas bancarias (catalogo/ctrl/ctrl-cuentas-bancarias.php).
    const BANK_ACCOUNT = 'alta-cuenta-bancaria';

    // Estados de sale_status (plantillas de Huubie, iguales en todas las bases).
    const QUOTE     = 1;
    const PENDING   = 2;
    const PAID      = 3;
    const CANCELLED = 4;

    // Días hacia atrás en que se buscan días sin cerrar (como alpha).
    const PENDING_WINDOW = 15;

    /*  Configuración › Empresa › Turnos de caja (companies.turn_mode, migración
        2026-12-21_horario-turnos): la hora en que cambia el día de caja.
        custom lee companies.day_start. */
    const DAY_STARTS = ['alpha' => '00:00', 'soft' => '06:00'];

    // Contraseña (cancelar, quitar un pago, editar un pagado o su entrega, eliminar):
    // fallos seguidos que se toleran y segundos de espera después.
    const KEY_TRIES = 5;
    const KEY_WAIT  = 300;

    // «Editar» un pagado: segundos que vale el pase de la contraseña (verifyPaidEdit) mientras se captura.
    const PAID_PASS_TTL = 7200;

    // Casilla «Reabrir venta» de pos-ventas (al inicio solo el Dueño; migración 2026-12-21_permiso-reabrir-venta). Trait SaleReopen.
    const REOPEN_SALE = 'reabrir-venta';

    // «Editar» una venta (SaleReopen): segundos que vale el pase de la contraseña mientras se cambia en la caja.
    const REOPEN_PASS_TTL = 43200;

    private $scopeCache   = null;
    private $viewCache    = [];
    private $foreignCache = [];
    private $adopted      = null;   // adoptOrderBranch: ['home', 'branch_id', 'branch']
    private $dayShiftMin  = null;   // dayShift(): minutos después de medianoche en que empieza el día

    // -- Empresa y sucursal --

    /*  root entra sin empresa ni sucursal (0): trabaja con la primera empresa y
        su primera sucursal activa. La sucursal de la sesion solo cuenta si es de
        esa empresa y sigue activa. */
    protected function scope() {
        if ($this->scopeCache !== null) return $this->scopeCache;

        $sessionCompany = isset($_SESSION['company_id']) ? (int) $_SESSION['company_id'] : 0;
        $sessionBranch  = isset($_SESSION['branch_id'])  ? (int) $_SESSION['branch_id']  : 0;

        $company   = $sessionCompany > 0 ? $this->qCompany($sessionCompany) : $this->qFirstCompany();
        $companyId = $company ? (int) $company['id'] : 0;
        $branch    = null;

        if ($companyId > 0 && $sessionBranch > 0) {
            $candidate = $this->qBranch($sessionBranch);

            if ($candidate && (int) $candidate['company_id'] === $companyId) $branch = $candidate;
        }

        if ($branch === null && $companyId > 0) $branch = $this->qFirstBranch($companyId);

        $this->scopeCache = [
            'company_id' => $companyId,
            'company'    => $company ? $company['name'] : '',
            'branch_id'  => $branch ? (int) $branch['id'] : 0,
            'branch'     => $branch ? $branch['name'] : ''
        ];

        return $this->scopeCache;
    }

    protected function companyId() {
        return $this->scope()['company_id'];
    }

    protected function branchId() {
        return $this->scope()['branch_id'];
    }

    // -- Todas las sucursales --

    /*  Las sucursales que el usuario puede ver juntas en $section (code):
        Dueño y root, todas las activas de la empresa, como la barra; los
        demás, aquellas donde su rol tiene 'show'. Solo sirve para CONSULTAR:
        toda escritura sigue atada a branchId(). [id => nombre] */
    protected function viewBranches($section) {
        if (isset($this->viewCache[$section])) return $this->viewCache[$section];

        $all  = !empty($_SESSION['is_owner']) || !empty($_SESSION['is_root']) ? 1 : 0;
        $rows = $this->companyId() > 0 ? $this->qViewBranches($this->companyId(), $all, $this->userId(), $section) : [];
        $list = [];

        foreach ($rows as $row) $list[(int) $row['id']] = $row['name'];

        return $this->viewCache[$section] = $list;
    }

    /*  Para la barra: se ofrece «Todas las sucursales» si ve más de una.
        key = empresa:usuario, para que la elección guardada en el navegador
        no pase a otra cuenta. null = no se ofrece. */
    protected function allOffer($section) {
        $count = count($this->viewBranches($section) + [$this->branchId() => '']);

        return $count > 1 ? ['key' => $this->companyId() . ':' . $this->userId(), 'count' => $count] : null;
    }

    // Las sucursales de la consulta: la activa y, con all = 1, las demás que deja ver.
    protected function readBranches($section) {
        $ids = [$this->branchId()];

        if ($this->post('all') === '1') $ids = array_merge($ids, array_keys($this->viewBranches($section)));

        return array_values(array_unique(array_map('intval', $ids)));
    }

    // De cuál de esas sucursales es el pedido: [branch_id, branch] o null.
    protected function orderBranch($id, $section) {
        return $id > 0 ? $this->qOrderBranch($id, $this->readBranches($section)) : null;
    }

    // -- Pedido de otra sucursal (reglas de alpha) --

    /*  Lo que alpha deja hacer con un pedido de OTRA sucursal
        (alpha/pedidos › dropdownOrder y canWriteOrder), en los roles de pro:
          Dueño y root (Administrador)      todo, como en la suya
          Supervisor (permiso cancel)       solo editar los datos de entrega
          Cajero (create, sin cancel)       editar y cobrar siempre; entregar,
                                            deshacer, cancelar, quitar el descuento
                                            y datos de entrega si ESA sucursal
                                            tiene turno abierto
          los demás                         ver e imprimir
        Cobrar el pedido ajeno es el cobro cruzado de alpha (calendario): el
        dinero entra a la sucursal que elige la ventana de pagos, con su turno
        de hoy. Editar pide además el turno de hoy de ESA sucursal (needEditTurn).
        Cada acción sigue pidiendo además su permiso (need).
        $act: edit | pay | cancel | deliver | delivery | discount | delete. '' = puede. */
    protected function foreignBlock($act, $branchId, $name) {
        $branchId = (int) $branchId;

        if (!isset($this->foreignCache[$branchId])) $this->foreignCache[$branchId] = $this->foreignRules($branchId, (string) $name);

        return $this->foreignCache[$branchId][$act] ?? "Es de {$name}: solo puedes verlo e imprimirlo.";
    }

    // Las reglas de foreignBlock para una sucursal: se arman una vez por petición.
    private function foreignRules($branchId, $name) {
        $acts = ['edit', 'pay', 'cancel', 'deliver', 'delivery', 'discount', 'delete'];

        if ($this->isOwner()) return array_fill_keys($acts, '');

        $actions = $this->actions();

        if (in_array('cancel', $actions, true)) {
            $rules = array_fill_keys($acts, "Es de {$name}: en otra sucursal, el Supervisor solo edita los datos de entrega.");
            $rules['delivery'] = '';

            return $rules;
        }

        $rules = array_fill_keys($acts, "Es de {$name}: solo puedes verlo e imprimirlo.");

        if (in_array('create', $actions, true)) {
            $turn = $this->qOpenTurn($branchId)
                ? ''
                : "Es de {$name} y esa sucursal no tiene turno abierto: ahí se abre el turno para cambiarlo.";

            $rules['edit']     = '';
            $rules['pay']      = '';
            $rules['deliver']  = $turn;
            $rules['delivery'] = $turn;
            $rules['cancel']   = $turn;
            $rules['discount'] = $turn;
        }

        return $rules;
    }

    // true = el pedido es de la sucursal activa o la regla de alpha deja hacer $act ($o trae branch_id y branch).
    protected function orderMay($o, $act) {
        if ((int) $o['branch_id'] === $this->branchId()) return true;

        return $this->foreignBlock($act, (int) $o['branch_id'], (string) ($o['branch'] ?? '')) === '';
    }

    /*  El detalle de un pedido de otra sucursal (vista «todas»): lo mismo que
        uno propio (orderCan), menos lo que la regla de alpha no deja. */
    protected function foreignCan($order, $place, $payments = null) {
        $branchId = (int) $place['branch_id'];
        $name     = (string) $place['branch'];
        $can      = $this->orderCan($order, $payments);

        // Llave de orderCan => acción de foreignBlock. «Cobrar y entregar» pide las dos.
        $map = [
            'edit' => 'edit', 'edit_paid' => 'edit', 'cancel' => 'cancel', 'pay' => 'pay', 'settle' => 'pay',
            'delete_payment' => 'pay', 'payment_method' => 'pay', 'remove_discount' => 'discount',
            'deliver' => 'deliver', 'delivery_state' => 'deliver', 'delivery' => 'delivery', 'delete' => 'delete'
        ];

        foreach ($map as $key => $act) {
            $why = $this->foreignBlock($act, $branchId, $name);

            if (!$can[$key] || $why === '') continue;

            $can[$key] = false;

            if (array_key_exists($key . '_reason', $can)) $can[$key . '_reason'] = $why;
        }

        if ($can['settle'] && $this->foreignBlock('deliver', $branchId, $name) !== '') $can['settle'] = false;

        $can['delivery_key'] = $can['delivery_key'] && $can['delivery'];

        $any = $can['edit'] || $can['edit_paid'] || $can['cancel'] || $can['pay'] || $can['settle'] || $can['deliver']
            || $can['delivery_state'] || $can['delivery'] || $can['remove_discount'];

        $can['foreign_reason'] = $any
            ? "Es de {$name}: los cambios se guardan en esa sucursal."
            : "Es de {$name}: solo puedes verlo e imprimirlo.";

        return $can;
    }

    /*  Una petición sobre un pedido de OTRA sucursal (vista «todas»): si el rol
        ve esa sucursal y la regla de alpha deja $act, trabaja en la sucursal del
        pedido (su turno, su catálogo, su corte), como si se hubiera elegido en
        la barra. La franja de caja sigue en la de la sesión (homeBranchId).
        $act = null: solo lectura. null = sigue; si no, el 403 con el porqué. */
    protected function adoptOrderBranch($id, $act) {
        if ($id <= 0 || $this->branchId() === 0 || $this->adopted) return null;

        if ($this->qOrderBranch($id, [$this->branchId()])) return null;

        $others = array_keys($this->viewBranches(self::SECTION));
        $place  = $others ? $this->qOrderBranch($id, $others) : null;

        // No es de ninguna que vea: el endpoint contesta su 404 de siempre.
        if (!$place) return null;

        $why = $act === null ? '' : $this->foreignBlock($act, (int) $place['branch_id'], $place['branch']);

        if ($why !== '') return ['status' => 403, 'message' => $why, 'row' => []];

        $this->adopted = ['home' => $this->branchId(), 'branch_id' => (int) $place['branch_id'], 'branch' => (string) $place['branch']];

        $this->scopeCache['branch_id'] = (int) $place['branch_id'];
        $this->scopeCache['branch']    = (string) $place['branch'];

        return null;
    }

    // La sucursal de la sesión, aunque la petición trabaje en la de un pedido ajeno (adoptOrderBranch).
    protected function homeBranchId() {
        return $this->adopted ? $this->adopted['home'] : $this->branchId();
    }

    // URL del logo de la empresa para el ticket impreso ('' si no ha subido uno).
    // 4 = los dirname() de app/order/ctrl/ a pro/ (companyLogoUrl, _CoffeeSoft.php).
    protected function companyLogo() {
        $row = $this->qCompanyLogo($this->companyId());

        return $row ? companyLogoUrl($row['logo'], 4) : '';
    }

    /*  Crear exige el turno de HOY abierto, como alpha: sin turno el pedido no
        tiene a que corte sumar, y uno de otro dia se cierra antes de seguir.
        Sin turno, si el dia ya se cerro o falta cerrar uno anterior, lo dice
        con day = true para que la pantalla ofrezca el cierre. Editar también
        lo exige (needEditTurn). $what = lo que no se puede sin turno.
        $branchId / $name: otra sucursal (cobro cruzado); por defecto la de la sesión. */
    protected function needTurn($branchId = null, $name = '', $what = 'crear o cobrar pedidos') {
        $branchId = $branchId === null ? $this->branchId() : (int) $branchId;
        $where    = $name !== '' ? $name : 'esta sucursal';
        $turn     = $this->qOpenTurn($branchId);

        if (!$turn) {
            $block = $this->dayBlock($branchId, $where);

            if ($block !== '') {
                return [
                    'status'  => 423,
                    'title'   => $this->dayClosedToday($branchId) ? 'Día cerrado' : 'Día pendiente de cierre',
                    'message' => $block,
                    'day'     => true,
                    'row'     => []
                ];
            }

            return [
                'status'  => 423,
                'title'   => 'Sin turno abierto',
                'message' => "Abre un turno de caja en {$where} antes de {$what}.",
                'row'     => []
            ];
        }

        // Otro día = otro día de operación (turnOld): con el día de 6:00 AM, el turno de las 10:00 PM sigue hasta las 6:00 AM.
        if ($this->turnOld($turn['opened_at'])) {
            return [
                'status'  => 423,
                'title'   => 'Turno pendiente de otro día',
                'message' => 'El turno ' . $turn['folio'] . ' sigue abierto desde el ' . date('d/m/Y', strtotime((string) $turn['opened_at'])) . ". Ciérralo antes de {$what}.",
                'row'     => []
            ];
        }

        return null;
    }

    /*  Editar exige el turno de HOY abierto, como alpha (requireOpenShift), en
        todos los roles. Un pedido de otra sucursal (adoptOrderBranch) pide el
        de ESA sucursal: ahí no se ofrece abrir turno (409), porque la pantalla
        lo abriría en la de la sesión. null = sigue. */
    protected function needEditTurn() {
        $name   = $this->adopted ? $this->scope()['branch'] : '';
        $closed = $this->needTurn(null, $name, 'editar pedidos');

        if ($closed && $this->adopted) $closed['status'] = 409;

        return $closed;
    }

    /*  El mismo candado, pero ANTES de abrir la captura: como alpha, «Editar»
        revisa primero el turno (requireOpenShift) y luego avisa lo demás. Lo
        lleva el detalle (orderBundle) en edit_turn. $place = la sucursal de un
        pedido ajeno (vista «todas»). null = hay turno de hoy o no se edita. */
    protected function editTurn(array $can, $place = null) {
        if (empty($can['edit']) && empty($can['edit_paid'])) return null;

        $closed = $place
            ? $this->needTurn((int) $place['branch_id'], (string) $place['branch'], 'editar pedidos')
            : $this->needTurn(null, '', 'editar pedidos');

        if ($closed && $place) $closed['status'] = 409;

        return $closed;
    }

    // El turno abierto para la franja de caja. old = abierto en otro dia.
    // Las cifras (fondo, vendido, conteos) solo van con el turno de hoy: el viejo solo pide cerrarse.
    // Siempre de la sucursal de la sesión (homeBranchId): la franja no cambia por un pedido ajeno.
    protected function turnBrief() {
        $turn = $this->homeBranchId() > 0 ? $this->qOpenTurn($this->homeBranchId()) : null;

        if (!$turn) return null;

        $old   = $this->turnOld($turn['opened_at']);
        $brief = [
            'id'           => (int) $turn['id'],
            'folio'        => (string) $turn['folio'],
            'opened_at'    => (string) $turn['opened_at'],
            'opened_by'    => trim((string) $turn['opened_by']),
            'opening_cash' => round((float) $turn['opening_cash'], 2),
            'old'          => $old
        ];

        if (!$old) {
            $totals = $this->qTurnTotals((int) $turn['id']) ?: [];

            $brief['total_sales']  = round((float) ($totals['total_sales'] ?? 0), 2);
            $brief['orders_count'] = (int) ($totals['orders_count'] ?? 0);
            $brief['sales_count']  = (int) ($totals['sales_count'] ?? 0);
        }

        return $brief;
    }

    /*  Qué sucursal de la empresa tiene turno: { branch_id: 'open' | 'old' }.
        open = abierto hoy; old = sigue abierto desde otro día (needTurn no deja
        capturar hasta cerrarlo). Sin llave = sin turno. Lo pintan el selector de
        sucursal de la barra (init de Pedidos y Ventas) y el de la captura (formOptions). */
    protected function branchTurns() {
        $turns = [];

        foreach ($this->qOpenTurnsByCompany($this->companyId()) as $row) {
            $turns[(int) $row['branch_id']] = $this->turnOld($row['opened_at']) ? 'old' : 'open';
        }

        return (object) $turns;
    }

    // -- Día de caja --

    /*  Minutos después de medianoche en que empieza el día de operación
        (DAY_STARTS / companies.day_start). alpha = 0: el día de calendario.
        Sin la migración 2026-12-21 o sin empresa, 0. Se lee una vez por petición. */
    protected function dayShift() {
        if ($this->dayShiftMin !== null) return $this->dayShiftMin;

        $row  = $this->companyId() > 0 ? $this->qCompanyTurns($this->companyId()) : null;
        $mode = (string) ($row['turn_mode'] ?? 'alpha');
        $time = self::DAY_STARTS[$mode] ?? (string) ($row['day_start'] ?? '00:00');

        [$h, $m] = array_map('intval', array_pad(explode(':', $time), 2, 0));

        return $this->dayShiftMin = max(0, min(1439, $h * 60 + $m));
    }

    // 'AAAA-MM-DD' del día de operación de $datetime (por defecto, ahora). Con el día de 6:00 AM, las 2:00 AM son de ayer.
    protected function opDate($datetime = null) {
        $time = $datetime === null || $datetime === '' ? time() : strtotime((string) $datetime);

        return date('Y-m-d', $time - $this->dayShift() * 60);
    }

    // El día de operación en curso: el «hoy» de turnos y cierres.
    protected function opToday() {
        return $this->opDate();
    }

    // Un turno abierto en otro día de operación: hay que cerrarlo antes de seguir (como alpha).
    protected function turnOld($openedAt) {
        return $this->opDate($openedAt) !== $this->opToday();
    }

    /*  [inicio, fin) del día de operación $day: de su hora de arranque a la del
        día siguiente. Con alpha es dayRange. Es el rango de los TURNOS del día
        (qDayTurnWhere); el cierre se busca con dayRange (closure_date es la fecha). */
    protected function opRange($day) {
        $start = sprintf(' %02d:%02d:00', intdiv($this->dayShift(), 60), $this->dayShift() % 60);

        return [$day . $start, date('Y-m-d', strtotime($day . ' +1 day')) . $start];
    }

    // [inicio del día, inicio del siguiente) para comparar fechas con hora.
    protected function dayRange($day) {
        return [$day . ' 00:00:00', date('Y-m-d', strtotime($day . ' +1 day')) . ' 00:00:00'];
    }

    // fi/ff del POST (por defecto, el mes en curso) -> [desde, hasta) para las listas de cortes.
    // $op: el rango de los días de operación (opRange), para las listas de turnos.
    protected function postRange($op = false) {
        $fi = $this->postDate('fi', date('Y-m-01'));
        $ff = $this->postDate('ff', date('Y-m-t'));

        if ($fi > $ff) list($fi, $ff) = [$ff, $fi];

        if ($op) return [$this->opRange($fi)[0], $this->opRange($ff)[1]];

        return [$fi . ' 00:00:00', $this->dayRange($ff)[1]];
    }

    // $branchId null = la sucursal de la sesión (igual en los tres de abajo).
    protected function dayClosedToday($branchId = null) {
        return $this->dayClosedOn($this->opToday(), $branchId);
    }

    // $day = 'AAAA-MM-DD'. true si la sucursal tiene un cierre vigente ese día.
    protected function dayClosedOn($day, $branchId = null) {
        [$from, $to] = $this->dayRange($day);

        return (bool) $this->qDayClosure($branchId === null ? $this->branchId() : (int) $branchId, $from, $to);
    }

    // Días de operación anteriores a hoy con turnos y sin cierre, dentro de la ventana de alpha.
    protected function pendingDays($branchId = null) {
        $branchId = $branchId === null ? $this->branchId() : (int) $branchId;
        $today    = $this->opToday();
        $from     = $this->opRange(date('Y-m-d', strtotime($today . ' -' . self::PENDING_WINDOW . ' days')))[0];

        return array_map(function ($row) {
            return [
                'date'       => (string) $row['day'],
                'turns'      => (int) $row['turns'],
                'open_turns' => (int) $row['open_turns']
            ];
        }, $this->qPendingDays($branchId, $from, $this->opRange($today)[0], $this->dayShift()));
    }

    // '' = hoy se puede abrir turno. Si no, la frase que lo impide.
    // La del día pendiente la lee orderTurn.dayHtml (pedido-turno.js) para pintar el día y la sucursal: si cambia, cambia allá.
    protected function dayBlock($branchId = null, $where = 'esta sucursal') {
        if ($this->dayClosedToday($branchId)) {
            return "El día de hoy ya se cerró en {$where}. Para volver a operar, root lo reabre desde «Cierre del día».";
        }

        $pending = $this->pendingDays($branchId);

        if ($pending) {
            $place = $where === 'esta sucursal' ? ($this->scope()['branch'] ?: $where) : $where;

            return 'Falta cerrar el día ' . naturalDate($pending[0]['date']) . " en {$place}. Ciérralo desde «Cierre del día» antes de abrir el turno de hoy.";
        }

        return '';
    }

    // El día para la cabecera: cerrado hoy, días anteriores sin cerrar, cuántos turnos
    // se abrieron hoy y cuántos ya se cerraron. Sin un turno cerrado (ni día pendiente),
    // «Cierre del día» sale apagado en todas las pantallas (orderTurn.dayReady).
    protected function dayBrief() {
        $home = $this->homeBranchId();

        if ($home === 0) return null;

        [$from, $to] = $this->opRange($this->opToday());

        // branch_id y user_id: con ellos la pantalla busca los tickets en espera de Ventas
        // y sabe cuáles son de quien cierra (orderTurn.openWork).
        return [
            'branch_id'    => $home,
            'user_id'      => $this->userId(),
            'closed'       => $this->dayClosedToday($home),
            'pending'      => array_column($this->pendingDays($home), 'date'),
            'turns'        => $this->qDayTurnCount($home, $from, $to),
            'closed_turns' => $this->qDayClosedTurnCount($home, $from, $to)
        ];
    }

    // Llevan 'row' para que la tabla pinte vacio en vez de quedarse cargando.
    protected function needBranch() {
        if ($this->companyId() === 0) {
            return ['status' => 409, 'message' => 'No hay una empresa activa.', 'row' => []];
        }

        if ($this->branchId() === 0) {
            return ['status' => 409, 'message' => 'La empresa no tiene una sucursal activa.', 'row' => []];
        }

        return null;
    }

    // -- Permiso por accion --

    protected function actions() {
        return Permission::actions(self::SECTION);
    }

    // null si puede; si no, la respuesta 403 con la frase completa.
    protected function need($action, $text = null) {
        if (Permission::can(self::SECTION, $action)) return null;

        $what = [
            'show'   => 'ver pedidos',
            'create' => 'crear pedidos',
            'update' => 'editar pedidos',
            'cancel' => 'cancelar pedidos',
            'delete' => 'eliminar pedidos',
            'print'  => 'imprimir pedidos'
        ];

        if ($text === null) $text = isset($what[$action]) ? $what[$action] : $action;

        return ['status' => 403, 'message' => "Tu rol no tiene permiso para {$text} en esta sucursal.", 'row' => []];
    }

    // El visor de Cortes pide ver la sección pos-tickets, no la de Pedidos.
    protected function needTickets() {
        if (Permission::can(self::TICKETS, 'show')) return null;

        return ['status' => 403, 'message' => 'Tu rol no tiene permiso para ver los cortes en esta sucursal.', 'row' => []];
    }

    // Quien no ve Pedidos y entra solo por el calendario (Producción): ve el pedido sin dinero.
    protected function limited() {
        return $this->need('show') !== null;
    }

    /*  Dueño: el de la cuenta (is_owner), root, o quien tiene el rol Dueño en la
        sucursal activa. El rol del sistema es 'owner'; Reginas tiene el suyo, 'dueno'. */
    protected function isOwner() {
        if (!empty($_SESSION['is_owner']) || !empty($_SESSION['is_root'])) return true;

        return in_array($this->qRoleCode($this->userId(), (int) ($_SESSION['branch_id'] ?? 0)), ['owner', 'dueno'], true);
    }

    // root = la cuenta de Developer (administra la plataforma). Es la única que reabre días.
    protected function isRoot() {
        return !empty($_SESSION['is_root']);
    }

    /*  '' = el rol puede eliminar el pedido: root (Developer) y el Dueño, los
        dos igual (17/12/2026; antes el Dueño solo el cancelado). El dinero lo
        revisa deleteBlock: con cobros, primero se cancela. */
    protected function deleteRole($o) {
        return $this->isOwner() ? '' : 'Solo el Dueño o root (Developer) pueden eliminar pedidos.';
    }

    /*  Palomea «ya se elaboró»: solo Producción ('update' del calendario). El
        Dueño trae todas las acciones sin filas, por eso se descarta aparte; el
        Supervisor no tiene esa casilla. root (Developer) la conserva.
        Lo mandan el detalle de Pedidos y el del calendario: el visor es uno solo. */
    protected function producer() {
        if (!Permission::can(self::CALENDAR, 'update')) return false;

        return $this->isRoot() || !$this->isOwner();
    }

    // -- Reglas de cobro --

    // '' = se puede cobrar. La entrega no bloquea: el saldo se cubre al entregar.
    protected function payBlock($o) {
        $status  = (int) $o['sale_status_id'];
        $balance = round((float) $o['total'] - (float) $o['paid'], 2);

        if ($status === self::CANCELLED) return 'Un pedido cancelado no se cobra.';
        if ($status === self::QUOTE && (float) $o['total'] <= 0 && (float) $o['paid'] <= 0) return 'El pedido no tiene productos ni importe. Edítalo para agregarlos antes de cobrar.';
        if ($balance <= 0) return 'El pedido no tiene saldo pendiente.';
        if (!in_array($status, [self::QUOTE, self::PENDING, self::PAID], true)) return 'Este pedido no se puede cobrar en su estado actual.';

        return '';
    }

    // El estado lo pone el dinero: sin pagos Cotizacion, con saldo Pendiente, sin saldo Pagado.
    // Una cortesia del 100 % (total $0) queda Pagada aunque no haya pagos.
    protected function statusFor($total, $paid) {
        if ($paid <= 0 && $total > 0.005) return self::QUOTE;

        return round($total - $paid, 2) <= 0.005 ? self::PAID : self::PENDING;
    }

    // -- Cuentas destino (¿A dónde entra el dinero?) --

    // Las cuentas activas que ve la sucursal, como las pinta el cobro (id, banco, 4 dígitos, alias, formas).
    protected function bankAccountsOf($branchId) {
        return array_map(fn ($a) => $this->bankAccountView($a), $this->qBankAccounts($this->companyId(), $branchId));
    }

    // «Nueva cuenta» del cobro: solo con la casilla de pos-ventas (Dueño y Supervisor), en Ventas y en Pedidos.
    protected function canAddBankAccount() {
        return Permission::can('pos-ventas', self::BANK_ACCOUNT);
    }

    /*  Nueva cuenta bancaria desde el cobro (Ventas y Pedidos): banco, últimos 4
        dígitos, alias opcional, sus formas de pago (methods: ids de las formas con
        cuenta de $branchId, al menos una) y su alcance (scope: 'company' toda la
        empresa, 'branch' solo $branchId). Quien llama revisa el permiso.
        Dentro de transaction(): fuera, _CUD cierra la conexión y qLastInsertId
        da 0 (la cuenta se guardaba y el cobro decía que no). */
    protected function bankAccountCreate($branchId) {
        $bank   = strtolower(trim($this->post('bank')));
        $last4  = trim($this->post('last4'));
        $alias  = trim((string) preg_replace('/\s+/u', ' ', $this->post('alias')));
        $branch = $this->bankAccountScopeInput($this->post('scope'), $branchId);

        $problem = $this->bankAccountProblem($bank, $last4, $alias);
        if ($problem !== '') return $this->fail(422, $problem);

        $scope = [];

        foreach ($this->qPaymentMethods($branchId) as $method) {
            if ($this->needsAccount($method)) $scope[] = (int) $method['id'];
        }

        $methods = $this->bankAccountMethodsInput($this->post('methods'), $scope);

        if ($methods === null) return $this->fail(422, 'Una de las formas de pago ya no está disponible. Cierra el cobro y vuelve a abrirlo.');
        if (!$methods)         return $this->fail(422, 'Marca al menos una forma de pago de la cuenta.');

        return $this->attempt(function () use ($bank, $last4, $alias, $branch, $branchId, $scope, $methods) {
            return $this->transaction(function () use ($bank, $last4, $alias, $branch, $branchId, $scope, $methods) {
                $twin = $this->qBankAccountTwin($this->companyId(), $bank, $last4);

                if ($twin) return $this->fail(409, $this->bankAccountTwinText($twin, $branchId));

                $this->must($this->qCreateBankAccount([
                    'values' => ['company_id', 'branch_id', 'bank', 'last4', 'alias', 'user_id', 'active'],
                    'data'   => [$this->companyId(), $branch, $bank, $last4, $alias === '' ? null : $alias, $this->userId() ?: null, 1]
                ]), 'addBankAccount');

                $id = $this->qLastInsertId();

                if ($id <= 0) throw new RuntimeException('addBankAccount: sin id');

                $this->must($this->qSetBankAccountMethods($id, $scope, $methods), 'addBankAccount formas');

                return [
                    'status'  => 200,
                    'message' => 'Cuenta guardada.',
                    'account' => $this->bankAccountView([
                        'id' => $id, 'branch_id' => $branch, 'bank' => $bank, 'last4' => $last4, 'alias' => $alias, 'methods' => $methods
                    ])
                ];
            });
        }, 'No se pudo guardar la cuenta.');
    }

    /*  La cuenta a donde entra un pago: tarjeta o transferencia (accountKinds)
        con al menos una cuenta dada de alta para esa forma en la sucursal que
        cobra. Sin ninguna, el pago va sin cuenta (NULL, 09/12/2026). El
        efectivo va a caja (NULL). Devuelve la fila de la cuenta, null si no
        lleva, o la respuesta 422 si le falta. $accounts = bankAccountsFor(). */
    protected function paymentAccount(array $payment, array $method, array $accounts) {
        $covered = false;

        foreach ($accounts as $a) {
            if (in_array((int) $payment['method_id'], $a['method_ids'], true)) $covered = true;
        }

        if (!$this->needsAccount($method) || !$covered) return null;

        $account = isset($accounts[$payment['account_id'] ?? 0]) ? $accounts[$payment['account_id']] : null;

        // La cuenta tiene que ser de esa forma de pago (Catálogo › Cuentas bancarias).
        if ($account && !in_array((int) $payment['method_id'], $account['method_ids'], true)) $account = null;

        return $account ?: $this->fail(422, "Elige a qué cuenta entra el pago con {$method['name']}.");
    }

    // Las cuentas que ve la sucursal por id, con sus formas de pago (method_ids).
    protected function bankAccountsFor($branchId) {
        $list = [];

        foreach ($this->qBankAccounts($this->companyId(), $branchId) as $a) {
            $list[(int) $a['id']] = $a + ['method_ids' => $this->bankAccountView($a)['methods']];
        }

        return $list;
    }

    // -- Corte cerrado --

    // '' = el pedido no cuenta en un corte cerrado. Si no, en cuál, para armar la frase.
    protected function closedCut($o) {
        if (!empty($o['closure_day']))         return 'es del día ' . dmy($o['closure_day']) . ', que ya se cerró';
        if ($o['turn_status'] === 'closed')     return 'es del turno ' . $o['turn_folio'] . ', que ya se cerró';

        return '';
    }

    /*  Decisión 4: lo que mueve el dinero de un corte cerrado (editar el total,
        cancelar, descontar al cobrar) lo autoriza quien tiene CUT_EDIT (hoy
        Dueño y Supervisor). Solo aplica a Pendiente: la cotización no cuenta en lo vendido. */
    protected function moneyBlock($o) {
        if ((int) $o['sale_status_id'] !== self::PENDING) return '';

        $cut = $this->closedCut($o);

        if ($cut === '' || Permission::can(self::SECTION, self::CUT_EDIT)) return '';

        return "Este pedido {$cut}: cambiar su total lo autoriza Dueño o Supervisor.";
    }

    /*  Editar un pendiente de un corte cerrado sin CUT_EDIT (como alpha): la
        cajera agrega productos, pero los de días anteriores quedan fijos
        (ctrl-pedidos › fixedBlock). $actions: las del rol, si ya se leyeron. */
    protected function lockOld($o, $actions = null) {
        $actions = $actions === null ? $this->actions() : $actions;

        return !in_array(self::CUT_EDIT, $actions, true)
            && (int) $o['sale_status_id'] === self::PENDING
            && $this->closedCut($o) !== '';
    }

    // La nota que queda en la bitácora cuando se toca el dinero de un corte cerrado.
    protected function cutNote($o) {
        $cut = $this->closedCut($o);

        return $cut === '' ? '' : ucfirst($cut) . ': su corte no cambia.';
    }

    // -- Detalle del corte --

    /*  El folio como sale en pantalla (lista de Pedidos e Historial): «P» los
        pedidos, también los de la tienda en línea; «V» las ventas de mostrador
        (sale_type 2 y 3). Sin folio guardado, el id. */
    protected function saleFolio($typeId, $folio, $id = 0) {
        $number = $folio !== null && $folio !== '' ? $folio : $id;

        return (in_array((int) $typeId, [2, 3], true) ? 'V' : 'P') . $number;
    }

    /*  El modo Detallado del visor de Cortes: cada pedido y cada cobro de esos
        turnos. Es en vivo: la foto del corte Z solo guarda totales. */
    protected function cutDetail(array $turnIds) {
        $sales = array_map(function ($s) {
            return [
                'id'        => (int) $s['id'],
                'folio'     => $this->saleFolio($s['sale_type_id'], $s['folio'], $s['id']),
                'customer'  => trim((string) $s['customer']),
                'status_id' => (int) $s['sale_status_id'],
                'status'    => (string) $s['status'],
                'order'     => (int) $s['sale_type_id'] === 1,
                'subtotal'  => round((float) $s['subtotal'], 2),
                'discount'  => round(abs((float) $s['discount']), 2),
                'total'     => round((float) $s['total'], 2),
                'at'        => $s['created_at']
            ];
        }, $this->qCutSales($turnIds));

        $payments = array_map(function ($p) {
            return [
                'id'       => (int) $p['id'],
                'folio'    => $this->saleFolio($p['sale_type_id'], $p['folio'], $p['sale_id']),
                'customer' => trim((string) $p['customer']),
                'method'   => (string) $p['method'],
                'amount'   => round((float) $p['amount'], 2),
                'at'       => $p['paid_at'],
                'other'    => (int) $p['other'] === 1
            ];
        }, $this->qCutPayments($turnIds));

        return ['sales' => $sales, 'payments' => $payments];
    }

    /*  '' = el aviso de WhatsApp del pedido se puede mandar otra vez (el
        «Reenviar» de alpha). Solo un pedido de verdad: la cotización aún no lo
        es y el cancelado ya no. Quién (Dueño o Supervisor) lo revisa el ctrl. */
    protected function noticeBlock($o) {
        $status = (int) $o['sale_status_id'];

        if ($status === self::QUOTE)     return 'Una cotización no avisa: el aviso sale cuando se vuelve pedido.';
        if ($status === self::CANCELLED) return 'Un pedido cancelado no avisa.';

        return '';
    }

    // -- Reglas de captura --

    // '' = se puede editar. Si no, el motivo en una frase.
    protected function editBlock($o) {
        $status = (int) $o['sale_status_id'];

        if ($status === self::CANCELLED) return 'Un pedido cancelado no se edita.';
        if ((int) $o['delivery_status'] === 1) return 'Un pedido entregado no se edita.';
        if ($status === self::PAID)      return 'Un pedido pagado no se edita.';
        if ($status !== self::QUOTE && $status !== self::PENDING) return 'Este pedido no se puede editar en su estado actual.';

        return '';
    }

    /*  '' = el «Editar» de un pagado se ofrece (con la contraseña de un Dueño
        o Supervisor). El entregado ya no se edita: ni productos ni entrega
        (19/12/2026, lista Pedidos TPV). */
    protected function paidOpenBlock($o) {
        if ((int) $o['sale_status_id'] !== self::PAID) return 'El pedido no está pagado.';
        if ((int) $o['delivery_status'] === 1)         return 'Un pedido entregado no se edita.';

        return '';
    }

    /*  «Editar» un pagado en la captura (como alpha › editOrderPaid con
        paidOpen): sin entregar y con el pase de la contraseña. El entregado
        solo cambia la entrega (editDelivery). '' = se puede. */
    protected function paidEditBlock($o, $id) {
        if ((int) $o['delivery_status'] === 1) return 'El pedido ya se entregó: solo cambian sus datos de entrega.';
        if (!$this->paidPass($id))              return 'Vuelve a abrir el pedido desde la lista: editarlo lo autoriza un Dueño o Supervisor con su contraseña.';

        return '';
    }

    /*  El pase de «Editar» un pagado: lo autoriza un Dueño o Supervisor con
        SU contraseña al abrir (ctrl-pedidos › verifyPaidEdit, como alpha ›
        verifyOrderEditKey) y el guardado lo revisa aquí, sin volver a pedirla.
        Vale para ese pedido y esa sesión PAID_PASS_TTL segundos; se gasta al
        guardar. null = sin pase; si no, ['at', 'user_id', 'name'] de quien autorizó. */
    protected function paidPass($id) {
        $pass = isset($_SESSION['paid_edit'][(int) $id]) ? $_SESSION['paid_edit'][(int) $id] : null;

        return is_array($pass) && (int) ($pass['at'] ?? 0) > time() - self::PAID_PASS_TTL ? $pass : null;
    }

    protected function grantPaidPass($id, array $user) {
        if (!isset($_SESSION['paid_edit']) || !is_array($_SESSION['paid_edit'])) $_SESSION['paid_edit'] = [];

        $_SESSION['paid_edit'][(int) $id] = ['at' => time(), 'user_id' => (int) $user['id'], 'name' => (string) $user['name']];
    }

    protected function dropPaidPass($id) {
        unset($_SESSION['paid_edit'][(int) $id]);
    }

    // Lo que dice la bitácora al guardar un pagado: quién lo autorizó.
    protected function paidPassNote($id) {
        $pass = $this->paidPass($id);

        return $pass ? " (pedido pagado, autorizó {$pass['name']} con contraseña)" : ' (pedido pagado, autorizado con contraseña)';
    }

    /*  Quienes autorizan editar un pagado en la sucursal: el Dueño y los roles
        con 'cancel' de Pedidos (hoy Supervisor). Con su foto (URL; 4 = los
        dirname() de app/order/ctrl/ a pro/) y su color, para el selector. */
    protected function paidEditAuthorizers() {
        return array_map(fn ($u) => ['id' => (int) $u['id'], 'name' => $u['name'], 'photo' => userPhotoUrl($u['photo'], 4), 'color' => (string) $u['color']],
            $this->qDiscountAuthorizers($this->companyId(), $this->branchId(), self::SECTION, 'cancel'));
    }

    /*  La contraseña de quien autoriza (user_id de paidEditAuthorizers), no
        la de quien opera. El mismo freno que needKey (KEY_TRIES, KEY_WAIT).
        Devuelve ['id', 'name'] de quien autorizó o la respuesta de error
        (key = true: la ventana sigue abierta; field = 'user': falta elegirlo). */
    protected function needBossKey($what) {
        $guard = isset($_SESSION['order_key']) && is_array($_SESSION['order_key']) ? $_SESSION['order_key'] : [];
        $fails = isset($guard['fails']) ? (int) $guard['fails'] : 0;
        $until = isset($guard['until']) ? (int) $guard['until'] : 0;

        if ($until > time()) {
            $minutes = (int) ceil(($until - time()) / 60);

            return ['status' => 429, 'message' => 'Demasiados intentos. Espera ' . ($minutes === 1 ? '1 minuto' : "{$minutes} minutos") . ' y vuelve a intentar.', 'key' => true];
        }

        $who  = $this->intOf($this->post('user_id'));
        $user = null;

        foreach ($this->paidEditAuthorizers() as $row) {
            if ($row['id'] === $who) $user = $row;
        }

        if (!$user) return ['status' => 422, 'message' => 'Elige quién autoriza.', 'key' => true, 'field' => 'user'];

        // Sin trim: la contraseña se compara tal cual se escribió, igual que al entrar.
        $key = isset($_POST['key']) ? (string) $_POST['key'] : '';

        if ($key === '') return ['status' => 401, 'message' => "Escribe la contraseña de {$user['name']} para {$what}.", 'key' => true];

        if (!password_verify($key, $this->qUserPassword($user['id']))) {
            $fails++;

            $_SESSION['order_key'] = $fails >= self::KEY_TRIES
                ? ['fails' => 0, 'until' => time() + self::KEY_WAIT]
                : ['fails' => $fails, 'until' => 0];

            $left = self::KEY_TRIES - $fails;

            return [
                'status'  => 401,
                'message' => $left <= 0
                    ? 'Contraseña incorrecta. Espera ' . (int) ceil(self::KEY_WAIT / 60) . ' minutos y vuelve a intentar.'
                    : 'Contraseña incorrecta. Te ' . ($left === 1 ? 'queda 1 intento' : "quedan {$left} intentos") . '.',
                'key'     => true
            ];
        }

        unset($_SESSION['order_key']);

        return $user;
    }

    /*  Quién cancela (como alpha): Dueño o Supervisor (permiso cancel)
        cualquier pedido; quien edita pedidos (la cajera), solo cotizaciones.
        '' = su rol puede; lo demás lo revisa cancelBlock. */
    protected function cancelRole($o, $actions = null) {
        $actions = $actions === null ? $this->actions() : $actions;

        if (in_array('cancel', $actions, true))  return '';
        if (!in_array('update', $actions, true)) return 'Tu rol no puede cancelar pedidos.';

        return (int) $o['sale_status_id'] === self::QUOTE ? '' : 'Tu rol solo cancela cotizaciones: un pedido con anticipo lo cancela Dueño o Supervisor.';
    }

    /*  '' = se puede quitar el descuento (como alpha: cotización o pendiente).
        En un pendiente de un corte cerrado lo autoriza Dueño o Supervisor
        (moneyBlock). $o necesita los campos del corte (qGetOrder, qLockOrder). */
    protected function undiscountBlock($o) {
        $status = (int) $o['sale_status_id'];

        if ((float) $o['discount_amount'] <= 0.005) return 'El pedido no tiene descuento.';
        if ($status === self::CANCELLED)          return 'Un pedido cancelado ya no cambia.';
        if ($status === self::PAID)               return 'El descuento de un pedido pagado ya no se quita.';
        if ($status !== self::QUOTE && $status !== self::PENDING) return 'Este pedido no se puede cambiar en su estado actual.';

        return $this->moneyBlock($o);
    }

    /*  '' = se puede cancelar. Lo que queda a favor pide cliente: ahí se guarda.
        Un pagado lo cancela Dueño o Supervisor (permiso cancel, como todo
        cancelar): lo cobrado en un turno abierto se anula (cancelSplit). Sin
        $payments (la lista) no se sabe cuánto queda a favor: lo revisan el
        detalle y cancelOrder antes de escribir. */
    protected function cancelBlock($o, $payments = null) {
        $status = (int) $o['sale_status_id'];

        if ($status === self::CANCELLED) return 'El pedido ya está cancelado.';
        if (!in_array($status, [self::QUOTE, self::PENDING, self::PAID], true)) return 'Este pedido no se puede cancelar en su estado actual.';
        if ((int) $o['delivery_status'] === 1) return 'Un pedido entregado no se cancela.';

        if ($status === self::PAID && $payments === null) return '';

        $kept = $status === self::PAID ? $this->cancelSplit($o, $payments)['kept'] : round((float) $o['paid'], 2);

        if ($kept > 0 && (int) $o['customer_id'] <= 0) {
            return 'Tiene ' . money($kept) . ' cobrados en turnos ya cerrados y no tiene cliente: no hay a quién dejar el saldo a favor.';
        }

        return '';
    }

    /*  Cancelar un PAGADO: los pagos de un turno que sigue abierto (los del día)
        se desactivan y salen de su corte; lo cobrado en turnos ya cerrados
        queda como saldo a favor, porque esos cortes no cambian.
        undo = los pagos a desactivar · undone = su suma · kept = lo que queda a favor. */
    protected function cancelSplit($o, array $payments) {
        $undo = array_values(array_filter($payments, function ($p) {
            return $p['turn_status'] === 'open';
        }));

        $undone = round(array_sum(array_map(function ($p) { return (float) $p['amount']; }, $undo)), 2);

        return ['undo' => $undo, 'undone' => $undone, 'kept' => round((float) $o['paid'] - $undone, 2)];
    }

    /*  '' = se puede eliminar. Sin dinero, sí. Con dinero, solo el cancelado
        (15/12/2026): sus pagos se anulan y salen del corte, y el saldo a favor
        que dejó la cancelación se le quita al cliente (deleteRefund): la caja le
        devuelve el dinero. Por eso todos deben ser de un turno abierto y el
        cliente debe conservar ese saldo completo. Sin $payments (la fila) no se
        sabe: lo revisan el detalle y deleteOrder. $wallet = saldo a favor del cliente. */
    protected function deleteBlock($o, $payments = null, $wallet = null) {
        if (abs((float) $o['paid']) < 0.005) return '';
        if ((int) $o['sale_status_id'] !== self::CANCELLED) return 'Un pedido cobrado no se elimina: cancélalo para conservar el rastro del dinero.';
        if ($payments === null) return '';

        $closed = array_filter($payments, fn ($p) => $p['turn_status'] !== 'open');

        if ($closed) {
            $sum = round(array_sum(array_map(fn ($p) => (float) $p['amount'], $closed)), 2);

            return 'Tiene ' . money($sum) . ' cobrados en turnos ya cerrados: ese corte no cambia, así que no se elimina.';
        }

        $refund = $this->deleteRefund($payments);
        if ($refund <= 0) return '';

        $customerId = (int) $o['customer_id'];
        $wallet     = $wallet ?? ($customerId > 0 ? $this->qCustomerWallet($customerId) : 0.0);

        if ($wallet + 0.005 < $refund) {
            return 'Al cancelarlo quedaron ' . money($refund) . ' de saldo a favor y al cliente le quedan ' . money(max($wallet, 0)) . ': ya los usó, así que no se elimina.';
        }

        return '';
    }

    /*  foreign = 1: lo cobró otra sucursal que la de quien mira (homeBranchId).
        Ese pago se quita aunque su turno ya cerró y se le puede avisar a esa
        sucursal por WhatsApp (ctrl-cobro › deletePayment). */
    protected function markForeignPayments(array $payments) {
        $home = $this->homeBranchId();

        return array_map(function ($p) use ($home) {
            $p['foreign'] = (int) $p['branch_id'] > 0 && (int) $p['branch_id'] !== $home ? 1 : 0;
            return $p;
        }, $payments);
    }

    // Lo que la cancelación dejó a favor y se quita al eliminar: los pagos que no son del Monedero (PUNTOS).
    protected function deleteRefund(array $payments) {
        return round(array_sum(array_map(fn ($p) => ($p['method_code'] ?? '') === 'PUNTOS' ? 0 : (float) $p['amount'], $payments)), 2);
    }

    /*  Opcion "multiple" del pastel: se suma por cantidad, no por porcion.
        Igual que alpha: grupo marcado como extra o cuyo nombre dice "decoraci".
        Sin grupo tambien cuenta como multiple (no hay grupo que limite a una). */
    protected function isMultiple($isExtra, $groupName, $groupId = 1) {
        if ((int) $groupId <= 0) return true;
        if ((int) $isExtra === 1) return true;

        return mb_stripos((string) $groupName, 'decoraci', 0, 'UTF-8') !== false;
    }

    // -- Entrega --

    /*  '' = se puede marcar entregado. Decisión 5: el saldo se cubre al entregar,
        así que con saldo primero se cobra; la pantalla encadena las dos cosas. */
    protected function deliverBlock($o) {
        $status  = (int) $o['sale_status_id'];
        $balance = round((float) $o['total'] - (float) $o['paid'], 2);

        if ($status === self::CANCELLED)        return 'Un pedido cancelado no se entrega.';
        if ((int) $o['delivery_status'] === 1) return 'El pedido ya se entregó.';
        if ($balance > 0.005)                   return 'Tiene saldo de ' . money($balance) . ': cóbralo antes de entregar.';
        if (!in_array($status, [self::QUOTE, self::PENDING, self::PAID], true)) return 'Este pedido no se puede entregar en su estado actual.';

        return '';
    }

    // Solo el saldo impide entregar: se ofrece «Cobrar y entregar».
    protected function settleFirst($o) {
        return (int) $o['sale_status_id'] !== self::CANCELLED
            && (int) $o['delivery_status'] !== 1
            && round((float) $o['total'] - (float) $o['paid'], 2) > 0.005;
    }

    /*  La contraseña de quien opera, la misma con la que entra. null =
        correcta. Las respuestas llevan key = true para que la pantalla deje la
        ventana abierta y marque el campo.
        KEY_TRIES fallos seguidos hacen esperar KEY_WAIT segundos: sin ese freno
        la contraseña se podría adivinar probando desde una caja abierta.
        $what completa los avisos: «para cancelar», «para quitar un pago»,
        «para editar la entrega», «para eliminar». Entregar ya no la pide. */
    protected function needKey($what) {
        $guard = isset($_SESSION['order_key']) && is_array($_SESSION['order_key']) ? $_SESSION['order_key'] : [];
        $fails = isset($guard['fails']) ? (int) $guard['fails'] : 0;
        $until = isset($guard['until']) ? (int) $guard['until'] : 0;

        if ($until > time()) {
            $minutes = (int) ceil(($until - time()) / 60);

            return ['status' => 429, 'message' => 'Demasiados intentos. Espera ' . ($minutes === 1 ? '1 minuto' : "{$minutes} minutos") . ' y vuelve a intentar.', 'key' => true];
        }

        // Sin trim: la contraseña se compara tal cual se escribió, igual que al entrar.
        $key  = isset($_POST['key']) ? (string) $_POST['key'] : '';
        $hash = $this->qUserPassword($this->userId());

        if ($hash === '') {
            return ['status' => 409, 'message' => "Tu usuario no tiene contraseña. Pide al Dueño que te asigne una para poder {$what}.", 'key' => true];
        }

        if ($key === '') return ['status' => 401, 'message' => "Escribe tu contraseña para {$what}.", 'key' => true];

        if (!password_verify($key, $hash)) {
            $fails++;

            $_SESSION['order_key'] = $fails >= self::KEY_TRIES
                ? ['fails' => 0, 'until' => time() + self::KEY_WAIT]
                : ['fails' => $fails, 'until' => 0];

            $left = self::KEY_TRIES - $fails;

            return [
                'status'  => 401,
                'message' => $left <= 0
                    ? 'Contraseña incorrecta. Espera ' . (int) ceil(self::KEY_WAIT / 60) . ' minutos y vuelve a intentar.'
                    : 'Contraseña incorrecta. Te ' . ($left === 1 ? 'queda 1 intento' : "quedan {$left} intentos") . '.',
                'key'     => true
            ];
        }

        unset($_SESSION['order_key']);

        return null;
    }

    // -- Autorizar un descuento --

    /*  Un motivo con requires_authorization (hoy «Cortesía de la Casa») lo
        autoriza ahí mismo un Dueño o Supervisor con su contraseña. Si quien
        cobra es el Dueño (isOwner), lo autoriza él: no pide contraseña
        (selfAuthorizes). El Supervisor que cobra sí la escribe.

        discountAuthorize: revisa quién autoriza y su contraseña, y deja en la
        sesión un pase para ese motivo y hasta ese monto (PASS_TTL segundos).
        El cobro lo manda como auth y discountPass lo revisa. passSpend lo quita
        cuando la venta o el cobro quedaron: cada pase sirve una vez.
        $section: la del cobro ('pos-ventas' o 'pos-pedidos'), donde se revisa
        la casilla «Autorizar descuento» de quien autoriza. */
    const PASS_TTL = 7200;

    private $passUsed = [];

    // El Dueño que cobra autoriza él mismo: sin pase ni contraseña.
    protected function selfAuthorizes() {
        return $this->isOwner();
    }

    // Quienes pueden autorizar en la sucursal: el Dueño y los roles con la casilla. Solo id y nombre.
    protected function discountAuthorizers($section) {
        return array_map(fn ($u) => ['id' => (int) $u['id'], 'name' => $u['name']],
            $this->qDiscountAuthorizers($this->companyId(), $this->branchId(), $section, self::AUTH_DISCOUNT));
    }

    protected function discountAuthorize($section) {
        $reasonId = $this->intOf($this->post('reason_id'));
        $amount   = $this->amountOf($this->post('amount'), null);
        $who      = $this->intOf($this->post('user_id'));
        $key      = isset($_POST['key']) ? (string) $_POST['key'] : '';
        $reason   = null;

        foreach ($this->qDiscountReasons($this->companyId()) as $row) {
            if ((int) $row['id'] === $reasonId) $reason = $row;
        }

        if (!$reason)                           return $this->fail(422, 'Ese motivo de descuento ya no existe.');
        if ((int) $reason['requires_authorization'] !== 1) return $this->fail(422, "«{$reason['name']}» no pide autorización.");
        if ($amount === null || $amount <= 0)   return $this->fail(422, 'El descuento tiene que ser mayor a $0.');

        $guard = isset($_SESSION['discount_key']) && is_array($_SESSION['discount_key']) ? $_SESSION['discount_key'] : [];

        if ((int) ($guard['until'] ?? 0) > time()) {
            $minutes = (int) ceil(((int) $guard['until'] - time()) / 60);

            return ['status' => 429, 'message' => 'Demasiados intentos. Espera ' . ($minutes === 1 ? '1 minuto' : "{$minutes} minutos") . ' y vuelve a intentar.', 'key' => true];
        }

        $user = null;

        foreach ($this->discountAuthorizers($section) as $row) {
            if ($row['id'] === $who) $user = $row;
        }

        if (!$user)      return ['status' => 422, 'message' => 'Elige quién autoriza.', 'field' => 'user'];
        if ($key === '') return ['status' => 401, 'message' => "Escribe la contraseña de {$user['name']}.", 'key' => true];

        if (!password_verify($key, $this->qUserPassword($user['id']))) {
            $fails = (int) ($guard['fails'] ?? 0) + 1;
            $left  = self::KEY_TRIES - $fails;

            $_SESSION['discount_key'] = $left <= 0 ? ['fails' => 0, 'until' => time() + self::KEY_WAIT] : ['fails' => $fails, 'until' => 0];

            return [
                'status'  => 401,
                'message' => $left <= 0
                    ? 'Contraseña incorrecta. Espera ' . (int) ceil(self::KEY_WAIT / 60) . ' minutos y vuelve a intentar.'
                    : 'Contraseña incorrecta. ' . ($left === 1 ? 'Queda 1 intento' : "Quedan {$left} intentos") . '.',
                'key'     => true
            ];
        }

        unset($_SESSION['discount_key']);

        // Los pases vencidos se limpian aquí.
        $passes = isset($_SESSION['discount_pass']) && is_array($_SESSION['discount_pass']) ? $_SESSION['discount_pass'] : [];
        $passes = array_filter($passes, fn ($p) => (int) ($p['until'] ?? 0) > time());
        $token  = bin2hex(random_bytes(16));

        $passes[$token] = ['user_id' => $user['id'], 'name' => $user['name'], 'reason_id' => (int) $reason['id'], 'amount' => $amount, 'until' => time() + self::PASS_TTL];

        $_SESSION['discount_pass'] = $passes;

        return ['status' => 200, 'message' => "Autorizó {$user['name']}.", 'auth' => ['token' => $token, 'user' => $user['name'], 'amount' => $amount, 'reason_id' => (int) $reason['id']]];
    }

    /*  El pase de un descuento con motivo que pide autorización: ['user_id',
        'name'] de quien autorizó, o la respuesta de error. $amount: lo que se
        descuenta ya calculado aquí; no puede pasar de lo autorizado. $pos: el
        renglón, para el aviso ('Renglón 2'); '' = el de la venta. */
    protected function discountPass($token, $reason, $amount, $pos = '') {
        if ($this->selfAuthorizes()) {
            return ['user_id' => (int) $this->userId(), 'name' => trim((string) ($_SESSION['user'] ?? '')) ?: 'el Dueño'];
        }

        $token = (string) $token;
        $pass  = $token !== '' && isset($_SESSION['discount_pass'][$token]) ? $_SESSION['discount_pass'][$token] : null;
        $where = $pos !== '' ? "{$pos}: " : '';

        if (!$pass || (int) $pass['reason_id'] !== (int) $reason['id']) {
            return $this->fail(403, "{$where}«{$reason['name']}» lo autoriza un Dueño o Supervisor con su contraseña. Vuelve a aplicar el descuento.");
        }

        if ((int) $pass['until'] <= time()) {
            return $this->fail(403, "{$where}la autorización de «{$reason['name']}» venció. Vuelve a aplicar el descuento.");
        }

        if ($amount > (float) $pass['amount'] + 0.005) {
            return $this->fail(403, "{$where}el descuento ya pasa de lo que autorizó {$pass['name']} (" . money($pass['amount']) . '). Vuelve a aplicarlo.');
        }

        $this->passUsed[$token] = true;

        return ['user_id' => (int) $pass['user_id'], 'name' => (string) $pass['name']];
    }

    // Con la venta o el cobro ya guardados: sus pases no vuelven a servir.
    protected function passSpend() {
        foreach (array_keys($this->passUsed) as $token) unset($_SESSION['discount_pass'][$token]);

        $this->passUsed = [];
    }

    /*  Marca entregado. Valida despues de bloquear el pedido (FOR UPDATE): dos
        clics o dos cajas a la vez no lo entregan dos veces. sale no tiene
        delivered_at: la hora queda en la bitacora con quien entregó. Pide
        'update' de Pedidos; sin contraseña (la pantalla solo confirma). */
    protected function deliver($id) {
        $fail = $this->need('update', 'entregar pedidos') ?: $this->needBranch();
        if ($fail) return $fail;

        if ($id <= 0) return $this->fail(422, 'Falta el pedido.');

        $fail = $this->adoptOrderBranch($id, 'deliver');
        if ($fail) return $fail;

        return $this->attempt(function () use ($id) {
            return $this->transaction(function () use ($id) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                $block = $this->deliverBlock($order);
                if ($block !== '') return $this->fail(409, $block);

                $this->must($this->qUpdateOrder([
                    'values' => ['delivery_status'],
                    'where'  => ['id'],
                    'data'   => [1, $id]
                ]), 'deliver');

                $how = (int) $order['delivery_method'] === 1 ? 'envío a domicilio' : 'recoge en tienda';

                $this->log($id, 'delivery', 'Pedido entregado',
                    'Entregado el ' . date('d/m/Y') . ' a las ' . hour12(date('H:i:s')) . " ({$how}).");

                // Al entregarse sale del almacén lo que lleva inventario (decisión 27/11/2026).
                $this->invSaleOut($id);

                return $this->ok("Pedido P{$id} entregado.", ['id' => $id]);
            });
        }, 'No se pudo marcar el pedido como entregado.');
    }

    // -- Estado de entrega (como alpha) --

    // Los tres estados de alpha en sale.delivery_status.
    const DELIVERY_STATES = [0 => 'No entregado', 1 => 'Entregado', 2 => 'Para producir'];

    /*  '' = se puede cambiar el estado de entrega. Como alpha: en cotización y cancelado no aplica.
        Ya entregado, solo el Dueño o root (isOwner incluye root) lo regresan. */
    protected function deliveryStateBlock($o) {
        $status = (int) $o['sale_status_id'];

        if ($status === self::CANCELLED) return 'Un pedido cancelado no se entrega.';
        if ($status === self::QUOTE)     return 'Una cotización no se entrega.';
        if (!in_array($status, [self::PENDING, self::PAID], true)) return 'Este pedido no cambia de entrega en su estado actual.';
        if ((int) $o['delivery_status'] === 1 && !$this->isOwner()) return 'Ya se entregó: solo el Dueño o root (Developer) cambian su estado.';

        return '';
    }

    /*  Como alpha (updateDeliveryStatus): Entregado, Para producir o No
        entregado, de un clic. Sin contraseña, sin motivo y sin pedir el saldo
        cubierto: el saldo se sigue cobrando con «Cobrar». Pide 'update' de
        Pedidos; un pedido de otra sucursal sigue la regla de alpha
        (adoptOrderBranch 'deliver'). El cambio queda en la bitácora. */
    protected function setDeliveryState($id) {
        $fail = $this->need('update', 'cambiar la entrega de pedidos') ?: $this->needBranch();
        if ($fail) return $fail;

        if ($id <= 0) return $this->fail(422, 'Falta el pedido.');

        $raw = trim((string) $this->post('state'));

        if (!in_array($raw, ['0', '1', '2'], true)) return $this->fail(422, 'Elige el estado de entrega.');

        $state = (int) $raw;

        $fail = $this->adoptOrderBranch($id, 'deliver');
        if ($fail) return $fail;

        return $this->attempt(function () use ($id, $state) {
            return $this->transaction(function () use ($id, $state) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                $block = $this->deliveryStateBlock($order);
                if ($block !== '') return $this->fail(409, $block);

                $text   = self::DELIVERY_STATES[$state];
                $before = (int) $order['delivery_status'];

                if ($before === $state) return $this->ok("El pedido P{$id} ya estaba como «{$text}».", ['id' => $id, 'state' => $state]);

                $this->must($this->qUpdateOrder([
                    'values' => ['delivery_status'],
                    'where'  => ['id'],
                    'data'   => [$state, $id]
                ]), 'setDeliveryState');

                $this->log($id, 'delivery', 'Pedido marcado como ' . mb_strtolower($text, 'UTF-8'),
                    'Antes: ' . (self::DELIVERY_STATES[$before] ?? 'Sin estado') . '. Cambió el ' . date('d/m/Y') . ' a las ' . hour12(date('H:i:s')) . '.');

                // Entregado saca del almacén; dejar de estar entregado lo regresa.
                if ($state === 1)       $this->invSaleOut($id);
                elseif ($before === 1)  $this->invSaleBack($id, "El pedido P{$id} regresó a «{$text}»");

                return $this->ok("Pedido P{$id}: {$text}.", ['id' => $id, 'state' => $state]);
            });
        }, 'No se pudo cambiar el estado de entrega.');
    }

    // -- Datos de entrega --

    /*  '' = se pueden cambiar los datos de entrega. A diferencia de editBlock,
        el pagado sí entra: aquí no se tocan productos ni dinero. El entregado
        también, como alpha: solo el cancelado queda fuera. */
    protected function deliveryBlock($o) {
        $status = (int) $o['sale_status_id'];

        if ($status === self::CANCELLED) return 'Un pedido cancelado no se edita.';
        if (!in_array($status, [self::QUOTE, self::PENDING, self::PAID], true)) return 'Este pedido no se puede editar en su estado actual.';

        return '';
    }

    /*  «Editar datos de entrega» (como alpha): solo fecha, hora, tipo de
        entrega, dirección y nota. Lo abren Pedidos y Calendario desde el
        detalle, así que no depende de ver la tabla. Pide 'update' de Pedidos.
        Un pedido pagado lo autoriza Dueño o Supervisor (permiso cancel) con su
        contraseña.
        $paidEdit = «Editar» de un pedido pagado y entregado (alpha › editOrderPaid):
        los mismos campos, pero lo hace quien edita pedidos, con el pase que
        autorizó un Dueño o Supervisor (paidPass) y el turno de hoy abierto. Todo se valida antes de escribir: transaction()
        confirma lo hecho aunque se devuelva un fail.
        $notice: al guardar, los renglones de la bitácora (lo que avisa «Pedido editado» por WhatsApp en ctrl-pedidos). */
    protected function editDelivery($id, $paidEdit = false, &$notice = null) {
        $fail = $this->need('update', $paidEdit ? 'editar pedidos' : 'editar la entrega de pedidos') ?: $this->needBranch();
        if ($fail) return $fail;

        if ($id <= 0) return $this->fail(422, 'Falta el pedido.');

        $method   = $this->post('delivery_method') === '1' ? 1 : 0;
        $date     = $this->postDate('delivery_date', null);
        $time     = $this->postTime('delivery_time');
        $location = $method === 1 ? trim((string) preg_replace('/\s+/u', ' ', $this->post('location'))) : '';
        $note     = $this->textOrNull('note');

        if ($date === null)                    return $this->fail(422, 'Elige la fecha de entrega.');
        if ($time === null)                    return $this->fail(422, 'Elige la hora de entrega.');
        // Con envío a domicilio la dirección es opcional, igual que en la captura.
        if ($this->tooLong($location, 255))    return $this->fail(422, 'La dirección admite hasta 255 caracteres.');
        if ($this->tooLong($note, 2000))       return $this->fail(422, 'La nota admite hasta 2,000 caracteres.');

        $fail = $paidEdit
            ? ($this->adoptOrderBranch($id, 'edit') ?: $this->needEditTurn())
            : $this->adoptOrderBranch($id, 'delivery');
        if ($fail) return $fail;

        $in = [
            'method'   => $method,
            'date'     => $date,
            'time'     => $time,
            'location' => $location === '' ? null : $location,
            'note'     => $note
        ];

        return $this->attempt(function () use ($id, $in, $paidEdit, &$notice) {
            return $this->transaction(function () use ($id, $in, $paidEdit, &$notice) {
                $order = $this->qLockOrder($id, $this->branchId());

                if (!$order) return $this->fail(404, "El pedido P{$id} no existe en " . $this->scope()['branch'] . '.');

                $block = $this->deliveryBlock($order);
                if ($block !== '') return $this->fail(409, $block);

                // La fecha que ya tenía se respeta aunque haya pasado: solo una nueva no puede ser anterior a hoy.
                if ((string) $order['delivery_date'] !== $in['date'] && $in['date'] < date('Y-m-d')) {
                    return $this->fail(422, 'La fecha de entrega no puede ser anterior a hoy.');
                }

                $paid = (int) $order['sale_status_id'] === self::PAID;

                if ($paidEdit && !$paid) return $this->fail(409, 'El pedido ya no está pagado: vuelve a abrirlo para editarlo.');

                // «Editar» un pagado: lo autorizó un Dueño o Supervisor al abrir (paidPass); sin pase, se vuelve a pedir.
                if ($paid) {
                    $fail = $paidEdit
                        ? ($this->paidPass($id) ? null : ['status' => 401, 'message' => 'La autorización para editar el pedido venció: vuelve a pedirla.', 'key' => true])
                        : ($this->need('cancel', 'editar la entrega de un pedido pagado') ?: $this->needKey('editar la entrega'));
                    if ($fail) return $fail;
                }

                $changes = $this->deliveryChanges($order, $in);

                if (empty($changes)) return $this->ok('Sin cambios.', ['id' => $id, 'unchanged' => true, 'changes' => []]);

                $this->must($this->qUpdateOrder([
                    'values' => ['delivery_method', 'delivery_date', 'delivery_time', 'location', 'note', 'edit_user_id', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$in['method'], $in['date'], $in['time'], $in['location'], $in['note'], $this->userId() ?: null, $id]
                ]), 'editDelivery');

                $this->log($id, 'edition', 'Pedido editado',
                    implode(' · ', array_column($changes, 'log')) . ($paidEdit ? $this->paidPassNote($id) : ($paid ? ' (pedido pagado, autorizado con contraseña)' : '')));

                // La pantalla lista cada cambio: campo, antes y después.
                $shown = array_map(function ($c) {
                    return ['field' => $c['field'], 'before' => $c['before'], 'after' => $c['after']];
                }, $changes);

                $notice = array_column($changes, 'log');

                return $this->ok($paidEdit ? "Pedido P{$id} actualizado." : "Entrega del pedido P{$id} actualizada.", ['id' => $id, 'changes' => $shown]);
            });
        }, 'No se pudo guardar la entrega.');
    }

    /*  Lo que cambia de la entrega: campo, antes, después y su renglón de
        bitácora (log), con las mismas frases que deja editar el pedido. */
    protected function deliveryChanges($order, array $in) {
        $names   = ['Recoge en tienda', 'Envío a domicilio'];
        $changes = [];

        if ((string) $order['delivery_date'] !== $in['date']) {
            $before    = dmy($order['delivery_date']) ?: 'sin fecha';
            $after     = dmy($in['date']);
            $changes[] = ['field' => 'Fecha de entrega', 'before' => $before, 'after' => $after, 'log' => "Fecha de entrega: {$before} » {$after}"];
        }

        if (substr((string) $order['delivery_time'], 0, 5) !== substr($in['time'], 0, 5)) {
            $before    = hour12($order['delivery_time']) ?: 'sin hora';
            $after     = hour12($in['time']);
            $changes[] = ['field' => 'Hora de entrega', 'before' => $before, 'after' => $after, 'log' => "Hora: {$before} » {$after}"];
        }

        $was = (int) $order['delivery_method'] === 1 ? 1 : 0;

        if ($was !== $in['method']) {
            $changes[] = ['field' => 'Tipo de entrega', 'before' => $names[$was], 'after' => $names[$in['method']], 'log' => "Entrega: {$names[$was]} » {$names[$in['method']]}"];
        }

        $place = trim((string) preg_replace('/\s+/u', ' ', (string) $order['location']));

        if ($in['location'] !== null && $place !== $in['location']) {
            $changes[] = ['field' => 'Dirección', 'before' => $place !== '' ? $place : 'sin dirección', 'after' => $in['location'], 'log' => 'Dirección: ' . $in['location']];
        }

        $note = trim((string) $order['note']);

        if ($note !== (string) $in['note']) {
            $changes[] = ['field' => 'Nota', 'before' => $note !== '' ? $note : 'sin nota', 'after' => $in['note'] !== null ? $in['note'] : 'sin nota', 'log' => 'Nota actualizada'];
        }

        return $changes;
    }

    // -- Detalle --

    /*  El detalle completo: lo abren Pedidos y Calendario con el mismo modal.
        Cada ctrl valida antes su permiso de ver. A quien no ve Pedidos
        (Producción) le llega sin importes ni abonos: limited = true.
        Con all = 1 (vista «todas») también abre el de otra sucursal que el rol
        deja ver en $section: foreign = true, con las reglas de alpha (foreignCan). */
    protected function orderBundle($id, $section = self::SECTION) {
        $branch  = $this->scope()['branch'];
        $order   = $id > 0 ? $this->qGetOrder($id, $this->branchId()) : null;
        $place   = null;
        $foreign = false;

        if (!$order && $this->post('all') === '1') {
            $place = $this->orderBranch($id, $section);

            if ($place) {
                $order   = $this->qGetOrder($id, (int) $place['branch_id']);
                $foreign = (bool) $order;
            }
        }

        if (!$order) {
            $where = count($this->readBranches($section)) > 1 ? 'tus sucursales' : $branch;

            return $this->fail(404, "El pedido P{$id} no existe en {$where}.");
        }

        $lines   = $this->qOrderLines($id);
        $lineIds = array_map('intval', array_column($lines, 'id'));
        $images  = $this->groupBy($this->qLineImages($lineIds), 'detail_sale_id');
        $customs = [];

        foreach ($lines as $line) {
            if ((int) $line['is_custom'] === 1) $customs[] = (int) $line['product_id'];
        }

        $modifiers = $this->groupBy($this->qProductModifiers(array_values(array_unique($customs))), 'product_id');

        foreach ($lines as &$line) {
            $line['images']    = isset($images[$line['id']]) ? $images[$line['id']] : [];
            $line['modifiers'] = ((int) $line['is_custom'] === 1 && isset($modifiers[$line['product_id']]))
                               ? $modifiers[$line['product_id']]
                               : [];

            foreach ($line['modifiers'] as &$modifier) {
                $modifier['multiple'] = $this->isMultiple($modifier['is_extra'], $modifier['group_name'], $modifier['modifier_group_id']);
            }
            unset($modifier);
        }
        unset($line);

        $payments = $this->markForeignPayments($this->qPayments($id));
        $can      = $foreign ? $this->foreignCan($order, $place, $payments) : $this->orderCan($order, $payments);

        /*  Bitácora y «Capturó / Produjo»: solo con su permiso (hoy Dueño y
            Supervisor). Sin él no viajan: ni con las herramientas del navegador
            se ven. produced_at sí va: con él se pinta «Ya se elaboró». */
        $see = [
            'history' => Permission::can(self::SECTION, self::SEE_LOG),
            'staff'   => Permission::can(self::SECTION, self::SEE_STAFF)
        ];

        if (!$see['staff']) unset($order['created_by'], $order['produced_by']);

        $bundle = [
            'status'    => 200,
            'branch'    => $foreign ? $place['branch'] : $branch,
            'order'     => $order,
            'lines'     => $lines,
            'payments'  => $payments,
            'history'   => $see['history'] ? $this->qHistory($id) : [],
            'see'       => $see,
            'actions'   => $this->actions(),
            'can'       => $can,
            'limited'   => false,
            'foreign'   => $foreign,
            'edit_turn' => $this->editTurn($can, $foreign ? $place : null)
        ];

        // El dinero de otra sucursal sale solo si ahí el rol ve Pedidos.
        $limited = $foreign ? !isset($this->viewBranches(self::SECTION)[(int) $place['branch_id']]) : $this->limited();

        return $limited ? $this->withoutMoney($bundle) : $bundle;
    }

    /*  El detalle sin dinero. Se quita aquí y no en la pantalla: lo que no viaja
        no se puede ver ni con las herramientas del navegador. */
    protected function withoutMoney($bundle) {
        foreach (['subtotal', 'discount_amount', 'discount_percent', 'discount_note', 'discount_reason', 'total', 'paid'] as $key) {
            unset($bundle['order'][$key]);
        }

        foreach ($bundle['lines'] as &$line) {
            unset($line['price'], $line['discount_amount']);

            foreach ($line['modifiers'] as &$modifier) {
                unset($modifier['price']);
            }
            unset($modifier);
        }
        unset($line);

        // Los motivos pueden traer cifras («Tiene saldo de $700…»).
        foreach (['edit_reason', 'money_reason', 'cancel_reason', 'pay_reason', 'deliver_reason'] as $key) {
            if (strpos((string) $bundle['can'][$key], '$') !== false) $bundle['can'][$key] = 'No disponible para tu rol.';
        }

        $bundle['payments'] = [];
        $bundle['history']  = $this->historyWithoutMoney($bundle['history']);
        $bundle['limited']  = true;

        return $bundle;
    }

    /*  La bitácora sin dinero. Cobros, descuentos, precios y pagos quitados no
        salen. Del resto, cada cambio va separado por « · »: se quitan los que
        traen «$»; si antes de la raya («Pedido creado — total $800») hay texto
        limpio, ese se conserva. Un renglón que se queda sin texto no sale,
        salvo el de creación, que dice quién capturó y cuándo. */
    protected function historyWithoutMoney(array $rows) {
        $clean = function ($text) {
            $parts = [];

            foreach (explode(' · ', (string) $text) as $part) {
                if (strpos($part, '$') !== false) $part = trim(explode(' — ', $part)[0]);

                if ($part !== '' && strpos($part, '$') === false) $parts[] = $part;
            }

            return implode(' · ', $parts);
        };

        $out = [];

        foreach ($rows as $row) {
            if (in_array($row['type'], ['payment', 'discount', 'price', 'deletion'], true)) continue;

            $had = $row['action'] !== '' || $row['detail'] !== '';

            $row['action'] = $clean($row['action']);
            $row['detail'] = $clean($row['detail']);

            if ($had && $row['action'] === '' && $row['detail'] === '' && $row['type'] !== 'event') continue;

            $out[] = $row;
        }

        return $out;
    }

    // Lo que se puede hacer con el pedido y, si no, por que. $payments: sus pagos (qPayments), para cancelar un pagado.
    protected function orderCan($order, $payments = null) {
        $actions = $this->actions();
        $update  = in_array('update', $actions, true);
        $boss    = in_array('cancel', $actions, true);
        $edit    = $update ? $this->editBlock($order) : 'Tu rol no puede editar pedidos.';
        $role    = $this->cancelRole($order, $actions);
        $cancel  = $role === '' ? $this->cancelBlock($order, $payments) : $role;
        $pay     = in_array('create', $actions, true) ? $this->payBlock($order) : 'Tu rol no puede cobrar pedidos.';
        $deliver = $update ? $this->deliverBlock($order) : 'Tu rol no puede entregar pedidos.';
        $money   = $this->moneyBlock($order);
        $alive   = (int) $order['sale_status_id'] !== self::CANCELLED;
        $given   = (int) $order['delivery_status'] === 1;
        $state   = $update ? $this->deliveryStateBlock($order) : 'Tu rol no puede cambiar la entrega.';
        $delete  = $this->deleteRole($order) ?: $this->deleteBlock($order, $payments);
        $lockOld = $update && $this->lockOld($order, $actions);

        // Datos de entrega: el pagado lo edita solo Dueño o Supervisor, con contraseña.
        $isPaid   = (int) $order['sale_status_id'] === self::PAID;
        $delivery = !$update ? 'Tu rol no puede editar pedidos.' : $this->deliveryBlock($order);

        if ($delivery === '' && $isPaid && !$boss) $delivery = 'La entrega de un pedido pagado la edita Dueño o Supervisor.';

        // «Editar» un pagado sin entregar (como alpha): quien edita pedidos, con la contraseña de un Dueño o Supervisor. paid_pass = ya autorizó (paidPass).
        $paidEdit = !$update ? 'Tu rol no puede editar pedidos.' : $this->paidOpenBlock($order);

        // Quitar el descuento es editarlo: «Editar descuento» (17/12/2026, el Dueño).
        $undiscount = in_array(self::EDIT_DISCOUNT, $actions, true) ? $this->undiscountBlock($order) : 'Solo el Dueño cambia o quita un descuento.';

        $notice = $boss ? $this->noticeBlock($order) : 'Solo Dueño o Supervisor envían el aviso por WhatsApp.';

        return [
            'notify'          => $notice === '',
            'notify_reason'   => $notice,
            'edit'            => $edit === '',
            'edit_reason'     => $edit,
            'edit_paid'       => $paidEdit === '',
            'edit_paid_reason' => $paidEdit,
            'paid_pass'       => $paidEdit === '' && $this->paidPass((int) $order['id']) !== null,
            'lock_old'        => $lockOld,
            'lock_reason'     => $lockOld ? 'Este pedido ' . $this->closedCut($order) . ': puedes agregar productos, pero los de días anteriores quedan fijos. Cambiarlos o quitarlos lo autoriza Dueño o Supervisor.' : '',
            'money'           => $money === '',
            'money_reason'    => $money,
            'cut'             => $this->closedCut($order),
            'cancel'          => $cancel === '',
            'cancel_reason'   => $cancel,
            'pay'             => $pay === '',
            'pay_reason'      => $pay,
            'deliver'         => $deliver === '',
            'deliver_reason'  => $deliver,
            'settle'          => $update && $pay === '' && $this->settleFirst($order),
            'delivery_state'  => $state === '',
            'delivery_state_reason' => $state,
            'delivery'        => $delivery === '',
            'delivery_reason' => $delivery,
            'delivery_key'    => $delivery === '' && $isPaid,
            'delete'          => $delete === '',
            'delete_reason'   => $delete,
            'remove_discount' => $undiscount === '',
            'remove_discount_reason' => $undiscount,
            // Entregado = el dinero ya se cerró con el cliente: primero se marca «No entregado».
            'delete_payment'  => $alive && !$given && in_array('delete', $actions, true),
            // Cambiar la forma de un pago (como alpha): PAY_METHOD; el turno del pago lo revisa la pantalla y ctrl-cobro.
            'payment_method'  => $alive && in_array(self::PAY_METHOD, $actions, true)
        ];
    }

    protected function groupBy(array $rows, $key) {
        $groups = [];

        foreach ($rows as $row) {
            $groups[$row[$key]][] = $row;
        }

        return $groups;
    }

    // -- Respuestas --

    protected function ok($message, $extra = []) {
        return array_merge(['status' => 200, 'message' => $message], $extra);
    }

    protected function fail($status, $message) {
        return ['status' => $status, 'message' => $message];
    }

    // dispatch no atrapa excepciones: sin esto el cliente recibiria un 500 vacio.
    protected function attempt(callable $fn, $message) {
        try {
            return $fn();
        } catch (Throwable $e) {
            $this->writeToLog('[ PEDIDOS ] :: ' . $e->getMessage());

            return ['status' => 500, 'message' => $message, 'row' => []];
        }
    }

    // -- Lectura del POST --

    protected function post($key, $default = '') {
        return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
    }

    protected function postId($key = 'id') {
        return (int) $this->post($key, '0');
    }

    // Un select sin eleccion llega como '' o '0'.
    protected function selectOrNull($key) {
        $value = $this->post($key);

        return ($value === '' || $value === '0') ? null : (int) $value;
    }

    // 'AAAA-MM-DD' valida o $default.
    protected function postDate($key, $default) {
        $value = $this->post($key);
        $date  = DateTime::createFromFormat('Y-m-d', $value);

        return ($date && $date->format('Y-m-d') === $value) ? $value : $default;
    }

    // 'HH:MM' o 'HH:MM:SS' valida -> 'HH:MM:00'. Otra cosa = null.
    protected function postTime($key) {
        $value = $this->post($key);

        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::[0-5]\d)?$/', $value, $m)) return null;

        return $m[1] . ':' . $m[2] . ':00';
    }

    protected function textOrNull($key) {
        $value = $this->post($key);

        return $value === '' ? null : $value;
    }

    // Arreglo mandado como JSON. Lo que no sea arreglo = null.
    protected function postedJson($key) {
        $value = json_decode($this->post($key), true);

        return is_array($value) ? $value : null;
    }

    // -- Validacion --

    protected function tooLong($value, $max) {
        return $value !== null && mb_strlen((string) $value, 'UTF-8') > $max;
    }

    // Monto >= 0 de un valor suelto. Vacio = $default. Invalido o negativo = null.
    protected function amountOf($raw, $default = 0, $decimals = 2) {
        $raw = str_replace(['$', ',', ' '], '', trim((string) $raw));

        if ($raw === '') return $default;
        if (!preg_match('/^(\d+(\.\d*)?|\.\d+)$/', $raw)) return null;

        return round((float) $raw, $decimals);
    }

    // Entero de un valor suelto. Otra cosa = null.
    protected function intOf($raw) {
        $raw = trim((string) $raw);

        return preg_match('/^-?\d+$/', $raw) ? (int) $raw : null;
    }

    // -- Escritura --

    // _Insert, _Update y _CUD avisan con un string o false; aqui se vuelve excepcion.
    protected function must($result, $what) {
        if ($result !== true) {
            throw new RuntimeException($what . ': ' . (is_string($result) ? $result : 'sin respuesta de la base'));
        }

        return true;
    }

    // Quien hace la operacion. 0 = sesion sin usuario.
    protected function userId() {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
    }

    // -- Bitacora y doble envio --

    protected function log($saleId, $type, $title, $text) {
        $this->must($this->qCreateHistory([
            'values' => ['sale_id', 'user_id', 'type', 'title', 'action', 'detail', 'active'],
            'data'   => [$saleId, $this->userId() ?: null, $type, mb_substr($title, 0, 50, 'UTF-8'), mb_substr($text, 0, 255, 'UTF-8'), $text, 1]
        ]), 'log');
    }

    /*  Un mismo envio (doble clic, red que reintenta) no guarda dos veces: la
        sesion recuerda las ultimas 20 respuestas por token. PHP no suelta la
        sesion hasta terminar la peticion, asi que el segundo envio espera al
        primero y encuentra su respuesta. */
    protected function tokenResult($token) {
        if (!preg_match('/^[a-f0-9]{16,64}$/', $token)) {
            return $this->fail(400, 'Falta el identificador del envío. Recarga la página e intenta de nuevo.');
        }

        return isset($_SESSION['order_tokens'][$token]) ? $_SESSION['order_tokens'][$token] : null;
    }

    protected function rememberToken($token, $answer) {
        if (!isset($answer['status']) || $answer['status'] !== 200) return;

        $tokens = isset($_SESSION['order_tokens']) && is_array($_SESSION['order_tokens']) ? $_SESSION['order_tokens'] : [];

        unset($tokens[$token]);
        $tokens[$token] = $answer;

        $_SESSION['order_tokens'] = array_slice($tokens, -20, 20, true);
    }
}

// -- Formato --
// La tabla y el detalle pintan HTML: todo lo que venga de la base pasa por h().

if (!function_exists('h')) {
    function h($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

// El signo va antes del $: "-$55.00", no "$-55.00".
if (!function_exists('money')) {
    function money($number) {
        $number = round((float) $number, 2);

        return ($number < 0 ? '-' : '') . '$' . number_format(abs($number), 2);
    }
}

// 'AAAA-MM-DD...' -> 'DD/MM/AAAA'. Vacio o invalido -> ''.
if (!function_exists('dmy')) {
    function dmy($date) {
        $time = $date ? strtotime($date) : false;

        return $time ? date('d/m/Y', $time) : '';
    }
}

// 'AAAA-MM-DD...' -> 'jueves 17 de diciembre del 2026'. Vacio o invalido -> ''.
if (!function_exists('naturalDate')) {
    function naturalDate($date) {
        $time = $date ? strtotime($date) : false;

        if (!$time) return '';

        $days   = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];
        $months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        return $days[(int) date('w', $time)] . ' ' . date('j', $time) . ' de ' . $months[(int) date('n', $time) - 1] . ' del ' . date('Y', $time);
    }
}

// Fecha de la lista como en alpha/pedidos (formatSpanishDate): "Hoy" resaltado,
// "Ayer" o '13/nov/2026'. Sin strftime (deprecado). Vacio o invalido -> ''.
if (!function_exists('shortDate')) {
    function shortDate($date) {
        $time = $date && strpos($date, '0000-00-00') !== 0 ? strtotime($date) : false;

        if (!$time) return '';

        $day = date('Y-m-d', $time);

        if ($day === date('Y-m-d'))                      return '<span class="text-amber-600 font-semibold">Hoy</span>';
        if ($day === date('Y-m-d', strtotime('-1 day'))) return 'Ayer';

        $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

        return date('d', $time) . '/' . $months[(int) date('n', $time) - 1] . '/' . date('Y', $time);
    }
}

// '16:00:00' -> '4:00 PM'.
if (!function_exists('hour12')) {
    function hour12($time) {
        $stamp = $time ? strtotime('2000-01-01 ' . $time) : false;

        return $stamp ? date('g:i A', $stamp) : '';
    }
}
