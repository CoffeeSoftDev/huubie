<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/../mdl/mdl-configuracion.php';
require_once __DIR__ . '/../../home/mdl/mdl-home-layout.php';
require_once __DIR__ . '/../../../core/billing/_Billing.php';
require_once __DIR__ . '/../../../core/security/_Permission.php';

/*  CONFIGURACIÓN DE LA EMPRESA: lo que su dueño administra por su cuenta.

      Empresa      nombre, logo y datos fiscales
      Sucursales   agregar, renombrar, apagar
      Usuarios     su gente: a que sucursal entra cada quien y con que rol
      Roles        los roles propios de la empresa y lo que deja hacer cada uno
      Plan y pagos el plan y cambiarlo, pagar, la forma de pago y el historial
      Mi inicio    que tarjetas ve el dueño en su inicio y donde (HomeLayout)

    Es del DUEÑO (o de root viendo la empresa como su dueño): no es una seccion
    con permisos por rol, asi que no pasa por Permission. La revision va al pie
    de este archivo y vale para todas las operaciones.

    La unica excepcion es la pestaña Impresoras (Huubie Impresión): no le pide
    nada a este ctrl, habla con el programa de la PC. Quien tiene la casilla
    «Configurar impresoras de la PC» (Permission::printers, Supervisor) recibe
    solo init, con el nombre de la empresa y owner = 0; todo lo demas le
    contesta 403.

    Todo se lee y se escribe sobre la empresa de la sesion ($this->cid). Cada
    operacion que recibe un id revisa primero que ese registro sea de ESTA
    empresa: el id viene del navegador y no se le cree. */
class ctrl extends configMdl {
    const OPS = [
        'init', 'saveCompany', 'saveLogo', 'removeLogo', 'saveTurns',
        'branches', 'saveBranch', 'toggleBranch',
        'users', 'saveUser', 'saveUserPhoto', 'removeUserPhoto', 'toggleUser',
        'roles', 'getRole', 'saveRole', 'toggleRole', 'compareRoles',
        'saveLevel', 'toggleLevel', 'deleteLevel',
        'criticalActions', 'saveCritical', 'toggleCritical', 'deleteCritical', 'saveSecurityKey', 'simulateCritical',
        'billing', 'checkout', 'portal', 'plans', 'changePlan', 'applyCoupon', 'removeCoupon',
        'homeLayout', 'saveHomeLayout', 'resetHomeLayout',
    ];

    // Las que solo leen la sesion: se suelta antes para no formar en fila a la
    // barra y al rail.
    const READ_ONLY = ['init', 'branches', 'users', 'roles', 'getRole', 'compareRoles', 'criticalActions', 'simulateCritical', 'billing', 'checkout', 'portal', 'plans', 'changePlan', 'homeLayout', 'saveHomeLayout', 'resetHomeLayout'];

    /*  Las 6 acciones de siempre, por su code y en este orden: son las columnas
        fijas del editor de roles. Cualquier otro code es un permiso ESPECIAL y
        se pinta debajo de su seccion, asi un permiso nuevo no agrega columna.
        El nombre que se enseña es el de type_permissions; este, si no llega. */
    const BASIC = ['show' => 'Ver', 'create' => 'Agregar', 'update' => 'Editar', 'cancel' => 'Cancelar', 'delete' => 'Eliminar', 'print' => 'Imprimir'];

    const LOGO_MAX   = 2097152;   // 2 MB
    const LOGO_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    // La foto de un usuario: las mismas reglas que Mi perfil (ctrl-perfil :: savePhoto).
    const PHOTO_MAX   = 2097152;   // 2 MB
    const PHOTO_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    // Colores pastel que se ofrecen para el avatar («Plano»). Tambien se acepta uno
    // personalizado y los dibujos de «Vario» (avatarColor, _CoffeeSoft.php).
    const COLORS = ['#AEC6F4', '#C9B8F0', '#F5B8D2', '#F7B7B0', '#FAD2B4', '#F7E3A1', '#BFE5C0', '#A9E2D9', '#B4DCF0', '#D3D6DE'];

    // Regimenes fiscales del SAT (c_RegimenFiscal) que le tocan a un negocio.
    const REGIMES = [
        '601' => 'General de Ley Personas Morales',
        '603' => 'Personas Morales con Fines no Lucrativos',
        '612' => 'Personas Físicas con Actividades Empresariales y Profesionales',
        '621' => 'Incorporación Fiscal',
        '625' => 'Actividades con ingresos por Plataformas Tecnológicas',
        '626' => 'Régimen Simplificado de Confianza (RESICO)',
        '606' => 'Arrendamiento',
        '616' => 'Sin obligaciones fiscales',
    ];

    const PASSWORD_MIN = 8;

    // La contraseña de seguridad de la empresa (acciones criticas).
    const KEY_MIN = 6;

    private $cid;

    function __construct() {
        parent::__construct();
        $this->cid = (int) ($_SESSION['company_id'] ?? 0);
    }

    // =========================================================== Empresa

    function init() {
        $c = $this->getCompany([$this->cid]);
        if (!$c) return ['status' => 404, 'message' => 'No encontramos tu empresa.'];

        // Sin ser dueño (la casilla de Impresoras): el nombre para el encabezado y nada más.
        if (empty($_SESSION['is_owner'])) {
            return ['status' => 200, 'data' => ['company' => ['name' => (string) $c['name']], 'owner' => 0]];
        }

        $fiscal = $this->hasFiscalColumns();

        $regimes = [];
        foreach (self::REGIMES as $code => $name) $regimes[] = ['id' => (string) $code, 'name' => $name];

        return [
            'status' => 200,
            'data'   => [
                'company' => [
                    'name'       => (string) $c['name'],
                    'rfc'        => (string) $c['rfc'],
                    'ubication'  => (string) $c['ubication'],
                    'logo'       => companyLogoUrl($c['logo'], 4),
                    'legal_name' => (string) ($c['legal_name'] ?? ''),
                    'tax_regime' => (string) ($c['tax_regime'] ?? ''),
                    'zip_code'   => (string) ($c['zip_code'] ?? ''),
                    'phone'      => (string) ($c['phone'] ?? ''),
                    'email'      => (string) ($c['email'] ?? ''),
                ],
                // Sin la migracion de datos fiscales la pagina no ofrece esos campos.
                'fiscal'  => $fiscal ? 1 : 0,
                // Turnos de caja (migracion 2026-12-21_horario-turnos). null = sin la migracion: no sale la seccion.
                'turns'   => array_key_exists('turn_mode', $c) ? [
                    'mode'  => (string) $c['turn_mode'],
                    'start' => substr((string) $c['day_start'], 0, 5)
                ] : null,
                'regimes' => $regimes,
                'colors'  => self::COLORS,
                'limits'  => $this->limits(),
                'me'      => (int) Session::user(),
                // root no es de la empresa: la administra como su dueño.
                'viewing' => !empty($_SESSION['is_root']) ? 1 : 0,
                // El dueño ve todas las pestañas; quien solo tiene la casilla de Impresoras, esa.
                'owner'   => 1,
            ]
        ];
    }

    function saveCompany() {
        $name = $this->text('name', 120);
        $rfc  = strtoupper((string) $this->text('rfc', 13));

        if ($name === null) return $this->invalid('name', 'Escribe el nombre de tu empresa.');

        // RFC de persona moral (12) o fisica (13). Opcional.
        if ($rfc !== '' && !preg_match('/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/u', $rfc)) {
            return $this->invalid('rfc', 'Ese RFC no tiene el formato correcto (12 o 13 caracteres).');
        }

        $fields = [
            'name'      => $name,
            'rfc'       => $rfc === '' ? null : $rfc,
            'ubication' => $this->text('ubication', 255),
        ];

        if ($this->hasFiscalColumns()) {
            $regime = trim((string) ($_POST['tax_regime'] ?? ''));
            $zip    = trim((string) ($_POST['zip_code'] ?? ''));
            $phone  = $this->text('phone', 20);
            $email  = $this->text('email', 120);

            if ($regime !== '' && !isset(self::REGIMES[$regime])) return $this->invalid('tax_regime', 'Elige un régimen fiscal de la lista.');
            if ($zip !== '' && !preg_match('/^[0-9]{5}$/', $zip))  return $this->invalid('zip_code', 'El código postal son 5 números.');

            if ($phone !== null && !preg_match('/^[0-9+() \-]{7,20}$/', $phone)) {
                return $this->invalid('phone', 'Escribe el teléfono solo con números (7 a 20 dígitos).');
            }
            if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return $this->invalid('email', 'Ese correo no es válido.');
            }

            $fields += [
                'legal_name' => $this->text('legal_name', 160),
                'tax_regime' => $regime === '' ? null : $regime,
                'zip_code'   => $zip === '' ? null : $zip,
                'phone'      => $phone,
                'email'      => $email === null ? null : strtolower($email),
            ];
        }

        if ($this->updateCompany($fields, $this->cid) !== true) {
            return ['status' => 500, 'message' => 'No pudimos guardar los datos. Inténtalo de nuevo.'];
        }

        // La barra lee el nombre de la sesion.
        $_SESSION['company'] = $name;

