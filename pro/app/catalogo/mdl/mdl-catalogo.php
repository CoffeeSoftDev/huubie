<?php
require_once __DIR__ . '/../../../core/database/_CRUD.php';
require_once __DIR__ . '/../../../core/helpers/_Utileria.php';
// Cuentas bancarias: las mismas consultas y bancos que el cobro de Ventas.
require_once __DIR__ . '/../../order/mdl/trait-cuentas-bancarias.php';

/*  Modelo del Catalogo.

    Dos bases en el mismo servidor:
      fayxzvov_app  (la del .env) empresas y sucursales. Sin prefijo: $this->bd.
      fayxzvov_pos  el catalogo. Con prefijo: $this->pos.

    Alcance de cada tabla:
      category, subcategory      por sucursal (branch_id).
      product (y paquetes)       por empresa y sucursal. is_custom = 1 es el
                                 pastel de un pedido: aqui no sale.
      modifier_group             por empresa. company_id NULL = plantilla de
                                 Huubie: la ven todas y nadie la edita.
      discount_reason            igual, pero al editar la plantilla la empresa
                                 se queda con su propia copia.
      modifier                   cuelga de su grupo y hereda su alcance.
      payment_method             por sucursal (branch_id): cada una da de alta
                                 los suyos, Monedero incluido. company_id NULL
                                 = metodo del sistema (hoy ninguno): lo verian
                                 todas y nadie lo editaria.
      bank_account               por empresa. Consultas en el trait
                                 BankAccounts (order/mdl), compartido con Ventas.

    "Activo" se lee con IFNULL(active, 1): un NULL cuenta como activo.
    Los nombres se comparan con TRIM(name) = ?: la collation
    utf8mb4_general_ci ya ignora mayusculas y acentos. */
class mdl extends CRUD {

    use BankAccounts;

    public $util;
    public $bd;
    public $pos;
    public $inv;

    public function __construct() {
        $this->util = new Utileria;
        $this->bd   = '';
        $this->pos  = 'fayxzvov_pos.';
        // Solo para las unidades del producto (product.unit_id es del módulo Inventarios).
        $this->inv  = 'fayxzvov_inventarios.';
    }

    // -- Ayudantes --

    protected function qRows($query, $data = []) {
        $sql = $this->_Read($query, $data);
        return is_array($sql) ? $sql : [];
    }

    protected function qRow($query, $data = []) {
        $sql = $this->qRows($query, $data);
        return empty($sql) ? null : $sql[0];
    }

    protected function qCount($query, $data = []) {
        $row = $this->qRow($query, $data);
        return $row === null ? 0 : (int) reset($row);
    }

    // '?,?,?' para un IN (...). Nunca con un arreglo vacio.
    protected function qIn(array $ids) {
        return implode(',', array_fill(0, count($ids), '?'));
    }

    // ['values' => [...], 'data' => [...]] sobre una tabla del POS.
    protected function qInsertInto($table, $array) {
        return $this->_Insert([
            'table'  => $this->pos . $table,
            'values' => $array['values'],
            'data'   => $array['data']
        ]);
    }

    // ['values' => [...], 'where' => [...], 'data' => [...]] sobre una tabla del POS.
    protected function qUpdateIn($table, $array) {
        return $this->_Update([
            'table'  => $this->pos . $table,
            'values' => $array['values'],
            'where'  => $array['where'],
            'data'   => $array['data']
        ]);
    }

    // Solo dentro de transaction(): fuera, _CUD ya cerro la conexion.
    public function qLastInsertId() {
        return (int) $this->mysql->lastInsertId();
    }

    // -- Empresa y sucursal (fayxzvov_app) --

