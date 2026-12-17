<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/../mdl/mdl-logo.php';
require_once __DIR__ . '/../../../core/security/_Permission.php';
require_once __DIR__ . '/../../../core/helpers/_CoffeeSoft.php';

/*  DEVELOPER › ACCESOS › LOGO: el logo de Huubie en la barra de la aplicación
    y en el login (y recuperar contraseña: core/helpers/_Brand.php).
    Una sola configuración para todas las empresas:
      - mostrar u ocultar el logo (oculto, la barra deja solo el nombre de la empresa),
      - cargar otro logo (barra clara y, si se quiere, uno para la barra oscura),
      - la miniatura de la pestaña del navegador (favicon),
      - en qué apartados sale: en todos o solo en los elegidos (y el Inicio).

    Los archivos viven en pro/uploads/brand/ y el nombre lo pone el servidor.
    El tipo se lee del contenido, no de la extensión que mande el navegador.
    Va con los mismos permisos que la página Accesos. */
class ctrl extends mdl {

    const LOGO_MAX   = 2097152;   // 2 MB
    const LOGO_TYPES = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'];

    const ICON_MAX   = 524288;    // 512 KB
    const ICON_TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_ICO => 'ico', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];

    // Qué archivo es cada uno: columna de app_logo, campo del formulario y prefijo del nombre.
    const FILES = [
        'light'   => ['column' => 'logo_light', 'prefix' => 'logo-claro'],
        'dark'    => ['column' => 'logo_dark',  'prefix' => 'logo-oscuro'],
        'favicon' => ['column' => 'favicon',    'prefix' => 'favicon']
    ];

    function lsLogo() {
        if (!$this->qLogoReady()) {
            return ['status' => 503, 'ready' => 0, 'message' => 'Falta correr la migración 2026-12-17_logo-huubie.sql.'];
        }

        $sections = [];
        foreach ($this->qLogoSections() as $s) {
            $sections[] = ['id' => (int) $s['id'], 'name' => (string) $s['name'], 'module' => (string) $s['module'], 'route' => (string) $s['route']];
        }

        return ['status' => 200, 'logo' => $this->logoRow(), 'sections' => $sections];
    }

    // Mostrar u ocultar, y en qué apartados.
    function saveLogoSettings() {
        if (!$this->qLogoReady()) return $this->missing();

        $show  = $this->flag('show_logo');
        $only  = $this->flag('only_sections');
        $home  = $this->flag('on_home');
        $login = $this->flag('on_login');

        $valid = array_map('intval', array_column($this->qLogoSections(), 'id'));
        $ids   = array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($_POST['sections'] ?? ''))))));
        $ids   = array_values(array_intersect($ids, $valid));

        if ($show === 1 && $only === 1 && !$ids && $home !== 1 && $login !== 1) {
            return ['status' => 422, 'message' => 'Elige al menos un apartado, o cambia a «En todos los apartados».'];
        }

        // En todos los apartados, el Inicio y el login también.
        if ($this->qSaveLogoSettings([$show, $only, $only === 1 ? $home : 1, $only === 1 ? $login : 1]) !== true) return $this->fail();
        if ($this->qClearLogoSections() !== true) return $this->fail();

        foreach ($only === 1 ? $ids : [] as $sid) {
            if ($this->qAddLogoSection([$sid]) !== true) return $this->fail();
        }

        $count = count($ids) + ($home === 1 ? 1 : 0) + ($login === 1 ? 1 : 0);
        $text  = $show !== 1
            ? 'El logo de Huubie quedó oculto en la barra.'
            : ($only === 1 ? 'El logo de Huubie sale en ' . $count . ($count === 1 ? ' apartado.' : ' apartados.') : 'El logo de Huubie sale en toda la aplicación.');

        return ['status' => 200, 'message' => $text, 'logo' => $this->logoRow()];
    }

    // kind: light | dark | favicon.
    function uploadLogoFile() {
        if (!$this->qLogoReady()) return $this->missing();

        $kind = (string) ($_POST['kind'] ?? '');
        if (!isset(self::FILES[$kind])) return ['status' => 422, 'message' => 'Ese archivo no existe.'];

        $icon = $kind === 'favicon';
        $file = $icon
            ? $this->image(self::ICON_MAX, self::ICON_TYPES, 'Sube una imagen PNG, ICO, JPG o WebP de hasta 512 KB (cuadrada se ve mejor).')
            : $this->image(self::LOGO_MAX, self::LOGO_TYPES, 'Sube una imagen JPG, PNG o WebP de hasta 2 MB.');

        if (isset($file['status'])) return $file;

        $spec = self::FILES[$kind];
        $old  = $this->qLogo()[$spec['column']];
        $name = $spec['prefix'] . '-' . time() . '.' . $file['ext'];

        if (!move_uploaded_file($file['tmp'], $this->dir() . $name)) return $this->fail('No se pudo guardar la imagen.');

        if ($this->qSaveLogoFile($spec['column'], [$name]) !== true) {
            @unlink($this->dir() . $name);
            return $this->fail();
        }

        $this->drop($old, $name);

        return ['status' => 200, 'message' => $icon ? 'La miniatura quedó actualizada.' : 'El logo quedó actualizado.', 'logo' => $this->logoRow()];
    }

    // Quitar el archivo cargado: vuelve el de siempre de Huubie.
    function removeLogoFile() {
        if (!$this->qLogoReady()) return $this->missing();

        $kind = (string) ($_POST['kind'] ?? '');
        if (!isset(self::FILES[$kind])) return ['status' => 422, 'message' => 'Ese archivo no existe.'];

        $spec = self::FILES[$kind];
        $old  = $this->qLogo()[$spec['column']];

        if ($this->qSaveLogoFile($spec['column'], [null]) !== true) return $this->fail();

        $this->drop($old, '');

        return ['status' => 200, 'message' => $kind === 'favicon' ? 'La pestaña vuelve a la miniatura de Huubie.' : 'Vuelve el logo de siempre de Huubie.', 'logo' => $this->logoRow()];
    }

    // -- Auxiliares --

    // Lo configurado, con las URL de los archivos cargados ('' = el de siempre).
    private function logoRow() {
        $l = $this->qLogo();

        return [
            'show_logo'     => (int) $l['show_logo'],
            'only_sections' => (int) $l['only_sections'],
            'on_home'       => (int) $l['on_home'],
            'on_login'      => (int) $l['on_login'],
            'sections'      => $this->qLogoSectionIds(),
            'light'         => brandFileUrl($l['logo_light'], 4),
            'dark'          => brandFileUrl($l['logo_dark'], 4),
            'favicon'       => brandFileUrl($l['favicon'], 4)
        ];
    }

    private function flag($key) {
        return (int) ($_POST[$key] ?? 0) === 1 ? 1 : 0;
    }

    // El archivo subido ya revisado: ['tmp', 'ext'] o el error para la pantalla.
    private function image($max, $types, $hint) {
        $file = $_FILES['file'] ?? null;

        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return ['status' => 400, 'message' => 'No recibimos la imagen. Inténtalo de nuevo.'];
        }
        if ($file['size'] > $max) return ['status' => 400, 'message' => $hint];

        $info = @getimagesize($file['tmp_name']);
        if (!$info || !isset($types[$info[2]])) return ['status' => 400, 'message' => $hint];

        $dir = $this->dir();
        if (!is_dir($dir) && !mkdir($dir, 0755, true)) return $this->fail('No se pudo preparar la carpeta de logos.');

        return ['tmp' => $file['tmp_name'], 'ext' => $types[$info[2]]];
    }

    private function dir() {
        return __DIR__ . '/../../../uploads/brand/';
    }

    // Borra el archivo anterior si ya no se usa.
    private function drop($old, $keep) {
        $old = basename(trim((string) $old));
        if ($old === '' || $old === $keep) return;

        $file = $this->dir() . $old;
        if (is_file($file)) @unlink($file);
    }

    private function missing() {
        return ['status' => 503, 'message' => 'Falta correr la migración 2026-12-17_logo-huubie.sql.'];
    }

    private function fail($message = 'No se pudo guardar. Inténtalo de nuevo.') {
        return ['status' => 500, 'message' => $message];
    }
}

Permission::dispatch(new ctrl(), 'accesos');
