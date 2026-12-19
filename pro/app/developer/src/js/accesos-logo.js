/*  Developer › Accesos › Logo: el logo de Huubie en la barra de la aplicación y en el
    inicio de sesión (ctrl-logo.php; el login lo lee core/helpers/_Brand.php).
    Una sola configuración para todas las empresas:
      Mostrar         interruptor: el logo se ve o se oculta (queda solo el nombre de la empresa).
      Logo            el de siempre o uno cargado: barra clara y, opcional, barra oscura.
      Miniatura       la imagen de la pestaña del navegador (favicon).
      Dónde sale      en todos los apartados o solo en los elegidos (y el Inicio).
    Subir y quitar archivos guarda al momento; «Mostrar» y «Dónde sale», con Guardar. */
let logos;

class Logos extends Templates {
    constructor(link, divModule) {
        super(link, divModule);
        this.PROJECT_NAME = 'Logos';
        this.data  = null;
        this.draft = null;    // lo que se está cambiando: { show_logo, only_sections, on_home, sections: [] }
    }

    // Los de siempre de Huubie (assets/img), relativos a app/developer/.
    static get DEFAULTS() {
        return { light: '../../assets/img/huubie_light.png', dark: '../../assets/img/huubie.svg', favicon: '../../assets/img/favicon.svg' };
    }

    // -- Interface --

    render() {
        $('#container-logo').html($('<div>', { id: 'logo-panel', class: 'flex-1 lg:min-h-0 flex flex-col' }));
    }

    async ls() {
        const request = await useFetch({ url: this._link, data: { opc: 'lsLogo' } });

        if (!request || request.status !== 200) {
            this.data = null;
            $('#logo-panel').html($('<div>', { class: 'bg-white border border-gray-200 rounded-xl h-full min-h-[300px] flex' }).append(
                this.emptyState('database', 'No se pudo cargar el logo', (request && request.message) || 'Inténtalo de nuevo.')
            ));
            this.icons();
            return;
        }

        this.data = request;
        this.reset();
    }

    // El borrador vuelve a lo guardado.
    reset() {
        const l = this.data.logo;

        this.draft = { show_logo: l.show_logo, only_sections: l.only_sections, on_home: l.on_home, on_login: l.on_login, sections: l.sections.slice() };
        this.renderPanel();
    }

    renderPanel() {
        const l   = this.data.logo;
        const top = $('#lgPanel').scrollTop() || 0;

        const panel = $('<div>', { id: 'lgPanel', class: 'bg-white border border-gray-200 rounded-xl h-full min-h-0 overflow-y-auto p-3 flex flex-col gap-3' }).append(
            this.headView(),
            $('<div>', { class: 'grid grid-cols-1 xl:grid-cols-2 gap-3 items-start' }).append(
                $('<div>', { class: 'flex flex-col gap-3 min-w-0' }).append(this.showView(), this.whereView(), this.saveBar()),
                $('<div>', { class: 'flex flex-col gap-3 min-w-0' }).append(this.logoView(l), this.faviconView(l))
            )
        );

        $('#logo-panel').html(panel);
        $('#lgPanel').scrollTop(top);
        this.icons();
    }

    headView() {
        return $('<div>', { class: 'flex items-start gap-3 p-3 rounded-xl bg-gray-50' }).append(
            $('<span>', { class: 'shrink-0 w-12 h-12 inline-flex items-center justify-center rounded-xl bg-blue-600/10 text-blue-600' })
                .append($('<i>', { 'data-lucide': 'image', class: 'w-6 h-6' })),
            $('<div>', { class: 'min-w-0' }).append(
                $('<p>', { class: 'text-lg font-bold text-gray-900 mb-0', text: 'Logo de Huubie' }),
                $('<p>', { class: 'text-sm text-gray-500 mb-0', text: 'El logo de la barra de arriba, el del inicio de sesión y la miniatura de la pestaña del navegador. Vale para todas las empresas.' })
            )
        );
    }

