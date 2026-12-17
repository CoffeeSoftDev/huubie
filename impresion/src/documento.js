/*  Lo que se le hace al documento antes de imprimirlo, sin Electron (lo
    prueban prueba/prueba-servidor.js y main.js lo usa):

      papel(html)          el papel que pide su @page
      conBase(html, base)  <base> para las rutas relativas
      nombreArchivo(t)     «Corte Z detallado 2026-12-16 10.32.05»
      libre(carpeta, n)    el .pdf sin pisar uno que ya está
      prueba(tipo, nombre) la hoja de «Imprimir prueba» */
'use strict';

const fs   = require('fs');
const path = require('path');

// El último «size» de los @page del documento.
function papel(html) {
    let size = '';

    for (const m of String(html).matchAll(/@page\s*\{([^}]*)\}/gi)) {
        const s = /(?:^|;)\s*size\s*:\s*([^;]+)/i.exec(m[1]);

        if (s) size = s[1].trim().toLowerCase();
    }

    const hoja = (/\b(letter|legal|a4|a5)\b/.exec(size) || [])[1];

    return {
        landscape: /\blandscape\b/.test(size),
        pageSize:  { letter: 'Letter', legal: 'Legal', a4: 'A4', a5: 'A5' }[hoja] || ''
    };
}

function conBase(html, base) {
    if (!/^https?:\/\//i.test(base || '') || /<base\s/i.test(html)) return html;

    const etiqueta = `<base href="${String(base).replace(/[<>"]/g, (c) => ({ '<': '%3C', '>': '%3E', '"': '%22' }[c]))}">`;

    return /<head[^>]*>/i.test(html) ? html.replace(/<head[^>]*>/i, (h) => h + etiqueta) : etiqueta + html;
}

function nombreArchivo(titulo, d = new Date()) {
    const dos    = (n) => String(n).padStart(2, '0');
    const sello  = `${d.getFullYear()}-${dos(d.getMonth() + 1)}-${dos(d.getDate())} ${dos(d.getHours())}.${dos(d.getMinutes())}.${dos(d.getSeconds())}`;
    const limpio = String(titulo || '').replace(/[\\/:*?"<>|\x00-\x1f]+/g, '-').replace(/\s+/g, ' ').trim().slice(0, 80) || 'Huubie';

    return `${limpio} ${sello}`;
}

function libre(carpeta, nombre) {
    let destino = path.join(carpeta, nombre + '.pdf');

    for (let i = 2; fs.existsSync(destino); i++) destino = path.join(carpeta, `${nombre} (${i}).pdf`);

    return destino;
}

const esc = (t) => String(t == null ? '' : t).replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));

// La hoja de prueba: un ticket de 80 mm o una carta, con la impresora y la hora.
function prueba(tipo, nombre, d = new Date()) {
    const hora = d.toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'medium' });

    if (tipo === 'hoja') {
        return `<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Prueba de hojas</title><style>
            @page { size: letter portrait; margin: 12mm; }
            body { font-family: Arial, Helvetica, sans-serif; color: #000; }
            h1 { font-size: 22px; margin: 0 0 6px; } p { font-size: 13px; margin: 0 0 4px; }
            table { width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 12px; }
            td, th { border: 1px solid #999; padding: 6px 8px; text-align: left; }
        </style></head><body>
            <h1>Huubie Impresión · prueba de hojas</h1>
            <p>Impresora: <b>${esc(nombre)}</b></p>
            <p>${esc(hora)}</p>
            <p>Si esta hoja salió sin que apareciera la vista previa, el Corte Z en hojas también saldrá así.</p>
            <table><tr><th>Columna</th><th>Columna</th><th>Columna</th></tr>
            <tr><td>Uno</td><td>Dos</td><td>Tres</td></tr><tr><td>Cuatro</td><td>Cinco</td><td>Seis</td></tr></table>
        </body></html>`;
    }

    return `<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Prueba de tickets</title><style>
        @page { margin: 4mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #000; width: 300px; margin: 0 auto; }
        h1 { font-size: 16px; text-align: center; margin: 0 0 4px; } p { margin: 0 0 4px; text-align: center; }
        hr { border: 0; border-top: 1px dashed #000; margin: 8px 0; }
    </style></head><body>
        <h1>Huubie Impresión</h1>
        <p>Prueba de tickets</p>
        <hr>
        <p>Impresora: <b>${esc(nombre)}</b></p>
        <p>${esc(hora)}</p>
        <hr>
        <p>Si este ticket salió sin vista previa, los tickets de venta, pedido y corte saldrán así.</p>
    </body></html>`;
}

module.exports = { papel, conBase, nombreArchivo, libre, prueba };
