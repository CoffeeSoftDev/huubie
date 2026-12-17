/*  Huubie Impresión: el cliente con que la página le habla al programa de la caja.

    Una página web no puede elegir impresora ni saltarse el diálogo de
    impresión. Lo hace «Huubie Impresión» (impresion/ en el repo): atiende en
    127.0.0.1:47830, solo dentro de esa PC, e imprime cada documento en la
    impresora de su tipo:

        ticket   ventas, pedidos, cortes de turno (ordPrintDoc, por omisión)
        hoja     el Corte Z en hojas tamaño carta (orderClosure.printDay)

    Cada tipo va a una impresora de Windows, a la predeterminada o a «Guardar
    PDF». Eso lo guarda el programa (es de la PC, no de la base).

    Solo se le habla al programa en la PC donde se encendió en Configuración ›
    Impresoras (localStorage pro:impresion:v1): en las demás no se pregunta nada
    y Chrome no pide el permiso de «dispositivos de tu red local». El sitio,
    además, necesita el permiso del programa: lo da el cajero en un aviso del
    PROGRAMA («¿Dejar que este sitio imprima en esta PC?»), nunca la página.

    Lo usan pedido-detalle.js (ordPrintDoc) y Configuración › Impresoras
    (app/configuracion). Sin jQuery: Configuración no lo carga. */

const huubiePrint = {
    url:      'http://127.0.0.1:47830',
    key:      'pro:impresion:v1',
    // Relativa a pro/: cada página la completa con su camino (download(root)).
    file:     'descargas/HuubieImpresion-instalador.exe',
    images:   new Map(),

    esc(t) {
        return String(t == null ? '' : t).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    },

    // '1' = encendido · '0' = lo apagaron · null = nunca se eligió.
    chosen() {
        try {
            return localStorage.getItem(this.key);
        } catch (e) {
            return null;
        }
    },

    on() {
        return this.chosen() === '1';
    },

    set(on) {
        try {
            localStorage.setItem(this.key, on ? '1' : '0');
        } catch (e) { /* sin localStorage: se queda con la vista previa */ }
    },

    /*  Una petición al programa. Nunca truena: devuelve { ok, error, ... }.
        error 'sin-programa' = no contestó (cerrado o sin instalar);
        'tarda' = se le mandó y no contestó a tiempo (pudo haber salido). */
    async ask(path, body, ms = 4000) {
        const ctrl  = new AbortController();
        const timer = setTimeout(() => ctrl.abort(), ms);
        const init  = body === undefined
            ? { cache: 'no-store', signal: ctrl.signal }
            : { method: 'POST', cache: 'no-store', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body), signal: ctrl.signal };

        try {
            const res  = await fetch(this.url + path, init);
            const data = await res.json().catch(() => ({}));

            return Object.assign({ ok: res.ok }, data);
        } catch (e) {
            return { ok: false, error: e && e.name === 'AbortError' ? 'tarda' : 'sin-programa' };
        } finally {
            clearTimeout(timer);
        }
    },

    status()   { return this.ask('/estado', undefined, 2500); },
    allow()    { return this.ask('/permiso', {}, 90000); },
    printers() { return this.ask('/impresoras', undefined, 6000); },
    save(cfg)  { return this.ask('/config', cfg); },
    test(kind) { return this.ask('/prueba', { tipo: kind }, 25000); },

    /*  Manda el documento. Si el programa perdió el permiso de este sitio, lo
        vuelve a pedir (sale el aviso del programa) y reintenta una vez. */
    async print(kind, title, html) {
        const body = { tipo: kind, titulo: title, html: await this.inline(html), base: document.baseURI };
        let r = await this.ask('/imprime', body, 25000);

        if (r.error === 'sin-permiso') {
            const p = await this.allow();

            if (p.permitido) r = await this.ask('/imprime', body, 25000);
        }

        return r;
    },

    /*  Las imágenes del documento (el logo) viajan DENTRO, como data:. El
        programa no tiene la sesión de la página. La que no se puede leer de
        aquí (otro dominio) se queda con su dirección: el programa la pide con
        el <base> de la página. */
    async inline(html) {
        const urls = [...new Set(Array.from(html.matchAll(/<img\b[^>]*?\bsrc="([^"]+)"/gi), (m) => m[1]))].filter((u) => !/^data:/i.test(u));

        if (!urls.length) return html;

        const pairs = await Promise.all(urls.map(async (u) => {
            if (this.images.has(u)) return [u, this.images.get(u)];

            const ctrl  = new AbortController();
            const timer = setTimeout(() => ctrl.abort(), 3000);

            try {
                const res = await fetch(new URL(u.replace(/&amp;/g, '&'), document.baseURI), { credentials: 'same-origin', signal: ctrl.signal });

                if (!res.ok) return [u, null];

                const blob = await res.blob();
                const data = await new Promise((ok) => {
                    const reader = new FileReader();

                    reader.onload  = () => ok(reader.result);
                    reader.onerror = () => ok(null);
                    reader.readAsDataURL(blob);
                });

                // El logo se repite en cada ticket: se guarda (hasta 2 MB).
                if (data && data.length < 2 * 1024 * 1024) this.images.set(u, data);

                return [u, data];
            } catch (e) {
                return [u, null];
            } finally {
                clearTimeout(timer);
            }
        }));

        return pairs.reduce((h, [u, data]) => (data ? h.split(`src="${u}"`).join(`src="${data}"`) : h), html);
    },

    // El porqué de un «no salió», en palabras del cajero. HTML ya escapado.
    why(r) {
        if (r.error === 'sin-programa') return 'Huubie Impresión no contesta en esta PC.';
        if (r.error === 'tarda')        return 'Huubie Impresión tardó en contestar.';
        if (r.error === 'sin-permiso')  return 'Este sitio no tiene permiso en Huubie Impresión.';
        if (r.mensaje)                  return `No salió${r.impresora ? ` en <b>${this.esc(this.label(r.impresora))}</b>` : ''}: ${this.esc(r.mensaje)}`;

        return 'Huubie Impresión no pudo imprimir.';
    },

    // '' → «Predeterminada de Windows» (con su nombre si se sabe) · '__pdf__' → «Guardar PDF».
    label(value, fallback = '') {
        if (value === '__pdf__') return 'Guardar PDF';

        return value || (fallback ? `Predeterminada (${fallback})` : 'Predeterminada de Windows');
    },

    // La descarga del instalador vista desde una página: root = su camino a pro/ ('../../').
    download(root) {
        return root + this.file;
    }
};