    // Mostrar u ocultar.
    showView() {
        const on = !!this.draft.show_logo;
        const sw = csGlSwitch(on, () => {
            this.draft.show_logo = on ? 0 : 1;
            this.renderPanel();
        });

        const row = $('<div>', { class: 'flex items-center justify-between gap-3 p-3 rounded-xl ring-1 ring-inset ring-gray-200' }).append(
            $('<div>', { class: 'min-w-0' }).append(
                $('<p>', { class: 'text-[13px] font-semibold text-gray-800 mb-0', text: on ? 'Se muestra en la aplicación' : 'Oculto' }),
                $('<p>', { class: 'text-xs text-gray-500 mb-0', text: on ? 'La barra, el inicio y el cierre de sesión enseñan el logo de Huubie.' : 'La barra enseña solo el nombre de la empresa; el inicio y el cierre de sesión van sin logo.' })
            ),
            sw
        );

        return this.section('Mostrar el logo', '', row);
    }

    // En todos los apartados o solo en los elegidos, agrupados por módulo. Oculto, no aplica.
    whereView() {
        const only = !!this.draft.only_sections;
        const off  = !this.draft.show_logo;

        const option = (value, title, text) => $('<label>', {
            class: 'flex items-start gap-2.5 p-3 rounded-xl select-none ring-1 ring-inset '
                + (off ? 'opacity-50 cursor-not-allowed ring-gray-200' : 'cursor-pointer ')
                + (!off && (value === 1) === only ? 'ring-blue-600 bg-blue-600/5' : (!off ? 'ring-gray-200 hover:bg-gray-50' : ''))
        }).append(
            $('<input>', { type: 'radio', name: 'lgWhere', value: value, checked: (value === 1) === only, disabled: off, class: 'mt-0.5' }).on('change', () => {
                this.draft.only_sections = value;
                this.renderPanel();
            }),
            $('<span>', { class: 'min-w-0' }).append(
                $('<span>', { class: 'block text-[13px] font-semibold text-gray-800', text: title }),
                $('<span>', { class: 'block text-xs text-gray-500', text: text })
            )
        );

        const block = $('<div>', { class: 'flex flex-col gap-2' }).append(
            $('<div>', { class: 'grid grid-cols-1 md:grid-cols-2 gap-2' }).append(
                option(0, 'En todos los apartados', 'Toda la aplicación, el Inicio y el inicio y cierre de sesión incluidos.'),
                option(1, 'Solo en estos apartados', 'En los demás va sin logo.')
            )
        );

        if (only && !off) block.append(this.sectionsPicker());

        return this.section('Dónde sale', off ? 'el logo está oculto' : '', block);
    }

    sectionsPicker() {
        const box = (label, on, title, change) => $('<label>', {
            class: 'inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-white text-sm cursor-pointer select-none ring-1 ring-inset '
                + (on ? 'ring-blue-600 text-blue-700' : 'ring-gray-200 text-gray-700')
        }).attr('title', title).append(
            $('<input>', { type: 'checkbox', checked: on }).on('change', (e) => change(e.target.checked)),
            $('<span>', { text: label })
        );

        const group = (name, items) => $('<div>', { class: 'flex flex-col gap-1.5' }).append(
            $('<p>', { class: 'text-[11px] font-semibold uppercase tracking-wider text-gray-400 mb-0', text: name }),
            $('<div>', { class: 'flex flex-wrap gap-2' }).append(items)
        );

        const wrap = $('<div>', { class: 'flex flex-col gap-3 p-3 rounded-xl bg-gray-50' });

        // El Inicio y el login no son apartados del menú: van aparte.
        wrap.append(group('General', [
            box('Inicio de sesión', !!this.draft.on_login, 'index.php, recuperar.php y la despedida al cerrar sesión (logout.php)', (on) => {
                this.draft.on_login = on ? 1 : 0;
                this.renderPanel();
            }),
            box('Inicio', !!this.draft.on_home, 'app/home/', (on) => {
                this.draft.on_home = on ? 1 : 0;
                this.renderPanel();
            })
        ]));

        const groups = {};
        this.data.sections.forEach((s) => { (groups[s.module || 'Otros'] = groups[s.module || 'Otros'] || []).push(s); });

        Object.keys(groups).forEach((module) => {
            wrap.append(group(module, groups[module].map((s) => box(s.name, this.draft.sections.includes(s.id), s.route, (on) => {
                const list = this.draft.sections.filter(x => x !== s.id);
                if (on) list.push(s.id);
                this.draft.sections = list;
                this.renderPanel();
            }))));
        });

        const n = this.draft.sections.length + (this.draft.on_home ? 1 : 0) + (this.draft.on_login ? 1 : 0);
        wrap.append($('<p>', { class: 'text-xs text-gray-500 mb-0', text: `${n} ${n === 1 ? 'apartado elegido' : 'apartados elegidos'}` }));

        return wrap;
    }

