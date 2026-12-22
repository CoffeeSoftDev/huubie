/*  Pedidos › Ventas (pos-ventas): venta de mostrador, fase V1 del plan de Ventas.

    Hereda la captura de Pedidos (OrderForm) y su cobro (OrderPay). Aqui no hay
    fecha ni entrega: «Cobrar» (o F4) guarda la venta ya pagada en un solo paso.
    Sin propina. Hasta 5 tickets en espera viven en este
    navegador, por usuario y sucursal; al cobrar, el ticket queda vacio.
    Lo que se vende hoy se cierra hoy: cada ticket lleva su día (tk.day) y uno
    de otro día no vuelve al abrir Ventas (restoreTickets lo descarta).

    Credito y monedero (V3) salen del cliente elegido: opts.customers trae su
    saldo de monedero (wallet) y su credito: credit_on (puede comprar a credito),
    credit_open (sin tope) y credit (lo que le queda, si tiene tope). El monedero
    es un metodo de pago mas, solo si hay saldo. Si no paga todo, «¿Cómo queda
    el saldo?» deja lo que falte a crédito o aparta (opts.balance: anticipo
    mínimo y si el rol puede vender a crédito) y la venta queda pendiente.

    Tarjeta de lealtad (V4): se lee en «Cliente, tarjeta y nota» y vive en el
    ticket (tk.card). Si su tipo descuenta, ese es el descuento de la venta
    (no se suma otro); sus puntos van como dinero al monedero del cliente.
    Con dueño, la venta queda a nombre de ese cliente. Al cobrar se vuelve a
    leer por si la desactivaron o le cambiaron el tipo.

    El cobro (SalePay) es la misma ventana de pagos de Pedidos (OrderPay):
    una fila por forma de pago como Soft, con el cambio arriba, el monedero,
    cómo queda el saldo y la tarjeta de la venta. Abre con Efectivo cubriendo
    el total y, pagada completa, «Cobrar» cobra sin «¿Cobrar venta?»
    (SalePay.save); crédito y apartado sí preguntan. Debajo de las formas, «¿A dónde
    entra el dinero?»: el efectivo a la caja; tarjeta y transferencia a una
    cuenta bancaria de la empresa que se elige (o se da de alta) ahí mismo.

    Los avisos salen con alertBox, no con SweetAlert (SaleNotice).

    Descuento («Aplicar descuento» junto a Vaciar, o el botón de la partida):
    una sola ventana para la venta y para un producto (discountWindow). El de la
    venta vive en el ticket (tk.discount); el cobro ya no tiene el suyo, solo
    lo aplica (SalePay.discountCalc).

    Promociones (P2 a P5 de propuesta-promociones.html): opts.promotions trae
    las de hoy y PromoEngine (assets/components/promo-engine.js) hace la misma
    cuenta que el servidor. Cada render recalcula (refreshPromo): el renglón
    con promo lleva su etiqueta y su ahorro; un renglón con descuento manual o
    «Quitar promoción» (line.promo_off) no entra. La «por monto» es el
    descuento de la venta: en el cobro la quita el descuento manual, la
    tarjeta que descuenta o el premio. El cupón vive en el ticket (tk.coupon).
    Si el servidor calculó otra cosa responde 409 con las promos al día
    (promoRefresh) y el ticket se repinta. Cada 30 s se revisa si alguna
    empezó o terminó (promoTick).

    Ticket del kiosco (K1, kiosco.php; hoy sin botón, ver catalogActions):
    kioskTicket() abre por su folio (K15) lo que el cliente pidió en el kiosco.
    Sus productos entran al ticket (tk.kiosk guarda folio y número de llamado)
    y se cobra como cualquier venta; addSale manda kiosk_id y el servidor lo
    marca cobrado. Si el ticket se vacía, el enlace con el kiosco se suelta.

    Editar una venta (21/12/2026): Ventas › «Editar» pide la contraseña y abre
    ventas.php?editar=ID. La venta entra a un ticket con su folio (tk.edit:
    id, folio, version y lo cobrado antes) y se cobra otra vez; al confirmar
    va editSale en lugar de addSale y queda con el MISMO folio. Lo cobrado
    antes sale del corte al guardar. Sin tarjeta de lealtad. Cerrar o vaciar
    ese ticket deja la venta como estaba.

    Manda el ctrl (ctrl-ventas.php): aqui solo se arma la venta y se avisa
    antes de mandar. `orders` apunta a esta pantalla porque el turno y el
    cierre llaman orders.can(), orders.paintTurn() y orders.lsOrders(). */

let api = 'ctrl/ctrl-ventas.php';
let sale, orders, orderTurn, orderClosure, saleNotice;
let dataInit = {};

$(async () => {
    // Los avisos de esta página salen con alertBox, también los del cobro, el turno y el cierre (SaleNotice).
    saleNotice   = new SaleNotice(api, 'root');
    window.alert = (options) => saleNotice.show(options);

    dataInit     = (await useFetch({ url: api, data: { opc: 'init' } })) || {};
    orderTurn    = new OrderTurn('ctrl/ctrl-turno.php', 'root');
    orderClosure = new OrderClosure('ctrl/ctrl-cierre.php', 'root');
    sale         = new Sale(api, 'root');
    orders       = sale;

    // El selector de sucursal de la barra dice cuál tiene turno (navbar.showTurns).
    if (dataInit.turns && window.navbar && typeof navbar.showTurns === 'function') navbar.showTurns(dataInit.turns);

    sale.init();
});

// -- Sale --

class Sale extends OrderForm {

