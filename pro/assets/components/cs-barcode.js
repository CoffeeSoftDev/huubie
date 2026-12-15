/*
    CoffeeSoft Component: csBarcodeSvg
    Código de barras Code 128 en SVG, sin librerías. Es el que leen los
    lectores de caja de solo barras (los mismos de los productos), que no
    leen QR.

    Uso:
        el.innerHTML = csBarcodeSvg('48217730', { height: 60 });

    Solo dígitos y largo par (un número de tarjeta de 8): código C, dos
    dígitos por barra (más corto y más fácil de leer). Lo demás (letras,
    guiones): código B, del espacio (32) a la tilde (126). Otra cosa → ''.

    El SVG lleva su margen blanco a cada lado (10 módulos: sin él el lector
    no encuentra el inicio) y se estira al ancho de quien lo contiene
    (preserveAspectRatio none): dale ancho y alto por CSS. Las barras van
    nítidas (crispEdges) para que la impresora no las emborrone.
*/

// Ancho de barra y espacio de cada símbolo (barra, espacio, barra, espacio, barra, espacio), en módulos. 103/104/105 = inicio A/B/C; 106 = fin.
const CS_CODE128 = [
    '212222', '222122', '222221', '121223', '121322', '131222', '122213', '122312', '132212', '221213',
    '221312', '231212', '112232', '122132', '122231', '113222', '123122', '123221', '223211', '221132',
    '221231', '213212', '223112', '312131', '311222', '321122', '321221', '312212', '322112', '322211',
    '212123', '212321', '232121', '111323', '131123', '131321', '112313', '132113', '132311', '211313',
    '231113', '231311', '112133', '112331', '132131', '113123', '113321', '133121', '313121', '211331',
    '231131', '213113', '213311', '213131', '311123', '311321', '331121', '312113', '312311', '332111',
    '314111', '221411', '431111', '111224', '111422', '121124', '121421', '141122', '141221', '112214',
    '112412', '122114', '122411', '142112', '142211', '241211', '221114', '413111', '241112', '134111',
    '111242', '121142', '121241', '114212', '124112', '124211', '411212', '421112', '421211', '212141',
    '214121', '412121', '111143', '111341', '131141', '114113', '114311', '411113', '411311', '113141',
    '114131', '311141', '411131', '211412', '211214', '211232', '2331112'
];

// Los símbolos de un texto: inicio, datos y dígito de control (sin el fin). null si trae algo que Code 128 B no lleva.
function csCode128Values(text) {
    const s = String(text ?? '');

    if (!s) return null;

    let values;

    if (/^\d+$/.test(s) && s.length % 2 === 0) {
        values = [105];

        for (let i = 0; i < s.length; i += 2) values.push(Number(s.substr(i, 2)));
    } else {
        values = [104];

        for (const ch of s) {
            const code = ch.charCodeAt(0);

            if (code < 32 || code > 126) return null;

            values.push(code - 32);
        }
    }

    // El de control: el inicio más cada símbolo por su lugar, módulo 103.
    const check = values.reduce((sum, v, i) => sum + v * (i === 0 ? 1 : i), 0) % 103;

    values.push(check);

    return values;
}

/*  Las barras en 0 y 1 (1 = barra), un carácter por módulo, del inicio al
    fin sin el margen. Sirve para comparar con otro generador. */
function csCode128Modules(text) {
    const values = csCode128Values(text);

    if (!values) return '';

    const widths = values.map((v) => CS_CODE128[v]).join('') + CS_CODE128[106];
    let out      = '';

    for (let i = 0; i < widths.length; i++) out += (i % 2 === 0 ? '1' : '0').repeat(Number(widths[i]));

    return out;
}

/*  El SVG. opts: height (alto en módulos, 60), color ('#000'), quiet
    (margen a cada lado en módulos, 10), label (texto para el lector de
    pantalla; por defecto el mismo número). */
function csBarcodeSvg(text, opts = {}) {
    const modules = csCode128Modules(text);

    if (!modules) return '';

    const height = Number(opts.height) || 60;
    const quiet  = opts.quiet !== undefined ? Number(opts.quiet) : 10;
    const color  = opts.color || '#000';
    const label  = String(opts.label ?? text).replace(/[<>&"]/g, '');
    let rects    = '';

    // Cada racha de 1 es una barra.
    for (let i = 0; i < modules.length;) {
        if (modules[i] !== '1') { i++; continue; }

        let w = 0;

        while (modules[i + w] === '1') w++;

        rects += `<rect x="${quiet + i}" y="0" width="${w}" height="${height}"/>`;
        i += w;
    }

    const width = modules.length + quiet * 2;

    return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${width} ${height}" preserveAspectRatio="none" shape-rendering="crispEdges" role="img" aria-label="Código de barras ${label}">`
         + `<rect width="${width}" height="${height}" fill="#fff"/><g fill="${color}">${rects}</g></svg>`;
}

if (typeof module !== 'undefined' && module.exports) module.exports = { csBarcodeSvg, csCode128Modules, csCode128Values };
