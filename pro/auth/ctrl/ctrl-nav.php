<?php
require_once __DIR__ . '/../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/../mdl/mdl-nav.php';
require_once __DIR__ . '/../../core/security/_Permission.php';
require_once __DIR__ . '/../../core/helpers/_CoffeeSoft.php';

/*  Lo que piden la barra superior y el rail lateral de cada pagina.

      session        quien entro, su empresa, sus sucursales y los temas
      rail           el menu lateral de la pagina que pregunta (y sus salidas
                     fijas: Mi perfil y, para el dueño, Configuración)
      theme          guarda el tema elegido
      switchBranch   cambia la sucursal activa
      lsAvisos       los avisos de la campana: en pro todavia no hay, va vacio

    Todas las rutas que salen de aqui son relativas a pro/: este ctrl lo llaman
    paginas a profundidades distintas y no sabe a cual esta la que pregunta. */
class ctrl extends mdl {
    const OPS = ['session', 'rail', 'theme', 'switchBranch', 'lsAvisos'];

    // Las que solo leen la sesion: se suelta antes de atenderlas para no formar
    // en fila las demas peticiones que la pagina lanza al mismo tiempo.
    const READ_ONLY = ['session', 'rail', 'theme', 'lsAvisos'];

    const ROUTE_HOME     = 'app/home/';
    const ROUTE_PROFILE  = 'app/perfil/';
    const ROUTE_COMPANIES = 'app/empresas/';
    const ROUTE_SETUP     = 'app/configurar/';
    const ROUTE_SETTINGS  = 'app/configuracion/';

    /*  Secciones que viven dentro de otra pantalla: quien ve la de destino no
        las ve repetidas en el rail. El permiso sigue intacto (sus ctrl lo usan).
        pos-calendario es la vista Calendario de Pedidos (lista-pedidos.php?vista=calendario);
        quien solo tiene el calendario (Producción) lo sigue viendo. */
    const MERGED = ['pos-calendario' => 'pos-pedidos'];

    /*  Páginas que son parte de un apartado sin ser su ruta: el logo de Huubie
        (brand) sale en ellas si sale en el apartado. */
    const SECTION_PAGES = ['app/order/pedido.php' => 'pos-pedidos'];

    function session() {
        $row    = $this->getNavUser([Session::user()]);
        $themes = $this->themes();
        $codes  = array_column($themes, 'code');

        // Un tema elegido que despues se apago (o que su empresa ya no tiene)
        // no esta en la lista: esa persona ve el de por defecto.
        $current = $row['theme_code'] ?? null;
        if (!in_array($current, $codes, true)) $current = $this->defaultTheme($themes);

        return [
            'status' => 200,
            'data'   => [
                'user'     => $row['user'] ?? $_SESSION['user'],
                'email'    => $row['email'] ?? $_SESSION['email'],
                'photo'    => userPhotoUrl($row['photo'] ?? '', 3),
                'color'    => $row['color'] ?? '',
                'rol'      => $_SESSION['rol'],
                'company'  => $_SESSION['company'],
                'branch'   => $_SESSION['branch'],
                'is_root'  => (int) $_SESSION['is_root'],
                // El dueño administra su empresa: la barra le ofrece Configuración.
                'is_owner' => $this->ownsCompany() ? 1 : 0,
                // Configuración en el menú: el dueño, o quien configura las impresoras de la PC (solo esa pestaña).
                'settings' => $this->seesSettings() ? 1 : 0,
                // root dentro de una empresa: la esta viendo como su dueño.
                'viewing'  => !empty($_SESSION['is_root']) && Plan::companyId() > 0 ? 1 : 0,
                'locked'   => Plan::companyId() > 0 && !Plan::state()['ok'] ? 1 : 0,
                'notices'  => $this->notices(),
                'branches' => $this->branches(),
                'themes'   => $themes,
                'theme'    => $current,
                'brand'    => $this->brand(),
            ]
        ];
    }

