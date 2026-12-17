<?php
require_once __DIR__ . '/../../core/security/_Session.php';
require_once __DIR__ . '/../../core/security/_Permission.php';

if (Session::user() === null) {
    header('Location: ../../index.php');
    exit;
}

// La configuracion de la empresa es cosa de su dueño (o de root viendola como tal).
// Quien tiene la casilla «Configurar impresoras de la PC» (Supervisor) entra solo
// a la pestaña Impresoras: la pagina se la enseña sola y el ctrl solo le contesta init.
$owner = !empty($_SESSION['company_id']) && !empty($_SESSION['is_owner']);

if (!$owner && !Permission::printers()) {
    header('Location: ../../' . $_SESSION['home']);
    exit;
}

$root    = '../../';
$here    = __DIR__;
$title   = 'Configuración';
$active  = 'configuracion';
// huubie-impresion.js: el cliente de Huubie Impresión (pestaña Impresoras).
$scripts = ['../../assets/js/huubie-impresion.js', 'src/js/configuracion.js'];

// Todo aqui es de la empresa entera: la barra no ofrece cambiar de sucursal.
$noBranch = true;

require __DIR__ . '/../../layout/head.php';
require __DIR__ . '/../../layout/scripts.php';
