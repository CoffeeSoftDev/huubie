/*  Huubie · Menu lateral de pro/

    Un SIDEBAR DE ACORDEON, el mismo en todas las paginas: Inicio arriba, los
    modulos que la empresa contrato y le tocan a quien entra, y al pie las
    salidas fijas (extras: Configuración, Mi perfil y, para root, Developer y
    Empresas). El arbol lo manda el servidor (ctrl-nav :: rail):

        POS                       modulo: se despliega hacia abajo
          VENTAS                  submodulo: titulo que tambien se pliega
            Nueva Venta           seccion: una pagina
            ...
          ADMINISTRACIÓN
            Catálogo de venta
        Inventarios
          ...

    Las secciones sueltas de un modulo van primero y sin titulo; si el modulo
    tiene un solo grupo, tampoco lleva titulo. Al cargar va abierto el camino
    a la pagina abierta (su modulo y su submodulo) y nada mas, para que la
    lista no pase de lo que se abarca de un vistazo; lo demas se abre a mano.
    Un solo acento en todo el menu: el de la pagina abierta.

    Contraido (60px, el boton de la navbar) es el mismo acordeon en columna:
    modulo, submodulos y secciones como iconos con su nombre chico debajo,
    y cada cabecera se pliega con un click. En movil (<= MOVIL px) el menu es una barra FIJA al
    pie, en fila y con scroll horizontal; el flotante sale hacia arriba.

    Cada seccion es su propia pagina y se navega con carga completa, no con
    ajax: asi cada pagina vuelve a pasar por su Permission::page().

    ESTE ARCHIVO ES EL MENU ENTERO, para todo pro/: su markup y TODO su CSS
    (injectCSS). Ninguna pagina ni modulo le pone clases al contenedor ni carga
    una hoja para el: con el <div> vacio y este script basta, y asi se ve igual
    en todas partes. Los colores salen de los tokens del tema (themes.css:
    --surface, --line, --ink-dim, --tint, --brand-*, --dk-*), asi que sigue al
    modo claro u oscuro sin reglas por pagina.

    Lo unico que queda fuera es el HUECO que la pagina le deja (general.css:
    el rail fijo de 60px o 220px y el padding-left del <body>). Va en la hoja
    de la pagina porque tiene que estar antes del primer pintado, y este
    script corre al final.

    Uso:  <div id="menu-sidebar"></div>
          <script src=".../auth/src/js/sidebar.js"></script>

    Una pagina puede marcar su item a mano con
    data-active="inicio|perfil|configuracion" cuando no es ni un modulo ni una
    seccion.

    Una pagina que cuelga de una seccion sin ser ella (la captura
    app/order/pedido.php, de la lista de pedidos) la declara con
    data-route="app/order/lista-pedidos.php": el menu marca esa seccion.

    data-rail="static": la pagina trae sus propios botones .menu-rail-item
    (la plantilla del POS). El script solo pone el CSS y no toca el markup. */
