/*  El servidor local de Huubie Impresión: la página de Huubie le habla aquí.

    Candados:
      - Escucha solo en 127.0.0.1: nadie de la red lo ve.
      - Host tiene que ser 127.0.0.1:PUERTO o localhost:PUERTO (contra el
        «DNS rebinding»: un sitio que se hace pasar por 127.0.0.1).
      - Cada ruta, salvo las «libres» (/estado y /permiso), pide que el sitio
        (Origin) esté permitido. El permiso lo da el cajero en un aviso del
        programa, nunca la página.
      - Los POST piden Content-Type application/json: el navegador no los
        manda desde otro sitio sin preguntar antes (preflight), y un
        formulario de otro sitio no los puede imitar.
      - Origin «null» (iframes aislados, archivos) no pasa.
      - Sin Origin = un programa de la misma PC (no un navegador): pasa.

    rutas: { 'GET /estado': { libre: true, fn }, ... }. fn({ origen, local,
    permitido, cuerpo }) devuelve el objeto de la respuesta; si trae _status
    se usa como código HTTP.

    Sin Electron: lo usan main.js y prueba/prueba-servidor.js. */
'use strict';

const http = require('http');

const PUERTO   = 47830;
const MAX_BODY = 15 * 1024 * 1024;   // un Corte Z detallado con su logo cabe de sobra

function crea({ puerto = PUERTO, permitido, rutas, anota = () => {} }) {
    const hosts = new Set([`127.0.0.1:${puerto}`, `localhost:${puerto}`]);
    const rutasDe = (camino) => Object.keys(rutas).filter((k) => k.split(' ')[1] === camino);

    const manda = (res, status, cuerpo, cors) => {
        const json = JSON.stringify(cuerpo);

        res.writeHead(status, Object.assign({
            'Content-Type':  'application/json; charset=utf-8',
            'Cache-Control': 'no-store',
            'Content-Length': Buffer.byteLength(json)
        }, cors));
        res.end(json);
    };

    const lee = (req) => new Promise((ok, falla) => {
        const partes = [];
        let total = 0;

        req.on('data', (c) => {
            total += c.length;

            if (total > MAX_BODY) {
                falla(Object.assign(new Error('muy grande'), { status: 413 }));
                req.destroy();
                return;
            }

            partes.push(c);
        });
        req.on('end', () => ok(Buffer.concat(partes).toString('utf8')));
        req.on('error', falla);
    });

    async function atiende(req, res) {
        const host = String(req.headers.host || '').toLowerCase();

        if (!hosts.has(host)) return manda(res, 403, { ok: false, error: 'host' }, {});

        const origen = req.headers.origin;
        const cors   = origen && origen !== 'null'
            ? { 'Access-Control-Allow-Origin': origen, 'Vary': 'Origin' }
            : {};

        const camino = new URL(req.url, 'http://127.0.0.1').pathname;

        // Pregunta previa del navegador: se contesta a todos; el candado está en la petición de verdad.
        if (req.method === 'OPTIONS') {
            if (!rutasDe(camino).length || !cors['Access-Control-Allow-Origin']) return manda(res, 404, { ok: false, error: 'ruta' }, {});

            const extra = {
                'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
                'Access-Control-Allow-Headers': 'Content-Type',
                'Access-Control-Max-Age':       '600'
            };

            // Chrome (Private Network Access): un sitio público que habla con esta PC.
            if (req.headers['access-control-request-private-network']) extra['Access-Control-Allow-Private-Network'] = 'true';

            res.writeHead(204, Object.assign(extra, cors));
            res.end();
            return;
        }

        const ruta = rutas[`${req.method} ${camino}`];

        if (!ruta) return manda(res, 404, { ok: false, error: 'ruta' }, cors);
        if (origen === 'null') return manda(res, 403, { ok: false, error: 'origen' }, {});

        const local = !origen;
        const deja  = local || !!permitido(origen);

        if (!deja && !ruta.libre) return manda(res, 403, { ok: false, error: 'sin-permiso' }, cors);

        let cuerpo = {};

        if (req.method === 'POST') {
            if (!/^application\/json\b/i.test(String(req.headers['content-type'] || ''))) return manda(res, 415, { ok: false, error: 'tipo' }, cors);

            let texto = '';

            try {
                texto = await lee(req);
            } catch (e) {
                return manda(res, e.status || 400, { ok: false, error: e.status === 413 ? 'muy-grande' : 'cuerpo' }, cors);
            }

            try {
                cuerpo = texto ? JSON.parse(texto) : {};
            } catch (e) {
                return manda(res, 400, { ok: false, error: 'json' }, cors);
            }

            if (!cuerpo || typeof cuerpo !== 'object' || Array.isArray(cuerpo)) return manda(res, 400, { ok: false, error: 'json' }, cors);
        }

        const r = await ruta.fn({ origen: local ? '' : origen, local, permitido: deja, cuerpo });
        const status = r && r._status ? r._status : 200;

        if (r) delete r._status;

        manda(res, status, r || { ok: true }, cors);
    }

    return http.createServer((req, res) => {
        atiende(req, res).catch((e) => {
            anota('Error del servidor: ' + (e && e.stack || e));

            if (!res.headersSent) manda(res, 500, { ok: false, error: 'interno' }, {});
        });
    });
}

module.exports = { PUERTO, MAX_BODY, crea };