    // Guardar solo se enciende con cambios.
    saveBar() {
        const dirty = this.dirty();

        return $('<div>', { class: 'flex items-center justify-end gap-2' }).append(
            dirty ? $('<span>', { class: 'text-xs text-amber-700 me-auto', text: 'Cambios sin guardar' }) : null,
            dirty ? actionButton('undo-2', 'Deshacer', () => this.reset()) : null,
            actionButton('check', 'Guardar', () => this.save(), true, !dirty)
        );
    }

    // El logo en la barra clara y en la oscura: el cargado o el de siempre.
    logoView(l) {
        const d = Logos.DEFAULTS;

        const preview = $('<div>', { class: 'grid grid-cols-1 sm:grid-cols-2 gap-2' }).append(
            this.barPreview(l.light || d.light, false),
            this.barPreview(l.dark || l.light || d.dark, true)
        );

        const actions = $('<div>', { class: 'flex flex-wrap items-center gap-2' }).append(
            actionButton('upload', l.light ? 'Cambiar logo' : 'Cargar logo', () => this.upload('light', 'image/jpeg,image/png,image/webp'), true),
            actionButton('moon', l.dark ? 'Cambiar el de barra oscura' : 'Cargar uno para barra oscura', () => this.upload('dark', 'image/jpeg,image/png,image/webp'))
        );

        if (l.light) actions.append(actionButton('rotate-ccw', 'Volver al de Huubie', () => this.remove('light', '¿Volver al logo de siempre de Huubie?', 'Se quita el logo cargado para la barra clara.')));
        if (l.dark)  actions.append(actionButton('trash-2', 'Quitar el de barra oscura', () => this.remove('dark', '¿Quitar el logo de la barra oscura?', 'La barra oscura usa el logo cargado o el de siempre.')));

        const note = l.light || l.dark ? 'Logo cargado.' : 'El de siempre de Huubie.';

        return this.section('Logo', `JPG, PNG o WebP · hasta 2 MB · ${note}`, preview, actions);
    }

    barPreview(src, dark) {
        const hidden = !this.draft.show_logo;

        return $('<div>', {
            class: `flex items-center gap-3 h-[58px] px-3 rounded-xl ring-1 ring-inset ${dark ? 'bg-[#1F2937] ring-[#374151]' : 'bg-white ring-gray-200'}`
        }).append(
            hidden ? null : $('<img>', { src: src, alt: 'Huubie', class: 'h-[34px] w-auto max-w-[140px] object-contain' }),
            $('<span>', { class: `text-[13px] font-medium truncate ${dark ? 'text-gray-300' : 'text-gray-500'} ${hidden ? '' : 'ps-3 border-s ' + (dark ? 'border-[#374151]' : 'border-gray-200')}`, text: 'Empresa' }),
            $('<span>', { class: 'ms-auto text-[11px] text-gray-400', text: dark ? 'Barra oscura' : 'Barra clara' })
        );
    }

    faviconView(l) {
        const preview = $('<div>', { class: 'flex items-center gap-3 p-3 rounded-xl ring-1 ring-inset ring-gray-200' }).append(
            $('<div>', { class: 'flex items-center gap-2 h-9 px-3 rounded-t-lg bg-gray-100 max-w-[240px] min-w-0' }).append(
                $('<img>', { src: l.favicon || Logos.DEFAULTS.favicon, alt: '', class: 'w-4 h-4 object-contain shrink-0' }),
                $('<span>', { class: 'text-xs text-gray-600 truncate', text: 'Huubie · Pedidos' })
            ),
            $('<span>', { class: 'text-xs text-gray-500', text: l.favicon ? 'Así se ve la pestaña del navegador.' : 'La de siempre de Huubie.' })
        );

        const actions = $('<div>', { class: 'flex flex-wrap items-center gap-2' }).append(
            actionButton('upload', l.favicon ? 'Cambiar miniatura' : 'Cargar miniatura', () => this.upload('favicon', 'image/png,image/x-icon,image/vnd.microsoft.icon,image/jpeg,image/webp'), true)
        );
        if (l.favicon) actions.append(actionButton('rotate-ccw', 'Volver a la de Huubie', () => this.remove('favicon', '¿Volver a la miniatura de Huubie?', 'Se quita la miniatura cargada.')));

        return this.section('Miniatura de la pestaña', 'PNG, ICO, JPG o WebP · hasta 512 KB · cuadrada', preview, actions);
    }