(function () {
    'use strict';

    // Alto de la navbar: el flotante nunca sube mas arriba de esto.
    var TOPE = 72;

    /*  Ancho a partir del cual el rail baja al pie. El mismo numero manda en
        el @media del CSS y en el flotante: los dos tienen que cambiar de
        opinion en el mismo pixel. */
    var MOVIL = 640;

    // Alto de la barra al pie, sin el safe-area. Lo usan la barra y el hueco
    // que se le deja al contenido.
    var ALTO_MOVIL = 60;

    // El menu de la ultima visita, por pagina de modulo: se pinta de inmediato
    // y se corrige cuando contesta el servidor. El logout y el login lo borran.
    var CLAVE = 'pro:sidebar:';

    function esMovil() {
        return window.matchMedia('(max-width:' + MOVIL + 'px)').matches;
    }

    function esc(t) {
        return (t == null ? '' : String(t)).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }

    function iconos() {
        if (window.lucide && lucide.createIcons) lucide.createIcons();
    }

    // Base del host hasta /pro (ej. "/huubie/pro" o "/pro").
    function proBase() {
        var p = window.location.pathname;
        var i = p.indexOf('/pro/');
        return i >= 0 ? p.slice(0, i + '/pro'.length) : '/pro';
    }

    // Ruta de la pagina relativa a pro/ (ej. "app/developer/accesos.php"),
    // o la que declara con data-route (ver arriba).
    function paginaActual() {
        var host  = document.getElementById('menu-sidebar');
        var ruta  = host ? String(host.getAttribute('data-route') || '').replace(/^\/+/, '') : '';

        if (ruta) return ruta;

        var p = window.location.pathname;
        var i = p.indexOf('/pro/');
        return i >= 0 ? p.slice(i + '/pro/'.length) : '';
    }

    var BASE = proBase();

    // Todas las rutas del servidor son relativas a pro/.
    function href(ruta) {
        return BASE + '/' + String(ruta).replace(/^\/+/, '');
    }

    // Sin index.php ni barra final, para comparar 'app/home/' con 'app/home/index.php'.
    function norma(p) {
        return String(p || '').replace(/index\.php$/i, '').replace(/\/+$/, '');
    }

    /*  ¿Esta ruta es la pagina abierta? Igual, o la pagina cuelga de ella
        (app/pedidos cubre app/pedidos/nuevo.php). El largo sirve para que la
        coincidencia mas especifica gane. */
    function coincide(ruta) {
        var actual = norma(paginaActual());
        var r      = norma(ruta);

        if (!r) return -1;
        return actual === r || actual.indexOf(r + '/') === 0 ? r.length : -1;
    }

    /* ============ CSS ============ */
    function injectCSS() {
        if (document.getElementById('sidebar-rail-css')) return;

        var acento = 'rgb(var(--brand-600, 80 48 165))';

        // El rail expandido. Las plantillas con su propio rail no se expanden.
        var expandido = 'html.rail-open #menu-sidebar:not([data-rail="static"])';

        // El mismo, en modo oscuro y con el rail de color propio (data-sidebar="dark").
        var expOscuro     = 'html.rail-open body.dark-mode #menu-sidebar:not([data-rail="static"])';
        var expRailOscuro = 'html.rail-open[data-sidebar="dark"] body #menu-sidebar:not([data-rail="static"])';

        // El rail contraido (60px), en claro, en oscuro y con color propio.
        var contraido     = 'html:not(.rail-open) #menu-sidebar:not([data-rail="static"])';
        var colOscuro     = 'html:not(.rail-open) body.dark-mode #menu-sidebar:not([data-rail="static"])';
        var colRailOscuro = 'html:not(.rail-open)[data-sidebar="dark"] body #menu-sidebar:not([data-rail="static"])';
        // Solo el contraido claro: ahi van los bloques tonales con el color de cada modulo.
        var colClaro      = 'html:not(.rail-open):not([data-sidebar="dark"]) body:not(.dark-mode) #menu-sidebar:not([data-rail="static"])';

        var css = ''
            /*  El contenedor. general.css ya lo deja fijo a la izquierda, de
                60px y bajo la navbar. Los !important son por si una pagina le
                deja clases de utilidad (.py-4, .gap-2, .bg-white de Bootstrap
                van con !important): el rail mide lo mismo en todas. La fuente
                va fija y no heredada: cada pagina trae la suya en el <body>.
                El borde derecho es --chrome-line (themes.css): la MISMA linea
                que la navbar lleva abajo, gris neutro en claro y --dk-line en
                oscuro, para que rail y barra se lean como una sola escuadra. */
            + '#menu-sidebar { display:flex; flex-direction:column; align-items:center; gap:4px !important; padding:10px 6px 10px !important; overflow-y:auto; overflow-x:hidden; scrollbar-width:none; background-color:var(--surface, #FFFFFF) !important; border-right-color:1px solid rgba(232,227,240,.75); font-family:"Lexend",system-ui,-apple-system,"Segoe UI",sans-serif; }'
            + '#menu-sidebar::-webkit-scrollbar { display:none; }'
            + 'body.dark-mode #menu-sidebar { background-color:var(--dk-chrome, #141d2b) !important; border-right:1px solid var(--dk-line, #374151); }'

            /*  El item: icono arriba, nombre abajo. El de la pagina abierta va
                con el tinte del acento; al pasar, el acento muy diluido.
                Todos miden lo justo para un nombre en dos renglones (49px): el
                nombre que se parte no empuja a los de abajo. Icono y nombre van
                centrados, para que el de un renglon no deje hueco abajo al
                pasar el mouse (09/12/2026). */
            + '.menu-rail-item { position:relative; flex-shrink:0; width:48px; height:49px; box-sizing:border-box; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:2px; margin:0; padding:4px 1px; border:1px solid transparent; border-radius:14px; background:transparent; color:var(--ink-dim, #6B7280); font-family:inherit; text-align:center; text-decoration:none !important; cursor:pointer; transition:color .15s ease, background .15s ease, border-color .15s ease; }'
            + '.menu-rail-item i, .menu-rail-item svg { width:19px; height:19px; flex-shrink:0; }'
            + '.menu-rail-label { font-size:8.5px; letter-spacing:.01em; line-height:1.05; }'
            // Bootstrap pinta los <a> de azul al pasar: el color lo decide el tema.
            + 'a.menu-rail-item:hover { text-decoration:none; }'
            + '.menu-rail-item:hover { color:' + acento + '; background:var(--tint, rgb(var(--brand-600, 80 48 165) / .06)); border-color:transparent; }'
            + '.menu-rail-item:focus-visible { outline:2px solid ' + acento + '; outline-offset:1px; }'
            + '.menu-rail-item.is-active { color:' + acento + '; background:rgb(var(--brand-600, 80 48 165) / .10); border-color:rgb(var(--brand-600, 80 48 165) / .12); }'

            + 'body.dark-mode .menu-rail-item { color:var(--dk-muted, #9CA3AF); }'
            + 'body.dark-mode .menu-rail-item:hover { color:#FFFFFF; background:var(--dk-hover, #1a2332); border-color:rgba(55,65,81,.4); }'
            + 'body.dark-mode .menu-rail-item.is-active { color:rgb(var(--brand-300, 164 202 254)); background:rgb(var(--brand-600, 28 100 242) / .18); border-color:rgb(var(--brand-600, 28 100 242) / .22); }'

            /*  Rail con color propio: InventoryPalette (tailwind-theme.js) pone
                --sidebar-bg y data-sidebar="dark" en <html> cuando el modo trae
                un fondo oscuro para el rail (el #0F172A del modo oscuro). Los
                items van claros y el hover es un velo blanco. `html ... body`
                para ganarle a las reglas de body.dark-mode de arriba. */
            + 'html[data-sidebar] body #menu-sidebar { background-color:var(--sidebar-bg) !important; }'
            + 'html[data-sidebar="dark"] body #menu-sidebar { border-right-color:rgb(0 0 0 / .10); }'
            /*  Rail oscuro sobre PAGINA oscura (el modo Oscuro: rail #0F172A,
                pagina #111928): el filo negro de arriba no se ve y el rail se
                perdia. Aqui lleva la linea gris del marco, la de la navbar. */
            + 'html[data-sidebar="dark"] body.dark-mode #menu-sidebar { border-right-color:var(--chrome-line, #374151); }'
            + 'html[data-sidebar="dark"] body .menu-rail-item { color:rgb(255 255 255 / .68); }'
            + 'html[data-sidebar="dark"] body .menu-rail-item:hover { color:#FFFFFF; background:rgb(255 255 255 / .08); border-color:rgb(255 255 255 / .10); }'
            + 'html[data-sidebar="dark"] body .menu-rail-item.is-active { color:#FFFFFF; background:rgb(255 255 255 / .16); border-color:rgb(255 255 255 / .20); }'
            /*  Etiqueta de hasta DOS renglones, sin cortarse: las palabras
                largas se parten por silaba con guion («Organi-grama», ver
                partir()). Un nombre de tres renglones termina en «…» y el
                completo va en el title del item. */
            + '.menu-rail-label { max-width:100%; overflow:hidden; display:-webkit-box; -webkit-box-orient:vertical; -webkit-line-clamp:2; white-space:normal; overflow-wrap:anywhere; }'
            // La pagina donde estas y no es enlace: no invita a pulsar.
            + '.menu-rail-item[aria-current="page"] { cursor:default; }'

            /*  Apagado: un modulo sin pagina todavia, o cualquiera con la
                empresa sin pago al corriente. Se ve, no se puede abrir. */
            + '#menu-sidebar .menu-rail-item.is-dead, #menu-sidebar .menu-rail-item.is-dead:hover { opacity:.42; cursor:not-allowed; background:transparent; border-color:transparent; }'
            + '.menu-rail-lock { position:absolute; top:4px; right:5px; width:11px; height:11px; }'
            + '.menu-rail-item .menu-rail-lock { width:11px; height:11px; }'

            + '.menu-rail-sep { width:28px; height:1px; background:var(--line, #E5E7EB); margin:6px 0; flex-shrink:0; }'
            + 'body.dark-mode .menu-rail-sep { background:var(--dk-line, #374151); }'
            + 'html[data-sidebar="dark"] body .menu-rail-sep { background:rgb(255 255 255 / .16); }'

            /*  El pie: margin-top:auto se come el hueco libre del rail y manda
                el bloque al fondo aunque el modulo tenga dos secciones. Si ya
                no sobra hueco el auto vale 0 y queda el separador. */
            + '.menu-rail-foot { margin-top:auto; display:flex; flex-direction:column; align-items:center; gap:4px; flex-shrink:0; }'

            /*  ACORDEON. Contraido y en movil el modulo es un item mas (su
                cabecera) y lo de adentro no se pinta: sale en el flotante. El
                modulo de la pagina abierta lleva el tinte de "aqui estas". */
            + '.menu-rail-mod { display:contents; }'
            + '.menu-rail-mod > .menu-rail-fold, .menu-rail-caret { display:none; }'
            + '.menu-rail-mod-head.is-current { color:' + acento + '; background:rgb(var(--brand-600, 80 48 165) / .10); border-color:rgb(var(--brand-600, 80 48 165) / .12); }'
            + 'body.dark-mode .menu-rail-mod-head.is-current { color:rgb(var(--brand-300, 164 202 254)); background:rgb(var(--brand-600, 28 100 242) / .18); border-color:rgb(var(--brand-600, 28 100 242) / .22); }'
            + 'html[data-sidebar="dark"] body .menu-rail-mod-head.is-current { color:#FFFFFF; background:rgb(255 255 255 / .16); border-color:rgb(255 255 255 / .20); }'

            /*  Flotante de submodulo. position:fixed y colgado del <body>: el
                rail tiene overflow-y:auto y cualquier hijo absoluto quedaria
                recortado. Por encima del rail (40) y la navbar (50), debajo de
                los modales (9998+). */
            + '.menu-rail-fly { position:fixed; z-index:70; display:none; min-width:186px; max-width:250px; padding:6px; background:var(--surface, #FFFFFF); border:1px solid var(--line, #E5E7EB); border-radius:12px; box-shadow:0 12px 28px rgba(15,23,42,.14); font-family:"Lexend",system-ui,sans-serif; }'
            + '.menu-rail-fly.is-open { display:block; }'
            + '.menu-rail-fly-head { margin:0 0 2px; padding:6px 9px 4px; font-size:13.5px; font-weight:600; color:var(--ink, #1D1B31); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }'
            + '.menu-rail-fly-item { display:flex; align-items:center; gap:8px; padding:7px 9px; border-radius:9px; font-size:12.5px; font-weight:400; color:var(--ink-dim, #6B7280) !important; text-decoration:none !important; transition:color .15s ease, background .15s ease; }'
            + '.menu-rail-fly-item svg { width:15px; height:15px; flex-shrink:0; }'
            + '.menu-rail-fly-item span { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }'
            + '.menu-rail-fly-item:hover { color:var(--ink, #111827) !important; background:rgb(var(--gray-100, 243 244 246)); }'
            + '.menu-rail-fly-item.is-active { color:rgb(var(--brand-600, 192 90 64)) !important; background:rgb(var(--brand-600, 192 90 64) / .10); font-weight:500; }'
            + '.menu-rail-fly-item.is-dead, .menu-rail-fly-item.is-dead:hover { opacity:.45; cursor:not-allowed; background:transparent; }'
            + 'body.dark-mode .menu-rail-fly { background:var(--dk-card, #1F2A37); border-color:var(--dk-line, #374151); box-shadow:0 16px 40px rgba(0,0,0,.45); }'
            + 'body.dark-mode .menu-rail-fly-item { color:var(--dk-muted, #9CA3AF) !important; }'
            + 'body.dark-mode .menu-rail-fly-head { color:var(--dk-text, #F9FAFB); }'
            + 'body.dark-mode .menu-rail-fly-item:hover { color:var(--dk-text, #F9FAFB) !important; background:var(--dk-hover, #1a2332); }'
            + 'body.dark-mode .menu-rail-fly-item.is-active { color:rgb(var(--brand-300, 232 166 143)) !important; background:rgb(var(--brand-600, 192 90 64) / .18); }'

            // Titulo de submodulo dentro del flotante.
            + '.menu-rail-fly-group { margin:2px 0 0; padding:6px 9px 3px; font-size:10px; font-weight:600; letter-spacing:.1em; text-transform:uppercase; color:var(--ink-dim, #6B7280); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }'
            + '.menu-rail-fly-sep { height:1px; margin:5px 4px; background:var(--line, #E5E7EB); }'
            + 'body.dark-mode .menu-rail-fly-group { color:var(--dk-muted, #9CA3AF); }'
            + 'body.dark-mode .menu-rail-fly-sep { background:var(--dk-line, #374151); }'

            /*  Lo de adentro del acordeon: titulos de submodulo y secciones.
                Solo existen a la vista con el menu expandido (ver abajo). */
            + '.menu-rail-grp-head { display:flex; align-items:center; gap:6px; width:100%; margin:8px 0 2px; padding:4px 8px 4px 10px; border:0; border-radius:6px; background:transparent; font-family:inherit; font-size:10.5px; font-weight:600; letter-spacing:.1em; line-height:1.2; text-transform:uppercase; text-align:left; color:var(--ink-dim, #75728A); cursor:pointer; transition:color .15s ease; }'
            + '.menu-rail-grp:first-child > .menu-rail-grp-head { margin-top:2px; }'
            + '.menu-rail-grp-head span { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }'
            + '.menu-rail-grp-ico { display:none; }'
            // Submodulo plegado que tiene la pagina abierta: su titulo en el acento, para no perderla.
            + '.menu-rail-grp:not(.is-open) > .menu-rail-grp-head.is-current { color:' + acento + '; }'
            + 'body.dark-mode .menu-rail-grp:not(.is-open) > .menu-rail-grp-head.is-current { color:rgb(var(--brand-300, 164 202 254)); }'
            + '.menu-rail-grp-head:hover { color:var(--ink, #1D1B31); }'
            + '.menu-rail-grp-head:focus-visible { outline:2px solid ' + acento + '; outline-offset:1px; }'
            + 'body.dark-mode .menu-rail-grp-head { color:var(--dk-muted, #9CA3AF); }'
            + 'body.dark-mode .menu-rail-grp-head:hover { color:var(--dk-text, #F9FAFB); }'
            + 'html[data-sidebar="dark"] body .menu-rail-grp-head { color:rgb(255 255 255 / .55); }'
            + 'html[data-sidebar="dark"] body .menu-rail-grp-head:hover { color:#FFFFFF; }'

            + '.menu-rail-leaf { position:relative; display:flex; align-items:center; gap:9px; min-height:36px; padding:7px 8px; border-radius:8px; font-size:13px; font-weight:400; line-height:1.2; color:#75728A !important; text-decoration:none !important; transition:color .15s ease, background .15s ease; }'
            + '.menu-rail-leaf svg { width:17px; height:17px; flex-shrink:0; }'
            + '.menu-rail-leaf span { flex:1; min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }'
            + 'a.menu-rail-leaf:hover { color:' + acento + ' !important; background:var(--tint, rgb(var(--brand-600, 80 48 165) / .06)); }'
            + 'a.menu-rail-leaf:focus-visible { outline:2px solid ' + acento + '; outline-offset:-2px; }'
            // La pagina abierta: el tinte y, sobre la guia vertical, su tramo en el acento.
            + '.menu-rail-leaf.is-active { color:' + acento + ' !important; background:rgb(var(--brand-600, 80 48 165) / .10); font-weight:600; cursor:default; }'
            + '.menu-rail-leaf.is-active::before { content:""; position:absolute; left:-9px; top:7px; bottom:7px; width:2px; border-radius:2px; background:currentColor; }'
            + '.menu-rail-leaf.is-dead { opacity:.45; cursor:not-allowed; }'
            + 'body.dark-mode .menu-rail-leaf { color:var(--dk-muted, #9CA3AF) !important; }'
            + 'body.dark-mode a.menu-rail-leaf:hover { color:#FFFFFF !important; background:var(--dk-hover, #1a2332); }'
            + 'body.dark-mode .menu-rail-leaf.is-active { color:rgb(var(--brand-300, 164 202 254)) !important; background:rgb(var(--brand-600, 28 100 242) / .18); }'
            + 'html[data-sidebar="dark"] body .menu-rail-leaf { color:rgb(255 255 255 / .68) !important; }'
            + 'html[data-sidebar="dark"] body a.menu-rail-leaf:hover, html[data-sidebar="dark"] body .menu-rail-leaf.is-active { color:#FFFFFF !important; background:rgb(255 255 255 / .12); }'

            /*  EXPANDIDO (html.rail-open; ver alternar()): 220px, icono y
                nombre en fila, y el item abierto con una barra del acento a la
                izquierda. El ancho y el hueco del <body> estan en general.css;
                aqui solo cambia como se acomoda cada item. Los colores son los
                del rail contraido, salvo la tinta de los items sin elegir en
                claro: #75728A. */
            + '@media not all and (max-width:' + MOVIL + 'px) {'
            /*  Contraido, los botones van a 2px uno de otro (expandido siguen a 4px). */
            +   'html:not(.rail-open) #menu-sidebar:not([data-rail="static"]), html:not(.rail-open) #menu-sidebar:not([data-rail="static"]) .menu-rail-foot { gap:2px !important; }'
            /*  La linea bajo Inicio: Inicio es de un renglon y va centrado, asi
                que le sobran unos 4px bajo el nombre. Sube 5px (6 -> 1) para
                quedar a 13px del nombre y del icono de abajo (09/12/2026). */
            +   '#menu-sidebar .menu-rail-sep.is-home { margin-top:1px; }'
            +   expandido + ' { align-items:stretch; padding:12px 10px !important; }'
            +   expandido + ' .menu-rail-item { width:100%; height:auto; min-height:44px; flex-direction:row; justify-content:flex-start; gap:12px; padding:10px 12px; border-radius:10px; text-align:left; }'
            +   expandido + ' .menu-rail-item > svg:not(.menu-rail-lock), ' + expandido + ' .menu-rail-item > i:not(.menu-rail-lock) { width:20px; height:20px; }'
            // Expandido el nombre cabe al lado del icono: un renglon, con «…» si no cabe.
            +   expandido + ' .menu-rail-label { flex:1; min-width:0; display:block; white-space:nowrap; text-overflow:ellipsis; font-size:14px; font-weight:300; letter-spacing:0; line-height:1.25; }'
            +   expandido + ' .menu-rail-item.is-active { border-color:transparent; }'
            +   expandido + ' .menu-rail-item.is-active .menu-rail-label { font-weight:600; }'
            +   expandido + ' .menu-rail-item.is-active::before { content:""; position:absolute; left:-1px; top:-1px; bottom:-1px; width:4px; border-radius:4px; background:currentColor; }'
            +   expandido + ' .menu-rail-sep { width:auto; margin:6px 10px; }'
            +   expandido + ' .menu-rail-foot { align-items:stretch; }'
            +   expandido + ' .menu-rail-lock { top:50%; right:12px; margin-top:-5.5px; }'
            +   'html.rail-open:not([data-sidebar="dark"]) body:not(.dark-mode) #menu-sidebar:not([data-rail="static"]) .menu-rail-item:not(.is-active):not(:hover) { color:#75728A; }'

            /*  El acordeon. Cada pliegue (.menu-rail-fold) anima su alto con el
                truco de grid 0fr -> 1fr, sin medir nada en JS. Lo de adentro de
                un modulo cuelga de una guia vertical alineada con su icono. */
            +   expandido + ' .menu-rail-mod { display:block; flex-shrink:0; }'
            +   expandido + ' .menu-rail-fold { display:grid; grid-template-rows:0fr; transition:grid-template-rows .22s ease; }'
            +   expandido + ' .is-open > .menu-rail-fold { grid-template-rows:1fr; }'
            +   expandido + ' .menu-rail-fold-in { min-height:0; overflow:hidden; }'
            // El pliegue de un submodulo se estira sobre la guia, para no recortar la marca de la seccion abierta.
            +   expandido + ' .menu-rail-grp > .menu-rail-fold > .menu-rail-fold-in { margin-left:-9px; padding-left:9px; }'
            +   expandido + ' .menu-rail-tree { margin:2px 0 6px 22px; padding-left:8px; border-left:1px solid var(--line, #ECEAF4); display:flex; flex-direction:column; gap:1px; }'
            +   expandido + ' .menu-rail-fold-in > .menu-rail-leaf + .menu-rail-leaf { margin-top:1px; }'
            +   expandido + ' .menu-rail-caret { display:block; width:16px !important; height:16px !important; margin-left:auto; flex-shrink:0; opacity:.55; transform:rotate(-90deg); transition:transform .2s ease; }'
            +   expandido + ' .menu-rail-grp-head .menu-rail-caret { width:13px !important; height:13px !important; }'
            +   expandido + ' .is-open > .menu-rail-mod-head .menu-rail-caret, ' + expandido + ' .is-open > .menu-rail-grp-head .menu-rail-caret { transform:none; }'
            // El modulo donde se esta: en negritas, sin tinte (el tinte es de la pagina).
            +   expandido + ' .menu-rail-mod-head.is-current { background:transparent; border-color:transparent; color:var(--ink, #1D1B31) !important; }'
            +   expandido + ' .menu-rail-mod-head.is-current:hover { background:var(--tint, rgb(var(--brand-600, 80 48 165) / .06)); }'
            +   expandido + ' .menu-rail-mod-head.is-current .menu-rail-label { font-weight:600; }'
            +   expOscuro + ' .menu-rail-tree { border-left-color:var(--dk-line, #374151); }'
            +   expOscuro + ' .menu-rail-mod-head.is-current { color:var(--dk-text, #F9FAFB) !important; }'
            +   expOscuro + ' .menu-rail-mod-head.is-current:hover { background:var(--dk-hover, #1a2332); }'
            +   expRailOscuro + ' .menu-rail-tree { border-left-color:rgb(255 255 255 / .16); }'
            +   expRailOscuro + ' .menu-rail-mod-head.is-current { color:#FFFFFF !important; }'
            + '}'
            + '@media (prefers-reduced-motion:reduce) { .menu-rail-fold, .menu-rail-caret { transition:none !important; } }'

            /*  CONTRAIDO, en escritorio: el MISMO acordeon, en columna de 60px.
                El modulo se despliega hacia abajo dentro de una bandeja que
                amarra todo lo suyo; sus submodulos (Ventas, Administración) son
                un item mas con su icono, que tambien se pliega, y el abierto
                se vuelve una tarjeta con sus secciones. El chevron chico de la
                esquina dice si esta abierto. La seccion abierta lleva el
                acento. En movil no: la barra al pie no tiene alto, ahi queda
                el flotante. */
            + '@media not all and (max-width:' + MOVIL + 'px) {'
            +   contraido + ' .menu-rail-mod { display:flex; flex-direction:column; align-items:center; gap:2px; width:100%; flex-shrink:0; border-radius:16px; transition:background .2s ease; }'
            +   contraido + ' .menu-rail-mod.is-open { padding:2px 0 3px; background:rgb(var(--brand-600, 80 48 165) / .05); }'
            +   contraido + ' .menu-rail-mod > .menu-rail-fold { display:grid; }'
            +   contraido + ' .menu-rail-fold { width:100%; display:grid; grid-template-rows:0fr; transition:grid-template-rows .22s ease; }'
            +   contraido + ' .is-open > .menu-rail-fold { grid-template-rows:1fr; }'
            +   contraido + ' .menu-rail-fold-in { min-height:0; overflow:hidden; }'
            +   contraido + ' .menu-rail-tree, ' + contraido + ' .menu-rail-grp, ' + contraido + ' .menu-rail-fold-in { display:flex; flex-direction:column; align-items:center; gap:2px; }'
            +   contraido + ' .menu-rail-tree { width:100%; }'
            // El submodulo abierto: una tarjeta dentro de la bandeja.
            +   contraido + ' .menu-rail-grp { width:44px; border-radius:12px; transition:background .2s ease, box-shadow .2s ease; }'
            +   contraido + ' .menu-rail-grp.is-open { background:var(--surface, #FFFFFF); box-shadow:0 1px 2px rgb(16 24 40 / .08); padding-bottom:2px; }'

            // Las cabeceras (modulo y submodulo) con el chevron en la esquina.
            +   contraido + ' .menu-rail-caret { display:block; position:absolute; top:4px; right:3px; width:10px !important; height:10px !important; opacity:.6; transform:rotate(-90deg); transition:transform .2s ease; }'
            +   contraido + ' .is-open > .menu-rail-mod-head .menu-rail-caret, ' + contraido + ' .is-open > .menu-rail-grp-head .menu-rail-caret { transform:none; }'
            +   contraido + ' .is-open > .menu-rail-mod-head, ' + contraido + ' .is-open > .menu-rail-mod-head.is-current { color:var(--ink, #1D1B31); background:transparent; border-color:transparent; }'
            +   contraido + ' .is-open > .menu-rail-mod-head .menu-rail-label { font-weight:600; }'
            +   contraido + ' .menu-rail-grp-head { position:relative; flex-direction:column; justify-content:center; gap:3px; width:44px; min-height:42px; margin:0; padding:6px 1px; border-radius:11px; font-size:8.5px; font-weight:600; letter-spacing:.01em; line-height:1; text-transform:none; text-align:center; }'
            +   contraido + ' .menu-rail-grp-head span { flex:none; max-width:100%; }'
            +   contraido + ' .menu-rail-grp-head .menu-rail-grp-ico { display:block; width:17px; height:17px; }'
            +   contraido + ' .menu-rail-grp-head:hover { background:var(--tint, rgb(var(--brand-600, 80 48 165) / .06)); }'
            +   contraido + ' .menu-rail-grp.is-open > .menu-rail-grp-head { color:var(--ink, #1D1B31); }'

            +   contraido + ' .menu-rail-leaf { flex-direction:column; justify-content:center; gap:3px; width:42px; min-height:42px; padding:6px 1px; border-radius:11px; text-align:center; }'
            +   contraido + ' .menu-rail-leaf svg { width:18px; height:18px; }'
            +   contraido + ' .menu-rail-leaf span { flex:none; max-width:100%; font-size:8.5px; letter-spacing:.01em; line-height:1; }'
            +   contraido + ' .menu-rail-leaf.is-active { background:rgb(var(--brand-600, 80 48 165) / .14); }'
            +   contraido + ' .menu-rail-leaf.is-active::before { content:none; }'

            +   colOscuro + ' .menu-rail-mod.is-open { background:rgb(255 255 255 / .04); }'
            +   colOscuro + ' .is-open > .menu-rail-mod-head, ' + colOscuro + ' .menu-rail-grp.is-open > .menu-rail-grp-head { color:var(--dk-text, #F9FAFB); }'
            +   colOscuro + ' .menu-rail-grp.is-open { background:var(--dk-card, #1F2A37); box-shadow:0 1px 2px rgb(0 0 0 / .35); }'
            +   colRailOscuro + ' .menu-rail-mod.is-open { background:rgb(255 255 255 / .06); }'
            +   colRailOscuro + ' .is-open > .menu-rail-mod-head, ' + colRailOscuro + ' .menu-rail-grp.is-open > .menu-rail-grp-head { color:#FFFFFF; }'
            +   colRailOscuro + ' .menu-rail-grp.is-open { background:rgb(255 255 255 / .08); box-shadow:none; }'

            /*  Contraido claro: bloques tonales sin bordes ni sombras. Cada
                nivel es un tono mas profundo del color de su modulo (--mod-c,
                lo pone moduloHTML): bandeja 3%, submodulo 6%, activo 13%.
                El color dice en que modulo estas sin leer. La letra va un tono
                mas oscura que el color del modulo (--mc-dk, 70% + negro) para
                que contraste (propuesta B, 20/12/2026: era 5/11/24% y medía 4.7:1). */
            +   colClaro + ' .menu-rail-mod { --mc:var(--mod-c, var(--brand-600, 80 48 165)); --mc-dk:color-mix(in srgb, rgb(var(--mc)) 70%, #000); }'
            +   colClaro + ' .menu-rail-mod:not(.is-open) > .menu-rail-mod-head { color:rgb(var(--mc) / .85); }'
            +   colClaro + ' .menu-rail-mod:not(.is-open) > .menu-rail-mod-head.is-current { color:rgb(var(--mc)); background:rgb(var(--mc) / .10); border-color:transparent; }'
            +   colClaro + ' .menu-rail-mod-head:hover { color:rgb(var(--mc)); background:rgb(var(--mc) / .08); border-color:transparent; }'
            +   colClaro + ' .menu-rail-mod.is-open { padding:3px 0 5px; background:rgb(var(--mc) / .03); }'
            +   colClaro + ' .is-open > .menu-rail-mod-head, ' + colClaro + ' .is-open > .menu-rail-mod-head.is-current { color:var(--mc-dk); }'
            +   colClaro + ' .menu-rail-grp.is-open { margin:3px 0; padding-bottom:3px; background:rgb(var(--mc) / .06); box-shadow:none; }'
            +   colClaro + ' .menu-rail-grp.is-open > .menu-rail-grp-head { color:var(--mc-dk); }'
            +   colClaro + ' .menu-rail-grp:not(.is-open) > .menu-rail-grp-head { color:#5F5B73; }'
            +   colClaro + ' .menu-rail-grp:not(.is-open) > .menu-rail-grp-head.is-current { color:var(--mc-dk); }'
            +   colClaro + ' .menu-rail-grp-head:hover { color:var(--mc-dk); background:rgb(var(--mc) / .08); }'
            +   colClaro + ' .menu-rail-leaf { color:#3F3B56 !important; }'
            +   colClaro + ' a.menu-rail-leaf:hover { color:var(--mc-dk) !important; background:rgb(var(--mc) / .08); }'
            +   colClaro + ' .menu-rail-leaf.is-active { color:var(--mc-dk) !important; background:rgb(var(--mc) / .13); }'
            +   colClaro + ' .menu-rail-leaf.is-active span { font-weight:700; }'
            + '}'
            + '@media (prefers-reduced-motion:reduce) { #menu-sidebar .menu-rail-fold, #menu-sidebar .menu-rail-caret { transition:none !important; } }'

            /*  El paso entre uno y otro. Solo mientras dura (html.rail-anim):
                el hueco no debe animarse al cargar ni al cruzar a movil. El
                nombre se recorta sin puntos suspensivos mientras el rail
                crece, para que se descubra en vez de parpadear "Pe…". */
            + 'html.rail-anim #menu-sidebar { transition:width .2s ease; }'
            + 'html.rail-anim body { transition:padding-left .2s ease; }'
            + 'html.rail-anim #menu-sidebar .menu-rail-label { text-overflow:clip; }'
            + '@media (prefers-reduced-motion:reduce) { html.rail-anim #menu-sidebar, html.rail-anim body { transition:none; } }'

            /*  Movil: el rail deja el lateral y se vuelve una barra FIJA al
                pie, en fila y con scroll horizontal.

                general.css le reserva al rail 60px a la izquierda con el
                padding del <body>: aqui ese hueco pasa abajo, del alto de la
                barra, para que la ultima fila termine encima de ella y no
                debajo. El safe-area es para el gesto de inicio del iPhone. */
            + '@media (max-width:' + MOVIL + 'px) {'
            +   'body:not(:has(#menu-sidebar[data-rail="static"])) { padding-left:0 !important; padding-bottom:calc(' + ALTO_MOVIL + 'px + env(safe-area-inset-bottom)) !important; }'
            +   '#menu-sidebar:not([data-rail="static"]) { top:auto; left:0; right:0; bottom:0; width:auto; box-sizing:border-box; height:calc(' + ALTO_MOVIL + 'px + env(safe-area-inset-bottom)); flex-direction:row; gap:2px !important; padding:6px 8px calc(6px + env(safe-area-inset-bottom)) !important; border-right:0; border-top:1px solid var(--line, #E5E7EB); box-shadow:0 -4px 12px rgba(15,23,42,.06); overflow-x:auto; overflow-y:hidden; -webkit-overflow-scrolling:touch; }'
            +   'body.dark-mode #menu-sidebar:not([data-rail="static"]) { border-top-color:var(--dk-line, #374151); }'
            // La barra al pie no tiene alto para dos renglones: un renglon con «…».
            +   '.menu-rail-item { height:auto; min-height:46px; justify-content:center; }'
            +   '.menu-rail-label { display:block; white-space:nowrap; text-overflow:ellipsis; line-height:1; }'
            +   '.menu-rail-sep { width:1px; height:28px; margin:0 6px; }'
            // Al pie ya va ultimo en la fila: empujarlo al extremo abriria un hueco.
            +   '.menu-rail-foot { margin-top:0; margin-left:auto; flex-direction:row; gap:2px; }'
            +   '.menu-rail-fly { overflow-y:auto; }'
            /* Mientras el raton arrastra la tira (ver arrastre): los items no
               reciben hover ni click, que si no el flotante parpadea y soltar
               sobre un enlace navega. */
            +   '#menu-sidebar.is-arrastrando { cursor:grabbing; }'
            +   '#menu-sidebar.is-arrastrando .menu-rail-item { pointer-events:none; }'
            + '}';

        var tag = document.createElement('style');

        tag.id = 'sidebar-rail-css';
        tag.textContent = css;
        document.head.appendChild(tag);
    }

    /* ============ RENDER ============ */

    // -- Silabas --

    var VOCAL  = /[aeiouáéíóúü]/i;
    var JUNTAS = /^(bl|br|cl|cr|dr|fl|fr|gl|gr|pl|pr|tr|ch|ll|rr)$/i;   // no se separan: «gra», «bre»

    /*  Guiones suaves (U+00AD) entre las silabas de una palabra larga: el
        navegador solo la parte ahi y pone el «-» al final del renglon
        («Organi-grama»). Regla del español entre dos vocales: una consonante
        va con la siguiente (ga-ni); dos se separan (Or-ga) salvo las JUNTAS
        (ni-gra); de tres, las dos ultimas van juntas si son JUNTAS. */
    function silabear(palabra) {
        if (palabra.length < 8) return palabra;

        var cortes = [];
        var i      = 0;

        while (i < palabra.length) {
            if (!VOCAL.test(palabra[i])) { i++; continue; }

            var j = i + 1;
            while (j < palabra.length && !VOCAL.test(palabra[j])) j++;
            if (j >= palabra.length) break;

            var n = j - i - 1;   // consonantes entre las dos vocales

            if (n === 1)      cortes.push(i + 1);
            else if (n === 2) cortes.push(JUNTAS.test(palabra.substr(i + 1, 2)) ? i + 1 : i + 2);
            else if (n === 3) cortes.push(JUNTAS.test(palabra.substr(i + 2, 2)) ? i + 2 : i + 3);
            else if (n >= 4)  cortes.push(i + 3);

            i = j;
        }

        // Al menos dos letras de cada lado del guion.
        return cortes.filter(function (k) { return k >= 2 && k <= palabra.length - 2; }).reverse().reduce(function (p, k) {
            return p.slice(0, k) + '­' + p.slice(k);
        }, palabra);
    }

    // El nombre del rail listo para partirse: silabas y, tras «/», un espacio de ancho cero («Tickets/» | «Cierre»).
    function partir(nombre) {
        return String(nombre == null ? '' : nombre).split(' ').map(silabear).join(' ').replace(/\//g, '/​');
    }

    function etiqueta(icon, nombre) {
        return '<i data-lucide="' + esc(icon) + '"></i><span class="menu-rail-label">' + esc(partir(nombre)) + '</span>';
    }

    /*  Un item del rail. Sin ruta no se pinta un enlace roto, y con candado
        tampoco se pinta un enlace que el servidor va a rebotar: se pinta
        apagado y el title dice por que. */
    function itemHTML(s, activa) {
        if (s.locked) {
            return '<span class="menu-rail-item is-dead" title="' + esc(s.name) + ' — disponible al regularizar tu pago">'
                 + etiqueta(s.icon, s.name) + '<i data-lucide="lock" class="menu-rail-lock"></i></span>';
        }

        if (!s.route) {
            return '<span class="menu-rail-item is-dead" title="' + esc(s.name) + ' — próximamente">' + etiqueta(s.icon, s.name) + '</span>';
        }

        return '<a class="menu-rail-item' + (activa ? ' is-active' : '') + '" href="' + esc(href(s.route)) + '" title="' + esc(s.name) + '"'
             + (activa ? ' aria-current="page"' : '') + '>' + etiqueta(s.icon, s.name) + '</a>';
    }

    // Todas las secciones de un modulo, de todos sus grupos.
    function secciones(m) {
        var lista = [];

        (m.groups || []).forEach(function (g) { g.sections.forEach(function (s) { lista.push(s); }); });
        return lista;
    }

    function contiene(lista, activa) {
        return !!activa && lista.some(function (s) { return s.route === activa; });
    }

    /*  De todo lo que hay en el menu, cual es la pagina abierta: la ruta que
        coincide y es la mas larga. Devuelve esa ruta, o '' si ninguna. */
    function rutaActiva(tree) {
        var mejor = '';
        var largo = -1;

        function probar(ruta) {
            var n = coincide(ruta);
            if (n > largo) { largo = n; mejor = ruta; }
        }

        (tree.menu || []).forEach(function (m) { secciones(m).forEach(function (s) { probar(s.route); }); });
        (tree.extras || []).forEach(function (s) { probar(s.route); });

        return mejor;
    }

    /*  ¿Va abierto? Lo que el usuario abrio o cerro en esta pagina
        (estado.open) gana; si no lo toco, lo que diga el camino a la pagina. */
    function abierto(estado, llave, porDefecto) {
        return estado.open[llave] !== undefined ? estado.open[llave] : porDefecto;
    }

    var CARET = '<i data-lucide="chevron-down" class="menu-rail-caret"></i>';

    function hojaHTML(s, activa) {
        var cuerpo = '<i data-lucide="' + esc(s.icon) + '"></i><span>' + esc(s.name) + '</span>';

        if (!s.route) return '<span class="menu-rail-leaf is-dead" title="' + esc(s.name) + ' — próximamente">' + cuerpo + '</span>';

        var es = s.route === activa;

        return '<a class="menu-rail-leaf' + (es ? ' is-active' : '') + '" href="' + esc(href(s.route)) + '" title="' + esc(s.name) + '"'
             + (es ? ' aria-current="page"' : '') + '>' + cuerpo + '</a>';
    }

    function pliegue(contenido, clase) {
        return '<div class="menu-rail-fold"><div class="menu-rail-fold-in' + (clase ? ' ' + clase : '') + '">' + contenido + '</div></div>';
    }

    /*  El color de cada modulo en el contraido claro (R G B). El primero usa
        el acento del tema (sin --mod-c cae a --brand-600); los demas, tonos
        distintos para reconocer el modulo de un vistazo. */
    var TONOS = ['', '176 108 18', '196 58 112', '15 130 120', '40 100 200', '150 70 190'];

    function moduloHTML(m, activa, estado, i) {
        var groups = m.groups || [];

        // Sin secciones, o con candado, no hay que desplegar: es un enlace (o va apagado).
        if (m.locked || !groups.length) return itemHTML(m, !!m.route && coincide(m.route) >= 0);

        var aqui   = contiene(secciones(m), activa);
        var dentro = aqui || !!m.current;
        var llave  = 'm' + m.id;
        var open   = abierto(estado, llave, dentro);

        // Un solo grupo no necesita titulo: el modulo ya lo dice.
        var titulos = groups.length > 1;

        var cuerpo = groups.map(function (g) {
            var hojas = g.sections.map(function (s) { return hojaHTML(s, activa); }).join('');

            if (!titulos || !g.name) return hojas;

            /*  Abierto: el que tiene la pagina; si la pagina no es de este
                modulo, el submodulo que dijo el servidor; si tampoco, todos
                (se abrio a mano y no hay de donde elegir). */
            var gLlave = 'g' + m.id + '-' + g.id;
            var gDef   = aqui ? contiene(g.sections, activa) : (m.current && m.sub ? g.id === m.sub : true);
            var gOpen  = abierto(estado, gLlave, gDef);

            return '<div class="menu-rail-grp' + (gOpen ? ' is-open' : '') + '">'
                 +   '<button type="button" class="menu-rail-grp-head' + (contiene(g.sections, activa) ? ' is-current' : '') + '" data-grp="' + gLlave + '" title="' + esc(g.name) + '" aria-expanded="' + gOpen + '">'
                 +     '<i data-lucide="' + esc(g.icon) + '" class="menu-rail-grp-ico"></i><span>' + esc(g.name) + '</span>' + CARET
                 +   '</button>'
                 +   pliegue(hojas)
                 + '</div>';
        }).join('');

        var tono = TONOS[(i || 0) % TONOS.length];

        return '<div class="menu-rail-mod' + (open ? ' is-open' : '') + '"' + (tono ? ' style="--mod-c:' + tono + '"' : '') + '>'
             +   '<button type="button" class="menu-rail-item menu-rail-mod-head' + (dentro ? ' is-current' : '') + '"'
             +          ' data-mod="' + Number(m.id) + '" data-llave="' + llave + '" aria-label="' + esc(m.name) + '" aria-expanded="' + open + '">'
             +     etiqueta(m.icon, m.name) + CARET
             +   '</button>'
             +   pliegue('<div class="menu-rail-tree">' + cuerpo + '</div>')
             + '</div>';
    }

    function render(host, estado) {
        var tree   = estado.tree;
        var activa = rutaActiva(tree);
        var marca  = host.getAttribute('data-active') || '';

        var enInicio = marca === 'inicio' || (!marca && !activa && tree.mode === 'home' && coincide('app/home') >= 0);

        var mods = (tree.menu || []).map(function (m, i) { return moduloHTML(m, activa, estado, i); }).join('');

        var pie = (tree.extras || []).map(function (s) {
            return itemHTML(s, s.route === activa || (marca === 'perfil' && norma(s.route) === 'app/perfil') || (marca === 'configuracion' && norma(s.route) === 'app/configuracion'));
        }).join('');

        host.innerHTML = ''
            // app/home/ y no index.php: index manda a root a Empresas, y root
            // dentro de una empresa quiere el inicio de ESA empresa. Sin
            // empresa elegida, es el propio inicio quien lo manda a Empresas.
            + '<a class="menu-rail-item' + (enInicio ? ' is-active' : '') + '" href="' + esc(href('app/home/')) + '" title="Inicio">'
            +   etiqueta('house', 'Inicio')
            + '</a>'
            + (mods ? '<span class="menu-rail-sep"></span>' + mods : '')
            + (pie ? '<div class="menu-rail-foot"><span class="menu-rail-sep"></span>' + pie + '</div>' : '');

        iconos();
    }

    /* ============ FLOTANTE DE MODULO ============ */
    /*  Con el menu contraido o en movil: las secciones del modulo en un panel.
        Uno solo, reusado por todos los modulos y colgado del <body>: asi
        escapa del overflow del rail. Lee el arbol de estado.tree en cada
        apertura, porque el menu se repinta cuando contesta el servidor. */
    function flyout(estado) {
        var fly = document.createElement('div');

        fly.className = 'menu-rail-fly';
        fly.setAttribute('role', 'menu');
        document.body.appendChild(fly);

        var abiertoId = null;   // id del modulo mostrado
        var cierre    = null;   // timer del cierre diferido

        function contenido(m) {
            var activa  = rutaActiva(estado.tree);
            var groups  = m.groups || [];
            var titulos = groups.length > 1;

            return '<p class="menu-rail-fly-head">' + esc(m.name) + '</p>' + groups.map(function (g, i) {
                var items = g.sections.map(function (s) {
                    var cuerpo = '<i data-lucide="' + esc(s.icon) + '"></i><span>' + esc(s.name) + '</span>';

                    if (!s.route) return '<span class="menu-rail-fly-item is-dead" title="Próximamente">' + cuerpo + '</span>';

                    return '<a class="menu-rail-fly-item' + (s.route === activa ? ' is-active' : '') + '" href="' + esc(href(s.route)) + '" role="menuitem">' + cuerpo + '</a>';
                }).join('');

                var titulo = titulos && g.name
                    ? (i > 0 ? '<div class="menu-rail-fly-sep"></div>' : '') + '<p class="menu-rail-fly-group">' + esc(g.name) + '</p>'
                    : '';

                return titulo + items;
            }).join('');
        }

        function abrir(btn) {
            var id = Number(btn.dataset.mod);
            var m  = null;

            (estado.tree.menu || []).forEach(function (x) { if (Number(x.id) === id) m = x; });
            if (!m) return;

            clearTimeout(cierre);

            if (abiertoId !== id) {
                fly.innerHTML = contenido(m);
                abiertoId = id;
                iconos();
            }

            fly.classList.add('is-open');

            /* Se posiciona despues de mostrarlo: mientras esta en display:none
               no tiene alto y no se podria saber si se sale por abajo. */
            var caja = btn.getBoundingClientRect();

            /*  Menu al pie: sale hacia ARRIBA, centrado sobre el boton y sin
                salirse por los lados. El alto se limita al hueco entre la
                navbar y el menu; el CSS de movil le pone el scroll. */
            if (esMovil()) {
                fly.style.maxHeight = (caja.top - TOPE - 8) + 'px';

                var ancho = fly.offsetWidth;
                var izq   = Math.max(8, Math.min(caja.left + caja.width / 2 - ancho / 2, window.innerWidth - ancho - 8));

                fly.style.left = izq + 'px';
                fly.style.top  = (caja.top - fly.offsetHeight - 8) + 'px';
                return;
            }

            fly.style.maxHeight = '';

            var alto = fly.offsetHeight;
            var tope = Math.max(TOPE, Math.min(caja.top, window.innerHeight - alto - 12));

            fly.style.left = (caja.right + 8) + 'px';
            fly.style.top  = tope + 'px';
        }

        function cerrar() {
            clearTimeout(cierre);
            fly.classList.remove('is-open');
            abiertoId = null;
        }

        // Diferido: da tiempo a cruzar el hueco entre el menu y el flotante.
        function cerrarPronto() {
            clearTimeout(cierre);
            cierre = setTimeout(cerrar, 180);
        }

        return { el: fly, abrir: abrir, cerrar: cerrar, cerrarPronto: cerrarPronto, cancelar: function () { clearTimeout(cierre); } };
    }

    /* ============ ARRASTRE CON RATON (MOVIL) ============ */
    /*  Con el rail al pie la barra de scroll va escondida, y eso deja al raton
        sin forma de mover la tira: el dedo arrastra solo, el raton no. Asi que
        arrastrar con el raton la mueve, y la rueda tambien. Al tacto se le
        deja el scroll nativo, que ya frena con inercia. */
    function arrastre(host) {
        var x0 = 0, s0 = 0;
        var activo = false;   // boton apretado
        var movido = false;   // ya paso el umbral: es arrastre, no click

        host.addEventListener('pointerdown', function (e) {
            if (e.pointerType !== 'mouse' || e.button !== 0 || !esMovil()) return;

            activo = true;
            movido = false;
            x0 = e.clientX;
            s0 = host.scrollLeft;
        });

        host.addEventListener('pointermove', function (e) {
            if (!activo) return;

            var dx = e.clientX - x0;

            /* Umbral: un click con pulso no es un arrastre. Y se captura el
               puntero al cruzarlo, no antes: capturado desde el pointerdown, el
               click resultante cae en el rail y no en el enlace, y no navega. */
            if (!movido) {
                if (Math.abs(dx) < 4) return;

                movido = true;
                host.classList.add('is-arrastrando');
                host.setPointerCapture(e.pointerId);
            }

            host.scrollLeft = s0 - dx;
        });

        function soltar() {
            activo = false;
            host.classList.remove('is-arrastrando');

            /* El click llega justo despues del pointerup, en la misma vuelta;
               el timer lo deja pasar y limpia antes del siguiente gesto. */
            setTimeout(function () { movido = false; }, 0);
        }

        host.addEventListener('pointerup', soltar);
        host.addEventListener('pointercancel', soltar);

        // Soltar sobre un enlace despues de arrastrar no es un click.
        host.addEventListener('click', function (e) {
            if (!movido) return;

            e.preventDefault();
            e.stopPropagation();
        }, true);

        // Un enlace arrastrado dispara el drag nativo del navegador y se lleva el gesto.
        host.addEventListener('dragstart', function (e) {
            if (esMovil()) e.preventDefault();
        });

        /* La rueda sobre una tira horizontal quiere decir izquierda/derecha.
           Un trackpad ya manda deltaX y a ese no se le toca nada. */
        host.addEventListener('wheel', function (e) {
            if (!esMovil() || Math.abs(e.deltaY) <= Math.abs(e.deltaX)) return;

            host.scrollLeft += e.deltaY;
            e.preventDefault();
        }, { passive: false });
    }

    /* ============ EXPANDIDO / CONTRAIDO ============ */
    /*  El boton lo pone la navbar (#btnRail); el estado es la clase rail-open
        de <html> y queda en este navegador. tailwind-theme.js la vuelve a
        poner desde el <head> en la siguiente carga, con esta misma llave. */
    var CLAVE_ABIERTO = 'huubie:pro:rail-open';
    var animando      = null;

    function estaAbierto() {
        return document.documentElement.classList.contains('rail-open');
    }

    // Sin argumento, alterna. Avisa con rail:change para que el boton cambie.
    function alternar(abrir) {
        var html = document.documentElement;

        abrir = typeof abrir === 'boolean' ? abrir : !estaAbierto();
        if (abrir === estaAbierto()) return;

        html.classList.add('rail-anim');
        html.classList.toggle('rail-open', abrir);

        try { localStorage.setItem(CLAVE_ABIERTO, abrir ? '1' : '0'); } catch (e) { /* vale solo para esta pagina */ }

        /*  Al terminar, un resize: el contenido cambio de ancho y las tablas
            y graficas que miden la ventana se vuelven a acomodar. Tambien
            cierra el flotante, que quedo apuntando al boton viejo. */
        clearTimeout(animando);
        animando = setTimeout(function () {
            html.classList.remove('rail-anim');
            window.dispatchEvent(new Event('resize'));
        }, 220);

        document.dispatchEvent(new CustomEvent('rail:change', { detail: { open: abrir } }));
    }

    window.proRail = { abierto: estaAbierto, alternar: alternar };

    /* ============ MENU GUARDADO ============ */
    // Una clave por carpeta: el menu es el mismo, cambia que va abierto.
    function clave() {
        return CLAVE + paginaActual().replace(/[^/]*$/, '');
    }

    function guardado() {
        try {
            var tree = JSON.parse(sessionStorage.getItem(clave()) || 'null');
            return tree && Array.isArray(tree.menu) ? tree : null;
        } catch (e) {
            return null;
        }
    }

    function guardar(tree) {
        try { sessionStorage.setItem(clave(), JSON.stringify(tree)); } catch (e) { /* se pinta igual, sin adelanto */ }
    }

    async function pedir() {
        try {
            var res = await fetch(BASE + '/auth/ctrl/ctrl-nav.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'opc=rail&module=' + encodeURIComponent(paginaActual())
            });

            return await res.json();
        } catch (e) {
            return null;
        }
    }

    /*  Con el menu largo (varios modulos abiertos), la pagina abierta podria
        quedar abajo del pliegue: se trae a la vista, sin mover la pagina. */
    function mostrarActiva(host) {
        var hoja = host.querySelector('.menu-rail-leaf.is-active');
        if (!hoja || esMovil()) return;

        var caja = hoja.getBoundingClientRect();
        var rail = host.getBoundingClientRect();

        if (caja.bottom > rail.bottom || caja.top < rail.top) host.scrollTop += caja.top - rail.top - rail.height / 3;
    }

    /* ============ INIT ============ */
    async function init() {
        var host = document.getElementById('menu-sidebar');
        if (!host) return;

        // La pagina trae su propio rail (plantilla): solo necesitaba el CSS.
        if (host.getAttribute('data-rail') === 'static') return;

        // Fail-closed: mientras no haya menu, solo Inicio. Es la salida, y no
        // depende de nada.
        var estado = { tree: guardado() || { mode: 'home', menu: [], extras: [] }, open: {} };

        render(host, estado);
        mostrarActiva(host);

        // Sobre el host y antes del fetch: el markup se regenera, los listeners no.
        arrastre(host);

        var fly = flyout(estado);

        /*  El boton del menu que recibio el evento. Por la ruta del evento y
            no por e.target.closest: lucide.createIcons() (al abrir el
            flotante) cambia los <svg> del menu por otros, y el que se pulso
            queda fuera del documento antes de que el click llegue arriba. */
        function enRail(e, sel) {
            var ruta = e.composedPath ? e.composedPath() : [];

            if (!ruta.length) {
                var btn = e.target.closest ? e.target.closest(sel) : null;
                return btn && host.contains(btn) ? btn : null;
            }

            var tope = ruta.indexOf(host);

            for (var i = 0; i < tope; i++) {
                if (ruta[i].matches && ruta[i].matches(sel)) return ruta[i];
            }

            return null;
        }

        function cabeza(e) { return enRail(e, '[data-mod]'); }
        function grupo(e)  { return enRail(e, '[data-grp]'); }

        // En escritorio (expandido o contraido) el modulo se despliega; en movil abre el flotante.
        function acordeon() { return !esMovil(); }

        function plegar(btn, llave) {
            var nodo = btn.parentNode;
            var open = !nodo.classList.contains('is-open');

            nodo.classList.toggle('is-open', open);
            btn.setAttribute('aria-expanded', open ? 'true' : 'false');
            estado.open[llave] = open;

            if (open && !estaAbierto()) exclusivo(nodo);
        }

        /*  Contraido: un solo modulo y un solo submodulo abiertos a la vez
            (ley de Miller / Hick: pocas opciones a la vista). Al abrir uno se
            cierran sus hermanos; al abrir un modulo queda abierto solo su
            submodulo actual, o el primero. */
        function cerrarNodo(n) {
            var head = n.querySelector(':scope > [data-llave], :scope > [data-grp]');

            n.classList.remove('is-open');
            if (!head) return;
            head.setAttribute('aria-expanded', 'false');
            estado.open[head.dataset.llave || head.dataset.grp] = false;
        }

        function exclusivo(nodo) {
            var clase = nodo.classList.contains('menu-rail-mod') ? 'menu-rail-mod' : 'menu-rail-grp';

            nodo.parentNode.querySelectorAll(':scope > .' + clase + '.is-open').forEach(function (n) {
                if (n !== nodo) cerrarNodo(n);
            });

            if (clase !== 'menu-rail-mod') return;

            var grps  = nodo.querySelectorAll('.menu-rail-grp');
            var queda = nodo.querySelector('.menu-rail-grp > .menu-rail-grp-head.is-current');
            queda = queda ? queda.parentNode : nodo.querySelector('.menu-rail-grp.is-open') || grps[0];

            grps.forEach(function (n) {
                if (n === queda) {
                    if (!n.classList.contains('is-open')) {
                        var h = n.querySelector(':scope > [data-grp]');
                        n.classList.add('is-open');
                        h.setAttribute('aria-expanded', 'true');
                        estado.open[h.dataset.grp] = true;
                    }
                } else if (n.classList.contains('is-open')) {
                    cerrarNodo(n);
                }
            });
        }

        /* Delegado sobre el menu: el markup se regenera, los listeners no.
           mouseover/mouseout y no mouseenter/mouseleave porque estos ultimos
           no burbujean. */
        host.addEventListener('mouseover', function (e) { if (acordeon()) return; var b = cabeza(e); if (b) fly.abrir(b); });
        host.addEventListener('mouseout',  function (e) { if (!acordeon() && cabeza(e)) fly.cerrarPronto(); });

        // Al entrar al flotante se cancela el cierre; al salir, se cierra.
        fly.el.addEventListener('mouseover', function () { fly.cancelar(); });
        fly.el.addEventListener('mouseout', fly.cerrarPronto);

        /* El click: en el acordeon pliega y despliega. Contraido SOLO abre el
           flotante (tactil y teclado no tienen hover): antes del click ya
           llegaron el hover y el focusin, que lo dejan abierto, y un toggle
           aqui lo cerraria en el mismo gesto. Se cierra tocando fuera. */
        host.addEventListener('click', function (e) {
            var g = grupo(e);

            if (g) {
                e.preventDefault();
                plegar(g, g.dataset.grp);
                return;
            }

            var b = cabeza(e);
            if (!b) return;

            e.preventDefault();

            if (acordeon()) plegar(b, b.dataset.llave);
            else fly.abrir(b);
        });

        host.addEventListener('focusin', function (e) { if (acordeon()) return; var b = cabeza(e); if (b) fly.abrir(b); });

        document.addEventListener('click', function (e) {
            if ((e.composedPath && e.composedPath().indexOf(fly.el) >= 0) || fly.el.contains(e.target) || cabeza(e)) return;
            fly.cerrar();
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') fly.cerrar();
        });

        // Si la pagina se mueve debajo, el flotante quedaria flotando en el aire.
        // El scroll dentro del propio flotante (en movil) no cuenta.
        window.addEventListener('scroll', function (e) { if (!fly.el.contains(e.target)) fly.cerrar(); }, true);
        window.addEventListener('resize', fly.cerrar);

        /*  401 en silencio: navbar.js ya manda al login cuando la sesion murio.
            Dos redirects compitiendo no arreglan nada. Si la peticion falla el
            rail se queda con lo que tenia. */
        var res = await pedir();
        if (!res || res.status !== 200 || !res.data) return;

        guardar(res.data);

        if (JSON.stringify(res.data) === JSON.stringify(estado.tree)) return;

        estado.tree = res.data;
        fly.cerrar();
        render(host, estado);
        mostrarActiva(host);
    }

    // El CSS, en cuanto carga el script: no espera al contenedor ni al servidor.
    injectCSS();

    if (document.readyState === 'loading' && !document.getElementById('menu-sidebar')) document.addEventListener('DOMContentLoaded', init);
    else init();
})();
