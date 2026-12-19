/*  Pedidos › gestión de pagos: cobrar, ver los pagos y quitar uno.

    Entra desde la tabla (los importes Total, Abono y Saldo, y el menú
    «Cobrar» o «Pagos»), desde el detalle, el calendario y Clientes. Si vino
    del detalle, al terminar o al cerrar vuelve a abrirlo.

    Ventana horizontal de dos columnas, como la de alpha (maqueta aprobada:
    templates/pagos-alpha-propuesta.html). Se lee en el orden en que se cobra:
    arriba el total; a la izquierda, cómo se paga: las formas de pago de la
    sucursal que cobra, como en Soft, una fila por forma con su importe. Una
    fila «cubre lo que falta» y se ajusta sola con lo que se escribe en las
    demás. En efectivo se anota lo recibido para el cambio. En pantalla táctil
    sale el teclado de caja. A la derecha, de dónde es el pedido, la sucursal
    que cobra (se puede elegir otra), la observación y el descuento.

    La ventana mide siempre lo mismo (pedido-cobro.css › --pa-h): no crece ni
    se encoge al cambiar de pestaña, al abrir el descuento o al salir un aviso.
    Lo que no cabe se recorre por dentro. Los importes solo aceptan dígitos y
    punto (clean): no se puede escribir un número negativo.

    «Cobrar» (F2) siempre pregunta «¿Registrar pago?»; si cobra otra sucursal,
    avisa del cobro cruzado. Quitar un pago se hace en la misma ventana y pide
    el motivo; con el pedido liquidado, también la contraseña. Sin saldo, sin
    turno o sin formas de pago la forma queda apagada y dice por qué.

    Pedido nuevo (openDraft): la ventana abre ANTES de guardar. Con anticipo,
    el pedido se crea al confirmar el cobro (saveDraft) y enseguida se registra
    el pago. Sin importe, el botón pregunta cómo se guarda (askDraft): como
    cotización se guarda sin dinero. Si se cierra la ventana, no queda nada
    guardado y la captura sigue abierta. Editar un pedido hace lo mismo
    (openEdit): los cambios se guardan al cobrar o al elegir cómo se guarda.

    Lo que manda es el ctrl: aquí se arma el cobro y se avisa antes de mandar.
    SalePayments (historial.js) y SalePay (ventas.js, cobrar una venta) heredan
    de aquí: la misma ventana, con sus ganchos (dueOf, autoCap, infoHtml…). */

// -- Cobro --