    // -- Initial --

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'Sale';
        this.tickets      = [];
        this.active       = 1;
        this.pay          = null;
        this.maxTickets   = 5;
        this.promo        = { lines: {} };
        this.promoBlocked = {};   // cliente => promos con límite que ya agotó (las dice el servidor con un 409)
        this.promoSig     = '';
        this.lastTap      = { id: null, at: 0 };   // último producto tocado en el catálogo (addProduct: sin doble clic seguido)
        this.actionsFirst = false;                 // Línea libre y pantalla completa siguen a la derecha del buscador
    }

    async init() {
        if (dataInit.status != 200) return this.blocked(dataInit.message || 'No se pudo cargar Ventas. Recarga la página.');
        if (!this.canSell('create')) return this.blocked('Tu rol no tiene permiso para cobrar ventas en esta sucursal.');
        if (!(await this.loadOptions())) return this.blocked('No se pudo abrir la venta. Recarga la página.');

        this.pay = new SalePay(this._link, 'root');

        this.restoreTickets();
        orderTurn.paintStrip(true);
        this.paintTurn();
        this.focusSearch();

        // Ventas › «Editar»: llega con ?editar=ID (ya con la contraseña).
        this.editFromUrl();

        // Al entrar a la pantalla completa del navegador ya no hace falta la de la página (toggleFull).
        $(document).off('fullscreenchange.sale webkitfullscreenchange.sale').on('fullscreenchange.sale webkitfullscreenchange.sale', () => {
            if (this.fullElement()) this.softFull = false;
            this.paintFull();
        });
        $(document).off('keydown.saleCharge').on('keydown.saleCharge', (e) => this.chargeKey(e));

        // Una promo con horario empieza o termina sola: el ticket se repinta si cambió algo.
        clearInterval(this.promoTimer);
        this.promoTimer = setInterval(() => this.promoTick(), 30000);
    }

    /*  F4 = el botón «Cobrar». Solo con la pantalla libre: con un modal, un aviso
        o la búsqueda de cliente abiertos la tecla es de ellos (en el cobro, F4
        abre el descuento). Botón apagado = la tecla no hace nada. */
    chargeKey(e) {
        if (e.key !== 'F4' || e.repeat || e.ctrlKey || e.altKey || e.metaKey || e.shiftKey) return;
        if ($('.cs-modal-bg, .cf-overlay, .swal2-container, [data-ab-backdrop], .select2-container--open').length) return;

        const button = $('#btnSaleCharge');

        if (!button.length) return;

        e.preventDefault();

        if (!button.prop('disabled')) this.charge();
    }

    async loadOptions() {
        if (this.loading) return false;

        this.loading = true;

        const data = await useFetch({ url: this._link, data: { opc: 'saleOptions' } });

        this.loading = false;

        if (!data || data.status != 200) {
            this.warnFail(data, 'No se pudo abrir la venta');
            return false;
        }

        this.opts = data;
        this.indexOptions();

        // Promociones: la hora del servidor y la categoría real de cada producto (category_id es la del grupo por nombre).
        this.clock      = window.PromoEngine ? PromoEngine.clock(data.clock) : null;
        this.productCat = new Map((data.products || []).map((p) => [Number(p.id), Number(p.category_own) || 0]));

        orderTurn.sync(data.turn, false, data.day);

        return true;
    }

    // -- Interface --

    // sale-pos: colores del tema oscuro como la captura de alpha, solo aquí (order.css).
    layout() {
        super.layout();

        $('#posOrderHost').addClass('sale-pos');
    }

    // Ventas no tiene «Volver a pedidos»: aquí solo se pinta la franja de caja.
    // El cambio a Pedidos va en la franja: «Ir a Pedidos» (components/caja-strip.js).
    backButton() {
        orderTurn.paintStrip(true);
    }

    // El catálogo es el de OrderForm (mismo diseño en Pedidos); aquí solo cambian las acciones.
    // posCatalog rehace #posOrderCatalogMain: el aviso de turno se vuelve a montar (paintLocks).
    catalog() {
        super.catalog();
        this.paintFull();
        this.paintLocks();
    }

    // Ventas no tiene «Pastel personalizado». «Ticket del kiosco» (kioskTicket) está oculto.
    catalogActions() {
        const actions = [
            {
                id:      'btnOrderFree',
                text:    'Línea libre',
                icon:    'pencil-line',
                onClick: () => this.free()
            }
        ];

        // Solo si el navegador la permite (iPhone no la tiene; iPad, con prefijo webkit).
        if (document.fullscreenEnabled || document.webkitFullscreenEnabled) {
            actions.push({
                id:      'btnSaleFull',
                text:    'Pantalla completa',
                icon:    'maximize',
                onClick: () => this.toggleFull()
            });
        }

        return actions;
    }

    ticket() {
        const user = dataInit.user || {};
        const edit = this.currentTicket() ? this.currentTicket().edit : null;

        this.ticketBox = this.posTicket({
            parent:   'posOrderTicket',
            id:       'posOrderTk',
            title:    edit ? `Editando venta V${edit.folio}` : `Venta · Ticket ${this.active}`,
            subtitle: user.name ? `Sucursal ${this.opts.branch} · Atiende ${user.name}` : `Sucursal ${this.opts.branch}`,
            tag:      '',
            icon:     'receipt-text',
            section:  { title: 'Cliente, tarjeta y nota', icon: 'user', open: false },
            launcher: { parent: 'posOrderLauncher', text: 'Ver venta' }
        });

        this.ticketTabs();
        this.paintKioskTag();
    }

    // Pestañas de tickets en espera, arriba del ticket. posTicket() vacía el panel
    // cada vez que se llama: por eso se vuelven a montar justo después de él.
    ticketTabs() {
        $('#posOrderTicket').prepend($('<div>', { id: 'saleTabsHost', class: 'shrink-0 mb-[8px]' }));

        this.createLayout({
            parent: 'saleTabsHost',
            design: false,
            data: {
                id:    'saleTabs',
                class: 'flex items-center gap-[8px] min-w-0',
                container: [
                    {
                        type:  'div',
                        id:    'saleTabsList',
                        class: 'flex-1 min-w-0'
                    },
                    {
                        type:  'div',
                        id:    'saleTabsAdd',
                        class: 'shrink-0'
                    }
                ]
            }
        });

        this.coffeeForm({
            parent:       'saleTabsAdd',
            id:           'formSaleTabs',
            class:        'flex',
            showRequired: false,
            json: [
                {
                    opc:       'button',
                    id:        'btnSaleTabAdd',
                    class:     'col-12',
                    text:      'Ticket',
                    icon:      'icon-plus',
                    color_btn: 'outline',
                    onClick:   () => this.addTab()
                }
            ]
        });

        this.paintTabs();
        this.paintLocks();
    }

    ticketForm() {
        const tk    = this.currentTicket();
        const card  = tk.card;
        const json  = [
            {
                opc:      'select',
                id:       'of_customer_id',
                lbl:      'Cliente',
                class:    'col-8',
                select2:  true,
                selected: 'Público en general',
                data:     this.opts.customers || [],
                value:    tk.customer_id
            },
            {
                opc:       'button',
                id:        'btnOfCustomer',
                class:     'col-4',
                text:      'Nuevo',
                icon:      'icon-user-add',
                color_btn: 'outline',
                onClick:   () => this.customer()
            },
            {
                opc:         'input',
                id:          'of_card',
                lbl:         'Tarjeta de lealtad',
                class:       'col-8',
                required:    false,
                placeholder: 'Lee o escribe el número',
                value:       card ? card.number : '',
                disabled:    !!card
            },
            {
                opc:       'button',
                id:        'btnOfCard',
                class:     'col-4',
                text:      card ? 'Quitar' : 'Leer',
                icon:      'icon-credit-card',
                color_btn: 'outline',
                onClick:   () => this.readCard()
            }
        ];

        if (card) json.push({ opc: 'p', id: 'of_card_hint', class: 'col-12', text: '' });

        // Cupón: solo si hoy hay promociones con clave (o el ticket ya trae uno).
        if (tk.coupon || this.hasCoupons()) {
            json.push(
                {
                    opc:         'input',
                    id:          'of_coupon',
                    lbl:         'Cupón',
                    class:       'col-8',
                    required:    false,
                    placeholder: 'Escribe la clave',
                    value:       tk.coupon || '',
                    disabled:    !!tk.coupon
                },
                {
                    opc:       'button',
                    id:        'btnOfCoupon',
                    class:     'col-4',
                    text:      tk.coupon ? 'Quitar' : 'Aplicar',
                    icon:      'icon-tag',
                    color_btn: 'outline',
                    onClick:   () => this.toggleCoupon()
                }
            );
        }

        json.push({
            opc:         'textarea',
            id:          'of_note',
            lbl:         'Nota',
            class:       'col-12',
            rows:        2,
            required:    false,
            placeholder: 'Ej. Para llevar, sin cubiertos',
            value:       tk.note
        });

        $('#posOrderTkForm').empty();

        this.coffeeForm({
            parent:       'posOrderTkForm',
            id:           'formOrderTicket',
            class:        'grid grid-cols-12 gap-x-[10px] gap-y-[2px]',
            showRequired: false,
            json:         json
        });

        $('#of_note').attr('maxlength', 255);

        this.customerSearch();

        // El lector de código de barras escribe el número y manda Enter.
        $('#of_card')
            .attr({ maxlength: 40, autocomplete: 'off', autocapitalize: 'characters', spellcheck: 'false' })
            .on('keydown', (e) => {
                if (e.key !== 'Enter') return;

                e.preventDefault();
                e.stopPropagation();
                this.readCard();
            });

        $('#of_coupon')
            .attr({ maxlength: 20, autocomplete: 'off', autocapitalize: 'characters', spellcheck: 'false' })
            .on('keydown', (e) => {
                if (e.key !== 'Enter') return;

                e.preventDefault();
                e.stopPropagation();
                this.toggleCoupon();
            });

        // Buscar cliente y «Nuevo»: apagados sin turno o con tarjeta con dueño (paintLocks).
        this.paintLocks();

        $('#formOrderTicket').on('change input', () => {
            this.refreshSummary();
            this.persistTickets();
        });

        // Las promos con límite por cliente dependen de quién compra: el ticket se recalcula.
        $('#of_customer_id').on('change', () => this.renderLines());

        this.refreshSummary();
    }

    /*  Buscar cliente: si lo escrito no está en la lista, en lugar de «No se
        encontraron resultados» sale «Agregar cliente «…»» (OrderForm, igual que
        en Nuevo pedido). Mismos ajustes de select2 que pone coffeeForm.
        Con un cliente elegido sale la × (o Supr / Retroceso con el foco en el
        campo): lo quita y el ticket regresa a «Público en general» (valor '0',
        la opción que pone coffeeForm con «selected»). */
    customerSearch() {
        const select = $('#of_customer_id');

        if (!select.data('select2')) return;

        select.select2('destroy').select2({
            theme:       'bootstrap-5',
            width:       '100%',
            placeholder: { id: '0', text: 'Público en general' },
            allowClear:  true,
            language:    { noResults: () => this.addCustomerOption() }
        });

        // Al quitarlo, select2 abre la lista en el mismo tic: aquí solo se quita.
        select
            .on('select2:clear', () => {
                select.data('saleCleared', true);
                setTimeout(() => select.removeData('saleCleared'));
            })
            .on('select2:opening', (e) => {
                if (!select.data('saleCleared')) return;

                select.removeData('saleCleared');
                e.preventDefault();
            });

        this.enterAddsCustomer();
    }

    refreshSummary() {
        const note    = String($('#of_note').val() || '').trim();
        const account = this.customerAccount();
        const card    = this.currentTicket().card;
        const parts   = [this.customerName()];

        if (card) parts.push(`Tarjeta ${card.type}`);
        if (this.currentTicket().coupon) parts.push(`Cupón ${this.currentTicket().coupon}`);
        if (account && account.wallet > 0.005) parts.push(`Monedero ${money(account.wallet)}`);
        if (account && account.creditOpen) parts.push('Con crédito');
        else if (account && account.creditOn && account.credit > 0.005) parts.push(`Crédito ${money(account.credit)}`);
        if (note) parts.push('Con nota');

        $('#posOrderTkSummary').text(parts.join(' · '));

        if (card) $('#of_card_hint').text(this.cardHint(card));
    }

    onEscape(e) {
        if (e.key !== 'Escape' || this.s2Open) return;
        if ((window.Swal && Swal.isVisible()) || $('[data-ab-backdrop]').length) return;

        const sub = $('#modalOrderProduct, #modalOrderFree, #modalOrderCustomer, #modalSaleDiscount').last();

        if (sub.length) {
            sub.find('.cs-modal-cancel').trigger('click');
            return;
        }

        if ($('.cs-modal-bg, .cf-overlay').length) return;

        $('body').removeClass('pos-tk-open');
    }

    // sale-lines: estilo de la partida en Ventas (order.css). typing: la cantidad se escribe.
    // stepDelete false: el «−» no se vuelve bote; con cantidad 1 queda apagado.
    renderLines() {
        // Ticket del kiosco sin productos: ya no se cobra ese ticket con esta venta.
        const tk = this.currentTicket();

        if (tk && tk.kiosk && !this.lines.length) {
            tk.kiosk = null;
            this.paintKioskTag();
        }

        // Sin productos tampoco queda el descuento de la venta.
        if (tk && !this.lines.length) tk.discount = null;

        this.refreshPromo();

        this.posTicketLines({
            parent:     'posOrderTkLines',
            id:         'posOrderLines',
            class:      'sale-lines',
            json:       this.lines.map((line, i) => this.lineView(line, i)),
            empty:      this.emptyLines(),
            typing:     true,
            stepDelete: false,
            onUpdate:   (index, quantity) => this.setQuantity(index, quantity),
            onEdit:     (index) => this.editLine(index),
            onDelete:   (index) => this.removeLine(index),
            onDiscount: (index) => this.discountLine(index),
            onPreview:  (index) => this.previewLine(index)
        });

        this.flash = -1;
        this.renderTotals();
    }

    // La foto de la partida abre la vista previa del catálogo (sin «Agregar»: ya está en la venta).
    // Si el producto ya no está en el catálogo, se edita la partida como antes.
    previewLine(index) {
        const line = this.lines[index];
        const done = line && line.type === 'product' && this.catalogView && this.catalogView.preview(line.product_id);

        if (!done) this.editLine(index);
    }

    // La partida con descuento o promoción lo dice debajo del nombre y su importe ya va neto.
    // Si el producto tiene foto, va en el cuadro de la partida en vez del ícono.
    lineView(line, i) {
        const view  = super.lineView(line, i);
        const off   = this.lineOff(line);
        const promo = this.linePromo(line);
        const photo = line.type === 'product' ? this.photos[line.product_id] : null;

        if (photo && photo.image) {
            view.image         = photo.image;
            view.imageFallback = photo.fallback;
        }

        // Promoción: la etiqueta («2x1») en el chip y el ahorro debajo; tocarlo ofrece quitarla.
        if (promo && promo.amount > 0) {
            view.chip = { tone: 'amber', text: promo.label };
            view.sub.push({ tone: 'discount', icon: 'ticket-percent', text: `${promo.name} −${money(promo.amount)}`, onClick: () => this.promoLineMenu(i) });
            view.amount = money(this.round2(this.unitPrice(line) * line.quantity - promo.amount));
        }

        if (line.promo_off && !line.discount) {
            view.sub.push({ tone: 'note', icon: 'rotate-ccw', text: 'Sin promoción · volver a aplicar', onClick: () => this.restorePromo(i) });
        }

        if (off <= 0) return view;

        const d    = line.discount;
        const rate = d.mode === 'percent' ? ` (${d.value} %)` : '';

        view.sub.push({ tone: 'discount', icon: 'tag', text: `Descuento −${money(off)}${rate} · ${d.reason}` });
        view.amount     = money(this.round2(this.unitPrice(line) * line.quantity - off));
        view.discounted = true;

        return view;
    }

    renderTotals() {
        const count    = this.lines.length;
        const pieces   = this.lines.reduce((sum, line) => sum + line.quantity, 0);
        const gross    = this.round2(this.lines.reduce((sum, line) => sum + this.unitPrice(line) * line.quantity, 0));
        const lineOffs = this.round2(this.lines.reduce((sum, line) => sum + this.lineOff(line), 0));
        const promos   = this.round2(this.lines.reduce((sum, line) => sum + this.promoOff(line), 0));
        const subtotal = this.saleTotal();
        const card     = this.currentTicket().card;
        const base     = this.cardBase();
        const off      = card && count ? this.cardOff(base, card) : 0;
        // Descuento de la venta (Aplicar descuento): con la tarjeta que descuenta no entra; si entra, quita la promo por monto.
        const sd       = count && this.saleDiscountOk() ? this.currentTicket().discount : null;
        const sdFail   = sd ? this.saleDiscountFail(sd) : '';
        const sdOff    = sd && !sdFail ? this.saleOff(sd) : 0;
        const order    = count && !sdOff ? this.orderPromo(subtotal) : null;
        const total    = this.round2(subtotal - off - sdOff - (order ? order.amount : 0));
        const saved    = this.round2(lineOffs + promos + off + sdOff + (order ? order.amount : 0));
        const items    = count === 0 ? 'Sin productos' : `${count} ${count === 1 ? 'partida' : 'partidas'} · ${pieces} ${pieces === 1 ? 'pieza' : 'piezas'}`;
        const caption  = saved > 0 ? `${items} · ahorra ${money(saved)}` : items;
        const json     = [];

        /*  Siempre la cuenta completa: subtotal (precio × cantidad, antes de
            descuentos), cada descuento que haya (promociones, por producto, de
            la tarjeta, la promo por monto) o «Descuento $0.00», y abajo el total.
            posTicketTotals escribe text y value como texto: no van con esc(). */
        json.push({ text: 'Subtotal', value: money(gross), tone: 'muted' });

        if (promos > 0)   json.push({ text: 'Promociones', value: '−' + money(promos), tone: 'discount' });
        if (lineOffs > 0) json.push({ text: 'Descuento por producto', value: '−' + money(lineOffs), tone: 'discount' });

        if (off > 0) {
            const over = base + 0.005 < subtotal ? ` sobre ${money(base)}` : '';

            json.push({ text: `Tarjeta ${card.type} · ${card.discount_percent} %${over}`, value: '−' + money(off), tone: 'discount' });
        }

        // Si ya no cabe (se quitaron productos, cambió el motivo) se dice aquí y el cobro explica por qué.
        if (sd) {
            json.push(sdFail
                ? { text: `Descuento · ${sd.reason}`, value: 'No aplica', tone: 'muted' }
                : { text: `Descuento · ${sd.reason}${sd.mode === 'percent' ? ` (${sd.value} %)` : ''}`, value: '−' + money(sdOff), tone: 'discount' });
        }

        if (order) json.push({ text: `Promoción ${order.name}`, value: '−' + money(order.amount), tone: 'discount' });
        if (lineOffs <= 0 && off <= 0 && promos <= 0 && !order && !sd) json.push({ text: 'Descuento', value: money(0), tone: 'muted' });

        const actions = [
            {
                id:       'btnSaleClear',
                text:     '',
                icon:     'trash-2',
                class:    'ghost sale-tk-icon',
                disabled: !count,
                onClick:  () => this.clearSale()
            }
        ];

        // Aplicar descuento: chico, junto a Vaciar. Abre la ventana de la venta (discountSale).
        actions.push({
            id:       'btnSaleDiscount',
            text:     '',
            icon:     'tag',
            class:    'ghost sale-tk-icon',
            disabled: !count,
            onClick:  () => this.discountSale()
        });

        actions.push({
            id:       'btnSaleCharge',
            text:     'Cobrar',
            icon:     'banknote',
            class:    'ok',
            disabled: !count,
            onClick:  () => this.charge()
        });

        this.posTicketTotals({
            parent:  'posOrderTkFoot',
            id:      'posOrderTotals',
            json:    json,
            total:   { label: 'Total', caption: caption, value: money(total) },
            after:   [],
            actions: actions
        });

        $('#btnSaleClear').attr({ title: 'Vaciar venta', 'aria-label': 'Vaciar venta' });
        $('#btnSaleDiscount').attr({ title: 'Aplicar descuento', 'aria-label': 'Aplicar descuento' });
        $('#btnSaleCharge').attr({ title: 'Cobrar (F4)', 'aria-keyshortcuts': 'F4' }).append('<span class="sale-key" aria-hidden="true">F4</span>');

        $('#posOrderTkLauncherCount').text(pieces);
        $('#posOrderTkLauncherTotal').text(money(total));
        $(`#tab-saleTk${this.active} .sale-tab-count`).text(pieces);

        this.paintPromoPill(order);
        this.persistTickets();
    }

    // La venta siempre se pinta, sin nada encima. Sin turno no deja agregar productos
    // ni cobrar: turnReady() pide abrirlo. El turno y el cierre llaman orders.paintTurn()
    // en cada cambio. this.pay: init() ya terminó.
    paintTurn() {
        if (!this.pay) return;

        if (!$('#posOrderHost').length) this.open();

        this.paintLocks();
    }

    /*  Sin turno de hoy, como en Pedidos: en lugar del catálogo el aviso (turnGate) y
        en el ticket no entra cliente ni ticket nuevo. Apagados con su porqué (ordLock):
        «+ Ticket», buscar cliente, «Nuevo» y leer tarjeta (una tarjeta con dueño
        también pone cliente). Una tarjeta ya puesta se puede quitar. Los tickets que
        ya están se siguen viendo; su lista vacía dice que falta el turno.
        Con tarjeta con dueño el cliente tampoco cambia. */
    paintLocks() {
        const ready = this.hasTurn();
        const tk    = this.currentTicket();
        const card  = !!(tk && tk.card);
        const owned = card && !!tk.card.customer_id;
        const edit  = !!(tk && tk.edit);
        const why   = 'Abre un turno de caja para usarlo.';

        ordLock('btnSaleTabAdd', !ready, why);
        ordLock('btnOfCustomer', !ready || owned, ready ? '' : why);
        // Una venta que se edita no lleva tarjeta de lealtad (sus puntos y sellos no se recalculan).
        ordLock('btnOfCard', (!ready && !card) || (edit && !card), edit ? 'Una venta que se edita no lleva tarjeta de lealtad.' : why);

        $('#of_customer_id').prop('disabled', !ready || owned);
        $('#of_card').prop('disabled', !ready || card || edit);
        $('#posOrderTkForm').toggleClass('sale-noturn', !ready);

        $('#posOrderLines .pos-tkl-empty-text').text(this.emptyLines().text);

        this.turnGate(ready);
    }

    // La lista vacía: sin turno no se invita a tocar productos.
    emptyLines() {
        return this.hasTurn()
            ? { title: 'Venta vacía', text: 'Toca un producto o búscalo con Ctrl K.' }
            : { title: 'Venta vacía', text: 'Abre un turno de caja para agregar productos.' };
    }

    /*  El aviso en el lugar del catálogo (.ord-gate, el mismo de la espera de
        Pedidos): solo el estado del turno, sin botón; el turno se abre o se
        cierra en la franja de caja. Con turno de hoy se quita y vuelve el catálogo. */
    turnGate(ready) {
        let box = $('#saleTurnGate');

        $('#posOrderCatalogList').toggle(ready);

        if (ready) return box.remove();
        if (!$('#posOrderCatalogMain').length) return;

        const gate = this.gateInfo();

        if (!box.length) box = $('<div>', { id: 'saleTurnGate', class: 'ord-gate' }).appendTo('#posOrderCatalogMain');

        box.html(`
            <span class="ord-gate-icon"><i data-lucide="${gate.icon}"></i></span>
            <p class="ord-gate-title">${esc(gate.title)}</p>
            <p class="ord-gate-text">${esc(gate.text)}</p>`);

        if (window.lucide) lucide.createIcons({ root: box[0] });
    }

    // Qué dice el aviso, en el orden de la franja: turno de otro día, día cerrado, día pendiente o sin turno.
    gateInfo() {
        const turn    = dataInit.turn;
        const day     = dataInit.day || {};
        const pending = orderTurn.blockedDay();
        const can     = this.can('create');

        if (turn) {
            return { icon: 'history', title: `Turno ${turn.folio} de otro día`, text: can ? 'Ciérralo y abre el de hoy para vender.' : 'Lo cierra quien cobra, en caja.' };
        }

        if (day.closed) {
            return { icon: 'calendar-x', title: 'Día cerrado', text: 'El día de hoy ya se cerró. Hoy no se abre otro turno.' };
        }

        if (pending) {
            return { icon: 'calendar-clock', title: `Falta cerrar el ${ordDate(pending).slice(0, 5)}`, text: can ? 'Cierra ese día y luego abre el turno de hoy.' : 'El cierre lo hace quien cobra.' };
        }

        return { icon: 'lock', title: 'Sin turno abierto', text: can ? 'Abre un turno de caja para vender en mostrador.' : 'El turno se abre en caja. Pídeselo a quien cobra.' };
    }

    // El botón de pantalla completa dice en qué estado está (ícono y título).
    // En pantalla completa también se esconden la barra de arriba y el rail (order.css › body.sale-full).
    paintFull() {
        const button = $('#btnSaleFull');
        const on     = !!this.fullElement() || !!this.softFull;

        $('body').toggleClass('sale-full', on);

        if (!button.length) return;

        const label = on ? 'Salir de pantalla completa' : 'Pantalla completa';

        button.attr({ title: label, 'aria-label': label });
        button.children('svg, i').replaceWith($('<i>', { 'data-lucide': on ? 'minimize' : 'maximize', 'aria-hidden': 'true' }));

        if (window.lucide) lucide.createIcons({ root: button[0] });
    }

    paintTabs() {
        if (!$('#saleTabsList').length) return;

        this.tabLayout({
            parent:          'saleTabsList',
            id:              'saleTabList',
            type:            'button',
            theme:           'light',
            class:           'max-w-full',
            renderContainer: false,
            json: this.tickets.map((t) => ({
                id:      `saleTk${t.n}`,
                tab:     this.tabLabel(t),
                active:  t.n === this.active,
                onClick: () => this.switchTo(t.n)
            }))
        });

        $('#saleTabList .sale-tab-x').on('click', (e) => {
            e.stopPropagation();
            this.closeTab(Number($(e.currentTarget).data('n')));
        });
    }

    tabLabel(t) {
        const pieces = t.lines.reduce((sum, line) => sum + line.quantity, 0);

        const name   = t.edit ? `V${esc(t.edit.folio)}` : `Ticket ${t.n}`;

        return `${name}<span class="sale-tab-count">${pieces}</span><span class="sale-tab-x" data-n="${t.n}" title="Cerrar ticket ${t.n}">×</span>`;
    }

    blocked(message, text = 'Si crees que es un error, pide acceso a quien administra Huubie.') {
        this.createLayout({
            parent: 'root',
            design: false,
            data: {
                id:    'blockedSale',
                class: 'ord-aviso',
                container: [
                    {
                        type:  'i',
                        class: 'icon-lock text-[22px]'
                    },
                    {
                        type:  'div',
                        class: 'flex flex-col',
                        children: [
                            { type: 'p', class: 'ord-aviso-titulo', text: message },
                            { type: 'p', class: 'ord-aviso-texto', text: text }
                        ]
                    }
                ]
            }
        });
    }

    /*  Pantalla completa del navegador (como F11). Se pide para la página entera:
        los modales del cobro cuelgan de <body> y así siguen a la vista.
        Con el teclado tomado (Chrome / Edge) un Esc cierra el modal sin sacar de
        la pantalla completa; para salir, el mismo botón o Esc sostenido.
        iPad (Firefox, iPadOS 18): dice que la permite, pero la rechaza o no
        responde. Si en 1 s no entró, queda la de la página (softFull): solo se
        esconden la barra de arriba y el rail; las barras del navegador siguen. */
    toggleFull() {
        const doc = document;

        if (this.fullElement()) {
            (doc.exitFullscreen || doc.webkitExitFullscreen).call(doc);
            return;
        }

        if (this.softFull) {
            this.softFull = false;
            this.paintFull();
            return;
        }

        const root = doc.documentElement;
        const ask  = root.requestFullscreen || root.webkitRequestFullscreen;
        let   done = false;

        // Una sola vez por toque: el rechazo y el plazo de 1 s no se pisan.
        const soft = () => {
            if (done) return;

            done = true;

            if (this.fullElement()) return;

            this.softFull = true;
            this.paintFull();
        };

        if (!ask) return soft();

        setTimeout(soft, 1000);

        // webkitRequestFullscreen no devuelve promesa (y a veces truena): por eso el try y Promise.resolve.
        try {
            Promise.resolve(ask.call(root))
                .then(() => {
                    if (this.fullElement()) done = true;
                    if (navigator.keyboard && navigator.keyboard.lock) navigator.keyboard.lock(['Escape']).catch(() => { });
                })
                .catch(soft);
        } catch (e) {
            soft();
        }
    }

    fullElement() {
        return document.fullscreenElement || document.webkitFullscreenElement || null;
    }

    // El formato es el del ticket de alpha: ordPrintTicket (pedido-detalle.js).
    printSale(t) {
        ordPrintTicket(t);
    }

    // -- CRUD --

    async charge() {
        if (!this.lines.length) return this.warn('Agrega al menos un producto.');
        if (!this.turnReady('cobrar')) return;

        if (!(this.opts.methods || []).length) {
            alert({
                icon:     'warning',
                title:    'Sin métodos de pago',
                text:     'La empresa no tiene métodos de pago activos.',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        if (this.charging) return;

        this.charging = true;

        const fresh = await this.freshCard();

        this.charging = false;

        if (!fresh) return;

        // Con la hora de ahora: una promo pudo empezar o terminar mientras se armaba la venta.
        this.renderLines();
        this.pay.openSale();
    }

    afterSale(data) {
        const t = data.ticket || {};

        this.syncAccount(data.customer);

        // Venta editada: también el cliente de antes cambió de saldo (monedero de regreso, crédito anulado).
        (data.accounts || []).forEach((a) => this.syncAccount(a));

        this.resetTicket();
        this.resetSearch();

        const change = Number(data.change) > 0.005
            ? `<p class="text-[12px] font-semibold uppercase tracking-wide mb-0">Cambio</p><p class="text-[32px] font-bold text-emerald-600 leading-tight mb-2">${money(data.change)}</p>`
            : '';

        const credit = Number(data.credit) > 0.005
            ? `<p class="text-[14px] text-amber-700 mb-0">A crédito <b>${money(data.credit)}</b></p>`
            : '';

        // Apartado: lo que resta y la fecha para recoger.
        const bal     = data.balance;
        const balance = bal
            ? `<p class="text-[14px] text-amber-700 mb-0">Apartado · resta <b>${money(bal.rest)}</b></p><p class="text-[12.5px] text-gray-500 mb-0">Recoger antes del ${esc(bal.date ? this.pay.dayText(bal.date) : '')}. Se entrega al liquidar.</p>`
            : '';

        const points = Number(data.points) > 0.005
            ? `<p class="text-[14px] text-emerald-700 mb-0">Puntos <b>${money(data.points)}</b> al monedero</p>`
            : '';

        // Sellos de la tarjeta: el premio canjeado, los que sumó y cómo quedó.
        const s      = data.stamps;
        const earned = s && s.earned > 0 ? `+${s.earned} ${s.earned === 1 ? 'sello' : 'sellos'} · ` : '';
        const told   = s && s.whatsapp && ['sent', 'simulated'].includes(s.whatsapp.status)
            ? `<p class="text-[12.5px] text-gray-500 mb-0">Completó un premio: le avisamos por WhatsApp${s.whatsapp.status === 'simulated' ? ' (simulado)' : ''}.</p>`
            : '';
        const have   = s && s.balance >= s.goal ? `<b>${s.balance}</b> sellos: premio listo` : (s ? `<b>${s.balance} de ${s.goal}</b> sellos` : '');
        const stamps = s
            ? `<p class="text-[14px] text-emerald-700 mb-0">${s.reward ? `Premio canjeado: <b>${esc(s.reward.name)}</b> · ` : ''}${earned}lleva ${have}</p>${told}`
            : '';

        // Nivel: con esta venta la tarjeta subió (Lealtad › Programa › Niveles). Si el nivel trae regalo, ya lo ganó.
        const lv    = data.level;
        const level = lv
            ? `<p class="text-[14px] text-emerald-700 mb-0">Su tarjeta subió a <b>${esc(lv.to)}</b>${lv.whatsapp && ['sent', 'simulated'].includes(lv.whatsapp.status) ? ` · le avisamos por WhatsApp${lv.whatsapp.status === 'simulated' ? ' (simulado)' : ''}` : ''}.</p>`
              + (lv.gift ? `<p class="text-[12.5px] text-gray-500 mb-0">Ganó <b>${esc(lv.gift)}</b>: se canjea en su próxima compra.</p>` : '')
            : '';

        // Regalo de nivel canjeado en esta venta: sus productos salieron en $0.
        const g    = data.gift;
        const gift = g
            ? `<p class="text-[14px] text-emerald-700 mb-0">Regalo canjeado: <b>${esc(g.name)}</b>${g.text ? ` · ${esc(g.text)}` : ''}</p>`
            : '';

        // Sin preguntar: el ticket sale a imprimir en ese momento y la venta nueva ya está abierta.
        // Lo cobrado (cambio, crédito, tarjeta) va en un aviso sin botones que se cierra solo.
        if (this.canSell('print')) this.printSale(t);

        const moment = this.loyaltyMoment(s, lv);

        alert({
            icon:  'success',
            title: data.message,
            html:  `${moment.html}${change}<p class="text-[14px] mb-0">${bal && bal.mode === 'layaway' ? 'Anticipo' : 'Cobrado'} <b>${money(t.charged)}</b></p>${credit}${balance}${points}${stamps}${gift}${level}`,
            timer: moment.html ? 4000 : 2500
        });

        // La tarjeta ya está en el aviso: sus iconos y, si completó el premio o subió de nivel, el confeti.
        if (moment.html && window.lucide) lucide.createIcons();
        if (moment.party) this.loyaltyConfetti(moment.party);

        this.focusSearch();
    }

    addTab() {
        if (this.tickets.length >= this.maxTickets) {
            alert({
                icon:     'info',
                title:    'Tickets en espera',
                text:     `Puedes tener hasta ${this.maxTickets} tickets abiertos a la vez.`,
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        let n = 1;

        while (this.tickets.some((t) => t.n === n)) n++;

        this.persistTickets();

        this.tickets.push(this.blankTicket(n));
        this.tickets.sort((a, b) => a.n - b.n);

        this.active = n;
        this.lines  = [];
        this.flash  = -1;

        this.paintTabs();
        this.ticket();
        this.ticketForm();
        this.renderLines();
        this.focusSearch();
    }

    switchTo(n) {
        if (n === this.active) return;

        this.persistTickets();

        this.active = n;
        this.lines  = this.currentTicket().lines.map((line) => ({ ...line }));
        this.flash  = -1;

        this.ticket();
        this.ticketForm();
        this.renderLines();
    }

    async closeTab(n) {
        const tk = this.tickets.find((t) => t.n === n);

        if (!tk) return;
        if (n === this.active) this.persistTickets();

        if (tk.lines.length || tk.edit) {
            const answer = await orderTurn.ask({
                id:          'saleAskCloseTab',
                icon:        'x-circle',
                tone:        'amber',
                title:       tk.edit ? '¿Dejar de editar esta venta?' : `¿Cerrar el ticket ${n}?`,
                detailHtml:  tk.edit ? 'Los cambios se pierden y la venta queda como estaba.' : 'Los productos de este ticket se pierden.',
                okLabel:     'Cerrar ticket',
                cancelLabel: 'Conservar'
            });

            if (!answer.ok) return;
        }

        const wasActive = n === this.active;

        this.tickets = this.tickets.filter((t) => t.n !== n);

        if (!this.tickets.length) this.tickets = [this.blankTicket(1)];

        if (wasActive) {
            this.active = this.tickets[0].n;
            this.lines  = this.currentTicket().lines.map((line) => ({ ...line }));
            this.flash  = -1;

            this.ticket();
            this.ticketForm();
            this.renderLines();
        }

        this.paintTabs();
        this.persistTickets();
    }

    async clearSale() {
        if (!this.lines.length) return;

        const what = this.currentTicket().card ? 'el cliente, la tarjeta y la nota' : 'el cliente y la nota';
        const edit = this.currentTicket().edit;

        const answer = await orderTurn.ask({
            id:          'saleAskClear',
            icon:        'trash-2',
            tone:        'amber',
            title:       '¿Vaciar la venta?',
            detailHtml:  edit
                ? `Se quitan los productos, ${what} del ticket. Ya no se edita la venta: queda como estaba.`
                : `Se quitan los productos, ${what} del ticket ${this.active}.`,
            okLabel:     'Vaciar',
            cancelLabel: 'Conservar'
        });

        if (answer.ok) this.resetTicket();
    }

    resetTicket() {
        const tk = this.currentTicket();

        tk.lines       = [];
        tk.customer_id = '';
        tk.note        = '';
        tk.card        = null;
        tk.coupon      = '';
        const edited = !!tk.edit;

        tk.kiosk       = null;
        tk.discount    = null;
        tk.edit        = null;
        tk.day         = this.today();

        this.lines = [];
        this.flash = -1;

        // Sin la venta que se editaba, el título y la pestaña vuelven a «Ticket n» (ticket() vuelve a montar las pestañas).
        if (edited) this.ticket();
        else        this.paintKioskTag();

        this.ticketForm();
        this.renderLines();
    }

    /*  Después de cobrar, el catálogo vuelve a como abrió: sin texto en el
        buscador y en la categoría «Todos» (su clic limpia también el texto).
        Sin categorías (una o ninguna) solo se borra el texto. */
    resetSearch() {
        const all = $('#posOrderCatalogListChips button[data-cat=""]');

        if (all.length) {
            all.trigger('click');
            $('#posOrderCatalogListChips').scrollLeft(0);
            return;
        }

        $('#posOrderCatalogListSearch').val('').trigger('input');
    }

    // Venta nueva (al abrir Ventas, «+ Ticket» o después de cobrar): el cursor en «Buscar producto».
    // Sin turno no hay catálogo y no se mueve nada.
    focusSearch() {
        const input = document.getElementById('posOrderCatalogListSearch');

        if (input && this.hasTurn()) input.focus({ preventScroll: true });
    }

    /*  Al cerrar el turno (OrderTurn.saveClose) el cliente de los tickets regresa
        a «Público en general». Una tarjeta con dueño pone su cliente: también se quita. */
    clearCustomer() {
        if (!this.pay) return;

        this.persistTickets();

        this.tickets.forEach((t) => {
            t.customer_id = '';

            if (t.card && t.card.customer_id) t.card = null;
        });

        this.ticketForm();
        this.persistTickets();
    }

    // -- Descuento: de la venta o de un producto --

    /*  Una sola ventana para los dos, con el formato de la de Pedidos
        (pedido-cobro.js › discWinHtml; 18/12/2026): 1 · por qué (el motivo y su
        tope), 2 · cómo (Porcentaje o Monto fijo), 3 · cuánto, y el resumen con
        en cuánto queda. Lo que está mal se dice en rojo bajo el importe.
        Abre desde el botón junto a Vaciar (a la venta) o desde el de la
        partida (a ese producto: su nombre va en el subtítulo, sin elegirlo).
        Mismas reglas de antes: tope del motivo y su permiso, sobre lo que suma la
        venta o sobre el importe de la partida; se vuelven a revisar en el cobro y
        en el servidor. El de la venta vive en el ticket (tk.discount) y el cobro
        lo trae ya escrito (SalePay.openSale). Con una tarjeta que descuenta, la
        venta no lleva otro: se descuenta por producto desde su renglón. Enter aplica. */
    discountSale() {
        if (!this.saleDiscountOk()) {
            return this.warn('La tarjeta de lealtad ya descuenta esta venta. Para descontar un producto, usa el botón de descuento de su renglón.');
        }

        this.discountWindow(null);
    }

    discountLine(index) {
        const line = this.lines[index];

        if (!line) return;

        // Un producto lleva promoción o descuento, no los dos: primero se ofrece quitar la promo.
        if (!line.discount && this.linePromo(line)) return this.promoLineMenu(index, true);

        this.discountWindow(index);
    }

    /*  index: la partida (descuento a ese producto) o null (a la venta).
        after: lo que sigue al cerrar la ventana (aplicar, quitar o cerrarla).
        Desde el cobro (SalePay.openDiscount) vuelve a abrir el cobro con el total nuevo. */
    discountWindow(index, after = null) {
        const reasons = this.opts.reasons || [];
        const line    = index === null ? null : this.lines[index];

        if (!this.lines.length) return this.warn('Agrega al menos un producto.');

        if (!reasons.length) {
            alert({ icon: 'info', title: 'Sin motivos de descuento', text: 'No hay motivos de descuento dados de alta para esta empresa.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        // Abre con el descuento que ya hay (de la partida o de la venta) o vacío en Porcentaje, como en Pedidos.
        const d      = line ? line.discount : this.currentTicket().discount;
        const back   = line && !d && line.promo_off;
        const picked = d ? d.reason_id : (reasons.length === 1 ? reasons[0].id : '');

        // auth: la autorización que ya trae el descuento (Cortesía). authView: qué pinta hoy #sd_auth.
        this.sd = { type: d ? d.mode : 'percent', index: line ? index : null, after: after, auth: d && d.auth ? d.auth : null, authView: '', busy: false };

        this.subModal({
            id:         'modalSaleDiscount',
            title:      'Aplicar descuento',
            subtitle:   ' ',
            lucideIcon: 'tag',
            width:      'max-w-[440px]',
            saveText:   'Aplicar descuento',
            action:     d ? { text: 'Quitar descuento', lucideIcon: 'x', onClick: () => this.removeDiscount() }
                      : back ? { text: 'Volver a la promoción', lucideIcon: 'ticket-percent', onClick: () => this.restorePromo(index) }
                      : null,
            body:       this.discountBody(picked, d ? d.value : ''),
            onSave:     (values, close) => this.saveDiscount(close)
        });

        const modal = $('#modalSaleDiscount');

        // csModal escapa el subtítulo: a qué se aplica, en negritas.
        modal.find('.cs-modal-title').next('p').html(line
            ? `Al producto: <b>${line.quantity} × ${esc(line.name)}</b>`
            : `A la venta: <b>Ticket ${Number(this.active)} · ${esc(this.customerName())}</b>`);

        modal.find('.cs-modal-save').prepend('<i data-lucide="check"></i>');

        // Cerrada a mano (X, Cancelar, fondo o Esc): también sigue con after.
        if (after) this.pay.onDismiss('modalSaleDiscount', () => this.afterDiscount());

        modal.on('click', 'button.pa-dw-seg-btn', (e) => {
            const type = String(e.currentTarget.dataset.type);

            if (type === this.sd.type) return;

            this.sd.type = type;
            this.paintDiscount();
            $('#sd_value').trigger('focus').trigger('select');
        });

        modal.on('input', '#sd_value', () => this.paintDiscount());

        // Cortesía es regalar: al elegirla queda en 100 % (se puede cambiar).
        modal.on('change', '#sd_reason', () => {
            const reason = this.discountReason();

            if (reason && String(reason.code).toUpperCase() === 'CORTESIA') {
                this.sd.type = 'percent';
                $('#sd_value').val('100');
            }

            this.paintDiscount();
            $('#sd_value').trigger('focus').trigger('select');
        });

        modal.on('input change', '#sd_auth_user, #sd_auth_key', () => $('#sd_alert').empty());

        modal.on('keydown', '#sd_value, #sd_auth_key', (e) => {
            if (e.key !== 'Enter') return;

            e.preventDefault();
            modal.find('.cs-modal-save').trigger('click');
        });

        this.paintDiscount();

        $(picked ? '#sd_value' : '#sd_reason').trigger('focus');
        if (picked) $('#sd_value').trigger('select');
    }

    // Los tres pasos y el resumen, con las clases de la ventana de Pedidos (pedido-cobro.css › .pa-dw-*).
    discountBody(picked, value) {
        const opt = (r) => `<option value="${esc(r.id)}"${String(r.id) === String(picked) ? ' selected' : ''}>${esc(r.name)}</option>`;
        const seg = (type, icon, text) => `<button type="button" class="pa-dw-seg-btn" data-type="${type}" aria-pressed="false"><i data-lucide="${icon}"></i><span>${text}</span></button>`;

        return `
            <div class="pa-dw-body">
                <div class="pa-dw-step">
                    <label class="pa-dw-label" for="sd_reason">1 · ¿Por qué se descuenta? <i>*</i></label>
                    <select id="sd_reason" class="pa-dw-select" aria-label="Motivo del descuento"><option value="">Elige el motivo</option>${this.opts.reasons.map(opt).join('')}</select>
                    <p class="pa-dw-cap" id="sd_cap" hidden></p>
                </div>
                <div class="pa-dw-step">
                    <span class="pa-dw-label">2 · ¿Cómo se descuenta?</span>
                    <div class="pa-dw-seg" role="group" aria-label="Cómo se descuenta">${seg('percent', 'percent', 'Porcentaje')}${seg('amount', 'circle-dollar-sign', 'Monto fijo')}</div>
                </div>
                <div class="pa-dw-step">
                    <label class="pa-dw-label" for="sd_value">3 · ¿Cuánto? <i>*</i></label>
                    <div class="pa-dw-value"><input id="sd_value" type="text" inputmode="decimal" autocomplete="off" placeholder="0" value="${esc(value)}"><span id="sd_suffix">%</span></div>
                    <p class="pa-dw-help" id="sd_help"></p>
                </div>
                <div class="pa-dw-sum" id="sd_summary"></div>
                <div id="sd_auth"></div>
                <div id="sd_alert"></div>
            </div>`;
    }

    // El motivo elegido en la ventana (undefined = ninguno).
    discountReason() {
        return (this.opts.reasons || []).find((r) => String(r.id) === String($('#sd_reason').val()));
    }

    /*  Lo escrito en la ventana, revisado con las reglas de la venta o de la
        partida (las mismas del cobro y del servidor). error: por qué no se puede;
        field: el campo que lo arregla. La autorización se revisa aparte. */
    discountCheck() {
        const reason = this.discountReason();
        const line   = this.discountTarget();
        const raw    = String($('#sd_value').val() || '').trim();
        const value  = this.amount(raw);
        const base   = this.discountBase();
        const fail   = (error, field = '#sd_value') => ({ error: error, field: field, amount: 0, percent: 0 });

        if (!reason)                      return fail('Elige el motivo del descuento.', '#sd_reason');
        if (raw === '')                   return fail('Escribe el descuento.');
        if (value === null || value <= 0) return fail('El descuento tiene que ser mayor a 0, con hasta 2 decimales.');

        const discount = { reason_id: Number(reason.id), reason: reason.name, mode: this.sd.type, value: value };
        const error    = line ? this.lineDiscountFail(line, discount, true) : this.saleDiscountFail(discount, true);

        if (error) return fail(error);

        const amount = line ? this.lineOff({ ...line, discount: discount }) : this.saleOff(discount);

        return { error: '', field: '', amount: amount, percent: base > 0 ? this.round2(amount / base * 100) : 0, reason: reason, discount: discount };
    }

    // La partida de la ventana (sd.index) o null si el descuento es a la venta.
    discountTarget() {
        return this.sd.index === null ? null : (this.lines[this.sd.index] || null);
    }

    // Sobre qué se descuenta: el importe de la partida o lo que suma la venta.
    discountBase() {
        const line = this.discountTarget();

        return line ? this.round2(this.unitPrice(line) * line.quantity) : this.saleTotal();
    }

    // A cada tecla: el tipo, el tope o permiso del motivo, la línea de ayuda, el resumen y el botón.
    paintDiscount() {
        const modal = $('#modalSaleDiscount');

        if (!modal.length) return;

        const amount = this.sd.type === 'amount';
        const what   = this.sd.index !== null ? 'este producto' : 'esta venta';
        const reason = this.discountReason();
        const base   = this.discountBase();
        const typed  = String($('#sd_value').val() || '').trim() !== '';
        const d      = this.discountCheck();

        modal.find('button.pa-dw-seg-btn').each((i, el) => {
            const on = el.dataset.type === this.sd.type;

            $(el).toggleClass('is-active', on).attr('aria-pressed', String(on));
        });

        $('#sd_suffix').text(amount ? 'MXN' : '%');
        $('#sd_value').attr('placeholder', amount ? '0.00' : '0');

        const max  = reason ? Number(reason.max_percent) : 100;
        const auth = !!reason && this.needsAuth(reason);
        const who  = !reason || Number(reason.requires_authorization) !== 1 ? ''
            : auth ? ' Lo autoriza un Dueño o Supervisor con su contraseña.' : ' Lo autorizas tú como Dueño.';
        const cap  = max < 100 ? `«${esc(reason.name)}» permite hasta <b>${max} %</b> de ${what}.${who}` : (who ? `«${esc(reason.name)}»:${who}` : '');

        $('#sd_cap').html(cap ? `<i data-lucide="shield-check"></i><span>${cap}</span>` : '').prop('hidden', !cap);

        if (typed && d.error) this.discountHelp(esc(d.error), true);
        else if (!d.error)    this.discountHelp(`Equivale a <b>${amount ? `${d.percent} %` : money(d.amount)}</b> de ${money(base)}`);
        else                  this.discountHelp(`Escribe el ${amount ? 'monto' : 'porcentaje'} para ver cuánto resta.`);

        $('#sd_summary').toggleClass('is-set', !d.error).html(`
            <div class="pa-dw-sum-row"><span>${this.sd.index !== null ? 'Importe del producto' : 'Total de la venta'}</span><span>${money(base)}</span></div>
            <div class="pa-dw-sum-row is-cut"><span>Descuento${d.error ? '' : ` <em>${d.percent} %</em>`}</span><span>−${money(d.amount)}</span></div>
            <div class="pa-dw-sum-total"><span>Queda en</span><b>${money(this.round2(base - d.amount))}</b></div>`);

        modal.find('.cs-modal-save').toggleClass('is-off', !!d.error);

        this.paintDiscountAuth(auth ? reason : null, d.amount);
        $('#sd_alert').empty();

        if (window.lucide) lucide.createIcons({ root: modal[0] });
    }

    // La línea bajo el importe: qué escribir, a cuánto equivale o (bad) qué está mal.
    discountHelp(html, bad = false) {
        $('#sd_help').toggleClass('is-bad', bad).html(`<i data-lucide="${bad ? 'circle-alert' : 'check'}"></i><span>${html}</span>`);
    }

    /*  Quién autoriza y su contraseña, dentro de la misma ventana (motivo que
        pide autorización: Cortesía). Ya autorizado y sin pasar del monto, solo
        dice quién. Se repinta solo si cambia lo que muestra: así no borra la
        contraseña a cada tecla. Quien cobra, si autoriza, sale elegido. */
    paintDiscountAuth(reason, cut) {
        const a    = this.sd.auth;
        const ok   = reason && this.authCovers(a, reason, cut);
        const view = !reason ? '' : (ok ? `ok:${a.token}` : 'ask');

        if (view === this.sd.authView) return;

        this.sd.authView = view;

        const box = $('#sd_auth');

        if (!reason) return box.empty();

        if (ok) {
            box.html(`<p class="sd-auth-ok"><i data-lucide="shield-check"></i><span>Autorizó <b>${esc(a.user)}</b> hasta ${money(a.amount)}.</span></p>`);

            if (window.lucide) lucide.createIcons({ root: box[0] });
            return;
        }

        const people = this.opts.authorizers || [];
        const me     = people.find((p) => Number(p.id) === Number(this.opts.user_id));
        const pick   = me ? me.id : (people.length === 1 ? people[0].id : '');
        const field  = 'w-full text-sm text-gray-800 bg-[#fff] border-[1px] border-gray-300 rounded-lg px-[12px] py-2 focus:outline-none focus:border-blue-600 focus:ring-2 focus:ring-blue-600/15';

        if (!people.length) {
            return box.html('<p class="sd-alert" role="alert">No hay un Dueño o Supervisor con contraseña en esta sucursal: nadie puede autorizar este motivo.</p>');
        }

        box.html(''
            + '<div class="sd-auth">'
            +   `<p class="sd-auth-head"><i data-lucide="lock"></i><span>Autorización · ${esc(reason.name)}</span></p>`
            +   '<div class="sd-auth-grid">'
            +     '<div>'
            +       '<label for="sd_auth_user" class="block text-xs font-semibold text-gray-500 mb-1.5">Quién autoriza <span class="text-red-500">*</span></label>'
            +       `<select id="sd_auth_user" class="${field}"><option value="">— Elige —</option>${people.map((p) => `<option value="${esc(p.id)}"${Number(p.id) === Number(pick) ? ' selected' : ''}>${esc(p.name)}</option>`).join('')}</select>`
            +     '</div>'
            +     '<div>'
            +       '<label for="sd_auth_key" class="block text-xs font-semibold text-gray-500 mb-1.5">Su contraseña <span class="text-red-500">*</span></label>'
            +       `<input id="sd_auth_key" type="password" class="${field}" autocomplete="one-time-code" spellcheck="false" placeholder="La de Huubie">`
            +     '</div>'
            +   '</div>'
            + '</div>');

        if (window.lucide) lucide.createIcons({ root: box[0] });
    }

    // ¿Este motivo pide quién autoriza y su contraseña? Al Dueño que cobra no (self_auth): autoriza él.
    needsAuth(reason) {
        return Number(reason.requires_authorization) === 1 && !this.opts.self_auth;
    }

    // ¿La autorización cubre este descuento? Mismo motivo y sin pasar del monto que se autorizó.
    authCovers(auth, reason, off) {
        return !!(auth && reason && Number(auth.reason_id) === Number(reason.id) && off <= Number(auth.amount) + 0.005);
    }

    /*  La autorización del descuento: la que ya cubre, o la pide al servidor con
        quién autoriza y su contraseña (authorizeDiscount). null = no se dio; el
        porqué queda en rojo dentro de la ventana. */
    async discountAuth(reason, off) {
        if (this.authCovers(this.sd.auth, reason, off)) return this.sd.auth;

        const user = String($('#sd_auth_user').val() || '');
        const key  = String($('#sd_auth_key').val() || '');

        if (!(this.opts.authorizers || []).length) return null;

        if (!user) {
            this.discountAlert('Elige quién autoriza el descuento.');
            $('#sd_auth_user').trigger('focus');
            return null;
        }

        if (!key) {
            this.discountAlert('Escribe la contraseña de quien autoriza.');
            $('#sd_auth_key').trigger('focus');
            return null;
        }

        if (this.sd.busy) return null;

        const button = $('#modalSaleDiscount .cs-modal-save').prop('disabled', true);

        this.sd.busy = true;

        const data = await useFetch({ url: this._link, data: { opc: 'authorizeDiscount', reason_id: reason.id, amount: off.toFixed(2), user_id: user, key: key } });

        this.sd.busy = false;
        button.prop('disabled', false);

        // Cerraron la ventana mientras se revisaba: no se aplica nada.
        if (!$('#modalSaleDiscount').length) return null;

        if (!data || data.status != 200 || !data.auth) {
            this.discountAlert((data && data.message) || 'No se pudo revisar la contraseña. Revisa la conexión e intenta de nuevo.');

            if (data && data.key) $('#sd_auth_key').val('').trigger('focus');
            if (data && data.field === 'user') $('#sd_auth_user').trigger('focus');

            return null;
        }

        this.sd.auth = data.auth;

        return data.auth;
    }

    async saveDiscount(close) {
        if (this.sd.busy) return;

        const product = this.sd.index !== null;
        const line    = this.discountTarget();

        if (product && !line) return this.discountAlert('Ese producto ya no está en el ticket. Cierra la ventana y vuelve a intentarlo.');

        const promo = line && !line.discount ? this.linePromo(line) : null;

        if (promo) return this.discountAlert(`«${line.name}» está en la promoción «${promo.name}». Un producto lleva promoción o descuento: quita la promoción desde su renglón.`);

        const d = this.discountCheck();

        if (d.error) {
            this.discountHelp(esc(d.error), true);

            if (window.lucide) lucide.createIcons({ root: $('#sd_help')[0] });

            return $(d.field).trigger('focus');
        }

        const discount = d.discount;

        // Cortesía: primero la autoriza un Dueño o Supervisor con su contraseña (el Dueño que cobra, no).
        if (this.needsAuth(d.reason)) {
            const auth = await this.discountAuth(d.reason, d.amount);

            if (!auth) return;

            discount.auth = auth;
        }

        close();

        if (product) {
            line.discount = discount;
            this.flash    = this.sd.index;
            this.renderLines();
            this.afterDiscount();
            return;
        }

        this.currentTicket().discount = discount;
        this.renderTotals();
        this.afterDiscount();
    }

    /*  «Quitar descuento»: el de la ventana abierta (la venta o la partida).
        Se quita antes de cerrar: al cerrarse, after (el cobro) ya lee el total sin él. */
    removeDiscount() {
        const product = this.sd.index !== null;
        const line    = this.discountTarget();

        if (product && line) {
            delete line.discount;
            this.flash = this.sd.index;
        } else if (!product) {
            this.currentTicket().discount = null;
        }

        if (!product || line) this.renderLines();

        $('#modalSaleDiscount .cs-modal-cancel').trigger('click');
    }

    // Lo que sigue al cerrar la ventana de descuento (sd.after), una sola vez.
    afterDiscount() {
        const after = this.sd ? this.sd.after : null;

        if (!after) return;

        this.sd.after = null;
        $(document).off('keydown.modalSaleDiscount');

        after();
    }

    // Lo que frena la ventana fuera de los campos (autorización, promoción), en rojo al final.
    discountAlert(text) {
        $('#sd_alert').html(`<p class="sd-alert" role="alert">${esc(text)}</p>`);
    }

    // Con descuento en pesos, bajar la cantidad puede pasar el tope del motivo: se avisa y no se cambia.
    setQuantity(index, quantity) {
        const line = this.lines[index];

        if (line && line.discount && quantity >= 1 && quantity <= 9999) {
            const error = this.lineDiscountFail({ ...line, quantity: quantity }, line.discount);

            if (error) {
                this.renderLines();
                return this.warn(`${error} Cambia o quita el descuento antes de cambiar la cantidad.`);
            }
        }

        super.setQuantity(index, quantity);
    }

    // Editar la partida (producto o línea libre) la rehace: el descuento se conserva si todavía cabe,
    // y «Quitar promoción» también si sigue siendo el mismo producto.
    putLine(index, line) {
        const old = index === undefined ? null : this.lines[index];

        if (old && old.promo_off && line.type === 'product' && Number(line.product_id) === Number(old.product_id)) line = { ...line, promo_off: true };

        if (old && old.discount && !line.discount) {
            const next = { ...line, discount: old.discount };

            if (this.lineDiscountFail(next, old.discount)) {
                alert({ icon: 'info', title: 'Descuento quitado', text: `Con el cambio, el descuento de «${line.name}» ya no cabe. Vuelve a aplicarlo si hace falta.`, btn1: true, btn1Text: 'Entendido' });
            } else {
                line = next;
            }
        }

        super.putLine(index, line);
    }

    // El servidor recalcula el monto: aquí solo viaja lo que se eligió (y si se quitó la promoción).
    payload() {
        return super.payload().map((item, i) => {
            const line = this.lines[i];
            const d    = line.discount;
            const out  = line.promo_off ? { ...item, promo_off: 1 } : item;

            return d ? { ...out, discount: { reason_id: String(d.reason_id), mode: d.mode, value: String(d.value), auth: d.auth ? d.auth.token : '' } } : out;
        });
    }

    // -- Ticket del kiosco --

    // El folio impreso en el ticket del kiosco (K15), escrito o leído con el escáner.
    kioskTicket() {
        if (!this.turnReady('cobrar un ticket del kiosco')) return;

        this.subModal({
            id:         'modalSaleKiosk',
            title:      'Ticket del kiosco',
            subtitle:   'Escribe el folio o léelo con el escáner',
            lucideIcon: 'scan-barcode',
            width:      'max-w-md',
            saveText:   'Abrir ticket',
            json: [
                { id: 'ok_folio', lbl: 'Folio del ticket', required: true, maxlength: 12, ph: 'Ej. K15', help: 'Viene abajo del código de barras del ticket.', class: 'w-full' }
            ],
            onSave: (values, close) => this.loadKiosk(values, close)
        });

        $('#ok_folio').attr({ autocomplete: 'off', spellcheck: 'false' }).trigger('focus');
    }

    /*  Pone en la venta lo que el cliente pidió en el kiosco. Si el ticket actual ya
        tiene productos, el del kiosco va en un ticket nuevo. Los precios son los del
        catálogo de hoy (el servidor los vuelve a calcular al cobrar). */
    async loadKiosk(values, close) {
        if (this.reading) return;

        const folio = String(values.ok_folio || '').toUpperCase().replace(/\s+/g, '');

        if (!/^K?\d{1,9}$/.test(folio)) return this.warn('Escribe el folio del ticket del kiosco, por ejemplo K15.');

        const id   = Number(folio.replace('K', ''));
        const open = this.tickets.find((t) => t.kiosk && Number(t.kiosk.id) === id);

        if (open) {
            close();
            if (open.n !== this.active) this.switchTo(open.n);

            return alert({ icon: 'info', title: 'Ese ticket ya está abierto', text: `El ticket K${id} del kiosco ya está en el Ticket ${open.n}. Cóbralo desde ahí.`, btn1: true, btn1Text: 'Entendido' });
        }

        this.reading = true;

        const data = await useFetch({ url: this._link, data: { opc: 'getKioskTicket', folio: folio } });

        this.reading = false;

        if (!data || data.status != 200 || !data.ticket) return this.warnFail(data, 'No se abrió el ticket del kiosco');

        if (this.lines.length && this.tickets.length >= this.maxTickets) {
            return this.warn(`Cobra o vacía un ticket primero: puedes tener hasta ${this.maxTickets} abiertos.`);
        }

        close();

        if (this.lines.length) this.addTab();

        const k       = data.ticket;
        const tk      = this.currentTicket();
        const missing = [];

        (k.lines || []).forEach((l) => {
            const p = (this.opts.products || []).find((x) => Number(x.id) === Number(l.product_id));

            if (!p) {
                missing.push(l.name);
                return;
            }

            this.lines.push({
                id:         0,
                type:       'product',
                product_id: Number(p.id),
                name:       p.name,
                price:      Number(p.price),
                quantity:   Number(l.quantity),
                details:    '',
                dedication: ''
            });
        });

        if (!this.lines.length) return this.warn(`Ningún producto del ticket ${k.folio} está en el catálogo de Ventas.`);

        tk.kiosk = this.kioskOf(k);

        // La nota de la venta lleva el número de llamado (sale en el ticket de la caja).
        const note = $('#of_note');

        if (note.length && !String(note.val() || '').trim()) {
            note.val(`Kiosco ${k.folio} · número ${k.call_number} · ${k.service === 'here' ? 'comer aquí' : 'para llevar'}`);
        }

        this.paintKioskTag();
        this.renderLines();
        this.showList();
        this.persistTickets();

        if (missing.length) {
            alert({
                icon:     'warning',
                title:    'Faltan productos',
                text:     `No están en el catálogo de Ventas: ${missing.join(', ')}. Agrégalos a mano si el cliente los quiere.`,
                btn1:     true,
                btn1Text: 'Entendido'
            });
        }
    }

    // Lo que se guarda del ticket del kiosco en el ticket en espera (o null si no sirve).
    kioskOf(raw) {
        const id = raw && typeof raw === 'object' ? Number(raw.id) : 0;

        if (!Number.isInteger(id) || id <= 0) return null;

        return { id: id, folio: 'K' + id, call_number: Number(raw.call_number) || 0, service: raw.service === 'here' ? 'here' : 'togo' };
    }

    // Etiqueta junto al título del ticket: «Kiosco K15 · #3».
    paintKioskTag() {
        const tk    = this.currentTicket();
        const k     = tk ? tk.kiosk : null;
        const title = $('#posOrderTk .pos-tk-title');

        title.find('.pos-tk-kiosk').remove();

        if (k) title.append($('<span>', { class: 'pos-tk-tag pos-tk-kiosk', text: `Kiosco ${k.folio}${k.call_number ? ' · #' + k.call_number : ''}` }));
    }

    // -- Editar una venta --

    // ?editar=ID (Ventas › Editar): se abre esa venta y el parámetro se quita para que recargar no la vuelva a pedir.
    editFromUrl() {
        const params = new URLSearchParams(location.search);
        const id     = Number(params.get('editar'));

        if (!params.has('editar')) return;

        params.delete('editar');
        history.replaceState(null, '', location.pathname + (params.toString() ? `?${params}` : '') + location.hash);

        if (Number.isInteger(id) && id > 0) this.openEdit(id);
    }

    /*  La venta entra a un ticket con su folio (tk.edit). Si ya estaba abierta
        se va a ese ticket; si el ticket actual tiene productos, va en uno nuevo.
        Los precios son los del catálogo de hoy y las promociones se vuelven a
        calcular (el servidor también). Sin pase de contraseña (venció o se
        abrió el enlace directo) la pide aquí y sigue. */
    async openEdit(id) {
        const open = this.tickets.find((t) => t.edit && Number(t.edit.id) === id);

        if (open) {
            if (open.n !== this.active) this.switchTo(open.n);
            return;
        }

        if (!this.turnReady('editar la venta')) return;
        if (this.reading) return;

        this.reading = true;

        const data = await useFetch({ url: this._link, data: { opc: 'getReopen', id: id } });

        this.reading = false;

        if (data && data.reopen_key) return this.askReopenKey(id, () => this.openEdit(id));
        if (!data || data.status != 200 || !data.sale) return this.warnFail(data, 'No se abrió la venta');

        if ((this.lines.length || this.currentTicket().edit) && this.tickets.length >= this.maxTickets) {
            return this.warn(`Cobra o cierra un ticket primero: puedes tener hasta ${this.maxTickets} abiertos.`);
        }

        if (this.lines.length || this.currentTicket().edit) this.addTab();

        const s         = data.sale;
        const tk        = this.currentTicket();
        const products  = new Map((this.opts.products || []).map((p) => [Number(p.id), p]));
        const customers = new Set((this.opts.customers || []).map((c) => String(c.id)));
        const missing   = [];

        this.lines = [];

        (s.lines || []).forEach((l) => {
            const quantity = this.qty(l.quantity, 9999);

            if (quantity === null) return;

            if (l.type === 'free') {
                this.lines.push(this.withDiscount({ id: 0, type: 'free', name: String(l.name || ''), price: Number(l.price) || 0, quantity: quantity, details: String(l.details || ''), dedication: '' }, l.discount));
                return;
            }

            const p = products.get(Number(l.product_id));

            if (!p) {
                missing.push(String(l.name || `Producto ${l.product_id}`));
                return;
            }

            this.lines.push(this.withDiscount({ id: 0, type: 'product', product_id: Number(p.id), name: p.name, price: Number(p.price), quantity: quantity, details: String(l.details || ''), dedication: '' }, l.discount));
        });

        tk.customer_id = customers.has(String(s.customer_id)) ? String(s.customer_id) : '';
        tk.note        = String(s.note || '').slice(0, 255);
        tk.coupon      = String(s.coupon || '').toUpperCase().replace(/[^A-Z0-9_]/g, '').slice(0, 20);
        tk.card        = null;
        tk.kiosk       = null;
        tk.lines       = this.lines.map((line) => ({ ...line }));
        tk.discount    = this.lines.length ? this.saleDiscountOf(s.discount) : null;
        tk.edit        = this.editOf(s);
        tk.day         = this.today();

        this.flash = -1;

        this.ticket();
        this.ticketForm();
        this.renderLines();
        this.showList();
        this.persistTickets();

        this.editNotice(s, missing);
    }

    /*  El aviso al abrir la venta en la caja, en palabras de quien cobra: qué
        hacer, qué pasa con lo que ya pagó y que cerrar la pestaña no cambia
        nada. Sin acciones: cancelar va en el menú de la fila de Ventas. */
    editNotice(s, missing) {
        const line   = (text, cls = 'text-gray-600') => `<p class="text-[13.5px] ${cls} mb-1">${text}</p>`;
        const money1 = Number(s.paid) > 0.005
            ? line(`Lo que ya pagó (${money(s.paid)}) se cambia por el cobro nuevo.`)
            : (Number(s.debt) > 0.005 ? line('Al cobrar eliges otra vez si queda a crédito o si paga.') : '');

        alert({
            icon:     missing.length ? 'warning' : 'info',
            title:    'Estás editando esta venta',
            html:     line('Cambia lo que necesites y presiona <b>Cobrar</b> para guardar.', 'text-gray-800')
                    + money1
                    + line('Si cierras la pestaña sin cobrar, la venta no cambia.')
                    + (missing.length ? line(`Ya no están en el catálogo: ${esc(missing.join(', '))}. Agrégalos como línea libre si hacen falta.`, 'text-amber-700') : ''),
            btn1:     true,
            btn1Text: 'Entendido'
        });
    }

    // Lo que se guarda de la venta que se edita (o null si no sirve). customer_id: el de antes (su monedero regresa).
    editOf(raw) {
        const id = raw && typeof raw === 'object' ? Number(raw.id) : 0;

        if (!Number.isInteger(id) || id <= 0 || !raw.version) return null;

        return {
            id:            id,
            folio:         String(raw.folio || id),
            version:       String(raw.version),
            customer_id:   Number(raw.customer_id) || 0,
            due:           Number(raw.due) || 0,
            paid:          Number(raw.paid) || 0,
            methods:       String(raw.methods || ''),
            purse:         Number(raw.purse) || 0,
            debt:          Number(raw.debt) || 0,
            debt_customer: Number(raw.debt_customer) || 0
        };
    }

    // Sin pase para editar (venció o se abrió el enlace directo): la contraseña de quien edita (reopenKey). next() sigue.
    askReopenKey(id, next) {
        this.subModal({
            id:         'modalSaleReopenKey',
            title:      'Editar venta',
            subtitle:   'Escribe tu contraseña para seguir',
            lucideIcon: 'lock',
            width:      'max-w-md',
            saveText:   'Continuar',
            json: [
                { id: 'rk_key', lbl: 'Tu contraseña', required: true, class: 'w-full', help: 'La misma con la que entras a Huubie.' }
            ],
            onSave: (values, close) => this.checkReopenKey(id, values, close, next)
        });

        // csModal no tiene campo de contraseña: se pinta de texto y aquí se oculta lo escrito; el navegador no la rellena.
        $('#rk_key')
            .attr({ type: 'password', autocomplete: 'one-time-code', spellcheck: 'false' })
            .on('keydown', (e) => {
                if (e.key !== 'Enter') return;

                e.preventDefault();
                $('#modalSaleReopenKey .cs-modal-save').trigger('click');
            })
            .trigger('focus');
    }

    // Si la contraseña falla (data.key) la ventana sigue abierta y lo dice bajo el campo.
    async checkReopenKey(id, values, close, next) {
        if (this.reading) return;

        const key   = String(values.rk_key || '');
        const field = $('#rk_key');
        const wrong = (text) => {
            field.next('p').removeClass('text-gray-400').addClass('text-red-600 font-semibold').text(text);
            field.val('').trigger('focus');
        };

        if (!key) return wrong('Escribe tu contraseña para editar.');

        this.reading = true;

        const button = $('#modalSaleReopenKey .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({ url: this._link, data: { opc: 'reopenKey', id: id, key: key } });

        this.reading = false;
        button.prop('disabled', false);

        if (data && data.key) return wrong(data.message || 'Contraseña incorrecta.');

        close();

        if (!data || data.status != 200) return this.warnFail(data, 'No se puede editar la venta');

        next();
    }

    // -- Tarjeta de lealtad --

    // Lee el número escrito (o el del lector). Con tarjeta puesta, el mismo botón la quita.
    async readCard() {
        if (this.reading) return;
        if (this.currentTicket().card) return this.removeCard();
        if (this.currentTicket().edit) return this.warn('Una venta que se edita no lleva tarjeta de lealtad.');

        const number = String($('#of_card').val() || '').toUpperCase().replace(/\s+/g, '');

        if (!number) {
            $('#of_card').trigger('focus');
            return this.warn('Escribe o lee el número de la tarjeta.');
        }

        const n = this.active;

        this.reading = true;
        $('#btnOfCard').prop('disabled', true);

        const data = await useFetch({ url: this._link, data: { opc: 'getCard', number: number } });

        this.reading = false;
        $('#btnOfCard').prop('disabled', false);

        if (!data || data.status != 200 || !data.card) return this.cardFail(data, 'No se leyó la tarjeta');
        if (n !== this.active) return;

        this.applyCard(data.card, data.customer);
    }

    // Pone la tarjeta en el ticket. Con dueño, la venta pasa a ese cliente.
    applyCard(card, owner) {
        const clean = this.cardOf(card);
        const tk    = this.currentTicket();

        if (!clean) return;

        this.persistTickets();

        tk.card = clean;

        if (clean.customer_id && owner) {
            this.keepCustomer(owner);
            tk.customer_id = String(owner.id);
        }

        this.ticketForm();
        this.renderTotals();
    }

    // El dueño de la tarjeta, con su saldo al día, en la lista de clientes del ticket.
    keepCustomer(c) {
        if (!this.opts.customers) this.opts.customers = [];

        const prev    = this.opts.customers.find((x) => String(x.id) === String(c.id));
        const balance = { wallet: Number(c.wallet) || 0, credit: Number(c.credit) || 0, credit_on: Number(c.credit_on) || 0, credit_open: Number(c.credit_open) || 0 };

        if (prev) Object.assign(prev, balance);
        else this.opts.customers.push({ id: Number(c.id), valor: String(c.valor || ''), ...balance });
    }

    removeCard() {
        const tk = this.currentTicket();

        this.persistTickets();

        tk.card = null;

        this.ticketForm();
        this.renderTotals();

        $('#of_card').trigger('focus');
    }

    // Antes de cobrar: la tarjeta sigue activa y sin cambios. false = no se abre el cobro.
    async freshCard() {
        const card = this.currentTicket().card;
        const n    = this.active;

        if (!card) return true;

        const data = await useFetch({ url: this._link, data: { opc: 'getCard', number: card.number } });

        if (n !== this.active || this.currentTicket().card !== card) return false;

        if (data && data.status == 404) {
            this.removeCard();

            alert({
                icon:     'warning',
                title:    'Tarjeta inactiva',
                text:     `La tarjeta ${card.number} ya no está activa. Se quitó del ticket: revisa el total antes de cobrar.`,
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return false;
        }

        if (!data || data.status != 200 || !data.card) {
            this.cardFail(data, 'No se pudo revisar la tarjeta');
            return false;
        }

        const next = this.cardOf(data.card);
        const same = next
            && next.id === card.id
            && next.type === card.type
            && next.discount_percent === card.discount_percent
            && next.points_percent === card.points_percent
            && next.stamp_goal === card.stamp_goal
            && next.reward_value === card.reward_value
            && next.customer_id === card.customer_id;

        if (same) {
            if (data.customer) this.keepCustomer(data.customer);

            // Los sellos y el regalo pudieron moverse en otra caja: se toman los de hoy sin avisar (premio y regalo se ofrecen con esos).
            card.stamps  = next.stamps;
            card.rewards = next.rewards;
            card.gift    = next.gift;
            this.persistTickets();

            return true;
        }

        this.applyCard(data.card, data.customer);

        alert({
            icon:     'info',
            title:    'La tarjeta cambió',
            text:     'Su tipo, su descuento o su dueño ya no son los mismos. Revisa el total y vuelve a cobrar.',
            btn1:     true,
            btn1Text: 'Entendido'
        });
        return false;
    }

    // 404 y 422 son del número (no existe o no es válido): aviso, no error.
    cardFail(data, title) {
        if (!data || ![404, 422].includes(Number(data.status))) return this.warnFail(data, title);

        alert({
            icon:     'warning',
            title:    title,
            text:     data.message,
            btn1:     true,
            btn1Text: 'Entendido'
        });
    }

    // La tarjeta como se guarda en el ticket. null = no sirve.
    cardOf(raw) {
        if (!raw || typeof raw !== 'object') return null;

        const id      = Number(raw.id);
        const number  = String(raw.number || '').trim().slice(0, 40);
        const owner   = Number(raw.customer_id);
        const percent = (v) => Math.min(100, Math.max(0, Number(v) || 0));
        const count   = (v) => Math.max(0, Math.floor(Number(v) || 0));

        if (!Number.isInteger(id) || id <= 0 || !number) return null;

        return {
            id:               id,
            number:           number,
            holder:           String(raw.holder || ''),
            type:             String(raw.type || ''),
            discount_percent: percent(raw.discount_percent),
            points_percent:   percent(raw.points_percent),
            // Sellos (Lealtad): la meta, $ por sello, el premio y lo que lleva hoy (stamps) y cuántos premios completos (rewards).
            stamp_goal:       count(raw.stamp_goal),
            stamp_amount:     Math.max(0, Number(raw.stamp_amount) || 0),
            reward_name:      String(raw.reward_name || ''),
            reward_value:     Math.max(0, Number(raw.reward_value) || 0),
            stamps:           count(raw.stamps),
            rewards:          count(raw.rewards),
            // Regalo de nivel por canjear (cortesía o kit): { id, name, text }. null = ninguno.
            gift:             this.giftOf(raw.gift),
            customer_id:      Number.isInteger(owner) && owner > 0 ? owner : null,
            customer:         String(raw.customer || '')
        };
    }

    // El regalo de nivel como lo guarda el ticket. null = no tiene o no sirve.
    giftOf(raw) {
        const id = raw && typeof raw === 'object' ? Number(raw.id) : 0;

        if (!Number.isInteger(id) || id <= 0) return null;

        return { id: id, name: String(raw.name || 'Regalo'), text: String(raw.text || '') };
    }

    /*  «Venta cobrada» con tarjeta de lealtad: la tarjeta arriba de la ventana,
        del mismo tamaño que en Lealtad (las clases .loy-card de order.css). Sellos: los nuevos caen uno
        tras otro; si con esta venta completó el premio, los sellos brincan, cruza
        un brillo y cae confeti. Nivel: la tarjeta del nivel nuevo, con su
        insignia que gira a dorado y confeti. Devuelve { html, party } (party:
        los colores del confeti, o null). Con «reducir movimiento», quieta.
        look: el diseño de su tipo (sólido, degradado o imagen; horizontal o
        vertical; su logo), como lo dibuja Lealtad (paintFace en tarjetas.js). */
    loyaltyMoment(s, lv) {
        const icon = (name) => /^[a-z0-9]+(-[a-z0-9]+)*$/.test(String(name || '')) ? name : '';
        const face = (color, logo, type, value, body, say, cls = '', look = null) => {
            const hex    = /^#[0-9A-F]{6}$/i.test(color || '') ? color.toUpperCase() : '#BAE6FD';
            const l      = look || {};
            const bg     = l.design === 'image' && l.bg ? String(l.bg).replace(/["'\\\r\n]/g, '') : '';
            const design = bg ? 'image' : (l.design === 'gradient' ? 'gradient' : 'solid');
            const mark   = l.logo
                ? `<span class="loy-card-logo is-img" aria-hidden="true"><img src="${esc(l.logo)}" alt=""></span>`
                : `<span class="loy-card-logo" aria-hidden="true"><i data-lucide="${logo}"></i></span>`;

            return `<div class="loy-sale"><div class="loy-card is-sale is-${design}${l.orientation === 'vertical' ? ' is-vertical' : ''}${cls}" data-ink="${bg ? 'light' : this.loyaltyInk(hex)}" style="--loy-color:${hex}${bg ? `;--loy-bg:url('${bg}')` : ''}">`
                + `<div class="loy-card-head">${mark}`
                + `<div class="loy-card-name"><span class="loy-card-type">${esc(type)}</span></div>`
                + (value ? `<div class="loy-card-value"><span class="loy-card-label">${esc(value[0])}</span><b>${esc(value[1])}</b></div>` : '')
                + `</div><div class="loy-card-body">${body}<p class="loy-card-say">${esc(say)}</p></div>`
                + '<i class="loy-card-sheen" aria-hidden="true"></i></div></div>';
        };

        if (lv && lv.direction !== 'baja') {
            const badge = `<div class="loy-card-tier"><span class="loy-card-badge is-top is-flip"><i data-lucide="trophy"></i><em>${esc(lv.to)}</em></span><span>¡Subió de nivel!</span></div>`;

            return { html: face(lv.color, 'crown', lv.to, null, badge, lv.perk ? `Beneficio nuevo: ${lv.perk}.` : `Su tarjeta ahora es ${lv.to}.`, ' is-shine', lv.look), party: ['#FFDA4A', '#F2B01E', '#FFF1A8', '#FFFFFF'] };
        }

        if (!s || !(s.earned > 0) || !s.goal) return { html: '', party: null };

        const goal   = Math.min(20, s.goal);
        const shown  = Math.min(goal, s.balance);
        const before = Math.max(0, s.balance - s.earned);
        const done   = s.balance >= s.goal && before < s.goal;
        const mark   = icon(s.icon);
        const stamps = Array.from({ length: goal }, (v, i) => {
            const gift = i === goal - 1;
            const fresh = i >= before && i < shown;

            return `<span class="loy-stamp${i < shown ? ' is-on' : ''}${gift ? ' is-gift' : ''}${fresh ? ' is-new' : ''}" style="--k:${i};--n:${Math.max(0, i - before)}">`
                + (gift ? '<i data-lucide="gift"></i>' : (mark ? `<i data-lucide="${mark}"></i>` : '')) + '</span>';
        }).join('');

        const left = Math.max(0, s.goal - s.balance);
        const prize = s.prize || 'su premio';
        const say  = s.balance >= s.goal ? `¡Premio listo: ${prize}!` : `+${s.earned} ${s.earned === 1 ? 'sello' : 'sellos'} · le faltan ${left} para ${prize}`;

        return {
            html:  face(s.color, mark || 'stamp', s.type || 'Tarjeta de sellos', ['Sellos', `${shown}/${s.goal}`], `<div class="loy-card-stamps${goal > 10 ? ' is-many' : ''}" aria-hidden="true">${stamps}</div>`, say, done ? ' is-done' : '', s.look),
            party: done ? ['#FFDA4A', '#FFFFFF', s.color || '#7C3AED', '#FF4F7B', '#4ADE80'] : null
        };
    }

    // Letra oscura solo en los colores pálidos y blanca en los demás; en los medios (oro) con más sombra, 'glow' (los cortes 0.55 y 0.24 de tarjetas.js).
    loyaltyInk(hex) {
        const ch = (at) => {
            const v = parseInt(hex.slice(at, at + 2), 16) / 255;

            return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
        };
        const light = 0.2126 * ch(1) + 0.7152 * ch(3) + 0.0722 * ch(5);

        return light > 0.55 ? 'dark' : (light > 0.24 ? 'glow' : 'light');
    }

    // Confeti sobre toda la pantalla, encima de la ventana, 2.6 s. Con «reducir movimiento», nada.
    loyaltyConfetti(colors) {
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        const canvas = document.createElement('canvas');
        const ctx    = canvas.getContext && canvas.getContext('2d');

        if (!ctx) return;

        const dpr  = Math.min(2, window.devicePixelRatio || 1), W = window.innerWidth, H = window.innerHeight;
        const box  = document.querySelector('.loy-sale');
        const rect = box ? box.getBoundingClientRect() : { left: W / 2, width: 0, top: H / 3 };
        const cx   = rect.left + rect.width / 2, cy = rect.top + 60;
        const bits = Array.from({ length: 150 }, (v, n) => ({
            x: cx + (Math.random() - .5) * 90, y: cy, vx: (Math.random() - .5) * 12, vy: -Math.random() * 9 - 3, g: .22 + Math.random() * .08,
            r: Math.random() * 6, vr: (Math.random() - .5) * .35, w: 5 + Math.random() * 5, h: 8 + Math.random() * 7, c: colors[n % colors.length], round: Math.random() < .3
        }));

        canvas.style.cssText = 'position:fixed;inset:0;width:100%;height:100%;pointer-events:none;z-index:10050';
        canvas.width  = W * dpr;
        canvas.height = H * dpr;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        document.body.appendChild(canvas);

        let start = 0;

        // Arranca cuando ya cayeron los sellos nuevos.
        setTimeout(() => requestAnimationFrame(function frame(t) {
            if (!start) start = t;

            const k = (t - start) / 2600;

            ctx.clearRect(0, 0, W, H);
            bits.forEach((p) => {
                p.vy += p.g; p.vx *= .99; p.x += p.vx; p.y += p.vy; p.r += p.vr;
                ctx.save();
                ctx.globalAlpha = Math.max(0, 1 - k * k);
                ctx.translate(p.x, p.y);
                ctx.rotate(p.r);
                ctx.fillStyle = p.c;
                if (p.round) { ctx.beginPath(); ctx.arc(0, 0, p.w / 2, 0, 7); ctx.fill(); } else ctx.fillRect(-p.w / 2, -p.h / 2, p.w, p.h * Math.abs(Math.cos(p.r * 2)) + 1);
                ctx.restore();
            });

            if (k < 1) requestAnimationFrame(frame); else canvas.remove();
        }), 900);
    }

    // «7 de 10 sellos»; si ya pasó la meta (premio sin canjear), «12 sellos juntados».
    stampsText(card) {
        return card.stamps >= card.stamp_goal ? `${card.stamps} sellos juntados` : `${card.stamps} de ${card.stamp_goal} sellos`;
    }

    // Mismo redondeo que el servidor: round(subtotal × % / 100, 2).
    cardOff(subtotal, card) {
        return card && card.discount_percent > 0 ? ordRound(subtotal * card.discount_percent / 100) : 0;
    }

    cardHint(card) {
        const parts = [`Tarjeta ${card.type}`];

        if (card.discount_percent > 0) parts.push(`${card.discount_percent} % de descuento`);

        if (card.points_percent > 0) {
            parts.push(this.customerAccount() ? `${card.points_percent} % en puntos` : 'elige un cliente para sumar puntos');
        }

        if (card.stamp_goal > 0) {
            parts.push(this.stampsText(card));

            if (card.rewards > 0) parts.push(`premio listo: ${card.reward_name} (se canjea al cobrar)`);
        }

        if (card.gift) parts.push(`regalo por canjear: ${card.gift.name} (se canjea al cobrar)`);

        return parts.join(' · ');
    }

    // -- Complements --

    customerName() {
        const customer = String($('#of_customer_id').val() || '');

        if (customer === '' || customer === '0') return 'Público en general';

        return $('#of_customer_id option:selected').text().split(' · ')[0].trim();
    }

    // Monedero y crédito del cliente elegido (creditOn = puede comprar a crédito, creditOpen = sin tope). null = Público en general.
    customerAccount() {
        const id = String($('#of_customer_id').val() || '');
        const c  = id === '' || id === '0' ? null : (this.opts.customers || []).find((x) => String(x.id) === id);

        return c ? { id: Number(c.id), wallet: Number(c.wallet) || 0, credit: Number(c.credit) || 0, creditOn: Number(c.credit_on) === 1, creditOpen: Number(c.credit_open) === 1 } : null;
    }

    // Tras cobrar con monedero o a crédito, el saldo en pantalla es el que quedó guardado.
    syncAccount(account) {
        const c = account ? (this.opts.customers || []).find((x) => Number(x.id) === Number(account.id)) : null;

        if (!c) return;

        c.wallet      = Number(account.wallet) || 0;
        c.credit      = Number(account.credit) || 0;
        c.credit_on   = Number(account.credit_on) || 0;
        c.credit_open = Number(account.credit_open) || 0;
    }

    // Ya neto de los descuentos y las promociones de cada producto.
    saleTotal() {
        return this.round2(this.lines.reduce((sum, line) => sum + this.unitPrice(line) * line.quantity - this.lineOff(line) - this.promoOff(line), 0));
    }

    // -- Promociones --

    // Fecha, día y hora del servidor (PromoEngine.clock); sin el componente, los de la PC.
    promoNow() {
        if (this.clock) return this.clock();

        const d   = new Date();
        const pad = (n) => String(n).padStart(2, '0');

        return { date: `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`, weekday: d.getDay() || 7, time: `${pad(d.getHours())}:${pad(d.getMinutes())}` };
    }

    // El cliente del ticket ('' = Público en general). Antes de pintar el formulario, el guardado.
    promoCustomer() {
        const field = $('#of_customer_id');
        const id    = field.length ? String(field.val() || '') : String(this.currentTicket().customer_id || '');

        return id === '0' ? '' : id;
    }

    // Lo que PromoEngine necesita además de la hora: cupón, cliente y lo que ese cliente ya agotó.
    promoCtx() {
        const tk       = this.currentTicket();
        const customer = this.promoCustomer();

        return {
            ...this.promoNow(),
            codes:    tk && tk.coupon ? [tk.coupon] : [],
            customer: customer !== '',
            blocked:  customer ? (this.promoBlocked[customer] || []) : []
        };
    }

    // Recalcula las promos del ticket por renglón (lines, por posición).
    refreshPromo() {
        const promos = (this.opts && this.opts.promotions) || [];

        if (!window.PromoEngine || !promos.length) {
            this.promo = { lines: {} };
            return this.promo;
        }

        const ctx  = this.promoCtx();
        const rows = this.lines.map((line) => ({
            product_id:  line.type === 'product' ? Number(line.product_id) : 0,
            category_id: line.type === 'product' ? (this.productCat.get(Number(line.product_id)) || 0) : 0,
            price:       this.unitPrice(line),
            quantity:    line.quantity,
            blocked:     line.type !== 'product' || !!line.discount || !!line.promo_off
        }));

        this.promo = { lines: PromoEngine.applyLines(promos, rows, ctx) };

        return this.promo;
    }

    // La promo del renglón (o null). Por posición: un renglón copiado ({...line}) no tiene.
    linePromo(line) {
        const i = this.lines.indexOf(line);

        return i >= 0 && this.promo.lines[i] ? this.promo.lines[i] : null;
    }

    promoOff(line) {
        const promo = this.linePromo(line);

        return promo ? promo.amount : 0;
    }

    // Sobre cuánto descuenta la tarjeta: sin los renglones de una promo que no se acumula (promoCardBase).
    cardBase() {
        return this.round2(this.lines.reduce((sum, line) => {
            const promo = this.linePromo(line);

            if (promo && !promo.stacks_card) return sum;

            return sum + this.unitPrice(line) * line.quantity - this.lineOff(line) - this.promoOff(line);
        }, 0));
    }

    /*  La promo por monto sobre el subtotal, o null. No va con la tarjeta que
        descuenta; el descuento manual y el premio la quitan en el cobro (SalePay). */
    orderPromo(subtotal) {
        const card   = this.currentTicket().card;
        const promos = (this.opts && this.opts.promotions) || [];

        if (!window.PromoEngine || !promos.length) return null;
        if (card && card.discount_percent > 0) return null;

        return PromoEngine.orderBest(promos, subtotal, this.promoCtx());
    }

    // Lo que la pantalla calculó, para que el servidor lo compare: {lines: {i: id}, order: id}.
    promoPayload(order) {
        const lines = {};

        Object.keys(this.promo.lines).forEach((i) => { lines[i] = this.promo.lines[i].promotion_id; });

        return { lines: lines, order: order ? order.promotion_id : 0 };
    }

    // Las promos que ya bajan algo en este ticket, una por promo con lo que ahorran juntas.
    appliedPromos(order) {
        const map = new Map();

        Object.values(this.promo.lines).concat(order ? [order] : []).forEach((p) => {
            if (!(p.amount > 0)) return;

            const seen = map.get(p.promotion_id);

            if (seen) seen.amount = this.round2(seen.amount + p.amount);
            else map.set(p.promotion_id, { name: p.name, label: p.label, amount: p.amount });
        });

        return [...map.values()];
    }

    // El aviso del encabezado: solo sale cuando una promo ya se aplicó; tocarlo dice cuáles.
    paintPromoPill(order) {
        const title   = $('#posOrderTk .pos-tk-title');
        const applied = this.appliedPromos(order);

        $('#salePromoPill').remove();

        if (!title.length || !applied.length) return;

        const text = applied.length === 1 ? 'Promoción aplicada' : `${applied.length} promociones aplicadas`;
        const pill = $('<button>', { type: 'button', id: 'salePromoPill', class: 'sale-promo-pill', 'aria-label': `${text}: ver cuáles` })
            .append($('<i>', { 'data-lucide': 'ticket-percent', 'aria-hidden': 'true' }), $('<span>', { text: text }))
            .on('click', () => this.showPromos(applied));

        title.append(pill);

        if (window.lucide) lucide.createIcons({ root: pill[0] });
    }

    // Las promos aplicadas en esta venta y cuánto baja cada una.
    showPromos(applied) {
        const item = (p) => `
            <div class="sale-promo-item">
                <span class="sale-promo-ico"><i data-lucide="ticket-percent"></i></span>
                <span class="sale-promo-text">
                    <b>${esc(p.name)}</b> <em>${esc(p.label)}</em>
                    <small>Ahorra ${money(p.amount)}</small>
                </span>
            </div>`;

        this.subModal({
            id:         'modalSalePromos',
            title:      'Promociones aplicadas',
            subtitle:   'Ya están restadas en el total',
            lucideIcon: 'ticket-percent',
            width:      'max-w-md',
            saveText:   false,
            cancelText: 'Cerrar',
            body:       `<div class="sale-promo-list">${applied.map(item).join('')}</div>`,
            onSave:     () => {}
        });
    }

    // «Quitar promoción»: con discount = true viene del botón de descuento y después lo abre.
    async promoLineMenu(index, discount = false) {
        const line  = this.lines[index];
        const promo = line ? this.linePromo(line) : null;

        if (!promo) return discount ? this.discountLine(index) : null;

        const answer = await orderTurn.ask({
            id:          'saleAskPromoOff',
            icon:        'ticket-percent',
            tone:        'amber',
            title:       discount ? '¿Quitar la promoción para poner un descuento?' : '¿Quitar la promoción?',
            detailHtml:  `«${esc(line.name)}» está en la promoción <b>${esc(promo.name)}</b>${promo.amount > 0 ? ` (−${money(promo.amount)})` : ''}. Un producto lleva promoción o descuento, no los dos.`,
            okLabel:     'Quitar promoción',
            cancelLabel: 'Conservar'
        });

        if (!answer.ok || !this.lines[index]) return;

        this.lines[index].promo_off = true;
        this.flash = index;
        this.renderLines();

        if (discount) this.discountLine(index);
    }

    restorePromo(index) {
        const line = this.lines[index];

        $('#modalSaleDiscount .cs-modal-cancel').trigger('click');

        if (!line) return;

        delete line.promo_off;

        this.flash = index;
        this.renderLines();

        if (!this.linePromo(line)) {
            alert({ icon: 'info', title: 'Sin promoción', text: `«${line.name}» ya no entra a ninguna promoción en este momento.`, btn1: true, btn1Text: 'Entendido' });
        }
    }

    // Cada 30 s: si una promo empezó o terminó (o cambió lo que baja), se repinta el ticket.
    promoTick() {
        if (!this.pay || !$('#posOrderTk').length || $('#modalOrderPay').length) return;

        this.refreshPromo();

        const sig = JSON.stringify([this.promo.lines, this.orderPromo(this.saleTotal())]);

        if (sig !== this.promoSig) {
            this.promoSig = sig;
            this.renderLines();
        }
    }

    // El servidor mandó las promos al día (409 de addSale): se toman y se repinta el ticket.
    promoRefresh(data) {
        if (Array.isArray(data.promotions)) this.opts.promotions = data.promotions;
        if (data.clock && window.PromoEngine) this.clock = PromoEngine.clock(data.clock);

        const customer = this.promoCustomer();

        if (customer && Array.isArray(data.promo_blocked) && data.promo_blocked.length) {
            this.promoBlocked[customer] = [...new Set([...(this.promoBlocked[customer] || []), ...data.promo_blocked.map(Number)])];
        }

        this.renderLines();
    }

    // -- Cupón --

    hasCoupons() {
        return ((this.opts && this.opts.promotions) || []).some((p) => p.code);
    }

    // Aplicar o quitar (el mismo botón, como la tarjeta).
    async toggleCoupon() {
        const tk = this.currentTicket();

        if (tk.coupon) {
            tk.coupon = '';
            this.ticketForm();
            this.renderLines();
            return;
        }

        const code = String($('#of_coupon').val() || '').trim();

        if (!code) return this.warn('Escribe la clave del cupón.');
        if (this.checkingCoupon) return;

        this.checkingCoupon = true;

        const data = await useFetch({ url: this._link, data: { opc: 'checkCoupon', code: code } });

        this.checkingCoupon = false;

        if (!data || data.status != 200) {
            alert({ icon: 'warning', title: 'Cupón no válido', text: (data && data.message) || 'No se pudo revisar el cupón.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        const promo = data.promotion;

        this.opts.promotions = [...(this.opts.promotions || []).filter((p) => Number(p.id) !== Number(promo.id)), promo].sort((a, b) => a.id - b.id);

        if (data.clock && window.PromoEngine) this.clock = PromoEngine.clock(data.clock);

        tk.coupon = promo.code;

        this.ticketForm();
        this.renderLines();

        const used = Object.values(this.promo.lines).some((p) => p.promotion_id === promo.id) || (this.orderPromo(this.saleTotal()) || {}).promotion_id === promo.id;

        if (used) return;

        const why = !PromoEngine.live(promo, this.promoCtx())
            ? `vale ${PromoEngine.days(promo.weekdays).toLowerCase()}, ${PromoEngine.hours(promo).toLowerCase()}`
            : (promo.kind === 'order' ? `pide una compra desde ${money(promo.min_amount)}` : 'ningún producto de la venta entra');

        alert({ icon: 'info', title: `Cupón ${promo.code} en el ticket`, text: `Todavía no baja nada: «${promo.name}» ${why}.`, btn1: true, btn1Text: 'Entendido' });
    }

    // Descuento de la partida en pesos. Mismo redondeo que lineDiscount en ctrl-ventas.php.
    lineOff(line) {
        const d = line.discount;

        if (!d) return 0;

        const gross = this.round2(this.unitPrice(line) * line.quantity);

        return d.mode === 'percent' ? this.round2(gross * d.value / 100) : Number(d.value) || 0;
    }

    // '' si el descuento cabe en la partida; si no, por qué. noAuth: sin revisar la autorización (la ventana la pide después).
    lineDiscountFail(line, discount, noAuth = false) {
        const reason = (this.opts.reasons || []).find((r) => Number(r.id) === Number(discount.reason_id));

        if (!reason) return 'Ese motivo de descuento ya no existe.';

        if (discount.mode === 'percent' && discount.value > 100) return 'El descuento no puede pasar de 100 %.';

        const gross = this.round2(this.unitPrice(line) * line.quantity);
        const off   = this.lineOff({ ...line, discount: discount });
        const max   = Number(reason.max_percent);
        const cap   = this.round2(gross * max / 100);

        if (off <= 0)            return 'El descuento tiene que ser mayor a $0.';
        if (off > cap + 0.005)   return `«${reason.name}» permite hasta ${max} % (${money(cap)}) en este producto.`;
        if (off > gross + 0.005) return 'El descuento no puede ser mayor que el importe del producto.';

        return noAuth ? '' : this.authFail(reason, discount.auth, off);
    }

    // '' si el motivo no pide autorización o la que trae lo cubre; si no, por qué.
    authFail(reason, auth, off) {
        if (!this.needsAuth(reason) || this.authCovers(auth, reason, off)) return '';

        return auth && Number(auth.reason_id) === Number(reason.id)
            ? `El descuento pasó de lo que autorizó ${auth.user} (${money(auth.amount)}): vuelve a aplicarlo.`
            : `«${reason.name}» lo autoriza un Dueño o Supervisor con su contraseña: vuelve a aplicar el descuento.`;
    }

    // La autorización guardada en el navegador con el descuento, o null.
    authOf(raw) {
        if (!raw || typeof raw !== 'object' || !raw.token) return null;

        return { token: String(raw.token), user: String(raw.user || ''), amount: Number(raw.amount) || 0, reason_id: Number(raw.reason_id) || 0 };
    }

    // Descuento guardado en el navegador: vuelve solo si su motivo sigue y todavía cabe.
    withDiscount(line, raw) {
        if (!raw || typeof raw !== 'object' || !['percent', 'amount'].includes(raw.mode)) return line;

        const reason = (this.opts.reasons || []).find((r) => Number(r.id) === Number(raw.reason_id));
        const value  = this.amount(raw.value);

        if (!reason || value === null || value <= 0) return line;

        const auth     = this.authOf(raw.auth);
        const discount = { reason_id: Number(reason.id), reason: reason.name, mode: raw.mode, value: value, ...(auth ? { auth: auth } : {}) };

        return this.lineDiscountFail(line, discount) ? line : { ...line, discount: discount };
    }

    // -- Descuento de la venta (tk.discount) --

    // Con una tarjeta que descuenta, ese es el descuento de la venta: no lleva otro.
    saleDiscountOk() {
        const tk   = this.currentTicket();
        const card = tk ? tk.card : null;

        return !(card && card.discount_percent > 0);
    }

    // En pesos, sobre lo que suman las partidas ya con sus descuentos y promos. Mismo redondeo que el cobro (OrderPay.discountCalc).
    saleOff(d) {
        return d.mode === 'percent' ? this.round2(this.saleTotal() * d.value / 100) : Number(d.value) || 0;
    }

    // '' si el descuento cabe en la venta; si no, por qué. Las mismas reglas que revisa el cobro. noAuth: sin revisar la autorización.
    saleDiscountFail(d, noAuth = false) {
        const reason = (this.opts.reasons || []).find((r) => Number(r.id) === Number(d.reason_id));

        if (!reason) return 'Ese motivo de descuento ya no existe.';

        if (!this.saleDiscountOk())                    return 'La tarjeta de lealtad ya descuenta esta venta: lleva un solo descuento.';
        if (d.mode === 'percent' && d.value > 100)     return 'El descuento no puede pasar de 100 %.';

        const base = this.saleTotal();
        const off  = this.saleOff(d);
        const max  = Number(reason.max_percent);
        const cap  = this.round2(base * max / 100);

        if (off <= 0)           return 'El descuento tiene que ser mayor a $0.';
        if (off > cap + 0.005)  return `«${reason.name}» permite hasta ${max} % (${money(cap)}) de esta venta.`;
        if (off > base + 0.005) return 'El descuento no puede ser mayor que el total.';

        return noAuth ? '' : this.authFail(reason, d.auth, off);
    }

    // Descuento de la venta guardado en el navegador: vuelve si su motivo sigue (con su autorización, si la traía).
    saleDiscountOf(raw) {
        if (!raw || typeof raw !== 'object' || !['percent', 'amount'].includes(raw.mode)) return null;

        const reason = (this.opts.reasons || []).find((r) => Number(r.id) === Number(raw.reason_id));
        const value  = this.amount(raw.value);

        if (!reason || value === null || value <= 0) return null;

        const auth = this.authOf(raw.auth);

        return { reason_id: Number(reason.id), reason: reason.name, mode: raw.mode, value: value, ...(auth ? { auth: auth } : {}) };
    }

    currentTicket() {
        return this.tickets.find((t) => t.n === this.active) || this.tickets[0];
    }

    blankTicket(n) {
        return {
            n:           n,
            lines:       [],
            customer_id: '',
            note:        '',
            card:        null,
            coupon:      '',
            kiosk:       null,
            discount:    null,
            edit:        null,
            day:         this.today()
        };
    }

    // El día del servidor (AAAA-MM-DD): el de los tickets en espera.
    today() {
        return String(dataInit.today || '');
    }

    /*  Los tickets en espera cambiaron fuera de la pantalla (orderTurn.dropAccounts
        al cerrar el turno o el día): se vuelven a leer y se repinta el ticket. */
    reloadTickets() {
        if (!this.pay) return;

        this.restoreTickets();
        this.paintTabs();
        this.ticket();
        this.ticketForm();
        this.renderLines();
    }

    ticketKey() {
        const user = dataInit.user || {};

        return `pro:ventas:espera:v1:${user.id || 0}:${dataInit.branch_id || 0}`;
    }

    readTickets() {
        try {
            return JSON.parse(localStorage.getItem(this.ticketKey()) || 'null');
        } catch (e) {
            return null;
        }
    }

    persistTickets() {
        const tk = this.currentTicket();

        if (!tk || !$('#formOrderTicket').length) return;

        const customer = String($('#of_customer_id').val() || '');

        tk.lines       = this.lines.map((line) => ({ ...line }));
        tk.customer_id = customer === '0' ? '' : customer;
        tk.note        = String($('#of_note').val() || '');

        try {
            localStorage.setItem(this.ticketKey(), JSON.stringify({ active: this.active, tickets: this.tickets }));
        } catch (e) {
            return;
        }
    }

    restoreTickets() {
        const saved     = this.readTickets();
        const products  = new Map((this.opts.products || []).map((p) => [Number(p.id), p]));
        const customers = new Set((this.opts.customers || []).map((c) => String(c.id)));
        const seen      = new Set();
        const today     = this.today();

        let dropped = 0;
        let stale   = 0;

        this.tickets = (saved && Array.isArray(saved.tickets) ? saved.tickets : [])
            .filter((t) => {
                const n   = Number(t && t.n);
                const day = String((t && t.day) || '');
                const ok  = Number.isInteger(n) && n >= 1 && n <= this.maxTickets && !seen.has(n);

                if (!ok) return false;

                // Lo que no se cobró en su día no pasa al siguiente. Sin día (guardado antes) se queda.
                if (day && today && day < today) {
                    if (Array.isArray(t.lines) && t.lines.length) stale++;
                    return false;
                }

                seen.add(n);

                return true;
            })
            .map((t) => {
                const lines = [];

                (Array.isArray(t.lines) ? t.lines : []).forEach((line) => {
                    const quantity = line ? this.qty(line.quantity, 9999) : null;

                    if (quantity === null) {
                        dropped++;
                        return;
                    }

                    if (line.type === 'free') {
                        const name  = String(line.name || '').trim();
                        const price = this.amount(line.price);

                        if (!name || price === null) {
                            dropped++;
                            return;
                        }

                        lines.push(this.withDiscount({
                            id:         0,
                            type:       'free',
                            name:       name,
                            price:      price,
                            quantity:   quantity,
                            details:    String(line.details || ''),
                            dedication: ''
                        }, line.discount));
                        return;
                    }

                    const product = line.type === 'product' ? products.get(Number(line.product_id)) : null;

                    if (!product) {
                        dropped++;
                        return;
                    }

                    const item = {
                        id:         0,
                        type:       'product',
                        product_id: Number(product.id),
                        name:       product.name,
                        price:      Number(product.price),
                        quantity:   quantity,
                        details:    String(line.details || ''),
                        dedication: ''
                    };

                    // «Quitar promoción» se queda con el ticket en espera.
                    if (line.promo_off) item.promo_off = true;

                    lines.push(this.withDiscount(item, line.discount));
                });

                // La tarjeta de un cliente que ya no está en la lista se quita: al cobrar se vuelve a leer.
                const customer = String(t.customer_id || '');
                const card     = this.cardOf(t.card);
                const owner    = card && card.customer_id ? String(card.customer_id) : '';
                const keep     = card && (!owner || customers.has(owner)) ? card : null;

                return {
                    n:           Number(t.n),
                    lines:       lines.slice(0, 100),
                    customer_id: keep && owner ? owner : (customers.has(customer) ? customer : ''),
                    note:        String(t.note || '').slice(0, 255),
                    card:        keep,
                    // El cupón se vuelve a revisar al cobrar (si ya no vale, el servidor lo dice).
                    coupon:      String(t.coupon || '').toUpperCase().replace(/[^A-Z0-9_]/g, '').slice(0, 20),
                    // El ticket del kiosco se vuelve a revisar al cobrar (ya cobrado o de otro día: el servidor lo dice).
                    kiosk:       lines.length ? this.kioskOf(t.kiosk) : null,
                    // Si ya no cabe, el ticket lo dice y el cobro explica por qué (renderTotals).
                    discount:    lines.length ? this.saleDiscountOf(t.discount) : null,
                    // La venta que se edita (Ventas › Editar). El servidor vuelve a revisar el pase y la version al cobrar.
                    edit:        this.editOf(t.edit),
                    day:         String(t.day || '') || today
                };
            })
            .sort((a, b) => a.n - b.n);

        if (!this.tickets.length) this.tickets = [this.blankTicket(1)];

        const active = Number(saved && saved.active);

        this.active = this.tickets.some((t) => t.n === active) ? active : this.tickets[0].n;
        this.lines  = this.currentTicket().lines.map((line) => ({ ...line }));

        const notes = [];

        if (stale) notes.push(`${stale === 1 ? 'Un ticket de otro día se descartó' : `${stale} tickets de otro día se descartaron`}: lo que no se cobró en su día no pasa al siguiente.`);
        if (dropped) notes.push(`${dropped} ${dropped === 1 ? 'producto ya no está en el catálogo y se quitó' : 'productos ya no están en el catálogo y se quitaron'}. Los precios se tomaron del catálogo actual.`);

        if (notes.length) {
            alert({
                icon:     'info',
                title:    'Tickets en espera actualizados',
                text:     notes.join(' '),
                btn1:     true,
                btn1Text: 'Entendido'
            });
        }
    }

    snapshot() {
        return '';
    }

    // Tocar un producto que ya está en la venta le suma 1 sin pasar por canAdd():
    // por eso aquí también se pide el turno. El mismo producto tocado dos veces
    // seguidas (menos de medio segundo, un doble clic) suma una sola vez.
    addProduct(id) {
        const now = Date.now();

        if (this.lastTap.id === id && now - this.lastTap.at < 500) return;

        this.lastTap = { id: id, at: now };

        if (!this.turnReady('agregar productos')) return;

        super.addProduct(id);
    }

    // Sin turno no entra nada nuevo: ni producto del catálogo ni línea libre.
    canAdd() {
        if (!this.turnReady('agregar productos')) return false;
        if (this.lines.length < 100) return true;

        this.warn('Una venta admite hasta 100 productos.');

        return false;
    }

    // Sin turno de hoy no se agregan productos ni se cobra: avisa con «Abrir turno»
    // (OrderTurn.locked) y devuelve false. what: lo que se quiso hacer.
    turnReady(what) {
        const turn = dataInit.turn;

        if (this.hasTurn()) return true;

        orderTurn.locked({
            title:   turn ? 'Turno de otro día' : 'Sin turno abierto',
            message: turn
                ? `El turno ${turn.folio} es de otro día. Ciérralo y abre el de hoy para ${what}.`
                : `Abre un turno de caja en esta sucursal para ${what}.`
        });

        return false;
    }

    // Turno abierto de hoy en esta sucursal (uno de otro día no cuenta).
    hasTurn() {
        const turn = dataInit.turn;

        return !!(turn && !turn.old);
    }

    can(action) {
        return (dataInit.actions || []).includes(action);
    }

    canSell(action) {
        return (dataInit.sales || []).includes(action);
    }

    lsOrders() {
        this.paintTurn();
    }
}

// -- SalePay --

/*  Cobrar la venta con la ventana de pagos de Pedidos (OrderPay, pedido-cobro.js):
    la misma tabla de formas de pago como Soft, el teclado táctil, el descuento
    con motivo y la confirmación antes de mandar. La venta suma lo suyo:
      - Cambio: en efectivo se puede dar más que la cuenta (venta de $600,
        recibe $1,000); el cambio sale arriba, en el recuadro del medio.
      - Teclas: ↑ / ↓ cambian de fila (quickKey).
      - Monedero: una forma de pago más, solo si el cliente tiene saldo. La
        fila que cubre lo que falta no pasa de ese saldo (autoCap).
      - «¿Cómo queda el saldo?» (plan-ventas-saldo.html, como Pulpos desde el
        06/12/2026): si no paga todo, lo que falte queda A crédito (el cliente
        con su crédito encendido, con tope o sin tope, y el rol con la casilla
        «Vender a crédito»; fecha de pago opcional) o se Aparta (anticipo
        mínimo de la sucursal y fecha para recoger; se entrega al liquidar).
        Las dos piden cliente y la venta queda pendiente.
      - Tarjeta de lealtad: si su tipo descuenta, ese es el descuento; con los
        sellos completos, «Canjear premio»; con un regalo de nivel por
        canjear, «Canjear regalo» (sus productos entran en $0; no cambia el total).
    Al confirmar se manda addSale (no payOrder): la venta se crea ya cobrada. */
class SalePay extends OrderPay {

    // -- Initial --

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'SalePay';
        this.balanceMode  = '';   // '' | 'credit' | 'layaway'
        this.pickupDate   = '';
        this.dueDate      = '';
        this.redeem       = false;
        this.gift         = false;   // «Canjear regalo» encendido
        this.card         = null;
        this.account      = null;
    }

    // Arma lo que OrderPay.start espera de payOptions con lo que ya tiene la pantalla: no se pide nada al ctrl.
    openSale() {
        if (this.loading || this.saving || this.isOpen) return;

        sale.refreshPromo();

        const subtotal = sale.saleTotal();
        const purse    = sale.opts.wallet_method;
        const turn     = dataInit.turn;
        const branchId = Number(dataInit.branch_id) || 0;

        this.account     = this.editAccount(sale.customerAccount(), sale.currentTicket().edit);
        this.card        = sale.currentTicket().card || null;
        this.balanceMode = '';
        this.pickupDate  = this.dayPlus(15);   // Sugerida; se elige otra con 7 / 15 / 30 días o el calendario.
        this.dueDate     = '';
        this.redeem      = false;
        this.gift        = false;

        // El monedero se ofrece solo si el cliente trae saldo.
        const methods = (sale.opts.methods || []).slice();

        if (purse && this.account && this.account.wallet > 0.005) methods.push(purse);

        // ¿A dónde entra el dinero? (OrderPay): la lista de cuentas es la misma de sale.opts, así «Nueva cuenta» la deja ahí.
        if (!Array.isArray(sale.opts.bank_accounts)) sale.opts.bank_accounts = [];

        this.start({
            order:           { id: 0, folio: '', customer: sale.customerName(), subtotal: subtotal, discount_amount: 0, discount_reason: '', total: subtotal, paid: 0 },
            payments:        [],
            can_pay:         true,
            reasons:         sale.opts.reasons || [],
            banks:           sale.opts.banks || [],
            can_add_account: !!sale.opts.can_add_account,
            branch_id:       branchId,
            branches:        [{
                id:       branchId,
                name:     sale.opts.branch || 'Esta sucursal',
                session:  true,
                turn:     turn ? { folio: turn.folio, opened_at: turn.opened_at, opened_by: turn.opened_by, old: !!turn.old } : null,
                block:    null,
                methods:  methods,
                accounts: sale.opts.bank_accounts
            }]
        }, false, {});

        // is-sale: un poco más alta que la de Pedidos, por «¿A dónde entra el dinero?» (order.css).
        $('#modalOrderPay').addClass('is-sale');
    }

    // -- Textos --

    noun()         { return 'Venta'; }
    theNoun()      { return 'la venta'; }
    prefix()       { return 'V'; }
    noClient()     { return 'Público en general'; }
    paidLabel()    { return 'Venta pagada completamente'; }
    paidShort()    { return 'Venta pagada.'; }
    keyOnSettled() { return false; }
    fillsBalance() { return false; }   // Abre vacía (21/12/2026): el importe se escribe o se toca una forma. Ctrl + Enter sigue cobrando efectivo exacto.
    originLabel()  { return 'Origen de la venta'; }

    // -- Cuentas --

    /*  Editando una venta, al guardar regresa al monedero lo que se pagó con él
        y se anula lo que se debía a crédito: el mismo cliente los puede volver
        a usar en este cobro (el servidor lo cuenta igual, accountCheck). */
    editAccount(account, edit) {
        if (!account || !edit) return account;

        const out = { ...account };

        if (edit.customer_id === out.id && edit.purse > 0.005) out.wallet = ordRound(out.wallet + edit.purse);
        if (edit.debt_customer === out.id && edit.debt > 0.005 && out.creditOn && !out.creditOpen) out.credit = ordRound(out.credit + edit.debt);

        return out;
    }

    // Si el monedero cubre lo que falta, no pasa de su saldo.
    autoCap(m) {
        return m.wallet && this.account ? this.account.wallet : Infinity;
    }

    /*  Las cuentas de OrderPay más las de la venta. short = lo que falta por
        cubrir; con una forma de saldo elegida, rest = lo que queda a deber
        (credit es ese mismo monto solo si es a crédito). */
    calc() {
        const c       = super.calc();
        const inPurse = ordRound(c.payments.reduce((sum, p) => sum + ((this.methodOf(p.method_id) || {}).wallet ? p.amount : 0), 0));
        const mode    = this.balanceMode;

        this.readDates();

        c.short      = Math.max(0, ordRound(c.balance - c.applied));
        c.mode       = c.short > 0.005 ? mode : '';
        c.rest       = c.mode ? c.short : 0;
        c.credit     = c.mode === 'credit' ? c.rest : 0;
        c.walletOver = !!this.account && inPurse > this.account.wallet + 0.005;
        c.creditOver = c.credit > 0.005 && c.credit > this.creditFree() + 0.005;

        // Apartado: lo cobrado hoy tiene que llegar al anticipo mínimo (mismo redondeo que layawayMinimum del servidor).
        c.layawayMin   = c.mode === 'layaway' ? this.layawayMinimum(c.balance) : 0;
        c.layawayShort = c.mode === 'layaway' ? Math.max(0, ordRound(c.layawayMin - c.applied)) : 0;
        c.pickup       = c.mode === 'layaway' ? this.pickupDate : '';
        c.dueDate      = c.mode === 'credit' ? this.dueDate : '';

        return c;
    }

    // Lo que el cliente todavía puede deber: Infinity = sin tope, 0 = sin crédito.
    creditFree() {
        if (!this.account || !this.account.creditOn) return 0;

        return this.account.creditOpen ? Infinity : this.account.credit;
    }

    // Lo que frena el cobro, en orden. '' = se puede cobrar.
    problem(c) {
        const today = String(dataInit.today || '');

        if (c.d.error)             return c.d.error;
        if (c.bad)                 return `El monto de ${c.bad.name} no es válido.`;
        if (c.badRec)              return 'El monto recibido en efectivo no es válido.';
        if (c.over > 0.005)        return `Los pagos pasan de lo que se cobra por ${money(c.over)}. Se cobran ${money(c.balance)}: no se cobra de más.`;
        if (c.walletOver)          return `El monedero de ${this.o.customer} solo tiene ${money(this.account.wallet)}.`;
        if (c.payments.length > 6) return 'Un cobro admite hasta 6 métodos de pago.';
        if (c.missing > 0.005)     return `Faltan ${money(c.missing)} por recibir en efectivo.`;
        if (c.noDest.length)       return `Elige a qué cuenta entra el pago con ${c.noDest.map((m) => m.name).join(' y ')}.`;
        if (c.creditOver)          return `El crédito disponible de ${this.o.customer} es ${money(this.creditFree())} y faltan ${money(c.credit)}. Cobra hoy la diferencia o aparta la venta.`;

        if (c.layawayShort > 0.005) {
            return `El anticipo mínimo es ${money(c.layawayMin)} (${this.layawayPercent()} % del total). Faltan ${money(c.layawayShort)}.`;
        }

        if (c.mode === 'layaway' && !this.validDay(c.pickup)) return 'Elige hasta qué día se aparta.';
        if (c.mode === 'layaway' && c.pickup < today)        return 'La fecha para recoger no puede ser de un día pasado.';
        if (c.mode === 'credit' && c.dueDate !== '' && !this.validDay(c.dueDate)) return 'La fecha de pago no es válida.';
        if (c.mode === 'credit' && c.dueDate !== '' && c.dueDate < today)         return 'La fecha de pago no puede ser de un día pasado.';

        if (!c.mode && c.short > 0.005) {
            if (c.applied <= 0) return `Escribe cuánto paga el cliente${this.account ? ' o elige cómo queda el saldo' : ''}.`;

            return `Faltan ${money(c.short)} por cobrar. Escríbelos en otra forma de pago${this.account ? ' o elige cómo queda el saldo' : ''}.`;
        }

        return '';
    }

    /*  El botón dice solo «Cobrar» (01/12/2026: sin monto ni forma; el monto y lo
        que pasa ya van en el renglón de la izquierda, paintResult) y la tecla F2
        al lado (saveKey). El ícono sigue a la forma. Crédito sin cobro y apartado son
        otra acción y conservan su texto. Devuelve [texto, ícono]. */
    saveLabel(c) {
        if (c.credit > 0.005) {
            return c.applied > 0
                ? ['Cobrar', 'calendar-clock']
                : [`Vender a crédito · ${money(c.credit)}`, 'calendar-clock'];
        }

        if (c.mode === 'layaway') return [`Apartar · anticipo ${money(c.applied)}`, 'package-check'];

        if (c.bad || c.over > 0.005 || c.applied <= 0) return ['Cobrar', 'check'];
        if (c.payments.length > 1) return ['Cobrar', 'layers'];

        const m = this.methodOf(c.payments[0].method_id);

        return ['Cobrar', m ? m.icon : 'check'];
    }

    // Lo que va a pasar, en una sola línea del pie.
    paintResult(c) {
        const res = document.getElementById('paRes');

        if (!res) return;

        const tail = 'Queda pagada';

        let st;   // [clase, etiqueta, monto, nota]

        if (c.d.error)                                      st = ['is-bad', 'Corrige', '', 'El descuento no es válido'];
        else if (c.bad)                                     st = ['is-bad', 'Corrige', '', `El monto de ${c.bad.name} no es válido`];
        else if (c.badRec)                                  st = ['is-bad', 'Corrige', '', 'Lo recibido en efectivo no es válido'];
        else if (c.over > 0.005)                            st = ['is-bad', 'Sobran', money(c.over), 'No se cobra de más: baja algún monto'];
        else if (c.walletOver)                              st = ['is-bad', 'Monedero insuficiente', '', `Tiene ${money(this.account.wallet)}`];
        else if (c.creditOver)                              st = ['is-bad', 'Crédito insuficiente', '', `Disponible ${money(this.creditFree())}`];
        else if (c.missing > 0.005)                         st = ['is-bad', 'Faltan', money(c.missing), 'El efectivo recibido no alcanza'];
        else if (c.noDest.length)                           st = ['is-bad', 'Falta la cuenta', '', `Elige a dónde entra ${c.noDest.map((m) => m.name).join(' y ')}`];
        else if (c.layawayShort > 0.005)                    st = ['is-bad', 'Anticipo mínimo', money(c.layawayMin), `Faltan ${money(c.layawayShort)}`];
        else if (c.credit > 0.005)                          st = ['is-info', 'A crédito', money(c.credit), c.dueDate ? `Paga antes del ${this.dayText(c.dueDate)}` : `Lo debe ${this.o.customer}`];
        else if (c.mode === 'layaway')                      st = ['is-info', 'Apartado · resta', money(c.rest), this.validDay(c.pickup) ? `Se entrega al liquidar · recoger antes del ${this.dayText(c.pickup)}` : 'Elige hasta qué día se aparta'];
        else if (c.short > 0.005 && c.applied <= 0)         st = ['', 'Sin monto', '', this.account ? 'Escribe cuánto paga o elige cómo queda el saldo' : 'Escribe cuánto paga el cliente'];
        else if (c.short > 0.005)                           st = ['is-bad', 'Faltan', money(c.short), this.account ? 'Agrega otra forma o elige cómo queda el saldo' : 'Agrega otra forma de pago'];
        else if (c.change > 0.005)                          st = ['is-ok', 'Cambio', money(c.change), tail];
        else if (c.payments.length === 1 && c.cashPaid > 0) st = ['is-ok', 'Efectivo exacto', '', tail];
        else if (c.applied > 0)                             st = ['is-ok', 'Cobra', money(c.applied), tail];
        else                                                st = ['is-ok', 'Sin cobro', '', 'La venta queda en $0'];

        res.className = `pa-res${st[0] ? ` ${st[0]}` : ''}`;
        res.innerHTML = `<span>${esc(st[1])}</span>${st[2] ? `<b>${st[2]}</b>` : ''}<small>· ${esc(st[3])}</small>`;

        this.paintChange(c);
    }

    // El Monedero es una forma más; su pista es el saldo del cliente. La cuenta de cada forma la marca OrderPay (m.account).
    payMethods() {
        const list  = super.payMethods();
        const purse = sale.opts.wallet_method;

        list.forEach((m) => {
            if (!purse || m.wallet || m.id !== Number(purse.id)) return;

            m.wallet = true;
            m.hint   = this.methodHint(m);
        });

        return list;
    }

    methodHint(m) {
        return m && m.wallet && this.account ? `Saldo ${money(this.account.wallet)}` : super.methodHint(m);
    }

    // -- Piezas de la ventana --

    // Sin pestañas: una venta nueva no tiene historial de pagos. Junto a cerrar, Aplicar descuento (openDiscount).
    headHtml() {
        return '<div class="pa-head">'
            +   '<div class="pa-head-top">'
            +     `<div class="pa-head-ico">${this.ico('banknote')}</div>`
            +     '<div class="pa-head-text"><h2 id="paTitle">Cobrar venta</h2>'
            +       '<p class="pa-head-meta">'
            +         `<span>${this.ico('receipt-text')}<b>Ticket ${Number(sale.active)}</b></span>`
            +         `<span class="is-client">${this.ico('user')}<em>${esc(this.o.customer || this.noClient())}</em></span>`
            +       '</p>'
            +     '</div>'
            +     `<button type="button" class="pa-x pa-disc-open" data-act="discount" title="Aplicar descuento" aria-label="Aplicar descuento">${this.ico('tag')}</button>`
            +     `<button type="button" class="pa-x" data-act="close" aria-label="Cerrar">${this.ico('x')}</button>`
            +   '</div>'
            + '</div>';
    }

    // Los recuadros (Total, Cambio y Restante) y el cambio son los de OrderPay (summaryHtml, paintChange).

    // Una sola sucursal: la de la sesión, con su turno.
    branchesHtml(lock) {
        const b    = this.cobroBranch();
        const t    = b.turn;
        const line = t && !t.old ? `<span class="pa-dot pa-turn-open"></span>Turno ${esc(t.folio)} abierto` : this.turnLine(b);

        return '<div class="pa-field">'
            +   this.label('Sucursal que cobra')
            +   `<div class="pa-branch is-cobro" title="${esc(this.turnTitle(b))}">`
            +     `<span class="pa-branch-ico">${this.ico('landmark')}</span>`
            +     `<span class="pa-branch-text"><b>${esc(b.name)}</b><small>${line}</small></span>`
            +   '</div>'
            +   this.alertHtml(lock)
            + '</div>';
    }

    // A la derecha: quién cobra, la tarjeta, cómo queda el saldo y el tip de caja. El descuento se pone en el ticket.
    infoHtml(lock) {
        const off = lock ? ' disabled' : '';
        const cls = lock ? ' is-locked' : '';

        return this.branchesHtml(lock)
            + `<fieldset class="pa-set${cls}"${off}>`
            +   this.cardHtml()
            +   `<div class="pa-field pa-bal" id="paBalance">${this.balanceHtml()}</div>`
            + '</fieldset>'
            + this.tipHtml();
    }

    // Lo que hace la tarjeta de lealtad y, con los sellos completos, «Canjear premio».
    cardHtml() {
        const card = this.card;

        if (!card) return '';

        const parts = [];

        if (card.discount_percent > 0) parts.push(`${card.discount_percent} % de descuento`);
        if (card.points_percent > 0)   parts.push(this.account ? `${card.points_percent} % de lo pagado va al monedero` : 'sin cliente no suma puntos');
        if (card.stamp_goal > 0)       parts.push(`lleva ${sale.stampsText(card)} y suma 1 por cada ${money(card.stamp_amount)} pagados`);

        const note = `<p class="pa-note-line">${this.ico('credit-card')}<span>Tarjeta <b>${esc(card.type)}</b> · ${esc(card.number)}${parts.length ? ': ' + parts.join(' y ') : ''}.</span></p>`;

        const reward = card.stamp_goal > 0 && card.rewards > 0
            ? `<button type="button" class="pa-extra-btn${this.redeem ? ' is-on' : ''}" id="paReward" data-act="reward" aria-pressed="${this.redeem}">${this.ico('gift')}<span>Canjear premio: <b>${esc(card.reward_name)}</b> (hasta ${money(card.reward_value)})</span></button>`
            : '';

        // Regalo de nivel: sus productos se agregan al ticket en $0 al cobrar.
        const gift = card.gift
            ? `<button type="button" class="pa-extra-btn${this.gift ? ' is-on' : ''}" id="paGift" data-act="gift" aria-pressed="${this.gift}">${this.ico('gift')}<span>Canjear regalo: <b>${esc(card.gift.name)}</b>${card.gift.text ? ` (${esc(card.gift.text)}, en $0)` : ' (en $0)'}</span></button>`
            : '';

        return note + reward + gift;
    }

    // ¿A dónde entra el dinero? y «Nueva cuenta» son de OrderPay (pedido-cobro.js): Pedidos los usa igual.

    // -- Cómo queda el saldo --

    /*  Dos botones: A crédito y Apartar. El que no aplica se ve apagado y, al
        tocarlo, dice por qué (balanceBlock). Debajo, una línea con lo que
        significa y, según la forma, la fecha de pago o la de recoger. */
    balanceHtml() {
        const mode = this.balanceMode;
        const opt  = (key, text) => {
            const why = this.balanceBlock(key);
            const on  = mode === key;

            return `<button type="button" class="pa-bal-btn${on ? ' is-on' : ''}${why ? ' is-off' : ''}" data-act="balance" data-value="${key}"`
                 + ` aria-pressed="${on}"${why ? ` aria-disabled="true" title="${esc(why)}"` : ''}>${text}</button>`;
        };

        return this.label('¿Cómo queda el saldo?', 'Si falta')
            + '<div class="pa-bal-opts" role="group" aria-label="Cómo queda el saldo">'
            +   opt('credit', 'A crédito')
            +   opt('layaway', 'Apartar')
            + '</div>'
            + `<p class="pa-hint pa-bal-hint">${esc(this.balanceHint())}</p>`
            + this.balanceExtra();
    }

    // '' = se puede elegir; si no, la razón en una frase.
    balanceBlock(key) {
        const name = this.o && this.o.customer ? this.o.customer : 'el cliente';

        if (!this.account) return 'Elige un cliente: «Público en general» no puede quedar a deber.';

        if (key === 'credit') {
            if (!(sale.opts.balance && sale.opts.balance.can_credit)) return 'Tu rol no puede vender a crédito: pídele al Dueño la casilla «Vender a crédito».';
            if (!this.account.creditOn)                               return `${name} no puede comprar a crédito. Enciéndelo en su ficha de Clientes.`;
            if (!(this.creditFree() > 0.005))                         return `${name} ya llegó a su límite de crédito.`;
        }

        return '';
    }

    // Lo que hace la forma elegida (o qué ofrece cada una si no hay ninguna).
    balanceHint() {
        const free = this.creditFree();

        switch (this.balanceMode) {
            case 'credit':  return `Se lleva el producto y paga después con abonos.${Number.isFinite(free) ? ` Disponible ${money(free)}.` : ''}`;
            case 'layaway': return `Deja al menos ${this.layawayPercent()} % y se lleva el producto al liquidar.`;
        }

        return this.account ? 'Elige una si el cliente no paga todo hoy.' : 'Con un cliente elegido.';
    }

    // Apartado: hasta qué día (7, 15, 30 días o el calendario). A crédito: fecha de pago, opcional.
    balanceExtra() {
        const min = String(dataInit.today || '');

        if (this.balanceMode === 'layaway') {
            const chip = (days) => {
                const day = this.dayPlus(days);

                return `<button type="button" class="pa-bal-chip${this.pickupDate === day ? ' is-on' : ''}" data-act="pickup" data-value="${days}">${days} días</button>`;
            };

            return '<div class="pa-bal-date">'
                +   '<span>Recoger antes del</span>'
                +   `<input type="date" id="paPickup" class="pa-input" min="${esc(min)}" value="${esc(this.pickupDate)}" aria-label="Recoger antes del">`
                + '</div>'
                + `<div class="pa-bal-chips">${chip(7)}${chip(15)}${chip(30)}</div>`;
        }

        if (this.balanceMode === 'credit') {
            return '<div class="pa-bal-date">'
                +   '<span>Fecha de pago <small>(opcional)</small></span>'
                +   `<input type="date" id="paDue" class="pa-input" min="${esc(min)}" value="${esc(this.dueDate)}" aria-label="Fecha de pago, opcional">`
                + '</div>';
        }

        return '';
    }

    paintBalance() {
        $('#paBalance').html(this.balanceHtml());
        this.icons();
    }

    // Las fechas se leen del campo al calcular: el input de OrderPay ya repinta al teclear.
    readDates() {
        const pickup = document.getElementById('paPickup');
        const due    = document.getElementById('paDue');

        if (due) this.dueDate = String(due.value || '');

        if (pickup) {
            this.pickupDate = String(pickup.value || '');

            // Una fecha escrita a mano apaga el atajo que ya no coincide.
            $('#paBalance .pa-bal-chip').each((i, chip) => {
                $(chip).toggleClass('is-on', this.dayPlus(Number(chip.dataset.value)) === this.pickupDate);
            });
        }
    }

    layawayPercent() {
        const pct = Number(sale.opts.balance ? sale.opts.balance.layaway_min : 30);

        return Number.isFinite(pct) ? pct : 30;
    }

    // Igual que layawayMinimum del servidor: % del total, al centavo hacia arriba.
    layawayMinimum(due) {
        return ordRound(Math.ceil(Number((due * this.layawayPercent()).toFixed(4))) / 100);
    }

    // 'YYYY-MM-DD' de hoy (dataInit.today) más n días.
    dayPlus(days) {
        const [y, m, d] = String(dataInit.today || '').split('-').map(Number);
        const base      = y ? new Date(y, m - 1, d) : new Date();

        base.setDate(base.getDate() + days);

        return `${base.getFullYear()}-${String(base.getMonth() + 1).padStart(2, '0')}-${String(base.getDate()).padStart(2, '0')}`;
    }

    validDay(value) {
        return /^\d{4}-\d{2}-\d{2}$/.test(String(value || ''));
    }

    dayText(value) {
        const [y, m, d] = String(value || '').split('-');

        return d ? `${d}/${m}/${y}` : '';
    }

    // -- Descuento de la tarjeta --

    /*  Mismo redondeo que el servidor (cardDiscount y rewardDiscount en ctrl-ventas.php).
        Sin tarjeta: el del ticket (Aplicar descuento) si cabe, como lo muestra el
        ticket; si no, la promo por monto. */
    discountCalc() {
        if (!this.cardDiscounts()) {
            const d = sale.currentTicket().discount;

            if (d && !sale.saleDiscountFail(d)) {
                const amount = sale.saleOff(d);

                return {
                    amount:  amount,
                    error:   '',
                    reason:  this.reasons.find((r) => Number(r.id) === Number(d.reason_id)),
                    value:   d.value,
                    mode:    d.mode,
                    auth:    d.auth ? d.auth.token : '',
                    percent: this.o.subtotal > 0 ? ordRound(amount / this.o.subtotal * 100) : 0
                };
            }

            const promo = sale.orderPromo(this.o.subtotal);

            if (!promo) return { amount: 0, error: '' };

            return { amount: promo.amount, error: '', reason: null, value: promo.amount, percent: promo.percent, promo: promo };
        }

        if (this.redeem) {
            const amount = ordRound(Math.min(this.card.reward_value, this.o.subtotal));

            return {
                amount:  amount,
                error:   '',
                reason:  null,
                value:   amount,
                percent: this.o.subtotal > 0 ? ordRound(amount / this.o.subtotal * 100) : 0,
                card:    true
            };
        }

        // Sin los productos de una promo que no se acumula (sale.cardBase).
        return {
            amount:  sale.cardOff(sale.cardBase(), this.card),
            error:   '',
            reason:  null,
            value:   this.card.discount_percent,
            percent: this.card.discount_percent,
            card:    true
        };
    }

    // El descuento lo pone la tarjeta: su porcentaje o el premio de sellos que se va a canjear.
    cardDiscounts() {
        return !!(this.card && (this.card.discount_percent > 0 || this.redeem));
    }

    // -- Confirmar y guardar --

    /*  «Cobrar» en la ventana ya es la confirmación: la venta pagada completa se
        cobra sin «¿Cobrar venta?» (Hick: un paso y una decisión menos). Crédito,
        apartado, cortesía por autorizar o algo que no cuadra siguen el flujo de OrderPay. */
    save() {
        if (this.confirmCalc || this.delPay || this.busy || !document.getElementById('paPayForm') || this.lockState()) return super.save();

        const c = this.calc();

        // Editando una venta siempre pregunta: cambia algo que ya estaba cobrado.
        if (c.mode || c.d.needAuth || this.problem(c) || sale.currentTicket().edit) return super.save();

        c.note           = String($('#paNote').val() || '').trim();
        this.confirmCalc = c;
        this.commit();
    }

    // Ctrl + Enter editando una venta: también pasa por la pregunta (save).
    quickCharge() {
        if (sale.currentTicket().edit) return this.save();

        super.quickCharge();
    }

    // La confirmación de Pedidos con lo de la venta: cuánto se cobra, en qué, el cambio y el crédito.
    confirmHtml(c) {
        const b    = this.cobroBranch();
        const all  = c.credit > 0.005 && c.applied <= 0;
        const name = (id) => {
            const m = this.methodOf(id);
            const a = m && m.account ? this.destOf(m) : null;

            return m ? esc(m.name) + (a ? ` · ${esc(a.alias || this.bankOf(a.bank).name)}` : '') : 'Pago';
        };
        const row  = (dt, dd, rowCls = '', ddCls = '') => `<div${rowCls ? ` class="${rowCls}"` : ''}><dt>${dt}</dt><dd${ddCls ? ` class="${ddCls}"` : ''}>${dd}</dd></div>`;
        const why  = c.d.reason ? esc(c.d.reason.name) : (c.d.promo ? `promoción ${esc(c.d.promo.name)}` : (this.redeem ? 'premio de la tarjeta' : 'tarjeta'));

        // Título, ícono y botón según cómo queda el saldo. Editando: guarda los cambios con el mismo folio.
        const edit = sale.currentTicket().edit;
        const head = edit ? ['pencil-line', '¿Guardar los cambios de la venta?', 'Sí, guardar']
            : c.mode === 'layaway' ? ['package-check', '¿Apartar la venta?', 'Sí, apartar']
            : all ? ['calendar-clock', '¿Vender a crédito?', 'Sí, vender']
            : ['banknote', '¿Cobrar venta?', 'Sí, cobrar'];

        // Cómo estaba: el total y lo que se cobró antes (sale del corte) o lo que debía a crédito (se anula).
        const before = !edit ? ''
            : row('Antes', money(edit.due) + (edit.paid > 0.005 ? ` · cobrado ${money(edit.paid)}${edit.methods ? ' en ' + esc(edit.methods) : ''}` : '') + (edit.debt > 0.005 ? ` · a crédito ${money(edit.debt)}` : ''))
            + (edit.paid > 0.005 ? row('Lo cobrado antes', 'Sale del corte') : '');

        const owe = c.mode === 'layaway'
            ? row('Resta', money(c.rest)) + row('Recoger antes del', esc(this.dayText(c.pickup))) + row('Almacén', 'Sale al entregarse')
            : (c.dueDate ? row('Fecha de pago', esc(this.dayText(c.dueDate))) : '');

        let how = '';

        if (c.payments.length === 1)    how = row('Forma de pago', name(c.payments[0].method_id));
        else if (c.payments.length > 1) how = c.payments.map((p) => row(name(p.method_id), money(p.amount))).join('');

        return '<div class="pa-confirm" id="paConfirm" role="alertdialog" aria-modal="true" aria-labelledby="paConfirmTitle">'
            +   '<div class="pa-confirm-card">'
            +     `<div class="pa-confirm-head"><div class="pa-head-ico">${this.ico(head[0])}</div><h3 id="paConfirmTitle">${head[1]}</h3><p>Ticket ${Number(sale.active)} · ${esc(this.o.customer || this.noClient())}</p></div>`
            +     '<dl class="pa-confirm-rows">'
            +       before
            +       row(c.mode === 'layaway' ? 'Anticipo' : 'Se cobra', money(c.applied), 'is-big')
            +       how
            +       (c.change > 0.005 ? row('Recibe', `${money(c.cashGiven)} · cambio ${money(c.change)}`) : '')
            +       (c.d.amount > 0 ? row('Descuento', `−${money(c.d.amount)} · ${why}`) : '')
            +       (this.gift && this.card && this.card.gift ? row('Regalo', `${esc(this.card.gift.name)} · en $0`) : '')
            +       (c.credit > 0.005 ? row('A crédito', money(c.credit)) : '')
            +       owe
            +       row('Sucursal que cobra', esc(b.name), '', 'is-brand')
            +     '</dl>'
            +     '<div class="pa-confirm-foot">'
            +       '<button type="button" class="pa-btn" data-act="confirm-no">Cancelar</button>'
            +       `<button type="button" class="pa-btn is-primary" id="paConfirmYes" data-act="confirm-yes"><span data-label>${head[2]}</span></button>`
            +     '</div>'
            +   '</div>'
            + '</div>';
    }

    // «Sí, cobrar»: addSale crea la venta ya cobrada. El candado (busy) y el token impiden un segundo cobro.
    async commit() {
        if (this.busy || !this.confirmCalc) return;

        const c        = this.confirmCalc;
        const customer = String($('#of_customer_id').val() || '');
        // Venta reabierta (Ventas › Editar): editSale la guarda con el mismo folio.
        const edit     = sale.currentTicket().edit;

        this.setBusy(true);
        $('#paConfirmYes').prop('disabled', true).find('[data-label]').text(edit ? 'Guardando…' : 'Cobrando…');

        // El descuento de la tarjeta y la promo por monto los calcula el servidor: solo se manda el del ticket.
        const discount = c.d.amount > 0 && !c.d.card && !c.d.promo
            ? JSON.stringify({
                reason_id: c.d.reason.id,
                percent:   c.d.mode === 'percent' ? c.d.value : '',
                amount:    c.d.mode === 'amount' ? c.d.value : '',
                note:      '',
                auth:      c.d.auth || ''
            })
            : '';

        const data = await useFetch({
            url:  this._link,
            data: {
                opc:         edit ? 'editSale' : 'addSale',
                id:          edit ? edit.id : '',
                version:     edit ? edit.version : '',
                token:       this.token,
                customer_id: customer === '0' ? '' : customer,
                note:        String($('#of_note').val() || '').trim(),
                lines:       JSON.stringify(sale.payload()),
                // Cada pago con la cuenta a donde entra (tarjeta y transferencia; el servidor la exige).
                payments:    c.payments.length ? JSON.stringify(c.payments.map((p) => ({ ...p, account_id: this.dest[p.method_id] || '' }))) : '',
                discount:    discount,
                // Cómo queda lo que no se pagó (balanceInput en ctrl-ventas.php). credit se queda por las pantallas de antes.
                balance:     c.mode || '',
                credit:      c.credit > 0.005 ? '1' : '',
                pickup_date: c.mode === 'layaway' ? c.pickup : '',
                due_date:    c.mode === 'credit' ? c.dueDate : '',
                card_id:     this.card ? this.card.id : '',
                redeem:      this.card && this.redeem ? '1' : '',
                // Regalo de nivel: el servidor agrega sus productos en $0 y lo marca canjeado.
                gift_id:     this.card && this.card.gift && this.gift ? this.card.gift.id : '',
                // Lo que la pantalla calculó de promociones: el servidor lo compara (409 si cambió).
                promos:      JSON.stringify(sale.promoPayload(c.d.promo || null)),
                coupon:      sale.currentTicket().coupon || '',
                // Ticket del kiosco que se cobra con esta venta (el servidor lo marca cobrado).
                kiosk_id:    sale.currentTicket().kiosk ? sale.currentTicket().kiosk.id : ''
            }
        });

        // Sin turno: la ventana se cierra y se ofrece abrirlo; la venta sigue en el ticket.
        if (data && data.status == 423) {
            this.closeQuiet('modalOrderPay', this.modal.close);
            this.busy = false;
            orderTurn.locked(data);
            return;
        }

        // Editando, venció el pase de la contraseña: se pide y se vuelve a cobrar. El ticket sigue igual.
        if (edit && data && data.reopen_key) {
            this.closeQuiet('modalOrderPay', this.modal.close);
            this.busy = false;
            sale.askReopenKey(edit.id, () => sale.charge());
            return;
        }

        // Las promociones cambiaron (empezó o terminó una, o llegó a su límite): el ticket se repinta y se cobra otra vez.
        if (data && data.status == 409 && data.promo_code === 'promo_changed') {
            this.closeQuiet('modalOrderPay', this.modal.close);
            this.busy = false;

            sale.promoRefresh(data);

            alert({
                icon:     'warning',
                title:    data.title || 'Las promociones cambiaron',
                text:     data.message || 'Revisa el total y cobra otra vez.',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        if (!data || data.status != 200) {
            this.setBusy(false);
            this.confirmCalc = null;
            $('#paConfirm').remove();

            alert({
                icon:     data && data.status && data.status < 500 ? 'warning' : 'error',
                title:    edit ? 'No se guardaron los cambios' : 'No se registró la venta',
                text:     (data && data.message) || 'Revisa la conexión y vuelve a intentar. No se cobra dos veces.',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        this.closeQuiet('modalOrderPay', this.modal.close);
        this.busy = false;

        orderTurn.touch();

        sale.afterSale(data);
    }

    // Ctrl + Enter (quickCharge), ↑ / ↓ y «Nueva cuenta» son de OrderPay: Pedidos los usa igual.

    // -- Eventos --

    act(name, el) {
        if (name === 'discount') return this.openDiscount();
        if (name === 'balance')  return this.toggleBalance(String(el.dataset.value || ''));
        if (name === 'pickup')   return this.pickDays(Number(el.dataset.value) || 0);
        if (name === 'reward')   return this.toggleReward();
        if (name === 'gift')     return this.toggleGift();

        super.act(name, el);
    }

    /*  Con una forma de saldo elegida, ninguna fila cubre lo que falta: se escribe
        lo que paga hoy y el resto queda a deber. Tocar la misma otra vez la quita
        y queda como abrió: vacía. La que no aplica solo dice por qué. */
    toggleBalance(key) {
        const why = this.balanceBlock(key);

        if (why) return this.warn(why);

        const old = this.fieldInput(this.auto);

        this.balanceMode = this.balanceMode === key ? '' : key;

        if (this.balanceMode) {
            if (old) old.value = '';
            this.auto = 0;
        }

        this.paintBalance();
        this.paintCalc();
        this.focusField(this.homeId());
    }

    // Atajos del apartado: hoy + 7, 15 o 30 días.
    pickDays(days) {
        if (!days) return;

        this.pickupDate = this.dayPlus(days);

        $('#paPickup').val(this.pickupDate);
        $('#paBalance .pa-bal-chip').each((i, chip) => {
            $(chip).toggleClass('is-on', Number(chip.dataset.value) === days);
        });

        this.paintCalc();
    }

    // Canjear el premio de sellos: es el descuento de la venta, así que toma el lugar del del ticket.
    toggleReward() {
        this.redeem = !this.redeem;

        $('#paReward').toggleClass('is-on', this.redeem).attr('aria-pressed', String(this.redeem));

        this.paintCalc();
    }

    // Canjear el regalo de nivel: sus productos entran en $0 al cobrar, así que el total no cambia.
    toggleGift() {
        this.gift = !this.gift;

        $('#paGift').toggleClass('is-on', this.gift).attr('aria-pressed', String(this.gift));
    }

    /*  El ícono de descuento de la cabecera: la misma ventana que el botón del
        ticket (sale.discountWindow, a la venta). El cobro se cierra y, al
        cerrar la ventana (aplicar, quitar o salir), se abre otra vez con el
        total nuevo; como siempre, abre vacío. Con la tarjeta que descuenta o
        sin motivos, solo avisa y el cobro sigue abierto. */
    openDiscount() {
        if (this.busy) return;

        if (!sale.saleDiscountOk()) return this.warn('La tarjeta de lealtad ya descuenta esta venta. Para descontar un producto, usa el botón de descuento de su renglón.');
        if (!(sale.opts.reasons || []).length) return this.warn('No hay motivos de descuento dados de alta para esta empresa.');

        this.closeQuiet('modalOrderPay', this.modal.close);

        sale.discountWindow(null, () => this.openSale());
    }

}

// SaleNotice (los avisos con alertBox) vive en pedido-cobro.js: la ventana de pagos de Pedidos usa los mismos.
