/*  Pedidos › turno de caja: abrir, ver el corte (X mientras sigue abierto,
    Z al cerrar), cerrar contando el efectivo y reabrir con motivo.

    Lo usan pedidos.js (boton del encabezado) y la captura y el cobro cuando el
    ctrl responde 423: sin turno abierto o con uno de otro dia.

    Quien puede que lo decide el ctrl en data.can: abrir y cerrar = create,
    reabrir y recalcular = 'reabrir-turno' (hoy Dueño y Supervisor).

    Un turno cerrado muestra su corte. Si sus pedidos cambiaron después,
    t.changed trae las cifras de hoy y el modal ofrece «Recalcular».

    El corte se dibuja como la ventana de Soft Restaurant: franja de datos,
    tres recuadros (forma de pago, caja, ventas), tabla abajo con su total,
    barra de avisos y botones con su tecla (F2 guarda, Esc cierra). Las piezas
    (head, box, line, grid, alertBar, softFoot) las reusa el cierre del día.

    Un turno abierto (Cerrar turno, F3) abre el módulo de alpha (desk): a la
    izquierda sucursal, fecha, turno y los botones Cerrar e Imprimir; a la
    derecha el ticket «Cierre x turno» de alpha en Resumido o Detallado. Abrir
    turno y Cierre del día no viven aquí.
    El ticket y su impresión piden «Ver e imprimir el corte de turno»
    (data.can.print_cut; hoy Dueño y Supervisor): el Cajero no los ve. Con el
    turno abierto, además «Ver corte del turno abierto» (data.can.preview).
    «Cerrar turno» abre la «Declaración de caja» de Soft (declare): una lista
    compacta con lo que hay de cada forma de pago, Efectivo primero, a ciegas y
    opcional. Desde la franja (F3) sale directo, con el módulo detrás. «Cerrar
    turno» de la declaración cierra; el aviso trae el faltante o sobrante de
    cada forma (closeNext). La ventana del módulo sigue
    abierta: el ticket pasa a Cerrado, «Cerrar turno» se apaga y arriba de él
    salen «Aperturar turno» y «Cerrar el día» (deskNextButtons).
    «Corregir turno» (Dueño y Supervisor, data.can.fix_count; el botón vive en
    el visor de Tickets/Cierre, cortes.js): la misma ventana de la declaración
    en modo corrección (declare con fix) con una columna más, lo Esperado, y
    debajo Cuadra, Sobra o Falta. Como Soft: sobrescribe lo declarado, sin
    motivo, sin reabrir y también con el día cerrado. Lo que cambió queda en
    «Reaperturas y recálculos» del corte. */

/*  Estilos del ticket «Cierre x turno» de alpha (alpha/pedidos › shift-ticket.js).
    Una sola fuente: la vista previa los pone en <head> (shiftCss) y la
    impresión los manda al iframe. Todo con prefijo sh- y sin <p>, <h*> ni
    tablas: order.css y dark-mode.css pisan esas etiquetas dentro de .ord-ticket. */
const ORD_SHIFT_CSS = `
    .sh { color: #111827; font-family: Consolas, 'Roboto Mono', 'Lucida Console', monospace; font-size: 12px; line-height: 1.5; text-align: left; }
    .sh * { box-sizing: border-box; }
    .sh hr { height: 0; margin: 4px 0; border: 0; border-top: 1px dashed #D1D5DB; opacity: 1; }
    .sh-head { display: flex; flex-direction: column; align-items: center; margin-bottom: 12px; text-align: center; }
    .sh-logo { width: 60px; height: 60px; margin-bottom: 4px; border-radius: 50%; overflow: hidden; }
    .sh-logo img { display: block; width: 100%; height: 100%; object-fit: cover; }
    .sh-logo span { display: none; }
    .sh-logo.sh-none { display: flex; align-items: center; justify-content: center; background: #7C3AED; }
    .sh-logo.sh-none img { display: none; }
    .sh-logo.sh-none span { display: block; color: #FFFFFF; font-size: 24px; font-weight: 700; }
    .sh-co { font-size: 14px; font-weight: 700; text-transform: uppercase; }
    .sh-branch { color: #7C3AED; font-weight: 600; }
    .sh-kind { font-weight: 600; }
    .sh-muted { color: #4B5563; }
    .sh-tag { margin-top: 4px; padding: 2px 8px; border-radius: 999px; font-size: 10px; font-weight: 700; }
    .sh-tag.sh-closed { background: #DCFCE7; color: #166534; }
    .sh-tag.sh-live { background: #DBEAFE; color: #1E40AF; }
    .sh-tag.sh-wait { background: #FEF3C7; color: #92400E; }
    .sh-row { display: flex; justify-content: space-between; align-items: baseline; gap: 8px; }
    .sh-row > :last-child { text-align: right; white-space: nowrap; }
    .sh-b { font-weight: 600; }
    .sh-big > :last-child { font-size: 14px; }
    .sh-gap { height: 8px; }
    .sh-title { margin: 8px 0 4px; font-weight: 600; }
    .sh-cols { display: flex; align-items: baseline; }
    .sh-cols > :first-child { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-weight: 700; }
    .sh-cols > :not(:first-child) { width: 72px; flex-shrink: 0; text-align: right; white-space: nowrap; }
    .sh-cols.sh-th { margin-bottom: 2px; font-size: 9px; color: #9CA3AF; }
    .sh-cols.sh-th > :first-child { font-weight: 400; }
    .sh-sub { margin-bottom: 4px; font-size: 10px; color: #6B7280; }
    .sh-net { display: inline-flex; flex-direction: column; align-items: flex-end; line-height: 1.25; }
    .sh-net s { font-size: 10px; font-weight: 400; color: #9CA3AF; }
    .sh-desc { margin: -2px 0 4px; font-size: 10px; font-weight: 700; color: #111827; }
    .sh-green { color: #15803D; }
    .sh-sum { margin-top: 4px; padding-top: 4px; border-top: 1px dashed #D1D5DB; font-weight: 600; }
    .sh-prev { margin-top: 12px; padding-top: 8px; border-top: 1px dashed #E5E7EB; }
    .sh-prev .sh-sub { margin-bottom: 2px; }
    .sh-prev > .sh-row:first-child > :first-child { font-style: italic; }
    .sh-sm { font-size: 11px; }
    .sh-sm small { color: #9CA3AF; font-size: 11px; }
    .sh-badge { padding: 2px 6px; border-radius: 4px; font-size: 9px; font-weight: 700; }
    .sh-badge.sh-ok { background: #DCFCE7; color: #15803D; }
    .sh-badge.sh-due { background: #F3F4F6; color: #4B5563; }
    .sh-cross { margin-top: 8px; padding: 12px; border: 1px solid #E9D5FF; border-radius: 8px; background: #FAF5FF; }
    .sh-cross .sh-sub { margin-bottom: 0; color: #8B5CF6; }
    .sh-note { font-size: 10px; color: #6B7280; text-align: right; }
    .sh-foot { margin-top: 16px; text-align: center; font-size: 10px; font-weight: 700; }
    .sh-foot > div + div { margin-top: 4px; }
    .sh-brand { color: #6B21A8; font-size: 12px; }
    .sh-stamp { color: #6B7280; font-size: 9px; font-weight: 400; }`;

// -- Turno --

class OrderTurn extends Templates {

