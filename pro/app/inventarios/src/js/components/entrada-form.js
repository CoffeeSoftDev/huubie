const SAMPLE_ENTRADA = {
    json: [
        { id: '1', nombre: 'Café Americano 250g',  sku: 'CAF-001', stock: 12, costo: 85.00,  icon: 'coffee',      bg: 'bg-amber-500/15',  color: 'text-amber-400',  image: '' },
        { id: '2', nombre: 'Té Verde 100g',         sku: 'TE-002',  stock: 3,  costo: 55.50,  icon: 'leaf',        bg: 'bg-green-500/15',  color: 'text-green-400',  image: '' },
        { id: '3', nombre: 'Azúcar Morena 1kg',     sku: 'AZU-003', stock: 0,  costo: 32.00,  icon: 'package',     bg: 'bg-gray-500/15',   color: 'text-gray-400',   image: '' },
        { id: '4', nombre: 'Leche Entera 1L',       sku: 'LEC-004', stock: 24, costo: 28.00,  icon: 'droplets',    bg: 'bg-blue-500/15',   color: 'text-blue-400',   image: '' }
    ],
    data: {
        origenes:   [
            { id: '1', valor: 'Compra',             code: 'COMPRA',     requires_supplier: 1 },
            { id: '2', valor: 'Produccion interna', code: 'PRODUCCION', requires_supplier: 0 },
            { id: '3', valor: 'Transferencia',      code: 'TRANSFER',   requires_supplier: 0 }
        ],
        proveedores: [
            { id: '1', valor: 'Cafe del Valle S.A.' },
            { id: '2', valor: 'Distribuidora Norte' }
        ],
        sucursales: [
            { id: '1', valor: 'Sucursal Centro', branch_id: '1' },
            { id: '2', valor: 'Sucursal Norte',  branch_id: '2' }
        ],
        almacenes:  [
            { id: '1', valor: 'Almacen General', branch_id: '1' },
            { id: '2', valor: 'Almacen Frio',    branch_id: '1' },
            { id: '3', valor: 'Almacen Norte',   branch_id: '2' }
        ],
        fecha:           '2026-06-01',
        branch_id: '1',
        warehouse_id:    '1',
        nota:            ''
    }
};

class EntradaForm {

    constructor(options) {

        this.FORMATOS_KEY = 'huubie_entradaFormatos';

        this.cls = {
            label:   'block text-[10px] font-semibold uppercase tracking-wider text-gray-500 mb-1',
            input:   'w-full px-3 py-2 text-sm text-gray-800 bg-white border border-gray-300 rounded-md outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15 hover:border-gray-400 transition-all placeholder:text-gray-400',
            select:  'w-full px-3 py-2 text-sm text-gray-800 bg-white border border-gray-300 rounded-md outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15 hover:border-gray-400 transition-all cursor-pointer appearance-none pr-8',
            search:  'w-full pl-8 pr-3 py-2 text-sm text-gray-800 bg-white border border-gray-300 rounded-md outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15 hover:border-gray-400 transition-all placeholder:text-gray-400',
            qtyInp:  'no-spin w-full px-3 py-2 text-sm font-bold text-center text-gray-800 bg-white border border-gray-300 rounded outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15 transition-all',
            cashInp: 'no-spin w-full pl-6 pr-3 py-2 text-sm text-right text-gray-800 bg-white border border-gray-300 rounded outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15 transition-all',
            btnOut:  'px-3 py-1.5 text-xs font-medium text-gray-600 bg-white border border-gray-300 rounded-md hover:bg-gray-100 hover:text-gray-800 hover:border-gray-400 transition-all',
            btnOk:   'px-3 py-1.5 text-xs font-bold text-white bg-green-600 rounded-md hover:bg-green-500 hover:shadow-lg transition-all flex items-center gap-1.5',
            btnIco:  'px-2.5 py-1.5 text-[11px] font-medium text-gray-600 bg-white border border-gray-300 rounded-md hover:bg-blue-50 hover:text-blue-700 hover:border-blue-300 transition-all flex items-center gap-1.5',
            badge:   'inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold leading-none'
        };

        const defaults = {
            parent: 'body',
            id:     'entradaFormModal',
            class:  'hidden fixed inset-0 z-[100] flex items-center justify-center',
            json:   [],
            data: {
                origenes:        [],
                sucursales:      [],
                almacenes:       [],
                areas:           [],
                categorias:      [],
                unidades:        [],
                proveedores:     [],
                fecha:           '',
                branch_id: '',
                warehouse_id:    '',
                verAlmacen:      true,
                nota:            '',
                impuestos: [
                    { id: '0',  valor: '0%'  },
                    { id: '8',  valor: '8%'  },
                    { id: '16', valor: '16%' }
                ]
            },
            labels: {
                title:        'Nueva Entrada de Stock',
                subtitle:     'Layout Horizontal · Tabla completa',
                origen:       'Tipo de entrada',
                sucursal:     'Sucursal destino',
                almacen:      'Origen',
                destino:      'Destino',
                destinoPh:    'Sin área',
                proveedor:    'Proveedor',
                provPh:       '-- Selecciona proveedor --',
                provNuevo:    'Nuevo',
                provReq:      'Selecciona o crea un proveedor para este origen',
                provModalTit: 'Nuevo proveedor',
                provName:     'Nombre',
                provContact:  'Contacto',
                provPhone:    'Telefono',
                provPhonePh:  'Máximo 10 dígitos',
                provPhoneMsg: 'El teléfono lleva máximo 10 dígitos',
                provEmail:    'Correo',
                provNamePh:   'Nombre del proveedor...',
                prodCrear:    'Crear producto',
                prodModalTit: 'Nuevo producto',
                prodName:     'Nombre del producto',
                prodCat:      'Categoría',
                prodCatPh:    'Sin categoría',
                prodUnit:     'Unidad',
                prodUnitPh:   'Sin unidad',
                prodCosto:    'Costo c/impuesto',
                prodTax:      'IVA',
                prodUltimoCosto: 'Último costo',
                prodHint:     'El SKU se genera solo. El precio de venta se captura después.',
                prodGuardar:  'Crear y agregar',
                prodModalEdit:'Editar producto',
                prodGuardarEdit:'Guardar cambios',
                prodDesc:     'Descripción',
                prodDescPh:   '¿Con qué otro nombre se le conoce? Ej. Maicena',
                prodEditarTit:'Editar las características del producto',
                prodHintEdit: 'El SKU no cambia. La cantidad y el costo de este renglón se conservan.',
                iaSubir:      'Subir con',
                iaSubirTit:   'Subir con IA',
                fecha:        'Fecha',
                fechaReq:     'Elige la fecha de la entrada',
                fechaFutura:  'La fecha no puede ser posterior a hoy',
                nota:         'Nota (opcional)',
                factura:      'Folio factura',
                facturaPh:    'Opcional',
                comprobante:  'Comprobante',
                compDrop:     'Arrastra la foto o PDF a la ventana, o haz clic',
                compSuelta:   'Suelta el archivo para adjuntarlo como comprobante',
                quitarComp:   'Quitar comprobante',
                buscar:       'Buscar productos',
                placeholder:  'Buscar productos por nombre o SKU...',
                searchHint:   'Sin resultados',
                sugerencia:   'Tal vez quisiste decir:',
                coincide:     'Coincide en la descripción:',
                stockMax:     'Supera el máximo',
                resumenLbl:   'Resumen del lote',
                productosLbl: 'Productos agregados',
                unidadesLbl:  'Unidades',
                categoriasLbl:'Categorias',
                costoRefLbl:  'Costo ref.',
                costoSinImpLbl: 'Costo sin imp.',
                impuestosLbl: 'Impuestos',
                costoTotLbl:  'Costo total',
                precioLbl:    'Precio',
                emptyTitle:  'Aun no has agregado productos',
                emptyHint:    'Usa el buscador o presiona ↓ para capturar en un renglon',
                draftPh:      'Escribe el nombre o SKU del producto...',
                quitarRenglon:'Quitar renglon',
                hintRenglon:  'renglon vacio',
                hintBuscador: 'volver al buscador',
                sinAlmacenes: 'Sin almacenes activos',
                sinAlmacenesMsg: 'La sucursal no tiene almacenes activos',
                confirmClose:   'Descartar los productos capturados?',
                confirmCloseOk: 'Si, descartar',
                limpiar:      'Limpiar',
                cancelar:     'Cancelar',
                registrar:    'Registrar Entrada',
                confirmAdd:   'Deseas crear una entrada?',
                confirmAddOk: 'Si, crear',
                titleEdit:    'Editar entrada',
                guardarEdit:  'Guardar cambios',
                confirmEdit:  'Deseas guardar los cambios de la entrada?',
                confirmEditOk:'Si, guardar',
                stockAuto:    'El stock se actualizara automaticamente',
                guardar:      'Guardar formato',
                guardarDia:   'Guardar como formato',
                cargar:       'Cargar formato',
                formatosTit:  'Formatos guardados',
                sinFormatos:  'No hay formatos guardados',
                promptName:   'Nombre del formato:',
                confirmDel:   'Eliminar este formato?',
                savedOk:      'Formato guardado',
                emptyLote:    'Agrega productos al lote antes de guardar',
                modalTit:     'Guardar formato',
                nombreLbl:    'Nombre del formato',
                scopeLbl:     'Quien puede verlo',
                scopeUser:    'Solo yo',
                scopeSub:     'Mi sucursal',
                scopeCompany: 'Toda la empresa',
                btnGuardar:   'Guardar',
                agregar:      'Agregar'
            },
            onAdd:           () => {},
            onClose:         () => {},
            onSearch:        null,
            onUpdate:        () => {},
            onCreateSupplier: null,
            onCreateProduct:  null,
            onOpenIA:         null,
            onEditProduct:    null,
            onLoadFormatos:   null,
            onSaveFormato:    null,
            onDeleteFormato:  null,
            onWarehouseChange: null,
            onBorrador:       null
        };

        const o = options || {};
        this.opts        = Object.assign({}, defaults, o);
        this.opts.data   = Object.assign({}, defaults.data,   o.data   || {});
        this.opts.labels = Object.assign({}, defaults.labels, o.labels || {});

        // Mapa origenId -> origen, para saber cual exige proveedor.
        this.origenMap = {};
        (this.opts.data.origenes || []).forEach(it => { this.origenMap[String(it.id)] = it; });

        this.lote         = [];
        this.searchTerm   = '';
        this.activeIdx    = 0;      // resultado resaltado para navegacion por teclado
        this.catalogItems = [];     // resultados visibles actuales del catalogo
        this.formatos     = [];     // cache de formatos (BD via callbacks, o localStorage de fallback)
        this.draft        = null;   // renglon vacio pendiente de elegir producto: { term }
        this.float        = null;   // lista flotante abierta (producto del renglon vacio o impuesto)
        this.stockMap     = {};     // stock del almacen seleccionado: { item_id: cantidad }
        this.editing      = null;   // entrada abierta para editar: { id, folio }; null = alta
        this.voucher      = null;   // comprobante adjunto: { name, dataUrl }
        this.formatoAplicado = null; // id del formato cargado en el lote; null = lote capturado a mano
        this.dragDepth    = 0;      // dragenter/dragleave anidados mientras se arrastra un archivo
        this.soloPrecio   = false;  // Producción: el renglón enseña el precio, sin costo ni impuestos

        this.ensureStyles();
        this.mount();
        this.bindEvents();
        this.renderLote();
        this.refreshFormatos();
    }

    // -- Render estático --

    renderHeader() {
        const o = this.opts;
        return `
            <div class="flex items-center justify-between px-[18px] py-[14px] border-b border-gray-200 bg-gray-50 flex-shrink-0">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-xl bg-blue-600 flex items-center justify-center shadow-lg shadow-blue-600/20">
                        <i data-lucide="package-plus" class="w-5 h-5 text-white"></i>
                    </div>
                    <div>
                        <h3 id="${o.id}_title" class="text-lg font-bold text-gray-800 leading-tight">${this.esc(o.labels.title)}</h3>
                        <p class="text-[11px] text-gray-500">${this.esc(o.labels.subtitle)}</p>
                    </div>
                </div>
            </div>`;
    }

    renderConfigRow() {
        const o   = this.opts;
        const cls = this.cls;
        return `
            <div class="px-5 pt-3 pb-3 border-b border-gray-200 bg-gray-50/60">
                <div id="${o.id}_configGrid" class="grid grid-cols-6 gap-3 items-end">
                    <div>
                        <label class="${cls.label}">${this.esc(o.labels.origen)}</label>
                        ${this.selectWrap(`
                            <select id="${o.id}_selOrigen" class="${cls.select} !pl-10">
                                ${(o.data.origenes || []).map(it => this.optionTag(it)).join('')}
                            </select>
                        `, this.iconoOrigen(this.firstOrigenId()), `${o.id}_icoOrigen`)}
                    </div>
                    <div>
                        <label class="${cls.label}">${this.esc(o.labels.sucursal)}</label>
                        ${this.selectWrap(`
                            <select id="${o.id}_selSucursal" class="${cls.select} !pl-10">
                                ${(o.data.sucursales || []).map(it => this.optionTag(it, o.data.branch_id)).join('')}
                            </select>
                        `, 'building-2')}
                    </div>
                    <div id="${o.id}_cellAlmacen" class="${o.data.verAlmacen ? '' : 'hidden'}">
                        <label class="${cls.label}">${this.esc(o.labels.almacen)}</label>
                        ${this.selectWrap(`
                            <select id="${o.id}_selAlmacen" class="${cls.select} !pl-10">
                                ${this.almacenOptions(o.data.branch_id, o.data.warehouse_id)}
                            </select>
                        `, 'warehouse')}
                    </div>
                    <div>
                        <label class="${cls.label}">${this.esc(o.labels.destino)}</label>
                        ${this.selectWrap(`
                            <select id="${o.id}_selDestino" class="${cls.select}">
                                ${this.destinoOptions(o.data.warehouse_id)}
                            </select>
                        `)}
                    </div>
                    <div>
                        <label class="${cls.label}">${this.esc(o.labels.fecha)}</label>
                        <input id="${o.id}_inpFecha" type="date" value="${this.esc(o.data.fecha)}" max="${this.hoy()}" class="${cls.input}">
                    </div>
                    <div id="${o.id}_cellProveedor" class="hidden">
                        <div class="flex items-center justify-between mb-1">
                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-gray-500">${this.esc(o.labels.proveedor)}</label>
                            <button id="${o.id}_btnNuevoProveedor" type="button" class="text-[10px] font-semibold text-blue-600 hover:text-blue-700 flex items-center gap-0.5 leading-none">
                                <i data-lucide="plus" class="w-3 h-3"></i>${this.esc(o.labels.provNuevo)}
                            </button>
                        </div>
                        ${this.selectWrap(`
                            <select id="${o.id}_selProveedor" class="${cls.select}">
                                <option value="">${this.esc(o.labels.provPh)}</option>
                                ${(o.data.proveedores || []).map(it => this.optionTag(it)).join('')}
                            </select>
                        `)}
                    </div>
                    <div id="${o.id}_cellFactura">
                        <label class="${cls.label}">${this.esc(o.labels.factura)}</label>
                        <input id="${o.id}_inpFactura" type="text" maxlength="50" autocomplete="off" placeholder="${this.esc(o.labels.facturaPh)}" class="${cls.input}">
                    </div>
                </div>
            </div>`;
    }

    // -- Proveedor --

    requiresSupplier(originId) {
        const o = this.origenMap[String(originId)];
        if (!o) return false;
        if (typeof o.requires_supplier !== 'undefined') return !!Number(o.requires_supplier);
        return ['COMPRA', 'PROVEEDOR'].includes(String(o.code || '').toUpperCase());
    }

    // Ícono (Catálogo > Origen entradas) del tipo elegido; sin ícono o con uno que
    // Lucide no conoce cae a 'log-in'.
    iconoOrigen(originId) {
        const o     = this.origenMap[String(originId)];
        const icon  = o && o.icon ? String(o.icon) : '';
        const lista = window.CS_ICONS;
        if (!icon || (Array.isArray(lista) && !lista.includes(icon))) return 'log-in';
        return icon;
    }

    firstOrigenId() {
        const l = this.opts.data.origenes || [];
        return l.length ? l[0].id : '';
    }

