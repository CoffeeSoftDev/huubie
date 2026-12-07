<?php
/*  Kiosco de autocobro (K1): lo que llama la pantalla publica (kiosco.php).

    SIN sesion: no pasa por _Session.php ni por Permission::dispatch. Solo
    responde dos opc, por lista blanca:
      getCatalog      el kiosco del token con el catalogo de su sucursal.
      addKioskOrder   el pedido del cliente: se guarda por cobrar y se le da
                      su numero de llamado y su folio K para pagar en caja.

    Reglas que no se ven en el codigo de un vistazo:
      - El token es lo unico que identifica al kiosco. Token que no existe o
        sucursal inactiva: 404 sin decir cual de las dos.
      - El catalogo es el de Ventas en esa sucursal (los de la sucursal mas los
        de la Matriz que no repite por nombre), sin paquetes ni pasteles
        personalizados. No depende del switch «Catálogo» de la tienda en linea.
      - Precio y nombre salen de la base, nunca del navegador.
      - El pedido NO es una venta: queda en kiosk_order (status open) hasta que
        la caja lo cobra en Ventas con «Ticket del kiosco».
      - Doble toque en «Confirmar»: el mismo kiosco con el mismo total, entrega
        y numero de productos en menos de 20 s devuelve el pedido que ya entro.
      - Tope: 120 pedidos por hora por kiosco (el enlace es publico).
      - created_at se escribe con la hora de PHP (la misma con la que Ventas
        decide si el ticket es de hoy). */

if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/../mdl/mdl-order.php';
require_once __DIR__ . '/../mdl/mdl-tienda.php';
require_once __DIR__ . '/../mdl/mdl-kiosco.php';

class PublicKiosk extends mdl {

    use OnlineStore;
    use KioskOrders;

    const ACCENT    = '#7C3AED';
    const MAX_LINES = 40;
    const MAX_QTY   = 99;
    const PER_HOUR  = 120;
    const AGAIN_SEC = 20;

    public function run($opc) {
        try {
            if ($opc === 'getCatalog')    return $this->getCatalog();
            if ($opc === 'addKioskOrder') return $this->addKioskOrder();

            return $this->fail(400, 'Solicitud no válida.');
        } catch (Throwable $e) {
            $this->writeToLog('[ KIOSCO ] :: ' . $e->getMessage());

            return $this->fail(500, 'No pudimos procesar tu pedido. Intenta de nuevo o pide en caja.');
        }
    }

    // -- Catalogo --

    public function getCatalog() {
        $kiosk = $this->kioskFromToken();
        if (isset($kiosk['status'])) return $kiosk;

        $info = $this->kioskInfo($kiosk);

        if ((int) $kiosk['active'] !== 1) {
            return ['status' => 200, 'open' => false, 'kiosk' => $info, 'categories' => [], 'products' => []];
        }

        $categories = [];
        $products   = [];

        foreach ($this->products($kiosk) as $p) {
            $key = (int) $p['category_id'];

            if (!isset($categories[$key])) {
                $categories[$key] = ['id' => $key, 'name' => trim((string) $p['category']) !== '' ? trim($p['category']) : 'Otros', 'icon' => (string) $p['category_icon'], 'count' => 0, 'cover' => ''];
            }

            $categories[$key]['count']++;

            $image = $this->fileUrl($p['image']);

            // La foto de la categoria (barra izquierda): la del primer producto que tenga.
            if ($categories[$key]['cover'] === '' && $image !== '') $categories[$key]['cover'] = $image;

            $products[] = [
                'id'          => (int) $p['id'],
                'name'        => trim((string) $p['name']),
                'description' => trim((string) $p['description']),
                'price'       => round((float) $p['price'], 2),
                'category_id' => $key,
                'image'       => $image
            ];
        }

        return [
            'status'     => 200,
            'open'       => true,
            'kiosk'      => $info,
            'categories' => array_values($categories),
            'products'   => $products
        ];
    }

    // -- Pedido --

