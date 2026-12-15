<?php
/*  Mis beneficios: el cliente escribe el número de su tarjeta y ve lo que le
    da, SIN sesion (propuesta del 14/12/2026: «Buscar con su número»).

      beneficios.php?t=<token del QR de la sucursal>   (loyalty_signup.token)

    El token solo dice de qué empresa es (los números de tarjeta se repiten
    entre empresas). La sucursal pone el tono: «discreto» habla de usted.

    Reglas que no se ven en el codigo de un vistazo:
      - Con solo el número se ve lo que da SU tarjeta (el descuento, los
        sellos o los niveles con lo que da cada uno), nunca su avance: ni su
        nivel, ni sus compras, ni su monedero. El número va impreso en la
        tarjeta y cualquiera lo puede ver; en un hotel discreto, cuántas
        veces viene alguien no se enseña así.
      - Su avance lo ve en su tarjeta digital. Si la tarjeta tiene WhatsApp,
        se le manda el enlace a ESE WhatsApp (se enseñan solo los 2 ultimos
        digitos). Sin WhatsApp: el QR del reverso, el enlace que guardó o el
        personal.
      - «Con mi WhatsApp» (?por=tel): el WhatsApp de un cliente da su tarjeta
        (la activa más reciente) y se ve lo mismo que con el número. Decisión
        del dueño (14/12/2026): quien escriba el teléfono de otro sabe si
        tiene tarjeta y cuál es su número; su avance sigue sin verse.
      - «Enviármela por WhatsApp» solo sale si la tarjeta tiene WhatsApp y la
        empresa tiene WhatsApp conectado.
      - Topes: 20 consultas por hora desde una conexion (encontradas o no) y
        el mismo telefono no recibe otra vez su tarjeta en 10 minutos. Un
        numero que no existe y una tarjeta inactiva (de un lote sin
        entregar) dicen lo mismo: «No encontramos esa tarjeta».
      - Despues de mandar por WhatsApp va un 303 (recargar no manda otra vez).
      - Los errores van a error_log de PHP, como registro.php. */

require_once __DIR__ . '/../order/mdl/mdl-order.php';
require_once __DIR__ . '/../order/mdl/mdl-lealtad.php';
require_once __DIR__ . '/../order/mdl/mdl-lealtad-programa.php';
require_once __DIR__ . '/../order/mdl/mdl-whatsapp-agente.php';
require_once __DIR__ . '/../order/mdl/mdl-whatsapp-recordatorios.php';
require_once __DIR__ . '/../../core/helpers/_WhatsAppMeta.php';
require_once __DIR__ . '/../order/mdl/mdl-lealtad-whatsapp.php';
require_once __DIR__ . '/../order/mdl/mdl-lealtad-niveles.php';

class PublicBenefitsPage extends mdl {

    use LoyaltyCards, WhatsAppInbox, WhatsAppAgentFlow, WhatsAppReminders, LoyaltyWhatsApp, LoyaltyProgram, LoyaltyLevels;

    const PER_IP    = 20;    // consultas por hora desde una conexion
    const AGAIN_MIN = 10;    // minutos en que un telefono no recibe otra vez su tarjeta

    private $link = null;

    // El QR de la sucursal (su empresa, su tono). Null si el token no sirve.
    public function open($token) {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null;

        $this->link = $this->qSignupByToken($token);

        return $this->link;
    }

    // -- Lo que LoyaltyWhatsApp toma de la sesion: aqui sale del enlace --

    protected function companyId() {
        return $this->link ? (int) $this->link['company_id'] : 0;
    }

    protected function branchId() {
        return $this->link ? (int) $this->link['branch_id'] : 0;
    }

    protected function userId() {
        return null;
    }

    protected function scope() {
        return [
            'company_id' => $this->companyId(),
            'company'    => $this->link ? (string) $this->link['company'] : '',
            'branch_id'  => $this->branchId(),
            'branch'     => $this->link ? (string) $this->link['branch'] : ''
        ];
    }

    protected function must($result, $what) {
        if ($result !== true) throw new RuntimeException($what . ': ' . (is_string($result) ? $result : 'sin respuesta de la base'));

        return true;
    }

    // Mandarle su tarjeta no le da permiso de mensajes (ese lo da la casilla del registro).
    protected function loyaltyOptinOnSend() {
        return false;
    }

