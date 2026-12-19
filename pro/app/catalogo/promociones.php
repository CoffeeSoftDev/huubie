<?php
require_once __DIR__ . '/../../core/security/_Permission.php';

/*  Promociones: sección propia de POS › Administración (antes era una pestaña
    de Catálogo). Usa el esqueleto, el ctrl y el mdl de Catálogo; su ctrl
    (ctrl/ctrl-promociones.php) valida la sección 'pos-promociones'. */
Permission::page('pos-promociones', '../../');

$title  = 'Promociones';
$script = 'promociones';
$tabs   = [];

require __DIR__ . '/layout/head.php';
require __DIR__ . '/layout/scripts.php';
