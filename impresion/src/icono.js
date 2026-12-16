/*  El ícono de Huubie Impresión, dibujado aquí: un cuadro redondeado
    terracota (la marca de pro, rgb 192 90 64) con una impresora blanca y su
    hoja. Sin archivos de imagen: la bandeja lo pide en 16, 24 y 32 px y el
    instalador en 256 (build/instalador.js lo guarda como PNG).

    png(tamaño) → Buffer con el PNG. Sin Electron. */
'use strict';

const zlib = require('zlib');

const MARCA  = [192, 90, 64];
const BLANCO = [255, 255, 255];

// Figuras en una rejilla de 32: [x0, y0, x1, y1, radio, color].
const FIGURAS = [
    [0, 0, 32, 32, 7, MARCA],          // fondo
    [10, 5, 22, 13, 1, BLANCO],        // hoja que entra
    [5, 11, 27, 22, 2.5, BLANCO],      // cuerpo
    [8, 18, 24, 20, 0, MARCA],         // ranura
    [10, 19, 22, 28, 1, BLANCO],       // hoja que sale
    [12, 22, 20, 23, 0, MARCA],        // renglones
    [12, 25, 18, 26, 0, MARCA],
    [22, 13.5, 24.5, 15.5, 1, MARCA]   // luz
];

function dentro(x, y, [x0, y0, x1, y1, r]) {
    if (x < x0 || x > x1 || y < y0 || y > y1) return false;

    const cx = Math.min(Math.max(x, x0 + r), x1 - r);
    const cy = Math.min(Math.max(y, y0 + r), y1 - r);

    return (x - cx) ** 2 + (y - cy) ** 2 <= r * r;
}

// RGBA, con 4×4 muestras por pixel para que las orillas salgan suaves.
function pixeles(n) {
    const datos = Buffer.alloc(n * n * 4);
    const m = 4;

    for (let py = 0; py < n; py++) {
        for (let px = 0; px < n; px++) {
            let r = 0, g = 0, b = 0, a = 0;

            for (let sy = 0; sy < m; sy++) {
                for (let sx = 0; sx < m; sx++) {
                    const x = (px + (sx + .5) / m) * 32 / n;
                    const y = (py + (sy + .5) / m) * 32 / n;
                    let color = null;

                    FIGURAS.forEach((f) => { if (dentro(x, y, f)) color = f[5]; });

                    if (color) {
                        r += color[0];
                        g += color[1];
                        b += color[2];
                        a += 1;
                    }
                }
            }

            const i = (py * n + px) * 4;

            datos[i]     = a ? Math.round(r / a) : 0;
            datos[i + 1] = a ? Math.round(g / a) : 0;
            datos[i + 2] = a ? Math.round(b / a) : 0;
            datos[i + 3] = Math.round(255 * a / (m * m));
        }
    }

    return datos;
}

// -- PNG --

const TABLA = new Int32Array(256).map((_, n) => {
    let c = n;

    for (let k = 0; k < 8; k++) c = c & 1 ? 0xEDB88320 ^ (c >>> 1) : c >>> 1;

    return c;
});

function crc(buf) {
    let c = -1;

    for (let i = 0; i < buf.length; i++) c = TABLA[(c ^ buf[i]) & 255] ^ (c >>> 8);

    return (c ^ -1) >>> 0;
}

function bloque(tipo, datos) {
    const largo = Buffer.alloc(4);
    const suma  = Buffer.alloc(4);
    const todo  = Buffer.concat([Buffer.from(tipo, 'ascii'), datos]);

    largo.writeUInt32BE(datos.length);
    suma.writeUInt32BE(crc(todo));

    return Buffer.concat([largo, todo, suma]);
}

function png(n) {
    const rgba = pixeles(n);
    const filas = Buffer.alloc(n * (n * 4 + 1));

    for (let y = 0; y < n; y++) rgba.copy(filas, y * (n * 4 + 1) + 1, y * n * 4, (y + 1) * n * 4);

    const ihdr = Buffer.alloc(13);

    ihdr.writeUInt32BE(n, 0);
    ihdr.writeUInt32BE(n, 4);
    ihdr[8] = 8;   // bits por canal
    ihdr[9] = 6;   // RGBA

    return Buffer.concat([
        Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]),
        bloque('IHDR', ihdr),
        bloque('IDAT', zlib.deflateSync(filas)),
        bloque('IEND', Buffer.alloc(0))
    ]);
}

module.exports = { pixeles, png };
