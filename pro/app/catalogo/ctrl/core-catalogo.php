<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
require_once __DIR__ . '/../../../core/security/_Permission.php';
require_once __DIR__ . '/../mdl/mdl-catalogo.php';
require_once __DIR__ . '/../../inventarios/mdl/trait-ficha-inventario.php';

/*  Base de los ctrl del Catalogo de venta: una pestaña = un ctrl que extiende esta clase.

    Permission::dispatch solo ejecuta los metodos declarados en la clase ctrl de
    cada archivo. Por eso aqui todo es protected y las operaciones (ls*, get*,
    add*, edit*, status*) se escriben publicas en cada ctrl.

    Ojo: dispatch valida la seccion 'catalogo', no cada accion. Quien entra a la
    seccion puede hacer todas las operaciones.

    FichaInventario: la sección Inventario de la ficha del producto (área,
    mínimo, máximo, lotes). La misma que usan el Catálogo de insumos y Stock. */
class core extends mdl {

    use FichaInventario;

    private $scopeCache = null;
    private $mainCache  = null;

    // -- Empresa y sucursal --

    /*  root entra sin empresa ni sucursal (0): trabaja con la primera empresa y
        su primera sucursal activa. La sucursal de la sesion solo cuenta si es de
        esa empresa y sigue activa. */
    protected function scope() {
        if ($this->scopeCache !== null) return $this->scopeCache;

        $sessionCompany = isset($_SESSION['company_id']) ? (int) $_SESSION['company_id'] : 0;
        $sessionBranch  = isset($_SESSION['branch_id'])  ? (int) $_SESSION['branch_id']  : 0;

        $company   = $sessionCompany > 0 ? $this->qCompany($sessionCompany) : $this->qFirstCompany();
        $companyId = $company ? (int) $company['id'] : 0;
        $branch    = null;

        if ($companyId > 0 && $sessionBranch > 0) {
            $candidate = $this->qBranch($sessionBranch);

            if ($candidate && (int) $candidate['company_id'] === $companyId) $branch = $candidate;
        }

        if ($branch === null && $companyId > 0) $branch = $this->qFirstBranch($companyId);

        $this->scopeCache = [
            'company_id' => $companyId,
            'company'    => $company ? $company['name'] : '',
            'branch_id'  => $branch ? (int) $branch['id'] : 0,
            'branch'     => $branch ? $branch['name'] : ''
        ];

        return $this->scopeCache;
    }

    protected function companyId() {
        return $this->scope()['company_id'];
    }

    protected function branchId() {
        return $this->scope()['branch_id'];
    }

    /*  Matriz = la primera sucursal activa de la empresa (decision F, 13/11/2026).
        Es convencion, la base no la marca. Igual que mainBranchId() de Pedidos:
        sus productos los venden todas las sucursales que no tengan uno propio
        con el mismo nombre. */
    protected function mainBranch() {
        if ($this->mainCache === null) {
            $this->mainCache = $this->companyId() > 0 ? ($this->qFirstBranch($this->companyId()) ?: []) : [];
        }

        return $this->mainCache;
    }

    protected function mainBranchId() {
        return isset($this->mainBranch()['id']) ? (int) $this->mainBranch()['id'] : 0;
    }

    protected function isMainBranch() {
        return $this->branchId() > 0 && $this->branchId() === $this->mainBranchId();
    }

    // Llevan 'row' para que una tabla pinte vacio en vez de quedarse cargando.
    protected function needCompany() {
        if ($this->companyId() > 0) return null;

        return ['status' => 409, 'message' => 'No hay una empresa activa para el catálogo.', 'row' => []];
    }

    protected function needBranch() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        if ($this->branchId() > 0) return null;

