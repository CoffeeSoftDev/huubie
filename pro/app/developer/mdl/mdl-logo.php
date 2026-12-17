<?php
require_once __DIR__ . '/../../../core/database/_CRUD.php';

/*  Developer › Accesos › Logo: el logo de Huubie en la barra de la aplicación.

    app_logo          un solo renglón (id = 1) para toda la aplicación: si el
                      logo se ve, los logos cargados (barra clara y oscura), la
                      miniatura de la pestaña y si sale en todos los apartados
                      o solo en algunos (y en el Inicio: on_home; en el login
                      y recuperar contraseña: on_login, core/helpers/_Brand.php).
    app_logo_section  los apartados (sections) cuando only_sections = 1.

    La barra lo lee en auth/mdl/mdl-nav.php (qNavLogo). */
class mdl extends CRUD {
    public $bd;

    const ROW = 1;

    public function __construct() {
        // Sin prefijo: la base del .env (DB_NAME).
        $this->bd = '';
    }

    // La migración 2026-12-17_logo-huubie ya corrió.
    function qLogoReady() {
        $r = $this->_Read("SHOW TABLES LIKE 'app_logo'");
        return is_array($r) && !empty($r);
    }

    // La configuración; sin renglón, la de siempre (logo visible en todos lados).
    function qLogo() {
        $r = $this->_Read("
            SELECT show_logo, IFNULL(logo_light, '') AS logo_light, IFNULL(logo_dark, '') AS logo_dark,
                   IFNULL(favicon, '') AS favicon, only_sections, on_home, on_login
            FROM {$this->bd}app_logo
            WHERE id = ?
            LIMIT 1
        ", [self::ROW]);

        return $r ? $r[0] : ['show_logo' => 1, 'logo_light' => '', 'logo_dark' => '', 'favicon' => '', 'only_sections' => 0, 'on_home' => 1, 'on_login' => 1];
    }

    // Los apartados que se pueden elegir: los activos con ruta, de cualquier módulo.
    function qLogoSections() {
        return $this->_Read("
            SELECT s.id, s.name, s.route, IFNULL(m.name, '') AS module
            FROM {$this->bd}sections s
            LEFT JOIN {$this->bd}submodules sm ON sm.id = s.submodule_id
            LEFT JOIN {$this->bd}modules m     ON m.id = COALESCE(s.module_id, sm.module_id)
            WHERE IFNULL(s.is_active, 1) = 1
                AND TRIM(IFNULL(s.route, '')) <> ''
            ORDER BY m.orden, m.id, s.orden, s.id
        ");
    }

    function qLogoSectionIds() {
        return array_map('intval', array_column($this->_Read("SELECT section_id FROM {$this->bd}app_logo_section"), 'section_id'));
    }

    // [show_logo, only_sections, on_home, on_login]
    function qSaveLogoSettings($array) {
        return $this->_CUD("
            INSERT INTO {$this->bd}app_logo (id, show_logo, only_sections, on_home, on_login, updated_at)
            VALUES (" . self::ROW . ", ?, ?, ?, ?, NOW())
            ON DUPLICATE KEY UPDATE show_logo = VALUES(show_logo), only_sections = VALUES(only_sections),
                on_home = VALUES(on_home), on_login = VALUES(on_login), updated_at = NOW()
        ", $array);
    }

    /*  Un archivo: $column = logo_light | logo_dark | favicon (lo elige el ctrl,
        nunca el navegador). [archivo o NULL] */
    function qSaveLogoFile($column, $array) {
        return $this->_CUD("
            INSERT INTO {$this->bd}app_logo (id, {$column}, updated_at)
            VALUES (" . self::ROW . ", ?, NOW())
            ON DUPLICATE KEY UPDATE {$column} = VALUES({$column}), updated_at = NOW()
        ", $array);
    }

    function qClearLogoSections() {
        return $this->_CUD("DELETE FROM {$this->bd}app_logo_section WHERE section_id > ?", [0]);
    }

    function qAddLogoSection($array) {
        return $this->_CUD("INSERT IGNORE INTO {$this->bd}app_logo_section (section_id) VALUES (?)", $array);
    }
}
