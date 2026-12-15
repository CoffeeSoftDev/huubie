<?php
require_once __DIR__ . '/../../core/security/_Permission.php';

// Lealtad › Clientes: las tarjetas que tienen tus clientes (la lista que antes iba abajo de Tarjetas). Sección propia: lealtad-clientes.
Permission::page('lealtad-clientes', '../../');

$title  = 'Clientes';
$script = 'clientes';

// Su lógica vive en la clase Loyalty de tarjetas.js (se carga como librería, sin arrancar Mis tarjetas).
// Tarjeta digital: el QR (qrcode-generator) y copiar / mandar por WhatsApp (ticketCopy y ticketPhone de Pedidos); los iconos del sello en la ficha.
$extra = [
    'assets/plugins/qrcode/qrcode.js',
    'app/order/src/js/components/ticket-share.js',
    'assets/components/cs-icons.js',
    'app/lealtad/src/js/tarjetas.js'
];

require __DIR__ . '/layout/head.php';
require __DIR__ . '/layout/scripts.php';