    // Esta pagina vive en app/lealtad/: dos carpetas arriba esta app/ (el trait cuenta tres, desde un ctrl).
    protected function loyaltyHostUrl($page, $token) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        $host  = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $app   = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'), 2)), '/');

        return ($https ? 'https' : 'http') . '://' . $host . $app . '/lealtad/' . $page . '?t=' . rawurlencode($token);
    }

    // La sucursal discreta habla de usted.
    private function usted() {
        return $this->link && ($this->link['style'] ?? '') === 'discreet';
    }

    // -- Consultar --

    /*  Busca la tarjeta por su número. Devuelve ['error' => texto] o
        ['card' => lo que se puede enseñar con solo el número]. */
    public function lookup($raw, $ip) {
        $number = strtoupper((string) preg_replace('/\s+/u', '', (string) $raw));

        if ($number === '') return ['error' => $this->usted() ? 'Escriba el número de su tarjeta.' : 'Escribe el número de tu tarjeta.'];
        if (!preg_match('/^[A-Z0-9-]{4,40}$/', $number)) return ['error' => 'Ese número no es válido: lleva solo números (y a veces letras o guiones).'];

        if ($this->qLookupAttempts($ip, date('Y-m-d H:i:s', strtotime('-1 hour'))) >= self::PER_IP) {
            return ['error' => 'Recibimos muchas consultas desde esta conexión en la última hora. Intenta más tarde.'];
        }

        $card = $this->qCardByNumber($this->branchId(), $number);

        $this->qLogSignup($this->branchId(), $ip, '', null, $card ? (int) $card['id'] : null, $card ? 'consulta' : 'consulta-no');

        if (!$card) return ['error' => $this->usted() ? 'No encontramos esa tarjeta. Revise el número o pregunte al personal.' : 'No encontramos esa tarjeta. Revisa el número o pregunta al personal.'];

        return ['card' => $this->publicCard($card)];
    }

    /*  Lo que se enseña con solo el número: la tarjeta (número, nombre o
        «Tarjeta de cliente» si es formal) y lo que da su tipo. Del avance,
        nada; del WhatsApp, solo si tiene y sus 2 ultimos digitos. */
    private function publicCard(array $card) {
        $type   = $this->qCardType((int) $card['card_type_id'], $this->branchId());
        $look   = $type ? $this->loyaltyLook($type, 3) : ['face' => 'full'];
        $phone  = $card['owner_id'] !== null ? $this->loyaltyPhone($card['customer_phone']) : '';
        $metric = $type ? (string) $type['level_metric'] : 'sales';
        $goal   = (int) $card['stamp_goal'];
        $levels = $goal > 0 || !$type ? [] : $this->qTypeLevels($this->branchId(), [(int) $type['id']]);
        $pct    = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') . ' %';
        $money  = fn ($n) => '$' . number_format((float) $n, floor((float) $n) == (float) $n ? 0 : 2);
        $gives  = [];

        if ($goal > 0) {
            $gives[] = ['1 sello por cada ' . $money($card['stamp_amount']) . ' que pagas', 'Con ' . $goal . ' sellos: ' . trim((string) $card['reward_name'])];
        } elseif ($levels) {
            foreach ($levels as $l) {
                $min     = (int) $l['min_sales'];
                $gives[] = [trim((string) $l['name']), ($min > 0 ? 'Con ' . $this->levelGoalText($min, $metric) : 'Al darse de alta') . ': ' . ($this->levelPerk($l) ?: 'sin beneficio')];
            }
        } elseif ($type && (float) $type['discount_percent'] > 0) {
            $gives[] = ['Descuento', $pct($type['discount_percent']) . ' de descuento en cada compra'];
        } elseif ($type && (float) $type['points_percent'] > 0) {
            $gives[] = ['Monedero', 'El ' . $pct($type['points_percent']) . ' de lo que pagas regresa a tu monedero'];
        }

        return [
            'number'  => (string) $card['number'],
            'title'   => ($look['face'] ?? 'full') === 'formal' ? 'Tarjeta de cliente' : (string) $card['type'],
            'levels'  => (bool) $levels,
            'climb'   => $levels ? ($this->usted() ? strtr($this->levelMetricPhrase($metric), ['con tus' => 'con sus', 'lo que compras' => 'lo que compra']) : $this->levelMetricPhrase($metric)) : '',
            'gives'   => $gives,
            // «Enviármela por WhatsApp» solo si tiene WhatsApp y la empresa puede mandar.
            'phoneTo' => $phone !== '' && $this->waReady() ? substr($phone, -2) : ''
        ];
    }

    // Si la empresa tiene WhatsApp para mandar tarjetas (sin él no se ofrece «Enviármela por WhatsApp»).
    public function waReady() {
        return (bool) $this->loyaltyWaState()['ready'];
    }

    /*  Buscar por teléfono (lo pidió el dueño): el WhatsApp de un cliente de
        la empresa da su tarjeta (la activa más reciente) y se enseña lo mismo
        que con el número: su número y lo que da, nunca su avance. Devuelve
        ['error' => texto] o ['card' => …], como lookup(). */
    public function lookupByPhone($raw, $ip) {
        $phone = $this->loyaltyPhone($raw);

        if ($phone === '') return ['error' => $this->usted() ? 'Revise su WhatsApp: 10 dígitos.' : 'Revisa tu WhatsApp: 10 dígitos.'];

        if ($this->qLookupAttempts($ip, date('Y-m-d H:i:s', strtotime('-1 hour'))) >= self::PER_IP) {
            return ['error' => 'Recibimos muchas consultas desde esta conexión en la última hora. Intenta más tarde.'];
        }

        $found = $this->qSignupCustomer($this->branchId(), $phone);
        $card  = $found ? $this->qOwnedCard((int) $found['id'], $this->branchId()) : null;

        $this->qLogSignup($this->branchId(), $ip, $phone, $found ? (int) $found['id'] : null, $card ? (int) $card['id'] : null, 'consulta-tel');

        if (!$card) return ['error' => $this->usted() ? 'No encontramos una tarjeta con ese WhatsApp. Pruebe con el número de su tarjeta o pregunte al personal.' : 'No encontramos una tarjeta con ese WhatsApp. Prueba con el número de tu tarjeta o pregunta en caja.'];

        return ['card' => $this->publicCard($card)];
    }

    /*  Mandarle su tarjeta a SU WhatsApp (el de la tarjeta, nunca uno que se
        escriba aquí). Devuelve 'wa' (salio), 'pronto' (ya se le mandó hace
        poco), 'sin' (no tiene WhatsApp o no se pudo) o 'tope'. */
    public function sendToPhone($raw, $ip) {
        $number = strtoupper((string) preg_replace('/\s+/u', '', (string) $raw));

        if (!preg_match('/^[A-Z0-9-]{4,40}$/', $number)) return 'sin';
        if ($this->qLookupAttempts($ip, date('Y-m-d H:i:s', strtotime('-1 hour'))) >= self::PER_IP) return 'tope';

        $card  = $this->qCardByNumber($this->branchId(), $number);
        $phone = $card && $card['owner_id'] !== null ? $this->loyaltyPhone($card['customer_phone']) : '';

        if ($phone === '') return 'sin';
        if ($this->qLookupPhoneRecent($phone, date('Y-m-d H:i:s', strtotime('-' . self::AGAIN_MIN . ' minutes')))) return 'pronto';

        $this->qLogSignup($this->branchId(), $ip, $phone, (int) $card['owner_id'], (int) $card['id'], 'consulta-wa');

        try {
            $sent = $this->loyaltySendCard($card, $phone);

            return in_array($sent['status'] ?? '', ['sent', 'simulated'], true) ? 'wa' : 'sin';
        } catch (Throwable $e) {
            error_log('[ LEALTAD BENEFICIOS ] :: whatsapp :: ' . $e->getMessage());

            return 'sin';
        }
    }
}