    /*  El logo de Huubie (Developer › Accesos › Logo), igual para todas las
        empresas. null = como siempre. show = 0: la barra va sin logo. all = en
        todos los apartados; si no, routes son las páginas donde sale
        (relativas a pro/; 'app/home' = el Inicio). light, dark y favicon: lo
        cargado ('' = el de siempre). La barra compara su propia ruta: así lo
        guarda y lo pinta en la siguiente carga sin esperar al servidor. */
    private function brand() {
        $row = $this->qNavLogo();
        if (!$row) return null;

        $routes = [];

        if ((int) $row['only_sections'] === 1) {
            $codes = [];

            foreach ($this->qNavLogoSections() as $s) {
                $codes[] = $s['code'];
                if ($s['route'] !== '') $routes[] = $s['route'];
            }

            foreach (self::SECTION_PAGES as $page => $code) {
                if (in_array($code, $codes, true)) $routes[] = $page;
            }

            if ((int) $row['on_home'] === 1) $routes[] = trim(self::ROUTE_HOME, '/');
        }

        return [
            'show'    => (int) $row['show_logo'] === 1,
            'all'     => (int) $row['only_sections'] !== 1,
            'routes'  => array_values(array_unique($routes)),
            'light'   => brandFileUrl($row['logo_light'], 3),
            'dark'    => brandFileUrl($row['logo_dark'], 3),
            'favicon' => brandFileUrl($row['favicon'], 3)
        ];
    }

    /*  EL RAIL: el menu de toda la empresa, el mismo en todas las paginas,
        como un sidebar de acordeon. Cada modulo que contrato y le toca a
        quien pregunta, con sus secciones agrupadas por submodulo (ver
        railMenu). La pagina que pregunta solo decide que va abierto: su
        modulo y su submodulo (current / sub).

        Un modulo sin ruta todavia se manda igual, sin a donde ir: el rail lo
        pinta apagado, que es mejor que esconder algo por lo que se paga.

        extras son las salidas fijas del pie: el perfil y, para root, Developer
        y Empresas. */
    function rail() {
        $module = $this->resolveModule($_POST['module']);

        return ['status' => 200, 'data' => [
            'mode'   => $module ? 'module' : 'home',
            'menu'   => $this->railMenu($module),
            'extras' => $this->extras($module),
        ]];
    }

    function theme() {
        $code  = trim((string) $_POST['code']);
        $codes = array_column($this->themes(), 'code');

        if (!in_array($code, $codes, true)) {
            return ['status' => 403, 'message' => 'Ese tema no está disponible para tu empresa.'];
        }

        $ok = $this->updateUserTheme([$code, Session::user()]);

        return $ok === true
             ? ['status' => 200, 'message' => 'Tema guardado.']
             : ['status' => 500, 'message' => 'No se pudo guardar el tema.'];
    }

    function switchBranch() {
        $id = (int) $_POST['id'];

        foreach ($this->listAllowedBranches() as $branch) {
            if ((int) $branch['id'] !== $id) continue;

            $_SESSION['branch_id'] = $id;
            $_SESSION['branch']    = $branch['name'];

            // root conserva su rol; los demas toman el que tienen en esa sucursal.
            if (empty($_SESSION['is_root'])) {
                $_SESSION['role_id'] = (int) $branch['role_id'];
                $_SESSION['rol']     = ($branch['rol'] ?? '') ?: (!empty($_SESSION['is_owner']) ? 'Dueño' : '');
            }

            return ['status' => 200, 'message' => 'Sucursal cambiada.'];
        }

        return ['status' => 403, 'message' => 'No tienes acceso a esa sucursal.'];
    }

    // La campana de app/catalogo/src/js/navbar.js pregunta cada minuto. Sin
    // avisos todavia: lista vacia (antes no existia y la consola marcaba error).
    function lsAvisos() {
        return ['status' => 200, 'items' => []];
    }

    /*  LA CAMPANA. Pendientes de la empresa, que solo le tocan a su dueño:
        pagar, y completar los datos de la empresa. Esto ultimo se le pide de
        frente solo en su primer ingreso (ctrl-auth); despues vive aqui, como
        recordatorio, hasta que lo haga. Las rutas son relativas a pro/. */
    private function notices() {
        $companyId = Plan::companyId();
        if ($companyId === 0 || empty($_SESSION['is_owner'])) return [];

        $notices = [];
        $state   = Plan::state();

        if (!$state['ok'] && $state['sub']) {
            $notices[] = [
                'icon'  => 'credit-card',
                'title' => $state['reason'] === 'trial' ? 'Tu prueba terminó' : 'Tienes un pago pendiente',
                'text'  => 'Tus módulos están bloqueados hasta regularizarlo.',
                'route' => self::ROUTE_HOME,
            ];
        }

        if (!$this->isCompanySetUp([$companyId])) {
            $notices[] = [
                'icon'  => 'building-2',
                'title' => 'Completa los datos de tu empresa',
                'text'  => 'RFC, dirección y tu sucursal. Toma un minuto.',
                'route' => self::ROUTE_SETUP,
            ];
        }

        return $notices;
    }

