/*  Lealtad › Mis tarjetas (antes Tarjetas; antes aún Ventas › Puntos, V4 del
    plan de Ventas). Sección pos-puntos.

    Como «Mis tarjetas» de Rewardix (la maqueta en lealtad/docs/rewardix):
    solo los tipos de tarjeta, con su filtro Activos (de entrada) / Inactivos
    / Todos. Cada tipo en una tarjeta blanca con su dibujo (de su color, con
    lo que da y adentro cuántas tarjetas tiene y lo que vendió en el mes)
    sobre lila; debajo, su nombre, si está activo, cómo premia y sus botones:
    «Ver clientes» (también un clic en el dibujo: abre Clientes filtrado por
    ese tipo), editar y activar o desactivar. Al final, el recuadro punteado
    de «Nuevo tipo».

    Lo demás es de otras secciones que cargan este archivo como librería
    (heredan la clase Loyalty y aquí el arranque se salta):
      - Lealtad › Clientes (clientes.php y clientes.js, lealtad-clientes): el
        resumen del mes y la lista del plástico (número, titular y, si se
        quiere, un cliente dueño), con filtro por tipo; «Ver tarjeta» abre su
        ficha de solo lectura. «Dar de alta cliente» crea el cliente (como
        Pedidos › Clientes, sin crédito) para elegirlo como dueño de una tarjeta.
      - Lealtad › Programa (programa.php y programa.js, lealtad-programa):
        registro solo y mensajes que salen solos.
      - Lealtad › Tipos de tarjeta (tipos.php y tipos.js, lealtad-tipos): los
        moldes con que nace una tarjeta (Empleados, Cliente VIP…). «Nueva
        tarjeta» los enseña en su paso 1 (sin ninguno activo, las 4 formas).
    En pantalla, un card_type es «una tarjeta» (Vip Club) y un card_template
    es «un tipo»; en el código los nombres de siempre (type = card_type).
    Un tipo da descuento O puntos, nunca los dos; el ctrl también lo revisa.
    No se borra: se desactiva. Una tarjeta inactiva, o con su tipo inactivo,
    deja de leerse en «Vender».

    La tarjeta no guarda saldo: los puntos caen en el monedero del cliente y se
    gastan pagando con «Monedero». Leer la tarjeta al cobrar es de «Vender»;
    esta página solo las administra (hoy, solo el Dueño).

    Tarjeta digital (el QR de la fila o el botón de la ficha): un enlace que el
    cliente abre en su teléfono sin cuenta (tarjeta.php) y enseña en caja; su QR
    lleva el número, lo mismo que escribe el lector en Vender. La ventana usa
    qrcode-generator y ticketCopy / ticketPhone (los carga tarjetas.php).

    «Nuevo tipo» y «Editar tipo» no abren una ventana: la página se vuelve un
    asistente de 4 pasos (openWizard), como «Crear tarjeta» de Rewardix: los
    pasos en píldoras arriba y, a la derecha sobre lila, el teléfono con la
    tarjeta. «Nueva
    tarjeta» es una ventana con la tarjeta a la izquierda. En los dos el dibujo
    se repinta con lo que se escribe. Sigue el estilo de los pases de Wallet
    (lealtad/docs/propuesta-diseno.html): degradado del color de su tipo
    (card_type.color) con un brillo encima; sin color, el celeste claro que
    manda el ctrl en dataInit.cardColor.

    Esta página no carga el detalle, el turno ni el cobro de Pedidos: esc(),
    money() y LOY_TABLE van aquí abajo, en «Ayudantes». */

let api = 'ctrl/ctrl-tarjetas.php';
let loyalty;
let dataInit = {};

$(async () => {
    // Lealtad › Programa, Clientes y Tipos de tarjeta cargan este archivo como librería (la clase Loyalty) y arrancan su propia página.
    if (typeof LoyaltyProgramPage === 'function' || typeof LoyaltyClientsPage === 'function' || typeof LoyaltyTypesPage === 'function') return;

    dataInit = (await useFetch({ url: api, data: { opc: 'init' } })) || {};

    loyalty = new Loyalty(api, 'root');
    loyalty.init();
});

// -- Ayudantes --

