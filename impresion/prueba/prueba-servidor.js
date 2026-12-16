/*  Pruebas sin Electron: los candados del servidor local, la configuración y
    lo que se lee del documento.  node prueba/prueba-servidor.js */
'use strict';

const assert = require('assert');
const fs     = require('fs');
const http   = require('http');
const os     = require('os');
const path   = require('path');

const servidor = require('../src/servidor');
const cfg      = require('../src/config');
const doc      = require('../src/documento');

const PUERTO = 47899;   // otro que el de verdad: la prueba corre aunque el programa esté abierto
const BIEN   = 'https://cs-huubie.com';
const MALO   = 'https://malo.example';

let pasan = 0;
let fallan = 0;

async function caso(nombre, fn) {
    try {
        await fn();
        pasan++;
        console.log('  ok   ' + nombre);
    } catch (e) {
        fallan++;
        console.log('  MAL  ' + nombre + '\n       ' + (e && e.message));
    }
}

function pide({ metodo = 'GET', camino = '/estado', host = `127.0.0.1:${PUERTO}`, origen, tipo, cuerpo, extra = {} }) {
    return new Promise((ok, falla) => {
        const headers = Object.assign({ Host: host }, extra);

        if (origen !== undefined) headers.Origin = origen;
        if (tipo) headers['Content-Type'] = tipo;

        const datos = cuerpo === undefined ? null : Buffer.from(typeof cuerpo === 'string' ? cuerpo : JSON.stringify(cuerpo));

        if (datos) headers['Content-Length'] = datos.length;

        const req = http.request({ host: '127.0.0.1', port: PUERTO, method: metodo, path: camino, headers }, (res) => {
            const partes = [];

            res.on('data', (c) => partes.push(c));
            res.on('end', () => {
                const texto = Buffer.concat(partes).toString('utf8');
                let json = null;

                try { json = texto ? JSON.parse(texto) : null; } catch (e) { /* sin json */ }

                ok({ status: res.statusCode, headers: res.headers, json });
            });
        });

        req.on('error', falla);

        if (datos) req.write(datos);

        req.end();
    });
}

