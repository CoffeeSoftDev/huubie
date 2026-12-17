/* ============================================================================
 *  Huubie Impresión
 *
 *  Programa de la caja: imprime los tickets y las hojas de Huubie sin la
 *  vista previa de Chrome, cada tipo en su impresora. Sin ventana: vive como
 *  ícono junto al reloj.
 *
 *      npm start             lo abre desde el repo
 *      npm run prueba        pruebas sin Electron (servidor y documento)
 *      npm run instalador    dist/instalador/HuubieImpresion-instalador-<v>.exe
 *
 *  La página de Huubie (pro/app/order › pedido-detalle.js › ordPrinter) le
 *  manda cada documento a http://127.0.0.1:47830 con su tipo:
 *
 *      GET  /estado      ¿está?, versión y si este sitio ya puede imprimir
 *      POST /permiso     pide al cajero, en un aviso de ESTE programa, dejar
 *                        imprimir al sitio (la página no puede contestarlo)
 *      GET  /impresoras  las de Windows y cuál le toca a cada tipo
 *      POST /config      { ticket, hoja }: cambia la impresora de cada tipo
 *      POST /imprime     { tipo: 'ticket'|'hoja', titulo, html, base }
 *      POST /prueba      { tipo }: la hoja de prueba en la impresora de ese tipo
 *
 *  Qué impresora va con cada tipo se elige SOLO en Huubie › Configuración ›
 *  Impresoras (Dueño y Supervisor, casilla «Configurar impresoras de la PC»).
 *  El menú del ícono (clic) solo la enseña; trae además la prueba, la carpeta
 *  de los PDF, los sitios permitidos, el registro y abrir con Windows.
 * ========================================================================== */
'use strict';

const { app, BrowserWindow, Menu, Tray, dialog, nativeImage, shell } = require('electron');
const fs   = require('fs');
const path = require('path');

const cfg       = require('./config');
const servidor  = require('./servidor');
const doc       = require('./documento');
const icono     = require('./icono');
const impresora = require('./impresora');

// Carpeta de datos sin acento ni espacio: %APPDATA%\huubie-impresion.
// HUUBIE_IMPRESION_DATOS la cambia (pruebas: no tocan la configuración de la PC).
app.setPath('userData', process.env.HUUBIE_IMPRESION_DATOS || path.join(app.getPath('appData'), 'huubie-impresion'));
app.setAppUserModelId('com.coffeesoft.huubie.impresion');

// No pinta nada en pantalla: sin GPU gasta menos y no depende del controlador de video de la caja.
app.disableHardwareAcceleration();

if (!app.requestSingleInstanceLock()) {
    app.quit();
    process.exit(0);
}

const DATOS    = app.getPath('userData');
const ARCHIVO  = path.join(DATOS, 'impresoras.json');
const REGISTRO = path.join(DATOS, 'registro.log');

let docs    = '';
let config  = null;
let tray    = null;
let ultimo  = null;     // { ok, tipo, texto, hora }
let abierto = false;    // el menú del ícono ya está abierto

// -- Registro --

// Lo último que pasó, para revisar una caja: «Ver registro» en el menú. Se rota a los 512 KB.
function anota(texto) {
    try {
        fs.mkdirSync(DATOS, { recursive: true });

        if (fs.existsSync(REGISTRO) && fs.statSync(REGISTRO).size > 512 * 1024) fs.renameSync(REGISTRO, REGISTRO + '.1');

        fs.appendFileSync(REGISTRO, `${new Date().toISOString()} ${texto}\n`);
    } catch (e) { /* sin registro no se detiene nada */ }
}

// -- Configuración --

function guarda() {
    cfg.guarda(ARCHIVO, config);
    tooltip();
}

// '' → «Predeterminada de Windows», '__pdf__' → «Guardar PDF».
function nombre(valor) {
    if (valor === cfg.PDF) return 'Guardar PDF';

    return valor || 'Predeterminada de Windows';
}

