<?php
require_once __DIR__ . '/../../core/security/_Permission.php';

// Lealtad › Tipos de tarjeta: los moldes con que nace una tarjeta en «Nueva tarjeta» de Mis tarjetas. Sección propia: lealtad-tipos.
Permission::page('lealtad-tipos', '../../');

$title  = 'Tipos de tarjeta';
$script = 'tipos';

// Su lógica vive en la clase Loyalty de tarjetas.js (se carga como librería, sin arrancar Mis tarjetas): de ahí sale el dibujo de la tarjeta.
$extra = [
    'app/lealtad/src/js/tarjetas.js'
];

require __DIR__ . '/layout/head.php';
require __DIR__ . '/layout/scripts.php';