// -- Datos --

$token  = isset($_GET['t']) ? strtolower(trim((string) $_GET['t'])) : '';
$post   = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$ip     = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: '-';
$link   = null;
$view   = 'gone';   // gone (404) | form | card | wa | pronto | sin | tope | tel
$error  = '';
$card   = null;
$typed  = '';
$byTel  = ($_GET['por'] ?? '') === 'tel';   // buscar con el WhatsApp en lugar del número de la tarjeta

try {
    $page = new PublicBenefitsPage();
    $link = $page->open($token);

    if ($link) {
        $view = 'form';

        if ($post && trim((string) ($_POST['website'] ?? '')) !== '') {
            $view = 'form';   // campo trampa: a un robot no se le contesta nada
        } elseif ($post && ($_POST['go'] ?? '') === 'wa') {
            $done = $page->sendToPhone($_POST['numero'] ?? '', $ip);

            header('Location: beneficios.php?t=' . rawurlencode($token) . '&r=' . $done, true, 303);
            exit;
        } elseif ($post && ($_POST['go'] ?? '') === 'tel') {
            $byTel = true;
            $typed = mb_substr(trim((string) ($_POST['telefono'] ?? '')), 0, 20, 'UTF-8');
            $out   = $page->lookupByPhone($typed, $ip);

            if (isset($out['card'])) {
                $view = 'card';
                $card = $out['card'];
            } else {
                $error = $out['error'];
            }
        } elseif ($post) {
            $typed = mb_substr(trim((string) ($_POST['numero'] ?? '')), 0, 40, 'UTF-8');
            $out   = $page->lookup($typed, $ip);

            if (isset($out['card'])) {
                $view = 'card';
                $card = $out['card'];
            } else {
                $error = $out['error'];
            }
        } elseif (in_array($_GET['r'] ?? '', ['wa', 'pronto', 'sin', 'tope'], true)) {
            $view = (string) $_GET['r'];
        }
    }
} catch (Throwable $e) {
    error_log('[ LEALTAD BENEFICIOS ] :: ' . $e->getMessage());

    if ($link) {
        $view  = 'form';
        $error = 'No pudimos consultar en este momento. Intenta de nuevo en un momento.';
    } else {
        $view = 'gone';
    }
}