    public function addKioskOrder() {
        $kiosk = $this->kioskFromToken();
        if (isset($kiosk['status'])) return $kiosk;

        if ((int) $kiosk['active'] !== 1) return $this->fail(409, 'El kiosco está fuera de servicio. Pide tu orden en caja.');

        // Campo trampa: una persona no lo ve; un robot lo llena.
        if ($this->post('website') !== '') return $this->fail(400, 'No se pudo enviar el pedido.');

        $service = $this->post('service');
        if (!in_array($service, ['here', 'togo'], true)) return $this->fail(422, 'Elige si comes aquí o es para llevar.');

        $raw = json_decode($this->post('lines'), true);

        if (!is_array($raw) || count($raw) === 0) return $this->fail(422, 'Tu orden está vacía.');
        if (count($raw) > self::MAX_LINES)        return $this->fail(422, 'Una orden admite hasta ' . self::MAX_LINES . ' productos distintos.');

        $lines = $this->resolveLines($kiosk, array_values($raw));
        if (isset($lines['status'])) return $lines;

        $total   = $this->linesTotal($lines);
        $kioskId = (int) $kiosk['id'];
        $branch  = (int) $kiosk['branch_id'];

        $again = $this->qRecentKioskOrder($kioskId, date('Y-m-d H:i:s', strtotime('-' . self::AGAIN_SEC . ' seconds')));

        if ($again
            && round((float) $again['total'], 2) === $total
            && (string) $again['service'] === $service
            && (int) $again['lines_count'] === count($lines)) {
            return $this->answer($kiosk, (int) $again['id'], $lines);
        }

        if ($this->qKioskOrdersSince($kioskId, date('Y-m-d H:i:s', strtotime('-1 hour'))) >= self::PER_HOUR) {
            return $this->fail(429, 'El kiosco recibió muchas órdenes en la última hora. Pide tu orden en caja.');
        }

        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);

        $id = $this->transaction(function () use ($kioskId, $branch, $service, $lines, $total, $ip) {
            // Con los kioscos de la sucursal apartados: dos pantallas no sacan el mismo numero.
            $this->qLockBranchKiosks($branch);

            $number = $this->qNextCallNumber($branch, date('Y-m-d 00:00:00'));

            $this->must($this->qCreateKioskOrder([
                'values' => ['kiosk_id', 'branch_id', 'call_number', 'service', 'status', 'total', 'ip', 'created_at'],
                'data'   => [$kioskId, $branch, $number, $service, 'open', $total, $ip, date('Y-m-d H:i:s')]
            ]), 'addKioskOrder');

            $id = $this->qLastInsertId();
            if ($id <= 0) throw new RuntimeException('addKioskOrder: sin id');

            foreach ($lines as $line) {
                $this->must($this->qCreateKioskLine([
                    'values' => ['kiosk_order_id', 'product_id', 'name', 'price', 'quantity'],
                    'data'   => [$id, $line['product_id'], $line['name'], $line['price'], $line['quantity']]
                ]), 'addKioskOrder linea');
            }

            return $id;
        });

