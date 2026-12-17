/* ============================================================================
 *  El instalador de Huubie Impresión (.exe), para cada caja
 *
 *      npm run instalador   →   dist/instalador/HuubieImpresion-instalador-<versión>.exe
 *
 *  Igual que el de coffeeSpace (erp-pro › isla/build/instalador.js):
 *    - Se arma en dist/app solo lo que corre (src/ y un package.json sin
 *      dependencias) y electron-builder hace el NSIS con el Electron que ya
 *      está en node_modules (no baja otro).
 *    - electron-builder escribe FUERA del proyecto (%TEMP%) y aquí solo se
 *      copia el .exe: dentro de dist/ el editor o el antivirus agarran lo
 *      recién extraído y la segunda vez falla con EBUSY.
 *    - Un clic: se instala para ese usuario de Windows (sin administrador) en
 *      %LOCALAPPDATA%\Programs, con acceso en Inicio y en el escritorio, y abre
 *      al terminar. Desde ahí se abre solo con Windows (main.js › aplicaInicio).
 *    - Sin firma digital: la primera vez Windows avisa «Windows protegió tu PC»
 *      → «Más información» → «Ejecutar de todas formas».
 *
 *  El ícono sale de src/icono.js (256 px) y queda en dist/icono.png.
 *
 *  Una copia sin versión queda en pro/descargas/HuubieImpresion-instalador.exe:
 *  es el enlace «Descarga el instalador» de Impresoras de esta PC
 *  (pro/app/order › components/impresoras.js). No va a git (pesa ~80 MB): en
 *  el servidor se sube a mano a esa misma ruta.
 * ========================================================================== */
'use strict';

const fs   = require('fs');
const os   = require('os');
const path = require('path');

const RAIZ     = path.join(__dirname, '..');
const DIST     = path.join(RAIZ, 'dist');
const APP      = path.join(DIST, 'app');
const ICONO    = path.join(DIST, 'icono.png');
const SALIDA   = path.join(os.tmpdir(), 'huubie-impresion-instalador');
const FINAL    = path.join(DIST, 'instalador');
const ELECTRON = path.join(RAIZ, 'node_modules', 'electron');
const PKG      = JSON.parse(fs.readFileSync(path.join(RAIZ, 'package.json'), 'utf8'));
const DESCARGA = path.join(RAIZ, '..', 'pro', 'descargas', 'HuubieImpresion-instalador.exe');

function arma() {
    fs.rmSync(APP, { recursive: true, force: true });
    fs.cpSync(path.join(RAIZ, 'src'), path.join(APP, 'src'), { recursive: true });

    fs.writeFileSync(path.join(APP, 'package.json'), JSON.stringify({
        name:        PKG.name,
        productName: PKG.productName,
        version:     PKG.version,
        description: PKG.description,
        author:      PKG.author,
        license:     PKG.license,
        private:     true,
        main:        PKG.main
    }, null, 2) + '\n');

    fs.writeFileSync(ICONO, require('../src/icono').png(256));
}

async function instalador() {
    const builder = require('electron-builder');
    const version = JSON.parse(fs.readFileSync(path.join(ELECTRON, 'package.json'), 'utf8')).version;

    return builder.build({
        projectDir: RAIZ,
        targets: builder.Platform.WINDOWS.createTarget('nsis', builder.Arch.x64),
        config: {
            appId:           'com.coffeesoft.huubie.impresion',   // el mismo de app.setAppUserModelId en main.js
            productName:     'Huubie Impresión',
            copyright:       'CoffeeSoft',
            directories:     { app: 'dist/app', output: SALIDA },
            electronDist:    path.join(ELECTRON, 'dist'),
            electronVersion: version,
            npmRebuild:      false,
            files:           ['**/*'],
            win: {
                target:       'nsis',
                icon:         ICONO,
                executableName: 'HuubieImpresion',
                artifactName: 'HuubieImpresion-instalador-${version}.${ext}'
            },
            nsis: {
                oneClick:                true,
                perMachine:              false,
                shortcutName:            'Huubie Impresión',
                createDesktopShortcut:   true,
                createStartMenuShortcut: true,
                runAfterFinish:          true,
                deleteAppDataOnUninstall: false   // desinstalar no borra qué impresora va con cada tipo
            }
        }
    });
}

(async () => {
    arma();
    console.log('Armado dist/app (v' + PKG.version + ').');

    if (process.argv.includes('--solo-armar')) return;

    const hechos = await instalador();

    fs.mkdirSync(FINAL, { recursive: true });

    hechos.filter((f) => /\.exe$/i.test(f)).forEach((f) => {
        const a = path.join(FINAL, path.basename(f));

        fs.copyFileSync(f, a);
        console.log('Instalador: ' + a);

        fs.mkdirSync(path.dirname(DESCARGA), { recursive: true });
        fs.copyFileSync(f, DESCARGA);
        console.log('Descarga de pro: ' + DESCARGA);
    });

    console.log('Sin instalar (para probarlo): ' + path.join(SALIDA, 'win-unpacked', 'HuubieImpresion.exe'));
})().catch((e) => {
    console.error(e && e.stack || e);
    process.exit(1);
});
