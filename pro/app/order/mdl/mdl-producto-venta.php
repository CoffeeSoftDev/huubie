<?php
/*  La ficha de un producto dentro del detalle de una venta (Ventas ›
    Vendido, 08/12/2026): sus datos, lo que hay en cada sucursal y sus
    últimos movimientos.

    Va aparte de mdl-order.php, que es compartido con Pedidos. Lo usa
    ctrl-historial con `use SaleProductSheet;`.

    Reglas que no se ven en el código de un vistazo:
      - Movimientos = los de Inventarios (vista inventory_movement: entradas,
        salidas, traspasos, ajustes y cancelaciones) + las ventas y pedidos
        que NO dejaron salida en el almacén (producto sin inventario). La
        venta de un producto con inventario ya sale en Inventarios como su
        salida: así no se cuenta dos veces.
      - Ventas y pedidos: solo Pendiente y Pagado (ni cotizaciones ni
        cancelados), de toda la empresa.
      - Si la base de Inventarios no existe en el servidor, _Read devuelve
        vacío: la ficha sale sin existencias ni movimientos del almacén.
      - Todo es protected: Permission::dispatch ejecuta cualquier método
        público del ctrl que llegue en `opc`, y los de un trait cuentan como suyos. */
trait SaleProductSheet {

    private function qSheetInv() {
        return 'fayxzvov_inventarios.';
    }

    // El producto del Catálogo, de la empresa. Los pasteles personalizados no tienen ficha.
    protected function qSheetProduct($id, $companyId) {
        return $this->qRow("
            SELECT
                p.id,
                p.name,
                p.kind,
                p.unit_id,
                IFNULL(p.sku, '')            AS sku,
                IFNULL(p.barcode, '')        AS barcode,
                IFNULL(p.image, '')          AS image,
                IFNULL(p.price, 0)           AS price,
                IFNULL(p.cost, 0)            AS cost,
                IFNULL(p.is_inventoriable, 0) AS is_inventoriable,
                IFNULL(TRIM(c.name), '')     AS category
            FROM {$this->pos}product p
            LEFT JOIN {$this->pos}category c ON c.id = p.category_id
            WHERE p.id = ?
                AND p.company_id = ?
                AND IFNULL(p.is_custom, 0) = 0
            LIMIT 1
        ", [$id, $companyId]);
    }

    // Código de su unidad y mínimo de su ficha de inventario (vacíos si no tiene).
    protected function qSheetInventory($productId, $unitId) {
        $inv = $this->qSheetInv();

        return $this->qRow("
            SELECT
                (SELECT u.code FROM {$inv}unit u WHERE u.id = ? LIMIT 1) AS unit,
                (SELECT pi.stock_min FROM {$inv}product_inventory pi WHERE pi.product_id = ? AND pi.active = 1 LIMIT 1) AS stock_min
        ", [$unitId, $productId]);
    }

    // Cada sucursal activa de la empresa con lo que hay del producto en sus almacenes (0 si no hay). La Matriz primero.
    protected function qSheetStock($productId, $companyId) {
        $inv = $this->qSheetInv();

        return $this->qRows("
            SELECT b.id, b.name, IFNULL(SUM(s.quantity), 0) AS quantity
            FROM {$this->bd}branches b
            LEFT JOIN {$inv}warehouse w ON w.branch_id = b.id AND w.active = 1
            LEFT JOIN {$inv}stock s     ON s.warehouse_id = w.id AND s.product_id = ? AND s.active = 1
            WHERE b.company_id = ?
                AND IFNULL(b.is_active, 1) = 1
            GROUP BY b.id, b.name
            ORDER BY MAX(IFNULL(w.is_main, 0)) DESC, b.id
        ", [$productId, $companyId]);
    }

    // Los últimos movimientos del producto en Inventarios, en toda la empresa. occurred_at se ve; sort_at ordena (el kárdex igual).
    protected function qSheetStockMoves($productId, $companyId, $limit) {
        $inv   = $this->qSheetInv();
        $limit = max(1, (int) $limit);

        return $this->qRows("
            SELECT
                m.movement_type,
                m.folio,
                IFNULL(m.concept, '')  AS concept,
                m.quantity,
                m.stock_prev,
                m.stock_post,
                m.occurred_at,
                m.sort_at,
                IFNULL(w.name, '')     AS warehouse,
                IFNULL(b.name, '')     AS branch
            FROM {$inv}inventory_movement m
            LEFT JOIN {$inv}warehouse w     ON w.id = m.warehouse_id
            LEFT JOIN {$this->bd}branches b ON b.id = m.branch_id
            WHERE m.product_id = ?
                AND m.company_id = ?
            ORDER BY m.sort_at DESC, m.movement_uid DESC
            LIMIT {$limit}
        ", [$productId, $companyId]);
    }

    // Las últimas ventas y pedidos vivos que llevan el producto, en toda la empresa.
    protected function qSheetSales($productId, $companyId, $limit) {
        $limit = max(1, (int) $limit);

        return $this->qRows("
            SELECT
                s.id               AS sale_id,
                s.folio,
                s.sale_type_id,
                d.quantity,
                s.created_at,
                IFNULL(b.name, '') AS branch
            FROM {$this->pos}detail_sale d
            INNER JOIN {$this->pos}sale s    ON s.id = d.sale_id
            INNER JOIN {$this->bd}branches b ON b.id = s.branch_id
            WHERE d.product_id = ?
                AND b.company_id = ?
                AND IFNULL(d.active, 1) = 1
                AND IFNULL(s.active, 1) = 1
                AND s.sale_status_id IN (2, 3)
            ORDER BY s.created_at DESC, d.id DESC
            LIMIT {$limit}
        ", [$productId, $companyId]);
    }

    // De esas ventas, las que ya sacaron el producto del almacén: su movimiento ya está en Inventarios.
    protected function qSheetSalesWithOutflow($productId, array $saleIds) {
        if (!$saleIds) return [];

        $inv = $this->qSheetInv();

        return array_map('intval', array_column($this->qRows("
            SELECT DISTINCT o.sale_id
            FROM {$inv}inventory_outflow o
            INNER JOIN {$inv}detail_inventory_outflow d
                ON d.inventory_outflow_id = o.id
                AND d.active = 1
            WHERE o.sale_id IN ({$this->qIn($saleIds)})
                AND d.product_id = ?
                AND o.active = 1
        ", array_merge(array_values($saleIds), [$productId])), 'sale_id'));
    }
}
