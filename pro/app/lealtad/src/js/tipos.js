/*  Lealtad › Tipos de tarjeta (sección lealtad-tipos).

    El administrador de los tipos: los moldes con que nace una tarjeta en
    «Nueva tarjeta» de Mis tarjetas. Cada tipo dice cómo premia (descuento,
    puntos, sellos o niveles), con qué % arranca (descuento y puntos) y su
    color. Ahí el paso 1 enseña los tipos activos y la tarjeta nace con lo
    del tipo; el resto se ajusta en los pasos siguientes.

    Un tipo no queda atado a las tarjetas que nacen de él: cambiarlo,
    desactivarlo o borrarlo no toca las que ya existen.

    Como Clientes y Programa, el dibujo de la tarjeta y los ayudantes son de la
    clase Loyalty de tarjetas.js, que esta página carga antes como librería
    (allá el arranque se salta si existe LoyaltyTypesPage). Aquí solo la
    rejilla y su ventana; el ctrl es ctrl-tipos.php. */

const TYPES_API = 'ctrl/ctrl-tipos.php';

$(async () => {
    dataInit = (await useFetch({ url: TYPES_API, data: { opc: 'init' } })) || {};

    loyalty = new LoyaltyTypesPage(TYPES_API, 'root');
    loyalty.init();
});

class LoyaltyTypesPage extends Loyalty {

    // -- Initial --

    constructor(link, div_modulo) {
        super(link, div_modulo);
        this.PROJECT_NAME = 'LoyaltyTypes';

        // Todos los tipos de la empresa (lsCardTemplates con status 'all').
        this.templates = [];
    }

    // -- Interface --

    render() {
        this.layout();
        this.header();

        if (dataInit.status != 200) return this.blocked(dataInit.message || 'No se pudo cargar Tipos de tarjeta. Recarga la página.');

        if (!this.allow('show')) return this.blocked('Tu rol no tiene permiso para ver los tipos de tarjeta en esta sucursal.');

        this.typesBox();
        this.lsTemplates();
    }

    pageTitle() {
        return 'Tipos de tarjeta';
    }

    headerButtons() {
        if (!this.allow('create')) return [];

        return [{ opc: 'button', id: 'btnNewTemplate', class: 'col-auto', text: 'Nuevo tipo', icon: 'icon-plus', color_btn: 'primary', onClick: () => this.formTemplate() }];
    }

    // Una línea de qué es un tipo y, debajo, la rejilla.
    typesBox() {
        $(`#body${this.PROJECT_NAME}`).empty().append(
            $('<div>', { id: `board${this.PROJECT_NAME}`, class: 'loy-board is-cards' }).append(
                $('<section>', { id: 'lbTemplates', class: 'loy-sec', style: '--i:1' }).append(
                    $('<p>', { class: 'loy-sec-lead' }).text('Un tipo es el molde de una tarjeta: cómo premia, con cuánto arranca y su color. Al crear una tarjeta en Mis tarjetas, primero eliges uno de los activos.'),
                    $('<div>', { id: 'tableLoyTemplates', class: 'w-full' })
                )
            )
        );
    }

    async lsTemplates() {
        const request = ++this.requests.types;

        $('#tableLoyTemplates').addClass('opacity-50');

        const data = await useFetch({ url: this._link, data: { opc: 'lsCardTemplates', status: 'all' } });

        if (request !== this.requests.types) return;

        $('#tableLoyTemplates').removeClass('opacity-50');

        if (!data || data.status != 200) {
            $('#tableLoyTemplates').empty().append($('<p>', { class: 'loy-sec-empty' }).text('No se pudieron cargar los tipos. Revisa la conexión y recarga la página.'));

            return;
        }

        this.templates = Array.isArray(data.templates) ? data.templates : [];
        this.paintTemplates();
    }

    /*  Un mosaico por tipo (los activos primero, como manda el ctrl) y, al
        final, el recuadro punteado de «Nuevo tipo». La primera vez suben uno
        tras otro; al recargar (is-still) ya no. */
    paintTemplates() {
        const list = this.templates;
        const grid = $('<div>', { id: 'galleryLoyTemplates', class: 'loy-gallery' + (this.galleryShown ? ' is-still' : '') }).append(list.map((t, i) => this.templateTile(t, i)));

        if (this.allow('create')) {
            grid.append($('<button>', { type: 'button', class: 'loy-tile-new', style: `--i:${list.length}`, click: () => this.formTemplate() }).append(
                $('<span>', { class: 'loy-tile-new-ic', html: '<i data-lucide="plus" class="w-6 h-6" aria-hidden="true"></i>' }),
                $('<span>').text('Nuevo tipo')
            ));
        }

        $('#tableLoyTemplates').empty().append(grid, list.length ? null : $('<p>', { class: 'loy-sec-empty' }).text('Aún no hay tipos. Sin tipos, «Nueva tarjeta» enseña las 4 formas de premiar.'));

        list.forEach((t) => this.paintFace(`loyTpl${t.id}`, this.templateFace(t)));

        // Los botones de solo ícono enseñan su nombre al pasar el ratón. Con .attr(): como prop de jQuery, title abre un popover.
        $('#galleryLoyTemplates .loy-act.is-icon').each((i, el) => $(el).attr('title', $(el).attr('aria-label')));

        this.galleryShown = true;

        if (window.lucide) lucide.createIcons();
    }