function aplicaInicio() {
    if (!app.isPackaged) return;   // desde el repo no se registra electron.exe en el arranque de Windows

    app.setLoginItemSettings({ openAtLogin: config.inicio, path: process.execPath });
}

// -- Imprimir --

async function imprimeTipo(tipo, titulo, html, base) {
    if (!cfg.TIPOS.includes(tipo)) return { _status: 400, ok: false, error: 'tipo', mensaje: 'Tipo de documento desconocido.' };
    if (typeof html !== 'string' || !html.trim()) return { _status: 400, ok: false, error: 'vacio', mensaje: 'El documento llegó vacío.' };

    const destino = config[tipo];
    const titulo2 = String(titulo || '').slice(0, 120);

    // Una impresora que ya no está en Windows: se dice claro, antes de que Chrome diga «Invalid deviceName».
    if (destino && destino !== cfg.PDF) {
        const { impresoras } = await impresora.lista();

        if (!impresoras.some((p) => p.nombre === destino)) {
            anota(`FALLA ${tipo} «${titulo2}»: no existe la impresora ${destino}`);
            marca(false, tipo, `«${destino}» ya no está en esta PC`);

            return { _status: 500, ok: false, error: 'sin-impresora', mensaje: `La impresora «${destino}» ya no está en esta PC.`, impresora: destino };
        }
    }

    try {
        const r = await impresora.imprime({ titulo: titulo2, html, base, impresora: destino, carpetaPdf: config.carpetaPdf });

        anota(`OK ${tipo} «${titulo2}» → ${r.archivo || nombre(destino)}`);
        marca(true, tipo, r.archivo ? path.basename(r.archivo) : nombre(destino));

        return Object.assign({ ok: true, tipo, nombre: nombre(destino) }, r);
    } catch (e) {
        anota(`FALLA ${tipo} «${titulo2}» en ${nombre(destino)}: ${e.message}`);
        marca(false, tipo, e.message);

        return { _status: 500, ok: false, error: 'impresion', mensaje: e.message, impresora: destino };
    }
}

function marca(ok, tipo, texto) {
    const d = new Date();

    ultimo = { ok, tipo, texto, hora: `${d.getHours()}:${String(d.getMinutes()).padStart(2, '0')}` };
    tooltip();
}

function prueba(tipo) {
    if (!cfg.TIPOS.includes(tipo)) return Promise.resolve({ _status: 400, ok: false, error: 'tipo' });

    return imprimeTipo(tipo, `Prueba de ${tipo === 'hoja' ? 'hojas' : 'tickets'}`, doc.prueba(tipo, nombre(config[tipo])), '');
}

// -- Permiso por sitio --

/*  El aviso sale sobre todo lo demás: su dueño es una ventana invisible
    «siempre encima». Un sitio que ya se rechazó no vuelve a preguntar en 10
    minutos, y solo hay un aviso a la vez: un sitio no puede llenar la caja de avisos. */
const pidiendo = new Map();
const rechazos = new Map();

async function pregunta(opciones) {
    const duenio = new BrowserWindow({ width: 1, height: 1, show: false, frame: false, skipTaskbar: true, transparent: true, alwaysOnTop: true });

    duenio.setAlwaysOnTop(true, 'screen-saver');
    duenio.show();
    duenio.focus();

    try {
        return await dialog.showMessageBox(duenio, opciones);
    } finally {
        if (!duenio.isDestroyed()) duenio.destroy();
    }
}