if ($view === 'gone') http_response_code(404);

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');

$h      = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$usted  = $link && ($link['style'] ?? '') === 'discreet';
$store  = '';
$color  = '#334155';

if ($link) {
    $store = trim((string) $link['company']) !== '' ? trim($link['company']) : (trim((string) $link['title']) !== '' ? trim($link['title']) : trim((string) $link['branch']));

    if (preg_match('/^#[0-9A-F]{6}$/i', (string) $link['color'])) $color = strtoupper($link['color']);
}

[$r, $g, $b] = sscanf($color, '#%02x%02x%02x');
$light = (0.299 * $r + 0.587 * $g + 0.114 * $b) > 170;

// Los textos de la página, de tú o de usted.
$t = $usted ? [
    'title' => 'Sus beneficios',
    'lead'  => 'Escriba el número de su tarjeta (el que viene impreso o el de su tarjeta en el celular).',
    'label' => 'Número de su tarjeta',
    'go'    => 'Ver mis beneficios',
    'gives' => 'Lo que le da su tarjeta',
    'climb' => 'Sube de nivel ',
    'see'   => 'Su avance (su nivel, sus compras y su monedero) lo ve en su tarjeta digital.',
    'wa'    => 'Se la enviamos a su WhatsApp que termina en ',
    'waBtn' => 'Enviármela por WhatsApp',
    'noWa'  => 'Ábrala con el QR del reverso de su tarjeta o con el enlace que guardó. Si no lo tiene, solicítela al personal.',
    'other' => 'Consultar otra tarjeta',
    'waH'   => 'Revise su WhatsApp',
    'waP'   => 'Le enviamos el enlace de su tarjeta.',
    'proH'  => 'Ya se la enviamos',
    'proP'  => 'Hace unos minutos le enviamos su tarjeta. Revise su WhatsApp.',
    'sinH'  => 'No pudimos enviarla',
    'sinP'  => 'Solicite su tarjeta al personal con su número.',
    'byNum' => 'Con el número',
    'byTel' => 'Con mi WhatsApp',
    'tLead' => 'Escriba el WhatsApp con el que se registró y vea su tarjeta y lo que le da.',
    'tLbl'  => 'Su WhatsApp',
    'tGo'   => 'Ver mis beneficios'
] : [
    'title' => 'Tus beneficios',
    'lead'  => 'Escribe el número de tu tarjeta (el que viene impreso o el de tu tarjeta en el celular).',
    'label' => 'Número de tu tarjeta',
    'go'    => 'Ver mis beneficios',
    'gives' => 'Lo que te da tu tarjeta',
    'climb' => 'Subes de nivel ',
    'see'   => 'Tu avance (tu nivel, tus compras y tu monedero) lo ves en tu tarjeta digital.',
    'wa'    => 'Te la mandamos a tu WhatsApp que termina en ',
    'waBtn' => 'Mandármela por WhatsApp',
    'noWa'  => 'Ábrela con el QR del reverso de tu tarjeta o con el enlace que guardaste. Si no lo tienes, pídela en caja.',
    'other' => 'Consultar otra tarjeta',
    'waH'   => 'Revisa tu WhatsApp',
    'waP'   => 'Te mandamos el enlace de tu tarjeta.',
    'proH'  => 'Ya te la mandamos',
    'proP'  => 'Hace unos minutos te mandamos tu tarjeta. Revisa tu WhatsApp.',
    'sinH'  => 'No pudimos mandarla',
    'sinP'  => 'Pide tu tarjeta en caja dando tu número.',
    'byNum' => 'Con el número',
    'byTel' => 'Con mi WhatsApp',
    'tLead' => 'Escribe el WhatsApp con el que te registraste y ve tu tarjeta y lo que te da.',
    'tLbl'  => 'Tu WhatsApp',
    'tGo'   => 'Ver mis beneficios'
];