    // Un tipo: su tarjeta de muestra sobre lila; abajo su nombre, si está activo, cómo premia y sus botones (editar, activar o desactivar, borrar).
    templateTile(t, i) {
        const k    = this.kindOf(t.kind) || this.kinds()[0];
        const acts = [];

        if (this.allow('update')) {
            acts.push(
                this.jq(this.tileButton('pencil', 'Editar', () => this.formTemplate(t), 'is-main')),
                this.jq(this.tileButton(t.active ? 'power-off' : 'power', t.active ? 'Desactivar' : 'Activar', () => this.statusTemplate(t, t.active ? 0 : 1), 'is-icon is-round' + (t.active ? ' is-danger' : ''))),
                this.jq(this.tileButton('trash-2', 'Eliminar', () => this.deleteTemplate(t), 'is-icon is-round is-danger'))
            );
        }

        return $('<article>', { id: `loyTplTile${t.id}`, class: 'loy-tile' + (t.active ? '' : ' is-off'), style: `--i:${i}` }).append(
            $('<div>', { class: 'loy-tile-fig' }).append($('<section>', { id: `loyTpl${t.id}`, class: 'loy-tile-face is-still', html: this.cardFace('type') })),
            $('<div>', { class: 'loy-tile-info' }).append(
                $('<div>', { class: 'loy-tile-top' }).append($('<b>').text(t.name), $('<span>', { class: 'loy-state' + (t.active ? ' is-on' : '') }).text(t.active ? 'Activo' : 'Inactivo')),
                $('<small>').text(k.name + (t.kind === 'discount' || t.kind === 'points' ? ` · ${this.pct(t.percent)}` : '')),
                t.active ? null : $('<p>', { class: 'loy-tile-off' }).text('No sale al crear una tarjeta.'),
                $('<div>', { class: 'loy-tile-acts' }).append(acts)
            )
        );
    }

    // -- Ventana: nuevo o editar --

    /*  Nombre, cómo premia, con qué % arranca (solo descuento y puntos) y el
        color; a la izquierda, su tarjeta de muestra, que se repinta con cada
        cambio. t: el tipo que se edita o null (alta). */
    formTemplate(t = null) {
        if (this.saving) return;

        const kind = t ? t.kind : 'discount';

        this.csModal({
            id:         'modalLoyTemplate',
            title:      t ? 'Editar tipo' : 'Nuevo tipo',
            subtitle:   'Tipos de tarjeta',
            lucideIcon: t ? 'pencil' : 'layers',
            width:      'max-w-4xl',
            saveText:   t ? 'Guardar cambios' : 'Agregar tipo',
            cancelText: 'Cancelar',
            json: [
                { id: 'lt_preview', tipo: 'html', class: 'loy-preview', html: this.cardFace('type') },
                { id: 'lt_name', lbl: 'Nombre', required: true, maxlength: 80, ph: 'Ej. Empleados, Cliente VIP', value: t ? t.name : '', class: 'w-full' },
                { id: 'lt_kind', lbl: 'Cómo premia', tipo: 'select', required: true, empty: false, data: this.kinds().map((k) => ({ id: k.id, valor: k.name })), value: kind, help: ' ', class: 'w-full' },
                { id: 'lt_percent', lbl: '¿Con cuánto arranca?', tipo: 'number', min: 0, max: 100, step: '0.01', ph: '20', value: t && Number(t.percent) > 0 ? Number(t.percent) : '', help: ' ', class: 'w-full' },
                { id: 'lt_color', lbl: 'Color', tipo: 'color', value: t ? t.color : (this.kindOf(kind) || {}).color, class: 'w-full' }
            ],
            onSave: (values, close) => this.saveTemplate(t, values, close)
        });

        // Al cambiar la forma en un alta, el color de su ejemplo (mientras no se haya tocado el color).
        $('#lt_kind').on('change', () => {
            if (t || $('#lt_color').data('touched')) return;

            const color = (this.kindOf($('#lt_kind').val()) || {}).color;

            if (color) $('#lt_color').val(color).trigger('input');
        });

        $('#lt_color, #lt_color__pick').on('input', (e) => { if (e.originalEvent) $('#lt_color').data('touched', true); });

        this.preview('modalLoyTemplate', '#lt_name, #lt_kind, #lt_percent, #lt_color, #lt_color__pick', () => this.paintTemplateForm());

        $('#lt_name').trigger('focus');
    }