(async () => {
    const impresos = [];

    const rutas = {
        'GET /estado':  { libre: true, fn: ({ permitido }) => ({ ok: true, permitido }) },
        'POST /permiso': { libre: true, fn: ({ origen }) => ({ ok: true, permitido: false, origen }) },
        'POST /imprime': { fn: ({ cuerpo, origen }) => { impresos.push({ cuerpo, origen }); return { ok: true }; } },
        'POST /falla':   { fn: () => ({ _status: 500, ok: false, error: 'impresion' }) }
    };

    const s = servidor.crea({ puerto: PUERTO, permitido: (o) => o === BIEN, rutas });

    await new Promise((ok) => s.listen(PUERTO, '127.0.0.1', ok));

    console.log('Servidor');

    await caso('Host ajeno (DNS rebinding) → 403', async () => {
        const r = await pide({ host: 'malo.example:47899' });
        assert.strictEqual(r.status, 403);
        assert.strictEqual(r.json.error, 'host');
    });

    await caso('localhost:PUERTO también vale como Host', async () => {
        const r = await pide({ host: `localhost:${PUERTO}`, origen: BIEN });
        assert.strictEqual(r.status, 200);
    });

    await caso('/estado contesta a cualquier sitio, con permitido = false', async () => {
        const r = await pide({ origen: MALO });
        assert.strictEqual(r.status, 200);
        assert.strictEqual(r.json.permitido, false);
        assert.strictEqual(r.headers['access-control-allow-origin'], MALO);
    });

    await caso('/estado al sitio permitido: permitido = true', async () => {
        const r = await pide({ origen: BIEN });
        assert.strictEqual(r.json.permitido, true);
    });

    await caso('Imprimir desde un sitio sin permiso → 403 sin-permiso (y la página lo puede leer)', async () => {
        const r = await pide({ metodo: 'POST', camino: '/imprime', origen: MALO, tipo: 'application/json', cuerpo: { tipo: 'ticket', html: '<p>x</p>' } });
        assert.strictEqual(r.status, 403);
        assert.strictEqual(r.json.error, 'sin-permiso');
        assert.strictEqual(r.headers['access-control-allow-origin'], MALO);
        assert.strictEqual(impresos.length, 0);
    });

    await caso('Imprimir desde el sitio permitido → pasa con su origen', async () => {
        const r = await pide({ metodo: 'POST', camino: '/imprime', origen: BIEN, tipo: 'application/json', cuerpo: { tipo: 'ticket', html: '<p>x</p>' } });
        assert.strictEqual(r.status, 200);
        assert.strictEqual(impresos.length, 1);
        assert.strictEqual(impresos[0].origen, BIEN);
    });

    await caso('Formulario de otro sitio (text/plain) → 403 antes de leer nada', async () => {
        const r = await pide({ metodo: 'POST', camino: '/imprime', origen: MALO, tipo: 'text/plain', cuerpo: '{"tipo":"ticket","html":"x"}' });
        assert.strictEqual(r.status, 403);
        assert.strictEqual(impresos.length, 1);
    });

    await caso('POST sin application/json, aun del sitio permitido → 415', async () => {
        const r = await pide({ metodo: 'POST', camino: '/imprime', origen: BIEN, tipo: 'text/plain', cuerpo: '{"tipo":"ticket"}' });
        assert.strictEqual(r.status, 415);
        assert.strictEqual(impresos.length, 1);
    });

    await caso('Origin null (iframe aislado) → 403', async () => {
        const r = await pide({ metodo: 'POST', camino: '/imprime', origen: 'null', tipo: 'application/json', cuerpo: {} });
        assert.strictEqual(r.status, 403);
        assert.strictEqual(r.json.error, 'origen');
    });

    await caso('Sin Origin (programa de la misma PC) → pasa', async () => {
        const r = await pide({ metodo: 'POST', camino: '/imprime', tipo: 'application/json', cuerpo: { tipo: 'hoja', html: '<p>y</p>' } });
        assert.strictEqual(r.status, 200);
        assert.strictEqual(impresos.length, 2);
        assert.strictEqual(impresos[1].origen, '');
    });

    await caso('JSON roto → 400', async () => {
        const r = await pide({ metodo: 'POST', camino: '/imprime', origen: BIEN, tipo: 'application/json', cuerpo: '{roto' });
        assert.strictEqual(r.status, 400);
        assert.strictEqual(r.json.error, 'json');
    });

    await caso('JSON que no es objeto ([]) → 400', async () => {
        const r = await pide({ metodo: 'POST', camino: '/imprime', origen: BIEN, tipo: 'application/json', cuerpo: '[1,2]' });
        assert.strictEqual(r.status, 400);
    });

    await caso('Preflight (OPTIONS) de una ruta que existe → 204 con permisos de CORS y de red privada', async () => {
        const r = await pide({ metodo: 'OPTIONS', camino: '/imprime', origen: MALO, extra: { 'Access-Control-Request-Method': 'POST', 'Access-Control-Request-Private-Network': 'true' } });
        assert.strictEqual(r.status, 204);
        assert.strictEqual(r.headers['access-control-allow-origin'], MALO);
        assert.match(r.headers['access-control-allow-headers'], /Content-Type/);
        assert.strictEqual(r.headers['access-control-allow-private-network'], 'true');
    });

    await caso('Preflight de una ruta que no existe → 404', async () => {
        const r = await pide({ metodo: 'OPTIONS', camino: '/borra', origen: BIEN });
        assert.strictEqual(r.status, 404);
    });

    await caso('Ruta que no existe → 404', async () => {
        const r = await pide({ camino: '/nada', origen: BIEN });
        assert.strictEqual(r.status, 404);
    });

    await caso('_status de la ruta se respeta y no viaja en el cuerpo', async () => {
        const r = await pide({ metodo: 'POST', camino: '/falla', origen: BIEN, tipo: 'application/json', cuerpo: {} });
        assert.strictEqual(r.status, 500);
        assert.strictEqual(r.json._status, undefined);
        assert.strictEqual(r.json.error, 'impresion');
    });

    await caso('Cuerpo de más de 15 MB → 413', async () => {
        const grande = JSON.stringify({ html: 'x'.repeat(servidor.MAX_BODY + 10) });
        const r = await pide({ metodo: 'POST', camino: '/imprime', origen: BIEN, tipo: 'application/json', cuerpo: grande }).catch((e) => ({ status: 413, cortado: e.code }));
        assert.strictEqual(r.status, 413);
    });

    await caso('Solo escucha en 127.0.0.1', async () => {
        assert.strictEqual(s.address().address, '127.0.0.1');
    });

    s.close();

    console.log('Configuración');

    const docs = path.join(os.tmpdir(), 'huubie-impresion-prueba');

    await caso('origen(): solo http/https y sin la ruta', async () => {
        assert.strictEqual(cfg.origen('https://cs-huubie.com/pro/app/order/ventas.php?x=1'), 'https://cs-huubie.com');
        assert.strictEqual(cfg.origen('http://localhost'), 'http://localhost');
        assert.strictEqual(cfg.origen('file:///C:/x.html'), '');
        assert.strictEqual(cfg.origen('null'), '');
    });

    await caso('cambia(): la página solo cambia ticket y hoja, no los sitios ni la carpeta', async () => {
        const c = cfg.base(docs);
        const n = cfg.cambia(c, { ticket: 'EPSON TM-T20', hoja: cfg.PDF, sitios: [MALO], carpetaPdf: 'C:\\Windows' }, docs);
        assert.strictEqual(n.ticket, 'EPSON TM-T20');
        assert.strictEqual(n.hoja, cfg.PDF);
        assert.deepStrictEqual(n.sitios, []);
        assert.strictEqual(n.carpetaPdf, c.carpetaPdf);
    });

    await caso('cambia(): un nombre con salto de línea no entra', async () => {
        const n = cfg.cambia(cfg.base(docs), { ticket: 'a\r\nb' }, docs);
        assert.strictEqual(n.ticket, '');
    });

    await caso('lee()/guarda(): ida y vuelta; un archivo roto da la de fábrica', async () => {
        const archivo = path.join(docs, 'impresoras.json');
        const c = Object.assign(cfg.base(docs), { ticket: 'T', hoja: 'H', sitios: [BIEN, BIEN, 'basura'] });
        cfg.guarda(archivo, c);
        const l = cfg.lee(archivo, docs);
        assert.strictEqual(l.ticket, 'T');
        assert.deepStrictEqual(l.sitios, [BIEN]);
        fs.writeFileSync(archivo, '{roto');
        assert.deepStrictEqual(cfg.lee(archivo, docs), cfg.base(docs));
        fs.rmSync(docs, { recursive: true, force: true });
    });

    await caso('publica(): sin la lista de sitios', async () => {
        assert.strictEqual(cfg.publica(Object.assign(cfg.base(docs), { sitios: [BIEN] })).sitios, undefined);
    });

    console.log('Documento');

    await caso('papel(): Corte Z en carta horizontal', async () => {
        const css = '@page { size: letter landscape; margin: 8mm; }';
        assert.deepStrictEqual(doc.papel(`<style>${css}</style>`), { landscape: true, pageSize: 'Letter' });
    });

    await caso('papel(): el último @page con size gana (el de la ventana sobre el del papel)', async () => {
        const html = '<style>@page { size: letter portrait; } @page { margin: 0 } @page { size: letter landscape; }</style>';
        assert.deepStrictEqual(doc.papel(html), { landscape: true, pageSize: 'Letter' });
    });

    await caso('papel(): ticket sin size → papel de la impresora', async () => {
        assert.deepStrictEqual(doc.papel('<style>@page { margin: 4mm; }</style>'), { landscape: false, pageSize: '' });
        assert.deepStrictEqual(doc.papel('<style>@page { margin: 0; size: auto; }</style>'), { landscape: false, pageSize: '' });
    });

    await caso('conBase(): <base> en el head, solo con http(s), sin pisar uno que ya esté', async () => {
        const html = '<html><head><title>x</title></head><body></body></html>';
        assert.match(doc.conBase(html, 'https://cs-huubie.com/pro/app/order/ventas.php'), /<head><base href="https:\/\/cs-huubie\.com\/pro\/app\/order\/ventas\.php">/);
        assert.strictEqual(doc.conBase(html, 'javascript:alert(1)'), html);
        assert.strictEqual(doc.conBase('<head><base href="a"></head>', 'https://x'), '<head><base href="a"></head>');
        assert.doesNotMatch(doc.conBase(html, 'https://x/"><script>'), /<script>/);
    });

    await caso('nombreArchivo(): sin caracteres prohibidos de Windows, con fecha y hora', async () => {
        const n = doc.nombreArchivo('Corte Z: 15/12/2026 <detallado>', new Date(2026, 11, 16, 9, 5, 7));
        assert.strictEqual(n, 'Corte Z- 15-12-2026 -detallado- 2026-12-16 09.05.07');
    });

    await caso('libre(): no pisa un PDF que ya está', async () => {
        const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'hi-'));
        fs.writeFileSync(path.join(dir, 'a.pdf'), '');
        assert.strictEqual(doc.libre(dir, 'a'), path.join(dir, 'a (2).pdf'));
        fs.rmSync(dir, { recursive: true, force: true });
    });

    await caso('prueba(): la de hoja pide carta; la de ticket, el papel de la impresora', async () => {
        assert.deepStrictEqual(doc.papel(doc.prueba('hoja', 'HP')), { landscape: false, pageSize: 'Letter' });
        assert.deepStrictEqual(doc.papel(doc.prueba('ticket', 'EPSON')), { landscape: false, pageSize: '' });
        assert.match(doc.prueba('ticket', '<b>'), /&lt;b&gt;/);
    });

    console.log(`\n${pasan} ok · ${fallan} mal`);
    process.exit(fallan ? 1 : 0);
})();
