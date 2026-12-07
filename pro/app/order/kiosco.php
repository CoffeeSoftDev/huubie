<?php
/*  Kiosco de autocobro (K1): la pantalla que toca el cliente, SIN sesion.

      kiosco.php?k=<token de 16 caracteres>

    Se dibuja a 1080 × 1920 (pantalla vertical) y src/js/kiosco.js la escala
    para que quepa en la ventana. En el kiosco real se abre con
      chrome --kiosk --kiosk-printing "<sitio>/pro/app/order/kiosco.php?k=<token>"
    (--kiosk-printing imprime el ticket sin preguntar).

    El catalogo, el pedido y el ticket los pinta src/js/kiosco.js, que habla con
    ctrl/ctrl-kiosco.php. Token con formato malo, que no existe o de una
    sucursal inactiva: la misma pagina 404, sin decir cual fue. */

require_once __DIR__ . '/mdl/mdl-order.php';
require_once __DIR__ . '/mdl/mdl-kiosco.php';

class PublicKioskPage extends mdl {

    use KioskOrders;

    public function load($token) {
        if (!preg_match('/^[a-f0-9]{16}$/', $token)) return null;

        return $this->qKioskByToken($token) ?: null;
    }
}

// -- Datos --

$token = isset($_GET['k']) ? strtolower(trim((string) $_GET['k'])) : '';
$k     = null;

try {
    $k = (new PublicKioskPage())->load($token);
} catch (Throwable $e) {
    $k = null;
}

if (!$k) http_response_code(404);

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');

$h = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');

$accent = '#7C3AED';
if ($k && preg_match('/^#[0-9A-F]{6}$/i', (string) $k['accent'])) $accent = strtoupper($k['accent']);

// Version de los archivos: cambia cuando cambian (sin cache vieja en el kiosco).
$v = fn ($file) => (int) (@filemtime(__DIR__ . '/' . $file) ?: 1);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, user-scalable=no">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light">
    <title><?= $k ? $h(($k['title'] ?: $k['company']) . ' · Kiosco') : 'Kiosco no válido' ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Fredoka:wght@500;600;700&family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="src/css/kiosco.css?v=<?= $v('src/css/kiosco.css') ?>">
    <style>:root { --brand: <?= $h($accent) ?>; }</style>
</head>
<?php if (!$k): ?>
<body class="kq-gone">
    <main>
        <h1>Este kiosco no es válido</h1>
        <p>Pide en caja. Si eres de la tienda, revisa el enlace del kiosco.</p>
    </main>
</body>
</html>
<?php exit; endif; ?>
<body data-token="<?= $h($token) ?>" data-api="ctrl/ctrl-kiosco.php">
    <div class="kq-stage" id="kqStage">
        <div class="kiosk" id="kRoot">
            <div id="kScreen"></div>
            <div id="kLayer"></div>
            <div id="kToastBox"></div>
        </div>
    </div>

    <!-- Lo unico que sale en la impresora (ver @media print en kiosco.css). -->
    <div id="kqPrint" aria-hidden="true"></div>

    <noscript><p class="kq-noscript">Este kiosco necesita JavaScript.</p></noscript>
    <script src="../../assets/plugins/lucide/lucide.min.js"></script>
    <script src="src/js/kiosco.js?v=<?= $v('src/js/kiosco.js') ?>"></script>
</body>
</html>