class OrderPay extends Templates {

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'OrderPay';
        this.loading      = false;
        this.saving       = false;
        this.busy         = false;
        this.token        = '';
        this.touch        = !!(window.matchMedia && window.matchMedia('(any-pointer: coarse)').matches);
        this.keyHandler   = null;
        this.isOpen       = false;
        this.modal        = null;
        this.draft        = null;
        this.asking       = false;
        this.saveKey      = 'F2';   // la tecla que cobra (bindKeys), junto al botón
        this.banks        = [];     // ¿A dónde entra el dinero?: los bancos de «Nueva cuenta» (sin bancos, el bloque no sale)
        this.canAccount   = false;  // «Nueva cuenta»: casilla «Dar de alta cuentas bancarias» (Dueño y Supervisor)
        this.dest         = {};     // forma de pago (id) => cuenta bancaria (id) a donde entra
        this.destKey      = '';     // lo que pinta «¿A dónde entra el dinero?»: no se repinta si no cambió
        this.acctOpen     = false;  // «Nueva cuenta» abierta
        this.acctBusy     = false;
    }

    // -- Entrada --

    // opts.deliver: «Cobrar y entregar». opts.tab: 'pay' o 'history' (la pestaña con que abre).
    async open(id, fromDetail, opts = {}) {
        $('ul.ct3-dropdown-menu').addClass('hidden');

        if (this.loading) return;

        this.loading = true;

        const data = await useFetch({ url: this._link, data: { opc: 'payOptions', id: id } });

        this.loading = false;

        if (!data || data.status != 200) return this.fail(data, 'No se abrieron los pagos');

        orderTurn.sync(data.turn, false);

        if (fromDetail) $('#modalOrderDetails .cs-modal-x').trigger('click');

        this.thenDeliver = !!(opts && opts.deliver);

        this.start(data, !!fromDetail, opts || {});
    }

    /*  Pedido nuevo con anticipo: abre la ventana SIN guardar el pedido.
        draft = { customer, total, delivery, save }. save() es de la captura: manda
        addOrder y devuelve su respuesta. Se llama hasta confirmar el cobro (saveDraft). */
    async openDraft(draft) {
        if (this.loading) return;

        this.loading = true;

        const data = await useFetch({ url: this._link, data: { opc: 'payDraft' } });

        this.loading = false;

        if (!data || data.status != 200) return this.fail(data, 'No se abrieron los pagos');

        orderTurn.sync(data.turn, false);

        this.thenDeliver = false;

        data.order = {
            id:              0,
            folio:           '',
            customer:        draft.customer,
            subtotal:        draft.total,
            discount_amount: 0,
            discount_reason: '',
            total:           draft.total,
            paid:            0,
            cancelled:       false,
            delivered:       false,
            delivery_date:   draft.delivery
        };

        this.start(data, false, { draft: draft });
    }

    /*  Pedido que ya existe, desde su captura: igual que openDraft, la ventana
        abre ANTES de guardar los cambios y sobre la captura. Trae sus pagos y su
        descuento; el total es el de la captura. Al confirmar se guardan los
        cambios (editOrder) y luego el pago: una cotización con pago queda
        Pendiente (statusFor). Sin importe, askDraft. Mientras no se guarde, no
        se quitan pagos: la captura sigue con los cambios sin guardar. */
    async openEdit(id, draft) {
        if (this.loading) return;

        this.loading = true;

        const data = await useFetch({ url: this._link, data: { opc: 'payOptions', id: id } });

        this.loading = false;

        if (!data || data.status != 200) return this.fail(data, 'No se abrieron los pagos');

        orderTurn.sync(data.turn, false);

        // El candado del pedido (sin saldo, cotización vacía) es del total guardado, no del de la captura. payOrder lo vuelve a revisar.
        if (data.pay_block && data.pay_block.kind === 'order') {
            data.pay_block = null;
            data.can_pay   = true;
        }

        const o = data.order;

        o.subtotal      = draft.total;
        o.total         = ordRound(draft.total - (Number(o.discount_amount) || 0));
        o.customer      = draft.customer || o.customer;
        o.delivery_date = draft.delivery;
        data.can_delete = false;

        this.thenDeliver = false;

        this.start(data, false, { draft: { ...draft, edit: true, id: Number(id) } });
    }

    // Vuelve a abrir el borrador (después del turno): nuevo o editado.
    reopenDraft(draft) {
        return draft.edit ? this.openEdit(draft.id, draft) : this.openDraft(draft);
    }

    // El botón del borrador sin importe.
    draftLabel() {
        return this.draft && this.draft.edit ? 'Guardar cambios' : 'Guardar pedido';
    }

    fail(data, title) {
        if (data && data.status == 423) return orderTurn.locked(data);

        const soft = data && [403, 404, 409].includes(Number(data.status));

        this.notice({
            icon:     soft ? 'info' : 'error',
            title:    title,
            text:     (data && data.message) || 'Revisa la conexión y vuelve a intentar.',
            btn1:     true,
            btn1Text: 'Entendido'
        });
    }

    start(data, fromDetail, opts) {
        const o = data.order || {};

        this.o = {
            id:              Number(o.id),
            folio:           o.folio,
            customer:        o.customer || '',
            subtotal:        Number(o.subtotal) || 0,
            discount_amount: Number(o.discount_amount) || 0,
            discount_reason: o.discount_reason || '',
            discount_reason_id: Number(o.discount_reason_id) || 0,
            total:           Number(o.total) || 0,
            paid:            Number(o.paid) || 0,
            cancelled:       !!o.cancelled,
            delivered:       !!o.delivered,
            delivery:        o.delivery_date || ''
        };

        this.payments     = data.payments || [];
        this.canDelete    = !!data.can_delete;
        this.canPay       = !!data.can_pay;
        this.payBlock     = data.pay_block || null;
        this.reasons      = data.reasons || [];
        this.authorizers  = data.authorizers || [];   // quién autoriza Cortesía con su contraseña (openAuth)
        this.userId       = Number(data.user_id) || 0;
        this.selfAuth     = !!data.self_auth;              // el Dueño que cobra autoriza él mismo: sin contraseña
        this.discBlock    = data.disc_block || '';
        this.canApplyDisc = data.can_discount !== false;      // «Aplicar descuento»: Dueño y Supervisor
        this.canEditDisc  = !!data.can_edit_discount;         // «Editar descuento»: cambiar el que ya tiene (el Dueño)
        this.fromDetail   = fromDetail;
        this.token        = ordToken();
        this.branches     = this.readBranches(data);
        this.pickOk       = data.pick_branch !== false;   // false = no está asignado a otra sucursal: cobra en la del pedido, sin elegir otra
        this.mcache       = null;
        this.draft        = (opts && opts.draft) || null;
        this.banks        = data.banks || [];
        this.canAccount   = !!data.can_add_account;
        this.dest         = {};   // Cada cobro elige de nuevo a qué cuenta entra cada pago.
        this.destKey      = '';
        this.acctOpen     = false;
        this.acctBusy     = false;

        // origin = la sucursal del pedido (branch_id; de otra sucursal en la vista «todas»). cobro = la que recibe el dinero.
        const session = this.branches.find((b) => b.session);

        this.origin = Number(data.branch_id) || (session ? session.id : (this.branches.length ? this.branches[0].id : 0));
        this.cobro  = this.origin;

        // Sin pestaña pedida: cobrar si se puede (o si se resuelve aquí); si no, los pagos que ya hay.
        const lock = this.lockState();

        this.view = ['pay', 'history'].includes(opts.tab)
            ? opts.tab
            : (['', 'turn', 'methods'].includes(lock) || !this.payments.length ? 'pay' : 'history');

        this.resetForm();

        // La ventana trae su propio marco (.pa-win): el encabezado y el pie de csModal se esconden.
        this.modal = this.csModal({
            id:         'modalOrderPay',
            title:      'Gestión de pagos',
            width:      'max-w-2xl',
            saveText:   false,
            cancelText: 'Cerrar',
            body:       '<div class="pa-win" id="paWin" role="dialog" aria-modal="true" aria-labelledby="paTitle"></div>'
        });

        // is-touch: con el teclado de caja la ventana es más alta (pedido-cobro.css). has-dest: más alta por «¿A dónde entra el dinero?» (order.css).
        $('#modalOrderPay').addClass('pa-modal').toggleClass('is-touch', this.touch).toggleClass('has-dest', this.destOn());

        this.isOpen = true;

        this.bind();
        this.bindKeys();
        this.render();

        this.onDismiss('modalOrderPay', () => {
            this.isOpen = false;
            this.unbindKeys();
            this.back();
        });
    }

    // payOptions de Pedidos trae branches; el de Ventas solo la sucursal de la sesión.
    readBranches(data) {
        if (Array.isArray(data.branches) && data.branches.length) {
            return data.branches.map((b) => ({
                id:       Number(b.id),
                name:     b.name || '',
                session:  !!b.session,
                turn:     b.turn || null,
                block:    b.block || null,
                methods:  b.methods || [],
                accounts: b.accounts || []   // las cuentas bancarias que ve esa sucursal (¿A dónde entra el dinero?)
            }));
        }

        const pb = data.pay_block || null;
        const t  = data.turn || null;

        return [{
            id:      Number(data.branch_id) || 0,
            name:    data.branch_name || 'Esta sucursal',
            session: true,
            turn:    t ? { folio: t.folio, opened_at: t.opened_at, opened_by: t.opened_by, old: !!t.old } : null,
            block:   pb && pb.kind === 'turn' ? { title: pb.title, message: pb.message, day: !!pb.day } : null,
            methods: data.methods || []
        }];
    }

    back() {
        if (this.fromDetail) orderDetail.show(this.o.id);
    }

    // -- Estado --

    branchOf(id) {
        return (this.branches || []).find((b) => b.id === Number(id)) || null;
    }

    cobroBranch() {
        return this.branchOf(this.cobro)
            || (this.branches && this.branches[0])
            || { id: this.cobro, name: 'Esta sucursal', session: true, turn: null, block: null, methods: [] };
    }

    originBranch() {
        return this.branchOf(this.origin) || this.cobroBranch();
    }

    sessionBranch() {
        return (this.branches || []).find((b) => b.session) || this.originBranch();
    }

    isCross() {
        return this.cobro !== this.origin;
    }

    // Una sucursal donde sí se puede cobrar: turno sin candado y al menos una forma de pago.
    usable(b) {
        return !!b && !b.block && (b.methods || []).length > 0;
    }

    turnState(b) {
        if (!b || !b.turn) return 'none';

        return b.turn.old ? 'old' : 'open';
    }

    // Las formas de pago de la sucursal que cobra (payment_method.branch_id), con ícono y color.
    payMethods() {
        const c = this.mcache;

        if (c && c.cobro === this.cobro && c.branches === this.branches) return c.list;

        // account: tarjeta y transferencia entran a una cuenta bancaria (kind del método, accountKinds del trait BankAccounts).
        const list = (this.cobroBranch().methods || []).map((r) => {
            const m = { id: Number(r.id), name: r.name, code: r.code, cash: Number(r.is_cash) === 1, account: ['tarjeta', 'transferencia'].includes(String(r.kind || '')) };

            m.icon  = this.methodIcon(m);
            m.color = this.methodColor(m.icon);
            m.hint  = this.methodHint(m);

            return m;
        });

        this.mcache = { cobro: this.cobro, branches: this.branches, list: list };

        return list;
    }

    cashOf() {
        return this.payMethods().find((m) => m.cash) || null;
    }

    // A donde vuelve el teclado: Efectivo, o la primera forma si la sucursal no tiene.
    homeId() {
        const m = this.cashOf() || this.payMethods()[0];

        return m ? String(m.id) : '';
    }

    fieldInput(f) {
        if (f === '' || f === null || f === undefined) return null;
        if (f === 'received') return document.getElementById('paRecv');
        if (f === 'disc')     return document.getElementById('paDiscValue');

        return document.getElementById(`paAmt${f}`);
    }

    isSettled() {
        return this.o.total > 0 && ordRound(this.o.total - this.o.paid) <= 0.005;
    }

    /*  Por qué no se cobra: 'block' (cancelado, sin permiso o cotización vacía),
        'paid', 'turn' (la sucursal que cobra no tiene turno), 'methods' (no tiene
        formas de pago) o '' (se cobra). El candado del turno es el de la sucursal
        que cobra: con otra sucursal elegida, el de la sesión no estorba. */
    lockState() {
        const o = this.o;
        const b = this.payBlock;

        if (o.cancelled)                                     return 'block';
        if (o.total > 0 && o.paid + 0.005 >= o.total)        return 'paid';
        if ((b && b.kind !== 'turn') || (!this.canPay && !b)) return 'block';
        if (this.cobroBranch().block)                        return 'turn';
        if (!this.payMethods().length)                       return 'methods';

        return '';
    }

    /*  auto = la fila que cubre lo que falta. fillsBalance() = true (Ventas e
        historial, desde el 17/12/2026) la arranca en Efectivo con todo el saldo;
        para un anticipo se escribe encima (la primera tecla reemplaza). Pedidos
        arranca vacío (19/12/2026): nuevo, editado o cobrado desde la lista, el
        importe se escribe o se toca una forma para que cubra lo que falta.
        Sin importe, un borrador pregunta si queda Cotización o Pendiente (askDraft).
        active = donde escribe el teclado: id de la forma, 'received' o 'disc'.
        fresh = la siguiente tecla reemplaza lo escrito. busy = candado contra el doble cobro. */
    resetForm() {
        const home = this.homeId();

        this.auto        = this.fillsBalance() ? (Number(home) || 0) : 0;
        this.active      = home;
        this.fresh       = true;
        this.discOpen    = false;
        this.discMode    = 'percent';
        this.disc        = null;    // el descuento elegido en «Aplicar descuento»: {reason_id, mode, value, replace}
        this.discWin     = null;    // la ventana «Aplicar descuento» abierta: {mode, replace}
        this.discAuth    = null;    // la autorización de Cortesía: {token, user, amount, reason_id}
        this.authCalc    = null;    // la ventana «Autorizar descuento» abierta, con su cálculo
        this.confirmCalc = null;
        this.delPay      = null;
        this.busy        = false;
    }

    afterChange() {
        orders.lsOrders();
        orderTurn.touch();
    }

    // Al liquidar, ¿se pregunta si ya se entregó? Solo sin entregar, con permiso de entregar (update) y si se entrega HOY. Ventas no entrega.
    asksDeliver() {
        const today = (typeof dataInit !== 'undefined' && dataInit && dataInit.today) || moment().format('YYYY-MM-DD');

        return !this.o.delivered && orders.can('update') && String(this.o.delivery || '').slice(0, 10) === today;
    }

    // -- Textos (Ventas los cambia) --

    noun()         { return 'Pedido'; }
    theNoun()      { return 'el pedido'; }
    prefix()       { return 'P'; }
    noClient()     { return 'Sin cliente'; }
    totalExtra(after) { return ''; }
    paidLabel()    { return 'Pedido pagado completamente'; }
    paidShort()    { return 'Pedido pagado.'; }
    canDiscount()  { return true; }
    keyOnSettled() { return true; }
    fillsBalance() { return false; }   // Pedidos abre sin importe (resetForm); Ventas e historial lo cambian a true
    originLabel()  { return 'Origen del pedido'; }

    // -- Cuentas --

    // Lo que se cobra en esta ventana: el saldo del pedido. Ventas le suma la propina.
    dueOf(total) {
        return Math.max(0, ordRound(total - this.o.paid));
    }

    // Tope de la fila que cubre lo que falta (Ventas: el saldo del monedero).
    autoCap(m) {
        return Infinity;
    }

    calc() {
        const o       = this.o;
        const d       = this.discountCalc();
        // replace: el descuento nuevo toma el lugar del que ya tenía (el Dueño, «Editar descuento»): sale del subtotal.
        const total   = ordRound((d.replace ? o.subtotal : o.total) - d.amount);
        const balance = this.dueOf(total);

        let bad = null;

        // Como Soft: todas las formas de la sucursal; las que quedan en 0 no se cobran.
        // La que cubre lo que falta no se lee: toma lo que dejan las demás.
        const rows = this.payMethods().map((m) => {
            if (m.id === this.auto) return { m: m, amount: 0 };

            const input = this.fieldInput(m.id);
            const raw   = String(input ? input.value : '').trim();
            const value = raw === '' ? 0 : this.num(raw);

            if (value === null && !bad) bad = m;

            return { m: m, amount: value || 0 };
        });

        const fixed = ordRound(rows.reduce((s, r) => s + r.amount, 0));
        const auto  = rows.find((r) => r.m.id === this.auto);

        if (auto) auto.amount = Math.min(this.autoCap(auto.m), Math.max(0, ordRound(balance - fixed)));

        /*  Efectivo: lo escrito en su fila es «hasta cuánto». Se aplica lo que
            cabe en el saldo después de los demás métodos y lo que sobra es
            cambio. «Recibe en efectivo», si se llena, es el billete entregado. */
        const cashRow   = rows.find((r) => r.m.cash) || null;
        const cashTyped = cashRow ? cashRow.amount : 0;
        const others    = ordRound(rows.reduce((s, r) => s + (r === cashRow ? 0 : r.amount), 0));
        const room      = Math.max(0, ordRound(balance - others));
        const cashPaid  = ordRound(Math.min(cashTyped, room));
        const recvEl    = document.getElementById('paRecv');
        const rawRec    = String(recvEl ? recvEl.value : '').trim();
        const rec       = rawRec === '' || cashPaid <= 0 ? null : this.num(rawRec);
        const badRec    = rawRec !== '' && cashPaid > 0 && rec === null;
        const cashGiven = rec === null ? cashTyped : rec;

        const payments = [];

        rows.forEach((r) => {
            const value = r === cashRow ? cashPaid : r.amount;

            if (value <= 0) return;

            payments.push({ method_id: r.m.id, amount: value, tendered: r === cashRow ? cashGiven : value });
        });

        // Solo lo que no es efectivo puede sobrar; el efectivo que ya no cabe también sobra.
        const over    = ordRound(Math.max(0, others - balance) + (cashTyped > 0 && cashPaid <= 0 ? cashTyped : 0));
        const applied = ordRound(payments.reduce((s, p) => s + p.amount, 0));
        const missing = cashPaid > 0 ? Math.max(0, ordRound(cashPaid - cashGiven)) : 0;
        const change  = cashPaid > 0 ? Math.max(0, ordRound(cashGiven - cashPaid)) : 0;

        // Tarjeta o transferencia con monto y sin la cuenta a donde entra: no se cobra. Si la forma no tiene cuentas, va sin cuenta.
        const noDest = payments.map((p) => this.methodOf(p.method_id)).filter((m) => m && m.account && this.accountsFor(m).length && !this.destOf(m));

        return { d, total, balance, rows, bad, badRec, cashTyped, cashPaid, cashGiven, payments, applied, over, missing, change, noDest };
    }

    // El descuento que se eligió en la ventana «Aplicar descuento» (this.disc). Sin él, nada.
    discountCalc() {
        return this.disc ? this.discCheck(this.disc) : { amount: 0, error: '' };
    }

    /*  Revisa un descuento {reason_id, mode, value, replace}: el de la ventana
        mientras se escribe y el ya elegido al cobrar. Las reglas son las del
        servidor (ctrl-cobro › discountCheck): tope del motivo sobre el
        subtotal, no más que el total y no debajo de lo abonado. */
    discCheck(s) {
        const o      = this.o;
        const raw    = String(s.value == null ? '' : s.value).trim();
        const reason = this.reasons.find((r) => String(r.id) === String(s.reason_id));
        const value  = this.num(raw);
        const mode   = s.mode === 'amount' ? 'amount' : 'percent';
        const base   = s.replace ? o.subtotal : o.total;
        const fail   = (error) => ({ amount: 0, error: error, reason: reason || null, mode: mode, replace: !!s.replace });

        if (raw === '' && !reason) return { amount: 0, error: '', mode: mode };
        if (!reason)               return fail('Elige el motivo del descuento.');
        if (raw === '')            return fail('Escribe el descuento.');
        if (value === null || value <= 0)    return fail('El descuento tiene que ser mayor a 0.');
        if (mode === 'percent' && value > 100) return fail('El descuento no puede pasar de 100 %.');

        const cut = mode === 'percent' ? ordRound(o.subtotal * value / 100) : value;
        const max = Number(reason.max_percent);
        const cap = ordRound(o.subtotal * max / 100);

        if (cut <= 0)                               return fail('El descuento tiene que ser mayor a $0.');
        if (cut > cap + 0.005)                      return fail(`«${reason.name}» permite hasta ${max} % (${money(cap)}).`);
        if (cut > base + 0.005)                     return fail('El descuento no puede ser mayor que el total.');
        if (ordRound(base - cut) + 0.005 < o.paid)  return fail(`Con ese descuento el total queda debajo de lo ya abonado (${money(o.paid)}).`);

        // Cortesía: la autoriza un Dueño o Supervisor con su contraseña al cobrar (openAuth); sirve mientras no pase del monto.
        // El Dueño que cobra la autoriza él mismo: sin contraseña (selfAuth).
        const a    = this.discAuth;
        const auth = Number(reason.requires_authorization) === 1 && !this.selfAuth;
        const ok   = auth && a && Number(a.reason_id) === Number(reason.id) && cut <= Number(a.amount) + 0.005;

        return {
            amount:   cut,
            error:    '',
            reason:   reason,
            value:    value,
            percent:  o.subtotal > 0 ? ordRound(cut / o.subtotal * 100) : 0,
            auth:     ok ? a.token : '',
            authUser: ok ? a.user : '',
            selfAuth: Number(reason.requires_authorization) === 1 && this.selfAuth,
            needAuth: auth && !ok,
            mode:     mode,
            replace:  !!s.replace,
            base:     base
        };
    }

    // Lo que frena el guardado, en orden. '' = se puede registrar.
    problem(c) {
        if (c.d.error)                     return c.d.error;
        if (c.bad)                         return `El monto de ${c.bad.name} no es válido.`;
        if (c.badRec)                      return 'El monto recibido en efectivo no es válido.';
        if (c.over > 0.005)                return `Los pagos pasan del saldo por ${money(c.over)}. El saldo es ${money(c.balance)}: no se cobra de más.`;
        if (c.applied <= 0 && !c.d.amount) return 'Escribe cuánto paga el cliente.';
        if (c.payments.length > 6)         return 'Un cobro admite hasta 6 métodos de pago.';
        if (c.missing > 0.005)             return `Faltan ${money(c.missing)} por recibir en efectivo.`;
        if (c.noDest.length)               return `Elige a qué cuenta entra el pago con ${c.noDest.map((m) => m.name).join(' y ')}.`;

        return '';
    }

    // Pedido nuevo sin nada escrito: el botón no cobra, pregunta cómo se guarda (askDraft).
    noAmount(c) {
        return !c.d.error && !c.bad && !c.badRec && c.over <= 0.005 && c.applied <= 0 && !c.d.amount;
    }

    rowHint(r, c) {
        if (r.m.cash && c.cashPaid > 0 && c.cashTyped > c.cashPaid + 0.005) return `Se aplican ${money(c.cashPaid)}; lo demás es cambio`;
        if (r.m.id === this.auto) return 'Cubre lo que falta del saldo';

        return r.m.hint;
    }

    // Como en Ventas: «Cobrar», con el ícono de la forma. El importe va arriba en grande. Devuelve [texto, ícono].
    saveLabel(c) {
        if (c.bad || c.over > 0.005 || c.applied <= 0) {
            return c.applied <= 0 && c.d.amount > 0 && !c.bad ? ['Aplicar descuento', 'percent'] : ['Cobrar', 'check'];
        }

        if (this.thenDeliver && c.applied + 0.005 >= c.balance) return ['Cobrar y entregar', 'package-check'];

        if (c.payments.length > 1) return ['Cobrar', 'layers'];

        const m = this.methodOf(c.payments[0].method_id);

        return ['Cobrar', m ? m.icon : 'check'];
    }

    // -- Piezas de la ventana --

    headHtml() {
        const o    = this.o;
        const day  = this.dateOf(o.delivery);
        const tab  = (view, icon, text, extra = '') => {
            const on = this.view === view;

            return `<button type="button" class="pa-tab${on ? ' is-active' : ''}" role="tab" aria-selected="${on}" data-act="view" data-value="${view}">${this.ico(icon)}${text}${extra}</button>`;
        };

        return '<div class="pa-head">'
            +   '<div class="pa-head-top">'
            +     `<div class="pa-head-ico">${this.ico('wallet')}</div>`
            +     '<div class="pa-head-text"><h2 id="paTitle">Gestión de pagos</h2>'
            +       '<p class="pa-head-meta">'
            +         (this.draft && !this.draft.edit
                ? `<span>${this.ico('file-text')}<b>Pedido nuevo</b> · se guarda al cobrar</span>`
                : `<span>${this.ico('file-text')}Folio <b>${this.prefix()}${esc(o.folio)}</b></span>`)
            +         `<span class="is-client">${this.ico('user')}<em>${esc(o.customer || this.noClient())}</em></span>`
            +         (day ? `<span>${this.ico('calendar')}Entrega ${day}</span>` : '')
            +       '</p>'
            +     '</div>'
            +     `<button type="button" class="pa-x" data-act="close" aria-label="Cerrar">${this.ico('x')}</button>`
            +   '</div>'
            +   '<div class="pa-tabs" role="tablist">'
            +     tab('pay', 'hand-coins', 'Registrar pago')
            +     tab('history', 'history', 'Historial', `<span class="pa-count">${this.payments.length}</span>`)
            +   '</div>'
            + '</div>';
    }

    /*  Los tres recuadros de Ventas: Total, Cambio y Restante (verde al saldar).
        Lo ya pagado va bajo el Total; sin cobro en curso (pagado, sin turno o
        historial) el del medio dice Pagado. Los llenan paintSummary y paintChange. */
    summaryHtml() {
        const done = this.isSettled();

        return '<div class="pa-sum">'
            +   `<div class="pa-stat is-total"><span>${this.ico('wallet')}Total</span><b id="paSumTotal"></b><small id="paSumTotalNote"></small></div>`
            +   `<div class="pa-stat is-change" id="paSumChangeBox"><span>${this.ico('hand-coins')}<span id="paSumMidLabel">Cambio</span></span><b id="paSumPaid"></b><small id="paSumChangeNote"></small></div>`
            +   `<div class="pa-stat is-due" id="paSumDueBox"><span>${this.ico(done ? 'circle-check' : 'clock')}${done ? 'Pagado completo' : 'Restante'}</span><b id="paSumDue"></b><small id="paSumDueNote"></small></div>`
            + '</div>';
    }

    // El subtítulo de alpha (misma sucursal u otra) y el punto del turno; el detalle queda en title.
    turnLine(b) {
        const st    = this.turnState(b);
        const folio = b.turn && b.turn.folio != null ? esc(b.turn.folio) : '';
        const where = this.isCross() ? 'Cobro en otra sucursal' : 'Misma sucursal de origen';

        if (st === 'open') return `<span class="pa-dot pa-turn-open"></span>${where} · Turno ${folio}`;
        if (st === 'old')  return `<span class="pa-dot pa-turn-old"></span>Turno ${folio} sin cerrar`;

        return '<span class="pa-dot pa-turn-none"></span>Sin turno abierto';
    }

    turnTitle(b) {
        const st = this.turnState(b);
        const t  = b.turn || {};

        if (st === 'open') return `Turno ${t.folio} abierto${t.opened_by ? ` · ${t.opened_by}` : ''}`;
        if (st === 'old')  return `Turno ${t.folio}${t.opened_by ? ` de ${t.opened_by}` : ''} sin cerrar desde el ${ordDate(t.opened_at)}`;

        return 'Sin turno abierto';
    }

    // Cada bloque lleva su rótulo encima, como los lbl del formulario de alpha.
    label(text, aside = '') {
        return `<div class="pa-label"><span>${text}</span>${aside ? `<small>${aside}</small>` : ''}</div>`;
    }

    /*  Las dos tarjetas de alpha: de dónde es el pedido y qué sucursal cobra.
        La lista trae solo las sucursales donde el usuario está asignado (y la
        de origen). Sin pickOk (no está asignado a otra) queda fija en la de origen. */
    branchesHtml(lock) {
        const origin = this.originBranch();
        const cobro  = this.cobroBranch();
        const off    = lock === 'paid' || lock === 'block';
        const fixed  = off || this.branches.length < 2 || !this.pickOk;
        const opts   = this.branches.map((b) => `<option value="${b.id}"${b.id === this.cobro ? ' selected' : ''}>${esc(b.name)}${b.session ? ' · tu sesión' : ''}</option>`).join('');
        const title  = this.pickOk ? this.turnTitle(cobro) : `${this.turnTitle(cobro)} · Solo cobras en las sucursales donde estás asignado`;

        return '<div class="pa-field">'
            +   this.label(this.originLabel())
            +   '<div class="pa-branch">'
            +     `<span class="pa-branch-ico">${this.ico('house')}</span>`
            +     `<span class="pa-branch-text"><b>${esc(origin.name)}</b><small>Sucursal donde se generó la venta</small></span>`
            +   '</div>'
            + '</div>'
            + '<div class="pa-field">'
            +   this.label('Sucursal que cobrará', this.pickOk ? '' : 'La de origen')
            +   `<div class="pa-branch is-cobro${this.isCross() ? ' is-cross' : ''}${off ? ' is-off' : ''}" title="${esc(title)}">`
            +     `<span class="pa-branch-ico">${this.ico('landmark')}</span>`
            +     `<span class="pa-branch-text"><b>${esc(cobro.name)}</b><small>${this.turnLine(cobro)}</small></span>`
            +     (fixed ? '' : `<span class="pa-branch-chev">${this.ico('chevron-down')}</span>`)
            +     `<select id="paCobro" aria-label="Sucursal que cobrará"${fixed ? ' disabled' : ''}>${opts}</select>`
            +   '</div>'
            +   this.alertHtml(lock)
            + '</div>';
    }

    /*  El aviso de alpha (#cobroShiftAlert) bajo la sucursal que cobra: la forma
        sigue a la vista, apagada, y se puede elegir otra sucursal sin cerrar. */
    alertHtml(lock) {
        if (!['turn', 'methods', 'block'].includes(lock)) return '';

        const cobro = this.cobroBranch();
        const home  = this.sessionBranch();
        const go    = (act, icon, text) => `<button type="button" class="pa-alert-go" data-act="${act}">${this.ico(icon)}${esc(text)}</button>`;
        const here  = this.pickOk && home && home.id !== this.cobro && this.usable(home) ? go('cobro-here', 'landmark', `Cobrar en ${home.name}`) : '';

        let title = '';
        let text  = '';
        let btns  = '';

        if (lock === 'turn') {
            const b = cobro.block || {};

            title = b.title || `${cobro.name} no tiene turno abierto`;
            text  = b.message || 'Abre el turno para registrar este pago.';

            // Abrir el turno o ver el cierre solo se puede en la sucursal de la sesión.
            if (cobro.session) {
                const label = this.turnGo(b);

                btns = go('go', this.goIcon(label), label);
            }

            btns += here;
        } else if (lock === 'methods') {
            title = `${cobro.name} no tiene formas de pago activas`;
            text  = 'Elige otra sucursal o da de alta una forma de pago en Catálogo.';
            btns  = here;
        } else {
            const v = this.blockView();

            title = v.title;
            text  = v.text;
            btns  = v.go ? go('go', this.goIcon(v.go), v.go) : '';
        }

        return `<div class="pa-alert" role="alert">${this.ico('lock')}`
            +   `<div class="pa-alert-text"><b>${esc(title)}</b>${text ? `<p>${esc(text)}</p>` : ''}${btns ? `<div class="pa-alert-row">${btns}</div>` : ''}</div>`
            + '</div>';
    }

    turnGo(b) {
        if (b.day) return 'Ver cierre del día';

        return /otro d[ií]a/i.test(b.title || '') ? 'Ver turno' : 'Abrir turno';
    }

    goIcon(label) {
        const icons = { 'Abrir turno': 'lock-open', 'Ver turno': 'clock', 'Ver cierre del día': 'calendar-days', 'Editar pedido': 'pencil' };

        return icons[label] || 'lock-open';
    }

    // En táctil el teclado es el de la ventana: el del sistema no sale.
    inputMode() {
        return this.touch ? 'none' : 'decimal';
    }

    rowHtml(m) {
        return `<div class="pa-row" data-field="${m.id}" style="--m:${m.color}">`
            +   `<button type="button" class="pa-row-name" data-act="rest" data-id="${m.id}" title="Que ${esc(m.name)} cubra lo que falta">`
            +     `<span class="pa-row-ico">${this.ico(m.icon)}</span>`
            +     `<span class="pa-row-text"><b>${esc(m.name)}</b><small data-hint>${esc(m.hint)}</small></span>`
            +   '</button>'
            +   `<div class="pa-amt"><span>$</span><input id="paAmt${m.id}" type="text" inputmode="${this.inputMode()}" autocomplete="off" placeholder="0.00" data-field="${m.id}" aria-label="Importe en ${esc(m.name)}"></div>`
            + '</div>';
    }

    recvHtml() {
        return '<div class="pa-row is-recv" id="paRecvRow" data-field="received" hidden>'
            +   '<span class="pa-recv-label">Recibe en efectivo</span>'
            +   `<div class="pa-amt"><span>$</span><input id="paRecv" type="text" inputmode="${this.inputMode()}" autocomplete="off" placeholder="0.00" data-field="received" aria-label="Recibe en efectivo"></div>`
            + '</div>';
    }

    // La tabla de Soft: encabezado, una fila por forma de pago y «Recibe» al final.
    rowsHtml() {
        const list = this.payMethods();

        if (!list.length) return '';

        return `<div class="pa-grid-head"><span>Forma de pago · ${esc(this.cobroBranch().name)}</span><span>Importe</span></div>`
            + list.map((m) => this.rowHtml(m)).join('')
            + (this.cashOf() ? this.recvHtml() : '');
    }

    // Teclado de caja: 7-8-9 arriba. La tecla alta pasa de campo, no cobra.
    padHtml() {
        if (!this.touch) return '';

        const key = (k, text, cls = '', aria = '') => `<button type="button" class="pa-key${cls ? ` ${cls}` : ''}" data-act="key" data-key="${k}"${aria ? ` aria-label="${aria}"` : ''}>${text}</button>`;

        return '<div class="pa-pad" aria-label="Teclado">'
            +   key('7', '7') + key('8', '8') + key('9', '9') + key('back', this.ico('delete'), 'is-fn', 'Borrar')
            +   key('4', '4') + key('5', '5') + key('6', '6') + key('clear', 'C', 'is-clear', 'Limpiar')
            +   key('1', '1') + key('2', '2') + key('3', '3') + key('next', `${this.ico('corner-down-left')}Siguiente`, 'is-next')
            +   key('0', '0') + key('00', '00') + key('.', '.')
            + '</div>';
    }

    /*  El descuento del cobro (17/12/2026): un botón que abre la ventana
        «Aplicar descuento» (openDiscWin) y, ya elegido, el renglón con lo que
        descuenta y Cambiar / Quitar. Un descuento por pedido: si ya tiene uno,
        solo el Dueño lo cambia (can_edit_discount). Aplicar pide la casilla
        «Aplicar descuento» (Dueño y Supervisor). Ventas no lo usa (canDiscount). */
    discArea() {
        return `<div class="pa-disc-wrap" id="paDiscArea">${this.discAreaInner()}</div>`;
    }

    discAreaInner() {
        const o    = this.o;
        const note = (icon, html) => `<p class="pa-note-line">${this.ico(icon)}<span>${html}</span></p>`;

        if (!this.canDiscount() || !this.reasons.length) return '';

        // Corte cerrado: el descuento movería su vendido; lo autoriza quien edita cortes cerrados.
        if (this.discBlock && !(o.discount_amount > 0)) return note('lock', esc(this.discBlock));

        if (this.disc) return this.discLineHtml();

        if (o.discount_amount > 0) {
            const why  = o.discount_reason ? ` (${esc(o.discount_reason)})` : '';
            const edit = this.canEditDisc && !this.discBlock
                ? `<button type="button" class="pa-extra-btn" data-act="disc-edit">${this.ico('pencil')}<span>Cambiar descuento</span></button>`
                : '';

            return note('percent', `Este pedido ya tiene un descuento de <b>${money(o.discount_amount)}</b>${why}.${edit ? '' : ' Solo el Dueño lo cambia.'}`) + edit;
        }

        if (!this.canApplyDisc) return note('lock', 'Los descuentos los aplica el Dueño o el Supervisor.');

        return `<button type="button" class="pa-extra-btn" id="paDiscBtn" data-act="disc" aria-pressed="false">${this.ico('percent')}<span>Descuento</span></button>`;
    }

    // El descuento ya elegido: cuánto, de qué % y por qué, con Cambiar y Quitar.
    discLineHtml() {
        const d = this.discCheck(this.disc);

        return '<div class="pa-disc-line" id="paDiscLine">'
            +   `<span class="pa-disc-line-ico">${this.ico('tag')}</span>`
            +   '<span class="pa-disc-line-text">'
            +     `<b>${this.disc.replace ? 'Nuevo descuento' : 'Descuento'} −${money(d.amount)}</b>`
            +     `<small>${d.percent || 0} % · ${esc(d.reason ? d.reason.name : '')}</small>`
            +   '</span>'
            +   `<button type="button" class="pa-disc-line-btn" data-act="disc-change" title="Cambiar el descuento" aria-label="Cambiar el descuento">${this.ico('pencil')}</button>`
            +   `<button type="button" class="pa-disc-line-btn is-bad" data-act="disc-clear" title="Quitar el descuento" aria-label="Quitar el descuento">${this.ico('x')}</button>`
            + '</div>'
            + '<p class="pa-disc-msg" id="paDiscMsg"></p>';
    }

    repaintDiscArea() {
        $('#paDiscArea').html(this.discAreaInner());
        this.icons();
    }

    // -- Ventana «Aplicar descuento» (diseño del usuario, 17/12/2026) --

    /*  Sobre la ventana de pagos, como «¿Quitar pago?» (no se apila otro modal:
        las teclas del cobro seguirían vivas): 1 · por qué (el motivo y su tope),
        2 · cómo (Porcentaje o Monto fijo), 3 · cuánto, y el resumen con en
        cuánto queda. Aplicar solo lo deja elegido: se guarda al cobrar. */
    discWinHtml(s) {
        const o      = this.o;
        const folio  = o.id ? `${this.prefix()}${esc(o.folio)}` : 'Pedido nuevo';
        const who    = o.customer ? ` · ${esc(o.customer)}` : '';
        const opt    = (r) => `<option value="${esc(r.id)}"${String(r.id) === String(s.reason_id) ? ' selected' : ''}>${esc(r.name)}</option>`;
        const seg    = (mode, icon, text) => `<button type="button" class="pa-dw-seg-btn${s.mode === mode ? ' is-active' : ''}" data-act="dw-mode" data-value="${mode}" aria-pressed="${s.mode === mode}">${this.ico(icon)}<span>${text}</span></button>`;

        return '<div class="pa-confirm pa-dw-layer" id="paDiscWin" role="dialog" aria-modal="true" aria-labelledby="paDwTitle">'
            +   '<div class="pa-dw">'
            +     '<div class="pa-dw-head">'
            +       `<span class="pa-dw-ico">${this.ico('tag')}</span>`
            +       `<div class="pa-dw-title"><h3 id="paDwTitle">${s.replace ? 'Cambiar descuento' : 'Aplicar descuento'}</h3><p>Al pedido: <b>${folio}${who}</b></p></div>`
            +       `<button type="button" class="pa-dw-x" data-act="dw-no" aria-label="Cerrar">${this.ico('x')}</button>`
            +     '</div>'
            +     '<div class="pa-dw-body">'
            +       '<div class="pa-dw-step">'
            +         '<label class="pa-dw-label" for="paDwReason">1 · ¿Por qué se descuenta? <i>*</i></label>'
            +         `<select id="paDwReason" class="pa-dw-select" aria-label="Motivo del descuento"><option value="">Elige el motivo</option>${this.reasons.map(opt).join('')}</select>`
            +         '<p class="pa-dw-cap" id="paDwCap" hidden></p>'
            +       '</div>'
            +       '<div class="pa-dw-step">'
            +         '<span class="pa-dw-label">2 · ¿Cómo se descuenta?</span>'
            +         `<div class="pa-dw-seg" role="group" aria-label="Cómo se descuenta">${seg('percent', 'percent', 'Porcentaje')}${seg('amount', 'circle-dollar-sign', 'Monto fijo')}</div>`
            +       '</div>'
            +       '<div class="pa-dw-step">'
            +         '<label class="pa-dw-label" for="paDwValue">3 · ¿Cuánto? <i>*</i></label>'
            +         `<div class="pa-dw-value"><input id="paDwValue" type="text" inputmode="decimal" autocomplete="off" placeholder="0" value="${esc(s.value == null ? '' : s.value)}"><span id="paDwSuffix">${s.mode === 'amount' ? 'MXN' : '%'}</span></div>`
            +         '<p class="pa-dw-help" id="paDwHelp"></p>'
            +       '</div>'
            +       '<div class="pa-dw-sum" id="paDwSum"></div>'
            +     '</div>'
            +     '<div class="pa-dw-foot">'
            +       '<button type="button" class="pa-btn" data-act="dw-no">Cancelar</button>'
            +       `<button type="button" class="pa-btn is-primary pa-dw-yes" id="paDwYes" data-act="dw-yes">${this.ico('check')}<span>${s.replace ? 'Cambiar descuento' : 'Aplicar descuento'}</span></button>`
            +     '</div>'
            +   '</div>'
            + '</div>';
    }

    // replace: cambiar el descuento que ya tiene el pedido (el Dueño). Abre con lo elegido o con el que tiene.
    openDiscWin(replace = false) {
        if (this.discWin || this.confirmCalc || this.delPay || this.authCalc || this.busy) return;
        if (!this.canDiscount() || !document.getElementById('paPayForm') || this.lockState() !== '') return;

        const o = this.o;

        if (!this.reasons.length) return;
        if (this.discBlock && !(o.discount_amount > 0)) return this.warn(this.discBlock);

        const had  = o.discount_amount > 0;
        const edit = replace || (this.disc && this.disc.replace);

        if (had && !edit) return;
        if (had && !this.canEditDisc) return this.warn('Solo el Dueño cambia el descuento de un pedido.');
        if (!had && !this.canApplyDisc) return this.warn('Los descuentos los aplica el Dueño o el Supervisor.');

        // Lo ya elegido; si no, el que tiene el pedido (al cambiarlo) o vacío en Porcentaje.
        const s = this.disc
            ? { ...this.disc }
            : had
                ? { reason_id: o.discount_reason_id || '', mode: 'amount', value: o.discount_amount.toFixed(2), replace: true }
                : { reason_id: this.reasons.length === 1 ? this.reasons[0].id : '', mode: 'percent', value: '', replace: false };

        this.discWin = s;

        $('#paWin').append(this.discWinHtml(s));
        this.icons();
        this.paintDiscWin();

        $(s.reason_id ? '#paDwValue' : '#paDwReason').trigger('focus');
        if (s.reason_id) $('#paDwValue').trigger('select');
    }

    closeDiscWin() {
        this.discWin = null;
        $('#paDiscWin').remove();

        this.focusField(this.active);
    }

    // Lo escrito en la ventana, como un descuento para discCheck.
    discWinState() {
        const s = this.discWin;

        return { reason_id: String($('#paDwReason').val() || ''), mode: s.mode, value: String($('#paDwValue').val() || '').trim(), replace: s.replace };
    }

    // El tope del motivo, la línea de ayuda, el resumen y el botón, a cada tecla.
    paintDiscWin() {
        if (!this.discWin) return;

        const o      = this.o;
        const s      = this.discWinState();
        const d      = this.discCheck(s);
        const reason = this.reasons.find((r) => String(r.id) === s.reason_id);
        const base   = o.subtotal;
        const typed  = s.value !== '';
        const ok     = !d.error && d.amount > 0;

        $('#paDwSuffix').text(s.mode === 'amount' ? 'MXN' : '%');
        $('#paDwValue').attr('placeholder', s.mode === 'amount' ? '0.00' : '0');

        $('#modalOrderPay button.pa-dw-seg-btn').each((i, el) => {
            const on = el.dataset.value === s.mode;

            el.classList.toggle('is-active', on);
            el.setAttribute('aria-pressed', String(on));
        });

        // El tope y quién autoriza del motivo elegido.
        let cap = '';

        if (reason) {
            const max  = Number(reason.max_percent);
            const auth = Number(reason.requires_authorization) === 1;
            const who  = auth ? (this.selfAuth ? ' Lo autorizas tú como Dueño.' : ' Lo autoriza un Dueño o Supervisor con su contraseña al cobrar.') : '';

            cap = max < 100
                ? `«${esc(reason.name)}» permite hasta <b>${max} %</b> de este pedido.${who}`
                : (who ? `«${esc(reason.name)}»:${who}` : '');
        }

        $('#paDwCap').html(cap ? `${this.ico('shield-check')}<span>${cap}</span>` : '').prop('hidden', !cap);

        // La línea de ayuda: qué escribir, a cuánto equivale o qué está mal.
        let help = s.mode === 'amount' ? 'Escribe el monto para ver cuánto resta.' : 'Escribe el porcentaje para ver cuánto resta.';
        let tone = '';

        if (typed && d.error) {
            help = esc(d.error);
            tone = 'is-bad';
        } else if (ok) {
            help = s.mode === 'amount'
                ? `Equivale a <b>${d.percent} %</b> de ${money(base)}`
                : `Equivale a <b>${money(d.amount)}</b> de ${money(base)}`;
            tone = 'is-ok';
        }

        $('#paDwHelp').attr('class', `pa-dw-help${tone ? ` ${tone}` : ''}`).html(`${this.ico(tone === 'is-bad' ? 'circle-alert' : 'check')}<span>${help}</span>`);

        const cut  = ok ? d.amount : 0;
        const left = ordRound(base - cut);

        $('#paDwSum').toggleClass('is-set', ok).html(''
            + `<div class="pa-dw-sum-row"><span>Importe del pedido</span><span>${money(base)}</span></div>`
            + `<div class="pa-dw-sum-row is-cut"><span>Descuento${ok ? ` <em>${d.percent} %</em>` : ''}</span><span>−${money(cut)}</span></div>`
            + `<div class="pa-dw-sum-total"><span>Queda en</span><b>${money(left)}</b></div>`);

        $('#paDwYes').toggleClass('is-off', !ok);

        this.icons();
    }

    // «Aplicar descuento»: queda elegido en el cobro (this.disc) y se guarda al cobrar.
    applyDiscWin() {
        if (!this.discWin) return;

        const s = this.discWinState();
        const d = this.discCheck(s);

        if (d.error || !(d.amount > 0)) {
            const field = d.error && /motivo/i.test(d.error) ? '#paDwReason' : '#paDwValue';

            $('#paDwHelp').attr('class', 'pa-dw-help is-bad').html(`${this.ico('circle-alert')}<span>${esc(d.error || 'Escribe el descuento.')}</span>`);
            this.icons();
            $(field).trigger('focus');
            return;
        }

        // Otro motivo u otro monto: la autorización de Cortesía que hubiera ya no cubre.
        if (this.discAuth && (Number(this.discAuth.reason_id) !== Number(s.reason_id) || d.amount > Number(this.discAuth.amount) + 0.005)) this.discAuth = null;

        this.disc     = s;
        this.discMode = s.mode;

        this.closeDiscWin();
        this.repaintDiscArea();
        this.paintCalc();
    }

    // Quitar el descuento elegido (no toca el que ya tenía guardado el pedido).
    clearDisc() {
        this.disc     = null;
        this.discAuth = null;

        this.repaintDiscArea();
        this.paintCalc();
        this.focusField(this.active);
    }

    /*  Horizontal y en el orden en que se cobra: el total arriba a lo ancho; a
        la izquierda cómo se paga (las formas de pago con su importe y, en
        táctil, el teclado); a la derecha de dónde es el pedido, quién cobra,
        la observación y el descuento. Pagado o sin turno: la misma forma,
        apagada, y la ventana no cambia de tamaño. El fieldset apaga todo lo de
        adentro; la sucursal que cobra queda fuera para poder elegir otra. */
    payHtml(lock) {
        const off = lock ? ' disabled' : '';
        const cls = lock ? ' is-locked' : '';

        return '<div class="pa-form" id="paPayForm">'
            +   this.summaryHtml()
            +   '<div class="pa-cols">'
            +     `<fieldset class="pa-col pa-col-pay${cls}"${off}>`
            +       this.label('Importe', 'Toca una forma para que cubra lo que falta')
            +       `<div class="pa-rows" id="paRows" role="group" aria-label="Formas de pago">${this.rowsHtml()}</div>`
            +       this.rowsAfterHtml()
            +       this.padHtml()
            +     '</fieldset>'
            +     `<div class="pa-col pa-col-info">${this.infoHtml(lock)}</div>`
            +   '</div>'
            + '</div>';
    }

    // La columna derecha: de dónde es, quién cobra, la observación, el descuento y el tip de caja. Ventas la cambia.
    infoHtml(lock) {
        const off = lock ? ' disabled' : '';
        const cls = lock ? ' is-locked' : '';

        return this.branchesHtml(lock)
            + `<fieldset class="pa-set${cls}"${off}>`
            +   '<div class="pa-field">'
            +     this.label('Observación', 'Opcional')
            +     '<textarea id="paNote" class="pa-input pa-textarea" rows="2" maxlength="200" placeholder="Ej. paga la mamá de la festejada" aria-label="Observación"></textarea>'
            +   '</div>'
            +   this.discArea()
            + '</fieldset>'
            + this.tipHtml();
    }

    // El tip de caja de Ventas: solo donde el cobro pregunta a dónde entra el dinero.
    tipHtml() {
        if (!this.destOn()) return '';

        return '<div class="pa-tip">'
            +   '<b>Tip de caja</b>'
            +   '<p>El efectivo entra a <b>caja</b>; tarjetas y transferencias necesitan su <b>cuenta destino</b> para cuadrar el corte.</p>'
            + '</div>';
    }

    // -- A dónde entra el dinero (maqueta D:\desktop\server\index.html, como Ventas) --

    // El ctrl manda los bancos solo donde el cobro guarda la cuenta (Ventas y Pedidos): sin ellos, el bloque no sale.
    destOn() {
        return Array.isArray(this.banks) && this.banks.length > 0;
    }

    // Las cuentas que ve la sucursal que cobra (de toda la empresa o suyas).
    accounts() {
        return this.cobroBranch().accounts || [];
    }

    accountOf(id) {
        return id ? this.accounts().find((a) => a.id === Number(id)) || null : null;
    }

    // Las cuentas de esa forma de pago (Catálogo › Cuentas bancarias): al cobrar, cada forma ofrece solo las suyas.
    accountsFor(m) {
        return m && this.destOn() ? this.accounts().filter((a) => (a.methods || []).includes(m.id)) : [];
    }

    // La cuenta elegida para la forma, si sigue siendo de esa forma.
    destOf(m) {
        const a = m ? this.accountOf(this.dest[m.id]) : null;

        return a && (a.methods || []).includes(m.id) ? a : null;
    }

    // Las formas del cobro que entran a una cuenta (las de «Nueva cuenta»).
    accountMethods() {
        return this.payMethods().filter((m) => m.account);
    }

    bankOf(code) {
        return (this.banks || []).find((b) => b.code === code) || { code: code, name: String(code || 'Banco'), color: '#64748B' };
    }

    // «Nueva cuenta» solo con la casilla «Dar de alta cuentas bancarias» (Dueño y Supervisor).
    canAddAccount() {
        return this.canAccount;
    }

    // La forma de la fila activa; «Recibe en efectivo» es del Efectivo.
    destMethod() {
        const id = this.active === 'received' ? this.homeId() : this.active;

        return this.methodOf(id) || this.methodOf(this.homeId());
    }

    // Debajo de las formas de pago: a dónde entra lo de la fila activa y «Nueva cuenta». Sin nada que decir, no se ve.
    rowsAfterHtml() {
        if (!this.destOn()) return '';

        const body = this.destBody();

        return `<div class="pa-field pa-dest" id="paDest"${body ? '' : ' hidden'}>`
            +   '<div class="pa-label">'
            +     `<span>${this.ico('landmark')}¿A dónde entra el dinero?</span>`
            +     (this.canAddAccount() ? `<button type="button" class="pa-dest-add" data-act="acct-new">${this.ico('plus')}Nueva cuenta</button>` : '')
            +   '</div>'
            +   `<div id="paDestBody">${body}</div>`
            + '</div>';
    }

    /*  Efectivo: la caja del turno. Tarjeta o transferencia: las cuentas de ESA
        forma (de la empresa o de la sucursal) para tocar una, y «Nueva cuenta».
        Si la forma no tiene ninguna cuenta dada de alta, el bloque no se ve y
        se cobra sin cuenta (09/12/2026; el servidor igual). El monedero no entra a ninguna. */
    destBody() {
        const m = this.destMethod();

        this.destKey = this.destState(m);

        if (!m) return '';

        if (m.cash) {
            return '<div class="pa-dest-card is-info">'
                +   `<span class="pa-dest-logo" style="--b:#16A34A">${this.ico('banknote')}</span>`
                +   `<span class="pa-dest-text"><b>Caja de ${esc(this.cobroBranch().name)}</b><small>El efectivo entra directo a la caja del turno</small></span>`
                + '</div>';
        }

        if (!m.account) return `<p class="pa-hint">El pago con ${esc(m.name)} no entra a ninguna cuenta.</p>`;

        const chosen = this.destOf(m);
        const add    = this.canAddAccount();
        const mine   = this.accountsFor(m);

        if (!mine.length) return '';

        const cards = mine.map((a) => {
            const bank = this.bankOf(a.bank);
            const on   = !!chosen && chosen.id === a.id;

            return `<button type="button" class="pa-dest-card${on ? ' is-selected' : ''}" data-act="dest" data-id="${a.id}" role="radio" aria-checked="${on}">`
                +   `<span class="pa-dest-logo" style="--b:${esc(bank.color)}">${esc(bank.name.slice(0, 2).toUpperCase())}</span>`
                +   `<span class="pa-dest-text"><b>${esc(a.alias || bank.name)}</b><small>${esc(bank.name)} ···· ${esc(a.last4)}</small></span>`
                +   `<span class="pa-dest-check">${this.ico('check')}</span>`
                + '</button>';
        }).join('');

        return `<p class="pa-dest-lead">El pago con <b>${esc(m.name)}</b> entra a:</p>`
            + `<div class="pa-dest-grid" role="radiogroup" aria-label="Cuenta destino para ${esc(m.name)}">`
            +   cards
            +   (add ? `<button type="button" class="pa-dest-card is-new" data-act="acct-new">${this.ico('plus')}Nueva cuenta</button>` : '')
            + '</div>';
    }

    destState(m) {
        return m ? `${m.id}|${this.dest[m.id] || ''}|${this.accountsFor(m).length}|${this.cobro}` : '';
    }

    // paintActive corre a cada tecla: solo se repinta si cambió la fila activa, la cuenta elegida, la lista o la sucursal.
    paintDest(force = false) {
        const box = document.getElementById('paDestBody');

        if (!box || (!force && this.destState(this.destMethod()) === this.destKey)) return;

        box.innerHTML = this.destBody();
        $('#paDest').prop('hidden', box.innerHTML === '');
        this.icons();
    }

    // Tocar una cuenta: ahí entra lo de la forma activa. El cursor vuelve a su importe.
    pickDest(id) {
        const m = this.destMethod();

        if (!m || !m.account || !this.accountsFor(m).some((a) => a.id === Number(id))) return;

        this.dest[m.id] = Number(id);
        this.paintDest(true);
        this.paintCalc();
        this.focusField(String(m.id));
    }

    /*  «Nueva cuenta» encima del cobro, como la confirmación: banco, últimos 4
        dígitos, alias, de quién es (toda la empresa o la sucursal que cobra) y
        sus formas de pago; la forma activa ya va marcada. */
    openAccount() {
        if (!this.canAddAccount() || this.acctOpen || this.busy || this.confirmCalc || !document.getElementById('paPayForm')) return;

        const banks  = (this.banks || []).map((b) => `<option value="${esc(b.code)}">${esc(b.name)}</option>`).join('');
        const active = this.destMethod();
        const checks = this.accountMethods().map((m) => {
            const on = !!active && active.id === m.id;

            return `<label class="pa-acct-method"><input type="checkbox" value="${m.id}"${on ? ' checked' : ''}><span>${esc(m.name)}</span></label>`;
        }).join('');

        this.acctOpen = true;

        $('#paWin').append(
            '<div class="pa-confirm" id="paAcct" role="dialog" aria-modal="true" aria-labelledby="paAcctTitle">'
            + '<div class="pa-confirm-card pa-acct">'
            +   `<div class="pa-confirm-head"><div class="pa-head-ico">${this.ico('landmark')}</div><h3 id="paAcctTitle">Nueva cuenta bancaria</h3><p>Para saber a dónde entra el dinero de tarjetas y transferencias</p></div>`
            +   '<div class="pa-acct-fields">'
            +     '<div class="pa-acct-pair">'
            +       `<div class="pa-field">${this.label('Banco')}<select id="paAcctBank" class="pa-input" aria-label="Banco"><option value="">Selecciona un banco…</option>${banks}</select></div>`
            +       `<div class="pa-field">${this.label('Últimos 4 dígitos')}<input id="paAcctDigits" class="pa-input pa-acct-digits" type="text" inputmode="numeric" maxlength="4" placeholder="0000" autocomplete="off" aria-label="Últimos 4 dígitos de la cuenta"></div>`
            +     '</div>'
            +     `<div class="pa-field">${this.label('Nombre o alias de la cuenta', 'Opcional')}<input id="paAcctAlias" class="pa-input" type="text" maxlength="30" placeholder="Ej.: Terminal MP, Nómina…" autocomplete="off" aria-label="Nombre o alias de la cuenta"></div>`
            +     `<div class="pa-field">${this.label('Es de')}<select id="paAcctScope" class="pa-input" aria-label="De quién es la cuenta"><option value="company">Toda la empresa (todas las sucursales)</option><option value="branch">Solo ${esc(this.cobroBranch().name)}</option></select></div>`
            +     `<div class="pa-field">${this.label('Formas de pago que entran a esta cuenta')}<div class="pa-acct-methods" id="paAcctMethods">${checks}</div></div>`
            +     '<p class="pa-del-msg" id="paAcctMsg" hidden></p>'
            +   '</div>'
            +   '<div class="pa-confirm-foot">'
            +     '<button type="button" class="pa-btn" data-act="acct-no">Cancelar</button>'
            +     '<button type="button" class="pa-btn is-primary" id="paAcctYes" data-act="acct-yes"><span data-label>Aceptar</span></button>'
            +   '</div>'
            + '</div>'
            + '</div>'
        );

        this.icons();
        $('#paAcctBank').trigger('focus');
    }

    closeAccount() {
        if (this.acctBusy) return;

        this.acctOpen = false;
        $('#paAcct').remove();

        this.focusField(this.active);
    }

    accountError(text, field = '') {
        $('#paAcct .pa-input').removeClass('is-bad');
        $('#paAcctMsg').text(text).prop('hidden', false);

        if (field) $(field).addClass('is-bad').trigger('focus');
    }

    // Aceptar: la cuenta queda dada de alta en la sucursal que cobra y, si es de la forma activa y esta no tenía, entra ahí.
    async saveAccount() {
        if (!this.acctOpen || this.acctBusy) return;

        const bank    = String($('#paAcctBank').val() || '');
        const digits  = String($('#paAcctDigits').val() || '').trim();
        const alias   = String($('#paAcctAlias').val() || '').trim().replace(/\s+/g, ' ');
        const scope   = String($('#paAcctScope').val() || 'company');
        const methods = $('#paAcctMethods input:checked').map((i, el) => Number(el.value)).get();

        if (!bank)                   return this.accountError('Elige el banco de la cuenta.', '#paAcctBank');
        if (!/^\d{4}$/.test(digits)) return this.accountError('Deben ser exactamente 4 dígitos.', '#paAcctDigits');
        if (!methods.length)         return this.accountError('Marca al menos una forma de pago de la cuenta.');

        const twin = this.accounts().find((a) => a.bank === bank && a.last4 === digits);

        if (twin) return this.accountError(`Esa cuenta ya existe${twin.alias ? `: ${twin.alias}` : ''}.`, '#paAcctDigits');

        this.acctBusy = true;
        $('#paAcctYes').prop('disabled', true).find('[data-label]').text('Guardando…');

        const data = await useFetch({ url: this._link, data: { opc: 'addBankAccount', bank: bank, last4: digits, alias: alias, scope: scope, methods: methods.join(','), pay_branch: this.cobro } });

        this.acctBusy = false;

        if (!data || data.status != 200 || !data.account) {
            $('#paAcctYes').prop('disabled', false).find('[data-label]').text('Aceptar');
            return this.accountError((data && data.message) || 'No se pudo guardar la cuenta. Revisa la conexión e intenta otra vez.');
        }

        // La lista es la de la sucursal que cobra (en Ventas, la misma de sale.opts).
        const b = this.cobroBranch();

        if (!Array.isArray(b.accounts)) b.accounts = [];

        b.accounts.push(data.account);

        const m = this.destMethod();

        if (m && m.account && !this.destOf(m) && (data.account.methods || []).includes(m.id)) this.dest[m.id] = Number(data.account.id);

        this.closeAccount();
        this.paintDest(true);
        this.paintCalc();
    }

    // Lo que dice el aviso si se pulsa el botón apagado.
    lockText(lock) {
        const b = this.cobroBranch();

        if (lock === 'paid')    return `${this.paidLabel()}.`;
        if (lock === 'turn')    return `${b.name}: ${(b.block && b.block.message) || 'sin turno abierto'}`;
        if (lock === 'methods') return `${b.name} no tiene formas de pago activas.`;

        const v = this.blockView();

        return v.text || v.title;
    }

    // -- Sin cobro: por qué --

    // El aviso cuando no se puede cobrar. go = el botón que lo resuelve.
    blockView() {
        const o = this.o;
        const b = this.payBlock || {};

        if (b.kind === 'turn') {
            const title = b.title || 'Sin turno abierto';
            const go    = b.day ? 'Ver cierre del día' : /otro d[ií]a/i.test(title) ? 'Ver turno' : 'Abrir turno';

            return { tone: 'is-warn', icon: 'lock', title: title, text: b.message || '', go: go };
        }

        if (b.kind === 'role' || b.kind === 'methods') {
            return { tone: 'is-info', icon: 'lock', title: b.title, text: b.message, go: '' };
        }

        if (o.cancelled) {
            const kept = o.paid > 0 ? ' Sus pagos se conservan en el historial.' : '';

            return { tone: 'is-muted', icon: 'circle-x', title: 'Pedido cancelado', text: 'Un pedido cancelado no se cobra.' + kept, go: '' };
        }

        if (o.total > 0 && o.paid + 0.005 >= o.total) {
            return { tone: 'is-ok', icon: 'circle-check', title: 'Pedido pagado completamente', text: 'No queda saldo por cobrar.', go: '' };
        }

        if (o.subtotal <= 0.005 && o.paid <= 0.005 && !this.payments.length) {
            const edit = typeof orderForm !== 'undefined' && orders.can('update') ? 'Editar pedido' : '';

            return { tone: 'is-warn', icon: 'package-open', title: 'Cotización sin productos', text: 'No tiene productos ni importe, así que no hay qué cobrar. Agrega los productos y después registra el anticipo.', go: edit };
        }

        return { tone: 'is-info', icon: 'lock', title: b.title || 'No se puede cobrar', text: b.message || '', go: '' };
    }

    // Abre el turno (o el cierre del día) y, con el turno abierto, regresa a este cobro.
    goTurn() {
        const id         = this.o.id;
        const fromDetail = this.fromDetail;
        const deliver    = this.thenDeliver;
        const day        = !!((this.cobroBranch().block || this.payBlock || {}).day);

        const draft      = this.draft;

        const next = () => (draft ? this.reopenDraft(draft) : this.open(id, fromDetail, { deliver: deliver }));

        this.closeQuiet('modalOrderPay', this.modal.close);

        if (day) return orderClosure.open(orderTurn.blockedDay(), { afterClose: next });

        orderTurn.open(0, { afterOpen: next });
    }

    // Cotización vacía: a la captura para agregar productos.
    goEdit() {
        const id = this.o.id;

        this.fromDetail = false;
        this.closeQuiet('modalOrderPay', this.modal.close);

        orderForm.edit(id);
    }

    // -- Historial --

    historyHtml() {
        const list = this.payments;

        // Sin pagos: el aviso vacío de alpha, en lugar de la tabla.
        if (!list.length) {
            return this.summaryHtml()
                + '<div class="pa-empty">'
                +   `<span class="pa-empty-ico">${this.ico('history')}</span>`
                +   '<b>Aún no se ha realizado ningún abono</b>'
                +   '<p>Los pagos registrados aparecerán aquí.</p>'
                + '</div>';
        }

        const liq  = this.isSettled() && this.keyOnSettled();
        const hint = this.canDelete
            ? `<p class="pa-hint">Un pago de tu sucursal se quita con su turno abierto; el que cobró otra sucursal se quita aunque su turno ya cerró y se le puede avisar por WhatsApp. Pide el motivo${liq ? '; con el pedido liquidado, también tu contraseña' : ''}.</p>`
            : '';

        return this.summaryHtml()
            + '<div class="pa-hist-wrap"><table class="pa-hist">'
            +   '<thead><tr><th>Fecha</th><th>Forma de pago</th><th>Cobró en</th><th class="pa-hide-sm">Observación</th><th class="r">Importe</th><th class="c"></th></tr></thead>'
            +   `<tbody>${list.map((p) => this.historyRow(p, liq)).join('')}</tbody>`
            + '</table></div>'
            + hint;
    }

    // En el celular la fecha va sin año y se esconden el turno y la observación.
    historyRow(p, liq) {
        const d      = ordDate(p.paid_at) || '';
        const time   = String(p.paid_at || '').slice(11, 16);
        const hour   = /^\d{2}:\d{2}$/.test(time) ? ordHour(time) : '';
        const icon   = this.methodIcon({ code: p.method_code, name: p.method, cash: Number(p.is_cash) === 1 });
        const change = Number(p.change_amount) > 0.005 ? `<small>Cambio ${money(p.change_amount)}</small>` : '';
        const bid    = Number(p.branch_id) || 0;
        const other  = bid && bid !== this.origin ? `<span class="pa-chip" title="Otra sucursal">${this.ico('arrow-right-left')}<span>Otra sucursal</span></span>` : '';
        const turn   = [p.turn_folio ? `Turno ${esc(p.turn_folio)}` : '', esc(p.received_by || '')].filter(Boolean).join(' · ');
        const title  = liq ? 'Quitar pago (pide contraseña: liquidado)' : 'Quitar pago';

        let act = '';

        // El de otra sucursal (foreign) se quita aunque su turno ya cerró: desde aquí no se reabre otra caja.
        if (this.canDelete && (p.turn_status !== 'closed' || Number(p.foreign) === 1)) {
            act = `<button type="button" class="pa-del" data-act="del" data-id="${Number(p.id)}" title="${title}" aria-label="${title}">${this.ico('trash-2')}</button>`;
        } else if (this.canDelete) {
            act = `<span class="pa-lock" title="El turno ${esc(p.turn_folio || '')} ya cerró: reábrelo para quitar este pago.">${this.ico('lock')}</span>`;
        }

        return '<tr>'
            +   `<td>${d.slice(0, 5)}<span class="pa-hide-sm">${d.slice(5)}</span>${hour ? `<small>${hour}</small>` : ''}</td>`
            +   `<td><span class="pa-hist-method"><span class="pa-row-ico" style="--m:${this.methodColor(icon)}">${this.ico(icon)}</span><span><b>${esc(p.method || 'Pago')}</b>${change}</span></span></td>`
            +   `<td><span class="pa-hist-branch">${esc(p.branch || this.originBranch().name)}${other}</span>${turn ? `<small class="pa-hide-sm">${turn}</small>` : ''}</td>`
            +   `<td class="pa-hist-note pa-hide-sm" title="${esc(p.description || '')}">${esc(p.description || '')}</td>`
            +   `<td class="r"><b>${money(p.amount)}</b></td>`
            +   `<td class="c">${act}</td>`
            + '</tr>';
    }

    // -- Pie y confirmación --

    // Como alpha: el resultado en una línea y un solo botón. El historial no lleva pie.
    footHtml(lock) {
        if (lock === 'paid') {
            const n = this.payments.length;

            return '<div class="pa-foot">'
                +   `<div class="pa-res is-ok"><span>${esc(this.paidLabel())}</span><small>· ${money(this.o.paid)} en ${n} ${n === 1 ? 'pago' : 'pagos'}</small></div>`
                +   `<button type="button" class="pa-save is-quiet" data-act="view" data-value="history">${this.ico('history')}<span>Ver historial</span></button>`
                + '</div>';
        }

        let res = '<div class="pa-res" id="paRes" aria-live="polite"></div>';

        if (lock) {
            const b    = this.cobroBranch();
            const name = esc(b.name);
            const st   = this.turnState(b);
            const turn = st === 'none' ? 'Sin turno' : st === 'old' ? 'Turno sin cerrar' : esc((b.block && b.block.title) || 'No se cobra');
            const says = {
                turn:    [turn, `En ${name} no se registran pagos`],
                methods: ['Sin formas de pago', `${name} no tiene formas activas`],
                block:   [esc(this.blockView().title), '']
            }[lock];

            res = `<div class="pa-res is-bad"><span>${says[0]}</span>${says[1] ? `<small>· ${says[1]}</small>` : ''}</div>`;
        }

        // Borrador (nuevo o editado) sin poder cobrar: el botón sigue vivo para guardarlo sin pago.
        const ask = !!(lock && this.draft);

        return '<div class="pa-foot">'
            +   res
            +   `<button type="button" class="pa-save${lock && !ask ? ' is-off' : ''}" id="paSave" data-act="save"><span class="pa-save-ico" id="paSaveIco" data-icon="check">${this.ico('check')}</span><span id="paSaveLabel">${ask ? this.draftLabel() : 'Cobrar'}</span>${this.saveKey ? `<kbd class="ord-key">${this.saveKey}</kbd>` : ''}</button>`
            + '</div>';
    }

    // La confirmación de alpha: importe, forma, sucursal que cobra y el aviso de cobro cruzado.
    confirmHtml(c) {
        const o     = this.o;
        const b     = this.cobroBranch();
        const after = Math.max(0, ordRound(c.balance - c.applied));
        const disc  = c.applied <= 0;
        const draft = !!this.draft;
        const fresh = draft && !this.draft.edit;
        const what  = fresh ? 'pedido' : 'cambios';
        const ask   = draft
            ? (disc ? `¿Guardar ${what} y aplicar descuento?` : `¿Guardar ${what} y registrar pago?`)
            : (disc ? '¿Aplicar descuento?' : '¿Registrar pago?');
        const yes   = draft ? 'Sí, guardar' : (disc ? 'Sí, aplicar' : 'Sí, registrar');
        const tag   = fresh ? 'Pedido nuevo' : `${this.prefix()}${esc(o.folio)}`;
        const name  = (id) => { const m = this.methodOf(id); return m ? esc(m.name) : 'Pago'; };
        const row   = (dt, dd, rowCls = '', ddCls = '') => `<div${rowCls ? ` class="${rowCls}"` : ''}><dt>${dt}</dt><dd${ddCls ? ` class="${ddCls}"` : ''}>${dd}</dd></div>`;

        let how = '';

        if (c.payments.length === 1)    how = row('Forma de pago', name(c.payments[0].method_id));
        else if (c.payments.length > 1) how = c.payments.map((p) => row(name(p.method_id), money(p.amount))).join('');

        const cross = this.isCross()
            ? `<p class="pa-confirm-warn">${this.ico('triangle-alert')}<span>Cobro cruzado: ${this.theNoun()} es de <b>${esc(this.originBranch().name)}</b>, pero el cobro entra a <b>${esc(b.name)}</b>.</span></p>`
            : '';

        return '<div class="pa-confirm" id="paConfirm" role="alertdialog" aria-modal="true" aria-labelledby="paConfirmTitle">'
            +   '<div class="pa-confirm-card">'
            +     `<div class="pa-confirm-head"><div class="pa-head-ico">${this.ico(disc ? 'percent' : 'hand-coins')}</div><h3 id="paConfirmTitle">${ask}</h3><p>${tag} · ${esc(o.customer || this.noClient())}</p></div>`
            +     '<dl class="pa-confirm-rows">'
            +       row(disc ? 'Descuento' : 'Importe', money(disc ? c.d.amount : c.applied), 'is-big')
            +       how
            +       (c.change > 0.005 ? row('Recibe', `${money(c.cashGiven)} · cambio ${money(c.change)}`) : '')
            +       (c.d.amount > 0 && !disc ? row('Descuento', `−${money(c.d.amount)} · ${esc(c.d.reason.name)}`) : '')
            +       (c.note ? row('Observación', esc(c.note)) : '')
            +       row('Sucursal que cobra', esc(b.name), '', 'is-brand')
            +       row('Saldo después', after <= 0.005 ? 'Queda pagado' : money(after))
            +     '</dl>'
            +     cross
            +     '<div class="pa-confirm-foot">'
            +       '<button type="button" class="pa-btn" data-act="confirm-no">Cancelar</button>'
            +       `<button type="button" class="pa-btn is-primary" id="paConfirmYes" data-act="confirm-yes"><span data-label>${yes}</span></button>`
            +     '</div>'
            +   '</div>'
            + '</div>';
    }

    delKeyHtml() {
        return '<div class="pa-field pa-del-field" id="paDelKeyField">'
            +   this.label('Contraseña')
            +   '<input type="password" id="paDelKey" class="pa-input" placeholder="••••••••" autocomplete="off" aria-label="Contraseña">'
            +   '<p class="pa-del-msg" id="paDelKeyMsg" hidden>Escribe tu contraseña.</p>'
            + '</div>';
    }

    /*  El pago que cobró otra sucursal: de dónde es y quién lo cobró, y la
        casilla «Avisar por WhatsApp» (marcada). El aviso va a quien recibe el
        «Cierre de turno» de esa sucursal; la bitácora lo anota siempre. */
    delForeignHtml(p) {
        if (Number(p.foreign) !== 1) return '';

        const where  = esc(p.branch || 'otra sucursal');
        const who    = p.received_by && String(p.received_by).trim() ? ` por <b>${esc(p.received_by)}</b>` : '';
        const closed = p.turn_status === 'closed' ? ` Su turno ${esc(p.turn_folio || '')} ya cerró: su corte se recalcula en Cortes.` : '';

        return `<p class="pa-confirm-warn">${this.ico('arrow-right-left')}<span>Lo cobró <b>${where}</b>${who}.${closed}</span></p>`
            + '<label class="pa-del-notify">'
            +   '<input type="checkbox" id="paDelNotify" checked>'
            +   `<span>Avisar por WhatsApp a <b>${where}</b> que se quitó este pago</span>`
            + '</label>';
    }

    // El motivo de alpha: sin motivo no se quita; con el pedido liquidado, también la contraseña.
    delHtml(p) {
        const liq  = this.isSettled() && this.keyOnSettled();
        const day  = (ordDate(p.paid_at) || '').slice(0, 5);
        const what = `<b>${money(p.amount)}</b> en ${esc(p.method || 'Pago')}${day ? ` del ${day}` : ''}`;
        const who  = this.theNoun().charAt(0).toUpperCase() + this.theNoun().slice(1);
        const text = liq
            ? `Ingresa tu contraseña para quitar el pago de ${what}. ${who} regresa a pendiente.`
            : `Se quita el pago de ${what} de forma permanente.`;

        return '<div class="pa-confirm" id="paDel" role="alertdialog" aria-modal="true" aria-labelledby="paDelTitle">'
            +   '<div class="pa-confirm-card">'
            +     `<div class="pa-confirm-head"><div class="pa-head-ico is-bad">${this.ico(liq ? 'lock' : 'trash-2')}</div><h3 id="paDelTitle">${liq ? `${this.noun()} liquidado` : '¿Quitar pago?'}</h3>`
            +       `<p>${text}</p></div>`
            +     this.delForeignHtml(p)
            +     (liq ? this.delKeyHtml() : '')
            +     '<div class="pa-field pa-del-field" id="paDelReasonField">'
            +       this.label('Motivo')
            +       '<textarea id="paDelReason" class="pa-input pa-textarea" rows="2" maxlength="200" placeholder="Ej. el pago se registró dos veces" aria-label="Motivo"></textarea>'
            +       '<p class="pa-del-msg" id="paDelMsg" hidden>Escribe el motivo.</p>'
            +     '</div>'
            +     '<div class="pa-confirm-foot">'
            +       '<button type="button" class="pa-btn" data-act="del-no">Cancelar</button>'
            +       '<button type="button" class="pa-btn is-danger" id="paDelYes" data-act="del-yes">Quitar pago</button>'
            +     '</div>'
            +   '</div>'
            + '</div>';
    }

    // -- Pintar --

    render() {
        const win = $('#paWin');

        if (!win.length) return;

        const pay  = this.view === 'pay';
        const lock = this.lockState();

        win.html(
            this.headHtml()
            + `<div class="pa-body">${pay ? this.payHtml(lock) : this.historyHtml()}</div>`
            + (pay ? this.footHtml(lock) : '')
        );

        this.icons();

        if (pay && lock === '') {
            this.paintCalc();
            this.focusField(this.active);
        } else {
            this.paintStatic();
        }
    }

    // Con descuento, el total de antes sale tachado (como en alpha).
    totalNote(cut) {
        const o = this.o;

        let note = '';

        if (cut > 0)                    note = `<s>${money(o.total)}</s>`;
        else if (o.discount_amount > 0) note = `<s>${money(o.subtotal)}</s>`;

        return note + this.totalExtra(note !== '');
    }

    // dueNote: el saldo de antes, tachado, mientras se escribe un cobro. El del medio lo pinta paintChange (o paintStatic).
    paintSummary(v) {
        $('#paSumTotal').text(money(v.total));
        $('#paSumTotalNote').html(v.totalNote || '');
        $('#paSumDue').text(money(v.due));
        $('#paSumDueNote').html(v.dueNote || '');
        $('#paSumDueBox').toggleClass('is-done', v.total > 0.005 && v.due <= 0.005);
    }

    // Pagado, sin turno o historial: el resumen sin cobro en curso; el del medio dice lo pagado.
    paintStatic() {
        const o = this.o;

        this.paintSummary({ total: o.total, totalNote: this.totalNote(0), due: Math.max(0, ordRound(o.total - o.paid)) });

        $('#paSumMidLabel').text('Pagado');
        $('#paSumPaid').text(money(o.paid));
        $('#paSumChangeNote').text('');
        $('#paSumChangeBox').toggleClass('is-on', o.paid > 0.005);
    }

    /*  Las filas no se vuelven a pintar al teclear (se perdería el foco); solo
        cambian su marca, su pista y, la que cubre lo que falta, su monto. */
    paintCalc() {
        if (!document.getElementById('paPayForm') || this.lockState() !== '') return;

        const c = this.calc();
        const o = this.o;

        c.rows.forEach((r) => {
            const input = this.fieldInput(r.m.id);

            if (!input) return;

            const row  = input.closest('.pa-row');
            const hint = row ? row.querySelector('[data-hint]') : null;
            const auto = r.m.id === this.auto;

            if (auto) input.value = r.amount > 0 ? r.amount.toFixed(2) : '';

            if (row) row.classList.toggle('is-auto', auto);
            if (hint) hint.textContent = this.rowHint(r, c);

            input.parentElement.classList.toggle('is-bad', c.bad === r.m);
        });

        // «Recibe» sale solo cuando Efectivo lleva monto.
        const recvRow = document.getElementById('paRecvRow');
        const recv    = document.getElementById('paRecv');

        if (recv && recvRow) {
            if (c.cashPaid <= 0 && recv.value !== '') recv.value = '';

            recvRow.hidden   = c.cashPaid <= 0;
            recv.placeholder = c.cashPaid > 0 ? c.cashPaid.toFixed(2) : '0.00';
            recv.parentElement.classList.toggle('is-bad', c.badRec);
        }

        if ((!recvRow || recvRow.hidden) && this.active === 'received') this.active = this.homeId();

        // Restante baja con lo que se escribe; el saldo de antes queda tachado debajo.
        const after = Math.max(0, ordRound(c.balance - c.applied));

        // Lo pagado antes va bajo el Total: el recuadro del medio es el cambio.
        const paidNote = o.paid > 0.005 ? `Pagado ${money(o.paid)}` : '';

        this.paintSummary({
            total:     c.total,
            totalNote: [this.totalNote(c.d.amount), paidNote].filter(Boolean).join(' · '),
            due:       after,
            dueNote:   c.applied > 0 ? `<s>${money(c.balance)}</s>` : ''
        });

        this.paintResult(c);
        this.paintDiscount(c);
        this.paintActive();
        this.paintSave(c);
    }

    // El ícono solo se cambia cuando cambia la forma (lucide reemplaza el <i> por un <svg>).
    paintSave(c) {
        const ask          = !!this.draft && this.noAmount(c);
        const [text, icon] = ask ? [this.draftLabel(), 'check'] : this.saveLabel(c);
        const box          = document.getElementById('paSaveIco');

        $('#paSaveLabel').text(text);
        $('#paSave').toggleClass('is-off', !ask && this.problem(c) !== '');

        if (!box || box.dataset.icon === icon) return;

        box.dataset.icon = icon;
        box.innerHTML    = this.ico(icon);
        this.icons();
    }

    // Lo que va a pasar, en una sola línea del pie.
    paintResult(c) {
        const res = document.getElementById('paRes');

        if (!res) return;

        // El saldo que queda ya lo dice Restante arriba.
        const after = Math.max(0, ordRound(c.balance - c.applied));
        const tail  = after <= 0.005 ? 'Queda pagado' : 'Queda como abono';

        let st;   // [clase, etiqueta, monto, nota]

        if (c.d.error)                                      st = ['is-bad', 'Corrige', '', 'El descuento no es válido'];
        else if (c.bad)                                     st = ['is-bad', 'Corrige', '', `El monto de ${c.bad.name} no es válido`];
        else if (c.badRec)                                  st = ['is-bad', 'Corrige', '', 'Lo recibido en efectivo no es válido'];
        else if (c.over > 0.005)                            st = ['is-bad', 'Sobran', money(c.over), 'No se cobra de más: baja algún monto'];
        else if (c.applied <= 0 && c.d.amount > 0)          st = ['is-info', 'Solo descuento', money(c.d.amount), `El total queda en ${money(c.total)}`];
        else if (c.applied <= 0)                            st = ['', 'Sin monto', '', 'Escribe cuánto paga el cliente'];
        else if (c.missing > 0.005)                         st = ['is-bad', 'Faltan', money(c.missing), 'El efectivo recibido no alcanza'];
        else if (c.noDest.length)                           st = ['is-bad', 'Falta la cuenta', '', `Elige a dónde entra ${c.noDest.map((m) => m.name).join(' y ')}`];
        else if (c.change > 0.005)                          st = ['is-ok', 'Cambio', money(c.change), tail];
        else if (c.payments.length === 1 && c.cashPaid > 0) st = ['is-ok', 'Efectivo exacto', '', tail];
        else                                                st = ['is-ok', 'Cobra', money(c.applied), tail];

        res.className = `pa-res${st[0] ? ` ${st[0]}` : ''}`;
        res.innerHTML = `<span>${esc(st[1])}</span>${st[2] ? `<b>${st[2]}</b>` : ''}<small>· ${esc(st[3])}</small>`;

        this.paintChange(c);
    }

    /*  El cambio, grande y en verde, como en Ventas: lo que dio el cliente en
        efectivo menos lo que se aplica (saldo de $600, da $1,000: cambio $400,
        «Recibe $1,000.00»). «Recibe en efectivo» sin escribir muestra eso mismo. */
    paintChange(c) {
        const on   = c.change > 0.005;
        const recv = document.getElementById('paRecv');

        $('#paSumMidLabel').text('Cambio');
        $('#paSumPaid').text(money(on ? c.change : 0));
        $('#paSumChangeNote').text(on ? `Recibe ${money(c.cashGiven)}` : '');
        $('#paSumChangeBox').toggleClass('is-on', on);

        if (recv && c.cashPaid > 0) recv.placeholder = c.cashGiven.toFixed(2);
    }

    // Bajo el descuento elegido: en cuánto queda el total y quién autoriza (Cortesía).
    paintDiscount(c) {
        const msg = document.getElementById('paDiscMsg');

        if (!msg) return;

        const d = c.d;

        const who = d.authUser ? ` Autorizó ${esc(d.authUser)}.`
            : d.needAuth ? ` «${esc(d.reason.name)}» lo autoriza un Dueño o Supervisor: al cobrar se pide su contraseña.`
            : d.selfAuth ? ` «${esc(d.reason.name)}» lo autorizas tú como Dueño.`
            : '';

        msg.className = `pa-disc-msg${d.error ? ' is-bad' : (d.amount ? ' is-ok' : '')}`;
        msg.innerHTML = d.error ? esc(d.error) : (d.amount ? `El total queda en ${money(c.total)}.${who}` : '');
    }

    // La fila (o el campo) donde escribe el teclado lleva la barra de color.
    paintActive() {
        $('#modalOrderPay .pa-row').each((i, el) => {
            el.classList.toggle('is-active', el.dataset.field === String(this.active));
        });

        this.paintDest();
    }

    // -- Teclado --

    focusField(f) {
        const input = this.fieldInput(f);

        if (!input) return;

        input.focus({ preventScroll: true });
        input.select();
    }

    // Mismo orden que la tabla: las formas, «Recibe» y el descuento.
    visibleFields() {
        const list = this.payMethods().map((m) => String(m.id));
        const recv = document.getElementById('paRecvRow');

        if (recv && !recv.hidden) list.push('received');

        return list;
    }

    nextField() {
        const list = this.visibleFields();

        if (!list.length) return;

        const at = list.indexOf(String(this.active));

        this.focusField(list[(at + 1) % list.length]);
    }

    // Los importes solo llevan dígitos y un punto con dos decimales: el signo de
    // menos, las letras y los símbolos se quitan al teclear o al pegar.
    clean(input) {
        const raw = input.value;

        let v = raw.replace(/[^\d.]/g, '');

        const dot = v.indexOf('.');

        if (dot >= 0) v = v.slice(0, dot + 1) + v.slice(dot + 1).replace(/\./g, '').slice(0, 2);

        if (v === raw) return;

        // El cursor se queda donde iba, no brinca al final.
        const at = Math.max(0, (input.selectionStart || 0) - (raw.length - v.length));

        input.value = v;
        input.setSelectionRange(at, at);
    }

    // Escribir en la fila que cubre lo que falta la vuelve fija.
    typed(input) {
        this.fresh = false;

        if (String(this.auto) === input.dataset.field) this.auto = 0;

        this.paintCalc();
    }

    press(k) {
        if (k === 'next') return this.nextField();

        const input = this.fieldInput(this.active);

        if (!input) return;

        let v = this.fresh && k !== 'back' ? '' : input.value;

        if (k === 'back') {
            v = v.slice(0, -1);
        } else if (k === 'clear') {
            v = '';
        } else if (k === '.') {
            if (v.includes('.')) return;
            v = `${v || '0'}.`;
        } else {
            const dot = v.indexOf('.');
            const dec = dot < 0 ? -1 : v.length - dot - 1;

            if (dec >= 2) return;

            v = (v === '0' ? '' : v) + (k === '00' && dec === 1 ? '0' : k);

            if (/^0+$/.test(v)) v = '0';
        }

        input.value = v;
        this.typed(input);
    }

    // Tocar el nombre de una forma: esa cubre lo que falta (la anterior se limpia).
    takeRest(id) {
        const old = this.fieldInput(this.auto);

        if (old && this.auto !== id) old.value = '';

        this.auto = id;
        this.paintCalc();
        this.focusField(String(id));
    }

    // F4 y el botón «Descuento»: la ventana «Aplicar descuento» (con uno ya elegido, para cambiarlo).
    toggleDisc() {
        if (!document.getElementById('paDiscArea')) return;

        this.openDiscWin(this.o.discount_amount > 0);
    }

    // Otra sucursal que cobra: otro turno y otro catálogo de formas de pago. La observación se queda.
    pickBranch(id) {
        if (!this.pickOk || !this.branchOf(id) || Number(id) === this.cobro) return;

        const note = $('#paNote').val() || '';

        this.cobro = Number(id);
        this.resetForm();
        this.render();

        $('#paNote').val(note);
    }

    // -- Guardar --

    // El botón, Enter o F2: revisa y pide la confirmación. Nada se guarda todavía.
    save() {
        // asking: la pregunta «¿Cómo se guarda?» está abierta (Enter o F2 no la repiten). discWin: «Aplicar descuento».
        if (this.confirmCalc || this.delPay || this.busy || this.asking || this.discWin) return;

        // En el historial, F2 lleva a registrar.
        if (!document.getElementById('paPayForm')) {
            if (this.view === 'history' && this.lockState() === '') {
                this.view = 'pay';
                this.resetForm();
                this.render();
            }
            return;
        }

        // El botón apagado avisa por qué. Pedido nuevo que no se puede cobrar: aún se guarda como cotización.
        const lock = this.lockState();

        if (lock && this.draft) return this.askDraft(this.lockText(lock));
        if (lock) return this.warn(this.lockText(lock));

        const c   = this.calc();
        const why = this.problem(c);

        if (this.draft && this.noAmount(c)) return this.askDraft('');
        if (why) return this.warn(why);

        // Cortesía sin autorizar: primero «Autorizar descuento»; con la contraseña buena sigue a la confirmación.
        if (c.d.needAuth) return this.openAuth(c);

        c.note           = String($('#paNote').val() || '').trim();
        this.confirmCalc = c;

        $('#paWin').append(this.confirmHtml(c));
        this.icons();
        $('#paConfirmYes').trigger('focus');
    }

    closeConfirm() {
        if (this.busy) return;

        this.confirmCalc = null;
        $('#paConfirm').remove();

        this.focusField(this.active);
    }

    // Mientras se registra no se cierra la ventana ni se vuelve a cobrar.
    setBusy(on) {
        this.busy = on;

        $('#modalOrderPay').toggleClass('is-busy', on);
        $('#paWin button.pa-x').prop('disabled', on);
    }

    /*  Borrador (pedido nuevo o cambios de uno que ya existe): se guarda aquí, al
        confirmar el cobro. true = ya existe (this.o.id). Si no se guardó, la
        captura sigue abierta con todo lo escrito. El token de la captura evita
        un pedido doble si se vuelve a confirmar. */
    async saveDraft(draft, how = '') {
        const made = await draft.save(how);

        if (made && made.status == 200 && made.id) {
            this.o.id    = Number(made.id);
            this.o.folio = made.folio || this.o.folio || made.id;
            this.draft   = null;

            return true;
        }

        if (made && made.status == 423) {
            this.closeQuiet('modalOrderPay', this.modal.close);
            this.busy = false;

            orderTurn.locked(made, () => this.reopenDraft(draft));

            return false;
        }

        this.setBusy(false);
        this.confirmCalc = null;
        $('#paConfirm').remove();

        this.notice({
            icon:     made && made.status && made.status < 500 ? 'warning' : 'error',
            title:    'No se guardó el pedido',
            text:     (made && made.message) || 'Revisa la conexión y vuelve a intentar. No se guarda dos veces.',
            btn1:     true,
            btn1Text: 'Entendido'
        });

        return false;
    }

    /*  Borrador sin importe: «¿Cómo se guarda?» (la pregunta es de la captura).
        Cotización se guarda sin dinero; Pendiente, sin anticipo y con todo el
        saldo por cobrar. Un pedido que ya no es cotización no pregunta: 'save'
        solo guarda los cambios. Todas guardan y cierran la ventana y la captura.
        Cerrada sin elegir, regresa al importe. block = por qué no se cobra;
        entonces solo queda Cotización. */
    async askDraft(block) {
        if (this.asking) return;

        const draft = this.draft;

        this.asking = true;

        const how = await draft.ask(block);

        this.asking = false;

        if (!['quote', 'pending', 'save'].includes(how)) return this.focusField(this.active);
        if (this.busy || this.draft !== draft) return;

        this.setBusy(true);

        if (!(await this.saveDraft(draft, how))) return;

        this.closeQuiet('modalOrderPay', this.modal.close);
        this.busy = false;
        this.afterChange();

        const done = how === 'save' ? 'actualizado' : `guardado como ${how === 'pending' ? 'pendiente' : 'cotización'}`;

        this.notice({ icon: 'success', title: `${this.noun()} ${this.prefix()}${this.o.folio} ${done}`, timer: 1600 });
    }

    // «Sí, registrar»: el candado (busy) y el token impiden un segundo cobro con doble clic o doble Enter.
    async commit() {
        if (this.busy || !this.confirmCalc) return;

        const c          = this.confirmCalc;
        const fromDetail = this.fromDetail;
        const deliver    = this.thenDeliver;
        const cross      = this.isCross();
        const draft      = this.draft;
        const created    = !!draft;
        const edited     = !!(draft && draft.edit);

        this.setBusy(true);
        $('#paConfirmYes').prop('disabled', true).find('[data-label]').text(draft ? 'Guardando…' : 'Registrando…');

        // Borrador (nuevo o editado): primero se guarda; si no se guardó, no se cobra.
        if (draft && !(await this.saveDraft(draft))) return;

        const id = this.o.id;

        // replace: cambia el que ya tenía el pedido (el Dueño, «Editar descuento»).
        const mode     = c.d.mode || this.discMode;
        const discount = c.d.amount > 0
            ? JSON.stringify({
                reason_id: c.d.reason.id,
                percent:   mode === 'percent' ? c.d.value : '',
                amount:    mode === 'amount' ? c.d.value : '',
                note:      '',
                auth:      c.d.auth || '',
                replace:   c.d.replace ? 1 : ''
            })
            : '';

        const data = await useFetch({
            url:  this._link,
            data: {
                opc:        'payOrder',
                id:         id,
                token:      this.token,
                // Cada pago con la cuenta a donde entra (tarjeta y transferencia; el servidor la exige si la forma tiene cuentas).
                payments:   c.payments.length ? JSON.stringify(c.payments.map((p) => ({ ...p, account_id: this.dest[p.method_id] || '' }))) : '',
                discount:   discount,
                note:       c.note || '',
                pay_branch: this.cobro
            }
        });

        // Sin turno: en la sesión se ofrece abrirlo; en otra sucursal solo se avisa y se vuelve a abrir.
        if (data && data.status == 423) {
            const reopen = () => this.open(id, fromDetail, { deliver: deliver });
            const home   = this.cobroBranch().session;

            this.closeQuiet('modalOrderPay', this.modal.close);
            this.busy = false;

            if (created) this.afterChange();

            if (home) return orderTurn.locked(data, reopen);

            await this.notice({ icon: 'warning', title: data.title || 'Sin turno abierto', text: data.message || '', btn1: true, btn1Text: 'Entendido' });

            return reopen();
        }

        // Pedido recién guardado y el cobro no entró: queda sin ese pago y se abren sus pagos.
        if (created && (!data || data.status != 200)) {
            this.closeQuiet('modalOrderPay', this.modal.close);
            this.busy = false;
            this.afterChange();

            await this.notice({
                icon:     'warning',
                title:    edited ? `Cambios de P${id} guardados sin el pago` : `Pedido P${id} guardado sin anticipo`,
                text:     `${(data && data.message) || 'No se confirmó el cobro.'} ${edited ? 'Revisa sus pagos y registra el pago si falta.' : 'Quedó como cotización: revisa sus pagos y registra el anticipo si falta.'}`,
                btn1:     true,
                btn1Text: 'Entendido'
            });

            return this.open(id);
        }

        if (!data || data.status != 200) {
            this.setBusy(false);
            this.confirmCalc = null;
            $('#paConfirm').remove();

            this.notice({
                icon:     data && data.status && data.status < 500 ? 'warning' : 'error',
                title:    'No se registró el cobro',
                text:     (data && data.message) || 'Revisa la conexión y vuelve a intentar. No se cobra dos veces.',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        this.token = ordToken();
        this.closeQuiet('modalOrderPay', this.modal.close);
        this.busy = false;
        this.afterChange();

        const owes = Number(data.balance) > 0.005;

        // «Cobrar y entregar» solo entrega si el cobro dejó el saldo en cero.
        const handOver = this.thenDeliver && !owes;

        if (this.toastOnPay()) {
            await this.paidToast(data, owes, created, edited);
        } else {
            const print   = orders.can('print');
            const change  = Number(data.change) > 0.005
                ? `<p class="text-[12px] font-semibold uppercase tracking-wide mb-0">Cambio</p><p class="text-[32px] font-bold text-emerald-600 leading-tight mb-2">${money(data.change)}</p>`
                : '';
            const left    = owes ? `Saldo pendiente: <b>${money(data.balance)}</b>` : `<b>${this.paidShort()}</b>`;
            const pending = this.thenDeliver && owes ? '<p class="text-[12.5px] mt-1 mb-0" style="color:rgb(var(--brand-600))">No se entrega todavía: falta cobrar el saldo.</p>' : '';

            const answer = await this.notice({
                icon:     'success',
                title:    data.message,
                html:     `${change}<p class="text-[14px] mb-0">${left}</p>${pending}`,
                btn1:     print,
                btn1Text: 'Imprimir ticket',
                btn2:     true,
                btn2Text: handOver ? 'Entregar pedido' : 'Listo'
            });

            if (answer && answer.isConfirmed) await orderDetail.print(this.o.id);
        }

        // La ventana de la entrega es la confirmación (sin contraseña).
        if (handOver) return orderDetail.deliver(this.o.id, { fromDetail: this.fromDetail });

        if (!owes && this.asksDeliver()) return this.askDeliver();

        this.back();
    }

    // Pedidos avisa el cobro con el aviso negro (paidToast). Vendido (SalePayments) sigue con su ventana.
    toastOnPay() {
        return true;
    }

    /*  Pedidos, como Ventas: el ticket sale a imprimir sin preguntar y el cobro
        se avisa con el aviso negro de Configuración (ordToast), que se va solo.
        Con cambio se queda más tiempo: el cambio va en negritas. */
    async paidToast(data, owes, created, edited) {
        if (orders.can('print')) await orderDetail.print(this.o.id);

        const change = Number(data.change) > 0.005;
        const saved  = created ? `${edited ? 'Cambios guardados' : 'Pedido guardado'} · ` : '';
        const left   = owes ? `Saldo <b>${money(data.balance)}</b>.` : `<b>${esc(this.paidShort())}</b>`;
        const give   = change ? ` Cambio <b>${money(data.change)}</b>.` : '';
        const wait   = this.thenDeliver && owes ? ' No se entrega todavía: falta el saldo.' : '';

        ordToast(`${saved}${esc(data.message)} ${left}${give}${wait}`, change ? 6000 : 3500);
    }

    /*  El cobro liquidó el pedido: pregunta si ya se entregó. «Sí» lo entrega
        sin otra ventana (esta pregunta es la confirmación); «Todavía no» lo deja
        pagado y por entregar. */
    async askDeliver() {
        const id     = this.o.id;
        const answer = await this.notice({
            icon:     'question',
            title:    '¿Marcar como entregado?',
            text:     `${this.noun()} ${this.prefix()}${this.o.folio || id} quedó liquidado. ¿Ya se le entregó al cliente?`,
            btn1Text: 'Sí, entregado',
            btn2Text: 'Todavía no',
            okBg:     'sale-notice-done'
        });

        if (answer && answer.isConfirmed) return orderDetail.deliverNow(id, () => this.back());

        this.back();
    }

    // -- Autorizar el descuento (Cortesía) --

    /*  Sobre la ventana de pagos, como «¿Quitar pago?»: quién autoriza (el
        Dueño o un Supervisor de la sucursal; quien cobra sale elegido si
        autoriza) y su contraseña. El ctrl la revisa (authorizeDiscount) y da un
        pase para ese motivo y hasta ese monto, que viaja con el cobro. */
    openAuth(c) {
        if (this.authCalc || this.confirmCalc || this.delPay || this.busy) return;

        const d      = c.d;
        const people = this.authorizers;

        if (!people.length) return this.warn(`No hay un Dueño o Supervisor con contraseña en esta sucursal: nadie puede autorizar «${d.reason.name}».`);

        const me   = people.find((p) => Number(p.id) === this.userId);
        const pick = me ? me.id : (people.length === 1 ? people[0].id : '');
        const opts = people.map((p) => `<option value="${esc(p.id)}"${Number(p.id) === Number(pick) ? ' selected' : ''}>${esc(p.name)}</option>`).join('');

        this.authCalc = c;

        $('#paWin').append(''
            + '<div class="pa-confirm" id="paAuth" role="alertdialog" aria-modal="true" aria-labelledby="paAuthTitle">'
            +   '<div class="pa-confirm-card">'
            +     `<div class="pa-confirm-head"><div class="pa-head-ico">${this.ico('lock')}</div><h3 id="paAuthTitle">Autorizar descuento</h3>`
            +       `<p>«${esc(d.reason.name)}» de <b>${money(d.amount)}</b> lo autoriza un Dueño o Supervisor con su contraseña.</p></div>`
            +     '<div class="pa-field pa-del-field">'
            +       this.label('Quién autoriza')
            +       `<select id="paAuthUser" class="pa-input" aria-label="Quién autoriza"><option value="">— Elige —</option>${opts}</select>`
            +     '</div>'
            +     '<div class="pa-field pa-del-field">'
            +       this.label('Su contraseña')
            +       '<input type="password" id="paAuthKey" class="pa-input" placeholder="••••••••" autocomplete="one-time-code" spellcheck="false" aria-label="Contraseña">'
            +       '<p class="pa-del-msg" id="paAuthMsg" hidden></p>'
            +     '</div>'
            +     '<div class="pa-confirm-foot">'
            +       '<button type="button" class="pa-btn" data-act="auth-no">Cancelar</button>'
            +       '<button type="button" class="pa-btn is-primary" id="paAuthYes" data-act="auth-yes">Autorizar</button>'
            +     '</div>'
            +   '</div>'
            + '</div>');

        this.icons();

        $(pick ? '#paAuthKey' : '#paAuthUser').trigger('focus');
    }

    closeAuth() {
        if (this.busy) return;

        this.authCalc = null;
        $('#paAuth').remove();

        this.focusField(this.active);
    }

    // El aviso bajo la contraseña y el campo que falta, marcado.
    authMissing(text, field) {
        $('#paAuthMsg').text(text).prop('hidden', false);
        $(field).addClass('is-bad').trigger('focus');
    }

    async authorize() {
        if (this.busy || !this.authCalc) return;

        const d    = this.authCalc.d;
        const user = String($('#paAuthUser').val() || '');
        const key  = String($('#paAuthKey').val() || '');

        if (!user) return this.authMissing('Elige quién autoriza.', '#paAuthUser');
        if (!key)  return this.authMissing('Escribe la contraseña de quien autoriza.', '#paAuthKey');

        this.setBusy(true);
        $('#paAuthYes').prop('disabled', true);

        const data = await useFetch({
            url:  this._link,
            data: { opc: 'authorizeDiscount', reason_id: d.reason.id, amount: d.amount.toFixed(2), user_id: user, key: key }
        });

        this.setBusy(false);
        $('#paAuthYes').prop('disabled', false);

        if (!document.getElementById('paAuth')) return;

        if (!data || data.status != 200 || !data.auth) {
            const text = (data && data.message) || 'No se pudo revisar la contraseña. Revisa la conexión e intenta de nuevo.';

            if (data && data.field === 'user') return this.authMissing(text, '#paAuthUser');

            $('#paAuthKey').val('');
            return this.authMissing(text, '#paAuthKey');
        }

        this.discAuth = data.auth;
        this.authCalc = null;
        $('#paAuth').remove();

        this.paintCalc();
        this.save();
    }

    // -- Quitar un pago (en la ventana) --

    openDel(id) {
        if (this.delPay || this.confirmCalc || this.busy) return;

        const p = this.payments.find((x) => Number(x.id) === Number(id));

        if (!p) return;

        this.delPay = p;

        $('#paWin').append(this.delHtml(p));
        this.icons();

        (document.getElementById('paDelKey') || document.getElementById('paDelReason')).focus();
    }

    closeDel() {
        if (this.busy) return;

        this.delPay = null;
        $('#paDel').remove();
    }

    // Marca el campo que falta y lo enfoca.
    delMissing(field, msg) {
        $(`#${msg}`).prop('hidden', false);
        $(`#${field}`).addClass('is-bad').trigger('focus');
    }

    // Sin motivo no se quita (el ctrl lo exige y lo deja en la bitácora); liquidado, tampoco sin contraseña.
    async removePay() {
        if (this.busy || !this.delPay) return;

        const p      = this.delPay;
        const keyEl  = document.getElementById('paDelKey');
        const reason = String($('#paDelReason').val() || '').trim();

        if (keyEl && !keyEl.value) return this.delMissing('paDelKey', 'paDelKeyMsg');
        if (!reason)               return this.delMissing('paDelReason', 'paDelMsg');

        const id         = this.o.id;
        const fromDetail = this.fromDetail;
        const deliver    = this.thenDeliver;

        this.setBusy(true);
        $('#paDelYes').prop('disabled', true);

        // notify: el de otra sucursal, con «Avisar por WhatsApp» marcado.
        const notify = $('#paDelNotify').is(':checked') ? 1 : 0;

        const data = await useFetch({
            url:  this._link,
            data: { opc: 'deletePayment', id: id, payment_id: Number(p.id), reason: reason, key: keyEl ? keyEl.value : '', notify: notify }
        });

        this.setBusy(false);
        $('#paDelYes').prop('disabled', false);

        // El ctrl pide (o rechaza) la contraseña: el campo aparece o se marca.
        if (data && data.key) {
            if (!document.getElementById('paDelKey')) $('#paDelReasonField').before(this.delKeyHtml());

            $('#paDelKeyMsg').text(data.message || 'Escribe tu contraseña.').prop('hidden', false);
            $('#paDelKey').addClass('is-bad').val('').trigger('focus');
            return;
        }

        if (!data || data.status != 200) {
            this.notice({
                icon:     data && data.status == 409 ? 'warning' : 'error',
                title:    'No se quitó el pago',
                text:     (data && data.message) || 'Revisa la conexión y vuelve a intentar.',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        this.delPay = null;
        this.closeQuiet('modalOrderPay', this.modal.close);
        this.afterChange();
        this.open(id, fromDetail, { tab: 'history', deliver: deliver });

        this.notice({ icon: 'success', title: data.message, timer: 1800 });
    }

    // -- Quitar un pago (desde el detalle) --

    removePayment(orderId, paymentId) {
        $('#modalOrderDetails .cs-modal-x').trigger('click');

        const d        = typeof orderDetail !== 'undefined' ? orderDetail.last : null;
        const same     = !!(d && d.order && Number(d.order.id) === Number(orderId));
        const p        = same ? (d.payments || []).find((x) => Number(x.id) === Number(paymentId)) : null;
        const settled  = same && Number(d.order.total) > 0 && ordRound(Number(d.order.total) - Number(d.order.paid)) <= 0.005;
        const key      = settled && this.keyOnSettled();
        const back     = () => orderDetail.show(orderId);
        const subtitle = `${this.noun()} ${this.prefix()}${(same && d.order.folio) || orderId}${p ? ' · ' + p.method + ' ' + money(p.amount) : ''}`;
        const json     = [];

        if (key) json.push({ id: 'pd_key', lbl: 'Contraseña', class: 'w-full' });

        json.push({ id: 'pd_reason', lbl: 'Motivo', tipo: 'textarea', required: true, maxlength: 200, rows: 3, ph: 'Ej. Se registró dos veces', class: 'w-full' });

        // El que cobró otra sucursal: de dónde es y la casilla para avisarle (delForeignHtml).
        if (p && Number(p.foreign) === 1) {
            json.push({
                id:    'pd_foreign',
                tipo:  'html',
                class: 'w-full',
                html:  `<p class="text-xs text-gray-500 mb-2">Lo cobró <b>${esc(p.branch || 'otra sucursal')}</b>${p.received_by ? ` por <b>${esc(p.received_by)}</b>` : ''}.${p.turn_status === 'closed' ? ` Su turno ${esc(p.turn_folio || '')} ya cerró: su corte se recalcula en Cortes.` : ''}</p>`
                     + `<label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer"><input type="checkbox" id="pd_notify" checked> Avisar por WhatsApp a ${esc(p.branch || 'esa sucursal')} que se quitó este pago</label>`
            });
        }

        this.csModal({
            id:         'modalOrderPayDelete',
            title:      'Quitar pago',
            subtitle:   subtitle,
            lucideIcon: 'trash-2',
            width:      'max-w-lg',
            saveText:   'Quitar pago',
            cancelText: 'Volver',
            info:       'El pago queda en la bitácora como quitado.',
            json:       json,
            onSave:     (values, close) => this.saveRemove(orderId, paymentId, values, close, back)
        });

        if (key) $('#pd_key').attr('type', 'password').attr('autocomplete', 'off');

        this.onDismiss('modalOrderPayDelete', back);

        $(key ? '#pd_key' : '#pd_reason').trigger('focus');
    }

    async saveRemove(orderId, paymentId, values, close, back) {
        if (this.saving) return;

        const reason = String(values.pd_reason || '').trim();

        if (!reason) return this.warn('Escribe por qué se quita el pago.');

        this.saving = true;

        const button = $('#modalOrderPayDelete .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({
            url:  this._link,
            data: { opc: 'deletePayment', id: orderId, payment_id: paymentId, reason: reason, key: String($('#pd_key').val() || ''), notify: $('#pd_notify').is(':checked') ? 1 : 0 }
        });

        this.saving = false;
        button.prop('disabled', false);

        // El pedido quedó liquidado después de abrir el detalle: el ctrl pide la contraseña.
        if (data && data.key) {
            if (!$('#pd_key').length) {
                $('#pd_reason').closest('div').before(
                    '<div class="w-full px-2 mt-[12px]"><label for="pd_key" class="block text-xs font-semibold text-gray-500 mb-1.5">Contraseña</label><input id="pd_key" type="password" autocomplete="off" class="w-full text-sm text-gray-800 bg-[#fff] border-[1px] border-gray-300 rounded-lg px-[12px] py-2 focus:outline-none focus:border-blue-600 focus:ring-2 focus:ring-blue-600/15"><p id="pd_key_msg" class="text-xs text-rose-600 mt-1 mb-0"></p></div>'
                );
            }

            $('#pd_key_msg').text(data.message || '');
            $('#pd_key').trigger('focus');
            return;
        }

        if (!data || data.status != 200) {
            alert({
                icon:     data && data.status == 409 ? 'warning' : 'error',
                title:    'No se quitó el pago',
                text:     (data && data.message) || 'Revisa la conexión y vuelve a intentar.',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        this.closeQuiet('modalOrderPayDelete', close);
        this.afterChange();

        (back || (() => orderDetail.show(orderId)))();

        alert({ icon: 'success', title: data.message, timer: 1800 });
    }

    // -- Cambiar la forma de un pago (desde el detalle) --

    /*  alpha › editPaymentMethod: Dueño o Supervisor, mientras el turno de ese
        pago siga abierto. Las formas son las de la sucursal que lo cobró
        (payOptions › branches); el importe no cambia. */
    async changeMethod(orderId, paymentId) {
        const d    = typeof orderDetail !== 'undefined' ? orderDetail.last : null;
        const same = !!(d && d.order && Number(d.order.id) === Number(orderId));
        const p    = same ? (d.payments || []).find((x) => Number(x.id) === Number(paymentId)) : null;

        if (!p) return;

        const data = await useFetch({ url: this._link, data: { opc: 'payOptions', id: orderId } });

        if (!data || data.status != 200) return this.fail(data, 'No se abrió el cambio de forma de pago');

        const branch  = (data.branches || []).find((b) => Number(b.id) === Number(p.branch_id));
        const methods = ((branch && branch.methods) || data.methods || []).map((m) => ({ id: Number(m.id), valor: m.name }));

        if (!methods.length) return this.warn('La sucursal que cobró este pago no tiene formas de pago activas.');

        $('#modalOrderDetails .cs-modal-x').trigger('click');

        const back = () => orderDetail.show(orderId);

        this.csModal({
            id:         'modalOrderPayMethod',
            title:      'Cambiar forma de pago',
            subtitle:   `${this.noun()} ${this.prefix()}${d.order.folio || orderId} ·${p.method || 'Sin método'} ${money(p.amount)}`,
            lucideIcon: 'arrow-left-right',
            width:      'max-w-lg',
            saveText:   'Guardar',
            cancelText: 'Volver',
            info:       'El importe no cambia. Solo se puede mientras el turno de ese pago siga abierto. Pide tu contraseña y queda en la bitácora.',
            json: [
                { id: 'pm_method', lbl: 'Forma de pago', tipo: 'select', empty: false, class: 'w-full', value: Number(p.method_id) || methods[0].id, data: methods },
                // 17/12/2026: siempre con la contraseña de quien lo cambia (Dueño, Supervisor o Cajero).
                { id: 'pm_key', lbl: 'Tu contraseña', class: 'w-full' }
            ],
            onSave: (values, close) => this.saveMethod(orderId, paymentId, close, back)
        });

        $('#pm_key').attr({ type: 'password', autocomplete: 'off', placeholder: '••••••••' })
            .after('<p id="pm_key_msg" class="text-xs text-rose-600 mt-1 mb-0"></p>')
            .on('keydown', (e) => {
                if (e.key !== 'Enter') return;

                e.preventDefault();
                $('#modalOrderPayMethod .cs-modal-save').trigger('click');
            });

        this.onDismiss('modalOrderPayMethod', back);

        $('#pm_key').trigger('focus');
    }

    async saveMethod(orderId, paymentId, close, back) {
        if (this.saving) return;

        const methodId = Number($('#pm_method').val()) || 0;
        const key      = String($('#pm_key').val() || '');

        if (!methodId) return this.warn('Elige la forma de pago.');

        if (!key) {
            $('#pm_key_msg').text('Escribe tu contraseña para cambiar la forma de pago.');
            return $('#pm_key').trigger('focus');
        }

        this.saving = true;

        const button = $('#modalOrderPayMethod .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({ url: this._link, data: { opc: 'changePaymentMethod', id: orderId, payment_id: paymentId, method_id: methodId, key: key } });

        this.saving = false;
        button.prop('disabled', false);

        // La contraseña falta o no es: se queda la ventana y se marca el campo.
        if (data && data.key) {
            $('#pm_key_msg').text(data.message || '');
            $('#pm_key').val('').trigger('focus');
            return;
        }

        if (!data || data.status != 200) {
            alert({
                icon:     data && [403, 404, 409, 422].includes(Number(data.status)) ? 'warning' : 'error',
                title:    'No se cambió la forma de pago',
                text:     (data && data.message) || 'Revisa la conexión y vuelve a intentar.',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        this.closeQuiet('modalOrderPayMethod', close);
        this.afterChange();

        back();

        alert({ icon: data.unchanged ? 'info' : 'success', title: data.message, timer: 1800 });
    }

    // -- Eventos --

    bind() {
        const modal = $('#modalOrderPay');

        // :disabled también cubre los botones dentro de un fieldset apagado.
        modal.on('click', '#paWin [data-act]', (e) => {
            const el = e.currentTarget;

            if (!el.matches(':disabled')) this.act(el.dataset.act, el);
        });

        // El teclado no le quita el foco al campo.
        modal.on('mousedown', 'button.pa-key', (e) => e.preventDefault());

        modal.on('input', '#paWin input, #paWin textarea', (e) => {
            const el = e.target;

            if (el.id === 'paDelReason' || el.id === 'paDelKey') {
                $(el.id === 'paDelKey' ? '#paDelKeyMsg' : '#paDelMsg').prop('hidden', true);
                el.classList.remove('is-bad');
                return;
            }

            if (el.id === 'paAuthKey') {
                $('#paAuthMsg').prop('hidden', true);
                $('#paAuth .pa-input').removeClass('is-bad');
                return;
            }

            if (el.id === 'paNote' || !el.closest('#paPayForm')) return;

            if (el.dataset.field) {
                this.clean(el);
                this.typed(el);
            } else {
                this.paintCalc();
            }
        });

        // «Aplicar descuento»: cada tecla repinta el resumen. Cortesía es regalar: al elegirla queda en 100 % (se puede cambiar).
        modal.on('input', '#paDwValue', () => this.paintDiscWin());

        modal.on('change', '#paDwReason', () => {
            const reason = this.reasons.find((r) => String(r.id) === String($('#paDwReason').val()));

            if (this.discWin && reason && String(reason.code).toUpperCase() === 'CORTESIA') {
                this.discWin.mode = 'percent';
                $('#paDwValue').val('100');
            }

            this.paintDiscWin();
            $('#paDwValue').trigger('focus').trigger('select');
        });

        modal.on('change', '#paAuthUser', () => {
            $('#paAuthMsg').prop('hidden', true);
            $('#paAuth .pa-input').removeClass('is-bad');
        });

        modal.on('change', '#paCobro', (e) => this.pickBranch(Number(e.target.value)));

        modal.on('focusin', '#paPayForm input[data-field]', (e) => {
            this.active = String(e.currentTarget.dataset.field);
            this.fresh  = true;
            this.paintActive();
        });

        // «Nueva cuenta»: los dígitos solo números y, al escribir, se quita el aviso.
        modal.on('input change', '#paAcct .pa-input', (e) => {
            if (e.target.id === 'paAcctDigits') e.target.value = e.target.value.replace(/\D/g, '').slice(0, 4);

            e.target.classList.remove('is-bad');
            $('#paAcctMsg').prop('hidden', true);
        });

        modal.on('change', '#paAcctMethods input', () => $('#paAcctMsg').prop('hidden', true));
    }

    act(name, el) {
        const value = el.dataset.value;

        switch (name) {
            case 'close':
                if (!this.busy) $('#modalOrderPay .cs-modal-x').trigger('click');
                break;

            case 'view':
                if (this.view === value) return;
                this.view = value === 'history' ? 'history' : 'pay';
                this.resetForm();
                this.render();
                break;

            case 'rest':        this.takeRest(Number(el.dataset.id)); break;
            case 'key':         this.press(el.dataset.key); break;
            case 'disc':        this.openDiscWin(false); break;
            case 'disc-edit':   this.openDiscWin(true); break;
            case 'disc-change': this.openDiscWin(!!(this.disc && this.disc.replace)); break;
            case 'disc-clear':  this.clearDisc(); break;
            case 'dw-no':       this.closeDiscWin(); break;
            case 'dw-yes':      this.applyDiscWin(); break;

            case 'dw-mode':
                if (!this.discWin || this.discWin.mode === value) break;
                this.discWin.mode = value === 'amount' ? 'amount' : 'percent';
                this.paintDiscWin();
                $('#paDwValue').trigger('focus').trigger('select');
                break;
            case 'save':        this.save(); break;
            case 'confirm-no':  this.closeConfirm(); break;
            case 'confirm-yes': this.commit(); break;
            case 'del':         this.openDel(el.dataset.id); break;
            case 'del-no':      this.closeDel(); break;
            case 'del-yes':     this.removePay(); break;
            case 'auth-no':     this.closeAuth(); break;
            case 'auth-yes':    this.authorize(); break;
            case 'cobro-here':  this.pickBranch(this.sessionBranch().id); break;
            case 'dest':        this.pickDest(Number(el.dataset.id)); break;
            case 'acct-new':    this.openAccount(); break;
            case 'acct-no':     this.closeAccount(); break;
            case 'acct-yes':    this.saveAccount(); break;

            case 'go':
                if (this.lockState() === 'block' && this.blockView().go === 'Editar pedido') this.goEdit();
                else this.goTurn();
                break;
        }
    }

    /*  En captura (antes que csModal): con la confirmación o el quitar pago
        abiertos, Esc y Enter son de ellos y no llegan al Escape de csModal. Un
        Esc libre sí le llega y cierra la ventana. Con un aviso (Swal) encima,
        Esc cierra solo el aviso. */
    bindKeys() {
        this.unbindKeys();

        this.keyHandler = (e) => {
            if (!document.getElementById('paWin')) return this.unbindKeys();

            const stop = () => {
                e.stopPropagation();
                e.preventDefault();
            };

            if (window.Swal && Swal.isVisible()) {
                if (e.key === 'Escape') {
                    stop();
                    Swal.close();
                }
                return;
            }

            // Un alertBox encima (las preguntas y, en Ventas, todos los avisos) atiende sus propias teclas.
            if (document.querySelector('[data-ab-backdrop]')) return;

            if (this.busy) {
                if (['Escape', 'Enter', 'F2'].includes(e.key)) stop();
                return;
            }

            // Quitar un pago: Esc cancela; Enter quita (Shift+Enter hace otra línea en el motivo).
            if (this.delPay) {
                if (e.key === 'Escape') {
                    stop();
                    this.closeDel();
                } else if (e.key === 'Enter' && !e.shiftKey) {
                    stop();
                    this.removePay();
                }
                return;
            }

            // «Aplicar descuento»: Esc cierra; Enter aplica (en el motivo, Enter es de la lista).
            if (this.discWin) {
                if (e.key === 'Escape') {
                    stop();
                    this.closeDiscWin();
                } else if (e.key === 'Enter' && !(e.target && e.target.matches && e.target.matches('select'))) {
                    stop();
                    this.applyDiscWin();
                } else if (e.key === 'F2' || e.key === 'F4') {
                    stop();
                }
                return;
            }

            // Autorizar el descuento: Esc cancela; Enter autoriza.
            if (this.authCalc) {
                if (e.key === 'Escape') {
                    stop();
                    this.closeAuth();
                } else if (e.key === 'Enter') {
                    stop();
                    this.authorize();
                }
                return;
            }

            // Con la confirmación abierta solo cuentan Esc (cancelar) y Enter / F2 (registrar).
            if (this.confirmCalc) {
                if (e.key === 'Escape') {
                    stop();
                    this.closeConfirm();
                } else if (e.key === 'Enter' || e.key === 'F2') {
                    stop();
                    this.commit();
                }
                return;
            }

            // Las teclas de captura rápida (quickKey): ↑ / ↓, Ctrl + Enter y las de «Nueva cuenta».
            if (this.quickKey(e)) return stop();

            if (e.key === 'F2') {
                stop();
                this.save();
            } else if (e.key === 'F4') {
                stop();
                this.toggleDisc();
            } else if (e.key === 'Enter' && e.target && e.target.matches && e.target.matches('#paPayForm input')) {
                stop();
                this.save();
            }
        };

        document.addEventListener('keydown', this.keyHandler, true);
    }

    /*  Las teclas de Ventas (bindKeys pregunta aquí antes de Enter, F2 y F4;
        con la confirmación o un aviso abiertos no llega). true = ya se usó.
        ↑ / ↓ suben o bajan de fila: formas y «Recibe en efectivo».
        Ctrl + Enter cobra sin la pregunta (quickCharge). En una lista las
        flechas siguen siendo de ella. */
    quickKey(e) {
        const t = e.target;

        // «Nueva cuenta» abierta: Esc la cierra y Enter la guarda; F2 y F4 no llegan al cobro.
        if (this.acctOpen) {
            if (e.key === 'Escape') {
                this.closeAccount();
            } else if (e.key === 'Enter') {
                if (!e.repeat) this.saveAccount();
            } else if (e.key !== 'F2' && e.key !== 'F4') {
                return false;
            }

            return true;
        }

        // Ctrl + Enter: cobro rápido, sin «¿Registrar pago?» (quickCharge).
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && !e.altKey && !e.shiftKey) {
            if (!e.repeat) this.quickCharge();
            return true;
        }

        if (e.ctrlKey || e.metaKey || e.altKey || !document.getElementById('paPayForm') || this.lockState() !== '') return false;
        if (t && t.matches && t.matches('select, textarea')) return false;
        if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return false;
        if (!t || !t.matches || !t.matches('#paPayForm input[data-field]')) return false;

        this.stepField(e.key === 'ArrowDown' ? 1 : -1);
        return true;
    }

    // La fila de arriba o de abajo, sin dar la vuelta.
    stepField(dir) {
        const list = this.visibleFields();

        if (!list.length) return;

        const at = list.indexOf(String(this.active));

        this.focusField(list[Math.min(list.length - 1, Math.max(0, at + dir))]);
    }

    /*  Ctrl + Enter: cobra sin la confirmación. Sin montos escritos (ni forma de
        saldo en Ventas), cobra todo en efectivo exacto (Efectivo cubre lo que
        falta, como al tocar su nombre). Si algo falta o no cuadra, avisa como
        «Cobrar». Un pedido nuevo o editado se guarda al cobrar (commit). */
    quickCharge() {
        if (this.delPay || this.busy || !document.getElementById('paPayForm')) return;

        const lock = this.lockState();

        if (lock) return this.warn(this.lockText(lock));

        const home = Number(this.homeId());

        if (!this.balanceMode && !this.calc().payments.length && home) this.takeRest(home);

        const c   = this.calc();
        const why = this.problem(c);

        if (why) return this.warn(why);

        c.note = String($('#paNote').val() || '').trim();

        this.confirmCalc = c;
        this.commit();
    }

    unbindKeys() {
        if (!this.keyHandler) return;

        document.removeEventListener('keydown', this.keyHandler, true);
        this.keyHandler = null;
    }

    // La página se recarga al cambiar de sucursal; si la ventana sigue abierta, se cierra sin volver al detalle.
    onBranchChange() {
        if (this.isOpen && this.modal && $('#paWin').length) this.closeQuiet('modalOrderPay', this.modal.close);
    }

    // -- Complements --

    methodOf(id) {
        return this.payMethods().find((m) => m.id === Number(id)) || null;
    }

    methodIcon(m) {
        if (!m) return 'wallet';
        if (m.cash) return 'banknote';

        const name = `${m.code || ''} ${m.name || ''}`.toLowerCase();

        if (/tarj|card|cr[eé]d|d[eé]b/.test(name)) return 'credit-card';
        if (/transf|spei/.test(name))             return 'arrow-left-right';

        return 'wallet';
    }

    methodHint(m) {
        const hints = { 'banknote': 'Pago en efectivo', 'credit-card': 'Débito o crédito', 'arrow-left-right': 'Depósito o SPEI' };
        const icon  = this.methodIcon(m);
        const name  = String((m && m.name) || '').toLowerCase();

        // Con Tarjeta de Débito y de Crédito en la lista, «Débito o crédito» sale en las dos y confunde.
        if (icon === 'credit-card' && /d[eé]b/.test(name))  return 'Pago con débito';
        if (icon === 'credit-card' && /cr[eé]d/.test(name)) return 'Pago con crédito';

        return hints[icon] || 'Otro método';
    }

    methodColor(icon) {
        const colors = { 'banknote': '#16A34A', 'credit-card': '#2563EB', 'arrow-left-right': '#7C3AED', 'wallet': '#0891B2' };

        return colors[icon] || colors.wallet;
    }

    // ordAmount es estricto: aquí también pasan «5.», «.5», «$1,200».
    num(raw) {
        let s = String(raw == null ? '' : raw).replace(/[$,\s]/g, '');

        if (/^\d+\.$/.test(s)) s = s.slice(0, -1);
        if (/^\.\d+$/.test(s)) s = '0' + s;

        return ordAmount(s);
    }

    dateOf(v) {
        const s = String(v || '');

        return !s || /^0000/.test(s) ? '' : ordDate(s);
    }

    ico(name) {
        return `<i data-lucide="${name}"></i>`;
    }

    icons() {
        if (window.lucide) lucide.createIcons();
    }

    /*  csModal no avisa cuando lo cierran a mano (X, Volver, fondo o Escape).
        Su Escape se enlazó antes que este, así que al llegar aquí el modal ya
        no está en el DOM si se cerró. */
    onDismiss(id, fn) {
        const ns   = `keydown.${id}`;
        const done = () => {
            $(document).off(ns);
            fn();
        };

        $(`#${id}`).on('click', '.cs-modal-x, .cs-modal-cancel, .cs-modal-bg', done);

        $(document).off(ns).on(ns, (e) => {
            if (e.key === 'Escape' && !$(`#${id}`).length) done();
        });
    }

    // Cierra sin el «volver» de onDismiss. Otras ventanas (entregar, cancelar venta…) también la usan.
    closeQuiet(id, close) {
        if (id === 'modalOrderPay') {
            this.isOpen = false;
            this.unbindKeys();
            $('#modalOrderPay').removeClass('is-busy');
        }

        $(document).off(`keydown.${id}`);
        close();
    }

    warn(text) {
        this.notice({ icon: 'warning', title: 'Revisa el cobro', text: text, btn1: true, btn1Text: 'Entendido' });
    }

    // Los avisos de la ventana con el alertBox del framework, como en Ventas (SaleNotice).
    notice(options) {
        if (!this.paNotice) this.paNotice = new SaleNotice(this._link, 'root');

        return this.paNotice.show(options);
    }
}

// -- SaleNotice --

/*  Los avisos de Ventas con el alertBox del framework, no con SweetAlert. Vive
    aquí porque la ventana de pagos (OrderPay) los usa en Pedidos y en Ventas.
    alert() es global (complementos.js) y también lo llaman las piezas que
    Ventas hereda (cobro, turno, cierre del día, clientes): ventas.js lo
    cambia solo en esa página; en Pedidos solo la ventana de pagos los usa (notice).
    show() recibe las opciones de alert() y responde como SweetAlert
    ({ isConfirmed, isDismissed }): quien espera la respuesta no cambia.
    btn1 = el botón principal, btn2 = el de cancelar; con solo btn2, ese es el
    único y cuenta como cancelar. btn3 (con btn2) = un tercero que responde
    isDenied, como el deny de SweetAlert. Sin botones se cierra solo (timer).
    Esc = cancelar (o el único botón); Enter = el botón con el foco. */
let saleNoticeSeq = 0;   // los ids de los avisos, de todas las instancias: dos no repiten id

class SaleNotice extends Templates {

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'SaleNotice';
        this.types        = { success: 'success', error: 'error', warning: 'warning', info: 'message', question: 'confirm' };
    }

    show(options) {
        const o = options !== null && typeof options === 'object'
            ? options
            : { icon: 'info', title: String(options == null ? '' : options), btn1: true };

        const ask    = o.icon === 'question';
        const ok     = ask || !!o.btn1;
        const cancel = ask || !!o.btn2;
        const deny   = !!o.btn3 && cancel;
        const html   = String(o.html || '');
        const inline = html !== '' && !!o.htmlInline;   // el texto con marcas (p. ej. día y sucursal): va en el renglón del detalle
        const id     = `saleNotice${++saleNoticeSeq}`;

        return new Promise((resolve) => {
            let done   = false;
            let denied = false;

            const finish = (confirmed) => {
                if (done) return;

                done = true;
                document.removeEventListener('keydown', onKey, true);
                resolve({ isConfirmed: confirmed && !denied, isDenied: denied, isDismissed: !confirmed && !denied });
            };

            // Esc y Enter son del aviso: no llegan a la pantalla ni a la ventana de abajo.
            const onKey = (e) => {
                const box = $('#' + id);

                if (!box.length) return finish(false);

                const outside = !box[0].contains(e.target);

                if (e.key !== 'Escape' && !(e.key === 'Enter' && outside)) return;

                e.preventDefault();
                e.stopPropagation();

                const no = box.find('[data-ab-cancel]');

                if (e.key === 'Escape') (no.length ? no : box.find('[data-ab-ok]')).trigger('click');
                else box.find('[data-ab-ok]').trigger('click');
            };

            const opts = {
                id:          id,
                type:        this.types[o.icon || 'success'] || 'message',
                title:       o.title || '',
                detailHtml:  inline ? html : html ? '' : esc(o.text || ''),
                dual:        ok && cancel,
                okLabel:     ok ? (o.btn1Text || 'Continuar') : cancel ? (o.btn2Text || 'Cancelar') : 'Entendido',
                cancelLabel: o.btn2Text || 'Cancelar',
                timer:       ok || cancel ? 0 : (o.timer === undefined ? 1000 : Number(o.timer) || 0),
                onOk:        () => finish(ok),
                onCancel:    () => finish(false)
            };

            // okBg: el color del botón principal cuando no es el primario (p. ej. el verde de «Entregado»).
            if (o.okBg) opts.okBg = o.okBg;

            // Con html (cambio, tarjeta de lealtad) la tarjeta crece para que quepa; con tres botones, un poco más.
            if (html && !inline) opts.width = 'w-[380px]';
            if (deny) opts.width = 'w-[420px]';

            this.alertBox(opts);

            const box = $('#' + id);

            // El html va en su propio bloque: dentro del <p> del detalle, sus <p> y <div> se romperían.
            if (html && !inline) box.find('.tf-alert-card > :first-child').append(`<div class="w-full mt-1.5 text-[13px] text-gray-600">${html}</div>`);

            /*  btn3 (el deny de SweetAlert, p. ej. «Cerrar el día» al cerrar turno): un
                tercer botón que responde isDenied. Cierra con el de cancelar del
                alertBox, que ya sabe animar y quitar el aviso. Sin btn1 va después
                del único botón y se lleva el foco. */
            if (deny) {
                const main   = box.find('[data-ab-ok]');
                const closer = box.find('[data-ab-cancel]').length ? box.find('[data-ab-cancel]') : main;
                const third  = $('<button>', { type: 'button', 'data-ab-deny': '', class: 'flex-1 min-w-[110px] whitespace-nowrap py-2.5 rounded-xl text-[12px] font-bold text-white transition-all sale-notice-deny', text: o.btn3Text || 'Continuar' })
                    .on('click', () => {
                        denied = true;
                        closer.trigger('click');
                    });

                main.removeClass('w-full').addClass('flex-1 min-w-[110px] whitespace-nowrap');

                if (ok) third.insertBefore(main);
                else third.insertAfter(main);
            }

            if (window.lucide && box.length) lucide.createIcons({ root: box[0] });

            document.addEventListener('keydown', onKey, true);

            if (ok || cancel) setTimeout(() => box.find(ok || !deny ? '[data-ab-ok]' : '[data-ab-deny]').trigger('focus'), 60);
        });
    }
}
