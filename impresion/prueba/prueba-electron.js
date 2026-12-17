/*  Pruebas con Electron (sin papel): las impresoras de esta PC, el PDF de un
    ticket y de un Corte Z en carta horizontal, y el error de una impresora
    que no existe.  npm run prueba:electron */
'use strict';

const { app } = require('electron');
const assert  = require('assert');
const fs      = require('fs');
const os      = require('os');
const path    = require('path');

const { PDF }   = require('../src/config');
const doc       = require('../src/documento');
const impresora = require('../src/impresora');

app.disableHardwareAcceleration();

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

// El tamaño de la primera página del PDF, en puntos (carta = 612 × 792).
function medida(archivo) {
    const m = /\/MediaBox\s*\[\s*0\s+0\s+([\d.]+)\s+([\d.]+)\s*\]/.exec(fs.readFileSync(archivo, 'latin1'));

    return m ? [Math.round(Number(m[1])), Math.round(Number(m[2]))] : null;
}

app.on('window-all-closed', () => {});

app.whenReady().then(async () => {
    const carpeta = fs.mkdtempSync(path.join(os.tmpdir(), 'hi-pdf-'));

    console.log('Electron ' + process.versions.electron);

    await caso('lista(): impresoras de Windows y la predeterminada', async () => {
        const l = await impresora.lista();

        console.log('       predeterminada: ' + (l.predeterminada || '(ninguna)'));
        l.impresoras.forEach((p) => console.log('       · ' + p.visible + (p.nombre !== p.visible ? ` [${p.nombre}]` : '')));

        assert.ok(Array.isArray(l.impresoras));
    });

    await caso('Ticket a PDF: sale el archivo y es un PDF', async () => {
        const r = await impresora.imprime({ titulo: 'Venta V123', html: doc.prueba('ticket', 'PDF'), impresora: PDF, carpetaPdf: carpeta });

        assert.strictEqual(r.destino, 'pdf');
        assert.ok(fs.readFileSync(r.archivo).subarray(0, 5).toString() === '%PDF-');
        assert.match(path.basename(r.archivo), /^Venta V123 \d{4}-\d{2}-\d{2} \d{2}\.\d{2}\.\d{2}\.pdf$/);
    });

    await caso('Corte Z en carta horizontal: el PDF sale de 792 × 612', async () => {
        const html = '<!DOCTYPE html><html><head><style>@page { size: letter landscape; margin: 8mm; }</style></head><body><h1>Corte Z</h1></body></html>';
        const r = await impresora.imprime({ titulo: 'Corte Z detallado', html, impresora: PDF, carpetaPdf: carpeta });

        assert.deepStrictEqual(medida(r.archivo), [792, 612]);
    });

    await caso('Dos seguidos no se enciman (cola): los dos PDF salen', async () => {
        const [a, b] = await Promise.all([
            impresora.imprime({ titulo: 'Uno', html: '<p>1</p>', impresora: PDF, carpetaPdf: carpeta }),
            impresora.imprime({ titulo: 'Dos', html: '<p>2</p>', impresora: PDF, carpetaPdf: carpeta })
        ]);

        assert.ok(fs.existsSync(a.archivo) && fs.existsSync(b.archivo));
    });

    await caso('Impresora que no existe: falla con su razón (no se queda colgado)', async () => {
        let error = null;

        try {
            await impresora.imprime({ titulo: 'X', html: '<p>x</p>', impresora: 'No existe 123', carpetaPdf: carpeta });
        } catch (e) {
            error = e;
        }

        assert.ok(error, 'debía fallar');
        console.log('       razón: ' + error.message);
    });

    await caso('Una imagen remota que no contesta no detiene la impresión más de 8 s', async () => {
        const t = Date.now();
        const html = '<p>con imagen</p><img src="http://10.255.255.1/logo.png">';
        const r = await impresora.imprime({ titulo: 'Lenta', html, impresora: PDF, carpetaPdf: carpeta });

        assert.ok(fs.existsSync(r.archivo));
        assert.ok(Date.now() - t < 12000, `tardó ${Date.now() - t} ms`);
    });

    fs.rmSync(carpeta, { recursive: true, force: true });

    console.log(`\n${pasan} ok · ${fallan} mal`);
    app.exit(fallan ? 1 : 0);
});
