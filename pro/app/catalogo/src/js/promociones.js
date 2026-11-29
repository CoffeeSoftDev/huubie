// -- Pestaña Promociones --
// Las globales (promotions, dataInit) y los ayudantes (notify, warnBox, confirmSend, afterSave, saveFrom, esc, money) viven en catalogo.js.

/*  Reglas que Vender aplica solas (propuesta-promociones.html, fase P1).

    El formulario va en 4 pasos (Tipo · A qué aplica · Cuándo y dónde · Reglas)
    con un resumen fijo a la derecha que dice cómo va quedando y qué falta;
    tocar un renglón del resumen lleva a su paso. Es un csModal: los campos
    comunes van en su json y layoutSteps() los mueve a su paso (solo mueve
    nodos: csModal los sigue leyendo por su #id). Lo que no es un campo simple
    (tipo, a qué aplica, días, horario, sucursales) vive en this.draft.
    Productos y categorías se eligen por nombre: el servidor guarda todos los
    ids de la empresa con ese nombre. */
class Promotions extends Templates {

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'Promotions';
        this.tab     = 'promotions';
        this.options = { products: [], categories: [], branches: [] };
        this.draft     = {};
        this.step      = 'type';
        this.pickScope = null;
    }

    // La página completa se recarga al cambiar de sucursal (App.onBranchChange).
    onBranchChange() {}

    render() {
        if ($('#filterBarPromotions').length) return;

        this.layout();
        this.filterBar();
        this.ls();
    }

    layout() {
        $('#container-promotions').html(`
            <div id="filterBarPromotions" class="mb-[8px]"></div>
            <div id="containerPromotions"></div>
        `);
    }

    filterBar() {
        this.createfilterBar({
            parent: 'filterBarPromotions',
            id: 'fbPromotions',
            prefijo: 'pro_',
            coffeesoft: true,
            data: [
                {
                    opc: 'select',
                    id: 'state',
                    lbl: 'Estado',
                    required: false,
                    class: 'col-12 col-lg-2',
                    data: [
                        { id: 'all', valor: 'Todas' },
                        { id: 'live', valor: 'Vigentes' },
                        { id: 'scheduled', valor: 'Programadas' },
                        { id: 'expired', valor: 'Vencidas o agotadas' },
                        { id: 'off', valor: 'Apagadas' }
                    ],
                    onchange: 'promotions.ls()'
                },
                {
                    opc: 'button',
                    id: 'btnNewPromotion',
                    class: 'col-12 col-lg-2',
                    text: 'Nueva promoción',
                    onClick: () => this.add()
                }
            ]
        });
    }

    ls() {
        this.createTable({
            parent: 'containerPromotions',
            idFilterBar: 'filterBarPromotions',
            data: { opc: 'lsPromotions' },
            coffeesoft: true,
            conf: { datatable: true, pag: 10 },
            attr: {
                id: 'tbPromotions',
                theme: 'light',
                f_size: 12,
                design: 'flowbite',
                striped: true,
                center: [6]
            },
            success: (data) => {
                if (data && data.count !== undefined) this.csTabCount(this.tab, data.count);
            }
        });
    }

    // -- Catálogos fijos del formulario --

    steps() {
        return [
            { id: 'type',   title: 'Tipo',           head: '¿Qué promoción es?',        text: 'Ponle un nombre que la cajera reconozca y elige cómo baja el precio.' },
            { id: 'target', title: 'A qué aplica',   head: '¿A qué productos se aplica?', text: 'Se guarda por nombre: entra el producto de la Matriz y el propio de cada sucursal.' },
            { id: 'when',   title: 'Cuándo y dónde', head: '¿Cuándo y dónde vale?',      text: 'Lo que dejes como está no limita: todos los días, todo el día, sin fecha de fin y en todas las sucursales.' },
            { id: 'rules',  title: 'Reglas',         head: 'Reglas extra (opcional)',    text: 'Si no llenas nada, la promoción se aplica sola y sin límites.' }
        ];
    }

    kinds() {
        return {
            nxm:     { icon: 'copy',         title: 'Lleva N, paga M',     example: '2x1 · 3x2' },
            percent: { icon: 'percent',      title: '% de descuento',      example: '20 % en galletas' },
            price:   { icon: 'tag',          title: 'Precio especial',     example: 'Café a $29' },
            nth:     { icon: 'layers',       title: 'Pieza con descuento', example: '2.ª al 50 %' },
            order:   { icon: 'receipt-text', title: 'Por monto de compra', example: '$50 menos desde $500' }
        };
    }

    scopes() {
        return {
            product:  { icon: 'package', title: 'Productos',      example: 'Uno o varios productos' },
            category: { icon: 'folder',  title: 'Categorías',     example: 'Todo lo de una categoría' },
            all:      { icon: 'store',   title: 'Toda la tienda', example: 'Cualquier producto' }
        };
    }

    // -- Formulario --

    // Nombres de productos y categorías y las sucursales; null si falló (ya avisó).
    async formOptions() {
        const response = await useFetch({ url: this._link, data: { opc: 'formOptions' } });

        if (!response || response.status != 200) {
            notify(response);
            return null;
        }

        this.options = { products: response.products || [], categories: response.categories || [], branches: response.branches || [] };

        return this.options;
    }

    // Lo que no viaja en los values de csModal: tipo, a qué aplica, días, horario y sucursales.
    newDraft(row = {}, extra = {}) {
        const kind = row.kind || 'nxm';

        return {
            kind:        kind,
            scope:       kind === 'order' ? 'product' : (row.scope || 'product'),
            products:    extra.products || [],
            categories:  extra.categories || [],
            days:        String(row.weekdays || '1,2,3,4,5,6,7').split(',').map(Number).filter((d) => d >= 1 && d <= 7),
            allDay:      !(row.start_time && row.end_time),
            from:        row.start_time || '07:00',
            to:          row.end_time || '11:00',
            allBranches: row.all_branches === undefined ? true : Number(row.all_branches) === 1,
            branches:    (extra.branches || []).map(Number),
            orderMode:   kind === 'order' && Number(row.amount) > 0 ? 'amount' : 'percent'
        };
    }

    /*  El orden aquí no importa: layoutSteps() acomoda cada campo en su paso
        (stepFields). Los títulos de cada paso los pone él. */
    jsonForm(row = {}) {
        const data  = {
            name: '', buy_qty: 2, pay_qty: 1, percent: '', amount: '', min_amount: '', max_discount: '',
            max_uses: '', max_per_customer: '', code: '', start_date: '', end_date: '', stacks_card: 0, ...row
        };
        const blank = (v) => (v === null || v === undefined || Number(v) === 0 ? '' : v);
        const third = 'w-full sm:w-1/3';
        const half  = 'w-full sm:w-1/2';

        return [
            // Paso 1 · Tipo
            { id: 'name', lbl: 'Nombre', tipo: 'text', icon: 'ticket-percent', required: true, maxlength: 80, class: 'w-full', ph: 'Ej. 2x1 en pan dulce', value: data.name },
            { id: 'promoKind', tipo: 'html', class: 'w-full', html: this.cardsHtml('kind', 'Tipo', this.kinds()) },
            { id: 'buy_qty', lbl: 'Lleva', tipo: 'number', min: 2, max: 99, step: 1, class: `${third} promo-f promo-f-buy`, value: blank(data.buy_qty) || 2 },
            { id: 'pay_qty', lbl: 'Paga', tipo: 'number', min: 1, max: 98, step: 1, class: `${third} promo-f promo-f-pay`, value: blank(data.pay_qty) || 1 },
            { id: 'min_amount', lbl: 'Compra mínima', tipo: 'number', icon: 'dollar-sign', min: 0, step: '0.01', ph: '0.00', class: `${third} promo-f promo-f-min`, value: blank(data.min_amount) },
            { id: 'promoOrderMode', tipo: 'html', class: `${third} promo-f promo-f-mode`, html: this.orderModeHtml() },
            { id: 'percent', lbl: 'Porcentaje', tipo: 'number', icon: 'percent', min: 1, max: 100, step: '0.01', ph: 'Ej. 20', class: `${third} promo-f promo-f-percent`, value: blank(data.percent) },
            { id: 'amount', lbl: 'Precio especial', tipo: 'number', icon: 'dollar-sign', min: 0, step: '0.01', ph: '0.00', class: `${third} promo-f promo-f-amount`, value: blank(data.amount) },
            { id: 'promoKindHelp', tipo: 'html', class: 'w-full', html: '<p class="cp-promo-help" id="promoKindText"></p>' },

            // Paso 2 · A qué aplica
            { id: 'promoTarget', tipo: 'html', class: 'w-full', html: this.targetHtml() },

            // Paso 3 · Cuándo y dónde
            { id: 'start_date', lbl: 'Desde', tipo: 'date', class: half, help: 'Vacío: desde hoy', value: data.start_date },
            { id: 'end_date', lbl: 'Hasta', tipo: 'date', class: half, help: 'Vacío: sin fin', value: data.end_date },
            { id: 'promoWhen', tipo: 'html', class: 'w-full', html: this.whenHtml() },
            { id: 'promoWhere', tipo: 'html', class: 'w-full', html: this.whereHtml() },

            // Paso 4 · Reglas
            { id: 'code', lbl: 'Cupón (clave)', tipo: 'text', icon: 'key-round', maxlength: 20, ph: 'Vacío: se aplica sola', class: half, help: 'Con clave, solo vale si la cajera la escribe en Vender.', value: data.code },
            { id: 'max_discount', lbl: 'Tope por venta', tipo: 'number', icon: 'dollar-sign', min: 0, step: '0.01', ph: 'Sin tope', class: half, help: 'Lo más que puede bajar en una venta.', value: blank(data.max_discount) },
            { id: 'max_uses', lbl: 'Ventas máximas', tipo: 'number', min: 1, step: 1, ph: 'Sin límite', class: half, help: 'Al llegar, deja de aplicarse.', value: blank(data.max_uses) },
            { id: 'max_per_customer', lbl: 'Veces por cliente', tipo: 'number', min: 1, step: 1, ph: 'Sin límite', class: half, help: 'Pide elegir al cliente en Vender.', value: blank(data.max_per_customer) },
            { id: 'stacks_card', lbl: 'Se acumula con la tarjeta de lealtad', tipo: 'switch', class: 'w-full cp-switch cp-choice promo-f promo-f-stack', value: Number(data.stacks_card) === 1 ? 1 : 0 }
        ];
    }

    // Qué campo va en qué paso, en ese orden.
    stepFields() {
        return {
            type:   ['name', 'promoKind', 'buy_qty', 'pay_qty', 'min_amount', 'promoOrderMode', 'percent', 'amount', 'promoKindHelp'],
            target: ['promoTarget'],
            when:   ['start_date', 'end_date', 'promoWhen', 'promoWhere'],
            rules:  ['code', 'max_discount', 'max_uses', 'max_per_customer', 'stacks_card']
        };
    }

    // -- Bloques del formulario --

    // Opciones en tarjeta: ícono, nombre y ejemplo. group: 'kind' o 'scope'.
    cardsHtml(group, label, list) {
        const cards = Object.keys(list).map((value) => {
            const c = list[value];

            return `<button type="button" class="cp-promo-card" data-value="${value}" aria-pressed="false">
                    <span class="cp-promo-card-ico"><i data-lucide="${c.icon}"></i></span>
                    <span class="cp-promo-card-txt"><b>${esc(c.title)}</b><small>${esc(c.example)}</small></span>
                </button>`;
        }).join('');

        return `<label class="block text-xs font-semibold text-gray-500 mb-1.5">${esc(label)} <span class="text-red-500">*</span></label>
            <div class="cp-promo-cards" data-group="${group}">${cards}</div>`;
    }

    orderModeHtml() {
        return `<label class="block text-xs font-semibold text-gray-500 mb-1.5">Descuento en</label>
            <div class="cp-promo-seg is-small" data-group="orderMode">
                <button type="button" class="cp-promo-opt" data-value="percent">%</button>
                <button type="button" class="cp-promo-opt" data-value="amount">$</button>
            </div>`;
    }

    targetHtml() {
        return `<div id="promoTargetPick">
                ${this.cardsHtml('scope', 'Aplica a', this.scopes())}
                <div class="cp-promo-pick" id="promoPick">
                    <label class="block text-xs font-semibold text-gray-500 mb-1.5" for="promoPickSelect" id="promoPickLabel">Productos</label>
                    <select id="promoPickSelect" multiple></select>
                    <p class="cp-promo-hint" id="promoPickHint"></p>
                </div>
            </div>
            <div class="cp-promo-note" id="promoTargetOrder">
                <i data-lucide="receipt-text"></i>
                <span><b>Por monto de compra</b> se aplica al total de la venta: aquí no se eligen productos. Pasa a «Cuándo y dónde».</span>
            </div>`;
    }

    whenHtml() {
        const days = ['L', 'M', 'M', 'J', 'V', 'S', 'D'];
        const full = ['lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];

        return `<div class="cp-promo-when">
                <div>
                    <label class="block text-xs font-semibold text-gray-500 mb-1.5">Días <span class="text-red-500">*</span></label>
                    <div class="cp-promo-days">
                        ${days.map((d, k) => `<button type="button" class="cp-promo-day" data-day="${k + 1}" aria-label="${full[k]}">${d}</button>`).join('')}
                    </div>
                    <div class="cp-promo-quick">
                        <button type="button" data-days="1,2,3,4,5,6,7">Todos</button>
                        <button type="button" data-days="1,2,3,4,5">Lun a vie</button>
                        <button type="button" data-days="6,7">Fin de semana</button>
                    </div>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-500 mb-1.5">Horario</label>
                    <label class="cp-promo-check"><input type="checkbox" id="promoAllDay"> Todo el día</label>
                    <div class="cp-promo-hours" id="promoHours">
                        <input type="time" id="promoFrom" aria-label="Hora de inicio">
                        <span>a</span>
                        <input type="time" id="promoTo" aria-label="Hora de fin">
                    </div>
                </div>
            </div>`;
    }

    whereHtml() {
        const list = this.options.branches.map((b) => `
            <label class="cp-promo-check"><input type="checkbox" class="promo-branch" value="${Number(b.id)}"> ${esc(b.name)}</label>`).join('');

        return `<label class="block text-xs font-semibold text-gray-500 mb-1.5 mt-[14px]">Sucursales</label>
            <div class="cp-promo-seg" data-group="where">
                <button type="button" class="cp-promo-opt" data-value="all"><i data-lucide="building-2"></i>Todas las sucursales</button>
                <button type="button" class="cp-promo-opt" data-value="some"><i data-lucide="map-pin"></i>Elegir sucursales</button>
            </div>
            <div class="cp-promo-branches" id="promoBranches">${list}</div>`;
    }

    /*  Arriba los 4 pasos; debajo, el paso abierto a la izquierda y el resumen
        a la derecha. Los paneles comparten celda (mismo alto: no brinca al
        cambiar de paso). Solo mueve nodos: csModal lee cada campo por su #id. */
    layoutSteps() {
        const modal  = $('#modalPromotion');
        const body   = modal.find('.cs-modal-panel > .flex-wrap').first();
        const fields = this.stepFields();

        const bar = $('<div class="w-full cp-promo-stepbar" role="tablist"></div>').append(this.steps().map((s, k) => `
            <button type="button" role="tab" class="cp-promo-step" data-step="${s.id}" aria-selected="false">
                <span class="cp-promo-step-n">${k + 1}</span>
                <span class="cp-promo-step-t">${esc(s.title)}${s.id === 'rules' ? '<small>Opcional</small>' : ''}</span>
            </button>`).join(''));

        const panels = $('<div class="cp-promo-panels"></div>');

        this.steps().forEach((s) => {
            const panel = $(`<section class="cp-promo-panel flex flex-wrap" data-panel="${s.id}" role="tabpanel">
                    <header class="w-full px-2 cp-promo-panel-head"><h4>${esc(s.head)}</h4><p>${esc(s.text)}</p></header>
                </section>`);

            fields[s.id].forEach((id) => {
                const el = modal.find(`#${id}`);

                panel.append(el.parent().is('.flex-wrap') ? el : el.closest('.flex-wrap > div'));
            });

            panels.append(panel);
        });

        const nav = $(`<div class="cp-promo-nav">
                <button type="button" class="cp-promo-navbtn" data-nav="-1"><i data-lucide="arrow-left"></i>Anterior</button>
                <span id="promoStepCount"></span>
                <button type="button" class="cp-promo-navbtn is-next" data-nav="1">Siguiente<i data-lucide="arrow-right"></i></button>
            </div>`);

        const grid = $('<div class="w-full cp-promo-layout"></div>').append(
            $('<div class="cp-promo-main"></div>').append(panels, nav),
            '<aside class="cp-promo-aside" id="promoAside" aria-live="polite"></aside>'
        );

        body.append(bar, grid);

        this.layoutChoice();

        if (window.lucide) lucide.createIcons({ root: modal[0] });
    }

    // «Se acumula con la tarjeta» como tarjeta con ícono y explicación (el mismo checkbox de csModal).
    layoutChoice() {
        const label = $('#modalPromotion .cp-choice > label');

        label.prepend('<span class="cp-choice-ico"><i data-lucide="credit-card"></i></span>');
        label.children('span.text-sm').addClass('cp-choice-txt')
            .append('<small class="cp-choice-nota">Apagado: el % de la tarjeta no toca los productos de esta promoción.</small>');
    }

    // Abre un paso: su panel, su pestaña y los botones de abajo.
    showStep(id) {
        const modal = $('#modalPromotion');
        const list  = this.steps().map((s) => s.id);
        const at    = Math.max(0, list.indexOf(id));

        this.step = list[at];

        modal.find('.cp-promo-step').each((_, el) => {
            const on = $(el).data('step') === this.step;

            $(el).toggleClass('is-active', on).attr('aria-selected', on ? 'true' : 'false');
        });

        modal.find('.cp-promo-panel').each((_, el) => $(el).toggleClass('is-active', $(el).data('panel') === this.step));

        modal.find('button[data-nav="-1"]').prop('disabled', at === 0);
        modal.find('button[data-nav="1"]').toggle(at < list.length - 1);
        $('#promoStepCount').text(`Paso ${at + 1} de ${list.length}`);
    }

    // -- Eventos del formulario (mueren con el modal) --

    bindForm() {
        const modal = $('#modalPromotion');

        // Tarjetas (tipo, a qué aplica) y segmentos (descuento en, sucursales).
        modal.on('click', '[data-group] button.cp-promo-card, [data-group] button.cp-promo-opt', (e) => {
            const btn   = $(e.currentTarget);
            const group = btn.closest('[data-group]').data('group');
            const value = String(btn.data('value'));

            if (group === 'kind')      this.draft.kind = value;
            if (group === 'scope')     this.draft.scope = value;
            if (group === 'orderMode') this.draft.orderMode = value;
            if (group === 'where')     this.draft.allBranches = value === 'all';

            this.paintForm();

            // Dos cuadros después: antes el select2 aún no mide bien y la lista sale lejos.
            if (group === 'scope' && value !== 'all') requestAnimationFrame(() => requestAnimationFrame(() => $('#promoPickSelect').select2('open')));
        });

        // Pasos: la pestaña, Anterior / Siguiente y los renglones del resumen.
        modal.on('click', 'button.cp-promo-step', (e) => this.showStep($(e.currentTarget).data('step')));
        modal.on('click', 'button[data-goto]', (e) => this.showStep($(e.currentTarget).data('goto')));

        modal.on('click', 'button.cp-promo-navbtn', (e) => {
            const list = this.steps().map((s) => s.id);
            const next = list.indexOf(this.step) + Number($(e.currentTarget).data('nav'));

            if (next >= 0 && next < list.length) this.showStep(list[next]);
        });

        modal.on('click', 'button.cp-promo-day', (e) => {
            const day = Number($(e.currentTarget).data('day'));
            const set = new Set(this.draft.days);

            if (set.has(day)) set.delete(day);
            else set.add(day);

            this.draft.days = [...set].sort((a, b) => a - b);
            this.paintForm();
        });

        modal.on('click', '.cp-promo-quick button', (e) => {
            this.draft.days = String($(e.currentTarget).data('days')).split(',').map(Number);
            this.paintForm();
        });

        modal.on('change', '#promoAllDay', (e) => {
            this.draft.allDay = $(e.currentTarget).is(':checked');
            this.paintForm();
        });

        modal.on('input change', '#promoFrom, #promoTo', () => {
            this.draft.from = String($('#promoFrom').val() || '');
            this.draft.to   = String($('#promoTo').val() || '');
            this.paintAside();
        });

        modal.on('change', '.promo-branch', () => {
            this.draft.branches = modal.find('.promo-branch:checked').map((i, el) => Number(el.value)).get();
            this.paintAside();
        });

        // Lo elegido en el select2 (agregar o quitar con la ×) es la lista del borrador.
        modal.on('change', '#promoPickSelect', () => {
            const key = this.draft.scope === 'category' ? 'categories' : 'products';

            this.draft[key] = ($('#promoPickSelect').val() || []).map(String);
            this.paintPickHint();
            this.paintAside();
        });

        modal.on('input change', '#name, #buy_qty, #pay_qty, #percent, #amount, #min_amount, #start_date, #end_date, #max_discount, #max_uses, #max_per_customer, #code, #stacks_card', () => {
            this.paintKindHelp();
            this.paintAside();
        });

        this.paintForm();
        this.showStep('type');
    }

    // Muestra los campos del tipo elegido y repinta todos los bloques.
    paintForm() {
        const modal = $('#modalPromotion');
        const d     = this.draft;
        const show  = {
            buy:     d.kind === 'nxm' || d.kind === 'nth',
            pay:     d.kind === 'nxm',
            min:     d.kind === 'order',
            mode:    d.kind === 'order',
            percent: d.kind === 'percent' || d.kind === 'nth' || (d.kind === 'order' && d.orderMode === 'percent'),
            amount:  d.kind === 'price' || (d.kind === 'order' && d.orderMode === 'amount'),
            stack:   d.kind !== 'order'
        };

        Object.keys(show).forEach((k) => modal.find(`.promo-f-${k}`).toggle(show[k]));

        $('label[for="buy_qty"]').text(d.kind === 'nth' ? 'Pieza número' : 'Lleva');
        $('label[for="amount"]').text(d.kind === 'order' ? 'Pesos de descuento' : 'Precio especial');

        // Por monto no elige productos: el paso 2 solo lo explica.
        $('#promoTargetPick').toggle(d.kind !== 'order');
        $('#promoTargetOrder').toggle(d.kind === 'order');

        // La tarjeta o el segmento elegido de cada grupo.
        const picked = { kind: d.kind, scope: d.scope, orderMode: d.orderMode, where: d.allBranches ? 'all' : 'some' };

        modal.find('[data-group]').each((i, el) => {
            const group = $(el).data('group');

            $(el).find('button.cp-promo-card, button.cp-promo-opt').each((k, btn) => {
                const on = String($(btn).data('value')) === picked[group];

                $(btn).toggleClass('is-active', on).attr('aria-pressed', String(on));
            });
        });

        modal.find('button.cp-promo-day').each((i, btn) => {
            const on = d.days.includes(Number($(btn).data('day')));

            $(btn).toggleClass('is-active', on).attr('aria-pressed', String(on));
        });

        $('#promoAllDay').prop('checked', d.allDay);
        $('#promoHours').toggle(!d.allDay);
        $('#promoFrom').val(d.from);
        $('#promoTo').val(d.to);

        $('#promoBranches').toggle(!d.allBranches);
        modal.find('.promo-branch').each((i, el) => { el.checked = d.branches.includes(Number(el.value)); });

        this.paintTargets();
        this.paintKindHelp();
        this.paintAside();
    }

    // Bajo los valores, qué hace el tipo elegido con lo que va escrito.
    paintKindHelp() {
        const d   = this.draft;
        const n   = this.num('buy_qty') || 'N';
        const m   = this.num('pay_qty') || 'M';
        const pct = this.num('percent') ? this.pct(this.num('percent')) : 'X %';
        const off = Number(n) && Number(m) && Number(n) > Number(m) ? Number(n) - Number(m) : null;

        const text = {
            nxm:     `Por cada ${n} piezas se ${Number(m) === 1 ? 'cobra' : 'cobran'} ${m}: ${off === 1 ? 'sale gratis la más barata' : `salen gratis las ${off || 'N − M'} más baratas`}. Se pueden juntar productos distintos de la misma promoción.`,
            percent: `Cada pieza que entra baja ${pct}.`,
            price:   `Cada pieza se cobra a ${this.num('amount') ? money(this.num('amount')) : '$0.00'}. Si el precio del catálogo ya es menor, no cambia.`,
            nth:     `Por cada ${n} piezas, una baja ${pct}: siempre la más barata.`,
            order:   `Si la venta llega a la compra mínima, baja ${d.orderMode === 'amount' ? (this.num('amount') ? money(this.num('amount')) : '$0.00') : pct} del total. No se junta con otro descuento de la venta ni con la tarjeta que descuenta.`
        };

        $('#promoKindText').text(text[d.kind] || '');
    }

    // El select2 de «Productos» o «Categorías». Se arma de nuevo solo al cambiar de lista.
    paintTargets() {
        const d = this.draft;

        $('#promoPick').toggle(d.scope !== 'all');

        if (d.scope === 'all' || !$('#promoPickSelect').length) return;

        if (this.pickScope !== d.scope) {
            this.pickScope = d.scope;
            this.buildPick(d.scope === 'category');
        }

        this.paintPickHint();
    }

    /*  Lo elegido se ve como etiqueta dentro del campo (la × lo quita). En la
        lista, cada producto con su precio y cada categoría con cuántos
        productos tiene. Lo elegido que ya no está en el catálogo (renombrado o
        borrado) también sale, para poder quitarlo. */
    buildPick(isCat) {
        const select = $('#promoPickSelect');
        const chosen = isCat ? this.draft.categories : this.draft.products;
        const list   = isCat ? this.options.categories : this.options.products.map((p) => p.name);
        const names  = [...list, ...chosen.filter((n) => !list.includes(n))];
        const side   = isCat
            ? new Map(list.map((c) => [c, this.inCategories([c]).length]))
            : new Map(this.options.products.map((p) => [p.name, p.price]));

        if (select.hasClass('select2-hidden-accessible')) select.select2('destroy');

        select.html(names.map((n) => `<option value="${esc(n)}"${chosen.includes(n) ? ' selected' : ''}>${esc(n)}</option>`).join(''));
        $('#promoPickLabel').text(isCat ? 'Categorías' : 'Productos');

        if (!$.fn.select2) return;

        select.select2({
            dropdownParent: $('#modalPromotion .cs-modal-panel'),
            width: '100%',
            closeOnSelect: true,
            placeholder: isCat ? 'Busca y elige una o varias categorías' : 'Busca y elige uno o varios productos',
            language: { noResults: () => 'Sin resultados', searching: () => 'Buscando…' },
            templateResult: (item) => {
                if (!item.id) return item.text;

                const extra = side.get(item.id);
                const note  = isCat ? (extra ? `${extra} ${extra === 1 ? 'producto' : 'productos'}` : 'Sin productos') : (extra || '');

                return $('<span class="cp-promo-s2-opt"><span></span><small></small></span>')
                    .find('span').text(item.text).end()
                    .find('small').text(note).end();
            }
        });
    }

    // Debajo del campo: cuántos quedan dentro.
    paintPickHint() {
        const d    = this.draft;
        const hint = $('#promoPickHint');

        if (d.scope === 'category') {
            const n = this.inCategories(d.categories).length;

            return hint.text(d.categories.length ? `Entran ${n} ${n === 1 ? 'producto' : 'productos'} de tu catálogo.` : '');
        }

        const n = d.products.length;

        hint.text(n ? `${n} ${n === 1 ? 'producto elegido' : 'productos elegidos'}. La × de cada uno lo quita.` : '');
    }

    // Los productos del catálogo que están en alguna de esas categorías.
    inCategories(names) {
        const set = new Set((names || []).map((n) => n.toLowerCase()));

        return this.options.products.filter((p) => (p.cats || []).some((c) => set.has(String(c).toLowerCase())));
    }

    // -- Resumen (derecha) --

    /*  Cómo va quedando, renglón por renglón, con su estado: palomita si está
        completo, aviso si falta algo. Tocar un renglón abre su paso. Abajo, un
        ejemplo con números de cómo se ve en caja. */
    paintAside() {
        const aside = $('#promoAside');

        if (!aside.length) return;

        const d      = this.draft;
        const issues = this.stepIssues();
        const kind   = this.kinds()[d.kind] || {};
        const name   = this.val('name');

        const row = (goto, label, text, state) => `
            <li><button type="button" data-goto="${goto}" class="cp-promo-row is-${state}">
                <span class="cp-promo-row-ico"><i data-lucide="${state === 'ok' ? 'check' : state === 'todo' ? 'circle-alert' : 'minus'}"></i></span>
                <span class="cp-promo-row-txt"><small>${esc(label)}</small>${esc(text)}</span>
                <i data-lucide="chevron-right" class="cp-promo-row-go"></i>
            </button></li>`;

        const rules = this.rulesText();
        const html  = `
            <p class="cp-promo-aside-kicker">Así queda</p>
            <div class="cp-promo-aside-title">
                <span class="cp-promo-aside-ico"><i data-lucide="${kind.icon || 'ticket-percent'}"></i></span>
                <b class="${name ? '' : 'is-empty'}">${esc(name || 'Promoción sin nombre')}</b>
            </div>
            <ul class="cp-promo-rows">
                ${row('type', 'Tipo', issues.type || this.typeText(), issues.type ? 'todo' : 'ok')}
                ${row('target', 'Aplica a', issues.target || this.targetText(), issues.target ? 'todo' : 'ok')}
                ${row('when', 'Cuándo', issues.when || this.whenText(), issues.when ? 'todo' : 'ok')}
                ${row('when', 'Dónde', issues.where || this.whereText(), issues.where ? 'todo' : 'ok')}
                ${row('rules', 'Reglas', rules || 'Sin reglas extra', rules ? 'ok' : 'off')}
            </ul>
            <div class="cp-promo-example">
                <small><i data-lucide="receipt-text"></i> Así se ve en caja</small>
                ${this.ticketHtml()}
            </div>`;

        /*  Solo si cambió: al salir de un campo llega un «change» con lo mismo
            que ya pintó el «input». Repintar ahí cambiaría el botón que se está
            tocando y el clic en el resumen se perdería. */
        if (aside.data('src') !== html) {
            aside.data('src', html).html(html);

            if (window.lucide) lucide.createIcons({ root: aside[0] });
        }

        // El estado de cada paso también en su pestaña.
        $('#modalPromotion .cp-promo-step').each((_, el) => {
            const id   = $(el).data('step');
            const todo = id === 'when' ? (issues.when || issues.where) : issues[id];

            $(el).toggleClass('is-done', !todo && id !== 'rules').toggleClass('is-todo', !!todo);
        });
    }

    /*  Lo que falta en cada paso ('' = completo). Lo usa el resumen y save():
        el primer problema lleva a su paso. where va con el paso «when». */
    stepIssues() {
        const d   = this.draft;
        const out = { type: '', target: '', when: '', where: '', rules: '' };

        out.type = this.val('name') ? this.kindIssue() : 'Falta el nombre';

        if (d.kind !== 'order' && d.scope === 'product' && !d.products.length) out.target = 'Elige al menos un producto';
        if (d.kind !== 'order' && d.scope === 'category' && !d.categories.length) out.target = 'Elige al menos una categoría';

        const from = this.val('start_date');
        const to   = this.val('end_date');

        if (!d.days.length) out.when = 'Elige al menos un día';
        else if (!d.allDay && (!d.from || !d.to)) out.when = 'Escribe la hora de inicio y la de fin';
        else if (!d.allDay && d.from === d.to) out.when = 'La hora de inicio y la de fin son iguales';
        else if (from && to && to < from) out.when = '«Hasta» es antes de «Desde»';

        if (!d.allBranches && !d.branches.length) out.where = 'Elige al menos una sucursal';

        return out;
    }

    // Lo que falta en los valores del tipo, sin contar el nombre ('' = completo).
    kindIssue() {
        const d   = this.draft;
        const buy = this.num('buy_qty');
        const pay = this.num('pay_qty');
        const pct = this.num('percent');
        const amt = this.num('amount');

        if (d.kind === 'nxm' && !(buy >= 2 && pay >= 1 && pay < buy)) return '«Paga» tiene que ser menos que «Lleva»';
        if (d.kind === 'nth' && !(buy >= 2)) return 'La pieza va de la 2.ª en adelante';
        if ((d.kind === 'percent' || d.kind === 'nth' || (d.kind === 'order' && d.orderMode === 'percent')) && !(pct > 0 && pct <= 100)) return 'Falta el porcentaje (de 1 a 100)';
        if (d.kind === 'price' && !(amt > 0)) return 'Falta el precio especial';
        if (d.kind === 'order' && !(this.num('min_amount') > 0)) return 'Falta la compra mínima';
        if (d.kind === 'order' && d.orderMode === 'amount' && !(amt > 0 && amt < this.num('min_amount'))) return 'El descuento tiene que ser menor que la compra mínima';

        return '';
    }

    typeText() {
        const d   = this.draft;
        const pct = this.pct(this.num('percent'));

        if (d.kind === 'nxm')     return `Lleva ${this.num('buy_qty')}, paga ${this.num('pay_qty')}`;
        if (d.kind === 'percent') return `${pct} de descuento`;
        if (d.kind === 'price')   return `Precio especial de ${money(this.num('amount'))}`;
        if (d.kind === 'nth')     return `La ${this.num('buy_qty')}.ª pieza al ${pct}`;

        return `${d.orderMode === 'amount' ? money(this.num('amount')) : pct} menos desde ${money(this.num('min_amount'))}`;
    }

    targetText() {
        const d    = this.draft;
        const list = (names) => names.length > 2 ? `${names.slice(0, 2).join(', ')} y ${names.length - 2} más` : names.join(' y ');

        if (d.kind === 'order')     return 'Toda la venta';
        if (d.scope === 'all')      return 'Toda la tienda';
        if (d.scope === 'category') return list(d.categories);

        return list(d.products);
    }

    whenText() {
        const d     = this.draft;
        const from  = this.val('start_date');
        const to    = this.val('end_date');
        const hours = d.allDay ? 'todo el día' : `de ${this.hm(d.from)} a ${this.hm(d.to)}`;
        const dates = from && to ? `del ${this.dmy(from)} al ${this.dmy(to)}` : (from ? `desde el ${this.dmy(from)}` : (to ? `hasta el ${this.dmy(to)}` : 'sin fecha de fin'));

        return `${this.daysText(d.days)}, ${hours}, ${dates}`;
    }

    whereText() {
        const d = this.draft;

        if (d.allBranches) return 'Todas las sucursales';

        const names = this.options.branches.filter((b) => d.branches.includes(Number(b.id))).map((b) => b.name);

        return names.length > 2 ? `${names.length} sucursales` : names.join(' y ');
    }

    // Las reglas que se llenaron, cortas. '' = ninguna.
    rulesText() {
        const parts = [];

        if (this.val('code'))                  parts.push(`Cupón ${this.val('code').toUpperCase()}`);
        if (this.num('max_discount') > 0)      parts.push(`tope ${money(this.num('max_discount'))}`);
        if (this.num('max_uses') > 0)          parts.push(`${this.num('max_uses')} ventas máximo`);
        if (this.num('max_per_customer') > 0)  parts.push(`${this.num('max_per_customer')} por cliente`);
        if (this.draft.kind !== 'order' && $('#stacks_card').is(':checked')) parts.push('se acumula con la tarjeta');

        return parts.length ? parts.join(' · ').replace(/^./, (c) => c.toUpperCase()) : '';
    }

    /*  El ticket de Vender con productos y precios reales del catálogo y la
        misma cuenta (PromoEngine.compute, la que usa Vender). nxm y nth: N
        piezas repartidas entre hasta 3 de los productos; % y precio: una pieza
        de hasta 3. Si un producto cambia de precio entre sucursales, va el
        más bajo. */
    ticketHtml() {
        const d     = this.draft;
        const E     = window.PromoEngine;
        const wait  = (text) => `<p class="cp-promo-ticket-wait">${esc(text)}</p>`;
        const name  = this.val('name');
        const tag   = name ? `Promoción «${name}»` : 'Promoción';
        const max   = this.num('max_discount') > 0 ? this.num('max_discount') : null;
        const notes = [];

        if (this.kindIssue()) return wait('Llena los valores del paso 1 para ver el ticket.');
        if (!E) return wait('No se cargó la cuenta de promociones: recarga la página.');

        if (this.val('code')) notes.push(`Solo si la cajera escribe el cupón ${this.val('code').toUpperCase()}.`);

        // Por monto: una venta justo de la compra mínima.
        if (d.kind === 'order') {
            const min  = this.num('min_amount');
            const base = E.cents(min);

            let cut = d.orderMode === 'percent' ? E.round(base * this.num('percent') / 100) : Math.min(E.cents(this.num('amount')), base);

            if (max !== null) cut = Math.min(cut, E.cents(max));

            notes.unshift(`Con ${money(min - 0.01)} ya no aplica.`);

            return this.ticketTable([
                { label: 'Subtotal de la venta', amount: base },
                { label: tag, amount: -cut, cls: 'is-cut' },
                { label: 'Total', amount: base - cut, cls: 'is-total' }
            ], notes);
        }

        const pool = this.ticketProducts();

        if (!pool.length) {
            if (d.scope === 'product')  return wait('Elige productos en el paso 2 para ver el ticket con sus precios.');
            if (d.scope === 'category') return wait(d.categories.length ? 'Esas categorías no tienen productos con precio.' : 'Elige categorías en el paso 2 para ver el ticket con sus precios.');

            return wait('Tu catálogo no tiene productos con precio.');
        }

        const n     = this.num('buy_qty');
        const group = d.kind === 'nxm' || d.kind === 'nth';
        const lines = pool.slice(0, group ? Math.min(3, n) : 3).map((p) => ({ ...p, qty: 1 }));

        if (group) lines[0].qty += n - lines.length;

        const res = E.compute(
            { kind: d.kind, buy_qty: n, pay_qty: this.num('pay_qty'), percent: this.num('percent'), amount: this.num('amount'), max_discount: max },
            lines.map((l, i) => ({ i, price: l.price, qty: l.qty }))
        );

        const rows = [];

        lines.forEach((l, i) => {
            rows.push({ label: `${l.qty} × ${l.name}`, amount: l.price * l.qty });

            if (res.amounts[i]) rows.push({ label: tag, amount: -res.amounts[i], cls: 'is-cut' });
        });

        rows.push({ label: 'Total', amount: lines.reduce((s, l) => s + l.price * l.qty, 0) - res.total, cls: 'is-total' });

        notes.unshift(res.total > 0
            ? `Ahorran ${money(res.total / 100)}.`
            : (d.kind === 'price' ? `Ya cuestan ${money(this.num('amount'))} o menos: no cambia.` : 'Con estos precios no baja nada.'));

        if (lines.some((l) => l.range)) notes.push('Con el precio más bajo entre sucursales.');

        return this.ticketTable(rows, notes);
    }

    // Los productos con precio que entran, según «Aplica a». [{ name, price (centavos), range }]
    ticketProducts() {
        const d   = this.draft;
        const all = this.options.products.filter((p) => Number(p.min) > 0);

        let list = all;

        if (d.scope === 'product') {
            const byName = new Map(all.map((p) => [p.name.toLowerCase(), p]));

            list = d.products.map((n) => byName.get(String(n).toLowerCase())).filter(Boolean);
        } else if (d.scope === 'category') {
            list = this.inCategories(d.categories).filter((p) => Number(p.min) > 0);
        }

        return list.map((p) => ({ name: p.name, price: PromoEngine.cents(p.min), range: Number(p.max) !== Number(p.min) }));
    }

    // rows: [{ label, amount (centavos; negativo = descuento), cls }].
    ticketTable(rows, notes) {
        const tr = rows.map((r) => `
            <tr class="${r.cls || ''}">
                <td>${esc(r.label)}</td>
                <td>${r.amount < 0 ? '−' : ''}${money(Math.abs(r.amount) / 100)}</td>
            </tr>`).join('');

        return `<table class="cp-promo-ticket"><tbody>${tr}</tbody></table>
            ${notes.length ? `<p class="cp-promo-ticket-note">${esc(notes.join(' '))}</p>` : ''}`;
    }

    // -- Ayudantes del formulario --

    val(id) {
        return String($(`#modalPromotion #${id}`).val() || '').trim();
    }

    num(id) {
        return Number(this.val(id)) || 0;
    }

    pct(n) {
        return `${String(Math.round(Number(n) * 100) / 100)} %`;
    }

    hm(t) {
        return String(t || '').replace(/^0(\d)/, '$1');
    }

    // «De lun a vie», «Todos los días», «Sáb y dom».
    daysText(list) {
        const names = ['', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb', 'dom'];
        const d     = (list || []).slice().sort((a, b) => a - b);

        if (d.length === 7) return 'Todos los días';
        if (!d.length) return 'Ningún día';

        const run   = d.every((n, k) => k === 0 || n === d[k - 1] + 1);
        const text  = run && d.length > 2
            ? `de ${names[d[0]]} a ${names[d[d.length - 1]]}`
            : (d.length === 1 ? `los ${names[d[0]]}` : `${d.slice(0, -1).map((n) => names[n]).join(', ')} y ${names[d[d.length - 1]]}`);

        return text.charAt(0).toUpperCase() + text.slice(1);
    }

    dmy(iso) {
        const [y, m, d] = String(iso).split('-');

        return d && m && y ? `${d}/${m}/${y}` : iso;
    }

    // -- Altas y cambios --

    async open(title, subtitle, row, extra, onSave) {
        if (!(await this.formOptions())) return;

        this.draft     = this.newDraft(row, extra);
        this.pickScope = null;

        this.csModal({
            id: 'modalPromotion',
            title: title,
            subtitle: subtitle,
            lucideIcon: 'ticket-percent',
            width: 'max-w-5xl',
            saveText: 'Guardar promoción',
            json: this.jsonForm(row),
            onSave: onSave
        });

        this.layoutSteps();
        this.bindForm();
    }

    add() {
        this.open('Nueva promoción', 'Una regla que Vender aplica sola al armar el ticket', {}, {}, (values, close) => this.save('addPromotion', values, close));
    }

    async edit(id) {
        const response = await useFetch({ url: this._link, data: { opc: 'getPromotion', id } });

        if (!response || response.status != 200) return notify(response);

        this.open('Editar promoción', 'Las ventas ya cobradas no cambian', response.data, response, (values, close) => this.save('editPromotion', { ...values, id }, close));
    }

    // El primer problema y su paso, o null. El servidor revisa todo otra vez.
    firstProblem() {
        const issues = this.stepIssues();
        const order  = [['type', 'type'], ['target', 'target'], ['when', 'when'], ['where', 'when']];

        for (const [key, step] of order) {
            if (issues[key]) return { step, text: `${issues[key]}.` };
        }

        return null;
    }

    save(opc, values, close) {
        const problem = this.firstProblem();

        if (problem) {
            this.showStep(problem.step);
            return warnBox(problem.text);
        }

        const d    = this.draft;
        const data = {
            opc,
            ...values,
            kind:         d.kind,
            scope:        d.kind === 'order' ? 'all' : d.scope,
            order_mode:   d.orderMode,
            products:     JSON.stringify(d.scope === 'product' ? d.products : []),
            categories:   JSON.stringify(d.scope === 'category' ? d.categories : []),
            weekdays:     d.days.join(','),
            start_time:   d.allDay ? '' : d.from,
            end_time:     d.allDay ? '' : d.to,
            all_branches: d.allBranches ? 1 : 0,
            branches:     JSON.stringify(d.allBranches ? [] : d.branches)
        };

        return saveFrom('modalPromotion', async () => {
            const response = await useFetch({ url: this._link, data });

            if (response && response.status == 200) {
                close();
                afterSave(response, () => this.ls());
            } else {
                notify(response);
            }
        });
    }

    copy(id) {
        confirmSend(this, {
            title: '¿Duplicar la promoción?',
            text: 'Se crea una copia apagada con lo mismo. Cámbiale las fechas y enciéndela.',
            data: { opc: 'copyPromotion', id },
            done: (response) => afterSave(response, () => this.ls())
        });
    }

    status(id, active) {
        confirmSend(this, {
            title: active ? '¿Encender la promoción?' : '¿Apagar la promoción?',
            text: active ? 'Vender la aplicará sola cuando toque (fechas, días y horario).' : 'Dejará de aplicarse en Vender. Las ventas ya cobradas no cambian.',
            danger: !active,
            data: { opc: 'statusPromotion', id, active },
            done: (response) => afterSave(response, () => this.ls())
        });
    }

    // -- Resultados (P4) --

    /*  Cuánto dio la promo en un periodo (por omisión, el mes en curso), por
        sucursal. Con los componentes de CoffeeSoft: createLayout dentro del
        csModal, createfilterBar con su calendario (dataPicker), kpisRow y
        createCoffeeTable3. */
    results(id) {
        this.resultsId = id;
        this.resultsReq = 0;

        this.csModal({
            id: 'modalPromotionResults',
            title: 'Resultados de la promoción',
            subtitle: 'Ventas no canceladas que la usaron',
            lucideIcon: 'chart-column',
            width: 'max-w-4xl',
            saveText: false,
            cancelText: 'Cerrar',
            body: '<div id="promoResLayout"></div>',
            onSave: () => {}
        });

        this.createLayout({
            parent: 'promoResLayout',
            design: false,
            data: {
                id: 'promoResRoot',
                class: 'flex flex-col gap-3',
                container: [
                    { type: 'div', id: 'filterBarPromoRes', class: 'w-full' },
                    { type: 'div', id: 'kpisPromoRes', class: 'w-full' },
                    { type: 'div', id: 'tablePromoRes', class: 'w-full' }
                ]
            }
        });

        this.resultsFilterBar();
        this.lsResults();
    }

    resultsFilterBar() {
        this.createfilterBar({
            parent: 'filterBarPromoRes',
            id: 'fbPromoRes',
            coffeesoft: true,
            data: [
                { opc: 'input-calendar', id: 'calendarPromoRes', lbl: 'Periodo', class: 'col-12 col-md-5', readonly: true, required: false }
            ]
        });

        const month = (n) => moment().subtract(n, 'month');

        dataPicker({
            parent: 'calendarPromoRes',
            type: 'all',
            rangepicker: {
                startDate: moment().startOf('month'),
                endDate: moment(),
                showDropdowns: true,
                autoApply: true,
                locale: {
                    format: 'DD/MM/YYYY',
                    separator: ' - ',
                    firstDay: 1,
                    customRangeLabel: 'Personalizado',
                    daysOfWeek: ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'],
                    monthNames: ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
                },
                ranges: {
                    'Hoy':             [moment(), moment()],
                    'Últimos 7 días':  [moment().subtract(6, 'days'), moment()],
                    'Mes actual':      [moment().startOf('month'), moment()],
                    'Mes anterior':    [month(1).startOf('month'), month(1).endOf('month')],
                    'Últimos 3 meses': [month(2).startOf('month'), moment()]
                }
            },
            onSelect: () => this.lsResults()
        });
    }

    async lsResults() {
        const request = ++this.resultsReq;
        const r       = await useFetch({ url: this._link, data: { opc: 'resultsPromotion', id: this.resultsId, ...getDataRangePicker('calendarPromoRes') } });

        // Si cambiaron el periodo mientras llegaba, pinta solo la última respuesta.
        if (request !== this.resultsReq || !$('#tablePromoRes').length) return;

        const ok = Boolean(r && r.status == 200);

        if (!ok) notify(r);
        if (ok) $('#modalPromotionResults .cs-modal-title').text(`Resultados de «${r.name}»`);

        this.resultsKpis(ok ? r.summary : null);

        this.createCoffeeTable3({
            parent: 'tablePromoRes',
            id: 'tbPromoRes',
            theme: 'light',
            design: 'flowbite',
            data: { row: ok ? r.row : [] },
            right: [2, 3, 4, 5],
            striped: true,
            scrollable: true,
            colMinWidth: 90,
            f_size: 13,
            emptyMessage: ok ? `«${esc(r.name)}» no se usó en este periodo` : 'No se pudieron leer los resultados',
            emptyIcon: 'icon-chart-bar'
        });
    }

    // Los totales del periodo.
    resultsKpis(s) {
        const t = s || { sales: 0, pieces: 0, saved: 0, sold: 0 };

        this.kpisRow({
            parent: 'kpisPromoRes',
            id: 'kpiRowPromoRes',
            cols: 4,
            cardClass: 'bg-white rounded-lg border border-gray-200 px-3 py-3',
            activeClass: '',
            valueClass: 'text-xl font-bold text-left',
            json: [
                { id: 'kpiPromoSales',  label: 'Ventas',             value: Number(t.sales).toLocaleString('es-MX'),                               icon: 'shopping-bag', tone: 'default' },
                { id: 'kpiPromoPieces', label: 'Piezas',             value: Number(t.pieces).toLocaleString('es-MX', { maximumFractionDigits: 3 }), icon: 'package',      tone: 'default' },
                { id: 'kpiPromoSaved',  label: 'Ahorro dado',        value: money(t.saved),                                                          icon: 'piggy-bank',   tone: 'success' },
                { id: 'kpiPromoSold',   label: 'Cobrado',            value: money(t.sold),                                                           icon: 'wallet',       tone: 'info' }
            ]
        });
    }
}
