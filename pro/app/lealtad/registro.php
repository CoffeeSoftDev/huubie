<?php
/*  Registro solo: la pagina del QR del mostrador, SIN sesion
    (plan: lealtad/docs/plan-crecimiento.html, etapa L1).

      registro.php?t=<token de 32 caracteres>   (loyalty_signup.token, uno por sucursal)

    Lo que pide lo elige cada sucursal (loyalty_signup, en Lealtad › Programa ›
    Configurar; 2026-12-13_registro-discreto.sql): nombre y WhatsApp (10
    digitos) no / opcional / obligatorio y el cumpleaños no / opcional. De
    fabrica: nombre y WhatsApp obligatorios y cumpleaños si quiere. Estilo
    «discreto» (un hotel): de usted, sobrio, y sin datos el cliente queda
    como «Cliente 4821 7730». Recibe la tarjeta de la sucursal o, sin ella,
    la «de bienvenida» de la empresa, con un numero de 8 digitos al azar.
    Sin WhatsApp siempre es cliente nuevo y ve su tarjeta en pantalla.

    Reglas que no se ven en el codigo de un vistazo:
      - WhatsApp nuevo en la empresa: se crea el cliente y su tarjeta, y la
        pagina lo lleva a su tarjeta digital (tarjeta.php). Tambien le llega
        por WhatsApp si la empresa tiene numero.
      - WhatsApp que ya era cliente: la pagina NO ensena nada. Se le manda su
        tarjeta (la que ya tiene, o una nueva de bienvenida si no tiene) a su
        WhatsApp. Su nombre guardado no se pisa; el cumpleaños solo se pone si
        no se sabia.
      - La casilla es el permiso para mensajes que no son respuesta (te
        extrañamos, cumpleaños): sin ella su tarjeta le llega igual, pero
        whatsapp_optin_at se queda vacio.
      - Topes: 5 registros por hora desde una conexion (solo cuentan los que
        dieron o reenviaron tarjeta) y el mismo telefono no recibe otra vez su
        tarjeta en 10 minutos. Un campo trampa (website) que solo llenan los
        robots: se le contesta como si hubiera salido y no se hace nada.
      - Despues del POST va un 303 (recargar no registra dos veces).
      - Token con formato malo o que no existe, o sucursal inactiva: 404 sin
        decir cual. Registro apagado o tipo de bienvenida inactivo: «pide tu
        tarjeta en caja».
      - Los errores van a error_log de PHP: writeToLog dejaria un archivo
        dentro de la carpeta publica. */

require_once __DIR__ . '/../order/mdl/mdl-order.php';
require_once __DIR__ . '/../order/mdl/mdl-lealtad.php';
require_once __DIR__ . '/../order/mdl/mdl-lealtad-programa.php';
require_once __DIR__ . '/../order/mdl/mdl-whatsapp-agente.php';
require_once __DIR__ . '/../order/mdl/mdl-whatsapp-recordatorios.php';
require_once __DIR__ . '/../../core/helpers/_WhatsAppMeta.php';
require_once __DIR__ . '/../order/mdl/mdl-lealtad-whatsapp.php';
require_once __DIR__ . '/../order/mdl/mdl-lealtad-niveles.php';

class PublicSignupPage extends mdl {

    use LoyaltyCards, WhatsAppInbox, WhatsAppAgentFlow, WhatsAppReminders, LoyaltyWhatsApp, LoyaltyProgram, LoyaltyLevels;

    const PER_IP    = 5;     // registros por hora desde una conexion
    const AGAIN_MIN = 10;    // minutos en que un telefono no recibe otra vez su tarjeta
    const MAX_NAME  = 150;

    private $link = null;

    // -- Enlace --

    // El enlace de registro con su sucursal activa. Null si el token no sirve.
    public function open($token) {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) return null;

        $this->link = $this->qSignupByToken($token);

        // Cómo se ve la tarjeta de bienvenida: el diseño de su tipo. 3 = de lealtad/ a pro/.
        if ($this->link) $this->link['look'] = $this->loyaltyLook($this->link, 3);

