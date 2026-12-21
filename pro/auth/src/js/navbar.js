/*  Huubie · Barra superior de pro/

    La marca, en que empresa y sucursal se esta, el selector de TEMAS y el
    menu del usuario. El selector es el de inventory (acceso/src/js/navbar.js):
    la paleta abre la lista de temas, cada uno con su muestra.

    Un tema tiene dos mitades y esta barra reparte las dos:
      - la BARRA (color plano o imagen; `mode` decide si su texto va claro u
        oscuro, y con el, el logo) la pinta paintBar() aqui mismo.
      - la PAGINA (acento, primario, secundario, rail y fondo) la pinta
        window.InventoryPalette (assets/js/tailwind-theme.js), que ademas la
        guarda para que la siguiente carga salga ya pintada desde el <head>.
        Barra oscura sobre pagina clara (Barra oscura, Marino) lleva ademas el
        fondo gris de themes.css (html[data-chrome="dark"]).

    El catalogo vive en la tabla themes y se administra en Developer ›
    Personalización. Cada quien ve el de por defecto y los de su empresa
    (company_themes); root, todos. El elegido se guarda en users.theme_code.

    Uso:  <div id="menu-navbar"></div>
          <script src=".../auth/src/js/navbar.js"></script>

    Todo sale de ctrl-nav :: session. Va con fetch y no con useFetch para no
    depender de coffeeSoft.js: la barra tiene que poder vivir en una pagina que
    no lo cargue. */
class Navbar {
    // Si la peticion falla o el catalogo viene vacio: el Claro de pro.
    static get THEME_FALLBACK() {
        return { code: 'light', name: 'Claro', tipo: 'color', color: '#FFFFFF', image: '', accent: '#5030A5', primary: '#5030A5', secondary: '#5030A5', sidebar: '', scheme: 'light', mode: 'light', badge: '' };
    }

    /* El velo de los temas con imagen: la capa translucida entre la foto y el
       texto. Casi negro y no gris: un gris arrastra el color de la foto hacia
       el gris; uno oscuro la oscurece pero respeta el tono. Valores de erp-pro. */
    static get VEIL_DARK()  { return 'rgba(20, 22, 28, .34)'; }
    static get VEIL_LIGHT() { return 'rgba(255, 255, 255, .55)'; }

    // El fondo de pagina de cada scheme (assets/css/themes.css): la parte de
    // abajo de la muestra de cada tema.
    static get SCHEME_PAGE() {
        return { light: '#F3F4F6', huubie: '#111928', midnight: '#0B1420', rose: '#1A1216' };
    }

    // Como se veia la barra la ultima vez: se pinta asi antes de que conteste
    // el servidor, para que no parpadee en blanco con un tema oscuro.
    static get BAR_KEY() { return 'huubie:pro:bar'; }

    // Una recarga por tema, no mas: ver syncScheme().
    static get RELOAD_KEY() { return 'huubie:pro:theme-reload'; }

    // «Todas las sucursales»: prefijo + scope; ver offerAll().
    static get ALL_KEY() { return 'huubie:pro:all-branches:'; }

    async init() {
        this.base   = this.proBase();
        this.host   = document.getElementById('menu-navbar');
        this.themes = [];
        this.data   = {};

        if (!this.host) return;

        this.injectCSS();
        this.render();
        this.initEvents();

        const res = await this.post({ opc: 'session' });

        if (res && res.status === 401) {
            window.location.href = this.base + '/index.php';
            return;
        }

        if (!res || res.status !== 200) return;

        this.data   = res.data;
        this.themes = res.data.themes || [];

        this.renderSession();
        this.paintBrand(res.data.brand || null);
        this.saveBrand(res.data.brand || null);
        this.buildThemeList();
        this.syncScheme(this.applyTheme(res.data.theme));

        // Para las paginas que quieran lo mismo sin volver a pedirlo.
        document.dispatchEvent(new CustomEvent('nav:session', { detail: res.data }));
    }

    proBase() {
        const p = window.location.pathname;
        const i = p.indexOf('/pro/');
        return i >= 0 ? p.slice(0, i + '/pro'.length) : '/pro';
    }

