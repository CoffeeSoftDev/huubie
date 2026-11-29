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
            'dessert'        => ['Postre', '<path d="M10.162 3.167A10 10 0 0 0 2 13a2 2 0 0 0 4 0v-1a2 2 0 0 1 4 0v4a2 2 0 0 0 4 0v-4a2 2 0 0 1 4 0v1a2 2 0 0 0 4-.006 10 10 0 0 0-8.161-9.826"/><path d="M20.804 14.869a9 9 0 0 1-17.608 0"/><circle cx="12" cy="4" r="2"/>'],
            'ice-cream-cone' => ['Helado', '<path d="m7 11 4.08 10.35a1 1 0 0 0 1.84 0L17 11"/><path d="M17 7A5 5 0 0 0 7 7"/><path d="M17 7a2 2 0 0 1 0 4H7a2 2 0 0 1 0-4"/>'],
            'sandwich'       => ['Bocadillo', '<path d="m2.37 11.223 8.372-6.777a2 2 0 0 1 2.516 0l8.371 6.777"/><path d="M21 15a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1h-5.25"/><path d="M3 15a1 1 0 0 0-1 1v2a1 1 0 0 0 1 1h9"/><path d="m6.67 15 6.13 4.6a2 2 0 0 0 2.8-.4l3.15-4.2"/><rect width="20" height="4" x="2" y="11" rx="1"/>'],
            'pizza'          => ['Pizza', '<path d="m12 14-1 1"/><path d="m13.75 18.25-1.25 1.42"/><path d="M17.775 5.654a15.68 15.68 0 0 0-12.121 12.12"/><path d="M18.8 9.3a1 1 0 0 0 2.1 7.7"/><path d="M21.964 20.732a1 1 0 0 1-1.232 1.232l-18-5a1 1 0 0 1-.695-1.232A19.68 19.68 0 0 1 15.732 2.037a1 1 0 0 1 1.232.695z"/>'],
            'utensils'       => ['Platillo', '<path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"/><path d="M7 2v20"/><path d="M21 15V2a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"/>'],
            'coffee'         => ['Café', '<path d="M10 2v2"/><path d="M14 2v2"/><path d="M16 8a1 1 0 0 1 1 1v8a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V9a1 1 0 0 1 1-1h14a4 4 0 1 1 0 8h-1"/><path d="M6 2v2"/>'],
            'cup-soda'       => ['Bebida', '<path d="m6 8 1.75 12.28a2 2 0 0 0 2 1.72h4.54a2 2 0 0 0 2-1.72L18 8"/><path d="M5 8h14"/><path d="M7 15a6.47 6.47 0 0 1 5 0 6.47 6.47 0 0 0 5 0"/><path d="m12 8 1-6h2"/>'],
            'wine'           => ['Vino', '<path d="M8 22h8"/><path d="M7 10h10"/><path d="M12 15v7"/><path d="M12 15a5 5 0 0 0 5-5c0-2-.5-4-2-8H9c-1.5 4-2 6-2 8a5 5 0 0 0 5 5Z"/>'],
            'gift'           => ['Regalo', '<path d="M12 7v14"/><path d="M20 11v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8"/><path d="M7.5 7a1 1 0 0 1 0-5A4.8 8 0 0 1 12 7a4.8 8 0 0 1 4.5-5 1 1 0 0 1 0 5"/><rect x="3" y="7" width="18" height="4" rx="1"/>'],
            'sparkles'       => ['Decoración', '<path d="M11.017 2.814a1 1 0 0 1 1.966 0l1.051 5.558a2 2 0 0 0 1.594 1.594l5.558 1.051a1 1 0 0 1 0 1.966l-5.558 1.051a2 2 0 0 0-1.594 1.594l-1.051 5.558a1 1 0 0 1-1.966 0l-1.051-5.558a2 2 0 0 0-1.594-1.594l-5.558-1.051a1 1 0 0 1 0-1.966l5.558-1.051a2 2 0 0 0 1.594-1.594z"/><path d="M20 2v4"/><path d="M22 4h-4"/><circle cx="4" cy="20" r="2"/>'],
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