    // -- Rail --

    /*  Modulo -> grupos -> secciones. Un grupo es un submodulo (con nombre)
        o las secciones sueltas del modulo (sin nombre, van primero). Solo las
        secciones que el rol deja ver, en su orden; un submodulo sin ninguna
        no sale. Un modulo sin secciones sale solo con su entrada (route).

        current marca el modulo de la pagina que pregunta y sub su submodulo:
        el rail los abre al cargar. */
    private function railMenu($here) {
        $state   = Plan::state();
        $hereMod = $here ? (int) $here['id'] : 0;
        $hereSub = $here ? (int) ($here['submodule_id'] ?? 0) : 0;

        $byModule = [];

        foreach (Permission::sections(0) as $section) {
            $into = self::MERGED[$section['code']] ?? '';

            // La misma regla que calendario.php: con 'show' en la de destino, se entra por ella.
            if ($into !== '' && Permission::can($into, 'show')) continue;

            $byModule[(int) $section['module_id']][] = $section;
        }

        $menu    = [];
        $modules = Permission::modules();

        /*  El modulo de la pagina que no se vende (Developer, Plan::FREE) no
            viene en Permission::modules(): root sin empresa no tiene plan. Si
            tiene secciones que se le ven (sections() ya paso por permiso y
            Plan::allows), va primero, para no dejar su pagina sin menu. */
        if ($hereMod && !empty($byModule[$hereMod]) && !in_array($hereMod, array_map('intval', array_column($modules, 'id')), true)) {
            array_unshift($modules, $here + ['free' => 1]);
        }

        foreach ($modules as $module) {
            $id     = (int) $module['id'];
            $loose  = [];
            $bySub  = [];
            $groups = [];

            foreach ($byModule[$id] ?? [] as $section) {
                $item = [
                    'name'  => $section['name'],
                    'icon'  => $section['icon'] ?: 'square',
                    'route' => trim((string) $section['route']),
                ];

                if ($section['submodule_id'] === null) $loose[] = $item;
                else $bySub[(int) $section['submodule_id']][] = $item;
            }

            if ($loose) $groups[] = ['id' => 0, 'name' => '', 'icon' => '', 'sections' => $loose];

            foreach ($bySub ? $this->listSubmodulesByModule([$id]) : [] as $sub) {
                if (empty($bySub[(int) $sub['id']])) continue;

                $groups[] = [
                    'id'       => (int) $sub['id'],
                    'name'     => $sub['name'],
                    'icon'     => $sub['icon'] ?: 'layout-grid',
                    'sections' => $bySub[(int) $sub['id']],
                ];
            }

            $menu[] = [
                'id'      => $id,
                'name'    => $module['name'],
                'icon'    => $module['icon'] ?: 'layout-grid',
                'route'   => Permission::entry($module),
                // Empresa sin pago al corriente: el modulo se ve y no abre.
                'locked'  => $state['ok'] || !empty($module['free']) ? 0 : 1,
                'current' => $id === $hereMod ? 1 : 0,
                'sub'     => $id === $hereMod ? $hereSub : 0,
                'groups'  => $groups,
            ];
        }

        return $menu;
    }

    private function extras($module) {
        $extras = [];

        if (!empty($_SESSION['is_root'])) {
            $dev = $this->getModuleByCode(['developer']);

            if ($dev && trim((string) $dev['route']) !== '' && (!$module || $module['code'] !== 'developer')) {
                $extras[] = ['name' => $dev['name'], 'icon' => $dev['icon'] ?: 'code-xml', 'route' => trim($dev['route'], '/') . '/'];
            }

            $extras[] = ['name' => 'Empresas', 'icon' => 'building-2', 'route' => self::ROUTE_COMPANIES];
        }

        // El dueño entra a su perfil desde las tarjetas del inicio (ctrl-home ::
        // shortcuts) y desde el menu de la barra. root lo conserva aqui.
        if (!$this->ownsCompany() || !empty($_SESSION['is_root'])) {
            $extras[] = ['name' => 'Mi perfil', 'icon' => 'user-round', 'route' => self::ROUTE_PROFILE];
        }

        // La configuracion de la empresa es de su dueño y la tiene siempre en
        // el rail, en cualquier pagina (root dentro de una empresa la ve como
        // tal: app/empresas le pone is_owner). Quien tiene la casilla de
        // Impresoras (Supervisor) tambien: adentro solo ve esa pestaña.
        if ($this->seesSettings()) {
            $extras[] = ['name' => 'Configuración', 'icon' => 'settings', 'route' => self::ROUTE_SETTINGS];
        }

        return $extras;
    }

