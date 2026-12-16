/*  Imprimir sin diálogo: cada documento se abre en una ventana escondida y
    se manda a la impresora con webContents.print({ silent: true }), el mismo
    motor de Chrome. Uno a la vez (cola): dos tickets seguidos no se enciman.

    El papel sale del @page del documento (documento.js › papel): «size:
    letter landscape» (el Corte Z en hojas) pide carta horizontal; sin size,
    el papel de fábrica de esa impresora (el rollo de la de tickets). Los
    fondos van como en Chrome: apagados, salvo lo que el documento marca con
    print-color-adjust: exact.

    La impresora '__pdf__' no imprime: guarda el PDF en la carpeta. */
'use strict';

const { BrowserWindow } = require('electron');
const { execFile }      = require('child_process');
const crypto = require('crypto');
const fs     = require('fs');
const os     = require('os');
const path   = require('path');

const { PDF } = require('./config');
const doc     = require('./documento');

const TMP = path.join(os.tmpdir(), 'huubie-impresion');

let cola  = Promise.resolve();
let sonda = null;

const espera = (ms) => new Promise((ok) => setTimeout(ok, ms));

function enCola(fn) {
    const p = cola.then(fn);

    cola = p.catch(() => {});

    return p;
}

// -- Impresoras --

// getPrintersAsync vive en una página: una escondida, en blanco, solo para preguntar.
function ventanaSonda() {
    if (!sonda || sonda.isDestroyed()) {
        sonda = new BrowserWindow({ show: false, webPreferences: { sandbox: true, javascript: false } });
        sonda.loadURL('about:blank');
    }

    return sonda;
}

// La predeterminada de Windows: HKCU\…\Windows › Device = «Nombre,winspool,Ne01:».
function predeterminada() {
    return new Promise((ok) => {
        execFile('reg', ['query', 'HKCU\\Software\\Microsoft\\Windows NT\\CurrentVersion\\Windows', '/v', 'Device'],
            { windowsHide: true, timeout: 3000 },
            (e, salida) => {
                const m = !e && /Device\s+REG_SZ\s+(.+)/i.exec(salida || '');

                ok(m ? m[1].split(',')[0].trim() : '');
            });
    });
}

async function lista() {
    const [todas, pred] = await Promise.all([ventanaSonda().webContents.getPrintersAsync(), predeterminada()]);

    return {
        predeterminada: pred,
        impresoras: todas
            .map((p) => ({ nombre: p.name, visible: p.displayName || p.name, predeterminada: p.name === pred }))
            .sort((a, b) => a.visible.localeCompare(b.visible, 'es'))
    };
}

// -- Imprimir --

/*  { titulo, html, base, impresora, carpetaPdf } → { destino, impresora | archivo }.
    impresora '' = la predeterminada de Windows. Falla con Error si no salió. */
function imprime(o) {
    return enCola(() => trabajo(o));
}

async function trabajo({ titulo, html, base, impresora, carpetaPdf }) {
    fs.mkdirSync(TMP, { recursive: true });

    const archivo = path.join(TMP, crypto.randomUUID() + '.html');
    const texto   = doc.conBase(String(html), base);

    fs.writeFileSync(archivo, texto, 'utf8');

    const win = new BrowserWindow({
        show: false,
        width: 816,
        height: 1056,
        webPreferences: { sandbox: true, javascript: true, contextIsolation: true, nodeIntegration: false }
    });

    // El documento no abre ventanas ni se va a otra página.
    win.webContents.setWindowOpenHandler(() => ({ action: 'deny' }));
    win.webContents.on('will-navigate', (e) => e.preventDefault());

    try {
        // load = ya cargaron las imágenes. Si algo remoto no contesta, a los 8 s se imprime con lo que haya.
        await Promise.race([win.loadFile(archivo).catch(() => {}), espera(8000)]);
        await espera(60);

        const p = doc.papel(texto);

        if (impresora === PDF) {
            const datos = await win.webContents.printToPDF({ printBackground: true, preferCSSPageSize: true, landscape: p.landscape });

            fs.mkdirSync(carpetaPdf, { recursive: true });

            const destino = doc.libre(carpetaPdf, doc.nombreArchivo(titulo));

            fs.writeFileSync(destino, datos);

            return { destino: 'pdf', archivo: destino };
        }

        const opciones = { silent: true, printBackground: false, landscape: p.landscape };

        if (impresora) opciones.deviceName = impresora;

        if (p.pageSize) opciones.pageSize = p.pageSize;
        else opciones.usePrinterDefaultPageSize = true;

        await new Promise((ok, falla) => {
            win.webContents.print(opciones, (bien, razon) => (bien ? ok() : falla(new Error(razon || 'La impresora no lo recibió'))));
        });

        return { destino: 'impresora', impresora: impresora || '' };
    } finally {
        if (!win.isDestroyed()) win.destroy();

        fs.rm(archivo, { force: true }, () => {});
    }
}

module.exports = { lista, imprime };
