// -- Pestaña Productos --
// Las globales (products, dataInit) y los ayudantes (notify, afterSave, saveFrom, esc) viven en catalogo.js.
// Inventario (propuesta B, 28/11/2026): la ficha trae toda su sección (unidad,
// vida útil, área, mínimo, máximo y lotes). La tabla solo dice si lo lleva:
// se marca en la ficha o en Inventarios › Catálogo de insumos.
// Pertenece a (08/12/2026): «Todas las sucursales» (de la empresa: todas lo
// editan y lo dan de baja) o «Solo <sucursal>». Ver ctrl-productos.php.

class Products extends Templates {

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'Products';
        this.tab = 'products';
        this.categories = [];
        this.origins = [];
        this.branchName = '';
    }

    // La página completa se recarga al cambiar de sucursal (App.onBranchChange).
    onBranchChange() {}

    async render() {
        if ($('#filterBarProducts').length) return;

        this.layout();
        await this.loadFilter();
        this.filterBar();
        this.ls();
    }

    // App la llama al volver a la pestaña: en Categorías o Paquetes pudieron cambiar cosas.
    async reopen() {
        // render() sigue esperando las opciones: él termina de pintar.
        if (!$('#prod_active').length) return;

        const category  = $('#prod_category_id').val();
        const active    = $('#prod_active').val();
        const origin    = $('#prod_origin').val();

        await this.loadFilter();
        this.filterBar();
        this.restoreFilter('prod_category_id', category);
        this.restoreFilter('prod_active', active);
        this.restoreFilter('prod_origin', origin);
        this.ls();
    }

    layout() {
        $('#container-products').html(`
            <div id="filterBarProducts" class="mb-[8px]"></div>
            <div id="containerProducts"></div>
        `);

        // Clic en la foto de la tabla: la vista previa en grande. El cuadro vacío no abre nada.
        $('#container-products')
            .off('click.preview')
            .on('click.preview', '#containerProducts img.cp-foto', (e) => this.preview(e.currentTarget));
    }

    // -- Vista previa de la foto --

    // Nombre y SKU salen de la misma celda (photoPreview, foto-producto.js).
    preview(img) {
        photoPreview(this, img);
    }

    // -- Filtro --

    // Si la petición falla se quedan las opciones que ya había.
    async loadFilter() {
        const response = await useFetch({ url: this._link, data: { opc: 'init' } });

        if (!response || response.status != 200) return;

        this.categories = response.categories || [];
        this.origins    = response.origins || [];
        this.branchName = response.branch || '';
    }

    originFilter() {
        return [{
            opc: 'select',
            id: 'origin',
            lbl: 'Pertenece a',
            required: false,
            class: 'col-12 col-lg-2',
            data: this.origins,
            onchange: 'products.ls()'
        }];
    }

    // Si la opción ya no existe, el select se queda en la primera.
    restoreFilter(id, value) {
        const select = $(`#${id}`);

        if (select.find('option').filter((_, option) => option.value === value).length) select.val(value);
    }

    filterBar() {
        this.createfilterBar({
            parent: 'filterBarProducts',
            id: 'fbProducts',
            prefijo: 'prod_',
            coffeesoft: true,
            data: [
                {
                    opc: 'select',
                    id: 'category_id',
                    lbl: 'Categoría',
                    required: false,
                    class: 'col-12 col-lg-2',
                    data: [{ id: '', valor: 'Todas' }, ...this.categories],
                    onchange: 'products.ls()'
                },
                {
                    opc: 'select',
                    id: 'active',
                    lbl: 'Estado',
                    required: false,
                    class: 'col-12 col-lg-2',
                    data: dataInit.statusFilter || [],
                    onchange: 'products.ls()'
                },
                ...this.originFilter(),
                {
                    opc: 'button',
                    id: 'btnNewProduct',
                    class: 'col-12 col-lg-2',
                    text: 'Nuevo producto',
                    onClick: () => this.add()
                }
            ]
        });
    }

    // Columnas: Producto, Pertenece a, Categoría, Tipo, Precio, Costo, Canales, Inventario, Estado.
    // keep: tras cambiar un producto, la tabla vuelve con la misma búsqueda y en la misma página.
    // Los selects del filtro no se tocan: siguen como estaban.
    ls(keep = false) {
        const table = '#tbProducts';
        const live  = keep && $.fn.DataTable.isDataTable(table) ? $(table).DataTable() : null;
        const state = live ? { search: live.search(), page: live.page() } : null;

        this.createTable({
            parent: 'containerProducts',
            idFilterBar: 'filterBarProducts',
            data: { opc: 'lsProducts' },
            coffeesoft: true,
            conf: { datatable: true, pag: 10 },
            attr: {
                id: 'tbProducts',
                theme: 'light',
                f_size: 12,
                design: 'flowbite',
                striped: true,
                right: [5, 6],
                center: [4, 7, 8, 9]
            },
            success: (data) => {
                if (data && data.count !== undefined) this.csTabCount(this.tab, data.count);

                // createTable pinta la tabla y arma el DataTable justo después de success.
                if (state) queueMicrotask(() => this.restoreSearch(table, state));
            }
        });
    }

    // Si con la búsqueda ya no hay tantas páginas, se queda en la última.
    restoreSearch(table, state) {
        if (!$.fn.DataTable.isDataTable(table)) return;

        const dt   = $(table).DataTable().search(state.search).draw();
        const last = Math.max(dt.page.info().pages - 1, 0);

        dt.page(Math.min(state.page, last)).draw('page');
    }

    // -- Formulario --

    // Opciones del modal, o null si la petición falló (ya avisó). keep: el producto al editar.
    async formOptions(keep = {}) {
        const response = await useFetch({
            url: this._link,
            data: {
                opc: 'formOptions',
                keep_category_id: keep.category_id || 0,
                keep_subcategory_id: keep.subcategory_id || 0,
                keep_unit_id: keep.unit_id || 0
            }
        });

        if (!response || response.status != 200) {
            notify(response);
            return null;
        }

        return {
            categories: response.categories || [],
            subcategories: response.subcategories || [],
            kinds: response.kinds || [],
            units: response.units || [],
            areas: response.areas || []
        };
    }

    // Sin categoría no hay subcategorías que ofrecer.
    subcategoriesOf(list, categoryId) {
        if (!categoryId) return [];

        return list.filter((s) => String(s.category_id) === String(categoryId));
    }

    /*  Arriba, siempre a la vista, qué es el producto (layoutIdentity). Debajo
        dos pestañas (layoutTabs): Venta, de secPrice a la descripción, e
        Inventario, de «Unidad» al final. El orden del json manda. */
    jsonForm(options, row = {}) {
        // Uno nuevo arranca en «Todas las sucursales», como venían los de la Matriz, y llevando inventario (21/12/2026).
        const data = {
            name: '', scope: 'company', kind: 'product', sku: '', barcode: '', category_id: '', subcategory_id: '',
            price: '', cost: '', description: '', sell_pos: 1, in_catalog: 0, is_inventoriable: 1,
            unit_id: '', shelf_life_days: '', warehouse_area_id: '', stock_min: '', stock_max: '', track_lots: 0,
            ...row
        };
        const third = 'w-full sm:w-1/3';
        const half  = 'w-full sm:w-1/2';
        const scopes = [
            { id: 'company', valor: 'Todas las sucursales' },
            { id: 'branch', valor: this.branchName ? `Solo ${this.branchName}` : 'Solo esta sucursal' }
        ];

        return [
            // -- Siempre a la vista --
            // La foto a la izquierda y estos siete campos a su lado (layoutIdentity).
            { id: 'name', lbl: 'Nombre', tipo: 'text', icon: 'package', required: true, maxlength: 255, class: 'w-full sm:w-2/3', value: data.name },
            { id: 'scope', lbl: 'Pertenece a', tipo: 'select', required: true, empty: false, class: 'w-full sm:w-1/3', data: scopes, value: data.scope },
            // select2: con muchas categorías se busca escribiendo; el change de bindCategory sigue igual.
            { id: 'category_id', lbl: 'Categoría', tipo: 'select2', required: true, empty: 'Busca o elige la categoría', class: half, data: options.categories, value: data.category_id },
            {
                id: 'subcategory_id', lbl: 'Subcategoría', tipo: 'select', empty: 'Sin subcategoría', class: half,
                data: this.subcategoriesOf(options.subcategories, data.category_id), value: data.subcategory_id
            },
            { id: 'kind', lbl: 'Tipo', tipo: 'select', empty: false, class: third, data: options.kinds, value: data.kind },
            { id: 'sku', lbl: 'SKU', tipo: 'text', icon: 'hash', maxlength: 80, ph: 'Opcional', class: third, value: data.sku },
            { id: 'barcode', lbl: 'Código de barras', tipo: 'text', icon: 'barcode', maxlength: 80, ph: 'Opcional', class: third, value: data.barcode },
            { id: 'photoField', tipo: 'html', class: 'w-full', html: photoFieldHtml() },

            // -- Pestaña Venta --
            this.formSection('secPrice', 'Precio'),
            { id: 'price', lbl: 'Precio de venta', tipo: 'number', icon: 'dollar-sign', required: true, min: 0, step: '0.01', ph: '0.00', class: half, value: data.price },
            { id: 'cost', lbl: 'Costo', tipo: 'number', icon: 'dollar-sign', min: 0, step: '0.01', ph: '0.00', class: half, value: data.cost },

            // cp-choice: el apagador se pinta como tarjeta con ícono, explicación y palomita (layoutChoices).
            // «Lleva inventario» va aquí y no en su pestaña: ahí se pasaba de largo.
            this.formSection('secChannels', 'Venta e inventario'),
            { id: 'sell_pos', lbl: 'POS', tipo: 'switch', class: `${third} cp-switch cp-choice`, value: data.sell_pos },
            { id: 'in_catalog', lbl: 'Catálogo en línea', tipo: 'switch', class: `${third} cp-switch cp-choice`, value: data.in_catalog },
            { id: 'is_inventoriable', lbl: 'Lleva inventario', tipo: 'switch', class: `${third} cp-switch cp-choice`, value: data.is_inventoriable },
            { id: 'description', lbl: 'Descripción', tipo: 'textarea', rows: 2, maxlength: 1000, class: 'w-full', value: data.description },

            // -- Pestaña Inventario --
            // Todo lo que usa Inventarios. Sin «Lleva inventario» el área, el mínimo,
            // el máximo y los lotes se guardan pero no se usan (bindInventory los apaga).
            { id: 'unit_id', lbl: 'Unidad', tipo: 'select', empty: 'Sin unidad', class: half, data: options.units, value: data.unit_id },
            { id: 'warehouse_area_id', lbl: 'Dónde se guarda', tipo: 'select', empty: 'Sin área', class: half, data: options.areas, value: data.warehouse_area_id },
            { id: 'shelf_life_days', lbl: 'Vida útil (días)', tipo: 'number', min: 0, step: '1', ph: 'Opcional', class: third, value: data.shelf_life_days },
            { id: 'stock_min', lbl: 'Mínimo', tipo: 'number', min: 0, step: '0.001', ph: '0', class: third, value: data.stock_min },
            { id: 'stock_max', lbl: 'Máximo', tipo: 'number', min: 0, step: '0.001', ph: 'Sin máximo', class: third, value: data.stock_max },
            { id: 'track_lots', lbl: 'Lote y caducidad', tipo: 'switch', class: `${half} cp-switch cp-choice`, value: data.track_lots }
        ];
    }

    // Título de sección: un bloque 'html' de csModal, no viaja en los values.
    formSection(id, text) {
        return { id, tipo: 'html', class: 'w-full cp-seccion', html: `<p>${esc(text)}</p>` };
    }

    // Foto a la izquierda y a su lado lo que identifica al producto (photoBeside, foto-producto.js).
    // Mover los campos le quita a Nombre el foco que le dio csModal: se lo devuelvo.
    layoutIdentity() {
        photoBeside('modalProduct', ['name', 'scope', 'category_id', 'subcategory_id', 'kind', 'sku', 'barcode']);
        $('#modalProduct #name').trigger('focus');
    }

    /*  Debajo de la identificación, dos pestañas: Venta (de secPrice a la
        descripción) e Inventario (de «Unidad» al final). Solo mueve
        nodos: al guardar, csModal lee cada campo por su #id aunque su pestaña
        no se vea. Cada panel es flex-wrap para que bindInventory siga hallando
        el contenedor con .closest('.flex-wrap > div'). */
    layoutTabs(options) {
        const modal    = $('#modalProduct');
        const body     = modal.find('.cs-modal-panel > .flex-wrap').first();
        const stockRow = modal.find('#unit_id').closest('.flex-wrap > div');

        const sale = $('<div class="cp-ptab-panel is-active flex flex-wrap" data-panel="sale" role="tabpanel"></div>')
            .append(body.children('#secPrice').nextUntil(stockRow).addBack());

        const stock = $('<div class="cp-ptab-panel flex flex-wrap" data-panel="stock" role="tabpanel"></div>')
            .append(stockRow.nextAll().addBack());

        // Pestañas segmentadas como las de costsys (.cp-seg).
        const tabs = $(`
            <div class="w-full cp-ptabs">
                <div class="cp-ptab-seg" role="tablist">
                    <button type="button" role="tab" class="cp-ptab is-active" data-tab="sale" aria-selected="true">
                        <i data-lucide="tag"></i>Venta
                    </button>
                    <button type="button" role="tab" class="cp-ptab" data-tab="stock" aria-selected="false">
                        <i data-lucide="warehouse"></i>Inventario
                    </button>
                </div>
            </div>
        `);

        body.append(tabs, $('<div class="w-full cp-ptab-paneles"></div>').append(sale, stock));
        tabs.on('click', '.cp-ptab', (e) => this.showTab($(e.currentTarget).data('tab')));

        this.layoutChoices();

        // Sin áreas, la pista va al pasar el ratón: como texto de ayuda descuadraba el renglón.
        if (!options.areas.length) {
            modal.find('#warehouse_area_id').attr('title', 'Las áreas se dan de alta en Inventarios › Catálogo de insumos.');
        }

        if (window.lucide) lucide.createIcons();
    }

    /*  Cada apagador (.cp-choice) como tarjeta: ícono, nombre con su explicación
        y a la derecha una palomita que se llena al elegirlo. El checkbox es el
        mismo de csModal (mismo #id): al guardar se lee igual. */
    layoutChoices() {
        const choices = {
            sell_pos:         ['monitor-smartphone', 'Aparece en la caja para cobrarlo'],
            in_catalog:       ['globe', 'Se puede pedir en la tienda en línea'],
            is_inventoriable: ['package-check', 'Se descuenta del almacén al venderse'],
            track_lots:       ['calendar-clock', 'Cada entrada guarda su lote y su caducidad']
        };

        $('#modalProduct .cp-choice').each((_, row) => {
            const label        = $(row).children('label');
            const [icon, text] = choices[label.find('.cs-modal-switch').attr('id')] || ['circle', ''];

            label.prepend(`<span class="cp-choice-ico"><i data-lucide="${icon}"></i></span>`);
            label.children('span.text-sm').addClass('cp-choice-txt').append(`<small class="cp-choice-nota">${esc(text)}</small>`);
        });
    }

    // Muestra la pestaña 'sale' o 'stock'. save() la usa si el aviso es de un campo que no se ve.
    showTab(name) {
        const modal = $('#modalProduct');

        modal.find('.cp-ptab').each((_, tab) => {
            const on = $(tab).data('tab') === name;
            $(tab).toggleClass('is-active', on).attr('aria-selected', on ? 'true' : 'false');
        });

        modal.find('.cp-ptab-panel').each((_, panel) => {
            $(panel).toggleClass('is-active', $(panel).data('panel') === name);
        });
    }

    // Al cambiar la categoría, la subcategoría solo ofrece las suyas.
    bindCategory(subcategories) {
        $('#modalProduct').on('change', '#category_id', (e) => {
            const options = this.subcategoriesOf(subcategories, $(e.currentTarget).val())
                .map((s) => `<option value="${esc(s.id)}">${esc(s.valor)}</option>`)
                .join('');

            $('#modalProduct #subcategory_id').html(`<option value="">Sin subcategoría</option>${options}`);
        });
    }

    /*  Un servicio no se cuenta: se apaga «Lleva inventario» y no se deja
        prender; al volver a Producto regresa como estaba. Sin inventario, el
        área, el mínimo, el máximo y los lotes se ven tenues y no se tocan (el
        ctrl tampoco los guarda): el apagador está en la pestaña Venta y al
        pasar el ratón lo dicen. */
    bindInventory() {
        const modal  = $('#modalProduct');
        const fields = '#warehouse_area_id, #stock_min, #stock_max, #track_lots';
        const stock  = modal.find('#is_inventoriable');

        let before = stock.is(':checked');

        const sync = () => {
            const service = modal.find('#kind').val() === 'service';
            const locked  = stock.prop('disabled');

            if (service && !locked) before = stock.is(':checked');
            if (service !== locked) stock.prop('checked', service ? false : before);

            stock.prop('disabled', service);

            const on   = stock.is(':checked');
            const rows = modal.find(fields).prop('disabled', !on).closest('.flex-wrap > div').toggleClass('cp-off', !on);

            if (on) rows.removeAttr('title');
            else rows.attr('title', service ? 'Un servicio no lleva inventario.' : 'Enciende «Lleva inventario» en la pestaña Venta.');
        };

        modal.on('change', '#kind, #is_inventoriable', sync);
        sync();
    }

    async add() {
        const options = await this.formOptions();

        if (!options) return;

        this.csModal({
            id: 'modalProduct',
            title: 'Nuevo producto',
            subtitle: 'Algo que se vende en caja o en el catálogo en línea',
            lucideIcon: 'package-plus',
            width: 'max-w-4xl',
            json: this.jsonForm(options),
            onSave: (values, close) => this.save('addProduct', values, close)
        });

        this.layoutIdentity();
        this.layoutTabs(options);
        this.bindCategory(options.subcategories);
        this.bindInventory();
        this.photo = mountPhoto('modalProduct');
    }

    async edit(id) {
        const response = await useFetch({ url: this._link, data: { opc: 'getProduct', id } });

        if (!response || response.status != 200) return notify(response);

        const options = await this.formOptions(response.data);

        if (!options) return;

        this.csModal({
            id: 'modalProduct',
            title: 'Editar producto',
            subtitle: response.data.scope === 'company'
                ? 'Es de todas las sucursales: lo que cambies aquí lo ven las que no tienen el suyo'
                : 'Cambia sus datos, su precio, dónde se vende o su inventario',
            lucideIcon: 'package-plus',
            width: 'max-w-4xl',
            json: this.jsonForm(options, response.data),
            onSave: (values, close) => this.save('editProduct', { ...values, id }, close)
        });

        this.layoutIdentity();
        this.layoutTabs(options);
        this.bindCategory(options.subcategories);
        this.bindInventory();
        this.photo = mountPhoto('modalProduct', response.data.image);
    }

    // Vacío vale (se guarda 0); lo demás debe ser un número no negativo.
    badAmount(value) {
        return String(value).trim() !== '' && !(Number(value) >= 0);
    }

    // tab: la pestaña del campo con el problema, para que el aviso no hable de algo que no se ve.
    save(opc, values, close) {
        const warn  = (text, tab) => {
            if (tab) this.showTab(tab);
            return warnBox(text);
        };
        const price = String(values.price || '').trim();
        const max   = String(values.stock_max || '').trim();

        if (!String(values.name || '').trim()) return warn('Escribe el nombre del producto.');
        if (!values.category_id) return warn('Elige la categoría del producto.');
        if (price === '' || !(Number(price) >= 0)) return warn('Escribe el precio de venta: un número mayor o igual a 0.', 'sale');
        if (this.badAmount(values.cost)) return warn('El costo debe ser un número mayor o igual a 0.', 'sale');

        // La unidad es opcional aunque lleve inventario: sin ella se cuenta por pieza.
        if (Number(values.is_inventoriable) === 1) {
            if (this.badAmount(values.stock_min) || this.badAmount(max)) return warn('El mínimo y el máximo deben ser números mayores o iguales a 0.', 'stock');
            if (max !== '' && Number(max) > 0 && Number(max) < Number(values.stock_min || 0)) return warn('El máximo debe ser mayor que el mínimo (o 0 para no tener máximo).', 'stock');
        }

        return saveFrom('modalProduct', async () => {
            const response = await useFetch({ url: this._link, data: { opc, ...values, ...this.photo } });

            if (response && response.status == 200) {
                close();
                // Al editar se queda la búsqueda; uno nuevo la limpia para que se vea.
                afterSave(response, () => this.ls(opc === 'editProduct'));
            } else {
                notify(response);
            }
        });
    }

    // shared: es de todas las sucursales (lo manda el botón de la fila, ctrl › productActions).
    status(id, active, shared = false) {
        const off = shared
            ? 'Dejará de venderse en todas las sucursales que no tienen el suyo. No se borra.'
            : 'Dejará de venderse. No se borra.';
        const on = shared ? 'Volverá a venderse en todas las sucursales.' : 'Volverá a venderse.';

        confirmSend(this, {
            title: active ? '¿Activar el producto?' : '¿Desactivar el producto?',
            text: active ? on : off,
            danger: !active,
            data: { opc: 'statusProduct', id, active },
            done: (response) => afterSave(response, () => this.ls(true))
        });
    }

    // -- Todas las sucursales / Solo esta --

    copy(id) {
        confirmSend(this, {
            title: '¿Hacerlo propio de esta sucursal?',
            text: 'Se copia con su precio y su categoría. Lo que le cambies aquí no toca a las demás sucursales.',
            data: { opc: 'copyProduct', id },
            done: (response) => afterSave(response, () => {
                this.ls(true);
                if (response.id) this.edit(response.id);
            })
        });
    }

    backToShared(id) {
        confirmSend(this, {
            title: '¿Volver al de todas las sucursales?',
            text: 'Tu versión se desactiva (no se borra) y se vende la de todas las sucursales, con su precio.',
            data: { opc: 'statusProduct', id, active: 0 },
            done: (response) => afterSave(response, () => this.ls(true))
        });
    }
}
