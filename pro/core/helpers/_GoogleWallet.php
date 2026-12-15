<?php
/*  GOOGLE WALLET (pase genérico): el enlace «Agregar a Google Wallet» de la
    tarjeta digital (lealtad/tarjeta.php?t=…&as=wallet).

    No toca la base. Firma un JWT (RS256) con la clave de la cuenta de
    servicio y arma https://pay.google.com/gp/v/save/<jwt>. La clase (una por
    tarjeta de la empresa: ISSUER.huubie_t<id>) y el objeto (uno por tarjeta
    de cliente: ISSUER.huubie_c<id>) van dentro del JWT: Google los crea al
    guardar, sin llamadas aparte.

        GOOGLE_WALLET_ISSUER_ID   el número del emisor (Google Pay & Wallet Console).
        GOOGLE_WALLET_KEY_FILE    la ruta COMPLETA del JSON de la cuenta de
                                  servicio (Google Cloud, con la API de Google
                                  Wallet encendida), FUERA de la carpeta pública.
        GOOGLE_WALLET_PREFIX      opcional: lo que distingue los ids de este
                                  servidor («huubie» de fábrica; otro en pruebas).

    Viven en pro/core/config/.env y nunca salen en el log ni en una respuesta.
    Sin ellas, ready() es false y la tarjeta no enseña el botón.

    Lo que no hace (todavía): cambiar un pase ya guardado. Guardar otra vez la
    misma tarjeta trae el mismo pase; lo que cambia (nivel, sellos) se ve en
    la tarjeta digital, que el pase abre con «Ver mi tarjeta».

    Mientras Google no apruebe la cuenta (modo demo), solo guardan el pase los
    usuarios de prueba del emisor. */
class GoogleWallet {
    const SAVE = 'https://pay.google.com/gp/v/save/';

    private $issuer = '';
    private $email  = '';
    private $key    = '';
    private $prefix = 'huubie';

    // Sin argumentos lee el .env. Con los tres (el arnés de pruebas) no lo toca.
    function __construct($issuer = null, $email = null, $key = null, $prefix = null) {
        if ($issuer === null || $email === null || $key === null) {
            $env    = $this->env();
            $issuer = $env['GOOGLE_WALLET_ISSUER_ID'] ?? '';
            $prefix = $env['GOOGLE_WALLET_PREFIX'] ?? '';
            [$email, $key] = $this->keyFile($env['GOOGLE_WALLET_KEY_FILE'] ?? '');
        }

        $this->issuer = preg_match('/^\d{5,25}$/', (string) $issuer) ? (string) $issuer : '';
        $this->email  = filter_var((string) $email, FILTER_VALIDATE_EMAIL) ? (string) $email : '';
        $this->key    = (string) $key;

        if (preg_match('/^[A-Za-z0-9_-]{1,20}$/', (string) $prefix)) $this->prefix = (string) $prefix;
    }

    // -- .env --

    // Solo las llaves GOOGLE_WALLET_*; las demás no se guardan aquí.
    private function env() {
        $ruta = __DIR__ . '/../config/.env';
        $env  = is_file($ruta) ? @parse_ini_file($ruta) : false;
        $out  = [];

        if (!is_array($env)) return $out;

        foreach ($env as $key => $value) {
            if (strpos($key, 'GOOGLE_WALLET_') === 0) $out[$key] = trim((string) $value);
        }

        return $out;
    }

    // [correo, clave] del JSON de la cuenta de servicio; ['', ''] si no está o no es de una cuenta de servicio.
    private function keyFile($path) {
        $path = trim((string) $path);

        if ($path === '' || !is_file($path) || !is_readable($path)) return ['', ''];

        $json = json_decode((string) @file_get_contents($path), true);

        if (!is_array($json) || ($json['type'] ?? '') !== 'service_account') return ['', ''];

        return [(string) ($json['client_email'] ?? ''), (string) ($json['private_key'] ?? '')];
    }

    // -- Estado --

    function ready() {
        return $this->issuer !== '' && $this->email !== '' && $this->key !== '' && @openssl_pkey_get_private($this->key) !== false;
    }

    /*  Lo que la pantalla puede saber, sin un solo valor del .env:
          ready    se puede armar el enlace.
          missing  los NOMBRES de lo que falta. */
    function status() {
        $missing = [];

        if ($this->issuer === '') $missing[] = 'GOOGLE_WALLET_ISSUER_ID';
        if ($this->email === '' || $this->key === '' || @openssl_pkey_get_private($this->key) === false) $missing[] = 'GOOGLE_WALLET_KEY_FILE';

        return ['ready' => !$missing, 'missing' => $missing];
    }

    // -- El pase --

    /*  El enlace para guardar una tarjeta. $card:
          id, type_id   los de Huubie (de ahí los ids del objeto y la clase)
          number        el número (el código del pase)
          store         la marca, arriba del pase
          title         lo grande del pase («Vip Club»; formal: «Tarjeta de cliente»)
          color         #RRGGBB
          code          'qr' → QR; lo demás → código de barras (Code 128)
          url           la tarjeta digital (el pase la abre con «Ver mi tarjeta»)
          logo          https://… o '' (sin logo, Google pone la inicial)
        $origin: el sitio desde donde se abre («huubie.com.mx»). '' si no está listo. */
    function saveUrl(array $card, $origin) {
        if (!$this->ready()) return '';

        $loc     = fn ($text) => ['defaultValue' => ['language' => 'es-MX', 'value' => (string) $text]];
        $number  = (string) $card['number'];
        $spaced  = preg_match('/^\d{5,}$/', $number) ? trim(chunk_split($number, 4, ' ')) : $number;
        $classId = "{$this->issuer}.{$this->prefix}_t" . (int) $card['type_id'];
        $object  = [
            'id'                 => "{$this->issuer}.{$this->prefix}_c" . (int) $card['id'],
            'classId'            => $classId,
            'state'              => 'ACTIVE',
            'cardTitle'          => $loc($card['store']),
            'header'             => $loc($card['title']),
            'hexBackgroundColor' => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $card['color']) ? (string) $card['color'] : '#334155',
            'barcode'            => ['type' => ($card['code'] ?? 'qr') === 'qr' ? 'QR_CODE' : 'CODE_128', 'value' => $number, 'alternateText' => $spaced],
            'textModulesData'    => [['id' => 'numero', 'header' => 'Número', 'body' => $spaced]]
        ];

        if (!empty($card['url'])) $object['linksModuleData'] = ['uris' => [['id' => 'tarjeta', 'uri' => (string) $card['url'], 'description' => 'Ver mi tarjeta']]];
        if (!empty($card['logo']) && strpos((string) $card['logo'], 'https://') === 0) $object['logo'] = ['sourceUri' => ['uri' => (string) $card['logo']], 'contentDescription' => $loc($card['store'])];

        return self::SAVE . $this->jwt([
            'iss'     => $this->email,
            'aud'     => 'google',
            'typ'     => 'savetowallet',
            'iat'     => time(),
            'origins' => $origin !== '' ? [(string) $origin] : [],
            'payload' => [
                'genericClasses' => [['id' => $classId]],
                'genericObjects' => [$object]
            ]
        ]);
    }

    // El JWT firmado con la clave de la cuenta de servicio (RS256).
    private function jwt(array $claims) {
        $b64   = fn ($raw) => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
        $input = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $sign  = '';

        if (!openssl_sign($input, $sign, $this->key, OPENSSL_ALGO_SHA256)) throw new RuntimeException('GoogleWallet: no se pudo firmar');

        return $input . '.' . $b64($sign);
    }
}