function pidePermiso(origen) {
    if (pidiendo.has(origen)) return pidiendo.get(origen);
    if (pidiendo.size) return Promise.resolve(false);
    if (Date.now() - (rechazos.get(origen) || 0) < 10 * 60 * 1000) return Promise.resolve(false);

    const p = pregunta({
        type:      'question',
        title:     'Huubie Impresión',
        message:   '¿Dejar que este sitio imprima en esta PC?',
        detail:    `${origen}\n\nPermítelo solo si es el sistema Huubie de tu negocio. Desde entonces sus tickets y hojas salen directo, sin vista previa.`,
        buttons:   ['Permitir', 'No permitir'],
        defaultId: 0,
        cancelId:  1,
        noLink:    true
    }).then(({ response }) => {
        const si = response === 0;

        if (si) {
            config.sitios = [...new Set([...config.sitios, origen])];
            guarda();
            anota(`Sitio permitido: ${origen}`);
        } else {
            rechazos.set(origen, Date.now());
            anota(`Sitio rechazado: ${origen}`);
        }

        return si;
    }).finally(() => pidiendo.delete(origen));

    pidiendo.set(origen, p);

    return p;
}

// -- Servidor --

const rutas = {
    'GET /estado': {
        libre: true,
        fn: ({ permitido }) => ({ ok: true, app: 'huubie-impresion', version: app.getVersion(), permitido, config: permitido ? cfg.publica(config) : null })
    },
    'POST /permiso': {
        libre: true,
        fn: async ({ origen, local, permitido }) => ({ ok: true, permitido: local || permitido || await pidePermiso(origen) })
    },
    'GET /impresoras': {
        fn: async () => Object.assign({ ok: true, config: cfg.publica(config) }, await impresora.lista())
    },
    'POST /config': {
        fn: ({ cuerpo }) => {
            config = cfg.cambia(config, cuerpo, docs);
            guarda();
            anota(`Impresoras: ticket = ${nombre(config.ticket)} · hoja = ${nombre(config.hoja)}`);

            return { ok: true, config: cfg.publica(config) };
        }
    },
    'POST /imprime': {
        fn: ({ cuerpo }) => imprimeTipo(cuerpo.tipo, cuerpo.titulo, cuerpo.html, cuerpo.base)
    },
    'POST /prueba': {
        fn: ({ cuerpo }) => prueba(cuerpo.tipo)
    }
};

function escucha() {
    const s = servidor.crea({ permitido: (o) => config.sitios.includes(cfg.origen(o)), rutas, anota });

    s.on('error', (e) => {
        anota('No se pudo escuchar: ' + e.message);

        dialog.showErrorBox('Huubie Impresión', e.code === 'EADDRINUSE'
            ? `Otro programa ya usa el puerto ${servidor.PUERTO}. Cierra el otro Huubie Impresión o reinicia la PC.`
            : `No se pudo abrir el servidor local: ${e.message}`);

        app.exit(1);
    });

    s.listen(servidor.PUERTO, '127.0.0.1', () => anota(`Escuchando en 127.0.0.1:${servidor.PUERTO} (v${app.getVersion()})`));
}

// -- Ícono y menú --

function imagen() {
    const img = nativeImage.createEmpty();

    [[1, 16], [1.5, 24], [2, 32]].forEach(([escala, n]) => {
        img.addRepresentation({ scaleFactor: escala, width: n, height: n, dataURL: 'data:image/png;base64,' + icono.png(n).toString('base64') });
    });

    return img;
}

function tooltip() {
    if (!tray) return;

    const ult = ultimo ? `\nÚltimo (${ultimo.hora}): ${ultimo.ok ? '' : 'NO salió · '}${ultimo.texto}` : '';

    // Windows corta el tooltip a 127 letras.
    tray.setToolTip(`Huubie Impresión\nTickets: ${nombre(config.ticket)}\nHojas: ${nombre(config.hoja)}${ult}`.slice(0, 127));
}

async function eligeCarpeta() {
    const r = await dialog.showOpenDialog({ title: 'Carpeta de los PDF', defaultPath: config.carpetaPdf, properties: ['openDirectory', 'createDirectory'] });

    if (r.canceled || !r.filePaths[0]) return;

    config.carpetaPdf = r.filePaths[0];
    guarda();
}