        return ['status' => 409, 'message' => 'La empresa no tiene una sucursal activa.', 'row' => []];
    }

    // -- Plantillas (company_id NULL) --

    protected function isTemplate($row) {
        return $row && $row['company_id'] === null;
    }

    protected function lockedTemplate() {
        return $this->fail(409, 'Es una plantilla de Huubie: la ven todas las empresas y no se edita.');
    }

    /*  Cómo pregunta el grupo al capturar el pedido, con la misma regla de
        Pedidos (isMultiple en pro/app/order/ctrl/core-order.php):
        is_extra = 1 o un nombre que dice "decoraci" = varias con cantidad;
        lo demás = una sola. */
    protected function groupMultiple($isExtra, $name) {
        if ((int) $isExtra === 1) return true;

        return mb_stripos((string) $name, 'decoraci', 0, 'UTF-8') !== false;
    }

    // -- Respuestas --

    protected function ok($message, $extra = []) {
        return array_merge(['status' => 200, 'message' => $message], $extra);
    }

    protected function fail($status, $message) {
        return ['status' => $status, 'message' => $message];
    }

    // $what completa la frase: 'una categoría con ese nombre'.
    protected function duplicated($row, $what) {
        $hint = (int) $row['active'] === 0 ? ' Está en el filtro «Inactivos».' : '';

        return $this->fail(409, "Ya existe {$what}.{$hint}");
    }

    // dispatch no atrapa excepciones: sin esto el cliente recibiria un 500 vacio.
    protected function attempt(callable $fn, $message) {
        try {
            return $fn();
        } catch (Throwable $e) {
            $this->writeToLog('[ CATALOGO ] :: ' . $e->getMessage());

            return $this->fail(500, $message);
        }
    }

    // _Insert, _Update y _CUD avisan con un string o false; aqui se vuelve excepcion.
    protected function must($result, $what) {
        if ($result !== true) {
            throw new RuntimeException($what . ': ' . (is_string($result) ? $result : 'sin respuesta de la base'));
        }

        return true;
    }

    // -- Lectura del POST --

    protected function post($key, $default = '') {
        return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
    }

    // Nombre de cualquier cosa del catálogo, ya con mayúsculas parejas (ver catalogName()).
    protected function nameInput($key = 'name') {
        return catalogName($this->post($key));
    }

    protected function postId($key = 'id') {
        return (int) $this->post($key, '0');
    }

    protected function flag($key) {
        return in_array(strtolower($this->post($key)), ['1', 'true', 'on'], true) ? 1 : 0;
    }

    protected function activeFilter() {
        return $this->post('active', '1') === '0' ? 0 : 1;
    }

    protected function textOrNull($key) {
        $value = $this->post($key);

        return $value === '' ? null : $value;
    }

    protected function tooLong($value, $max) {
        return $value !== null && mb_strlen($value, 'UTF-8') > $max;
    }

    // Monto >= 0. Vacio = $default. Invalido o negativo = null.
    protected function amount($key, $default = 0, $decimals = 2) {
        $raw = str_replace(['$', ',', ' '], '', $this->post($key));

        if ($raw === '') return $default;
        if (!preg_match('/^(\d+(\.\d*)?|\.\d+)$/', $raw)) return null;

        return round((float) $raw, $decimals);
    }

    // De 0 a 100. Invalido o mayor a 100 = null.
    protected function percent($key, $default = 0) {
        $value = $this->amount($key, $default);

        return ($value === null || $value > 100) ? null : $value;
    }

    // 'Cortesía Mesa' -> 'CORTESIA_MESA'. Vacio = null.
    protected function code($key) {
        $value = mb_strtoupper($this->post($key), 'UTF-8');
        $value = strtr($value, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);
        $value = preg_replace('/\s+/', '_', $value);
        $value = preg_replace('/[^A-Z0-9_]/', '', $value);

        return $value === '' ? null : $value;
    }

    protected function intOrNull($key) {
        $value = $this->post($key);

        return preg_match('/^-?\d+$/', $value) ? (int) $value : null;
    }

    // Un select sin eleccion llega como '' o '0'.
    protected function selectOrNull($key) {
        $value = $this->post($key);

        return ($value === '' || $value === '0') ? null : (int) $value;
    }

    // Arreglo mandado como JSON. Lo que no sea arreglo = null.
    protected function postedJson($key) {
        $value = json_decode($this->post($key), true);

        return is_array($value) ? $value : null;
    }

    // -- Catalogos fijos --

    protected function statusFilter() {
        return [
            ['id' => '1', 'valor' => 'Activos'],
            ['id' => '0', 'valor' => 'Inactivos']
        ];
    }

    protected function paymentKinds() {
        return [
            ['id' => 'efectivo',      'valor' => 'Efectivo'],
            ['id' => 'tarjeta',       'valor' => 'Tarjeta'],
            ['id' => 'transferencia', 'valor' => 'Transferencia'],
            ['id' => 'vales',         'valor' => 'Vales'],
            ['id' => 'puntos',        'valor' => 'Puntos']
        ];
    }

    // -- Validaciones compartidas --

    // null si la categoría sirve; si no, la respuesta de error. $keepId: la que ya tenía (se acepta inactiva).
    protected function categoryProblem($categoryId, $keepId = 0) {
        if ($categoryId === null) return null;

        // La que ya tenía se queda aunque sea de la Matriz (la sucursal no la puede elegir de nuevo).
        if ((int) $keepId > 0 && $categoryId === (int) $keepId) return null;

        $category = $this->qGetCategory($categoryId, $this->branchId());

        if (!$category) return $this->fail(400, 'La categoría elegida no existe.');

        if ((int) $category['active'] === 0 && (int) $category['id'] !== (int) $keepId) {
            return $this->fail(409, 'La categoría elegida está inactiva. Actívala o elige otra.');
        }

        return null;
    }

    // Productos, servicios y paquetes no repiten nombre en la sucursal. $tab: 'products' o 'bundles', la pestaña que pregunta.
    protected function nameTaken($dup, $tab) {
        $what  = $dup['kind'] === 'bundle' ? 'un paquete' : ($dup['kind'] === 'service' ? 'un servicio' : 'un producto');
        $owner = $dup['kind'] === 'bundle' ? 'bundles' : 'products';
        $what .= ' con ese nombre';

        if ($owner !== $tab) $what .= $owner === 'bundles' ? ' en la pestaña Paquetes' : ' en la pestaña Productos';

        return $this->duplicated($dup, $what);
    }

    // -- Foto (productos y paquetes) --
    /*  Viaja como dataURL en el campo de texto image_b64 (ya achicada en el
        navegador); image_remove = 1 la quita. Si no se toca, los dos llegan vacíos
        y la foto se queda. Se guarda junto a las de Pedidos, relativa a la raíz del
        sitio como las de alpha: la tabla la pinta con «/» delante.
        $folder: la carpeta de la pestaña ('productos' o 'paquetes'). */

    const PHOTO_MAX = 5242880;

    // ['b64' => dataURL o '', 'remove' => bool], o la respuesta de error.
    protected function photoInput() {
        $b64 = isset($_POST['image_b64']) ? (string) $_POST['image_b64'] : '';

        if ($b64 !== '' && !$this->decodePhoto($b64)) {
            return $this->fail(400, 'La foto debe ser una imagen JPG, PNG o WEBP de hasta 5 MB.');
        }

        return ['b64' => $b64, 'remove' => $this->flag('image_remove') === 1];
    }

    // La extensión sale de lo que trae el archivo por dentro, no de lo que dice el dataURL.
    protected function decodePhoto($b64) {
        if (!preg_match('#^data:image/[a-z0-9.+-]+;base64,#i', $b64)) return null;

        $data = base64_decode(substr($b64, strpos($b64, ',') + 1), true);

        if ($data === false || strlen($data) > self::PHOTO_MAX) return null;

        $info = @getimagesizefromstring($data);
        $ext  = $info ? ([IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_WEBP => 'webp'][$info[2]] ?? null) : null;

        return $ext ? ['ext' => $ext, 'data' => $data] : null;
    }

    // Foto nueva: su ruta. Quitar: null. Sin cambios: la que ya tenía.
    protected function nextPhoto($id, $photo, $currentPath, $folder = 'productos') {
        if ($photo['b64'] !== '') return $this->writePhoto($id, $photo['b64'], $folder);
        if ($photo['remove'])     return null;

        return $currentPath;
    }

    // El nombre cambia en cada foto para que el navegador no siga mostrando la anterior.
    protected function writePhoto($id, $b64, $folder = 'productos') {
        $image  = $this->decodePhoto($b64);
        $folder = 'pro_files/' . $this->companyId() . '/' . $this->branchId() . '/catalogo/' . $folder . '/';
        $disk   = $this->diskPath($folder);

        if (!$image) throw new RuntimeException('writePhoto: foto inválida');

        if (!is_dir($disk) && !@mkdir($disk, 0775, true) && !is_dir($disk)) {
            throw new RuntimeException('writePhoto: no se pudo crear ' . $disk);
        }

        $name = (int) $id . '_' . bin2hex(random_bytes(6)) . '.' . $image['ext'];

        if (@file_put_contents($disk . $name, $image['data']) === false) {
            throw new RuntimeException('writePhoto: no se pudo escribir ' . $disk . $name);
        }

        return $folder . $name;
    }

    /*  Borra del disco la foto que dejó de usar. Solo las de pro: las de alpha no
        se tocan. Y solo si ningún otro producto la usa: la copia de «Hacer propio»
        comparte la de la Matriz. */
    protected function dropPhoto($path, $id) {
        $path = trim((string) $path);

        if (strpos($path, 'pro_files/') !== 0 || strpos($path, '..') !== false) return;
        if ($this->qCountProductsWithImage($path, $id) > 0) return;

        $file = $this->diskPath($path);

        if (is_file($file)) @unlink($file);
    }

    protected function diskPath($relative) {
        $root = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT']) : '';

        return rtrim($root, '/') . '/' . $relative;
    }

    /*  Sin foto: el cuadro vacío con $icon (pastel en productos, regalo en
        paquetes). Las rutas son 'alpha_files/<empresa>/...' con espacios y
        acentos: cada tramo va codificado. Si la copia local no la tiene,
        productPhotoError() (catalogo.js) la busca en producción y, si tampoco
        está, deja el mismo cuadro vacío. */
    protected function productPhoto($path, $icon = 'icon-birthday') {
        $path  = trim((string) $path);
        $empty = '<div class="cp-foto cp-foto-vacia"><i class="' . h($icon) . '"></i></div>';

        if ($path === '') return $empty;

        $src = preg_match('#^https?://#i', $path)
            ? $path
            : '/' . implode('/', array_map('rawurlencode', explode('/', ltrim($path, '/'))));

        return '<img src="' . h($src) . '" alt="" loading="lazy" class="cp-foto" data-icon="' . h($icon) . '" onerror="productPhotoError(this)">';
    }

    // -- Ícono de categoría --

    /*  Íconos que se pueden elegir: nombre Lucide => [etiqueta, trazos SVG].
        Lista fija: el POS los pinta con Lucide y la tienda en línea con sus
        propios trazos (ICONS de order/src/js/pedir.js); uno nuevo aquí también
        va allá. Trazos copiados de pro/assets/plugins/lucide/lucide.min.js.
        Los usan Categorías (elegir) y Productos (cuadro sin foto). */
    protected function categoryIcons() {
        return [
            'cake'           => ['Pastel', '<path d="M20 21v-8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8"/><path d="M4 16s.5-1 2-1 2.5 2 4 2 2.5-2 4-2 2.5 2 4 2 2-1 2-1"/><path d="M2 21h20"/><path d="M7 8v3"/><path d="M12 8v3"/><path d="M17 8v3"/><path d="M7 4h.01"/><path d="M12 4h.01"/><path d="M17 4h.01"/>'],
            'cake-slice'     => ['Rebanada', '<path d="M16 13H3"/><path d="M16 17H3"/><path d="m7.2 7.9-3.388 2.5A2 2 0 0 0 3 12.01V20a1 1 0 0 0 1 1h16a1 1 0 0 0 1-1v-8.654c0-2-2.44-6.026-6.44-8.026a1 1 0 0 0-1.082.057L10.4 5.6"/><circle cx="9" cy="7" r="2"/>'],
            'cookie'         => ['Galleta', '<path d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5"/><path d="M8.5 8.5v.01"/><path d="M16 15.5v.01"/><path d="M12 12v.01"/><path d="M11 17v.01"/><path d="M7 14v.01"/>'],
            'croissant'      => ['Pan', '<path d="M10.2 18H4.774a1.5 1.5 0 0 1-1.352-.97 11 11 0 0 1 .132-6.487"/><path d="M18 10.2V4.774a1.5 1.5 0 0 0-.97-1.352 11 11 0 0 0-6.486.132"/><path d="M18 5a4 3 0 0 1 4 3 2 2 0 0 1-2 2 10 10 0 0 0-5.139 1.42"/><path d="M5 18a3 4 0 0 0 3 4 2 2 0 0 0 2-2 10 10 0 0 1 1.42-5.14"/><path d="M8.709 2.554a10 10 0 0 0-6.155 6.155 1.5 1.5 0 0 0 .676 1.626l9.807 5.42a2 2 0 0 0 2.718-2.718l-5.42-9.807a1.5 1.5 0 0 0-1.626-.676"/>'],
            'donut'          => ['Dona', '<path d="M20.5 10a2.5 2.5 0 0 1-2.4-3H18a2.95 2.95 0 0 1-2.6-4.4 10 10 0 1 0 6.3 7.1c-.3.2-.8.3-1.2.3"/><circle cx="12" cy="12" r="3"/>'],
            'torus'          => ['Rosca', '<ellipse cx="12" cy="11" rx="3" ry="2"/><ellipse cx="12" cy="12.5" rx="10" ry="8.5"/>'],
            'wheat'          => ['Integral', '<path d="M2 22 16 8"/><path d="M3.47 12.53 5 11l1.53 1.53a3.5 3.5 0 0 1 0 4.94L5 19l-1.53-1.53a3.5 3.5 0 0 1 0-4.94Z"/><path d="M7.47 8.53 9 7l1.53 1.53a3.5 3.5 0 0 1 0 4.94L9 15l-1.53-1.53a3.5 3.5 0 0 1 0-4.94Z"/><path d="M11.47 4.53 13 3l1.53 1.53a3.5 3.5 0 0 1 0 4.94L13 11l-1.53-1.53a3.5 3.5 0 0 1 0-4.94Z"/><path d="M20 2h2v2a4 4 0 0 1-4 4h-2V6a4 4 0 0 1 4-4Z"/><path d="M11.47 17.47 13 19l-1.53 1.53a3.5 3.5 0 0 1-4.94 0L5 19l1.53-1.53a3.5 3.5 0 0 1 4.94 0Z"/><path d="M15.47 13.47 17 15l-1.53 1.53a3.5 3.5 0 0 1-4.94 0L9 15l1.53-1.53a3.5 3.5 0 0 1 4.94 0Z"/><path d="M19.47 9.47 21 11l-1.53 1.53a3.5 3.5 0 0 1-4.94 0L13 11l1.53-1.53a3.5 3.5 0 0 1 4.94 0Z"/>'],
            'dessert'        => ['Postre', '<path d="M10.162 3.167A10 10 0 0 0 2 13a2 2 0 0 0 4 0v-1a2 2 0 0 1 4 0v4a2 2 0 0 0 4 0v-4a2 2 0 0 1 4 0v1a2 2 0 0 0 4-.006 10 10 0 0 0-8.161-9.826"/><path d="M20.804 14.869a9 9 0 0 1-17.608 0"/><circle cx="12" cy="4" r="2"/>'],
            'candy'          => ['Dulce', '<path d="M10 7v10.9"/><path d="M14 6.1V17"/><path d="M16 7V3a1 1 0 0 1 1.707-.707 2.5 2.5 0 0 0 2.152.717 1 1 0 0 1 1.131 1.131 2.5 2.5 0 0 0 .717 2.152A1 1 0 0 1 21 8h-4"/><path d="M16.536 7.465a5 5 0 0 0-7.072 0l-2 2a5 5 0 0 0 0 7.07 5 5 0 0 0 7.072 0l2-2a5 5 0 0 0 0-7.07"/><path d="M8 17v4a1 1 0 0 1-1.707.707 2.5 2.5 0 0 0-2.152-.717 1 1 0 0 1-1.131-1.131 2.5 2.5 0 0 0-.717-2.152A1 1 0 0 1 3 16h4"/>'],
            'lollipop'       => ['Paleta de dulce', '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/><path d="M11 11a2 2 0 0 0 4 0 4 4 0 0 0-8 0 6 6 0 0 0 12 0"/>'],
            'bean'           => ['Chocolate', '<path d="M10.165 6.598C9.954 7.478 9.64 8.36 9 9c-.64.64-1.521.954-2.402 1.165A6 6 0 0 0 8 22c7.732 0 14-6.268 14-14a6 6 0 0 0-11.835-1.402Z"/><path d="M5.341 10.62a4 4 0 1 0 5.279-5.28"/>'],
            'ice-cream-cone' => ['Helado', '<path d="m7 11 4.08 10.35a1 1 0 0 0 1.84 0L17 11"/><path d="M17 7A5 5 0 0 0 7 7"/><path d="M17 7a2 2 0 0 1 0 4H7a2 2 0 0 1 0-4"/>'],
            'ice-cream-bowl' => ['Copa de helado', '<path d="M12 17c5 0 8-2.69 8-6H4c0 3.31 3 6 8 6m-4 4h8m-4-3v3M5.14 11a3.5 3.5 0 1 1 6.71 0"/><path d="M12.14 11a3.5 3.5 0 1 1 6.71 0"/><path d="M15.5 6.5a3.5 3.5 0 1 0-7 0"/>'],
            'popsicle'       => ['Paleta helada', '<path d="M18.6 14.4c.8-.8.8-2 0-2.8l-8.1-8.1a4.95 4.95 0 1 0-7.1 7.1l8.1 8.1c.9.7 2.1.7 2.9-.1Z"/><path d="m22 22-5.5-5.5"/>'],
            'cherry'         => ['Cereza', '<path d="M2 17a5 5 0 0 0 10 0c0-2.76-2.5-5-5-3-2.5-2-5 .24-5 3Z"/><path d="M12 17a5 5 0 0 0 10 0c0-2.76-2.5-5-5-3-2.5-2-5 .24-5 3Z"/><path d="M7 14c3.22-2.91 4.29-8.75 5-12 1.66 2.38 4.94 9 5 12"/><path d="M22 9c-4.29 0-7.14-2.33-10-7 5.71 0 10 4.67 10 7Z"/>'],
            'apple'          => ['Fruta', '<path d="M12 6.528V3a1 1 0 0 1 1-1h0"/><path d="M18.237 21A15 15 0 0 0 22 11a6 6 0 0 0-10-4.472A6 6 0 0 0 2 11a15.1 15.1 0 0 0 3.763 10 3 3 0 0 0 3.648.648 5.5 5.5 0 0 1 5.178 0A3 3 0 0 0 18.237 21"/>'],
            'citrus'         => ['Cítrico', '<path d="M21.66 17.67a1.08 1.08 0 0 1-.04 1.6A12 12 0 0 1 4.73 2.38a1.1 1.1 0 0 1 1.61-.04z"/><path d="M19.65 15.66A8 8 0 0 1 8.35 4.34"/><path d="m14 10-5.5 5.5"/><path d="M14 17.85V10H6.15"/>'],
            'leaf'           => ['Natural', '<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>'],
            'milk'           => ['Lácteos', '<path d="M8 2h8"/><path d="M9 2v2.789a4 4 0 0 1-.672 2.219l-.656.984A4 4 0 0 0 7 10.212V20a2 2 0 0 0 2 2h6a2 2 0 0 0 2-2v-9.789a4 4 0 0 0-.672-2.219l-.656-.984A4 4 0 0 1 15 4.788V2"/><path d="M7 15a6.472 6.472 0 0 1 5 0 6.47 6.47 0 0 0 5 0"/>'],
            'sandwich'       => ['Bocadillo', '<path d="m2.37 11.223 8.372-6.777a2 2 0 0 1 2.516 0l8.371 6.777"/><path d="M21 15a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1h-5.25"/><path d="M3 15a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1h9"/><path d="m6.67 15 6.13 4.6a2 2 0 0 0 2.8-.4l3.15-4.2"/><rect width="20" height="4" x="2" y="11" rx="1"/>'],
            'pizza'          => ['Pizza', '<path d="m12 14-1 1"/><path d="m13.75 18.25-1.25 1.42"/><path d="M17.775 5.654a15.68 15.68 0 0 0-12.121 12.12"/><path d="M18.8 9.3a1 1 0 0 0 2.1 7.7"/><path d="M21.964 20.732a1 1 0 0 1-1.232 1.232l-18-5a1 1 0 0 1-.695-1.232A19.68 19.68 0 0 1 15.732 2.037a1 1 0 0 1 1.232.695z"/>'],
            'hamburger'      => ['Hamburguesa', '<path d="M12 16H4a2 2 0 1 1 0-4h16a2 2 0 1 1 0 4h-4.25"/><path d="M5 12a2 2 0 0 1-2-2 9 7 0 0 1 18 0 2 2 0 0 1-2 2"/><path d="M5 16a2 2 0 0 0-2 2 3 3 0 0 0 3 3h12a3 3 0 0 0 3-3 2 2 0 0 0-2-2q0 0 0 0"/><path d="m6.67 12 6.13 4.6a2 2 0 0 0 2.8-.4l3.15-4.2"/>'],
            'utensils'       => ['Platillo', '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>'],
            'chef-hat'       => ['Especialidad', '<path d="M17 21a1 1 0 0 0 1-1v-5.35c0-.457.316-.844.727-1.041a4 4 0 0 0-2.134-7.589 5 5 0 0 0-9.186 0 4 4 0 0 0-2.134 7.588c.411.198.727.585.727 1.041V20a1 1 0 0 0 1 1Z"/><path d="M6 17h12"/>'],
            'egg-fried'      => ['Desayuno', '<circle cx="11.5" cy="12.5" r="3.5"/><path d="M3 8c0-3.5 2.5-6 6.5-6 5 0 4.83 3 7.5 5s5 2 5 6c0 4.5-2.5 6.5-7 6.5-2.5 0-2.5 2.5-6 2.5s-7-2-7-5.5c0-3 1.5-3 1.5-5C3.5 10 3 9 3 8Z"/>'],
            'salad'          => ['Ensalada', '<path d="M7 21h10"/><path d="M12 21a9 9 0 0 0 9-9H3a9 9 0 0 0 9 9Z"/><path d="M11.38 12a2.4 2.4 0 0 1-.4-4.77 2.4 2.4 0 0 1 3.2-2.77 2.4 2.4 0 0 1 3.47-.63 2.4 2.4 0 0 1 3.37 3.37 2.4 2.4 0 0 1-1.1 3.7 2.51 2.51 0 0 1 .03 1.1"/><path d="m13 12 4-4"/><path d="M10.9 7.25A3.99 3.99 0 0 0 4 10c0 .73.2 1.41.54 2"/>'],
            'soup'           => ['Sopa', '<path d="M12 21a9 9 0 0 0 9-9H3a9 9 0 0 0 9 9Z"/><path d="M7 21h10"/><path d="M19.5 12 22 6"/><path d="M16.25 3c.27.1.8.53.75 1.36-.06.83-.93 1.2-1 2.02-.05.78.34 1.24.73 1.62"/><path d="M11.25 3c.27.1.8.53.74 1.36-.05.83-.93 1.2-.98 2.02-.06.78.33 1.24.72 1.62"/><path d="M6.25 3c.27.1.8.53.75 1.36-.06.83-.93 1.2-1 2.02-.05.78.34 1.24.74 1.62"/>'],
            'drumstick'      => ['Pollo', '<path d="M15.4 15.63a7.875 6 135 1 1 6.23-6.23 4.5 3.43 135 0 0-6.23 6.23"/><path d="m8.29 12.71-2.6 2.6a2.5 2.5 0 1 0-1.65 4.65A2.5 2.5 0 1 0 8.7 18.3l2.59-2.59"/>'],
            'beef'           => ['Carne', '<path d="M16.4 13.7A6.5 6.5 0 1 0 6.28 6.6c-1.1 3.13-.78 3.9-3.18 6.08A3 3 0 0 0 5 18c4 0 8.4-1.8 11.4-4.3"/><path d="m18.5 6 2.19 4.5a6.48 6.48 0 0 1-2.29 7.2C15.4 20.2 11 22 7 22a3 3 0 0 1-2.68-1.66L2.4 16.5"/><circle cx="12.5" cy="8.5" r="2.5"/>'],
            'fish'           => ['Pescado', '<path d="M6.5 12c.94-3.46 4.94-6 8.5-6 3.56 0 6.06 2.54 7 6-.94 3.47-3.44 6-7 6s-7.56-2.53-8.5-6Z"/><path d="M18 12v.5"/><path d="M16 17.93a9.77 9.77 0 0 1 0-11.86"/><path d="M7 10.67C7 8 5.58 5.97 2.73 5.5c-1 1.5-1 5 .23 6.5-1.24 1.5-1.24 5-.23 6.5C5.58 18.03 7 16 7 13.33"/><path d="M10.46 7.26C10.2 5.88 9.17 4.24 8 3h5.8a2 2 0 0 1 1.98 1.67l.23 1.4"/><path d="m16.01 17.93-.23 1.4A2 2 0 0 1 13.8 21H9.5a5.96 5.96 0 0 0 1.49-3.98"/>'],
            'popcorn'        => ['Botana', '<path d="M18 8a2 2 0 0 0 0-4 2 2 0 0 0-4 0 2 2 0 0 0-4 0 2 2 0 0 0-4 0 2 2 0 0 0 0 4"/><path d="M10 22 9 8"/><path d="m14 22 1-14"/><path d="M20 8c.5 0 .9.4.8 1l-2.6 12c-.1.5-.7 1-1.2 1H7c-.6 0-1.1-.4-1.2-1L3.2 9c-.1-.6.3-1 .8-1Z"/>'],
            'coffee'         => ['Café', '<path d="M10 2v2"/><path d="M14 2v2"/><path d="M16 8a1 1 0 0 1 1 1v8a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V9a1 1 0 0 1 1-1h14a4 4 0 1 1 0 8h-1"/><path d="M6 2v2"/>'],
            'cup-soda'       => ['Bebida', '<path d="m6 8 1.75 12.28a2 2 0 0 0 2 1.72h4.54a2 2 0 0 0 2-1.72L18 8"/><path d="M5 8h14"/><path d="M7 15a6.47 6.47 0 0 1 5 0 6.47 6.47 0 0 0 5 0"/><path d="m12 8 1-6h2"/>'],
            'glass-water'    => ['Agua', '<path d="M5.116 4.104A1 1 0 0 1 6.11 3h11.78a1 1 0 0 1 .994 1.105L17.19 20.21A2 2 0 0 1 15.2 22H8.8a2 2 0 0 1-2-1.79z"/><path d="M6 12a5 5 0 0 1 6 0 5 5 0 0 0 6 0"/>'],
            'wine'           => ['Vino', '<path d="M8 22h8"/><path d="M7 10h10"/><path d="M12 15v7"/><path d="M12 15a5 5 0 0 0 5-5c0-2-.5-4-2-8H9c-1.5 4-2 6-2 8a5 5 0 0 0 5 5Z"/>'],
            'beer'           => ['Cerveza', '<path d="M17 11h1a3 3 0 0 1 0 6h-1"/><path d="M9 12v6"/><path d="M13 12v6"/><path d="M14 7.5c-1 0-1.44.5-3 .5s-2-.5-3-.5-1.72.5-2.5.5a2.5 2.5 0 0 1 0-5c.78 0 1.57.5 2.5.5S9.44 2 11 2s2 1.5 3 1.5 1.72-.5 2.5-.5a2.5 2.5 0 0 1 0 5c-.78 0-1.5-.5-2.5-.5Z"/><path d="M5 8v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2V8"/>'],
            'martini'        => ['Coctel', '<path d="M8 22h8"/><path d="M12 11v11"/><path d="m19 3-7 8-7-8Z"/>'],
            'party-popper'   => ['Fiesta', '<path d="M5.8 11.3 2 22l10.7-3.79"/><path d="M4 3h.01"/><path d="M22 8h.01"/><path d="M15 2h.01"/><path d="M22 20h.01"/><path d="m22 2-2.24.75a2.9 2.9 0 0 0-1.96 3.12c.1.86-.57 1.63-1.45 1.63h-.38c-.86 0-1.6.6-1.76 1.44L14 10"/><path d="m22 13-.82-.33c-.86-.34-1.82.2-1.98 1.11c-.11.7-.72 1.22-1.43 1.22H17"/><path d="m11 2 .33.82c.34.86-.2 1.82-1.11 1.98C9.52 4.9 9 5.52 9 6.23V7"/><path d="M11 13c1.93 1.93 2.83 4.17 2 5-.83.83-3.07-.07-5-2-1.93-1.93-2.83-4.17-2-5 .83-.83 3.07.07 5 2Z"/>'],
            'balloon'        => ['Globos', '<path d="M12 16v1a2 2 0 0 0 2 2h1a2 2 0 0 1 2 2v1"/><path d="M12 6a2 2 0 0 1 2 2"/><path d="M18 8c0 4-3.5 8-6 8s-6-4-6-8a6 6 0 0 1 12 0"/>'],
            'flame'          => ['Velas', '<path d="M12 3q1 4 4 6.5t3 5.5a1 1 0 0 1-14 0 5 5 0 0 1 1-3 1 1 0 0 0 5 0c0-2-1.5-3-1.5-5q0-2 2.5-4"/>'],
            'gift'           => ['Regalo', '<path d="M12 7v14"/><path d="M20 11v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8"/><path d="M7.5 7a1 1 0 0 1 0-5A4.8 8 0 0 1 12 7a4.8 8 0 0 1 4.5-5 1 1 0 0 1 0 5"/><rect x="3" y="7" width="18" height="4" rx="1"/>'],
            'sparkles'       => ['Decoración', '<path d="M11.017 2.814a1 1 0 0 1 1.966 0l1.051 5.558a2 2 0 0 0 1.594 1.594l5.558 1.051a1 1 0 0 1 0 1.966l-5.558 1.051a2 2 0 0 0-1.594 1.594l-1.051 5.558a1 1 0 0 1-1.966 0l-1.051-5.558a2 2 0 0 0-1.594-1.594l-5.558-1.051a1 1 0 0 1 0-1.966l5.558-1.051a2 2 0 0 0 1.594-1.594z"/><path d="M20 2v4"/><path d="M22 4h-4"/><circle cx="4" cy="20" r="2"/>'],
            'rose'           => ['Flores', '<path d="M17 10h-1a4 4 0 1 1 4-4v.534"/><path d="M17 6h1a4 4 0 0 1 1.42 7.74l-2.29.87a6 6 0 0 1-5.339-10.68l2.069-1.31"/><path d="M4.5 17c2.8-.5 4.4 0 5.5.8s1.8 2.2 2.3 3.7c-2 .4-3.5.4-4.8-.3-1.2-.6-2.3-1.9-3-4.2"/><path d="M9.77 12C4 15 2 22 2 22"/><circle cx="17" cy="8" r="2"/>'],
            'heart'          => ['Amor y amistad', '<path d="M2 9.5a5.5 5.5 0 0 1 9.591-3.676.56.56 0 0 0 .818 0A5.49 5.49 0 0 1 22 9.5c0 2.29-1.5 4-3 5.5l-5.492 5.313a2 2 0 0 1-3 .019L5 15c-1.5-1.5-3-3.2-3-5.5"/>'],
            'crown'          => ['Reyes', '<path d="M11.562 3.266a.5.5 0 0 1 .876 0L15.39 8.87a1 1 0 0 0 1.516.294L21.183 5.5a.5.5 0 0 1 .798.519l-2.834 10.246a1 1 0 0 1-.956.734H5.81a1 1 0 0 1-.957-.734L2.02 6.02a.5.5 0 0 1 .798-.519l4.276 3.664a1 1 0 0 0 1.516-.294z"/><path d="M5 21h14"/>'],
            'baby'           => ['Infantil', '<path d="M10 16c.5.3 1.2.5 2 .5s1.5-.2 2-.5"/><path d="M15 12h.01"/><path d="M19.38 6.813A9 9 0 0 1 20.8 10.2a2 2 0 0 1 0 3.6 9 9 0 0 1-17.6 0 2 2 0 0 1 0-3.6A9 9 0 0 1 12 3c2 0 3.5 1.1 3.5 2.5s-.9 2.5-2 2.5c-.8 0-1.5-.4-1.5-1"/><path d="M9 12h.01"/>'],
            'tree-pine'      => ['Navidad', '<path d="m17 14 3 3.3a1 1 0 0 1-.7 1.7H4.7a1 1 0 0 1-.7-1.7L7 14h-.3a1 1 0 0 1-.7-1.7L9 9h-.2A1 1 0 0 1 8 7.3L12 3l4 4.3a1 1 0 0 1-.8 1.7H15l3 3.3a1 1 0 0 1-.7 1.7H17Z"/><path d="M12 22v-3"/>'],
            'ghost'          => ['Halloween', '<path d="M9 10h.01"/><path d="M15 10h.01"/><path d="M12 2a8 8 0 0 0-8 8v12l3-3 2.5 2.5L12 19l2.5 2.5L17 19l3 3V10a8 8 0 0 0-8-8z"/>'],
            'graduation-cap' => ['Graduación', '<path d="M21.42 10.922a1 1 0 0 0-.019-1.838L12.83 5.18a2 2 0 0 0-1.66 0L2.6 9.08a1 1 0 0 0 0 1.832l8.57 3.908a2 2 0 0 0 1.66 0z"/><path d="M22 10v6"/><path d="M6 12.5V16a6 3 0 0 0 12 0v-3.5"/>'],
            'star'           => ['Favoritos', '<path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/>'],
            'tag'            => ['Oferta', '<path d="M12.586 2.586A2 2 0 0 0 11.172 2H4a2 2 0 0 0-2 2v7.172a2 2 0 0 0 .586 1.414l8.704 8.704a2.426 2.426 0 0 0 3.42 0l6.58-6.58a2.426 2.426 0 0 0 0-3.42z"/><circle cx="7.5" cy="7.5" r=".5" fill="currentColor"/>'],
            'snowflake'      => ['Congelados', '<path d="m10 20-1.25-2.5L6 18"/><path d="M10 4 8.75 6.5 6 6"/><path d="m14 20 1.25-2.5L18 18"/><path d="m14 4 1.25 2.5L18 6"/><path d="m17 21-3-6h-4"/><path d="m17 3-3 6 1.5 3"/><path d="M2 12h6.5L10 9"/><path d="m20 10-1.5 2 1.5 2"/><path d="M22 12h-6.5L14 15"/><path d="m4 10 1.5 2L4 14"/><path d="m7 21 3-6-1.5-3"/><path d="m7 3 3 6h4"/>'],
            'shopping-bag'   => ['Para llevar', '<path d="M16 10a4 4 0 0 1-8 0"/><path d="M3.103 6.034h17.794"/><path d="M3.4 5.467a2 2 0 0 0-.4 1.2V20a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6.667a2 2 0 0 0-.4-1.2l-2-2.667A2 2 0 0 0 17 2H7a2 2 0 0 0-1.6.8z"/>'],
            'truck'          => ['Envío', '<path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/>'],
            'boxes'          => ['Paquetes', '<path d="M2.97 12.92A2 2 0 0 0 2 14.63v3.24a2 2 0 0 0 .97 1.71l3 1.8a2 2 0 0 0 2.06 0L12 19v-5.5l-5-3-4.03 2.42Z"/><path d="m7 16.5-4.74-2.85"/><path d="m7 16.5 5-3"/><path d="M7 16.5v5.17"/><path d="M12 13.5V19l3.97 2.38a2 2 0 0 0 2.06 0l3-1.8a2 2 0 0 0 .97-1.71v-3.24a2 2 0 0 0-.97-1.71L17 10.5l-5 3Z"/><path d="m17 16.5-5-3"/><path d="m17 16.5 4.74-2.85"/><path d="M17 16.5v5.17"/><path d="M7.97 4.42A2 2 0 0 0 7 6.13v4.37l5 3 5-3V6.13a2 2 0 0 0-.97-1.71l-3-1.8a2 2 0 0 0-2.06 0l-3 1.8Z"/><path d="M12 8 7.26 5.15"/><path d="m12 8 4.74-2.85"/><path d="M12 13.5V8"/>'],
            'clipboard-list' => ['Pedido especial', '<rect width="8" height="4" x="8" y="2" rx="1" ry="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M12 11h4"/><path d="M12 16h4"/><path d="M8 11h.01"/><path d="M8 16h.01"/>'],
            'package'        => ['Otros', '<path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"/><path d="M12 22V12"/><polyline points="3.29 7 12 12 20.71 7"/><path d="m7.5 4.27 9 5.15"/>']
        ];
    }

    /*  El automático: las mismas reglas de OrderForm.categoryIcon
        (order/src/js/pedido-captura.js) y de CAT_ICONS (pedir.js). Si cambian
        allá, cambian aquí. Sin coincidencia: package. */
    protected function categoryAutoRules() {
        return [
            ['porci', 'cake-slice'],
            ['pastel', 'cake'],
            ['galleta', 'cookie'],
            ['\\bpan\\b', 'croissant'],
            ['postre', 'dessert'],
            ['bocadillo', 'sandwich'],
            ['charola', 'utensils'],
            ['decora', 'sparkles'],
            ['pedido', 'clipboard-list'],
            ['bebida|caf', 'cup-soda']
        ];
    }

    // El que verá el POS: el elegido o el automático por el nombre (sin acentos, en minúsculas). $item: icon y name.
    protected function categoryIconFor($item) {
        $icon = trim((string) $item['icon']);

        if ($icon !== '' && isset($this->categoryIcons()[$icon])) return $icon;

        $text = strtr(mb_strtolower((string) $item['name'], 'UTF-8'), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        foreach ($this->categoryAutoRules() as [$pattern, $name]) {
            if (preg_match('/' . $pattern . '/u', $text)) return $name;
        }

        return 'package';
    }

    protected function categoryIconSvg($name, $size = 18) {
        $icons = $this->categoryIcons();
        $paths = isset($icons[$name]) ? $icons[$name][1] : $icons['package'][1];

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none"'
             . ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
    }

    // -- Acciones de la fila --

    /*  Botón cuadrado de costsys (.cp-btn-icon en catalogo.css).
        $variant: '' normal, 'warn' Desactivar, 'ok' Activar, 'text' con texto. */
    protected function actionBtnClass($variant = '') {
        return 'cp-btn-icon' . ($variant !== '' ? ' cp-btn-icon--' . $variant : '');
    }

    /*  Ícono Lucide ya dibujado en SVG. Con <i data-lucide> las filas de la
        página 2 en adelante salían vacías: lucide.createIcons() corre cuando
        DataTables ya sacó esas filas del documento. */
    protected function lucideSvg($name) {
        $paths = [
            'pencil'       => '<path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/><path d="m15 5 4 4"/>',
            'toggle-right' => '<rect width="20" height="12" x="2" y="6" rx="6" ry="6"/><circle cx="16" cy="12" r="2"/>',
            'toggle-left'  => '<rect width="20" height="12" x="2" y="6" rx="6" ry="6"/><circle cx="8" cy="12" r="2"/>',
            'lock'         => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
            'copy'         => '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
            'undo-2'       => '<path d="M9 14 4 9l5-5"/><path d="M4 9h10.5a5.5 5.5 0 0 1 5.5 5.5a5.5 5.5 0 0 1-5.5 5.5H11"/>',
            'grip-vertical' => '<circle cx="9" cy="12" r="1"/><circle cx="9" cy="5" r="1"/><circle cx="9" cy="19" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="15" cy="5" r="1"/><circle cx="15" cy="19" r="1"/>'
        ];

        return '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
             . ' stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
    }

    /*  Boton de la columna 'a': $jsObj es la global de la pestaña ('categories').
        aria-label y no title: en este framework title dispara un popover. */
    protected function rowActions($jsObj, $id, $active, $locked = false) {
        if ($locked) {
            return [[
                'class'      => $this->actionBtnClass(),
                'html'       => $this->lucideSvg('lock'),
                'aria-label' => 'Plantilla de Huubie: solo lectura',
                'onclick'    => 'catalogoPlantilla()'
            ]];
        }

        $isActive = (int) $active === 1;

        return [
            [
                'class'      => $this->actionBtnClass(),
                'html'       => $this->lucideSvg('pencil'),
                'aria-label' => 'Editar',
                'onclick'    => "{$jsObj}.edit({$id})"
            ],
            [
                'class'      => $this->actionBtnClass($isActive ? 'warn' : 'ok'),
                'html'       => $this->lucideSvg($isActive ? 'toggle-right' : 'toggle-left'),
                'aria-label' => $isActive ? 'Desactivar' : 'Activar',
                'onclick'    => "{$jsObj}.status({$id}, " . ($isActive ? 0 : 1) . ')'
            ]
        ];
    }
}