        return $this->answer($kiosk, $id, $lines);
    }

    // Lo que imprime el kiosco: numero de llamado, folio K, renglones y total.
    private function answer($kiosk, $id, $lines) {
        $o = $this->qKioskOrderBrief($id);

        return [
            'status'  => 200,
            'message' => 'Orden recibida.',
            'order'   => [
                'id'          => (int) $id,
                'folio'       => 'K' . $id,
                'call_number' => $o ? (int) $o['call_number'] : 0,
                'service'     => $o ? (string) $o['service'] : '',
                'total'       => $o ? round((float) $o['total'], 2) : $this->linesTotal($lines),
                'time'        => $o ? $this->hour12(substr((string) $o['created_at'], 11, 8)) : '',
                'date'        => $o ? date('d/m/Y', strtotime((string) $o['created_at'])) : date('d/m/Y'),
                'lines'       => array_map(fn ($l) => [
                    'name'     => $l['name'],
                    'quantity' => $l['quantity'],
                    'amount'   => round($l['price'] * $l['quantity'], 2)
                ], $lines)
            ]
        ];
    }

    // -- Validacion --

    private function kioskFromToken() {
        $token = strtolower($this->post('k'));

        if (!preg_match('/^[a-f0-9]{16}$/', $token)) return $this->fail(404, 'Este kiosco no es válido.');

        $kiosk = $this->qKioskByToken($token);

        return $kiosk ?: $this->fail(404, 'Este kiosco no es válido.');
    }

    // Cada renglon contra el catalogo de hoy. Repetidos se suman.
    private function resolveLines($kiosk, array $raw) {
        $catalog = [];

        foreach ($this->products($kiosk) as $p) $catalog[(int) $p['id']] = $p;

        $merged = [];

        foreach ($raw as $item) {
            $id  = is_array($item) && isset($item['id']) ? (int) $item['id'] : 0;
            $qty = is_array($item) && isset($item['qty']) ? $item['qty'] : null;

            if ($id <= 0 || !preg_match('/^\d{1,2}$/', (string) $qty) || (int) $qty < 1) {
                return $this->fail(422, 'Revisa las cantidades de tu orden.');
            }

            if (!isset($catalog[$id])) {
                return $this->fail(409, 'Un producto de tu orden ya no está disponible. Quítalo e intenta otra vez.');
            }

            $merged[$id] = ($merged[$id] ?? 0) + (int) $qty;
        }

        $lines = [];

        foreach ($merged as $id => $qty) {
            if ($qty > self::MAX_QTY) return $this->fail(422, 'Pide hasta ' . self::MAX_QTY . ' piezas de un mismo producto.');

            $lines[] = [
                'product_id' => $id,
                'name'       => trim((string) $catalog[$id]['name']),
                'price'      => round((float) $catalog[$id]['price'], 2),
                'quantity'   => $qty
            ];
        }

        return $lines;
    }

    // -- Consultas --

    private function products($kiosk) {
        $company = (int) $kiosk['company_id'];
        $branch  = (int) $kiosk['branch_id'];
        $main    = $this->qFirstBranch($company);

        return $this->qStoreProducts($company, $branch, $main ? (int) $main['id'] : $branch, false);
    }

    // -- Formato --

    private function kioskInfo($k) {
        $logo = trim((string) $k['branch_logo']) !== '' ? $k['branch_logo'] : $k['company_logo'];
        $name = trim((string) $k['title']) !== '' ? trim($k['title']) : (trim((string) $k['company']) !== '' ? trim($k['company']) : trim((string) $k['branch']));

        return [
            'name'   => $name,
            'branch' => trim((string) $k['branch']),
            'kiosk'  => trim((string) $k['name']),
            'logo'   => $this->fileUrl($logo),
            'accent' => preg_match('/^#[0-9A-F]{6}$/i', (string) $k['accent']) ? strtoupper($k['accent']) : self::ACCENT
        ];
    }

    // Rutas guardadas relativas a la raiz del sitio («pro_files/...», «alpha_files/...»).
    private function fileUrl($path) {
        $path = trim((string) $path);

        if ($path === '') return '';
        if (preg_match('#^https?://#i', $path)) return $path;

        return '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));
    }

    private function linesTotal(array $lines) {
        $total = 0;

        foreach ($lines as $line) $total += $line['price'] * $line['quantity'];

        return round($total, 2);
    }

    private function hour12($time) {
        $stamp = strtotime('2000-01-01 ' . $time);

        return $stamp ? date('g:i A', $stamp) : '';
    }

    // -- Ayudantes --

    private function post($key, $default = '') {
        return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
    }

    private function fail($status, $message) {
        return ['status' => $status, 'message' => $message];
    }

    private function must($result, $what) {
        if ($result !== true) {
            throw new RuntimeException($what . ': ' . (is_string($result) ? $result : 'sin respuesta de la base'));
        }

        return true;
    }
}

// -- Respuesta --

header('Content-Type: application/json; charset=utf-8');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    exit(json_encode(['status' => 405, 'message' => 'Solicitud no válida.']));
}

echo json_encode((new PublicKiosk())->run((string) $_POST['opc']), JSON_UNESCAPED_UNICODE);