    // «Abrir turno» pendiente tras cambiar de sucursal desde la ventana (switchBranch → resumeOpen).
    static get REOPEN_KEY() { return 'huubie:pro:turn-reopen'; }

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'OrderTurn';
        this.loading      = false;
        this.saving       = false;
        this.token        = '';
        this.decl         = null;
        this.declareKeys  = (e) => this.declareShortcut(e);
    }

    // -- Entrada --

    // opts.afterOpen: lo que sigue cuando el turno queda abierto (p. ej. volver al cobro).
    // opts.declare: «Cerrar turno» de la franja (F3): el módulo abre con la declaración encima.
    async open(id, opts = {}) {
        $('ul.ct3-dropdown-menu').addClass('hidden');

        this.afterOpen   = (opts && opts.afterOpen) || null;
        this.deskDeclare = !!(opts && opts.declare);

        const data = await this.fetchTurn(id);
        if (!data) return;

        if (!id && !data.brief && data.can.open) return this.openForm(data);

        if (!id && !data.brief && data.can.open_reason) {
            return this.locked({ title: dataInit.day && dataInit.day.closed ? 'Día cerrado' : 'Día pendiente de cierre', message: data.can.open_reason, day: true }, this.afterOpen);
        }

        if (!data.turn) {
            alert({ icon: 'info', title: 'Sin turnos', text: 'Esta sucursal todavía no tiene turnos de caja.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        // Turno abierto: el módulo de alpha. El corte completo queda para ver un turno cerrado.
        if (!data.turn.closed) return this.desk(data);

        this.cut(data);
    }

    // 423 del ctrl. Con day = true el bloqueo es el día (cerrado o pendiente), no el turno.
    // next: lo que sigue cuando quede un turno abierto hoy (p. ej. volver al cobro).
    async locked(data, next) {
        const title = (data && data.title) || 'Sin turno abierto';
        const old   = /otro d[ií]a/i.test(title);
        const day   = !!(data && data.day);
        const text  = (data && data.message) || '';

        const answer = await alert({
            icon:       'warning',
            title:      title,
            text:       text,
            html:       day ? this.dayHtml(text) : '',
            htmlInline: true,   // en Ventas (SaleNotice) el html va en el renglón del texto, no en un bloque aparte
            btn1:       true,
            btn1Text:   day ? 'Ver cierre del día' : old ? 'Ver turno' : 'Abrir turno',
            btn2:       true,
            btn2Text:   'Ahora no'
        });

        if (!answer || !answer.isConfirmed) return;

        $('#modalOrderDetails .cs-modal-x').trigger('click');

        if (day) return orderClosure.open(this.blockedDay(), { afterClose: next });

        this.open(0, { afterOpen: next });
    }

    /*  El aviso de día pendiente (core-order › dayBlock) con el día y la sucursal
        en negritas y con el color del tema (order.css › .ord-head-branch).
        '' si la frase es otra: sale el texto tal cual. */
    dayHtml(text) {
        const part = /^(Falta cerrar el día )(.+?)( en )(.+?)(\. Ciérralo[\s\S]*)$/.exec(String(text));

        if (!part) return '';

        const mark = (s) => `<b class="ord-head-branch">${esc(s)}</b>`;

        return esc(part[1]) + mark(part[2]) + esc(part[3]) + mark(part[4]) + esc(part[5]);
    }

    // El día que hay que atender: el pendiente más viejo o, si no, hoy.
    blockedDay() {
        const day = dataInit.day || {};

        return day.pending && day.pending.length ? day.pending[0] : '';
    }

    /*  «Cierre del día» se enciende igual en todas las pantallas (franja de Ventas
        y Pedidos, Cortes, Historial): sin turno abierto y con al menos un turno
        cerrado, hoy o en el día pendiente. Sin un turno cerrado no hay día que cerrar. */
    dayReady() {
        const day = dataInit.day || {};

        if (dataInit.turn) return false;

        return Number(day.closed_turns || 0) > 0 || this.blockedDay() !== '';
    }

    // Por qué «Cierre del día» está apagado; '' si se puede abrir.
    dayWhy() {
        if (this.dayReady()) return '';
        if (dataInit.turn) return 'Cierra el turno antes de cerrar el día.';

        return 'Sin un turno cerrado no se puede cerrar el día.';
    }

    // -- Cuentas abiertas --

    /*  Lo que sigue abierto en esta caja antes de cerrar turno o día:
        accounts = los tickets en espera de Ventas con productos (viven en este
        navegador, por usuario y sucursal: pro:ventas:espera:v1:<user>:<sucursal>).
        Cada uno dice de qué llave viene y si es de quien cierra (mine): los de
        otro usuario no se ven en su Ventas.
        order = el pedido en captura con cambios sin guardar (pedido.php). */
    openWork() {
        const branch   = String((dataInit.day && dataInit.day.branch_id) || dataInit.branch_id || '');
        const me       = String((dataInit.day && dataInit.day.user_id) || (dataInit.user && dataInit.user.id) || '');
        const today    = String(dataInit.today || '');
        const accounts = [];

        // En Ventas el ticket a la vista se guarda primero: sus productos aún no están en el navegador.
        if (typeof sale !== 'undefined' && sale && typeof sale.persistTickets === 'function') sale.persistTickets();

        try {
            for (let i = 0; i < localStorage.length; i++) {
                const key = String(localStorage.key(i) || '');

                if (!key.startsWith('pro:ventas:espera:v1:') || (branch && !key.endsWith(`:${branch}`))) continue;

                const saved = JSON.parse(localStorage.getItem(key) || 'null');
                const mine  = me !== '' && key === `pro:ventas:espera:v1:${me}:${branch}`;

                ((saved && saved.tickets) || []).forEach((t) => {
                    if (!t || !Array.isArray(t.lines) || !t.lines.length) return;

                    // stale: de otro día (ventas.js › tk.day); Ventas ya no lo vuelve a abrir.
                    const stale = !!(t.day && today && String(t.day) < today);
                    const whose = stale ? ' de otro día' : (mine ? '' : ' de otro usuario');

                    accounts.push({ key: key, n: Number(t.n), mine: mine, stale: stale, label: `Ticket ${Number(t.n)}${whose}` });
                });
            }
        } catch (e) {
            // Sin acceso al almacenamiento del navegador no hay tickets en espera que revisar.
        }

        const form  = typeof orderForm !== 'undefined' ? orderForm : null;
        const order = !!(form && typeof form.snapshot === 'function' && $('#posOrderHost').length && form.snapshot() !== form.initial);

        return { accounts: accounts, order: order };
    }

    /*  true = el cierre (what: 'el turno' | 'el día') no sigue. Lo que se vende
        hoy se cierra hoy: ningún ticket en espera pasa al día siguiente.
          - Turno o día de otro día (past): ahí ya no se cobra (Ventas pide el
            turno de HOY), así que sus tickets se descartan al cerrar.
          - Hoy, con tickets propios o un pedido sin guardar: frena; se cobran o
            se vacían en Ventas.
          - Hoy, solo con tickets de otro día o de otro usuario de este navegador
            (no salen en su Ventas): se pueden descartar para cerrar.
        Descartar pide confirmar; no hubo cobro, solo se pierden los productos. */
    async busyWarn(what, past = false) {
        const w = this.openWork();

        if (!w.accounts.length && !w.order) return false;

        const items = [];

        if (w.accounts.length) {
            items.push(`<li><b>Ventas:</b> ${w.accounts.length === 1 ? 'una cuenta abierta' : `${w.accounts.length} cuentas abiertas`} (${esc(w.accounts.map((a) => a.label).join(', '))}).</li>`);
        }

        if (w.order) items.push('<li><b>Pedidos:</b> un pedido en captura sin guardar.</li>');

        const list   = `<ul class="ord-open-work">${items.join('')}</ul>`;
        const others = w.accounts.length > 0 && w.accounts.every((a) => !a.mine || a.stale) && !w.order;

        if (past || others) {
            const why = past || w.accounts.every((a) => a.stale)
                ? 'Son de un día que ya pasó: no se cobraron y no pasan al día siguiente.'
                : 'No salen en tu Ventas (son de otro día o de otro usuario que entró en este navegador).';

            const answer = await alert({
                icon:     'warning',
                title:    'Hay cuentas abiertas',
                html:     list
                        + `<p class="ord-open-note">${why} Al cerrar ${what} se descartan sus productos (no se cobró nada).</p>`,
                btn1:     true,
                btn1Text: `Descartar y cerrar ${what.replace(/^el /, '')}`,
                btn2:     true,
                btn2Text: 'Revisar'
            });

            if (!(answer && answer.isConfirmed)) return true;

            this.dropAccounts(w.accounts);

            return false;
        }

        await alert({
            icon:     'warning',
            title:    'Hay cuentas abiertas',
            html:     list
                    + `<p class="ord-open-note">Cóbralas o vacíalas en Ventas antes de cerrar ${what}.</p>`,
            btn1:     true,
            btn1Text: 'Entendido'
        });

        return true;
    }

    // Quita del navegador los tickets en espera descartados. En Ventas, la pantalla los vuelve a leer.
    dropAccounts(accounts) {
        const byKey = {};

        accounts.forEach((a) => { (byKey[a.key] = byKey[a.key] || []).push(a.n); });

        try {
            Object.entries(byKey).forEach(([key, ns]) => {
                const saved   = JSON.parse(localStorage.getItem(key) || 'null');
                const tickets = ((saved && saved.tickets) || []).filter((t) => t && !ns.includes(Number(t.n)));

                if (tickets.length) localStorage.setItem(key, JSON.stringify({ ...saved, tickets: tickets }));
                else localStorage.removeItem(key);
            });
        } catch (e) {
            // Sin acceso al almacenamiento del navegador no hay nada que quitar.
        }

        if (typeof sale !== 'undefined' && sale && typeof sale.reloadTickets === 'function') sale.reloadTickets();
    }

    async fetchTurn(id) {
        if (this.loading) return null;

        this.loading = true;

        const data = await useFetch({ url: this._link, data: { opc: 'getTurn', id: id || 0 } });

        this.loading = false;

        if (!data || data.status != 200) {
            alert({ icon: 'error', title: 'No se abrió el turno', text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });
            return null;
        }

        this.sync(data.brief, false, data.day);

        return data;
    }

    async refresh() {
        const data = await useFetch({ url: this._link, data: { opc: 'getTurn', id: 0 } });

        if (data && data.status == 200) this.sync(data.brief, true, data.day);
    }

    // day llega solo cuando el ctrl lo manda; sin él se conserva el que había.
    sync(brief, reload, day) {
        dataInit.turn = brief || null;

        if (day !== undefined) dataInit.day = day || null;

        // El punto de la sucursal activa en la barra (solo donde la página lo pidió con showTurns).
        if (window.navbar && typeof navbar.setTurn === 'function') navbar.setTurn(brief ? (brief.old ? 'old' : 'open') : '');

        this.paintStrip();

        if (!orders) return;

        orders.paintTurn();

        if (reload) orders.lsOrders();
    }

    // -- Franja de caja --

    // La pantalla la enciende una vez (paintStrip(true)) cuando ya sabe que puede verla.
    // Después sync() la repinta sola con cada cambio del turno.
    paintStrip(enable) {
        if (enable) this.stripOn = true;

        if (!this.stripOn) return;

        if (!this.strip) this.strip = new CajaStrip(this._link, 'root');

        this.strip.paint();

        if (enable) this.resumeOpen();
    }

    // Tras guardar un pedido, venta o cobro: pide solo el turno y el día para que
    // «Vendido» y los conteos de la franja no se queden viejos. Varios guardados
    // seguidos hacen una sola consulta.
    touch() {
        if (!this.stripOn) return;

        clearTimeout(this.touchTimer);

        this.touchTimer = setTimeout(async () => {
            const data = await useFetch({ url: this._link, data: { opc: 'getBrief' } });

            if (data && data.status == 200) this.sync(data.brief, false, data.day);
        }, 400);
    }

    // -- Abrir --

    // Igual al "Abrir Turno" de alpha/pedidos: createCoffeeModalForm con sucursal,
    // responsable y fondo inicial, y una confirmación antes de abrir.
    openForm(data) {
        const last   = data.turn;
        const branch = data.branch || '';
        const icon   = (name) => `<i data-lucide="${name}" class="w-4 h-4"></i>`;
        const list   = this.branchChoices();

        // Con más de una sucursal, la sucursal se elige aquí: si no es la correcta, se cambia (switchBranch).
        const place = list
            ? { opc: 'select',  id: 'branch',   lbl: 'Sucursal', icon: icon('house'), data: list.data, value: list.current }
            : { opc: 'display', id: 'sucursal', lbl: 'Sucursal', icon: icon('house'), value: `<strong class="font-bold">${esc(branch)}</strong>` };

        this.token = ordToken();

        const modal = this.createCoffeeModalForm({
            id:          'modalOrderTurnOpen',
            title:       'Abrir turno',
            iconSvg:     '<i data-lucide="clock" class="w-5 h-5"></i>',
            iconBg:      'bg-emerald-600',
            confirmText: 'Confirmar apertura',
            cancelText:  'Cancelar',
            footerNote:  last
                ? `Último: turno ${esc(last.folio)}, cerrado ${esc(ordDate(last.closed_at, true))} · <button type="button" class="ord-last-cut underline underline-offset-2">Ver corte</button>`
                : '',
            // Una sola sucursal: va en negritas, es lo que se revisa antes de abrir (display pinta el HTML tal cual).
            json: [
                place,
                { opc: 'display', id: 'responsable', lbl: 'Responsable',           icon: icon('user'),  value: esc(data.user || 'Sin asignar') },
                { opc: 'money',   id: 'openingAmount', lbl: 'Fondo inicial de caja (opcional)', placeholder: '0.00', min: 0, step: 0.01, autofocus: true }
            ],
            onConfirm: (values, modal) => { this.saveOpen(values, modal, branch); }
        });

        modal.el.on('click', 'button.ord-last-cut', () => {
            modal.close();
            this.cut(data);
        });

        modal.el.on('change', '#modalOrderTurnOpen-branch', (e) => {
            if (String(e.target.value) !== String(list.current)) this.switchBranch(e.target.value, modal);
        });

        this.enterSaves('#modalOrderTurnOpen', '#modalOrderTurnOpen-openingAmount');
    }

    // Las sucursales de la barra (navbar.data.branches) para elegir en «Abrir turno»; null con una sola.
    branchChoices() {
        const branches = (window.navbar && navbar.data && navbar.data.branches) || [];
        const current  = branches.find((b) => b.selected);

        if (branches.length < 2 || !current) return null;

        return {
            current: current.id,
            data:    branches.map((b) => ({ id: b.id, valor: esc(b.name) }))
        };
    }

    /*  Otra sucursal en «Abrir turno»: el mismo cambio de la barra
        (navbar.selectBranch) recarga la página en esa sucursal y ahí la ventana
        vuelve a abrirse sola (resumeOpen). Si el cambio falla, la barra avisa. */
    switchBranch(id, modal) {
        const target = ((navbar.data && navbar.data.branches) || []).find((b) => String(b.id) === String(id));

        if (!target) return;

        sessionStorage.setItem(OrderTurn.REOPEN_KEY, JSON.stringify({ branch: target.name, at: Date.now() }));

        modal.close();
        navbar.selectBranch(id);
    }

    // Tras switchBranch: ya en la sucursal elegida, vuelve a abrir «Abrir turno» (solo en el minuto siguiente).
    async resumeOpen() {
        const raw = sessionStorage.getItem(OrderTurn.REOPEN_KEY);

        if (!raw) return;

        sessionStorage.removeItem(OrderTurn.REOPEN_KEY);

        let mark = null;

        try { mark = JSON.parse(raw); } catch (e) { return; }

        if (!mark || Date.now() - Number(mark.at) > 60000) return;

        const data = await this.fetchTurn(0);

        if (data && !data.brief && data.can.open && data.branch === mark.branch) this.openForm(data);
    }

    async saveOpen(values, modal, branch) {
        if (this.saving) return;

        // El fondo es opcional: vacío abre el turno en $0.
        const raw  = String(values.openingAmount == null ? '' : values.openingAmount).trim();
        const cash = raw === '' ? 0 : ordAmount(raw);

        if (cash === null) return this.warn('El fondo inicial no es una cantidad válida.');

        // La sucursal va en su propia tarjeta (.ord-ask-place): es lo que se revisa antes de confirmar.
        const answer = await this.ask({
            id:          'ordAskOpenTurn',
            icon:        'clock',
            tone:        'emerald',
            title:       '¿Aperturar turno?',
            detailHtml:  '<span class="ord-ask"><span class="ord-ask-lead">Se abrirá un nuevo turno de caja en</span><span class="ord-ask-card">'
                       + `<span class="ord-ask-place"><span class="ord-ask-ico"><i data-lucide="store" class="w-5 h-5"></i></span><span class="ord-ask-name"><small>Sucursal</small><b>${esc(branch)}</b></span></span>`
                       + `<span class="ord-ask-row"><span>Fondo inicial</span><b${cash > 0 ? '' : ' class="is-none"'}>${cash > 0 ? money(cash) : 'Sin fondo'}</b></span>`
                       + '</span></span>',
            okLabel:     'Sí, aperturar',
            cancelLabel: 'Cancelar'
        });

        if (!answer.ok) return;

        const data = await this.send('#modalOrderTurnOpen', { opc: 'openTurn', opening_cash: cash, token: this.token }, 'No se abrió el turno');
        if (!data) return;

        modal.close();

        this.sync(data.brief, true, data.day);

        const next = this.afterOpen;

        this.afterOpen = null;

        await this.openedNotice(data, branch, cash, next ? 1600 : 3000);

        if (next) next();
    }

    /*  «Turno abierto» (lista del 20/12/2026): el folio, dónde, a qué hora y quién
        lo abrió, y el fondo con lo que significa al cerrar (expected = fondo +
        efectivo cobrado, ctrl-turno › turnStats). Se cierra solo; promesa al cerrar. */
    openedNotice(data, branch, cash, timer) {
        const brief = data.brief && Number(data.brief.id) === Number(data.id) ? data.brief : null;
        const folio = brief ? brief.folio : data.id;
        const who   = brief ? String(brief.opened_by || '').split(' ')[0] : '';
        const meta  = [branch, moment(brief ? brief.opened_at : undefined).format('h:mm A'), who ? 'abrió ' + who : '']
            .filter(Boolean).map(esc).join(' · ');
        const dark  = $('body').hasClass('dark-mode');

        const fund = `<b>${cash > 0 ? money(cash) : 'Sin fondo'}</b>`;

        const note = cash > 0
            ? `Al cerrar, la caja debe tener ${money(cash)} más el efectivo cobrado.`
            : 'Lo que cobres entra completo a venta.';

        return new Promise((resolve) => {
            this.alertBox({
                id:         'ordTurnOpened',
                type:       'success',
                theme:      dark ? 'dark' : 'light',
                icon:       'check',
                iconBg:     dark ? 'bg-emerald-500/15' : 'bg-emerald-50',
                iconColor:  dark ? 'text-emerald-400' : 'text-emerald-600',
                title:      `<span class="ord-opened-folio">Turno ${esc(folio)}</span> <span class="ord-opened-ok">abierto correctamente</span>`,
                detailHtml: '<span class="ord-opened">'
                          +   `<span class="ord-opened-meta">${meta}</span>`
                          +   `<span class="ord-opened-row"><span>Fondo inicial</span>${fund}</span>`
                          +   `<span class="ord-opened-note">${note}</span>`
                          + '</span>',
                timer:      timer,
                onClose:    () => resolve()
            });
        });
    }

    // -- Cierre de turno (módulo de alpha) --

    /*  El «Cierre del Día» de alpha/pedidos, solo para cerrar turno: a la
        izquierda la sucursal, el día, el turno, el efectivo contado y los
        botones Cerrar e Imprimir; a la derecha el ticket «Cierre x turno» del
        turno elegido (Resumido o Detallado), el mismo papel que se imprime.
        El día, el turno y el modo se cambian sin cerrar la ventana. */
    desk(data) {
        const t = data.turn;

        // op_day: el día de operación del turno (Configuración › Turnos de caja); con el de 6:00 AM, el de la 1:00 AM es de ayer.
        this.deskDay     = String(t.op_day || t.opened_at || data.today).slice(0, 10);
        this.deskToday   = data.today;
        this.deskTurns   = [];
        this.deskCan     = data.can;
        this.deskReq     = 0;
        this.deskView    = 'summary';
        this.deskClosed  = false;
        this.token       = ordToken();

        this.deskModal = this.csModal({
            id:         'modalOrderTurnDesk',
            title:      'Cierre de turno',
            subtitle:   data.branch || '',
            lucideIcon: 'calculator',
            width:      'max-w-4xl',
            saveText:   false,
            cancelText: 'Volver',
            focus:      false,   // con el cursor en Fecha, volver a la ventana (Alt+Tab, un aviso) abría el calendario encima
            body:       this.deskBody(data)
        });

        $('#modalOrderTurnDesk')
            .on('change', '#td_turn', (e) => this.deskTurn(Number($(e.currentTarget).val())))
            .on('click', 'button.ord-desk-go', (e) => this.deskGo(String($(e.currentTarget).attr('data-date'))))
            .on('click', 'button[data-desk]', (e) => this.deskAction(String($(e.currentTarget).attr('data-desk'))))
            .on('click', 'button.ord-seg', (e) => this.deskMode(String($(e.currentTarget).attr('data-mode'))))
            .on('click', '.cs-modal-x, .cs-modal-cancel, .cs-modal-bg', () => this.deskExit());

        // Esc lo atiende csModal primero (quita la ventana): si ya no está, se sale igual que con «Volver».
        $(document).off('keydown.ordDesk').on('keydown.ordDesk', (e) => {
            if (e.key !== 'Escape' || $('#modalOrderTurnDesk').length) return;

            this.deskExit();
        });

        this.deskPicker();
        this.deskPending(data.day);
        this.deskPaint(data);
        this.deskList(t.id);

        // Desde la franja (F3): directo a declarar. Esc regresa a este módulo.
        const declare = this.deskDeclare;

        this.deskDeclare = false;

        if (declare && !t.closed && data.can && data.can.close) this.deskAction('close');
    }

    deskBody(data) {
        const button = (kind, icon, text) => `<button type="button" class="ord-desk-btn is-${kind}" data-desk="${kind}" disabled><i data-lucide="${icon}" class="w-4 h-4"></i>${text}</button>`;
        const mode   = (key, text) => `<button type="button" class="ord-seg${key === this.deskView ? ' is-active' : ''}" data-mode="${key}" aria-pressed="${key === this.deskView}">${text}</button>`;

        return `
            <div class="ord-desk">
                <aside class="ord-desk-side">
                    <div class="ord-desk-field"><span>Sucursal</span><b class="has-ico"><i data-lucide="store"></i><span>${esc(data.branch || '—')}</span></b></div>
                    <div class="ord-desk-field">
                        <label for="td_date">Fecha</label>
                        <div class="ord-desk-pick"><input type="text" id="td_date" readonly autocomplete="off"><i data-lucide="calendar" class="w-4 h-4"></i></div>
                    </div>
                    <div id="td_pending"></div>
                    <div class="ord-desk-field">
                        <label for="td_turn">Turno</label>
                        <select id="td_turn" class="ord-desk-select"></select>
                    </div>
                    <div id="td_warn"></div>
                    <div class="ord-desk-btns">
                        <div id="td_next" class="ord-desk-next" hidden>
                            <p>¿Qué sigue?</p>
                            <button type="button" class="ord-desk-btn is-open" data-desk="open"><i data-lucide="clock" class="w-4 h-4"></i>Aperturar turno</button>
                            <button type="button" class="ord-desk-btn is-day" data-desk="day"><i data-lucide="calendar-check" class="w-4 h-4"></i>Cerrar el día</button>
                        </div>
                        ${button('close', 'lock', 'Cerrar turno')}
                        ${button('print', 'printer', 'Imprimir')}
                        <div id="td_drop" class="ord-desk-drop" hidden>
                            ${button('drop', 'trash-2', 'Eliminar turno')}
                            <p>Sin pedidos ni cobros</p>
                        </div>
                    </div>
                </aside>
                <section class="ord-desk-view">
                    <div class="ord-desk-modes">
                        <span>Vista previa de impresión</span>
                        <div class="ord-viewer-modes">${mode('summary', 'Resumido')}${mode('detailed', 'Detallado')}</div>
                    </div>
                    <div id="td_paper" class="ord-viewer-desk ord-desk-paper" aria-label="Vista previa del corte"></div>
                </section>
            </div>`;
    }

    // Calendario de un día, hasta hoy (como alpha). El popup vive en <body>: se borra el de la vez anterior.
    deskPicker() {
        $('.daterangepicker.ord-desk-picker').remove();

        dataPicker({
            parent: 'td_date',
            type:   'simple',
            rangeDefault: {
                singleDatePicker: true,
                showDropdowns:    true,
                autoApply:        true,
                startDate:        moment(this.deskDay, 'YYYY-MM-DD'),
                maxDate:          moment(this.deskToday, 'YYYY-MM-DD'),
                locale: {
                    format:     'DD/MM/YYYY',
                    firstDay:   1,
                    daysOfWeek: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'],
                    monthNames: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
                }
            },
            onSelect: (start) => this.deskGo(start.format('YYYY-MM-DD'))
        });

        const dp = $('#td_date').data('daterangepicker');
        if (dp) dp.container.addClass('ord-desk-picker');
    }

    // Días anteriores sin cerrar (como alpha): cada uno lleva el módulo a esa fecha.
    deskPending(day) {
        const pending = (day && day.pending) || [];

        $('#td_pending').html(pending.length ? `
            <div class="ord-desk-alert">
                <p><i data-lucide="triangle-alert" class="w-4 h-4"></i>Días sin cerrar</p>
                ${pending.map((d) => `<button type="button" class="ord-desk-go${d === this.deskDay ? ' is-active' : ''}" data-date="${esc(d)}"><span>${ordDate(d)}</span><i data-lucide="chevron-right" class="w-4 h-4"></i></button>`).join('')}
            </div>` : '');

        if (window.lucide) lucide.createIcons();
    }

    // Otro día: el calendario lo refleja y se piden sus turnos.
    deskGo(date) {
        if (!date || date === this.deskDay) return;

        this.deskDay = date;

        const dp = $('#td_date').data('daterangepicker');

        if (dp) {
            dp.setStartDate(moment(date, 'YYYY-MM-DD'));
            dp.setEndDate(moment(date, 'YYYY-MM-DD'));
        }

        this.deskList(0);
    }

    // Los turnos del día en el selector. keepId: el que se queda elegido; si no está, el más nuevo.
    // force: vuelve a pedir ese turno aunque ya esté pintado (después de cerrarlo).
    async deskList(keepId, force) {
        const request = ++this.deskReq;
        const data    = await useFetch({ url: this._link, data: { opc: 'lsDayTurns', date: this.deskDay } });

        if (request !== this.deskReq || !$('#modalOrderTurnDesk').length) return;

        if (!data || data.status != 200) {
            alert({ icon: 'error', title: 'No se cargaron los turnos', text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        this.deskTurns = data.items || [];
        this.deskPending(data.day);

        const pick = this.deskTurns.find((t) => t.id === keepId) || this.deskTurns[0];

        $('#td_turn').html(this.deskTurns.length
            ? this.deskTurns.map((t) => `<option value="${t.id}">${esc(this.deskOption(t))}</option>`).join('')
            : '<option value="">Sin turnos este día</option>');

        if (!pick) return this.deskPaint(null);

        $('#td_turn').val(String(pick.id));

        // El turno con el que abrió la ventana ya está pintado: no se vuelve a pedir (salvo que falte su Detallado).
        const shown = this.deskData && this.deskData.turn && this.deskData.turn.id === pick.id;

        if (shown && !force && (this.deskView !== 'detailed' || this.deskData.shift)) return this.deskButtons();

        this.deskTurn(pick.id);
    }

    deskOption(t) {
        return `Turno ${t.folio} · ${ordHour(String(t.opened_at || '').slice(11, 16))} · ${t.closed ? 'Cerrado' : 'Abierto'}`;
    }

    async deskTurn(id) {
        if (!id) return;

        const request = ++this.deskReq;

        $('#td_paper').addClass('is-loading');

        // shift: el Detallado viene siempre, así cambiar de modo no vuelve a pedir nada.
        const data = await useFetch({ url: this._link, data: { opc: 'getTurn', id: id, shift: 1 } });

        if (request !== this.deskReq || !$('#modalOrderTurnDesk').length) return;

        $('#td_paper').removeClass('is-loading');

        if (!data || data.status != 200) {
            alert({ icon: 'error', title: 'No se abrió el turno', text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        this.deskPaint(data);
    }

    // El ticket del turno elegido, el aviso de un turno de otro día (solo si se puede cerrar) y los botones.
    deskPaint(data) {
        const t = data ? data.turn : null;

        this.deskData = data;

        if (data) this.deskCan = data.can;

        this.deskPaper();

        $('#td_warn').html(t && !t.closed && t.old && data.can.close
            ? '<p class="ord-desk-warn">Turno de otro día: ciérralo para seguir capturando y cobrando.</p>'
            : '');

        this.deskButtons();

        if (window.lucide) lucide.createIcons();
    }

    /*  '' = el corte se ve. Sin «Ver e imprimir el corte de turno» (print_cut; el
        Cajero) no se ve ni se imprime nunca; con ella pero sin «Ver corte del
        turno abierto» (preview), sale al cerrar. */
    deskHideWhy() {
        const data = this.deskData;
        const t    = data ? data.turn : null;
        const can  = (data && data.can) || {};

        if (!t)            return '';
        if (!can.print_cut) return 'Tu rol no ve ni imprime el corte del turno.';
        if (!t.closed && !can.preview) return 'La vista previa del corte sale al cerrar el turno.';

        return '';
    }

    deskHidden() {
        return this.deskHideWhy() !== '';
    }

    deskPaper() {
        const data   = this.deskData;
        const why    = this.deskHideWhy();
        const hidden = why !== '';

        $('#modalOrderTurnDesk button.ord-seg').prop('disabled', hidden);

        if (hidden) {
            $('#td_paper').html(`<div class="ord-viewer-empty"><i data-lucide="eye-off" class="w-7 h-7"></i><p>${esc(why)}</p></div>`);
            return;
        }

        $('#td_paper').html(data && data.turn
            ? `<article class="ord-ticket">${this.cutTicket(data, this.deskView === 'detailed')}</article>`
            : '<div class="ord-viewer-empty"><i data-lucide="clock" class="w-7 h-7"></i><p>No hay turnos para esta fecha.</p></div>');
    }

    // Cada botón según el turno elegido y lo que deja el ctrl (can). El motivo de uno apagado va en su title.
    deskButtons() {
        const data = this.deskData;
        const t    = data ? data.turn : null;
        const can  = this.deskCan || {};

        const set = (kind, on, why) => {
            $(`#modalOrderTurnDesk button[data-desk="${kind}"]`).prop('disabled', !on).attr('title', on ? '' : why);
        };

        const why = this.deskHideWhy();

        set('close', Boolean(t && !t.closed && can.close), !t ? 'No hay turno elegido.' : t.closed ? 'Este turno ya se cerró.' : 'Tu rol no puede cerrar turnos.');
        set('print', Boolean(t) && orders.can('print') && !why, !t ? 'No hay turno elegido.' : why || 'Tu rol no puede imprimir cortes.');

        // Sin el permiso, Imprimir ni se muestra (no hay nada que imprimir aquí).
        $('#modalOrderTurnDesk button[data-desk="print"]').toggle(can.print_cut !== false);

        // Eliminar: turno abierto y vacío, solo el Dueño o root (ctrl-turno › dropBlock). Si no, ni se ve.
        const drop = Boolean(t && !t.closed && can.delete);

        set('drop', drop, '');
        $('#td_drop').prop('hidden', !drop);

        this.deskNextButtons();
    }

    /*  Arriba de «Cerrar turno», ya sin turno abierto: Aperturar el siguiente
        (si hoy se puede abrir: can.open trae el candado del día) y Cerrar el
        día (la regla de la franja, dayReady). Lo que no aplica no se ve. */
    deskNextButtons() {
        const can     = this.deskCan || {};
        const canOpen = !dataInit.turn && Boolean(can.open);
        const canDay  = this.dayReady() && typeof orderClosure !== 'undefined' && !!orderClosure;

        $('#modalOrderTurnDesk button[data-desk="open"]').toggle(canOpen);
        $('#modalOrderTurnDesk button[data-desk="day"]').toggle(canDay);
        $('#td_next').prop('hidden', !(canOpen || canDay));
    }

    // Sale del módulo sin pasar por deskExit: lo que seguía (un cobro frenado) va con la opción elegida.
    deskNext(kind) {
        const next = this.afterOpen;

        this.afterOpen  = null;
        this.deskClosed = false;

        $(document).off('keydown.ordDesk');

        if (this.deskModal) this.deskModal.close();

        if (kind === 'open') return this.open(0, { afterOpen: next });

        orderClosure.open(this.blockedDay(), next ? { afterClose: next, close: true } : { close: true });
    }

    deskAction(kind) {
        const data = this.deskData;

        if (kind === 'open' || kind === 'day') return this.deskNext(kind);

        if (!data || !data.turn || $(`#modalOrderTurnDesk button[data-desk="${kind}"]`).prop('disabled')) return;

        if (kind === 'close') return this.saveClose(data.turn);
        if (kind === 'print') return this.printCut(data, this.deskView === 'detailed');
        if (kind === 'drop')  return this.dropTurn(data.turn, data.branch);
    }

    /*  Como alpha: un turno abierto sin pedidos ni cobros (abierto por error) se
        elimina en lugar de cerrarlo en $0. El ctrl lo vuelve a revisar. */
    async dropTurn(t, branch) {
        if (this.saving) return;

        const opened = moment(t.opened_at);
        const answer = await this.ask({
            id:          'ordAskDropTurn',
            icon:        'trash-2',
            tone:        'amber',
            title:       '¿Eliminar turno vacío?',
            detailHtml:  `Se eliminará el turno <b>${esc(t.folio)}</b>, abierto a las <b>${opened.format('h:mm A')}</b> del <b>${opened.format('DD/MM/YYYY')}</b> en <b>${esc(branch || '')}</b>. No tiene pedidos ni cobros.`,
            okLabel:     'Sí, eliminar',
            cancelLabel: 'Cancelar'
        });

        if (!answer.ok) return;

        const data = await this.send('#modalOrderTurnDesk', { opc: 'deleteTurn', id: t.id }, 'No se eliminó el turno');
        if (!data) return;

        this.sync(data.brief, true, data.day);

        alert({ icon: 'success', title: 'Turno eliminado', text: data.message, timer: 1800 });

        this.deskData = null;
        this.deskList(0, true);
    }

    // Resumido | Detallado, como alpha. El turno con el que abrió la ventana no trae el Detallado: se pide.
    deskMode(mode) {
        this.deskView = mode === 'detailed' ? 'detailed' : 'summary';

        $('#modalOrderTurnDesk button.ord-seg').each((i, el) => {
            const on = $(el).attr('data-mode') === this.deskView;

            $(el).toggleClass('is-active', on).attr('aria-pressed', String(on));
        });

        const data = this.deskData;

        if (!data || !data.turn) return;
        if (this.deskView === 'detailed' && !data.shift) return this.deskTurn(data.turn.id);

        this.deskPaper();
    }

    // Venía de un cobro frenado por un turno viejo: al salir con ese turno ya cerrado, sigue con el de hoy.
    deskExit() {
        $(document).off('keydown.ordDesk');

        const next = this.deskClosed ? this.afterOpen : null;

        this.deskClosed = false;

        if (!next) return;

        this.afterOpen = null;
        this.open(0, { afterOpen: next });
    }

    // -- Corte --

    // El corte de un turno CERRADO (Cortes, Cierre del día, «Ver corte»): reabrir y recalcular viven aquí.
    // Un turno abierto no llega: open() lo manda al módulo de alpha (desk).
    cut(data) {
        const t        = data.turn;
        const reopen   = data.can.reopen;
        const canPrint = orders.can('print');

        this.token = ordToken();

        const modal = this.csModal({
            id:         'modalOrderTurn',
            title:      `Turno ${t.folio}`,
            subtitle:   'Corte Z · el turno ya se cerró',
            lucideIcon: 'calculator',
            width:      'max-w-4xl',
            saveText:   reopen ? 'Reabrir turno' : false,
            cancelText: 'Volver',
            json: [
                { id: 'tc_head', tipo: 'html', class: 'w-full', html: this.head(this.turnHead(t, data.branch)) },
                { id: 'tc_boxes', tipo: 'html', class: 'w-full', html: this.cols([this.methodsBox(t.methods, t.collected), this.cashBox(t), this.salesBox(t)]) },
                { id: 'tc_statuses', tipo: 'html', class: 'w-full', html: this.statusGrid(t.statuses, t.total_sales, Number(t.orders_count) + Number(t.sales_count), 'Sin pedidos en este turno.') },
                ...this.turnAlerts(t, data.can),
                ...this.reopens(t)
            ],
            onSave: (values, close) => this.reopenForm(t, close)
        });

        $('#modalOrderTurn .cs-modal-title').after(this.badges(t));

        this.softFoot('#modalOrderTurn', canPrint ? { text: 'Imprimir corte Z', onClick: () => this.printCut(data) } : null);

        $('#modalOrderTurn').on('click', 'button.ord-recalc', () => this.recalc(t, modal));

        if (window.lucide) lucide.createIcons();
    }

    badges(t) {
        const chip  = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap';
        const state = t.closed
            ? `<span class="${chip} bg-gray-100 text-gray-600"><i data-lucide="lock" class="w-3 h-3"></i>Cerrado</span>`
            : `<span class="${chip} bg-emerald-50 text-emerald-700"><i data-lucide="lock-open" class="w-3 h-3"></i>Abierto</span>`;

        const old    = !t.closed && t.old ? `<span class="${chip} bg-amber-50 text-amber-700"><i data-lucide="triangle-alert" class="w-3 h-3"></i>De otro día</span>` : '';
        const reopen = t.reopened_at ? `<span class="${chip} bg-[#EAF0FA] text-[#2A55A3]"><i data-lucide="rotate-ccw" class="w-3 h-3"></i>Reabierto</span>` : '';
        const drift  = t.changed ? `<span class="${chip} bg-amber-50 text-amber-700"><i data-lucide="triangle-alert" class="w-3 h-3"></i>Cambió después del corte</span>` : '';

        return `<div class="flex flex-wrap items-center gap-1.5 mt-1">${state}${old}${reopen}${drift}</div>`;
    }

    // Datos de la franja de arriba: [etiqueta, valor ya escapado].
    turnHead(t, branch) {
        const fields = [
            ['Turno', esc(t.folio)],
            ['Apertura', ordDate(t.opened_at, true)],
            [t.closed ? 'Cierre' : 'Corte al', t.closed ? ordDate(t.closed_at, true) : ordNow()],
            ['Abrió', esc(t.opened_by || '—')]
        ];

        if (t.closed) fields.push(['Cerró', esc(t.closed_by || '—')]);

        fields.push(['Sucursal', esc(branch || '—')]);

        return fields;
    }

    cashBox(t) {
        let rows = this.line('Fondo inicial', money(t.opening_cash))
                 + this.line('+ Cobrado en efectivo', money(t.cash_sales))
                 + this.line('Efectivo esperado', money(t.expected_cash), 'is-total');

        if (t.closed) {
            const tone = this.diffTone(Number(t.difference));

            rows += this.line('Efectivo contado', money(t.counted_cash), 'is-strong')
                  + this.line('Diferencia', tone.text, '', `is-${tone.tone}`);
        }

        return this.box('Caja', rows);
    }

    salesBox(t) {
        const count = Number(t.orders_count) + Number(t.sales_count);

        return this.box('Ventas',
            this.line('Pedidos', Number(t.orders_count))
            + this.line('Mostrador', Number(t.sales_count))
            + this.line('Ticket promedio', count ? money(Number(t.total_sales) / count) : '—')
            + this.line('Total vendido', money(t.total_sales), 'is-total')
            + '<p class="ord-cut-hint">Vendido = pedidos pendientes y pagados.</p>');
    }

    // Avisos en la barra de abajo, como el aviso rojo de Soft antes de los botones.
    turnAlerts(t, can) {
        const bars = [];

        if (!t.closed && t.old) bars.push(this.alertBar('Turno de otro día: ciérralo para seguir capturando y cobrando.', 'is-warn'));
        if (t.changed) bars.push(this.driftBar(t, can));
        if (t.closed && !can.reopen && orders.can('reabrir-turno') && can.reopen_reason) bars.push(this.alertBar(esc(can.reopen_reason), 'is-info'));

        return bars.length ? [{ id: 'tc_alerts', tipo: 'html', class: 'w-full', html: bars.join('') }] : [];
    }

    // Corte desfasado: qué cifra cambió y, si se puede, el botón para rehacerlo.
    driftBar(t, can) {
        const live = t.changed;
        const line = (label, cut, now) => Math.abs(Number(cut) - Number(now)) < 0.005 ? '' : `<li>${label}: ${money(cut)} en el corte, ${money(now)} hoy.</li>`;
        const cnt  = (o, s) => `${Number(o)} · ${Number(s)}`;

        const counts = Number(t.orders_count) !== Number(live.orders_count) || Number(t.sales_count) !== Number(live.sales_count)
            ? `<li>Pedidos · Mostrador: ${cnt(t.orders_count, t.sales_count)} en el corte, ${cnt(live.orders_count, live.sales_count)} hoy.</li>`
            : '';

        const items = line('Vendido', t.total_sales, live.total_sales) + line('Esperado en caja', t.expected_cash, live.expected_cash) + counts
            || '<li>Cambió el reparto por estado (por ejemplo, un pendiente que ya se pagó).</li>';

        const action = can.recalc
            ? '<div class="mt-2"><button type="button" class="ord-recalc"><i data-lucide="refresh-cw" class="w-[14px] h-[14px]"></i>Recalcular corte</button></div>'
            : `<p class="text-[12px] font-normal mt-2 mb-0">${esc(orders.can('reabrir-turno') ? can.recalc_reason : 'Avísale a Dueño o Supervisor para que lo recalcule.')}</p>`;

        return this.alertBar(`
            <p class="mb-1">Sus pedidos cambiaron después del corte</p>
            <ul class="mb-0 pl-[18px] list-disc font-normal">${items}</ul>
            <p class="text-[12px] font-normal mt-1 mb-0">Arriba ves el corte como se cerró. Lo contado no cambia.</p>
            ${action}`, 'is-warn');
    }

    reopens(t) {
        if (!t.reopen_reason) return [];

        const lines = String(t.reopen_reason).split('\n').map((line) => `<li>${esc(line)}</li>`).join('');

        return [{ id: 'tc_reopens', tipo: 'html', class: 'w-full', html: this.note('Reaperturas y recálculos', `<ul>${lines}</ul>`) }];
    }

    // -- Piezas tipo Soft --

    // Franja de datos: etiqueta arriba y el valor en su cajita.
    head(fields) {
        return `<div class="ord-cut-head">${fields.map(([label, value]) => `<div class="ord-cut-field"><span>${label}</span><b>${value}</b></div>`).join('')}</div>`;
    }

    cols(boxes) {
        return `<div class="ord-cut-cols">${boxes.join('')}</div>`;
    }

    box(legend, body) {
        return `<fieldset class="ord-cut-box"><legend>${legend}</legend>${body}</fieldset>`;
    }

    // Renglón del recuadro: texto a la izquierda, cifra en su cajita a la derecha.
    line(label, value, row, val) {
        return `<div class="ord-cut-row${row ? ' ' + row : ''}"><span>${label}</span><b class="ord-cut-v${val ? ' ' + val : ''}">${value}</b></div>`;
    }

    methodsBox(methods, collected) {
        const rows = (methods || []).map((m) => {
            const abono = m.source === 'abono' ? ' <small>· abono</small>' : '';
            const tip   = Number(m.tip) > 0 ? ` <small>· propina ${money(m.tip)}</small>` : '';

            return this.line(`${esc(m.name || 'Sin método')}${abono}${tip} <small>(${Number(m.payments)})</small>`, money(m.amount));
        }).join('');

        return this.box('Cobrado por forma de pago', (rows || this.line('Sin cobros', money(0), 'is-muted')) + this.line('Total cobrado', money(collected), 'is-total'));
    }

    // El % solo aplica a lo vendido (pendiente y pagado); cotización y cancelado van en gris.
    statusGrid(statuses, sold, count, empty) {
        const total = Number(sold);
        const sale  = (s) => [2, 3].includes(Number(s.id));

        const body = (statuses || []).map((s) => `
            <tr${sale(s) ? '' : ' class="is-off"'}>
                <td>${esc(s.name || 'Sin estado')}</td>
                <td class="r">${s.orders === null ? '—' : Number(s.orders)}</td>
                <td class="r">${money(s.amount)}</td>
                <td class="r">${sale(s) && total > 0 ? (Number(s.amount) / total * 100).toFixed(1) + ' %' : '—'}</td>
            </tr>`).join('') || `<tr><td colspan="4" class="ord-cut-empty">${empty}</td></tr>`;

        const foot = `<tr><td>Vendido <small>(pendiente + pagado)</small></td><td class="r">${Number(count)}</td><td class="r">${money(total)}</td><td class="r">${total > 0 ? '100.0 %' : '—'}</td></tr>`;

        return this.grid(['Estado', 'Pedidos', 'Importe', '% de lo vendido'], 'lrrr', body, foot);
    }

    // Tabla de abajo con renglón de total. aligns = una letra por columna: l, r o c.
    grid(heads, aligns, body, foot) {
        const cls = { l: '', r: ' class="r"', c: ' class="c"' };

        return `
            <div class="ord-cut-grid">
                <table>
                    <thead><tr>${heads.map((h, i) => `<th${cls[aligns[i]] || ''}>${h}</th>`).join('')}</tr></thead>
                    <tbody>${body}</tbody>
                    ${foot ? `<tfoot>${foot}</tfoot>` : ''}
                </table>
            </div>`;
    }

    // mod: is-warn (ámbar), is-danger (rojo) o is-info (gris azulado).
    alertBar(html, mod) {
        const icon = mod === 'is-info' ? 'info' : 'triangle-alert';

        return `<div class="ord-cut-alert ${mod}"><i data-lucide="${icon}" class="w-[18px] h-[18px] shrink-0 mt-[1px]"></i><div class="min-w-0">${html}</div></div>`;
    }

    note(title, html) {
        return `<div class="ord-cut-note"><p>${title}</p>${html}</div>`;
    }

    // Pie como Soft: Imprimir junto a los botones y la tecla de cada uno. F2 guarda, Esc ya lo cierra csModal.
    softFoot(id, print) {
        const buttons = $(`${id} .cs-modal-foot > div`).last();

        $(id).addClass('ord-cut');

        if (print) {
            $(`<button type="button" class="ord-cut-print"><i data-lucide="printer" class="w-4 h-4"></i>${esc(print.text)}</button>`)
                .on('click', print.onClick)
                .prependTo(buttons);
        }

        $(`${id} .cs-modal-save`).append('<kbd class="ord-key">F2</kbd>');
        $(`${id} .cs-modal-cancel`).append('<kbd class="ord-key">Esc</kbd>');

        $(document).off('keydown.ordCut').on('keydown.ordCut', (e) => {
            if (!$(id).length) return $(document).off('keydown.ordCut');
            if (e.key !== 'F2' || $('.swal2-container, [data-ab-backdrop]').length) return;

            e.preventDefault();
            $(`${id} .cs-modal-save`).trigger('click');
        });
    }

    diffTone(diff) {
        if (Math.abs(diff) < 0.005) return { text: 'Cuadra', tone: 'ok', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' };

        return diff > 0
            ? { text: `Sobran ${money(diff)}`, tone: 'over', cls: 'bg-amber-50 text-amber-700 border-amber-200' }
            : { text: `Faltan ${money(-diff)}`, tone: 'short', cls: 'bg-rose-50 text-rose-700 border-rose-200' };
    }

    // Las palabras de Soft para la declaración de caja: Faltante y Sobrante (diffTone dice Faltan y Sobran).
    declTone(diff) {
        const tone = this.diffTone(diff);

        if (tone.tone === 'ok') return tone;

        return { ...tone, text: `${tone.tone === 'short' ? 'Faltante' : 'Sobrante'} ${money(Math.abs(diff))}` };
    }

    // -- Cerrar --

    /*  «Cerrar turno» abre la «Declaración de caja» (declare). Aceptar cierra con lo
        declarado: una forma vacía queda «sin declarar» y el efectivo vacío guarda
        lo esperado (ctrl › closeTurn). Después la ventana del módulo sigue
        abierta: el ticket pasa a Cerrado y «Cerrar turno» se apaga. Para salir, «Volver». */
    async saveClose(t) {
        if (this.saving) return;

        // Cuentas de Ventas o un pedido abiertos: primero se cierran (busyWarn avisa).
        // De un turno de otro día ya no se cobran: se descartan al cerrarlo.
        if (await this.busyWarn('el turno', !!t.old)) return;

        this.declare(t);
    }

    // -- Declaración de caja --

    /*  «Ingrese los importes declarados para el cierre de caja» de Soft Restaurant
        (manual SR 9.5, p. 128) en una sola lista compacta (30/11/2026, propuesta 2
        de docs/propuesta-cierre-rapido.html): cada forma de pago (t.counts del ctrl,
        sin Monedero) con su campo, Efectivo primero. Enter pasa a la siguiente; tras
        la última, el foco va a «Cerrar turno» y otro Enter cierra. El teclado de la
        derecha escribe en el renglón elegido. A ciegas, como Soft: aquí no se ve lo
        esperado; el faltante o sobrante sale al cerrar (closeNext). Va dentro del
        módulo (#modalOrderTurnDesk), encima: Esc la quita sin cerrar el módulo.
        Renglones en <div>: compact.css pisa los <label> con !important. Campos con
        inputmode="none": el teclado del equipo escribe y en pantalla táctil no sale
        el del sistema.
        opts.fix: «Corregir turno» de un turno cerrado (t.fix_rows; 02/12/2026,
        propuesta-corregir-turno-soft.html v5): cada renglón trae lo declarado y
        una columna más, lo Esperado, con Cuadra, Sobra o Falta debajo; al pie, la
        diferencia del turno. «Guardar» (F2) manda fixCount, sin motivo. Va sobre
        la página (body). opts.done: lo que sigue al guardar. */
    declare(t, opts = {}) {
        const fix  = !!opts.fix;
        const host = opts.host || (fix ? 'body' : '#modalOrderTurnDesk');
        const all  = ((fix ? t.fix_rows : t.counts) || []).map((m) => ({
            id:       Number(m.id),
            name:     String(m.name || ''),
            cash:     m.is_cash === true || Number(m.is_cash) === 1,
            icon:     String(m.icon || ''),
            color:    String(m.color || ''),
            expected: Number(m.expected || 0),
            counted:  fix && m.counted !== null && m.counted !== undefined ? Number(m.counted) : null
        }));

        // Efectivo primero, sin importar el orden del catálogo: es lo que se cuenta a mano.
        const list = all.filter((m) => m.cash).concat(all.filter((m) => !m.cash));

        // token: uno por ventana, para que un doble F2 no guarde dos veces la corrección.
        this.decl = { t: t, list: list, pick: 0, fix: fix, host: host, done: opts.done || null, token: ordToken() };

        const rows = list.map((m, i) => `
            <div class="ord-declare-row" data-i="${i}" style="--pm:${this.declareRgb(m.color)}">
                <span class="ord-declare-rico"><i data-lucide="${m.icon || this.declareIcon(m)}"></i></span>
                <span class="ord-declare-name">${esc(m.name)}${m.cash ? '<small>Billetes, monedas y fondo</small>' : ''}</span>
                <input type="text" data-i="${i}" inputmode="none" autocomplete="off" spellcheck="false" placeholder="Sin declarar" aria-label="${esc(m.name)}" value="${m.counted === null ? '' : this.declareClean(String(m.counted))}">
                ${fix ? `<span class="ord-declare-exp" data-i="${i}"></span>` : ''}
            </div>`).join('');
        const keys = ['7', '8', '9', '4', '5', '6', '1', '2', '3', '0', '.'].map((k) => `<button type="button" class="ord-declare-key" data-key="${k}">${k}</button>`).join('')
                   + '<button type="button" class="ord-declare-key" data-key="back" aria-label="Borrar"><i data-lucide="delete"></i></button>';

        const title = fix ? `Corregir turno · Turno ${esc(t.folio)}` : `Declaración de caja · Turno ${esc(t.folio)}`;
        const help  = fix
            ? `Declaró ${esc(t.closed_by || 'quien cerró')}. Escribe lo correcto; Enter pasa a la siguiente.`
            : 'Escribe lo que hay de cada forma de pago. Enter pasa a la siguiente.';

        // En la corrección: el título de cada columna arriba y la diferencia del turno al pie.
        const cols = fix ? '<div class="ord-declare-cols"><span>Forma de pago</span><span>Declarado</span><span>Esperado</span></div>' : '';
        const gap  = fix ? '<div class="ord-declare-total is-gap"><span>Diferencia</span><b id="td_declare_gap"></b></div>' : '';

        $('#td_declare').remove();

        $(host).append(`
            <div id="td_declare" class="ord-declare${fix ? ' is-fix' : ''}">
                <div class="ord-declare-shade"></div>
                <div class="ord-declare-panel" role="dialog" aria-modal="true" aria-labelledby="td_declare_title">
                    <div class="ord-declare-head">
                        <span class="ord-declare-ico"><i data-lucide="${fix ? 'pencil-line' : 'calculator'}"></i></span>
                        <div><h3 id="td_declare_title">${title}</h3><p>${help}</p></div>
                    </div>
                    <div class="ord-declare-body">
                        <div class="ord-declare-list">
                            ${cols}
                            <div class="ord-declare-rows">${rows || '<p class="ord-declare-none">La sucursal no tiene formas de pago dadas de alta.</p>'}</div>
                            <div class="ord-declare-total"><span>Total declarado</span><b id="td_declare_total">${money(0)}</b></div>
                            ${gap}
                        </div>
                        <div class="ord-declare-pad">${keys}<button type="button" class="ord-declare-next"><i data-lucide="corner-down-left"></i>Siguiente</button></div>
                    </div>
                    <div class="ord-declare-foot">
                        <p id="td_declare_hint"></p>
                        <div>
                            <button type="button" class="ord-declare-cancel">Cancelar<kbd class="ord-key">Esc</kbd></button>
                            <button type="button" class="ord-declare-ok">${fix ? 'Guardar' : 'Cerrar turno'}<kbd class="ord-key">F2</kbd></button>
                        </div>
                    </div>
                </div>
            </div>`);

        this.declareHint();

        // El teclado y «Siguiente» no se llevan el foco: lo que se toca cae en el renglón elegido.
        $('#td_declare')
            .on('mousedown', 'button.ord-declare-key, button.ord-declare-next', (e) => e.preventDefault())
            .on('click', 'button.ord-declare-key', (e) => this.declareKey(String($(e.currentTarget).attr('data-key'))))
            .on('click', 'button.ord-declare-next', () => this.declareNext())
            .on('click', '.ord-declare-row', (e) => {
                if (!$(e.target).is('input')) this.declarePick(Number($(e.currentTarget).attr('data-i')));
            })
            .on('focus', '.ord-declare-row > input', (e) => this.declareMark(Number($(e.currentTarget).attr('data-i'))))
            .on('input', '.ord-declare-row > input', (e) => this.declareType(e.currentTarget))
            .on('keydown', '.ord-declare-row > input', (e) => {
                if (e.key !== 'Enter') return;

                e.preventDefault();
                this.declareNext();
            })
            .on('click', 'button.ord-declare-cancel', () => this.declareClose())
            .on('click', 'button.ord-declare-ok', () => this.declareSave());

        // En captura: Esc, F2 y las flechas no llegan al módulo ni a csModal (que cerraría todo).
        document.removeEventListener('keydown', this.declareKeys, true);
        document.addEventListener('keydown', this.declareKeys, true);

        if (window.lucide) lucide.createIcons();

        this.declarePaint();

        if (list.length) return this.declarePick(0);

        $('#td_declare button.ord-declare-ok').trigger('focus');
    }

    // La línea del pie: la ayuda de siempre o, con bad, lo que falta (en rojo).
    declareHint(text, bad) {
        $('#td_declare_hint').text(text || 'Lo vacío queda «sin declarar».').toggleClass('is-bad', !!bad);
    }

    // El color del catálogo como «R G B» para rgb(var(--pm) / .1); sin color, el gris del catálogo (#64748B).
    declareRgb(hex) {
        const h = /^#[0-9A-Fa-f]{6}$/.test(hex) ? hex : '#64748B';

        return [1, 3, 5].map((p) => parseInt(h.substr(p, 2), 16)).join(' ');
    }

    // Sin ícono en el catálogo: el de la regla del cobro (pedido-cobro.js › methodIcon).
    declareIcon(m) {
        if (m.cash) return 'banknote';

        const name = m.name.toLowerCase();

        if (/tarj|card|cr[eé]d|d[eé]b/.test(name)) return 'credit-card';
        if (/transf|spei/.test(name))             return 'arrow-left-right';

        return 'wallet';
    }

    declareShortcut(e) {
        if (!$('#td_declare').length) return this.declareClose();

        // Con un aviso encima (error al cerrar), las teclas son del aviso.
        if ($('.swal2-container, [data-ab-backdrop]').length) return;

        // ↑ desde «Cerrar turno» (o «Guardar») regresa al último renglón.
        const d    = this.decl;
        const last = d.list.length - 1;
        const keys = {
            Escape:    () => this.declareClose(),
            F2:        () => this.declareSave(),
            ArrowUp:   () => this.declarePick(this.declareOnOk() ? last : d.pick - 1),
            ArrowDown: () => this.declarePick(d.pick + 1)
        };

        if (!keys[e.key]) return;

        e.preventDefault();
        e.stopPropagation();
        keys[e.key]();
    }

    declareInputs() {
        return $('#td_declare .ord-declare-row > input');
    }

    declareOnOk() {
        return document.activeElement === $('#td_declare button.ord-declare-ok')[0];
    }

    // Elige un renglón: el foco va a su campo con lo escrito seleccionado (la primera tecla lo reemplaza).
    declarePick(i) {
        const d = this.decl;

        if (!d || !d.list.length) return;

        const input = this.declareInputs().get(Math.max(0, Math.min(d.list.length - 1, i)));

        if (!input) return;

        input.focus();
        input.select();
    }

    // El renglón con el foco se marca y «Cerrar turno» deja de estar listo.
    declareMark(i) {
        if (!this.decl) return;

        this.decl.pick = i;

        $('#td_declare .ord-declare-row').each((k, el) => $(el).toggleClass('is-active', k === i));
        $('#td_declare button.ord-declare-ok').removeClass('is-ready');
    }

    // Enter o «Siguiente»: el renglón que sigue; después del último, «Cerrar turno» o «Guardar» (otro Enter guarda).
    declareNext() {
        const d = this.decl;

        if (!d) return;

        if (!this.declareOnOk() && d.pick < d.list.length - 1) return this.declarePick(d.pick + 1);

        this.declareReady();
    }

    // El foco a «Cerrar turno» / «Guardar», marcado: otro Enter guarda.
    declareReady() {
        $('#td_declare .ord-declare-row').removeClass('is-active');
        $('#td_declare button.ord-declare-ok').addClass('is-ready').trigger('focus');
    }

    // Un botón del teclado sobre el renglón elegido. Con todo seleccionado (recién elegido), empieza de cero.
    declareKey(key) {
        const d     = this.decl;
        const input = d ? this.declareInputs().get(d.pick) : null;

        if (!input) return;

        const all  = document.activeElement === input && input.value !== '' && input.selectionStart === 0 && input.selectionEnd === input.value.length;
        const text = all ? '' : input.value;

        input.value = this.declareClean(key === 'back' ? text.slice(0, -1) : text + key);

        input.focus();
        input.setSelectionRange(input.value.length, input.value.length);

        this.declarePaint();
    }

    // Lo tecleado con el teclado del equipo, limpio.
    declareType(input) {
        const clean = this.declareClean(input.value);

        if (clean !== input.value) input.value = clean;

        this.declarePaint();
    }

    // Lo escrito en un renglón. Vacío = sin declarar (null).
    declareValue(input) {
        const raw = String((input && input.value) || '').replace(/\.$/, '');

        return raw === '' ? null : ordAmount(raw);
    }

    // Dos cantidades declaradas son la misma. null = sin declarar.
    declSame(a, b) {
        if (a === null || a === undefined) return b === null || b === undefined;
        if (b === null || b === undefined) return false;

        return Math.abs(Number(a) - Number(b)) < 0.005;
    }

    // Solo cantidades: dígitos, un punto y 2 decimales, hasta 999,999.99 (el tope de ordAmount).
    declareClean(raw) {
        const [whole, ...rest] = String(raw || '').replace(/[^\d.]/g, '').split('.');
        const int = whole.replace(/^0+(?=\d)/, '').slice(0, 6);

        return rest.length ? `${int || '0'}.${rest.join('').slice(0, 2)}` : int;
    }

    // El total declarado al pie (en la corrección, también lo Esperado y la diferencia). Al escribir, el aviso rojo del pie (si lo había) regresa a la ayuda.
    declarePaint() {
        const inputs = this.declareInputs().toArray();
        const total  = inputs.reduce((sum, el) => sum + (this.declareValue(el) || 0), 0);

        $('#td_declare_total').text(money(ordRound(total)));

        if (this.decl && this.decl.fix) this.declareGap(inputs);

        if ($('#td_declare_hint').hasClass('is-bad')) this.declareHint();
    }

    /*  Corregir turno: lo Esperado de cada forma con cómo va lo escrito (Cuadra,
        Sobra $X, Falta $X o Sin declarar) y, al pie, la diferencia del turno con
        la regla del cierre: lo vacío no cuenta. */
    declareGap(inputs) {
        let gap = 0;
        let any = false;

        this.decl.list.forEach((m, i) => {
            const value = this.declareValue(inputs[i]);
            let tone    = 'none';
            let note    = 'Sin declarar';

            if (value !== null) {
                const diff = ordRound(value - m.expected);

                tone = this.diffTone(diff).tone;
                note = tone === 'ok' ? 'Cuadra' : `${tone === 'over' ? 'Sobra' : 'Falta'} ${money(Math.abs(diff))}`;
                gap += diff;
                any  = true;
            }

            $(`#td_declare .ord-declare-exp[data-i="${i}"]`).attr('class', `ord-declare-exp is-${tone}`).html(`${money(m.expected)}<small>${note}</small>`);
        });

        const look = any ? this.declTone(ordRound(gap)) : { tone: 'none', text: 'Sin declarar' };

        $('#td_declare_gap').attr('class', `is-${look.tone}`).text(look.text);
    }

    declareClose() {
        document.removeEventListener('keydown', this.declareKeys, true);
        $('#td_declare').remove();

        this.decl = null;
    }

    // «Cerrar turno» (F2): cierra el turno con lo declarado.
    async declareSave() {
        const d = this.decl;

        if (!d || this.saving) return;

        const inputs = this.declareInputs().toArray();
        const counts = {};
        let changed  = false;

        d.list.forEach((m, i) => {
            const value = this.declareValue(inputs[i]);

            counts[m.id] = value === null ? '' : value;

            if (!this.declSame(m.counted, value)) changed = true;
        });

        if (d.fix) return this.fixSave(d, counts, changed);

        const ok   = $('#td_declare button.ord-declare-ok').prop('disabled', true);
        const data = await this.send('#modalOrderTurnDesk', { opc: 'closeTurn', id: d.t.id, counts: JSON.stringify(counts), token: this.token }, 'No se cerró el turno');

        ok.prop('disabled', false);

        if (!data) return this.declarePick(d.pick);

        const t = d.t;

        this.declareClose();

        // send() vuelve a encender el botón: el turno ya no se cierra otra vez.
        $('#modalOrderTurnDesk button[data-desk="close"]').prop('disabled', true).attr('title', 'Este turno ya se cerró.');

        this.deskClosed = true;
        this.token      = ordToken();

        // data.day: el día ya cuenta este turno cerrado y «Cierre del día» se enciende (dayReady).
        this.sync(data.brief, true, data.day);

        // En Ventas el cliente del ticket regresa a «Público en general».
        if (typeof sale !== 'undefined' && sale && typeof sale.clearCustomer === 'function') sale.clearCustomer();

        // El selector y el ticket del mismo turno, ya cerrado (sello Cerrado, contado y diferencia).
        this.deskList(t.id, true);

        this.closeNext(t, data);
    }

    /*  «Guardar» (F2) de Corregir turno: sin cambios avisa en rojo al pie; si no,
        manda fixCount y guarda sin preguntar, como Soft. Después: d.done repinta
        donde se abrió (el visor de Cortes) y el aviso dice cómo quedó el turno.
        send() recibe la ventana misma: no hay botones de otra ventana que apagar. */
    async fixSave(d, counts, changed) {
        if (!changed) {
            this.declareHint('No cambiaste nada: escribe lo correcto en la forma de pago que estaba mal.', true);
            return this.declarePick(d.pick);
        }

        const ok   = $('#td_declare button.ord-declare-ok').prop('disabled', true);
        const data = await this.send('#td_declare', { opc: 'fixCount', id: d.t.id, counts: JSON.stringify(counts), token: d.token }, 'No se guardó la corrección');

        ok.prop('disabled', false);

        if (!data) return this.declarePick(d.pick);

        this.declareClose();

        if (d.done) d.done(data);

        this.fixNotice(d.t, data);
    }

    // Las palabras de Soft al guardar («Datos del turno actualizados») y cómo quedó el turno.
    fixNotice(t, data) {
        const gap = data.counted ? this.declTone(Number(data.gap)).text : 'Sin declarar';

        return alert({
            icon:  'success',
            title: data.message || 'Datos del turno actualizados',
            html:  `Turno ${esc(t.folio)} queda: <b>${esc(gap)}</b>`,
            timer: 2600
        });
    }

    // -- Cerrado --

    /*  El aviso de cerrado: la diferencia en grande y el faltante o sobrante de cada
        forma declarada (data.counts del ctrl, con lo esperado al cerrar). Lo que
        sigue (Aperturar turno, Cerrar el día) ya no va aquí: queda en el módulo,
        arriba de «Cerrar turno» (deskNextButtons). */
    closeNext(t, data) {
        const answer = alert({
            icon:     'success',
            title:    `Turno ${t.folio} cerrado`,
            html:     data.counted ? this.closeDiff(Number(data.gap)) + this.closeRows(data.counts || []) : this.closeBlind(),
            btn1:     true,
            btn1Text: 'Entendido'
        });

        // Los íconos del aviso (Swal ya pintó la ventana al llamarlo).
        if (window.lucide) lucide.createIcons();

        return answer;
    }

    /*  La diferencia dicha en palabras (01/12/2026, en lugar de la franja
        «Diferencia en caja»): «Sobran $X en caja», «Faltan $X en caja» o «La caja
        cuadra», y debajo qué quiere decir. Color de diffTone: verde cuadra, ámbar
        sobra, rojo falta. */
    closeDiff(gap) {
        const tone   = this.diffTone(gap);
        const amount = `<b>${money(Math.abs(gap))}</b>`;
        const look   = {
            ok:    ['La caja cuadra', 'Lo declarado es igual a lo esperado.'],
            over:  [`Sobran ${amount} en caja`, 'Se declaró más de lo esperado.'],
            short: [`Faltan ${amount} en caja`, 'Se declaró menos de lo esperado.']
        }[tone.tone];

        return `
            <div class="ord-close-diff is-${tone.tone}">
                <p class="ord-close-diff-msg">${look[0]}</p>
                <p class="ord-close-diff-sub">${look[1]}</p>
            </div>`;
    }

    // Sin declarar no hay diferencia: se dice qué queda guardado.
    closeBlind() {
        return `
            <div class="ord-close-diff is-blind">
                <p class="ord-close-diff-msg">Caja sin declarar</p>
                <p class="ord-close-diff-sub">Se guarda lo esperado.</p>
            </div>`;
    }

    // Un renglón de la tarjeta: la forma a la izquierda; a la derecha el monto y, debajo, su nota (faltante, sobrante o lo de antes).
    closeRow(label, value, note = '', tone = '') {
        const sub = note ? `<small${tone ? ` class="is-${tone}"` : ''}>${note}</small>` : '';

        return `<div class="ord-close-row"><span>${label}</span><span class="ord-close-amt"><b>${value}</b>${sub}</span></div>`;
    }

    // Lo declarado, una forma de pago por renglón (con su faltante o sobrante debajo, o «Sin declarar»), y el total declarado.
    closeRows(list) {
        const lines = list.map((m) => {
            if (m.counted === null) return this.closeRow(esc(m.name), '<i>Sin declarar</i>');

            const tone = this.declTone(Number(m.difference));

            return this.closeRow(esc(m.name), money(m.counted), tone.tone === 'ok' ? 'Cuadra' : tone.text, tone.tone);
        }).join('');
        const total = list.reduce((sum, m) => sum + (m.counted === null ? 0 : Number(m.counted)), 0);

        return `<div class="ord-close-rows">${lines}<div class="ord-close-row is-total"><span>Total declarado</span><span class="ord-close-amt"><b>${money(ordRound(total))}</b></span></div></div>`;
    }

    // -- Reabrir --

    reopenForm(t, closeCut) {
        closeCut();

        this.csModal({
            id:         'modalOrderTurnReopen',
            title:      `Reabrir turno ${t.folio}`,
            subtitle:   `Cerrado ${ordDate(t.closed_at, true)}${t.closed_by ? ' por ' + t.closed_by : ''}`,
            lucideIcon: 'rotate-ccw',
            width:      'max-w-lg',
            saveText:   'Reabrir turno',
            cancelText: 'Cancelar',
            info:       'El corte Z se rehace cuando lo vuelvas a cerrar.',
            json: [
                { id: 'tr_reason', lbl: 'Motivo de la reapertura', tipo: 'textarea', required: true, maxlength: 200, rows: 3, ph: 'Ej. Faltó registrar un pago en efectivo', class: 'w-full' }
            ],
            onSave: (values, close) => this.saveReopen(t, values, close)
        });

        $('#tr_reason').trigger('focus');
    }

    async saveReopen(t, values, close) {
        if (this.saving) return;

        const reason = String(values.tr_reason || '').trim();

        if (!reason) return this.warn('Escribe por qué se reabre el turno.');

        const data = await this.send('#modalOrderTurnReopen', { opc: 'reopenTurn', id: t.id, reason: reason }, 'No se reabrió el turno');
        if (!data) return;

        close();

        this.sync(data.brief, true);

        alert({ icon: 'success', title: data.message, timer: 1800 });
    }

    // -- Recalcular --

    // Rehace la foto del turno con sus pedidos de hoy. El ctrl vuelve a revisar permiso y día.
    async recalc(t, modal) {
        if (this.saving) return;

        const live = t.changed;
        const sure = await alert({
            icon:     'question',
            title:    `¿Recalcular el turno ${t.folio}?`,
            html:     `<p class="text-[14px] leading-6 mb-2">Vendido: <b>${money(t.total_sales)}</b> » <b>${money(live.total_sales)}</b><br>Esperado en caja: <b>${money(t.expected_cash)}</b> » <b>${money(live.expected_cash)}</b></p>`
                    + '<p class="text-[12px] mb-0">Lo contado no cambia: la diferencia se calcula contra el nuevo esperado. Queda anotado en el turno.</p>',
            btn1Text: 'Sí, recalcular',
            btn2Text: 'Revisar'
        });

        if (!sure || !sure.isConfirmed) return;

        const data = await this.send('#modalOrderTurn', { opc: 'recalcTurn', id: t.id, token: ordToken() }, 'No se recalculó el turno');
        if (!data) return;

        modal.close();

        alert({ icon: 'success', title: data.message, timer: 2200 });

        this.refresh();

        const fresh = await this.fetchTurn(t.id);

        if (fresh) this.cut(fresh);
    }

    // -- Impresion --

    // El papel del ticket con sus propios estilos (ORD_SHIFT_CSS). detail = modo Detallado.
    printCut(data, detail) {
        const t     = data.turn;
        const title = t.closed ? 'Corte Z' : 'Corte X';
        const css   = '@page { margin: 4mm; } html, body { margin: 0; background: #FFFFFF; } body { width: 300px; margin: 0 auto; }' + ORD_SHIFT_CSS;

        ordPrintDoc(`${title} turno ${t.folio}`, css, this.cutTicket(data, detail));
    }

    // Los estilos del ticket una sola vez en <head> para la vista previa (módulo y visor de Cortes).
    shiftCss() {
        if (!document.getElementById('ordShiftCss')) $('<style>', { id: 'ordShiftCss' }).text(ORD_SHIFT_CSS).appendTo('head');
    }

    /*  El ticket «Cierre x turno» de alpha (alpha/pedidos › shift-ticket.js),
        renglón por renglón: logo, empresa, sucursal, sello Cerrado / En curso,
        quién y cuándo abrió, formas de pago, total de caja, pedidos por estado y
        abonos de pedidos anteriores. Detallado (detail y data.shift) suma los
        pedidos del turno, los abonos con Debía · Abonó · Quedó y lo cobrado en
        otra sucursal. Suma lo que alpha no tenía: turno, quién cerró, esperado,
        contado y diferencia, y las reaperturas. Lo usan el módulo de cierre,
        printCut y el visor de Cortes. */
    cutTicket(data, detail) {
        this.shiftCss();

        const t       = data.turn;
        const company = data.company || data.branch || '';
        const initial = esc(String(company || 'H').charAt(0).toUpperCase());
        const shift   = detail && data.shift ? data.shift : null;
        const dash    = (v) => Math.abs(Number(v)) >= 0.005 ? money(v) : '-';
        const row     = (a, b, cls) => `<div class="sh-row${cls ? ' ' + cls : ''}"><span>${a}</span><span>${b}</span></div>`;

        // Sin logo, o si la imagen no carga, el círculo con la inicial (como alpha).
        const logo = data.logo
            ? `<div class="sh-logo"><img src="${esc(data.logo)}" alt="" onerror="this.parentNode.className='sh-logo sh-none'"><span>${initial}</span></div>`
            : `<div class="sh-logo sh-none"><span>${initial}</span></div>`;

        const branch = data.branch && data.branch !== company ? `<div class="sh-branch">${esc(data.branch)}</div>` : '';
        const stamp  = t.closed ? '<div class="sh-tag sh-closed">CERRADO</div>' : '<div class="sh-tag sh-live">EN CURSO</div>';

        // Formas de pago en mayúsculas, como alpha. Efectivo sale siempre, aunque no haya cobros.
        const methods = (t.methods || []).slice();

        if (!methods.some((m) => Number(m.is_cash) === 1)) methods.unshift({ name: 'Efectivo', amount: 0 });

        const pays = methods.map((m) => row(`${esc(String(m.name || 'Sin método').toUpperCase())}:`, dash(m.amount), 'sh-b')).join('');

        // Lo de caja que alpha no tenía. Contado y diferencia, solo con el turno cerrado.
        // Con declaración por forma de pago (t.counts del corte), cada forma con su faltante o
        // sobrante, en palabras de Soft; si no (turnos de antes), el efectivo contado.
        const counts  = t.closed && (t.counts || []).length ? t.counts : null;
        const counted = t.closed && !counts ? Number(t.counted_cash) : null;
        const cash    = row('EFECTIVO ESPERADO:', money(t.expected_cash), 'sh-b')
            + (counted === null ? '' : row('CONTADO:', money(counted), 'sh-b') + row('DIFERENCIA:', this.diffTone(ordRound(counted - Number(t.expected_cash))).text, 'sh-b'));

        const countBox = counts ? `
            <hr>
            <div class="sh-title">DECLARACIÓN DE CAJA</div>
            ${counts.map((m) => `
                ${row(`${esc(String(m.name).toUpperCase())}:`, m.counted === null ? 'SIN DECLARAR' : this.declTone(Number(m.difference)).text, 'sh-b')}
                <div class="sh-sub">Esperado ${money(m.expected)}${m.counted === null ? '' : ` · Declarado ${money(m.counted)}`}</div>`).join('')}` : '';

        // Conteo por estado de todo lo creado en el turno. Un corte cuya foto cambió no guarda conteos: guion.
        const count = (id) => {
            const s = (t.statuses || []).find((x) => Number(x.id) === id);

            return s && s.orders !== null ? Number(s.orders) : 0;
        };

        const created = [1, 2, 3, 4].reduce((sum, id) => sum + count(id), 0);
        const prev    = t.prev || {};

        const prevLine = Number(prev.orders) > 0 ? `
            <hr>
            ${row('ABONOS DE PED. ANTERIORES:', Number(prev.orders), 'sh-b')}
            <div class="sh-note">${Number(prev.settled)} liquidado${Number(prev.settled) === 1 ? '' : 's'} · ${Number(prev.pending)} con saldo</div>` : '';

        const reopens = t.reopen_reason
            ? `<hr><div class="sh-title">REAPERTURAS Y RECÁLCULOS</div><div class="sh-sub">${esc(t.reopen_reason).replace(/\n/g, '<br>')}</div>`
            : '';

        return `
            <div class="sh">
                <div class="sh-head">
                    ${logo}
                    <div class="sh-co">${esc(company)}</div>
                    ${branch}
                    <div class="sh-kind">PEDIDOS Y VENTAS</div>
                    <div class="sh-muted">Cierre x Turno</div>
                    ${stamp}
                </div>
                ${row('Turno:', esc(t.folio))}
                ${row('Aperturó:', esc(t.opened_by || 'N/A'))}
                ${row('Apertura:', ordDate(t.opened_at, true))}
                ${t.closed ? row('Cerró:', esc(t.closed_by || 'N/A')) + row('Cierre:', ordDate(t.closed_at, true)) : row('Corte al:', ordNow())}
                ${Number(t.opening_cash) > 0.005 ? row('Inicio de caja:', money(t.opening_cash)) : ''}
                <hr>
                ${shift ? this.shiftDetail(shift, row, dash) : ''}
                ${pays}
                <hr>
                ${row('TOTAL CAJA:', dash(t.collected), 'sh-b sh-big')}
                <hr>
                ${cash}
                ${countBox}
                <hr>
                ${row('NÚMERO DE PEDIDOS DEL TURNO:', created || '-', 'sh-b')}
                <div class="sh-gap"></div>
                ${row('PAGADOS:', count(3) || '-', 'sh-b')}
                ${row('PENDIENTES:', count(2) || '-', 'sh-b')}
                ${row('COTIZACIONES:', count(1) || '-', 'sh-b')}
                ${row('CANCELADOS:', count(4) || '-', 'sh-b')}
                ${prevLine}
                ${reopens}
                <div class="sh-foot">
                    <div>GRACIAS POR SU PREFERENCIA</div>
                    <div class="sh-brand">Huubie</div>
                    <div class="sh-stamp">Generado: ${ordNow()}</div>
                </div>
            </div>`;
    }

    // Las tres partes del Detallado de alpha. Cada una sale solo si tiene algo.
    shiftDetail(shift, row, dash) {
        const sum    = (list, key) => list.reduce((total, x) => total + Number(x[key] || 0), 0);
        const orders = shift.orders || [];
        const prev   = shift.prev || [];
        const cross  = shift.cross || [];
        let html     = '';

        // 1. Pedidos y ventas del turno: total (neto, con su descuento) y lo que se cobró de cada uno en este turno.
        if (orders.length) {
            html += `
                <div class="sh-title">PEDIDOS DEL TURNO</div>
                <div class="sh-cols sh-th"><span>FOLIO</span><span>TOTAL</span><span>ABONO</span></div>
                ${orders.map((o) => `
                    <div class="sh-cols"><b>${esc(o.folio)}</b><span>${this.netAmount(o)}</span><span class="sh-green">${dash(o.paid)}</span></div>
                    <div class="sh-sub">${esc(o.customer || (o.order ? 'Sin cliente' : 'Mostrador'))}</div>
                    ${this.discountNote(o)}`).join('')}
                ${row('TOTAL PEDIDOS', money(sum(orders, 'total')), 'sh-sum')}
                ${this.discountTotal(orders, row)}
                ${row('COBRADO EN TURNO', money(sum(orders, 'paid')), 'sh-green')}
                <hr>`;
        }

        // 2. Abonos a pedidos de otros turnos: cuánto debía, cuánto abonó aquí y cuánto quedó.
        if (prev.length) {
            html += `
                <div class="sh-title">ABONOS DE PEDIDOS ANTERIORES</div>
                ${prev.map((o) => `
                    <div class="sh-prev">
                        <div class="sh-row"><span>${esc(o.folio)}</span>${Number(o.left) <= 0 ? '<span class="sh-badge sh-ok">LIQUIDADO</span>' : '<span class="sh-badge sh-due">PENDIENTE</span>'}</div>
                        <div class="sh-sub">${esc(o.customer || 'Sin cliente')}</div>
                        ${o.origin ? `<div class="sh-sub">Origen: ${esc(o.origin)}</div>` : ''}
                        ${row('Debía', `${money(o.owed)} <small>de ${money(o.total)}</small>`, 'sh-sm')}
                        ${row('Abonó', money(o.paid), 'sh-sm sh-green')}
                        ${row('Quedó', money(o.left), 'sh-sm sh-sum')}
                    </div>`).join('')}
                ${row('TOTAL COBRADO', money(sum(prev, 'paid')), 'sh-sum sh-green')}
                <hr>`;
        }

        // 3. Lo que otra sucursal cobró de pedidos de este turno: no entra a esta caja.
        if (cross.length) {
            html += `
                <div class="sh-cross">
                    <div class="sh-b">COBRADO EN OTRA SUCURSAL</div>
                    <div class="sh-sub">No entra a tu caja (informativo).</div>
                    ${cross.map((o) => `
                        <div class="sh-cols"><b>${esc(o.folio)}</b><span>${money(o.amount)}</span></div>
                        <div class="sh-sub">${esc(o.customer || 'Sin cliente')} · Cobrado en: ${esc(o.branch || 'Otra sucursal')}</div>`).join('')}
                    ${row('Total en otra sucursal', money(sum(cross, 'amount')), 'sh-sum')}
                </div>
                <hr>`;
        }

        return html;
    }

    /*  Descuentos del Detallado, como el Corte Z de alpha (pedidos-cierre ›
        filaPedido): el folio con descuento lleva su importe original tachado
        encima del neto y, bajo el cliente, «Descuento: -$X». Al final de la
        lista, cuántos llevaron descuento y cuánto sumaron, sin cotizaciones ni
        cancelados (la misma regla que «Descuentos» del cierre del día). El total
        del folio ya es el neto (sale.total = subtotal - descuento). Lo usa
        también el cierre del día. */
    netAmount(o) {
        return Number(o.discount) >= 0.005
            ? `<span class="sh-net"><s>${money(o.subtotal)}</s>${money(o.total)}</span>`
            : money(o.total);
    }

    discountNote(o) {
        return Number(o.discount) >= 0.005 ? `<div class="sh-desc">Descuento: -${money(o.discount)}</div>` : '';
    }

    discountTotal(list, row, cls) {
        const off = list.filter((o) => Number(o.discount) >= 0.005 && ![1, 4].includes(Number(o.status_id)));

        if (!off.length) return '';

        return row(`DESCUENTOS (${off.length}):`, '-' + money(off.reduce((total, o) => total + Number(o.discount), 0)), cls);
    }

    // Cada pedido y cada cobro, uno por renglón. other = el texto para un abono de fuera.
    detailTicket(detail, other) {
        const sales    = detail.sales || [];
        const payments = detail.payments || [];
        const hour     = (at) => ordHour(String(at || '').slice(11, 16));
        const line     = (a, sub, b, off) => `<tr${off ? ' class="x"' : ''}><td>${a}<span class="s d">${sub}</span></td><td class="r">${b}</td></tr>`;

        const saleRows = sales.length
            ? sales.map((s) => line(
                `${esc(s.folio)} ${esc(s.customer || (s.order ? 'Sin cliente' : 'Mostrador'))}`,
                `${esc(s.status)} · ${hour(s.at)}`,
                money(s.total),
                [1, 4].includes(Number(s.status_id))
            )).join('')
            : line('Sin pedidos', '', money(0));

        const payRows = payments.length
            ? payments.map((p) => line(
                `${hour(p.at)} · ${esc(p.method)}`,
                `${p.folio ? `${esc(p.folio)} ` : ''}${esc(p.customer || 'Sin cliente')}${p.other ? ` · ${other}` : ''}`,
                money(p.amount)
            )).join('')
            : line('Sin cobros', '', money(0));

        return `
            <hr><h2>Pedidos y ventas (${sales.length})</h2><table>${saleRows}</table>
            <hr><h2>Cobros (${payments.length})</h2><table>${payRows}</table>`;
    }

    // -- Complements --

    async send(modal, payload, title) {
        this.saving = true;

        // .cs-modal-save en csModal; .cf-confirm en createCoffeeModalForm (abrir turno); data-desk en el módulo.
        const button = $(`${modal} .cs-modal-save, ${modal} .cf-confirm, ${modal} button[data-desk="close"]`).prop('disabled', true);
        const data   = await useFetch({ url: this._link, data: payload });

        this.saving = false;
        button.prop('disabled', false);

        if (data && data.status == 200) return data;

        const conflict = data && data.status == 409;

        alert({ icon: conflict ? 'warning' : 'error', title: title, text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });

        if (conflict) this.refresh();

        return null;
    }

    /*  Pregunta con el alertBox del framework, como promesa: { ok, value }.
        value = lo escrito si lleva campo (input). tone: emerald | amber | blue,
        el halo del ícono. El tema sigue a la página. Esc cancela sin llegar a la
        ventana de abajo (createCoffeeModalForm y csModal también lo escuchan).
        Sin campo, el foco va a «Sí»: Enter confirma. Lo usa también el cierre del día. */
    ask(opts) {
        const id    = opts.id || 'ordAsk';
        const dark  = $('body').hasClass('dark-mode');
        const tones = {
            emerald: dark ? ['bg-emerald-500/15', 'text-emerald-400'] : ['bg-emerald-50', 'text-emerald-600'],
            amber:   dark ? ['bg-amber-500/15', 'text-amber-400'] : ['bg-amber-50', 'text-amber-600'],
            blue:    dark ? ['bg-blue-500/15', 'text-blue-400'] : ['bg-blue-50', 'text-blue-600']
        };
        const tone  = tones[opts.tone] || tones.blue;
        const open  = $('#' + id);

        // Ya está abierta (doble Enter): la segunda no se encima ni deja a la primera sin respuesta.
        if (open.length && !open.find('.tf-ab-out').length) return Promise.resolve({ ok: false, value: '' });

        open.remove();

        return new Promise((resolve) => {
            let done = false;

            const finish = (ok, value) => {
                if (done) return;

                done = true;
                document.removeEventListener('keydown', onKey, true);
                resolve({ ok, value: value || '' });
            };

            const onKey = (e) => {
                if (e.key !== 'Escape') return;

                e.preventDefault();
                e.stopPropagation();
                $('#' + id).find('[data-ab-cancel]').trigger('click');
            };

            this.alertBox({
                ...opts,
                id:        id,
                type:      'confirm',
                theme:     dark ? 'dark' : 'light',
                iconBg:    tone[0],
                iconColor: tone[1],
                dual:      true,
                onOk:      (value) => finish(true, value),
                onCancel:  () => finish(false)
            });

            document.addEventListener('keydown', onKey, true);

            if (!opts.input) setTimeout(() => $('#' + id).find('[data-ab-ok]').trigger('focus'), 60);
        });
    }

    enterSaves(modal, input) {
        $(input).on('keydown', (e) => {
            if (e.key !== 'Enter') return;

            e.preventDefault();
            $(`${modal} .cs-modal-save, ${modal} .cf-confirm`).first().trigger('click');
        });
    }

    warn(text) {
        alert({ icon: 'warning', title: 'Falta un dato', text: text, btn1: true, btn1Text: 'Entendido' });
    }
}