// -- Nombres --
/*  Un solo estilo en todo el catálogo, el que ya traían los nombres capturados
    a mano: «Tres Leches Fresas con Crema».
      - TODO EN MAYÚSCULAS: cada palabra pasa a Mayúscula Inicial.
      - palabra en minúsculas: Mayúscula Inicial.
      - de, la, con, y… y «c/» (con) en minúsculas, salvo la primera palabra:
        «Tarta de Camarón c/Elote».
      - cm, pz, oz… en minúsculas, salvo la primera palabra («Pz de Rollito»).
      - Se respeta tal cual: lo que trae número (3D, 15PZ, 12p) y, si el nombre
        no venía todo en mayúsculas, la palabra que ya traía mayúsculas
        (KitKat, BBQ, «Decoraciones FLORES»): pueden ser marcas o siglas. */
if (!function_exists('catalogName')) {
    function catalogName($text) {
        $connectors = ['de', 'del', 'la', 'las', 'el', 'los', 'con', 'sin', 'y', 'e', 'o', 'u', 'en', 'a', 'al', 'por', 'para'];
        $units      = ['cm', 'mm', 'kg', 'g', 'gr', 'lb', 'oz', 'ml', 'lt', 'lts', 'pz', 'pzs', 'pza', 'pzas', 'paq'];

        $capital = function ($lower) {
            return preg_replace_callback('/\p{L}/u', function ($m) {
                return mb_strtoupper($m[0], 'UTF-8');
            }, $lower, 1);
        };

        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

        if ($text === '') return '';

        $allUpper = $text === mb_strtoupper($text, 'UTF-8') && $text !== mb_strtolower($text, 'UTF-8');
        $words    = explode(' ', $text);

        foreach ($words as $i => $word) {
            if (preg_match('/\d/', $word)) continue;

            $lower   = mb_strtolower($word, 'UTF-8');
            $core    = preg_replace('/^[^\p{L}]+|[^\p{L}]+$/u', '', $lower);
            $rewrite = $allUpper || $word === $lower;

            if ($i > 0 && preg_match('/^c\/(.*)$/u', $lower, $m)) {
                $rest      = mb_substr($word, 2, null, 'UTF-8');
                $words[$i] = 'c/' . ($rewrite ? $capital($m[1]) : $rest);
            } elseif ($i > 0 && in_array($core, $connectors, true)) {
                $words[$i] = $lower;
            } elseif ($i > 0 && in_array($core, $units, true)) {
                if ($rewrite) $words[$i] = $lower;
            } elseif ($rewrite) {
                $words[$i] = $capital($lower);
            }
        }

        return implode(' ', $words);
    }
}