// Texto seguro para meterlo en HTML.
function esc(t) {
    return (t == null ? '' : String(t)).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

// $1,234.50. Con 0 da $0.00. El signo va antes del $: "-$55.00".
function money(n) {
    const value = Math.round(Number(n || 0) * 100) / 100;
    const text  = Math.abs(value).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    return (value < 0 ? '-' : '') + '$' + text;
}

// El color de las tablas de Catálogo con encabezado centrado y sin mayúsculas (el ORD_TABLE de Pedidos).
const LOY_TABLE = { design: 'flowbite', th_case: 'capitalize', th_align: 'center' };

// Imprime un documento en un iframe escondido (el ordPrintDoc de Pedidos, que esta página no carga).
function loyPrintDoc(title, css, body) {
    const html = `<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>${esc(title)}</title>
        <style>${css}</style></head><body>${body}</body></html>`;

    $('#loyPrintFrame').remove();

    const frame = $('<iframe>', { id: 'loyPrintFrame', title: 'Impresión', 'aria-hidden': 'true' })
        .css({ position: 'fixed', right: 0, bottom: 0, width: 0, height: 0, border: 0, visibility: 'hidden' })
        .appendTo('body')
        .get(0);

    const doc = frame.contentWindow.document;

    doc.open();
    doc.write(html);
    doc.close();

    setTimeout(() => {
        // Otra impresión ya quitó este iframe.
        if (!frame.contentWindow) return;

        frame.contentWindow.focus();
        frame.contentWindow.print();
    }, 250);
}

// -- Loyalty --

class Loyalty extends Templates {

    // -- Initial --

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'Loyalty';
        this.tab          = 'types';
        this.requests     = { cards: 0, types: 0, summary: 0, program: 0 };
        this.pageLength   = { cards: 15 };
        this.saving       = false;
        this.term         = '';
        this.activeTypes  = 0;
        this.cardType     = 'all';
        this.galleryShown = false;

        // Todos los tipos que mandó lsCardTypes y el filtro de la galería ('1' activos, de entrada; '0' inactivos; 'all').
        this.types      = [];
        this.typeStatus = '1';

        // Los tipos activos de Tipos de tarjeta (lsCardTemplates): el paso 1 de «Nueva tarjeta». Los carga openWizard.
        this.templates = [];

        // Lo que la vista previa necesita del formulario abierto.
        this.formTypes     = [];
        this.formCustomers = [];

        // El enlace de la ventana «Tarjeta digital» abierta.
        this.shareData = null;

        // La ficha con sus botones (Editar, Tarjeta digital, Cambiar cumpleaños). En Programa se abre solo para leer.
        this.cardActions = true;

        // Lo último que mandó getProgram (Lealtad › Programa) y el mensaje elegido en su lista.
        this.program     = null;
        this.programPick = '';

        // Colores rápidos del tipo de tarjeta: los de Catálogo › Métodos de pago (donde está la «Tarjeta de regalo»).
        this.colors = ['#16A34A', '#2563EB', '#7C3AED', '#DB2777', '#DC2626', '#EA580C', '#CA8A04', '#0891B2', '#64748B'];

        // Filtro propio de DataTables: solo actúa sobre la tabla de tarjetas (cliente, número, titular y tipo).
        $.fn.dataTable.ext.search.push((settings, row) => settings.nTable.id !== 'tbLoyCards' || this.matches([row[0], row[1], row[2]].join(' ')));
    }

    // -- Interface --

    init() {
        this.render();
    }

    render() {
        this.layout();
        this.header();

        if (dataInit.status != 200) return this.blocked(dataInit.message || 'No se pudo cargar Mis tarjetas. Recarga la página.');

        if (!this.allow('show')) return this.blocked('Tu rol no tiene permiso para ver las tarjetas en esta sucursal.');

        this.board();
        this.lsCardTypes();

        // Clientes y Programa mandan aquí con ?nuevo=1 cuando falta un tipo: se abre «Nuevo tipo» (y se quita de la dirección).
        if (new URLSearchParams(location.search).get('nuevo') === '1' && this.allow('create')) {
            history.replaceState(null, '', location.pathname);
            this.addType();
        }
    }

    /*  flex-1 en la página, el cuerpo y la tarjeta: llenan el alto de la pantalla, como Catálogo.
        wizard: el asistente de «Nuevo tipo» / «Editar tipo»; mientras está abierto
        (#pageLoyalty.is-wizard) lo demás se esconde sin perder lo cargado. */
    layout() {
        this.createLayout({
            parent: 'root',
            design: false,
            data: {
                id:    `page${this.PROJECT_NAME}`,
                class: 'flex flex-1 flex-col gap-[16px]',
                container: [
                    { type: 'div', id: `header${this.PROJECT_NAME}`, class: 'w-full' },
                    { type: 'div', id: `summary${this.PROJECT_NAME}`, class: 'w-full hidden' },
                    { type: 'div', id: `body${this.PROJECT_NAME}`, class: 'w-full flex flex-1 flex-col' },
                    { type: 'div', id: `wizard${this.PROJECT_NAME}`, class: 'loy-wz-host w-full' }
                ]
            }
        });
    }

    header() {
        const scope = dataInit.scope || {};

        this.createLayout({
            parent: `header${this.PROJECT_NAME}`,
            design: false,
            data: {
                id:    `title${this.PROJECT_NAME}`,
                class: 'w-full',
                container: [
                    {
                        type:  'div',
                        class: 'flex items-end justify-between gap-[12px] flex-wrap',
                        children: [
                            { type: 'div', id: `headerText${this.PROJECT_NAME}`, class: 'min-w-0' },
                            { type: 'div', id: `headerActions${this.PROJECT_NAME}`, class: 'shrink-0' }
                        ]
                    }
                ]
            }
        });

        this.createLayout({
            parent: `headerText${this.PROJECT_NAME}`,
            design: false,
            data: {
                id:    `headerTextBody${this.PROJECT_NAME}`,
                class: 'w-full',
                container: [
                    { type: 'h1', class: 'cp-pagina-titulo', text: this.pageTitle() },
                    { type: 'p', class: 'cp-pagina-subtitulo', text: [scope.company, scope.branch].filter(Boolean).join(' · ') || 'Lealtad de la sucursal' }
                ]
            }
        });

        const buttons = this.headerButtons();

        if (dataInit.status != 200 || !this.allow('show') || !buttons.length) return;

        this.coffeeForm({
            parent:       `headerActions${this.PROJECT_NAME}`,
            id:           'formHeaderLoyalty',
            class:        'flex gap-[8px]',
            showRequired: false,
            json:         buttons
        });
    }

    // El título de la página (Clientes lo cambia).
    pageTitle() {
        return 'Mis tarjetas';
    }

    // Los botones de arriba a la derecha (Clientes pone los suyos).
    headerButtons() {
        if (!this.allow('create')) return [];

        return [{ opc: 'button', id: 'btnNewCardType', class: 'col-auto', text: 'Nueva tarjeta', icon: 'icon-plus', color_btn: 'primary', onClick: () => this.addType() }];
    }

    /*  La página como «Mis tarjetas» de Rewardix (lealtad/docs/rewardix): el
        filtro en píldoras y, debajo, la rejilla de tipos. Nada más: la lista de
        tarjetas y el resumen son de Lealtad › Clientes, y los niveles se ven en
        el dibujo de cada tipo y se cambian en su asistente. */
    board() {
        $(`#body${this.PROJECT_NAME}`).empty().append(
            $('<div>', { id: `board${this.PROJECT_NAME}`, class: 'loy-board is-cards' }).append(
                $('<section>', { id: 'lbTypes', class: 'loy-sec', style: '--i:1' }).append(
                    $('<div>', { class: 'loy-sec-bar' }).append($('<div>', { id: 'lbTypeSeg' })),
                    $('<div>', { id: 'tableLoyTypes', class: 'w-full' })
                )
            )
        );
    }

    /*  El filtro de la rejilla en píldoras (Activos, de entrada; Inactivos;
        Todos) con su cuenta; la elegida va oscura. Filtra lo que ya llegó: no
        pide nada. */
    typeSeg() {
        const types = this.types || [];
        const count = { all: types.length, '1': types.filter((t) => t.active).length, '0': types.filter((t) => !t.active).length };
        const opts  = [['1', 'Activos'], ['0', 'Inactivos'], ['all', 'Todos']];

        $('#lbTypeSeg').empty().append($('<div>', { class: 'loy-filters', role: 'group', 'aria-label': 'Estado de los tipos' }).append(opts.map(([value, text]) => $('<button>', {
            type:           'button',
            class:          'loy-filter' + (value === this.typeStatus ? ' is-on' : ''),
            'aria-pressed': String(value === this.typeStatus),
            'data-status':  value,
            click:          () => this.pickTypeStatus(value)
        }).append(document.createTextNode(text), $('<em>').text(count[value])))));
    }

    pickTypeStatus(value) {
        if (value === this.typeStatus) return;

        this.typeStatus = value;

        $('#lbTypeSeg .loy-filter').each((i, el) => $(el).toggleClass('is-on', el.dataset.status === value).attr('aria-pressed', String(el.dataset.status === value)));

        // Que vuelvan a entrar en cascada.
        this.galleryShown = false;
        this.paintTypes();
    }

    // Los tipos con el estado de las píldoras (sobre todos los que mandó el ctrl).
    statusTypes() {
        return (this.types || []).filter((t) => this.typeStatus === 'all' || (this.typeStatus === '1' ? t.active : !t.active));
    }

    // La rejilla con el filtro de estado. En «Todos», los activos primero.
    paintTypes() {
        this.gallery(this.statusTypes().sort((a, b) => Number(b.active) - Number(a.active)));
    }

    /*  Un nivel en tarjetita de su color (la escalera de «Revisa y guarda» del
        asistente). l: { name, color, from, perk };
        i: su lugar y count: cuántos hay (la estrella: vacía, media y, en el más
        alto, dorada). */
    tierEl(l, i, count) {
        const star = i === count - 1 || i === 0 ? 'star' : 'star-half';

        // title con .attr(): como prop de jQuery abre un popover ($.fn.title).
        return $('<div>', { class: 'loy-tier' + (i === count - 1 ? ' is-top' : ''), 'data-ink': this.inkOf(l.color), style: `--c:${l.color};--k:${i}` }).attr('title', `${l.name} · ${l.from} · ${l.perk}`).append(
            $('<span>', { class: 'loy-tier-ic' + (i === 0 ? ' is-empty' : ''), html: `<i data-lucide="${star}" class="w-4 h-4" aria-hidden="true"></i>` }),
            $('<b>').text(l.name),
            $('<small>').text(l.from),
            $('<span>', { class: 'loy-tier-perk' }).text(l.perk),
            $('<i>', { class: 'loy-tier-sheen', 'aria-hidden': 'true' })
        );
    }

    // Lleva la vista a una tarjeta del tablero y la marca un momento (un filo que se enciende y se apaga).
    focusBox(id) {
        const el = document.getElementById(id);

        if (!el) return;

        el.scrollIntoView({ behavior: window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
        this.replay(el, 'is-focus');
    }

    filterCards() {
        this.createfilterBar({
            parent:     'filterLoyCards',
            id:         'fbLoyCards',
            prefijo:    'loyc_',
            coffeesoft: true,
            data: [
                {
                    opc:      'select',
                    id:       'status',
                    lbl:      'Estado',
                    required: false,
                    class:    'col-6 col-md-4 col-lg-3 col-xl-2',
                    data:     [{ id: '1', valor: 'Activas' }, { id: '0', valor: 'Inactivas' }, { id: 'all', valor: 'Todas' }],
                    onchange: 'loyalty.lsCards()'
                },
                {
                    opc:      'select',
                    id:       'type',
                    lbl:      'Tipo',
                    required: false,
                    class:    'col-6 col-md-4 col-lg-3 col-xl-2',
                    data:     [{ id: 'all', valor: 'Todos los tipos' }],
                    onchange: 'loyalty.pickType()'
                },
                {
                    opc:         'input',
                    id:          'q',
                    lbl:         'Buscar',
                    type:        'search',
                    placeholder: 'Número, titular, tipo o cliente',
                    required:    false,
                    class:       'col-12 col-md-4 col-lg-4 col-xl-3'
                }
            ]
        });

        $('#loyc_q')
            .attr({ maxlength: 60, autocomplete: 'off', 'aria-label': 'Buscar tarjeta' })
            .on('input', (e) => this.onSearchInput(e));
    }

    blocked(message) {
        this.createLayout({
            parent: `body${this.PROJECT_NAME}`,
            design: false,
            data: {
                id:    `blocked${this.PROJECT_NAME}`,
                class: 'ord-aviso',
                container: [
                    { type: 'i', class: 'icon-lock text-[22px]' },
                    {
                        type:  'div',
                        class: 'flex flex-col',
                        children: [
                            { type: 'p', class: 'ord-aviso-titulo', text: message },
                            { type: 'p', class: 'ord-aviso-texto', text: 'Si crees que es un error, pide acceso a quien administra Huubie.' }
                        ]
                    }
                ]
            }
        });
    }

    // -- Resumen --

    // Las cifras de arriba (el ctrl ya las manda con formato). Van escondidas hasta que llegan; si fallan, no se muestran.
    async lsSummary() {
        const request = ++this.requests.summary;
        const data    = await useFetch({ url: this._link, data: { opc: 'getSummary' } });

        if (request !== this.requests.summary) return;

        if (!data || data.status != 200 || !Array.isArray(data.tiles)) return $(`#summary${this.PROJECT_NAME}`).addClass('hidden');

        this.renderSummary(data);
    }

    /*  El resumen como una tarjeta del tablero (loy-bx, el estilo de Programa):
        las cifras en cuadros lilas, y suben al entrar la primera vez (countUp).
        El ctrl manda value ya con formato («$2.40», «3»): se lee el número, sus
        decimales y el «$» para contar con el mismo formato; lo que no sea
        número se pinta tal cual. */
    renderSummary(data) {
        const first = !this.summaryShown;
        const tiles = data.tiles.map((t) => {
            const m     = String(t.value).match(/^(\$?)([\d,]+)(?:\.(\d+))?$/);
            const value = m ? Number(m[2].replace(/,/g, '') + (m[3] ? `.${m[3]}` : '')) : null;
            const big   = $('<b>', { class: 'loy-kpi-v' }).text(t.value);

            if (m && first) big.attr({ 'data-count': value, 'data-pre': m[1], 'data-dec': m[3] ? m[3].length : 0 }).text(`${m[1]}0`);

            return $('<div>', { class: 'loy-kpi' }).append(
                $('<span>', { class: 'loy-kpi-l', html: `<i data-lucide="${esc(t.icon)}" class="w-3.5 h-3.5" aria-hidden="true"></i>` }).append(document.createTextNode(t.label)),
                big,
                $('<small>').text(t.hint || '')
            );
        });

        $(`#summary${this.PROJECT_NAME}`).empty().append(
            $('<div>', { id: `summaryBody${this.PROJECT_NAME}`, class: 'loy-bx is-summary' + (first ? '' : ' is-still') }).append(
                this.boxHead('chart-no-axes-column', 'Resumen', [data.note || '', '']),
                $('<div>', { class: 'loy-kpis is-wide' }).append(tiles)
            )
        ).removeClass('hidden');

        if (first) this.countUp($(`#summary${this.PROJECT_NAME} [data-count]`));

        this.summaryShown = true;

        if (window.lucide) lucide.createIcons();
    }

    // -- Tarjetas --

    async lsCards() {
        const request = ++this.requests.cards;

        $('#tableLoyCards').addClass('opacity-50');

        const data = await useFetch({ url: this._link, data: { opc: 'lsCards', status: $('#loyc_status').val() || '1', type: this.cardType } });

        if (request !== this.requests.cards) return;

        const loaded = Boolean(data && data.status == 200);

        if (!loaded) alert({ icon: 'error', title: 'No se pudo cargar la lista', text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });

        if (loaded) {
            this.activeTypes = Number(data.types) || 0;

            if (this.fillTypeFilter(data.typeFilter || [])) return this.lsCards();
        }

        $('#tableLoyCards').removeClass('opacity-50');

        // La cuenta en la etiqueta de la tarjeta «Tarjetas» del tablero.
        const count = loaded ? Number(data.count) || 0 : 0;

        $('#lbCards .loy-bx-h .loy-chip').text(loaded ? `${count} ${count === 1 ? 'tarjeta' : 'tarjetas'}` : '');

        this.createCoffeeTable3({
            parent:  'tableLoyCards',
            id:      'tbLoyCards',
            theme:   'light',
            data:    loaded && data.row ? data : { thead: [], row: [] },
            striped: true,
            hover:   true,
            f_size:  13,
            center:  [4, 5, 7],
            right:   [6],
            ...LOY_TABLE,
            ...this.emptyCards(loaded)
        });

        if (!loaded || !data.row || !data.row.length) return;

        this.dataTable('tbLoyCards', 'cards', 'tarjetas', 'Ninguna tarjeta coincide con la búsqueda');
    }

    /*  Llena el filtro «Tipo» (todos los tipos de la empresa) y deja marcado el
        elegido. Devuelve true si el elegido ya no está en la lista: el filtro
        vuelve a «Todos» y hay que pedir la lista otra vez. */
    fillTypeFilter(list) {
        const found = this.cardType === 'all' || list.some((t) => String(t.id) === this.cardType);

        $('#loyc_type').option_select({ data: [{ id: 'all', valor: 'Todos los tipos' }, ...list], placeholder: '' });

        if (!found) this.cardType = 'all';

        $('#loyc_type').val(this.cardType);

        return !found;
    }

    pickType() {
        this.cardType = String($('#loyc_type').val() || 'all');
        this.lsCards();
    }

    // «Ver clientes» de la galería: Lealtad › Clientes con la lista filtrada por ese tipo.
    showCards(typeId) {
        location.href = `clientes.php?tipo=${encodeURIComponent(typeId)}`;
    }

    // El rol puede abrir Lealtad › Clientes (lo manda init).
    canClients() {
        return (dataInit.clients || []).includes('show');
    }

    // typeId: el tipo que ya viene elegido cuando el alta sale de la galería.
    addCard(typeId = 0) {
        this.formCard(0, typeId);
    }

    editCard(id) {
        this.formCard(id);
    }

    // Con id 0 es un alta: el ctrl solo devuelve las opciones del formulario. typeId: el tipo ya elegido (alta desde la galería).
    async formCard(id, typeId = 0) {
        if (this.saving) return;

        const data = await useFetch({ url: this._link, data: { opc: 'getCard', id: id } });

        if (!data || data.status != 200) return this.fail(data, 'No se pudo abrir la tarjeta');

        const card  = data.row || null;
        const types = data.types || [];
        const scope = dataInit.scope || {};

        if (!types.length) return this.needType();

        this.formTypes     = types;
        this.formCustomers = data.customers || [];
        this.formCardRow   = card;

        const json = [
            { id: 'lc_preview', tipo: 'html', class: 'loy-preview', html: this.cardFace() },
            { id: 'lc_number', lbl: 'Número', required: true, maxlength: 40, ph: 'Escríbelo o léelo con el lector', value: card ? card.number : '', help: 'Letras, números y guiones. No se repite en la sucursal.', class: 'w-full' },
            { id: 'lc_type', lbl: 'Tipo de tarjeta', tipo: 'select', required: true, data: types, value: card ? card.card_type_id : (typeId || (types.length === 1 ? types[0].id : '')), class: 'w-full' },
            { id: 'lc_holder', lbl: 'Titular', maxlength: 150, ph: 'Opcional: el nombre impreso', value: card ? card.holder : '', class: 'w-full' },
            { id: 'lc_customer', lbl: 'Cliente', tipo: 'select2', data: this.formCustomers, empty: 'Sin cliente', value: card ? card.customer_id : '', class: 'w-full' }
        ];

        // Solo en el alta y si la empresa tiene número de WhatsApp: su tarjeta digital le llega sola. paintCard() lo prende o lo apaga según el cliente.
        if (!card && this.waReady()) json.push({ id: 'lc_send_wa', lbl: 'Mandarle su tarjeta digital por WhatsApp', tipo: 'switch', value: 1, help: ' ', class: 'w-full' });

        this.csModal({
            id:         'modalLoyCard',
            title:      card ? 'Editar tarjeta' : 'Nueva tarjeta',
            subtitle:   scope.branch ? `Sucursal ${scope.branch}` : '',
            lucideIcon: card ? 'pencil' : 'credit-card',
            width:      'max-w-4xl',
            saveText:   card ? 'Guardar cambios' : 'Agregar tarjeta',
            cancelText: 'Cancelar',
            json:       json,
            onSave:     (values, close) => this.saveCard(card, values, close)
        });

        $('#lc_number')
            .attr({ autocomplete: 'off', autocapitalize: 'characters', spellcheck: 'false' })
            .on('input', (e) => { e.target.value = e.target.value.toUpperCase().replace(/\s+/g, ''); });

        this.preview('modalLoyCard', '#lc_number, #lc_type, #lc_holder, #lc_customer', () => this.paintCard());

        if (!card) $('#lc_number').trigger('focus');
    }

    async saveCard(card, values, close) {
        if (this.saving) return;

        const number   = String(values.lc_number || '').toUpperCase().replace(/\s+/g, '');
        const holder   = String(values.lc_holder || '').trim().replace(/\s+/g, ' ');
        const type     = String($('#lc_type').val() || '');
        const customer = String($('#lc_customer').val() || '');

        if (!number) return this.warn('Escribe o lee el número de la tarjeta.');
        if (!/^[A-Z0-9-]{3,40}$/.test(number)) return this.warn('El número lleva de 3 a 40 letras, números o guiones (sin acentos ni otros signos).');
        if (!type) return this.warn('Elige el tipo de tarjeta.');

        const sendWa = $('#lc_send_wa').is(':checked') && !$('#lc_send_wa').prop('disabled');

        this.saving = true;

        const button = $('#modalLoyCard .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({
            url:  this._link,
            data: { opc: card ? 'editCard' : 'addCard', id: card ? card.id : 0, number: number, holder: holder, card_type_id: type, customer_id: customer, send_wa: sendWa ? 1 : 0 }
        });

        this.saving = false;
        button.prop('disabled', false);

        if (!data || data.status != 200) return this.fail(data, 'No se guardó la tarjeta');

        close();
        this.savedAlert(data);
        this.reload();
    }

    // La tarjeta ya quedó guardada; si se pidió el WhatsApp, cómo salió (si no salió, se avisa sin quitar lo guardado).
    savedAlert(data) {
        const wa = data.wa;

        if (!wa) return alert({ icon: 'success', title: data.message, timer: 1400 });

        if (wa.status === 'sent' || wa.status === 'simulated') {
            return alert({
                icon:  'success',
                title: data.message,
                text:  wa.status === 'sent' ? 'Le mandamos su tarjeta digital por WhatsApp.' : 'WhatsApp simulado: sin token de Meta no sale a la red. Quedó en Ventas › WhatsApp.',
                timer: 2600
            });
        }

        alert({ icon: 'warning', title: `${data.message} El WhatsApp no salió.`, text: wa.detail || 'Revisa Ventas › WhatsApp.', btn1: true, btn1Text: 'Entendido' });
    }

    // La empresa tiene número de WhatsApp (wa_agent) para mandar la tarjeta digital.
    waReady() {
        return Boolean((dataInit.whatsapp || {}).ready);
    }

    // No borra: desactiva. La tarjeta deja de leerse en Vender.
    async statusCard(id, active) {
        if (this.saving) return;

        const data = await useFetch({ url: this._link, data: { opc: 'getCard', id: id } });

        if (!data || data.status != 200 || !data.row) return this.fail(data, 'No se pudo abrir la tarjeta');

        const number = data.row.number;
        const r      = await alert({
            icon:     active ? 'question' : 'warning',
            title:    active ? `¿Reactivar la tarjeta ${number}?` : `¿Desactivar la tarjeta ${number}?`,
            text:     active ? 'Volverá a leerse en Vender.' : 'Dejará de leerse en Vender. Las ventas que ya la usaron no cambian.',
            btn1:     true,
            btn1Text: active ? 'Reactivar' : 'Desactivar',
            btn2:     true,
            btn2Text: 'Cancelar'
        });

        if (!r || !r.isConfirmed || this.saving) return;

        this.saving = true;

        const res = await useFetch({ url: this._link, data: { opc: 'statusCard', id: id, active: active } });

        this.saving = false;

        if (!res || res.status != 200) return this.fail(res, 'No se cambió el estado');

        alert({ icon: 'success', title: res.message, timer: 1800 });
        this.reload();
    }

    // Sin un tipo activo no hay qué asignarle a la tarjeta.
    async needType() {
        const create = this.allow('create');
        const r      = await alert({
            icon:     'info',
            title:    'Primero crea un tipo de tarjeta',
            text:     'El tipo dice qué da la tarjeta: un descuento o puntos al monedero. Aún no hay ninguno activo en esta sucursal.',
            btn1:     true,
            btn1Text: create ? 'Crear tipo' : 'Entendido',
            btn2:     create,
            btn2Text: 'Ahora no'
        });

        if (create && r && r.isConfirmed) this.addType();
    }

    // -- Tarjetas: cliente nuevo --

    /*  «Dar de alta cliente»: el mismo formulario de Pedidos › Clientes (nombre,
        teléfono de 10 dígitos y correo opcional), sin crédito. El cliente es de
        toda la empresa; después se elige en «Cliente» al dar de alta su tarjeta. */
    addCustomer() {
        if (this.saving) return;

        const scope = dataInit.scope || {};

        this.csModal({
            id:         'modalLoyCustomer',
            title:      'Dar de alta cliente',
            subtitle:   scope.branch ? `Sucursal ${scope.branch}` : '',
            lucideIcon: 'user-plus',
            width:      'max-w-md',
            saveText:   'Agregar cliente',
            cancelText: 'Cancelar',
            json: [
                { id: 'lcu_name', lbl: 'Nombre', required: true, maxlength: 120, class: 'w-full' },
                { id: 'lcu_phone', lbl: 'Teléfono', required: true, maxlength: 16, ph: '10 dígitos', help: 'Un teléfono no se repite entre los clientes activos de la empresa.', class: 'w-full' },
                { id: 'lcu_email', lbl: 'Correo', maxlength: 120, ph: 'Opcional', class: 'w-full' }
            ],
            onSave: (values, close) => this.saveCustomer(values, close)
        });

        $('#lcu_phone')
            .attr({ inputmode: 'numeric', autocomplete: 'off' })
            .on('input', (e) => { e.target.value = e.target.value.replace(/[^\d\s-]/g, ''); });

        $('#lcu_email').attr({ inputmode: 'email', autocomplete: 'off' });
        $('#lcu_name').trigger('focus');
    }

    async saveCustomer(values, close) {
        if (this.saving) return;

        const name  = String(values.lcu_name || '').trim().replace(/\s+/g, ' ');
        const phone = String(values.lcu_phone || '').replace(/\D/g, '');
        const email = String(values.lcu_email || '').trim();

        if (!name) return this.warn('Escribe el nombre del cliente.');
        if (phone.length !== 10) return this.warn('El teléfono debe tener 10 dígitos.');
        if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return this.warn('El correo no tiene un formato válido.');

        this.saving = true;

        const button = $('#modalLoyCustomer .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({ url: this._link, data: { opc: 'addCustomer', name: name, phone: phone, email: email } });

        this.saving = false;
        button.prop('disabled', false);

        if (!data || data.status != 200) return this.fail(data, 'No se guardó el cliente');

        close();
        alert({ icon: 'success', title: data.message, timer: 1400 });
    }

    // -- Tarjetas: ficha --

    /*  Solo lectura: el dibujo, el cliente, sus cifras y sus últimas compras.
        Con permiso de editar, «Editar» cierra la ficha y abre el formulario de siempre. */
    async viewCard(id) {
        const data = await useFetch({ url: this._link, data: { opc: 'getCardDetail', id: id } });

        if (!data || data.status != 200 || !data.card) return this.fail(data, 'No se pudo abrir la tarjeta');

        const card  = data.card;
        const modal = this.csModal({
            id:         'modalLoyDetail',
            title:      `Tarjeta ${card.number}`,
            subtitle:   [card.type, card.benefit].filter(Boolean).join(' · '),
            lucideIcon: 'credit-card',
            width:      'max-w-4xl',
            saveText:   false,
            cancelText: 'Cerrar',
            action:     this.cardActions && this.allow('update') ? { text: 'Editar', lucideIcon: 'pencil', onClick: () => { modal.close(); this.editCard(card.id); } } : null,
            json: [
                { id: 'ld_face', tipo: 'html', class: 'loy-detail-face', html: this.cardFace() },
                { id: 'ld_side', tipo: 'html', class: 'loy-detail-side', html: '' },
                { id: 'ld_moves', tipo: 'html', class: 'w-full', html: '' }
            ]
        });

        this.paintFace('ld_face', {
            ...this.lookOf(card),
            color:    card.color,
            type:     card.type,
            number:   card.number,
            holder:   card.holder || (card.owner ? card.customer : ''),
            discount: card.discount,
            points:   card.points,
            goal:     card.goal,
            stamps:   card.stamps,
            icon:     card.icon,
            reward:   card.reward,
            gift:     card.gift,
            level:    card.level ? { tag: card.level, from: '', top: Boolean(data.level && data.level.bar && data.level.bar.top) } : null,
            caption:  ''
        });

        // «Tarjeta digital» cierra la ficha y abre su ventana (dos csModal a la vez se enciman).
        this.detailSide(card, data.totals || [], () => { modal.close(); this.shareCard(card.id); });
        this.detailBirthday(card, data.birthday, () => { modal.close(); this.formCardBirthday(card, data.birthday); });
        this.detailStamps(card);
        this.detailLevel(data.level, card.color);
        this.detailGifts(data.gifts || []);
        this.detailMoves(data.moves || [], data.moreText || '');

        if (window.lucide) lucide.createIcons();
    }

    /*  A la derecha del dibujo: el cliente, la nota si algo impide usarla, el botón
        de la tarjeta digital y las cifras (las cajas cus-tile de Clientes). */
    detailSide(card, totals, share) {
        const owner = [
            { type: 'span', class: 'loy-avatar' + (card.owner ? '' : ' is-empty'), 'aria-hidden': 'true', html: '<i data-lucide="user-round" class="w-4 h-4"></i>' },
            { type: 'p', class: 'loy-detail-name', text: card.customer }
        ];

        if (card.phone || card.owner) owner.push({ type: 'p', class: 'ord-sub', text: card.phone || 'Sin teléfono' });
        if (card.note) owner.push({ type: 'p', class: 'loy-detail-note', text: card.note });

        this.createLayout({
            parent: 'ld_side',
            design: false,
            data: {
                id:    'ldSide',
                class: 'flex flex-col gap-[14px]',
                container: [
                    { type: 'div', class: 'loy-detail-owner', children: owner },
                    { type: 'div', id: 'ldBirthday', class: 'w-full' },
                    { type: 'div', id: 'ldStamps', class: 'w-full' },
                    { type: 'div', id: 'ldLevel', class: 'w-full' },
                    { type: 'div', id: 'ldGifts', class: 'w-full' },
                    { type: 'div', class: 'loy-detail-acts', children: this.cardActions ? [this.tileButton('qr-code', 'Tarjeta digital', share)] : [] },
                    { type: 'div', id: 'ldTiles', class: 'w-full' }
                ]
            }
        });

        this.createLayout({
            parent: 'ldTiles',
            design: false,
            data: {
                id:    'ldTilesGrid',
                class: 'loy-detail-tiles',
                container: totals.map((t) => ({
                    type:     'div',
                    class:    `cus-tile ${t.tone || ''}`,
                    children: [
                        { type: 'p', class: 'cus-tile-label', text: t.label },
                        { type: 'p', class: 'cus-tile-value', text: t.value }
                    ]
                }))
            }
        });
    }

    /*  Bajo el cliente: su cumpleaños, si acepta mensajes y cómo le fue este año.
        Solo si la tarjeta tiene cliente (el cumpleaños es del cliente). «Cambiar»
        cierra la ficha y abre la ventanita (dos csModal a la vez se enciman). */
    detailBirthday(card, b, edit) {
        if (!b) return $('#ldBirthday').remove();

        const lines = [
            { type: 'p', class: 'loy-bday-date', html: `<i data-lucide="cake" class="w-4 h-4" aria-hidden="true"></i>${b.text ? esc(b.text) : '<span class="is-empty">Sin cumpleaños</span>'}` },
            { type: 'p', class: 'loy-bday-sub', text: [b.optin, b.status].filter(Boolean).join(' · ') }
        ];

        this.createLayout({
            parent: 'ldBirthday',
            design: false,
            data: {
                id:    'ldBirthdayBody',
                class: 'loy-bday',
                container: [
                    { type: 'div', id: 'ldBirthdayText', class: 'min-w-0 flex-1' },
                    ...(this.cardActions && this.allow('update') ? [{ type: 'div', class: 'shrink-0', children: [this.tileButton('pencil', b.text ? 'Cambiar' : 'Agregar', edit)] }] : [])
                ]
            }
        });

        this.createLayout({ parent: 'ldBirthdayText', design: false, data: { id: 'ldBirthdayLines', class: 'flex flex-col gap-[2px]', container: lines } });
    }

    /*  Bajo el cumpleaños: su nivel y la barra hacia el siguiente («Le faltan 3
        compras para VIP»), de las compras de su nivel a las del siguiente; en el
        más alto, llena. Abajo, qué da el siguiente. */
    detailLevel(l, color) {
        if (!l) return $('#ldLevel').remove();

        const bar = l.bar || { head: '', side: '', pct: 0, top: false };

        this.progressBox('ldLevel', {
            icon:  'trophy',
            title: l.title,
            head:  bar.head,
            side:  bar.side,
            pct:   bar.pct,
            color: color,
            foot:  [l.next, l.note].filter(Boolean).join(' ')
        });
    }

    /*  Los regalos de nivel de la tarjeta (cortesía o kit): el que falta canjear
        resaltado («se canjea en Vender») y los ya canjeados con su venta. */
    detailGifts(gifts) {
        if (!gifts || !gifts.length) return $('#ldGifts').remove();

        const box = $('<div>', { class: 'loy-gifts' }).append(
            $('<p>', { class: 'loy-progress-title', html: '<i data-lucide="gift" class="w-4 h-4" aria-hidden="true"></i>' }).append(document.createTextNode('Regalos de nivel'))
        );

        gifts.forEach((g) => box.append($('<div>', { class: 'loy-gift' + (g.pending ? ' is-pending' : '') }).append(
            $('<div>', { class: 'loy-gift-top' }).append($('<b>').text(g.name), $('<span>').text(g.pending ? 'Por canjear' : 'Canjeado')),
            g.items ? $('<p>').text(g.items) : null,
            $('<small>').text([g.level ? `Nivel ${g.level}` : '', g.when, g.pending ? 'se canjea en Vender' : ''].filter(Boolean).join(' · '))
        )));

        $('#ldGifts').empty().append(box);
    }

    /*  Tarjeta de sellos: la barra hacia el premio («Faltan 3 sellos para Café
        gratis · 7 de 10») y, en pesos, cuánto le falta comprar. */
    detailStamps(card) {
        const goal = Number(card.goal) || 0;

        if (goal <= 0) return $('#ldStamps').remove();

        const have   = Math.max(0, Number(card.stamps) || 0);
        const left   = Math.max(0, goal - have);
        const reward = card.reward || 'su premio';

        this.progressBox('ldStamps', {
            icon:  card.icon || 'stamp',
            title: '',
            head:  left <= 0 ? `Premio listo: ${reward}` : `Faltan ${left} ${left === 1 ? 'sello' : 'sellos'} para ${reward}`,
            side:  `${Math.min(have, goal)} de ${goal}`,
            pct:   Math.min(100, (have / goal) * 100),
            color: card.color,
            foot:  left <= 0 ? 'Lo canjea en Vender cuando quiera.' : `Unos ${this.moneyShort(left * (Number(card.stampAmount) || 0))} más en compras · los sellos no caducan.`
        });
    }

    /*  Una caja de avance de la ficha: título (opcional), qué falta, la cifra a la
        derecha y la barra del color de la tarjeta, que se llena al abrir. */
    progressBox(parent, p) {
        const box = $('<div>', { class: 'loy-progress', style: `--loy-bar:${hex6(p.color || this.defaultColor())}` });

        if (p.title) box.append($('<p>', { class: 'loy-progress-title', html: `<i data-lucide="${esc(p.icon)}" class="w-4 h-4" aria-hidden="true"></i>` }).append(document.createTextNode(p.title)));

        const fill = $('<i>').css('width', '0%');

        box.append(
            $('<div>', { class: 'loy-progress-top' }).append($('<b>').text(p.head), $('<span>').text(p.side)),
            $('<div>', { class: 'loy-progress-bar', role: 'progressbar', 'aria-valuemin': 0, 'aria-valuemax': 100, 'aria-valuenow': Math.round(p.pct) }).append(fill),
            p.foot ? $('<small>').text(p.foot) : null
        );

        $(`#${parent}`).empty().append(box);

        // Al siguiente cuadro: así la barra se llena con su transición.
        requestAnimationFrame(() => requestAnimationFrame(() => fill.css('width', `${Math.max(0, Math.min(100, Number(p.pct) || 0))}%`)));
    }

    // Día y mes (el año no se pide). Al guardar vuelve a la ficha.
    formCardBirthday(card, b) {
        if (this.saving) return;

        const months = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

        this.csModal({
            id:         'modalLoyCardBirthday',
            title:      'Cumpleaños',
            subtitle:   [card.customer, `Tarjeta ${card.number}`].filter(Boolean).join(' · '),
            lucideIcon: 'cake',
            width:      'max-w-md',
            saveText:   'Guardar',
            cancelText: 'Cancelar',
            json: [
                { id: 'lcb_day', lbl: 'Día', tipo: 'select', data: Array.from({ length: 31 }, (_, i) => ({ id: i + 1, valor: String(i + 1) })), value: b && b.day ? b.day : '', class: 'w-full sm:w-1/3' },
                { id: 'lcb_month', lbl: 'Mes', tipo: 'select', data: months.map((m, i) => ({ id: i + 1, valor: m })), value: b && b.month ? b.month : '', class: 'w-full sm:w-2/3' },
                { id: 'lcb_note', tipo: 'html', class: 'w-full', html: '<p class="loy-note">Para la felicitación y el regalo de cumpleaños. Deja los dos vacíos para borrarlo.</p>' }
            ],
            onSave: (values, close) => this.saveCardBirthday(card, close)
        });
    }

    async saveCardBirthday(card, close) {
        if (this.saving) return;

        const day   = Number($('#lcb_day').val() || 0);
        const month = Number($('#lcb_month').val() || 0);

        if ((day || month) && !(day && month)) return this.warn('Elige el día y el mes, o deja los dos vacíos para borrarlo.');

        this.saving = true;

        const button = $('#modalLoyCardBirthday .cs-modal-save').prop('disabled', true);
        const res    = await useFetch({ url: this._link, data: { opc: 'setBirthday', id: card.id, day: day, month: month } });

        this.saving = false;
        button.prop('disabled', false);

        if (!res || res.status != 200) return this.fail(res, 'No se guardó el cumpleaños');

        close();

        alert({ icon: 'success', title: res.message, timer: 1200 });

        this.viewCard(card.id);

        if (this.program) this.lsProgram();
    }

    // Abajo: las últimas compras con la tarjeta y lo que dio cada una (descuento o puntos).
    detailMoves(moves, moreText) {
        const container = [
            { type: 'p', class: 'loy-detail-title', text: 'Últimas compras' },
            { type: 'div', id: 'ldMovesTable', class: 'w-full' }
        ];

        if (moreText) container.push({ type: 'p', class: 'loy-note mt-[8px]', text: moreText });

        this.createLayout({
            parent: 'ld_moves',
            design: false,
            data:   { id: 'ldMoves', class: 'w-full', container: container }
        });

        this.createCoffeeTable3({
            parent:       'ldMovesTable',
            id:           'tbLoyMoves',
            theme:        'light',
            data:         moves.length ? { row: moves } : { thead: [], row: [] },
            striped:      true,
            hover:        false,
            f_size:       13,
            center:       [1, 2, 5],
            right:        [4],
            ...LOY_TABLE,
            emptyMessage: 'Aún no hay compras con esta tarjeta',
            emptyIcon:    'icon-credit-card'
        });
    }

    // -- Tarjetas: tarjeta digital --

    /*  La tarjeta digital es una página que el cliente abre en su teléfono sin
        cuenta (tarjeta.php): su tarjeta y un QR con el número, que en caja se
        lee igual que el plástico. Esta ventana da su enlace: un QR del ENLACE
        para que el cliente lo escanee en el mostrador, «Copiar enlace» y WhatsApp.
        Pedirla la primera vez crea el enlace (el ctrl pide permiso de editar). */
    async shareCard(id) {
        if (this.saving) return;

        const res = await useFetch({ url: this._link, data: { opc: 'getCardLink', id: id } });

        if (!res || res.status != 200) return this.fail(res, 'No se pudo abrir la tarjeta digital');

        this.shareData = res;

        // Con número de WhatsApp de la empresa y permiso de editar: también se puede mandar desde la tienda.
        const store = this.waReady() && res.can_renew;

        this.csModal({
            id:         'modalLoyShare',
            title:      'Tarjeta digital',
            subtitle:   [`Tarjeta ${res.number}`, res.type].filter(Boolean).join(' · '),
            lucideIcon: 'qr-code',
            width:      'max-w-3xl',
            saveText:   'Abrir mi WhatsApp',
            cancelText: 'Cerrar',
            info:       'El cliente la abre sin cuenta ni contraseña.',
            action:     { text: 'Copiar enlace', lucideIcon: 'copy', onClick: () => this.copyCardLink() },
            json: [
                { id: 'ls_qr', tipo: 'html', class: 'loy-preview', html: '' },
                { id: 'ls_phone', lbl: 'WhatsApp del cliente', tipo: 'text', icon: 'phone', value: res.phone, ph: '10 dígitos', maxlength: 16, help: store ? '' : 'Vacío: WhatsApp te deja elegir el contacto.', class: 'w-full' },
                ...(store ? [{ id: 'ls_send', tipo: 'html', class: 'w-full', html: '' }] : []),
                { id: 'ls_message', lbl: 'Mensaje', tipo: 'textarea', rows: 4, maxlength: 1000, value: this.shareMessage(res), help: '«Abrir mi WhatsApp» lo manda desde tu teléfono o tu WhatsApp Web.', class: 'w-full' },
                { id: 'ls_link', tipo: 'html', class: 'w-full', html: '' }
            ],
            onSave: (values, close) => this.sendCardLink(values, close)
        });

        // El QR va a la izquierda de los campos, como el dibujo en las altas.
        $('#modalLoyShare .loy-preview').parent().addClass('loy-split');

        if (store) this.storeSendBox();

        this.shareBox(res);
    }

    // Bajo el teléfono: mandar la plantilla desde el número de la empresa (queda en Ventas › WhatsApp).
    storeSendBox() {
        const simulated = Boolean((dataInit.whatsapp || {}).simulated);

        this.createLayout({
            parent: 'ls_send',
            design: false,
            data: {
                id:    'lsSendBody',
                class: 'loy-share-send',
                container: [
                    this.tileButton('send', 'Mandar desde el WhatsApp de la tienda', () => this.sendCardWa()),
                    { type: 'p', class: 'loy-note', text: simulated ? 'Simulado: sin token de Meta no sale a la red.' : 'Sale del número de la empresa y queda en Ventas › WhatsApp.' }
                ]
            }
        });
    }

    // La plantilla al teléfono escrito. El ctrl revisa el número, BAJA y que la tarjeta esté activa.
    async sendCardWa() {
        const data  = this.shareData;
        const phone = String($('#ls_phone').val() || '').replace(/\D/g, '');

        if (!data || this.saving) return;
        if (!/^(52)?\d{10}$/.test(phone)) return this.warn('Escribe el WhatsApp del cliente: 10 dígitos.');

        this.saving = true;

        const button = $('#lsSendBody button').prop('disabled', true);
        const res    = await useFetch({ url: this._link, data: { opc: 'sendCardWhatsApp', id: data.id, phone: phone } });

        this.saving = false;
        button.prop('disabled', false);

        if (!res || res.status != 200) return this.fail(res, 'No salió el WhatsApp');

        alert({ icon: 'success', title: res.message, timer: 2400 });
    }

    // A la izquierda, el QR del enlace; abajo de los campos, el enlace y «Nuevo enlace».
    shareBox(res) {
        const left = [
            { type: 'figure', class: 'loy-qr', role: 'img', 'aria-label': 'QR del enlace de la tarjeta digital', html: this.qrSvg(res.link) },
            { type: 'p', class: 'loy-card-caption', text: 'Que el cliente lo escanee con la cámara de su teléfono: se abre su tarjeta y ahí la guarda.' }
        ];

        if (!res.usable) left.push({ type: 'p', class: 'loy-share-off', text: 'La tarjeta o su tipo están inactivos: el enlace no abre hasta reactivarlos.' });

        this.createLayout({ parent: 'ls_qr', design: false, data: { id: 'lsQrBody', class: 'w-full', container: left } });

        const foot = [{ type: 'span', text: res.usable ? 'Enlace activo' : 'No abre mientras esté inactiva' }];

        if (res.can_renew) foot.push(this.tileButton('refresh-cw', 'Nuevo enlace', () => this.renewCardLink()));

        this.createLayout({
            parent: 'ls_link',
            design: false,
            data: {
                id:    'lsLinkBody',
                class: 'loy-share-link',
                container: [
                    { type: 'a', class: 'loy-share-url', href: res.link, target: '_blank', rel: 'noopener', text: res.link },
                    { type: 'div', class: 'loy-share-foot', children: foot }
                ]
            }
        });

        if (window.lucide) lucide.createIcons();
    }

    // Un QR en SVG (qrcode-generator, en assets/plugins/qrcode). Corrección M y margen de 4 módulos, el mínimo para leerlo.
    qrSvg(text) {
        if (typeof qrcode !== 'function') return '';

        const qr = qrcode(0, 'M');

        qr.addData(String(text));
        qr.make();

        return qr.createSvgTag({ cellSize: 4, margin: 16, scalable: true });
    }

    // El mensaje de WhatsApp: saludo con el primer nombre (con mayúscula), qué es y el enlace.
    shareMessage(res) {
        const word  = String(res.name || '').trim().split(/\s+/)[0] || '';
        const first = word ? word.charAt(0).toUpperCase() + word.slice(1) : '';
        const store = (dataInit.scope || {}).company || '';

        return `${first ? `Hola ${first}` : 'Hola'}, esta es tu tarjeta${res.type ? ` ${res.type}` : ''}${store ? ` de ${store}` : ''}.\n`
             + 'Ábrela en tu teléfono y enséñala en caja para usarla:\n'
             + res.link;
    }

    async copyCardLink() {
        const link = this.shareData && this.shareData.link;

        if (!link) return;

        const done = await ticketCopy(link);

        alert(done
            ? { icon: 'success', title: 'Enlace copiado', timer: 1200 }
            : { icon: 'warning', title: 'No se pudo copiar', text: 'Selecciona el enlace y cópialo a mano.', btn1: true, btn1Text: 'Entendido' });
    }

    // Token nuevo: el enlace anterior deja de abrir. El mensaje ya escrito se queda; solo cambia el enlace.
    async renewCardLink() {
        const data = this.shareData;

        if (!data || this.saving) return;

        const ask = await alert({
            icon:     'warning',
            title:    '¿Crear un enlace nuevo?',
            text:     'El enlace anterior deja de abrir. Úsalo si lo mandaste a otra persona por error.',
            btn1:     true,
            btn1Text: 'Crear enlace nuevo',
            btn2:     true,
            btn2Text: 'Cancelar'
        });

        if (!ask || !ask.isConfirmed || this.saving) return;

        this.saving = true;

        const res = await useFetch({ url: this._link, data: { opc: 'newCardLink', id: data.id } });

        this.saving = false;

        if (!res || res.status != 200) return this.fail(res, 'No se cambió el enlace');

        this.shareData = res;

        const message = $('#ls_message');
        const text    = String(message.val() || '');

        message.val(text.includes(data.link) ? text.split(data.link).join(res.link) : this.shareMessage(res));

        this.shareBox(res);

        alert({ icon: 'success', title: res.message || 'Enlace nuevo listo.', timer: 1600 });
    }

    // Sin el enlace el mensaje no sirve: si lo borraron, va al final.
    sendCardLink(values, close) {
        const data  = this.shareData;
        const phone = ticketPhone(values.ls_phone);

        if (!data) return;

        if (phone === null) {
            return alert({ icon: 'warning', title: 'Teléfono no válido', text: 'Escribe los 10 dígitos o deja el campo vacío.', btn1: true, btn1Text: 'Entendido' });
        }

        let text = String(values.ls_message || '').trim();

        if (!text.includes(data.link)) text = (text !== '' ? text + '\n' : '') + data.link;

        window.open(`https://wa.me/${phone}?text=${encodeURIComponent(text)}`, '_blank', 'noopener');

        close();
    }

    // -- Programa --

    /*  Lo que hace crecer el programa solo (docs/plan-crecimiento.html). Hoy:
        «Registro solo», un QR por sucursal (registro.php) donde el cliente se
        da de alta y recibe la tarjeta de bienvenida al momento. Los ajustes son
        de la empresa; el QR, de la sucursal de arriba. */
    async lsProgram() {
        const request = ++this.requests.program;

        $('#bodyLoyProgram').addClass('opacity-50');

        const data = await useFetch({ url: this._link, data: { opc: 'getProgram' } });

        if (request !== this.requests.program) return;

        $('#bodyLoyProgram').removeClass('opacity-50');

        if (!data || data.status != 200 || !data.signup) return this.fail(data, 'No se pudo cargar el programa');

        this.program = data;
        this.renderProgram(data);
    }

    /*  Lealtad › Programa por apartados, uno a la vez (todo junto en un
        tablero saturaba). Arriba las pestañas; abajo solo el elegido:
          registro   «Registro con QR»: el QR de esta sucursal y sus tres
                     preguntas, con el teléfono en vivo (paneSignup).
          mensajes   «Mensajes automáticos»: la lista con sus interruptores,
                     el detalle del elegido y el teléfono (renderMessages).
          resultados «Este mes»: las cifras (renderStats).
        El apartado va en la dirección (#registro, #mensajes, #resultados):
        al recargar se vuelve a él. Lo que se lleva sin guardar en «Registro»
        (this.reg) se conserva al cambiar de pestaña. */
    renderProgram(data) {
        const tabs = this.programTabs(data);
        const hash = location.hash.replace('#', '');

        if (!tabs.some((t) => t.id === this.programTab)) this.programTab = tabs.some((t) => t.id === hash) ? hash : tabs[0].id;

        const still = Boolean(this.programShown && this.programShown[this.programTab]);

        $('#bodyLoyProgram').empty().append(
            $('<nav>', { class: 'loy-ptabs', role: 'tablist', 'aria-label': 'Apartados del programa' }).append(tabs.map((t) => $('<button>', {
                type:            'button',
                role:            'tab',
                id:              `lpTab_${t.id}`,
                class:           'loy-ptab' + (t.id === this.programTab ? ' is-on' : ''),
                'aria-selected': String(t.id === this.programTab),
                html:            `<i data-lucide="${t.icon}" class="w-4 h-4" aria-hidden="true"></i>`,
                click:           () => this.pickProgramTab(t.id)
            }).append(
                $('<span>', { class: 'loy-ptab-tx' }).append($('<b>').text(t.name), $('<small>').text(t.hint)),
                t.chip ? $('<span>', { class: `loy-chip ${t.chip[1]}` }).text(t.chip[0]) : null
            ))),
            $('<div>', { id: 'lpPane', class: 'loy-pane', role: 'tabpanel', 'aria-labelledby': `lpTab_${this.programTab}` })
        );

        if (this.programTab === 'registro')  this.paneSignup(data);
        if (this.programTab === 'mensajes')  this.paneMessages(data, still);
        if (this.programTab === 'resultados') this.paneStats(data, still);

        this.programShown = Object.assign(this.programShown || {}, { [this.programTab]: true });

        if (window.lucide) lucide.createIcons();
    }

    // Las pestañas, cada una con qué es y cómo está hoy.
    programTabs(data) {
        const on   = (data.messages || []).filter((m) => m.on).length;
        const sent = (data.messages || []).reduce((sum, m) => sum + (Number(m.sent) || 0), 0);

        return [
            { id: 'registro',   icon: 'qr-code',              name: 'Registro con QR',      hint: 'Cómo consigue el cliente su tarjeta', chip: data.signup.live ? ['Encendido', 'is-ok'] : ['Apagado', 'is-off'] },
            { id: 'mensajes',   icon: 'message-circle',       name: 'Mensajes automáticos', hint: 'Lo que le llega por WhatsApp',        chip: [`${on} de ${(data.messages || []).length} encendidos`, ''] },
            { id: 'resultados', icon: 'chart-no-axes-column', name: 'Este mes',             hint: 'Registros, mensajes y niveles',       chip: [`${Number(data.signup.month) || 0} registros · ${sent} mensajes`, ''] }
        ];
    }

    pickProgramTab(id) {
        if (id === this.programTab || !this.program) return;

        this.programTab = id;

        history.replaceState(null, '', `#${id}`);

        this.renderProgram(this.program);
    }

    // «Mensajes automáticos»: la lista y el detalle a la izquierda, el teléfono a la derecha.
    paneMessages(data, still) {
        $('#lpPane').append($('<div>', { id: 'programLoy', class: 'loy-board is-pane-msgs' + (still ? ' is-still' : '') }).append(
            $('<div>', { id: 'lpMsgs', class: 'loy-bx is-msgs', style: '--i:0' }),
            $('<div>', { id: 'lpPhone', class: 'loy-bx is-phone', style: '--i:1' }),
            $('<div>', { id: 'lpDetail', class: 'loy-bx is-detail', style: '--i:2' })
        ));

        this.renderMessages(data);
    }

    // «Este mes»: las cuatro cifras, a todo lo ancho.
    paneStats(data, still) {
        $('#lpPane').append($('<div>', { class: 'loy-board is-pane-stats' + (still ? ' is-still' : '') }).append(
            $('<div>', { id: 'lpStats', class: 'loy-bx is-stats', style: '--i:0' })
        ));

        this.renderStats(data, still);
    }

    /*  El encabezado de una tarjeta del tablero: el icono en su cuadro (gradiente
        de la marca, o el del mensaje con --g), el título y, a la derecha, una
        etiqueta: [texto, tono] con tono '' | 'is-ok' | 'is-off' | 'is-warn'
        ('is-live' le pone el punto que late). */
    boxHead(icon, title, chip, gradient = '') {
        const head = $('<div>', { class: 'loy-bx-h' }).append(
            $('<span>', { class: 'loy-bx-ic', 'aria-hidden': 'true', style: gradient ? `--g:${gradient}` : null, html: `<i data-lucide="${icon}" class="w-4 h-4"></i>` }),
            $('<h2>', { class: 'loy-bx-t' }).text(title)
        );

        if (chip) head.append($('<span>', { class: `loy-chip ${chip[1] || ''}`.trim() }).text(chip[0]));

        return head;
    }

    // -- Programa: Registro con QR --

    /*  Lo elegido en «Registro con QR» (this.reg): on (el QR da tarjetas; vale
        para toda la empresa), card (la tarjeta que da esta sucursal; 0 = la de
        la empresa), tone (full = cercano, discreet = discreto) y ask (name,
        phone, bday: 0 no se pide / 1 opcional / 2 obligatorio). Sale de lo
        guardado y se queda con lo que se va eligiendo hasta guardar (dirty). */
    regFrom(data) {
        const s = data.signup;
        const f = s.form || {};

        return {
            on:    Boolean(s.enabled),
            card:  Number(f.branch_type_id) || 0,
            tone:  f.style === 'discreet' ? 'discreet' : 'full',
            ask:   { name: Number(f.ask_name ?? 2), phone: Number(f.ask_phone ?? 2), bday: Number(f.ask_birthday ?? 1) },
            dirty: false
        };
    }

    /*  El apartado, como la maqueta aprobada (docs/maqueta-configurar-registro.html):
        a la izquierda el QR de la sucursal y tres preguntas (¿Qué tarjeta le
        damos? ¿Cómo le hablamos? ¿Qué datos le pedimos?) con «Guardar
        cambios» al pie; a la derecha, el teléfono con lo que verá el cliente,
        que cambia con cada elección (paintReg). Lo de toda la empresa (su
        tarjeta de bienvenida) queda en una línea con su enlace. */
    paneSignup(data) {
        const s = data.signup;

        if (!this.reg || !this.reg.dirty) this.reg = this.regFrom(data);

        if (!data.types.length) {
            return $('#lpPane').append($('<div>', { class: 'loy-bx loy-reg-empty' }).append(
                $('<b>').text('Primero crea una tarjeta'),
                $('<p>').text('El QR da una de tus tarjetas activas. Se crean en Lealtad › Mis tarjetas.'),
                $('<a>', { class: 'loy-act is-strong', href: 'tarjetas.php?nuevo=1', html: '<i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i><span class="loy-act-text">Crear tarjeta</span>' })
            ));
        }

        const question = (n, title, lead, body) => $('<section>', { class: 'loy-reg-q' }).append(
            $('<h3>').append($('<span>').text(n), document.createTextNode(title)),
            $('<p>').text(lead),
            body
        );

        $('#lpPane').append($('<div>', { class: 'loy-reg' }).append(
            $('<div>', { class: 'loy-bx loy-reg-main' }).append(
                this.regQr(data),
                $('<div>', { id: 'lpRegLive' }),
                question(1, '¿Qué tarjeta le damos?', `La que recibe quien se registra en ${s.branch}.`, $('<div>', { id: 'lpRegCards' })),
                question(2, '¿Cómo le hablamos?', 'El tono de la página que abre y del cartel que imprimes.', $('<div>', { id: 'lpRegTones', class: 'loy-reg-tones' })),
                question(3, '¿Qué datos le pedimos?', 'Menos datos, más gente se registra. Sin WhatsApp no le llegan mensajes.', $('<div>', { id: 'lpRegAsks' })),
                data.can_edit ? $('<div>', { class: 'loy-reg-foot' }).append(
                    $('<small>', { id: 'lpRegDirty' }),
                    $('<button>', { type: 'button', id: 'lpRegSave', class: 'loy-act is-strong', html: '<i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>', click: () => this.saveSignup() }).append($('<span>', { class: 'loy-act-text' }).text('Guardar cambios'))
                ) : null
            ),
            $('<aside>', { class: 'loy-reg-side' }).append(
                $('<b>').text('Así lo ve el cliente'),
                $('<div>', { id: 'lpRegPhone', class: 'loy-rp', role: 'img', 'aria-label': 'Vista previa de la página de registro' }),
                // Lo que pasa al terminar: su tarjeta abre en pantalla y la guarda en su celular.
                $('<div>', { class: 'loy-reg-after' }).append(
                    $('<b>').text('Al registrarse, la guarda en su celular con:'),
                    $('<ul>').append(
                        $('<li>', { class: data.gwallet ? 'is-ok' : 'is-off' }).text(data.gwallet ? 'Agregar a Google Wallet (Android)' : 'Agregar a Google Wallet: ya se ve; guarda cuando se conecte la cuenta de Google'),
                        $('<li>', { class: 'is-ok' }).text('Agregar a la pantalla de inicio'),
                        $('<li>', { class: 'is-ok' }).text('Descargar imagen con su código')
                    ),
                    $('<b>', { class: 'loy-reg-after-2' }).text('Si ya tiene tarjeta:'),
                    $('<ul>').append($('<li>', { class: 'is-ok' }).text('«Mis beneficios»: escribe su número y ve lo que le da'))
                )
            )
        ));

        $('#lpPane').off('click.reg').on('click.reg', '[data-reg]', (e) => this.regAct(e.currentTarget));

        this.paintReg();
    }

    // Arriba: el QR de la sucursal, desde cuándo y sus botones (el cartel, el enlace y uno nuevo).
    regQr(data) {
        const s    = data.signup;
        const acts = [];

        if (s.url) {
            acts.push(this.tileButton('printer', this.reg.tone === 'discreet' ? 'Cartel de mesa' : 'Cartel', () => this.printPoster()));
            acts.push(this.tileButton('copy', 'Copiar enlace', () => this.copySignupLink()));
            acts.push({ type: 'a', class: 'loy-act', href: s.url, target: '_blank', rel: 'noopener', html: '<i data-lucide="external-link" class="w-4 h-4" aria-hidden="true"></i><span class="loy-act-text">Abrir</span>' });
        }

        if (data.can_edit && s.url) acts.push(this.tileButton('refresh-cw', 'Nuevo enlace', () => this.renewSignupLink()));

        // «Mis beneficios»: la página donde el cliente consulta con su número (la del QR ya la enlaza).
        if (s.benefits) acts.push({ type: 'a', class: 'loy-act', href: s.benefits, target: '_blank', rel: 'noopener', html: '<i data-lucide="gift" class="w-4 h-4" aria-hidden="true"></i><span class="loy-act-text">Mis beneficios</span>' });

        return $('<div>', { class: 'loy-reg-qr' }).append(
            s.url
                ? $('<figure>', { class: 'loy-entry-qr', role: 'img', 'aria-label': 'QR del registro de la sucursal', html: this.qrSvg(s.url) })
                : $('<span>', { class: 'loy-entry-qr is-empty', 'aria-hidden': 'true', html: '<i data-lucide="qr-code" class="w-7 h-7"></i>' }),
            $('<div>', { class: 'loy-reg-qr-tx' }).append(
                $('<b>').text(`El QR de ${s.branch}`),
                $('<small>').text(s.url ? `Lo escanean con la cámara del celular${s.since ? ` · desde el ${s.since}` : ''}. El cartel lo imprime con el tono que elijas abajo.` : 'Aún no hay QR en esta sucursal. Pide a quien administra las tarjetas que lo cree desde aquí.'),
                $('<div>', { class: 'loy-prog-acts' }).append(acts.map((a) => this.jq(a)))
            )
        );
    }

    // Un clic en el apartado: encender, elegir tarjeta, tono o qué pide. Sin permiso de cambiar, nada.
    regAct(el) {
        const r   = this.reg;
        const act = el.dataset.reg;

        if (!r || !this.program || !this.program.can_edit) return;

        if (act === 'company') return this.formCompanyCard();

        if (act === 'on')   r.on = !r.on;
        if (act === 'card') r.card = Number(el.dataset.id) === Number(this.program.signup.type_id) ? 0 : Number(el.dataset.id);
        if (act === 'ask')  r.ask[el.dataset.k] = Number(el.dataset.v);

        // Al cambiar el tono, lo de siempre de cada uno: Cercano pide nombre y WhatsApp; Discreto, solo WhatsApp opcional. Se ajusta abajo.
        if (act === 'tone' && r.tone !== el.dataset.v) {
            r.tone = el.dataset.v === 'discreet' ? 'discreet' : 'full';
            r.ask  = r.tone === 'discreet' ? { name: 0, phone: 1, bday: 0 } : { name: 2, phone: 2, bday: 1 };
        }

        r.dirty = true;

        this.paintReg();
    }

    // La tarjeta que da hoy lo elegido: la propia o la de la empresa (null si ninguna está activa).
    regCard() {
        const s  = this.program.signup;
        const id = this.reg.card || Number(s.type_id);

        return this.program.types.find((t) => Number(t.id) === id) || null;
    }

    /*  Repinta lo que depende de lo elegido: el interruptor, las tarjetas, los
        dos tonos, los datos con su frase, el aviso de «sin guardar» y el teléfono. */
    paintReg() {
        const data  = this.program;
        const s     = data.signup;
        const r     = this.reg;
        const edit  = data.can_edit;
        const card  = this.regCard();
        const comp  = data.types.find((t) => Number(t.id) === Number(s.type_id)) || null;
        const brand = s.company || s.branch;

        // El interruptor: vale para toda la empresa.
        $('#lpRegLive').attr('class', 'loy-reg-live' + (r.on ? '' : ' is-off')).empty().append(
            $('<button>', { type: 'button', role: 'switch', class: 'loy-switch' + (r.on ? ' is-on' : ''), 'aria-checked': String(r.on), 'aria-label': 'El QR da tarjetas', disabled: !edit, 'data-reg': 'on' }),
            $('<span>').append(
                $('<b>').text(r.on ? 'El QR da tarjetas' : 'El QR está en pausa'),
                $('<small>').text(r.on ? 'Apagado, quien lo escanee verá «Pide tu tarjeta en caja». Vale para todas las sucursales.' : 'Quien lo escanee verá «Pide tu tarjeta en caja». Vale para todas las sucursales.')
            ),
            !r.dirty && s.note ? $('<p>', { class: 'loy-prog-note' }).text(s.note) : null
        );

        // 1. Las tarjetas dibujadas; la de la empresa con su etiqueta.
        const hint = !comp ? 'La empresa no tiene tarjeta de bienvenida activa: las sucursales sin tarjeta propia no dan nada con su QR.'
                   : r.card && r.card !== Number(comp.id) ? `Las demás sucursales siguen dando ${comp.valor}, la de la empresa.`
                   : `Es la de la empresa: las sucursales sin tarjeta propia también la dan.`;

        $('#lpRegCards').empty().append(
            $('<div>', { class: 'loy-reg-cards' }).append(data.types.map((t) => $('<button>', {
                type:           'button',
                class:          'loy-reg-card' + (card && Number(card.id) === Number(t.id) ? ' is-on' : ''),
                'aria-pressed': String(Boolean(card && Number(card.id) === Number(t.id))),
                disabled:       !edit,
                'data-reg':     'card',
                'data-id':      t.id
            }).append(
                this.regMini(t, brand),
                $('<strong>').text(t.valor),
                $('<small>').text(t.benefit),
                comp && Number(comp.id) === Number(t.id) ? $('<span>', { class: 'loy-reg-tag' }).text('La de la empresa') : null
            ))),
            $('<p>', { class: 'loy-reg-hint' }).append(
                document.createTextNode(hint + ' '),
                edit ? $('<button>', { type: 'button', class: 'loy-reg-link', 'data-reg': 'company' }).text(comp ? 'Cambiar la de la empresa' : 'Elegir la de la empresa') : null
            )
        );

        // 2. El tono.
        $('#lpRegTones').empty().append([
            ['full', 'smile', 'Cercano', 'De tú, con su beneficio en grande. Cartel tamaño carta con los pasos.', 'Para pastelería, restaurante, café'],
            ['discreet', 'gem', 'Discreto', 'De usted, sobrio, sin anunciar beneficios. Cartel de mesa de 10 × 15 cm.', 'Para hotel']
        ].map(([id, icon, name, text, use]) => $('<button>', {
            type:           'button',
            class:          'loy-reg-tone' + (r.tone === id ? ' is-on' : ''),
            'aria-pressed': String(r.tone === id),
            disabled:       !edit,
            'data-reg':     'tone',
            'data-v':       id,
            html:           `<span class="loy-reg-tone-ic" aria-hidden="true"><i data-lucide="${icon}" class="w-5 h-5"></i></span>`
        }).append($('<span>').append($('<b>').text(name), $('<small>').text(text), $('<em>').text(use)))));

        // 3. Los datos: botones a la vista y una frase con lo que pasa.
        const labels = ['No pedir', 'Opcional', 'Obligatorio'];
        const rows   = [['name', 'Nombre', 'Sin él queda como «Cliente 4821 7730»', 3], ['phone', 'WhatsApp', 'Para mandarle su tarjeta y avisos', 3], ['bday', 'Cumpleaños', 'Para felicitarlo en su día', 2]];
        const need   = [];
        const may    = [];

        [['name', 'su nombre'], ['phone', 'su WhatsApp'], ['bday', 'su cumpleaños']].forEach(([k, l]) => {
            if (r.ask[k] === 2) need.push(l);
            if (r.ask[k] === 1) may.push(l);
        });

        const list = (a) => (a.length > 1 ? `${a.slice(0, -1).join(', ')} y ${a[a.length - 1]}` : a[0]);
        const says = `${need.length ? `Le pedimos ${list(need)}` : 'No le pedimos nada obligatorio'}${may.length ? `; ${list(may)} si quiere.` : '.'}${r.ask.phone === 0 ? ' Sin WhatsApp, guarda su tarjeta en el celular.' : ''}`;

        $('#lpRegAsks').empty().append(
            $('<div>', { class: 'loy-reg-asks' }).append(rows.map(([k, name, help, n]) => $('<div>', { class: 'loy-reg-ask' }).append(
                $('<span>').append($('<b>').text(name), $('<small>').text(help)),
                $('<span>', { class: 'loy-reg-seg', role: 'radiogroup', 'aria-label': name }).append(labels.slice(0, n).map((label, v) => $('<button>', {
                    type:           'button',
                    role:           'radio',
                    class:          r.ask[k] === v ? 'is-on' : '',
                    'aria-checked': String(r.ask[k] === v),
                    disabled:       !edit,
                    'data-reg':     'ask',
                    'data-k':       k,
                    'data-v':       v
                }).text(label)))
            ))),
            $('<p>', { class: 'loy-reg-says' }).text(says)
        );

        $('#lpRegDirty').text(r.dirty ? 'Tienes cambios sin guardar.' : 'Al guardar, el QR impreso sigue sirviendo.');
        $('#lpRegSave').prop('disabled', !r.dirty);

        this.paintRegPhone(card, brand, need.length > 0);

        if (window.lucide) lucide.createIcons();
    }

    // Una tarjeta en chico: formal (la marca y el número) o con su cifra grande.
    regMini(t, brand) {
        const ink = this.inkOf(t.color) === 'dark' ? '#0F172A' : '#FFFFFF';

        return t.face === 'formal'
            ? $('<span>', { class: 'loy-reg-mini is-formal', style: `--c:${t.color};--k:${ink}`, 'aria-hidden': 'true' }).append($('<em>').text(brand), $('<span>').append($('<small>').text('Miembro'), $('<b>').text('•••• ••••')))
            : $('<span>', { class: 'loy-reg-mini', style: `--c:${t.color};--k:${ink}`, 'aria-hidden': 'true' }).append($('<em>').text(t.valor), $('<b>').text(t.big || ''));
    }

    /*  El teléfono: la página de registro con lo elegido (la de registro.php
        en chico): la tienda, la tarjeta, el título con el tono, los campos que
        pide (con «opcional» donde va) y el botón. Apagado: «Pide tu tarjeta». */
    paintRegPhone(card, brand, needs) {
        const r   = this.reg;
        const tu  = r.tone === 'full';
        const scr = $('<div>', { class: 'loy-rp-scr' });
        const fld = (label, optional) => $('<div>', { class: 'loy-rp-fld' }).append($('<span>').text(label).append(optional ? $('<small>').text(' (opcional)') : null), $('<i>'));

        scr.append($('<div>', { class: 'loy-rp-store' }).append(
            $('<span>').text((brand || '?').charAt(0).toUpperCase()),
            $('<div>').append($('<b>').text(brand), $('<small>').text(tu ? 'Tu tarjeta de cliente' : 'Tarjeta de cliente'))
        ));

        if (!r.on || !card) {
            scr.append($('<div>', { class: 'loy-rp-off' }).append(
                $('<b>').text(tu ? 'Pide tu tarjeta en caja' : 'Solicite su tarjeta al personal'),
                $('<span>').text(!card ? 'No hay tarjeta activa que dar.' : 'El registro está en pausa.')
            ));
        } else {
            const ink  = this.inkOf(card.color) === 'dark' ? '#0F172A' : '#FFFFFF';
            const face = card.face === 'formal'
                ? $('<div>', { class: 'loy-rp-card is-formal', style: `--c:${card.color};--k:${ink}` }).append($('<em>').text(brand), $('<span>').append($('<small>').text('Miembro'), $('<b>').text('•••• ••••')))
                : $('<div>', { class: 'loy-rp-card', style: `--c:${card.color};--k:${ink}` }).append($('<em>').text(card.valor), $('<span>').append($('<small>').text(tu ? 'Gratis' : 'Miembro'), $('<b>').text(tu ? 'Es tuya en un minuto' : card.big || '')));

            const box = $('<div>', { class: 'loy-rp-box' }).append(
                $('<h4>').text(tu ? 'Regístrate y recibe tu tarjeta' : 'Obtenga su tarjeta'),
                tu && card.benefit ? $('<p>', { class: 'loy-rp-lead' }).text(card.benefit) : null,
                $('<p>', { class: 'loy-rp-note' }).text(tu ? 'La abres en tu teléfono y la enseñas al pagar.' : `${needs ? '' : 'No le pedimos datos personales. '}Guárdela en su celular y preséntela al pagar.`)
            );

            if (r.ask.name)  box.append(fld(tu ? 'Tu nombre' : '¿Cómo le llamamos?', r.ask.name === 1));
            if (r.ask.phone) box.append(fld(tu ? 'Tu WhatsApp' : 'WhatsApp', r.ask.phone === 1));
            if (r.ask.bday)  box.append(fld(tu ? 'Tu cumpleaños' : 'Cumpleaños', true));
            if (r.ask.phone) box.append($('<div>', { class: 'loy-rp-agree' }).append($('<i>'), $('<span>').text(tu ? `Acepto que ${brand} me escriba por WhatsApp.` : `Acepto que ${brand} me escriba sobre mi tarjeta.`)));

            box.append($('<div>', { class: 'loy-rp-go', style: `--c:${card.color};--k:${ink}` }).text(tu ? 'Quiero mi tarjeta' : 'Obtener mi tarjeta'));

            scr.append(face, box);
        }

        $('#lpRegPhone').empty().append($('<div>', { class: 'loy-rp-frame' }).append(scr));
    }

    /*  «Este mes»: 4 cifras que suben al entrar (data-count; countUp). Salen de
        getProgram: los mensajes enviados, los registros, los que volvieron con
        «Te extrañamos» y los que subieron de nivel. */
    renderStats(data, still) {
        const sent  = (data.messages || []).reduce((sum, m) => sum + (Number(m.sent) || 0), 0);
        const wa    = data.whatsapp || {};
        const tiles = [
            ['send', 'Mensajes enviados', sent, wa.simulated ? 'Simulados: sin token de Meta' : 'Por el WhatsApp de la tienda'],
            ['user-round-plus', 'Registros', Number(data.signup.month) || 0, 'Con el QR del mostrador'],
            ['heart-handshake', 'Volvieron', Number((data.winback || {}).back) || 0, 'Después de «Te extrañamos»'],
            ['trophy', 'Subieron de nivel', Number((data.levels || {}).up) || 0, `${Number((data.levels || {}).down) || 0} bajaron`]
        ];

        $('#lpStats').empty().append(
            this.boxHead('chart-no-axes-column', 'Este mes', null),
            $('<div>', { class: 'loy-kpis' }).append(tiles.map(([icon, label, value, hint]) => $('<div>', { class: 'loy-kpi' }).append(
                $('<span>', { class: 'loy-kpi-l', html: `<i data-lucide="${icon}" class="w-3.5 h-3.5" aria-hidden="true"></i>` }).append(document.createTextNode(label)),
                $('<b>', { class: 'loy-kpi-v', 'data-count': value }).text(still ? value.toLocaleString('es-MX') : '0'),
                $('<small>').text(hint)
            )))
        );

        if (!still) this.countUp($('#lpStats [data-count]'));
    }

    /*  Las cifras suben de 0 a su valor (1.1 s, frenando al final), una tras
        otra. data-count: el valor; data-pre: lo de antes («$»); data-dec: los
        decimales. Con «reducir movimiento», salen ya puestas. */
    countUp(els) {
        const reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

        els.each((i, el) => {
            const to   = Number(el.dataset.count) || 0;
            const dec  = Number(el.dataset.dec) || 0;
            const pre  = el.dataset.pre || '';
            const show = (n) => pre + n.toLocaleString('es-MX', { minimumFractionDigits: dec, maximumFractionDigits: dec });

            if (reduce || to === 0) return void (el.textContent = show(to));

            let t0 = 0;

            setTimeout(() => requestAnimationFrame(function tick(t) {
                if (!t0) t0 = t;

                const k = Math.min(1, (t - t0) / 1100);
                const n = to * (1 - Math.pow(1 - k, 3));

                el.textContent = show(dec ? n : Math.round(n));

                if (k < 1) requestAnimationFrame(tick);
            }), 250 + i * 90);
        });
    }

    // Un botón de tileButton (objeto de createLayout) hecho elemento, para armar con jQuery.
    jq(o) {
        const { type, ...attrs } = o;

        return $(`<${type}>`, attrs);
    }

    /*  El color de cada mensaje (gradiente de su cuadro), como los iconos del
        panel de Rewardix. */
    messageTone(key) {
        return {
            tarjeta: 'linear-gradient(135deg,#52489C,#8373C5)',
            premio:  'linear-gradient(135deg,#F472B6,#FB923C)',
            cumple:  'linear-gradient(135deg,#FACC15,#F59E0B)',
            regreso: 'linear-gradient(135deg,#0EA5E9,#6366F1)',
            nivel:   'linear-gradient(135deg,#A78BFA,#6D28D9)'
        }[key] || '';
    }

    /*  «Mensajes que salen solos»: un renglón por mensaje con su interruptor (o
        «Siempre»). Detrás de los renglones corre una marca (loy-msg-ind) que se
        desliza al elegido. this.programPick guarda el elegido entre repintadas. */
    renderMessages(data) {
        const list = data.messages || [];
        const wa   = data.whatsapp || {};
        const chip = !wa.ready ? ['Sin WhatsApp', 'is-warn'] : (wa.simulated ? ['Simulado', 'is-warn'] : ['WhatsApp activo', 'is-ok is-live']);

        if (!list.some((m) => m.key === this.programPick)) this.programPick = list.some((m) => m.key === 'cumple') ? 'cumple' : (list[0] ? list[0].key : '');

        $('#lpMsgs').empty().append(
            this.boxHead('message-circle', 'Mensajes que salen solos', chip),
            $('<div>', { id: 'lpMsgList', class: 'loy-msgs', role: 'list' }).append(
                $('<span>', { class: 'loy-msg-ind', 'aria-hidden': 'true' }),
                list.map((m) => this.messageRow(m, data))
            ),
            !wa.ready ? $('<p>', { class: 'loy-prog-note' }).text('La empresa no tiene número de WhatsApp: hoy no sale ninguno. Se da de alta en Ventas › WhatsApp.') : null
        );

        this.pickMessage(this.programPick, true);

        // Si cambia el ancho, los renglones cambian de alto: la marca se vuelve a acomodar en el elegido.
        $(window).off('resize.loyMsg').on('resize.loyMsg', () => {
            const row = $(`#lpMsgList .loy-msg[data-key="${this.programPick}"]`)[0];

            if (!row) return;

            $('#lpMsgList .loy-msg-ind').addClass('is-now').css({ transform: `translateY(${row.offsetTop}px)`, height: `${row.offsetHeight}px` });
            requestAnimationFrame(() => $('#lpMsgList .loy-msg-ind').removeClass('is-now'));
        });
    }

    messageRow(m, data) {
        const picked = m.key === this.programPick;
        const pick   = $('<button>', {
            type:           'button',
            class:          'loy-msg-pick',
            'aria-pressed': String(picked),
            html:           `<span class="loy-msg-icon" aria-hidden="true" style="--g:${this.messageTone(m.key)}"><i data-lucide="${m.icon}" class="w-4 h-4"></i></span>`,
            click:          () => this.pickMessage(m.key)
        }).append(
            $('<span>', { class: 'loy-msg-main' }).append($('<b>').text(m.title), $('<span>').text(m.when)),
            $('<span>', { class: 'loy-msg-count' }).text(m.on || m.sent > 0 ? m.sentText : 'Apagado')
        );

        const state = m.toggle
            ? $('<button>', {
                type:           'button',
                role:           'switch',
                class:          'loy-switch' + (m.on ? ' is-on' : ''),
                'aria-checked': String(m.on),
                'aria-label':   `${m.title}: ${m.on ? 'encendido' : 'apagado'}`,
                disabled:       !data.can_edit,
                click:          () => this.toggleMessage(m)
            })
            : $('<span>', { class: 'loy-msg-always' }).text('Siempre');

        return $('<div>', { class: 'loy-msg' + (picked ? ' is-on' : '') + (m.on ? '' : ' is-off'), 'data-key': m.key, role: 'listitem' }).append(pick, state);
    }

    /*  Elegir un renglón: la marca se desliza hasta él, el teléfono escribe el
        mensaje nuevo y el detalle cambia. first: el pintado inicial (la marca
        llega sin deslizarse). */
    pickMessage(key, first = false) {
        const data = this.program;
        const list = $('#lpMsgList');
        const row  = list.find(`.loy-msg[data-key="${key}"]`);
        const ind  = list.find('.loy-msg-ind');

        this.programPick = key;

        list.find('.loy-msg').each((i, el) => {
            const on = el.dataset.key === key;

            $(el).toggleClass('is-on', on).find('.loy-msg-pick').attr('aria-pressed', String(on));
        });

        if (row.length) {
            ind.toggleClass('is-now', first).css({ transform: `translateY(${row[0].offsetTop}px)`, height: `${row[0].offsetHeight}px` });
            if (first) requestAnimationFrame(() => ind.removeClass('is-now'));
        }

        this.renderPhone(data, first);
        this.renderDetail(data);

        if (window.lucide) lucide.createIcons();
    }

    /*  «Así le llega»: un teléfono de verdad (marco con botones, muesca, barra de
        estado) con el chat de WhatsApp de la tienda. Primero «escribe» (tres
        puntos) y luego entra la burbuja con el texto de la plantilla. phoneSeq
        evita que una burbuja vieja llegue después de cambiar de mensaje. */
    renderPhone(data, first) {
        const m = (data.messages || []).find((x) => x.key === this.programPick);

        if (!m) return $('#lpPhone').empty();

        const business = (data.signup && data.signup.company) || (dataInit.scope || {}).company || 'Tu negocio';
        const ico      = (name, cls = 'w-4 h-4') => `<i data-lucide="${name}" class="${cls}" aria-hidden="true"></i>`;
        const reduce   = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        const seq      = (this.phoneSeq = (this.phoneSeq || 0) + 1);
        const bubble   = () => $('<div>', { class: 'loy-wa-bub', html: this.waHtml(m.text) }).append($('<time>').text('10:00'));
        const chat     = $('<div>', { class: 'loy-wa-chat' }).append($('<span>', { class: 'loy-wa-day' }).text('HOY'));

        if (reduce) chat.append(bubble());
        else chat.append('<div class="loy-wa-typing" aria-hidden="true"><i></i><i></i><i></i></div>');

        const phone = $('<div>', { class: 'loy-phone', role: 'img', 'aria-label': `Vista previa en el teléfono del cliente: ${m.title}` }).append(
            $('<div>', { class: 'loy-phone-bezel' }).append(
                $('<div>', { class: 'loy-phone-screen' }).append(
                    '<span class="loy-phone-notch" aria-hidden="true"></span>',
                    $('<div>', { class: 'loy-wa-head' }).append(
                        $('<div>', { class: 'loy-phone-sb', 'aria-hidden': 'true', html: `<span>10:00</span><span>${ico('signal', 'w-3.5 h-3.5')}${ico('wifi', 'w-3.5 h-3.5')}${ico('battery-full', 'w-4 h-4')}</span>` }),
                        $('<div>', { class: 'loy-wa-bar' }).append(
                            ico('arrow-left'),
                            $('<span>', { class: 'loy-wa-av' }).text(business.charAt(0).toUpperCase()),
                            $('<span>', { class: 'loy-wa-who' }).append($('<b>').text(business), $('<small>').text('Cuenta de empresa')),
                            `<span class="loy-wa-tools">${ico('video')}${ico('phone')}${ico('ellipsis-vertical')}</span>`
                        )
                    ),
                    chat,
                    $('<div>', { class: 'loy-wa-input', 'aria-hidden': 'true', html: `<span class="loy-wa-field">${ico('smile')}<em>Mensaje</em>${ico('paperclip')}${ico('camera')}</span><span class="loy-wa-mic">${ico('mic')}</span>` }),
                    '<span class="loy-phone-home" aria-hidden="true"></span>'
                )
            )
        );

        $('#lpPhone').empty().append(
            this.boxHead('smartphone', 'Así le llega', ['Ejemplo', '']),
            phone,
            $('<p>', { class: 'loy-wa-cap' }).text('Con datos de ejemplo: a cada cliente le llega con los suyos.')
        );

        if (reduce) return;

        setTimeout(() => {
            if (seq !== this.phoneSeq) return;

            chat.find('.loy-wa-typing').remove();
            chat.append(bubble());
        }, first ? 900 : 650);
    }

    // El detalle del mensaje elegido: qué hace, sus cifras, la nota si algo falta y sus botones. Entra con un fundido.
    renderDetail(data) {
        const m = (data.messages || []).find((x) => x.key === this.programPick);

        if (!m) return $('#lpDetail').empty();

        const d    = this.messageDetail(m, data);
        const chip = m.toggle ? (m.on ? ['Encendido', 'is-ok'] : ['Apagado', 'is-off']) : ['Siempre', ''];

        $('#lpDetail').empty().append(
            this.boxHead(m.icon, m.title, chip, this.messageTone(m.key)),
            $('<div>', { class: 'loy-detail-swap' }).append(
                $('<p>', { class: 'loy-msg-lead' }).text(d.lead),
                $('<div>', { class: 'loy-msg-facts' }).append(d.facts.map(([icon, label, text]) => $('<div>', { class: 'loy-prog-fact' }).append(
                    $('<span>', { class: 'loy-prog-fact-label', html: `<i data-lucide="${icon}" class="w-4 h-4" aria-hidden="true"></i>` }).append(document.createTextNode(label)),
                    $('<span>', { class: 'loy-prog-fact-text' }).text(text)
                ))),
                d.note ? $('<p>', { class: 'loy-prog-note' }).text(d.note) : null,
                d.acts.length ? $('<div>', { class: 'loy-prog-acts' }).append(d.acts.map((a) => this.jq(a))) : null
            )
        );
    }

    /*  El texto de una plantilla en la burbuja: *negritas* de WhatsApp, un
        párrafo por cada línea en blanco y el enlace de ejemplo en azul. Todo se
        escapa antes: la plantilla lleva datos del negocio. */
    waHtml(text) {
        return String(text || '').split(/\n{2,}/).map((p) => `<p>${esc(p)
            .replace(/\*([^*\n]+)\*/g, '<b>$1</b>')
            .replace(/…\/tarjeta\.php\?t=…/g, '<span class="loy-wa-link">…/tarjeta.php?t=…</span>')
            .replace(/\n/g, '<br>')}</p>`).join('');
    }

    /*  Qué hace cada mensaje, sus cifras [ícono, etiqueta, texto], la nota y los
        botones. Los de cumpleaños, te extrañamos y niveles son los de siempre. */
    messageDetail(m, data) {
        const wa = data.whatsapp || {};
        const s  = data.signup;
        const no = !wa.ready ? 'La empresa no tiene número de WhatsApp: se da de alta en Ventas › WhatsApp.' : '';

        if (m.key === 'tarjeta') {
            return {
                lead:  'Le llega su tarjeta digital con el enlace para abrirla: al registrarse con el QR o cuando se la mandas desde una tarjeta (Tarjeta digital).',
                facts: [
                    ['credit-card', 'Tarjeta de bienvenida', s.type ? `${s.type} · ${s.benefit}` : 'Sin elegir'],
                    ['send', 'Este mes', m.sentText]
                ],
                note:  no,
                acts:  [this.tileButton('qr-code', 'Ir a Registro con QR', () => this.pickProgramTab('registro'))]
            };
        }

        if (m.key === 'premio') {
            return {
                lead:  'Al cobrar la venta que le completa los sellos, le avisamos que su premio ya está listo. Lo canjea en Vender cuando quiera.',
                facts: [
                    ['stamp', 'Para', 'Tarjetas de sellos'],
                    ['send', 'Este mes', m.sentText]
                ],
                note:  no,
                acts:  []
            };
        }

        if (m.key === 'cumple')  return this.birthdayDetail(data, m);
        if (m.key === 'regreso') return this.winbackDetail(data, m);

        return this.levelsDetail(data, m);
    }

    /*  Encender o apagar un mensaje con su interruptor. Se guardan los demás
        ajustes como están. Encender pregunta antes: desde ahí sale solo. */
    async toggleMessage(m) {
        const data = this.program;

        if (!data || !data.can_edit || this.saving) return;

        const on   = !m.on;
        const warn = {
            birthday: `Desde hoy, en su cumpleaños le llega la felicitación y su regalo (${(data.birthday || {}).giftText || 'solo la felicitación'}). Solo a quien aceptó mensajes.`,
            winback:  `Le escribimos a quien lleve ${(data.winback || {}).days || 30} días sin comprar, con tope por día. Solo a quien aceptó mensajes.`,
            levels:   'Las tarjetas suben solas al cobrar y, en la revisión de cada mes, también bajan. Al cambiar le llega un WhatsApp.'
        }[m.toggle];

        if (on) {
            const ask = await alert({ icon: 'question', title: `¿Encender «${m.title}»?`, text: warn, btn1: true, btn1Text: 'Encender', btn2: true, btn2Text: 'Cancelar' });

            if (!ask || !ask.isConfirmed || this.saving) return;
        }

        const b       = data.birthday || {};
        const w       = data.winback || {};
        const payload = {
            birthday: { opc: 'saveBirthday', birthday_enabled: on ? 1 : 0, birthday_stamps: b.stamps || 0, birthday_points: b.points || 0 },
            winback:  { opc: 'saveWinback', winback_enabled: on ? 1 : 0, winback_days: w.days, winback_daily_cap: w.cap },
            levels:   { opc: 'saveLevels', levels_enabled: on ? 1 : 0 }
        }[m.toggle];

        if (!payload) return;

        this.saving = true;

        const res = await useFetch({ url: this._link, data: payload });

        this.saving = false;

        if (!res || res.status != 200) return this.fail(res, `No se ${on ? 'encendió' : 'apagó'} ${m.title}`);

        this.program = res;
        this.renderProgram(res);

        alert({ icon: 'success', title: res.message, timer: 1800 });
    }

    // Una lista en ventana (cumpleaños, te extrañamos, niveles). El ojo de cada renglón abre la ficha con listCard().
    listModal(id, title, subtitle, icon, data, center, empty, extra = {}) {
        this.listOpen = this.csModal({
            id:         id,
            title:      title,
            subtitle:   subtitle,
            lucideIcon: icon,
            width:      'max-w-5xl',
            saveText:   false,
            cancelText: 'Cerrar',
            json:       [
                { id: `${id}Table`, tipo: 'html', class: 'w-full', html: '' },
                ...(data.moreText ? [{ id: `${id}More`, tipo: 'html', class: 'w-full', html: `<p class="loy-note">${esc(data.moreText)}</p>` }] : [])
            ],
            ...extra
        });

        this.createCoffeeTable3({
            parent:       `${id}Table`,
            id:           `tb${id}`,
            theme:        'light',
            data:         data.row.length ? { row: data.row } : { thead: [], row: [] },
            striped:      true,
            hover:        false,
            f_size:       13,
            center:       center,
            ...LOY_TABLE,
            emptyMessage: empty,
            emptyIcon:    'icon-users'
        });

        if (window.lucide) lucide.createIcons();
    }

    // El ojo de una lista: cierra la lista y abre la ficha (dos csModal a la vez se enciman).
    listCard(id) {
        if (this.listOpen) this.listOpen.close();

        this.listOpen = null;
        this.viewCard(id);
    }

    // -- Programa: te extrañamos --

    /*  «Te extrañamos»: a quien lleva los días sin comprar le llega un WhatsApp
        con su motivo para volver. Una vez cada esos días y con tope diario. Sale
        solo con la tarea de cada hora; «Mandar los de hoy» lo adelanta. */
    winbackDetail(data) {
        const w    = data.winback || {};
        const acts = [];

        if (data.can_edit) acts.push(this.tileButton('settings-2', 'Configurar', () => this.formWinback()));
        if (data.can_edit && w.canSend) acts.push(this.tileButton('send', `Mandar los de hoy (${w.due})`, () => this.sendWinbacks()));

        acts.push(this.tileButton('list', 'Ver la lista', () => this.lsWinbacks()));

        return {
            lead:  'Su motivo para volver: los sellos que lleva, lo que tiene en su monedero o el descuento de su tarjeta. Una vez cada esos días, con tope por día y solo a quien aceptó mensajes. Sale en el horario del WhatsApp de la tienda; el botón lo adelanta.',
            facts: [
                ['calendar-clock', 'Le escribimos a', w.daysText],
                ['users-round', 'Sin venir', w.awayText],
                ['send', 'Hoy', `${w.dueText} · ${w.capText}`],
                ['undo-2', 'Este mes', w.monthText]
            ],
            note:  w.note,
            acts:  acts
        };
    }

    formWinback() {
        const w     = this.program && this.program.winback;
        const scope = dataInit.scope || {};

        if (!w || this.saving) return;

        this.csModal({
            id:         'modalLoyWinback',
            title:      'Te extrañamos',
            subtitle:   scope.company ? `${scope.company} · todas las sucursales` : 'Todas las sucursales',
            lucideIcon: 'heart-handshake',
            width:      'max-w-lg',
            saveText:   'Guardar',
            cancelText: 'Cancelar',
            json: [
                { id: 'lw_enabled', lbl: 'Escribir a quien lleva tiempo sin venir', tipo: 'switch', value: w.enabled ? 1 : 0, help: 'Solo a quien aceptó mensajes de la tienda.', class: 'w-full' },
                { id: 'lw_days', lbl: 'Días sin comprar', tipo: 'number', min: 7, max: 365, step: '1', value: w.days, help: 'De 7 a 365. Tampoco se le repite antes de esos días.', class: 'w-full sm:w-1/2' },
                { id: 'lw_cap', lbl: 'Tope de mensajes por día', tipo: 'number', min: 1, max: 1000, step: '1', value: w.cap, help: 'Cuida tu número: Meta limita los mensajes nuevos.', class: 'w-full sm:w-1/2' }
            ],
            onSave: (values, close) => this.saveWinback(close)
        });
    }

    async saveWinback(close) {
        if (this.saving) return;

        const days = String($('#lw_days').val() || '').trim();
        const cap  = String($('#lw_cap').val() || '').trim();

        if (!/^\d{1,3}$/.test(days) || Number(days) < 7 || Number(days) > 365) return this.warn('Los días sin comprar van de 7 a 365.');
        if (!/^\d{1,4}$/.test(cap) || Number(cap) < 1 || Number(cap) > 1000)   return this.warn('El tope por día va de 1 a 1,000 mensajes.');

        await this.saveProgramPart('modalLoyWinback', { opc: 'saveWinback', winback_enabled: $('#lw_enabled').is(':checked') ? 1 : 0, winback_days: days, winback_daily_cap: cap }, close, 'No se guardó Te extrañamos');
    }

    // Guarda una parte del programa desde su ventana y repinta la pestaña con lo que devuelve el ctrl.
    async saveProgramPart(modalId, payload, close, failTitle) {
        this.saving = true;

        const button = $(`#${modalId} .cs-modal-save`).prop('disabled', true);
        const res    = await useFetch({ url: this._link, data: payload });

        this.saving = false;
        button.prop('disabled', false);

        if (!res || res.status != 200) return this.fail(res, failTitle);

        close();

        this.program = res;
        this.renderProgram(res);

        alert({ icon: 'success', title: res.message, timer: 1800 });
    }

    async sendWinbacks() {
        const w = this.program && this.program.winback;

        if (!w || this.saving) return;

        const ask = await alert({
            icon:     'question',
            title:    `¿Mandar «te extrañamos» a ${w.due === 1 ? '1 cliente' : `${w.due} clientes`}?`,
            text:     'A cada uno con su motivo para volver. No se le repite antes de ' + w.days + ' días.',
            btn1:     true,
            btn1Text: 'Mandar',
            btn2:     true,
            btn2Text: 'Cancelar'
        });

        if (!ask || !ask.isConfirmed || this.saving) return;

        await this.runProgram('sendWinbacks', 'No salieron los mensajes');
    }

    // Corre una acción del programa (mandar, felicitar, revisar) y avisa cómo salió.
    async runProgram(opc, failTitle) {
        this.saving = true;

        const res = await useFetch({ url: this._link, data: { opc: opc } });

        this.saving = false;

        if (!res || res.status != 200) return this.fail(res, failTitle);

        this.program = res;
        this.renderProgram(res);
        this.lsSummary();

        const c = res.counts || {};

        alert({ icon: (c.failed || 0) + (c.skip || 0) > 0 ? 'warning' : 'success', title: res.message, btn1: true, btn1Text: 'Entendido' });
    }

    async lsWinbacks() {
        const data = await useFetch({ url: this._link, data: { opc: 'lsWinbacks' } });

        if (!data || data.status != 200) return this.fail(data, 'No se pudo cargar la lista');

        this.listModal('modalLoyWinbacks', 'Te extrañamos', `${data.days} días o más sin comprar · clientes con tarjeta`, 'heart-handshake', data, [5, 6],
            'Todos tus clientes con tarjeta han comprado en estos días.');
    }

    // -- Programa: niveles --

    /*  «Niveles»: las escaleras (cada tipo con niveles tiene la suya), las
        tarjetas que hay en ellas y lo que se movió este mes. «Revisar niveles»
        enseña quién sube y quién baja antes de aplicarlo. */
    levelsDetail(data) {
        const l    = data.levels || {};
        const acts = [];

        if (data.can_edit) acts.push(this.tileButton('settings-2', 'Configurar', () => this.formLevels()));
        if (data.can_edit && l.canReview) acts.push(this.tileButton('refresh-ccw', 'Revisar niveles', () => this.lsLevelChanges()));

        // Los tipos (y sus escaleras) viven en Mis tarjetas: desde Programa se va a esa página.
        acts.push(this.tileButton('layers', 'Ver mis tarjetas', () => document.getElementById('lbTypes') ? this.focusBox('lbTypes') : (location.href = 'tarjetas.php')));

        return {
            lead:  'Cada tarjeta puede tener su propia escalera: niveles con nombre, color y lo que piden para llegar (compras, visitas o lo que gasta; descuento, puntos o un regalo al llegar). La tarjeta nunca cambia de tipo: sube de nivel sola al cobrar; en la revisión de cada mes solo baja si se cancelaron compras o cambiaste la escalera.',
            facts: [
                ['trophy', 'Escaleras', l.ladderText],
                ['credit-card', 'Tarjetas en niveles', l.cardsText],
                ['arrow-up-down', 'Este mes', l.monthText],
                ['calendar-check', 'Última revisión', l.reviewText]
            ],
            note:  l.note,
            acts:  acts
        };
    }

    formLevels() {
        const l     = this.program && this.program.levels;
        const scope = dataInit.scope || {};

        if (!l || this.saving) return;

        this.csModal({
            id:         'modalLoyLevels',
            title:      'Niveles',
            subtitle:   scope.company ? `${scope.company} · todas las sucursales` : 'Todas las sucursales',
            lucideIcon: 'trophy',
            width:      'max-w-lg',
            saveText:   'Guardar',
            cancelText: 'Cancelar',
            json: [
                { id: 'lv_enabled', lbl: 'Subir y bajar las tarjetas de nivel', tipo: 'switch', value: l.enabled ? 1 : 0, help: 'Apagado, ninguna tarjeta cambia de nivel con sus compras.', class: 'w-full' },
                { id: 'lv_note', tipo: 'html', class: 'w-full', html: '<p class="loy-note">Las escaleras se arman en Lealtad › Mis tarjetas: «Nueva tarjeta» y elige «Niveles» (o el lápiz de un tipo, «Editar tipo»). Cada nivel lleva su nombre, su color y las compras para llegar; el primero empieza al darse de alta.</p>' }
            ],
            onSave: (values, close) => this.saveProgramPart('modalLoyLevels', { opc: 'saveLevels', levels_enabled: $('#lv_enabled').is(':checked') ? 1 : 0 }, close, 'No se guardó Niveles')
        });
    }

    // Antes de aplicar: quién sube y quién baja, con sus compras. «Aplicar» lo hace.
    async lsLevelChanges() {
        const data = await useFetch({ url: this._link, data: { opc: 'lsLevelChanges' } });

        if (!data || data.status != 200) return this.fail(data, 'No se pudieron revisar los niveles');

        const down = data.count - data.up;

        this.listModal('modalLoyLevelPlan', 'Revisar niveles', data.count ? `${data.up} suben · ${down} bajan · por lo que pide cada tarjeta` : 'Por lo que pide cada tarjeta: compras, visitas o lo que gasta', 'trophy', data, [2, 5],
            'Todas las tarjetas ya están en su nivel.',
            data.count ? { saveText: `Aplicar ${data.count === 1 ? 'el cambio' : `los ${data.count} cambios`}`, info: 'Al cambiar le llega un WhatsApp a quien aceptó mensajes.', onSave: (values, close) => { close(); this.runProgram('applyLevels', 'No se aplicaron los niveles'); } } : {});
    }

    // -- Programa: cumpleaños --

    /*  «Cumpleaños»: el día de su cumpleaños, WhatsApp de felicitación y regalo
        (sellos o dinero al monedero), una vez al año y solo a quien aceptó
        mensajes. Sale solo con la tarea de cada hora (ctrl/cron-lealtad.php);
        «Felicitar a los de hoy» lo adelanta. */
    birthdayDetail(data) {
        const b    = data.birthday || {};
        const acts = [];

        if (data.can_edit) acts.push(this.tileButton('settings-2', 'Configurar', () => this.formBirthday()));
        if (data.can_edit && b.canSend) acts.push(this.tileButton('send', `Felicitar a los de hoy (${b.due})`, () => this.sendBirthdays()));

        acts.push(this.tileButton('list', 'Ver cumpleaños', () => this.lsBirthdays()));

        return {
            lead:  'Su regalo cae solo en su tarjeta: sellos si es de sellos, dinero al monedero si es de puntos; las de descuento solo reciben la felicitación. Una vez al año y solo a quien aceptó mensajes. Sale en el horario del WhatsApp de la tienda; el botón lo adelanta.',
            facts: [
                ['gift', 'Regalo', b.giftText],
                ['cake-slice', 'Hoy', b.todayText],
                ['calendar-days', 'Próximos', b.nextText],
                ['party-popper', 'Este año', b.yearText]
            ],
            note:  b.note,
            acts:  acts
        };
    }

    // Encender, y cuánto se regala: sellos (tarjetas de sellos) y $ al monedero (tarjetas de puntos).
    formBirthday() {
        const data = this.program;

        if (!data || !data.birthday || this.saving) return;

        const b     = data.birthday;
        const scope = dataInit.scope || {};

        this.csModal({
            id:         'modalLoyBirthday',
            title:      'Cumpleaños',
            subtitle:   scope.company ? `${scope.company} · todas las sucursales` : 'Todas las sucursales',
            lucideIcon: 'cake',
            width:      'max-w-lg',
            saveText:   'Guardar',
            cancelText: 'Cancelar',
            json: [
                { id: 'lb_enabled', lbl: 'Felicitar a los clientes en su cumpleaños', tipo: 'switch', value: b.enabled ? 1 : 0, help: 'Solo a quien aceptó mensajes de la tienda.', class: 'w-full' },
                { id: 'lb_stamps', lbl: 'Sellos de regalo', tipo: 'number', min: 0, max: 20, step: '1', ph: '0', value: b.stamps > 0 ? b.stamps : '', help: 'Tarjetas de sellos. 0 = solo la felicitación.', class: 'w-full sm:w-1/2' },
                { id: 'lb_points', lbl: 'Regalo al monedero ($)', tipo: 'number', min: 0, step: '0.01', ph: '0', value: b.points > 0 ? b.points : '', help: 'Tarjetas de puntos. 0 = solo la felicitación.', class: 'w-full sm:w-1/2' }
            ],
            onSave: (values, close) => this.saveBirthday(close)
        });
    }

    async saveBirthday(close) {
        if (this.saving) return;

        const stampsText = String($('#lb_stamps').val() || '').trim();
        const stamps     = stampsText === '' ? 0 : (/^\d{1,2}$/.test(stampsText) ? Number(stampsText) : null);
        const points     = this.amount($('#lb_points').val());

        if (stamps === null || stamps > 20)        return this.warn('Los sellos de regalo van de 0 a 20.');
        if (points === null || points > 10000)     return this.warn('El regalo al monedero va de $0 a $10,000.00.');

        await this.saveProgramPart('modalLoyBirthday', { opc: 'saveBirthday', birthday_enabled: $('#lb_enabled').is(':checked') ? 1 : 0, birthday_stamps: stamps, birthday_points: points }, close, 'No se guardó Cumpleaños');
    }

    // El regalo y el WhatsApp a quien le toca hoy. Primero se pregunta: el regalo no se deshace.
    async sendBirthdays() {
        const b = this.program && this.program.birthday;

        if (!b || this.saving) return;

        const ask = await alert({
            icon:     'question',
            title:    `¿Felicitar a ${b.due === 1 ? 'la persona' : `las ${b.due} personas`} que cumplen hoy?`,
            text:     `Le llega su WhatsApp y su regalo (${b.giftText}). No se repite este año.`,
            btn1:     true,
            btn1Text: 'Felicitar',
            btn2:     true,
            btn2Text: 'Cancelar'
        });

        if (!ask || !ask.isConfirmed || this.saving) return;

        await this.runProgram('sendBirthdays', 'No se felicitó');
    }

    // De 7 días atrás a 30 adelante: quién cumple, su regalo y cómo va.
    async lsBirthdays() {
        const data = await useFetch({ url: this._link, data: { opc: 'lsBirthdays' } });

        if (!data || data.status != 200) return this.fail(data, 'No se pudo cargar la lista');

        this.listModal('modalLoyBirthdays', 'Cumpleaños', 'De hace 7 días a los próximos 30 · clientes con tarjeta', 'cake', data, [5, 6],
            'Nadie con tarjeta cumple años en estos días. El cumpleaños se captura en la ficha de la tarjeta o en el registro.');
    }

    /*  «Cambiar la de la empresa»: la tarjeta de bienvenida que dan las
        sucursales sin tarjeta propia. Con cambios sin guardar en el apartado,
        primero se guardan esos (si no, se perderían al repintar). */
    formCompanyCard() {
        const data = this.program;

        if (!data || this.saving) return;
        if (this.reg && this.reg.dirty) return this.warn('Primero guarda los cambios de esta sucursal («Guardar cambios», abajo).');

        const s = data.signup;

        this.csModal({
            id:         'modalLoyCompanyCard',
            title:      'Tarjeta de la empresa',
            subtitle:   `${s.company} · todas las sucursales`,
            lucideIcon: 'building-2',
            width:      'max-w-md',
            saveText:   'Guardar',
            cancelText: 'Cancelar',
            json: [
                { id: 'lp_type', lbl: 'La dan las sucursales sin tarjeta propia', tipo: 'select', data: data.types, value: data.types.some((t) => Number(t.id) === Number(s.type_id)) ? s.type_id : '', help: 'Cada sucursal puede dar otra en su «Registro con QR».', class: 'w-full' }
            ],
            onSave: (values, close) => {
                if (!values.lp_type) return this.warn('Elige la tarjeta de la empresa.');

                this.saveSignup(Number(values.lp_type), close);
            }
        });
    }

    /*  Guarda el apartado: el interruptor y la tarjeta de la empresa (de toda
        la empresa) y lo de esta sucursal (tono, qué pide y su tarjeta).
        companyType: la nueva tarjeta de la empresa (formCompanyCard); sin él,
        se queda la que tenía. */
    async saveSignup(companyType = 0, close = null) {
        const data = this.program;
        const r    = this.reg;

        if (!data || !r || this.saving) return;

        const company = companyType || Number(data.signup.type_id) || 0;

        if (r.on && !company && !r.card) return this.warn('Elige la tarjeta que le damos.');

        this.saving = true;
        $('#lpRegSave, #modalLoyCompanyCard .cs-modal-save').prop('disabled', true);

        const res = await useFetch({
            url:  this._link,
            data: {
                opc:            'saveSignup',
                signup_enabled: r.on ? 1 : 0,
                signup_type_id: company || '',
                style:          r.tone,
                ask_name:       r.ask.name,
                ask_phone:      r.ask.phone,
                ask_birthday:   r.ask.bday,
                branch_type_id: r.card && r.card !== company ? r.card : 0
            }
        });

        this.saving = false;
        $('#lpRegSave, #modalLoyCompanyCard .cs-modal-save').prop('disabled', false);

        if (!res || res.status != 200) return this.fail(res, 'No se guardó el registro');

        if (close) close();

        this.program = res;
        this.reg     = null;
        this.renderProgram(res);

        alert({ icon: 'success', title: res.message, timer: 1800 });
    }

    async copySignupLink() {
        const url = this.program && this.program.signup.url;

        if (!url) return;

        const done = await ticketCopy(url);

        alert(done
            ? { icon: 'success', title: 'Enlace copiado', timer: 1200 }
            : { icon: 'warning', title: 'No se pudo copiar', text: 'Abre el enlace y cópialo desde el navegador.', btn1: true, btn1Text: 'Entendido' });
    }

    // Token nuevo: el QR impreso deja de abrir (para cuando el cartel se quedó donde no debía).
    async renewSignupLink() {
        if (!this.program || this.saving) return;

        const ask = await alert({
            icon:     'warning',
            title:    '¿Crear un QR nuevo?',
            text:     'El cartel que ya imprimiste deja de abrir. Tendrás que imprimir el nuevo.',
            btn1:     true,
            btn1Text: 'Crear QR nuevo',
            btn2:     true,
            btn2Text: 'Cancelar'
        });

        if (!ask || !ask.isConfirmed || this.saving) return;

        this.saving = true;

        const res = await useFetch({ url: this._link, data: { opc: 'newSignupLink' } });

        this.saving = false;

        if (!res || res.status != 200) return this.fail(res, 'No se cambió el QR');

        this.program = res;
        this.renderProgram(res);

        alert({ icon: 'success', title: res.message, timer: 2200 });
    }

    /*  El cartel del mostrador, en una hoja carta: la tienda, qué da la tarjeta
        y el QR grande. Va en blanco y negro con una franja del color de la
        tarjeta de bienvenida. Con el registro apagado, primero se pregunta. */
    async printPoster() {
        const data = this.program;

        if (!data || !data.signup.url) return;

        const s = data.signup;

        if (!s.live) {
            const ask = await alert({
                icon:     'warning',
                title:    'El registro no está dando tarjetas',
                text:     `${s.note} ¿Imprimir el cartel de todos modos?`,
                btn1:     true,
                btn1Text: 'Imprimir',
                btn2:     true,
                btn2Text: 'Cancelar'
            });

            if (!ask || !ask.isConfirmed) return;
        }

        const store = s.company || s.branch;

        if ((s.form || {}).style === 'discreet') return this.printTablePoster(s, store);

        const css   = `
            @page { size: letter portrait; margin: 14mm; }
            * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            body { margin: 0; font-family: "Inter", system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; color: #0F172A; }
            .sheet { display: flex; flex-direction: column; align-items: center; gap: 8mm; min-height: 245mm; padding: 4mm 0; text-align: center; }
            .band { width: 100%; height: 9mm; border-radius: 4mm; background: ${s.color}; }
            .store { margin: 0; font-size: 15pt; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; color: #5B6577; }
            h1 { margin: 0; font-size: 36pt; line-height: 1.05; font-weight: 800; letter-spacing: -.02em; }
            .lead { margin: 0; max-width: 150mm; font-size: 16pt; line-height: 1.35; color: #334155; }
            .qr { width: 100mm; height: 100mm; }
            .qr svg { display: block; width: 100%; height: 100%; }
            .perk { margin: 0; padding: 4mm 7mm; border-radius: 4mm; background: #F1F5F9; font-size: 15pt; font-weight: 700; }
            .steps { display: flex; gap: 6mm; margin: 0; padding: 0; list-style: none; font-size: 12pt; color: #334155; }
            .steps b { display: block; font-size: 20pt; color: #0F172A; }
            .foot { margin-top: auto; font-size: 9pt; color: #94A3B8; word-break: break-all; }`;

        const body = `
            <main class="sheet">
                <div class="band"></div>
                <p class="store">${esc(store)}</p>
                <h1>Tu tarjeta de cliente,<br>gratis y en tu teléfono</h1>
                <p class="lead">Escanea el código con la cámara, escribe tu nombre y tu WhatsApp, y listo.</p>
                <div class="qr">${this.qrSvg(s.url)}</div>
                ${s.perk ? `<p class="perk">${esc(s.perk)}</p>` : ''}
                <ol class="steps">
                    <li><b>1</b>Escanea</li>
                    <li><b>2</b>Regístrate</li>
                    <li><b>3</b>Enséñala en caja</li>
                </ol>
                <p class="foot">${esc(s.branch)} · ${esc(s.url)}</p>
            </main>`;

        loyPrintDoc(`Cartel de registro · ${store}`, css, body);
    }

    /*  El cartel de una sucursal discreta (un hotel): una tarjeta de mesa de
        10 × 15 cm, sobria, en blanco y negro: la marca, el QR y una línea.
        Sin beneficios ni pasos. Va en una hoja carta con su marca de corte. */
    printTablePoster(s, store) {
        const css = `
            @page { size: letter portrait; margin: 12mm; }
            * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            body { margin: 0; font-family: Georgia, "Times New Roman", serif; color: #1C1917; }
            .sheet { display: grid; place-items: center; min-height: 240mm; }
            .tent { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 9mm; width: 100mm; height: 150mm; padding: 12mm 10mm; border: .3mm dashed #A8A29E; text-align: center; }
            .mark { margin: 0; font-size: 15pt; font-weight: 700; letter-spacing: .24em; text-transform: uppercase; }
            .rule { width: 14mm; height: .4mm; background: #1C1917; }
            .qr { width: 58mm; height: 58mm; }
            .qr svg { display: block; width: 100%; height: 100%; }
            .say { margin: 0; font-size: 12pt; line-height: 1.4; }
            .say small { display: block; margin-top: 2mm; font-size: 9pt; color: #57534E; }
            .cut { margin-top: 4mm; font: 8pt system-ui, sans-serif; color: #A8A29E; }`;

        const body = `
            <main class="sheet">
                <div>
                    <div class="tent">
                        <p class="mark">${esc(store)}</p>
                        <span class="rule"></span>
                        <div class="qr">${this.qrSvg(s.url)}</div>
                        <p class="say">Tarjeta de cliente<small>Escanee el código para obtener la suya.</small></p>
                    </div>
                    <p class="cut">Recorte por la línea punteada · ${esc(s.branch)}</p>
                </div>
            </main>`;

        loyPrintDoc(`Cartel de mesa · ${store}`, css, body);
    }

    // -- Tipos de tarjeta --

    // Pide TODOS los tipos (activos e inactivos): la rejilla los filtra con sus píldoras.
    async lsCardTypes() {
        const request = ++this.requests.types;

        $('#tableLoyTypes').addClass('opacity-50');

        const data = await useFetch({ url: this._link, data: { opc: 'lsCardTypes', status: 'all' } });

        if (request !== this.requests.types) return;

        const loaded = Boolean(data && data.status == 200);

        if (!loaded) alert({ icon: 'error', title: 'No se pudo cargar la lista', text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });

        $('#tableLoyTypes').removeClass('opacity-50');

        if (!loaded) return this.emptyGallery();

        // Al recargar (después de guardar), el tablero ya no repite la entrada.
        if (this.typesShown) $(`#board${this.PROJECT_NAME}`).addClass('is-still');

        this.typesShown = true;
        this.types      = Array.isArray(data.types) ? data.types : [];

        this.typeSeg();
        this.paintTypes();

        if (window.lucide) lucide.createIcons();
    }

    // -- Tipos: galería --

    /*  Una tarjeta por tipo y, al final, el recuadro punteado de «Nueva tarjeta».
        La primera vez suben una tras otra (--i es su lugar en la fila de
        espera); al recargar o buscar (is-still) ya no vuelven a entrar. Sin
        tipos que mostrar, una línea dice por qué. */
    gallery(types) {
        const grid = $('<div>', { id: 'galleryLoyTypes', class: 'loy-gallery' + (this.galleryShown ? ' is-still' : '') }).append(types.map((t, i) => this.tile(t, i)));

        if (this.allow('create')) {
            grid.append($('<button>', { type: 'button', class: 'loy-tile-new', style: `--i:${types.length}`, click: () => this.addType() }).append(
                $('<span>', { class: 'loy-tile-new-ic', html: '<i data-lucide="plus" class="w-6 h-6" aria-hidden="true"></i>' }),
                $('<span>').text('Nueva tarjeta')
            ));
        }

        $('#tableLoyTypes').empty().append(grid, types.length ? null : $('<p>', { class: 'loy-sec-empty' }).text(this.emptyTypesText()));

        types.forEach((t) => this.paintTile(t));

        // Los botones de solo ícono enseñan su nombre al pasar el ratón. Con .attr(): como prop de jQuery, title abre un popover.
        $('#galleryLoyTypes .loy-act.is-icon').each((i, el) => $(el).attr('title', $(el).attr('aria-label')));

        this.galleryShown = true;

        if (window.lucide) lucide.createIcons();
    }

    // Por qué la rejilla está vacía: no hay tarjetas o ninguna con ese filtro.
    emptyTypesText() {
        if (this.typeStatus === '1' && this.types.length) return 'No hay tarjetas activas: actívalas desde «Inactivos».';
        if (this.typeStatus === '0') return 'No hay tarjetas inactivas: aquí aparecen las que desactives.';

        return this.allow('create') ? 'Aún no hay tarjetas. Crea la primera con «Nueva tarjeta»: eliges su tipo, le pones nombre y listo.' : 'Aún no hay tarjetas. Pide a quien administra las tarjetas que cree una.';
    }

    /*  Un tipo, como las tarjetas de «Mis tarjetas» de Rewardix: arriba su
        dibujo (la cara «tipo», con sus cifras adentro: Tarjetas · Ventas del mes
        · Premio, Descontado o Puntos dados) sobre lila; abajo su nombre, si
        está activo, cómo premia y sus botones: «Ver clientes» (si el rol abre
        Lealtad › Clientes), editar y desactivar (o activar). Un clic en el
        dibujo (o Enter con el foco en él) también abre sus clientes. Lo que
        escribió el usuario entra con text: nada se lee como HTML. */
    tile(t, i) {
        const clients = this.canClients();
        const open    = () => this.showCards(t.id);
        const kind    = this.kindOf(this.typeKind(t));
        const acts    = clients ? [this.jq(this.tileButton('users', 'Ver clientes', open, 'is-main'))] : [];

        if (this.allow('update')) {
            acts.push(
                this.jq(this.tileButton('pencil', 'Editar tarjeta', () => this.editType(t.id), 'is-icon is-round')),
                this.jq(this.tileButton('printer', 'Tarjetas impresas', () => this.openBatches(t), 'is-icon is-round')),
                this.jq(this.tileButton(t.active ? 'power-off' : 'power', t.active ? 'Desactivar' : 'Activar', () => this.statusType(t.id, t.active ? 0 : 1), 'is-icon is-round' + (t.active ? ' is-danger' : '')))
            );

            // Inactivo y sin ninguna tarjeta dada (lo dice el ctrl): se puede borrar.
            if (t.deletable) acts.push(this.jq(this.tileButton('trash-2', 'Eliminar', () => this.deleteType(t.id, t.name), 'is-icon is-round is-danger')));
        }

        return $('<article>', { id: `loyTile${t.id}`, class: 'loy-tile' + (t.active ? '' : ' is-off'), style: `--i:${i}` }).append(
            $('<div>', { class: 'loy-tile-fig' }).append(
                clients
                    ? $('<section>', { id: `loyFace${t.id}`, class: 'loy-tile-face', role: 'button', tabindex: 0, 'aria-label': `Ver los clientes con ${t.name}`, html: this.cardFace('type') })
                        .on('click', open)
                        .on('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); } })
                    : $('<section>', { id: `loyFace${t.id}`, class: 'loy-tile-face is-still', html: this.cardFace('type') })
            ),
            $('<div>', { class: 'loy-tile-info' }).append(
                $('<div>', { class: 'loy-tile-top' }).append($('<b>').text(t.name), $('<span>', { class: 'loy-state' + (t.active ? ' is-on' : '') }).text(t.active ? 'Activo' : 'Inactivo')),
                // Solo cómo premia: lo que da ya se lee en el dibujo.
                $('<small>').text(kind ? kind.name : ''),
                t.active ? null : $('<p>', { class: 'loy-tile-off' }).text('Sus tarjetas no se leen en Vender.'),
                $('<div>', { class: 'loy-tile-acts' }).append(acts)
            )
        );
    }

    // Cómo premia un tipo de la galería: 'stamps', 'levels', 'discount' o 'points'.
    typeKind(t) {
        if (Number(t.goal) > 0) return 'stamps';
        if ((t.levels || []).length) return 'levels';

        return Number(t.points) > 0 && !(Number(t.discount) > 0) ? 'points' : 'discount';
    }

    // Lo que da, corto (bajo su nombre): «10 % descuento», «Bronce → Plata → Oro», «1 sello por cada $100 · 10 = Café».
    typeWhat(t) {
        const kind = this.typeKind(t);

        if (kind === 'levels') return t.levels.map((l) => l.name).join(' → ');
        if (kind === 'stamps') return this.stampRule(t.stampAmount, t.goal, t.reward);

        return String(t.benefit || '');
    }

    /*  El dibujo de un tipo de la rejilla (ya en la página). Con niveles, como
        la ve el cliente al darse de alta: la de su primer nivel (su color, lo
        que da y la insignia con «Al darse de alta»), igual que el teléfono
        del asistente. */
    paintTile(t) {
        const levels = t.levels || [];

        if (levels.length) {
            const l = levels[0];

            return this.paintFace(`loyFace${t.id}`, {
                ...this.lookOf(t),
                color:    l.color,
                type:     t.name,
                discount: l.discount,
                points:   l.points,
                gift:     l.gift ? l.gift : undefined,
                say:      l.gift ? l.giftItems : '',
                level:    { tag: l.name, from: l.from, top: levels.length === 1 },
                fields:   this.tileFields(t),
                caption:  ''
            });
        }

        this.paintFace(`loyFace${t.id}`, {
            ...this.lookOf(t),
            color:    t.color,
            type:     t.name,
            discount: t.discount,
            points:   t.points,
            goal:     t.goal,
            icon:     t.icon,
            ladder:   levels.length ? levels : null,
            say:      t.goal > 0 ? this.stampRule(t.stampAmount, t.goal, t.reward) : levels.map((l) => l.name).join(' → '),
            fields:   this.tileFields(t),
            caption:  ''
        });
    }

    /*  Las cifras dentro de la tarjeta del tipo. La tercera depende de lo que da: el premio, lo descontado, los puntos del mes o, con niveles,
        los regalos (si un nivel da regalo) o lo descontado o los puntos.
        benefit ('stamps', 'discount', 'points' o 'levels'): lo manda «Nuevo tipo», que la pinta antes de tener porcentaje o meta. */
    tileFields(t, benefit = t.goal > 0 ? 'stamps' : ((t.levels || []).length ? 'levels' : (t.discount > 0 ? 'discount' : (t.points > 0 ? 'points' : '')))) {
        const fields = [
            ['Tarjetas', t.cards > 0 ? (t.cards === 1 ? '1 activa' : `${t.cards} activas`) : 'Ninguna'],
            ['Ventas mes', t.sales > 0 ? `${t.sales} · ${this.moneyShort(t.sold)}` : '—']
        ];
        const levels = t.levels || [];

        if (benefit === 'stamps')        fields.push(['Premio', `hasta ${this.moneyShort(t.rewardValue)}`]);
        else if (benefit === 'discount') fields.push(['Descontado', this.moneyShort(t.discountGiven)]);
        else if (benefit === 'points')   fields.push(['Puntos dados', this.moneyShort(t.pointsGiven)]);
        else if (benefit === 'levels') {
            if (levels.some((l) => l.gift || l.benefit === 'gift'))                         fields.push(['Regalos', this.giftsGivenText(t.giftGiven, t.giftRedeemed)]);
            else if (levels.length && levels.every((l) => Number(l.points) > 0 || l.benefit === 'points')) fields.push(['Puntos dados', this.moneyShort(t.pointsGiven)]);
            else                                                                             fields.push(['Descontado', this.moneyShort(t.discountGiven)]);
        }

        return fields;
    }

    // Corto, para que quepa junto a Tarjetas y Ventas mes: «Ninguno», «1 dado», «3 · 1 canj.».
    giftsGivenText(given, redeemed) {
        const g = Number(given) || 0;
        const r = Number(redeemed) || 0;

        if (!g) return 'Ninguno';

        return r ? `${g} · ${r} canj.` : (g === 1 ? '1 dado' : `${g} dados`);
    }

    // Los campos de un tipo que aún no existe («Nuevo tipo»): los de la galería, sin tarjetas ni ventas. levels: los del editor (para elegir la tercera cifra).
    newTypeFields(benefit, rewardValue = 0, levels = []) {
        return this.tileFields({ cards: 0, sales: 0, sold: 0, rewardValue: rewardValue, discountGiven: 0, pointsGiven: 0, giftGiven: 0, giftRedeemed: 0, levels: levels }, benefit);
    }

    // La tarjeta de muestra de cada forma (o de cada tipo de Tipos de tarjeta, en un alta) en el paso 1 del asistente. prefix: el de sus ids.
    paintKinds(prefix = 'wzKindFace') {
        if (this.wzUsesTemplates()) return this.templates.forEach((t) => this.paintFace(`wzTplFace${t.id}`, this.templateFace(t)));

        this.kinds().forEach((k) => this.paintFace(`${prefix}${k.id}`, Object.assign({ color: k.color, caption: '', fields: this.newTypeFields(k.id, k.id === 'stamps' ? 45 : 0, k.sample.ladder || []) }, k.sample)));
    }

    /*  La tarjeta de muestra de un tipo (Tipos de tarjeta): la de su forma
        (sellos de ejemplo, el primer nivel…) con su nombre, su color y su %.
        La usan el paso 1 del asistente y la página de Tipos de tarjeta. */
    templateFace(t) {
        const k   = this.kindOf(t.kind) || this.kinds()[0];
        const pct = Number(t.percent) || 0;

        return Object.assign({ caption: '', fields: this.newTypeFields(k.id, k.id === 'stamps' ? 45 : 0) }, k.sample, {
            type:     t.name,
            color:    t.color,
            discount: k.id === 'discount' ? pct : (k.sample.discount || 0),
            points:   k.id === 'points' ? pct : 0,
            empty:    { discount: 'descuento', points: 'puntos' }[k.id]
        });
    }

    // Con qué arranca una tarjeta de ese tipo, en una línea.
    templateWhat(t) {
        if (t.kind === 'discount') return `${this.pct(t.percent)} de descuento en cada compra.`;
        if (t.kind === 'points')   return `${this.pct(t.percent)} de cada compra a su monedero.`;
        if (t.kind === 'stamps')   return 'Cada cuánto un sello, la meta y el premio los pones al crearla.';

        return 'Arranca con Bronce, Plata y Oro; los ajustas al crearla.';
    }

    /*  Un botón de la galería: píldora plana (loy-act) con ícono y texto.
        tone 'is-icon' = solo el ícono (su nombre también va en title, que pone gallery());
        'is-round' = redondo; 'is-main' = del color de la marca.
        aria-label siempre: el nombre se oye aunque el texto no se vea. */
    tileButton(icon, text, click, tone = '') {
        const only = tone.includes('is-icon');

        return {
            type:         'button',
            class:        `loy-act ${tone}`.trim(),
            'aria-label': text,
            html:         `<i data-lucide="${icon}" class="w-4 h-4" aria-hidden="true"></i>` + (only ? '' : `<span class="loy-act-text">${esc(text)}</span>`),
            click:        click
        };
    }

    // No llegaron los tipos: un aviso (ord-aviso) en lugar de la rejilla.
    emptyGallery() {
        this.createLayout({
            parent: 'tableLoyTypes',
            design: false,
            data: {
                id:    'emptyLoyTypes',
                class: 'ord-aviso',
                container: [
                    { type: 'i', class: 'icon-attention text-[22px]' },
                    {
                        type:  'div',
                        class: 'flex flex-col',
                        children: [
                            { type: 'p', class: 'ord-aviso-titulo', text: 'No se pudieron cargar los tipos de tarjeta' },
                            { type: 'p', class: 'ord-aviso-texto', text: 'Revisa la conexión y vuelve a intentar.' }
                        ]
                    }
                ]
            }
        });
    }

    // -- Tipos: asistente paso a paso --

    /*  «Nuevo tipo» y «Editar tipo» no abren una ventana: la página entera se
        vuelve un asistente de 5 pasos (openWizard): 1 cómo premia, 2 el nombre,
        3 el diseño (forma, estilo, color, fondo, logo y encabezado), 4 lo que
        da (el porcentaje, los sellos o los niveles) y 5 revisa y guarda. A la
        derecha, la tarjeta se dibuja con lo que se va eligiendo. kind: la
        forma que ya viene elegida; con ella arranca en el paso 2. */
    addType(kind = '') {
        this.openWizard(null, kind);
    }

    // Editar entra en «Revisa y guarda» con todos los pasos abiertos. step: otro paso donde entrar (3 = lo que da: los niveles).
    async editType(id, step = 4) {
        if (this.wz || this.saving) return;

        const data = await useFetch({ url: this._link, data: { opc: 'getCardType', id: id } });

        if (!data || data.status != 200 || !data.row) return this.fail(data, 'No se pudo abrir la tarjeta');

        this.openWizard(data.row, '', step);
    }

    /*  Las 4 formas de premiar, de la más sencilla a la que más se configura.
        step: el título del paso 4; tag: la etiqueta de su mosaico en el paso 1;
        names: ideas de nombre; sample: la tarjeta de ejemplo (la pinta
        paintFace, igual que en la galería). color: el de su ejemplo y con el
        que nace el tipo: Empleados en azul Varoch (#003360), sellos en
        naranja y Cliente VIP en vino. */
    kinds() {
        return [
            {
                id: 'discount', icon: 'badge-percent', color: '#003360', name: 'Descuento', step: 'Cuánto descuenta', tag: 'Lo más sencillo',
                text:    'Un porcentaje menos en cada compra, sin juntar nada.',
                example: 'Ej.: Empleados, 20 % en todo.',
                names:   ['Empleados', 'Convenio', 'Socios'],
                sample:  { type: 'Empleados', discount: 20 }
            },
            {
                id: 'points', icon: 'star', color: '#0891B2', name: 'Puntos', step: 'Cuánto da', tag: 'Vuelven a gastar',
                text:    'Un porcentaje de cada compra cae a su monedero y lo gasta cuando quiera.',
                example: 'Ej.: con 5 %, una compra de $200 le deja $10.',
                names:   ['Monedero', 'Cliente frecuente'],
                sample:  { type: 'Monedero', points: 5 }
            },
            {
                id: 'stamps', icon: 'stamp', color: '#EA580C', name: 'Sellos', step: 'Sellos y premio', tag: 'Alta retención',
                text:    'Un sello por cada compra de $X. Al juntar la meta, se lleva un premio.',
                example: 'Ej.: 10 sellos = un café gratis.',
                names:   ['Café Lover', 'Cliente frecuente'],
                sample:  { type: 'Café Lover', goal: 10, icon: 'coffee', say: this.stampRule(100, 10, 'Café gratis') }
            },
            {
                id: 'levels', icon: 'trophy', color: '#881337', name: 'Niveles', step: 'Los niveles', tag: 'Premia a los más fieles',
                text:    'La tarjeta sube sola de nivel con sus compras, sus visitas o lo que gasta, y cada nivel da algo mejor.',
                example: 'Ej.: Bronce 10 % → Plata 15 % → Oro un regalo.',
                names:   ['Cliente VIP', 'Club de clientes'],
                // Como la ve el cliente al darse de alta: la del primer nivel.
                sample:  { type: 'Cliente VIP', discount: 10, level: { tag: 'Bronce', from: 'Al darse de alta', top: false } }
            }
        ];
    }

    kindOf(id) {
        return this.kinds().find((k) => k.id === id) || null;
    }

    // Cómo funciona cada forma (el pie de «Revisa y guarda»).
    kindNote(kind) {
        return {
            discount: 'El descuento se aplica al leer la tarjeta en Vender. Esa venta ya no admite otro descuento.',
            points:   'Los puntos son dinero a favor: van al monedero del cliente y se gastan pagando con «Monedero». Lo pagado con Monedero y lo que queda a crédito no da puntos.',
            stamps:   'Los sellos son de la tarjeta (sirve aunque no tenga cliente) y no caducan. Cuentan lo pagado, sin propina, monedero ni crédito. El premio se canjea en Vender cuando el cliente quiera.',
            levels:   'La tarjeta entra al primer nivel al darse de alta o con las compras que pida (antes no da nada) y sube sola al cobrar, si Niveles está encendido en Lealtad › Programa; da lo de su nivel. Un regalo se gana una vez, al llegar, y se canjea en Vender en la compra que el cliente quiera: sus productos entran al ticket en $0 y salen del inventario.'
        }[kind] || '';
    }

    /*  Abre el asistente. type: el tipo que se edita (getCardType) o null;
        kind: la forma ya elegida en un alta; step: el paso donde entra al editar.
        Lo elegido vive en this.wz (la escalera en this.levels y el nivel
        abierto en this.levelAt): los campos solo lo escriben (wzField).
        El diseño: design (solid | gradient | image), orientation y, de cada
        imagen (bg, logo y header), saved (la que ya tenía), blob y preview (la nueva,
        aún sin subir) y drop (quitar la que tenía).
        Pone un paso en el historial: «Atrás» del navegador sale del asistente. */
    async openWizard(type = null, kind = '', step = 4) {
        if (this.saving || this.wz) return;

        // Los productos que puede traer el regalo de un nivel (los del catálogo de la sucursal) y, en un alta, los tipos activos para el paso 1.
        const [list, tpl] = await Promise.all([
            useFetch({ url: this._link, data: { opc: 'lsGiftProducts' } }),
            type ? null : useFetch({ url: this._link, data: { opc: 'lsCardTemplates', status: '1' } })
        ]);

        this.giftProducts = list && list.status == 200 ? list.products || [] : [];
        this.templates    = tpl && tpl.status == 200 ? tpl.templates || [] : [];

        const discount = type ? Number(type.discount_percent) || 0 : 0;
        const points   = type ? Number(type.points_percent) || 0 : 0;
        const goal     = type ? Number(type.stamp_goal) || 0 : 0;
        const saved    = type && Array.isArray(type.levels) ? type.levels : [];
        const has      = type ? (goal > 0 ? 'stamps' : (saved.length ? 'levels' : (points > 0 && discount <= 0 ? 'points' : 'discount'))) : (this.kindOf(kind) ? kind : '');
        const amount   = (field) => (type && Number(type[field]) > 0 ? String(Number(type[field])) : '');
        const at       = type ? Math.max(0, Math.min(4, Number(step) || 0)) : (has ? 1 : 0);
        const image    = (url) => ({ saved: String(url || ''), blob: null, preview: '', name: '', drop: false });

        // La escalera: la guardada (del menor al mayor) o tres niveles listos para solo ajustarlos.
        this.levels  = saved.length ? saved.map((l, i) => this.editLevel(l, i)) : this.firstLevels();
        this.levelAt = 0;

        this.wz = {
            type:     type,
            kind:     has,
            template: 0,
            step:     at,
            reached:  type ? 4 : at,
            name:     type ? String(type.name || '') : '',
            color:    type && /^#[0-9A-Fa-f]{6}$/.test(String(type.color || '')) ? String(type.color).toUpperCase() : (has ? this.kindOf(has).color : this.defaultColor()),
            colorSet: Boolean(type),
            design:   type && ['gradient', 'image'].includes(type.design) ? type.design : 'solid',
            orient:   type && type.orientation === 'vertical' ? 'vertical' : 'horizontal',
            // La cara (full: con su beneficio; formal: solo la marca y el número) y el código que enseña la tarjeta digital.
            face:     type && type.face === 'formal' ? 'formal' : 'full',
            code:     type && ['barcode', 'both'].includes(type.code) ? type.code : 'qr',
            bg:       image(type ? type.bg : ''),
            logo:     image(type ? type.logo : ''),
            header:   image(type ? type.header : ''),
            percent:  has === 'points' ? (points > 0 ? String(points) : '') : (discount > 0 ? String(discount) : ''),
            legacy:   discount > 0 && points > 0 ? { discount: discount, points: points } : null,
            stamp:    { amount: amount('stamp_amount'), goal: goal > 0 ? String(goal) : '', reward: type ? String(type.reward_name || '') : '', value: amount('reward_value'), icon: goal > 0 ? String(type.stamp_icon || '') : 'star' },
            // Con niveles: con qué sube (sales compras, visits visitas, spend lo que gasta). Las metas de cada nivel van en esa medida.
            metric:   type && ['visits', 'spend'].includes(type.level_metric) ? type.level_metric : 'sales',
            pushed:   false
        };

        this.wz.start = this.wzSnapshot();

        this.renderWizard();
    }

    // Lo elegido, en texto: al salir dice si hay algo sin guardar.
    wzSnapshot() {
        const w = this.wz;

        return JSON.stringify([w.kind, w.name, w.color, w.design, w.orient, w.face, w.code, this.wzImage('bg'), this.wzImage('logo'), this.wzImage('header'), w.percent, w.stamp, w.metric, this.levels]);
    }

    wzDirty() {
        return Boolean(this.wz) && this.wzSnapshot() !== this.wz.start;
    }

    /*  El esqueleto, como «Crear tarjeta» de Rewardix, a toda la pantalla
        (tapa el menú de arriba y el de la izquierda; #pageLoyalty.is-wizard
        esconde el tablero, ver order.css). Arriba, la barra: ←, el nombre de
        la tarjeta, los 4 pasos en píldoras unidas por rayas y «Guardar». Abajo,
        a la izquierda el paso (#wzPane, baja solo) con «Continuar» siempre a la
        vista (.loy-wz-dock); a la derecha, en lila hasta el borde, si está
        activa y un teléfono con la tarjeta (#wzPreview). Escape sale. Los
        eventos van delegados en el contenedor: los botones llevan data-act
        (wzAct) y los campos data-f (wzField). */
    renderWizard() {
        const w     = this.wz;
        const scope = dataInit.scope || {};
        const host  = $(`#wizard${this.PROJECT_NAME}`);

        host.off('.loyWz').empty().append(
            $('<div>', { class: 'loy-wz' }).append(
                $('<div>', { class: 'loy-wz-bar' }).append(
                    $('<button>', { type: 'button', class: 'loy-wz-back', 'data-act': 'exit', 'aria-label': 'Volver a Tarjetas', html: '<i data-lucide="arrow-left" class="w-5 h-5" aria-hidden="true"></i>' }).attr('title', 'Volver a Tarjetas'),
                    $('<div>', { class: 'loy-wz-id' }).append(
                        $('<h1>', { id: 'wzTitle', class: 'loy-wz-name' }),
                        $('<small>').text([scope.company, scope.branch].filter(Boolean).join(' · ') || 'Mis tarjetas')
                    ),
                    $('<ol>', { id: 'wzSteps', class: 'loy-wz-steps', 'aria-label': 'Pasos' }),
                    $('<button>', { type: 'button', id: 'wzSaveTop', class: 'loy-wz-save', 'data-act': 'save', html: '<i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>').text(w.type ? 'Guardar cambios' : 'Guardar tarjeta'))
                ),
                $('<div>', { class: 'loy-wz-main' }).append(
                    $('<section>', { id: 'wzPanel', class: 'loy-wz-panel' }).append(
                        $('<div>', { id: 'wzPane', class: 'loy-wz-body' }),
                        $('<div>', { class: 'loy-wz-dock' }).append(
                            $('<p>', { id: 'wzError', class: 'loy-wz-error', role: 'alert', hidden: true }),
                            $('<div>', { id: 'wzFoot', class: 'loy-wz-next' })
                        )
                    ),
                    $('<aside>', { class: 'loy-wz-aside', 'aria-label': 'Así se verá la tarjeta' }).append(
                        $('<div>', { class: 'loy-wz-stage' }).append(
                            $('<span>', { id: 'wzState', class: 'loy-wz-state' }),
                            // El marco (con los botones de los lados) y, adentro, el cristal: la barra de estado con la isla, la pantalla y la raya de inicio.
                            $('<div>', { class: 'loy-wz-phone' }).append($('<div>', { class: 'loy-wz-glass' }).append(
                                $('<div>', { class: 'loy-wz-phone-bar', 'aria-hidden': 'true' }).append(
                                    $('<span>').text('9:41'),
                                    $('<i>', { class: 'loy-wz-island' }),
                                    $('<span>', { class: 'loy-wz-phone-icons', html: ['signal-high', 'wifi', 'battery-full'].map((ic) => `<i data-lucide="${ic}" class="w-[17px] h-[17px]"></i>`).join('') })
                                ),
                                // La pantalla, como la página que abre el cliente (tarjeta.php): baja sola si no cabe.
                                $('<div>', { class: 'loy-wz-screen' }).append(
                                    $('<div>', { id: 'wzHero', class: 'loy-wz-hero' }).append($('<span>', { html: '<i data-lucide="panel-top" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>').text('Aquí va tu encabezado'))),
                                    $('<div>', { class: 'loy-wz-store' }).append(
                                        $('<span>', { class: 'loy-wz-store-av', 'aria-hidden': 'true' }).text(this.initials(scope.company || scope.branch)),
                                        $('<span>').append($('<b>').text(scope.company || scope.branch || 'Tu negocio'), $('<small>', { id: 'wzHello' }).text('Hola, Ana. Esta es tu tarjeta.'))
                                    ),
                                    $('<div>', { id: 'wzPreview', class: 'loy-wz-preview', html: this.cardFace('type') }),
                                    $('<p>', { id: 'wzWait', class: 'loy-wz-wait', hidden: true }),
                                    $('<div>', { class: 'loy-wz-qr' }).append(
                                        $('<span>', { class: 'loy-wz-qr-code', 'aria-hidden': 'true', html: this.qrSvg('0000-0000') }),
                                        $('<p>').append($('<b>').text('Así la lleva tu cliente'), $('<span>').text('La abre en su teléfono y enseña el código en caja.'))
                                    ),
                                    $('<div>', { class: 'loy-wz-gives' }).append(
                                        $('<b>', { html: '<i data-lucide="gift" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>').text('Lo que te da')),
                                        $('<p>', { id: 'wzGives' })
                                    ),
                                    $('<p>', { class: 'loy-wz-screen-foot' }).text('Tarjeta digital con Huubie')
                                ),
                                $('<i>', { class: 'loy-wz-home', 'aria-hidden': 'true' })
                            ))
                        )
                    )
                )
            )
        );

        host.on('click.loyWz', '[data-act]', (e) => this.wzAct(e.currentTarget));
        host.on('input.loyWz change.loyWz', '[data-f]', (e) => this.wzField(e.currentTarget));
        host.on('keydown.loyWz', '#wzPanel input', (e) => this.wzEnter(e));

        // Un clic en el renglón de un nivel (fuera de su nombre y de «Ajustar») lo abre o lo contrae, como «Ajustar».
        host.on('click.loyWz', '.loy-wz-lv-head', (e) => {
            if (!$(e.target).closest('input, button').length) $(e.currentTarget).find('[data-act="lv-open"]').trigger('click');
        });

        // Soltar una imagen en su recuadro la elige; soltarla en otro lado del asistente no abre el archivo en la pestaña.
        host.on('dragover.loyWz drop.loyWz', (e) => e.preventDefault());
        host.on('dragenter.loyWz dragover.loyWz', '.loy-wz-up', (e) => $(e.currentTarget).addClass('is-over'));
        host.on('dragleave.loyWz', '.loy-wz-up', (e) => { if (!e.currentTarget.contains(e.relatedTarget)) $(e.currentTarget).removeClass('is-over'); });
        host.on('drop.loyWz', '.loy-wz-up', (e) => {
            const files = e.originalEvent.dataTransfer ? e.originalEvent.dataTransfer.files : null;

            $(e.currentTarget).removeClass('is-over');

            if (files && files[0]) this.wzPickImage(e.currentTarget.dataset.img, files[0]);
        });

        // El dibujo del sello usa el selector de iconos de CoffeeSoft (se engancha una vez al contenedor).
        if (typeof this.csIconFieldBind === 'function') this.csIconFieldBind(host);

        $(`#page${this.PROJECT_NAME}`).addClass('is-wizard');

        try {
            history.pushState({ loyWizard: true }, '');
            w.pushed = true;
        } catch (e) { /* sin historial: «Tarjetas» y «Cancelar» siguen sirviendo */ }

        $(window).off('popstate.loyWz').on('popstate.loyWz', () => this.wizardPop());

        // Escape sale (preguntando si hay cambios). No si lo atrapó una alerta o la lista abierta de select2 (el selector de iconos lo corta él mismo).
        // Con la lista ya cerrada el foco queda en el campo de select2: ahí Escape sí sale.
        $(document).off('keydown.loyWz').on('keydown.loyWz', (e) => {
            if (e.key !== 'Escape' || $('.swal2-container').length || $(e.target).closest('.select2-dropdown').length) return;

            this.exitWizard();
        });

        this.wzPaint();
    }

    /*  Repinta el paso de hoy: el nombre de arriba, las píldoras, el contenido,
        los botones y la tarjeta. En el paso 1 (is-pick) elegir el tipo ocupa
        toda la pantalla: sin el teléfono, cada forma con su tarjeta de muestra. */
    wzPaint() {
        const pick = this.wz.step === 0;

        $(`#wizard${this.PROJECT_NAME} .loy-wz`).toggleClass('is-pick', pick);

        this.wzTitle();
        this.wzState();
        this.wzSteps();
        this.wzPanel();
        this.wzFoot();
        this.paintWizard();

        if (pick) this.paintKinds();

        if (window.lucide) lucide.createIcons();

        // El primer campo listo para escribir (el paso 1 no tiene: las formas se eligen con un clic).
        $('#wzPane .loy-wz-pane input[type="text"]').first().trigger('focus');
    }

    // El nombre de la barra: el que se va escribiendo (o el guardado, o «Nueva tarjeta»).
    wzTitle() {
        const w = this.wz;

        $('#wzTitle').text(this.tidy(w.name) || (w.type ? w.type.name : 'Nueva tarjeta'));
    }

    // Arriba del teléfono: un alta está «Sin guardar»; una que se edita dice si está activa.
    wzState() {
        const t     = this.wz.type;
        const state = !t ? ['is-new', 'Sin guardar'] : Number(t.active) === 1 ? ['is-on', 'Tarjeta activa'] : ['is-off', 'Tarjeta inactiva'];

        $('#wzState').attr('class', `loy-wz-state ${state[0]}`).text(state[1]);
    }

    /*  Los 5 pasos en píldoras unidas por rayas: la de hoy llena del color de
        la marca, las ya vistas con palomita (un clic regresa a ellas) y las que
        faltan apagadas. */
    wzSteps() {
        const w      = this.wz;
        const k      = this.kindOf(w.kind);
        const titles = [w.type ? 'Cómo premia' : 'Tipo', 'Nombre', 'Diseño', k ? k.step : 'Lo que da', 'Revisa y guarda'];

        $('#wzSteps').empty().append(titles.map((title, i) => {
            const now  = i === w.step;
            const done = !now && i <= w.reached;

            return $('<li>').append($('<button>', {
                type:           'button',
                class:          'loy-wz-step' + (now ? ' is-on' : '') + (done ? ' is-done' : ''),
                'data-act':     'go',
                'data-step':    i,
                disabled:       i > w.reached,
                'aria-current': now ? 'step' : null,
                'aria-label':   `Paso ${i + 1}: ${title}`
            }).append(
                done ? $('<i>', { 'data-lucide': 'check', class: 'w-4 h-4', 'aria-hidden': 'true' }) : $('<span>', { class: 'loy-wz-step-n', 'aria-hidden': 'true' }).text(i + 1),
                $('<span>', { class: 'loy-wz-step-t' }).text(title)
            ));
        }));
    }

    // El contenido del paso de hoy (entra deslizándose: .loy-wz-pane). La escalera de niveles y las opciones del diseño se pintan aparte (wzPaintLadder, wzPaintDesign).
    wzPanel() {
        const w = this.wz;

        this.dropGiftPicker();

        $('#wzPane').empty().append($('<div>', { class: 'loy-wz-pane' }).append([this.wzKinds, this.wzName, this.wzDesign, this.wzBenefit, this.wzReview][w.step].call(this)));

        if (w.step === 2) this.wzPaintDesign();
        if (w.step === 3 && w.kind === 'levels') this.wzPaintLadder();
    }

    // El título grande de un paso, su explicación corta y una raya debajo.
    wzHead(title, lead) {
        return $('<div>', { class: 'loy-wz-head' }).append(
            $('<h2>', { class: 'loy-wz-q' }).text(title),
            lead ? $('<p>', { class: 'loy-wz-lead' }).text(lead) : null
        );
    }

    /*  Debajo del paso: «Atrás» (desde el paso 2) y «Continuar» de todo el
        ancho; en el último, «Continuar» guarda. «Guardar» de la barra sirve en
        cualquier paso: revisa todos y lleva al que tenga algo pendiente. */
    wzFoot() {
        const w    = this.wz;
        const last = w.step === 4;

        $('#wzFoot').empty().append(
            w.step > 0 ? $('<button>', { type: 'button', class: 'loy-wz-btn is-soft', 'data-act': 'back', html: '<i data-lucide="arrow-left" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>').text('Atrás')) : null,
            last
                ? $('<button>', { type: 'button', class: 'loy-wz-go', 'data-act': 'save', html: '<i data-lucide="check" class="w-5 h-5" aria-hidden="true"></i>' }).append($('<span>').text(w.type ? 'Guardar cambios' : 'Guardar tarjeta'))
                : $('<button>', { type: 'button', class: 'loy-wz-go', 'data-act': 'next' }).append($('<span>').text('Continuar'), $('<i>', { 'data-lucide': 'arrow-right', class: 'w-5 h-5', 'aria-hidden': 'true' }))
        );
    }

    // Los botones del asistente (data-act).
    wzAct(el) {
        const w   = this.wz;
        const act = el.dataset.act;

        if (!w || this.saving) return;

        if (act === 'exit') return this.exitWizard();
        if (act === 'back') return this.wzGo(w.step - 1);
        if (act === 'next') return this.wzNext();
        if (act === 'go')   return this.wzGo(Number(el.dataset.step));
        if (act === 'save') return this.saveWizard();
        if (act === 'kind') return this.wzPickKind(el.dataset.kind);
        if (act === 'tpl')  return this.wzPickTemplate(Number(el.dataset.tpl));

        this.wzHideError();

        // Una idea de nombre o un atajo de porcentaje se escriben en su campo: el evento input hace lo demás.
        if (act === 'name') return $('#wzName').val(el.dataset.name).trigger('input').trigger('focus');
        if (act === 'pct')  return $(el).closest('.loy-wz-pcts').find('input').val(el.dataset.pct).trigger('input');

        if (act === 'color' || act === 'lv-color') return this.wzSetColor(act, String(el.dataset.color).toUpperCase(), $(el).closest('.loy-colores'));

        // El diseño: la forma, el estilo y las imágenes (elegir abre el selector de archivos escondido; lo elegido llega por wzField).
        if (act === 'orient')   return this.wzSetLook('orient', el.dataset.v);
        if (act === 'design')   return this.wzSetLook('design', el.dataset.v);
        if (act === 'face')     return this.wzSetLook('face', el.dataset.v);
        if (act === 'code')     return this.wzSetLook('code', el.dataset.v);
        if (act === 'img-pick') return $(`#wzFile_${el.dataset.img}`).trigger('click');
        if (act === 'img-drop') return this.wzDropImage(el.dataset.img);

        // «Otro color»: el selector del navegador, escondido junto a los colores (lo elegido llega por wzField).
        if (act === 'color-other') {
            const pick = $(el).siblings('input[type="color"]')[0];

            try {
                pick.showPicker();
            } catch (e) {
                pick.click();
            }

            return;
        }

        // Un clic en el renglón abre el nivel; en el que ya está abierto, lo contrae (levelAt -1 = todos cerrados).
        if (act === 'lv-open') {
            const i = Number(el.dataset.i) || 0;

            this.levelAt = i === this.levelAt ? -1 : i;
            this.wzPaintLadder();
            this.paintWizard();

            return;
        }

        if (act === 'lv-metric') return this.wzSetMetric(el.dataset.metric);
        if (act === 'lv-add')   return this.addLevel();
        if (act === 'lv-drop')  return this.dropLevel();
        if (act === 'lv-give')  return this.wzLevelGive(el.dataset.give);
        if (act === 'gift-add') return this.addGiftItem();
        if (act === 'gift-del') return this.dropGiftItem(Number(el.dataset.id));
    }

    // Lo que se escribe pasa a this.wz (o al nivel abierto) y la tarjeta se repinta. data-f dice qué dato es.
    wzField(el) {
        const w = this.wz;
        const f = el.dataset.f;
        const v = String($(el).val() || '');
        const l = this.levelNow();

        if (!w || !f) return;

        if (f === 'color-pick' || f === 'lv-color-pick') return this.wzSetColor(f === 'color-pick' ? 'color' : 'lv-color', hex6(v).toUpperCase(), $(el).closest('.loy-colores'));

        // Una imagen elegida (el evento input también llega: solo cuenta change). Se limpia para poder elegir la misma otra vez.
        if (f === 'img-file') {
            const file = el.files && el.files[0];

            el.value = '';

            return file ? this.wzPickImage(el.dataset.img, file) : undefined;
        }

        // El nombre de un nivel, en su renglón (abierto o no): data-i dice cuál.
        if (f === 'lv-row-name') {
            const i = Number(el.dataset.i);

            if (!this.levels[i]) return;

            this.levels[i].name = v;

            $(el).removeClass('is-bad');
            this.wzHideError();
            this.wzLevelHead(i);
            this.paintWizard();

            return;
        }

        if (f === 'name')         w.name = v;
        if (f === 'percent')      w.percent = v.trim();
        if (f === 'stamp-amount') w.stamp.amount = v.trim();
        if (f === 'stamp-goal')   w.stamp.goal = v.trim();
        if (f === 'stamp-reward') w.stamp.reward = v;
        if (f === 'stamp-value')  w.stamp.value = v.trim();
        if (f === 'stamp-icon')   w.stamp.icon = v.trim();
        if (f === 'lv-min')       l.min_sales = v.trim();
        if (f === 'lv-percent')   l.percent = v.trim();
        if (f === 'lv-gift-name') l.gift_name = v;

        $(el).removeClass('is-bad');
        this.wzHideError();

        // Los atajos se marcan solos si lo escrito es uno de ellos; debajo, el ejemplo en pesos.
        if (f === 'percent' || f === 'lv-percent') this.wzMarkPcts($(el).closest('.loy-wz-pcts'), v);
        if (f === 'percent')        $('#wzExample').text(this.typeCaption(w.kind, this.percent(v) || 0));
        if (f === 'lv-percent')     $('#wzLvExample').text(this.typeCaption(l.benefit, this.percent(v) || 0));
        if (f.startsWith('stamp-')) $('#wzExample').text(this.stampCaption(this.stampValues()));
        if (f.startsWith('lv-'))    this.wzLevelHead(this.levelAt);
        if (f === 'name')           this.wzTitle();

        this.paintWizard();
    }

    // Enter en un campo: en las piezas del regalo, lo agrega; en el nombre de un nivel, solo lo deja; en los demás, «Siguiente».
    wzEnter(e) {
        if (e.key !== 'Enter') return;

        e.preventDefault();

        if (e.currentTarget.dataset.enter === 'gift-add') return this.addGiftItem();
        if (e.currentTarget.dataset.enter === 'blur') return e.currentTarget.blur();

        this.wzNext();
    }

    // Vuelve a un paso ya visto (la barra de pasos o «Atrás»).
    wzGo(step) {
        const w = this.wz;

        if (!w || step < 0 || step > 4 || step > w.reached || step === w.step) return;

        w.step = step;

        this.wzPaint();
        this.wzTop();
    }

    // «Siguiente»: revisa el paso de hoy; si algo falta lo dice junto al botón y no avanza.
    wzNext() {
        const w = this.wz;

        if (!w) return;
        if (w.step >= 4) return this.saveWizard();

        const bad = this.wzFail(w.step);

        if (bad) return this.wzError(bad);

        w.step   += 1;
        w.reached = Math.max(w.reached, w.step);

        this.wzPaint();
        this.wzTop();
    }

    // Al cambiar de paso, el nuevo empieza arriba (el paso baja solo; en lo angosto baja todo el asistente).
    wzTop() {
        $('#wzPanel, .loy-wz').scrollTop(0);
    }

    /*  Lo que falta en un paso: { text, focus (el campo), at (el nivel) } o
        null. Las mismas reglas que typeFields y levelsInput del ctrl. */
    wzFail(step) {
        const w = this.wz;

        if (step === 0) return w.kind ? null : { text: this.wzUsesTemplates() ? 'Elige el tipo de tarjeta: toca uno.' : 'Elige cómo premia esta tarjeta: toca una de las 4 formas.' };
        if (step === 1) return this.tidy(w.name) ? null : { text: 'Escribe el nombre de la tarjeta.', focus: '#wzName' };
        if (step === 2) return w.design === 'image' && !this.wzImage('bg') ? { text: 'Sube la imagen de fondo o elige otro estilo.', focus: '#wzUpPick_bg' } : null;
        if (step !== 3) return null;

        if (w.kind === 'levels') return this.levelsFail();

        if (w.kind === 'stamps') {
            const s = this.stampValues();

            if (s.amount === null || s.amount <= 0)           return { text: 'Pon cuántos pesos dan un sello, por ejemplo 100.', focus: '#wzStampAmount' };
            if (s.goal === null || s.goal < 2 || s.goal > 20) return { text: 'Los sellos para el premio van de 2 a 20.', focus: '#wzStampGoal' };
            if (!s.reward)                                    return { text: 'Escribe el premio, por ejemplo «Café gratis».', focus: '#wzStampReward' };
            if (s.value === null || s.value <= 0)             return { text: 'Pon lo más que descuenta el premio, por ejemplo 45.', focus: '#wzStampValue' };

            return null;
        }

        const percent = this.percent(w.percent);

        if (percent === null) return { text: 'El porcentaje va de 0 a 100, con hasta 2 decimales.', focus: '#wzPercent' };
        if (percent <= 0)     return { text: w.kind === 'points' ? 'Elige cuánto da en puntos: toca un porcentaje o escribe otro.' : 'Elige cuánto descuenta: toca un porcentaje o escribe otro.', focus: '#wzPercent' };

        return null;
    }

    // Dice qué falta junto a los botones, abre el nivel donde está y marca el campo.
    wzError(bad) {
        if (bad.at !== undefined && bad.at !== this.levelAt) {
            this.levelAt = bad.at;
            this.wzPaintLadder();
            this.paintWizard();
        }

        const box = $('#wzError').text(bad.text).prop('hidden', false);

        this.replay(box[0], 'is-shake');

        let field = bad.focus ? $(bad.focus) : $();

        // Un select2: el foco va a su caja visible.
        if (field.hasClass('select2-hidden-accessible')) field = field.next('.select2').find('.select2-selection');

        if (!field.length) return;

        field.addClass('is-bad').trigger('focus');
        field[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    wzHideError() {
        $('#wzError').prop('hidden', true).text('');
        $('#wizardLoyalty .is-bad').removeClass('is-bad');
    }

    // «Cancelar» o «← Tarjetas»: si hay algo sin guardar, pregunta antes.
    async exitWizard() {
        if (!this.wz || this.saving) return;
        if (this.wzDirty() && !(await this.wzLeave())) return;

        this.closeWizard();
    }

    async wzLeave() {
        const r = await alert({
            icon:     'question',
            title:    '¿Salir sin guardar?',
            text:     'Lo que llevas de este tipo de tarjeta se pierde.',
            btn1:     true,
            btn1Text: 'Salir sin guardar',
            btn2:     true,
            btn2Text: 'Seguir aquí'
        });

        return Boolean(r && r.isConfirmed);
    }

    // «Atrás» del navegador: su paso del historial ya se fue; si se queda en el asistente, se vuelve a poner.
    async wizardPop() {
        const w = this.wz;

        if (!w) return;

        w.pushed = false;

        if (this.saving || (this.wzDirty() && !(await this.wzLeave()))) {
            if (!this.wz) return;

            history.pushState({ loyWizard: true }, '');
            this.wz.pushed = true;

            return;
        }

        this.closeWizard();
    }

    // Quita el asistente: el tablero vuelve como estaba, sin pedirlo otra vez.
    closeWizard() {
        const w = this.wz;

        if (!w) return;

        this.dropGiftPicker();
        ['bg', 'logo', 'header'].forEach((which) => { if (w[which].preview) URL.revokeObjectURL(w[which].preview); });
        $(window).off('popstate.loyWz');
        $(document).off('keydown.loyWz');
        $(`#wizard${this.PROJECT_NAME}`).off('.loyWz').empty();
        $(`#page${this.PROJECT_NAME}`).removeClass('is-wizard');

        this.wz     = null;
        this.levels = [];

        // El paso que se puso al abrir: que «Atrás» del navegador no regrese a un asistente cerrado.
        if (w.pushed && history.state && history.state.loyWizard) history.back();
    }

    // -- Tipos: los pasos --

    /*  Paso 1, a toda la pantalla (is-pick): las 4 formas de premiar, cada una
        con su tarjeta de muestra sobre lila (la pinta paintKinds), su nombre,
        su etiqueta, qué hace y un ejemplo. Un clic la elige: el mosaico se
        enmarca con la marca y lleva palomita. Doble clic elige y continúa. */
    /*  Paso 1. En un alta con tipos activos (Tipos de tarjeta), esos tipos
        (wzTemplates). Al editar, o si la empresa no tiene tipos activos, las 4
        formas de premiar. */
    wzKinds() {
        const w = this.wz;

        if (this.wzUsesTemplates()) return this.wzTemplates();

        return [
            this.wzHead(w.type ? 'Cómo premia' : 'Tipo de tarjeta', 'Elige cómo premia. En los siguientes pasos le pones nombre y la ajustas.'),
            $('<div>', { class: 'loy-wz-kinds', role: 'radiogroup', 'aria-label': 'Cómo premia la tarjeta' }).append(this.kinds().map((k, i) => $('<button>', {
                type:           'button',
                role:           'radio',
                class:          'loy-wz-kind' + (k.id === w.kind ? ' is-on' : ''),
                'aria-checked': String(k.id === w.kind),
                'data-act':     'kind',
                'data-kind':    k.id,
                style:          `--c:${k.color};--i:${i}`
            }).on('dblclick', () => this.wzNext()).append(
                $('<span>', { class: 'loy-wz-kind-fig' }).append($('<span>', { id: `wzKindFace${k.id}`, class: 'loy-wz-kind-face', 'aria-hidden': 'true', html: this.cardFace('type') })),
                $('<span>', { class: 'loy-wz-kind-top' }).append(
                    $('<span>', { class: 'loy-wz-kind-ic', html: `<i data-lucide="${k.icon}" class="w-4 h-4" aria-hidden="true"></i>` }),
                    $('<b>').text(k.name),
                    $('<span>', { class: 'loy-wz-kind-tag' }).text(k.tag)
                ),
                $('<span>', { class: 'loy-wz-kind-tx' }).text(k.text),
                $('<small>').text(k.example),
                $('<span>', { class: 'loy-wz-kind-ck', 'aria-hidden': 'true', html: '<i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>' })
            ))),
            w.type ? $('<p>', { class: 'loy-wz-tip' }).text('Si cambias cómo premia, las tarjetas que ya diste dan lo nuevo desde que guardes. Las ventas ya cobradas no cambian.') : null
        ];
    }

    // Un alta con tipos activos en Tipos de tarjeta: su paso 1 enseña esos tipos.
    wzUsesTemplates() {
        return Boolean(this.wz && !this.wz.type && (this.templates || []).length);
    }

    /*  Los tipos de la empresa, cada uno con su tarjeta de muestra, su forma
        de premiar y con qué arranca. Debajo, a dónde ir para cambiarlos (si
        el rol abre Tipos de tarjeta). Con menos de 4, centrados (is-few). */
    wzTemplates() {
        const w     = this.wz;
        const list  = this.templates;
        const admin = (dataInit.templates || []).includes('show');

        return [
            this.wzHead('Tipo de tarjeta', 'Elige el tipo: dice cómo premia y con qué arranca. En los siguientes pasos le pones nombre y la ajustas.'),
            $('<div>', { class: 'loy-wz-kinds' + (list.length < 4 ? ' is-few' : ''), role: 'radiogroup', 'aria-label': 'Tipo de tarjeta' }).append(list.map((t, i) => {
                const k = this.kindOf(t.kind) || this.kinds()[0];

                return $('<button>', {
                    type:           'button',
                    role:           'radio',
                    class:          'loy-wz-kind' + (t.id === w.template ? ' is-on' : ''),
                    'aria-checked': String(t.id === w.template),
                    'data-act':     'tpl',
                    'data-tpl':     t.id,
                    style:          `--c:${t.color};--i:${i}`
                }).on('dblclick', () => this.wzNext()).append(
                    $('<span>', { class: 'loy-wz-kind-fig' }).append($('<span>', { id: `wzTplFace${t.id}`, class: 'loy-wz-kind-face', 'aria-hidden': 'true', html: this.cardFace('type') })),
                    $('<span>', { class: 'loy-wz-kind-top' }).append(
                        $('<span>', { class: 'loy-wz-kind-ic', html: `<i data-lucide="${k.icon}" class="w-4 h-4" aria-hidden="true"></i>` }),
                        $('<b>').text(t.name),
                        $('<span>', { class: 'loy-wz-kind-tag' }).text(k.name)
                    ),
                    $('<span>', { class: 'loy-wz-kind-tx' }).text(k.text),
                    $('<small>').text(this.templateWhat(t)),
                    $('<span>', { class: 'loy-wz-kind-ck', 'aria-hidden': 'true', html: '<i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>' })
                );
            })),
            admin ? $('<p>', { class: 'loy-wz-tip is-center' }).append(document.createTextNode('Tus tipos se cambian en '), $('<a>', { href: 'tipos.php' }).text('Lealtad › Tipos de tarjeta'), document.createTextNode('.')) : null
        ];
    }

    /*  Elegir un tipo: la forma de premiar es la suya. Mientras no se haya
        llegado al paso donde se escribe, trae su nombre (paso 2) y su % (o, con
        niveles, el color del primer nivel; paso 4); el color, mientras no se
        elija otro en Diseño. Lo que ya se escribió no se pisa. */
    wzPickTemplate(id) {
        const w = this.wz;
        const t = (this.templates || []).find((x) => x.id === id);

        if (!t || !this.kindOf(t.kind)) return;

        w.template = t.id;
        w.kind     = t.kind;

        if (w.reached < 1) w.name = t.name;

        if (w.reached < 3) {
            if (t.kind === 'discount' || t.kind === 'points') w.percent = Number(t.percent) > 0 ? String(Number(t.percent)) : '';
            if (t.kind === 'levels') this.levels[0].color = t.color;
        }

        if (!w.colorSet) w.color = t.color;

        $('#wzPanel .loy-wz-kind').each((i, el) => $(el).toggleClass('is-on', Number(el.dataset.tpl) === id).attr('aria-checked', String(Number(el.dataset.tpl) === id)));

        this.wzHideError();
        this.wzTitle();
        this.wzSteps();
        this.paintWizard();

        if (window.lucide) lucide.createIcons();
    }

    wzPickKind(id) {
        const w = this.wz;
        const k = this.kindOf(id);

        if (!k) return;

        w.kind = id;

        // Un alta toma el color de la forma mientras no se elija otro.
        if (!w.colorSet) w.color = k.color;

        // Uno de antes con descuento y puntos: cada forma trae el porcentaje que tenía.
        if (w.legacy && (id === 'discount' || id === 'points')) w.percent = String(w.legacy[id]);

        $('#wzPanel .loy-wz-kind').each((i, el) => $(el).toggleClass('is-on', el.dataset.kind === id).attr('aria-checked', String(el.dataset.kind === id)));

        this.wzHideError();
        this.wzSteps();
        this.paintWizard();

        if (window.lucide) lucide.createIcons();
    }

    // Paso 2: el nombre, con ideas de un clic. El color va en el paso del diseño.
    wzName() {
        const w = this.wz;
        const k = this.kindOf(w.kind) || this.kinds()[0];

        return [
            this.wzHead('¿Cómo se llama esta tarjeta?', 'Así la ven tus cajeros en Vender y tus clientes en su tarjeta.'),
            this.wzInput({ f: 'name', id: 'wzName', label: 'Nombre', value: w.name, ph: `Ej. ${k.names[0]}`, max: 80, big: true }),
            $('<div>', { class: 'loy-wz-ideas' }).append($('<small>').text('Ideas:'), k.names.map((n) => $('<button>', { type: 'button', class: 'loy-wz-chip', 'data-act': 'name', 'data-name': n }).text(n)))
        ];
    }

    // Paso 4: lo que da, según la forma.
    wzBenefit() {
        if (this.wz.kind === 'stamps') return this.wzStamps();
        if (this.wz.kind === 'levels') return this.wzLevels();

        return this.wzPercentStep();
    }

    // Descuento o puntos: atajos de porcentaje (o el que se escriba) y un ejemplo en pesos.
    wzPercentStep() {
        const w      = this.wz;
        const points = w.kind === 'points';

        return [
            this.wzHead(points ? '¿Cuánto de cada compra va a su monedero?' : '¿Cuánto descuenta en cada compra?', points ? 'Lo que junta lo gasta pagando con «Monedero».' : 'Se aplica solo al leer la tarjeta en Vender.'),
            w.legacy ? $('<p>', { class: 'loy-legacy mb-[14px]' }).text(`Este tipo daba ${this.pct(w.legacy.discount)} de descuento y ${this.pct(w.legacy.points)} de puntos. Ahora una tarjeta da uno solo: el que elegiste en el paso 1.`) : null,
            this.wzPercent('percent', 'wzPercent', w.percent, points ? [3, 5, 8, 10] : [5, 10, 15, 20]),
            $('<p>', { id: 'wzExample', class: 'loy-wz-example' }).text(this.typeCaption(w.kind, this.percent(w.percent) || 0))
        ];
    }

    // Sellos: cada cuánto un sello, cuántos para el premio, el premio y su tope, y el dibujo del sello. Debajo, un ejemplo.
    wzStamps() {
        const s    = this.wz.stamp;
        const icon = $(this.csIconField({ id: 'wzStampIcon', value: s.icon, ph: 'Ej. coffee, star, cake-slice', inputClass: this.wzInputClass() }));

        icon.find('input').attr('data-f', 'stamp-icon');

        return [
            this.wzHead('¿Cómo junta sellos y qué se lleva?', 'Cuentan lo pagado, sin propina, monedero ni crédito. Los sellos no caducan.'),
            $('<div>', { class: 'loy-wz-grid' }).append(
                this.wzInput({ f: 'stamp-amount', id: 'wzStampAmount', label: 'Un sello por cada', value: s.amount, ph: '100', max: 9, mode: 'decimal', before: '$', help: 'De compra pagada.' }),
                this.wzInput({ f: 'stamp-goal', id: 'wzStampGoal', label: 'Sellos para el premio', value: s.goal, ph: '10', max: 2, mode: 'numeric', after: 'sellos', help: 'De 2 a 20.' }),
                this.wzInput({ f: 'stamp-reward', id: 'wzStampReward', label: 'El premio', value: s.reward, ph: 'Ej. Café gratis', max: 80, wide: true }),
                this.wzInput({ f: 'stamp-value', id: 'wzStampValue', label: 'El premio descuenta hasta', value: s.value, ph: '45', max: 9, mode: 'decimal', before: '$', help: 'Lo más que vale al canjearlo.' }),
                $('<div>', { class: 'loy-wz-field' }).append($('<label>', { for: 'wzStampIcon', class: 'loy-wz-label' }).text('Dibujo del sello'), icon)
            ),
            $('<p>', { id: 'wzExample', class: 'loy-wz-example' }).text(this.stampCaption(this.stampValues()))
        ];
    }

    /*  Niveles: cuántos hay y «Agregar nivel»; debajo, la escalera como lista
        (las dos las pinta wzPaintLadder). Con qué se llega (compras, visitas
        o lo que gasta) se elige dentro del nivel abierto (wzLevelBody). */
    wzLevels() {
        const name = this.tidy(this.wz.name);

        return [
            this.wzHead(name ? `Los niveles de ${name}` : 'Los niveles', 'Cada nivel pide compras, visitas o lo que gasta para llegar; el primero puede ser al darse de alta. El nombre se cambia ahí mismo; «Ajustar» abre lo demás.'),
            $('<div>', { id: 'wzLadderBar', class: 'loy-wz-lv-bar' }),
            $('<ol>', { id: 'wzLadder', class: 'loy-wz-ladder' })
        ];
    }

    // Con qué puede subir de nivel una tarjeta. unit: la palabra de sus metas; text: qué cuenta.
    metrics() {
        return [
            { id: 'sales',  icon: 'shopping-bag',   name: 'Compras',      text: 'Cada venta cuenta una.' },
            { id: 'visits', icon: 'calendar-check', name: 'Visitas',      text: 'Un día con compra = 1 visita.' },
            { id: 'spend',  icon: 'banknote',       name: 'Lo que gasta', text: 'Suma lo cobrado, sin centavos.' }
        ];
    }

    /*  Una meta en la medida de la tarjeta: «5 compras», «1 visita», «$5,000».
        metric: la de la tarjeta (en el asistente, la elegida). */
    goalText(value, metric = this.wz ? this.wz.metric : 'sales') {
        const n = Math.max(0, Math.floor(Number(value) || 0));

        if (metric === 'spend')  return '$' + n.toLocaleString('es-MX');
        if (metric === 'visits') return n === 1 ? '1 visita' : `${n} visitas`;

        return this.salesText(n);
    }

    // Con qué sube, en una frase: «con sus compras», «con sus visitas», «con lo que gasta».
    metricPhrase(metric = this.wz ? this.wz.metric : 'sales') {
        return { visits: 'con sus visitas', spend: 'con lo que gasta' }[metric] || 'con sus compras';
    }

    /*  Cambiar con qué sube: entre compras y visitas las metas se quedan;
        de ellas a pesos se multiplican por 100 (5 compras → $500) y de pesos
        a ellas se dividen, para que no queden en «$5». La escalera se repinta
        con sus palabras. */
    wzSetMetric(metric) {
        const was = this.wz.metric;

        if (!this.metrics().some((m) => m.id === metric) || was === metric) return;

        if (metric === 'spend' || was === 'spend') {
            this.levels.forEach((l) => {
                const text = String(l.min_sales).trim();

                if (/^\d+$/.test(text)) l.min_sales = String(metric === 'spend' ? Math.min(9999999, Number(text) * 100) : Math.round(Number(text) / 100));
            });
        }

        this.wz.metric = metric;

        this.wzHideError();
        this.wzPaintLadder();
        this.paintWizard();
    }

    /*  Paso 3: cómo se ve. La forma (horizontal o vertical), el estilo
        (sólido, degradado o una imagen de fondo), el color (con niveles,
        cada nivel lleva el suyo), la imagen de fondo (solo con «Imagen») y
        el logo y el encabezado (la franja de arriba de la página que abre el
        cliente), opcionales. Las opciones van en #wzDesign (wzPaintDesign): al
        cambiar una se repintan sin volver a deslizar el paso. */
    wzDesign() {
        return [
            this.wzHead('¿Cómo se ve tu tarjeta?', 'Elige su forma y su estilo. Tu logo, una imagen de fondo y un encabezado son opcionales.'),
            $('<div>', { id: 'wzDesign', class: 'loy-wz-design' })
        ];
    }

    wzPaintDesign() {
        const box = $('#wzDesign');

        if (!box.length) return;

        const w     = this.wz;
        const color = w.kind === 'levels' ? this.levelColor(this.levels[0]) : w.color;
        const bg    = this.wzImage('bg');
        const was   = box.find(':focus').attr('id');
        const shape = (id) => $('<span>', { class: `loy-wz-shape is-${id}`, 'aria-hidden': 'true' }).append($('<i>'), $('<i>'));
        const swatch = (id) => $('<span>', {
            class:         `loy-wz-swatch is-${id}` + (w.orient === 'vertical' ? ' is-v' : ''),
            style:         id === 'image' && bg ? `--img:url("${this.cssUrl(bg)}")` : null,
            'aria-hidden': 'true'
        }).append(id === 'image' && !bg ? $('<i>', { 'data-lucide': 'image', class: 'w-5 h-5' }) : null);

        // La cara: con su beneficio en grande, o formal (la marca arriba y el número abajo).
        const face = (id) => $('<span>', { class: `loy-wz-faceic is-${id}`, 'aria-hidden': 'true' }).append($('<i>'), $('<b>'));
        const code = (id) => $('<i>', { 'data-lucide': { qr: 'qr-code', barcode: 'barcode', both: 'scan-barcode' }[id], class: 'w-6 h-6', 'aria-hidden': 'true' });

        // El color va en el contenedor (--c): las muestras y el fondo de la miniatura del logo lo heredan y cambian con él (wzSetColor).
        box.css('--c', color).empty().append(
            this.wzBlock('Forma', this.wzOptions('orient', w.orient, 'Forma de la tarjeta', [
                ['horizontal', 'Horizontal', 'Como una de plástico'],
                ['vertical',   'Vertical',   'Como un pase del teléfono']
            ], shape)),
            this.wzBlock('Qué enseña', this.wzOptions('face', w.face, 'Qué enseña la tarjeta', [
                ['full',   'Su beneficio', 'El descuento, los sellos o el nivel, en grande'],
                ['formal', 'Formal',       'Solo la marca y el número; lo que da va abajo']
            ], face), 'Formal es para un lugar discreto (un hotel): la tarjeta no anuncia nada.'),
            this.wzBlock('Estilo', this.wzOptions('design', w.design, 'Estilo de la tarjeta', [
                ['solid',    'Sólido',    'Un solo color, limpio'],
                ['gradient', 'Degradado', 'Su color con brillo'],
                ['image',    'Imagen',    'Una foto de fondo']
            ], swatch)),
            w.design === 'image' ? this.wzBlock('Imagen de fondo', this.wzUpload('bg'), 'Se acomoda sola. Se ve mejor de 1000 × 630 px (o 630 × 1000 si es vertical). Un velo de su color deja leer la letra.') : null,
            w.kind === 'levels'
                ? $('<p>', { class: 'loy-wz-tip' }).text('El color va por nivel: cada nivel pinta la tarjeta con el suyo (lo eliges en el siguiente paso, «Los niveles»).')
                : this.wzBlock('Color', this.wzColors('color', w.color, this.colors), w.design === 'image' ? 'Con imagen de fondo, el color tiñe la imagen y pinta los sellos.' : ''),
            this.wzBlock('Logo (opcional)', this.wzUpload('logo'), 'Va arriba a la izquierda, en lugar del icono. Se ve mejor en PNG con fondo transparente.'),
            this.wzBlock('Encabezado (opcional)', this.wzUpload('header'), 'La franja de arriba de la página que abre tu cliente (su tarjeta y el registro). Se ve mejor de 1200 × 400 px.'),
            this.wzBlock('Código para el lector', this.wzOptions('code', w.code, 'Código de la tarjeta digital', [
                ['qr',      'QR',                'Para lectores de QR o la cámara'],
                ['barcode', 'Código de barras',  'Para lectores de solo barras'],
                ['both',    'Los dos',           'Sirve con cualquier lector']
            ], code), 'Lo enseña la tarjeta en el celular del cliente. Un lector de solo barras no lee QR. Las tarjetas impresas llevan los dos.')
        );

        if (window.lucide) lucide.createIcons();

        // El foco vuelve al botón que se tocó (repintar lo quita).
        if (was) $(`#${was}`).trigger('focus');
    }

    // Un bloque del diseño: su etiqueta, lo que se elige y una ayuda debajo.
    wzBlock(label, content, help = '') {
        return $('<div>', { class: 'loy-wz-field' }).append(
            $('<span>', { class: 'loy-wz-label' }).text(label),
            content,
            help ? $('<small>', { class: 'loy-wz-help' }).text(help) : null
        );
    }

    /*  Opciones en mosaicos (un radiogroup): arriba su dibujo (fig(id)), abajo
        su nombre y qué es; la elegida, enmarcada con la marca y palomita.
        act: 'orient' o 'design'; list: [[id, nombre, texto], ...]. */
    wzOptions(act, now, label, list, fig) {
        return $('<div>', { class: 'loy-wz-opts', role: 'radiogroup', 'aria-label': label }).append(list.map(([id, name, text]) => $('<button>', {
            type:           'button',
            id:             `wzOpt_${act}_${id}`,
            role:           'radio',
            class:          'loy-wz-opt' + (id === now ? ' is-on' : ''),
            'aria-checked': String(id === now),
            'data-act':     act,
            'data-v':       id
        }).append(
            $('<span>', { class: 'loy-wz-opt-fig' }).append(fig(id)),
            $('<span>', { class: 'loy-wz-opt-tx' }).append($('<b>').text(name), $('<small>').text(text)),
            $('<span>', { class: 'loy-wz-opt-ck', 'aria-hidden': 'true', html: '<i data-lucide="check" class="w-3.5 h-3.5"></i>' })
        )));
    }

    /*  Subir una imagen (which: 'bg', 'logo' o 'header'). Sin imagen: un
        recuadro punteado que se toca o donde se suelta el archivo. Con imagen:
        su miniatura, «Cambiar» y «Quitar». El selector de archivos va escondido
        (data-f img-file: lo recibe wzField). */
    wzUpload(which) {
        const img  = this.wz[which];
        const src  = this.wzImage(which);
        const logo = which === 'logo';
        const text = { bg: ['upload', 'Subir imagen de fondo', 'Tu imagen de fondo'], logo: ['image-plus', 'Subir logo', 'Tu logo'], header: ['panel-top', 'Subir encabezado', 'Tu encabezado'] }[which];
        const file = $('<input>', { type: 'file', id: `wzFile_${which}`, class: 'loy-wz-native', accept: 'image/png,image/jpeg,image/webp', tabindex: -1, 'aria-hidden': 'true', 'data-f': 'img-file', 'data-img': which });

        if (!src) {
            return $('<div>', { class: 'loy-wz-up', 'data-img': which }).append(file, $('<button>', { type: 'button', id: `wzUpPick_${which}`, class: 'loy-wz-up-pick', 'data-act': 'img-pick', 'data-img': which }).append(
                $('<span>', { class: 'loy-wz-up-ic', html: `<i data-lucide="${text[0]}" class="w-5 h-5" aria-hidden="true"></i>` }),
                $('<span>', { class: 'loy-wz-up-tx' }).append($('<b>').text(text[1]), $('<small>').text('Toca o suelta aquí la imagen · JPG, PNG o WebP'))
            ));
        }

        return $('<div>', { class: 'loy-wz-up has-img', 'data-img': which }).append(
            file,
            $('<span>', { class: 'loy-wz-up-thumb' + (logo ? ' is-logo' : '') }).append($('<img>', { src: src, alt: '' })),
            $('<span>', { class: 'loy-wz-up-tx' }).append($('<b>').text(text[2]), $('<small>').text(img.blob ? (img.name || 'Nueva') + ' · se sube al guardar' : 'La que ya tenía')),
            $('<span>', { class: 'loy-wz-up-acts' }).append(
                $('<button>', { type: 'button', id: `wzUpPick_${which}`, class: 'loy-act', 'data-act': 'img-pick', 'data-img': which, html: '<i data-lucide="refresh-cw" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>', { class: 'loy-act-text' }).text('Cambiar')),
                $('<button>', { type: 'button', class: 'loy-act is-danger', 'data-act': 'img-drop', 'data-img': which, html: '<i data-lucide="trash-2" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>', { class: 'loy-act-text' }).text('Quitar'))
            )
        );
    }

    // La imagen que se ve hoy (which: 'bg', 'logo' o 'header'): la nueva, la que ya tenía (si no se quitó) o ''.
    wzImage(which) {
        const img = this.wz ? this.wz[which] : null;

        if (!img) return '';

        return img.preview || (img.drop ? '' : img.saved);
    }

    // La forma (orient), el estilo (design), la cara (face) o el código (code) elegidos: se repintan las opciones y la tarjeta.
    wzSetLook(key, value) {
        const w     = this.wz;
        const valid = { orient: ['horizontal', 'vertical'], design: ['solid', 'gradient', 'image'], face: ['full', 'formal'], code: ['qr', 'barcode', 'both'] }[key] || [];

        if (!w || !valid.includes(value) || w[key] === value) return;

        w[key] = value;

        this.wzHideError();
        this.wzPaintDesign();
        this.paintWizard();
    }

    /*  Una imagen elegida o soltada: se achica en el navegador (el fondo a
        1400 px por su lado mayor, el encabezado a 1500, el logo a 600) y queda
        lista para subir al guardar. Elegir fondo deja el estilo en «Imagen». */
    async wzPickImage(which, file) {
        const w = this.wz;

        if (!w || !['bg', 'logo', 'header'].includes(which) || !file) return;

        if (!/^image\/(png|jpe?g|webp)$/i.test(file.type)) return this.wzError({ text: 'Esa imagen no sirve: usa una JPG, PNG o WebP.' });
        if (file.size > 15 * 1024 * 1024)                  return this.wzError({ text: 'Esa imagen pesa más de 15 MB: usa una más ligera.' });

        let blob = null;

        try {
            blob = await this.shrinkImage(file, { bg: 1400, header: 1500, logo: 600 }[which]);
        } catch (e) {
            return this.wzError({ text: 'No se pudo leer esa imagen. Prueba con otra.' });
        }

        if (!this.wz) return;
        if (blob.size > 2 * 1024 * 1024) return this.wzError({ text: 'Esa imagen sigue pesando más de 2 MB. Prueba con otra.' });

        const img = w[which];

        if (img.preview) URL.revokeObjectURL(img.preview);

        Object.assign(img, { blob: blob, preview: URL.createObjectURL(blob), name: file.name, drop: false });

        if (which === 'bg') w.design = 'image';

        this.wzHideError();
        this.wzPaintDesign();
        this.paintWizard();
    }

    // «Quitar»: la nueva se olvida; la que ya tenía se borra al guardar.
    wzDropImage(which) {
        const img = this.wz ? this.wz[which] : null;

        if (!img) return;
        if (img.preview) URL.revokeObjectURL(img.preview);

        Object.assign(img, { blob: null, preview: '', name: '', drop: Boolean(img.saved) });

        this.wzHideError();
        this.wzPaintDesign();
        this.paintWizard();
    }

    // Una imagen achicada a max px por su lado mayor, en WebP (PNG si el navegador no lo hace). Promesa con el Blob.
    shrinkImage(file, max) {
        return new Promise((resolve, reject) => {
            const url = URL.createObjectURL(file);
            const img = new Image();

            img.onload = () => {
                URL.revokeObjectURL(url);

                const scale  = Math.min(1, max / Math.max(img.naturalWidth, img.naturalHeight));
                const canvas = document.createElement('canvas');

                canvas.width  = Math.max(1, Math.round(img.naturalWidth * scale));
                canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
                canvas.getContext('2d').drawImage(img, 0, 0, canvas.width, canvas.height);
                canvas.toBlob((blob) => (blob ? resolve(blob) : reject(new Error('toBlob'))), 'image/webp', 0.86);
            };

            img.onerror = () => {
                URL.revokeObjectURL(url);
                reject(new Error('decode'));
            };

            img.src = url;
        });
    }

    // Una dirección lista para url("…") en un style (sin comillas ni saltos que lo rompan).
    cssUrl(url) {
        return String(url || '').replace(/["\\\r\n]/g, '');
    }

    // Paso 5: lo elegido en cuatro renglones, cada uno con «Cambiar» (lleva a su paso); con niveles, la escalera entera. Abajo, cómo funciona.
    wzReview() {
        const w       = this.wz;
        const k       = this.kindOf(w.kind) || this.kinds()[0];
        const name    = this.tidy(w.name);
        const levels  = w.kind === 'levels';
        const benefit = this.wzBenefitText();
        const out     = [
            this.wzHead(w.type ? 'Revisa y guarda los cambios' : 'Revisa y guarda', 'Así queda. Si algo no va, toca «Cambiar».'),
            $('<div>', { class: 'loy-wz-sum' }).append(
                this.wzRow(0, k.icon, 'Cómo premia', k.name, k.text),
                this.wzRow(1, 'type', 'Nombre', name || 'Sin nombre'),
                this.wzRow(2, 'palette', 'Diseño', this.wzLookText(), [this.wzImage('logo') ? 'Con tu logo' : 'Sin logo: lleva el icono', this.wzImage('header') ? 'con encabezado' : '', levels ? 'el color va por nivel' : ''].filter(Boolean).join(' · ') + '.', levels ? '' : w.color),
                this.wzRow(3, levels ? 'trophy' : 'sparkles', k.step, benefit[0], benefit[1])
            )
        ];

        if (levels) {
            out.push(
                $('<div>', { class: 'loy-tiers loy-wz-tiers' }).append(this.levels.map((l, i) => this.tierEl({ name: this.tidy(l.name) || `Nivel ${i + 1}`, color: this.levelColor(l), from: this.levelFrom(l, true), perk: this.levelPerk(l) }, i, this.levels.length))),
                $('<ul>', { class: 'loy-wz-lines' }).append(this.levels.map((l, i) => $('<li>', { style: `--c:${this.levelColor(l)}` }).append(
                    $('<i>', { 'aria-hidden': 'true' }),
                    $('<b>').text(this.tidy(l.name) || `Nivel ${i + 1}`),
                    $('<span>').text(`${this.levelFrom(l)} · ${this.levelPerk(l)}` + (l.benefit === 'gift' && l.gift_items.length ? ` (${this.giftItemsText(l.gift_items)})` : ''))
                )))
            );
        }

        out.push($('<p>', { class: 'loy-wz-tip' }).text(this.kindNote(w.kind)));

        if (w.type && levels) out.push($('<p>', { class: 'loy-wz-tip is-warn' }).text('Al guardar, las tarjetas de este tipo quedan en el nivel que les toca por sus compras.'));

        return out;
    }

    // Lo que da, en dos líneas: [lo elegido, un ejemplo o el detalle].
    wzBenefitText() {
        const w = this.wz;

        if (w.kind === 'levels') return [`${this.levels.length} niveles: ${this.levels.map((l, i) => this.tidy(l.name) || `Nivel ${i + 1}`).join(' → ')}`, `Sube sola de nivel ${this.metricPhrase()}.`];

        if (w.kind === 'stamps') {
            const s = this.stampValues();

            return [this.stampRule(s.amount || 0, s.goal || 0, s.reward), s.value > 0 ? `El premio descuenta hasta ${money(s.value)}.` : ''];
        }

        const percent = this.percent(w.percent) || 0;

        return [w.kind === 'points' ? `${this.pct(percent)} de cada compra a su monedero` : `${this.pct(percent)} de descuento en cada compra`, this.typeCaption(w.kind, percent)];
    }

    // El diseño en corto: «Sólido · Horizontal», «Formal · Degradado · Vertical · Código de barras».
    wzLookText() {
        const w    = this.wz;
        const code = { barcode: 'Código de barras', both: 'QR y código de barras' }[w.code] || 'QR';

        return `${w.face === 'formal' ? 'Formal · ' : ''}${{ solid: 'Sólido', gradient: 'Degradado', image: 'Imagen de fondo' }[w.design]} · ${w.orient === 'vertical' ? 'Vertical' : 'Horizontal'} · ${code}`;
    }

    // Un renglón del resumen: icono, qué es, lo elegido (con la muestra de su color, si lleva) y «Cambiar».
    wzRow(step, icon, label, value, sub = '', color = '') {
        return $('<div>', { class: 'loy-wz-row' }).append(
            $('<span>', { class: 'loy-wz-row-ic', html: `<i data-lucide="${icon}" class="w-4 h-4" aria-hidden="true"></i>` }),
            $('<span>', { class: 'loy-wz-row-tx' }).append(
                $('<small>').text(label),
                $('<b>').append(color ? $('<i>', { class: 'loy-wz-dot', style: `--c:${color}`, 'aria-hidden': 'true' }) : null, document.createTextNode(value)),
                sub ? $('<span>').text(sub) : null
            ),
            $('<button>', { type: 'button', class: 'loy-act', 'data-act': 'go', 'data-step': step, 'aria-label': `Cambiar: ${label}` }).append($('<span>', { class: 'loy-act-text' }).text('Cambiar'))
        );
    }

    // -- Tipos: los campos del asistente --

    // Las clases de los campos de csModal: el mismo alto, borde y anillo de la marca.
    wzInputClass() {
        return 'loy-wz-input w-full text-sm text-gray-800 bg-[#fff] border-[1px] border-gray-300 rounded-lg px-[12px] py-2 focus:outline-none focus:border-blue-600 focus:ring-2 focus:ring-blue-600/15';
    }

    // Un campo con su unidad a un lado: «$ [100]» o «[10] %».
    wzBox(input, before = '', after = '') {
        if (!before && !after) return input;

        return $('<div>', { class: 'loy-wz-unit' }).append(before ? $('<span>').text(before) : null, input, after ? $('<span>').text(after) : null);
    }

    /*  Un campo con su etiqueta y su ayuda. o: f (el dato que escribe), id,
        label, value, ph, max (cuántas letras), mode (inputmode), before / after
        (la unidad), help, wide (a todo lo ancho de la rejilla) y big. */
    wzInput(o) {
        const input = $('<input>', {
            type:         'text',
            id:           o.id,
            class:        this.wzInputClass() + (o.big ? ' is-big' : ''),
            value:        o.value,
            placeholder:  o.ph || '',
            maxlength:    o.max || 80,
            inputmode:    o.mode || 'text',
            autocomplete: 'off',
            spellcheck:   'false',
            'data-f':     o.f
        });

        return $('<div>', { class: 'loy-wz-field' + (o.wide ? ' is-wide' : '') }).append(
            $('<label>', { for: o.id, class: 'loy-wz-label' }).text(o.label),
            this.wzBox(input, o.before, o.after),
            o.help ? $('<small>', { class: 'loy-wz-help' }).text(o.help) : null
        );
    }

    // Los atajos de porcentaje y el campo para otro. f: el dato que escribe ('percent' o 'lv-percent'); id: el del campo.
    wzPercent(f, id, value, quick) {
        const now = this.percent(value);

        return $('<div>', { class: 'loy-wz-pcts' }).append(
            quick.map((n) => $('<button>', { type: 'button', class: 'loy-wz-pct' + (now === n ? ' is-on' : ''), 'data-act': 'pct', 'data-pct': n, 'aria-pressed': String(now === n) }).text(`${n} %`)),
            $('<span>', { class: 'loy-wz-or' }).text('u otro:'),
            this.wzBox($('<input>', { type: 'text', id: id, class: this.wzInputClass(), value: value, placeholder: '0', maxlength: 6, inputmode: 'decimal', autocomplete: 'off', 'aria-label': 'Porcentaje', 'data-f': f }), '', '%')
        );
    }

    wzMarkPcts(box, value) {
        const now = this.percent(value);

        box.find('button.loy-wz-pct').each((i, el) => {
            const on = Number(el.dataset.pct) === now;

            $(el).toggleClass('is-on', on).attr('aria-pressed', String(on));
        });
    }

    /*  Colores rápidos y «Otro color» (abre el selector del navegador,
        escondido al lado). act: 'color' (el del tipo) o 'lv-color' (el del
        nivel abierto); el selector escribe en `${act}-pick`. */
    wzColors(act, current, list) {
        const box = $('<div>', { class: 'loy-colores' }).append(
            list.map((c) => $('<button>', { type: 'button', class: 'loy-color', 'data-act': act, 'data-color': c, style: `background-color:${c}`, 'aria-label': `Color ${c}`, 'aria-pressed': 'false' })),
            $('<button>', { type: 'button', class: 'loy-color-other', 'data-act': 'color-other', 'aria-pressed': 'false' }).append($('<span>', { class: 'loy-color-other-dot', 'aria-hidden': 'true' }), document.createTextNode('Otro color')),
            $('<input>', { type: 'color', class: 'loy-wz-native', value: hex6(current), tabindex: -1, 'aria-hidden': 'true', 'data-f': `${act}-pick` })
        );

        this.wzMarkColors(box, current);

        return box;
    }

    // Marca el color elegido; uno que no está en los rápidos marca «Otro color» y su punto lo muestra.
    wzMarkColors(box, color) {
        let known = false;

        box.find('button.loy-color').each((i, el) => {
            const on = String(el.dataset.color).toUpperCase() === color;

            known = known || on;
            $(el).toggleClass('is-active', on).attr('aria-pressed', String(on));
        });

        box.find('button.loy-color-other').toggleClass('is-active', !known).attr('aria-pressed', String(!known)).css('--loy-pick', known ? '' : color);
    }

    // Un color elegido: el del tipo o el del nivel abierto (también su renglón de la escalera).
    wzSetColor(act, color, box) {
        if (!/^#[0-9A-F]{6}$/.test(color)) return;

        if (act === 'lv-color') {
            this.levelNow().color = color;
            this.wzLevelHead(this.levelAt);
        } else {
            this.wz.color    = color;
            this.wz.colorSet = true;
        }

        this.wzMarkColors(box, color);
        box.find('input[type="color"]').val(hex6(color));

        // En «Diseño», las muestras de forma y estilo toman el color nuevo.
        if (act === 'color') $('#wzDesign').css('--c', color);

        this.paintWizard();
    }

    // Las iniciales de un nombre, como las de tarjeta.php cuando la tienda no tiene logo: «Reginas Cuarta» → «RC».
    initials(name) {
        const out = this.tidy(name).split(' ').slice(0, 2).map((word) => word.charAt(0).toUpperCase()).join('');

        return out || '?';
    }

    // Sin espacios de más: «  Cliente   VIP » → «Cliente VIP».
    tidy(text) {
        return String(text || '').trim().replace(/\s+/g, ' ');
    }

    // -- Tipos: los niveles --

    /*  La escalera del paso 4. Arriba, cuántos niveles hay y «Agregar nivel»
        (hasta 8). Debajo, cada nivel un renglón con su número del color del
        nivel, su nombre en un campo (se renombra ahí mismo, sin abrirlo),
        desde cuándo y qué da; «Ajustar» (o un clic en el renglón) lo abre
        para lo demás y otro clic lo contrae (uno abierto a la vez:
        this.levelAt; -1 = todos contraídos). */
    wzPaintLadder() {
        const ladder = $('#wzLadder');

        if (!ladder.length) return;

        this.dropGiftPicker();
        ladder.empty();

        const full = this.levels.length >= 8;

        $('#wzLadderBar').empty().append(
            $('<span>').text(full ? `${this.levels.length} niveles: es el máximo` : `${this.levels.length} niveles · hasta 8`),
            $('<button>', { type: 'button', class: 'loy-act is-strong', 'data-act': 'lv-add', disabled: full, html: '<i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>', { class: 'loy-act-text' }).text('Agregar nivel'))
        );

        this.levels.forEach((l, i) => {
            const open = i === this.levelAt;
            const item = $('<li>', { class: 'loy-wz-lv' + (open ? ' is-open' : ''), 'data-i': i }).append(
                $('<div>', { class: 'loy-wz-lv-head' }).append(
                    $('<span>', { class: 'loy-wz-lv-n', 'aria-hidden': 'true' }).text(i + 1),
                    $('<span>', { class: 'loy-wz-lv-tx' }).append(
                        $('<input>', {
                            type:         'text',
                            id:           `wzLvName${i}`,
                            class:        'loy-wz-lv-name',
                            value:        l.name,
                            maxlength:    80,
                            autocomplete: 'off',
                            spellcheck:   'false',
                            placeholder:  `Nivel ${i + 1}`,
                            'aria-label': `Nombre del nivel ${i + 1}`,
                            'data-f':     'lv-row-name',
                            'data-i':     i,
                            'data-enter': 'blur'
                        }),
                        $('<small>')
                    ),
                    $('<button>', { type: 'button', class: 'loy-wz-lv-more', 'data-act': 'lv-open', 'data-i': i, 'aria-expanded': String(open) }).append(
                        $('<span>').text(open ? 'Cerrar' : 'Ajustar'),
                        $('<i>', { 'data-lucide': open ? 'chevron-up' : 'chevron-down', class: 'w-4 h-4', 'aria-hidden': 'true' })
                    )
                )
            );

            if (open) item.append(this.wzLevelBody(l, i));

            ladder.append(item);
            this.wzLevelHead(i);
        });

        this.giftPicker();
        this.paintGiftItems(false);

        if (window.lucide) lucide.createIcons();
    }

    // El renglón de un nivel: su color, desde cuándo y qué da (se repinta mientras se escribe). El nombre es su campo: no se toca mientras se escribe en él.
    wzLevelHead(i) {
        const l    = this.levels[i];
        const item = $(`#wzLadder > .loy-wz-lv[data-i="${i}"]`);

        if (!l || !item.length) return;

        const name = item.find('.loy-wz-lv-name');

        item.css('--c', this.levelColor(l));
        item.find('.loy-wz-lv-n').attr('data-ink', this.inkOf(this.levelColor(l)));
        item.find('.loy-wz-lv-tx small').text(`${this.levelFrom(l)} · ${this.levelPerk(l)}`);

        if (!name.is(':focus')) name.val(l.name);
    }

    /*  Lo que se cambia de un nivel abierto (el nombre va en su renglón), en
        dos renglones de dos columnas para que quepa entero en la pantalla:
          - Para llegar: cómo (compras, visitas o lo que gasta: es de la
            tarjeta, la misma en todos sus niveles) | con cuántas (también el
            primero: 0 = al darse de alta; con más, no da nada hasta cumplirlas).
          - Qué da (descuento, puntos o un regalo) | cuánto (o el nombre del
            regalo); debajo, el ejemplo en pesos o los productos del regalo.
        Abajo, el color y, con más de 2 niveles, «Quitar este nivel».
        Con poco ancho (loylv) las columnas se apilan. */
    wzLevelBody(l, i) {
        const prev   = this.levels[i - 1];
        const give   = l.benefit;
        const gives  = [{ id: 'discount', icon: 'badge-percent', name: 'Descuento' }, { id: 'points', icon: 'star', name: 'Puntos' }, { id: 'gift', icon: 'gift', name: 'Un regalo' }];
        const metric = this.metrics().find((m) => m.id === this.wz.metric) || this.metrics()[0];
        const help   = !prev ? '0 = al darse de alta.' : `Más que ${this.tidy(prev.name) || 'el anterior'} (${Number(prev.min_sales) > 0 ? this.goalText(prev.min_sales) : 'al alta'}).`;
        const label  = (text) => $('<span>', { class: 'loy-wz-label' }).text(text);

        return $('<div>', { class: 'loy-wz-lv-body' }).append(
            $('<div>', { class: 'loy-wz-lv-row is-min' }).append(
                $('<div>', { class: 'loy-wz-field' }).append(
                    label('¿Cómo llega a este nivel?'),
                    this.wzRadios('lv-metric', 'metric', this.metrics(), metric.id, 'Cómo llega al nivel'),
                    $('<small>', { class: 'loy-wz-help' }).text(`${metric.text} Igual en todos los niveles.`)
                ),
                metric.id === 'spend'
                    ? this.wzInput({ f: 'lv-min', id: 'wzLvMin', label: '¿Con cuánto?', value: l.min_sales, ph: prev ? String((Number(prev.min_sales) || 0) + 500) : '0', max: 7, mode: 'numeric', before: '$', help: help })
                    : this.wzInput({ f: 'lv-min', id: 'wzLvMin', label: '¿Con cuántas?', value: l.min_sales, ph: prev ? String((Number(prev.min_sales) || 0) + 5) : '0', max: 4, mode: 'numeric', after: metric.id === 'visits' ? 'visitas' : 'compras', help: help })
            ),
            $('<div>', { class: 'loy-wz-lv-row' }).append(
                $('<div>', { class: 'loy-wz-field' }).append(label('¿Qué le da?'), this.wzRadios('lv-give', 'give', gives, give, 'Qué da el nivel')),
                give === 'gift'
                    ? this.wzInput({ f: 'lv-gift-name', id: 'wzGiftName', label: 'Nombre del regalo', value: l.gift_name, ph: 'Ej. Pastel chico, Kit VIP', max: 80 })
                    : $('<div>', { class: 'loy-wz-field' }).append(
                        label(give === 'points' ? '¿Cuánto da en puntos?' : '¿Cuánto descuenta?'),
                        this.wzPercent('lv-percent', 'wzLvPercent', l.percent, give === 'points' ? [3, 5, 8, 10] : [5, 10, 15, 20])
                    )
            ),
            give === 'gift' ? this.wzGift() : $('<p>', { id: 'wzLvExample', class: 'loy-wz-example' }).text(this.typeCaption(give, this.percent(l.percent) || 0)),
            $('<div>', { class: 'loy-wz-lv-foot' }).append(
                $('<div>', { class: 'loy-wz-lv-color' }).append(label('Color'), this.wzColors('lv-color', this.levelColor(l), this.levelColors())),
                this.levels.length > 2
                    ? $('<button>', { type: 'button', class: 'loy-act is-danger', 'data-act': 'lv-drop', html: '<i data-lucide="trash-2" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>', { class: 'loy-act-text' }).text('Quitar este nivel'))
                    : null
            )
        );
    }

    /*  Botones de una sola opción del nivel abierto (cómo llega, qué da).
        act: la acción; key: el data-<key> que lleva el id; list: [{ id, icon,
        name }]; on: el elegido; aria: para el lector de pantalla. */
    wzRadios(act, key, list, on, aria) {
        return $('<div>', { class: 'loy-wz-give', role: 'radiogroup', 'aria-label': aria }).append(list.map((o) => $('<button>', {
            type:           'button',
            role:           'radio',
            class:          'loy-wz-give-b' + (o.id === on ? ' is-on' : ''),
            'aria-checked': String(o.id === on),
            'data-act':     act,
            [`data-${key}`]: o.id,
            html:           `<i data-lucide="${o.icon}" class="w-4 h-4" aria-hidden="true"></i>`
        }).append($('<span>').text(o.name))));
    }

    // Lo que da el nivel abierto: cambia los campos de abajo (el porcentaje o el regalo) y deja el cursor en el primero.
    wzLevelGive(give) {
        const l = this.levelNow();

        if (!['discount', 'points', 'gift'].includes(give) || l.benefit === give) return;

        l.benefit = give;

        this.wzPaintLadder();
        this.paintWizard();

        $(give === 'gift' ? '#wzGiftName' : '#wzLvPercent').trigger('focus');
    }

    // Lo que da un nivel, corto: «10 % de descuento», «5 % en puntos», «Regalo: Pastel chico» (o qué le falta).
    levelPerk(l) {
        if (l.benefit === 'gift') return this.tidy(l.gift_name) ? `Regalo: ${this.tidy(l.gift_name)}` : 'Un regalo (falta su nombre)';

        const percent = this.percent(l.percent);

        if (!percent) return l.benefit === 'points' ? 'Puntos (falta el %)' : 'Descuento (falta el %)';

        return l.benefit === 'points' ? `${this.pct(percent)} en puntos` : `${this.pct(percent)} de descuento`;
    }

    // La escalera con que empieza un tipo nuevo: Bronce al darse de alta, Plata con 5 compras y Oro con 10 (10, 15 y 20 % de descuento).
    firstLevels() {
        this.levels = [];

        [[0, '10'], [5, '15'], [10, '20']].forEach(([min, percent], i) => this.levels.push(Object.assign(this.newLevel(i, min), { percent: percent })));

        return this.levels;
    }

    // Los colores con que nacen los niveles nuevos: bronce, plata, oro y después otros de la paleta.
    levelColors() {
        return ['#B45309', '#64748B', '#CA8A04', '#7C3AED', '#0891B2', '#DB2777', '#059669', '#111827'];
    }

    /*  Un nivel nuevo de la escalera. i: su lugar (para el color); min: sus
        compras para llegar. Se llama Bronce, Plata, Oro, Platino o Diamante (el
        primero que no esté usado) y, después, «Nivel 6»… */
    newLevel(i, min) {
        const used = new Set((this.levels || []).map((l) => this.tidy(l.name).toLowerCase()));
        const name = ['Bronce', 'Plata', 'Oro', 'Platino', 'Diamante'].find((n) => !used.has(n.toLowerCase())) || `Nivel ${i + 1}`;

        return { id: 0, name: name, color: this.levelColors()[i % 8], min_sales: String(min), benefit: 'discount', percent: '', gift_name: '', gift_items: [] };
    }

    // Un nivel guardado (typeFormRow del ctrl) como lo usa el editor.
    editLevel(l, i) {
        return {
            id:         Number(l.id) || 0,
            name:       String(l.name || ''),
            color:      /^#[0-9A-Fa-f]{6}$/.test(String(l.color || '')) ? String(l.color).toUpperCase() : this.levelColors()[i % 8],
            min_sales:  String(Number(l.min_sales) || 0),
            benefit:    ['points', 'gift'].includes(l.benefit) ? l.benefit : 'discount',
            percent:    Number(l.percent) > 0 ? String(Number(l.percent)) : '',
            gift_name:  String(l.gift_name || ''),
            gift_items: (l.gift_items || []).map((g) => ({ product_id: Number(g.product_id), qty: Number(g.qty) || 1, name: String(g.name || ''), price: Number(g.price) || 0 }))
        };
    }

    // El nivel abierto en la escalera del asistente (uno vacío si no hay: los campos del regalo lo leen sin niveles).
    levelNow() {
        return (this.levels || [])[this.levelAt] || { gift_items: [] };
    }

    // El color de un nivel si es válido; si no, el celeste.
    levelColor(l) {
        return /^#[0-9A-Fa-f]{6}$/.test(String(l.color || '')) ? String(l.color).toUpperCase() : this.defaultColor();
    }

    // La meta más grande que admite un nivel en la medida elegida: 9,999 compras o visitas; $9,999,999.
    levelMax() {
        return this.wz && this.wz.metric === 'spend' ? 9999999 : 9999;
    }

    // Desde cuándo llega, en la medida de la tarjeta: «Al darse de alta», «Desde 5 visitas», «Desde $5,000» (short: «Al alta», «Desde 5», «Desde $5,000»).
    levelFrom(l, short = false) {
        const text  = String(l.min_sales === undefined ? '' : l.min_sales).trim();
        const spend = this.wz && this.wz.metric === 'spend';

        if (!/^\d+$/.test(text) || Number(text) > this.levelMax()) return short ? 'Sin meta' : 'Falta lo que pide para llegar';
        if (Number(text) === 0) return short ? 'Al alta' : 'Al darse de alta';

        return short && !spend ? `Desde ${Number(text)}` : `Desde ${this.goalText(text)}`;
    }

    // «Agregar nivel»: al final, un paso arriba del último (5 compras o visitas, o $500), y queda abierto con su nombre (en su renglón) listo para cambiarlo.
    addLevel() {
        if (this.levels.length >= 8) return this.wzError({ text: 'Una escalera admite hasta 8 niveles.' });

        const last = String(this.levels[this.levels.length - 1].min_sales).trim();
        const top  = /^\d+$/.test(last) ? Number(last) : 0;
        const step = this.wz.metric === 'spend' ? 500 : 5;

        this.levels.push(this.newLevel(this.levels.length, Math.min(this.levelMax(), top + step)));
        this.levelAt = this.levels.length - 1;

        this.wzPaintLadder();
        this.paintWizard();

        $(`#wzLvName${this.levelAt}`).trigger('focus').trigger('select');
    }

    /*  «Quitar este nivel»: se va al guardar (sus tarjetas pasan al que les
        toque). Uno ya guardado pregunta antes. Siempre quedan al menos 2; si se
        quita el primero, el que queda primero conserva sus compras. */
    async dropLevel() {
        if (this.levels.length <= 2) return this.wzError({ text: 'Una escalera lleva al menos 2 niveles.' });

        const l = this.levelNow();

        if (l.id) {
            const r = await alert({
                icon:     'question',
                title:    `¿Quitar el nivel ${this.tidy(l.name) || this.levelAt + 1}?`,
                text:     `Al guardar, sus tarjetas pasan al nivel que les toque ${this.metricPhrase()}.`,
                btn1:     true,
                btn1Text: 'Quitar',
                btn2:     true,
                btn2Text: 'Cancelar'
            });

            if (!r || !r.isConfirmed || !this.wz) return;
        }

        this.levels.splice(this.levelAt, 1);
        this.levelAt = Math.min(this.levelAt, this.levels.length - 1);

        this.wzPaintLadder();
        this.paintWizard();
    }

    /*  Lo que falta o está mal en la escalera: { at (el nivel), text, focus } o
        null. Van en orden: el primero puede ser al darse de alta (0) y cada
        uno pide más que el anterior, en la medida elegida (compras, visitas o
        pesos). Las mismas reglas que levelsInput del ctrl. */
    levelsFail() {
        const names = new Set();
        const max   = this.levelMax();
        const what  = this.wz.metric === 'spend' ? 'cuánto gastado' : (this.wz.metric === 'visits' ? 'cuántas visitas' : 'cuántas compras');

        for (let i = 0; i < this.levels.length; i++) {
            const l     = this.levels[i];
            const prev  = this.levels[i - 1];
            const name  = this.tidy(l.name);
            const label = name ? `El nivel ${name}` : `El nivel ${i + 1}`;
            const min   = String(l.min_sales).trim();
            const ok    = /^\d+$/.test(min) && Number(min) <= max;

            if (!name)                         return { at: i, text: `Escribe el nombre del nivel ${i + 1}.`, focus: `#wzLvName${i}` };
            if (names.has(name.toLowerCase())) return { at: i, text: `Hay dos niveles llamados ${name}: cada uno lleva su propio nombre.`, focus: `#wzLvName${i}` };

            if (!prev && !ok)                                   return { at: i, text: `${label}: escribe con ${what} llega (0 = al darse de alta).`, focus: '#wzLvMin' };
            if (prev && (!ok || Number(min) < 1))               return { at: i, text: `${label}: escribe con ${what} llega (de 1 a ${this.goalText(max).replace(/ .*/, '')}).`, focus: '#wzLvMin' };
            if (prev && Number(min) <= Number(prev.min_sales)) return { at: i, text: `${label} pide más que ${this.tidy(prev.name)}: pon más de ${this.goalText(prev.min_sales)}.`, focus: '#wzLvMin' };

            if (l.benefit === 'gift') {
                if (!this.tidy(l.gift_name)) return { at: i, text: `${label}: escribe el nombre del regalo, por ejemplo «Pastel chico de cortesía».`, focus: '#wzGiftName' };
                if (!l.gift_items.length)    return { at: i, text: `${label}: agrega al menos un producto al regalo (uno es cortesía; varios, un kit).`, focus: '#wzGiftProduct' };
            } else {
                const percent = this.percent(l.percent);

                if (percent === null || percent <= 0) return { at: i, text: `${label}: elige cuánto ${l.benefit === 'points' ? 'da en puntos' : 'descuenta'}, mayor a 0 % y hasta 100 %.`, focus: '#wzLvPercent' };
            }

            names.add(name.toLowerCase());
        }

        return null;
    }

    // -- Tipos: el regalo de un nivel --

    // Los productos del regalo de un nivel, del catálogo (uno = cortesía; varios = kit), con lo que vale hoy. Su nombre va arriba, junto a «¿Qué le da?».
    wzGift() {
        const picker = this.giftProducts.length
            ? $('<div>', { class: 'loy-wz-gift-add' }).append(
                $('<select>', { id: 'wzGiftProduct', class: this.wzInputClass(), 'aria-label': 'Producto del regalo' }).append(
                    $('<option>', { value: '' }).text('Busca un producto'),
                    this.giftProducts.map((p) => $('<option>', { value: p.id }).text(p.valor))
                ),
                this.wzBox($('<input>', { type: 'text', id: 'wzGiftQty', class: this.wzInputClass(), value: '1', maxlength: 2, inputmode: 'numeric', autocomplete: 'off', 'aria-label': 'Piezas', 'data-enter': 'gift-add' }), '', 'pzas'),
                $('<button>', { type: 'button', class: 'loy-act is-strong', 'data-act': 'gift-add', html: '<i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>', { class: 'loy-act-text' }).text('Agregar'))
            )
            : $('<p>', { class: 'loy-wz-fixed' }).text('Esta sucursal no tiene productos en su catálogo para regalar.');

        return $('<div>', { class: 'loy-wz-gift' }).append(
            $('<div>', { class: 'loy-wz-field' }).append($('<span>', { class: 'loy-wz-label' }).text('¿Qué productos lleva?'), picker),
            $('<ul>', { id: 'wzGiftList', class: 'loy-gift-list' }),
            $('<p>', { id: 'wzGiftWorth', class: 'loy-wz-example' })
        );
    }

    // El buscador de productos del regalo: select2 (si la página lo cargó), con su lista dentro del asistente.
    giftPicker() {
        const select = $('#wzGiftProduct');

        if (!select.length || !$.fn.select2) return;

        select.select2({ dropdownParent: $('.loy-wz'), width: '100%', placeholder: 'Busca un producto', allowClear: true });
    }

    dropGiftPicker() {
        const select = $('#wzGiftProduct');

        if (select.length && $.fn.select2 && select.hasClass('select2-hidden-accessible')) select.select2('destroy');
    }

    // Suma el producto elegido con sus piezas al regalo del nivel abierto. Si ya está, le suma piezas (hasta 20).
    addGiftItem() {
        const items   = this.levelNow().gift_items;
        const id      = Number($('#wzGiftProduct').val()) || 0;
        const qtyText = String($('#wzGiftQty').val() || '').trim();
        const qty     = /^\d{1,2}$/.test(qtyText) ? Number(qtyText) : 0;
        const product = this.giftProducts.find((p) => Number(p.id) === id);

        if (!product)            return this.wzError({ text: 'Elige el producto del regalo.', focus: '#wzGiftProduct' });
        if (qty < 1 || qty > 20) return this.wzError({ text: 'Las piezas van de 1 a 20.', focus: '#wzGiftQty' });

        const had = items.find((i) => i.product_id === id);

        if (had) {
            if (had.qty + qty > 20) return this.wzError({ text: `${had.name} ya lleva ${had.qty}: el regalo admite hasta 20 piezas de cada producto.`, focus: '#wzGiftQty' });

            had.qty += qty;
        } else {
            if (items.length >= 10) return this.wzError({ text: 'El regalo admite hasta 10 productos distintos.' });

            items.push({ product_id: id, qty: qty, name: String(product.name || ''), price: Number(product.price) || 0 });
        }

        $('#wzGiftProduct').val('').trigger('change');
        $('#wzGiftQty').val(1);

        this.wzHideError();
        this.paintGiftItems();
    }

    dropGiftItem(id) {
        const l = this.levelNow();

        l.gift_items = l.gift_items.filter((i) => i.product_id !== id);
        this.paintGiftItems();
    }

    /*  La lista del regalo del nivel abierto: cada producto con sus piezas y su
        precio de hoy, y debajo lo que vale. 1 producto = cortesía; varios = kit.
        paint = false: no repinta la tarjeta ni el renglón (lo hace quien llama). */
    paintGiftItems(paint = true) {
        const list = $('#wzGiftList');

        if (!list.length) return;

        const items = this.levelNow().gift_items;

        list.empty();

        if (!items.length) {
            list.append($('<li>', { class: 'is-empty' }).text('Sin productos: agrega uno (cortesía) o varios (kit).'));
        } else {
            items.forEach((i) => list.append($('<li>').append(
                $('<b>').text(`${i.qty} × ${i.name || 'Producto'}`),
                $('<span>').text(this.moneyShort(i.price * i.qty)),
                $('<button>', { type: 'button', class: 'loy-gift-del', 'data-act': 'gift-del', 'data-id': i.product_id, 'aria-label': `Quitar ${i.name}`, html: '<i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>' })
            )));
        }

        $('#wzGiftWorth').text(this.giftCaption());

        if (window.lucide) lucide.createIcons();

        if (!paint) return;

        this.wzLevelHead(this.levelAt);
        this.paintWizard();
    }

    // «1 Pastel chico · 2 Café»: lo que trae el regalo, como lo dice el ctrl (giftItemsText).
    giftItemsText(items) {
        return (items || []).map((i) => `${i.qty} ${i.name}`.trim()).join(' · ');
    }

    // Lo que se lleva escrito de sellos: números ya revisados (null = inválido), el premio limpio y el icono (Lucide; '' = círculo).
    stampValues() {
        const s        = this.wz ? this.wz.stamp : {};
        const goalText = String(s.goal || '').trim();

        return {
            amount: this.amount(s.amount),
            goal:   /^\d{1,2}$/.test(goalText) ? Number(goalText) : (goalText === '' ? 0 : null),
            reward: this.tidy(s.reward),
            value:  this.amount(s.value),
            icon:   this.stampIcon(s.icon)
        };
    }

    // Un nombre de icono de Lucide que exista; si no, '' (el sello sale como círculo liso).
    stampIcon(raw) {
        const name = String(raw || '').trim().toLowerCase();

        if (!/^[a-z0-9]+(-[a-z0-9]+)*$/.test(name) || name.length > 40) return '';
        if (typeof csIconExists === 'function' && !csIconExists(name)) return '';

        return name;
    }

    // Un monto en pesos con hasta 2 decimales. Vacío = 0; inválido = null.
    amount(raw) {
        const text = String(raw === null || raw === undefined ? '' : raw).trim().replace(/[$,\s]/g, '');

        if (text === '') return 0;
        if (!/^\d{1,6}(\.\d{1,2})?$/.test(text)) return null;

        return Number(text);
    }

    /*  «Guardar»: revisa los 4 primeros pasos (si uno falla, va a él y dice qué
        falta) y manda addCardType / editCardType: el nombre, lo que da, con
        niveles la escalera en JSON (levelsInput del ctrl; vacía = sin niveles,
        al editar se los quita) y el diseño. Va como FormData (postForm): las
        imágenes nuevas viajan en bg_file / logo_file / header_file; bg_drop /
        logo_drop / header_drop quitan las que tenía. Con niveles el ctrl pinta el tipo del color de
        su primer nivel. */
    async saveWizard() {
        const w = this.wz;

        if (!w || this.saving) return;

        for (let s = 0; s < 4; s++) {
            const bad = this.wzFail(s);

            if (!bad) continue;

            if (w.step !== s) {
                w.step = s;
                this.wzPaint();
            }

            return this.wzError(bad);
        }

        const kind    = w.kind;
        const levels  = kind === 'levels';
        const stamp   = kind === 'stamps' ? this.stampValues() : null;
        const percent = kind === 'discount' || kind === 'points' ? this.percent(w.percent) : 0;
        const ladder  = levels ? this.levels.map((l) => ({
            id:         l.id || 0,
            name:       this.tidy(l.name),
            color:      this.levelColor(l),
            min_sales:  Number(String(l.min_sales).trim()),
            benefit:    l.benefit,
            percent:    l.benefit === 'gift' ? 0 : this.percent(l.percent),
            gift_name:  l.benefit === 'gift' ? this.tidy(l.gift_name) : '',
            gift_items: l.benefit === 'gift' ? l.gift_items.map((i) => ({ product_id: i.product_id, qty: i.qty })) : []
        })) : [];

        this.saving = true;

        const button = $(`#wizard${this.PROJECT_NAME} [data-act="save"]`).prop('disabled', true);
        const data   = await this.postForm({
            opc:              w.type ? 'editCardType' : 'addCardType',
            id:               w.type ? w.type.id : 0,
            name:             this.tidy(w.name),
            discount_percent: kind === 'discount' ? percent : 0,
            points_percent:   kind === 'points' ? percent : 0,
            stamp_amount:     stamp ? stamp.amount : '',
            stamp_goal:       stamp ? stamp.goal : '',
            reward_name:      stamp ? stamp.reward : '',
            reward_value:     stamp ? stamp.value : '',
            stamp_icon:       stamp ? stamp.icon : '',
            levels:           levels ? JSON.stringify(ladder) : '',
            level_metric:     levels ? w.metric : 'sales',
            color:            hex6(w.color).toUpperCase(),
            design:           w.design,
            orientation:      w.orient,
            face:             w.face,
            scan_code:        w.code,
            bg_drop:          w.bg.drop && !w.bg.blob ? 1 : 0,
            logo_drop:        w.logo.drop && !w.logo.blob ? 1 : 0,
            header_drop:      w.header.drop && !w.header.blob ? 1 : 0
        }, { bg_file: w.bg.blob, logo_file: w.logo.blob, header_file: w.header.blob });

        this.saving = false;
        button.prop('disabled', false);

        if (!data || data.status != 200) return this.fail(data, 'No se guardó la tarjeta');

        this.closeWizard();

        // Con niveles el aviso puede traer más (cuántas tarjetas cambiaron, Niveles apagado): se queda hasta cerrarlo.
        const long = String(data.message || '').length > 40;

        alert(long ? { icon: 'success', title: 'Tarjeta guardada', text: data.message, btn1: true, btn1Text: 'Entendido' } : { icon: 'success', title: data.message, timer: 1400 });
        this.reload();
    }

    /*  Como useFetch, pero en FormData: así viajan archivos (files: { campo:
        Blob }; los vacíos no van). Devuelve el JSON del ctrl o null si no llegó. */
    async postForm(data, files = {}) {
        const form = new FormData();

        Object.entries(data).forEach(([key, value]) => form.append(key, value === null || value === undefined ? '' : String(value)));

        Object.entries(files).forEach(([key, blob]) => {
            if (blob) form.append(key, blob, `${key}.${String(blob.type).split('/')[1] || 'png'}`);
        });

        try {
            const response = await fetch(this._link, { method: 'POST', body: form });

            return await response.json();
        } catch (e) {
            return null;
        }
    }

    // Al desactivar un tipo, sus tarjetas dejan de leerse en Vender.
    async statusType(id, active) {
        if (this.saving) return;

        const data = await useFetch({ url: this._link, data: { opc: 'getCardType', id: id } });

        if (!data || data.status != 200 || !data.row) return this.fail(data, 'No se pudo abrir la tarjeta');

        const name = data.row.name;
        const r    = await alert({
            icon:     active ? 'question' : 'warning',
            title:    active ? `¿Reactivar la tarjeta ${name}?` : `¿Desactivar la tarjeta ${name}?`,
            text:     active ? 'Las de tus clientes volverán a leerse en Vender.' : 'Las de tus clientes dejarán de leerse en Vender hasta que la reactives. Las ventas ya cobradas no cambian.',
            btn1:     true,
            btn1Text: active ? 'Reactivar' : 'Desactivar',
            btn2:     true,
            btn2Text: 'Cancelar'
        });

        if (!r || !r.isConfirmed || this.saving) return;

        this.saving = true;

        const res = await useFetch({ url: this._link, data: { opc: 'statusCardType', id: id, active: active } });

        this.saving = false;

        if (!res || res.status != 200) return this.fail(res, 'No se cambió el estado');

        alert({ icon: 'success', title: res.message, timer: 1400 });
        this.reload();
    }

    // Borra una tarjeta inactiva que ningún cliente tiene (el botón solo sale en esas; el ctrl lo vuelve a revisar).
    async deleteType(id, name) {
        if (this.saving) return;

        const r = await alert({
            icon:     'warning',
            title:    `¿Eliminar la tarjeta ${name}?`,
            text:     'Ningún cliente la tiene. Se borra con sus niveles y su diseño, y no se puede deshacer.',
            btn1:     true,
            btn1Text: 'Eliminar',
            btn2:     true,
            btn2Text: 'Cancelar'
        });

        if (!r || !r.isConfirmed || this.saving) return;

        this.saving = true;

        const res = await useFetch({ url: this._link, data: { opc: 'deleteCardType', id: id } });

        this.saving = false;

        if (!res || res.status != 200) return this.fail(res, 'No se borró la tarjeta');

        alert({ icon: 'success', title: res.message, timer: 1400 });
        this.reload();
    }

    // -- Lotes de tarjetas impresas --

    /*  Las tarjetas formales que se mandan a imprenta, por lotes: crear uno
        (cuántas), imprimirlo (frente y reverso, 8 por hoja carta) o bajar sus
        números en CSV para la imprenta, y entregar una en recepción: se lee su
        código de barras (o se escribe el número) y, si quiere, su WhatsApp.
        Las tarjetas de un lote nacen inactivas: no sirven al pagar hasta
        entregarlas. */
    async openBatches(t) {
        if (this.saving) return;

        const res = await useFetch({ url: this._link, data: { opc: 'lsCardBatches', type_id: t.id } });

        if (!res || res.status != 200) return this.fail(res, 'No se pudieron cargar los lotes');

        const body = `
            <div class="loy-batch">
                <section class="loy-batch-sec">
                    <b>Entregar una tarjeta</b>
                    <small>Lee el código de barras de la tarjeta (o escribe su número). El WhatsApp es opcional: sin él queda como «Cliente 4821 7730».</small>
                    <div class="loy-batch-row">
                        <input type="text" id="lbNumber" class="loy-batch-input" placeholder="Número de la tarjeta" autocomplete="off" spellcheck="false" maxlength="40">
                        <input type="tel" id="lbPhone" class="loy-batch-input is-phone" placeholder="WhatsApp (opcional)" inputmode="numeric" maxlength="20">
                        <button type="button" class="loy-act is-strong" data-batch="give"><i data-lucide="hand-heart" class="w-4 h-4" aria-hidden="true"></i><span class="loy-act-text">Entregar</span></button>
                    </div>
                </section>
                <section class="loy-batch-sec">
                    <b>Lote nuevo</b>
                    <small>Cada tarjeta lleva su número, su código de barras y un QR que abre su tarjeta digital. Hasta 500 por lote.</small>
                    <div class="loy-batch-row">
                        <input type="text" id="lbQty" class="loy-batch-input is-qty" value="50" inputmode="numeric" maxlength="3" aria-label="Cuántas tarjetas">
                        <span class="loy-batch-unit">tarjetas</span>
                        <button type="button" class="loy-act" data-batch="new"${res.type.active ? '' : ' disabled'}><i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i><span class="loy-act-text">Crear lote</span></button>
                    </div>
                </section>
                <section class="loy-batch-sec">
                    <b>Lotes</b>
                    <ul id="lbList" class="loy-batch-list"></ul>
                </section>
            </div>`;

        this.csModal({
            id:         'modalLoyBatch',
            title:      'Tarjetas impresas',
            subtitle:   `${t.name} · formales, con número y código de barras`,
            lucideIcon: 'printer',
            width:      'max-w-xl',
            body:       body,
            saveText:   false,
            cancelText: 'Cerrar'
        });

        this.batchType = t;
        this.paintBatches(res.batches);

        const modal = $('#modalLoyBatch');

        modal.on('click', '[data-batch]', (e) => {
            const el  = e.currentTarget;
            const act = el.dataset.batch;

            if (act === 'new')   return this.addBatch();
            if (act === 'give')  return this.deliverCard();
            if (act === 'print') return this.batchOut(Number(el.dataset.id), 'print');
            if (act === 'csv')   return this.batchOut(Number(el.dataset.id), 'csv');
        });

        // El lector de barras escribe el número y manda Enter: ahí mismo se entrega.
        modal.on('keydown', '#lbNumber, #lbPhone', (e) => { if (e.key === 'Enter') { e.preventDefault(); this.deliverCard(); } });
        modal.on('keydown', '#lbQty', (e) => { if (e.key === 'Enter') { e.preventDefault(); this.addBatch(); } });

        if (window.lucide) lucide.createIcons();

        $('#lbNumber').trigger('focus');
    }

    paintBatches(list) {
        const box = $('#lbList').empty();

        if (!list.length) return box.append($('<li>', { class: 'loy-batch-empty' }).text('Aún no hay lotes de esta tarjeta.'));

        box.append(list.map((b) => $('<li>', { class: 'loy-batch-item' }).append(
            $('<span>', { class: 'loy-batch-tx' }).append(
                $('<b>').text(`${b.qty} ${b.qty === 1 ? 'tarjeta' : 'tarjetas'} · ${b.date}`),
                $('<small>').text(`${b.delivered} entregada${b.delivered === 1 ? '' : 's'}${b.branch ? ` · lo pidió ${b.branch}` : ''}`)
            ),
            $('<button>', { type: 'button', class: 'loy-act', 'data-batch': 'print', 'data-id': b.id, html: '<i data-lucide="printer" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>', { class: 'loy-act-text' }).text('Imprimir')),
            $('<button>', { type: 'button', class: 'loy-act', 'data-batch': 'csv', 'data-id': b.id, html: '<i data-lucide="file-down" class="w-4 h-4" aria-hidden="true"></i>' }).append($('<span>', { class: 'loy-act-text' }).text('Números'))
        )));

        if (window.lucide) lucide.createIcons();
    }

    async addBatch() {
        const t   = this.batchType;
        const qty = String($('#lbQty').val() || '').trim();

        if (!t || this.saving) return;
        if (!/^\d{1,3}$/.test(qty) || Number(qty) < 1 || Number(qty) > 500) return this.warn('El lote lleva de 1 a 500 tarjetas.');

        this.saving = true;
        $('#modalLoyBatch [data-batch="new"]').prop('disabled', true);

        const res = await useFetch({ url: this._link, data: { opc: 'addCardBatch', type_id: t.id, qty: qty } });

        this.saving = false;
        $('#modalLoyBatch [data-batch="new"]').prop('disabled', false);

        if (!res || res.status != 200) return this.fail(res, 'No se creó el lote');

        const list = await useFetch({ url: this._link, data: { opc: 'lsCardBatches', type_id: t.id } });

        if (list && list.status == 200) this.paintBatches(list.batches);

        alert({ icon: 'success', title: res.message, timer: 2200 });
    }

    // Entregar la tarjeta leída: se activa y queda con su cliente (el ctrl lo explica en su aviso).
    async deliverCard() {
        const number = String($('#lbNumber').val() || '').replace(/\s+/g, '');
        const phone  = String($('#lbPhone').val() || '').trim();

        if (this.saving) return;
        if (!number) return this.warn('Lee el código de la tarjeta o escribe su número.');

        this.saving = true;

        const res = await useFetch({ url: this._link, data: { opc: 'deliverBatchCard', number: number, phone: phone } });

        this.saving = false;

        if (!res || res.status != 200) return this.fail(res, 'No se entregó la tarjeta');

        $('#lbNumber').val('').trigger('focus');
        $('#lbPhone').val('');

        const list = await useFetch({ url: this._link, data: { opc: 'lsCardBatches', type_id: this.batchType.id } });

        if (list && list.status == 200) this.paintBatches(list.batches);

        alert({ icon: 'success', title: res.message, timer: 1800 });
    }

    // Imprimir un lote o bajar sus números (CSV con su enlace, para la imprenta).
    async batchOut(id, how) {
        if (this.saving) return;

        const res = await useFetch({ url: this._link, data: { opc: 'getCardBatch', id: id } });

        if (!res || res.status != 200) return this.fail(res, 'No se abrió el lote');

        if (how === 'csv') {
            const rows = [['numero', 'numero_impreso', 'enlace']].concat(res.cards.map((c) => [c.number, this.spaced(c.number), c.url]));
            const csv  = rows.map((r) => r.map((v) => `"${String(v).replace(/"/g, '""')}"`).join(',')).join('\r\n');
            const a    = document.createElement('a');

            a.href     = URL.createObjectURL(new Blob(['﻿' + csv], { type: 'text/csv;charset=utf-8' }));
            a.download = `tarjetas-${res.type.name.toLowerCase().replace(/[^a-z0-9]+/g, '-')}-lote-${res.batch.id}.csv`;
            document.body.appendChild(a);
            a.click();
            a.remove();

            return;
        }

        this.printBatch(res);
    }

    /*  El lote en hojas carta: 8 tarjetas por hoja (2 × 4) del tamaño de una
        de plástico (85.6 × 54 mm). Primero las hojas del frente y luego las
        del reverso, con las columnas al revés: impresas por las dos caras
        (volteando por el lado largo) cada reverso cae detrás de su frente.
        Frente: la marca (o el logo) y el número. Reverso: el código de
        barras, el QR que abre su tarjeta digital y una línea. */
    printBatch(data) {
        const color = hex6(data.type.color || '#1F2937');
        const ink   = this.inkOf(color) === 'dark' ? '#0F172A' : '#FFFFFF';
        const brand = data.company || data.type.name;
        const pages = [];

        for (let i = 0; i < data.cards.length; i += 8) pages.push(data.cards.slice(i, i + 8));

        const front = (c) => `
            <div class="cr is-front">
                ${data.type.logo ? `<img class="logo" src="${esc(data.type.logo)}" alt="">` : `<span class="mark">${esc(brand)}</span>`}
                <span class="num"><small>Miembro</small>${esc(this.spaced(c.number))}</span>
            </div>`;

        const back = (c) => `
            <div class="cr is-back">
                <div class="codes">
                    <div class="bars">${typeof csBarcodeSvg === 'function' ? csBarcodeSvg(c.number, { height: 50 }) : ''}<span>${esc(c.number)}</span></div>
                    ${c.url ? `<div class="qr">${this.qrSvg(c.url)}</div>` : ''}
                </div>
                <p>Preséntela al pagar. Personal e intransferible.</p>
            </div>`;

        // Reverso: en cada renglón, primero la de la derecha (al voltear la hoja queda detrás de su frente).
        const mirror = (list) => {
            const out = [];

            for (let i = 0; i < list.length; i += 2) out.push(list[i + 1] || null, list[i]);

            return out;
        };

        const sheet = (cells, fn) => `<section class="sheet">${cells.map((c) => (c ? fn(c) : '<div class="cr is-blank"></div>')).join('')}</section>`;

        const css = `
            @page { size: letter portrait; margin: 0; }
            * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", sans-serif; }
            .sheet { display: grid; grid-template-columns: repeat(2, 85.6mm); grid-auto-rows: 54mm; gap: 6mm; align-content: start; justify-content: center; width: 215.9mm; height: 279.4mm; padding-top: 22mm; page-break-after: always; break-after: page; }
            .cr { position: relative; overflow: hidden; border-radius: 3.2mm; outline: .2mm dashed #CBD5E1; outline-offset: 0; }
            .cr.is-blank { outline: 0; }
            .is-front { display: flex; flex-direction: column; justify-content: space-between; padding: 6mm 6.5mm; background: ${color}; color: ${ink}; }
            .mark { font: 700 11pt/1.2 Georgia, "Times New Roman", serif; letter-spacing: .22em; text-transform: uppercase; }
            .logo { max-width: 40mm; max-height: 11mm; object-fit: contain; object-position: left; }
            .num { font: 600 15pt/1 ui-monospace, Consolas, monospace; letter-spacing: .14em; }
            .num small { display: block; margin-bottom: 1.5mm; font: 700 6pt/1 system-ui, sans-serif; letter-spacing: .2em; text-transform: uppercase; opacity: .75; }
            .is-back { display: flex; flex-direction: column; justify-content: center; gap: 4mm; padding: 5mm 6mm; background: #FFFFFF; color: #1C1917; }
            .codes { display: flex; align-items: center; gap: 4mm; }
            .bars { flex: 1 1 auto; min-width: 0; text-align: center; }
            .bars svg { display: block; width: 100%; height: 15mm; }
            .bars span { display: block; margin-top: 1mm; font: 600 8pt/1 ui-monospace, Consolas, monospace; letter-spacing: .25em; }
            .qr { flex: none; width: 20mm; height: 20mm; }
            .qr svg { display: block; width: 100%; height: 100%; }
            .is-back p { margin: 0; font-size: 6.5pt; color: #57534E; }`;

        const html = pages.map((p) => sheet(p, front)).join('') + pages.map((p) => sheet(mirror(p), back)).join('');

        loyPrintDoc(`Lote ${data.batch.id} · ${data.type.name}`, css, html);
    }

    // -- Vista previa --

    /*  El dibujo de la tarjeta, al estilo de los pases de Wallet: del color del
        tipo, sólido, en degradado con brillo o con su imagen de fondo;
        horizontal o vertical (paintFace). Arriba el icono del tipo (o su logo), su nombre
        y la cifra (SELLOS 7/10 · DESCUENTO 5 %); al centro los sellos punteados
        o el porcentaje en grande; abajo los campos. No es un campo del
        formulario: no guarda nada y lo llena paintFace().
        kind 'card' (alta de tarjeta y ficha): campos Titular, Premio y Número.
        kind 'type' (galería y alta de tipo): los campos los manda quien pinta.
        La marca de arriba es la empresa: la tarjeta vale en todas sus sucursales. */
    cardFace(kind = 'card') {
        const scope = dataInit.scope || {};

        return `
            <div class="loy-card${kind === 'type' ? ' is-type' : ''}" data-ink="dark" style="--loy-color:${this.defaultColor()}">
                <div class="loy-card-head">
                    <span class="loy-card-logo" aria-hidden="true"></span>
                    <div class="loy-card-name">
                        <span class="loy-card-type"></span>
                        <span class="loy-card-brand">${esc(scope.company || scope.branch || '')}</span>
                    </div>
                    <div class="loy-card-value"><span class="loy-card-label"></span><b></b></div>
                </div>
                <div class="loy-card-body">
                    <div class="loy-card-stamps" aria-hidden="true"></div>
                    <div class="loy-card-big"></div>
                    <div class="loy-card-tier"></div>
                    <p class="loy-card-say"></p>
                </div>
                <div class="loy-card-fields"></div>
                <i class="loy-card-sheen" aria-hidden="true"></i>
            </div>
            <p class="loy-card-caption"></p>`;
    }

    // Acomoda el dibujo a la izquierda de los campos y lo repinta con cada cambio (select2 avisa con change).
    preview(modal, fields, paint) {
        $(`#${modal} .loy-preview`).parent().addClass('loy-split');
        $(`#${modal}`).on('input change', fields, () => paint(false));

        paint(true);
    }

    // -- Animación de la tarjeta --

    // Vuelve a correr una animación de CSS: quita la clase, fuerza el redibujo y la pone otra vez.
    replay(el, name) {
        if (!el) return;

        el.classList.remove(name);
        void el.offsetWidth;
        el.classList.add(name);
    }

    /*  Sin titular escrito, la tarjeta lleva el nombre del cliente. Un tipo con
        niveles: la del primer nivel (con la que empieza); al editar sin cambiarle
        el tipo, la de su nivel de hoy (this.formCardRow.level). */
    paintCard() {
        const pick     = (list, field) => list.find((item) => String(item.id) === String($(field).val() || '')) || null;
        const type     = pick(this.formTypes, '#lc_type');
        const customer = pick(this.formCustomers, '#lc_customer');
        const holder   = String($('#lc_holder').val() || '').trim();
        const row      = this.formCardRow || null;
        const now      = type && row && row.level && Number(row.card_type_id) === Number(type.id) ? row.level : null;
        const look     = now ? { color: now.color || type.color, discount: now.discount, points: now.points, gift: now.gift, level: now.name } : type;

        this.paintFace('modalLoyCard', {
            ...this.lookOf(type),
            color:    look ? look.color : this.defaultColor(),
            type:     type ? type.name : '',
            number:   $('#lc_number').val(),
            holder:   holder || (customer ? customer.name : ''),
            discount: look ? look.discount : 0,
            points:   look ? look.points : 0,
            goal:     type ? type.goal : 0,
            icon:     type ? type.icon : '',
            reward:   type ? type.reward : '',
            gift:     look ? look.gift : '',
            level:    look && look.level ? { tag: look.level, from: now ? 'Su nivel de hoy' : 'Primer nivel', top: false } : null,
            caption:  this.cardCaption(type, customer, now, Boolean(row))
        });

        this.paintSendWa(customer);
    }

    // El interruptor del WhatsApp: solo con un cliente que tenga WhatsApp de 10 dígitos; abajo, a qué número sale.
    paintSendWa(customer) {
        const box = $('#lc_send_wa');

        if (!box.length) return;

        const phone = customer && customer.wa ? String(customer.wa) : '';
        const hint  = !customer ? 'Elige un cliente con WhatsApp para mandársela.'
                    : !phone    ? 'Ese cliente no tiene un WhatsApp de 10 dígitos.'
                    : `Sale del WhatsApp de la tienda al ${phone.replace(/(\d{3})(\d{3})(\d{4})/, '$1 $2 $3')}.`;

        box.prop('disabled', !phone).closest('label').toggleClass('opacity-50', !phone).toggleClass('cursor-pointer', Boolean(phone));
        box.closest('.px-2').find('p').text(hint);
    }

    /*  La tarjeta del asistente con lo que se lleva elegido, igual que su
        tarjeta en la galería (sin sellos juntados; campos Tarjetas, Ventas mes
        y el del beneficio). Un alta que no pasa del paso 1: el ejemplo de la
        forma elegida. Con niveles: la del nivel abierto (paso 4) o la del
        primero, donde empieza toda tarjeta (los demás pasos): su color, su
        insignia (dorada en el más alto) y lo que da. Abajo, qué hace en pesos
        (va a «Lo que te da» del teléfono: wzPhone). */
    paintWizard() {
        if (!this.wz) return;

        this.paintWizardCard();
        this.wzPhone();
    }

    /*  El resto del teléfono, como la página del cliente: el encabezado (en
        «Diseño», sin uno, el recuadro punteado de dónde iría), el aviso de
        «sube la imagen de fondo» y, en «Lo que te da», el pie de la tarjeta. */
    wzPhone() {
        const w      = this.wz;
        const header = this.wzImage('header');
        const wait   = w.step === 2 && w.design === 'image' && !this.wzImage('bg') ? 'Sube la imagen de fondo para verla en la tarjeta.' : '';

        $('#wzHero')
            .toggleClass('is-on', Boolean(header))
            .toggleClass('is-slot', !header && w.step === 2)
            .css('background-image', header ? `url("${this.cssUrl(header)}")` : '');

        $('#wzWait').text(wait).prop('hidden', !wait);
        $('#wzGives').text($('#wzPreview .loy-card-caption').text());

        // Formal: la página del cliente le habla de usted (como tarjeta.php).
        $('#wzHello').text(w.face === 'formal' ? 'Bienvenida, Ana. Esta es su tarjeta.' : 'Hola, Ana. Esta es tu tarjeta.');
    }

    paintWizardCard() {
        const w    = this.wz;
        const k    = this.kindOf(w.kind);
        const name = this.tidy(w.name);

        if (!k) return this.paintFace('wzPreview', { color: this.defaultColor(), type: '', fields: [], caption: 'Elige cómo premia para ver su tarjeta.' });

        if (!w.type && w.reached === 0) {
            const t = this.wzUsesTemplates() ? this.templates.find((x) => x.id === w.template) : null;

            if (t) return this.paintFace('wzPreview', Object.assign(this.templateFace(t), { caption: this.templateWhat(t) }));

            return this.paintFace('wzPreview', Object.assign({ color: k.color, caption: k.example, fields: this.newTypeFields(k.id, k.id === 'stamps' ? 45 : 0, k.sample.ladder || []) }, k.sample));
        }

        // El diseño elegido; con «Imagen» y sin imagen todavía se ve sólida (el aviso lo pone wzPhone).
        const look = { design: w.design, orientation: w.orient, face: w.face, bg: this.wzImage('bg'), logo: this.wzImage('logo') };

        if (w.kind === 'levels') {
            // En «Los niveles», el abierto; con todos contraídos (o en otro paso), el primero.
            const l    = w.step === 3 && this.levels[this.levelAt] ? this.levels[this.levelAt] : this.levels[0];
            const at   = this.levels.indexOf(l);
            const give = l.benefit;
            const pct  = give === 'gift' ? 0 : this.percent(l.percent) || 0;
            const what = give === 'gift' ? this.giftCaption(l) : this.typeCaption(give, pct);

            return this.paintFace('wzPreview', {
                ...look,
                color:    this.levelColor(l),
                type:     name,
                discount: give === 'discount' ? pct : 0,
                points:   give === 'points' ? pct : 0,
                gift:     give === 'gift' ? this.tidy(l.gift_name) : undefined,
                say:      give === 'gift' ? this.giftItemsText(l.gift_items) : '',
                level:    { tag: this.tidy(l.name) || `Nivel ${at + 1}`, from: this.levelFrom(l), top: this.levels.length > 1 && at === this.levels.length - 1 },
                fields:   this.newTypeFields('levels', 0, this.levels),
                empty:    { discount: 'descuento', points: 'puntos', gift: 'regalo' }[give],
                caption:  w.step === 3 ? what : (Number(l.min_sales) > 0 ? `La tarjeta llega a ${this.tidy(l.name) || 'el primer nivel'} con ${this.goalText(l.min_sales)}; antes no da nada. ${what}` : `Toda tarjeta empieza en ${this.tidy(l.name) || 'el primer nivel'}. ${what}`)
            });
        }

        const stamp   = w.kind === 'stamps' ? this.stampValues() : null;
        const goal    = stamp && stamp.goal >= 2 && stamp.goal <= 20 ? stamp.goal : 0;
        const percent = stamp ? 0 : this.percent(w.percent) || 0;

        this.paintFace('wzPreview', {
            ...look,
            color:    w.color,
            type:     name,
            discount: w.kind === 'discount' ? percent : 0,
            points:   w.kind === 'points' ? percent : 0,
            goal:     goal,
            icon:     stamp ? stamp.icon : '',
            reward:   stamp ? stamp.reward : '',
            say:      goal && stamp.amount > 0 ? this.stampRule(stamp.amount, goal, stamp.reward) : '',
            fields:   this.newTypeFields(w.kind, stamp && stamp.value > 0 ? stamp.value : 0),
            empty:    { discount: 'descuento', points: 'puntos', stamps: 'sellos' }[w.kind],
            caption:  stamp ? this.stampCaption(stamp) : this.typeCaption(w.kind, percent)
        });
    }

    // El diseño de un tipo (o de una tarjeta, que trae el de su tipo) para paintFace: design, orientation, face, bg y logo.
    lookOf(src) {
        const s = src || {};

        return { design: s.design || 'solid', orientation: s.orientation || 'horizontal', face: s.face === 'formal' ? 'formal' : 'full', bg: s.bg || '', logo: s.logo || '' };
    }

    /*  Pinta el dibujo. Lo que falta sale apagado (is-empty). Todo lo escrito
        entra con .text(): nada se interpreta como HTML.
        face: color, type (el nombre), number y holder (tarjeta), discount, points,
          goal (meta de sellos), stamps (los juntados), icon (Lucide del sello),
          reward (el premio), say (la frase del centro; sin ella, en una tarjeta de
          sellos, lo que le falta), level ({ tag, from, top }: su insignia),
          ladder (los niveles de un tipo, en la galería: «3 niveles» en grande),
          gift (el nombre del regalo de un nivel),
          fields ([[etiqueta, valor], ...]; la cara 'card' trae los suyos),
          empty ('descuento', 'puntos' o 'sellos': sin valor todavía, «0 %» o 10
          sellos apagados), caption (el pie, fuera del dibujo) y el diseño
          del tipo (lookOf): design (solid | gradient | image), orientation
          (horizontal | vertical), bg (la imagen de fondo) y logo (en lugar
          del icono).
        Lo animado, solo al cambiar: color → se funde (is-painted prende esa
        transición después del primer pintado, para que al abrir no se funda
        desde el celeste); la cifra de arriba → da un salto (is-pop).
        box: el id de lo que contiene el dibujo (un formulario, la galería o la ficha). */
    paintFace(box, face) {
        const card     = $(`#${box} .loy-card`);
        const isCard   = !card.hasClass('is-type');
        const number   = String(face.number || '').trim();
        const color    = hex6(face.color || this.defaultColor()).toUpperCase();
        const goal     = Math.max(0, Math.min(20, Math.floor(Number(face.goal) || 0)));
        const have     = Math.max(0, Math.min(goal, Math.floor(Number(face.stamps) || 0)));
        const discount = Number(face.discount) || 0;
        const points   = Number(face.points) || 0;
        const icon     = this.stampIcon(face.icon);
        const reward   = String(face.reward || '').trim();
        const before   = card.data('face');
        const look     = this.lookOf(face);
        const design   = look.design === 'image' && !look.bg ? 'solid' : look.design;

        // El estilo: sólido, degradado (con su brillo) o la imagen con un velo de su color; con imagen la letra siempre es blanca.
        card[0].style.setProperty('--loy-color', color);
        card[0].style.setProperty('--loy-bg', design === 'image' ? `url("${this.cssUrl(look.bg)}")` : 'none');
        card.removeClass('is-solid is-gradient is-image').addClass(`is-${design}`).toggleClass('is-vertical', look.orientation === 'vertical');
        card.attr('data-ink', design === 'image' ? 'light' : this.inkOf(color));

        // Arriba: el icono del tipo, el nombre y la cifra. Sellos: en una tarjeta con sus sellos (la ficha), «7/10»; en el tipo o el alta, la meta.
        // Un tipo con niveles (ladder, en la galería): la corona y cuántos niveles tiene.
        const ladder = !goal && Array.isArray(face.ladder) && face.ladder.length ? face.ladder.length : 0;
        const gift   = !goal && !ladder && !discount && !points && face.gift !== undefined && face.gift !== null && (String(face.gift).trim() !== '' || face.empty === 'regalo');
        const logo   = goal > 0 || face.empty === 'sellos' ? (icon || 'stamp')
                     : face.level || ladder ? 'crown'
                     : discount > 0 || face.empty === 'descuento' ? 'badge-percent'
                     : points > 0 || face.empty === 'puntos' ? 'star'
                     : gift ? 'gift'
                     : 'credit-card';
        const value  = goal > 0      ? ['Sellos', face.stamps !== undefined && number ? `${have}/${goal}` : String(goal)]
                     : ladder        ? ['Niveles', String(ladder)]
                     : discount > 0  ? ['Descuento', this.pct(discount)]
                     : points > 0    ? ['Puntos', this.pct(points)]
                     : gift          ? ['', '']
                     : face.empty    ? [face.empty, face.empty === 'sellos' ? '0' : this.pct(0)]
                     : ['', ''];

        // Con logo subido, el logo en lugar del icono.
        card.find('.loy-card-logo').toggleClass('is-img', Boolean(look.logo)).html(look.logo ? `<img src="${esc(look.logo)}" alt="">` : `<i data-lucide="${logo}"></i>`);
        card.find('.loy-card-type').text(face.type || 'Tipo de tarjeta').toggleClass('is-empty', !face.type);
        card.find('.loy-card-value .loy-card-label').text(value[0]);
        card.find('.loy-card-value b').text(value[1]).toggleClass('is-empty', !goal && !ladder && !discount && !points);

        // Sellos: uno por sello de la meta, punteado; los juntados, llenos con el icono del tipo. El último es el premio (regalo).
        // Un tipo de sellos sin meta todavía (su alta): 10 tenues de muestra, como el «0 %» apagado de los otros.
        const mark  = icon ? `<i data-lucide="${icon}"></i>` : '';
        const ghost = !goal && face.empty === 'sellos';
        const slots = ghost ? 10 : goal;

        card.find('.loy-card-stamps')
            .toggleClass('is-many', slots > 10)
            .toggleClass('is-empty', ghost)
            .html(Array.from({ length: slots }, (v, i) => {
                const gift = i === slots - 1;

                return `<span class="loy-stamp${i < have ? ' is-on' : ''}${gift ? ' is-gift' : ''}">${gift ? '<i data-lucide="gift"></i>' : mark}</span>`;
            }).join(''));

        // Descuento o puntos: el porcentaje en grande y qué es. Uno de antes con los dos: el descuento y, al lado, los puntos.
        const big = card.find('.loy-card-big').empty().removeClass('is-empty');

        if (ladder) {
            big.append($('<b>').text(ladder === 1 ? '1 nivel' : `${ladder} niveles`), $('<span>').text('suben con sus compras'));
        } else if (!goal && (discount > 0 || points > 0)) {
            const what = discount > 0 ? (points > 0 ? `de descuento + ${this.pct(points)} en puntos` : 'de descuento') : 'en puntos al monedero';

            big.append($('<b>').text(this.pct(discount > 0 ? discount : points)), $('<span>').text(what));
        } else if (gift) {
            // Regalo de nivel (cortesía o kit): «Regalo» en grande y su nombre; sin nombre todavía, apagado.
            const label = String(face.gift || '').trim();

            big.toggleClass('is-empty', !label).append($('<b>').text('Regalo'), $('<span>').text(label || 'al llegar al nivel'));
        } else if (!goal && face.empty && face.empty !== 'sellos') {
            big.addClass('is-empty').append($('<b>').text(this.pct(0)), $('<span>').text(face.empty === 'puntos' ? 'en puntos al monedero' : 'de descuento'));
        }

        // Nivel: la insignia (dorada en el más alto) y desde cuántas compras.
        const tier = card.find('.loy-card-tier').empty();

        if (face.level && face.level.tag) {
            tier.append(
                $('<span>', { class: 'loy-card-badge' + (face.level.top ? ' is-top' : '') }).append('<i data-lucide="trophy"></i>', $('<em>').text(face.level.tag)),
                $('<span>').text(face.level.from || '')
            );
        }

        // La frase: la que manda quien pinta o, en una tarjeta de sellos, cuántos le faltan.
        const say = face.say !== undefined ? face.say : (goal > 0 && number && face.stamps !== undefined ? this.stampsLeft(have, goal, reward) : '');

        card.find('.loy-card-say').text(say || '');

        // Los campos: los de la tarjeta (Titular, Premio si es de sellos, Número) o los que mande quien pinta.
        const fields = face.fields || (isCard ? [
            ['Titular', face.holder || '', 'Al portador'],
            ...(goal > 0 ? [['Premio', reward, 'Sin premio']] : []),
            ['Número', number, '0000-0000']
        ] : []);

        card.find('.loy-card-fields').empty().append(fields.map(([label, text, empty]) => $('<span>', { class: 'loy-card-field' }).append(
            $('<span>', { class: 'loy-card-label' }).text(label),
            $('<b>').text(text || empty || '—').toggleClass('is-empty', !text && Boolean(empty))
        )));

        /*  Formal (un lugar discreto): la marca arriba y el número abajo, nada
            más. Lo de arriba se pinta igual y el CSS lo esconde (is-formal):
            así volver a «Su beneficio» no pierde nada. */
        const formal = look.face === 'formal';

        card.toggleClass('is-formal', formal).find('.loy-card-formal').remove();

        if (formal) {
            card.find('.loy-card-sheen').before($('<div>', { class: 'loy-card-formal' }).append(
                $('<span>', { class: 'loy-card-label' }).text('Miembro'),
                $('<b>').text(number ? this.spaced(number) : '•••• ••••')
            ));
        }

        if (window.lucide) lucide.createIcons();

        if (before) {
            if (before.value !== value[1] && value[1]) this.replay(card.find('.loy-card-value b')[0], 'is-pop');
        } else {
            void card[0].offsetWidth;
            card.addClass('is-painted');
        }

        card.data('face', { value: value[1] });

        $(`#${box} .loy-card-caption`).text(face.caption || '');
    }

    // «48217730» → «4821 7730»: el número como se lee en una tarjeta formal. Con letras o guiones, tal cual.
    spaced(number) {
        const text = String(number || '').trim();

        return /^\d{5,}$/.test(text) ? text.replace(/(\d{4})(?=\d)/g, '$1 ') : text;
    }

    // La regla de un tipo de sellos en una línea: «1 sello por cada $100 · 10 = Café gratis».
    stampRule(amount, goal, reward) {
        return `1 sello por cada ${this.moneyShort(amount)} · ${goal} = ${reward || 'premio'}`;
    }

    // Lo que le falta a una tarjeta de sellos: «Te faltan 3 sellos para tu Café gratis», «¡Solo 1 sello…!» o el premio listo.
    stampsLeft(have, goal, reward) {
        const left  = goal - have;
        const prize = reward ? `tu ${reward}` : 'tu premio';

        if (left <= 0) return reward ? `¡Premio listo: ${reward}!` : '¡Premio listo!';
        if (left === 1) return `¡Solo 1 sello para ${prize}!`;

        return `Te faltan ${left} sellos para ${prize}`;
    }

    /*  Letra blanca en casi todos los colores, también en los medios (oro,
        verde, naranja, mostaza), como el resto de la galería; oscura solo en
        los pálidos (celeste, crema, amarillo). Corte: luminancia de WCAG
        arriba de 0.55. En los medios (arriba de 0.24) la blanca lleva una
        sombra más marcada para leerse: 'glow' (order.css).
        tarjeta.php, registro.php y ventas.js usan los mismos cortes. */
    inkOf(color) {
        const hex     = hex6(color);
        const channel = (at) => {
            const value = parseInt(hex.slice(at, at + 2), 16) / 255;

            return value <= 0.03928 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4);
        };
        const light   = 0.2126 * channel(1) + 0.7152 * channel(3) + 0.0722 * channel(5);

        return light > 0.55 ? 'dark' : (light > 0.24 ? 'glow' : 'light');
    }

    // El celeste claro de los tipos sin color (lo manda el ctrl).
    defaultColor() {
        return hex6(dataInit.cardColor || '#BAE6FD').toUpperCase();
    }

    /*  A quién le sirve la tarjeta y a dónde van sus puntos (o qué junta, si es
        de sellos, o en qué nivel queda, si su tipo tiene niveles).
        now: su nivel de hoy (al editar sin cambiarle el tipo); editing: es una edición. */
    cardCaption(type, customer, now = null, editing = false) {
        if (!type) return 'Elige el tipo: dice si la tarjeta da descuento, puntos, sellos o niveles, y de qué color se ve.';

        const points = Number(now ? now.points : type.points) > 0;
        const stamps = Number(type.goal) > 0 ? ` Junta 1 sello por cada ${this.moneyShort(type.stampAmount)}; con ${type.goal}: ${type.reward}.` : '';
        const how    = this.metricPhrase(type.levelMetric);
        const level  = now        ? ` Va en ${now.name}: sube de nivel ${how}.`
                     : !type.level ? ''
                     : editing    ? ` Al cambiarla de tipo queda en el nivel que le toque ${how}.`
                     : Number(type.levelMin) > 0 ? ` Llega a ${type.level} con ${this.goalText(type.levelMin, type.levelMetric)} (antes no da nada) y sube de nivel ${how}.`
                     : ` Empieza en ${type.level} y sube de nivel ${how}.`;
        const gift   = type.gift && !editing && !(Number(type.levelMin) > 0) ? ` Al guardarla gana «${type.gift}»: se canjea en Vender.` : '';

        if (customer) return `Solo vale en compras de ${customer.name}` + (points ? '; los puntos van a su monedero.' : '.') + stamps + level + gift;

        return 'Sin cliente: vale para quien la presente' + (points ? ' y los puntos van al cliente de esa venta.' : '.') + stamps + level + gift;
    }

    // Un ejemplo de sellos sobre una compra de $250.00 y lo que da el premio.
    stampCaption(s) {
        if (!s.amount || s.amount <= 0) return 'Pon cuántos pesos dan un sello para ver un ejemplo.';

        const sale  = 250;
        const count = Math.floor(sale / s.amount);
        const gift  = s.reward ? `«${s.reward}»` : 'el premio';
        const goal  = s.goal >= 2 && s.goal <= 20 ? `Con ${s.goal} sellos, ${gift}` : 'Con la meta de sellos, el premio';
        const worth = s.value > 0 ? ` descuenta hasta ${money(s.value)}.` : '.';

        return `Una compra de ${money(sale)} da ${count} ${count === 1 ? 'sello' : 'sellos'}. ${goal}${worth}`;
    }

    // Compras de un nivel: 1 → «1 compra», 5 → «5 compras»; 0 → zero («Al alta»), si viene.
    salesText(value, zero = '') {
        const n = Math.max(0, Math.floor(Number(value) || 0));

        if (n === 0 && zero) return zero;

        return `${n.toLocaleString('es-MX')} ${n === 1 ? 'compra' : 'compras'}`;
    }

    // 100 → «$100»; 99.5 → «$99.50».
    moneyShort(value) {
        const n = Math.round(Number(value || 0) * 100) / 100;

        return Number.isInteger(n) ? '$' + n.toLocaleString('es-MX') : money(n);
    }

    // Lo que vale hoy el regalo de un nivel (el abierto, si no se dice): la suma de sus productos a precio de catálogo.
    giftCaption(l = this.levelNow()) {
        const items = l.gift_items || [];

        if (!items.length) return 'Agrega los productos del regalo: uno es cortesía; varios, un kit.';

        const worth = items.reduce((sum, i) => sum + (Number(i.price) || 0) * (Number(i.qty) || 0), 0);

        return `${items.length === 1 ? 'Cortesía' : `Kit de ${items.length} productos`} · hoy vale ${money(worth)} a precio de catálogo.`;
    }

    // Un ejemplo en pesos sobre una compra de $200.00.
    typeCaption(benefit, percent) {
        const sale   = 200;
        const amount = Math.round(sale * percent) / 100;

        if (amount <= 0) return benefit === 'points' ? 'Pon el porcentaje para ver cuánto deja en el monedero.' : 'Pon el porcentaje para ver cuánto descuenta.';
        if (benefit === 'points') return `En una compra de ${money(sale)} deja ${money(amount)} en el monedero del cliente.`;

        return `En una compra de ${money(sale)} descuenta ${money(amount)}: se cobran ${money(sale - amount)}.`;
    }

    // 10 → «10 %»; 7.5 → «7.5 %».
    pct(value) {
        return `${Math.round(Number(value) * 100) / 100} %`;
    }

    // -- Complements --

    // La navbar avisa al cambiar de sucursal.
    onBranchChange() {
        location.reload();
    }

    // Un cambio en un tipo se ve en la galería (Clientes y Programa tienen su propio reload).
    reload() {
        this.lsCardTypes();
    }

    dataTable(id, key, noun, zero) {
        $(`#${id}`).DataTable({
            dom:          '<"ord-dt-top"l><"ord-dt-scroll"t><"ord-dt-foot"ip>',
            pageLength:   this.pageLength[key],
            lengthMenu:   [10, 15, 25, 50],
            ordering:     false,
            searching:    true,
            lengthChange: true,
            destroy:      true,
            autoWidth:    false,
            language: {
                lengthMenu:   'Mostrar _MENU_ registros por página',
                info:         `Mostrando _START_ a _END_ de _TOTAL_ ${noun}`,
                infoEmpty:    `Sin ${noun}`,
                infoFiltered: '(de _MAX_ en total)',
                emptyTable:   `Sin ${noun}`,
                zeroRecords:  zero,
                paginate:     { first: 'Primera', last: 'Última', next: '›', previous: '‹' }
            },
            drawCallback: () => {
                if (window.lucide) lucide.createIcons();
            }
        }).on('length.dt', (e, settings, len) => { this.pageLength[key] = len; });
    }

    onSearchInput(e) {
        this.term = this.plain(e.target.value.trim());

        if ($.fn.DataTable.isDataTable('#tbLoyCards')) $('#tbLoyCards').DataTable().draw();
    }

    // Sin acentos ni mayúsculas.
    matches(cells) {
        if (!this.term) return true;

        return this.plain(String(cells || '').replace(/<[^>]*>/g, ' ')).includes(this.term);
    }

    plain(text) {
        return String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    }

    // Un porcentaje de 0 a 100 con hasta 2 decimales. Vacío = 0; inválido = null.
    percent(raw) {
        const text = String(raw === null || raw === undefined ? '' : raw).trim().replace(',', '.');

        if (text === '') return 0;
        if (!/^\d{1,3}(\.\d{1,2})?$/.test(text)) return null;

        const value = Number(text);

        return value > 100 ? null : value;
    }

    // Permisos de la sección de la página abierta (los manda init: pos-puntos, lealtad-clientes o lealtad-programa).
    allow(action) {
        return (dataInit.points || []).includes(action);
    }

    // La lista vacía: si es por el filtro, lo dice; sin filtro y sin tipos activos, manda a Mis tarjetas.
    emptyCards(loaded) {
        if (!loaded) return { emptyMessage: 'No se pudo cargar la lista de tarjetas', emptyIcon: 'icon-attention' };

        const filtered = this.cardType !== 'all' || ($('#loyc_status').val() || '1') !== '1';

        if (!this.activeTypes && !filtered) return { emptyMessage: 'Aún no hay un tipo de tarjeta activo: créalo o actívalo en Lealtad › Mis tarjetas', emptyIcon: 'icon-tags' };

        return { emptyMessage: 'No hay tarjetas con este filtro', emptyIcon: 'icon-credit-card' };
    }

    warn(text) {
        alert({ icon: 'warning', title: 'Falta un dato', text: text, btn1: true, btn1Text: 'Entendido' });
    }

    fail(data, title) {
        const soft = data && [403, 404, 409, 422].includes(Number(data.status));

        alert({
            icon:     soft ? 'warning' : 'error',
            title:    title,
            text:     (data && data.message) || 'Revisa la conexión y vuelve a intentar.',
            btn1:     true,
            btn1Text: 'Entendido'
        });
    }
}