    // -- Guardar --

    async save() {
        const d = this.draft;

        if (d.show_logo && d.only_sections && !d.sections.length && !d.on_home && !d.on_login) {
            return alert({ icon: 'info', text: 'Elige al menos un apartado, o cambia a «En todos los apartados».', btn1: true, btn1Text: 'Entendido' });
        }

        const request = await useFetch({
            url: this._link,
            data: { opc: 'saveLogoSettings', show_logo: d.show_logo, only_sections: d.only_sections, on_home: d.on_home, on_login: d.on_login, sections: d.sections.join(',') }
        });

        this.done(request, false);
    }

    // Los archivos van por FormData y fetch directo: useFetch serializa con URLSearchParams.
    upload(kind, accept) {
        const input = $('<input>', { type: 'file', accept: accept });

        input.on('change', async () => {
            const file = input[0].files && input[0].files[0];
            if (!file) return;

            const fd = new FormData();
            fd.append('opc', 'uploadLogoFile');
            fd.append('kind', kind);
            fd.append('file', file);

            let request = null;
            try {
                const r = await fetch(this._link, { method: 'POST', credentials: 'same-origin', body: fd });
                request = await r.json();
            } catch (e) {
                request = { status: 500, message: 'No se pudo subir la imagen.' };
            }

            this.done(request, true);
        });

        input.trigger('click');
    }

    remove(kind, title, text) {
        this.swalQuestion({
            opts: { title: title, text: text, icon: 'warning' },
            data: { opc: 'removeLogoFile', kind: kind },
            methods: { send: (r) => this.done(r, true) }
        });
    }

    // Toma lo que quedó en el servidor. keep: un archivo cambió; lo no guardado de «Mostrar»/«Dónde» se conserva.
    done(request, keep) {
        notify(request);
        if (!request || request.status !== 200 || !request.logo) return;

        const draft = keep && this.dirty() ? this.draft : null;

        this.data.logo = request.logo;
        this.reset();

        if (draft) {
            this.draft = draft;
            this.renderPanel();
        }
    }

    // -- Complements --

    dirty() {
        const l = this.data && this.data.logo;
        if (!l || !this.draft) return false;

        const same = (a, b) => a.length === b.length && a.every(x => b.includes(x));

        return Number(this.draft.show_logo) !== Number(l.show_logo)
            || Number(this.draft.only_sections) !== Number(l.only_sections)
            || (this.draft.only_sections && (Number(this.draft.on_home) !== Number(l.on_home) || Number(this.draft.on_login) !== Number(l.on_login) || !same(this.draft.sections, l.sections)));
    }

    section(title, hint, ...content) {
        return $('<div>', { class: 'flex flex-col gap-2' }).append(
            $('<div>', { class: 'flex items-center justify-between gap-2 px-1 pt-1' }).append(
                $('<p>', { class: 'text-xs font-semibold uppercase tracking-wider text-gray-400 mb-0', text: title }),
                hint ? $('<span>', { class: 'text-[11px] font-medium text-gray-400 text-end', text: hint }) : null
            ),
            ...content
        );
    }

    emptyState(icon, title, text) {
        return $('<div>', { class: 'flex-1 flex flex-col items-center justify-center text-center py-14 px-6' }).append(
            $('<i>', { 'data-lucide': icon, class: 'w-8 h-8 text-gray-300 mb-2' }),
            $('<p>', { class: 'text-sm font-medium text-gray-600 mb-0', text: title }),
            $('<p>', { class: 'text-xs text-gray-400 mt-1 mb-0 max-w-sm', text: text })
        );
    }

    icons() {
        if (typeof lucide !== 'undefined') lucide.createIcons();
    }
}