        return $this->link;
    }

    // Hoy da tarjetas: registro encendido y tipo de bienvenida activo.
    public function live() {
        return $this->link && (int) $this->link['signup_enabled'] === 1 && (int) $this->link['type_active'] === 1;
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

    // Aqui el permiso lo da la casilla, no el envio.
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

    // -- Registro --

    /*  El POST del formulario. Devuelve ['errors' => [campo => texto]] o
        ['go' => 'wa' | 'caja' | <enlace de la tarjeta nueva>]. */
    public function register(array $in, $ip) {
        $branchId = $this->branchId();

        // Campo trampa: al robot se le contesta como si hubiera salido.
        if (trim((string) ($in['website'] ?? '')) !== '') {
            $this->qLogSignup($branchId, $ip, '', null, null, 'mal');

            return ['go' => 'wa'];
        }

        // Lo que pide esta sucursal (loyalty_signup): nombre y teléfono 0 no / 1 opcional / 2 obligatorio; cumpleaños 0 / 1. Lo que no pide no se lee.
        $ask      = self::asks($this->link);
        $you      = $this->link['style'] === 'discreet' ? 'su' : 'tu';
        $name     = $ask['name'] ? trim((string) preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? ''))) : '';
        $rawPhone = $ask['phone'] ? trim((string) ($in['phone'] ?? '')) : '';
        $phone    = $rawPhone !== '' ? $this->loyaltyPhone($rawPhone) : '';
        $day      = $ask['birthday'] ? (int) ($in['day'] ?? 0) : 0;
        $month    = $ask['birthday'] ? (int) ($in['month'] ?? 0) : 0;
        $agree    = $phone !== '' && (string) ($in['agree'] ?? '') === '1';
        $errors   = [];

        if ($ask['name'] === 2 || $name !== '') {
            if (mb_strlen($name, 'UTF-8') < 2 || !preg_match('/\p{L}/u', $name)) $errors['name'] = $ask['name'] === 2 ? ($you === 'su' ? 'Escriba su nombre.' : 'Escribe tu nombre.') : 'Revisa el nombre: al menos 2 letras, o déjalo vacío.';
            elseif (mb_strlen($name, 'UTF-8') > self::MAX_NAME)                  $errors['name'] = 'El nombre es muy largo: usa hasta ' . self::MAX_NAME . ' letras.';
        }

        if ($ask['phone'] === 2 && $phone === '')     $errors['phone'] = $rawPhone === '' ? ($you === 'su' ? 'Escriba su WhatsApp: 10 dígitos.' : 'Escribe tu WhatsApp: 10 dígitos.') : 'Revisa el WhatsApp: 10 dígitos.';
        elseif ($rawPhone !== '' && $phone === '')    $errors['phone'] = 'Revisa el WhatsApp: 10 dígitos, o déjalo vacío.';

        if (($day || $month) && !($day && $month && checkdate($month, $day, 2000))) $errors['birthday'] = 'Esa fecha no existe: revisa el día y el mes.';

        if ($errors) return ['errors' => $errors];

        // «mariana lópez» o «MARIANA LÓPEZ» → «Mariana López». Si ya trae mayúsculas y minúsculas, se respeta.
        if ($name !== '' && ($name === mb_strtolower($name, 'UTF-8') || $name === mb_strtoupper($name, 'UTF-8'))) {
            $name = mb_convert_case(mb_strtolower($name, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
        }

        if ($this->qSignupAttempts($ip, date('Y-m-d H:i:s', strtotime('-1 hour'))) >= self::PER_IP) {
            $this->qLogSignup($branchId, $ip, $phone, null, null, 'tope');

            return ['errors' => ['form' => 'Recibimos muchos registros desde esta conexión en la última hora. Intenta más tarde o pide la tarjeta en caja.']];
        }

        // El mismo telefono otra vez en 10 minutos (doble clic, o alguien probando): no se le vuelve a mandar.
        if ($phone !== '' && $this->qSignupPhoneRecent($phone, date('Y-m-d H:i:s', strtotime('-' . self::AGAIN_MIN . ' minutes')))) return ['go' => 'wa'];

        $birthday = $day && $month ? sprintf('2000-%02d-%02d', $month, $day) : null;
        $typeId   = (int) $this->link['signup_type_id'];

        $done = $this->transaction(function () use ($branchId, $typeId, $name, $phone, $birthday, $agree, $ip) {
            $this->qLockSignup($branchId);

            $found = $phone !== '' ? $this->qSignupCustomer($branchId, $phone) : null;

            if ($found) {
                $customerId = (int) $found['id'];

                if ($agree)    $this->must($this->qMarkOptin($customerId), 'registro optin');
                if ($birthday) $this->must($this->qSetBirthdayIfEmpty($customerId, $birthday), 'registro cumpleaños');

                $card   = $this->qOwnedCard($customerId, $branchId);
                $holder = trim((string) $found['name']) !== '' ? (string) $found['name'] : $name;
                $cardId = $card ? (int) $card['id'] : $this->signupCard($customerId, $holder, $typeId, $branchId);

                $this->must($this->qLogSignup($branchId, $ip, $phone, $customerId, $cardId, 'reenviada'), 'registro bitacora');

                return ['card_id' => $cardId, 'fresh' => false];
            }

            // Sin nombre (no lo pide o no lo dio), el cliente queda como «Cliente 4821 7730», con el número de su tarjeta.
            $number = $this->loyaltyFreshNumber($branchId);

            $this->must($this->qCreateCustomer([
                'values' => ['name', 'phone', 'birthday', 'whatsapp_optin_at', 'branch_id', 'active'],
                'data'   => [$name !== '' ? $name : 'Cliente ' . self::spaced($number), $phone !== '' ? $phone : null, $birthday, $agree ? date('Y-m-d H:i:s') : null, $branchId, 1]
            ]), 'registro cliente');

            $customerId = $this->qLastInsertId();
            if ($customerId <= 0) throw new RuntimeException('registro: cliente sin id');

            $cardId = $this->signupCard($customerId, $name, $typeId, $branchId, $number);

            $this->must($this->qLogSignup($branchId, $ip, $phone, $customerId, $cardId, 'nueva'), 'registro bitacora');

            return ['card_id' => $cardId, 'fresh' => true];
        });

        // La tarjeta ya quedo guardada: el WhatsApp va aparte (solo si dejó su número) y, si falla, la pagina sigue.
        $wa = false;

        try {
            $card = $phone !== '' ? $this->qCard($done['card_id'], $branchId) : null;
            $sent = $card ? $this->loyaltySendCard($card, $phone) : ['status' => 'skip'];
            $wa   = in_array($sent['status'], ['sent', 'simulated'], true);
        } catch (Throwable $e) {
            error_log('[ LEALTAD REGISTRO ] :: whatsapp :: ' . $e->getMessage());
        }

        if (!$done['fresh']) return ['go' => $wa ? 'wa' : 'caja'];

        return ['go' => 'tarjeta.php?t=' . rawurlencode($this->loyaltyCardToken($done['card_id'])) . '&nueva=' . ($wa ? 'wa' : '1')];
    }

    /*  Lo que pide el registro de la sucursal, ya acotado: name y phone 0 no /
        1 opcional / 2 obligatorio; birthday 0 / 1. */
    public static function asks($link) {
        return [
            'name'     => $link ? max(0, min(2, (int) $link['ask_name'])) : 2,
            'phone'    => $link ? max(0, min(2, (int) $link['ask_phone'])) : 2,
            'birthday' => $link ? min(1, max(0, (int) $link['ask_birthday'])) : 1
        ];
    }

    // «48217730» → «4821 7730»: como se lee en la tarjeta formal.
    public static function spaced($number) {
        return trim(chunk_split((string) $number, 4, ' '));
    }

    // La tarjeta de bienvenida: 8 digitos al azar (o el que ya se apartó, $number) y su enlace desde ya.
    private function signupCard($customerId, $holder, $typeId, $branchId, $number = '') {
        $number = $number !== '' ? $number : $this->loyaltyFreshNumber($branchId);
        $token  = $this->loyaltyFreshToken();

        $this->must($this->qCreateCard([
            'values' => ['number', 'token', 'holder', 'branch_id', 'card_type_id', 'customer_id', 'active'],
            'data'   => [$number, $token, $holder !== '' ? mb_substr($holder, 0, self::MAX_NAME, 'UTF-8') : null, $branchId, $typeId, $customerId, 1]
        ]), 'registro tarjeta');

        $id = $this->qLastInsertId();
        if ($id <= 0) throw new RuntimeException('registro: tarjeta sin id');

        // Si el tipo de bienvenida tiene niveles, nace en el que le tocan sus compras; si ese da regalo, ya lo ganó (se canjea en caja).
        $this->loyaltyPlaceCard($branchId, $id);

        return $id;
    }
}

