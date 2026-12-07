/*  Kiosco de autocobro (K1) · lo que ve y toca el cliente en kiosco.php.

    Flujo: Portada → ¿Aquí o para llevar? → Menú (categorías con foto, tarjetas,
    producto a pantalla completa) → Mi orden → Confirmar → Ticket con número.

    El kiosco NO cobra: «Confirmar pedido» manda addKioskOrder (ctrl-kiosco.php),
    que guarda la orden por cobrar y devuelve el número de llamado y el folio K.
    Se imprime el ticket (con el folio en código de barras) y el cliente paga
    en caja: Ventas › «Ticket del kiosco» lo abre y lo cobra.

    Tiempos: 2 min sin tocar la pantalla → «¿Sigues ahí?» con 15 s para responder;
    20 s después del ticket vuelve sola a la portada.

    ?noprint=1 en el enlace: no manda a la impresora (para probar en una PC). */

(() => {
    const API      = document.body.dataset.api;
    const TOKEN    = document.body.dataset.token;
    const NOPRINT  = new URLSearchParams(location.search).get('noprint') === '1';
    const IDLE_MS  = 120000;
    const IDLE_SEC = 15;
    const DONE_SEC = 20;
    const MAX_LINES = 40;
    const MAX_QTY   = 99;

    // La raíz del sitio vista desde esta página (pro/app/order/): «/» en producción, «/huubie/» en local.
    const ROOT = new URL('../../../', location.href).pathname;

    // -- Utilidades --

    const money = (n) => '$' + Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const esc   = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const ic    = (name) => `<i data-lucide="${name}"></i>`;
    const paint = () => { if (window.lucide) lucide.createIcons(); };
    const clamp = (n, a, b) => Math.max(a, Math.min(b, n));

    // -- Repintar sin parpadeo --
    // Borrar y volver a crear la pantalla en cada toque recargaba las fotos y repetía las
    // animaciones de entrada (el «flashazo»). morph() compara el HTML nuevo con lo que ya
    // está y cambia solo lo distinto: la misma foto, la misma ventana, el mismo scroll.

    function morph(box, html) {
        const tpl = document.createElement('template');
        tpl.innerHTML = html;
        morphChildren(box, tpl.content);
    }

    function morphChildren(from, to) {
        const olds = [...from.childNodes];
        const news = [...to.childNodes];

        news.forEach((nb, i) => {
            if (olds[i]) morphNode(olds[i], nb);
            else from.appendChild(nb);
        });

        for (let i = news.length; i < olds.length; i++) olds[i].remove();
    }

    function morphNode(a, b) {
        // Icono ya pintado por Lucide (svg) contra el mismo icono por pintar (<i>): se queda el svg.
        if (a.nodeName === 'svg' && b.nodeName === 'I' && b.dataset.lucide && a.getAttribute('data-lucide') === b.dataset.lucide) return;

        if (a.nodeType !== b.nodeType || a.nodeName !== b.nodeName) return a.replaceWith(b);

        if (a.nodeType !== 1) {
            if (a.nodeValue !== b.nodeValue) a.nodeValue = b.nodeValue;
            return;
        }

        // La misma foto se queda tal cual, aunque haya pasado a la copia de huubie.com.mx.
        if (a.nodeName === 'IMG' && a.dataset.src && a.dataset.src === b.dataset.src) return;

        [...a.attributes].forEach((at) => { if (!b.hasAttribute(at.name)) a.removeAttribute(at.name); });
        [...b.attributes].forEach((at) => { if (a.getAttribute(at.name) !== at.value) a.setAttribute(at.name, at.value); });

        morphChildren(a, b);
    }

    async function post(data) {
        try {
            const res = await fetch(API, { method: 'POST', body: new URLSearchParams({ k: TOKEN, ...data }) });
            return await res.json();
        } catch (e) {
            return { status: 0, message: 'Se perdió la conexión. Intenta de nuevo o pide en caja.' };
        }
    }

    /*  Foto que no carga: un intento contra huubie.com.mx (las fotos viven allá) y
        luego se quita; queda el icono de la categoría que está detrás. */
    document.addEventListener('error', (e) => {
        const img = e.target;
        if (!img || img.tagName !== 'IMG' || !img.dataset.src) return;

        const path = img.dataset.src;

        if (!img.dataset.retry && path.charAt(0) === '/' && location.hostname !== 'huubie.com.mx') {
            // Una vez: la copia de producción (en local muchas fotos solo viven allá).
            img.dataset.retry = '1';
            img.src = 'https://huubie.com.mx' + path;
            return;
        }

        img.remove();
    }, true);

    // Icono de la categoría: el elegido en Catálogo › Categorías o, si no hay, uno por el nombre.
    function catIcon(cat) {
        if (cat && /^[a-z0-9-]{2,40}$/.test(cat.icon || '')) return cat.icon;

        const n = String((cat && cat.name) || '').toLowerCase();
        const map = [
            [/pastel|cake|leches/, 'cake'], [/postre|cheese|flan|individual|rebanada/, 'cake-slice'],
            [/galleta/, 'cookie'], [/pan|bolillo|concha/, 'croissant'], [/bebida|caf|jugo|refresco/, 'cup-soda'],
            [/bocadillo|salad|sandwich|torta/, 'sandwich'], [/chocolate|dulce/, 'candy'], [/decora|accesor|topper|vela/, 'party-popper'],
            [/charola/, 'package']
        ];
        const hit = map.find(([re]) => re.test(n));

        return hit ? hit[1] : 'utensils';
    }

    // Las rutas llegan desde la raíz («/pro_files/...»); se piden desde la raíz real del sitio.
    const local = (path) => (path && path.charAt(0) === '/' ? ROOT + path.slice(1) : path);
    const imgTag = (path) => `<img src="${esc(local(path))}" data-src="${esc(path)}" alt="" draggable="false">`;

    // Foto con el icono de la categoría detrás.
    function photo(p, cls = '') {
        const icon = catIcon(D.cats.get(p.category_id));
        const img  = p.image ? imgTag(p.image) : '';

        return `<div class="k-ph ${cls}${img ? '' : ' is-empty'}">${ic(icon)}${img}</div>`;
    }

    function logoHtml() {
        const k    = D.kiosk;
        const init = esc(String(k.name || '?').charAt(0).toUpperCase());
        const img  = k.logo ? imgTag(k.logo) : '';

        return `<div class="k-logo"><i>${init}${img}</i><div><b>${esc(k.name)}</b><span>${esc(k.branch)}</span></div></div>`;
    }

    // -- Código de barras Code 128 (juego B) del folio: lo lee el escáner de la caja --

    const C128 = ['212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213', '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132', '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211', '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313', '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331', '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111', '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214', '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111', '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141', '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141', '114131', '311141', '411131', '211412', '211214', '211232', '2331112'];

    function barcode(text) {
        const codes = [104];

        for (const ch of String(text)) {
            const v = ch.charCodeAt(0) - 32;
            if (v < 0 || v > 94) return '';
            codes.push(v);
        }

        const sum = codes.slice(1).reduce((acc, v, i) => acc + v * (i + 1), 104);
        codes.push(sum % 103, 106);

        let x = 10;
        const bars = [];

        codes.forEach((c) => {
            const p = C128[c];

            for (let i = 0; i < p.length; i++) {
                const w = Number(p[i]);
                if (i % 2 === 0) bars.push(`<rect x="${x}" y="0" width="${w}" height="60"/>`);
                x += w;
            }
        });

        return `<svg class="bar" viewBox="0 0 ${x + 10} 60" preserveAspectRatio="none" shape-rendering="crispEdges" xmlns="http://www.w3.org/2000/svg">${bars.join('')}</svg>`;
    }

    // -- Datos del kiosco --

    const D = { kiosk: {}, categories: [], products: [], byId: new Map(), cats: new Map() };

    // -- Kiosk --

    const Kiosk = {
        timers: {},

        async init() {
            this.root   = document.getElementById('kRoot');
            this.$scr   = document.getElementById('kScreen');
            this.$layer = document.getElementById('kLayer');
            this.$toast = document.getElementById('kToastBox');

            this.fit();
            window.addEventListener('resize', () => this.fit());

            this.root.addEventListener('click', (e) => {
                const btn = e.target.closest('[data-act]');
                if (!btn || !this.root.contains(btn) || btn.disabled) return;
                this.act(btn.dataset.act, btn.dataset.arg, btn);
            });

            // Cualquier toque reinicia la cuenta de inactividad.
            this.root.addEventListener('pointerdown', () => { if (this.s && this.s.layer !== 'idle') this.armIdle(); });

            // Sin menú del botón derecho ni zoom con dos dedos: es una pantalla táctil.
            document.addEventListener('contextmenu', (e) => e.preventDefault());

            this.s = this.fresh();
            await this.load();
        },

        // La pantalla se dibuja a 1080 × 1920 y se escala a la ventana.
        fit() {
            const s = Math.min(window.innerWidth / 1080, window.innerHeight / 1920);
            this.root.style.transform = `translate(-50%, -50%) scale(${s})`;
        },

        async load() {
            this.$scr.innerHTML = `<div class="k-screen" style="justify-content:center;align-items:center"><div class="k-spin"></div></div>`;

            const data = await post({ opc: 'getCatalog' });

            if (!data || data.status != 200) {
                this.$scr.innerHTML = this.offline((data && data.message) || 'No pudimos cargar el menú.');
                paint();
                this.timers.retry = setTimeout(() => this.load(), 30000);
                return;
            }

            D.kiosk      = data.kiosk || {};
            D.categories = data.categories || [];
            D.products   = data.products || [];
            D.byId       = new Map(D.products.map((p) => [p.id, p]));
            D.cats       = new Map(D.categories.map((c) => [c.id, c]));

            if (!data.open) {
                this.$scr.innerHTML = this.offline('El kiosco está fuera de servicio por ahora. Pide tu orden en caja.');
                paint();
                this.timers.retry = setTimeout(() => this.load(), 60000);
                return;
            }

            this.reset();
        },

        offline(text) {
            return `
            <div class="k-screen k-where" style="justify-content:center;text-align:center">
                <div class="k-dialog" style="margin:0 auto;box-shadow:var(--shadow)">
                    <div class="big-ic warn">${ic('store')}</div>
                    <h2>Pide en caja</h2>
                    <p>${esc(text)}</p>
                </div>
            </div>`;
        },

        fresh() {
            return { screen: 'attract', service: null, cat: D.categories[0] ? D.categories[0].id : 0, cart: [], layer: null, sheet: null, order: null, sending: false, error: '' };
        },

        reset() {
            Object.keys(this.timers).forEach((k) => this.stop(k));
            this.s = this.fresh();
            this.layer(null);
            this.go('attract');
        },

        // -- Tiempos --

        stop(name) {
            clearTimeout(this.timers[name]);
            clearInterval(this.timers[name]);
            delete this.timers[name];
        },

        armIdle() {
            this.stop('idle');
            if (['attract', 'done'].includes(this.s.screen) || this.s.sending) return;
            this.timers.idle = setTimeout(() => this.idleNow(), IDLE_MS);
        },

        idleNow() {
            if (['attract', 'done'].includes(this.s.screen) || this.s.sending) return;

            this.stop('idle');
            this.s.idleLeft = IDLE_SEC;
            this.layer('idle');

            this.timers.idleCount = setInterval(() => {
                this.s.idleLeft--;
                const el = this.root.querySelector('#kIdleCount');
                if (el) el.textContent = this.s.idleLeft;
                if (this.s.idleLeft <= 0) this.reset();
            }, 1000);
        },

        // -- Pintado --

        go(screen) {
            ['slides', 'print', 'done', 'toast'].forEach((k) => this.stop(k));

            this.$toast.innerHTML = '';
            this.s.screen = screen;
            this.$scr.innerHTML = this['v_' + screen]();
            this.$scr.firstElementChild.classList.add('enter');
            paint();

            if (this['after_' + screen]) this['after_' + screen]();

            this.armIdle();
        },

        // Repinta sin animación y sin perder el scroll de las listas (morph: solo cambia lo distinto).
        refresh() {
            this.keepScroll(this.$scr, () => { morph(this.$scr, this['v_' + this.s.screen]()); });
            paint();
        },

        layer(name) {
            if (this.s.layer === 'idle' && name !== 'idle') this.stop('idleCount');

            this.s.layer = name;

            if (!name) {
                this.$layer.innerHTML = '';
                return;
            }

            const center = name !== 'product';
            const html   = `<div class="k-layer${center ? ' center' : ''}">${this['l_' + name]()}</div>`;

            // Con una capa ya abierta (elegir una opción, teclear, pasar de un aviso a otro) se
            // actualiza en su lugar: el fondo oscuro y la ventana no vuelven a entrar.
            this.keepScroll(this.$layer, () => {
                if (this.$layer.firstElementChild) morph(this.$layer, html);
                else this.$layer.innerHTML = html;
            });
            paint();
        },

        keepScroll(box, fn) {
            const saved = {};
            box.querySelectorAll('[data-keep]').forEach((el) => { saved[el.dataset.keep] = el.scrollTop; });
            fn();
            box.querySelectorAll('[data-keep]').forEach((el) => { if (saved[el.dataset.keep] != null) el.scrollTop = saved[el.dataset.keep]; });
        },

        toast(text) {
            this.$toast.innerHTML = `<div class="k-toast">${ic('circle-check-big')} ${esc(text)}</div>`;
            paint();
            this.stop('toast');
            this.timers.toast = setTimeout(() => { this.$toast.innerHTML = ''; }, 2300);
        },

        bump() {
            const bag = this.$scr.querySelector('.k-bag');
            if (!bag) return;
            bag.classList.remove('bump');
            void bag.offsetWidth;
            bag.classList.add('bump');
        },

        // -- Acciones --

        act(a, arg, el) {
            const s = this.s;
            const d = el && el.dataset.d ? Number(el.dataset.d) : 0;

            switch (a) {
                case 'start':      return this.go('where');
                case 'home':       return this.reset();
                case 'service':    s.service = arg; return this.go('menu');
                case 'toggleMode': s.service = s.service === 'here' ? 'togo' : 'here'; return s.layer === 'product' ? this.layer('product') : this.refresh();
                case 'cat':        s.cat = Number(arg); this.refresh(); this.$scr.querySelector('.k-catalog').scrollTop = 0; return;
                case 'open':       s.sheet = { id: Number(arg), qty: 1 }; return this.layer('product');
                case 'quick':      return this.add(Number(arg), 1);
                case 'sheetQty':   s.sheet.qty = clamp(s.sheet.qty + d, 1, MAX_QTY); return this.layer('product');
                case 'sheetAdd':   this.layer(null); return this.add(s.sheet.id, s.sheet.qty);
                case 'closeLayer': return this.layer(null);
                case 'cart':       this.layer(null); return this.go('cart');
                case 'menu':       return this.go('menu');
                case 'lineQty':    return this.lineQty(Number(arg), d);
                case 'askCancel':  return s.cart.length ? this.layer('cancel') : this.reset();
                case 'confirm':    return this.confirm();
                case 'stay':       this.layer(null); return this.armIdle();
            }
        },

        // -- Orden --

        items() { return this.s.cart.reduce((n, l) => n + l.qty, 0); },
        total() { return Math.round(this.s.cart.reduce((n, l) => n + D.byId.get(l.id).price * l.qty, 0) * 100) / 100; },
        countOf(id) { const l = this.s.cart.find((x) => x.id === id); return l ? l.qty : 0; },

        add(id, qty) {
            const p = D.byId.get(id);
            if (!p) return;

            const line = this.s.cart.find((l) => l.id === id);

            if (!line && this.s.cart.length >= MAX_LINES) return this.toast(`Hasta ${MAX_LINES} productos distintos por orden`);

            if (line) line.qty = clamp(line.qty + qty, 1, MAX_QTY);
            else this.s.cart.push({ id, qty: clamp(qty, 1, MAX_QTY) });

            this.refresh();
            this.bump();
            this.toast(`${qty > 1 ? qty + '× ' : ''}${p.name} · agregado`);
        },

        lineQty(id, d) {
            const line = this.s.cart.find((l) => l.id === id);
            if (!line) return;

            line.qty = clamp(line.qty + d, 0, MAX_QTY);
            if (line.qty <= 0) this.s.cart = this.s.cart.filter((l) => l !== line);

            if (!this.s.cart.length) return this.go('menu');

            this.refresh();
        },

        async confirm() {
            const s = this.s;
            if (s.sending || !s.cart.length) return;

            s.sending = true;
            this.stop('idle');
            this.layer('sending');

            const data = await post({
                opc:     'addKioskOrder',
                service: s.service || 'togo',
                lines:   JSON.stringify(s.cart.map((l) => ({ id: l.id, qty: l.qty }))),
                website: ''
            });

            s.sending = false;

            if (!data || data.status != 200 || !data.order) {
                s.error = (data && data.message) || 'No se pudo enviar tu orden. Intenta otra vez.';
                this.layer('error');
                return this.armIdle();
            }

            s.order = data.order;
            this.layer(null);
            this.go('done');
        },

        // ============================================================
        // Pantallas
        // ============================================================

        modeChip() {
            const here = this.s.service === 'here';
            return `<button class="k-chip" data-act="toggleMode">${ic(here ? 'utensils' : 'shopping-bag')} ${here ? 'Comer aquí' : 'Para llevar'}</button>`;
        },

        v_attract() {
            const slides = D.products.filter((p) => p.image).slice(0, 6);

            return `
            <div class="k-screen k-attract" data-act="start">
                <div class="k-slides">${slides.map((p, i) => `<div class="k-slide${i === 0 ? ' is-on' : ''}">${photo(p)}</div>`).join('')}</div>
                <div class="k-attract-top">${logoHtml()}</div>
                <div class="k-attract-body">
                    <h1>Pide aquí<br>y sáltate la fila</h1>
                    <p>Elige lo que quieras, toma tu ticket y paga en caja.</p>
                    <button class="k-btn k-attract-cta" data-act="start">${ic('pointer')} Toca para ordenar</button>
                    <div class="k-attract-perks">
                        <div>${ic('receipt')} Paga en caja con tu ticket</div>
                        <div>${ic('bell-ring')} Recoge con tu número</div>
                    </div>
                </div>
            </div>`;
        },

        after_attract() {
            let i = 0;

            this.timers.slides = setInterval(() => {
                const all = this.$scr.querySelectorAll('.k-slide');
                if (all.length < 2) return;
                all[i].classList.remove('is-on');
                i = (i + 1) % all.length;
                all[i].classList.add('is-on');
            }, 6000);
        },

        v_where() {
            return `
            <div class="k-screen k-where">
                <div class="k-where-top">${logoHtml()}<button class="k-back" data-act="home">${ic('x')} Cancelar</button></div>
                <h2>¿Dónde vas a disfrutar<br>tu pedido?</h2>
                <p class="lead">Así lo preparamos como lo necesitas.</p>
                <div class="k-where-opts">
                    <button class="k-where-opt" data-act="service" data-arg="here"><span class="ic">${ic('utensils')}</span><div><b>Comer aquí</b><small>Te lo servimos en plato</small></div></button>
                    <button class="k-where-opt" data-act="service" data-arg="togo"><span class="ic">${ic('shopping-bag')}</span><div><b>Para llevar</b><small>Te lo empacamos</small></div></button>
                </div>
            </div>`;
        },

        v_menu() {
            const s    = this.s;
            const cat  = D.cats.get(s.cat) || D.categories[0] || { name: 'Menú' };
            const list = D.products.filter((p) => p.category_id === s.cat);

            return `
            <div class="k-screen">
                <header class="k-head">${logoHtml()}${this.modeChip()}</header>
                <div class="k-menu-body">
                    <nav class="k-rail" data-keep="rail">${D.categories.map((c) => this.railItem(c)).join('')}</nav>
                    <section class="k-catalog" data-keep="cat-${s.cat}">
                        <div class="k-cat-head"><h2 class="k-cat-title">${esc(cat.name)}</h2><p class="k-cat-sub">${list.length} ${list.length === 1 ? 'producto' : 'productos'}</p></div>
                        ${list.length ? `<div class="k-grid">${list.map((p) => this.card(p)).join('')}</div>` : '<div class="k-empty">Por ahora no hay productos aquí.</div>'}
                    </section>
                </div>
                ${this.bag()}
            </div>`;
        },

        railItem(c) {
            const pic = c.cover
                ? `<div class="k-ph k-rail-ph">${ic(catIcon(c))}${imgTag(c.cover)}</div>`
                : `<div class="k-ph k-rail-ph is-empty">${ic(catIcon(c))}</div>`;

            return `<button class="k-rail-item${c.id === this.s.cat ? ' is-on' : ''}" data-act="cat" data-arg="${c.id}">${pic}<span>${esc(c.name)}</span></button>`;
        },

        card(p) {
            const n = this.countOf(p.id);

            return `
            <div class="k-card${n ? ' is-in' : ''}" data-act="open" data-arg="${p.id}" role="button">
                ${n ? `<span class="k-card-badge">${n}</span>` : ''}
                ${photo(p)}
                <div class="k-card-body">
                    <div class="k-card-name">${esc(p.name)}</div>
                    <div class="k-card-foot"><b>${money(p.price)}</b></div>
                </div>
                <button class="k-card-add" data-act="quick" data-arg="${p.id}" aria-label="Agregar ${esc(p.name)}">${ic('plus')}</button>
            </div>`;
        },

        bag() {
            const n = this.items();

            return `
            <footer class="k-bag${n ? '' : ' is-empty'}">
                <button class="k-bag-cancel" data-act="askCancel">${ic('x')} Cancelar</button>
                <div class="k-bag-sum">
                    <div class="k-bag-ic">${ic('shopping-bag')}${n ? `<i>${n}</i>` : ''}</div>
                    <div class="k-bag-txt"><span>Mi orden</span><b>${n ? money(this.total()) : 'Vacía'}</b></div>
                </div>
                <button class="k-btn" data-act="cart"${n ? '' : ' disabled'}>Ver mi orden ${ic('arrow-right')}</button>
            </footer>`;
        },

        v_cart() {
            const n = this.items();

            return `
            <div class="k-screen">
                <div class="k-topbar"><button class="k-back" data-act="menu">${ic('chevron-left')} Seguir pidiendo</button>${this.modeChip()}</div>
                <div class="k-page-head"><h2>Mi orden</h2><span class="k-cat-sub">${n} ${n === 1 ? 'producto' : 'productos'}</span></div>
                <div class="k-cart-list" data-keep="cart">${this.s.cart.map((l) => this.lineHtml(l)).join('')}</div>
                <div class="k-totals">
                    <div class="total"><span>Total</span><span>${money(this.total())}</span></div>
                    <small>Pagas en caja con tu ticket. Ahí se aplican tus promociones y tu tarjeta.</small>
                </div>
                <div class="k-page-foot">
                    <button class="k-btn ghost" data-act="askCancel">${ic('trash-2')} Cancelar</button>
                    <button class="k-btn" data-act="confirm">${ic('printer')} Confirmar pedido <span class="sum">${money(this.total())}</span></button>
                </div>
            </div>`;
        },

        lineHtml(l) {
            const p     = D.byId.get(l.id);
            const minus = l.qty === 1 ? 'trash-2' : 'minus';

            return `
            <div class="k-line">
                ${photo(p)}
                <div>
                    <div class="k-line-name">${esc(p.name)}</div>
                    <div class="k-line-unit">${money(p.price)} c/u</div>
                </div>
                <div class="k-line-right">
                    <span class="k-line-amt">${money(p.price * l.qty)}</span>
                    <div class="k-step">
                        <button data-act="lineQty" data-arg="${p.id}" data-d="-1" aria-label="Menos">${ic(minus)}</button>
                        <span>${l.qty}</span>
                        <button class="plus" data-act="lineQty" data-arg="${p.id}" data-d="1"${l.qty >= MAX_QTY ? ' disabled' : ''} aria-label="Más">${ic('plus')}</button>
                    </div>
                </div>
            </div>`;
        },

        // El ticket: el mismo en pantalla y en la impresora.
        ticketHtml(o) {
            const here = o.service === 'here';
            const show = o.lines.slice(0, 4);
            const more = o.lines.reduce((n, l) => n + l.quantity, 0) - show.reduce((n, l) => n + l.quantity, 0);
            const name = String(D.kiosk.name || '');
            const br   = String(D.kiosk.branch || '');
            // La sucursal solo si el nombre no la trae ya («Reginas Cuarta · Reginas Cuarta»).
            const shop = br && !name.toLowerCase().includes(br.toLowerCase()) ? `${name} · ${br}` : name;

            return `
            <div class="k-tkt">
                <div class="store">${esc(shop)}</div>
                <div class="no"><small>Pedido</small>${o.call_number}</div>
                <div class="when">${here ? 'Comer aquí' : 'Para llevar'} · ${esc(o.date)} ${esc(o.time)}</div>
                <ul>
                    ${show.map((l) => `<li><span>${l.quantity}× ${esc(l.name)}</span><b>${money(l.amount)}</b></li>`).join('')}
                    ${more > 0 ? `<li class="more">y ${more} ${more === 1 ? 'producto' : 'productos'} más</li>` : ''}
                </ul>
                <div class="tot"><span>Total</span><span>${money(o.total)}</span></div>
                <div class="cta">Paga en caja</div>
                ${barcode(o.folio)}
                <small class="code">${esc(o.folio)}</small>
            </div>`;
        },

        v_done() {
            const o    = this.s.order;
            const here = o.service === 'here';

            return `
            <div class="k-screen k-done">
                <h2>¡Listo! Toma tu ticket</h2>
                <p class="sub">y paga <b>${money(o.total)}</b> en caja.<br>En cuanto pagues, lo empezamos a preparar.</p>
                <div class="lbl">Tu número es</div>
                <div class="num">${o.call_number}</div>
                <div class="meta">
                    <span class="k-chip">${ic(here ? 'utensils' : 'shopping-bag')} ${here ? 'Comer aquí' : 'Para llevar'}</span>
                    <span class="k-chip">${ic('receipt')} Folio ${esc(o.folio)}</span>
                </div>
                <div class="k-print"><div class="slot"></div><div class="paper">${this.ticketHtml(o)}</div></div>
                <div class="hint" id="kPrintHint">${ic('printer')} Imprimiendo tu ticket…</div>
                <div class="k-done-foot">
                    <button class="k-btn" data-act="home">${ic('check')} Terminar</button>
                    <small id="kDoneCount">Volvemos al inicio en ${DONE_SEC} s</small>
                </div>
            </div>`;
        },

        after_done() {
            let left = DONE_SEC;

            // A la impresora: con chrome --kiosk-printing sale sin preguntar.
            document.getElementById('kqPrint').innerHTML = this.ticketHtml(this.s.order);
            if (!NOPRINT) setTimeout(() => window.print(), 400);

            this.timers.print = setTimeout(() => {
                const el = this.$scr.querySelector('#kPrintHint');
                if (!el) return;
                el.classList.add('is-out');
                el.innerHTML = `${ic('arrow-down')} Toma tu ticket de la impresora`;
                paint();
            }, 2900);

            this.timers.done = setInterval(() => {
                left--;
                const el = this.$scr.querySelector('#kDoneCount');
                if (el) el.textContent = `Volvemos al inicio en ${left} s`;
                if (left <= 0) this.reset();
            }, 1000);
        },

        // ============================================================
        // Capas
        // ============================================================

        l_product() {
            const sh = this.s.sheet;
            const p  = D.byId.get(sh.id);

            return `
            <div class="k-sheet">
                <div class="k-topbar"><button class="k-back" data-act="closeLayer">${ic('chevron-left')} Volver al menú</button>${this.modeChip()}</div>
                <div class="k-sheet-scroll">
                    ${photo(p, 'big')}
                    <div class="k-sheet-head">
                        <h2>${esc(p.name)}</h2>
                        ${p.description ? `<p>${esc(p.description)}</p>` : ''}
                        <span class="price">${money(p.price)}</span>
                    </div>
                </div>
                <div class="k-sheet-foot">
                    <div class="k-step">
                        <button data-act="sheetQty" data-d="-1"${sh.qty <= 1 ? ' disabled' : ''} aria-label="Menos">${ic('minus')}</button>
                        <span>${sh.qty}</span>
                        <button class="plus" data-act="sheetQty" data-d="1"${sh.qty >= MAX_QTY ? ' disabled' : ''} aria-label="Más">${ic('plus')}</button>
                    </div>
                    <button class="k-btn" data-act="sheetAdd">Agregar a mi orden <span class="sum">${money(p.price * sh.qty)}</span></button>
                </div>
            </div>`;
        },

        l_cancel() {
            return `
            <div class="k-backdrop" data-act="closeLayer"></div>
            <div class="k-dialog">
                <div class="big-ic danger">${ic('trash-2')}</div>
                <h2>¿Cancelar tu orden?</h2>
                <p>Se borra todo lo que elegiste y volvemos al inicio.</p>
                <div class="acts">
                    <button class="k-btn" style="background:var(--danger);box-shadow:none" data-act="home">Sí, cancelar</button>
                    <button class="k-btn ghost" data-act="closeLayer">No, seguir pidiendo</button>
                </div>
            </div>`;
        },

        l_idle() {
            return `
            <div class="k-backdrop"></div>
            <div class="k-dialog">
                <div class="big-ic warn">${ic('hourglass')}</div>
                <h2>¿Sigues ahí?</h2>
                <p>Si no respondes, tu orden se borra y volvemos al inicio.</p>
                <div class="count" id="kIdleCount">${this.s.idleLeft}</div>
                <div class="acts">
                    <button class="k-btn" data-act="stay">Sí, sigo aquí</button>
                    <button class="k-btn ghost" data-act="home">Empezar de nuevo</button>
                </div>
            </div>`;
        },

        l_sending() {
            return `
            <div class="k-backdrop"></div>
            <div class="k-dialog">
                <div class="k-spin"></div>
                <h2>Enviando tu orden…</h2>
                <p>En un momento sale tu ticket.</p>
            </div>`;
        },

        l_error() {
            return `
            <div class="k-backdrop" data-act="closeLayer"></div>
            <div class="k-dialog">
                <div class="big-ic warn">${ic('triangle-alert')}</div>
                <h2>No se envió tu orden</h2>
                <p>${esc(this.s.error)}</p>
                <div class="acts">
                    <button class="k-btn" data-act="closeLayer">Entendido</button>
                </div>
            </div>`;
        }
    };

    document.addEventListener('DOMContentLoaded', () => Kiosk.init());
})();