        return ['status' => 200, 'message' => 'Los datos de tu empresa quedaron guardados.'];
    }

    /*  Turnos de caja: a qué hora cambia el día (lo lee app/order, core-order › dayShift).
          alpha   12:00 AM: el turno que sigue abierto de ayer se cierra antes de seguir
          soft    de 6:00 AM a 6:00 AM, como Soft Restaurant
          custom  la hora que elija el dueño (day_start)
        Con alpha o soft se conserva la última hora propia, para no perderla al volver. */
    function saveTurns() {
        $c = $this->getCompany([$this->cid]);
        if (!$c) return ['status' => 404, 'message' => 'No encontramos tu empresa.'];

        if (!array_key_exists('turn_mode', $c)) {
            return ['status' => 409, 'message' => 'Falta actualizar la base de datos para elegir el horario de los turnos.'];
        }

        $mode  = (string) ($_POST['turn_mode'] ?? '');
        $start = trim((string) ($_POST['day_start'] ?? ''));

        if (!in_array($mode, ['alpha', 'soft', 'custom'], true)) return $this->invalid('turn_mode', 'Elige cómo cambia el día de los turnos.');

        if ($mode === 'custom' && !preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $start)) {
            return $this->invalid('day_start', 'Elige la hora en que empieza el día.');
        }

        if ($mode !== 'custom') $start = substr((string) $c['day_start'], 0, 5) ?: '00:00';

        if ($this->updateCompanyTurns([$mode, $start . ':00', $this->cid]) !== true) {
            return ['status' => 500, 'message' => 'No pudimos guardar el horario. Inténtalo de nuevo.'];
        }

        $label = date('g:i A', strtotime($start));
        $texts = [
            'alpha'  => 'Listo: el día cambia a las 12:00 AM, como alpha.',
            'soft'   => 'Listo: el día va de 6:00 AM a 6:00 AM, como Soft Restaurant.',
            'custom' => "Listo: el día empieza a las {$label}."
        ];

        return ['status' => 200, 'message' => $texts[$mode], 'data' => ['mode' => $mode, 'start' => $start]];
    }

    /*  companies.logo guarda SOLO el nombre del archivo dentro de
        pro/uploads/companies/. El tipo se lee del contenido y no de la
        extension que mande el navegador, y el nombre lo pone el servidor. */
    function saveLogo() {
        $c    = $this->getCompany([$this->cid]);
        $file = $_FILES['logo'] ?? null;

        if (!$c) return ['status' => 404, 'message' => 'No encontramos tu empresa.'];

        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return ['status' => 400, 'message' => 'No recibimos la imagen. Inténtalo de nuevo.'];
        }
        if ($file['size'] > self::LOGO_MAX) {
            return ['status' => 400, 'message' => 'La imagen pesa más de 2 MB.'];
        }

        $info = @getimagesize($file['tmp_name']);

        if (!$info || !isset(self::LOGO_TYPES[$info[2]])) {
            return ['status' => 400, 'message' => 'Sube una imagen JPG, PNG o WebP.'];
        }

        $dir = $this->logoDir();

        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return ['status' => 500, 'message' => 'No se pudo preparar la carpeta de logos.'];
        }

        $name = 'c' . $this->cid . '-' . time() . '.' . self::LOGO_TYPES[$info[2]];

        if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
            return ['status' => 500, 'message' => 'No se pudo guardar la imagen.'];
        }

        if ($this->updateCompanyLogo([$name, $this->cid]) !== true) {
            @unlink($dir . $name);
            return ['status' => 500, 'message' => 'No pudimos guardar el logo. Inténtalo de nuevo.'];
        }

        $this->dropLogo($c['logo'], $name);

        return ['status' => 200, 'message' => 'El logo quedó actualizado.', 'data' => ['logo' => companyLogoUrl($name, 4)]];
    }

    function removeLogo() {
        $c = $this->getCompany([$this->cid]);
        if (!$c) return ['status' => 404, 'message' => 'No encontramos tu empresa.'];

        if ($this->updateCompanyLogo([null, $this->cid]) !== true) {
            return ['status' => 500, 'message' => 'No pudimos quitar el logo. Inténtalo de nuevo.'];
        }

        $this->dropLogo($c['logo'], '');

        return ['status' => 200, 'message' => 'Se quitó el logo.', 'data' => ['logo' => '']];
    }

    private function logoDir() {
        return __DIR__ . '/../../../uploads/companies/';
    }

    // El anterior ya no lo apunta nadie. basename(): solo dentro de la carpeta.
    private function dropLogo($old, $keep) {
        $old = basename(trim((string) $old));
        if ($old === '' || $old === $keep) return;

        $file = $this->logoDir() . $old;
        if (is_file($file)) @unlink($file);
    }

    // ======================================================== Sucursales

    function branches() {
        $current = (int) ($_SESSION['branch_id'] ?? 0);
        $list    = [];

        foreach ($this->listBranches([$this->cid]) as $b) {
            $list[] = [
                'id'        => (int) $b['id'],
                'name'      => (string) $b['name'],
                'ubication' => (string) $b['ubication'],
                'active'    => (int) $b['is_active'],
                'users'     => (int) $b['users'],
                // En la que esta parado quien pregunta: no se apaga desde aqui.
                'current'   => (int) $b['id'] === $current ? 1 : 0,
            ];
        }

        return ['status' => 200, 'data' => ['branches' => $list, 'limits' => $this->limits()]];
    }

    function saveBranch() {
        $id        = (int) ($_POST['id'] ?? 0);
        $name      = $this->text('name', 120);
        $ubication = $this->text('ubication', 255);

        if ($name === null) return $this->invalid('name', 'Escribe el nombre de la sucursal.');

        if ($id === 0) {
            $error = $this->branchLimitError();
            if ($error) return $error;

            if ($this->qBranchNameExists([$name, $this->cid])) {
                return $this->invalid('name', 'Ya tienes una sucursal con ese nombre.');
            }

            $ok = $this->qInsertBranch([$name, $ubication, $this->cid]) === true;

            return $ok
                 ? ['status' => 200, 'message' => 'Sucursal agregada. Ahora dale acceso a tu gente en Usuarios.']
                 : ['status' => 500, 'message' => 'No pudimos agregar la sucursal. Inténtalo de nuevo.'];
        }

        if (!$this->qBranchInCompany([$id, $this->cid])) return ['status' => 404, 'message' => 'Esa sucursal no es de tu empresa.'];

        if ($this->qBranchNameExistsExcept([$name, $this->cid, $id])) {
            return $this->invalid('name', 'Ya tienes otra sucursal con ese nombre.');
        }

        if ($this->qUpdateBranch([$name, $ubication, $id]) !== true) {
            return ['status' => 500, 'message' => 'No pudimos guardar la sucursal. Inténtalo de nuevo.'];
        }

        // La barra lee de la sesion el nombre de la sucursal activa.
        if ($id === (int) ($_SESSION['branch_id'] ?? 0)) $_SESSION['branch'] = $name;

        return ['status' => 200, 'message' => 'Sucursal actualizada.'];
    }

    /*  Apagar una sucursal no borra nada: deja de ofrecerse para entrar y
        vuelve tal cual al encenderla. No se apaga la ultima activa (la empresa
        se quedaria sin donde operar) ni aquella en la que se esta parado. */
    function toggleBranch() {
        $id     = (int) ($_POST['id'] ?? 0);
        $active = (int) ($_POST['active'] ?? 0) === 1 ? 1 : 0;

        if (!$this->qBranchInCompany([$id, $this->cid])) return ['status' => 404, 'message' => 'Esa sucursal no es de tu empresa.'];

        $branch = $this->qBranch([$id]);

        if ($active === (int) $branch['is_active']) return ['status' => 200, 'message' => 'Sin cambios.'];

        if ($active === 1) {
            $error = $this->branchLimitError();
            if ($error) return $error;
        } else {
            if ($id === (int) ($_SESSION['branch_id'] ?? 0)) {
                return ['status' => 400, 'message' => 'Estás trabajando en esta sucursal. Cámbiate a otra desde la barra antes de desactivarla.'];
            }
            if ($this->qCountActiveBranches([$this->cid]) <= 1) {
                return ['status' => 400, 'message' => 'Tu empresa necesita al menos una sucursal activa.'];
            }
        }

        $ok = $this->qSetBranchActive([$active, $id]) === true;

        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? ($active ? 'Sucursal activada.' : 'Sucursal desactivada. Su información se conserva.') : 'No se pudo cambiar el estado.',
        ];
    }

    private function branchLimitError() {
        $limits = $this->limits()['branches'];

        if ($limits['max'] !== null && $limits['used'] >= $limits['max']) {
            return ['status' => 409, 'message' => 'Tu plan incluye ' . $limits['max'] . ($limits['max'] === 1 ? ' sucursal activa' : ' sucursales activas') . '. Para agregar otra, cambia de plan.'];
        }

        return null;
    }

    // ========================================================== Usuarios

    function users() {
        $access = [];
        foreach ($this->listUsersAccess([$this->cid]) as $a) {
            $access[(int) $a['user_id']][] = [
                'branch_id' => (int) $a['branch_id'],
                'branch'    => (string) $a['branch'],
                'role_id'   => (int) $a['role_id'],
                'role'      => (string) $a['role'],
            ];
        }

        $me    = (int) Session::user();
        $users = [];

        foreach ($this->listUsers([$this->cid]) as $u) {
            $id = (int) $u['id'];

            $users[] = [
                'id'         => $id,
                'name'       => (string) $u['name'],
                'last_name'  => (string) $u['last_name'],
                'email'      => (string) $u['email'],
                'status'     => (string) $u['status'],
                'owner'      => (int) $u['is_owner'],
                'photo'      => userPhotoUrl($u['photo'], 4),
                'color'      => (string) $u['color'],
                'last_login' => (string) $u['last_login'],
                'me'         => $id === $me ? 1 : 0,
                'access'     => $access[$id] ?? [],
            ];
        }

        $branches = [];
        foreach ($this->qBranchesByCompany([$this->cid]) as $b) {
            $branches[] = ['id' => (int) $b['id'], 'name' => (string) $b['valor'], 'active' => (int) $b['is_active']];
        }

        $used = [];
        foreach ($access as $rows) foreach ($rows as $a) $used[$a['role_id']] = true;

        $roles = [];
        foreach ($this->qRolesForCompany([$this->cid]) as $r) {
            if ($this->spareOwnerRole($r, isset($used[(int) $r['id']]) ? 1 : 0)) continue;

            $roles[] = ['id' => (int) $r['id'], 'name' => (string) $r['valor'], 'system' => (int) $r['is_system']];
        }

        return ['status' => 200, 'data' => ['users' => $users, 'branches' => $branches, 'roles' => $roles, 'limits' => $this->limits()]];
    }

    /*  Alta y edicion. `access` viaja como JSON [{branch_id, role_id}]: una
        fila por sucursal a la que entra. Al dueño no se le pide: entra a todas
        (homeBranch en auth/ctrl/ctrl-auth.php). */
    function saveUser() {
        $id       = (int) ($_POST['id'] ?? 0);
        $name     = $this->text('name', 80);
        $last     = $this->text('last_name', 80);
        $email    = strtolower((string) $this->text('email', 120));
        $password = (string) ($_POST['password'] ?? '');
        $color    = avatarColor($_POST['color'] ?? '');
        $access   = $this->postedAccess();

        $current = null;

        if ($id > 0) {
            $current = $this->companyUser($id);
            if (!$current) return ['status' => 404, 'message' => 'Esa persona no es de tu empresa.'];
        }

        if ($name === null)  return $this->invalid('name', 'Escribe el nombre.');
        if ($email === '')   return $this->invalid('email', 'Escribe el correo con el que va a entrar.');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return $this->invalid('email', 'Ese correo no es válido.');
        if ($this->qUserEmailTaken([$email, $id]))      return $this->invalid('email', 'Ya hay una cuenta de Huubie con ese correo.', 409);

        if ($id === 0 && $password === '') return $this->invalid('password', 'Ponle una contraseña para su primer ingreso.');

        if ($password !== '' && mb_strlen($password) < self::PASSWORD_MIN) {
            return $this->invalid('password', 'La contraseña debe tener al menos ' . self::PASSWORD_MIN . ' caracteres.');
        }

        // Al crear se escribe dos veces; al editar va un solo campo.
        if ($id === 0 && $password !== (string) ($_POST['password_confirmation'] ?? '')) {
            return $this->invalid('password_confirmation', 'Las contraseñas no coinciden.');
        }

        $owner = $current ? (int) $current['is_owner'] === 1 : false;

        $error = $this->accessError($access, $owner);
        if ($error) return $error;

        // Su sucursal de casa: la que ya tenia si sigue entrando a ella; si no, la primera.
        $home = $current ? (int) $current['branch_id'] : 0;
        if (!in_array($home, array_column($access, 'branch_id'), true)) {
            $home = $access ? $access[0]['branch_id'] : ($home ?: null);
        }

        if ($id === 0) {
            $error = $this->userLimitError();
            if ($error) return $error;
        }

        return $this->transaction(function () use ($id, $name, $last, $email, $password, $color, $access, $home, $current) {
            if ($id === 0) {
                $this->qInsertUser([$name, $last, $email, password_hash($password, PASSWORD_BCRYPT), $home, $this->cid, $color, 0]);

                $id = $this->qLastInsertId();
                if (!$id) throw new \Exception('No se pudo obtener el id del usuario creado');
            } else {
                $this->qUpdateUser([$name, $last, $email, $this->cid, $home, $color ?: $current['color'], (int) $current['is_owner'], $id]);

                if ($password !== '') $this->qUpdateUserPassword([password_hash($password, PASSWORD_BCRYPT), $id]);
            }

            $this->qDeleteUserBranches([$id]);
            foreach ($access as $a) $this->qInsertUserBranchRole([$id, $a['branch_id'], $a['role_id']]);

            // Si se edito a si mismo, la barra lee su nombre de la sesion.
            if ($id === (int) Session::user()) $_SESSION['user'] = trim($name . ' ' . $last);

            // id: con el, la pantalla sube la foto del usuario recien creado (saveUserPhoto).
            return ['status' => 200, 'message' => $current ? 'Usuario actualizado.' : 'Usuario agregado. Ya puede entrar con su correo y contraseña.', 'id' => (int) $id];
        });
    }

    /*  La foto de alguien de la empresa, la misma que cada quien sube en Mi
        perfil: users.photo guarda SOLO el nombre del archivo dentro de
        pro/uploads/users/. El tipo se lee del contenido y el nombre lo pone el
        servidor. */
    function saveUserPhoto() {
        $id   = (int) ($_POST['id'] ?? 0);
        $user = $this->companyUser($id);
        $file = $_FILES['photo'] ?? null;

        if (!$user) return ['status' => 404, 'message' => 'Esa persona no es de tu empresa.'];

        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return ['status' => 400, 'message' => 'No recibimos la foto. Inténtalo de nuevo.'];
        }
        if ($file['size'] > self::PHOTO_MAX) {
            return ['status' => 400, 'message' => 'La foto pesa más de 2 MB.'];
        }

        $info = @getimagesize($file['tmp_name']);

        if (!$info || !isset(self::PHOTO_TYPES[$info[2]])) {
            return ['status' => 400, 'message' => 'Sube una imagen JPG, PNG o WebP.'];
        }

        $dir = __DIR__ . '/../../../uploads/users/';

        if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
            return ['status' => 500, 'message' => 'No se pudo preparar la carpeta de fotos.'];
        }

        $name = 'u' . $id . '-' . time() . '.' . self::PHOTO_TYPES[$info[2]];

        if (!move_uploaded_file($file['tmp_name'], $dir . $name)) {
            return ['status' => 500, 'message' => 'No se pudo guardar la foto.'];
        }

        if ($this->updateUserPhoto([$name, $id]) !== true) {
            @unlink($dir . $name);
            return ['status' => 500, 'message' => 'No pudimos guardar la foto. Inténtalo de nuevo.'];
        }

        $this->dropUserPhoto($user['photo'], $name);

        return ['status' => 200, 'message' => 'La foto quedó actualizada.', 'data' => ['photo' => userPhotoUrl($name, 4)]];
    }

    // Sin foto, a la persona se le ve su color o su dibujo (users.color).
    function removeUserPhoto() {
        $id   = (int) ($_POST['id'] ?? 0);
        $user = $this->companyUser($id);

        if (!$user) return ['status' => 404, 'message' => 'Esa persona no es de tu empresa.'];

        if ($this->updateUserPhoto([null, $id]) !== true) {
            return ['status' => 500, 'message' => 'No pudimos quitar la foto. Inténtalo de nuevo.'];
        }

        $this->dropUserPhoto($user['photo'], '');

        return ['status' => 200, 'message' => 'Se quitó la foto.', 'data' => ['photo' => '']];
    }

    // La anterior ya no la apunta nadie. basename(): solo dentro de la carpeta.
    private function dropUserPhoto($old, $keep) {
        $old = basename(trim((string) $old));
        if ($old === '' || $old === $keep) return;

        $file = __DIR__ . '/../../../uploads/users/' . $old;
        if (is_file($file)) @unlink($file);
    }

    /*  Desactivar no borra: la persona deja de poder entrar y conserva su
        historial. Nadie se desactiva a si mismo ni a un dueño desde aqui. */
    function toggleUser() {
        $id     = (int) ($_POST['id'] ?? 0);
        $active = (int) ($_POST['active'] ?? 0) === 1;
        $user   = $this->companyUser($id);

        if (!$user) return ['status' => 404, 'message' => 'Esa persona no es de tu empresa.'];

        if ($id === (int) Session::user()) return ['status' => 400, 'message' => 'No puedes desactivar tu propia cuenta.'];
        if ((int) $user['is_owner'] === 1) return ['status' => 400, 'message' => 'La cuenta de un dueño no se desactiva desde aquí. Escríbenos si necesitas hacerlo.'];

        if ($active && $user['status'] !== 'active') {
            $error = $this->userLimitError();
            if ($error) return $error;
        }

        $ok = $this->qSetUserStatus([$active ? 'active' : 'inactive', $id]) === true;

        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? ($active ? 'Usuario activado.' : 'Usuario desactivado. Ya no puede entrar.') : 'No se pudo cambiar el estado.',
        ];
    }

    // El usuario, solo si es de esta empresa y no es de plataforma (root).
    private function companyUser($id) {
        if ($id <= 0 || !$this->qUserExistsInCompany([$id, $this->cid])) return null;
        if ($this->qUserIsRoot([$id])) return null;

        return $this->qUser([$id]);
    }

    private function postedAccess() {
        $decoded = json_decode((string) ($_POST['access'] ?? ''), true);
        $result  = [];

        foreach ((is_array($decoded) ? $decoded : []) as $a) {
            $branchId = (int) ($a['branch_id'] ?? 0);
            if ($branchId <= 0 || isset($result[$branchId])) continue;

            $result[$branchId] = ['branch_id' => $branchId, 'role_id' => (int) ($a['role_id'] ?? 0)];
        }

        return array_values($result);
    }

    // Cada acceso: una sucursal de la empresa con un rol que la empresa puede dar.
    private function accessError($access, $owner) {
        if (!$access && !$owner) return $this->invalid('access', 'Dale acceso al menos a una sucursal.');

        $roles = array_map('intval', array_column($this->qRolesForCompany([$this->cid]), 'id'));

        foreach ($access as $a) {
            if (!$this->qBranchInCompany([$a['branch_id'], $this->cid])) return $this->invalid('access', 'Una de las sucursales no es de tu empresa.');
            if (!in_array($a['role_id'], $roles, true))                  return $this->invalid('access', 'Elige un rol para cada sucursal con acceso.');
        }

        return null;
    }

    private function userLimitError() {
        $limits = $this->limits()['users'];

        if ($limits['max'] !== null && $limits['used'] >= $limits['max']) {
            return ['status' => 409, 'message' => 'Tu plan incluye ' . $limits['max'] . ($limits['max'] === 1 ? ' usuario activo' : ' usuarios activos') . '. Desactiva a alguien o cambia de plan para agregar más.'];
        }

        return null;
    }

    // ============================================================= Roles

    /*  La lista de la izquierda. Cada rol con su avance: en cuantas secciones
        tiene «Ver» (sections) y cuantas acciones (perms), contando solo lo que
        la empresa contrato. sections de la respuesta: cuantas hay en total. */
    function roles() {
        $list    = $this->companyRoles(false);
        $catalog = $this->grantable(0);
        $grants  = $this->qGrantsOfRoles(array_column($list, 'id'));

        $sections = [];
        $isShow   = [];
        $isMine   = [];

        foreach ($catalog as $c) {
            $sections[(int) $c['section_id']] = true;
            $isMine[(int) $c['permission_id']] = true;
            if ($c['type_code'] === 'show') $isShow[(int) $c['permission_id']] = true;
        }

        // Con la migracion de niveles: el nivel, a quien reporta y su equivalente.
        $levelsOn = $this->hasRoleLevels();
        $places   = $levelsOn ? $this->listRolePlaces(array_column($list, 'id')) : [];

        $roles = [];

        foreach ($list as $r) {
            $mine  = $grants[(int) $r['id']] ?? [];
            $place = $places[(int) $r['id']] ?? null;

            $roles[] = [
                'id'       => (int) $r['id'],
                'name'     => (string) $r['name'],
                // Del sistema: lo comparten todas las empresas, aqui solo se consulta.
                'system'   => $this->lockedRole($r) ? 1 : 0,
                'active'   => (int) $r['is_active'],
                'users'    => (int) $r['users'],
                'sections' => count(array_filter($mine, function ($pid) use ($isShow) { return isset($isShow[$pid]); })),
                'perms'    => count(array_filter($mine, function ($pid) use ($isMine) { return isset($isMine[$pid]); })),
                'level'    => $place && $place['level_id'] !== null ? (int) $place['level_id'] : 0,
                'parent'   => $place && $place['parent_id'] !== null ? (int) $place['parent_id'] : 0,
                'peer'     => $place && $place['peer_id'] !== null ? (int) $place['peer_id'] : 0,
            ];
        }

        return ['status' => 200, 'data' => [
            'roles'    => $roles,
            'sections' => count($sections),
            // null: falta la migracion; las pestañas de niveles lo avisan.
            'levels'   => $levelsOn ? $this->levelRows() : null,
        ]];
    }

    // Los niveles que ve la empresa, listos para la pagina. system: el Propietario.
    private function levelRows() {
        $out = [];

        foreach ($this->listLevels([$this->cid, $this->cid]) as $l) {
            $out[] = [
                'id'     => (int) $l['id'],
                'power'  => (int) $l['power'],
                'name'   => (string) $l['name'],
                'color'  => (string) $l['color'],
                'text'   => trim((string) ($l['description'] ?? '')),
                'active' => (int) $l['is_active'],
                'system' => $l['company_id'] === null ? 1 : 0,
                'roles'  => (int) $l['roles'],
            ];
        }

        return $out;
    }

    // El rol con lo que deja hacer, por modulo y seccion. id = 0: un rol nuevo, sin nada marcado.
    function getRole() {
        $id   = (int) ($_POST['id'] ?? 0);
        $role = null;

        if ($id > 0) {
            $role = $this->visibleRole($id);
            if (!$role) return ['status' => 404, 'message' => 'Ese rol no está disponible para tu empresa.'];
        }

        $tree = $this->permissionTree($this->grantable($id));

        return [
            'status' => 200,
            'data'   => [
                'id'      => $id,
                'name'    => $role ? (string) $role['name'] : '',
                'system'  => $role && $this->lockedRole($role) ? 1 : 0,
                'active'  => $role ? (int) $role['is_active'] : 1,
                'basic'   => $tree['basic'],
                'modules' => $tree['modules'],
            ]
        ];
    }

    /*  Crea un rol o guarda uno propio.
          permissions  JSON con los ids que quedan marcados. Solo si llega:
                       renombrar no la manda y no toca lo marcado.
          from_role    al crear: el rol nace con lo que tiene ese otro (uno que
                       la empresa ve, tambien de Huubie). Es copia: cambiar
                       despues el original no cambia este. */
    function saveRole() {
        $id   = (int) ($_POST['id'] ?? 0);
        $name = $this->text('name', 60);

        if ($name === null) return $this->invalid('name', 'Ponle nombre al rol.');

        if ($id > 0 && !$this->ownRole($id)) return ['status' => 404, 'message' => 'Ese rol no es de tu empresa.'];

        if ($this->qRoleNameExists([$name, $this->cid, $id])) return $this->invalid('name', 'Ya tienes un rol con ese nombre.');

        // Ni un segundo "Dueño": los nombres de los roles de Huubie no se repiten.
        if ($this->qRoleNameExists([$name, null, 0])) return $this->invalid('name', 'Ese nombre ya es de un rol de Huubie. Elige otro.');

        $sync   = isset($_POST['permissions']);
        $wanted = [];
        foreach ((array) json_decode((string) ($_POST['permissions'] ?? '[]'), true) as $pid) $wanted[] = (int) $pid;

        $from = $id === 0 ? (int) ($_POST['from_role'] ?? 0) : 0;
        $copy = null;

        if ($from > 0) {
            $copy = $this->visibleRole($from);
            if (!$copy) return $this->invalid('from_role', 'Ese rol no está disponible para tu empresa.');

            $wanted = [];
            foreach ($this->grantable($from) as $r) {
                if ((int) $r['granted'] === 1) $wanted[] = (int) $r['permission_id'];
            }
            $sync = true;
        }

        // Nivel, superior y equivalente: solo si llegan (Guardar permisos no los manda).
        $place = null;

        if (isset($_POST['level_id']) && $this->hasRoleLevels()) {
            $place = $this->postedPlace($id);
            if (isset($place['status'])) return $place;
        }

        return $this->transaction(function () use ($id, $name, $wanted, $sync, $copy, $place) {
            if ($id === 0) {
                // Sin code: los permisos especiales se resuelven por roles.code
                // (root, dueno) y un rol de empresa no debe tener ninguno.
                $this->qInsertRole([null, $name, 0, $this->cid]);

                $id = $this->qLastInsertId();
                if (!$id) throw new \Exception('No se pudo obtener el id del rol creado');
            } else {
                $role = $this->qRole([$id]);
                $this->qUpdateRole([$role['code'], $name, $id]);
            }

            if ($sync) $this->syncPermissions($id, $wanted);

            if ($place) {
                $this->updateRolePlace([$place['level'], $place['parent'], $place['peer'], $id]);
                $this->clearStalePeers([$id, $this->cid, $place['level']]);
            }

            $message = $copy ? 'Rol creado con los permisos de ' . $copy['name'] . '.' : 'Rol guardado.';

            return ['status' => 200, 'message' => $message, 'id' => (int) $id];
        });
    }

    /*  Comparar roles: el catalogo sin marcar y, por cada rol activo, los ids
        de lo que tiene. Solo de consulta: para cambiar algo se abre el rol. */
    function compareRoles() {
        $list   = $this->companyRoles(true);
        $tree   = $this->permissionTree($this->grantable(0));
        $grants = $this->qGrantsOfRoles(array_column($list, 'id'));

        $roles = [];

        foreach ($list as $r) {
            $roles[] = [
                'id'     => (int) $r['id'],
                'name'   => (string) $r['name'],
                'system' => $this->lockedRole($r) ? 1 : 0,
                'users'  => (int) $r['users'],
                'grants' => $grants[(int) $r['id']] ?? [],
            ];
        }

        return ['status' => 200, 'data' => ['basic' => $tree['basic'], 'modules' => $tree['modules'], 'roles' => $roles]];
    }

    // Los roles que la empresa ve, sin el Dueño repetido. $active: solo los encendidos.
    private function companyRoles($active) {
        $list = [];

        foreach ($this->listRoles([$this->cid, $this->cid]) as $r) {
            if ($this->spareOwnerRole($r, (int) $r['users'])) continue;
            if ($active && (int) $r['is_active'] !== 1) continue;

            $list[] = $r;
        }

        return $list;
    }

    // Un rol que alguien tiene no se apaga: esa gente se quedaria sin entrar.
    function toggleRole() {
        $id     = (int) ($_POST['id'] ?? 0);
        $active = (int) ($_POST['active'] ?? 0) === 1 ? 1 : 0;

        if (!$this->ownRole($id)) return ['status' => 404, 'message' => 'Ese rol no es de tu empresa.'];

        if ($active === 0) {
            foreach ($this->listRoles([$this->cid, $this->cid]) as $r) {
                if ((int) $r['id'] === $id && (int) $r['users'] > 0) {
                    return ['status' => 400, 'message' => 'Hay ' . (int) $r['users'] . ((int) $r['users'] === 1 ? ' persona' : ' personas') . ' con este rol. Cámbiales el rol en Usuarios antes de desactivarlo.'];
                }
            }
        }

        $ok = $this->qSetRoleActive([$active, $id]) === true;

        return ['status' => $ok ? 200 : 500, 'message' => $ok ? ($active ? 'Rol activado.' : 'Rol desactivado.') : 'No se pudo cambiar el estado.'];
    }

    /*  El lugar del rol en la jerarquia, como llego del formulario.
          level_id   uno de la empresa (nivel 2 en adelante). 0 = sin nivel.
          parent_id  reporta a: un rol que la empresa ve, con MAS autoridad
                     (un numero de poder menor). Asi no puede haber ciclos.
          peer_id    mismo poder que: un rol del mismo nivel.
        Sin nivel no hay superior ni equivalente: no habria contra que medirlos.
        Devuelve level/parent/peer (null = ninguno) o la respuesta de error. */
    private function postedPlace($id) {
        $levelId  = (int) ($_POST['level_id'] ?? 0);
        $parentId = (int) ($_POST['parent_id'] ?? 0);
        $peerId   = (int) ($_POST['peer_id'] ?? 0);

        $before = $id > 0 ? ($this->listRolePlaces([$id])[$id] ?? null) : null;
        $power  = null;

        if ($levelId === 0) {
            if ($parentId || $peerId) return $this->invalid('level_id', 'Ponle nivel al rol para elegir a quién reporta o su equivalente.');
        } else {
            $level = $this->getLevel([$levelId, $this->cid]);
            if (!$level) return $this->invalid('level_id', 'Ese nivel no es de tu empresa.');

            // Uno apagado no se da, pero quien ya lo tiene lo conserva.
            if ((int) $level['is_active'] !== 1 && (!$before || (int) $before['level_id'] !== $levelId)) {
                return $this->invalid('level_id', 'Ese nivel está apagado. Enciéndelo en Niveles de poder o elige otro.');
            }

            $power = (int) $level['power'];
        }

        $visible = [];
        foreach ($this->companyRoles(false) as $r) $visible[(int) $r['id']] = $r;

        $others = $this->listRolePlaces(array_keys($visible));

        if ($parentId) {
            if ($parentId === $id || !isset($visible[$parentId])) return $this->invalid('parent_id', 'Elige de la lista a quién le reporta.');

            $up = $others[$parentId]['power'] ?? null;

            if ($up === null) return $this->invalid('parent_id', '«' . $visible[$parentId]['name'] . '» no tiene nivel. Pónselo antes de que alguien le reporte.');
            if ((int) $up >= $power) return $this->invalid('parent_id', 'Solo puede reportarle a un rol con más autoridad: un nivel con número menor que ' . $power . '.');
        }

        if ($peerId) {
            if ($peerId === $id || !isset($visible[$peerId])) return $this->invalid('peer_id', 'Elige de la lista su equivalente.');
            if ((int) ($others[$peerId]['level_id'] ?? 0) !== $levelId) return $this->invalid('peer_id', 'El equivalente tiene que estar en el mismo nivel.');
        }

        // Quien le reporta tiene que seguir quedando abajo.
        if ($id > 0) {
            foreach ($this->listRoleChildren([$id, $this->cid]) as $child) {
                if ($power === null || $child['power'] === null || (int) $child['power'] <= $power) {
                    return $this->invalid('level_id', '«' . $child['name'] . '» le reporta a este rol y quedaría a su altura o arriba. Cámbiale el superior primero.');
                }
            }
        }

        return ['level' => $levelId ?: null, 'parent' => $parentId ?: null, 'peer' => $peerId ?: null];
    }

    // ================================================== Niveles de poder

    private function noLevels() {
        return ['status' => 409, 'message' => 'Falta preparar la base para los niveles de poder (migración 2026-12-19). Avísale a soporte de Huubie.'];
    }

    /*  Crea o guarda un nivel de la empresa (2 en adelante: el 0 y el 1 son de
        Huubie). Con roles adentro, el numero de poder no se mueve: cambiaria
        quien manda sobre quien. Nombre, color y descripcion, siempre. */
    function saveLevel() {
        if (!$this->hasRoleLevels()) return $this->noLevels();

        $id    = (int) ($_POST['id'] ?? 0);
        $name  = $this->text('name', 60);
        $text  = $this->text('description', 160);
        $color = strtoupper(trim((string) ($_POST['color'] ?? '')));
        $raw   = trim((string) ($_POST['power'] ?? ''));
        $power = ctype_digit($raw) ? (int) $raw : -1;

        $level = $id > 0 ? $this->getLevel([$id, $this->cid]) : null;
        if ($id > 0 && !$level) return ['status' => 404, 'message' => 'Ese nivel no es de tu empresa.'];

        if ($name === null) return $this->invalid('name', 'Ponle nombre al nivel.');
        if (in_array(mb_strtolower($name), ['root', 'propietario'], true)) return $this->invalid('name', 'Ese nombre es de un nivel de Huubie. Elige otro.');
        if ($this->levelNameTaken([$this->cid, $name, $id])) return $this->invalid('name', 'Ya tienes un nivel con ese nombre.');

        if ($level && $power !== (int) $level['power']) {
            $roles = $this->countLevelRoles([$id]);
            if ($roles > 0) return $this->invalid('power', 'Tiene ' . $roles . ($roles === 1 ? ' rol' : ' roles') . ': el número de poder no se mueve. Pásalos a otro nivel primero.');
        }

        if ($power < 2 || $power > 99) return $this->invalid('power', 'El poder va del 2 al 99. El 1 es del Propietario.');
        if ($this->levelPowerTaken([$this->cid, $power, $id])) return $this->invalid('power', 'Ya tienes un nivel con el poder ' . $power . '.');
        if (!preg_match('/^#[0-9A-F]{6}$/', $color)) return $this->invalid('color', 'Elige un color.');

        $ok = $level
            ? $this->updateLevel([$power, $name, $color, $text, $id, $this->cid])
            : $this->insertLevel([$this->cid, $power, $name, $color, $text]);

        if ($ok !== true) return ['status' => 500, 'message' => 'No se pudo guardar el nivel.'];

        return ['status' => 200, 'message' => $level ? 'Nivel guardado.' : 'Nivel ' . $name . ' creado.'];
    }

    // Uno con roles no se apaga: esos roles se quedarian en un nivel que no se da.
    function toggleLevel() {
        if (!$this->hasRoleLevels()) return $this->noLevels();

        $id     = (int) ($_POST['id'] ?? 0);
        $active = (int) ($_POST['active'] ?? 0) === 1 ? 1 : 0;

        if (!$this->getLevel([$id, $this->cid])) return ['status' => 404, 'message' => 'Ese nivel no es de tu empresa.'];

        if ($active === 0) {
            $roles = $this->countLevelRoles([$id]);
            if ($roles > 0) return ['status' => 400, 'message' => 'Tiene ' . $roles . ($roles === 1 ? ' rol' : ' roles') . '. Pásalos a otro nivel antes de apagarlo.'];
        }

        $ok = $this->setLevelActive([$active, $id, $this->cid]) === true;

        return ['status' => $ok ? 200 : 500, 'message' => $ok ? ($active ? 'Nivel encendido.' : 'Nivel apagado.') : 'No se pudo cambiar el estado.'];
    }

    // Solo sin roles y sin acciones criticas que lo pidan como minimo.
    function deleteLevel() {
        if (!$this->hasRoleLevels()) return $this->noLevels();

        $id    = (int) ($_POST['id'] ?? 0);
        $level = $this->getLevel([$id, $this->cid]);

        if (!$level) return ['status' => 404, 'message' => 'Ese nivel no es de tu empresa.'];

        $roles = $this->countLevelRoles([$id]);
        if ($roles > 0) return ['status' => 400, 'message' => 'Tiene ' . $roles . ($roles === 1 ? ' rol' : ' roles') . '. Pásalos a otro nivel antes de eliminarlo.'];

        $rules = $this->countLevelRules([$id, $this->cid]);
        if ($rules > 0) return ['status' => 400, 'message' => ($rules === 1 ? '1 acción crítica lo pide' : $rules . ' acciones críticas lo piden') . ' como nivel mínimo. Cámbialas primero.'];

        $ok = $this->removeLevel([$id, $this->cid]) === true;

        return ['status' => $ok ? 200 : 500, 'message' => $ok ? 'Nivel ' . $level['name'] . ' eliminado.' : 'No se pudo eliminar el nivel.'];
    }

    // ================================================= Acciones críticas

    /*  Las acciones que piden un segundo visto bueno, con lo que la empresa
        decidio de cada una. Las de Huubie de un modulo que la empresa no
        contrato no salen. key: si la empresa ya puso su contraseña de
        seguridad y cuando. modules: para elegir el de una accion propia. */
    function criticalActions() {
        if (!$this->hasRoleLevels()) return $this->noLevels();

        return ['status' => 200, 'data' => [
            'actions' => $this->criticalRows(),
            'modules' => array_map(function ($m) {
                return ['id' => (int) $m['id'], 'name' => (string) $m['name'], 'icon' => (string) ($m['icon'] ?: 'layout-grid')];
            }, Plan::modules()),
            'key'     => $this->keyState(),
        ]];
    }

    private function criticalRows() {
        $mine  = array_map('intval', array_column(Plan::modules(), 'id'));
        $owner = $this->getOwnerLevel();
        $out   = [];

        foreach ($this->listCriticalActions([$this->cid, $this->cid]) as $a) {
            $system = $a['company_id'] === null;

            if ($system && $a['module_id'] !== null && !in_array((int) $a['module_id'], $mine, true)) continue;

            $out[] = [
                'id'       => (int) $a['id'],
                'name'     => (string) $a['name'],
                'text'     => trim((string) ($a['description'] ?? '')),
                'module'   => $a['module_id'] === null ? null : ['id' => (int) $a['module_id'], 'name' => (string) $a['module_name'], 'icon' => (string) ($a['module_icon'] ?: 'layout-grid')],
                'system'   => $system ? 1 : 0,
                'min'      => $a['min_level_id'] !== null ? (int) $a['min_level_id'] : ($owner ? (int) $owner['id'] : 0),
                'password' => (int) $a['needs_password'] === 1 ? 1 : 0,
                'active'   => (int) $a['is_active'] === 1 ? 1 : 0,
            ];
        }

        return $out;
    }

    private function keyState() {
        $key = $this->getSecurityKey([$this->cid]);
        return ['set' => $key ? 1 : 0, 'day' => $key ? (string) $key['day'] : ''];
    }

    // Una que la empresa ve (de Huubie o suya), con su regla.
    private function criticalAction($id) {
        foreach ($this->criticalRows() as $a) {
            if ($a['id'] === $id) return $a;
        }
        return null;
    }

    /*  Crea una accion propia o guarda una. De las de Huubie solo se decide el
        nivel minimo y si pide contraseña: el nombre y lo que protege son los
        de Huubie. */
    function saveCritical() {
        if (!$this->hasRoleLevels()) return $this->noLevels();

        $id     = (int) ($_POST['id'] ?? 0);
        $action = $id > 0 ? $this->criticalAction($id) : null;

        if ($id > 0 && !$action) return ['status' => 404, 'message' => 'Esa acción no está disponible para tu empresa.'];

        $system = $action && $action['system'];
        $minId  = (int) ($_POST['min_level_id'] ?? 0);
        $pass   = (int) ($_POST['needs_password'] ?? 0) === 1 ? 1 : 0;
        $min    = $this->getUsableLevel([$minId, $this->cid]);

        if (!$min) return $this->invalid('min_level_id', 'Elige el nivel mínimo.');
        if ((int) $min['is_active'] !== 1 && (!$action || $action['min'] !== $minId)) return $this->invalid('min_level_id', 'Ese nivel está apagado. Elige otro.');

        $name   = null;
        $text   = null;
        $module = null;

        if (!$system) {
            $name   = $this->text('name', 100);
            $text   = $this->text('description', 160);
            $module = (int) ($_POST['module_id'] ?? 0) ?: null;

            if ($name === null) return $this->invalid('name', 'Ponle nombre a la acción.');
            if ($this->criticalNameTaken([$this->cid, $name, $id])) return $this->invalid('name', 'Ya hay una acción crítica con ese nombre.');

            if ($module !== null && !in_array($module, array_map('intval', array_column(Plan::modules(), 'id')), true)) {
                return $this->invalid('module_id', 'Elige un módulo de tu plan.');
            }
        }

        $user = (int) Session::user();

        return $this->transaction(function () use ($id, $action, $system, $minId, $pass, $name, $text, $module, $user) {
            if ($id === 0) {
                $this->insertCriticalAction([$this->cid, $name, $text, $module]);

                $id = $this->qLastInsertId();
                if (!$id) throw new \Exception('No se pudo obtener el id de la acción creada');
            } elseif (!$system) {
                $this->updateCriticalAction([$name, $text, $module, $id, $this->cid]);
            }

            $active = $action ? $action['active'] : 1;
            $this->saveCriticalRule([$this->cid, $id, $minId, $pass, $active, $user]);

            return ['status' => 200, 'message' => $action ? 'Acción guardada.' : 'Acción crítica creada.', 'id' => (int) $id];
        });
    }

    /*  Apagada, la accion ya no pide segundo visto bueno: la decide solo el
        permiso normal del rol. Se conserva lo que estaba elegido. */
    function toggleCritical() {
        if (!$this->hasRoleLevels()) return $this->noLevels();

        $id     = (int) ($_POST['id'] ?? 0);
        $active = (int) ($_POST['active'] ?? 0) === 1 ? 1 : 0;
        $action = $this->criticalAction($id);

        if (!$action) return ['status' => 404, 'message' => 'Esa acción no está disponible para tu empresa.'];

        $ok = $this->saveCriticalRule([$this->cid, $id, $action['min'], $action['password'], $active, (int) Session::user()]) === true;

        return ['status' => $ok ? 200 : 500, 'message' => $ok ? ($active ? 'Ahora «' . $action['name'] . '» pide visto bueno.' : '«' . $action['name'] . '» ya no pide visto bueno.') : 'No se pudo cambiar el estado.'];
    }

    // Solo las propias: las de Huubie se apagan, no se borran.
    function deleteCritical() {
        if (!$this->hasRoleLevels()) return $this->noLevels();

        $id     = (int) ($_POST['id'] ?? 0);
        $action = $this->criticalAction($id);

        if (!$action || $action['system']) return ['status' => 404, 'message' => 'Esa acción no es de tu empresa.'];

        return $this->transaction(function () use ($id, $action) {
            $this->deleteCriticalRule([$this->cid, $id]);
            $this->deleteCriticalAction([$id, $this->cid]);

            return ['status' => 200, 'message' => 'Acción «' . $action['name'] . '» eliminada.'];
        });
    }

    /*  La contraseña de seguridad de la empresa: la que piden las acciones
        criticas. Para ponerla o cambiarla, el dueño confirma con la suya. */
    function saveSecurityKey() {
        if (!$this->hasRoleLevels()) return $this->noLevels();

        // Sin trim: se compara tal cual se escribe, igual que al entrar.
        $key     = (string) ($_POST['key'] ?? '');
        $again   = (string) ($_POST['key_confirmation'] ?? '');
        $current = (string) ($_POST['current'] ?? '');

        if (mb_strlen($key) < self::KEY_MIN) return $this->invalid('key', 'Usa al menos ' . self::KEY_MIN . ' caracteres.');
        if (mb_strlen($key) > 72)            return $this->invalid('key', 'Usa máximo 72 caracteres.');
        if ($key !== $again)                 return $this->invalid('key_confirmation', 'Las contraseñas no coinciden.');

        $hash = $this->getUserPasswordHash([(int) Session::user()]);

        if ($current === '')                                return $this->invalid('current', 'Escribe tu contraseña para confirmar.');
        if ($hash === '' || !password_verify($current, $hash)) return $this->invalid('current', 'Tu contraseña no es correcta.');

        $ok = $this->storeSecurityKey([$this->cid, password_hash($key, PASSWORD_DEFAULT), (int) Session::user()]) === true;

        return ['status' => $ok ? 200 : 500, 'message' => $ok ? 'Contraseña de seguridad guardada.' : 'No se pudo guardar la contraseña.', 'key' => $ok ? $this->keyState() : null];
    }

    /*  ¿Este rol puede hacer esta accion? La misma cuenta que hara el
        servidor al ejecutarla: no ejecuta nada.
          off      la accion esta apagada: basta el permiso normal del rol
          nolevel  el rol no tiene nivel: no la hace
          denied   su nivel no alcanza el minimo
          nokey    alcanza, pide contraseña y la empresa aun no la pone
          key      alcanza y pide la contraseña de seguridad
          ok       alcanza y no pide contraseña */
    function simulateCritical() {
        if (!$this->hasRoleLevels()) return $this->noLevels();

        $roleId = (int) ($_POST['role_id'] ?? 0);
        $role   = null;

        foreach ($this->companyRoles(false) as $r) {
            if ((int) $r['id'] === $roleId) $role = $r;
        }

        $action = $this->criticalAction((int) ($_POST['action_id'] ?? 0));

        if (!$role)   return $this->invalid('role_id', 'Elige un rol de la lista.');
        if (!$action) return $this->invalid('action_id', 'Elige una acción de la lista.');

        $place  = $this->listRolePlaces([$roleId])[$roleId] ?? null;
        $power  = $place && $place['power'] !== null ? (int) $place['power'] : null;
        $min    = $this->getUsableLevel([$action['min'], $this->cid]);
        $minPow = $min ? (int) $min['power'] : 1;
        $key    = $this->keyState();

        if (!$action['active'])                     $state = 'off';
        elseif ($power === null)                    $state = 'nolevel';
        elseif ($power > $minPow)                   $state = 'denied';
        elseif ($action['password'] && !$key['set']) $state = 'nokey';
        elseif ($action['password'])                $state = 'key';
        else                                        $state = 'ok';

        return ['status' => 200, 'data' => [
            'state'  => $state,
            'role'   => ['id' => $roleId, 'name' => (string) $role['name'], 'power' => $power, 'level' => $place ? (int) $place['level_id'] : 0],
            'action' => ['id' => $action['id'], 'name' => $action['name'], 'active' => $action['active'], 'password' => $action['password'], 'min' => $action['min'], 'min_power' => $minPow, 'min_name' => $min ? (string) $min['name'] : ''],
            'key'    => $key,
        ]];
    }

    // Un rol propio de la empresa (los del sistema no se editan aqui).
    private function ownRole($id) {
        $role = $id > 0 ? $this->qRole([$id]) : null;

        return $role && !$this->lockedRole($role) && (int) $role['company_id'] === $this->cid;
    }

    // Solo de consulta: los del sistema y los de codigo reservado (root, dueno),
    // que resuelven permisos especiales por su code.
    private function lockedRole($role) {
        return (int) $role['is_system'] === 1 || in_array(strtolower((string) ($role['code'] ?? '')), $this->reservedRoleCodes, true);
    }

    /*  Un solo Dueño en la lista: el de Huubie (code owner). El que la empresa
        trae de antes (code dueno) solo sale si alguien lo tiene; si no, se
        vería repetido. $users: cuánta gente de la empresa lo tiene. */
    private function spareOwnerRole($role, $users) {
        return (int) $role['is_system'] !== 1 && strtolower((string) ($role['code'] ?? '')) === 'dueno' && (int) $users === 0;
    }

    // Uno que la empresa puede ver: propio, o del sistema y activo. Nunca root.
    private function visibleRole($id) {
        $role = $this->qRole([$id]);

        if (!$role || $role['code'] === 'root') return null;
        if ((int) $role['is_system'] === 1)     return (int) $role['is_active'] === 1 ? $role : null;

        return (int) $role['company_id'] === $this->cid ? $role : null;
    }

    /*  Las acciones que este dueño puede conceder: las de los modulos que su
        empresa contrato (Plan::modules() ya deja fuera los de plataforma, como
        Developer). Devuelve las filas de qRolePermissions de esos modulos. */
    private function grantable($roleId) {
        $mine = array_map('intval', array_column(Plan::modules(), 'id'));

        return array_values(array_filter($this->qRolePermissions([$roleId]), function ($row) use ($mine) {
            return in_array((int) $row['module_id'], $mine, true);
        }));
    }

    /*  Filas de grantable -> modulo > seccion, en el orden del menu. Cada
        seccion trae sus acciones en dos montones:
          basic    las de BASIC que tenga, en el orden de las columnas
          special  las demas (Ver bitacora, Autorizar descuento...), en el
                   orden de type_permissions
        group: el submodulo (Ventas, Administracion), para separar las
        secciones como en el menu. text: que hace esa accion ahi
        (permissions.description). basic de la respuesta: las columnas, con
        el nombre que tienen en la base. */
    private function permissionTree($rows) {
        $modules = [];
        $names   = self::BASIC;

        foreach ($rows as $r) {
            $mid  = (int) $r['module_id'];
            $sid  = (int) $r['section_id'];
            $code = (string) $r['type_code'];

            if (!isset($modules[$mid])) {
                $modules[$mid] = ['id' => $mid, 'name' => $r['module_name'], 'icon' => $r['module_icon'] ?: 'layout-grid', 'sections' => []];
            }
            if (!isset($modules[$mid]['sections'][$sid])) {
                $modules[$mid]['sections'][$sid] = [
                    'id'      => $sid,
                    'name'    => $r['section_name'],
                    'icon'    => $r['section_icon'] ?: 'square',
                    'group'   => (string) ($r['group_name'] ?? ''),
                    'basic'   => [],
                    'special' => [],
                ];
            }

            $action = [
                'id'      => (int) $r['permission_id'],
                'code'    => $code,
                'name'    => (string) $r['type_name'],
                'text'    => trim((string) ($r['description'] ?? '')),
                'granted' => (int) $r['granted'] === 1 ? 1 : 0,
            ];

            if (isset(self::BASIC[$code])) {
                $names[$code] = $action['name'];
                $modules[$mid]['sections'][$sid]['basic'][$code] = $action;
            } else {
                $modules[$mid]['sections'][$sid]['special'][] = $action;
            }
        }

        foreach ($modules as &$m) {
            foreach ($m['sections'] as &$s) {
                $ordered = [];
                foreach (array_keys(self::BASIC) as $code) {
                    if (isset($s['basic'][$code])) $ordered[] = $s['basic'][$code];
                }
                $s['basic'] = $ordered;
            }
            unset($s);

            $m['sections'] = array_values($m['sections']);
        }
        unset($m);

        $basic = [];
        foreach ($names as $code => $name) $basic[] = ['code' => $code, 'name' => $name];

        return ['modules' => array_values($modules), 'basic' => $basic];
    }

    /*  Deja al rol exactamente con $wanted, pero solo entre lo que se puede
        conceder. «Ver» manda: una accion que llega sin el «Ver» de su seccion
        lo trae consigo (con cualquier accion ya se entra a la seccion, asi que
        sin «Ver» la casilla mentiria). */
    private function syncPermissions($roleId, $wanted) {
        $rows      = $this->grantable($roleId);
        $visible   = [];
        $granted   = [];
        $sectionOf = [];
        $showOf    = [];

        foreach ($rows as $r) {
            $pid = (int) $r['permission_id'];

            $visible[]       = $pid;
            $sectionOf[$pid] = (int) $r['section_id'];

            if ($r['type_code'] === 'show')  $showOf[(int) $r['section_id']] = $pid;
            if ((int) $r['granted'] === 1)   $granted[] = $pid;
        }

        $wanted = array_values(array_unique(array_intersect($wanted, $visible)));

        foreach ($wanted as $pid) {
            $show = $showOf[$sectionOf[$pid]] ?? 0;
            if ($show && !in_array($show, $wanted, true)) $wanted[] = $show;
        }

        foreach (array_diff($granted, $wanted) as $pid) $this->qDeleteRolePermission([$roleId, $pid]);
        foreach (array_diff($wanted, $granted) as $pid) $this->qInsertRolePermission([$roleId, $pid]);
    }

    // ====================================================== Plan y pagos

    function billing() {
        $state = Plan::state();
        $sub   = $state['sub'];
        $c     = $this->getCompany([$this->cid]);

        $price = null;
        if ($sub) {
            $price = $sub['price'] !== null ? $sub['price'] : ($sub['mode'] === 'custom' ? $this->getSubscriptionTotal([$sub['id']]) : null);
        }

        $modules = [];
        foreach (Plan::modules() as $m) $modules[] = ['name' => $m['name'], 'icon' => $m['icon'] ?: 'layout-grid'];

        $coupon = null;
        if ($sub) {
            $coupons = new Coupon();
            $c = $coupons->pending((new Billing(4))->currentSubscriptionId($this->cid));

            if ($c) {
                $coupon = [
                    'code'  => (string) $c['code'],
                    'label' => $coupons->label($c),
                    'off'   => $price !== null ? $coupons->discount($c, (float) $price) : null,
                    // El que puso Huubie (developer) ya esta canjeado: el dueño no lo quita.
                    'fixed' => (int) $c['redeemed'] === 1 ? 1 : 0,
                ];
            }
        }

        $payments = [];
        foreach ($this->listPayments([$this->cid]) as $p) {
            $payments[] = [
                'id'       => (int) $p['id'],
                'day'      => (string) $p['day'],
                'amount'   => (float) $p['amount'],
                'currency' => $p['currency'] ?: 'MXN',
                'status'   => (string) $p['status'],
                'gateway'  => (string) $p['gateway'],
                'invoice'  => preg_match('#^https://#', (string) $p['invoice_url']) ? $p['invoice_url'] : '',
            ];
        }

        return [
            'status' => 200,
            'data'   => [
                'plan' => [
                    'ok'         => $state['ok'] ? 1 : 0,
                    'reason'     => $state['reason'],
                    'name'       => $sub ? (string) $sub['plan'] : '',
                    'status'     => $sub ? (string) $sub['status'] : '',
                    'price'      => $price,
                    'currency'   => $sub ? $sub['currency'] : 'MXN',
                    'cycle'      => $sub ? $sub['cycle'] : '',
                    'next'       => $sub && $sub['next'] ? substr($sub['next'], 0, 10) : '',
                    'trial_end'  => $sub ? $sub['trial_end'] : null,
                    'trial_left' => $sub ? $sub['trial_left'] : null,
                ],
                'modules'    => $modules,
                'limits'     => $this->limits(),
                'payments'   => $payments,
                'can_pay'    => $this->canPay($state) ? 1 : 0,
                'coupon'     => $coupon,
                // La forma de pago se administra en el portal de Stripe: hace
                // falta que la empresa ya sea su cliente (pago al menos una vez).
                'can_portal' => Stripe::ready() && $c && !empty($c['stripe_customer_id']) ? 1 : 0,
            ]
        ];
    }

    private function canPay($state) {
        return !$state['ok'] && $state['sub'] !== null && Stripe::ready();
    }

    // "Pagar ahora": a la pagina de pago de Stripe. Al volver, el inicio la concilia.
    function checkout() {
        if (!$this->canPay(Plan::state())) {
            return ['status' => 403, 'message' => 'El pago en línea no está disponible para tu cuenta. Contáctanos.'];
        }

        $billing = new Billing(4);

        list($url, $error) = $billing->checkout(
            $billing->currentSubscriptionId($this->cid),
            $billing->url . 'app/home/?session_id={CHECKOUT_SESSION_ID}',
            $billing->url . 'app/configuracion/#pagos'
        );

        return $error ? ['status' => 502, 'message' => $error] : ['status' => 200, 'url' => $url];
    }

    /*  CUPON: el dueño escribe un codigo antes de "Pagar ahora". Solo cuando
        hay un cobro por hacer (canPay). Se valida y queda pendiente en su
        suscripcion; el canje se cuenta hasta que el pago se confirma
        (Billing::activate). Un cupon se usa una vez por empresa. */
    function applyCoupon() {
        if (!$this->canPay(Plan::state())) {
            return ['status' => 403, 'message' => 'Puedes usar un cupón cuando tengas un pago pendiente.'];
        }

        $subId   = (new Billing(4))->currentSubscriptionId($this->cid);
        $coupons = new Coupon();
        $current = $coupons->pending($subId);

        if ($current && (int) $current['redeemed'] === 1) {
            return ['status' => 409, 'message' => 'Tu suscripción ya tiene el cupón ' . $current['code'] . '.'];
        }

        $c = $coupons->byCode($_POST['code']);
        $error = $coupons->error($c);
        if ($error) return ['status' => 400, 'message' => $error];

        if ($this->existsCompanyCoupon([(int) $c['id'], $this->cid])) {
            return ['status' => 409, 'message' => 'Tu empresa ya usó ese cupón.'];
        }

        if ($coupons->assign($subId, (int) $c['id']) !== true) {
            return ['status' => 500, 'message' => 'No se pudo aplicar el cupón. Inténtalo de nuevo.'];
        }

        return ['status' => 200, 'message' => 'Cupón aplicado: ' . $coupons->label($c) . ' de descuento en tu próximo pago.'];
    }

    function removeCoupon() {
        $subId   = (new Billing(4))->currentSubscriptionId($this->cid);
        $coupons = new Coupon();
        $current = $coupons->pending($subId);

        if (!$current) return ['status' => 200, 'message' => 'Sin cupón.'];
        if ((int) $current['redeemed'] === 1) {
            return ['status' => 403, 'message' => 'Ese cupón te lo asignó Huubie. Escríbenos si quieres quitarlo.'];
        }

        $ok = $coupons->assign($subId, null);

        return ['status' => $ok === true ? 200 : 500, 'message' => $ok === true ? 'Cupón quitado.' : 'No se pudo quitar el cupón.'];
    }

    /*  "Forma de pago": el portal de cliente de Stripe, donde cambia su
        tarjeta y baja sus facturas. Los datos de la tarjeta nunca pasan por
        Huubie. */
    function portal() {
        $c = $this->getCompany([$this->cid]);

        if (!$c || empty($c['stripe_customer_id'])) {
            return ['status' => 400, 'message' => 'Todavía no tienes una forma de pago registrada. Se guarda con tu primer pago.'];
        }

        list($session, $error) = Stripe::request('POST', 'billing_portal/sessions', [
            'customer'   => $c['stripe_customer_id'],
            'return_url' => Billing::proUrl(4) . 'app/configuracion/#pagos',
        ]);

        return $error ? ['status' => 502, 'message' => $error] : ['status' => 200, 'url' => $session['url']];
    }

    // ====================================================== Cambiar de plan

    /*  Los planes de Huubie entre los que el dueño puede elegir, con lo que
        trae cada uno, y los modulos sueltos para el Personalizado. */
    function plans() {
        $sub = $this->getSubscription([$this->cid]);

        $included = [];
        foreach ($this->listPlanModules() as $row) $included[(int) $row['plan_id']][] = $row['name'];

        $plans = [];
        foreach ($this->listHuubiePlans() as $p) {
            $features = json_decode((string) $p['features'], true);

            $plans[] = [
                'id'           => (int) $p['id'],
                'name'         => (string) $p['name'],
                'description'  => (string) $p['description'],
                'price'        => $p['price'] === null ? null : (float) $p['price'],
                'price_before' => $p['price_before'] === null ? null : (float) $p['price_before'],
                'currency'     => $p['currency'] ?: 'MXN',
                'cycle'        => $p['billing_cycle'] ?: 'monthly',
                'max_users'    => $p['max_users'] === null ? null : (int) $p['max_users'],
                'max_branches' => $p['max_branches'] === null ? null : (int) $p['max_branches'],
                'features'     => is_array($features) ? array_values(array_map('strval', $features)) : [],
                // included: trae sus modulos · custom: se arma por modulos y cuesta
                // lo que sumen · pick: se eligen `pick` modulos · all: todos.
                'mode'         => (string) $p['modules_mode'],
                'pick'         => $p['modules_pick'] === null ? 0 : (int) $p['modules_pick'],
                'modules'      => $included[(int) $p['id']] ?? [],
                'featured'     => (int) $p['featured'],
            ];
        }

        $modules = [];
        foreach ($this->listSellableModules() as $m) {
            $modules[] = ['id' => (int) $m['id'], 'name' => (string) $m['name'], 'icon' => $m['icon'] ?: 'layout-grid', 'text' => (string) $m['description'], 'price' => (float) $m['price']];
        }

        // Lo que ya tiene elegido (Personalizado o plan a elegir), con el precio contratado.
        $mine = [];
        if ($sub) {
            foreach ($this->qSubscriptionModules([$sub['id']]) as $row) $mine[] = ['id' => (int) $row['module_id'], 'price' => (float) $row['price']];
        }

        return [
            'status' => 200,
            'data'   => [
                'plans'   => $plans,
                'modules' => $modules,
                'current' => $sub ? (int) $sub['plan_id'] : 0,
                'mine'    => $mine,
                'next'    => $sub ? (string) $sub['next'] : '',
                // Con cobro automatico el precio nuevo entra en la siguiente factura.
                'auto'    => $sub && !empty($sub['stripe_subscription_id']) ? 1 : 0,
                'limits'  => $this->limits(),
            ]
        ];
    }

    /*  Cambia el plan de la empresa. Lo que incluye el plan nuevo aplica desde
        ya; el precio nuevo se cobra en el SIGUIENTE pago, sin prorrateo: no se
        cobra ni se devuelve nada por los dias que quedan del periodo.

        Si la empresa paga con cobro automatico (suscripcion de Stripe), primero
        se le cambia el precio alla: si Stripe no lo acepta, aqui no cambia
        nada y no hay forma de quedar con un plan y cobrando otro. */
    function changePlan() {
        $planId = (int) ($_POST['plan_id'] ?? 0);
        $sub    = $this->getSubscription([$this->cid]);

        if (!$sub) return ['status' => 404, 'message' => 'Tu empresa todavía no tiene una suscripción. Contáctanos para contratar un plan.'];

        $plan = null;
        foreach ($this->listHuubiePlans() as $p) {
            if ((int) $p['id'] === $planId) $plan = $p;
        }

        if (!$plan) return ['status' => 404, 'message' => 'Ese plan no está disponible.'];

        // Lo que ya usa tiene que caber en el plan nuevo.
        $limits = $this->limits();

        if ($plan['max_branches'] !== null && $limits['branches']['used'] > (int) $plan['max_branches']) {
            return ['status' => 409, 'message' => 'El plan ' . $plan['name'] . ' incluye ' . (int) $plan['max_branches'] . ' ' . ((int) $plan['max_branches'] === 1 ? 'sucursal' : 'sucursales') . ' y tienes ' . $limits['branches']['used'] . ' activas. Desactiva las que sobren en Sucursales y vuelve a intentarlo.'];
        }
        if ($plan['max_users'] !== null && $limits['users']['used'] > (int) $plan['max_users']) {
            return ['status' => 409, 'message' => 'El plan ' . $plan['name'] . ' incluye ' . (int) $plan['max_users'] . ' ' . ((int) $plan['max_users'] === 1 ? 'usuario' : 'usuarios') . ' y tienes ' . $limits['users']['used'] . ' activos. Desactiva a quienes sobren en Usuarios y vuelve a intentarlo.'];
        }

        $picked = $this->pickedModules($plan, $sub);
        if (isset($picked['error'])) return ['status' => 400, 'field' => 'modules', 'message' => $picked['error']];

        $prices = $picked['prices'];
        $amount = $plan['modules_mode'] === 'custom' ? array_sum($prices) : (float) $plan['price'];

        // Lo mismo que ya tiene: nada que hacer.
        $before = [];
        foreach ($this->qSubscriptionModules([$sub['id']]) as $row) $before[] = (int) $row['module_id'];
        $after = array_keys($prices);
        sort($before);
        sort($after);

        if ((int) $sub['plan_id'] === $planId && $before === $after) {
            return ['status' => 200, 'message' => 'Ya tienes ese plan.', 'unchanged' => 1];
        }

        if (!empty($sub['stripe_subscription_id'])) {
            $names = [];
            foreach ($this->listSellableModules() as $m) {
                if (isset($prices[(int) $m['id']])) $names[] = $m['name'];
            }

            $error = (new Billing(4))->changePrice($sub['stripe_subscription_id'], 'Huubie · Plan ' . $plan['name'], $amount, $plan['currency'] ?: 'MXN', $plan['billing_cycle'], implode(', ', $names));

            if ($error) return ['status' => 502, 'message' => 'No pudimos actualizar tu cobro, así que tu plan no cambió. ' . $error];
        }

        return $this->transaction(function () use ($sub, $plan, $planId, $prices, $amount) {
            if ($this->updateSubscriptionPlan([$planId, $sub['id'], $this->cid]) !== true) throw new \Exception('subscriptions');

            $this->qDeleteSubscriptionModules([$sub['id']]);
            foreach ($prices as $moduleId => $price) {
                if (!$this->qInsertSubscriptionModule([$sub['id'], $moduleId, $price])) throw new \Exception('subscription_module');
            }

            $cost = '$' . number_format($amount, 2) . ' ' . ($plan['currency'] ?: 'MXN') . ' más IVA';

            return ['status' => 200, 'message' => 'Listo: ahora tienes el plan ' . $plan['name'] . '. Tu siguiente pago será de ' . $cost . '.'];
        });
    }

    /*  Los modulos del plan nuevo, con lo que se cobra por cada uno
        ([module_id => precio]), o el motivo por el que no se acepta.
          custom  al menos uno; cada uno a su precio de lista, salvo los que ya
                  tenia contratados, que conservan el suyo.
          pick    exactamente los que dice el plan; van en 0 (se cobra el plan).
          otros   el plan ya dice que modulos trae: no se guarda ninguno. */
    private function pickedModules($plan, $sub) {
        $mode = $plan['modules_mode'];

        if ($mode !== 'custom' && $mode !== 'pick') return ['prices' => []];

        $catalog = [];
        foreach ($this->listSellableModules() as $m) $catalog[(int) $m['id']] = (float) $m['price'];

        $wanted = [];
        foreach ((array) json_decode((string) ($_POST['modules'] ?? '[]'), true) as $id) {
            $id = (int) $id;
            if (isset($catalog[$id])) $wanted[$id] = true;
        }
        $wanted = array_keys($wanted);

        if ($mode === 'pick') {
            $pick = (int) $plan['modules_pick'];

            if (count($wanted) !== $pick) return ['error' => 'El plan ' . $plan['name'] . ' incluye ' . $pick . ' ' . ($pick === 1 ? 'módulo' : 'módulos') . ' a elegir: marca exactamente ' . $pick . '.'];

            return ['prices' => array_fill_keys($wanted, 0.0)];
        }

        if (!$wanted) return ['error' => 'El plan ' . $plan['name'] . ' se arma por módulos: elige al menos uno.'];

        // El precio contratado solo se conserva si ya estaba en un Personalizado.
        $kept = [];
        if ((int) $sub['plan_id'] === (int) $plan['id']) {
            foreach ($this->qSubscriptionModules([$sub['id']]) as $row) $kept[(int) $row['module_id']] = (float) $row['price'];
        }

        $prices = [];
        foreach ($wanted as $id) $prices[$id] = $kept[$id] ?? $catalog[$id];

        return ['prices' => $prices];
    }

    // ========================================================= Mi inicio

    /*  Lo que necesita el editor del inicio:
          widgets  todo el catalogo, cada tarjeta con su modulo (null = General)
                   y si su empresa la tiene (on = 1: es General o de un modulo
                   contratado). Las de modulos que no tiene van apagadas: se
                   ven, pero no se pueden poner.
          groups   como agruparlas: General, luego cada modulo contratado en el
                   orden del menu, y al final los que no tiene.
          layout   su inicio de hoy: [{code, zone}] en orden; custom = ya lo
                   habia personalizado.
        Es el inicio de quien esta en sesion en esta empresa (root dentro de
        una empresa acomoda el suyo, no el del dueño). */
    function homeLayout() {
        $layout = new HomeLayout;

        if (!$layout->ready()) {
            return ['status' => 503, 'message' => 'Esta función todavía no está lista en tu servidor. Avísanos para activarla.'];
        }

        $usable = $layout->usable(false);
        $mine   = $layout->forUser(Session::user(), $this->cid, $usable);

        $widgets = [];
        $groups  = ['general' => ['key' => 'general', 'name' => 'General', 'icon' => 'layout-grid', 'on' => 1]];

        foreach (Plan::modules() as $m) {
            $groups[$m['code']] = ['key' => (string) $m['code'], 'name' => (string) $m['name'], 'icon' => $m['icon'] ?: 'layout-grid', 'on' => 1];
        }

        foreach ($layout->catalog() as $w) {
            $key = $w['module'] ? $w['module']['code'] : 'general';

            if (!isset($groups[$key])) {
                $groups[$key] = ['key' => $key, 'name' => $w['module']['name'], 'icon' => $w['module']['icon'], 'on' => 0];
            }

            $widgets[] = [
                'code'  => $w['code'],
                'name'  => $w['name'],
                'text'  => $w['text'],
                'icon'  => $w['icon'],
                'zone'  => $w['zone'],
                'zones' => $w['zones'],
                'group' => $key,
                'on'    => isset($usable[$w['code']]) ? 1 : 0,
            ];
        }

        // Sin tarjetas que mostrar, un grupo no se lista (un modulo sin tarjetas todavia).
        $used   = array_flip(array_column($widgets, 'group'));
        $groups = array_values(array_filter($groups, function ($g) use ($used) { return isset($used[$g['key']]); }));

        return [
            'status' => 200,
            'data'   => [
                'widgets' => $widgets,
                'groups'  => $groups,
                'layout'  => $mine['items'],
                'custom'  => $mine['custom'] ? 1 : 0,
                'max'     => HomeLayout::MAX,
                'viewing' => !empty($_SESSION['is_root']) ? 1 : 0,
            ]
        ];
    }

    // `layout` viaja como JSON [{code, zone}] en el orden en que se ve.
    function saveHomeLayout() {
        $layout = new HomeLayout;
        $items  = json_decode((string) ($_POST['layout'] ?? ''), true);

        if (!is_array($items)) return ['status' => 400, 'message' => 'No recibimos tu inicio. Inténtalo de nuevo.'];

        $error = $layout->save(Session::user(), $this->cid, array_values($items), $layout->usable(false));

        return $error
             ? ['status' => 400, 'message' => $error]
             : ['status' => 200, 'message' => 'Listo: así se verá tu inicio.'];
    }

    function resetHomeLayout() {
        $ok = (new HomeLayout)->reset(Session::user(), $this->cid);

        return $ok
             ? ['status' => 200, 'message' => 'Tu inicio volvió a como venía de fábrica.']
             : ['status' => 500, 'message' => 'No pudimos restablecer tu inicio. Inténtalo de nuevo.'];
    }

    // ============================================================ Comunes

    // Cuanto lleva usado de lo que su plan le deja. max null = sin tope.
    private function limits() {
        $plan = $this->getPlanLimits([$this->cid]);

        return [
            'branches' => ['used' => $this->qCountActiveBranches([$this->cid]), 'max' => $plan['max_branches'] === null ? null : (int) $plan['max_branches']],
            'users'    => ['used' => $this->countActiveUsers([$this->cid]),     'max' => $plan['max_users'] === null ? null : (int) $plan['max_users']],
        ];
    }

    private function invalid($field, $message, $status = 400) {
        return ['status' => $status, 'field' => $field, 'message' => $message];
    }

    // Texto recortado al ancho de su columna; vacio -> null.
    private function text($key, $max) {
        $value = trim(preg_replace('/\s+/', ' ', (string) ($_POST[$key] ?? '')));
        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}

if (!in_array($_POST['opc'], ctrl::OPS, true)) exit(0);

header('Content-Type: application/json; charset=utf-8');

if (Session::user() === null) {
    echo json_encode(['status' => 401, 'message' => 'Tu sesión terminó. Vuelve a iniciar sesión.']);
    exit(0);
}

// Solo el dueño de la empresa (o root viendola como tal: app/empresas le pone is_owner).
// Con la casilla de Impresoras (Permission::printers) se contesta init y nada mas.
$owner = !empty($_SESSION['company_id']) && !empty($_SESSION['is_owner']);

if (!$owner && !($_POST['opc'] === 'init' && Permission::printers())) {
    echo json_encode(['status' => 403, 'message' => 'Solo el dueño puede administrar la empresa.']);
    exit(0);
}

$obj = new ctrl();

if (in_array($_POST['opc'], ctrl::READ_ONLY, true)) session_write_close();

try {
    echo json_encode($obj->{$_POST['opc']}());
} catch (\Throwable $e) {
    echo json_encode(['status' => 500, 'message' => 'No pudimos completar la operación. Inténtalo de nuevo.']);
}