    syncOrigenIcon() {
        const $ico = $(`#${this.opts.id}_icoOrigen`);
        if (!$ico.length) return;
        $ico.html(`<i data-lucide="${this.esc(this.iconoOrigen($(`#${this.opts.id}_selOrigen`).val()))}" class="w-4 h-4"></i>`);
        if (window.lucide) lucide.createIcons();
    }

    // Producción no lleva factura: sale del horno, no se compra.
    isProduccion(originId) {
        const o = this.origenMap[String(originId)];
        return !!o && String(o.code || '').toUpperCase() === 'PRODUCCION';
    }

    // Proveedor solo si el tipo lo pide; Folio factura, en todos menos Producción.
    // Almacén se oculta con `data.verAlmacen: false`: el select sigue ahí con el de la sucursal
    // y es el que se registra. La rejilla lleva una columna por celda visible (4 fijas + esas tres).
    syncProveedorVisibility() {
        const o       = this.opts;
        const origen  = $(`#${o.id}_selOrigen`).val();
        const show    = this.requiresSupplier(origen);
        const produce = this.isProduccion(origen);
        const factura = !produce;
        const cols    = 4 + (o.data.verAlmacen ? 1 : 0) + (show ? 1 : 0) + (factura ? 1 : 0);

        $(`#${o.id}_cellProveedor`).toggleClass('hidden', !show);
        $(`#${o.id}_cellFactura`).toggleClass('hidden', !factura);
        if (!factura) $(`#${o.id}_inpFactura`).val('');

        $(`#${o.id}_configGrid`)
            .removeClass('grid-cols-4 grid-cols-5 grid-cols-6 grid-cols-7')
            .addClass(`grid-cols-${cols}`);
        this.syncOrigenIcon();
        this.syncCostos(produce);
    }

    // Producción no lleva costo ni impuestos a la vista: solo el precio del producto. El
    // costo del renglón sigue ahí (el del Catálogo) y es el que se registra.
    syncCostos(soloPrecio) {
        $(`#${this.opts.id}_resCostos`).toggleClass('hidden', soloPrecio);
        if (this.soloPrecio === soloPrecio) return;
        this.soloPrecio = soloPrecio;
        this.renderLote();
    }

    addSupplierOption(sup) {
        const o    = this.opts;
        const $sel = $(`#${o.id}_selProveedor`);
        if (!$sel.find(`option[value="${sup.id}"]`).length) {
            $sel.append(`<option value="${this.esc(sup.id)}">${this.esc(sup.valor)}</option>`);
            (o.data.proveedores || (o.data.proveedores = [])).push({ id: sup.id, valor: sup.valor });
        }
        $sel.val(String(sup.id));
    }

    // `cfg.onCreated(sup)` y `cfg.z` permiten abrirlo desde fuera de la captura (formulario previo).
    openNuevoProveedor(cfg = {}) {
        const o       = this.opts;
        const zCls    = cfg.z || 'z-[120]';
        const modalId = `${o.id}_supModal`;
        $(`#${modalId}`).remove();

        const field = (id, label, type, ph) => `
            <div class="flex flex-col gap-1">
                <label class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">${this.esc(label)}</label>
                <input id="${modalId}_${id}" type="${type}" autocomplete="off"
                    class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 text-xs text-gray-800 placeholder-gray-400 outline-none focus:border-blue-500 focus:ring-1 focus:ring-blue-500/30 transition-all"
                    placeholder="${this.esc(ph || '')}">
            </div>`;

        const html = `
            <div id="${modalId}" class="inv-modal fixed inset-0 ${zCls} flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" data-sup-backdrop></div>
                <div class="relative w-full max-w-xs bg-white border border-gray-200 rounded-xl shadow-2xl shadow-black/30 overflow-hidden">
                    <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 bg-gray-50">
                        <p class="text-xs font-bold text-gray-800 flex items-center gap-1.5">
                            <i data-lucide="truck" class="w-3.5 h-3.5 text-blue-600"></i>${this.esc(o.labels.provModalTit)}
                        </p>
                        <button id="${modalId}_close" class="text-gray-400 hover:text-gray-700 transition-colors">
                            <i data-lucide="x" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                    <div class="px-4 pt-4 pb-3 flex flex-col gap-3">
                        ${field('name',    o.labels.provName,    'text', o.labels.provNamePh)}
                        ${field('contact', o.labels.provContact, 'text', '')}
                        ${field('phone',   o.labels.provPhone,   'tel',  o.labels.provPhonePh)}
                        ${field('email',   o.labels.provEmail,   'email','')}
                    </div>
                    <div class="flex items-center justify-end gap-2 px-4 py-3 border-t border-gray-200 bg-gray-50">
                        <button id="${modalId}_cancel" class="px-3 py-1.5 rounded-lg text-xs font-medium text-gray-600 border border-gray-300 hover:border-gray-400 hover:text-gray-800 transition-all">${this.esc(o.labels.cancelar)}</button>
                        <button id="${modalId}_confirm" class="px-3 py-1.5 rounded-lg text-xs font-semibold text-white bg-main hover:bg-main-hover border border-main flex items-center gap-1.5 transition-all">
                            <i data-lucide="check" class="w-3 h-3"></i>${this.esc(o.labels.btnGuardar)}
                        </button>
                    </div>
                </div>
            </div>`;

        $('body').append(html);
        if (window.lucide) lucide.createIcons();

        // Abierto sobre un bootbox (formulario previo), Bootstrap le quitaría el foco.
        $(`#${modalId}`).on('focusin', (e) => e.stopPropagation());
        $(`#${modalId}_name`).focus();

        // Teléfono: solo dígitos y máximo 10 (lo que se pegue también se limpia).
        $(`#${modalId}_phone`)
            .attr({ maxlength: 10, inputmode: 'numeric' })
            .on('input', function () { this.value = this.value.replace(/\D/g, '').slice(0, 10); });

        const closeModal = () => $(`#${modalId}`).remove();
        $(`#${modalId}`).on('click', '[data-sup-backdrop]', closeModal);
        $(`#${modalId}_close`).on('click', closeModal);
        $(`#${modalId}_cancel`).on('click', closeModal);

        const confirmar = () => {
            const name  = $(`#${modalId}_name`).val().trim();
            const phone = $(`#${modalId}_phone`).val().trim();
            if (!name) { $(`#${modalId}_name`).focus(); return; }
            if (phone && !/^\d{1,10}$/.test(phone)) {
                this.notify(o.labels.provPhoneMsg);
                return;
            }
            const payload = {
                name:         name,
                contact_name: $(`#${modalId}_contact`).val().trim(),
                phone:        phone,
                email:        $(`#${modalId}_email`).val().trim()
            };
            if (typeof o.onCreateSupplier === 'function') {
                o.onCreateSupplier(payload, (sup) => {
                    if (sup && sup.id) {
                        if (typeof cfg.onCreated === 'function') cfg.onCreated(sup);
                        else this.addSupplierOption(sup);
                        closeModal();
                    }
                });
            } else {
                // Sin backend (modo demo): alta local optimista.
                this.addSupplierOption({ id: 'tmp-' + Date.now(), valor: name });
                closeModal();
            }
        };

        $(`#${modalId}_confirm`).on('click', confirmar);
        $(`#${modalId}_name`).on('keydown', (e) => {
            if (e.key === 'Enter')  { e.preventDefault(); confirmar(); }
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeModal(); }
        });
    }

    // -- Producto nuevo --

    // Botón de los resultados vacíos: el producto buscado no existe y se da de alta ahí mismo.
    renderCreateProduct(term) {
        if (typeof this.opts.onCreateProduct !== 'function' || !String(term || '').trim()) return '';
        return `
            <button type="button" class="w-full flex items-center justify-center gap-1.5 px-3 py-2.5 text-xs font-semibold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border-t border-emerald-100 transition-colors" data-create-product="${this.esc(String(term).trim())}">
                <i data-lucide="package-plus" class="w-3.5 h-3.5"></i>${this.esc(this.opts.labels.prodCrear)} &laquo;${this.esc(String(term).trim())}&raquo;
            </button>`;
    }

    // Sin editId es el alta exprés; con editId (id de un producto del catálogo) el mismo
    // formulario edita sus características principales.
    openNuevoProducto(prefill, editId) {
        const o       = this.opts;
        const edit    = editId != null && editId !== '';
        const current = edit ? ((o.json || []).find(p => String(p.id) === String(editId)) || this.lote.find(p => String(p.id) === String(editId))) : null;
        if (edit && !current) return;
        const modalId = `${o.id}_prodModal`;
        $(`#${modalId}`).remove();
        this.closeFloat();

        const selCls  = 'w-full bg-white border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-800 outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500/30 transition-all cursor-pointer';
        const options = (list, ph) => `<option value="">${this.esc(ph)}</option>` + (list || []).map(it => this.optionTag(it)).join('');

        const html = `
            <div id="${modalId}" class="inv-modal fixed inset-0 z-[120] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" data-prod-backdrop></div>
                <div class="relative w-full max-w-md bg-white border border-gray-200 rounded-xl shadow-2xl shadow-black/30 overflow-hidden">
                    <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 bg-gray-50">
                        <p class="text-xs font-bold text-gray-800 flex items-center gap-1.5">
                            <i data-lucide="${edit ? 'pencil' : 'package-plus'}" class="w-3.5 h-3.5 text-emerald-600"></i>${this.esc(edit ? o.labels.prodModalEdit : o.labels.prodModalTit)}
                        </p>
                        <button id="${modalId}_close" class="text-gray-400 hover:text-gray-700 transition-colors">
                            <i data-lucide="x" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                    <div class="px-4 pt-4 pb-3 flex flex-col gap-3">
                        <div class="flex flex-col gap-1">
                            <label class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">${this.esc(o.labels.prodName)}</label>
                            <input id="${modalId}_name" type="text" autocomplete="off" value="${this.esc(prefill || '')}"
                                class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-800 placeholder-gray-400 outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500/30 transition-all">
                        </div>
                        <div class="grid grid-cols-2 gap-3">
                            <div class="flex flex-col gap-1">
                                <label class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">${this.esc(o.labels.prodCat)}</label>
                                <select id="${modalId}_cat" class="${selCls}">${options(o.data.categorias, o.labels.prodCatPh)}</select>
                            </div>
                            <div class="flex flex-col gap-1">
                                <label class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">${this.esc(o.labels.prodUnit)}</label>
                                <select id="${modalId}_unit" class="${selCls}">${options(o.data.unidades, o.labels.prodUnitPh)}</select>
                            </div>
                        </div>
                        <div class="grid grid-cols-3 gap-3">
                            <div class="flex flex-col gap-1">
                                <label class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">${this.esc(o.labels.prodCosto)}</label>
                                <input id="${modalId}_cost" type="number" min="0" step="0.01" value="0.00"
                                    class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 text-sm text-right text-gray-800 outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500/30 transition-all">
                            </div>
                            <div class="flex flex-col gap-1">
                                <label class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">${this.esc(o.labels.prodTax)}</label>
                                <select id="${modalId}_tax" class="${selCls}">${(o.data.impuestos || []).map(it => this.optionTag(it)).join('')}</select>
                            </div>
                            <div class="flex flex-col gap-1">
                                <label class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">${this.esc(o.labels.prodUltimoCosto)}</label>
                                <input id="${modalId}_base" type="number" min="0" step="0.01" value="0.00"
                                    class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 text-sm text-right text-gray-800 outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500/30 transition-all">
                            </div>
                        </div>
                        ${edit ? `
                        <div class="flex flex-col gap-1">
                            <label class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">${this.esc(o.labels.prodDesc)}</label>
                            <textarea id="${modalId}_desc" rows="3" maxlength="255" placeholder="${this.esc(o.labels.prodDescPh)}"
                                class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2 !text-sm text-gray-800 placeholder-gray-400 outline-none resize-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500/30 transition-all"></textarea>
                        </div>` : ''}
                        <p id="${modalId}_err" class="hidden text-[11px] font-medium text-red-500"></p>
                        <p class="text-[10px] text-gray-400">${this.esc(edit ? o.labels.prodHintEdit : o.labels.prodHint)}</p>
                    </div>
                    <div class="flex items-center justify-end gap-2 px-4 py-3 border-t border-gray-200 bg-gray-50">
                        <button id="${modalId}_cancel" class="px-3 py-1.5 rounded-lg text-xs font-medium text-gray-600 border border-gray-300 hover:border-gray-400 hover:text-gray-800 transition-all">${this.esc(o.labels.cancelar)}</button>
                        <button id="${modalId}_confirm" class="px-3 py-1.5 rounded-lg text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-500 border border-emerald-600 flex items-center gap-1.5 transition-all">
                            <i data-lucide="check" class="w-3 h-3"></i>${this.esc(edit ? o.labels.prodGuardarEdit : o.labels.prodGuardar)}
                        </button>
                    </div>
                </div>
            </div>`;

        $('body').append(html);

        if (edit) {
            const selectValue = ($sel, value) => {
                const v = String(value == null ? '' : value);
                if (v !== '' && !$sel.find('option').filter((_, op) => op.value === v).length) {
                    $sel.append(`<option value="${this.esc(v)}">${this.esc(v)}</option>`);
                }
                $sel.val(v);
            };
            $(`#${modalId}_name`).val(current.nombre || '');
            $(`#${modalId}_desc`).val(current.descripcion || '');
            selectValue($(`#${modalId}_cat`),  current.category_id);
            selectValue($(`#${modalId}_unit`), current.unit_id);
            $(`#${modalId}_cost`).val(Number(current.costo || 0).toFixed(2));
            selectValue($(`#${modalId}_tax`), Number(current.tax || 0));
            $(`#${modalId}_base`).val(this.baseFromCost(Number(current.costo || 0), Number(current.tax || 0)).toFixed(2));
        }

        if (window.lucide) lucide.createIcons();
        setTimeout(() => $(`#${modalId}_name`).trigger('focus').trigger('select'), 50);

        const closeModal = () => $(`#${modalId}`).remove();
        // Mismo enlace que el modal del catálogo: lo último que se teclea manda.
        let anclaBase = false;
        const desdeBase = () => {
            const base = Math.max(0, parseFloat($(`#${modalId}_base`).val()) || 0);
            const tax  = this.parseTax($(`#${modalId}_tax`).val());
            $(`#${modalId}_cost`).val((base * (1 + tax / 100)).toFixed(2));
        };
        const desdeCosto = () => {
            const costo = Math.max(0, parseFloat($(`#${modalId}_cost`).val()) || 0);
            const tax   = this.parseTax($(`#${modalId}_tax`).val());
            $(`#${modalId}_base`).val(this.baseFromCost(costo, tax).toFixed(2));
        };
        $(`#${modalId}_cost, #${modalId}_base`)
            .on('keydown', (e) => this.bloquearSigno(e))
            .on('input',   (e) => this.limpiarNegativo($(e.currentTarget)));
        $(`#${modalId}_cost`).on('input', () => { anclaBase = false; desdeCosto(); });
        $(`#${modalId}_base`).on('input', () => { anclaBase = true;  desdeBase(); });
        $(`#${modalId}_tax`).on('change', () => { if (anclaBase) desdeBase(); else desdeCosto(); });
        $(`#${modalId}`).on('click', '[data-prod-backdrop]', closeModal);
        $(`#${modalId}_close`).on('click', closeModal);
        $(`#${modalId}_cancel`).on('click', closeModal);
        $(`#${modalId}`).on('keydown', (e) => {
            if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closeModal(); }
        });

        const confirmar = () => {
            const name = ($(`#${modalId}_name`).val() || '').trim();
            if (!name) { $(`#${modalId}_name`).focus(); return; }

            const costo = Math.max(0, parseFloat($(`#${modalId}_cost`).val()) || 0);
            const tax   = this.parseTax($(`#${modalId}_tax`).val());
            const base  = anclaBase
                ? Math.max(0, parseFloat($(`#${modalId}_base`).val()) || 0)
                : this.baseFromCost(costo, tax);

            const $btn = $(`#${modalId}_confirm`).prop('disabled', true).addClass('opacity-60');

            if (edit) {
                this.saveProductEdit(current, {
                    id:          current.id,
                    name:        name,
                    description: ($(`#${modalId}_desc`).val() || '').trim(),
                    category_id: $(`#${modalId}_cat`).val()  || '',
                    unit_id:     $(`#${modalId}_unit`).val() || '',
                    costo:       costo,
                    cost_unit:   base,
                    cost_tax:    tax
                }, modalId, $btn);
                return;
            }

            const payload = {
                name:        name,
                category_id: $(`#${modalId}_cat`).val()  || '',
                unit_id:     $(`#${modalId}_unit`).val() || '',
                // Costo como lo guarda una entrada: base sin impuesto + tasa.
                costo:       costo,
                cost_unit:   base,
                cost_tax:    tax
            };

            o.onCreateProduct(payload, (prod, error) => {
                if (!prod) {
                    $btn.prop('disabled', false).removeClass('opacity-60');
                    $(`#${modalId}_err`).text(error || '').toggleClass('hidden', !error);
                    return;
                }
                (o.json || (o.json = [])).push(prod);
                closeModal();
                this.draft = null;
                this.resetSearchState();
                this.focusCantidad(this.addOrIncrement(prod, 1));
            });
        };

