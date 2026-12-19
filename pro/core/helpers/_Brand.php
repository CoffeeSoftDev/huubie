<?php
require_once __DIR__ . '/../database/_CRUD.php';

/*  El logo de Huubie en las pantallas de acceso: login (index.php),
    recuperar contraseña y la despedida al cerrar sesión (logout.php). Lo configura Developer › Accesos › Logo (app_logo,
    migración 2026-12-17_logo-huubie); la barra de la aplicación lo lee aparte
    (auth/ctrl/ctrl-nav.php › brand).

    Brand::login() -> ['show' => bool, 'light' => '', 'dark' => '', 'favicon' => '']
      show     el logo se ve: «Mostrar» encendido y, con «Solo en estos
               apartados», marcado «Inicio de sesión» (on_login).
      light    el logo cargado para el tema claro; dark, para el oscuro.
      favicon  la miniatura cargada de la pestaña.
    '' = el de siempre de Huubie (la página pone el suyo). Sin la migración o
    sin configurar, todo como siempre. Las rutas son relativas a pro/. */
class Brand extends CRUD {

    static function login() {
        $plain = ['show' => true, 'light' => '', 'dark' => '', 'favicon' => ''];

        try {
            $db    = new self();
            $ready = $db->_Read("SHOW TABLES LIKE 'app_logo'");

            if (empty($ready)) return $plain;

            $rows = $db->_Read("
                SELECT show_logo, only_sections, on_login,
                       IFNULL(logo_light, '') AS logo_light, IFNULL(logo_dark, '') AS logo_dark, IFNULL(favicon, '') AS favicon
                FROM app_logo
                WHERE id = 1
                LIMIT 1
            ");

            if (empty($rows)) return $plain;

            $r = $rows[0];

            return [
                'show'    => (int) $r['show_logo'] === 1 && ((int) $r['only_sections'] !== 1 || (int) $r['on_login'] === 1),
                'light'   => self::file($r['logo_light']),
                'dark'    => self::file($r['logo_dark']),
                'favicon' => self::file($r['favicon'])
            ];
        } catch (Throwable $e) {
            return $plain;
        }
    }

    // El archivo dentro de uploads/brand/, relativo a pro/. '' = sin archivo.
    private static function file($name) {
        $name = basename(trim((string) $name));

        return $name === '' ? '' : 'uploads/brand/' . rawurlencode($name);
    }
}