    private function ownsCompany() {
        return Plan::companyId() > 0 && !empty($_SESSION['is_owner']);
    }

    // El dueño, o quien configura las impresoras de la PC (Permission::printers).
    private function seesSettings() {
        return $this->ownsCompany() || Permission::printers();
    }

    /*  El modulo de la pagina sale de su ruta relativa a pro/, contra
        modules.route por prefijo de segmento: 'app/developer' cubre
        'app/developer/accesos.php' pero 'app' no cubre 'apps'. */
    private function resolveModule($path) {
        $path = trim((string) $path, "/ \t\n\r\0\x0B");
        if ($path === '') return null;

        $bySection = $this->getModuleBySectionRoute([$path]);
        if ($bySection) return $bySection;

        foreach ($this->listModulesForMatch() as $module) {
            $route = trim((string) $module['route'], '/');

            if ($path === $route || strpos($path . '/', $route . '/') === 0) return $module;
        }

        return null;
    }

    // -- Sucursales --

    private function listAllowedBranches() {
        $companyId = Plan::companyId();
        if ($companyId === 0) return [];

        $all = !empty($_SESSION['is_root']) || !empty($_SESSION['is_owner']) ? 1 : 0;

        return $this->listBranchesByUser([Session::user(), $companyId, $all]);
    }

    private function branches() {
        $current = (int) ($_SESSION['branch_id'] ?? 0);
        $list    = [];

        foreach ($this->listAllowedBranches() as $branch) {
            $list[] = [
                'id'        => (int) $branch['id'],
                'name'      => $branch['name'],
                'ubication' => $branch['ubication'] ?: '',
                'selected'  => (int) $branch['id'] === $current ? 1 : 0,
            ];
        }

        return $list;
    }

    // -- Temas --

    /*  El catalogo es la tabla themes (Developer › Personalización), igual que
        en inventory: root elige entre todos; los demas, entre el de por defecto
        y los que Developer le habilito a su empresa (company_themes). */
    private function themes() {
        $rows = !empty($_SESSION['is_root'])
              ? $this->listThemes()
              : $this->listThemesByCompany([Plan::companyId()]);

        $themes = [];

        foreach ($rows as $t) {
            $themes[] = [
                'code'      => $t['code'],
                'name'      => $t['name'],
                'tipo'      => $t['tipo'],
                'color'     => $t['color'],
                'image'     => $t['tipo'] === 'imagen' ? $this->themeImageUrl($t['image']) : '',
                'accent'    => $t['accent'],
                'primary'   => $t['primary_color'],
                'secondary' => $t['secondary_color'],
                'sidebar'   => $t['sidebar_color'] ?: '',
                'scheme'    => $t['scheme'],
                'mode'      => $t['mode'],
                'badge'     => $t['badge'] ?: '',
                'default'   => (int) $t['is_default'],
            ];
        }

        return $themes;
    }

    private function defaultTheme($themes) {
        foreach ($themes as $theme) {
            if ($theme['default'] === 1) return $theme['code'];
        }

        return empty($themes) ? '' : $themes[0]['code'];
    }

    // themes.image es relativa a pro/ ('uploads/themes/x.png'). El ?v= cambia al
    // resubirla: el archivo conserva su nombre y el navegador serviria la vieja.
    private function themeImageUrl($image) {
        $image = trim((string) $image);
        if ($image === '') return '';

        $file = __DIR__ . '/../../' . $image;
        if (!is_file($file)) return '';

        $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '', 3)), '/');

        return $base . '/' . $image . '?v=' . filemtime($file);
    }
}

if (!in_array($_POST['opc'], ctrl::OPS, true)) exit(0);

header('Content-Type: application/json; charset=utf-8');

if (Session::user() === null) {
    echo json_encode(['status' => 401, 'message' => 'Tu sesión terminó. Vuelve a iniciar sesión.']);
    exit(0);
}

if (in_array($_POST['opc'], ctrl::READ_ONLY, true)) session_write_close();

$obj = new ctrl();
echo json_encode($obj->{$_POST['opc']}());
