/*  Ventas › Vendido (pos-historial). Antes «Historial de ventas» (V2 del plan
    de Ventas); desde el 27/11/2026 vive en el menú de Ventas.

    Lista lo vendido: ventas de mostrador (V) por fecha de captura y pedidos
    (P) por lo que se cobró en el periodo. Arriba, los indicadores (kpisRow).
    El detalle, el cobro y quitar
    un pago son los de Pedidos con subclases: OrderDetail → SaleDetail y
    OrderPay → SalePayments. Un pedido abre el detalle de Pedidos, solo para ver.

    Manda el ctrl (ctrl-historial.php): todos ven lo mismo; solo Dueño o
    Supervisor (dataInit.can_all) cobran, cambian el cliente y descargan.
    Cancelar: quien tiene «Cancelar venta» (al inicio solo el Dueño), con su
    contraseña antes de abrir la ventana (askKey). `orders` apunta a esta pantalla porque el turno, el cierre y el
    cobro llaman orders.can(), orders.paintTurn() y orders.lsOrders().

    Apartados (plan-ventas-saldo.html, F4): Tipo «Apartados» lista los vivos
    sin entregar de cualquier fecha. Un apartado lo abona y lo entrega quien
    vende (data.can.pay / can.deliver); la fecha la cambia Dueño o Supervisor
    (changePickup) y al cancelarlo se elige devolver o retener el anticipo
    (cancelLayaway). Al liquidarlo, SalePayments pregunta si ya se entrega.
    Una venta a crédito también la abona quien vende («Registrar abono»).

    Por cobrar (F6): Tipo «Por cobrar» lista las V con saldo de cualquier
    fecha, la más vieja arriba, con su antigüedad bajo la Fecha y los
    indicadores por tramo (0–7, 8–30, más de 30 días) y vencidas (paintDue). */

let api = 'ctrl/ctrl-historial.php';
let saleHistory, orders, orderDetail, orderPay, orderTurn, orderClosure;
let dataInit = {};

$(async () => {
    dataInit     = (await useFetch({ url: api, data: { opc: 'init' } })) || {};
    orderTurn    = new OrderTurn('ctrl/ctrl-turno.php', 'root');
    orderClosure = new OrderClosure('ctrl/ctrl-cierre.php', 'root');
    orderDetail  = new SaleDetail(api, 'root');
    orderPay     = new SalePayments(api, 'root');
    saleHistory  = new SaleHistory(api, 'root');
    orders       = saleHistory;

    // «Todas las sucursales» de la barra (navbar.offerAll): la elección es solo de Vendido.
    saleHistory.all = !!(dataInit.all && window.navbar && typeof navbar.offerAll === 'function' && navbar.offerAll('vendido', dataInit.all));

    saleHistory.init();
});

// -- SaleHistory --

class SaleHistory extends Templates {