        $(`#${modalId}_confirm`).on('click', confirmar);
        // La descripción es textarea: ahí Enter hace salto de línea, no guarda.
        $(`#${modalId}_name, #${modalId}_cost, #${modalId}_base`).on('keydown', (e) => {
            if (e.key === 'Enter') { e.preventDefault(); confirmar(); }
        });
    }

    // Guarda la edición por onEditProduct y refresca el producto en el catálogo y en el
    // renglón. Un nombre parecido (409 con matches) se confirma pulsando otra vez.
    saveProductEdit(current, payload, modalId, $btn) {
        const o = this.opts;

        if (this.similarOkFor === payload.name) payload.similar_ok = '1';

        o.onEditProduct(payload, (changes, error, info) => {
            if (!changes) {
                $btn.prop('disabled', false).removeClass('opacity-60');
                $(`#${modalId}_err`).text(error || '').toggleClass('hidden', !error);
                const m = info && info.matches;
                this.similarOkFor = (m && !m.exact && (m.similar || []).length) ? payload.name : null;
                return;
            }

            this.similarOkFor = null;
            this.applyProductChanges(payload.id, changes);
            $(`#${modalId}`).remove();
        });
    }

    // Mezcla las características editadas en el catálogo de la captura y en el renglón
    // del lote; la cantidad, el costo y el impuesto del renglón no se tocan.
    applyProductChanges(id, changes) {
        const prod = (this.opts.json || []).find(p => String(p.id) === String(id));
        if (prod) Object.assign(prod, changes);

        const row = this.lote.find(p => String(p.id) === String(id));
        if (row) {
            ['nombre', 'categoria', 'category_id', 'unit_id'].forEach((k) => {
                if (k in changes) row[k] = changes[k];
            });
        }

        this.renderLote();
    }

    renderSearchBar() {
        const o = this.opts;
        return `
            <div id="${o.id}_searchBar" class="px-5 py-3 border-b border-gray-200 bg-white">
                <div class="relative">
                    <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none flex items-center">
                        <i data-lucide="search" class="w-4 h-4"></i>
                    </span>
                    <input id="${o.id}_buscarProducto" type="text" placeholder="${this.esc(o.labels.placeholder)}" autocomplete="off"
                        class="w-full pl-9 pr-40 py-2.5 text-sm text-gray-800 bg-white border border-gray-300 rounded-lg outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15 hover:border-gray-400 transition-all placeholder:text-gray-400">
                    <div class="absolute right-3 top-1/2 -translate-y-1/2 hidden sm:flex items-center gap-1.5 text-[10px] text-gray-400 pointer-events-none">
                        <span class="ef-kbd">&uarr;&darr;</span><span>navegar</span>
                        <span class="ef-kbd">Enter</span><span>agregar</span>
                    </div>
                    <div id="${o.id}_catalogoLista" class="hidden absolute left-0 right-0 top-full mt-1.5 z-50 bg-white border border-gray-200 rounded-lg shadow-2xl shadow-black/20 overflow-hidden"></div>
                </div>
            </div>`;
    }

    renderResumen() {
        const o = this.opts;
        return `
            <div class="cs-captura-resumen flex-shrink-0 border-t border-gray-200 px-5 py-2.5 bg-gray-50 flex items-center justify-between gap-4">
                <div class="flex items-center gap-5 text-[11px] text-gray-500">
                    <span class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-blue-500"></span>Productos <strong class="text-gray-800 text-sm" id="${o.id}_qtyItems">0</strong></span>
                    <span class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-green-500"></span>${this.esc(o.labels.unidadesLbl)} <strong class="text-gray-800 text-sm" id="${o.id}_qtyUnits">0</strong> uds</span>
                    <span class="flex items-center gap-1.5"><span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>${this.esc(o.labels.categoriasLbl)} <strong class="text-gray-800 text-sm" id="${o.id}_qtyCats">0</strong></span>
                </div>
                <div id="${o.id}_resCostos" class="flex items-center gap-5">
                    <div class="flex items-baseline gap-2">
                        <span class="text-[10px] uppercase tracking-wider text-gray-500">${this.esc(o.labels.costoSinImpLbl)}</span>
                        <span class="text-gray-700 font-semibold text-sm leading-none" id="${o.id}_qtyBase">$0.00</span>
                    </div>
                    <div class="flex items-baseline gap-2">
                        <span class="text-[10px] uppercase tracking-wider text-gray-500">${this.esc(o.labels.impuestosLbl)}</span>
                        <span class="text-gray-700 font-semibold text-sm leading-none" id="${o.id}_qtyTax">$0.00</span>
                    </div>
                    <div class="h-6 w-px bg-gray-300"></div>
                    <div class="flex items-baseline gap-2.5">
                        <span class="text-[10px] uppercase tracking-wider text-gray-500">${this.esc(o.labels.costoTotLbl)}</span>
                        <span class="text-green-600 font-bold text-lg leading-none" id="${o.id}_qtyCost">$0.00</span>
                    </div>
                </div>
            </div>`;
    }

    // -- Ícono de CoffeeIA --

    // El mismo de la navbar (Templates.prototype.iaIcon, ia-chat.js) con su "IA" morado
    // en la esquina de abajo a la derecha. Sin ia-chat.js cargado cae a los destellos.
    renderIaMark() {
        if (typeof Templates === 'undefined' || typeof Templates.prototype.iaIcon !== 'function') {
            return '<i data-lucide="sparkles" class="w-3.5 h-3.5"></i>';
        }

        const svg = Templates.prototype.iaIcon.call(this)
            .replace('class="lucide lucide-coffee-ia"', 'class="lucide lucide-coffee-ia block w-[18px] h-[18px]"');

        return `
            <span class="relative inline-flex items-center flex-shrink-0 ml-0.5 mr-1">
                ${svg}
                <span class="absolute right-[-4px] bottom-[-2px] text-[7.5px] font-extrabold leading-none tracking-[-.02em] pointer-events-none text-[#7C3AED]">IA</span>
            </span>`;
    }

    renderLoteHeader() {
        const o   = this.opts;
        const cls = this.cls;
        return `
            <div class="px-5 py-2.5 border-b border-gray-200 flex items-center justify-between flex-shrink-0 bg-gray-50">
                <div class="flex items-center gap-2">
                    <div class="w-6 h-6 rounded-md bg-blue-50 border border-blue-200 flex items-center justify-center">
                        <i data-lucide="boxes" class="w-3.5 h-3.5 text-blue-600"></i>
                    </div>
                    <p class="text-[10px] font-bold uppercase tracking-wider text-gray-600">${this.esc(o.labels.productosLbl)}</p>
                    <span id="${o.id}_cntProductos" class="${cls.badge} bg-blue-50 text-blue-700 border border-blue-200">0</span>
                </div>
                <div class="flex items-center gap-3">
                    ${this.renderAtajos()}
                    ${typeof o.onOpenIA === 'function' ? `
                    <button id="${o.id}_btnIA" type="button" class="${cls.btnIco}" title="${this.esc(o.labels.iaSubirTit)}">
                        <span>${this.esc(o.labels.iaSubir)}</span>${this.renderIaMark()}
                    </button>` : ''}
                    <button id="${o.id}_btnLimpiarLote" class="text-[10px] text-gray-500 hover:text-red-500 transition flex items-center gap-1 hidden px-2 py-1 rounded-md hover:bg-red-50">
                        <i data-lucide="trash-2" class="w-3 h-3"></i>${this.esc(o.labels.limpiar)}
                    </button>
                </div>
            </div>`;
    }

    // Atajos de teclado junto al título de la lista; las capturas que heredan ponen los suyos.
    renderAtajos() {
        const o = this.opts;
        return `
            <span class="hidden md:flex items-center gap-1 text-[10px] text-gray-400">
                <span class="ef-kbd">&darr;</span>${this.esc(o.labels.hintRenglon)}
                <span class="ef-kbd ml-1.5">Enter</span>${this.esc(o.labels.hintBuscador)}
            </span>`;
    }

    // Mismo pie que la captura de Salidas (salida-form): Nota y comprobante a la
    // izquierda, Cancelar y Registrar a la derecha. Los formatos van al inicio.
    renderFooter() {
        return `
            <div id="${this.opts.id}_pie" class="flex items-center justify-between gap-3 px-[18px] py-3 border-t border-gray-200 bg-gray-50 flex-shrink-0">
                <div class="flex items-center gap-1.5 flex-1 min-w-0">
                    ${this.renderFormatosControls()}
                    ${this.renderNotaInput()}
                    ${this.renderVoucher()}
                </div>
                ${this.renderFooterActions()}
            </div>`;
    }

    renderNotaInput() {
        const o   = this.opts;
        const cls = this.cls;
        return `
            <i data-lucide="sticky-note" class="w-3.5 h-3.5 text-gray-400 flex-shrink-0"></i>
            <input id="${o.id}_inpNota" type="text" value="${this.esc(o.data.nota)}" placeholder="${this.esc(o.labels.nota)}..." class="${cls.input}">`;
    }

    renderFormatosControls() {
        const o   = this.opts;
        const cls = this.cls;
        return `
            <div class="flex items-center gap-1.5 relative flex-shrink-0 mr-1.5">
                <button id="${o.id}_btnSaveFormato" type="button" class="${cls.btnIco}" title="${this.esc(o.labels.guardar)}">
                    <i data-lucide="bookmark-plus" class="w-3.5 h-3.5"></i><span>${this.esc(o.labels.guardar)}</span>
                </button>
                <button id="${o.id}_btnLoadFormato" type="button" class="${cls.btnIco}" title="${this.esc(o.labels.cargar)}">
                    <i data-lucide="folder-open" class="w-3.5 h-3.5"></i><span>${this.esc(o.labels.cargar)}</span>
                    <span id="${o.id}_cntFormatos" class="${cls.badge} bg-blue-50 text-blue-700 border border-blue-200 ml-0.5 hidden">0</span>
                </button>
                <div id="${o.id}_formatosDropdown" class="hidden absolute bottom-full left-0 mb-2 w-[280px] bg-white border border-gray-200 rounded-lg shadow-2xl shadow-black/20 overflow-hidden z-20">
                    ${this.renderFormatosHead()}
                    <div id="${o.id}_formatosLista" class="max-h-[260px] overflow-y-auto cs-scroll"></div>
                </div>
            </div>`;
    }

    renderFormatosHead() {
        const o = this.opts;
        return `
            <div class="px-3 py-2 border-b border-gray-200 bg-gray-50 flex items-center justify-between">
                <p class="text-[10px] font-bold uppercase tracking-wider text-gray-600 flex items-center gap-1.5">
                    <i data-lucide="layers" class="w-3 h-3 text-blue-600"></i>${this.esc(o.labels.formatosTit)}
                </p>
                <button id="${o.id}_btnCloseFormatos" class="text-gray-400 hover:text-gray-700 transition-colors">
                    <i data-lucide="x" class="w-3 h-3"></i>
                </button>
            </div>`;
    }

    renderVoucher() {
        const o   = this.opts;
        const cls = this.cls;
        return `
            <input id="${o.id}_voucherInput" type="file" accept="image/*,application/pdf" class="hidden">
            <button id="${o.id}_btnVoucher" type="button" class="${cls.btnIco} flex-shrink-0" title="${this.esc(o.labels.compDrop)}">
                <i data-lucide="paperclip" class="w-3.5 h-3.5 flex-shrink-0"></i><span id="${o.id}_voucherLbl" class="truncate max-w-[140px]">${this.esc(o.labels.comprobante)}</span>
            </button>
            <button id="${o.id}_voucherClear" type="button" class="hidden w-6 h-6 rounded-md flex items-center justify-center text-gray-400 hover:text-red-500 hover:bg-red-50 flex-shrink-0" title="${this.esc(o.labels.quitarComp)}">
                <i data-lucide="x" class="w-3 h-3"></i>
            </button>`;
    }

    renderFooterActions() {
        const o   = this.opts;
        const cls = this.cls;
        return `
            <div class="flex gap-2 flex-shrink-0">
                <button class="${cls.btnOut}" data-modal-close>${this.esc(o.labels.cancelar)}</button>
                <button id="${o.id}_btnRegistrar" class="${cls.btnOk}">
                    <i data-lucide="package-plus" class="w-3.5 h-3.5"></i><span>${this.esc(o.labels.registrar)}</span>
                </button>
            </div>`;
    }

    renderEmptyState() {
        const o = this.opts;
        return `
            <div class="flex flex-col items-center justify-center py-12 text-center">
                <div class="w-16 h-16 rounded-2xl bg-blue-50 flex items-center justify-center mb-3">
                    <i data-lucide="package-plus" class="w-8 h-8 text-blue-400"></i>
                </div>
                <p class="text-xs font-semibold text-gray-700">${this.esc(o.labels.emptyTitle)}</p>
                <p class="text-[11px] text-gray-400 mt-1">${this.esc(o.labels.emptyHint)}</p>
            </div>`;
    }

    // Stock antes -> resultante. Si la entrada lo deja arriba del máximo del producto
    // (Catálogo > Máximo; 0 o vacío = sin máximo) se pinta en ámbar con el aviso.
    stockCell(p) {
        const stock      = Number(p.stock || 0);
        const nuevo      = this.fmtQty(stock + Number(p.cantidad || 0));
        const maximo     = this.maxOf(p.id);
        const pasa       = maximo > 0 && nuevo > maximo;
        const stockColor = stock === 0 ? 'text-red-500' : stock < 5 ? 'text-orange-500' : 'text-green-600';
        const aviso      = pasa
            ? `<span class="block mt-0.5 text-[9px] font-bold uppercase tracking-wide text-amber-600">${this.esc(this.opts.labels.stockMax)} (${this.fmtQty(maximo)})</span>`
            : '';
        return `
            <span class="text-[11px] text-gray-500">
                <strong class="${stockColor}">${this.fmtQty(stock)}</strong>
                <span class="text-gray-300 mx-0.5">&rarr;</span>
                <strong class="${pasa ? 'text-amber-600' : 'text-green-600'}">${nuevo}</strong>
            </span>${aviso}`;
    }

    // El máximo sale del catálogo: los renglones de un formato o de una edición no lo traen.
    maxOf(id) {
        const prod = (this.opts.json || []).find(p => String(p.id) === String(id));
        return Number((prod && prod.stock_max) || 0);
    }

    // Precio de venta: el del catálogo; si el producto ya no está ahí, el que trae el renglón.
    precioOf(p) {
        const prod = (this.opts.json || []).find(x => String(x.id) === String(p.id));
        return Number((prod || p).precio || 0);
    }

    // Lo que va entre Cantidad y quitar. En Producción, solo el precio (no se captura).
    renderMontosCells(p, i) {
        if (this.soloPrecio) {
            return `
                <td class="px-5 py-2 align-middle text-right w-28 whitespace-nowrap">
                    <span class="text-gray-800 font-bold text-xs">${this.fmtMoney(this.precioOf(p))}</span>
                </td>`;
        }

        const cls         = this.cls;
        const taxNum      = Number(p.tax || 0);
        const costoNum    = Number(p.costo || 0);
        const baseNum     = (p.costoSinTax != null && p.costoSinTax !== '') ? Number(p.costoSinTax) : this.baseFromCost(costoNum, taxNum);
        const subtotal    = (Number(p.cantidad || 0) * costoNum).toFixed(2);
        const subtotalFmt = Number(subtotal).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const baseFmt     = baseNum.toFixed(2);
        return `
                <td class="px-2 py-2 align-middle w-28">
                    <div class="relative" title="Costo con impuesto">
                        <span class="absolute left-2 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none flex items-center">
                            <i data-lucide="dollar-sign" class="w-3 h-3"></i>
                        </span>
                        <input type="number" min="0" step="0.01" value="${costoNum.toFixed(2)}" class="${cls.cashInp}" data-field="costo" data-idx="${i}">
                    </div>
                </td>
                <td class="px-2 py-2 align-middle w-28">
                    <div class="relative" title="Costo sin impuesto">
                        <span class="absolute left-2 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none flex items-center">
                            <i data-lucide="dollar-sign" class="w-3 h-3"></i>
                        </span>
                        <input type="number" min="0" step="0.01" value="${baseFmt}" class="${cls.cashInp}" data-field="costoSinTax" data-idx="${i}">
                    </div>
                </td>
                <td class="px-2 py-2 align-middle w-24">
                    <div class="relative" title="Impuesto (%): escribe o elige">
                        <input type="text" inputmode="decimal" autocomplete="off" value="${taxNum}" class="w-full pr-9 pl-2.5 py-2 text-sm text-right text-gray-800 bg-white border border-gray-300 rounded outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-500/15 transition-all" data-field="tax" data-idx="${i}">
                        <span class="absolute right-6 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none text-[11px]">%</span>
                        <button type="button" tabindex="-1" class="absolute right-1 top-1/2 -translate-y-1/2 w-5 h-5 rounded flex items-center justify-center text-gray-400 hover:text-gray-700 hover:bg-gray-100" data-tax-toggle="${i}">
                            <i data-lucide="chevron-down" class="w-3 h-3"></i>
                        </button>
                    </div>
                </td>
                <td class="px-5 py-2 align-middle text-right w-28 whitespace-nowrap">
                    <span class="text-green-700 font-bold text-xs" data-subtotal>$${subtotalFmt}</span>${this.renderSubtotalExtra(p, i)}
                </td>`;
    }

    renderProductRow(p, i) {
        const cls  = this.cls;
        const cant = Number(p.cantidad || 0);
        return `
            <tr class="group border-b border-gray-100 last:border-b-0 hover:bg-blue-100/60 transition-colors" data-idx="${i}">
                <td class="px-3 py-2 align-middle w-28">
                    <span class="block truncate text-[11px] font-mono text-gray-500" title="${this.esc(p.sku)}">${this.esc(p.sku)}</span>
                </td>
                <td class="px-3 py-2 align-middle">
                    <div class="group/prod flex items-center gap-2.5 min-w-0">
                        ${this.prodThumb(p, 'w-8 h-8', 'w-3.5 h-3.5')}
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 min-w-0">
                                ${this.renderProductName(p)}
                            </div>
                            ${(p.categoria || this.unitOf(p)) ? `<p class="text-[10px] text-gray-400 truncate mt-0.5">${p.sku ? `<span class="ef-sku-junto">${this.esc(p.sku)} &middot; </span>` : ''}${[p.categoria, this.unitOf(p)].filter(Boolean).map(x => this.esc(x)).join(' &middot; ')}</p>` : ''}
                            ${this.equivaleHtml(p)}
                        </div>
                    </div>
                </td>
                <td class="px-2 py-2 align-middle text-center w-32" data-stock-cell>${this.stockCell(p)}</td>
                <td class="px-2 py-2 align-middle w-24">
                    <input type="text" inputmode="decimal" autocomplete="off" value="${cant}" class="${cls.qtyInp}" data-qty data-field="cantidad" data-idx="${i}">
                </td>
                ${this.renderMontosCells(p, i)}
                <td class="px-2 py-2 align-middle text-center w-10">
                    <button class="w-6 h-6 rounded-md inline-flex items-center justify-center text-gray-400 hover:text-red-500 hover:bg-red-50 transition-colors" data-remove="${i}" title="Eliminar">
                        <i data-lucide="x" class="w-3 h-3"></i>
                    </button>
                </td>
            </tr>`;
    }

    // Nombre del producto en el renglón. Con onEditProduct es un enlace que abre la edición: se ve
    // azul y subrayado al pasar el cursor por el producto (group/prod) o con foco de teclado.
    // Con "!": Bootstrap 5 pisa color y subrayado con !important.
    // Una presentación se edita en Catálogo > Productos, y uno de otra sucursal (de Matriz)
    // no se edita: los dos van sin enlace.
    renderProductName(p) {
        const base = 'text-xs font-semibold truncate leading-tight';
        if (typeof this.opts.onEditProduct !== 'function' || p.presentacion || p.editable === false) {
            return `<p class="${base} text-gray-800">${this.esc(p.nombre)}</p>`;
        }
        return `
            <button type="button" class="${base} min-w-0 max-w-full text-left bg-transparent border-0 p-0 text-gray-800 cursor-pointer outline-none transition-colors group-hover/prod:!text-blue-600 group-hover/prod:!underline hover:!text-blue-800 focus-visible:!text-blue-600 focus-visible:!underline focus-visible:ring-2 focus-visible:ring-blue-500/40 rounded-sm" data-edit-product="${this.esc(p.id)}" title="${this.esc(this.opts.labels.prodEditarTit)}">${this.esc(p.nombre)}</button>`;
    }

    // Al final del subtotal; lo usa la captura de pedidos (orden-form) para la nota.
    renderSubtotalExtra() {
        return '';
    }

    // Presentación (Caja 24): a cuánto equivale de su base. Al guardar, el servidor la
    // registra como ese producto base (cantidad × factor).
    equivaleHtml(p) {
        if (!p.equivale) return '';
        return `<p class="flex items-center gap-1 text-[10px] font-medium text-blue-600 truncate mt-0.5"><i data-lucide="boxes" class="w-3 h-3 flex-shrink-0"></i><span class="truncate">${this.esc(p.equivale)}</span></p>`;
    }

    renderProductsTable() {
        const montos = this.soloPrecio ? `
                        <th class="text-right px-5 py-2 text-[10px] uppercase tracking-wider text-gray-500 font-bold w-28">${this.esc(this.opts.labels.precioLbl)}</th>` : `
                        <th class="text-left px-2 py-2 text-[10px] uppercase tracking-wider text-gray-500 font-bold w-28">Costo c/imp</th>
                        <th class="text-left px-2 py-2 text-[10px] uppercase tracking-wider text-gray-500 font-bold w-28">Costo s/imp</th>
                        <th class="text-center px-2 py-2 text-[10px] uppercase tracking-wider text-gray-500 font-bold w-24">Imp. %</th>
                        <th class="text-right px-5 py-2 text-[10px] uppercase tracking-wider text-gray-500 font-bold w-28">Subtotal</th>`;
        return `
            <table class="w-full border-collapse">
                <thead class="sticky top-0 z-10 bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="text-left px-3 py-2 text-[10px] uppercase tracking-wider text-gray-500 font-bold w-28">SKU</th>
                        <th class="text-left px-3 py-2 text-[10px] uppercase tracking-wider text-gray-500 font-bold">Producto</th>
                        <th class="text-center px-2 py-2 text-[10px] uppercase tracking-wider text-gray-500 font-bold w-32">Stock</th>
                        <th class="text-center px-2 py-2 text-[10px] uppercase tracking-wider text-gray-500 font-bold w-24">Cantidad</th>${montos}
                        <th class="w-10 px-2 py-2"></th>
                    </tr>
                </thead>
                <tbody>${this.lote.map((p, i) => this.renderProductRow(p, i)).join('')}${this.draft ? this.renderDraftRow() : ''}</tbody>
            </table>
            <div class="h-64" aria-hidden="true"></div>`;
    }

    renderDraftRow() {
        const o = this.opts;
        return `
            <tr class="border-b border-gray-100 bg-blue-50/30" data-draft>
                <td class="px-3 py-2 align-middle w-28"></td>
                <td class="px-3 py-2 align-middle">
                    <div class="relative">
                        <span class="absolute left-2.5 top-1/2 -translate-y-1/2 text-gray-400 pointer-events-none flex items-center">
                            <i data-lucide="search" class="w-3.5 h-3.5"></i>
                        </span>
                        <input id="${o.id}_draftInput" type="text" autocomplete="off" value="${this.esc(this.draft.term)}" placeholder="${this.esc(o.labels.draftPh)}" class="${this.cls.search}">
                    </div>
                </td>
                <td colspan="${this.soloPrecio ? 3 : 6}"></td>
                <td class="px-2 py-2 align-middle text-center w-10">
                    <button class="w-6 h-6 rounded-md inline-flex items-center justify-center text-gray-400 hover:text-red-500 hover:bg-red-50 transition-colors" data-draft-remove title="${this.esc(o.labels.quitarRenglon)}">
                        <i data-lucide="x" class="w-3 h-3"></i>
                    </button>
                </td>
            </tr>`;
    }

    renderTaxLista(items) {
        return items.map((t, i) => `
            <div class="ef-cat-item px-3 py-2 cursor-pointer text-xs font-semibold text-gray-800 hover:bg-blue-50/60 border-b border-gray-100 last:border-b-0 transition-all" data-tax-val="${this.esc(t.id)}" data-cat-idx="${i}">${this.esc(t.valor)}</div>`
        ).join('');
    }

    // `parecidos` = los items son sugerencias de sugerirCatalogo, no coincidencias.
    renderDraftLista(items, parecidos = false) {
        const term = this.draft ? this.draft.term : '';
        if (!items.length) {
            return `<div class="px-3 py-4 text-center text-[11px] text-gray-500">${this.esc(this.opts.labels.searchHint)}</div>${this.renderCreateProduct(term)}`;
        }
        const lista = `<div class="max-h-[240px] overflow-y-auto cs-scroll ef-scroll">${items.map((p, i) => this.renderSearchResult(p, i, term)).join('')}</div>`;
        if (!parecidos) return lista;
        return `<div class="px-3 py-2 bg-amber-50/70 border-b border-gray-200 text-[11px] font-semibold text-amber-700 flex items-center gap-1.5"><i data-lucide="lightbulb" class="w-3 h-3"></i>${this.esc(this.opts.labels.sugerencia)}</div>${lista}${this.renderCreateProduct(term)}`;
    }

    // Unidad a la que pertenece el producto: código del catálogo de unidades por unit_id.
    unitOf(p) {
        const u = ((this.opts.data || {}).unidades || []).find(x => String(x.id) === String(p.unit_id));
        return u ? (u.code || u.valor || '') : '';
    }

    // Nombre que se pinta en el buscador; OrdenForm lo sobrescribe para añadir la presentación.
    nombreVista(p) {
        return this.esc(p.nombre);
    }

    // `term` = lo buscado, para mostrar qué parte de la descripción coincidió.
    renderSearchResult(p, i, term) {
        const o          = this.opts;
        const stockColor = p.stock === 0 ? 'text-red-500' : p.stock < 5 ? 'text-orange-500' : 'text-green-600';
        const monto      = this.soloPrecio ? this.precioOf(p) : p.costo;
        return `
            <div class="ef-cat-item flex items-center gap-3 px-3 py-2.5 cursor-pointer hover:bg-blue-50/60 border-b border-gray-100 last:border-b-0 transition-all group" data-add-id="${this.esc(p.id)}" data-cat-idx="${i}">
                ${this.prodThumb(p, 'w-9 h-9', 'w-4 h-4')}
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-semibold text-gray-800 truncate">${this.nombreVista(p)}</p>
                    <p class="text-[10px] text-gray-500 truncate mt-0.5">
                        <span class="font-mono">${this.esc(p.sku)}</span>${p.categoria ? `<span class="text-gray-300"> &middot; </span>${this.esc(p.categoria)}` : ''}${this.unitOf(p) ? `<span class="text-gray-300"> &middot; </span>${this.esc(this.unitOf(p))}` : ''}<span class="text-gray-300"> &middot; </span>Stock: <strong class="${stockColor}">${p.stock || 0}</strong>
                    </p>
                    ${this.equivaleHtml(p)}
                    ${this.coincidenciaHtml(p, term)}
                </div>
                <div class="text-right flex-shrink-0">
                    <p class="text-[10px] text-gray-400 leading-none">${this.esc(this.soloPrecio ? o.labels.precioLbl : o.labels.costoRefLbl)}</p>
                    <p class="text-xs font-bold text-gray-700 mt-0.5">${this.fmtMoney(monto || 0)}</p>
                </div>
                <div class="ef-add-btn w-7 h-7 rounded-lg bg-gray-100 border border-gray-200 text-gray-400 flex items-center justify-center flex-shrink-0 group-hover:bg-blue-600 group-hover:text-white group-hover:border-blue-600 transition-all">
                    <i data-lucide="plus" class="w-4 h-4"></i>
                </div>
            </div>`;
    }

    ensureStyles() {
        if (document.getElementById('entradaFormStyles')) return;
        const css = `
            input.no-spin::-webkit-inner-spin-button,
            input.no-spin::-webkit-outer-spin-button { -webkit-appearance: none !important; appearance: none !important; margin: 0 !important; }
            input.no-spin { -moz-appearance: textfield !important; appearance: textfield !important; }
            .ef-scroll { scrollbar-width: thin; scrollbar-color: #CBD5E1 transparent; }
            .ef-scroll::-webkit-scrollbar { width: 6px; height: 6px; }
            .ef-scroll::-webkit-scrollbar-track { background: transparent; }
            .ef-scroll::-webkit-scrollbar-thumb { background: #CBD5E1; border-radius: 4px; }
            .ef-scroll::-webkit-scrollbar-thumb:hover { background: #94A3B8; }
            .ef-cat-head { position: -webkit-sticky; position: sticky; top: 0; z-index: 10; background: #F9FAFB; }
            .ef-cat-item.ef-active { background: rgb(var(--brand-600, 192 90 64) / 0.10); box-shadow: inset 0 0 0 1px rgb(var(--brand-600, 192 90 64) / 0.45); }
            @keyframes efFlash { 0% { background-color: rgba(16,185,129,0.20); } 100% { background-color: transparent; } }
            tr.ef-flash { animation: efFlash 0.6s ease-out; }
            .ef-kbd { display: inline-flex; align-items: center; padding: 0 4px; height: 14px; border-radius: 3px; border: 1px solid #D1D5DB; background: #F3F4F6; font-size: 9px; line-height: 1; color: #6B7280; font-family: monospace; }
            .ef-cat-item.ef-active .ef-add-btn { background: rgb(var(--brand-600, 192 90 64)); border-color: rgb(var(--brand-600, 192 90 64)); color: #fff; }`;
        const style = document.createElement('style');
        style.id = 'entradaFormStyles';
        style.textContent = css;
        document.head.appendChild(style);
    }

    // -- Mount --

    mount() {
        const o = this.opts;
        this.wrap = $('<div>', { id: o.id, class: o.class });
        this.wrap.html(`
            <div class="absolute inset-0 bg-black/40"></div>
            <div id="${o.id}_panel" class="cs-captura relative z-10 w-full max-w-[1080px] h-[90vh] mx-3 bg-white rounded-2xl shadow-[0_24px_64px_rgba(0,0,0,0.25)] overflow-hidden flex flex-col">
                <div id="${o.id}_drop" class="hidden absolute inset-2 z-[80] rounded-xl border-2 border-dashed border-blue-400 bg-blue-50/90 flex-col items-center justify-center gap-2 pointer-events-none">
                    <i data-lucide="paperclip" class="w-8 h-8 text-blue-600"></i>
                    <p class="text-sm font-semibold text-blue-700">${this.esc(o.labels.compSuelta)}</p>
                </div>
                ${this.renderHeader()}
                ${this.renderConfigRow()}
                ${this.renderSearchBar()}
                ${this.renderLoteHeader()}
                <div id="${o.id}_listaProductos" class="cs-captura-lista flex-1 min-h-0 overflow-y-auto cs-scroll"></div>
                ${this.renderResumen()}
                ${this.renderFooter()}
                <div id="${o.id}_float" class="hidden absolute z-[60] bg-white border border-gray-200 rounded-lg shadow-2xl shadow-black/20 overflow-hidden"></div>
            </div>
        `);

        const $target = o.parent === 'body' || !$(`#${o.parent}`).length ? $('body') : $(`#${o.parent}`);
        $(`#${o.id}`).remove();
        $target.append(this.wrap);
    }

    // -- Render dinamico --

    updateTotals() {
        const o = this.opts;
        const totalItems = this.lote.length;
        const totalUds   = this.lote.reduce((s, p) => s + Number(p.cantidad || 0), 0);
        const totalCosto = this.lote.reduce((s, p) => s + Number(p.cantidad || 0) * Number(p.costo || 0), 0);
        // Costo sin impuestos (base) e impuestos = total c/imp - total s/imp.
        const totalBase  = this.lote.reduce((s, p) => s + Number(p.cantidad || 0) * Number(p.costoSinTax || 0), 0);
        const totalTax   = totalCosto - totalBase;
        const totalCats  = new Set(this.lote.map(p => (p.categoria && String(p.categoria).trim()) || 'Sin categoria')).size;
        $(`#${o.id}_qtyItems`).text(totalItems);
        $(`#${o.id}_qtyUnits`).text(this.fmtQty(totalUds));
        $(`#${o.id}_qtyCats`).text(totalCats);
        $(`#${o.id}_qtyBase`).text(this.fmtMoney(totalBase));
        $(`#${o.id}_qtyTax`).text(this.fmtMoney(totalTax));
        $(`#${o.id}_qtyCost`).text(this.fmtMoney(totalCosto));
        $(`#${o.id}_cntProductos`).text(totalItems);
        this.saveBorrador();
    }

    // -- Borrador --

    // Cada cambio de una captura nueva se manda a onBorrador (null = ya no hay productos)
    // para recuperarla si se cierra la aplicación. Sin comprobante: pesa demasiado.
    saveBorrador() {
        const o = this.opts;
        if (typeof o.onBorrador !== 'function' || this.editing || this.wrap.hasClass('hidden')) return;
        if (!this.lote.length) { o.onBorrador(null); return; }

        const id = o.id;
        o.onBorrador({
            origen:            $(`#${id}_selOrigen`).val() || '',
            tipo:              $(`#${id}_selOrigen option:selected`).text(),
            warehouse_id:      $(`#${id}_selAlmacen`).val() || '',
            warehouse_area_id: $(`#${id}_selDestino`).val() || '',
            supplier_id:       $(`#${id}_selProveedor`).val() || '',
            fecha:             $(`#${id}_inpFecha`).val() || '',
            nota:              $(`#${id}_inpNota`).val() || '',
            factura:           $(`#${id}_inpFactura`).val() || '',
            productos:         this.lote.map(p => ({
                id:          p.id,
                cantidad:    Number(p.cantidad || 0),
                costo:       Number(p.costo || 0),
                costoSinTax: Number(p.costoSinTax || 0),
                tax:         Number(p.tax || 0)
            }))
        });
    }

    // Pone en la captura ya abierta lo que se quedó a medias. Devuelve cuántos productos no
    // regresaron porque ya no están en el catálogo.
    restoreBorrador(b) {
        const id    = this.opts.id;
        const filas = b.productos || [];

        this.lote = filas.map(f => {
            const prod = (this.opts.json || []).find(p => String(p.id) === String(f.id));
            return prod ? Object.assign({}, prod, f, { id: prod.id }) : null;
        }).filter(Boolean);

        if ($(`#${id}_selDestino option[value="${Number(b.warehouse_area_id) || ''}"]`).length) $(`#${id}_selDestino`).val(String(b.warehouse_area_id || ''));
        if (!this.soloPrecio) $(`#${id}_inpFactura`).val(b.factura || '');
        this.renderLote();

        return filas.length - this.lote.length;
    }

    // El usuario salió sin registrar (Cancelar o Escape): la captura nueva ya no se recupera.
    discard() {
        const nueva = !this.editing;
        this.closeModal();
        if (nueva && typeof this.opts.onBorrador === 'function') this.opts.onBorrador(null);
    }

    renderCatalogo() {
        const o    = this.opts;
        const $dd  = $(`#${o.id}_catalogoLista`);
        const term = (this.searchTerm || '').toLowerCase();

        // El dropdown de resultados solo aparece al escribir; sin termino queda
        // oculto y la tabla del lote ocupa todo el alto disponible.
        if (!term) {
            this.catalogItems = [];
            $dd.addClass('hidden').empty();
            return;
        }

        const exactos   = this.matchCatalogo(term);
        // Sin resultados se ofrecen los parecidos en vez de "Sin resultados".
        const parecidos = exactos.length ? [] : this.sugerirCatalogo(term);
        const items     = exactos.length ? exactos : parecidos;

        // this.catalogItems debe seguir el MISMO orden en que se pintan los
        // .ef-cat-item: highlightActive() y la navegacion con flechas indexan
        // por posicion en el DOM.
        this.catalogItems = items;
        if (this.activeIdx >= items.length) this.activeIdx = Math.max(0, items.length - 1);

        const head = parecidos.length ? `
            <div class="flex items-center justify-between px-3 py-2 bg-amber-50/70 border-b border-gray-200">
                <span class="text-[11px] font-semibold text-amber-700 flex items-center gap-1.5 truncate">
                    <i data-lucide="lightbulb" class="w-3 h-3"></i>${this.esc(o.labels.sugerencia)}
                </span>
                <span class="text-[10px] text-gray-400 flex-shrink-0 ml-2">${parecidos.length} ${parecidos.length === 1 ? 'parecido' : 'parecidos'}</span>
            </div>` : `
            <div class="flex items-center justify-between px-3 py-2 bg-blue-50/50 border-b border-gray-200">
                <span class="text-[11px] font-semibold text-gray-600 flex items-center gap-1.5 truncate">
                    <i data-lucide="search" class="w-3 h-3 text-blue-600"></i>Resultados para "${this.esc(this.searchTerm)}"
                </span>
                <span class="text-[10px] text-gray-400 flex-shrink-0 ml-2">${items.length} ${items.length === 1 ? 'encontrado' : 'encontrados'}</span>
            </div>`;

        const foot = `
            <div class="flex items-center justify-between px-3 py-1.5 bg-gray-50 border-t border-gray-200 text-[10px] text-gray-400">
                <span class="flex items-center gap-1"><span class="ef-kbd">&crarr;</span>agregar<span class="ef-kbd ml-1.5">esc</span>cerrar</span>
                <span>Mostrando ${items.length} de ${(o.json || []).length}</span>
            </div>`;

        // Debajo de los parecidos sigue "Crear producto": puede que de verdad sea nuevo.
        const body = items.length
            ? `<div class="max-h-[340px] overflow-y-auto cs-scroll ef-scroll">${items.map((p, i) => this.renderSearchResult(p, i, this.searchTerm)).join('')}</div>${parecidos.length ? this.renderCreateProduct(this.searchTerm) : ''}`
            : `<div class="flex flex-col items-center justify-center py-8 text-center px-2">
                    <div class="w-10 h-10 rounded-lg bg-gray-100 border border-gray-200 flex items-center justify-center mb-2">
                        <i data-lucide="search-x" class="w-5 h-5 text-gray-400"></i>
                    </div>
                    <p class="text-[11px] text-gray-500">${this.esc(o.labels.searchHint)}</p>
               </div>${this.renderCreateProduct(this.searchTerm)}`;

        $dd.html(head + body + foot).removeClass('hidden');
        if (window.lucide) lucide.createIcons();
        this.highlightActive();
    }

    // -- Coincidencias --

    // Palabras que no sirven para buscar: «aceite de oliva» busca por aceite y oliva.
    static get VACIAS() {
        return ['de', 'del', 'la', 'las', 'el', 'los', 'con', 'sin', 'para', 'por', 'y', 'a', 'al', 'en', 'un', 'una'];
    }

    // Palabras para comparar: sin acentos ni mayúsculas y con números y letras separados
    // («355ml» = 355 ml, «3lt» = 3 lt).
    palabras(texto) {
        return this.normTxt(texto).replace(/(\d)([a-z])/g, '$1 $2').replace(/([a-z])(\d)/g, '$1 $2').split(' ').filter(Boolean);
    }

    // Productos que traen todas las palabras escritas, en cualquier orden («tortuga
    // cheesecake» = Cheesecake Tortuga); primero los que más se parecen. Busca en todo el
    // Catálogo: un producto que ya está en el lote acumula su cantidad (addOrIncrement).
    matchCatalogo(term) {
        const frase = this.normTxt(term);
        if (!frase) return [];

        const buscadas = this.palabras(term).filter(w => !EntradaForm.VACIAS.includes(w));
        const filas    = (this.opts.json || []).map(p => this.puntuarProducto(p, frase, buscadas)).filter(Boolean);
        const seguras  = filas.filter(x => !x.dudosa);

        return (seguras.length ? seguras : filas)
            .sort((a, b) => b.puntos - a.puntos || String(a.p.nombre).length - String(b.p.nombre).length)
            .map(x => x.p);
    }

    // Puntos del producto para lo buscado, o null si le falta alguna palabra. El nombre vale
    // más que el SKU y los sobrenombres (la descripción), y estos más que la categoría. Suma
    // aparte lo escrito tal cual, seguido. `dudosa` = solo se enseña si no hay nada mejor.
    puntuarProducto(p, frase, buscadas) {
        const nombre = this.normTxt(p.nombre);
        if (nombre === frase || (p.sku && this.normTxt(p.sku) === frase)) return { p, puntos: 1000, dudosa: false };

        const seguida = ` ${this.textoProducto(p)}`.includes(` ${frase}`);
        if (!buscadas.length && !seguida) return null;

        const fuentes = [
            { palabras: this.palabras(p.nombre), peso: 4 },
            { palabras: this.palabras(`${p.sku || ''} ${p.descripcion || ''} ${p.equivale || ''}`), peso: 2 },
            { palabras: this.palabras(p.categoria), peso: 1 }
        ];
        let puntos = 0;
        let dudosa = false;

        for (const w of buscadas) {
            const niveles = fuentes.map(f => this.nivelPalabra(w, f.palabras));
            if (niveles[2] < 3) niveles[2] = 0;   // la categoría, solo con la palabra bien escrita
            const nivel = Math.max(...niveles);
            if (!nivel && !seguida) return null;
            if (this.esDudosa(w, nivel)) dudosa = true;
            puntos += Math.max(...niveles.map((n, k) => n * fuentes[k].peso));
        }

        if (` ${nombre}`.includes(` ${frase}`)) puntos += nombre.startsWith(frase) ? 16 : 8;
        return { p, puntos, dudosa };
    }

    // Cuánto se parece una palabra buscada a las del producto: 4 tal cual (o su plural), 3 al
    // inicio, 2 en medio, 1 con un error de dedo («cheescake»), 0 nada.
    nivelPalabra(w, palabras) {
        const plural = (a, b) => a === `${b}s` || a === `${b}es`;
        if (palabras.some(x => x === w || plural(w, x) || plural(x, w))) return 4;
        if (palabras.some(x => x.startsWith(w))) return 3;
        if (w.length >= 3 && palabras.some(x => x.includes(w))) return 2;

        const tope = this.toleranciaPalabra(w);
        return tope && palabras.some(x => !/^\d+$/.test(x) && Math.abs(x.length - w.length) <= tope && this.distanciaLetras(w, x) <= tope) ? 1 : 0;
    }

    // Un número a medio escribir (1 de 12), tres letras en medio de otra palabra («pan» en
    // empanada) o un error de dedo en una palabra corta (rosca ~ rosa) estorban más de lo
    // que ayudan cuando ya hay coincidencias buenas.
    esDudosa(w, nivel) {
        if (/^\d+$/.test(w)) return nivel > 0 && nivel < 4;
        return (nivel === 2 && w.length < 4) || (nivel === 1 && w.length < 6);
    }

    // Errores de dedo que se le perdonan a una palabra según su largo: ninguno con menos de
    // 4 letras ni en los números, uno hasta 7 letras y dos desde 8.
    toleranciaPalabra(w) {
        if (w.length < 4 || /^\d+$/.test(w)) return 0;
        return w.length >= 8 ? 2 : 1;
    }

    // Letras que hay que cambiar, poner, quitar o voltear (dos juntas) para pasar de una
    // palabra a otra: «mermlada» → mermelada = 1, «ligth» → light = 1.
    distanciaLetras(a, b) {
        const d = [];
        for (let i = 0; i <= a.length; i++) d[i] = [i];
        for (let j = 0; j <= b.length; j++) d[0][j] = j;

        for (let i = 1; i <= a.length; i++) {
            for (let j = 1; j <= b.length; j++) {
                d[i][j] = Math.min(d[i - 1][j] + 1, d[i][j - 1] + 1, d[i - 1][j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
                if (i > 1 && j > 1 && a[i - 1] === b[j - 2] && a[i - 2] === b[j - 1]) d[i][j] = Math.min(d[i][j], d[i - 2][j - 2] + 1);
            }
        }
        return d[a.length][b.length];
    }

    // Con el nombre del base también salen sus presentaciones (en `equivale`).
    textoProducto(p) {
        return this.normTxt(`${p.nombre || ''} ${p.sku || ''} ${p.descripcion || ''} ${p.equivale || ''}`);
    }

    // Sin acentos (la ñ queda n), minúsculas y solo letras y números.
    normTxt(s) {
        return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
    }

    // "Tal vez quisiste decir": sin coincidencia exacta, los productos con una palabra
    // (del nombre o de los sobrenombres) escrita casi igual a cada palabra buscada.
    // Se compara contra el inicio de cada palabra para que sirva mientras se escribe:
    // "Bimbuñuelos" encuentra "Bimbueñuelos 6pzs". Las 5 más parecidas; si ninguna trae todas
    // las palabras, las que traen más.
    sugerirCatalogo(term) {
        const buscadas = this.normTxt(term).split(' ').filter(w => w.length >= 3);
        if (!buscadas.length) return [];

        const parecidos = (this.opts.json || [])
            .map((p) => {
                const palabras = this.normTxt(`${p.nombre || ''} ${p.descripcion || ''}`).split(' ').filter(Boolean);
                let total = 0;

                for (const w of buscadas) {
                    const mejor = Math.min(...palabras.map(palabra => this.distanciaInicio(w, palabra)));
                    if (mejor > this.tolerancia(w)) return null;
                    total += mejor;
                }

                return { p, total };
            })
            .filter(Boolean)
            .sort((a, b) => a.total - b.total)
            .slice(0, 5)
            .map(x => x.p);

        return parecidos.length ? parecidos : this.conMasPalabras(term);
    }

    // Con una palabra de más o que no está en el Catálogo («cheesecake tortuga azul»): los
    // productos que traen más de las otras, siempre que sean al menos la mitad.
    conMasPalabras(term) {
        const buscadas = this.palabras(term).filter(w => !EntradaForm.VACIAS.includes(w));
        const filas    = (this.opts.json || []).map((p) => {
            const suyas   = this.palabras(`${p.nombre || ''} ${p.descripcion || ''}`);
            const niveles = buscadas.map(w => this.nivelPalabra(w, suyas)).filter(n => n >= 3 || n === 1);
            return { p, n: niveles.length, puntos: niveles.reduce((s, n) => s + n, 0) };
        });
        const mejor = Math.max(0, ...filas.map(x => x.n));
        if (!mejor || mejor < buscadas.length / 2) return [];

        return filas
            .filter(x => x.n === mejor)
            .sort((a, b) => b.puntos - a.puntos || String(a.p.nombre).length - String(b.p.nombre).length)
            .slice(0, 5)
            .map(x => x.p);
    }

    // Letras que se le perdonan a una palabra buscada según su largo.
    tolerancia(w) {
        return w.length <= 5 ? 1 : (w.length <= 9 ? 2 : 3);
    }

    // Distancia contra el inicio de la palabra, para que sirva mientras se escribe.
    distanciaInicio(w, palabra) {
        let mejor = Infinity;
        for (let k = w.length - 1; k <= w.length + 1; k++) {
            mejor = Math.min(mejor, this.distancia(w, palabra.slice(0, k)));
        }
        return mejor;
    }

    // Si el producto salió por su descripción (los sobrenombres) y no por nombre o SKU:
    // el pedazo de la descripción que coincide, con esas palabras resaltadas.
    coincidenciaHtml(p, term) {
        const t = this.normTxt(term);
        if (!t || !p.descripcion || this.normTxt(`${p.nombre || ''} ${p.sku || ''}`).includes(t)) return '';

        const palabras = String(p.descripcion).match(/\S+/g) || [];
        const marcadas = this.palabrasQueCoinciden(palabras, t, p.nombre);
        if (!marcadas.length) return '';

        const desde = Math.max(0, marcadas[0] - 3);
        const hasta = Math.min(palabras.length, marcadas[marcadas.length - 1] + 4);
        const texto = palabras.slice(desde, hasta)
            .map((w, k) => (marcadas.includes(desde + k) ? `<strong class="font-semibold text-blue-700">${this.esc(w)}</strong>` : this.esc(w)))
            .join(' ');

        return `
            <p class="text-[10px] text-gray-400 truncate mt-0.5">
                ${this.esc(this.opts.labels.coincide)} ${desde > 0 ? '…' : ''}${texto}${hasta < palabras.length ? '…' : ''}
            </p>`;
    }

    // Índices de las palabras de la descripción que explican el resultado: las que
    // contienen lo buscado tal cual o, si salió como parecido, las escritas casi igual.
    palabrasQueCoinciden(palabras, t, nombre) {
        const norm = palabras.map(w => this.normTxt(w));

        // Tal cual: dónde cae cada palabra dentro de la descripción ya normalizada.
        let pos = 0;
        const rangos = norm.map((w) => {
            const r = [pos, pos + w.length];
            if (w) pos += w.length + 1;
            return r;
        });
        const idx = norm.filter(Boolean).join(' ').indexOf(t);
        if (idx >= 0) {
            return rangos.map((r, k) => (norm[k] && r[0] < idx + t.length && r[1] > idx ? k : -1)).filter(k => k >= 0);
        }

        // Parecido: solo cuando el nombre por sí solo no explica la sugerencia.
        const buscadas  = t.split(' ').filter(w => w.length >= 3);
        const cerca     = (w, palabra) => palabra.split(' ').some(x => this.distanciaInicio(w, x) <= this.tolerancia(w));
        const delNombre = this.normTxt(nombre).split(' ').filter(Boolean);
        if (!buscadas.length || buscadas.every(w => delNombre.some(x => cerca(w, x)))) return [];

        return norm.map((w, k) => (w && buscadas.some(b => cerca(b, w)) ? k : -1)).filter(k => k >= 0);
    }

    // Cuántas letras hay que cambiar, poner o quitar para pasar de una palabra a otra.
    distancia(a, b) {
        let prev = Array.from({ length: b.length + 1 }, (v, j) => j);
        for (let i = 1; i <= a.length; i++) {
            const cur = [i];
            for (let j = 1; j <= b.length; j++) {
                cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1));
            }
            prev = cur;
        }
        return prev[b.length];
    }

    renderLote() {
        const o = this.opts;
        const $lista   = $(`#${o.id}_listaProductos`);
        const $limpiar = $(`#${o.id}_btnLimpiarLote`);
        this.closeFloat();
        if (!this.lote.length && !this.draft) {
            $lista.html(this.renderEmptyState()).addClass('flex items-center justify-center');
        } else {
            $lista.html(this.renderProductsTable()).removeClass('flex items-center justify-center');
        }
        $limpiar.toggleClass('hidden', !this.lote.length);
        this.updateTotals();
        this.renderCatalogo();
        if (window.lucide) lucide.createIcons();
    }

    // -- Acciones de lote --

    doSearch(q) {
        this.searchTerm = String(q == null ? '' : q).trim();
        this.activeIdx  = 0;
        if (typeof this.opts.onSearch === 'function') {
            this.opts.onSearch(this.searchTerm, (matches) => {
                this.opts.json = matches || [];
                this.renderCatalogo();
            });
        } else {
            this.renderCatalogo();
        }
    }

    addProducto(id) {
        const prod = (this.opts.json || []).find(p => String(p.id) === String(id));
        this.commitProducto(prod, 1, true);
    }

    // Agrega (o acumula) el producto al lote y limpia la busqueda (oculta el
    // dropdown). Con focusQty enfoca la casilla de cantidad de la fila para
    // teclear el valor; sin el, deja el foco en el buscador (modo escaner).
    commitProducto(prod, qty, focusQty) {
        if (!prod) return;
        this.resetSearchState();
        const idx = this.addOrIncrement(prod, qty || 1);
        if (focusQty) this.focusCantidad(idx);
        else $(`#${this.opts.id}_buscarProducto`).trigger('focus');
    }

    // Enfoca y preselecciona el input de cantidad de la fila recien afectada,
    // de modo que al teclear se reemplaza el valor. Enter vuelve al buscador
    // (onRowKeydown) para encadenar la siguiente alta.
    focusCantidad(idx) {
        const $inp = $(`#${this.opts.id}_listaProductos tr[data-idx="${idx}"] input[data-field="cantidad"]`);
        if ($inp.length) {
            $inp.trigger('focus').trigger('select');
        } else {
            $(`#${this.opts.id}_buscarProducto`).trigger('focus');
        }
    }

    // Cuando la lista ya llenó su alto, el renglón nuevo cae al borde (o fuera).
    // La lista salta hasta dejarlo a media altura: debajo queda el espacio en
    // blanco del final (h-64) y se aprecia que se agregó.
    revealRow(el) {
        const list = $(`#${this.opts.id}_listaProductos`)[0];
        if (!el || !list) return;
        const r = el.getBoundingClientRect();
        const l = list.getBoundingClientRect();
        // Debajo del renglón siempre queda al menos un renglón y medio libre para seguir escribiendo.
        if (r.top >= l.top && r.bottom <= l.bottom - r.height * 1.5) return;
        list.scrollTop += (r.top - l.top) - (list.clientHeight - r.height) / 2;
    }

    // Suma al lote: si el producto ya existe acumula la cantidad (modo escaner),
    // si no, lo agrega como nueva fila. Devuelve el indice de la fila afectada.
    addOrIncrement(prod, qty) {
        qty = Math.max(1, Number(qty) || 1);
        const existing = this.lote.find(x => String(x.id) === String(prod.id));
        let idx;
        if (existing) {
            existing.cantidad = this.fmtQty(Number(existing.cantidad || 0) + qty);
            idx = this.lote.indexOf(existing);
        } else {
            this.lote.push(Object.assign({}, prod, this.seedTax(prod), { cantidad: qty }));
            idx = this.lote.length - 1;
        }
        this.renderLote();
        this.revealRow($(`#${this.opts.id}_listaProductos tr[data-idx="${idx}"]`)[0]);
        this.flashRow(idx);
        return idx;
    }

    // Semilla de costo por renglon: price_without_tax es el ultimo costo de compra
    // del producto SIN IVA y tax el IVA de esa compra. El costo CON IVA se deriva;
    // sin base se usa el costo del catalogo. Ambos quedan editables y se recalculan
    // entre si. El precio de venta (item.price) no participa.
    seedTax(prod) {
        const tax = Number(prod.tax || 0);
        let base = (prod.price_without_tax != null && prod.price_without_tax !== '')
            ? Number(prod.price_without_tax)
            : null;
        let costo = base != null ? this.costFromBase(base, tax) : Number(prod.costo || 0);
        if (!isFinite(costo) || costo < 0) costo = 0;
        if (base == null || !isFinite(base) || base < 0) base = this.baseFromCost(costo, tax);
        return { costo: costo, tax: tax, costoSinTax: base };
    }

    // Base sin impuesto a partir del costo con impuesto y la tasa (%).
    baseFromCost(costo, tax) {
        const c = Number(costo || 0);
        const t = Number(tax || 0);
        return t > 0 ? c / (1 + t / 100) : c;
    }

    // Costo con impuesto a partir de la base sin impuesto y la tasa (%).
    costFromBase(base, tax) {
        const b = Number(base || 0);
        const t = Number(tax || 0);
        return t > 0 ? b * (1 + t / 100) : b;
    }

    // Enter en el buscador: prioriza SKU exacto (lector de codigo) y luego el
    // resultado resaltado. Conserva el foco.
    handleSearchEnter() {
        const all = this.opts.json || [];
        const q   = (this.searchTerm || '').toLowerCase();
        // SKU exacto = lector de codigo: agrega 1 directo y sigue escaneando
        // (el foco se queda en el buscador, sin saltar a la cantidad).
        if (q) {
            const exact = all.find(p => String(p.sku || '').toLowerCase() === q);
            if (exact) { this.commitProducto(exact, 1, false); return; }
        }
        // Item resaltado (navegacion con flechas) o primera coincidencia del
        // texto: seleccion manual -> enfoca la cantidad para teclearla.
        this.commitProducto(this.catalogItems[this.activeIdx] || this.catalogItems[0], 1, true);
    }

    resetSearchState() {
        this.searchTerm = '';
        this.activeIdx  = 0;
        $(`#${this.opts.id}_buscarProducto`).val('');
    }

    highlightActive() {
        const $items = $(`#${this.opts.id}_catalogoLista .ef-cat-item`);
        $items.removeClass('ef-active');
        const $a = $items.eq(this.activeIdx);
        $a.addClass('ef-active');
        if ($a.length && $a[0].scrollIntoView) $a[0].scrollIntoView({ block: 'nearest' });
    }

    flashRow(idx) {
        const $row = $(`#${this.opts.id}_listaProductos tr[data-idx="${idx}"]`);
        if (!$row.length) return;
        $row.removeClass('ef-flash');
        void $row[0].offsetWidth; // reinicia la animacion al re-escanear el mismo producto
        $row.addClass('ef-flash');
    }

    onSearchKeydown(e) {
        const items = this.catalogItems || [];
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (items.length) { this.activeIdx = Math.min(this.activeIdx + 1, items.length - 1); this.highlightActive(); }
            else if (!this.searchTerm) this.openDraft();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (items.length) { this.activeIdx = Math.max(this.activeIdx - 1, 0); this.highlightActive(); }
        } else if (e.key === 'Enter') {
            e.preventDefault();
            this.handleSearchEnter();
        } else if (e.key === 'Escape') {
            const $inp = $(`#${this.opts.id}_buscarProducto`);
            if (($inp.val() || '').length) {
                e.stopPropagation(); // primer Escape limpia; el segundo (vacio) cierra el modal
                this.resetSearchState();
                this.renderCatalogo();
            }
        }
    }

    // Teclado dentro de un renglon: Enter vuelve al buscador para encadenar la
    // siguiente alta; flechas se mueven al mismo campo del renglon de arriba/abajo
    // (en vez de sumar/restar al numero) y bajar desde el ultimo abre un renglon vacio.
    onRowKeydown(e) {
        const $inp  = $(e.currentTarget);
        const idx   = Number($inp.attr('data-idx'));
        const field = $inp.attr('data-field');
        if (field === 'tax' && this.onTaxKeydown(e, idx)) return;

        if (e.key === 'Enter') {
            e.preventDefault();
            $(`#${this.opts.id}_buscarProducto`).trigger('focus');
        } else if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (idx < this.lote.length - 1) this.focusField(idx + 1, field);
            else this.openDraft();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (idx > 0) this.focusField(idx - 1, field);
            else $(`#${this.opts.id}_buscarProducto`).trigger('focus');
        }
    }

    focusField(idx, field) {
        const $inp = $(`#${this.opts.id}_listaProductos tr[data-idx="${idx}"] input[data-field="${field}"]`);
        if (!$inp.length) return;
        if ($inp[0].scrollIntoView) $inp[0].scrollIntoView({ block: 'nearest' });
        $inp.trigger('focus').trigger('select');
    }

    // -- Renglon vacio --

    openDraft() {
        if (!this.draft) {
            this.draft = { term: '' };
            this.renderLote();
        }
        const $inp = $(`#${this.opts.id}_draftInput`);
        if (!$inp.length) return;
        this.revealRow($inp.closest('tr')[0]);
        $inp.trigger('focus');
    }

    removeDraft() {
        this.draft = null;
        this.renderLote();
    }

    onDraftInput(value) {
        if (!this.draft) return;
        this.draft.term = String(value || '');
        if (!this.draft.term.trim()) { this.closeFloat(); return; }
        const exactos   = this.matchCatalogo(this.draft.term);
        const parecidos = exactos.length ? [] : this.sugerirCatalogo(this.draft.term);
        const items     = exactos.length ? exactos : parecidos;
        this.openFloat({
            kind:     'draft',
            items:    items,
            active:   0,
            $anchor:  $(`#${this.opts.id}_draftInput`),
            minWidth: 380
        }, this.renderDraftLista(items, parecidos.length > 0));
    }

    // Escape limpia lo escrito y, con el renglon ya vacio, lo quita. Arriba sin
    // lista abierta regresa al ultimo renglon capturado.
    onDraftKeydown(e) {
        const id = this.opts.id;
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            if (this.draft && this.draft.term) {
                this.draft.term = '';
                $(e.currentTarget).val('');
                this.closeFloat();
            } else {
                this.removeDraft();
                $(`#${id}_buscarProducto`).trigger('focus');
            }
            return;
        }
        if (this.onFloatKeydown(e)) return;

        if (e.key === 'Enter') {
            e.preventDefault();
            this.commitDraft(this.pickDraft());
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (this.lote.length) this.focusField(this.lote.length - 1, 'cantidad');
            else $(`#${id}_buscarProducto`).trigger('focus');
        }
    }

    // SKU exacto primero (lector de codigo), luego el resultado resaltado.
    pickDraft() {
        const q = String((this.draft && this.draft.term) || '').trim().toLowerCase();
        if (!q) return null;
        const exact = (this.opts.json || []).find(p => String(p.sku || '').toLowerCase() === q);
        if (exact) return exact;
        const f = this.float;
        return (f && f.kind === 'draft' && f.items.length) ? (f.items[f.active] || f.items[0]) : null;
    }

    commitDraft(prod) {
        if (!prod) return;
        this.draft = null;
        const idx = this.addOrIncrement(prod, 1);
        this.focusCantidad(idx);
    }

    // -- Impuesto (escribe o elige) --

    taxInput(idx) {
        return $(`#${this.opts.id}_listaProductos tr[data-idx="${idx}"] input[data-field="tax"]`);
    }

    // Con filter las opciones se reducen a las que empiezan con lo tecleado; sin
    // coincidencias la lista se cierra y queda el valor escrito a mano.
    openTaxList(idx, filter) {
        const $inp = this.taxInput(idx);
        if (!$inp.length || !this.lote[idx]) return;
        const q     = filter ? String($inp.val() || '').replace('%', '').trim() : '';
        const all   = this.opts.data.impuestos || [];
        const items = q ? all.filter(t => String(t.id).startsWith(q)) : all;
        if (!items.length) { this.closeFloat(); return; }
        const cur = items.findIndex(t => Number(t.id) === Number(this.lote[idx].tax));
        this.openFloat({
            kind:     'tax',
            idx:      idx,
            items:    items,
            active:   Math.max(0, cur),
            $anchor:  $inp.closest('.relative'),
            minWidth: 110
        }, this.renderTaxLista(items));
    }

    onTaxKeydown(e, idx) {
        const f    = this.float;
        const open = f && f.kind === 'tax' && f.idx === idx;
        if (e.key === 'ArrowDown' && e.altKey) {
            e.preventDefault();
            this.openTaxList(idx, false);
            return true;
        }
        if (!open) return false;
        if (e.key === 'Enter') {
            e.preventDefault();
            const it = f.items[f.active];
            if (it) this.selectTax(idx, it.id);
            else this.closeFloat();
            return true;
        }
        return this.onFloatKeydown(e);
    }

    selectTax(idx, value) {
        const $inp = this.taxInput(idx);
        this.closeFloat();
        if (!$inp.length) return;
        $inp.val(value);
        this.updateField($inp);
    }

    toggleTaxList(idx) {
        const f = this.float;
        if (f && f.kind === 'tax' && f.idx === idx) { this.closeFloat(); return; }
        this.taxInput(idx).trigger('focus');
        this.openTaxList(idx, false);
    }

    parseTax(value) {
        const n = parseFloat(String(value == null ? '' : value).replace('%', '').replace(',', '.'));
        return isFinite(n) && n >= 0 ? n : 0;
    }

    // -- Lista flotante --

    // Vive en el panel del modal, fuera del scroll de la tabla, para que el
    // renglon del fondo no la recorte. Nunca tapa la barra de totales: si no cabe
    // dentro de la lista, la lista se desplaza (el espacio libre del final lo
    // permite) y solo sin recorrido posible abre hacia arriba.
    openFloat(state, html) {
        this.float = state;
        $(`#${this.opts.id}_float`).html(html);
        this.placeFloat(true);
        this.highlightFloat();
        if (window.lucide) lucide.createIcons();
    }

    placeFloat(ensureRoom) {
        const f = this.float;
        if (!f || !f.$anchor || !f.$anchor.length) return;
        const $f    = $(`#${this.opts.id}_float`);
        const panel = $(`#${this.opts.id}_panel`)[0].getBoundingClientRect();
        const r     = f.$anchor[0].getBoundingClientRect();
        const width = Math.min(Math.max(r.width, f.minWidth || 0), panel.width - 16);
        const left  = Math.max(8, Math.min(r.left - panel.left, panel.width - width - 8));

        $f.css({ left: left, width: width, top: r.bottom - panel.top + 4, bottom: 'auto' }).removeClass('hidden');
        const h        = $f.outerHeight();
        const list     = $(`#${this.opts.id}_listaProductos`)[0];
        const overflow = r.bottom + 4 + h - list.getBoundingClientRect().bottom;
        if (overflow <= 0) return;

        const room = list.scrollHeight - list.clientHeight - list.scrollTop;
        if (ensureRoom && room >= overflow) {
            // El evento scroll de la lista vuelve a llamar a placeFloat ya con espacio.
            list.scrollTop += Math.ceil(overflow);
            return;
        }
        if (r.top - panel.top > panel.bottom - r.bottom) {
            $f.css({ top: 'auto', bottom: panel.bottom - r.top + 4 });
        }
    }

    closeFloat() {
        this.float = null;
        $(`#${this.opts.id}_float`).addClass('hidden').empty();
    }

    highlightFloat() {
        if (!this.float) return;
        const $items = $(`#${this.opts.id}_float .ef-cat-item`);
        $items.removeClass('ef-active');
        const $a = $items.eq(this.float.active);
        $a.addClass('ef-active');
        if ($a.length && $a[0].scrollIntoView) $a[0].scrollIntoView({ block: 'nearest' });
    }

    onFloatKeydown(e) {
        const f = this.float;
        if (!f) return false;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            if (f.items.length) {
                f.active = e.key === 'ArrowDown'
                    ? Math.min(f.active + 1, f.items.length - 1)
                    : Math.max(f.active - 1, 0);
                this.highlightFloat();
            }
            return true;
        }
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            this.closeFloat();
            return true;
        }
        return false;
    }

    removeProducto(i) {
        this.lote.splice(i, 1);
        if (!this.lote.length) this.formatoAplicado = null;
        this.renderLote();
    }

    bloquearSigno(e) {
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        if (e.key === '-' || e.key === '+' || e.key === 'e' || e.key === 'E') e.preventDefault();
    }

    // Quita el signo menos de lo pegado/arrastrado (el type=number lo acepta por pegado).
    limpiarNegativo($el) {
        const raw = String($el.val());
        if (raw.indexOf('-') !== -1) $el.val(raw.replace(/-/g, ''));
        else if (!raw && $el[0] && $el[0].validity && $el[0].validity.badInput) $el.val('');
    }

    updateField($el) {
        const idx   = Number($el.data('idx'));
        const field = $el.data('field');
        if (isNaN(idx) || !this.lote[idx] || !field) return;
        // Cantidad con 2 decimales como máximo: lo que se teclee de más se corta ahí mismo.
        if (field === 'cantidad') {
            const raw = String($el.val());
            const cut = raw.replace(/^(\d*\.\d{2})\d+$/, '$1');
            if (cut !== raw) $el.val(cut);
        }
        this.lote[idx][field] = field === 'tax' ? this.parseTax($el.val()) : $el.val();
        const p = this.lote[idx];
        // Costo c/imp y costo s/imp se recalculan entre si usando el tax:
        //  - al editar el costo c/imp se deriva la base s/imp,
        //  - al editar la base s/imp (o el tax) se deriva el costo c/imp.
        if (field === 'costo') {
            p.costoSinTax = this.baseFromCost(p.costo, p.tax);
        } else if (field === 'costoSinTax' || field === 'tax') {
            p.costo = this.costFromBase(p.costoSinTax, p.tax);
        }
        if (['cantidad', 'costo', 'costoSinTax', 'tax'].includes(field)) {
            this.refreshRow(idx, field);
            this.updateTotals();
        }
    }

    refreshRow(i, editedField) {
        const o = this.opts;
        const p = this.lote[i];
        if (!p) return;
        const cant        = Number(p.cantidad || 0);
        const costoNum    = Number(p.costo || 0);
        const baseNum     = Number(p.costoSinTax || 0);
        const subtotalFmt = (cant * costoNum).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const $row = $(`#${o.id}_listaProductos tr[data-idx="${i}"]`);
        // Solo refresca el input que el usuario NO esta editando, para no pisar
        // el cursor mientras teclea en costo c/imp o en costo s/imp.
        if (editedField !== 'costo')       $row.find('[data-field="costo"]').val(costoNum.toFixed(2));
        if (editedField !== 'costoSinTax') $row.find('[data-field="costoSinTax"]').val(baseNum.toFixed(2));
        $row.find('[data-subtotal]').text('$' + subtotalFmt);
        $row.find('[data-stock-cell]').html(this.stockCell(p));
    }

    clearLote() {
        if (!this.lote.length) return;
        this.confirmBox('Eliminar todos los productos del lote?', () => {
            this.lote  = [];
            this.draft = null;
            this.formatoAplicado = null;
            this.renderLote();
        });
    }

    // -- Comprobante --

    // Foto o PDF como dataURL. La foto se reduce a 1280 px en JPEG, igual que la
    // evidencia de Mermas; el PDF va tal cual hasta 4 MB. Lo usa también el detalle.
    static readVoucher(file) {
        return new Promise((resolve, reject) => {
            const isPdf = file.type === 'application/pdf';
            if (!isPdf && !/^image\//.test(file.type)) { reject('El comprobante debe ser una imagen o un PDF'); return; }
            if (isPdf && file.size > 4 * 1024 * 1024) { reject('El PDF pesa mas de 4 MB'); return; }

            const reader = new FileReader();
            reader.onerror = () => reject('No se pudo leer el archivo');
            reader.onload  = (ev) => {
                if (isPdf) { resolve(ev.target.result); return; }
                const img = new Image();
                img.onload = () => {
                    const max = 1280;
                    let w = img.width, h = img.height;
                    if (w > max || h > max) { const s = max / Math.max(w, h); w = Math.round(w * s); h = Math.round(h * s); }
                    const canvas = document.createElement('canvas');
                    canvas.width = w; canvas.height = h;
                    canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                    resolve(canvas.toDataURL('image/jpeg', 0.8));
                };
                img.onerror = () => reject('La imagen no se pudo abrir');
                img.src = ev.target.result;
            };
            reader.readAsDataURL(file);
        });
    }

    async attachVoucher(file) {
        try {
            this.setVoucher({ name: file.name, dataUrl: await EntradaForm.readVoucher(file) });
        } catch (msg) {
            this.notify(msg);
        }
    }

    // -- Lectura con IA --

    // Lo que se confirma en el chat de CoffeeIA entra aquí: [{prod, cantidad, costo}].
    // Un producto recién creado desde el chat se suma al catálogo del modal. Un solo
    // repintado; la cantidad respeta decimales (kilos) y el costo leído, si viene,
    // reemplaza al último costo del producto. Devuelve cuántos renglones tocó.
    addFromIA(items) {
        const catalogo = this.opts.json || (this.opts.json = []);
        let added = 0;
        (items || []).forEach((it) => {
            const prod = it.prod;
            if (!prod) return;
            if (!catalogo.some(p => String(p.id) === String(prod.id))) catalogo.push(prod);
            const qty = Number(it.cantidad) > 0 ? Number(it.cantidad) : 1;
            let row = this.lote.find(x => String(x.id) === String(prod.id));
            if (row) {
                row.cantidad = this.fmtQty(Number(row.cantidad || 0) + qty);
            } else {
                row = Object.assign({}, prod, this.seedTax(prod), { cantidad: this.fmtQty(qty) });
                this.lote.push(row);
            }
            if (it.costo != null && it.costo !== '') {
                row.costo       = Number(it.costo);
                row.costoSinTax = this.baseFromCost(row.costo, row.tax);
            }
            added++;
        });

        this.draft = null;
        this.renderLote();
        return added;
    }

    setVoucher(voucher) {
        const id = this.opts.id;
        this.voucher = voucher;
        $(`#${id}_voucherInput`).val('');
        $(`#${id}_voucherLbl`).text(voucher ? voucher.name : this.opts.labels.comprobante);
        $(`#${id}_btnVoucher`).toggleClass('!text-green-700 !border-green-300 !bg-green-50', !!voucher);
        $(`#${id}_voucherClear`).toggleClass('hidden', !voucher);
    }

    closeModal() {
        this.wrap.addClass('hidden');
        this.lote  = [];
        this.draft = null;
        this.formatoAplicado = null;
        this.setVoucher(null);
        // El folio de factura es de esa entrada: no se queda para la siguiente captura.
        $(`#${this.opts.id}_inpFactura`).val('');
        if (this.editing) this.setMode(null);
        this.renderLote();
        this.opts.onClose();
    }

    // Escape con productos capturados pide confirmacion: un doble Escape (limpiar
    // busqueda + cerrar) ya no tira el lote completo.
    requestClose() {
        if (!this.lote.length) { this.closeModal(); return; }
        this.confirmBox(this.opts.labels.confirmClose, () => this.discard(), {
            okLabel: this.opts.labels.confirmCloseOk
        });
    }

    // Alertas y modales hijos (proveedor, formato) atienden su propio Escape.
    hasOverlay() {
        const id = this.opts.id;
        return $(`#${id}_supModal, #${id}_prodModal, #${id}_saveFormatoModal`).length > 0 || $('[data-ab-backdrop]').length > 0;
    }

    doRegistrar() {
        if (!this.lote.length) { this.notify('Agrega al menos un producto al lote'); return; }
        const o = this.opts;
        const warehouseId = $(`#${o.id}_selAlmacen`).val();
        if (!warehouseId) { this.notify(o.labels.sinAlmacenesMsg); return; }

        // El max del calendario no frena una fecha tecleada a mano en todos los navegadores.
        const fecha = $(`#${o.id}_inpFecha`).val();
        if (!fecha || fecha > this.hoy()) {
            this.notify(fecha ? o.labels.fechaFutura : o.labels.fechaReq);
            return;
        }

        const origenId   = $(`#${o.id}_selOrigen`).val();
        const supplierId = $(`#${o.id}_selProveedor`).val() || '';
        if (this.requiresSupplier(origenId) && !supplierId) {
            this.notify(o.labels.provReq);
            this.syncProveedorVisibility();
            $(`#${o.id}_selProveedor`).focus();
            return;
        }

        const payload = {
            id:          this.editing ? this.editing.id : null,
            origen:      origenId,
            sucursal:    $(`#${o.id}_selSucursal option:selected`).text(),
            sucursalId:  $(`#${o.id}_selSucursal`).val(),
            almacen:     $(`#${o.id}_selAlmacen option:selected`).text(),
            warehouseId: warehouseId,
            warehouseAreaId: $(`#${o.id}_selDestino`).val() || '',
            proveedor:   $(`#${o.id}_selProveedor option:selected`).text(),
            supplierId:  supplierId,
            fecha:       fecha,
            nota:        $(`#${o.id}_inpNota`).val(),
            factura:     ($(`#${o.id}_inpFactura`).val() || '').trim(),
            voucher:     this.voucher ? this.voucher.dataUrl : null,
            productos:  this.lote.map(p => ({
                id:     p.id,
                nombre: p.nombre, sku: p.sku, icon: p.icon, bg: p.bg, color: p.color,
                cant:           Number(p.cantidad || 0),
                priceWithoutTax: Number(p.costoSinTax || 0),
                tax:            Number(p.tax || 0),
                costo:          Number(p.costo || 0),
                stockPrev:      Number(p.stock || 0)
            })),
            totalUds:   this.lote.reduce((s, p) => s + Number(p.cantidad || 0), 0),
            totalCosto: this.lote.reduce((s, p) => s + Number(p.cantidad || 0) * Number(p.costo || 0), 0)
        };
        this.confirmRegistrar(payload);
    }

    // Confirma antes de crear la entrada; el modal permanece abierto si el
    // usuario cancela. Usa el alertBox propio de CoffeeSoft (via Templates) y
    // cae a confirm nativo si la referencia no esta disponible.
    confirmRegistrar(payload) {
        const o         = this.opts;
        const editing   = !!this.editing;
        const dia       = this.formatoDelDia();
        const chkId     = `${o.id}_chkFormatoDia`;
        const productos = this.lote.map(p => Object.assign({}, p));

        const proceed = () => {
            const guardarDia = !!dia && $(`#${chkId}`).is(':checked');
            (editing ? o.onUpdate : o.onAdd)(payload);
            this.closeModal();
            if (guardarDia) this.storeFormato(dia, 'user', productos, true);
        };

        this.confirmBox(editing ? o.labels.confirmEdit : o.labels.confirmAdd, proceed, {
            type:       'confirm',
            okLabel:    editing ? o.labels.confirmEditOk : o.labels.confirmAddOk,
            okIcon:     'check',
            focusOk:    true,
            // Casilla simple, sin recuadro de color: con tinte se leía como una alerta.
            detailHtml: dia ? `
                <label class="mt-3 pt-3 border-t border-gray-200 flex items-center justify-center gap-2 text-[12px] text-gray-600 cursor-pointer select-none">
                    <input id="${chkId}" type="checkbox" class="w-3.5 h-3.5 accent-blue-600">
                    ${this.esc(o.labels.guardarDia)} «${this.esc(dia)}»
                </label>` : ''
        });
    }

    // Notificacion de validacion usando el alertBox propio de CoffeeSoft;
    // cae a alert nativo si la referencia a Templates no esta disponible.
    notify(title, type = 'warning') {
        if (this.tpl && typeof this.tpl.alertBox === 'function') {
            this.tpl.alertBox({ type, title });
            this.focusAlert('[data-ab-ok]');
        } else {
            alert(title);
        }
    }

    // Confirmacion usando el alertBox propio; ejecuta onOk solo al aceptar.
    // Cae a confirm nativo si no hay referencia a Templates. focusOk deja Enter
    // sobre Aceptar; sin el, Enter cae en Cancelar (confirmaciones destructivas).
    confirmBox(title, onOk, opts = {}) {
        if (this.tpl && typeof this.tpl.alertBox === 'function') {
            const { focusOk, ...alertOpts } = opts;
            this.tpl.alertBox(Object.assign({
                type:        'cancel',
                title:       title,
                cancelLabel: this.opts.labels.cancelar,
                onOk:        onOk
            }, alertOpts));
            this.focusAlert(focusOk ? '[data-ab-ok]' : '[data-ab-cancel]');
        } else if (confirm(title)) {
            onOk();
        }
    }

    // Saca el foco del boton que abrio la alerta: sin esto, Enter volvia a pulsar
    // Registrar y apilaba otra confirmacion encima.
    focusAlert(selector) {
        setTimeout(() => $(selector).last().trigger('focus'), 60);
    }

    // -- Formatos --

    // Fuente de verdad de los formatos: si el orquestador inyecta onLoadFormatos
    // (entradas.js -> BD) se usa esa; si no, cae a localStorage (modo UI-first/SAMPLE).
    async refreshFormatos() {
        if (typeof this.opts.onLoadFormatos === 'function') {
            try {
                const list = await this.opts.onLoadFormatos();
                this.formatos = Array.isArray(list) ? list : [];
            } catch (e) {
                this.formatos = [];
            }
        } else {
            this.formatos = this.loadLocalFormatos();
        }
        this.renderFormatosBadge();
        if (!$(`#${this.opts.id}_formatosDropdown`).hasClass('hidden')) this.renderFormatosLista();
        return this.formatos;
    }

    loadLocalFormatos() {
        // Guarda contra localStorage corrupto: refreshFormatos corre en el constructor,
        // un JSON invalido sin captura romperia la apertura del modal entero.
        try {
            const parsed = JSON.parse(localStorage.getItem(this.FORMATOS_KEY) || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            return [];
        }
    }

    persistLocalFormatos(arr) {
        localStorage.setItem(this.FORMATOS_KEY, JSON.stringify(arr));
    }

    saveFormato() {
        if (!this.lote.length) { this.notify(this.opts.labels.emptyLote); return; }

        const o       = this.opts;
        const modalId = `${o.id}_saveFormatoModal`;

        const scopes = [
            { value: 'user',       label: 'Solo yo',         icon: 'user',       iconClass: 'text-gray-400'  },
            { value: 'subsidiary', label: 'Mi sucursal',     icon: 'store',      iconClass: 'text-sky-500'   },
            { value: 'company',    label: 'Toda la empresa', icon: 'building-2', iconClass: 'text-blue-600'  }
        ];
        const scopeRadios = scopes.map((s, i) => `
            <label class="flex items-center gap-2.5 px-3 py-2 rounded-lg cursor-pointer border transition-all
                          ${i === 0 ? 'border-blue-300 bg-blue-50' : 'border-gray-200 bg-white hover:border-gray-300 hover:bg-gray-50'}
                          scope-radio-label" data-value="${s.value}">
                <input type="radio" name="${modalId}_scope" value="${s.value}" class="sr-only"
                       ${i === 0 ? 'checked' : ''}>
                <i data-lucide="${s.icon}" class="w-3.5 h-3.5 flex-shrink-0 ${s.iconClass}"></i>
                <span class="text-xs font-medium text-gray-700">${this.esc(s.label)}</span>
            </label>`).join('');

        const html = `
            <div id="${modalId}" class="inv-modal fixed inset-0 z-[120] flex items-center justify-center p-4">
                <div class="absolute inset-0 bg-black/50 backdrop-blur-sm" data-sf-backdrop></div>
                <div class="relative w-full max-w-xs bg-white border border-gray-200 rounded-xl shadow-2xl shadow-black/30 overflow-hidden">
                    <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 bg-gray-50">
                        <p class="text-xs font-bold text-gray-800 flex items-center gap-1.5">
                            <i data-lucide="bookmark-plus" class="w-3.5 h-3.5 text-blue-600"></i>
                            ${this.esc(o.labels.modalTit)}
                        </p>
                        <button id="${modalId}_close" class="text-gray-400 hover:text-gray-700 transition-colors">
                            <i data-lucide="x" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                    <div class="px-4 pt-4 pb-3 flex flex-col gap-3">
                        <div class="flex flex-col gap-1">
                            <label class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">
                                ${this.esc(o.labels.nombreLbl)}
                            </label>
                            <input id="${modalId}_name" type="text" maxlength="80" autocomplete="off"
                                class="w-full bg-white border border-gray-300 rounded-lg px-3 py-2
                                       text-xs text-gray-800 placeholder-gray-400 outline-none
                                       focus:border-blue-500 focus:ring-1 focus:ring-blue-500/30 transition-all"
                                placeholder="${this.esc(o.labels.nombreLbl)}...">
                        </div>
                        <div class="flex flex-col gap-1.5">
                            <label class="text-[10px] font-semibold uppercase tracking-wider text-gray-500">
                                ${this.esc(o.labels.scopeLbl)}
                            </label>
                            <div class="flex flex-col gap-1.5">
                                ${scopeRadios}
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center justify-end gap-2 px-4 py-3 border-t border-gray-200 bg-gray-50">
                        <button id="${modalId}_cancel"
                            class="px-3 py-1.5 rounded-lg text-xs font-medium text-gray-600
                                   border border-gray-300 hover:border-gray-400 hover:text-gray-800 transition-all">
                            ${this.esc(o.labels.cancelar)}
                        </button>
                        <button id="${modalId}_confirm"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold text-white
                                   bg-blue-600 hover:bg-blue-500 border border-blue-600
                                   flex items-center gap-1.5 transition-all">
                            <i data-lucide="bookmark-check" class="w-3 h-3"></i>
                            ${this.esc(o.labels.btnGuardar)}
                        </button>
                    </div>
                </div>
            </div>`;

        $('body').append(html);
        if (window.lucide) lucide.createIcons();
        $(`#${modalId}_name`).focus();

        const closeSaveModal = () => $(`#${modalId}`).remove();

        $(`#${modalId}`).on('click', '[data-sf-backdrop]', closeSaveModal);
        $(`#${modalId}_close`).on('click', closeSaveModal);
        $(`#${modalId}_cancel`).on('click', closeSaveModal);

        $(`#${modalId}`).on('change', `input[name="${modalId}_scope"]`, function () {
            $(`#${modalId} .scope-radio-label`).removeClass('border-blue-300 bg-blue-50')
                .addClass('border-gray-200 bg-white');
            $(this).closest('.scope-radio-label').removeClass('border-gray-200 bg-white')
                .addClass('border-blue-300 bg-blue-50');
        });

        $(`#${modalId}_confirm`).on('click', async () => {
            const name = $(`#${modalId}_name`).val().trim();
            if (!name) { $(`#${modalId}_name`).focus(); return; }
            const scope     = $(`input[name="${modalId}_scope"]:checked`).val() || 'user';
            const productos = this.lote.map(p => Object.assign({}, p));

            await this.storeFormato(name, scope, productos);
            this.formatoAplicado = true;
            closeSaveModal();
        });

        $(`#${modalId}_name`).on('keydown', (e) => {
            if (e.key === 'Enter')  $(`#${modalId}_confirm`).trigger('click');
            if (e.key === 'Escape') { e.stopPropagation(); closeSaveModal(); }
        });
    }

    // silent: guardado ofrecido al registrar; el aviso de la entrada ya cubre el exito.
    async storeFormato(name, scope, productos, silent = false) {
        if (typeof this.opts.onSaveFormato === 'function') {
            await this.opts.onSaveFormato({ name: name, scope: scope, productos: productos, silent: silent });
        } else {
            const formatos = this.loadLocalFormatos();
            formatos.unshift({ id: Date.now(), name: name, scope: scope, productos: productos, createdAt: new Date().toISOString() });
            this.persistLocalFormatos(formatos);
        }
        await this.refreshFormatos();
    }

    // Nombre del dia de la fecha de la entrada ("Lunes"), si aun no existe un
    // formato con ese nombre y el lote no salio de un formato; si no, null.
    formatoDelDia() {
        if (this.editing || this.formatoAplicado || !this.lote.length) return null;
        const fecha = String($(`#${this.opts.id}_inpFecha`).val() || '').split('-').map(Number);
        if (fecha.length !== 3 || !fecha[0]) return null;

        const dia  = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'][new Date(fecha[0], fecha[1] - 1, fecha[2]).getDay()];
        const norm = (s) => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').trim().toLowerCase();
        return (this.formatos || []).some(f => norm(f.name) === norm(dia)) ? null : dia;
    }

    applyFormato(id) {
        const f = (this.formatos || []).find(x => String(x.id) === String(id));
        if (!f) return;
        // Rearma el lote por el mismo camino que agregar desde el buscador: seedTax
        // deriva costo (c/imp), base s/imp e impuesto desde price_without_tax + tax
        // del catalogo vigente, de modo que el formato refleja el precio/impuesto
        // actual del producto en lugar de uno congelado al guardarlo.
        this.lote = (f.productos || []).map(p =>
            Object.assign({}, p, this.seedTax(p), { cantidad: Number(p.cantidad || 0), stock: this.stockOf(p.id) })
        );
        this.formatoAplicado = f.id;
        $(`#${this.opts.id}_formatosDropdown`).addClass('hidden');
        this.renderLote();
    }

    deleteFormato(id) {
        this.confirmBox(this.opts.labels.confirmDel, async () => {
            if (typeof this.opts.onDeleteFormato === 'function') {
                await this.opts.onDeleteFormato(id);
            } else {
                this.persistLocalFormatos(this.loadLocalFormatos().filter(x => String(x.id) !== String(id)));
            }
            await this.refreshFormatos();
        });
    }

    renderFormatosBadge() {
        const count = (this.formatos || []).length;
        const $b = $(`#${this.opts.id}_cntFormatos`);
        if (count > 0) $b.text(count).removeClass('hidden');
        else           $b.addClass('hidden');
    }

    renderFormatosLista() {
        const o        = this.opts;
        const $lista   = $(`#${o.id}_formatosLista`);
        const formatos = this.formatos || [];
        if (!formatos.length) {
            $lista.html(`
                <div class="flex flex-col items-center justify-center py-6 px-3 text-center">
                    <div class="w-10 h-10 rounded-lg bg-gray-100 border border-gray-200 flex items-center justify-center mb-2">
                        <i data-lucide="inbox" class="w-5 h-5 text-gray-400"></i>
                    </div>
                    <p class="text-[11px] text-gray-500">${this.esc(o.labels.sinFormatos)}</p>
                </div>`);
        } else {
            const scopeMap = {
                user:       { icon: 'user',       cls: 'text-gray-400' },
                subsidiary: { icon: 'store',      cls: 'text-sky-500'  },
                company:    { icon: 'building-2', cls: 'text-blue-600' }
            };
            $lista.html(formatos.map(f => {
                const uds = (f.productos || []).reduce((s, p) => s + Number(p.cantidad || 0), 0);
                const tot = (f.productos || []).reduce((s, p) => s + Number(p.cantidad || 0) * Number(p.costo || 0), 0);
                const sc  = scopeMap[f.scope || 'user'] || scopeMap.user;
                return `
                    <div class="group flex items-center gap-2 px-3 py-2 border-b border-gray-100 last:border-b-0 hover:bg-blue-50/60 transition-all cursor-pointer" data-apply-id="${f.id}">
                        <div class="w-7 h-7 rounded-md bg-blue-50 border border-blue-200 flex items-center justify-center flex-shrink-0">
                            <i data-lucide="bookmark" class="w-3.5 h-3.5 text-blue-600"></i>
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-1.5">
                                <p class="text-xs font-semibold text-gray-800 truncate">${this.esc(f.name)}</p>
                                <i data-lucide="${sc.icon}" class="w-3 h-3 flex-shrink-0 ${sc.cls}"></i>
                            </div>
                            <p class="text-[10px] text-gray-500">${f.productos.length} prod. . ${this.fmtQty(uds)} uds${this.soloPrecio ? '' : ` . ${this.fmtMoneyShort(tot)}`}</p>
                        </div>
                        <button class="w-6 h-6 rounded-md flex items-center justify-center text-gray-400 hover:text-red-500 hover:bg-red-50 flex-shrink-0 transition-colors" data-delete-id="${f.id}" title="${this.esc(o.labels.confirmDel)}">
                            <i data-lucide="trash-2" class="w-3 h-3"></i>
                        </button>
                    </div>`;
            }).join(''));
        }
        if (window.lucide) lucide.createIcons();
    }

    refreshAlmacenes(branchId) {
        $(`#${this.opts.id}_selAlmacen`).html(this.almacenOptions(branchId));
    }

    // Una sucursal sin almacenes activos lo dice en el select en vez de dejarlo en blanco.
    almacenOptions(branchId, selected) {
        const items = (this.opts.data.almacenes || []).filter(a =>
            !branchId || String(a.branch_id) === String(branchId)
        );
        if (!items.length) return `<option value="">${this.esc(this.opts.labels.sinAlmacenes)}</option>`;
        return items.map(it => this.optionTag(it, selected)).join('');
    }

    // El Destino es un área DEL almacén elegido. Un área sin almacén (anterior a esa
    // regla) se ofrece en todos para no perderla.
    destinoOptions(warehouseId) {
        const items = (this.opts.data.areas || []).filter(a =>
            !a.warehouse_id || String(a.warehouse_id) === String(warehouseId)
        );
        return `<option value="">${this.esc(this.opts.labels.destinoPh)}</option>`
            + items.map(it => this.optionTag(it)).join('');
    }

    refreshDestinos(warehouseId) {
        $(`#${this.opts.id}_selDestino`).html(this.destinoOptions(warehouseId));
    }

    // Pide al host el stock del almacen seleccionado y lo refleja en el catalogo
    // y en el lote: el stock vive por almacen+producto, asi que cambia con el almacen.
    reloadStock(warehouseId) {
        if (typeof this.opts.onWarehouseChange !== 'function') return;
        this.opts.onWarehouseChange(warehouseId, (stockMap) => this.applyStock(stockMap));
    }

    applyStock(stockMap) {
        this.stockMap = stockMap || {};
        (this.opts.json || []).forEach(p => { p.stock = this.stockOf(p.id); });
        this.lote.forEach(p => { p.stock = this.stockOf(p.id); });
        this.renderLote();
    }

    stockOf(id) {
        return Number((this.stockMap || {})[String(id)] || 0);
    }

    toggleFormatosDropdown() {
        const $dd = $(`#${this.opts.id}_formatosDropdown`);
        if ($dd.hasClass('hidden')) {
            this.renderFormatosLista();   // pinta lo que haya en cache de inmediato
            $dd.removeClass('hidden');
            this.refreshFormatos();       // y recarga desde la fuente (BD) en segundo plano
        } else {
            $dd.addClass('hidden');
        }
    }

    // -- Eventos --

    bindEvents() {
        const wrap = this.wrap;
        const id   = this.opts.id;

        wrap.on('click', '[data-modal-close]',        () => this.discard());
        wrap.on('change', `#${id}_selOrigen`,         () => this.syncProveedorVisibility());
        wrap.on('change input', `#${id}_configGrid select, #${id}_configGrid input, #${id}_inpNota`, () => this.saveBorrador());
        wrap.on('click', `#${id}_btnNuevoProveedor`,  () => this.openNuevoProveedor());
        wrap.on('click', '[data-create-product]',     (e) => this.openNuevoProducto($(e.currentTarget).attr('data-create-product')));
        wrap.on('click', '[data-edit-product]',       (e) => { e.stopPropagation(); this.openNuevoProducto('', $(e.currentTarget).attr('data-edit-product')); });
        wrap.on('change', `#${id}_selSucursal`, (e) => {
            this.refreshAlmacenes(e.target.value);
            this.syncFechaMin();
            this.refreshDestinos($(`#${id}_selAlmacen`).val());
            this.reloadStock($(`#${id}_selAlmacen`).val());
        });
        wrap.on('change', `#${id}_selAlmacen`, (e) => {
            this.syncFechaMin();
            this.refreshDestinos(e.target.value);
            this.reloadStock(e.target.value);
        });
        wrap.on('input', `#${id}_buscarProducto`,     (e) => this.doSearch(e.target.value));
        wrap.on('keydown', `#${id}_buscarProducto`,   (e) => this.onSearchKeydown(e));
        wrap.on('keydown', `#${id}_listaProductos input[data-field]`, (e) => this.onRowKeydown(e));
        wrap.on('click', '[data-add-id]', (e) => {
            const pid = $(e.currentTarget).attr('data-add-id');
            if ($(e.currentTarget).closest(`#${id}_float`).length) {
                this.commitDraft((this.opts.json || []).find(p => String(p.id) === String(pid)));
            } else {
                this.addProducto(pid);
            }
        });
        wrap.on('click', '[data-remove]',             (e) => this.removeProducto(Number($(e.currentTarget).attr('data-remove'))));
        // -- Sin negativos: el signo "-" ni se teclea ni se pega en los numericos --
        wrap.on('keydown', 'input[type="number"]',    (e) => this.bloquearSigno(e));
        wrap.on('input',   'input[type="number"], input[data-field="tax"]', (e) => this.limpiarNegativo($(e.currentTarget)));
        wrap.on('keydown', 'input[data-field="tax"]', (e) => { if (e.key === '-' && !e.ctrlKey) e.preventDefault(); });
        wrap.on('input', 'input[data-field]',         (e) => this.updateField($(e.currentTarget)));

        wrap.on('input',   `#${id}_draftInput`,       (e) => this.onDraftInput(e.target.value));
        wrap.on('keydown', `#${id}_draftInput`,       (e) => this.onDraftKeydown(e));
        wrap.on('click',   '[data-draft-remove]',     () => this.removeDraft());

        wrap.on('input', 'input[data-field="tax"]',   (e) => this.openTaxList(Number($(e.currentTarget).attr('data-idx')), true));
        wrap.on('click', 'input[data-field="tax"]',   (e) => this.openTaxList(Number($(e.currentTarget).attr('data-idx')), false));
        wrap.on('click', '[data-tax-toggle]',         (e) => this.toggleTaxList(Number($(e.currentTarget).attr('data-tax-toggle'))));
        wrap.on('click', '[data-tax-val]', (e) => {
            if (this.float && this.float.kind === 'tax') this.selectTax(this.float.idx, $(e.currentTarget).attr('data-tax-val'));
        });

        // La lista flotante no roba el foco al input: asi un click en una opcion
        // no dispara el focusout que la cierra.
        wrap.on('mousedown', `#${id}_float, [data-tax-toggle]`, (e) => e.preventDefault());
        wrap.on('focusout', `#${id}_draftInput, input[data-field="tax"]`, () => this.closeFloat());
        $(`#${id}_listaProductos`).on('scroll', () => this.placeFloat());
        wrap.on('click', `#${id}_btnVoucher`,         () => $(`#${id}_voucherInput`).trigger('click'));
        wrap.on('click', `#${id}_voucherClear`,       () => this.setVoucher(null));
        wrap.on('change', `#${id}_voucherInput`, (e) => {
            const file = e.target.files && e.target.files[0];
            if (file) this.attachVoucher(file);
        });

        // Un archivo soltado en cualquier parte del modal es el comprobante. Solo
        // reacciona a archivos: arrastrar texto dentro del modal no pinta la capa.
        const $drop    = $(`#${id}_drop`);
        const hasFiles = (e) => Array.from((e.originalEvent.dataTransfer || {}).types || []).includes('Files');
        wrap.on('dragenter', (e) => {
            if (!hasFiles(e)) return;
            e.preventDefault();
            this.dragDepth++;
            $drop.removeClass('hidden').addClass('flex');
        });
        wrap.on('dragover', (e) => e.preventDefault());
        wrap.on('dragleave', (e) => {
            if (!hasFiles(e)) return;
            this.dragDepth = Math.max(0, this.dragDepth - 1);
            if (!this.dragDepth) $drop.removeClass('flex').addClass('hidden');
        });
        wrap.on('drop', (e) => {
            e.preventDefault();
            this.dragDepth = 0;
            $drop.removeClass('flex').addClass('hidden');
            const files = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files;
            if (files && files[0]) this.attachVoucher(files[0]);
        });
        wrap.on('click', `#${id}_btnIA`,              () => this.opts.onOpenIA());
        wrap.on('click', `#${id}_btnLimpiarLote`,     () => this.clearLote());
        wrap.on('click', `#${id}_btnRegistrar`,       () => this.doRegistrar());
        wrap.on('click', `#${id}_btnSaveFormato`,     () => this.saveFormato());
        wrap.on('click', `#${id}_btnLoadFormato`,     (e) => { e.stopPropagation(); this.toggleFormatosDropdown(); });
        wrap.on('click', `#${id}_btnCloseFormatos`,   () => $(`#${id}_formatosDropdown`).addClass('hidden'));
        wrap.on('click', '[data-apply-id]', (e) => {
            if ($(e.target).closest('[data-delete-id]').length) return;
            this.applyFormato(Number($(e.currentTarget).attr('data-apply-id')));
        });
        wrap.on('click', '[data-delete-id]', (e) => {
            e.stopPropagation();
            this.deleteFormato(Number($(e.currentTarget).attr('data-delete-id')));
        });

        wrap.on('click', (e) => {
            const $dd = $(`#${id}_formatosDropdown`);
            if (!$dd.hasClass('hidden') && !$(e.target).closest(`#${id}_formatosDropdown, #${id}_btnLoadFormato`).length) {
                $dd.addClass('hidden');
            }
        });

        // Click fuera de la barra de busqueda cierra el dropdown de resultados.
        wrap.on('click', (e) => {
            if (this.searchTerm && !$(e.target).closest(`#${id}_searchBar`).length) {
                this.resetSearchState();
                this.renderCatalogo();
            }
        });

        // Escape en cascada: lista flotante -> formatos -> cerrar (con confirmacion
        // si hay productos). Buscador, renglon vacio e impuesto lo atienden antes.
        $(document).off('keydown.entradaForm').on('keydown.entradaForm', (e) => {
            if (e.key !== 'Escape' || this.wrap.hasClass('hidden') || this.hasOverlay()) return;
            if (this.float) { this.closeFloat(); return; }
            const $dd = $(`#${id}_formatosDropdown`);
            if ($dd.length && !$dd.hasClass('hidden')) { $dd.addClass('hidden'); return; }
            this.requestClose();
        });
    }

    // -- API publica --

    // El modal se arma una vez: el tope de la fecha se renueva al abrir (pudo pasar la medianoche).
    open() {
        $(`#${this.opts.id}_inpFecha`).attr('max', this.hoy());
        this.syncFechaMin();
        this.wrap.removeClass('hidden');
        this.refreshFormatos();
        this.syncProveedorVisibility();
        if (window.lucide) lucide.createIcons();
        this.refreshDestinos($(`#${this.opts.id}_selAlmacen`).val());
        this.reloadStock($(`#${this.opts.id}_selAlmacen`).val());
        setTimeout(() => $(`#${this.opts.id}_buscarProducto`).trigger('focus'), 50);
    }

    close() {
        this.closeModal();
    }

    // Abre una entrada ya registrada con sus datos y renglones. Al guardar llama
    // onUpdate (en vez de onAdd) con el mismo payload mas el id de la entrada.
    openEdit(entrada) {
        const id = this.opts.id;
        this.setMode(entrada);

        $(`#${id}_selOrigen`).val(String(entrada.origen || ''));
        this.syncProveedorVisibility();
        $(`#${id}_selSucursal`).val(String(entrada.branch_id || ''));
        this.refreshAlmacenes(entrada.branch_id);
        $(`#${id}_selAlmacen`).val(String(entrada.warehouse_id || ''));
        this.refreshDestinos(entrada.warehouse_id);
        $(`#${id}_selDestino`).val(entrada.warehouse_area_id ? String(entrada.warehouse_area_id) : '');
        $(`#${id}_selProveedor`).val(entrada.supplier_id ? String(entrada.supplier_id) : '');
        $(`#${id}_inpFecha`).val(entrada.fecha || '').attr('max', this.hoy());
        $(`#${id}_inpNota`).val(entrada.nota || '');
        $(`#${id}_inpFactura`).val(entrada.factura || '');
        this.syncFechaMin();

        this.lote  = (entrada.productos || []).map(p => Object.assign({}, p));
        this.draft = null;
        this.resetSearchState();

        this.wrap.removeClass('hidden');
        this.renderLote();
        this.reloadStock(entrada.warehouse_id);
    }

    // Alta (entrada = null) o edicion: titulo y boton de guardar. Al salir de una
    // edicion se limpian los campos que setData no toca.
    setMode(entrada) {
        const o  = this.opts;
        const id = o.id;
        this.editing = entrada ? { id: entrada.id, folio: entrada.folio } : null;

        $(`#${id}_title`).text(entrada ? `${o.labels.titleEdit} ${entrada.folio || ''}`.trim() : o.labels.title);
        $(`#${id}_btnRegistrar span`).text(entrada ? o.labels.guardarEdit : o.labels.registrar);

        if (!entrada) {
            $(`#${id}_selDestino`).val('');
            $(`#${id}_selProveedor`).val('');
            $(`#${id}_inpNota`).val('');
            $(`#${id}_inpFecha`).removeAttr('min');
        }
    }

    // Al dar de alta o editar, la fecha no baja del último ajuste del almacén elegido
    // (data.ajustes: { warehouse_id: 'AAAA-MM-DD' }, lo manda el servidor). El ctrl lo
    // vuelve a revisar.
    syncFechaMin() {
        const id    = this.opts.id;
        const $date = $(`#${id}_inpFecha`);
        const min   = String(((this.opts.data.ajustes || {})[$(`#${id}_selAlmacen`).val()]) || '').slice(0, 10);
        if (min) $date.attr('min', min); else $date.removeAttr('min');
        if (min && $date.val() && $date.val() < min) $date.val(min);
    }

    // `origen` (Tipo de entrada) y `warehouse_id` (Origen) los manda el formulario
    // previo de "Agregar Entrada".
    setData(newData) {
        Object.assign(this.opts.data, newData || {});
        const id = this.opts.id;
        if (newData && 'fecha' in newData)           $(`#${id}_inpFecha`).val(newData.fecha);
        if (newData && 'origen' in newData) {
            $(`#${id}_selOrigen`).val(String(newData.origen));
            this.syncProveedorVisibility();
        }
        if (newData && 'branch_id' in newData) {
            $(`#${id}_selSucursal`).val(newData.branch_id);
            this.refreshAlmacenes(newData.branch_id);
        }
        if (newData && 'warehouse_id' in newData) {
            $(`#${id}_selAlmacen`).val(String(newData.warehouse_id));
            this.refreshDestinos(newData.warehouse_id);
        }
        if (newData && 'supplier_id' in newData)     $(`#${id}_selProveedor`).val(newData.supplier_id ? String(newData.supplier_id) : '');
        if (newData && 'nota' in newData)            $(`#${id}_inpNota`).val(newData.nota);
    }

    // -- Helpers --

    esc(s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, c => ({
            '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
        }[c]));
    }

    // Hoy en la hora del navegador (AAAA-MM-DD): la fecha de la entrada no pasa de aquí.
    hoy() {
        const d = new Date();
        return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    }

    prodThumb(p, boxCls, iconCls) {
        const box  = boxCls  || 'w-8 h-8';
        const ico  = iconCls || 'w-4 h-4';
        const src  = inventoryFileUrl(p.image);
        const img  = src
            ? `<img src="${this.esc(src)}" alt="" class="absolute inset-0 w-full h-full object-cover" onerror="this.style.display='none'">`
            : '';
        return `
            <div class="relative ${box} rounded-lg ${this.esc(p.bg)} flex items-center justify-center flex-shrink-0 ring-1 ring-black/5 overflow-hidden">
                <i data-lucide="${this.esc(p.icon)}" class="${ico} ${this.esc(p.color)}"></i>
                ${img}
            </div>`;
    }

    fmtMoney(n) {
        return '$' + Number(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    fmtMoneyShort(n) {
        return '$' + Number(n).toLocaleString('en-US');
    }

    // Unidades con 2 decimales como máximo y sin ceros de relleno (3, 2.5, 1.25).
    fmtQty(n) {
        return Number(Number(n || 0).toFixed(2));
    }

    optionTag(item, sel) {
        return `<option value="${this.esc(item.id || item.valor)}"${sel === (item.id || item.valor) ? ' selected' : ''}>${this.esc(item.valor)}</option>`;
    }

    // Con icon, un cuadro con el tinte del acento a la izquierda, igual que en
    // la captura de Salidas (salida-form).
    selectWrap(selectHtml, icon, iconId) {
        const badge = icon
            ? `<span ${iconId ? `id="${this.esc(iconId)}" ` : ''}class="pointer-events-none absolute left-1.5 top-1/2 -translate-y-1/2 w-7 h-7 rounded-md bg-blue-50 text-blue-600 flex items-center justify-center">
                    <i data-lucide="${this.esc(icon)}" class="w-4 h-4"></i>
               </span>`
            : '';
        return `
            <div class="relative">
                ${badge}
                ${selectHtml}
                <span class="pointer-events-none absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 flex items-center">
                    <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
                </span>
            </div>`;
    }
}


Templates.prototype.entradaForm = function (options) {
    const form = new EntradaForm(options);
    // Referencia al Templates para reutilizar componentes propios (alertBox).
    form.tpl = this;
    return form;
};