    public function qFirstCompany() {
        return $this->qRow("
            SELECT id, name
            FROM {$this->bd}companies
            ORDER BY (status = 'active') DESC, id
            LIMIT 1
        ");
    }

    public function qCompany($id) {
        return $this->qRow("SELECT id, name FROM {$this->bd}companies WHERE id = ? LIMIT 1", [$id]);
    }

    public function qFirstBranch($companyId) {
        return $this->qRow("
            SELECT id, name, company_id
            FROM {$this->bd}branches
            WHERE company_id = ?
                AND IFNULL(is_active, 1) = 1
            ORDER BY id
            LIMIT 1
        ", [$companyId]);
    }

    public function qBranch($id) {
        return $this->qRow("
            SELECT id, name, company_id
            FROM {$this->bd}branches
            WHERE id = ?
                AND IFNULL(is_active, 1) = 1
            LIMIT 1
        ", [$id]);
    }

    // -- Categorias (por sucursal) --

    public function qListCategories($branchId, $active) {
        return $this->qRows("
            SELECT
                c.id,
                c.name,
                c.description,
                IFNULL(c.icon, '') AS icon,
                IFNULL(c.color, '') AS color,
                IFNULL(c.active, 1) AS active,
                (SELECT COUNT(*) FROM {$this->pos}subcategory s
                  WHERE s.category_id = c.id
                    AND IFNULL(s.active, 1) = 1) AS subcategories,
                (SELECT COUNT(*) FROM {$this->pos}product p
                  WHERE p.category_id = c.id
                    AND IFNULL(p.is_custom, 0) = 0
                    AND IFNULL(p.active, 1) = 1) AS products
            FROM {$this->pos}category c
            WHERE c.branch_id = ?
                AND IFNULL(c.active, 1) = ?
            ORDER BY c.name
        ", [$branchId, $active]);
    }

    public function qGetCategory($id, $branchId) {
        return $this->qRow("
            SELECT id, name, description, IFNULL(icon, '') AS icon, IFNULL(color, '') AS color, IFNULL(active, 1) AS active
            FROM {$this->pos}category
            WHERE id = ?
                AND branch_id = ?
            LIMIT 1
        ", [$id, $branchId]);
    }

    public function qFindCategoryByName($branchId, $name, $exceptId = 0) {
        return $this->qRow("
            SELECT id, IFNULL(active, 1) AS active
            FROM {$this->pos}category
            WHERE branch_id = ?
                AND TRIM(name) = ?
                AND id <> ?
            LIMIT 1
        ", [$branchId, $name, $exceptId]);
    }

    public function qCountCategories($branchId) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}category
            WHERE branch_id = ?
                AND IFNULL(active, 1) = 1
        ", [$branchId]);
    }

    // Activas, mas $keepId aunque este inactiva: al editar no se pierde la que ya tenia.
    /*  Las activas de la sucursal y la que ya tenía ($keepId), aunque esté
        inactiva o sea de otra sucursal (producto de la empresa): sin ella el select quedaba en «Sin
        categoría» y al guardar se borraba (28/11/2026). */
    public function qCategoryOptions($branchId, $keepId = 0) {
        return $this->qRows("
            SELECT id, name AS valor
            FROM {$this->pos}category
            WHERE (branch_id = ? AND IFNULL(active, 1) = 1)
                OR id = ?
            ORDER BY name
        ", [$branchId, $keepId]);
    }

    public function qCreateCategory($array) {
        return $this->qInsertInto('category', $array);
    }

    public function qUpdateCategory($array) {
        return $this->qUpdateIn('category', $array);
    }

    // -- Subcategorias (por sucursal, cuelgan de una categoria) --

    public function qListSubcategories($branchId, $active, $categoryId = null) {
        $where = '';
        $data  = [$branchId, $active];

        if ($categoryId !== null) {
            $where  = 'AND s.category_id = ?';
            $data[] = $categoryId;
        }

        return $this->qRows("
            SELECT
                s.id,
                s.name,
                s.description,
                s.category_id,
                IFNULL(s.active, 1) AS active,
                c.name AS category,
                IFNULL(c.active, 1) AS category_active,
                (SELECT COUNT(*) FROM {$this->pos}product p
                  WHERE p.subcategory_id = s.id
                    AND IFNULL(p.is_custom, 0) = 0
                    AND IFNULL(p.active, 1) = 1) AS products
            FROM {$this->pos}subcategory s
            LEFT JOIN {$this->pos}category c ON c.id = s.category_id
            WHERE s.branch_id = ?
                AND IFNULL(s.active, 1) = ?
                {$where}
            ORDER BY c.name, s.name
        ", $data);
    }

    public function qGetSubcategory($id, $branchId) {
        return $this->qRow("
            SELECT id, name, description, category_id, IFNULL(active, 1) AS active
            FROM {$this->pos}subcategory
            WHERE id = ?
                AND branch_id = ?
            LIMIT 1
        ", [$id, $branchId]);
    }

    // El nombre se repite entre categorias, no dentro de la misma.
    public function qFindSubcategoryByName($categoryId, $name, $exceptId = 0) {
        return $this->qRow("
            SELECT id, IFNULL(active, 1) AS active
            FROM {$this->pos}subcategory
            WHERE category_id = ?
                AND TRIM(name) = ?
                AND id <> ?
            LIMIT 1
        ", [$categoryId, $name, $exceptId]);
    }

    public function qCountSubcategories($branchId) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}subcategory
            WHERE branch_id = ?
                AND IFNULL(active, 1) = 1
        ", [$branchId]);
    }

    // Con category_id: el modal de producto las filtra en el cliente.
    // Igual que qCategoryOptions: la que ya tenía sale aunque sea de otra sucursal.
    public function qSubcategoryOptions($branchId, $keepId = 0) {
        return $this->qRows("
            SELECT id, name AS valor, category_id
            FROM {$this->pos}subcategory
            WHERE (branch_id = ? AND IFNULL(active, 1) = 1)
                OR id = ?
            ORDER BY name
        ", [$branchId, $keepId]);
    }

    public function qCreateSubcategory($array) {
        return $this->qInsertInto('subcategory', $array);
    }

    public function qUpdateSubcategory($array) {
        return $this->qUpdateIn('subcategory', $array);
    }

    // -- Productos (kind product | service) --
    /*  De la empresa = branch_id NULL (compartido: lo ven, editan y dan de baja
        todas las sucursales). De la sucursal = branch_id de esa sucursal: solo
        sale en ella. Migra 2026-12-08_productos-de-empresa.sql. Los pasteles
        personalizados también traen branch_id NULL: is_custom = 0 los deja fuera. */

    /*  Uno ACTIVO con el mismo nombre en la sucursal del ? (no el mismo registro).
        Es la regla de Pedidos (qCatalogProducts): si la sucursal tiene el suyo
        activo, el de la empresa no se le ofrece. */
    private function qTwinIn($alias) {
        return "
            SELECT 1
            FROM {$this->pos}product t
            WHERE t.company_id = {$alias}.company_id
                AND t.branch_id = ?
                AND t.id <> {$alias}.id
                AND LOWER(TRIM(t.name)) = LOWER(TRIM({$alias}.name))
                AND IFNULL(t.is_custom, 0) = 0
                AND t.kind IN ('product', 'service')
                AND IFNULL(t.active, 1) = 1
        ";
    }

    // Las columnas de la tabla de Productos (la de la sucursal y la de la empresa).
    private function qProductColumns() {
        return "
            p.id,
            p.name,
            p.description,
            p.image,
            p.sku,
            p.barcode,
            p.kind,
            p.price,
            p.cost,
            p.sell_pos,
            p.in_catalog,
            p.is_inventoriable,
            p.category_id,
            p.subcategory_id,
            IFNULL(p.active, 1) AS active,
            c.name AS category,
            IFNULL(c.icon, '') AS category_icon,
            IFNULL(c.color, '') AS category_color,
            s.name AS subcategory
        ";
    }

    /*  Los de la sucursal. La categoria se filtra por NOMBRE: el mismo nombre
        puede ser de esta sucursal o de otra (Pedidos tambien agrupa por nombre).
        twin_shared: la empresa tiene uno activo con ese nombre (este lo reemplaza aquí). */
    public function qListProducts($companyId, $branchId, $active, $categoryName = null) {
        $where = '';
        $data  = [$companyId, $branchId, $active];

        if ($categoryName !== null) {
            $where  = 'AND TRIM(c.name) = ?';
            $data[] = $categoryName;
        }

        return $this->qRows("
            SELECT
                {$this->qProductColumns()},
                EXISTS (
                    SELECT 1
                    FROM {$this->pos}product t
                    WHERE t.company_id = p.company_id
                        AND t.branch_id IS NULL
                        AND LOWER(TRIM(t.name)) = LOWER(TRIM(p.name))
                        AND IFNULL(t.is_custom, 0) = 0
                        AND t.kind IN ('product', 'service')
                        AND IFNULL(t.active, 1) = 1
                ) AS twin_shared
            FROM {$this->pos}product p
            LEFT JOIN {$this->pos}category c    ON c.id = p.category_id
            LEFT JOIN {$this->pos}subcategory s ON s.id = p.subcategory_id
            WHERE p.company_id = ?
                AND p.branch_id = ?
                AND IFNULL(p.is_custom, 0) = 0
                AND p.kind IN ('product', 'service')
                AND IFNULL(p.active, 1) = ?
                {$where}
            ORDER BY p.name
        ", $data);
    }

    /*  Los de la empresa que ve la sucursal: los que no reemplaza con uno suyo
        activo del mismo nombre. own_elsewhere: cuántas sucursales venden el suyo. */
    public function qListSharedProducts($companyId, $branchId, $active, $categoryName = null) {
        $where = '';
        $data  = [$companyId, $active, $branchId];

        if ($categoryName !== null) {
            $where  = 'AND TRIM(c.name) = ?';
            $data[] = $categoryName;
        }

        return $this->qRows("
            SELECT
                {$this->qProductColumns()},
                (SELECT COUNT(DISTINCT o.branch_id)
                   FROM {$this->pos}product o
                  WHERE o.company_id = p.company_id
                    AND o.branch_id IS NOT NULL
                    AND LOWER(TRIM(o.name)) = LOWER(TRIM(p.name))
                    AND IFNULL(o.is_custom, 0) = 0
                    AND o.kind IN ('product', 'service')
                    AND IFNULL(o.active, 1) = 1) AS own_elsewhere
            FROM {$this->pos}product p
            LEFT JOIN {$this->pos}category c    ON c.id = p.category_id
            LEFT JOIN {$this->pos}subcategory s ON s.id = p.subcategory_id
            WHERE p.company_id = ?
                AND p.branch_id IS NULL
                AND IFNULL(p.is_custom, 0) = 0
                AND p.kind IN ('product', 'service')
                AND IFNULL(p.active, 1) = ?
                AND NOT EXISTS ({$this->qTwinIn('p')})
                {$where}
            ORDER BY p.name
        ", $data);
    }

    // Uno de la sucursal o de la empresa: los dos se editan desde aquí. branch_id NULL = de la empresa.
    public function qGetProduct($id, $companyId, $branchId) {
        return $this->qRow("
            SELECT
                id, name, description, image, sku, barcode, kind, unit_id, price, cost, shelf_life_days,
                sell_pos, in_catalog, is_inventoriable,
                category_id, subcategory_id, branch_id,
                IFNULL(active, 1) AS active
            FROM {$this->pos}product
            WHERE id = ?
                AND company_id = ?
                AND (branch_id = ? OR branch_id IS NULL)
                AND IFNULL(is_custom, 0) = 0
                AND kind IN ('product', 'service')
            LIMIT 1
        ", [$id, $companyId, $branchId]);
    }

    // El de la empresa que se va a copiar («Hacer propio»), con todo lo que la copia hereda.
    public function qGetSharedProduct($id, $companyId) {
        return $this->qRow("
            SELECT
                p.id, p.name, p.description, p.image, p.sku, p.barcode, p.kind, p.unit_id,
                p.price, p.cost, p.portion_qty, p.shelf_life_days,
                p.is_inventoriable, p.sell_pos, p.in_catalog,
                TRIM(c.name)  AS category,
                c.description AS category_description,
                c.icon        AS category_icon,
                c.color       AS category_color,
                TRIM(s.name)  AS subcategory,
                s.description AS subcategory_description
            FROM {$this->pos}product p
            LEFT JOIN {$this->pos}category c    ON c.id = p.category_id
            LEFT JOIN {$this->pos}subcategory s ON s.id = p.subcategory_id
            WHERE p.id = ?
                AND p.company_id = ?
                AND p.branch_id IS NULL
                AND IFNULL(p.is_custom, 0) = 0
                AND p.kind IN ('product', 'service')
                AND IFNULL(p.active, 1) = 1
            LIMIT 1
        ", [$id, $companyId]);
    }

    // Categorías del filtro de Productos: las de la sucursal y las que usan los productos de la empresa.
    private function qSeenCategories() {
        return "(
            branch_id = ?
            OR id IN (
                SELECT p.category_id
                FROM {$this->pos}product p
                WHERE p.company_id = ?
                    AND p.branch_id IS NULL
                    AND p.category_id IS NOT NULL
                    AND IFNULL(p.is_custom, 0) = 0
                    AND p.kind IN ('product', 'service')
            )
        )";
    }

    // Una por nombre (el mismo nombre puede venir de dos sucursales).
    public function qFilterCategories($branchId, $companyId) {
        return $this->qRows("
            SELECT MIN(id) AS id, TRIM(name) AS valor
            FROM {$this->pos}category
            WHERE {$this->qSeenCategories()}
                AND IFNULL(active, 1) = 1
            GROUP BY TRIM(name)
            ORDER BY valor
        ", [$branchId, $companyId]);
    }

    public function qCategoryName($id, $branchId, $companyId) {
        $row = $this->qRow("
            SELECT TRIM(name) AS name
            FROM {$this->pos}category
            WHERE id = ?
                AND {$this->qSeenCategories()}
            LIMIT 1
        ", [$id, $branchId, $companyId]);

        return $row ? $row['name'] : null;
    }

    /*  Categorías del modal de Productos: las activas de la sucursal, las que
        usan los productos de la empresa y la que ya tenía ($keepId). Sin las de
        la empresa, una sucursal sin categorías propias (Kafeto) no podía dar de
        alta un producto (08/12/2026). Por nombre: primero la que ya tenía,
        luego la de la sucursal; el ctrl deja una por nombre. */
    public function qProductCategoryOptions($branchId, $companyId, $keepId = 0) {
        return $this->qRows("
            SELECT id, name AS valor
            FROM {$this->pos}category
            WHERE ({$this->qSeenCategories()} AND IFNULL(active, 1) = 1)
                OR id = ?
            ORDER BY TRIM(name), id = ? DESC, branch_id = ? DESC, id
        ", [$branchId, $companyId, $keepId, $keepId, $branchId]);
    }

    // Las subcategorías activas de esas categorías (sean de la sucursal que sean) y la que ya tenía.
    public function qProductSubcategoryOptions(array $categoryIds, $keepId = 0) {
        if (empty($categoryIds)) $categoryIds = [0];

        return $this->qRows("
            SELECT id, name AS valor, category_id
            FROM {$this->pos}subcategory
            WHERE (category_id IN ({$this->qIn($categoryIds)}) AND IFNULL(active, 1) = 1)
                OR id = ?
            ORDER BY name
        ", array_merge(array_values($categoryIds), [$keepId]));
    }

    /*  Dónde se busca el repetido: $shared = false, en la sucursal; true (el
        producto es o será de la empresa), en la sucursal y en la empresa. Uno
        de la sucursal sí puede llamarse como uno de la empresa: lo reemplaza
        en ella («Hacer propio»). */
    private function qDupScope($shared) {
        return $shared ? '(branch_id = ? OR branch_id IS NULL)' : 'branch_id = ?';
    }

    // Unico entre productos, servicios y paquetes de la sucursal: en el POS se
    // buscan por nombre y dos iguales confunden. Devuelve kind para el mensaje.
    public function qFindProductByName($companyId, $branchId, $name, $exceptId = 0, $shared = false) {
        return $this->qRow("
            SELECT id, kind, IFNULL(active, 1) AS active
            FROM {$this->pos}product
            WHERE company_id = ?
                AND {$this->qDupScope($shared)}
                AND IFNULL(is_custom, 0) = 0
                AND TRIM(name) = ?
                AND id <> ?
            LIMIT 1
        ", [$companyId, $branchId, $name, $exceptId]);
    }

    public function qFindProductBySku($companyId, $branchId, $sku, $exceptId = 0, $shared = false) {
        return $this->qRow("
            SELECT id, name, IFNULL(active, 1) AS active
            FROM {$this->pos}product
            WHERE company_id = ?
                AND {$this->qDupScope($shared)}
                AND IFNULL(is_custom, 0) = 0
                AND TRIM(sku) = ?
                AND id <> ?
            LIMIT 1
        ", [$companyId, $branchId, $sku, $exceptId]);
    }

    // El lector de codigo de barras tiene que caer en un solo producto.
    public function qFindProductByBarcode($companyId, $branchId, $barcode, $exceptId = 0, $shared = false) {
        return $this->qRow("
            SELECT id, name, IFNULL(active, 1) AS active
            FROM {$this->pos}product
            WHERE company_id = ?
                AND {$this->qDupScope($shared)}
                AND IFNULL(is_custom, 0) = 0
                AND TRIM(barcode) = ?
                AND id <> ?
            LIMIT 1
        ", [$companyId, $branchId, $barcode, $exceptId]);
    }

    // Lo que se vende en la sucursal: lo suyo activo y lo de la empresa que no reemplaza con uno suyo.
    public function qCountProducts($companyId, $branchId) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}product p
            WHERE p.company_id = ?
                AND IFNULL(p.is_custom, 0) = 0
                AND p.kind IN ('product', 'service')
                AND IFNULL(p.active, 1) = 1
                AND (
                    p.branch_id = ?
                    OR (p.branch_id IS NULL AND NOT EXISTS ({$this->qTwinIn('p')}))
                )
        ", [$companyId, $branchId, $branchId]);
    }

    // -- Unidades (fayxzvov_inventarios.unit): las de la empresa --
    // Las filas con company_id NULL son la plantilla de Huubie y no se listan: la
    // primera vez se le copian a la empresa (igual que Inventarios, qSeedCatalogs).
    // Si la base de Inventarios no existe en ese servidor, la lista sale vacía y el
    // campo queda en «Sin unidad».

    // Las activas con esos códigos y, aunque no lo esté, la que ya tiene el producto ($keepId).
    public function qUnitOptions($companyId, $codes, $keepId = 0) {
        $this->qSeedUnits($companyId);

        $in = implode(', ', array_fill(0, count($codes), '?'));

        return $this->qRows("
            SELECT id, code, name
            FROM {$this->inv}unit
            WHERE company_id = ?
                AND ((active = 1 AND code IN ({$in})) OR id = ?)
            ORDER BY sort_order, name
        ", array_merge([$companyId], $codes, [$keepId]));
    }

    public function qUnitExists($id, $companyId) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->inv}unit
            WHERE id = ?
                AND company_id = ?
        ", [$id, $companyId]) > 0;
    }

    private function qSeedUnits($companyId) {
        try {
            if ($this->qCount("SELECT COUNT(*) FROM {$this->inv}unit WHERE company_id = ?", [$companyId]) > 0) return;

            $this->_CUD("
                INSERT INTO {$this->inv}unit (code, name, allows_decimals, sort_order, company_id, active)
                SELECT code, name, allows_decimals, sort_order, ?, active
                FROM {$this->inv}unit
                WHERE company_id IS NULL
                ORDER BY id
            ", [$companyId]);
        } catch (Throwable $e) {
            // Sin la base de Inventarios el campo queda en «Sin unidad».
        }
    }

    // Paquetes activos que lo llevan: mientras este en uno no se desactiva.
    public function qCountBundlesWith($productId) {
        return $this->qCount("
            SELECT COUNT(DISTINCT r.product_id)
            FROM {$this->pos}product_recipe r
            INNER JOIN {$this->pos}product b ON b.id = r.product_id
            WHERE r.component_id = ?
                AND IFNULL(r.active, 1) = 1
                AND b.kind = 'bundle'
                AND IFNULL(b.active, 1) = 1
        ", [$productId]);
    }

    // Otros productos con la misma foto (la copia de «Hacer propio» comparte la del producto de la empresa).
    public function qCountProductsWithImage($image, $exceptId) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}product
            WHERE image = ?
                AND id <> ?
        ", [$image, $exceptId]);
    }

    // Productos, servicios y paquetes viven en la misma tabla.
    public function qCreateProduct($array) {
        return $this->qInsertInto('product', $array);
    }

    public function qUpdateProduct($array) {
        return $this->qUpdateIn('product', $array);
    }

    // -- Paquetes (product.kind = 'bundle' + product_recipe) --

    // separate_price = lo que costaria comprar sus componentes por separado.
    public function qListBundles($companyId, $branchId, $active) {
        return $this->qRows("
            SELECT
                p.id,
                p.name,
                p.description,
                p.image,
                p.price,
                p.cost,
                p.sell_pos,
                p.in_catalog,
                p.category_id,
                IFNULL(p.active, 1) AS active,
                c.name AS category,
                (SELECT IFNULL(SUM(r.quantity * x.price), 0)
                   FROM {$this->pos}product_recipe r
                   INNER JOIN {$this->pos}product x ON x.id = r.component_id
                  WHERE r.product_id = p.id
                    AND IFNULL(r.active, 1) = 1) AS separate_price
            FROM {$this->pos}product p
            LEFT JOIN {$this->pos}category c ON c.id = p.category_id
            WHERE p.company_id = ?
                AND p.branch_id = ?
                AND IFNULL(p.is_custom, 0) = 0
                AND p.kind = 'bundle'
                AND IFNULL(p.active, 1) = ?
            ORDER BY p.name
        ", [$companyId, $branchId, $active]);
    }

    public function qGetBundle($id, $companyId, $branchId) {
        return $this->qRow("
            SELECT
                id, name, description, image, price, cost,
                sell_pos, in_catalog, category_id,
                IFNULL(active, 1) AS active
            FROM {$this->pos}product
            WHERE id = ?
                AND company_id = ?
                AND branch_id = ?
                AND IFNULL(is_custom, 0) = 0
                AND kind = 'bundle'
            LIMIT 1
        ", [$id, $companyId, $branchId]);
    }

    // Componentes de varios paquetes en una sola consulta (la columna Contenido).
    // unit_cost / price = los del componente hoy; cost = lo guardado en la receta.
    public function qBundleItems(array $ids) {
        if (empty($ids)) return [];

        return $this->qRows("
            SELECT
                r.product_id,
                r.component_id,
                r.quantity,
                r.cost,
                x.name,
                x.sku,
                x.kind,
                x.price,
                x.cost AS unit_cost,
                IFNULL(x.active, 1) AS active
            FROM {$this->pos}product_recipe r
            INNER JOIN {$this->pos}product x ON x.id = r.component_id
            WHERE r.product_id IN (" . $this->qIn($ids) . ")
                AND IFNULL(r.active, 1) = 1
            ORDER BY r.product_id, x.name
        ", array_values($ids));
    }

    /*  Lo que se puede meter a un paquete: productos y servicios activos que
        vende la sucursal (los suyos y los de la empresa que no reemplaza).
        Params: [empresa, sucursal, sucursal]. */
    private function qComponentWhere() {
        return "
            p.company_id = ?
            AND IFNULL(p.is_custom, 0) = 0
            AND p.kind IN ('product', 'service')
            AND IFNULL(p.active, 1) = 1
            AND (
                p.branch_id = ?
                OR (p.branch_id IS NULL AND NOT EXISTS ({$this->qTwinIn('p')}))
            )
        ";
    }

    public function qComponentOptions($companyId, $branchId) {
        return $this->qRows("
            SELECT p.id, p.name AS valor, p.sku, p.kind, p.price, p.cost
            FROM {$this->pos}product p
            WHERE {$this->qComponentWhere()}
            ORDER BY p.name
        ", [$companyId, $branchId, $branchId]);
    }

    // Los mismos filtros que qComponentOptions: lo que no vuelve no es valido.
    public function qComponentsByIds($companyId, $branchId, array $ids) {
        if (empty($ids)) return [];

        return $this->qRows("
            SELECT p.id, p.name, p.kind, p.price, p.cost
            FROM {$this->pos}product p
            WHERE {$this->qComponentWhere()}
                AND p.id IN (" . $this->qIn($ids) . ")
        ", array_merge([$companyId, $branchId, $branchId], array_values($ids)));
    }

    public function qCountBundles($companyId, $branchId) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}product
            WHERE company_id = ?
                AND branch_id = ?
                AND IFNULL(is_custom, 0) = 0
                AND kind = 'bundle'
                AND IFNULL(active, 1) = 1
        ", [$companyId, $branchId]);
    }

    // La receta se reescribe completa al guardar el paquete (dentro de transaction()).
    public function qDeleteBundleItems($bundleId) {
        return $this->_CUD("DELETE FROM {$this->pos}product_recipe WHERE product_id = ?", [$bundleId]);
    }

    public function qCreateBundleItem($array) {
        return $this->qInsertInto('product_recipe', $array);
    }

    // -- Grupos de modificadores (por empresa; NULL = plantilla) --

    public function qListModifierGroups($companyId, $active) {
        return $this->qRows("
            SELECT
                g.id,
                g.name,
                g.is_extra,
                g.company_id,
                IFNULL(g.active, 1) AS active,
                (SELECT COUNT(*) FROM {$this->pos}modifier m
                  WHERE m.modifier_group_id = g.id
                    AND IFNULL(m.active, 1) = 1) AS modifiers
            FROM {$this->pos}modifier_group g
            WHERE (g.company_id = ? OR g.company_id IS NULL)
                AND IFNULL(g.active, 1) = ?
            ORDER BY g.company_id IS NULL, g.name
        ", [$companyId, $active]);
    }

    public function qGetModifierGroup($id, $companyId) {
        return $this->qRow("
            SELECT id, name, is_extra, company_id, IFNULL(active, 1) AS active
            FROM {$this->pos}modifier_group
            WHERE id = ?
                AND (company_id = ? OR company_id IS NULL)
            LIMIT 1
        ", [$id, $companyId]);
    }

    // Contra todo lo que la empresa ve: los suyos y las plantillas.
    public function qFindModifierGroupByName($companyId, $name, $exceptId = 0) {
        return $this->qRow("
            SELECT id, company_id, IFNULL(active, 1) AS active
            FROM {$this->pos}modifier_group
            WHERE (company_id = ? OR company_id IS NULL)
                AND TRIM(name) = ?
                AND id <> ?
            LIMIT 1
        ", [$companyId, $name, $exceptId]);
    }

    public function qCountModifierGroups($companyId) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}modifier_group
            WHERE (company_id = ? OR company_id IS NULL)
                AND IFNULL(active, 1) = 1
        ", [$companyId]);
    }

    // $ownOnly = solo los de la empresa (el modal de modificador: a una
    // plantilla no se le agregan opciones). $keepId se incluye aunque este inactivo.
    public function qModifierGroupOptions($companyId, $ownOnly = false, $keepId = 0) {
        $scope = $ownOnly ? 'company_id = ?' : '(company_id = ? OR company_id IS NULL)';

        return $this->qRows("
            SELECT id, name AS valor, company_id, is_extra
            FROM {$this->pos}modifier_group
            WHERE {$scope}
                AND (IFNULL(active, 1) = 1 OR id = ?)
            ORDER BY company_id IS NULL, name
        ", [$companyId, $keepId]);
    }

    public function qCreateModifierGroup($array) {
        return $this->qInsertInto('modifier_group', $array);
    }

    public function qUpdateModifierGroup($array) {
        return $this->qUpdateIn('modifier_group', $array);
    }

    // -- Modificadores (cuelgan de un grupo) --

    // INNER JOIN: un modificador sin grupo no tiene a que empresa pertenecer.
    public function qListModifiers($companyId, $active, $groupId = null) {
        $where = '';
        $data  = [$companyId, $active];

        if ($groupId !== null) {
            $where  = 'AND m.modifier_group_id = ?';
            $data[] = $groupId;
        }

        return $this->qRows("
            SELECT
                m.id,
                m.name,
                m.description,
                m.price,
                m.quantity,
                m.modifier_group_id,
                IFNULL(m.active, 1) AS active,
                g.name AS group_name,
                g.company_id AS group_company_id,
                g.is_extra,
                IFNULL(g.active, 1) AS group_active
            FROM {$this->pos}modifier m
            INNER JOIN {$this->pos}modifier_group g ON g.id = m.modifier_group_id
            WHERE (g.company_id = ? OR g.company_id IS NULL)
                AND IFNULL(m.active, 1) = ?
                {$where}
            ORDER BY g.company_id IS NULL, g.name, m.name
        ", $data);
    }

    public function qGetModifier($id, $companyId) {
        return $this->qRow("
            SELECT
                m.id,
                m.name,
                m.description,
                m.price,
                m.quantity,
                m.modifier_group_id,
                IFNULL(m.active, 1) AS active,
                g.company_id AS group_company_id
            FROM {$this->pos}modifier m
            INNER JOIN {$this->pos}modifier_group g ON g.id = m.modifier_group_id
            WHERE m.id = ?
                AND (g.company_id = ? OR g.company_id IS NULL)
            LIMIT 1
        ", [$id, $companyId]);
    }

    public function qFindModifierByName($groupId, $name, $exceptId = 0) {
        return $this->qRow("
            SELECT id, IFNULL(active, 1) AS active
            FROM {$this->pos}modifier
            WHERE modifier_group_id = ?
                AND TRIM(name) = ?
                AND id <> ?
            LIMIT 1
        ", [$groupId, $name, $exceptId]);
    }

    public function qCreateModifier($array) {
        return $this->qInsertInto('modifier', $array);
    }

    public function qUpdateModifier($array) {
        return $this->qUpdateIn('modifier', $array);
    }

    /*  -- Metodos de pago --
        Base     = company_id de la empresa y branch_id NULL: una sola fila que
                   ven y cobran todas sus sucursales, con un solo orden.
        Terminal = branch_id de una sucursal (Mercado Pago, etc.).
        El alcance se elige al crear o editar (09/12/2026): «Toda la empresa» o «Solo esta sucursal».
        company_id NULL = del sistema (hoy ninguno).
        Orden en todo pro (aquí y en qPaymentMethods de order): primero las base
        y después las terminales, cada grupo por sort. Migración 2026-11-30_metodos-pago-base-empresa. */

    // FROM ... pm + esto: lo que ve la sucursal (el ? es su id). $wholeCompany suma las terminales de las demás sucursales.
    protected function paymentScope($wholeCompany = false) {
        $mine = $wholeCompany
            ? 'pm.company_id = sb.company_id'
            : '(pm.branch_id = sb.id OR (pm.branch_id IS NULL AND pm.company_id = sb.company_id))';

        return "INNER JOIN {$this->bd}branches sb ON sb.id = ?
            WHERE ({$mine} OR pm.company_id IS NULL)";
    }

    public function qListPaymentMethods($branchId, $active) {
        return $this->qRows("
            SELECT
                pm.id, pm.name, pm.code, pm.kind, pm.icon, pm.color, pm.commission, pm.sort,
                pm.is_cash, pm.is_visible, pm.earns_points, pm.company_id, pm.branch_id,
                IFNULL(pm.active, 1) AS active
            FROM {$this->pos}payment_method pm
            {$this->paymentScope()}
                AND IFNULL(pm.active, 1) = ?
            ORDER BY pm.branch_id IS NOT NULL, pm.sort, pm.name, pm.id
        ", [$branchId, $active]);
    }

    public function qGetPaymentMethod($id, $branchId) {
        return $this->qRow("
            SELECT
                pm.id, pm.name, pm.code, pm.kind, pm.icon, pm.color, pm.commission, pm.sort,
                pm.is_cash, pm.is_visible, pm.earns_points, pm.company_id, pm.branch_id,
                IFNULL(pm.active, 1) AS active
            FROM {$this->pos}payment_method pm
            {$this->paymentScope()}
                AND pm.id = ?
            LIMIT 1
        ", [$branchId, $id]);
    }

    // Una base choca con las terminales de cualquier sucursal ($wholeCompany); una terminal, solo con lo que ve su sucursal.
    public function qFindPaymentMethodByName($branchId, $name, $exceptId = 0, $wholeCompany = false) {
        return $this->qRow("
            SELECT pm.id, pm.company_id, pm.branch_id, IFNULL(pm.active, 1) AS active
            FROM {$this->pos}payment_method pm
            {$this->paymentScope($wholeCompany)}
                AND TRIM(pm.name) = ?
                AND pm.id <> ?
            LIMIT 1
        ", [$branchId, $name, $exceptId]);
    }

    public function qFindPaymentMethodByCode($branchId, $code, $exceptId = 0, $wholeCompany = false) {
        return $this->qRow("
            SELECT pm.id, pm.name, pm.company_id, pm.branch_id, IFNULL(pm.active, 1) AS active
            FROM {$this->pos}payment_method pm
            {$this->paymentScope($wholeCompany)}
                AND TRIM(pm.code) = ?
                AND pm.id <> ?
            LIMIT 1
        ", [$branchId, $code, $exceptId]);
    }

    public function qCountPaymentMethods($branchId) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}payment_method pm
            {$this->paymentScope()}
                AND IFNULL(pm.active, 1) = 1
        ", [$branchId]);
    }

    // Las base de la empresa de la sucursal, en el orden de la tabla, activas primero (orderPaymentMethods).
    public function qBasePaymentMethods($branchId) {
        return $this->qRows("
            SELECT pm.id, pm.sort, IFNULL(pm.active, 1) AS active
            FROM {$this->pos}payment_method pm
            INNER JOIN {$this->bd}branches sb ON sb.id = ?
            WHERE pm.company_id = sb.company_id
                AND pm.branch_id IS NULL
            ORDER BY IFNULL(pm.active, 1) DESC, pm.sort, pm.name, pm.id
        ", [$branchId]);
    }

    // Las terminales de la sucursal en el orden de la tabla, activas primero (orderPaymentMethods).
    public function qOwnPaymentMethods($branchId) {
        return $this->qRows("
            SELECT id, sort, IFNULL(active, 1) AS active
            FROM {$this->pos}payment_method
            WHERE branch_id = ?
                AND company_id IS NOT NULL
            ORDER BY IFNULL(active, 1) DESC, sort, name, id
        ", [$branchId]);
    }

    /*  Cobros con el método en otra sucursal (pagos y abonos a crédito). Si hay,
        no puede pasar de toda la empresa a solo esta sucursal: allá dejaría de
        verse en su turno y en sus cierres. */
    public function qPaymentMethodUsesElsewhere($id, $branchId) {
        return $this->qCount("
            SELECT
                (SELECT COUNT(*) FROM {$this->pos}payment    WHERE payment_method_id = ? AND NOT (branch_id <=> ?))
              + (SELECT COUNT(*) FROM {$this->pos}receivable WHERE payment_method_id = ? AND NOT (branch_id <=> ?))
        ", [$id, $branchId, $id, $branchId]);
    }

    public function qCreatePaymentMethod($array) {
        return $this->qInsertInto('payment_method', $array);
    }

    public function qUpdatePaymentMethod($array) {
        return $this->qUpdateIn('payment_method', $array);
    }

    // -- Reglas de Ventas por sucursal (branch_setting; sin fila = los DEFAULT de la columna) --

    const LAYAWAY_MIN_DEFAULT = 30;

    public function qLayawayMinPercent($branchId) {
        $row = $this->qRow("
            SELECT layaway_min_percent
            FROM {$this->pos}branch_setting
            WHERE branch_id = ?
            LIMIT 1
        ", [$branchId]);

        return $row ? (float) $row['layaway_min_percent'] : (float) self::LAYAWAY_MIN_DEFAULT;
    }

    public function qSaveLayawayMinPercent($branchId, $percent) {
        return $this->_CUD("
            INSERT INTO {$this->pos}branch_setting (branch_id, layaway_min_percent)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE layaway_min_percent = VALUES(layaway_min_percent), updated_at = NOW()
        ", [$branchId, $percent]);
    }

    // -- Descuentos: motivos de descuento (por empresa; NULL = plantilla) --
    /*  La plantilla no se toca: cuando una empresa la cambia se guarda su propia
        copia con la misma clave (code), y esa copia la reemplaza solo para ella,
        activa o no. La misma regla vale en caja: qDiscountReasons (order/mdl). */

    // Los motivos que le tocan a la empresa. Espera dos placeholders: company_id y company_id.
    private function discountScope() {
        return "(d.company_id = ? OR (d.company_id IS NULL AND NOT EXISTS (
                    SELECT 1
                    FROM {$this->pos}discount_reason o
                    WHERE o.company_id = ? AND o.code = d.code
                )))";
    }

    // Primero las plantillas de Huubie y después las propias, cada grupo por nombre.
    public function qListDiscounts($companyId, $active) {
        return $this->qRows("
            SELECT
                d.id, d.code, d.name, d.max_percent, d.requires_authorization, d.company_id,
                IFNULL(d.active, 1) AS active
            FROM {$this->pos}discount_reason d
            WHERE " . $this->discountScope() . "
                AND IFNULL(d.active, 1) = ?
            ORDER BY (d.company_id IS NOT NULL), d.name
        ", [$companyId, $companyId, $active]);
    }

    // from_template = 1: es la plantilla o la copia que la reemplaza (su clave no cambia).
    public function qGetDiscount($id, $companyId) {
        return $this->qRow("
            SELECT
                d.id, d.code, d.name, d.max_percent, d.requires_authorization, d.company_id,
                IFNULL(d.active, 1) AS active,
                EXISTS (
                    SELECT 1
                    FROM {$this->pos}discount_reason t
                    WHERE t.company_id IS NULL AND t.code = d.code
                ) AS from_template
            FROM {$this->pos}discount_reason d
            WHERE d.id = ?
                AND (d.company_id = ? OR d.company_id IS NULL)
            LIMIT 1
        ", [$id, $companyId]);
    }

    // La copia con la que la empresa reemplazó una plantilla.
    public function qOwnDiscountId($companyId, $code) {
        return $this->qRow("
            SELECT id
            FROM {$this->pos}discount_reason
            WHERE company_id = ? AND code = ?
            ORDER BY id
            LIMIT 1
        ", [$companyId, $code]);
    }

    public function qFindDiscountByName($companyId, $name, $exceptId = 0) {
        return $this->qRow("
            SELECT d.id, d.company_id, IFNULL(d.active, 1) AS active
            FROM {$this->pos}discount_reason d
            WHERE " . $this->discountScope() . "
                AND TRIM(d.name) = ?
                AND d.id <> ?
            LIMIT 1
        ", [$companyId, $companyId, $name, $exceptId]);
    }

    public function qFindDiscountByCode($companyId, $code, $exceptId = 0) {
        return $this->qRow("
            SELECT d.id, d.name, d.company_id, IFNULL(d.active, 1) AS active
            FROM {$this->pos}discount_reason d
            WHERE " . $this->discountScope() . "
                AND TRIM(d.code) = ?
                AND d.id <> ?
            LIMIT 1
        ", [$companyId, $companyId, $code, $exceptId]);
    }

    public function qCountDiscounts($companyId) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->pos}discount_reason d
            WHERE " . $this->discountScope() . "
                AND IFNULL(d.active, 1) = 1
        ", [$companyId, $companyId]);
    }

    public function qCreateDiscount($array) {
        return $this->qInsertInto('discount_reason', $array);
    }

    public function qUpdateDiscount($array) {
        return $this->qUpdateIn('discount_reason', $array);
    }

    // -- Promociones (por empresa; propuesta-promociones.html) --
    /*  Un producto es de la empresa o de una sucursal y las categorías son por
        sucursal: la promo guarda TODOS los ids de la empresa con ese nombre (A7).
        Así entra el de todas las sucursales y el «propio» de cada una. Las
        sucursales donde vale van aparte (all_branches o promotion_branch). */

    public function qListPromotions($companyId) {
        return $this->qRows("
            SELECT
                id, name, kind, scope, IFNULL(code, '') AS code, buy_qty, pay_qty, percent, amount, min_amount,
                max_discount, max_uses, max_per_customer, weekdays,
                IFNULL(TIME_FORMAT(start_time, '%H:%i'), '') AS start_time,
                IFNULL(TIME_FORMAT(end_time, '%H:%i'), '')   AS end_time,
                IFNULL(start_date, '') AS start_date,
                IFNULL(end_date, '')   AS end_date,
                stacks_card, all_branches, active
            FROM {$this->pos}promotion
            WHERE company_id = ?
            ORDER BY active DESC, id DESC
        ", [$companyId]);
    }

    public function qGetPromotion($id, $companyId) {
        return $this->qRow("
            SELECT
                id, name, IFNULL(description, '') AS description, kind, scope, IFNULL(code, '') AS code,
                buy_qty, pay_qty, percent, amount, min_amount, max_discount, max_uses, max_per_customer, weekdays,
                IFNULL(TIME_FORMAT(start_time, '%H:%i'), '') AS start_time,
                IFNULL(TIME_FORMAT(end_time, '%H:%i'), '')   AS end_time,
                IFNULL(start_date, '') AS start_date,
                IFNULL(end_date, '')   AS end_date,
                stacks_card, all_branches, active
            FROM {$this->pos}promotion
            WHERE id = ?
                AND company_id = ?
            LIMIT 1
        ", [$id, $companyId]);
    }

    public function qFindPromotionByName($companyId, $name, $exceptId = 0) {
        return $this->qRow("
            SELECT id, active
            FROM {$this->pos}promotion
            WHERE company_id = ?
                AND TRIM(name) = ?
                AND id <> ?
            LIMIT 1
        ", [$companyId, $name, $exceptId]);
    }

    // La clave de cupón no se repite entre las promociones encendidas de la empresa.
    public function qFindActivePromotionByCode($companyId, $code, $exceptId = 0) {
        return $this->qRow("
            SELECT id, name
            FROM {$this->pos}promotion
            WHERE company_id = ?
                AND active = 1
                AND TRIM(code) = ?
                AND id <> ?
            LIMIT 1
        ", [$companyId, $code, $exceptId]);
    }

    public function qCountPromotions($companyId) {
        return $this->qCount("SELECT COUNT(*) FROM {$this->pos}promotion WHERE company_id = ? AND active = 1", [$companyId]);
    }

    public function qCreatePromotion($array) {
        return $this->qInsertInto('promotion', $array);
    }

    public function qUpdatePromotion($array) {
        return $this->qUpdateIn('promotion', $array);
    }

    /*  Lo que se elige en el formulario: nombres de producto únicos de la
        empresa, con su precio (o rango) y las categorías donde está (el
        ejemplo «Así se ve en caja» de una promo por categoría usa sus productos). */
    public function qPromoProductOptions($companyId) {
        return $this->qRows("
            SELECT
                MIN(TRIM(p.name))      AS name,
                MIN(IFNULL(p.price, 0)) AS price_min,
                MAX(IFNULL(p.price, 0)) AS price_max,
                GROUP_CONCAT(DISTINCT TRIM(c.name) ORDER BY c.name SEPARATOR '||') AS cats
            FROM {$this->pos}product p
            LEFT JOIN {$this->pos}category c ON c.id = p.category_id
            WHERE p.company_id = ?
                AND p.kind IN ('product', 'service')
                AND IFNULL(p.is_custom, 0) = 0
                AND IFNULL(p.active, 1) = 1
                AND TRIM(p.name) <> ''
            GROUP BY LOWER(TRIM(p.name))
            ORDER BY name
        ", [$companyId]);
    }

    // Nombres de categoría únicos entre las sucursales de la empresa.
    public function qPromoCategoryOptions($companyId) {
        return $this->qRows("
            SELECT MIN(TRIM(c.name)) AS name
            FROM {$this->pos}category c
            INNER JOIN {$this->bd}branches b ON b.id = c.branch_id
            WHERE b.company_id = ?
                AND IFNULL(c.active, 1) = 1
                AND TRIM(c.name) <> ''
            GROUP BY LOWER(TRIM(c.name))
            ORDER BY name
        ", [$companyId]);
    }

    public function qCompanyBranches($companyId) {
        return $this->qRows("
            SELECT id, name
            FROM {$this->bd}branches
            WHERE company_id = ?
                AND IFNULL(is_active, 1) = 1
            ORDER BY id
        ", [$companyId]);
    }

    // Todos los productos de la empresa con esos nombres (activos o no). La collation ya ignora mayúsculas.
    public function qProductIdsByNames($companyId, array $names) {
        if (!$names) return [];

        return array_map('intval', array_column($this->qRows("
            SELECT id
            FROM {$this->pos}product
            WHERE company_id = ?
                AND kind IN ('product', 'service')
                AND IFNULL(is_custom, 0) = 0
                AND TRIM(name) IN ({$this->qIn($names)})
        ", array_merge([$companyId], $names)), 'id'));
    }

    public function qCategoryIdsByNames($companyId, array $names) {
        if (!$names) return [];

        return array_map('intval', array_column($this->qRows("
            SELECT c.id
            FROM {$this->pos}category c
            INNER JOIN {$this->bd}branches b ON b.id = c.branch_id
            WHERE b.company_id = ?
                AND TRIM(c.name) IN ({$this->qIn($names)})
        ", array_merge([$companyId], $names)), 'id'));
    }

    // Nombres (sin repetir) de lo que aplica: [promotion_id => [nombres]].
    public function qPromotionProductNames(array $ids) {
        return $this->qPromotionNames($ids, 'promotion_product', 'product', 'product_id');
    }

    public function qPromotionCategoryNames(array $ids) {
        return $this->qPromotionNames($ids, 'promotion_category', 'category', 'category_id');
    }

    private function qPromotionNames(array $ids, $pivot, $table, $column) {
        if (!$ids) return [];

        $out = [];

        foreach ($this->qRows("
            SELECT x.promotion_id, MIN(TRIM(t.name)) AS name
            FROM {$this->pos}{$pivot} x
            INNER JOIN {$this->pos}{$table} t ON t.id = x.{$column}
            WHERE x.promotion_id IN ({$this->qIn($ids)})
            GROUP BY x.promotion_id, LOWER(TRIM(t.name))
            ORDER BY name
        ", $ids) as $r) {
            $out[(int) $r['promotion_id']][] = $r['name'];
        }

        return $out;
    }

    // Sucursales elegidas: [promotion_id => [['id', 'name']]].
    public function qPromotionBranches(array $ids) {
        if (!$ids) return [];

        $out = [];

        foreach ($this->qRows("
            SELECT pb.promotion_id, b.id, b.name
            FROM {$this->pos}promotion_branch pb
            INNER JOIN {$this->bd}branches b ON b.id = pb.branch_id
            WHERE pb.promotion_id IN ({$this->qIn($ids)})
            ORDER BY b.id
        ", $ids) as $r) {
            $out[(int) $r['promotion_id']][] = ['id' => (int) $r['id'], 'name' => $r['name']];
        }

        return $out;
    }

    // Pivotes puros (db-rules): se reescriben completos al guardar. Solo dentro de transaction().
    public function qClearPromotionPivots($promotionId) {
        foreach (['promotion_product', 'promotion_category', 'promotion_branch'] as $pivot) {
            if ($this->_CUD("DELETE FROM {$this->pos}{$pivot} WHERE promotion_id = ?", [$promotionId]) !== true) return false;
        }

        return true;
    }

    // $column: 'product_id', 'category_id' o 'branch_id'. Ids sin repetir.
    public function qFillPromotionPivot($pivot, $column, $promotionId, array $ids) {
        if (!$ids) return true;

        return $this->qInsertInto($pivot, [
            'values' => ['promotion_id', $column],
            'data'   => array_map(fn ($id) => [$promotionId, (int) $id], array_values(array_unique($ids)))
        ]);
    }

    /*  Ventas que usaron cada promo (vivas, no canceladas): ventas, piezas en la
        promo y ahorro dado. [promotion_id => [...]]. */
    public function qPromotionStats(array $ids) {
        if (!$ids) return [];

        $in  = $this->qIn($ids);
        $out = [];

        foreach ($this->qRows("
            SELECT x.promotion_id, COUNT(DISTINCT x.sale_id) AS sales, SUM(x.pieces) AS pieces, SUM(x.saved) AS saved
            FROM (
                SELECT d.promotion_id, d.sale_id, d.quantity AS pieces, IFNULL(d.discount_amount, 0) AS saved
                FROM {$this->pos}detail_sale d
                WHERE d.promotion_id IN ({$in})
                    AND IFNULL(d.active, 1) = 1
                UNION ALL
                SELECT s.promotion_id, s.id, 0, IFNULL(s.discount_amount, 0)
                FROM {$this->pos}sale s
                WHERE s.promotion_id IN ({$in})
            ) x
            INNER JOIN {$this->pos}sale s ON s.id = x.sale_id
            WHERE IFNULL(s.active, 1) = 1
                AND IFNULL(s.sale_status_id, 0) <> 4
            GROUP BY x.promotion_id
        ", array_merge($ids, $ids)) as $r) {
            $out[(int) $r['promotion_id']] = ['sales' => (int) $r['sales'], 'pieces' => (float) $r['pieces'], 'saved' => (float) $r['saved']];
        }

        return $out;
    }

    /*  Resultados de una promo entre dos fechas, por sucursal: ventas, piezas en
        la promo, ahorro dado y lo que se cobró en esas ventas. $to va excluida. */
    public function qPromotionResults($promotionId, $from, $to) {
        return $this->qRows("
            SELECT
                t.branch_id,
                IFNULL(b.name, 'Sin sucursal') AS branch,
                COUNT(*)      AS sales,
                SUM(t.pieces) AS pieces,
                SUM(t.saved)  AS saved,
                SUM(t.total)  AS sold
            FROM (
                SELECT
                    s.id,
                    s.branch_id,
                    IFNULL(s.total, 0) AS total,
                    (
                        SELECT IFNULL(SUM(d.quantity), 0)
                        FROM {$this->pos}detail_sale d
                        WHERE d.sale_id = s.id AND d.promotion_id = ? AND IFNULL(d.active, 1) = 1
                    ) AS pieces,
                    (
                        SELECT IFNULL(SUM(d.discount_amount), 0)
                        FROM {$this->pos}detail_sale d
                        WHERE d.sale_id = s.id AND d.promotion_id = ? AND IFNULL(d.active, 1) = 1
                    ) + IF(s.promotion_id = ?, IFNULL(s.discount_amount, 0), 0) AS saved
                FROM {$this->pos}sale s
                WHERE IFNULL(s.active, 1) = 1
                    AND IFNULL(s.sale_status_id, 0) <> 4
                    AND s.created_at >= ?
                    AND s.created_at < ?
                    AND (
                        s.promotion_id = ?
                        OR EXISTS (
                            SELECT 1
                            FROM {$this->pos}detail_sale d
                            WHERE d.sale_id = s.id AND d.promotion_id = ? AND IFNULL(d.active, 1) = 1
                        )
                    )
            ) t
            LEFT JOIN {$this->bd}branches b ON b.id = t.branch_id
            GROUP BY t.branch_id, b.name
            ORDER BY b.name
        ", [$promotionId, $promotionId, $promotionId, $from, $to, $promotionId, $promotionId]);
    }
}