    async post(data) {
        try {
            const res = await fetch(this.base + '/auth/ctrl/ctrl-nav.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams(data).toString()
            });
            return await res.json();
        } catch (e) {
            return null;
        }
    }

    esc(text) {
        return (text == null ? '' : String(text)).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    }

    icons() {
        if (typeof lucide !== 'undefined') lucide.createIcons();
    }

    // -- Markup --

    render() {
        this.host.innerHTML = `
            <nav class="navbar-main">
                <div class="nav-left">
                    <button type="button" id="btnRail" class="nav-tool-btn nav-rail-btn" aria-controls="menu-sidebar" hidden>
                        <!-- <span class="nav-rail-to-open"><i data-lucide="panel-left-open"></i></span> -->
                        <span class="nav-rail-to-open"><i data-lucide="menu"></i></span>
                        <span class="nav-rail-to-close"><i data-lucide="menu"></i></span>
                    </button>

                    <a class="nav-brand" href="${this.base}/app/home/" title="Ir al inicio" aria-label="Ir al inicio">
                        <img class="nav-logo nav-logo-light" src="${this.base}/assets/img/huubie_light.png" alt="Huubie">
                        <img class="nav-logo nav-logo-dark" src="${this.base}/assets/img/huubie.svg" alt="Huubie">
                        <span class="nav-company" id="navCompany"></span>
                    </a>
                    <span id="navViewing" class="nav-viewing" hidden>
                        <i data-lucide="eye"></i><span>Viendo como dueño</span>
                    </span>
                </div>

                <div class="nav-right">
                    <div class="nav-branch" id="navBranch"></div>

                    <div class="nav-tool" id="navNotifTool" hidden>
                        <button type="button" id="btnNotifs" class="nav-tool-btn" title="Notificaciones" aria-expanded="false">
                            <i data-lucide="bell"></i>
                            <span id="navNotifCount" class="nav-count"></span>
                        </button>
                        <div id="navNotifPanel" class="nav-panel nav-notif-panel" hidden>
                            <p class="nav-dd-label">Notificaciones</p>
                            <div id="navNotifList"></div>
                        </div>
                    </div>

                    <a id="btnEmpresas" class="nav-tool-btn nav-hide-compact" href="${this.base}/app/empresas/" title="Cambiar de empresa" hidden>
                        <i data-lucide="building-2"></i>
                    </a>

                    <div class="nav-tool" id="navThemeTool" hidden>
                        <button type="button" id="btnTheme" class="nav-tool-btn nav-hide-compact" title="Tema" aria-label="Tema" aria-expanded="false">
                            <i data-lucide="palette"></i>
                        </button>
                        <div id="navColorMenu" class="nav-panel nav-color-menu" hidden>
                            <p class="nav-dd-label">Tema</p>
                            <div id="navColorList"></div>
                        </div>
                    </div>

                    <div class="nav-user">
                        <button type="button" id="btnUserMenu" class="nav-user-pill" aria-expanded="false">
                            <span class="nav-avatar" id="navAvatar"><i data-lucide="user"></i></span>
                            <span class="nav-user-text">
                                <span class="nav-user-name" id="navUserName"></span>
                                <span class="nav-user-rol" id="navUserRol"></span>
                            </span>
                            <i data-lucide="chevron-down" class="nav-chevron"></i>
                        </button>

                        <div id="userMenuDropdown" class="nav-dropdown" hidden>
                            <div class="nav-user-head">
                                <span class="nav-head-avatar" id="navHeadAvatar"><i data-lucide="user"></i></span>
                                <div class="nav-head-text">
                                    <p class="nav-head-name" id="navHeadName"></p>
                                    <p class="nav-user-rol" id="navHeadRol"></p>
                                    <p class="nav-head-email" id="navHeadEmail"></p>
                                </div>
                            </div>

                            <div class="nav-divider"></div>

                            <div class="nav-menu">
                                <a class="nav-menu-row" href="${this.base}/app/perfil/">
                                    <i data-lucide="user-round"></i>Mi perfil
                                </a>
                                <a class="nav-menu-row" id="rowSettings" href="${this.base}/app/configuracion/" hidden>
                                    <i data-lucide="settings"></i>Configuración
                                </a>
                                <a class="nav-menu-row nav-only-compact" id="rowEmpresas" href="${this.base}/app/empresas/" hidden>
                                    <i data-lucide="building-2"></i>Cambiar de empresa
                                </a>
                                <button type="button" class="nav-menu-row nav-only-compact" id="rowTheme" hidden>
                                    <i data-lucide="palette"></i>Tema
                                </button>
                            </div>

                            <div class="nav-divider"></div>

                            <div class="nav-logout">
                                <button type="button" id="btnLogout" class="nav-logout-btn">
                                    <i data-lucide="log-out"></i>Cerrar sesión
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </nav>`;

        this.nav = this.host.querySelector('.navbar-main');
        this.icons();

        // La barra nace como se vio la ultima vez, sin esperar al servidor.
        this.paintBar(this.savedBar());
        this.paintBrand(this.savedBrand());
        this.paintRail();
    }

    // -- Logo de Huubie (Developer › Accesos › Logo) --

    // Como quedó la última vez: se pinta antes de que conteste el servidor.
    static get BRAND_KEY() { return 'huubie:pro:brand'; }

    savedBrand() {
        try { return JSON.parse(localStorage.getItem(Navbar.BRAND_KEY) || 'null'); } catch (e) { return null; }
    }

    // La página relativa a pro/, como las rutas de sections: 'app/order/ventas.php'; el Inicio = 'app/home'.
    pagePath() {
        const p = window.location.pathname;
        const i = p.indexOf('/pro/');
        return (i >= 0 ? p.slice(i + '/pro/'.length) : p).replace(/\/index\.php$/, '').replace(/^\/+|\/+$/g, '');
    }

    /*  brand null = como siempre. Con brand: show 0 oculta el logo (queda el
        nombre de la empresa); con only (all false) solo sale en sus rutas.
        light / dark / favicon = lo cargado ('' = el de siempre de Huubie). */
    paintBrand(brand) {
        if (!this.nav) return;

        const b     = brand || {};
        const shown = !brand || (!!b.show && (b.all || (b.routes || []).includes(this.pagePath())));
        const light = this.nav.querySelector('.nav-logo-light');
        const dark  = this.nav.querySelector('.nav-logo-dark');
        const icon  = document.querySelector('link[rel~="icon"]');

        [light, dark, icon].forEach((el) => {
            if (el && el.dataset.huubie === undefined) el.dataset.huubie = el.getAttribute(el === icon ? 'href' : 'src') || '';
        });

        if (light) light.setAttribute('src', b.light || light.dataset.huubie);
        if (dark)  dark.setAttribute('src', b.dark || b.light || dark.dataset.huubie);

        this.nav.classList.toggle('nav-nologo', !shown);

        if (!icon) return;

        const fav = b.favicon || icon.dataset.huubie;

        if (icon.getAttribute('href') !== fav) {
            icon.setAttribute('href', fav);
            // La cargada puede ser .ico o .png: sin type fijo.
            if (b.favicon) icon.removeAttribute('type');
        }
    }

    saveBrand(brand) {
        try {
            if (brand) localStorage.setItem(Navbar.BRAND_KEY, JSON.stringify(brand));
            else localStorage.removeItem(Navbar.BRAND_KEY);
        } catch (e) {}
    }

    // -- Rail: expandido o contraido --

    /*  El boton solo existe donde hay un rail que expandir: Empresas no lo
        tiene y las plantillas traen el suyo (data-rail="static"). Quien
        expande es sidebar.js (proRail.alternar); aqui solo se pinta el boton:
        que icono va lo decide html.rail-open en el CSS. */
    paintRail() {
        const rail = document.getElementById('menu-sidebar');
        const btn  = document.getElementById('btnRail');
        const open = document.documentElement.classList.contains('rail-open');
        const label = open ? 'Contraer menú' : 'Expandir menú';

        btn.hidden = !rail || rail.dataset.rail === 'static';
        btn.title  = label;
        btn.setAttribute('aria-label', label);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    toggleRail() {
        if (window.proRail) window.proRail.alternar();
    }

    renderSession() {
        const d = this.data;

        document.getElementById('navCompany').textContent = d.company || (d.is_root ? 'Plataforma' : '');
        document.getElementById('navViewing').hidden      = !d.viewing;

        document.getElementById('navUserName').textContent  = d.user || '';
        document.getElementById('navUserRol').textContent   = d.rol || '';
        document.getElementById('navHeadName').textContent  = d.user || '';
        document.getElementById('navHeadRol').textContent   = d.rol || '';
        document.getElementById('navHeadEmail').textContent = d.email || '';

        ['navAvatar', 'navHeadAvatar'].forEach((id) => this.paintAvatar(document.getElementById(id)));

        document.getElementById('btnEmpresas').hidden = !d.is_root;
        document.getElementById('rowEmpresas').hidden = !d.is_root;
        // settings: el dueño, o quien configura las impresoras de la PC (ctrl-nav :: seesSettings).
        document.getElementById('rowSettings').hidden = !(d.is_owner || d.settings);

        this.renderBranch();
        this.renderNotices();
        this.icons();
    }

    /* La campana solo existe cuando hay algo pendiente: sin avisos no hay
       boton, en vez de una campana que abre un panel vacio. */
    renderNotices() {
        const notices = this.data.notices || [];

        document.getElementById('navNotifTool').hidden = notices.length === 0;
        document.getElementById('navNotifCount').textContent = notices.length;

        document.getElementById('navNotifList').innerHTML = notices.map((n) => `
            <a class="nav-notif" href="${this.esc(this.base + '/' + String(n.route || '').replace(/^\/+/, ''))}">
                <span class="nav-notif-ico"><i data-lucide="${this.esc(n.icon)}"></i></span>
                <span class="nav-notif-text">
                    <b>${this.esc(n.title)}</b>
                    <small>${this.esc(n.text)}</small>
                </span>
            </a>`).join('');
    }

    /* La foto si tiene; si no, su dibujo («Vario», avatar-art.js) o sus
       iniciales sobre SU color (users.color). Asi el respaldo no es un gris
       anonimo: se distingue de quien es. */
    paintAvatar(el) {
        const d     = this.data;
        const art   = d.photo ? '' : AvatarArt.src(d.color);
        const color = /^#[0-9A-Fa-f]{6}$/.test(d.color || '') ? d.color : '';

        el.style.background = art ? 'transparent' : color;
        el.style.color      = color ? this.ink(color) : '';
        el.innerHTML = d.photo || art
            ? `<img src="${this.esc(d.photo || art)}" alt="">`
            : `<span>${this.esc(this.initials(d.user || d.email))}</span>`;
    }

    initials(name) {
        const parts = String(name || '').trim().split(/\s+/);
        const first = parts[0] ? parts[0][0] : '';
        const last  = parts.length > 1 ? parts[parts.length - 1][0] : '';
        return (first + last).toUpperCase();
    }

    // Letra que se lee sobre su color (igual que Page.ink): blanca en uno fuerte;
    // en un pastel, el mismo tono pero oscuro.
    ink(hex) {
        const n = parseInt(hex.slice(1), 16);
        const r = (n >> 16) / 255, g = ((n >> 8) & 255) / 255, b = (n & 255) / 255;

        if (r * .299 + g * .587 + b * .114 <= .63) return '#FFFFFF';

        const max = Math.max(r, g, b), min = Math.min(r, g, b), d = max - min;
        const l   = (max + min) / 2;
        const s   = d ? d / (1 - Math.abs(2 * l - 1)) : 0;

        let h = 0;
        if (d) h = max === r ? ((g - b) / d + 6) % 6 : max === g ? (b - r) / d + 2 : (r - g) / d + 4;

        return `hsl(${Math.round(h * 60)} ${Math.round(Math.min(s, .65) * 100)}% 30%)`;
    }

    // -- Sucursal --

    /*  Con «Todas» activa ninguna sucursal sale elegida; la de la sesión dice
        «Activa»: ahí se sigue capturando, cobrando y entregando. Una página de
        toda la empresa (data-branch="off" en #menu-navbar) no lleva selector. */
    renderBranch() {
        const box      = document.getElementById('navBranch');
        const branches = this.data.branches || [];
        const current  = branches.find((b) => b.selected) || { name: this.data.branch || '' };
        const multi    = branches.length > 1;
        const all      = multi && this.all ? this.all : null;
        const allOn    = !!(all && all.on);

        if (!current.name || this.host.dataset.branch === 'off') {
            box.innerHTML = '';
            return;
        }

        const allCard = all ? `
            <button type="button" class="branch-card branch-card-all ${allOn ? 'branch-card-sel' : ''}" data-all="1">
                <span class="branch-card-avatar"><i data-lucide="layers"></i></span>
                <span class="branch-card-text">
                    <span class="branch-card-name">Todas las sucursales</span>
                    <span class="branch-card-place">Ver las ${all.count || branches.length} juntas</span>
                </span>
                <span class="branch-radio"><span class="branch-radio-inner"></span></span>
            </button>` : '';

        const cards = branches.map((b) => {
            const place = (allOn && b.selected ? 'Activa · ' : '') + this.esc(b.ubication || 'Sin dirección');
            const turn  = this.turnLook(b.id);

            return `
            <button type="button" class="branch-card ${b.selected && !allOn ? 'branch-card-sel' : ''}" data-id="${b.id}">
                <span class="branch-card-avatar">${this.esc(this.initials(b.name))}</span>
                <span class="branch-card-text">
                    <span class="branch-card-name">${this.esc(b.name)}</span>
                    ${turn
                        ? `<span class="branch-card-place"><span class="branch-turn ${turn[0]}"><i class="branch-turn-dot"></i>${turn[1]}</span> · ${place}</span>`
                        : `<span class="branch-card-place">${place}</span>`}
                </span>
                <span class="branch-radio"><span class="branch-radio-inner"></span></span>
            </button>`;
        }).join('');

        // El punto de la píldora: el turno de la sucursal activa (con «Todas» no lleva).
        const pillTurn = allOn ? null : this.turnLook(current.id);
        const pillDot  = pillTurn ? `<i class="branch-turn-dot branch-turn ${pillTurn[0]}" title="${pillTurn[1]}"></i>` : '';

        box.innerHTML = `
            <button type="button" id="btnBranch" class="branch-pill ${multi ? '' : 'branch-pill-static'}" aria-expanded="false" ${multi ? '' : 'disabled'}>
                <span class="branch-pill-icon"><i data-lucide="${allOn ? 'layers' : 'building-2'}"></i></span>
                <span class="branch-pill-text">
                    <span class="branch-pill-label">${allOn ? 'Sucursales' : 'Sucursal'}</span>
                    <span class="branch-pill-row">${pillDot}<span class="branch-pill-name">${allOn ? 'Todas' : this.esc(current.name)}</span></span>
                </span>
                ${multi ? '<i data-lucide="chevron-down" class="branch-pill-chev"></i>' : ''}
            </button>
            ${multi ? `
            <div id="branchDropdown" class="branch-dd" hidden>
                <div class="branch-dd-head">
                    <p class="branch-dd-label">Cambiar sucursal</p>
                    <p class="branch-dd-company">${this.esc(this.data.company || '')}</p>
                </div>
                <div class="branch-dd-list">${allCard}${cards}</div>
            </div>` : ''}`;
    }

    async selectBranch(id) {
        const active = (this.data.branches || []).find((b) => b.selected);
        const target = (this.data.branches || []).find((b) => String(b.id) === String(id));
        const name   = target ? target.name : '';

        this.closeAll();
        this.branchLoader(name);

        // Desde «Todas», volver a la activa no cambia la sesión: solo apaga «Todas».
        if (active && String(active.id) === String(id)) {
            this.clearAll();
            this.branchReload(name);
            return;
        }

        const res = await this.post({ opc: 'switchBranch', id: id });

        if (!res || res.status !== 200) {
            if (window.InventoryPalette) InventoryPalette.loader.hide();
            this.alert('No se pudo cambiar de sucursal', (res && res.message) || 'Inténtalo nuevamente.');
            return;
        }

        this.clearAll();

        // Todo lo que hay en pantalla es de la sucursal anterior.
        this.branchReload(name);
    }

    /*  «Cambiando de sucursal»: el aviso de «Aplicando tema» (tailwind-theme.js)
        con el fondo de la página (solid). Tapa la recarga y sigue en la carga
        nueva hasta que el módulo pinta su contenido: no se ve la página vieja
        ni la nueva armándose por partes. */
    branchLoader(name) {
        if (window.InventoryPalette) InventoryPalette.loader.show(name, false, 'Cambiando de sucursal', true);
    }

    branchReload(name) {
        if (window.InventoryPalette) InventoryPalette.loader.carry(name, 'Cambiando de sucursal', true);
        window.location.reload();
    }

    // -- Turno de caja por sucursal --

    /*  Las páginas de caja (Pedidos y Ventas) dicen qué sucursal tiene turno,
        como la barra de alpha: { branch_id: 'open' | 'old' }, sin llave = sin
        turno (core-order › branchTurns). Cada tarjeta lo dice con su punto y la
        píldora lleva el de la sucursal activa. Sin llamar aquí, la barra no
        habla de turnos (las demás páginas no tienen caja). */
    showTurns(turns) {
        this.turns = Object.assign({}, turns || {});
        this.paintBranch();
    }

    // La sucursal de la sesión abrió o cerró su turno (orderTurn.sync): 'open', 'old' o '' = sin turno.
    setTurn(state) {
        const active = ((this.data && this.data.branches) || []).find((b) => b.selected);

        if (!this.turns || !active) return;
        if (String(this.turns[active.id] || '') === String(state || '')) return;

        if (state) this.turns[active.id] = state;
        else delete this.turns[active.id];

        this.paintBranch();
    }

    // [clase, texto] del turno de una sucursal; null si la página no habla de turnos.
    turnLook(id) {
        if (!this.turns) return null;

        return ({
            open: ['is-open', 'Turno abierto'],
            old:  ['is-old', 'Turno de otro día']
        })[this.turns[id]] || ['is-none', 'Sin turno'];
    }

    // Repinta la píldora y las tarjetas si la sesión ya llegó (antes, renderSession lo hace).
    paintBranch() {
        if (!this.data || !this.data.branches) return;

        this.renderBranch();
        this.icons();
    }

    // -- Todas las sucursales --

    /*  Una página que sabe juntar sucursales (Pedidos, Calendario) ofrece
        «Todas» en el selector. offer = { key, count } del ctrl. La elección
        vive en este navegador, por scope (las páginas que la comparten) y
        atada a key (empresa:usuario): otra cuenta en el mismo equipo no la
        hereda. Solo es para ver: la sesión sigue en su sucursal. Devuelve
        si está activa. */
    offerAll(scope, offer) {
        if (!offer || !offer.key) return false;

        let on = false;
        try { on = localStorage.getItem(Navbar.ALL_KEY + scope) === String(offer.key); } catch (e) {}

        this.all = { scope: scope, key: String(offer.key), count: Number(offer.count) || 0, on: on };

        if (this.data && this.data.branches) {
            this.renderBranch();
            this.icons();
        }

        return on;
    }

    selectAll() {
        try {
            localStorage.setItem(Navbar.ALL_KEY + this.all.scope, this.all.key);
        } catch (e) {
            this.alert('No se pudo ver todas', 'Este navegador no deja guardar la elección.');
            return;
        }

        this.closeAll();
        this.branchLoader('Todas');
        this.branchReload('Todas');
    }

    // Elegir una sucursal concreta apaga «Todas» en todas las páginas.
    clearAll() {
        try {
            Object.keys(localStorage)
                .filter((k) => k.indexOf(Navbar.ALL_KEY) === 0)
                .forEach((k) => localStorage.removeItem(k));
        } catch (e) {}
    }

    // -- Temas --

    hex(value, fallback) {
        return /^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/.test(value || '') ? value : fallback;
    }

    themeByCode(code) {
        return this.themes.find((t) => t.code === code) || null;
    }

    // Lo que se necesita de un tema, ya saneado: nada de esto llega a un
    // style="" sin pasar por aqui.
    look(theme) {
        const fb     = Navbar.THEME_FALLBACK;
        const accent = this.hex(theme.accent, fb.accent);

        return {
            code:      theme.code,
            name:      theme.name || '',
            color:     this.hex(theme.color, fb.color),
            image:     theme.tipo === 'imagen' && theme.image ? theme.image : '',
            dark:      theme.mode === 'dark',
            accent:    accent,
            primary:   this.hex(theme.primary, fb.primary),
            // Sin secundario propio, la barra sigue al acento.
            secondary: this.hex(theme.secondary, accent),
            // Sin color propio, cadena vacia: el rail sigue a la pagina.
            sidebar:   this.hex(theme.sidebar, ''),
            scheme:    Navbar.SCHEME_PAGE[theme.scheme] ? theme.scheme : 'light',
            badge:     theme.badge || ''
        };
    }

    // Barra con color (no blanca): con texto oscuro lleva .nav-tinted. Casi
    // blanco (todos los canales arriba de 235) cuenta como blanca.
    isTinted(color) {
        let hex = String(color || '').replace('#', '');
        if (hex.length === 3) hex = hex.replace(/(.)/g, '$1$1');
        if (!/^[0-9A-Fa-f]{6}$/.test(hex)) return false;

        return [0, 2, 4].some((i) => parseInt(hex.substr(i, 2), 16) < 235);
    }

    savedBar() {
        try { return JSON.parse(localStorage.getItem(Navbar.BAR_KEY) || 'null'); } catch (e) { return null; }
    }

    /* Un tema de imagen va en tres capas: el color de base (se ve mientras
       carga y queda si la foto falla), el velo y la foto. El velo va como
       box-shadow interior porque se pinta encima del fondo y debajo del
       contenido. `dark` aclara el texto de la barra y cambia de logo. */
    paintBar(bar) {
        if (!bar || !this.nav) return;

        const color = this.hex(bar.color, '#FFFFFF');

        if (bar.image) {
            this.nav.style.setProperty('background', `url("${encodeURI(bar.image)}") center/cover no-repeat, ${color}`, 'important');
            this.nav.style.setProperty('box-shadow', `inset 0 0 0 9999px ${bar.dark ? Navbar.VEIL_DARK : Navbar.VEIL_LIGHT}`, 'important');
        } else {
            this.nav.style.setProperty('background', color, 'important');
            this.nav.style.removeProperty('box-shadow');
        }

        this.nav.classList.toggle('nav-dark', !!bar.dark);
        this.nav.classList.toggle('nav-imagen', !!bar.image);
        this.nav.classList.toggle('nav-tinted', !bar.dark && !bar.image && this.isTinted(color));
    }

    // Pinta barra y pagina. Devuelve el look aplicado.
    applyTheme(code) {
        const look = this.look(this.themeByCode(code) || Navbar.THEME_FALLBACK);
        const bar  = { color: look.color, image: look.image, dark: look.dark };

        if (window.InventoryPalette) {
            const palette = {
                accent: look.accent, primary: look.primary, secondary: look.secondary, sidebar: look.sidebar, scheme: look.scheme,
                // Barra oscura sobre pagina clara: el fondo gris de themes.css.
                chrome: look.dark && look.scheme === 'light' ? 'dark' : ''
            };

            InventoryPalette.apply(palette);
            InventoryPalette.save(palette);
        }

        this.paintBar(bar);
        try { localStorage.setItem(Navbar.BAR_KEY, JSON.stringify(bar)); } catch (e) {}

        this.current = look.code;

        this.host.querySelectorAll('.nav-color-opt').forEach((el) => {
            el.classList.toggle('is-active', el.dataset.code === look.code);
        });

        const label = look.name ? 'Tema: ' + look.name : 'Tema';
        const btn   = document.getElementById('btnTheme');

        btn.title = label;
        btn.setAttribute('aria-label', label);

        return look;
    }

    /*  Los componentes de coffeeSoft se arman UNA vez con la variante de la
        pagina (clara u oscura) que habia al pintarse. Si el tema del servidor
        no coincide con el que este navegador tenia guardado -- otro equipo,
        otra cuenta en el mismo navegador -- lo ya pintado quedaria en la
        variante vieja: se recarga, una sola vez por tema para que un fallo no
        deje la pagina dando vueltas. */
    syncScheme(look) {
        const wasDark = this.darkAtLoad;
        const isDark  = document.documentElement.classList.contains('dark');

        if (wasDark === isDark) return;

        let done = '';
        try { done = sessionStorage.getItem(Navbar.RELOAD_KEY) || ''; } catch (e) { return; }
        if (done === look.code) return;

        try { sessionStorage.setItem(Navbar.RELOAD_KEY, look.code); } catch (e) { return; }
        window.location.reload();
    }

    buildThemeList() {
        const tool = document.getElementById('navThemeTool');

        // Con un solo tema no hay nada que elegir: sin boton, en vez de un menu
        // de una opcion.
        if (this.themes.length < 2) {
            tool.hidden = true;
            document.getElementById('rowTheme').hidden = true;
            return;
        }

        tool.hidden = false;
        document.getElementById('rowTheme').hidden = false;

        /* La muestra es una ventanita del tema: la barra arriba (su color, o
           la foto), la pagina abajo, el rail si trae color y el acento y el
           primario como dos botones. Asi se distinguen hasta los que comparten
           barra blanca. */
        document.getElementById('navColorList').innerHTML = this.themes.map((t) => {
            const look = this.look(t);
            const bar  = look.image
                ? `background:url('${encodeURI(look.image)}') center/cover no-repeat, ${look.color};`
                : `background:${look.color};`;

            return `
                <button type="button" class="nav-color-opt" data-code="${this.esc(look.code)}">
                    <span class="nav-color-swatch ${look.sidebar ? 'has-side' : ''}" style="background:${Navbar.SCHEME_PAGE[look.scheme]};">
                        <span class="nav-swatch-bar" style="${bar}"></span>
                        ${look.sidebar ? `<span class="nav-swatch-side" style="background:${look.sidebar};"></span>` : ''}
                        <span class="nav-swatch-acc" style="background:${look.accent};"></span>
                        <span class="nav-swatch-pri" style="background:${look.primary};"></span>
                    </span>
                    <span class="nav-color-name">${this.esc(look.name)}</span>
                    ${look.badge ? `<span class="nav-color-badge">${this.esc(look.badge)}</span>` : ''}
                    <i data-lucide="check" class="nav-color-check"></i>
                </button>`;
        }).join('');

        this.icons();
    }

    /* El cambio corre detras del aviso "Aplicando tema": primero entra el velo
       y despues se pintan los colores. Si el tema nuevo cambia de pagina clara
       a oscura (o al reves) se recarga, por lo mismo que en syncScheme(). */
    async selectTheme(code) {
        if (code === this.current) return this.closeAll();

        const wasDark = document.documentElement.classList.contains('dark');
        const theme   = this.themeByCode(code);
        const loader  = window.InventoryPalette && InventoryPalette.loader;
        const started = Date.now();

        this.closeAll();

        if (loader) {
            loader.show(theme ? theme.name : '');
            await new Promise((resolve) => setTimeout(resolve, 180));
        }

        this.applyTheme(code);

        // Si no se guarda, el tema ya se ve: solo no queda para la proxima.
        await this.post({ opc: 'theme', code: code });

        if (document.documentElement.classList.contains('dark') !== wasDark) {
            try { sessionStorage.setItem(Navbar.RELOAD_KEY, code); } catch (e) {}
            if (loader) loader.carry(theme ? theme.name : '');
            window.location.reload();
            return;
        }

        // Tiempo minimo en pantalla para que el aviso alcance a leerse.
        if (loader) setTimeout(loader.hide, Math.max(0, 750 - (Date.now() - started)));
    }

    // -- Menus --

    panels() {
        return [
            { btn: 'btnUserMenu', panel: 'userMenuDropdown' },
            { btn: 'btnTheme',    panel: 'navColorMenu' },
            { btn: 'btnNotifs',   panel: 'navNotifPanel' },
            { btn: 'btnBranch',   panel: 'branchDropdown' }
        ];
    }

    toggle(panelId) {
        this.panels().forEach((p) => {
            const btn   = document.getElementById(p.btn);
            const panel = document.getElementById(p.panel);
            if (!panel) return;

            const open = p.panel === panelId && panel.hidden;

            panel.hidden = !open;
            if (btn) btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        });
    }

    closeAll() {
        this.toggle('');
    }

    initEvents() {
        // Antes de que nada cambie el tema: con que variante se pinto la pagina.
        this.darkAtLoad = document.documentElement.classList.contains('dark');

        this.host.addEventListener('click', (e) => {
            const on = (selector) => e.target.closest(selector);

            if (on('#btnRail'))     return this.toggleRail();
            if (on('#btnUserMenu')) return this.toggle('userMenuDropdown');
            if (on('#btnTheme'))    return this.toggle('navColorMenu');
            // En el telefono el Tema se abre desde el menu del usuario.
            if (on('#rowTheme'))    return this.toggle('navColorMenu');

            const theme = on('.nav-color-opt');
            if (theme) return this.selectTheme(theme.dataset.code);
            if (on('#btnNotifs'))   return this.toggle('navNotifPanel');
            if (on('#btnBranch'))   return this.toggle('branchDropdown');
            if (on('#btnLogout'))   return this.logout();

            const branch = on('.branch-card');
            if (branch) {
                if (branch.classList.contains('branch-card-sel')) return this.closeAll();
                if (branch.dataset.all) return this.selectAll();
                return this.selectBranch(branch.dataset.id);
            }
        });

        document.addEventListener('click', (e) => {
            if (!this.host.contains(e.target)) this.closeAll();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') this.closeAll();
        });

        document.addEventListener('rail:change', () => this.paintRail());
    }

    // -- Avisos --

    swalTheme() {
        const dark = document.body.classList.contains('dark-mode');
        return { background: dark ? '#1F2A37' : '#FFFFFF', color: dark ? '#F9FAFB' : '#111827', heightAuto: false, scrollbarPadding: false };
    }

    alert(title, text) {
        if (typeof Swal === 'undefined') return window.alert(title + '\n' + text);
        Swal.fire({ ...this.swalTheme(), icon: 'error', title: title, text: text, confirmButtonText: 'Ok', confirmButtonColor: '#0A0A0A' });
    }

    logout() {
        const go = () => {
            // El menu guardado es de esta sesion: el siguiente usuario no tiene por que verlo.
            try {
                Object.keys(sessionStorage).filter((k) => k.startsWith('pro:sidebar:')).forEach((k) => sessionStorage.removeItem(k));
            } catch (e) {}

            window.location.href = this.base + '/logout.php';
        };

        this.closeAll();

        if (typeof Swal === 'undefined') return go();

        // Con ancho propio: así la medida estándar de los avisos de Pedidos
        // (order.css, mínimo 368 px de alto) no lo estira; mide lo que lleva.
        Swal.fire({
            ...this.swalTheme(),
            width:              360,
            customClass:        { popup: 'nav-swal' },
            title:              '¿Cerrar sesión?',
            text:               'Se cerrará tu sesión actual y volverás al inicio.',
            icon:               'question',
            showCancelButton:   true,
            confirmButtonText:  'Sí, cerrar sesión',
            cancelButtonText:   'Cancelar',
            confirmButtonColor: '#0A0A0A',
            cancelButtonColor:  '#9CA3AF',
            reverseButtons:     true
        }).then((result) => { if (result.isConfirmed) go(); });
    }

    // -- CSS --
    /*  Va inyectado y no en un .css aparte: la barra se entrega con un <script>,
        asi que atarle el CSS a ese script hace imposible tener uno sin el otro.

        La barra clara lleva los neutros del login y la landing (tinta #16151C,
        linea #E8E3F0, hover #F1EDF9); la oscura (.nav-dark), los de Huubie UI;
        la de color (.nav-tinted) y la de foto (.nav-imagen), tinta translucida.
        Los colores de marca salen de la rampa del SECUNDARIO del tema
        (--accent-2-*), que escribe InventoryPalette. Las superficies de los
        desplegables, de los tokens de pagina (--surface, --line, --ink) y, en
        pagina oscura, de los --dk-*.

        Letra: Lexend, con la misma escala que page.css (texto en 300 y los
        pesos un escalon abajo de los que llevaba con Inter).

        Varias reglas llevan !important: Bootstrap (las paginas de Developer lo
        cargan) trae a:hover, button y p con sus propios colores y margenes. */
    injectCSS() {
        if (document.getElementById('navbarStyles')) return;

        const css = `
            :root {
                --nav-accent:      rgb(var(--accent-2-600, 192 90 64));
                --nav-accent-tint: rgb(var(--accent-2-600, 192 90 64) / .12);
                --nav-accent-line: rgb(var(--accent-2-600, 192 90 64) / .28);
                --nav-accent-glow: rgb(var(--accent-2-600, 192 90 64) / .35);
                --nav-pop:         var(--surface, #FFFFFF);
                --nav-pop-line:    var(--line, #E5E7EB);
                --nav-pop-ink:     var(--ink, #111827);
                --nav-pop-dim:     var(--ink-dim, #6B7280);
                --nav-pop-hover:   rgb(var(--gray-100, 243 244 246));
            }
            body.dark-mode {
                --nav-pop:       var(--dk-card, #1F2A37);
                --nav-pop-line:  var(--dk-line, #374151);
                --nav-pop-ink:   var(--dk-text, #F9FAFB);
                --nav-pop-dim:   var(--dk-muted, #9CA3AF);
                --nav-pop-hover: var(--dk-hover, #1a2332);
            }

            /* Sin general.css (Empresas) el anfitrion no trae alto ni capa. */
            #menu-navbar { flex:none; z-index:50; }
            .navbar-main { background: #FFFFFF; position:relative; height:64px; min-height:64px; display:flex; align-items:center; justify-content:space-between; gap:12px; padding:0 16px; border-bottom: 1px solid rgba(232,227,240,.75);  font-family:'Lexend',system-ui,sans-serif; font-weight:300; transition:background .2s ease; }
            .navbar-main button { font-family:inherit; }
            .navbar-main [hidden] { display:none !important; }
            .navbar-main p { margin:0; }
            .navbar-main svg { flex-shrink:0; }
            .nav-left, .nav-right { display:flex; align-items:center; gap:10px; min-width:0; }
            .nav-right { flex-shrink:0; }

            /* Marca: un logo para barra clara y otro para oscura (.nav-dark) y, a su lado, la empresa. */
            .nav-brand { display:flex; align-items:center; gap:12px; text-decoration:none !important; min-width:0; border-radius:8px; }
            .nav-brand:focus-visible { outline:2px solid var(--nav-accent); outline-offset:4px; }
            .nav-logo { height:42px; width:auto; display:block; flex-shrink:0; }
            .nav-logo-dark { display:none; }
            .navbar-main.nav-dark .nav-logo-light { display:none; }
            .navbar-main.nav-dark .nav-logo-dark { display:block; }
            /* Logo de Huubie oculto (Developer › Accesos › Logo): queda la empresa sola, sin la raya. */
            .navbar-main.nav-nologo .nav-logo { display:none !important; }
            .navbar-main.nav-nologo .nav-company { padding-left:0; border-left:none; }
            .nav-logo { max-width:180px; object-fit:contain; }
            .nav-company { padding-left:12px; border-left:1px solid #E8E3F0; font-size:13px; font-weight:500; color:#6D6977; line-height:22px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; max-width:240px; }
            .nav-company:empty { display:none; }
            /* Barra oscura sobre pagina clara (tema Barra oscura, el azul; data-chrome
               lo pone InventoryPalette): sin logo y sin el nombre de la empresa
               (lista del 20/12/2026). La empresa sigue en el menu de la sucursal. */
            html[data-chrome="dark"] .navbar-main .nav-logo { display:none; }
            html[data-chrome="dark"] .navbar-main .nav-company { display:none; }

            /* root dentro de una empresa: que no se le olvide que no es la suya. */
            .nav-viewing { display:inline-flex; align-items:center; gap:6px; padding:4px 10px; border-radius:9999px; font-size:11px; font-weight:500; color:#92400E; background:#FEF3C7; border:1px solid #FDE68A; white-space:nowrap; }
            .nav-viewing svg { width:13px; height:13px; }

            /* Botones de icono redondos, como .nav-tool-btn de erp-pro. */
            .nav-tool { position:relative; }
            .nav-tool-btn { width:38px; height:38px; display:flex; align-items:center; justify-content:center; color:#6D6977 !important; border:none; background:transparent; cursor:pointer; border-radius:9999px; transition:color .15s ease, background .15s ease; }
            .nav-tool-btn svg { width:18px; height:18px; }
            .nav-tool-btn:hover { color:#16151C !important; background:#F1EDF9; }
            .nav-tool-btn:focus-visible { outline:2px solid var(--nav-accent); outline-offset:2px; }
            .nav-tool-btn[aria-expanded="true"] { color:var(--nav-accent) !important; background:var(--nav-accent-tint); }

            /* Pildora de sucursal */
            .nav-branch { position:relative; min-width:0; }
            .nav-branch:empty { display:none; }
            .branch-pill { display:flex; align-items:center; gap:10px; padding:5px 5px;  border-radius:10px; background:var(--nav-accent-tint); cursor:pointer; transition:border-color .15s ease, background .15s ease, box-shadow .15s ease; max-width:100%; }
            .branch-pill:hover { border-color:var(--nav-accent); }
            .branch-pill.branch-pill-static { cursor:default; }
            .branch-pill.branch-pill-static:hover { border-color:var(--nav-accent-line); }
            .branch-pill-icon { width:30px; height:30px; border-radius:8px; background:var(--nav-accent-tint); display:flex; align-items:center; justify-content:center; color:var(--nav-accent); flex-shrink:0; }
            .branch-pill-icon svg { width:17px; height:17px; }
            .branch-pill-text { display:flex; flex-direction:column; align-items:flex-start; line-height:1.2; min-width:0; }
            .branch-pill-label { font-size:9px; text-transform:uppercase; letter-spacing:.14em; color:#94A3B8; font-weight:500; }
            .branch-pill-name { font-size:13px; font-weight:600; color:#16151C; max-width:150px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            .branch-pill-chev { width:16px; height:16px; color:#6D6977; transition:transform .2s ease; }
            #btnBranch[aria-expanded="true"] .branch-pill-chev { transform:rotate(180deg); }

            /* Desplegables: una sola piel para los tres. */
            .branch-dd, .nav-panel, .nav-dropdown { position:absolute; right:0; top:calc(100% + 10px); background:var(--nav-pop); border:1px solid var(--nav-pop-line); border-radius:14px; box-shadow:0 16px 40px rgba(17,24,39,.16); z-index:60; color:var(--nav-pop-ink); text-align:left; }
            body.dark-mode .branch-dd, body.dark-mode .nav-panel, body.dark-mode .nav-dropdown { box-shadow:0 16px 40px rgba(0,0,0,.45); }
            .nav-dd-label { padding:8px 10px 4px; font-size:10px; text-transform:uppercase; letter-spacing:.12em; color:var(--nav-pop-dim); font-weight:600; }

            .branch-dd { width:300px; }
            .branch-dd-head { padding:12px 14px 10px; border-bottom:1px solid var(--nav-pop-line); }
            .branch-dd-label { font-size:10px; text-transform:uppercase; letter-spacing:.12em; color:var(--nav-accent); font-weight:600; }
            .branch-dd-company { font-size:11px; color:var(--nav-pop-dim); margin-top:2px !important; }
            .branch-dd-list { padding:8px; display:flex; flex-direction:column; gap:6px; max-height:320px; overflow-y:auto; }
            .branch-card { width:100%; display:flex; align-items:center; gap:10px; padding:8px 10px; border:1px solid var(--nav-pop-line); border-radius:10px; background:transparent; cursor:pointer; text-align:left; transition:border-color .15s ease, background .15s ease; }
            .branch-card:hover { border-color:var(--nav-accent-line); background:var(--nav-accent-tint); }
            .branch-card-sel { background:var(--nav-accent-tint); border-color:var(--nav-accent); }
            .branch-card-avatar { width:28px; height:28px; border-radius:9999px; display:flex; align-items:center; justify-content:center; font-weight:600; font-size:10px; letter-spacing:.5px; color:#FFFFFF; flex-shrink:0; background:linear-gradient(135deg, rgb(var(--accent-2-700, 168 74 51)) 0%, rgb(var(--accent-2-500, 200 105 76)) 100%); }
            .branch-card-text { flex:1; min-width:0; display:flex; flex-direction:column; }
            .branch-card-name { font-size:13px; font-weight:600; color:var(--nav-pop-ink); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            .branch-card-place { font-size:11px; color:var(--nav-pop-dim); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            .branch-radio { width:16px; height:16px; border-radius:9999px; border:2px solid var(--nav-pop-line); display:flex; align-items:center; justify-content:center; flex-shrink:0; }
            .branch-card-sel .branch-radio { border-color:var(--nav-accent); }
            .branch-radio-inner { width:7px; height:7px; border-radius:9999px; background:var(--nav-accent); opacity:0; }
            .branch-card-sel .branch-radio-inner { opacity:1; }
            .branch-card-all .branch-card-avatar svg { width:14px; height:14px; }

            /* Turno de la sucursal (showTurns): verde abierto, terracota de otro
               día, gris sin turno, igual que el selector de la captura de Pedidos.
               Solo el abierto late, despacio. */
            .branch-pill-row { display:flex; align-items:center; gap:6px; min-width:0; max-width:100%; }
            .branch-turn { display:inline-flex; align-items:center; gap:5px; font-weight:500; }
            .branch-turn.is-open { color:#047857; }
            .branch-turn.is-old  { color:#A84A33; }
            .branch-turn.is-none { color:var(--nav-pop-dim); }
            .branch-turn-dot { width:6px; height:6px; border-radius:9999px; background:currentColor; flex-shrink:0; font-style:normal; }
            .branch-turn.is-open .branch-turn-dot, .branch-turn-dot.is-open { box-shadow:0 0 0 2px rgba(16,185,129,.20); animation:branchTurnPulse 2.4s ease-in-out infinite; }
            .branch-turn-dot.branch-turn { width:7px; height:7px; }
            .branch-turn-dot.is-none { color:#9CA3AF; }
            @keyframes branchTurnPulse { 0%, 100% { opacity:1; } 50% { opacity:.35; } }
            @media (prefers-reduced-motion: reduce) { .branch-turn-dot { animation:none !important; } }
            body.dark-mode .branch-turn.is-open { color:#6EE7B7; }
            body.dark-mode .branch-turn.is-old  { color:#EE937A; }

            /* Selector de temas (el de inventory). La muestra es una ventanita
               del tema: la barra arriba (su color, o la foto si el tema es de
               imagen), la pagina abajo, el rail si trae color y el acento y el
               primario como dos botones. El filo va en ::after para quedar
               encima de la foto. */
            .nav-color-menu { width:260px; padding:6px; }
            .nav-color-opt { width:100%; display:flex; align-items:center; gap:10px; padding:8px 10px; border:none; border-radius:10px; background:transparent; cursor:pointer; text-align:left; transition:background .15s ease; }
            .nav-color-opt:hover { background:var(--nav-pop-hover); }
            .nav-color-opt.is-active { background:var(--nav-accent-tint); }
            .nav-color-swatch { position:relative; width:30px; height:22px; border-radius:6px; overflow:hidden; flex-shrink:0; }
            .nav-color-swatch::after { content:""; position:absolute; inset:0; border-radius:inherit; box-shadow:inset 0 0 0 1px rgba(15,23,42,.16); pointer-events:none; }
            body.dark-mode .nav-color-swatch::after { box-shadow:inset 0 0 0 1px rgba(255,255,255,.18); }
            .nav-swatch-bar { position:absolute; left:0; right:0; top:0; height:7px; }
            .nav-swatch-acc, .nav-swatch-pri { position:absolute; bottom:4px; height:5px; border-radius:3px; }
            .nav-swatch-acc { left:4px; width:12px; }
            .nav-swatch-pri { right:4px; width:7px; }
            .nav-swatch-side { position:absolute; left:0; top:7px; bottom:0; width:6px; }
            .nav-color-swatch.has-side .nav-swatch-acc { left:9px; width:9px; }
            .nav-color-name { font-size:13px; font-weight:500; color:var(--nav-pop-ink); flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
            .nav-color-badge { font-size:8.5px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; padding:2px 6px; border-radius:9999px; background:#7AAB20; color:#FFFFFF; flex-shrink:0; }
            .nav-color-check { width:16px; height:16px; color:var(--nav-accent); opacity:0; flex-shrink:0; }
            .nav-color-opt.is-active .nav-color-check { opacity:1; }

            /* Rail. El boton cae sobre la columna del rail: con el padding de
               16px de la barra, -5px lo centra en sus 60px. Icono de a donde
               se va. En movil el rail es la barra al pie
               (<= 640px, MOVIL de sidebar.js) y no hay que expandir. */
            .nav-rail-btn { margin-left:-5px; flex-shrink:0; }
            /* aria-expanded es el rail, no un desplegable: no se tiñe. */
            .nav-rail-btn[aria-expanded="true"] { color:#6D6977 !important; background:transparent; }
            .nav-rail-btn[aria-expanded="true"]:hover { color:#16151C !important; background:#F1EDF9; }
            .navbar-main.nav-dark .nav-rail-btn[aria-expanded="true"] { color:#CBD5E1 !important; background:transparent; }
            .navbar-main.nav-dark .nav-rail-btn[aria-expanded="true"]:hover { color:#FFFFFF !important; background:rgba(255,255,255,.10); }
            .nav-rail-to-open, .nav-rail-to-close { display:flex; }
            .nav-rail-to-close { display:none; }
            html.rail-open .nav-rail-to-open { display:none; }
            html.rail-open .nav-rail-to-close { display:flex; }
            @media (max-width: 640px) { .navbar-main .nav-rail-btn { display:none !important; } }

            /* Notificaciones */
            .nav-tool-btn { position:relative; }
            .nav-count { position:absolute; top:3px; right:3px; min-width:16px; height:16px; padding:0 4px; border-radius:9999px; background:#DC2626; color:#FFFFFF; font-size:10px; font-weight:600; line-height:16px; text-align:center; }
            .nav-notif-panel { width:300px; padding:6px; }
            .nav-notif { display:flex; align-items:flex-start; gap:10px; padding:10px; border-radius:10px; text-decoration:none !important; transition:background .15s ease; }
            .nav-notif:hover { background:var(--nav-pop-hover); }
            .nav-notif-ico { width:32px; height:32px; border-radius:10px; flex-shrink:0; display:flex; align-items:center; justify-content:center; background:var(--nav-accent-tint); color:var(--nav-accent); }
            .nav-notif-ico svg { width:16px; height:16px; }
            .nav-notif-text { display:flex; flex-direction:column; min-width:0; line-height:1.35; }
            .nav-notif-text b { font-size:13px; font-weight:600; color:var(--nav-pop-ink); }
            .nav-notif-text small { font-size:12px; color:var(--nav-pop-dim); }

            /* Usuario */
            .nav-user { position:relative; }
            .nav-user-pill { display:flex; align-items:center; gap:10px; padding:4px 8px 4px 8px;  border-radius:8px; background:transparent; cursor:pointer; transition:background .15s ease, border-color .15s ease; }
            .nav-user-pill:hover { background:#F1EDF9; border-color:#E8E3F0; }
            .nav-avatar, .nav-head-avatar { border-radius:9999px; background:#9CA3AF; display:flex; align-items:center; justify-content:center; color:#FFFFFF; font-weight:600; flex-shrink:0; overflow:hidden; }
            .nav-avatar { width:36px; height:36px; font-size:12.5px; }
            .nav-head-avatar { width:46px; height:46px; font-size:15px; }
            .nav-avatar img, .nav-head-avatar img { width:100%; height:100%; object-fit:cover; }
            .nav-avatar svg { width:18px; height:18px; }
            .nav-user-text { display:flex; flex-direction:column; align-items:flex-start; line-height:1.2; }
            .nav-user-name { font-size:13px; font-weight:500; color:#16151C; white-space:nowrap; max-width:170px; overflow:hidden; text-overflow:ellipsis; }
            .nav-user-rol { font-size:11px; color:#6D6977; }
            .nav-user-rol:empty { display:none; }
            .nav-chevron { width:16px; height:16px; color:#6D6977; transition:transform .2s ease; }
            #btnUserMenu[aria-expanded="true"] .nav-chevron { transform:rotate(180deg); }

            .nav-dropdown { width:280px; overflow:hidden; }
            .nav-user-head { display:flex; align-items:center; gap:12px; padding:16px; }
            .nav-head-text { flex:1; min-width:0; }
            .nav-head-name { font-size:15px; font-weight:600; color:var(--nav-pop-ink); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            .nav-dropdown .nav-user-rol { color:var(--nav-pop-dim); }
            .nav-head-email { font-size:12.5px; color:var(--nav-pop-dim); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
            .nav-divider { height:1px; background:var(--nav-pop-line); }
            .nav-menu { padding:8px; }
            .nav-menu-row { width:100%; display:flex; align-items:center; gap:10px; padding:10px 12px; border:none; border-radius:10px; background:transparent; color:var(--nav-pop-ink) !important; font-size:14px; font-weight:500; text-align:left; text-decoration:none !important; cursor:pointer; transition:background .15s ease; }
            .nav-menu-row svg { width:16px; height:16px; color:var(--nav-pop-dim); }
            .nav-menu-row:hover { background:var(--nav-pop-hover); }
            .nav-only-compact { display:none; }
            .nav-logout { padding:12px; }
            .nav-logout-btn { width:100%; display:flex; align-items:center; justify-content:center; gap:8px; padding:11px; border:1px solid var(--nav-pop-line); color:#DC2626; border-radius:12px; font-weight:500; font-size:14px; background:transparent; cursor:pointer; transition:background .15s ease, border-color .15s ease; }
            .nav-logout-btn svg { width:16px; height:16px; }
            .nav-logout-btn:hover { background:rgba(220,38,38,.08); border-color:rgba(220,38,38,.35); }
            body.dark-mode .nav-logout-btn { color:#F87171; }

            /* ── Barra oscura (mode: dark), con los tonos de Huubie UI. El fondo
               lo pone paintBar() en linea con el color del tema. ── */
            .navbar-main.nav-dark { background:#141D2B; border-bottom-color:#374151; }
            .navbar-main.nav-dark .nav-company { border-left-color:rgba(255,255,255,.15); }
            .navbar-main.nav-dark .nav-company,
            .navbar-main.nav-dark .nav-user-name,
            .navbar-main.nav-dark .branch-pill-name { color:#F8FAFC; }
            .navbar-main.nav-dark .nav-user-pill .nav-user-rol,
            .navbar-main.nav-dark .branch-pill-label { color:rgba(255,255,255,.62); }
            .navbar-main.nav-dark .nav-chevron,
            .navbar-main.nav-dark .branch-pill-chev { color:#CBD5E1; }
            .navbar-main.nav-dark .nav-user-pill { border-left-color:rgba(255,255,255,.15); }
            .navbar-main.nav-dark .nav-user-pill:hover { background:rgba(255,255,255,.08); border-color:rgba(255,255,255,.15); }
            .navbar-main.nav-dark .nav-avatar { box-shadow:0 0 0 1px rgba(255,255,255,.25); }
            .navbar-main.nav-dark .branch-pill { background:rgba(255,255,255,.08); border-color:rgba(255,255,255,.18); }
            .navbar-main.nav-dark .branch-pill:not(.branch-pill-static):hover { background:rgba(255,255,255,.14); border-color:rgba(255,255,255,.30); }
            .navbar-main.nav-dark .branch-pill-icon { background:rgba(255,255,255,.14); color:#FFFFFF; }
            .navbar-main.nav-dark .nav-tool-btn { color:#CBD5E1 !important; }
            .navbar-main.nav-dark .nav-tool-btn:hover,
            .navbar-main.nav-dark .nav-tool-btn[aria-expanded="true"] { color:#FFFFFF !important; background:rgba(255,255,255,.10); }

            /* ── Barra clara con color (rosa, menta...): los grises de la barra
               blanca se pierden sobre un color; aqui van en tinta translucida. ── */
            .navbar-main.nav-tinted { border-bottom-color:rgba(17,24,39,.10); }
            .navbar-main.nav-tinted .nav-company { border-left-color:rgba(17,24,39,.14); color:rgba(17,24,39,.72); }
            .navbar-main.nav-tinted .nav-user-pill .nav-user-rol,
            .navbar-main.nav-tinted .branch-pill-label { color:rgba(17,24,39,.72); }
            .navbar-main.nav-tinted .nav-chevron,
            .navbar-main.nav-tinted .branch-pill-chev { color:rgba(17,24,39,.78); }
            .navbar-main.nav-tinted .nav-tool-btn { color:rgba(17,24,39,.78) !important; }
            .navbar-main.nav-tinted .nav-tool-btn:hover,
            .navbar-main.nav-tinted .nav-tool-btn[aria-expanded="true"] { color:#111827 !important; background:rgba(255,255,255,.45); }
            .navbar-main.nav-tinted .nav-user-pill:hover { background:rgba(255,255,255,.40); border-color:rgba(17,24,39,.10); }
            .navbar-main.nav-tinted .nav-avatar { box-shadow:0 0 0 2px rgba(255,255,255,.70); }
            .navbar-main.nav-tinted .branch-pill { background:rgba(255,255,255,.22); border-color:rgba(255,255,255,.40); }
            .navbar-main.nav-tinted .branch-pill:not(.branch-pill-static):hover { background:rgba(255,255,255,.34); border-color:rgba(255,255,255,.60); }
            .navbar-main.nav-tinted .branch-pill-icon { background:rgba(255,255,255,.32); color:rgba(17,24,39,.78); }

            /* ── Barra con imagen: el velo es flojo para que la foto se vea; lo
               que hace legible el texto es esta sombra. ── */
            .navbar-main.nav-imagen .nav-company,
            .navbar-main.nav-imagen .nav-user-name,
            .navbar-main.nav-imagen .branch-pill-name { text-shadow:0 1px 3px rgba(0,0,0,.55); }
            .navbar-main.nav-imagen:not(.nav-dark) .nav-company,
            .navbar-main.nav-imagen:not(.nav-dark) .nav-user-name,
            .navbar-main.nav-imagen:not(.nav-dark) .branch-pill-name { text-shadow:0 1px 3px rgba(255,255,255,.85); }
            .navbar-main.nav-imagen .nav-tool-btn { background:rgba(255,255,255,.14); }
            .navbar-main.nav-imagen.nav-dark .nav-tool-btn { background:rgba(0,0,0,.18); }

            /* ── Telefono (< 768px): quedan el logo sin la empresa, la sucursal
               (sin icono ni flecha) y el avatar. Empresas y Tema pasan al menu
               del usuario. Los desplegables van a lo ancho de la pantalla para
               no salirse por la izquierda. ── */
            @media (max-width: 767.98px) {
                .navbar-main { padding:0 10px; gap:8px; }
                .nav-rail-btn { margin-left:1px; }
                .nav-right { gap:6px; flex-shrink:1; }
                .navbar-main .nav-company,
                .navbar-main .nav-viewing span,
                .navbar-main .nav-hide-compact,
                .navbar-main .branch-pill-label,
                .navbar-main .branch-pill-icon,
                .navbar-main .nav-user-text,
                .navbar-main .nav-chevron { display:none !important; }
                .nav-viewing { padding:6px; }
                .nav-only-compact:not([hidden]) { display:flex; }
                .branch-pill { padding:7px 10px; }
                .branch-pill-name { font-size:12.5px; max-width:120px; }
                .nav-user-pill, .nav-user-pill:hover { padding:0; border:none; background:transparent; }
                .nav-tool { position:static; }
                .nav-branch { position:static; }
                .nav-user { position:static; }
                .branch-dd, .nav-panel, .nav-dropdown { position:fixed; left:10px; right:10px; top:70px; width:auto; }
            }

            /* ── Aviso «¿Cerrar sesión?» ──
               Letra del alertBox del framework: titulo 14, texto 12, botones 12.
               compact.css pone 1.1rem / .85rem / .8rem con !important. */
            .swal2-popup.nav-swal .swal2-title { font-size:14px !important; font-weight:700; }
            .swal2-popup.nav-swal .swal2-html-container { font-size:12px !important; }
            .swal2-popup.nav-swal .swal2-confirm,
            .swal2-popup.nav-swal .swal2-cancel { font-size:12px !important; font-weight:700; }`;

        const tag = document.createElement('style');

        tag.id = 'navbarStyles';
        tag.textContent = css;
        document.head.appendChild(tag);
    }
}

// Arranca en cuanto se carga el script (va al final del body, cuando
// #menu-navbar ya existe): la sesion se pide antes que lo del modulo.
(() => {
    const navbar = new Navbar();

    if (document.getElementById('menu-navbar')) navbar.init();
    else document.addEventListener('DOMContentLoaded', () => navbar.init());

    window.navbar = navbar;
})();