    // Lo escrito en la ventana, como tipo.
    templateValues() {
        const pick  = String($('#lt_color__pick').val() || '');
        const typed = String($('#lt_color').val() || '').trim();

        return {
            name:    String($('#lt_name').val() || '').trim().replace(/\s+/g, ' '),
            kind:    String($('#lt_kind').val() || 'discount'),
            percent: String($('#lt_percent').val() || '').trim(),
            color:   hex6(/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/.test(typed) ? typed : pick).toUpperCase()
        };
    }

    // Repinta la muestra, explica la forma elegida y deja el % solo donde aplica (descuento y puntos), con su ejemplo en pesos.
    paintTemplateForm() {
        const v      = this.templateValues();
        const usesPc = v.kind === 'discount' || v.kind === 'points';
        const box    = $('#lt_percent').closest('.px-2');

        $('#lt_kind').closest('.px-2').find('p').text((this.kindOf(v.kind) || {}).text || '');

        box.toggle(usesPc);
        box.find('label').text(v.kind === 'points' ? '¿Cuánto da en puntos?' : '¿Cuánto descuenta?');
        box.find('p').text(usesPc ? this.typeCaption(v.kind, this.percent(v.percent) || 0) : '');

        this.paintFace('modalLoyTemplate', Object.assign(this.templateFace({ name: v.name || 'Nombre del tipo', kind: v.kind, percent: this.percent(v.percent) || 0, color: v.color }), {
            caption: this.templateWhat({ kind: v.kind, percent: this.percent(v.percent) || 0 })
        }));
    }

    async saveTemplate(t, values, close) {
        if (this.saving) return;

        const v       = this.templateValues();
        const percent = this.percent(v.percent);

        if (!v.name) return this.warn('Escribe el nombre del tipo, por ejemplo «Empleados».');

        if ((v.kind === 'discount' || v.kind === 'points') && (percent === null || percent <= 0)) {
            return this.warn(v.kind === 'points' ? 'Pon cuánto da en puntos: mayor a 0 % y hasta 100 %.' : 'Pon cuánto descuenta: mayor a 0 % y hasta 100 %.');
        }

        this.saving = true;

        const button = $('#modalLoyTemplate .cs-modal-save').prop('disabled', true);
        const data   = await useFetch({
            url:  this._link,
            data: { opc: t ? 'editCardTemplate' : 'addCardTemplate', id: t ? t.id : 0, name: v.name, kind: v.kind, percent: percent || '', color: v.color }
        });

        this.saving = false;
        button.prop('disabled', false);

        if (!data || data.status != 200) return this.fail(data, 'No se guardó el tipo');

        close();
        alert({ icon: 'success', title: data.message, timer: 1800 });
        this.reload();
    }

    // Activar o desactivar: no toca ninguna tarjeta; solo si sale o no al crear una.
    async statusTemplate(t, active) {
        if (this.saving) return;

        this.saving = true;

        const res = await useFetch({ url: this._link, data: { opc: 'statusCardTemplate', id: t.id, active: active } });

        this.saving = false;

        if (!res || res.status != 200) return this.fail(res, 'No se cambió el estado');

        alert({ icon: 'success', title: res.message, timer: 1800 });
        this.reload();
    }

    async deleteTemplate(t) {
        if (this.saving) return;

        const r = await alert({
            icon:     'warning',
            title:    `¿Eliminar el tipo ${t.name}?`,
            text:     'Ya no saldrá al crear una tarjeta. Las tarjetas que ya creaste con él no cambian. No se puede deshacer.',
            btn1:     true,
            btn1Text: 'Eliminar',
            btn2:     true,
            btn2Text: 'Cancelar'
        });

        if (!r || !r.isConfirmed || this.saving) return;

        this.saving = true;

        const res = await useFetch({ url: this._link, data: { opc: 'deleteCardTemplate', id: t.id } });

        this.saving = false;

        if (!res || res.status != 200) return this.fail(res, 'No se borró el tipo');

        alert({ icon: 'success', title: res.message, timer: 1400 });
        this.reload();
    }

    // -- Complements --

    reload() {
        this.lsTemplates();
    }
}