// -- Datos --

$token  = isset($_GET['t']) ? strtolower(trim((string) $_GET['t'])) : '';
$post   = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$ip     = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45) ?: '-';
$link   = null;
$view   = 'gone';   // gone (404) | off (apagado) | form | wa | caja
$errors = [];
$old    = ['name' => '', 'phone' => '', 'day' => 0, 'month' => 0, 'agree' => false];

if ($post) {
    $old = [
        'name'  => mb_substr(trim((string) ($_POST['name'] ?? '')), 0, 200, 'UTF-8'),
        'phone' => mb_substr(trim((string) ($_POST['phone'] ?? '')), 0, 20, 'UTF-8'),
        'day'   => (int) ($_POST['day'] ?? 0),
        'month' => (int) ($_POST['month'] ?? 0),
        'agree' => (string) ($_POST['agree'] ?? '') === '1'
    ];
}

try {
    $page = new PublicSignupPage();
    $link = $page->open($token);

    if ($link && $page->live()) {
        $view = 'form';

        if ($post) {
            $out = $page->register($_POST, $ip);

            if (isset($out['go'])) {
                $to = in_array($out['go'], ['wa', 'caja'], true) ? 'registro.php?t=' . rawurlencode($token) . '&r=' . $out['go'] : $out['go'];

                header('Location: ' . $to, true, 303);
                exit;
            }

            $errors = $out['errors'];
        } elseif (in_array($_GET['r'] ?? '', ['wa', 'caja'], true)) {
            $view = (string) $_GET['r'];
        }
    } elseif ($link) {
        $view = 'off';
    }
} catch (Throwable $e) {
    error_log('[ LEALTAD REGISTRO ] :: ' . $e->getMessage());

    if ($link && $post) {
        $view   = 'form';
        $errors = ['form' => 'No pudimos registrarte. Intenta de nuevo en un momento o pide tu tarjeta en caja.'];
    } else {
        $link = null;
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

$h     = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$short = fn ($n) => '$' . number_format((float) $n, floor((float) $n) == (float) $n ? 0 : 2);   // 100 → «$100»
$pct   = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.') . ' %';

// Rutas guardadas relativas a la raiz del sitio («pro_files/...»): cada tramo codificado.
$file = function ($path) {
    $path = trim((string) $path);

    if ($path === '') return '';
    if (preg_match('#^https?://#i', $path)) return $path;

    return '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
};

$initials = function ($name) {
    $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
    $out   = '';

    foreach (array_slice($words, 0, 2) as $w) $out .= mb_strtoupper(mb_substr($w, 0, 1, 'UTF-8'), 'UTF-8');

    return $out !== '' ? $out : '?';
};

// El color de la tarjeta de bienvenida; sin color, el celeste claro de Lealtad › Tarjetas.
$color = '#BAE6FD';
$light = true;

if ($link && preg_match('/^#[0-9A-F]{6}$/i', (string) $link['color'])) $color = strtoupper($link['color']);

// Letra oscura solo en los colores pálidos y blanca en los demás; en los medios (oro) con más sombra ($glow). Los mismos cortes (0.55 y 0.24) que tarjeta.php.
[$r, $g, $b] = sscanf($color, '#%02x%02x%02x');
$lin   = function ($v) { $v = $v / 255; return $v <= 0.03928 ? $v / 12.92 : pow(($v + 0.055) / 1.055, 2.4); };
$lum   = 0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b);
$light = $lum > 0.55;
$glow  = !$light && $lum > 0.24;
$ink   = $light ? "color-mix(in srgb, {$color} 22%, #0F172A)" : '#FFFFFF';

/*  El diseño de su tipo (sólido, degradado o imagen; horizontal o vertical; su
    logo). Con imagen la letra de la tarjeta es blanca con sombra: $cl, $cInk y
    $cGlow solo valen para la tarjeta. $bgCss: la imagen, sin nada que rompa el CSS. */
$look     = $link && isset($link['look']) ? $link['look'] : ['design' => 'solid', 'orientation' => 'horizontal', 'face' => 'full', 'code' => 'qr', 'bg' => '', 'logo' => '', 'header' => ''];
$design   = $look['design'];
$vertical = $look['orientation'] === 'vertical';
$formal   = ($look['face'] ?? 'full') === 'formal';   // la cara formal: solo la marca y el número
$cl       = $light && $design !== 'image';
$cInk     = $design === 'image' ? '#FFFFFF' : $ink;
$cGlow    = $design === 'image' ? true : $glow;
$bgCss    = preg_replace('/["\'\\\\<>\s]/', '', (string) $look['bg']);
$heroCss  = preg_replace('/["\'\\\\<>\s]/', '', (string) ($look['header'] ?? ''));

$store = '';
$logo  = '';
$perk  = '';
$goal  = 0;

// La cifra de arriba a la derecha de la tarjeta, como en Tarjetas: SELLOS 10 · DESCUENTO 5 % · PUNTOS 3 %.
$cardValue = null;

if ($link) {
    $store = trim((string) $link['company']) !== '' ? trim($link['company']) : (trim((string) $link['title']) !== '' ? trim($link['title']) : trim((string) $link['branch']));
    $logo  = $file(trim((string) $link['company_logo']) !== '' ? $link['company_logo'] : $link['branch_logo']);
    $goal  = (int) $link['stamp_goal'];

    if ($goal > 0)                                 $perk = '1 sello por cada ' . $short($link['stamp_amount']) . ' que pagas. Con ' . $goal . ' sellos: ' . trim((string) $link['reward_name']) . '.';
    elseif ((float) $link['discount_percent'] > 0) $perk = $pct($link['discount_percent']) . ' de descuento en cada compra.';
    elseif ((float) $link['points_percent'] > 0)   $perk = $pct($link['points_percent']) . ' de lo que pagas regresa a tu monedero.';
    elseif (trim((string) $link['gift_name']) !== '') $perk = trim((string) $link['gift_name']) . ' de regalo.';

    // Con niveles, nace en el primero (qSignupByToken ya trae lo que da) o llega a él con las compras que pida, y sube con sus compras.
    if (trim((string) $link['level']) !== '') {
        // Lo que pide el primero, en la medida de la tarjeta (como LoyaltyLevels::levelGoalText): «3 compras», «1 visita», «$500».
        $min    = (int) $link['level_min'];
        $metric = (string) $link['level_metric'];
        $need   = $metric === 'spend' ? '$' . number_format($min) : $min . ($metric === 'visits' ? ($min === 1 ? ' visita' : ' visitas') : ($min === 1 ? ' compra' : ' compras'));
        $first  = $min > 0 ? 'Con ' . $need . ' llegas a Nivel ' : 'Nivel ';
        $perk   = $first . trim((string) $link['level']) . ($perk !== '' ? ': ' . $perk : '.') . ' Sube de nivel ' . (['visits' => 'con tus visitas', 'spend' => 'con lo que compras'][$metric] ?? 'con tus compras') . '.';
    }

    if ($goal > 0)                                 $cardValue = ['Sellos', (string) $goal];
    elseif ((float) $link['discount_percent'] > 0) $cardValue = ['Descuento', $pct($link['discount_percent'])];
    elseif ((float) $link['points_percent'] > 0)   $cardValue = ['Puntos', $pct($link['points_percent'])];
}

$months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

/*  Qué pide esta sucursal y con qué tono. Completo (full): de tú, como
    siempre. Discreto: de usted, sobrio, sin «gratis» y sin decir «caja»
    (en un hotel es recepción): «solicítela al personal». */
$ask      = PublicSignupPage::asks($link);
$discreet = $link && ($link['style'] ?? '') === 'discreet';
$asksAny  = $ask['name'] > 0 || $ask['phone'] > 0 || $ask['birthday'] > 0;
$needs    = $ask['name'] === 2 || $ask['phone'] === 2;

$tx = $discreet ? [
    'sub'      => 'Tarjeta de cliente',
    'title'    => 'Obtenga su tarjeta',
    'note'     => ($needs ? '' : 'No le pedimos datos personales. ') . 'Guárdela en su celular y preséntela al pagar.',
    'name'     => '¿Cómo le llamamos?',
    'phone'    => 'WhatsApp',
    'nameOpt'  => '(opcional)',
    'phoneOpt' => '(opcional, para recuperarla)',
    'bday'     => 'Cumpleaños',
    'bdayOpt'  => '(opcional)',
    'agree'    => 'Acepto que ' . $store . ' me escriba por WhatsApp sobre mi tarjeta y sus promociones. Me doy de baja respondiendo BAJA.',
    'go'       => 'Obtener mi tarjeta',
    'fine'     => $asksAny ? 'Sus datos solo los usa ' . $store . ' para su tarjeta.' : 'Sin datos personales.',
    'cardTag'  => 'Miembro',
    'cardBig'  => '•••• ••••',
    'offH'     => 'Solicite su tarjeta al personal',
    'offP'     => 'Por ahora el registro desde el celular está en pausa.',
    'waH'      => 'Revise su WhatsApp',
    'waP'      => 'Ese número ya tiene tarjeta en ' . $store . ': se la enviamos por WhatsApp. ¿No le llegó? Solicítela al personal con su número.',
    'cajaH'    => 'Ya tiene su tarjeta',
    'cajaP'    => 'Ese número ya tiene tarjeta en ' . $store . '. Solicítela al personal con su número.',
    'og'       => 'Tarjeta de cliente.',
    'tab'      => 'Su tarjeta'
] : [
    'sub'      => 'Tu tarjeta de cliente',
    'title'    => 'Regístrate y recibe tu tarjeta',
    'note'     => 'La abres en tu teléfono y la enseñas en caja al pagar.',
    'name'     => 'Tu nombre',
    'phone'    => 'Tu WhatsApp',
    'nameOpt'  => '(si quieres)',
    'phoneOpt' => '(si quieres, para recuperarla)',
    'bday'     => 'Tu cumpleaños',
    'bdayOpt'  => '(si quieres, para felicitarte)',
    'agree'    => 'Acepto que ' . $store . ' me escriba por WhatsApp: mi tarjeta, mis premios y promociones. Me doy de baja cuando quiera respondiendo BAJA.',
    'go'       => 'Quiero mi tarjeta',
    'fine'     => $asksAny ? 'Tus datos solo los usa ' . $store . ' para tu tarjeta.' : 'No te pedimos datos personales.',
    'cardTag'  => 'Gratis',
    'cardBig'  => 'Es tuya en un minuto',
    'offH'     => 'Pide tu tarjeta en caja',
    'offP'     => 'Por ahora el registro desde el teléfono está en pausa. En caja te la damos en un momento.',
    'waH'      => 'Revisa tu WhatsApp',
    'waP'      => 'Ese número ya era cliente de ' . $store . ': te mandamos tu tarjeta por WhatsApp. ¿No te llegó? Pídela en caja dando tu número.',
    'cajaH'    => 'Ya tienes tu tarjeta',
    'cajaP'    => 'Ese número ya es cliente de ' . $store . '. Pide tu tarjeta en caja dando tu número.',
    'og'       => 'Tu tarjeta de cliente, gratis y en tu teléfono.',
    'tab'      => 'Tu tarjeta de cliente'
];

$title = $view === 'gone' ? 'Registro no disponible' : $store . ' · ' . $tx['tab'];

$icons = [
    'card'  => '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>',
    'chat'  => '<path d="M7.9 20A9 9 0 1 0 4 16.1L2 22Z"/>',
    'store' => '<path d="m2 7 4.41-4.41A2 2 0 0 1 7.83 2h8.34a2 2 0 0 1 1.42.59L22 7"/><path d="M4 12v8a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-8"/><path d="M2 7h20"/><path d="M22 7v3a2 2 0 0 1-2 2a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 16 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 12 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 8 12a2.7 2.7 0 0 1-1.59-.63.7.7 0 0 0-.82 0A2.7 2.7 0 0 1 4 12a2 2 0 0 1-2-2V7"/>',
    'link'  => '<path d="M9 17H7A5 5 0 0 1 7 7"/><path d="M15 7h2a5 5 0 0 1 4 8"/><path d="M8 12h4"/><path d="m2 2 20 20"/>',
    'gift'  => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13"/><path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5"/>'
];

$svg = fn ($name, $size = 16) => '<svg width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $icons[$name] . '</svg>';

$favicon = 'data:image/svg+xml,' . rawurlencode(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">'
    . '<rect width="32" height="32" rx="8" fill="' . $color . '"/>'
    . '<g transform="translate(6 6) scale(.8333)" fill="none" stroke="' . ($light ? '#0F172A' : '#FFFFFF') . '" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">'
    . $icons['card']
    . '</g></svg>'
);

$err = fn ($key) => isset($errors[$key]) ? '<p class="err" id="err-' . $key . '">' . $h($errors[$key]) . '</p>' : '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <meta name="color-scheme" content="light dark">
    <meta name="theme-color" content="<?= $h($color) ?>">
    <title><?= $h($title) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= $h($favicon) ?>">
<?php if ($link): ?>
    <meta property="og:type" content="website">
    <meta property="og:title" content="<?= $h($store) ?>">
    <meta property="og:description" content="<?= $h($tx['og']) ?>">
    <script>
        /* Logo que no carga: un intento contra huubie.com.mx (las fotos viven alla) y luego las iniciales. */
        document.addEventListener('error', function (e) {
            var img = e.target;
            if (!img || img.tagName !== 'IMG' || !img.dataset || !img.dataset.src) return;
            var path = img.dataset.src;
            if (!img.dataset.retry && path.charAt(0) === '/' && location.hostname !== 'huubie.com.mx') {
                img.dataset.retry = '1';
                img.src = 'https://huubie.com.mx' + path;
                return;
            }
            var box = img.parentNode, span = document.createElement('span');
            span.className = 'ini';
            span.textContent = img.dataset.ini || '';
            if (box) { box.classList.add('is-empty'); box.replaceChild(span, img); }
        }, true);
    </script>
<?php endif; ?>
    <style>
        :root {
            --bg: #F3F4F6;
            --paper: #FFFFFF;
            --ink: #0F172A;
            --soft: #5B6577;
            --faint: #94A3B8;
            --chip: #EEF1F5;
            --field: #F6F7F9;
            --card: <?= $h($color) ?>;
            --card-ink: <?= $light ? '#0F172A' : '#FFFFFF' ?>;
            --ok: #047857;
            --bad: #B91C1C;
            --radius: 20px;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #0B1018;
                --paper: #151D29;
                --ink: #E6EAF0;
                --soft: #9AA6B8;
                --faint: #64748B;
                --chip: #1E2836;
                --field: #1B2431;
                --ok: #6EE7B7;
                --bad: #FCA5A5;
            }
        }
        *, *::before, *::after { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body {
            margin: 0;
            background: var(--bg);
            color: var(--ink);
            font: 15px/1.5 "Inter", system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
            overflow-x: hidden;
        }
        img { display: block; max-width: 100%; }
        svg { flex: none; }
        .wrap { width: 100%; max-width: 460px; margin: 0 auto; padding: 18px 16px 8px; display: grid; gap: 14px; }

        /* -- Encabezado del tipo que se regala (si subió uno): a todo lo ancho, arriba de la tienda -- */
        .hero { height: 150px; margin: -18px -16px 0; background: center / cover no-repeat var(--chip); }
        @media (min-width: 461px) { .hero { border-radius: 0 0 var(--radius) var(--radius); } }

        /* -- Tienda -- */
        .store { display: flex; align-items: center; gap: 12px; padding: 2px 2px 4px; }
        .logo { width: 40px; height: 40px; flex: none; border-radius: 12px; overflow: hidden; background: var(--chip); display: grid; place-items: center; }
        .logo img { width: 100%; height: 100%; object-fit: cover; }
        .logo .ini { font-weight: 800; font-size: 15px; color: var(--soft); }
        .store b { display: block; font-size: 15px; line-height: 1.2; }
        .store small { display: block; font-size: 13px; color: var(--soft); }

        /*  -- La tarjeta que va a recibir: la misma de Lealtad › Tarjetas, de Vender
            y de tarjeta.php (.loy-card en order/src/css/order.css), con sus
            medidas: 340 px de ancho, apaisada como una de plástico (1.586), o
            parada (is-vertical, 214 × 340); del color de su tipo con el estilo
            que eligió: sólido, degradado con brillo (is-gradient) o su imagen
            con un velo (is-image). -- */
        .card {
            --c-chip: <?= $cl ? 'rgba(15, 23, 42, .08)' : 'rgba(255, 255, 255, .22)' ?>;
            position: relative;
            isolation: isolate;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            width: 340px;
            max-width: 100%;
            aspect-ratio: 1.586;
            margin: 0 auto;
            border-radius: 14px;
            color: <?= $cInk ?>;
            background: var(--card);
            box-shadow: inset 0 0 0 .5px rgba(0, 0, 0, .1), 0 12px 24px -12px rgba(24, 12, 60, .5), 0 2px 4px rgba(24, 12, 60, .1);
            <?= !$cl ? ($cGlow ? 'text-shadow: 0 1px 2px rgba(0, 0, 0, .45), 0 0 1px rgba(0, 0, 0, .35);' : 'text-shadow: 0 1px 1px rgba(0, 0, 0, .16);') : '' ?>
        }
        .card.is-gradient {
            background: linear-gradient(135deg, color-mix(in srgb, var(--card) <?= $light ? '88%' : '70%' ?>, #000) 0%, var(--card) 58%, color-mix(in srgb, var(--card) <?= $light ? '70%' : '78%' ?>, #FFF) 100%);
            box-shadow: inset 0 1px 0 rgba(255, 255, 255, .3), inset 0 0 0 .5px rgba(0, 0, 0, .1), 0 12px 24px -12px rgba(24, 12, 60, .5), 0 2px 4px rgba(24, 12, 60, .1);
        }
        .card.is-gradient::after { content: ""; position: absolute; inset: 0; z-index: 2; border-radius: inherit; pointer-events: none; background: linear-gradient(125deg, rgba(255, 255, 255, .2) 0%, rgba(255, 255, 255, 0) 35%, rgba(255, 255, 255, 0) 72%, rgba(255, 255, 255, .08) 100%); }
<?php if ($design === 'image' && $bgCss !== ''): ?>
        .card.is-image { background: linear-gradient(160deg, color-mix(in srgb, var(--card) 58%, transparent) 0%, rgba(0, 0, 0, .3) 52%, rgba(0, 0, 0, .58) 100%), url("<?= $bgCss ?>") center / cover no-repeat, var(--card); }
<?php endif; ?>
        .card-logo.is-img { width: auto; min-width: 30px; max-width: 42%; overflow: hidden; border-radius: 8px; background: none; }
        .card-logo.is-img img { width: auto; max-width: 100%; height: 30px; object-fit: contain; }
        /* Parada: arriba el logo y la cifra; el nombre a todo lo ancho. */
        .card.is-vertical { width: 214px; aspect-ratio: 214 / 340; }
        .card.is-vertical .card-head { flex-wrap: wrap; row-gap: 12px; padding-top: 14px; }
        .card.is-vertical .card-name { order: 3; flex: 1 0 100%; }
        .card.is-vertical .card-value { margin-left: auto; }
        .card-head { display: flex; align-items: center; gap: 9px; padding: 12px 14px 0; }
        .card-logo { width: 30px; height: 30px; flex: none; border-radius: 9px; display: grid; place-items: center; background: var(--c-chip); }
        .card-logo svg { width: 17px; height: 17px; }
        .card-name { flex: 1; min-width: 0; }
        .card-type { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; line-clamp: 2; overflow: hidden; font-size: 15px; font-weight: 800; letter-spacing: -.015em; line-height: 1.15; overflow-wrap: anywhere; }
        .card-brand { display: block; margin-top: 2px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 8.5px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; opacity: .78; }
        .card-value { flex: none; text-align: right; line-height: 1; }
        .card-value b { display: inline-block; font-size: 17px; font-weight: 800; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .card-label { display: block; margin-bottom: 4px; font-size: 8px; font-weight: 700; letter-spacing: .09em; line-height: 1; text-transform: uppercase; opacity: .8; }
        .card-body { flex: 1 1 auto; display: flex; flex-direction: column; justify-content: center; padding: 12px 14px 14px; }
        .card-free { font-size: 22px; font-weight: 800; line-height: 1.1; letter-spacing: -.02em; }
        /* Formal: la marca arriba y el número abajo, nada más (como tarjeta.php). */
        .card.is-formal .card-head { padding: 16px 18px 0; }
        .card.is-formal .card-body { justify-content: flex-end; padding: 0 18px 16px; }
        .card-mark { overflow: hidden; font: 700 13px/1.2 Georgia, "Times New Roman", serif; letter-spacing: .2em; text-transform: uppercase; text-overflow: ellipsis; white-space: nowrap; }
        .card-num { font: 600 21px/1 ui-monospace, "SFMono-Regular", Consolas, monospace; letter-spacing: .14em; font-variant-numeric: tabular-nums; }

        /* -- Cajas -- */
        .box { background: var(--paper); border-radius: var(--radius); padding: 18px; }
        .box h1, .box h2 { margin: 0 0 6px; font-size: 18px; font-weight: 800; line-height: 1.3; }
        .lead { margin: 0; font-size: 15px; font-weight: 600; line-height: 1.4; }
        .note { margin: 6px 0 0; font-size: 13px; color: var(--soft); }

        /* -- Formulario: campos lisos, grandes para el dedo -- */
        form { display: grid; gap: 14px; margin-top: 14px; }
        .field { display: grid; gap: 6px; }
        .field > span, legend { font-size: 13px; font-weight: 700; color: var(--soft); padding: 0; }
        legend small, .field > span small { font-weight: 500; }
        input[type=text], input[type=tel], select {
            width: 100%; height: 48px; padding: 0 14px;
            border: 0; border-radius: 12px; outline: none;
            background: var(--field); color: var(--ink);
            font: inherit; font-size: 16px;   /* 16px: iOS no hace zoom al escribir */
            -webkit-appearance: none; appearance: none;
        }
        select { background-image: linear-gradient(45deg, transparent 50%, var(--soft) 50%), linear-gradient(135deg, var(--soft) 50%, transparent 50%); background-position: calc(100% - 20px) 21px, calc(100% - 15px) 21px; background-size: 5px 5px; background-repeat: no-repeat; padding-right: 34px; }
        input:focus-visible, select:focus-visible { box-shadow: 0 0 0 2px var(--card), 0 0 0 4px <?= $light ? 'rgba(15, 23, 42, .25)' : 'var(--card)' ?>; }
        .is-bad input, .is-bad select { box-shadow: 0 0 0 2px var(--bad); }
        fieldset { margin: 0; padding: 0; border: 0; display: grid; gap: 6px; }
        .pair { display: grid; grid-template-columns: 96px minmax(0, 1fr); gap: 8px; }
        .agree { display: flex; align-items: flex-start; gap: 10px; font-size: 13px; line-height: 1.45; color: var(--soft); cursor: pointer; }
        .agree input { width: 20px; height: 20px; margin: 1px 0 0; flex: none; accent-color: <?= $light ? '#0F172A' : $h($color) ?>; }
        .err { margin: 0; font-size: 13px; font-weight: 600; color: var(--bad); }
        .form-err { margin: 0; padding: 12px 14px; border-radius: 12px; background: var(--chip); font-size: 14px; font-weight: 600; color: var(--bad); }
        .trap { position: absolute; left: -9999px; width: 1px; height: 1px; overflow: hidden; }
        button.go {
            height: 52px; border: 0; border-radius: 14px;
            background: var(--card); color: var(--card-ink);
            font: inherit; font-size: 16px; font-weight: 800; cursor: pointer;
        }
        button.go:disabled { opacity: .6; cursor: progress; }
        .fine { margin: 0; font-size: 12px; color: var(--faint); text-align: center; }
        .mine { display: block; margin-top: 4px; font-size: 14px; font-weight: 700; color: var(--ink); text-align: center; text-decoration: underline; text-underline-offset: 3px; }
        .done-card .mine { margin-top: 16px; }

        /* -- Listo / no disponible -- */
        .done { min-height: 70vh; display: grid; place-items: center; }
        .done-card { width: 100%; text-align: center; background: var(--paper); border-radius: 22px; padding: 34px 24px; }
        .done-card .ic { width: 64px; height: 64px; border-radius: 20px; margin: 0 auto 14px; display: grid; place-items: center; background: var(--chip); color: var(--soft); }
        .done-card .ic.is-ok { background: var(--card); color: var(--card-ink); }
        .done-card h1 { margin: 0; font-size: 22px; font-weight: 800; }
        .done-card p { margin: 8px auto 0; max-width: 34ch; color: var(--soft); }
        footer.by { text-align: center; padding: 8px 16px 28px; font-size: 12px; color: var(--faint); }
    </style>
</head>
<body>
<?php if ($view === 'gone'): ?>
    <main class="wrap">
        <section class="done">
            <div class="done-card">
                <div class="ic"><?= $svg('link', 28) ?></div>
                <h1>Este registro no está disponible</h1>
                <p>Puede que la tienda haya cambiado su código. Pide tu tarjeta en caja.</p>
            </div>
        </section>
    </main>
</body>
</html>
<?php exit; endif; ?>
    <main class="wrap">
<?php if ($heroCss !== ''): ?>
        <div class="hero" style="background-image: url('<?= $h($heroCss) ?>')" aria-hidden="true"></div>
<?php endif; ?>
        <header class="store">
            <div class="logo<?= $logo === '' ? ' is-empty' : '' ?>">
<?php if ($logo !== ''): ?>
                <img src="<?= $h($logo) ?>" data-src="<?= $h($logo) ?>" data-ini="<?= $h($initials($store)) ?>" alt="">
<?php else: ?>
                <span class="ini"><?= $h($initials($store)) ?></span>
<?php endif; ?>
            </div>
            <div>
                <b><?= $h($store) ?></b>
                <small><?= $h($tx['sub']) ?></small>
            </div>
        </header>
<?php if ($view === 'off'): ?>
        <section class="done">
            <div class="done-card">
                <div class="ic"><?= $svg('store', 28) ?></div>
                <h1><?= $h($tx['offH']) ?></h1>
                <p><?= $h($tx['offP']) ?></p>
                <a class="mine" href="beneficios.php?t=<?= $h(rawurlencode($token)) ?>"><?= $discreet ? '¿Ya tiene tarjeta? Consulte sus beneficios' : '¿Ya tienes tarjeta? Consulta tus beneficios' ?></a>
            </div>
        </section>
<?php elseif ($view === 'wa'): ?>
        <section class="done">
            <div class="done-card">
                <div class="ic is-ok"><?= $svg('chat', 28) ?></div>
                <h1><?= $h($tx['waH']) ?></h1>
                <p><?= $h($tx['waP']) ?></p>
            </div>
        </section>
<?php elseif ($view === 'caja'): ?>
        <section class="done">
            <div class="done-card">
                <div class="ic"><?= $svg('store', 28) ?></div>
                <h1><?= $h($tx['cajaH']) ?></h1>
                <p><?= $h($tx['cajaP']) ?></p>
                <a class="mine" href="beneficios.php?t=<?= $h(rawurlencode($token)) ?>"><?= $discreet ? 'Consulte sus beneficios con su número' : 'Consulta tus beneficios con tu número' ?></a>
            </div>
        </section>
<?php else: ?>
<?php if ($formal): ?>
        <section class="card is-formal is-<?= $h($design) ?><?= $vertical ? ' is-vertical' : '' ?>" aria-label="Tarjeta <?= $h($link['type']) ?>">
            <div class="card-head">
<?php if ($look['logo'] !== ''): ?>
                <span class="card-logo is-img" aria-hidden="true"><img src="<?= $h($look['logo']) ?>" alt=""></span>
<?php else: ?>
                <span class="card-mark"><?= $h($store) ?></span>
<?php endif; ?>
            </div>
            <div class="card-body">
                <span class="card-label"><?= $h($tx['cardTag']) ?></span>
                <span class="card-num">•••• ••••</span>
            </div>
        </section>
<?php else: ?>
        <section class="card is-<?= $h($design) ?><?= $vertical ? ' is-vertical' : '' ?>" aria-label="Tarjeta <?= $h($link['type']) ?>">
            <div class="card-head">
<?php if ($look['logo'] !== ''): ?>
                <span class="card-logo is-img" aria-hidden="true"><img src="<?= $h($look['logo']) ?>" alt=""></span>
<?php else: ?>
                <span class="card-logo" aria-hidden="true"><?= $svg($goal > 0 ? 'gift' : 'card', 17) ?></span>
<?php endif; ?>
                <div class="card-name">
                    <span class="card-type"><?= $h($link['type']) ?></span>
                    <span class="card-brand"><?= $h($store) ?></span>
                </div>
<?php if ($cardValue): ?>
                <div class="card-value"><span class="card-label"><?= $h($cardValue[0]) ?></span><b><?= $h($cardValue[1]) ?></b></div>
<?php endif; ?>
            </div>
            <div class="card-body">
                <span class="card-label"><?= $h($tx['cardTag']) ?></span>
                <span class="card-free"><?= $h($tx['cardBig']) ?></span>
            </div>
        </section>
<?php endif; ?>

        <section class="box">
            <h1><?= $h($tx['title']) ?></h1>
<?php if ($perk !== ''): ?>
            <p class="lead"><?= $h($perk) ?></p>
<?php endif; ?>
            <p class="note"><?= $h($tx['note']) ?></p>

            <form method="post" action="registro.php?t=<?= $h(rawurlencode($token)) ?>" novalidate autocomplete="on" id="signup">
<?php if (isset($errors['form'])): ?>
                <p class="form-err" role="alert"><?= $h($errors['form']) ?></p>
<?php endif; ?>
<?php if ($ask['name'] > 0): ?>
                <label class="field<?= isset($errors['name']) ? ' is-bad' : '' ?>">
                    <span><?= $h($tx['name']) ?><?= $ask['name'] === 1 ? ' <small>' . $h($tx['nameOpt']) . '</small>' : '' ?></span>
                    <input type="text" name="name" value="<?= $h($old['name']) ?>" maxlength="150" autocomplete="<?= $discreet ? 'nickname' : 'name' ?>" autocapitalize="words"<?= $ask['name'] === 2 ? ' required' : '' ?><?= isset($errors['name']) ? ' aria-invalid="true" aria-describedby="err-name"' : '' ?>>
                    <?= $err('name') ?>
                </label>
<?php endif; ?>
<?php if ($ask['phone'] > 0): ?>

                <label class="field<?= isset($errors['phone']) ? ' is-bad' : '' ?>">
                    <span><?= $h($tx['phone']) ?><?= $ask['phone'] === 1 ? ' <small>' . $h($tx['phoneOpt']) . '</small>' : '' ?></span>
                    <input type="tel" name="phone" value="<?= $h($old['phone']) ?>" maxlength="20" inputmode="numeric" autocomplete="tel-national" placeholder="10 dígitos"<?= $ask['phone'] === 2 ? ' required' : '' ?><?= isset($errors['phone']) ? ' aria-invalid="true" aria-describedby="err-phone"' : '' ?>>
                    <?= $err('phone') ?>
                </label>
<?php endif; ?>
<?php if ($ask['birthday'] > 0): ?>

                <fieldset class="<?= isset($errors['birthday']) ? 'is-bad' : '' ?>">
                    <legend><?= $h($tx['bday']) ?> <small><?= $h($tx['bdayOpt']) ?></small></legend>
                    <div class="pair">
                        <select name="day" aria-label="Día">
                            <option value="0">Día</option>
<?php for ($d = 1; $d <= 31; $d++): ?>
                            <option value="<?= $d ?>"<?= $old['day'] === $d ? ' selected' : '' ?>><?= $d ?></option>
<?php endfor; ?>
                        </select>
                        <select name="month" aria-label="Mes">
                            <option value="0">Mes</option>
<?php foreach ($months as $i => $m): ?>
                            <option value="<?= $i + 1 ?>"<?= $old['month'] === $i + 1 ? ' selected' : '' ?>><?= $h(ucfirst($m)) ?></option>
<?php endforeach; ?>
                        </select>
                    </div>
                    <?= $err('birthday') ?>
                </fieldset>
<?php endif; ?>
<?php if ($ask['phone'] > 0): ?>

                <label class="agree">
                    <input type="checkbox" name="agree" value="1"<?= $old['agree'] ? ' checked' : '' ?>>
                    <span><?= $h($tx['agree']) ?></span>
                </label>
<?php endif; ?>

                <!-- Campo trampa: las personas no lo ven; los robots lo llenan. -->
                <div class="trap" aria-hidden="true">
                    <label>No llenar <input type="text" name="website" value="" tabindex="-1" autocomplete="off"></label>
                </div>

                <button type="submit" class="go"><?= $h($tx['go']) ?></button>
                <p class="fine"><?= $h($tx['fine']) ?></p>
                <a class="mine" href="beneficios.php?t=<?= $h(rawurlencode($token)) ?>"><?= $discreet ? '¿Ya tiene tarjeta? Consulte sus beneficios' : '¿Ya tienes tarjeta? Consulta tus beneficios' ?></a>
            </form>
        </section>
<?php endif; ?>
    </main>

    <footer class="by">Tarjeta digital con Huubie</footer>

    <script>
        /* Un solo envio: el boton se apaga al mandar (el 303 del servidor evita el doble registro al recargar). */
        (function () {
            var form = document.getElementById('signup');
            if (!form) return;
            form.addEventListener('submit', function () {
                var button = form.querySelector('button.go');
                if (button) { button.disabled = true; button.textContent = 'Un momento…'; }
            });
        })();
    </script>
</body>
</html>