    // -- Initial --

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'SaleHistory';
        // Los rangos del selector de Tickets/Cierre (cortes.js), más «Ayer».
        this.ranges       = { today: 'Hoy', yesterday: 'Ayer', last7: 'Últimos 7 días', month: 'Mes actual', lastMonth: 'Mes anterior' };
        this.period       = 'day';  // 'day' = Fecha, 'range' = Rango (filterBar › periodBox)
        // «Apartados» y «Por cobrar»: sin importar el periodo ni el turno (ctrl › qListSales).
        this.kinds        = [{ id: 'all', valor: 'Todo' }, { id: 'sale', valor: 'Ventas' }, { id: 'order', valor: 'Pedidos' }, { id: 'layaway', valor: 'Apartados' }, { id: 'due', valor: 'Por cobrar' }];
        this.exporting    = false;
        this.all          = false;  // «Todas las sucursales»: solo para ver (la de otra se cambia eligiéndola en la barra)
        this.sortKey      = 'pro:vendido:orden:v1';   // el orden de columna elegido, por Tipo (sortSaved)
    }

    // La Cajera ve lo mismo que el Dueño, pero solo ve.
    get readOnly() {
        return !dataInit.can_all;
    }

    get filters() {
        return {
            ...getDataRangePicker(this.period === 'range' ? 'his_calendar' : 'his_day'),
            turn_id:   $('#his_turn').val() || 0,
            method_id: $('#his_method').val() || 0,
            kind:      $('#his_kind').val() || 'all',
            status_id: $('#his_status').val() || 0,
            all:       this.all ? 1 : 0
        };
    }

    // -- Interface --

    init() {
        this.render();
    }

    render() {
        this.layout();
        this.header();

        if (dataInit.status != 200) return this.blocked(dataInit.message || 'No se pudo cargar lo vendido. Recarga la página.');

        if (!this.canHistory('show')) return this.blocked('Tu rol no tiene permiso para ver lo vendido en esta sucursal.');

        this.filterBar();
        this.lsOrders();
    }

    layout() {
        this.createLayout({
            parent: 'root',
            design: false,
            data: {
                id:    `page${this.PROJECT_NAME}`,
                class: 'flex flex-1 flex-col gap-[16px]',
                container: [
                    { type: 'div', id: `header${this.PROJECT_NAME}`, class: 'w-full' },
                    { type: 'div', id: `kpis${this.PROJECT_NAME}`, class: 'w-full' },
                    { type: 'div', id: `body${this.PROJECT_NAME}`, class: 'w-full flex flex-1 flex-col' }
                ]
            }
        });

        // La tarjeta llena el alto del módulo, como Pedidos.
        this.primaryLayout({
            parent: `body${this.PROJECT_NAME}`,
            id:     this.PROJECT_NAME,
            class:  'ord-card flex flex-1 flex-col',
            card: {
                name:      `card${this.PROJECT_NAME}`,
                class:     'flex flex-1 flex-col',
                filterBar: { class: 'w-full mb-[14px]' },
                container: { class: 'w-full' }
            }
        });

        // La tabla (Buscar y "Mostrar N registros" los pone su DataTable); la de la descarga va oculta.
        this.createLayout({
            parent: `container${this.PROJECT_NAME}`,
            design: false,
            data: {
                id:    `list${this.PROJECT_NAME}`,
                class: 'w-full',
                container: [
                    { type: 'div', id: `table${this.PROJECT_NAME}`, class: 'w-full' },
                    { type: 'div', id: `export${this.PROJECT_NAME}`, class: 'hidden' }
                ]
            }
        });
    }

    /*  Periodo, Turno, Método de pago, Tipo y Estado: uno por renglón en el
        celular, dos en tableta, tres desde 1024 px y los cinco desde 1280
        (Periodo y Turno más anchos). Buscar va en el DataTable de la lista
        (lsOrders), no aquí. En «Rango» el periodo toma una columna más por las
        dos fechas (order.css). */
    filterBar() {
        const col   = 'col-12 col-sm-6 col-lg-4 col-xl-3';
        const small = 'col-12 col-sm-6 col-lg-4 col-xl-2';

        this.createfilterBar({
            parent:     `filterBar${this.PROJECT_NAME}`,
            id:         `fb${this.PROJECT_NAME}`,
            prefijo:    'his_',
            coffeesoft: true,
            data: [
                {
                    opc:      'div',
                    id:       'hisPeriodWrap',
                    lbl:      'Periodo',
                    required: false,
                    class:    col
                },
                {
                    opc:      'select',
                    id:       'turn',
                    lbl:      'Turno',
                    required: false,
                    class:    col,
                    data:     [{ id: '', valor: 'Todos los turnos' }],
                    onchange: 'saleHistory.lsOrders()'
                },
                {
                    opc:      'select',
                    id:       'method',
                    lbl:      'Método de pago',
                    required: false,
                    class:    small,
                    data:     [{ id: '', valor: 'Todos' }, ...(dataInit.methods || [])],
                    onchange: 'saleHistory.lsOrders()'
                },
                {
                    opc:      'select',
                    id:       'kind',
                    lbl:      'Tipo',
                    required: false,
                    class:    small,
                    data:     this.kinds,
                    onchange: 'saleHistory.lsOrders()'
                },
                {
                    opc:      'select',
                    id:       'status',
                    lbl:      'Estado',
                    required: false,
                    class:    small,
                    data:     [{ id: '', valor: 'Todos' }, ...(dataInit.statuses || [])],
                    onchange: 'saleHistory.lsOrders()'
                }
            ]
        });

        this.periodBox();
    }

    /*  El periodo de Tickets/Cierre (cortes.js › periodBox): en una sola caja,
        Fecha o Rango (radios), la fecha o el rango y el ícono de calendario.
        Cada modo tiene su calendario; solo se ve el del modo elegido. Arranca en Fecha = hoy. */
    periodBox() {
        const locale = {
            format:           'DD/MM/YYYY',
            separator:        ' - ',
            firstDay:         1,
            customRangeLabel: 'Personalizado',
            daysOfWeek:       ['Do', 'Lu', 'Ma', 'Mi', 'Ju', 'Vi', 'Sá'],
            monthNames:       ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre']
        };
        const last7 = this.rangeDates('last7');

        $('#hisPeriodWrap').html(`
            <div class="ord-cutper">
                <label class="ord-cutper-opt"><input type="radio" name="hisPeriod" value="day"> Fecha</label>
                <label class="ord-cutper-opt"><input type="radio" name="hisPeriod" value="range"> Rango</label>
                <span class="ord-cutper-sep"></span>
                <input type="text" id="his_day" readonly>
                <input type="text" id="his_calendar" readonly>
                <i data-lucide="calendar" class="ord-cutper-ico"></i>
            </div>`);

        $(`input[name="hisPeriod"][value="${this.period}"]`).prop('checked', true);
        $('input[name="hisPeriod"]').on('change', (e) => this.setPeriod(e.target.value));

        // El ícono no recibe el clic (pointer-events: none): el clic en la caja, fuera de los radios y la fecha, abre el calendario del modo.
        $('#hisPeriodWrap .ord-cutper').on('click', (e) => {
            if (e.target !== e.currentTarget) return;

            const picker = $(this.period === 'range' ? '#his_calendar' : '#his_day').data('daterangepicker');

            if (picker) picker.show();
        });

        if (window.lucide) lucide.createIcons({ root: $('#hisPeriodWrap')[0] });

        dataPicker({
            parent: 'his_day',
            type:   'simple',
            rangeDefault: {
                singleDatePicker: true,
                startDate:        this.rangeDates('today')[0],
                showDropdowns:    true,
                autoApply:        true,
                locale:           locale
            },
            onSelect: () => this.onPeriodChange()
        });

        dataPicker({
            parent: 'his_calendar',
            type:   'all',
            rangepicker: {
                startDate:     last7[0],
                endDate:       last7[1],
                showDropdowns: true,
                autoApply:     true,
                locale:        locale,
                ranges:        Object.fromEntries(Object.entries(this.ranges).map(([range, label]) => [label, this.rangeDates(range)]))
            },
            onSelect: () => this.onPeriodChange()
        });

        this.paintPeriod();
    }

    // Solo se ve el calendario del modo elegido.
    paintPeriod() {
        $('#his_day').toggle(this.period === 'day');
        $('#his_calendar').toggle(this.period === 'range');
    }

    setPeriod(mode) {
        this.period = mode === 'range' ? 'range' : 'day';

        this.paintPeriod();
        this.onPeriodChange();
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
                    {
                        type:  'div',
                        class: 'flex items-center gap-[10px] flex-wrap',
                        children: [
                            { type: 'h1', class: 'cp-pagina-titulo', text: 'Ventas' },
                            // La Cajera ve todo, pero no cambia nada ni descarga.
                            ...(dataInit.status == 200 && this.readOnly ? [{ type: 'span', class: 'his-readonly', html: '<i data-lucide="eye" class="w-3.5 h-3.5"></i>Solo ver' }] : [])
                        ]
                    },
                    { type: 'p', class: 'cp-pagina-subtitulo', html: this.subtitle(scope) }
                ]
            }
        });

        if (dataInit.status != 200 || !this.canHistory('show')) return;

        this.paintTurn();
    }

    // Empresa · sucursal (o «Todas las sucursales»), como en Pedidos: en negritas y con el color de la marca (order.css › .ord-head-branch).
    subtitle(scope) {
        const branch = this.all ? 'Todas las sucursales' : scope.branch;

        if (!scope.company && !branch) return 'Ventas y pedidos cobrados de la sucursal';

        return [
            scope.company ? esc(scope.company) : '',
            branch ? `<b class="ord-head-branch">${esc(branch)}</b>` : ''
        ].filter(Boolean).join(' · ');
    }

    // «Descargar» del encabezado (solo Dueño o Supervisor). Sin franja de caja ni «Cierre del día» (lista del 08/12/2026).
    // orderTurn.sync() lo repinta.
    paintTurn() {
        if (!$(`#headerActions${this.PROJECT_NAME}`).length || !dataInit.can_export) return;

        this.createLayout({
            parent: `headerActions${this.PROJECT_NAME}`,
            design: false,
            data: {
                id:    `headerActionsBody${this.PROJECT_NAME}`,
                class: 'flex items-center gap-[12px] flex-wrap justify-end',
                container: [
                    { type: 'div', id: `headerButtons${this.PROJECT_NAME}`, class: 'flex' }
                ]
            }
        });

        this.coffeeForm({
            parent:       `headerButtons${this.PROJECT_NAME}`,
            id:           'formHeaderHistory',
            class:        'flex gap-[8px]',
            showRequired: false,
            json: [
                {
                    opc:       'button',
                    id:        'btnSoldExport',
                    class:     'col-auto',
                    text:      'Descargar',
                    icon:      'icon-download',
                    color_btn: 'outline',
                    onClick:   () => this.download()
                }
            ]
        });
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

    // Los turnos del periodo. Conserva el elegido si sigue en la lista.
    paintTurns(turns) {
        const select = $('#his_turn');
        if (!select.length) return;

        const current = String(select.val() || '');

        select.empty();

        [{ id: '', valor: 'Todos los turnos' }, ...turns].forEach((t) => select.append($('<option>', { value: t.id, text: t.valor })));

        select.val(turns.some((t) => String(t.id) === current) ? current : '');
    }

    /*  Los indicadores del periodo (kpisRow). Vendido = ventas + lo cobrado de
        pedidos, sin canceladas ni propinas. */
    paintSummary(s) {
        const kpis = $(`#kpis${this.PROJECT_NAME}`);

        if (!s) {
            kpis.empty();
            return;
        }

        if (this.filters.kind === 'layaway') return this.paintLayaways(s.layaway || {});
        if (this.filters.kind === 'due')     return this.paintDue(s.due || {});

        const count = Number(s.count || 0);

        this.kpisRow({
            parent:      `kpis${this.PROJECT_NAME}`,
            id:          `kpiRow${this.PROJECT_NAME}`,
            cols:        5,
            cardClass:   'his-kpi bg-white rounded-lg border border-gray-200 px-3 py-3',
            activeClass: '',
            valueClass:  'text-xl font-bold text-left',
            json: [
                { id: 'kpiSold',   label: 'Vendido',          value: money(s.total),                         icon: 'trending-up',    tone: 'success' },
                { id: 'kpiSales',  label: 'Ventas',           value: String(Number(s.sales || 0)),           icon: 'shopping-bag',   tone: 'default' },
                { id: 'kpiOrders', label: 'Pedidos cobrados', value: String(Number(s.orders || 0)),          icon: 'clipboard-list', tone: 'info' },
                { id: 'kpiAvg',    label: 'Ticket promedio',  value: money(count ? s.total / count : 0),     icon: 'calculator',     tone: 'default' },
                { id: 'kpiCancel', label: 'Canceladas',       value: String(Number(s.cancelled || 0)),       icon: 'ban',            tone: Number(s.cancelled) > 0 ? 'danger' : 'default' }
            ]
        });
    }

    // Tipo «Apartados»: cuántos, lo que resta por cobrar, los listos para entregar y los vencidos.
    paintLayaways(l) {
        const expired = Number(l.expired || 0);

        this.kpisRow({
            parent:      `kpis${this.PROJECT_NAME}`,
            id:          `kpiRow${this.PROJECT_NAME}`,
            cols:        4,
            cardClass:   'his-kpi bg-white rounded-lg border border-gray-200 px-3 py-3',
            activeClass: '',
            valueClass:  'text-xl font-bold text-left',
            json: [
                { id: 'kpiLayaway', label: 'Apartados',           value: String(Number(l.count || 0)), icon: 'package',       tone: 'info' },
                { id: 'kpiRest',    label: 'Por cobrar',          value: money(l.rest || 0),           icon: 'hourglass',     tone: 'default' },
                { id: 'kpiReady',   label: 'Listos para entregar', value: String(Number(l.ready || 0)), icon: 'package-check', tone: 'success' },
                { id: 'kpiExpired', label: 'Vencidos',            value: String(expired),              icon: 'calendar-x',    tone: expired > 0 ? 'danger' : 'default' }
            ]
        });
    }

    /*  Tipo «Por cobrar»: todo lo que deben las ventas y, por antigüedad, cuánto
        hay en cada tramo (debajo, cuántas ventas). Vencidas = apartado que pasó
        su fecha para recoger o cuenta pendiente que pasó su fecha de pago. */
    paintDue(d) {
        const tramo   = (key) => d[key] || { count: 0, rest: 0 };
        const overdue = Number(d.overdue || 0);
        const ventas  = (n) => `${Number(n || 0)} ${Number(n) === 1 ? 'venta' : 'ventas'}`;
        const json    = [
            { id: 'kpiDue',     label: 'Por cobrar',     value: money(d.rest || 0),         icon: 'hand-coins',  tone: 'default', sub: ventas(d.count) },
            { id: 'kpiDue7',    label: '0 a 7 días',     value: money(tramo('d7').rest),    icon: 'clock',       tone: 'success', sub: ventas(tramo('d7').count) },
            { id: 'kpiDue30',   label: '8 a 30 días',    value: money(tramo('d30').rest),   icon: 'hourglass',   tone: 'warning', sub: ventas(tramo('d30').count) },
            { id: 'kpiDueOld',  label: 'Más de 30 días', value: money(tramo('old').rest),   icon: 'alarm-clock', tone: Number(tramo('old').count) > 0 ? 'danger' : 'default', sub: ventas(tramo('old').count) },
            { id: 'kpiOverdue', label: 'Vencidas',       value: money(d.overdue_rest || 0), icon: 'calendar-x',  tone: overdue > 0 ? 'danger' : 'default', sub: ventas(overdue) }
        ];

        this.kpisRow({
            parent:      `kpis${this.PROJECT_NAME}`,
            id:          `kpiRow${this.PROJECT_NAME}`,
            cols:        5,
            cardClass:   'his-kpi bg-white rounded-lg border border-gray-200 px-3 py-3',
            activeClass: '',
            valueClass:  'text-xl font-bold text-left',
            json:        json
        });

        // kpisRow no trae renglón secundario: «N ventas» va debajo del monto.
        json.forEach((k) => $(`#${k.id}_value`).after(`<p class="his-kpi-sub">${esc(k.sub)}</p>`));
    }

    /*  En «Apartados» y «Por cobrar» el periodo y el turno no cuentan: se
        apagan para que no parezca que filtran. */
    paintKind() {
        const why = {
            layaway: 'Apartados muestra todos los que siguen sin entregar, de cualquier fecha.',
            due:     'Por cobrar muestra todo lo que se debe, de cualquier fecha.'
        }[this.filters.kind] || '';
        const off = why !== '';

        $('#hisPeriodWrap').toggleClass('his-off', off).attr('title', why);
        $('#his_turn').prop('disabled', off).attr('title', why);
    }

    // Los renglones que coinciden con el Buscar del DataTable (la descarga lleva lo mismo que se ve).
    matches(rows) {
        const id    = `#tb${this.PROJECT_NAME}`;
        const plain = (text) => String(text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
        const query = plain($.fn.dataTable.isDataTable(id) ? $(id).DataTable().search().trim() : '');

        if (!query) return rows;

        return rows.filter((r) => plain([r.Folio, r.Cliente, r['Atendió']].join(' ')).includes(query));
    }

    /*  Descargar (solo Dueño o Supervisor; el ctrl lo vuelve a revisar): pide lo
        de los filtros sin HTML (lsExport), lo pinta en una tabla oculta y
        createExcel la guarda. ExcelJS se carga la primera vez (pedido-cierre.js). */
    async download() {
        if (!dataInit.can_export || this.exporting) return;

        this.exporting = true;

        const filters = this.filters;
        const data    = await useFetch({ url: this._link, data: { opc: 'lsExport', ...filters } });

        if (!data || data.status != 200) {
            this.exporting = false;
            alert({ icon: 'error', title: 'No se pudo descargar', text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        const rows = this.matches(data.row || []);

        if (!rows.length) {
            this.exporting = false;
            alert({ icon: 'info', title: 'Nada que descargar', text: 'No hay ventas ni cobros con estos filtros.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        try {
            await ordLoadScript(ordPluginUrl(ORD_DAY_LIBS.excel));
        } catch (e) {
            this.exporting = false;
            alert({ icon: 'error', title: 'No se pudo descargar', text: 'No cargó la librería de Excel. Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        this.createCoffeeTable3({
            parent: `export${this.PROJECT_NAME}`,
            id:     `tbExport${this.PROJECT_NAME}`,
            theme:  'light',
            data:   { row: rows },
            right:  [9, 10, 11]
        });

        this.createExcel({
            tableId:   `tbExport${this.PROJECT_NAME}`,
            fileName:  `vendido_${filters.fi}_${filters.ff}`,
            onSuccess: () => alert({ icon: 'success', title: 'Descarga lista', timer: 1600 }),
            onError:   () => {}
        });

        this.exporting = false;
    }

    // -- CRUD --

    /*  La lista con createTable: createCoffeeTable3 (coffeesoft) y su DataTable
        (simple_data_table_filter: trae Buscar y "Mostrar N registros"). Los
        filtros van en data; createTable junta la barra (idFilterBar). */
    lsOrders() {
        this.paintKind();

        $('ul.ct3-dropdown-menu').remove();

        this.createTable({
            parent:      `table${this.PROJECT_NAME}`,
            idFilterBar: `filterBar${this.PROJECT_NAME}`,
            data:        { opc: 'lsSales', ...this.filters },
            coffeesoft:  true,
            conf:        { datatable: true, fn_datatable: 'simple_data_table_filter', pag: 10 },
            attr: {
                id:      `tb${this.PROJECT_NAME}`,
                theme:   'light',
                striped: true,
                hover:   true,
                f_size:  13,
                // Folio 1 · Sucursal 2 · Fecha 3 · Cliente 4 · Pago 5 · Total 6 · Deuda 7 · Atendió 8 · Tipo 9 · Estado 10 · acciones 11
                right:   [6, 7],
                center:  [1, 2, 3, 5, 8, 9, 10, 11],
                ...ORD_TABLE,
                ...this.emptyState()
            },
            success: (data) => this.onList(data)
        });
    }

    // createTable llama success antes de pintar la tabla: lo de las filas va después (paintRows).
    onList(data) {
        const loaded = Boolean(data && data.status == 200);

        if (!loaded) alert({ icon: 'error', title: 'No se pudo cargar lo vendido', text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });

        if (loaded) this.paintTurns(data.turns || []);

        this.paintSummary(loaded ? data.summary : null);

        setTimeout(() => this.paintRows(), 0);
    }

    // Las canceladas en gris (de todas las páginas) y la cebra en el orden que se ve al buscar o paginar.
    paintRows() {
        const id = `#tb${this.PROJECT_NAME}`;

        if (!$.fn.dataTable.isDataTable(id)) return;

        const table = $(id).DataTable();
        const tbody = $(id).find('tbody')[0];

        $(table.rows().nodes()).find('[data-cancelled]').closest('tr').addClass('ord-row-cancel');

        // Cobrar, cancelar o cambiar un filtro vuelve a armar la tabla: sigue con el orden que se eligió.
        const order = this.sortSaved(table.columns().count());

        if (order.length) table.order(order).draw(false);

        ordStripe(tbody);

        $(id).off('draw.dt.his').on('draw.dt.his', () => {
            ordStripe(tbody);
            $('ul.ct3-dropdown-menu').addClass('hidden');
        });

        $(id).off('order.dt.his').on('order.dt.his', () => this.sortSave(table.order()));
    }

    /*  El orden vive en la pestaña (sessionStorage), uno por Tipo: cada Tipo trae
        sus columnas. Un orden que ya no cabe en la tabla se descarta. */
    sortSaved(cols) {
        try {
            const saved = JSON.parse(sessionStorage.getItem(this.sortKey) || '{}') || {};
            const order = Array.isArray(saved[this.filters.kind]) ? saved[this.filters.kind] : [];
            const valid = order.every((o) => Array.isArray(o) && Number.isInteger(o[0]) && o[0] >= 0 && o[0] < cols && ['asc', 'desc'].includes(o[1]));

            return valid ? order.map((o) => [o[0], o[1]]) : [];
        } catch (e) {
            return [];
        }
    }

    sortSave(order) {
        try {
            const saved = JSON.parse(sessionStorage.getItem(this.sortKey) || '{}') || {};

            saved[this.filters.kind] = (order || []).map((o) => [o[0], o[1]]);
            sessionStorage.setItem(this.sortKey, JSON.stringify(saved));
        } catch (e) {
            // Sin almacenamiento la tabla vuelve a su orden de siempre en cada refresco.
        }
    }

    // -- Complements --

    onBranchChange() {
        location.reload();
    }

    // Otro periodo trae otros turnos: el elegido ya no aplica.
    onPeriodChange() {
        $('#his_turn').val('');
        this.lsOrders();
    }

    // Lo que piden el turno, el cierre y el cobro (permisos de pos-ventas).
    can(action) {
        return (dataInit.actions || []).includes(action);
    }

    canHistory(action) {
        return (dataInit.history || []).includes(action);
    }

    rangeDates(range) {
        const server = moment(dataInit.today, 'YYYY-MM-DD', true);
        const today  = server.isValid() ? server : moment();

        switch (range) {
            case 'today':     return [today.clone(), today.clone()];
            case 'yesterday': return [today.clone().subtract(1, 'days'), today.clone().subtract(1, 'days')];
            case 'last7':     return [today.clone().subtract(6, 'days'), today.clone()];
            case 'lastMonth': return [today.clone().subtract(1, 'months').startOf('month'), today.clone().subtract(1, 'months').endOf('month')];
            default:          return [today.clone().startOf('month'), today.clone()];
        }
    }

    // Si la carga falla lo avisa onList; aquí solo el mensaje de la lista vacía.
    emptyState() {
        if (this.filters.kind === 'layaway') return { emptyMessage: 'No hay apartados sin entregar', emptyIcon: 'icon-box' };
        if (this.filters.kind === 'due')     return { emptyMessage: 'Nadie debe nada en esta sucursal', emptyIcon: 'icon-ok' };

        return { emptyMessage: 'No hay ventas ni cobros con estos filtros', emptyIcon: 'icon-calendar-1' };
    }
}

// -- SaleDetail --

/*  El detalle de Pedidos con lo de una venta: sin entrega ni edición, con
    propina, turno y cierre del día, y los botones Cambiar cliente y Cancelar.
    Un pedido (showOrder) abre el detalle de Pedidos tal cual, solo para ver:
    kind = 'order' hace que cada parte use la de OrderDetail y pide getPedido.
    Es la misma instancia (orderDetail) para que las galerías del pastel y la
    impresión sigan apuntando a ella. */
class SaleDetail extends OrderDetail {

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'SaleDetail';
        this.editable     = false;
        this.busy         = false;
        this.last         = null;   // la última venta abierta (SalePayments la lee)
        this.kind         = 'sale'; // 'sale' (V) u 'order' (P, solo ver)
        this.all          = true;   // el pedido cobrado aquí puede ser de otra sucursal
        this.sheetLoading = false;  // la ficha del producto va en camino (productInfo)
    }

    get isOrder() {
        return this.kind === 'order';
    }

    async fetchOrder(id) {
        if (this.isOrder) return this.fetchPedido(id);

        const data = await super.fetchOrder(id);

        if (data) this.last = data;

        return data;
    }

    // El de OrderDetail.fetchOrder con getPedido (ctrl-historial): el pedido sin acciones.
    async fetchPedido(id) {
        if (this.loading) return null;

        this.loading = true;

        const data = await useFetch({ url: this._link, data: { opc: 'getPedido', id: id, all: 1 } });

        this.loading = false;

        if (!data || data.status != 200) {
            alert({ icon: 'error', text: (data && data.message) || 'No se pudo abrir el pedido.', btn1: true });
            return null;
        }

        this.limited = !!data.limited;
        this.last    = data;

        return data;
    }

    // Un pedido cobrado: el detalle de Pedidos, solo para ver.
    async showOrder(id) {
        this.kind = 'order';

        return super.show(id);
    }

    // «Imprimir» del menú de la fila: kind 'order' imprime el ticket de pedido.
    print(id, kind = 'sale') {
        this.kind = kind;

        return super.print(id);
    }

    // En un pedido solo «Imprimir»: se cobra, entrega o cancela en Pedidos.
    // En una venta, Enviar ticket, Cambiar cliente y Cancelar venta (saleActions), a la izquierda del pie;
    // en un apartado, «Entregar» junto a Cerrar (saleMain).
    actions(data) {
        if (!this.isOrder) return { main: this.saleMain(data), side: this.saleActions(data) };

        const side = (data.actions || []).includes('print')
            ? ['<button type="button" class="ord-act" onclick="orderDetail.printData(orderDetail.last)"><i data-lucide="printer" class="w-4 h-4"></i>Imprimir</button>']
            : [];

        return { main: [], side: side };
    }

    // «Editar entrega» (encabezado de Información en Pedidos): aquí el pedido es solo para ver.
    deliveryButton() {
        return '';
    }

    async show(id) {
        $('ul.ct3-dropdown-menu').addClass('hidden');

        this.kind = 'sale';

        const data = await this.fetchOrder(id);
        if (!data) return;

        const o        = data.order;
        const canPrint = (data.actions || []).includes('print');

        this.galleries = {};

        this.csModal({
            id:         'modalOrderDetails',
            title:      `Venta V${o.folio || o.id}`,
            lucideIcon: 'receipt',
            width:      'max-w-5xl',
            saveText:   false,
            cancelText: 'Cerrar',
            action:     canPrint ? { text: 'Imprimir', lucideIcon: 'printer', onClick: () => this.printData(data) } : null,
            body: `
                <div id="orderDetailsContainer" class="flex flex-col lg:flex-row gap-[16px] p-[20px] h-[70vh] overflow-y-auto">
                    <div class="lg:w-1/3 flex flex-col gap-[16px] min-w-0">
                        ${this.infoOrder(data)}
                        ${this.infoSales(data)}
                        ${this.historyCard(data.history || [])}
                    </div>
                    <div class="lg:w-2/3 min-w-0">
                        ${this.listProducts(data.lines || [])}
                    </div>
                </div>`
        });

        $('#modalOrderDetails .cs-modal-title').after(this.badges(data));

        // Enviar ticket, Cambiar cliente y Cancelar venta van en el pie, como en Pedidos.
        this.footActions(data);
        this.bindGalleries();

        if (window.lucide) lucide.createIcons();
    }

    // -- Insignias bajo el titulo --

    badges(data) {
        if (this.isOrder) return super.badges(data);

        const o      = data.order;
        const tone   = this.tones()[Number(o.sale_status_id)] || 'bg-slate-100 text-slate-600';
        const chip   = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap';
        const turn   = o.turn_folio
            ? `<span class="${chip} bg-gray-100 text-gray-600"><i data-lucide="timer" class="w-3 h-3"></i>Turno ${esc(o.turn_folio)} · ${o.turn_status === 'open' ? 'abierto' : 'cerrado'}</span>`
            : '';

        return `
            <div class="flex flex-wrap items-center gap-1.5 mt-1">
                <span class="${chip} bg-gray-100 text-gray-600"><i data-lucide="house" class="w-3 h-3"></i>${esc(data.branch)}</span>
                <span class="${chip} ${tone}">${esc(o.status || 'Sin estado')}</span>
                ${this.layawayChip(o, chip)}
                <span class="${chip} bg-gray-100 text-gray-600"><i data-lucide="store" class="w-3 h-3"></i>Mostrador</span>
                ${turn}
            </div>`;
    }

    // Apartado vivo: Apartado (violeta), Vencido (rojo) o Listo para entregar (verde), como la lista.
    layawayChip(o, chip) {
        if (Number(o.layaway) !== 1) return '';

        const states = {
            open:    ['bg-violet-50 text-violet-700', 'package', 'Apartado'],
            expired: ['bg-red-50 text-red-700', 'calendar-x', 'Vencido'],
            ready:   ['bg-emerald-50 text-emerald-700', 'package-check', 'Listo para entregar']
        };
        const [tone, icon, text] = states[o.layaway_state] || states.open;

        return `<span class="${chip} ${tone}"><i data-lucide="${icon}" class="w-3 h-3"></i>${text}</span>`;
    }

    // -- Informacion de la venta --

    infoOrder(data) {
        if (this.isOrder) return super.infoOrder(data);

        const o       = data.order;
        const none    = '<span class="font-normal text-gray-400">Sin registro</span>';
        const contact = [o.phone, o.email].filter(Boolean).map(esc).join(' · ');

        const rows = [
            this.infoRow('file-text', 'Folio', `V${esc(o.folio || o.id)}`),
            this.infoRow('user', 'Cliente', o.customer ? esc(o.customer) : 'Público en general', contact),
            this.infoRow('clock', 'Fecha', ordDate(o.created_at, true)),
            this.infoRow('user-pen', 'Atendió', o.created_by ? esc(o.created_by) : none),
            this.infoRow('timer', 'Turno', o.turn_folio ? esc(o.turn_folio) : none, o.turn_folio ? (o.turn_status === 'open' ? 'Abierto' : 'Cerrado') : '')
        ];

        if (o.closure_day) rows.push(this.infoRow('calendar-check', 'Cierre del día', ordDate(o.closure_day)));

        // Apartado: hasta cuándo se guarda (vencido, sigue apartado hasta que el Dueño decida). A crédito: la fecha de pago, si se dio.
        if (Number(o.layaway) === 1 && o.delivery_date) {
            const late = o.layaway_state === 'expired' || (o.layaway_state === 'ready' && o.delivery_date < dataInit.today);

            rows.push(this.infoRow('calendar', 'Recoger antes del', ordDate(o.delivery_date), late ? '<span class="text-red-600 font-semibold">Venció</span>' : ''));
        }

        if (o.due_date) rows.push(this.infoRow('calendar', 'Fecha de pago', ordDate(o.due_date)));

        const note = o.note
            ? `<div class="ord-well mt-2 p-[10px] rounded-lg bg-[#fff] border-[1px] border-gray-200 text-[12px] text-gray-600">
                   <span class="block text-[10.5px] font-semibold uppercase tracking-wide text-gray-400 mb-0.5">Nota</span>${esc(o.note)}
               </div>`
            : '';

        return this.card('info', 'Información de la venta', `<div class="divide-y divide-gray-200">${rows.join('')}</div>${note}${this.cancelBox(o)}`);
    }

    /*  Los botones del pie (footActions), con la regla de Pedidos que manda el
        ctrl (saleBundle): Enviar ticket = imprimir; Cambiar cliente = editar
        (update), como «Editar pedido»; Cancelar venta = cancel. */
    /*  «Entregar» del apartado, junto a Cerrar. Con saldo se ve apagado con su
        porqué (order.css › .ord-locked): primero se cobra. */
    saleMain(data) {
        const o   = data.order;
        const id  = Number(o.id);
        const can = data.can || {};

        if (Number(o.layaway) !== 1) return [];

        if (can.deliver) {
            return [`<button type="button" class="ord-deliver" onclick="orderDetail.deliver(${id}, { fromDetail: true })">
                         <i data-lucide="package-check" class="w-4 h-4"></i>Entregar
                     </button>`];
        }

        if (!can.deliver_reason) return [];

        return [`<span class="ord-locked" title="${esc(can.deliver_reason)}">
                     <button type="button" class="ord-deliver" disabled><i data-lucide="package-check" class="w-4 h-4"></i>Entregar</button>
                 </span>`];
    }

    saleActions(data) {
        const id  = Number(data.order.id);
        const can = data.can || {};
        const out = [];

        // Apartado: otra fecha para recoger (Dueño o Supervisor).
        if (can.pickup) {
            out.push(`<button type="button" class="ord-act" onclick="orderDetail.changePickup(${id})">
                          <i data-lucide="calendar" class="w-4 h-4"></i>Cambiar fecha
                      </button>`);
        }

        /*  V7: el enlace solo llega con el permiso de imprimir. El botón verde de
            WhatsApp del detalle de alpha («Reenviar»), igual que en Pedidos
            (order.css › .ord-wa): el logo es de fontello, Lucide no trae marcas. */
        if (data.share && data.share.link) {
            out.push(`<button type="button" class="ord-act ord-wa" title="Mandar el ticket al WhatsApp del cliente" onclick="orderDetail.shareTicket()">
                          <i class="icon-whatsapp ord-wa-ico" aria-hidden="true"></i>Enviar por WhatsApp
                      </button>`);
        }

        if (can.customer) {
            out.push(`<button type="button" class="ord-act" onclick="orderDetail.changeCustomer(${id})">
                          <i data-lucide="user-pen" class="w-4 h-4"></i>Cambiar cliente
                      </button>`);
        }

        // Editar: vuelve a la caja con el mismo folio («Reabrir venta», solo del turno abierto).
        if (can.reopen) {
            out.push(`<button type="button" class="ord-act" onclick="orderDetail.reopen(${id}, { fromDetail: true })">
                          <i data-lucide="pencil-line" class="w-4 h-4"></i>Editar venta
                      </button>`);
        }

        if (can.cancel) {
            out.push(`<button type="button" class="ord-sale-cancel" onclick="orderDetail.cancel(${id}, { fromDetail: true })">
                          <i data-lucide="circle-x" class="w-4 h-4"></i>${Number(data.order.layaway) === 1 ? 'Cancelar apartado' : 'Cancelar venta'}
                      </button>`);
        }

        return out;
    }

    // -- Enviar ticket (V7) --

    shareTicket() {
        const data = this.last;

        if (!data) return;

        this.ticketShare(data.share, data.ticket || {});
    }

    cancelBox(o) {
        if (this.isOrder) return super.cancelBox(o);

        return super.cancelBox(o).replace('Pedido cancelado', 'Venta cancelada');
    }

    // En una venta la tarjeta se llama «Historial» (lista del 08/12/2026); el pedido conserva «Bitácora».
    historyCard(history) {
        const html = super.historyCard(history);

        return this.isOrder ? html : html.replace('Bitácora', 'Historial');
    }

    // -- Resumen de pago --

    // Lo que se debe es el total más la propina (order.due, del ctrl).
    infoSales(data) {
        if (this.isOrder) return super.infoSales(data);

        const o         = data.order;
        const can       = data.can || {};
        const cancelled = Number(o.sale_status_id) === 4;
        const total     = Number(o.total || 0);
        const tip       = Number(o.tip_amount || 0);
        const due       = o.due !== undefined ? Number(o.due) : ordRound(total + tip);
        const paid      = Number(o.paid || 0);
        const discount  = Number(o.discount_amount || 0);
        const balance   = ordRound(due - paid);
        const payments  = data.payments || [];

        // Letra de 12 px y totales de 14, como en Pedidos (pedido-detalle.js › infoSales).
        const line = (label, value, cls) => `
            <div class="flex items-center justify-between text-[12px] py-1">
                <span class="text-gray-500">${label}</span><span class="${cls || 'text-gray-800'}">${value}</span>
            </div>`;

        let discountHtml = '';

        if (discount > 0) {
            const why = [o.discount_percent > 0 ? `${Number(o.discount_percent)}%` : '', o.discount_reason, o.discount_note]
                .filter(Boolean).map(esc).join(' · ');

            discountHtml = line('Descuento', `−${money(discount)}`, 'font-semibold text-amber-600')
                         + (why ? `<p class="text-[11px] text-amber-600 text-right -mt-0.5 mb-1">${why}</p>` : '');
        }

        const tipHtml = tip > 0.005
            ? line('Propina', money(tip)) + line('Cobrado', money(due), 'text-[14px] font-bold text-gray-900')
            : '';

        // A crédito o pendiente: lo que falta es la cuenta del cliente. Apartado: lo que resta para llevárselo.
        const owes = Number(o.layaway) === 1 ? line('Resta', money(balance), 'text-[14px] font-bold text-violet-700')
                   : Number(o.on_credit) === 1 ? line('A crédito', money(balance), 'text-[14px] font-bold text-amber-600')
                   : Number(o.on_pending) === 1 ? line('Pendiente', money(balance), 'text-[14px] font-bold text-amber-600')
                   : line('Saldo', money(balance), 'text-[14px] font-bold text-red-600');

        const balanceHtml = cancelled
            ? line('Saldo', 'No se cobra', 'font-semibold text-gray-400')
            : balance > 0.005
                ? owes
                : balance < -0.005
                    ? line('Saldo a favor', money(Math.abs(balance)), 'text-[14px] font-bold text-sky-700')
                    : line('Saldo', '-', 'text-[14px] font-bold text-gray-400');

        // La papelera solo en pagos de un turno abierto: el corte cerrado no se mueve.
        const rows = payments.map((p) => this.paymentRow(p, o.id, can.delete_payment && p.turn_status !== 'closed')).join('');

        const body = `
            ${line('Subtotal', money(o.subtotal))}
            ${discountHtml}
            ${line('Total', money(total), tip > 0.005 ? 'font-semibold text-gray-800' : 'text-[14px] font-bold text-gray-900')}
            ${tipHtml}

            <p class="text-[10.5px] font-semibold uppercase tracking-wide text-gray-400 mt-[12px] mb-1">Pagos (${payments.length})</p>
            ${payments.length
                ? `<div class="border-l-2 border-gray-200 pl-[12px] flex flex-col gap-2">${rows}</div>`
                : '<p class="text-[12px] text-gray-400 mb-0">Sin pagos registrados.</p>'}

            <div class="border-t-[1px] border-gray-200 mt-[12px] pt-2">
                ${line('Pagado', money(paid), 'font-semibold text-emerald-700')}
                ${balanceHtml}
            </div>`;

        // Lo que el cliente debe de una venta a crédito se paga con abonos.
        const owing = Number(o.on_credit) === 1 || Number(o.on_pending) === 1;

        const pay = can.pay
            ? `<button type="button" class="ord-pay-open" onclick="orderPay.open(${Number(o.id)}, true)">
                   <i data-lucide="${owing ? 'hand-coins' : 'banknote'}" class="w-4 h-4"></i>${owing ? 'Registrar abono' : 'Cobrar'}
               </button>`
            : '';

        return this.card('wallet', 'Resumen de pago', body, pay);
    }

    listProducts(lines) {
        if (this.isOrder) return super.listProducts(lines);

        return super.listProducts(lines)
            .replace('Productos del pedido', 'Productos de la venta')
            .replace('Este pedido no contiene productos.', 'Esta venta no contiene productos.');
    }

    // -- Ficha del producto --

    /*  Venta: el renglón con producto del Catálogo se toca para ver su ficha
        sin salir del modal (productInfo). La línea libre y el pastel
        personalizado no tienen ficha. */
    cardNormal(l) {
        const html = super.cardNormal(l);
        const id   = Number(l.product_id || 0);

        if (this.isOrder || !id) return html;

        const name = l.name || l.product_name || 'el producto';
        const hint = '<span class="ord-line-hint">Ver producto<i data-lucide="chevron-right" class="w-3.5 h-3.5"></i></span>';

        return `
            <div class="ord-line-link" role="button" tabindex="0" aria-label="Ver la ficha de ${esc(name)}"
                 onclick="orderDetail.productInfo(${id})" onkeydown="if (event.key === 'Enter') orderDetail.productInfo(${id})">
                ${html.replace('c/u</p>', `c/u</p>${hint}`)}
            </div>`;
    }

    /*  Pide la ficha (ctrl › getProductInfo) y la pinta en lugar del detalle,
        dentro del mismo modal. «Volver a la venta» (closeProduct) regresa lo
        que había sin volver a pedirlo. */
    async productInfo(id) {
        if (this.sheetLoading) return;

        this.sheetLoading = true;

        const data = await useFetch({ url: this._link, data: { opc: 'getProductInfo', id } });

        this.sheetLoading = false;

        if (!data || data.status != 200) {
            alert({ icon: 'error', text: (data && data.message) || 'No se pudo abrir el producto.', btn1: true });
            return;
        }

        const box = $('#orderDetailsContainer');

        box.find('#saleProductView').remove();
        box.children().hide();
        box.append(this.productView(data)).scrollTop(0);

        if (window.lucide) lucide.createIcons();
    }

    closeProduct() {
        const box = $('#orderDetailsContainer');

        box.find('#saleProductView').remove();
        box.children().show();
        box.scrollTop(0);
    }

    /*  Como el «Detalle del Producto» de Pulpos: datos y foto, existencias por
        sucursal, lista de precios y los últimos 5 movimientos. Sin costo
        (la Cajera), no salen Costo, Margen ni Ganancia. */
    productView(data) {
        const p     = data.product || {};
        const costs = p.cost !== null && p.cost !== undefined;
        const codes = [p.barcode ? `Cód. de barras: ${esc(p.barcode)}` : '', p.sku ? `SKU: ${esc(p.sku)}` : ''].filter(Boolean).join(' · ');
        const photo = p.image
            ? orderImg(p.image, 'w-full h-full object-cover', p.name)
            : '<div class="w-full h-full flex items-center justify-center text-gray-300"><i data-lucide="image" class="w-1/3 h-1/3"></i></div>';

        const stat = (label, value, sub) => `
            <div class="min-w-0">
                <span class="block text-[12px] text-gray-500">${label}</span>
                <span class="block text-lg font-bold text-gray-900">${value}</span>
                ${sub ? `<span class="block text-[11.5px] text-gray-400">${sub}</span>` : ''}
            </div>`;

        const head = `
            <section class="ord-panel bg-gray-50 border-[1px] border-gray-200 rounded-xl p-[16px] flex flex-col-reverse sm:flex-row gap-[16px]">
                <div class="flex-1 min-w-0 flex flex-col gap-[14px]">
                    <div>
                        <p class="text-[12px] text-gray-500 mb-0">${p.category ? `Categoría ${esc(p.category)}` : 'Sin categoría'}</p>
                        <h4 class="text-base font-bold uppercase text-gray-900 mb-0 break-words">${esc(p.name)}</h4>
                        ${codes ? `<p class="text-[12px] text-gray-500 mb-0">${codes}</p>` : ''}
                    </div>
                    <div class="flex flex-wrap gap-x-[32px] gap-y-[10px]">
                        ${stat('Precio', money(p.price))}
                        ${costs ? stat('Costo', Number(p.cost) > 0 ? money(p.cost) : '—', Number(p.cost) > 0 ? '' : 'Sin capturar') : ''}
                        ${p.tracked ? stat('Existencias', this.qtyText(p.stock), this.unitName(p.unit)) : stat('Existencias', '—', 'No lleva inventario')}
                    </div>
                </div>
                <div class="w-28 h-28 sm:w-36 sm:h-36 rounded-lg overflow-hidden bg-gray-100 shrink-0">${photo}</div>
            </section>`;

        const stock = p.tracked
            ? this.sheetTable(
                [['Ubicación'], ['Existencias', 'is-num'], ['Cantidad mínima', 'is-num']],
                (data.branches || []).map((b) => `
                    <tr>
                        <td>${esc(b.name)}</td>
                        <td class="is-num${Number(b.stock) < 0 ? ' is-neg' : ''}">${this.qtyText(b.stock)}</td>
                        <td class="is-num">${this.qtyText(b.min)}</td>
                    </tr>`),
                'Sin existencias registradas.')
            : '<p class="text-[12.5px] text-gray-400 mb-0">No lleva inventario: no se cuentan sus existencias.</p>';

        const prices = this.sheetTable(
            [['Lista de precios'], ['Precio de venta', 'is-num'], ...(costs ? [['Margen', 'is-num'], ['Ganancia', 'is-num']] : [])],
            (data.prices || []).map((r) => `
                <tr>
                    <td>${esc(r.list)}</td>
                    <td class="is-num">${money(r.price)}</td>
                    ${costs ? `<td class="is-num">${r.margin === null ? '—' : `${r.margin}%`}</td><td class="is-num">${r.profit === null ? '—' : money(r.profit)}</td>` : ''}
                </tr>`),
            'Sin precio.');

        const moves = this.sheetTable(
            [['Fecha'], ['Movimiento'], ['Stock anterior', 'is-num'], ['Tipo'], ['Cantidad', 'is-num'], ['Nuevo stock', 'is-num'], ['Ubicación']],
            (data.moves || []).map((m) => `
                <tr>
                    <td class="whitespace-nowrap">${ordDate(m.at, true)}</td>
                    <td>${esc(m.what)}</td>
                    <td class="is-num">${m.prev === null ? '—' : this.qtyText(m.prev)}</td>
                    <td>${this.moveChip(m.type, Number(m.qty))}</td>
                    <td class="is-num ${Number(m.qty) < 0 ? 'is-neg' : 'is-pos'}">${Number(m.qty) > 0 ? '+' : ''}${this.qtyText(m.qty)}</td>
                    <td class="is-num">${m.post === null ? '—' : this.qtyText(m.post)}</td>
                    <td>${esc(m.place)}</td>
                </tr>`),
            'Todavía no tiene movimientos.');

        return `
            <div id="saleProductView" class="w-full min-w-0 flex flex-col gap-[16px]">
                <div class="flex items-center gap-[12px]">
                    <button type="button" class="ord-act" onclick="orderDetail.closeProduct()">
                        <i data-lucide="arrow-left" class="w-4 h-4"></i>Volver a la venta
                    </button>
                    <h4 class="text-sm font-semibold text-gray-800 mb-0">Detalle del producto</h4>
                </div>
                ${head}
                ${this.card('warehouse', 'Existencias por sucursal', stock)}
                ${this.card('tag', 'Precios', prices)}
                ${this.card('history', 'Últimos movimientos', moves)}
            </div>`;
    }

    // cols: [texto, clase]. rows: los <tr> ya armados.
    sheetTable(cols, rows, empty) {
        if (!rows.length) return `<p class="text-[12.5px] text-gray-400 mb-0">${empty}</p>`;

        return `
            <div class="overflow-x-auto">
                <table class="ord-sheet-table">
                    <thead><tr>${cols.map(([text, cls]) => `<th${cls ? ` class="${cls}"` : ''}>${text}</th>`).join('')}</tr></thead>
                    <tbody>${rows.join('')}</tbody>
                </table>
            </div>`;
    }

    // Entrada en verde, salida (venta incluida) en rojo; traspaso, ajuste y cancelación por su signo.
    moveChip(type, qty) {
        const tone = qty < 0 ? 'is-out' : 'is-in';
        const icon = qty < 0 ? 'arrow-down' : 'arrow-up';

        return `<span class="ord-sheet-chip ${tone}"><i data-lucide="${icon}" class="w-3 h-3"></i>${esc(type)}</span>`;
    }

    qtyText(n) {
        return Number(n || 0).toLocaleString('es-MX', { maximumFractionDigits: 3 });
    }

    // Sin unidad en su ficha se cuenta por pieza.
    unitName(code) {
        const names = { KG: 'Kilogramos', LT: 'Litros', ML: 'Mililitros', PZA: 'Piezas', PAQ: 'Paquetes', BOLSA: 'Bolsas', CAJA: 'Cajas' };
        const key   = String(code || '').trim().toUpperCase();

        return key === '' ? 'Piezas' : (names[key] || key);
    }

    // -- Impresion --

    // El ticket de Ventas (ordPrintTicket, formato de alpha) con lo guardado; si se canceló, lo dice.
    // Un pedido sale con el ticket de pedido (OrderDetail.printData).
    printData(data) {
        if (this.isOrder) return super.printData(data);

        if (!(data.actions || []).includes('print')) {
            alert({ icon: 'error', text: 'Tu rol no tiene permiso para imprimir ventas en esta sucursal.', btn1: true });
            return;
        }

        ordPrintTicket(data.ticket || {}, { reprint: true });
    }

    // -- Editar (reabrir en la caja) --

    /*  «Editar»: la venta vuelve a la caja (Nueva Venta) con el mismo folio
        para cambiarle productos, cliente o descuento y cobrarla otra vez. Lo
        hace quien tiene «Reabrir venta» y solo en una venta del turno abierto,
        sin apartar y sin tarjeta (data.can.reopen_reason dice por qué no).
        Antes pide su contraseña (ctrl-ventas › reopenKey); buena, abre
        ventas.php?editar=ID. Lo cobrado antes sale del corte al guardar. */
    async reopen(id, opts = {}) {
        $('ul.ct3-dropdown-menu').addClass('hidden');

        if (this.busy) return;

        this.kind = 'sale';

        const data = await this.fetchOrder(id);
        if (!data) return;

        const o   = data.order;
        const can = data.can || {};

        if (!can.reopen) {
            alert({ icon: 'info', title: 'No se puede editar', text: can.reopen_reason || 'Tu rol no puede editar ventas: lo autoriza el Dueño en Configuración › Roles («Reabrir venta»).', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        const back = opts.fromDetail ? () => this.show(id) : () => {};

        if (opts.fromDetail) $('#modalOrderDetails .cs-modal-x').trigger('click');

        this.askKey(o, back, () => { location.href = `ventas.php?editar=${id}`; }, {
            title:     'Editar venta',
            info:      'La venta se abre en la caja para cambiarla. Escribe tu contraseña para seguir.',
            url:       'ctrl/ctrl-ventas.php',
            opc:       'reopenKey',
            empty:     'Escribe tu contraseña para editar.',
            failTitle: 'No se puede editar'
        });
    }

    // -- Cancelar --

    /*  Antes de pedir el motivo dice qué pasa con el dinero: lo del turno
        abierto sale del corte; lo de un turno cerrado queda como saldo a favor
        del cliente. Sin cliente, eso último no se puede (el ctrl responde 409).
        Lo pagado con monedero regresa al monedero y el adeudo a crédito se anula. */
    async cancel(id, opts = {}) {
        $('ul.ct3-dropdown-menu').addClass('hidden');

        if (this.busy) return;

        this.kind = 'sale';

        const data = await this.fetchOrder(id);
        if (!data) return;

        const o   = data.order;
        const can = data.can || {};

        if (!can.cancel) {
            alert({ icon: 'info', title: 'No se puede cancelar', text: can.cancel_reason || 'Tu rol no puede cancelar ventas: lo autoriza el Dueño.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        if (Number(o.layaway) === 1) return this.cancelLayaway(data, opts);

        const pays   = data.payments || [];
        const sum    = (list) => ordRound(list.reduce((acc, p) => acc + Number(p.amount || 0), 0));
        const live   = pays.filter((p) => p.turn_status !== 'closed');
        const isPurse = (p) => p.method_code === 'PUNTOS' && Number(o.customer_id) > 0;
        const open   = sum(live.filter((p) => !isPurse(p)));
        const purse  = sum(live.filter(isPurse));
        const closed = sum(pays.filter((p) => p.turn_status === 'closed'));
        const debt   = Number(o.credit || 0);
        const owed   = Number(o.pending || 0);
        const folio  = o.folio || o.id;

        if (closed > 0.005 && Number(o.customer_id) <= 0) {
            alert({
                icon:     'warning',
                title:    'Primero asigna un cliente',
                html:     `<p class="text-[14px] mb-0">La venta V${esc(folio)} tiene <b>${money(closed)}</b> cobrados en un turno que ya cerró y es de Público en general. `
                        + 'Ese dinero no puede salir de un corte cerrado: asígnale un cliente para dejarlo como saldo a favor.</p>',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        const items = [];

        if (open > 0.005)   items.push(`<li><b>${money(open)}</b> cobrados en el turno abierto se devuelven y <b>salen del corte</b>.</li>`);
        if (purse > 0.005)  items.push(`<li><b>${money(purse)}</b> pagados con monedero <b>regresan al monedero</b> de ${esc(o.customer)}.</li>`);
        if (closed > 0.005) items.push(`<li><b>${money(closed)}</b> cobrados en turnos cerrados quedan como <b>saldo a favor</b> de ${esc(o.customer)}.</li>`);
        if (debt > 0.005)   items.push(`<li>El adeudo a crédito de <b>${money(debt)}</b> <b>se anula</b>: ${esc(o.customer)} ya no lo debe.</li>`);
        if (owed > 0.005)   items.push(`<li>La cuenta pendiente de <b>${money(owed)}</b> <b>se anula</b>: ${esc(o.customer)} ya no la debe.</li>`);
        if (!items.length)  items.push('<li>La venta no tiene pagos: solo cambia a cancelada.</li>');

        const html = `
            <div class="ord-well p-[12px] rounded-lg bg-gray-50 border-[1px] border-gray-200 text-[12.5px] text-gray-600">
                <p class="font-semibold text-gray-700 mb-1">Qué pasa con el dinero</p>
                <ul class="list-disc pl-[18px] mb-0 flex flex-col gap-1">${items.join('')}</ul>
            </div>`;

        const back = opts.fromDetail ? () => this.show(id) : () => {};

        if (opts.fromDetail) $('#modalOrderDetails .cs-modal-x').trigger('click');

        // Primero la contraseña (askKey); con ella buena se abre la ventana.
        this.askKey(o, back, (key) => {
            this.csModal({
                id:         'modalSaleCancel',
                title:      'Cancelar venta',
                subtitle:   `Venta V${folio} · ${money(o.due)}`,
                lucideIcon: 'circle-x',
                width:      'max-w-lg',
                saveText:   'Cancelar venta',
                cancelText: 'Volver',
                info:       'La cancelación queda en el historial con tu nombre.',
                json: [
                    { id: 'sc_money', tipo: 'html', class: 'w-full', html: html },
                    { id: 'sc_reason', lbl: 'Motivo', tipo: 'textarea', required: true, maxlength: 255, rows: 3, ph: 'Ej. El cliente se arrepintió', class: 'w-full' }
                ],
                onSave: (values, close) => this.saveCancel(id, values, close, back, { key })
            });

            orderPay.onDismiss('modalSaleCancel', back);

            $('#sc_reason').trigger('focus');
        });
    }

    // -- Contraseña para cancelar --

    /*  Cancelar lo hace quien tiene «Cancelar venta» (al inicio solo el Dueño;
        se da a otro rol en Configuración › Roles) y antes de abrir la ventana
        pide su contraseña. El ctrl la revisa (cancelKey) y otra vez al cancelar
        (cancelSale): next(key) abre la ventana con la clave para mandarla.
        how: la misma ventana para otra cosa (Editar: reopen) con su título,
        texto y a dónde va la contraseña ({ title, info, url, opc, empty, failTitle }). */
    askKey(o, back, next, how = {}) {
        this.csModal({
            id:         'modalSaleKey',
            title:      how.title || (Number(o.layaway) === 1 ? 'Cancelar apartado' : 'Cancelar venta'),
            subtitle:   `Venta V${o.folio || o.id} · ${money(o.due)}`,
            lucideIcon: 'lock',
            width:      'max-w-md',
            saveText:   'Continuar',
            cancelText: 'Volver',
            info:       how.info || 'Para cancelar escribe tu contraseña.',
            json: [
                { id: 'sk_key', lbl: 'Tu contraseña', tipo: 'text', required: true, class: 'w-full', help: 'La misma con la que entras a Huubie.' }
            ],
            onSave: (values, close) => this.checkKey(Number(o.id), values, close, next, how)
        });

        orderPay.onDismiss('modalSaleKey', back);

        // csModal no tiene campo de contraseña: se pinta de texto y aquí se oculta lo escrito.
        // one-time-code: el navegador no la rellena sola (si no, la clave no pediría nada).
        $('#sk_key')
            .attr({ type: 'password', autocomplete: 'one-time-code', spellcheck: 'false' })
            .on('keydown', (e) => {
                if (e.key !== 'Enter') return;

                e.preventDefault();
                $('#modalSaleKey .cs-modal-save').trigger('click');
            })
            .trigger('focus');
    }

    // Si la contraseña falla (data.key) la ventana sigue abierta y lo dice bajo el campo.
    async checkKey(id, values, close, next, how = {}) {
        if (this.busy) return;

        const key   = String(values.sk_key || '');
        const field = $('#sk_key');
        const wrong = (text) => {
            field.next('p').removeClass('text-gray-400').addClass('text-red-600 font-semibold').text(text);
            field.val('').trigger('focus');
        };

        if (!key) return wrong(how.empty || 'Escribe tu contraseña para cancelar.');

        this.busy = true;

        const button = $('#modalSaleKey .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({ url: how.url || this._link, data: { opc: how.opc || 'cancelKey', id: id, key: key } });

        this.busy = false;
        button.prop('disabled', false);

        if (data && data.key) return wrong(data.message || 'Contraseña incorrecta.');

        if (!data || data.status != 200) {
            alert({ icon: data && data.status == 409 ? 'warning' : 'error', title: how.failTitle || 'No se pudo cancelar', text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        orderPay.closeQuiet('modalSaleKey', close);

        next(key);
    }

    /*  Cancelar un apartado (D7): el Dueño elige en cada caso qué pasa con el
        anticipo; ninguna opción va marcada. Devolver: lo del turno abierto sale
        del corte, lo de turnos cerrados sale de la caja de hoy (pide turno
        abierto) y lo pagado con monedero regresa al monedero. Retener: los pagos
        siguen en su corte. Lo pagado con dinero nunca pasa al monedero (D3). */
    cancelLayaway(data, opts = {}) {
        const o       = data.order;
        const id      = Number(o.id);
        const folio   = o.folio || o.id;
        const pays    = (data.payments || []).filter((p) => Number(p.amount) > 0);
        const sum     = (list) => ordRound(list.reduce((acc, p) => acc + Number(p.amount || 0), 0));
        const isPurse = (p) => p.method_code === 'PUNTOS';
        const paid    = sum(pays);
        const open    = sum(pays.filter((p) => !isPurse(p) && p.turn_status !== 'closed'));
        const closed  = sum(pays.filter((p) => !isPurse(p) && p.turn_status === 'closed'));
        const purse   = sum(pays.filter(isPurse));
        const back    = opts.fromDetail ? () => this.show(id) : () => {};
        const who     = o.customer ? esc(o.customer) : 'el cliente';

        const giveBack = [
            open > 0.005   ? `${money(open)} del turno abierto salen del corte.` : '',
            closed > 0.005 ? `${money(closed)} de turnos cerrados salen de la caja de hoy (pide turno abierto).` : '',
            purse > 0.005  ? `${money(purse)} pagados con monedero regresan al monedero.` : ''
        ].filter(Boolean).join(' ');

        const html = paid > 0.005
            ? `<div class="his-dep">
                   <p class="his-dep-title">¿Qué pasa con el anticipo de ${money(paid)}?</p>
                   <label class="his-dep-opt">
                       <input type="radio" name="sc_deposit" value="return">
                       <span><b>Se le devuelve a ${who}</b><small>${giveBack}</small></span>
                   </label>
                   <label class="his-dep-opt">
                       <input type="radio" name="sc_deposit" value="keep">
                       <span><b>Se queda en la tienda</b><small>Los pagos siguen en su corte. No pasa al monedero.</small></span>
                   </label>
               </div>`
            : '<div class="ord-well p-[12px] rounded-lg bg-gray-50 border-[1px] border-gray-200 text-[12.5px] text-gray-600">El apartado no tiene pagos: solo cambia a cancelado.</div>';

        if (opts.fromDetail) $('#modalOrderDetails .cs-modal-x').trigger('click');

        // Primero la contraseña (askKey); con ella buena se abre la ventana.
        this.askKey(o, back, (key) => {
            this.csModal({
                id:         'modalSaleCancel',
                title:      'Cancelar apartado',
                subtitle:   `Venta V${folio} · ${money(o.due)}`,
                lucideIcon: 'circle-x',
                width:      'max-w-lg',
                saveText:   'Cancelar apartado',
                cancelText: 'Volver',
                info:       'El almacén no se mueve: lo apartado nunca salió. La cancelación queda en el historial con tu nombre.',
                json: [
                    { id: 'sc_money', tipo: 'html', class: 'w-full', html: html },
                    { id: 'sc_reason', lbl: 'Motivo', tipo: 'textarea', required: true, maxlength: 255, rows: 3, ph: 'Ej. El cliente ya no regresó', class: 'w-full' }
                ],
                onSave: (values, close) => this.saveCancel(id, values, close, back, { layaway: true, deposit: paid > 0.005, key })
            });

            orderPay.onDismiss('modalSaleCancel', back);
        });
    }

    // mode.layaway: es un apartado · mode.deposit: tiene anticipo y hay que elegir devolverlo o retenerlo · mode.key: la contraseña de askKey.
    async saveCancel(id, values, close, back, mode = {}) {
        if (this.busy) return;

        const reason  = String(values.sc_reason || '').trim();
        const deposit = mode.deposit ? String($('#modalSaleCancel input[name="sc_deposit"]:checked').val() || '') : '';
        const noun    = mode.layaway ? 'el apartado' : 'la venta';

        if (mode.deposit && !deposit) {
            alert({ icon: 'warning', title: 'Falta elegir', text: 'Elige si el anticipo se le devuelve al cliente o se queda en la tienda.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        if (!reason) {
            alert({ icon: 'warning', title: 'Falta el motivo', text: `Escribe por qué se cancela ${noun}.`, btn1: true, btn1Text: 'Entendido' });
            return;
        }

        this.busy = true;

        const button = $('#modalSaleCancel .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({ url: this._link, data: { opc: 'cancelSale', id: id, reason: reason, deposit: deposit, key: mode.key || '' } });

        this.busy = false;
        button.prop('disabled', false);

        if (!data || data.status != 200) {
            alert({
                icon:     data && data.status && data.status < 500 ? 'warning' : 'error',
                title:    (data && data.title) || `No se canceló ${noun}`,
                text:     (data && data.message) || 'Revisa la conexión y vuelve a intentar.',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        orderPay.closeQuiet('modalSaleCancel', close);

        orders.lsOrders();
        orderTurn.touch();

        back();

        alert({ icon: 'success', title: mode.layaway ? 'Apartado cancelado' : 'Venta cancelada', text: data.message, btn1: true, btn1Text: 'Entendido' });
    }

    // -- Eliminar --

    /*  Una venta ya cancelada: solo el Dueño o root, con motivo y su contraseña
        (como «Eliminar» de Pedidos). data.can.delete_reason dice por qué no
        (no está cancelada o tiene pagos que siguen en un corte). El ctrl
        (deleteSale) lo vuelve a revisar. */
    async deleteSale(id) {
        $('ul.ct3-dropdown-menu').addClass('hidden');

        if (this.busy) return;

        this.kind = 'sale';

        const data = await this.fetchOrder(id);
        if (!data) return;

        const o   = data.order;
        const can = data.can || {};

        if (!can.delete) {
            alert({ icon: 'info', title: 'No se puede eliminar', text: can.delete_reason || 'Solo el Dueño elimina ventas canceladas.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        this.csModal({
            id:         'modalSaleRemove',
            title:      `Eliminar venta V${o.folio || o.id}`,
            subtitle:   `${o.customer || 'Público en general'} · Total ${money(o.due)}`,
            lucideIcon: 'trash-2',
            width:      'max-w-lg',
            saveText:   'Eliminar venta',
            cancelText: 'Volver',
            info:       'Es permanente: la venta sale de la lista y no se puede recuperar.',
            json: [
                { id: 'sr_reason', lbl: 'Motivo de la eliminación', tipo: 'textarea', required: true, maxlength: 255, rows: 3, ph: 'Ej. Venta de prueba', class: 'w-full' },
                { id: 'sr_key', lbl: 'Tu contraseña', tipo: 'text', required: true, class: 'w-full', help: 'La misma con la que entras a Huubie.' }
            ],
            onSave: (values, close) => this.saveDelete(o, values, close)
        });

        // Mismo trato que al cancelar: se oculta lo escrito y el navegador no la rellena.
        $('#sr_key')
            .attr({ type: 'password', autocomplete: 'one-time-code', spellcheck: 'false' })
            .on('keydown', (e) => {
                if (e.key !== 'Enter') return;

                e.preventDefault();
                $('#modalSaleRemove .cs-modal-save').trigger('click');
            });

        $('#sr_reason').trigger('focus');
    }

    // Si la contraseña falla (data.key) la ventana sigue abierta y lo dice bajo el campo.
    async saveDelete(o, values, close) {
        if (this.busy) return;

        const reason = String(values.sr_reason || '').trim();
        const key    = String(values.sr_key || '');
        const field  = $('#sr_key');
        const wrong  = (text) => {
            field.next('p').removeClass('text-gray-400').addClass('text-red-600 font-semibold').text(text);
            field.val('').trigger('focus');
        };

        if (reason.length < 5) {
            alert({ icon: 'warning', title: 'Falta el motivo', text: 'Escribe el motivo de la eliminación (mínimo 5 caracteres).', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        if (!key) return wrong('Escribe tu contraseña para eliminar.');

        this.busy = true;

        const button = $('#modalSaleRemove .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({ url: this._link, data: { opc: 'deleteSale', id: o.id, reason: reason, key: key } });

        this.busy = false;
        button.prop('disabled', false);

        if (data && data.key) return wrong(data.message || 'Contraseña incorrecta.');

        if (!data || data.status != 200) {
            alert({ icon: data && data.status && data.status < 500 ? 'warning' : 'error', title: 'No se eliminó la venta', text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        close();

        orders.lsOrders();

        alert({ icon: 'success', title: data.message, timer: 1600 });
    }

    // -- Apartado: entregar y cambiar la fecha --

    /*  La ventana de Entregar de Pedidos con lo del apartado. Pide la venta
        para saber si ya se puede (saldo $0; el ctrl lo vuelve a revisar).
        deliverNow (OrderDetail) manda deliverOrder a ctrl-historial y repinta la lista. */
    async deliver(id, opts = {}) {
        $('ul.ct3-dropdown-menu').addClass('hidden');

        if (this.delivering) return;

        this.kind = 'sale';

        const data = await this.fetchOrder(id);
        if (!data) return;

        const o          = data.order;
        const can        = data.can || {};
        const fromDetail = !!opts.fromDetail;
        const back       = () => (fromDetail ? this.show(id) : null);

        if (!can.deliver) {
            alert({ icon: 'info', title: 'Todavía no se entrega', text: can.deliver_reason || 'Esta venta no es un apartado por entregar.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        if (fromDetail) $('#modalOrderDetails .cs-modal-x').trigger('click');

        this.createCoffeeModalForm({
            id:          'modalOrderDeliver',
            title:       'Entregar apartado',
            iconSvg:     '<i data-lucide="package-check" class="w-5 h-5"></i>',
            iconBg:      'bg-emerald-600',
            confirmText: 'Entregar',
            cancelText:  'Volver',
            footerNote:  'Al entregarse sale del almacén.',
            json: [
                { opc: 'display', id: 'folio', lbl: 'Apartado', icon: '<i data-lucide="receipt" class="w-4 h-4"></i>', value: `V${o.folio || id}` },
                { opc: 'html', html: `<p class="text-[12px] text-gray-500 mb-0">Marca que ${o.customer ? esc(o.customer) : 'el cliente'} ya se llevó lo apartado.</p>` }
            ],
            onConfirm: (values, modal) => { this.saveDeliver(id, modal, back); },
            onCancel:  back
        });

        $('#modalOrderDeliver .cf-confirm').trigger('focus');
    }

    // Otra fecha para recoger (Dueño o Supervisor), de hoy a un año, vencido o no.
    async changePickup(id) {
        if (this.busy) return;

        this.kind = 'sale';

        const data = this.last && Number(this.last.order.id) === Number(id) ? this.last : await this.fetchOrder(id);
        if (!data) return;

        const o     = data.order;
        const today = dataInit.today || moment().format('YYYY-MM-DD');
        const back  = () => this.show(id);

        $('#modalOrderDetails .cs-modal-x').trigger('click');

        this.csModal({
            id:         'modalSalePickup',
            title:      'Cambiar fecha del apartado',
            subtitle:   `Venta V${o.folio || o.id}${o.customer ? ' · ' + o.customer : ''}`,
            lucideIcon: 'calendar',
            width:      'max-w-md',
            saveText:   'Guardar',
            cancelText: 'Volver',
            info:       'El cambio queda en el historial.',
            json: [
                {
                    id:       'sp_date',
                    lbl:      'Recoger antes del',
                    tipo:     'date',
                    required: true,
                    value:    o.delivery_date && o.delivery_date >= today ? o.delivery_date : today,
                    min:      today,
                    max:      moment(today, 'YYYY-MM-DD').add(1, 'year').format('YYYY-MM-DD'),
                    class:    'w-full'
                }
            ],
            onSave: (values, close) => this.savePickup(id, values, close, back)
        });

        orderPay.onDismiss('modalSalePickup', back);
    }

    async savePickup(id, values, close, back) {
        if (this.busy) return;

        const date = String(values.sp_date || '').trim();

        if (!date) {
            alert({ icon: 'warning', title: 'Falta la fecha', text: 'Elige hasta qué día se aparta.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        this.busy = true;

        const button = $('#modalSalePickup .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({ url: this._link, data: { opc: 'setPickupDate', id: id, pickup_date: date } });

        this.busy = false;
        button.prop('disabled', false);

        if (!data || data.status != 200) {
            alert({
                icon:     data && data.status && data.status < 500 ? 'warning' : 'error',
                title:    'No se cambió la fecha',
                text:     (data && data.message) || 'Revisa la conexión y vuelve a intentar.',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        orderPay.closeQuiet('modalSalePickup', close);

        orders.lsOrders();

        back();

        alert({ icon: 'success', title: data.message, timer: 1800 });
    }

    // -- Cambiar el cliente --

    async changeCustomer(id) {
        if (this.busy) return;

        this.kind = 'sale';
        this.busy = true;

        const data = await useFetch({ url: this._link, data: { opc: 'customerOptions', id: id } });

        this.busy = false;

        if (!data || data.status != 200) {
            alert({ icon: 'error', title: 'No se abrieron los clientes', text: (data && data.message) || 'Revisa la conexión y vuelve a intentar.', btn1: true, btn1Text: 'Entendido' });
            return;
        }

        const sale = this.last && Number(this.last.order.id) === Number(id) ? this.last.order : {};
        const back = () => this.show(id);

        $('#modalOrderDetails .cs-modal-x').trigger('click');

        this.csModal({
            id:         'modalSaleCustomer',
            title:      'Cambiar cliente',
            subtitle:   `Venta V${sale.folio || id}`,
            lucideIcon: 'user-pen',
            width:      'max-w-lg',
            saveText:   'Guardar',
            cancelText: 'Volver',
            info:       'El cambio queda en el historial. Los pagos no se mueven.',
            json: [
                {
                    id:    'sc_customer',
                    lbl:   'Cliente',
                    tipo:  'select2',
                    data:  [{ id: '', valor: 'Público en general' }, ...(data.customers || [])],
                    empty: false,
                    value: Number(data.customer_id) > 0 ? data.customer_id : '',
                    class: 'w-full'
                }
            ],
            onSave: (values, close) => this.saveCustomer(id, values, close, back)
        });

        orderPay.onDismiss('modalSaleCustomer', back);
    }

    async saveCustomer(id, values, close, back) {
        if (this.busy) return;

        this.busy = true;

        const button = $('#modalSaleCustomer .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({ url: this._link, data: { opc: 'setCustomer', id: id, customer_id: values.sc_customer || '' } });

        this.busy = false;
        button.prop('disabled', false);

        if (!data || data.status != 200) {
            alert({
                icon:     data && data.status && data.status < 500 ? 'warning' : 'error',
                title:    'No se cambió el cliente',
                text:     (data && data.message) || 'Revisa la conexión y vuelve a intentar.',
                btn1:     true,
                btn1Text: 'Entendido'
            });
            return;
        }

        orderPay.closeQuiet('modalSaleCustomer', close);

        orders.lsOrders();

        back();

        alert({ icon: 'success', title: data.message, timer: 1800 });
    }
}

// -- SalePayments --

/*  La ventana de pagos de Pedidos (pedido-cobro.js) con textos de venta. Sin
    descuento (lo da la pantalla de Ventas al cobrar), sin contraseña al quitar
    un pago y con la propina dentro de lo que se debe: payOptions ya manda
    total = total + propina. Una sola sucursal: aquí no se cobra en otra. */
class SalePayments extends OrderPay {

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'SalePayments';
        this.tip          = 0;
    }

    start(data, fromDetail, opts) {
        const o = data.order || {};

        this.tip        = Number(o.tip_amount || 0);
        this.layaway    = Number(o.layaway) === 1;
        this.canDeliver = !!o.can_deliver;

        super.start(data, fromDetail, opts);
    }

    // Un apartado al liquidarse pregunta si ya se entrega; una venta normal ya se entregó.
    asksDeliver() {
        return this.layaway && this.canDeliver;
    }

    // La pregunta de OrderPay con lo del apartado. «Sí» entrega sin otra ventana (deliverNow → deliverOrder).
    async askDeliver() {
        const id     = this.o.id;
        const answer = await alert({
            icon:     'question',
            title:    '¿Entregar el apartado?',
            text:     `El apartado V${this.o.folio || id} quedó liquidado. ¿Ya se lo lleva el cliente? Al entregarse sale del almacén.`,
            btn1Text: 'Sí, entregar',
            btn2Text: 'Todavía no'
        });

        if (answer && answer.isConfirmed) return orderDetail.deliverNow(id, () => this.back());

        this.back();
    }

    // -- Textos --

    noun()         { return 'Venta'; }
    theNoun()      { return 'la venta'; }
    prefix()       { return 'V'; }
    noClient()     { return 'Público en general'; }
    paidLabel()    { return 'Venta pagada completamente'; }
    paidShort()    { return 'Venta pagada.'; }
    canDiscount()  { return false; }
    keyOnSettled() { return false; }
    fillsBalance() { return true; }
    originLabel()  { return 'Origen de la venta'; }
    toastOnPay()   { return false; }   // el abono de una venta se avisa con su ventana («Imprimir ticket» · «Listo»), no con el aviso negro

    // Bajo el Total: la propina que trae (sola, o después del total tachado).
    totalExtra(after) {
        if (this.tip <= 0.005) return '';

        return after ? ` · propina ${money(this.tip)}` : `Incluye propina ${money(this.tip)}`;
    }

    blockView() {
        const v    = super.blockView();
        const swap = (s) => String(s || '')
            .replace('Pedido cancelado', 'Venta cancelada')
            .replace('Un pedido cancelado', 'Una venta cancelada')
            .replace('Pedido pagado completamente', 'Venta pagada completamente');

        return Object.assign({}, v, { title: swap(v.title), text: swap(v.text) });
    }
}