async function quitaSitio(origen) {
    const r = await dialog.showMessageBox({
        type: 'warning', title: 'Huubie Impresión', noLink: true,
        message: `¿Quitar ${origen}?`,
        detail: 'Ese sitio ya no podrá imprimir directo; la próxima vez lo volverá a pedir.',
        buttons: ['Quitar', 'Cancelar'], defaultId: 1, cancelId: 1
    });

    if (r.response !== 0) return;

    config.sitios = config.sitios.filter((s) => s !== origen);
    guarda();
    anota(`Sitio quitado: ${origen}`);
}

async function pruebaMenu(tipo) {
    const r = await prueba(tipo);

    if (!r.ok) dialog.showErrorBox('Huubie Impresión', `La prueba no salió: ${r.mensaje || r.error}`);
    else if (r.archivo) shell.showItemInFolder(r.archivo);
}

/*  Las impresoras se enseñan, no se cambian: eso es de Huubie › Configuración ›
    Impresoras, que solo ven el Dueño y el Supervisor. Aquí cualquiera en la caja
    puede abrir el menú. */
function menu() {
    const sitios = config.sitios.length
        ? config.sitios.map((s) => ({ label: s, submenu: [{ label: 'Quitar…', click: () => quitaSitio(s) }] }))
        : [{ label: 'Ninguno todavía: se piden desde Huubie', enabled: false }];

    return Menu.buildFromTemplate([
        { label: `Huubie Impresión ${app.getVersion()}`, enabled: false },
        { type: 'separator' },
        { label: `Tickets: ${nombre(config.ticket)}`, enabled: false },
        { label: `Hojas: ${nombre(config.hoja)}`, enabled: false },
        { label: 'Se cambian en Huubie › Configuración › Impresoras', enabled: false },
        { type: 'separator' },
        { label: 'Imprimir prueba', submenu: [{ label: 'Ticket', click: () => pruebaMenu('ticket') }, { label: 'Hoja', click: () => pruebaMenu('hoja') }] },
        { type: 'separator' },
        { label: 'Carpeta de los PDF…', click: eligeCarpeta },
        { label: 'Abrir la carpeta de los PDF', click: () => { fs.mkdirSync(config.carpetaPdf, { recursive: true }); shell.openPath(config.carpetaPdf); } },
        { label: 'Sitios que pueden imprimir', submenu: sitios },
        { label: 'Ver registro', click: () => shell.openPath(REGISTRO) },
        { type: 'separator' },
        { label: 'Abrir al iniciar Windows', type: 'checkbox', checked: config.inicio, enabled: app.isPackaged, click: (item) => { config.inicio = item.checked; guarda(); aplicaInicio(); } },
        { label: 'Salir', click: () => app.exit(0) }
    ]);
}

function abreMenu() {
    if (abierto) return;

    abierto = true;

    try {
        tray.popUpContextMenu(menu());
    } finally {
        abierto = false;
    }
}

// -- Arranque --

app.on('second-instance', () => {
    if (tray) tray.displayBalloon({ title: 'Huubie Impresión', content: 'Ya está abierto: es el ícono junto al reloj.', iconType: 'info' });
});

// Las ventanas escondidas van y vienen: cerrarlas no cierra el programa.
app.on('window-all-closed', () => {});

app.whenReady().then(() => {
    docs = app.getPath('documents');

    const nuevo = !fs.existsSync(ARCHIVO);

    config = cfg.lee(ARCHIVO, docs);

    if (nuevo) guarda();

    aplicaInicio();
    escucha();

    tray = new Tray(imagen());
    tray.on('click', abreMenu);
    tray.on('right-click', abreMenu);
    tooltip();

    if (nuevo) {
        tray.displayBalloon({
            title: 'Huubie Impresión está listo',
            content: 'Las impresoras se eligen en Huubie › Configuración › Impresoras (Dueño o Supervisor).',
            iconType: 'info'
        });
    }
});
