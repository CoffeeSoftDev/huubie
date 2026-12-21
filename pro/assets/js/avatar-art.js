/*  AvatarArt: los dibujos del avatar de quien no tiene foto («Vario»).

    users.color guarda una de dos cosas:
      '#AEC6F4'  Plano: un color, con sus iniciales encima.
      'w:330'    Vario: un dibujo de colores planos, sin iniciales. La letra es
                 el dibujo (w atardecer, m montaña, d dunas) y el número cuánto
                 se le giran los colores (0 a 359). El servidor revisa el
                 formato en avatarColor() (core/helpers/_CoffeeSoft.php).

    src() lo entrega como imagen (data:), así que cada avatar lo pinta igual que
    una foto. Se carga antes de navbar.js en todas las páginas y en el login. */
window.AvatarArt = (function () {

    // -- Dibujos --

    // Caja de 100 x 100. bg es lo de más atrás; cada zona es [color, orilla de
    // izquierda a derecha] y ocupa todo lo que queda debajo de su orilla. Van de
    // atrás para adelante.
    const ART = {
        w: {
            bg: '#FECDA2',
            zones: [
                ['#FFBA60', [[-1, 31], [10, 32], [25, 31.5], [45, 29], [60, 27.3], [75, 27], [88, 28.5], [101, 31]]],
                ['#FF983A', [[-1, 36.5], [10, 36.4], [20, 37.2], [30, 39.6], [40, 42.7], [50, 45.1], [62, 46.1], [72, 45.7], [82, 44.4], [92, 42.5], [101, 40.8]]],
                ['#FF5F12', [[-1, 41.2], [10, 41.5], [20, 43.2], [30, 46.6], [40, 51.3], [50, 55.2], [62, 56.8], [72, 56.2], [82, 54.5], [92, 51.7], [101, 49.2]]],
                ['#8459CF', [[-1, 66.5], [10, 64.5], [20, 62.2], [30, 60.5], [38, 60], [46, 60.7], [55, 61.7], [65, 61.5], [80, 60], [90, 58.2], [101, 56.4]]],
                ['#623CC8', [[-1, 75.2], [10, 74.1], [20, 72], [30, 69.5], [42, 66.3], [54, 64.2], [66, 63.6], [80, 64.9], [90, 67.5], [101, 70.8]]],
                ['#3D2277', [[-1, 78.5], [10, 76.4], [22, 74.8], [35, 74.1], [50, 74.1], [62, 75.1], [74, 77.2], [88, 80.9], [101, 83.5]]],
                ['#0D1026', [[-1, 88.9], [15, 88.2], [35, 86.3], [50, 84.7], [65, 83.9], [78, 84.6], [90, 87], [101, 90.8]]]
            ]
        },
        m: {
            bg: '#AFCDFF',
            zones: [
                ['#98BBFF', [[62, 101], [68, 66], [73, 47], [77, 34], [80, 23], [83, 14], [87, 7], [92, -1], [101, -1]]],
                ['#6A95FF', [[55, 76], [66, 74], [75, 71.5], [84, 66], [92, 58], [101, 46]]],
                ['#5A80FE', [[-1, -1], [14, -1], [16.5, 5], [23, 8.5], [29, 14.5], [36, 18], [39.5, 24], [43.5, 32], [49, 40], [55, 50], [60, 60], [65, 70], [71, 79], [80, 91], [88, 101]]],
                ['#3C50E2', [[-1, 54], [10, 55.5], [21, 58], [30, 61.5], [39, 68], [45, 76], [51, 83], [59, 90], [67, 95.5], [74, 101]]]
            ]
        },
        d: {
            bg: '#3F9AD3',
            zones: [
                ['#D5DEF5', [[20, 9], [34, 16], [40, 18.6], [50, 20], [60, 19.7], [70, 19.5], [78, 22], [86, 24.5], [92, 26.5], [101, 30]]],
                ['#FDA844', [[45, 25], [56, 28], [66, 31], [78, 33.5], [90, 36.2], [101, 38.5]]],
                ['#FA5F50', [[-1, -8], [10, 0], [19, 7], [24, 11], [30, 15.5], [36, 20.5], [42, 24], [50, 26.5], [57, 29], [62, 32.5], [67, 36.5], [74, 39], [82, 42], [89, 46], [94, 49], [101, 51]]],
                ['#FF0F45', [[-1, 45], [10, 46.3], [20, 48], [30, 51], [40, 55], [50, 60], [60, 65], [70, 69.5], [80, 72.5], [90, 75], [101, 77]]],
                ['#D3267D', [[-1, 56], [15, 57], [30, 60.5], [45, 66], [60, 73], [75, 79], [90, 83], [101, 85]]],
                ['#743B80', [[-1, 72], [15, 73], [30, 76], [45, 80], [60, 85], [75, 90], [90, 94], [101, 96]]]
            ]
        }
    };

    // Los que se ofrecen, en orden.
    const PRESETS = [
        ['Atardecer', 'w:0'], ['Montaña', 'm:0'], ['Dunas', 'd:0'], ['Lavanda', 'm:30'], ['Bahía', 'w:300'],
        ['Cereza', 'm:120'], ['Menta', 'm:270'], ['Coral', 'w:330'], ['Rosa', 'm:90'], ['Fucsia', 'd:330']
    ];

    // Giros que saca el dado en cada dibujo: [desde, cuántos grados]. Fuera de
    // ahí salen amarillos, olivas y cafés, o morado con verde.
    const TURNS = { w: [285, 80], m: [245, 245], d: [305, 65] };

    // -- Curvas --

    const round = (n) => Math.round(n * 10) / 10;

    // Curva suave que pasa por todos los puntos (Catmull-Rom escrita como Bézier).
    function curve(p) {
        let d = `M${round(p[0][0])} ${round(p[0][1])}`;

        for (let i = 0; i < p.length - 1; i++) {
            const a = p[i - 1] || p[i], b = p[i], c = p[i + 1], e = p[i + 2] || c;

            d += `C${round(b[0] + (c[0] - a[0]) / 6)} ${round(b[1] + (c[1] - a[1]) / 6)}`
               + ` ${round(c[0] - (e[0] - b[0]) / 6)} ${round(c[1] - (e[1] - b[1]) / 6)}`
               + ` ${round(c[0])} ${round(c[1])}`;
        }

        return d;
    }

    // -- Color --

    const toLinear = (c) => (c <= .04045 ? c / 12.92 : Math.pow((c + .055) / 1.055, 2.4));
    const toScreen = (c) => (c <= .0031308 ? c * 12.92 : 1.055 * Math.pow(c, 1 / 2.4) - .055);

    // Gira el tono sin cambiar qué tan claro se ve (OKLCH): con el giro de HSL
    // un naranja se volvía verde neón. Si el tono no existe en pantalla con esa
    // fuerza, se apaga poco a poco hasta que existe.
    function turn(hex, degrees) {
        if (!degrees) return hex;

        const [r, g, b] = [1, 3, 5].map((i) => toLinear(parseInt(hex.slice(i, i + 2), 16) / 255));
        const l = Math.cbrt(.4122214708 * r + .5363325363 * g + .0514459929 * b);
        const m = Math.cbrt(.2119034982 * r + .6806995451 * g + .1073969566 * b);
        const s = Math.cbrt(.0883024619 * r + .2817188376 * g + .6299787005 * b);

        const light = .2104542553 * l + .793617785 * m - .0040720468 * s;
        const A     = 1.9779984951 * l - 2.428592205 * m + .4505937099 * s;
        const B     = .0259040371 * l + .7827717662 * m - .808675766 * s;
        const hue   = Math.atan2(B, A) + degrees * Math.PI / 180;

        let chroma = Math.hypot(A, B);
        let rgb;

        do {
            const a = chroma * Math.cos(hue), k = chroma * Math.sin(hue);
            const x = Math.pow(light + .3963377774 * a + .2158037573 * k, 3);
            const y = Math.pow(light - .1055613458 * a - .0638541728 * k, 3);
            const z = Math.pow(light - .0894841775 * a - 1.291485548 * k, 3);

            rgb = [
                4.0767416621 * x - 3.3077115913 * y + .2309699292 * z,
                -1.2684380046 * x + 2.6097574011 * y - .3413193965 * z,
                -.0041960863 * x - .7034186147 * y + 1.707614701 * z
            ];
            chroma *= .96;
        } while (chroma > .002 && rgb.some((c) => c < -.001 || c > 1.001));

        return '#' + rgb.map((c) => Math.round(toScreen(Math.min(1, Math.max(0, c))) * 255).toString(16).padStart(2, '0')).join('').toUpperCase();
    }

    // -- Lo que usan las páginas --

    const cache = {};

    function is(value) {
        const m = /^([wmd]):(\d{1,3})$/.exec(value || '');
        return !!m && Number(m[2]) < 360;
    }

    // El dibujo como imagen, o '' si el valor es un color plano (o nada).
    function src(value) {
        if (!is(value)) return '';

        if (!cache[value]) {
            const [id, degrees] = value.split(':');
            const art = ART[id];

            const zones = art.zones.map(([color, edge]) => {
                const last = edge[edge.length - 1];
                return `<path d="${curve(edge)}L${last[0]} 101L${edge[0][0]} 101Z" fill="${turn(color, Number(degrees))}"/>`;
            }).join('');

            cache[value] = 'data:image/svg+xml,' + encodeURIComponent(
                `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><rect width="100" height="100" fill="${turn(art.bg, Number(degrees))}"/>${zones}</svg>`
            );
        }

        return cache[value];
    }

    function random() {
        const ids = Object.keys(TURNS);
        const id  = ids[Math.floor(Math.random() * ids.length)];
        const [from, span] = TURNS[id];

        return `${id}:${(from + Math.floor(Math.random() * span)) % 360}`;
    }

    // Las muestras de «Vario» (van dentro de un .pg-swatches): las fijas, el
    // lugar del que salió en el dado y el dado. value: el que tiene la persona.
    function swatches(value) {
        const own = is(value) && !PRESETS.some((p) => p[1] === value);

        const button = (name, v, cls) => `<button type="button" class="pg-swatch is-art ${cls || ''} ${v && v === value ? 'is-on' : ''}" data-art="${v}" title="${name}" aria-label="${name}" ${v ? '' : 'hidden'}><img src="${src(v)}" alt=""></button>`;

        return PRESETS.map(([name, v]) => button(name, v)).join('')
             + button('Al azar', own ? value : '', 'is-rolled')
             + '<button type="button" class="pg-swatch is-dice" title="Sacar otro al azar" aria-label="Sacar otro al azar"><i data-lucide="dices"></i></button>';
    }

    // Enciende las muestras de swatches(). pick(muestra, valor) al elegir una; el
    // dado llena siempre el mismo lugar: la fila no crece con cada tirada.
    function bind(box, pick) {
        box.addEventListener('click', (e) => {
            let swatch = e.target.closest('.is-art');

            if (e.target.closest('.is-dice')) {
                swatch = box.querySelector('.is-rolled');
                swatch.dataset.art = random();
                swatch.querySelector('img').src = src(swatch.dataset.art);
                swatch.hidden = false;
            }

            if (swatch) pick(swatch, swatch.dataset.art);
        });
    }

    return { is, src, random, swatches, bind };
})();