$initial = mb_strtoupper(mb_substr($store !== '' ? $store : '?', 0, 1, 'UTF-8'), 'UTF-8');
$spaced  = fn ($n) => preg_match('/^\d{5,}$/', (string) $n) ? trim(chunk_split((string) $n, 4, ' ')) : (string) $n;
$action  = 'beneficios.php?t=' . rawurlencode($token);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="<?= $h($color) ?>">
    <title><?= $h($view === 'gone' ? 'Consulta no disponible' : $store . ' · ' . $t['title']) ?></title>
    <style>
        :root { --bg: #F3F4F6; --paper: #FFFFFF; --ink: #0F172A; --soft: #5B6577; --faint: #94A3B8; --chip: #EEF1F5; --field: #F6F7F9; --card: <?= $h($color) ?>; --card-ink: <?= $light ? '#0F172A' : '#FFFFFF' ?>; --ok: #047857; --bad: #B91C1C; --radius: 20px; }
        @media (prefers-color-scheme: dark) { :root { --bg: #0B1018; --paper: #151D29; --ink: #E6EAF0; --soft: #9AA6B8; --faint: #64748B; --chip: #1E2836; --field: #1B2431; --ok: #6EE7B7; --bad: #FCA5A5; } }
        *, *::before, *::after { box-sizing: border-box; }
        body { margin: 0; background: var(--bg); color: var(--ink); font: 15px/1.5 "Inter", system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; -webkit-font-smoothing: antialiased; }
        .wrap { width: 100%; max-width: 460px; margin: 0 auto; padding: 18px 16px 8px; display: grid; gap: 14px; }
        .store { display: flex; align-items: center; gap: 12px; padding: 2px 2px 4px; }
        .store i { width: 40px; height: 40px; flex: none; border-radius: 12px; display: grid; place-items: center; background: var(--chip); color: var(--soft); font-style: normal; font-weight: 800; }
        .store b { display: block; font-size: 15px; line-height: 1.2; }
        .store small { display: block; font-size: 13px; color: var(--soft); }
        .box { background: var(--paper); border-radius: var(--radius); padding: 18px; }
        .box h1, .box h2 { margin: 0 0 6px; font-size: 18px; font-weight: 800; line-height: 1.3; }
        .note { margin: 6px 0 0; font-size: 13.5px; color: var(--soft); }
        form { display: grid; gap: 12px; margin-top: 14px; }
        label span { display: block; margin-bottom: 6px; font-size: 13px; font-weight: 700; color: var(--soft); }
        input[type=text], input[type=tel] { width: 100%; height: 52px; padding: 0 14px; border: 0; border-radius: 12px; outline: none; background: var(--field); color: var(--ink); font: 600 20px/1 ui-monospace, "SFMono-Regular", Consolas, monospace; letter-spacing: .12em; -webkit-appearance: none; appearance: none; }
        input:disabled, button.go:disabled { opacity: .5; cursor: not-allowed; }
        /* Con el número o con su WhatsApp: dos botones juntos. */
        .seg { display: grid; grid-template-columns: 1fr 1fr; gap: 4px; margin: 12px 0 0; padding: 4px; border-radius: 14px; background: var(--chip); }
        .seg a { padding: 9px 8px; border-radius: 10px; font-size: 14px; font-weight: 700; text-align: center; text-decoration: none; color: var(--soft); }
        .seg a.is-on { background: var(--paper); color: var(--ink); box-shadow: 0 1px 3px rgba(0, 0, 0, .12); }
        input:focus-visible { box-shadow: 0 0 0 2px var(--card); }
        .is-bad input { box-shadow: 0 0 0 2px var(--bad); }
        .err { margin: 0; font-size: 13px; font-weight: 600; color: var(--bad); }
        button.go { height: 52px; border: 0; border-radius: 14px; background: var(--card); color: var(--card-ink); font: inherit; font-size: 16px; font-weight: 800; cursor: pointer; }
        button.go.is-soft { background: var(--chip); color: var(--ink); }
        .trap { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
        /* La tarjeta encontrada: su número, su nombre y lo que da. */
        .found { display: flex; flex-direction: column; gap: 4px; padding: 16px; border-radius: 16px; background: var(--card); color: var(--card-ink); }
        .found small { font-size: 10px; font-weight: 700; letter-spacing: .16em; text-transform: uppercase; opacity: .8; }
        .found b { font: 600 22px/1.1 ui-monospace, "SFMono-Regular", Consolas, monospace; letter-spacing: .12em; }
        .found span { font-size: 14px; font-weight: 700; }
        .gives { list-style: none; margin: 12px 0 0; padding: 0; display: grid; gap: 8px; }
        .gives li { padding: 10px 12px; border-radius: 12px; background: var(--chip); }
        .gives li b { display: block; font-size: 14px; }
        .gives li span { font-size: 13.5px; color: var(--soft); }
        .climb { margin: 10px 0 0; font-size: 13px; color: var(--soft); }
        .other { display: block; margin-top: 12px; font-size: 14px; font-weight: 700; color: var(--ink); text-align: center; }
        .done { min-height: 50vh; display: grid; place-items: center; }
        .done-card { width: 100%; text-align: center; background: var(--paper); border-radius: 22px; padding: 30px 24px; }
        .done-card h1 { margin: 0; font-size: 21px; font-weight: 800; }
        .done-card p { margin: 8px auto 0; max-width: 34ch; color: var(--soft); }
        footer.by { text-align: center; padding: 8px 16px 28px; font-size: 12px; color: var(--faint); }
    </style>
</head>
<body>
<?php if ($view === 'gone'): ?>
    <main class="wrap">
        <section class="done"><div class="done-card"><h1>Esta consulta no está disponible</h1><p>Puede que la tienda haya cambiado su enlace. Pregunta al personal.</p></div></section>
    </main>
</body>
</html>
<?php exit; endif; ?>
    <main class="wrap">
        <header class="store">
            <i aria-hidden="true"><?= $h($initial) ?></i>
            <div><b><?= $h($store) ?></b><small><?= $h($t['title']) ?></small></div>
        </header>
<?php if (in_array($view, ['wa', 'pronto', 'sin', 'tope'], true)): ?>
        <section class="done">
            <div class="done-card">
<?php if ($view === 'wa'): ?>
                <h1><?= $h($t['waH']) ?></h1><p><?= $h($t['waP']) ?></p>
<?php elseif ($view === 'pronto'): ?>
                <h1><?= $h($t['proH']) ?></h1><p><?= $h($t['proP']) ?></p>
<?php elseif ($view === 'tope'): ?>
                <h1>Demasiadas consultas</h1><p>Intenta de nuevo en una hora.</p>
<?php else: ?>
                <h1><?= $h($t['sinH']) ?></h1><p><?= $h($t['sinP']) ?></p>
<?php endif; ?>
                <a class="other" href="<?= $h($action) ?>"><?= $h($t['other']) ?></a>
            </div>
        </section>
<?php elseif ($view === 'card'): ?>
        <section class="box">
            <div class="found">
                <small>Tarjeta</small>
                <b><?= $h($spaced($card['number'])) ?></b>
                <span><?= $h($card['title']) ?></span>
            </div>

            <h2 style="margin-top:16px"><?= $h($t['gives']) ?></h2>
<?php if ($card['gives']): ?>
            <ul class="gives">
<?php foreach ($card['gives'] as [$name, $text]): ?>
                <li><b><?= $h($name) ?></b><span><?= $h($text) ?></span></li>
<?php endforeach; ?>
            </ul>
<?php else: ?>
            <p class="note">Pregunta al personal por los beneficios de esta tarjeta.</p>
<?php endif; ?>
<?php if ($card['climb'] !== ''): ?>
            <p class="climb"><?= $h($t['climb'] . $card['climb']) ?>.</p>
<?php endif; ?>
        </section>

        <section class="box">
            <h2>¿Y mi avance?</h2>
            <p class="note"><?= $h($t['see']) ?></p>
<?php if ($card['phoneTo'] !== ''): ?>
            <form method="post" action="<?= $h($action) ?>">
                <input type="hidden" name="go" value="wa">
                <input type="hidden" name="numero" value="<?= $h($card['number']) ?>">
                <p class="note"><?= $h($t['wa']) ?>••<?= $h($card['phoneTo']) ?>.</p>
                <button type="submit" class="go"><?= $h($t['waBtn']) ?></button>
            </form>
<?php else: ?>
            <p class="note"><?= $h($t['noWa']) ?></p>
<?php endif; ?>
            <a class="other" href="<?= $h($action) ?>"><?= $h($t['other']) ?></a>
        </section>
<?php else: ?>
        <section class="box">
            <h1><?= $h($t['title']) ?></h1>
            <!-- Cómo busca: con el número de la tarjeta o con su WhatsApp (son enlaces: sirven sin JavaScript). -->
            <nav class="seg" aria-label="Cómo buscar">
                <a href="<?= $h($action) ?>"<?= $byTel ? '' : ' class="is-on" aria-current="true"' ?>><?= $h($t['byNum']) ?></a>
                <a href="<?= $h($action . '&por=tel') ?>"<?= $byTel ? ' class="is-on" aria-current="true"' : '' ?>><?= $h($t['byTel']) ?></a>
            </nav>
<?php if ($byTel): ?>
            <p class="note"><?= $h($t['tLead']) ?></p>

            <form method="post" action="<?= $h($action . '&por=tel') ?>" novalidate autocomplete="on" id="lookup">
                <input type="hidden" name="go" value="tel">
                <label class="<?= $error !== '' ? 'is-bad' : '' ?>">
                    <span><?= $h($t['tLbl']) ?></span>
                    <input type="tel" name="telefono" value="<?= $h($typed) ?>" inputmode="numeric" maxlength="20" placeholder="10 dígitos" autocomplete="tel-national" autofocus<?= $error !== '' ? ' aria-invalid="true" aria-describedby="err"' : '' ?>>
                </label>
<?php if ($error !== ''): ?>
                <p class="err" id="err" role="alert"><?= $h($error) ?></p>
<?php endif; ?>
                <div class="trap" aria-hidden="true"><label>No llenar <input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label></div>
                <button type="submit" class="go"><?= $h($t['tGo']) ?></button>
            </form>
<?php else: ?>
            <p class="note"><?= $h($t['lead']) ?></p>

            <form method="post" action="<?= $h($action) ?>" novalidate autocomplete="off" id="lookup">
                <label class="<?= $error !== '' ? 'is-bad' : '' ?>">
                    <span><?= $h($t['label']) ?></span>
                    <input type="text" name="numero" value="<?= $h($typed) ?>" inputmode="numeric" maxlength="40" placeholder="0000 0000" spellcheck="false" autofocus<?= $error !== '' ? ' aria-invalid="true" aria-describedby="err"' : '' ?>>
                </label>
<?php if ($error !== ''): ?>
                <p class="err" id="err" role="alert"><?= $h($error) ?></p>
<?php endif; ?>
                <div class="trap" aria-hidden="true"><label>No llenar <input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label></div>
                <button type="submit" class="go"><?= $h($t['go']) ?></button>
            </form>
<?php endif; ?>
        </section>
<?php endif; ?>
    </main>

    <footer class="by">Tarjeta digital con Huubie</footer>

    <script>
        /* Un solo envío por formulario: el botón se apaga al mandar. */
        Array.prototype.forEach.call(document.querySelectorAll('form'), function (form) {
            form.addEventListener('submit', function () {
                var button = form.querySelector('button.go');
                if (button) { button.disabled = true; button.textContent = 'Un momento…'; }
            });
        });
    </script>
</body>
</html>
