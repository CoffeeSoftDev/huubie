/*  Configuración de Huubie Impresión: qué impresora le toca a cada tipo de
    documento y qué sitios pueden mandar a imprimir. Vive en la carpeta de
    datos del programa (impresoras.json): es de ESTA PC, no de la base.

        ticket      nombre de Windows de la impresora de tickets
        hoja        la de hojas (Corte Z en carta y reportes)
                    '' = la predeterminada de Windows · '__pdf__' = guardar PDF
        carpetaPdf  dónde quedan los PDF
        sitios      orígenes que el cajero permitió (https://dominio)
        inicio      abrir al iniciar Windows

    Sin Electron: lo usan main.js y las pruebas. */
'use strict';

const fs   = require('fs');
const path = require('path');

const PDF   = '__pdf__';
const TIPOS = ['ticket', 'hoja'];

function base(documentos) {
    return { ticket: '', hoja: '', carpetaPdf: path.join(documentos, 'Huubie'), sitios: [], inicio: true };
}

// 'https://cs-huubie.com/pro/' → 'https://cs-huubie.com'. Solo http y https; lo demás → ''.
function origen(texto) {
    try {
        const u = new URL(String(texto || ''));

        return u.protocol === 'http:' || u.protocol === 'https:' ? u.origin : '';
    } catch (e) {
        return '';
    }
}

// Nombre de impresora: texto corto sin saltos. Lo demás → ''.
function impresora(v) {
    const t = typeof v === 'string' ? v.trim() : '';

    return t.length <= 300 && !/[\r\n\0]/.test(t) ? t : '';
}

function limpia(c, documentos) {
    const b = base(documentos);
    const r = {
        ticket:     impresora(c.ticket),
        hoja:       impresora(c.hoja),
        carpetaPdf: typeof c.carpetaPdf === 'string' && path.isAbsolute(c.carpetaPdf) ? c.carpetaPdf : b.carpetaPdf,
        sitios:     Array.isArray(c.sitios) ? [...new Set(c.sitios.map(origen).filter(Boolean))] : [],
        inicio:     c.inicio !== false
    };

    return r;
}

function lee(archivo, documentos) {
    try {
        return limpia(JSON.parse(fs.readFileSync(archivo, 'utf8')), documentos);
    } catch (e) {
        return base(documentos);
    }
}

// Se escribe aparte y se renombra: un apagón a medias no deja el archivo roto.
function guarda(archivo, c) {
    fs.mkdirSync(path.dirname(archivo), { recursive: true });

    const tmp = archivo + '.tmp';

    fs.writeFileSync(tmp, JSON.stringify(c, null, 2) + '\n');
    fs.renameSync(tmp, archivo);
}

/*  Lo que se puede cambiar desde la página (POST /config): solo las
    impresoras de cada tipo. Los sitios y la carpeta se cambian en el
    programa, no desde un sitio. */
function cambia(c, parcial, documentos) {
    const n = Object.assign({}, c);

    TIPOS.forEach((t) => {
        if (parcial && Object.prototype.hasOwnProperty.call(parcial, t)) n[t] = impresora(parcial[t]);
    });

    return limpia(n, documentos);
}

// Lo que ve la página: sin la lista de sitios.
function publica(c) {
    return { ticket: c.ticket, hoja: c.hoja, carpetaPdf: c.carpetaPdf };
}

module.exports = { PDF, TIPOS, base, origen, lee, guarda, cambia, publica };