// -- Celdas de la tabla --
// La tabla pinta cada celda como HTML: todo lo que venga de la base pasa por h().

if (!function_exists('h')) {
    function h($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('money')) {
    function money($number) {
        return '$' . number_format((float) $number, 2);
    }
}

// Celda de precio o costo: en cero no dice $0.00, lleva el guion de las celdas vacías.
if (!function_exists('moneyCell')) {
    function moneyCell($number) {
        return abs((float) $number) < 0.005 ? '<span class="cp-celda-sub">—</span>' : money($number);
    }
}

if (!function_exists('renderActive')) {
    function renderActive($active) {
        $base = 'px-2 py-1 rounded-md text-sm font-semibold ';

        if ($active === null || $active === '') {
            return '<span class="' . $base . 'bg-slate-50 text-slate-500">Desconocido</span>';
        }

        return (int) $active === 1
            ? '<span class="' . $base . 'bg-emerald-50 text-emerald-700">Activo</span>'
            : '<span class="' . $base . 'bg-red-50 text-red-700">Inactivo</span>';
    }
}

if (!function_exists('chip')) {
    function chip($text, $tone = 'slate') {
        $tones = [
            'slate'   => 'bg-slate-100 text-slate-600',
            'emerald' => 'bg-emerald-50 text-emerald-700',
            'amber'   => 'bg-amber-50 text-amber-700',
            'sky'     => 'bg-sky-50 text-sky-700',
            'violet'  => 'bg-violet-50 text-violet-700',
            'red'     => 'bg-red-50 text-red-700'
        ];

        $class = isset($tones[$tone]) ? $tones[$tone] : $tones['slate'];

        return '<span class="cp-chip ' . $class . '">' . h($text) . '</span>';
    }
}

if (!function_exists('cellTitle')) {
    function cellTitle($title, $sub = '') {
        $html = '<div class="cp-celda-titulo">' . h($title) . '</div>';

        if ($sub === null || $sub === '') return $html;

        return $html . '<div class="cp-celda-sub">' . h($sub) . '</div>';
    }
}

if (!function_exists('originBadge')) {
    function originBadge($companyId) {
        return $companyId === null ? chip('Plantilla', 'violet') : chip('Propio', 'slate');
    }
}

if (!function_exists('yesNo')) {
    function yesNo($value) {
        return (int) $value === 1 ? chip('Sí', 'emerald') : '<span class="cp-celda-sub">No</span>';
    }
}
