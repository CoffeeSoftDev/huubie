<?php
/*  Kiosco de autocobro (fase K1): consultas de la pantalla publica
    (ctrl-kiosco.php, SIN sesion) y del boton «Ticket del kiosco» de Ventas
    (ctrl-ventas.php). Se usa con `use KioskOrders;`.

    Reglas que no se ven en el codigo de un vistazo:
      - El pedido del kiosco no es una venta: vive en kiosk_order hasta que la
        caja lo cobra en Ventas. Ahi nace la venta normal y kiosk_order guarda
        su sale_id (status 'paid').
      - Numero de llamado: por sucursal y por dia, empieza en 1. Se calcula con
        los kioscos de la sucursal apartados (FOR UPDATE): dos pantallas no
        sacan el mismo numero.
      - Un ticket solo se cobra el mismo dia y en su sucursal.
      - Todo es protected: Permission::dispatch ejecuta cualquier metodo publico
        del ctrl que llegue en `opc`, y los de un trait cuentan como suyos. */
trait KioskOrders {

    // -- Kiosco --

    // El kiosco del enlace con su sucursal, su empresa y la marca de la tienda en linea (si la hay).
    protected function qKioskByToken($token) {
        return $this->qRow("
            SELECT
                k.id,
                k.branch_id,
                k.name,
                k.active,
                IFNULL(b.name, '')      AS branch,
                IFNULL(b.logo, '')      AS branch_logo,
                b.company_id,
                IFNULL(co.name, '')     AS company,
                IFNULL(co.logo, '')     AS company_logo,
                IFNULL(os.title, '')    AS title,
                IFNULL(os.accent, '')   AS accent
            FROM {$this->pos}kiosk k
            INNER JOIN {$this->bd}branches b   ON b.id  = k.branch_id AND IFNULL(b.is_active, 1) = 1
            INNER JOIN {$this->bd}companies co ON co.id = b.company_id
            LEFT JOIN {$this->pos}online_store os ON os.branch_id = k.branch_id
            WHERE k.token = ?
            LIMIT 1
        ", [$token]);
    }

    // Aparta los kioscos de la sucursal mientras se saca el numero de llamado.
    protected function qLockBranchKiosks($branchId) {
        return $this->qRows("SELECT id FROM {$this->pos}kiosk WHERE branch_id = ? FOR UPDATE", [$branchId]);
    }

    protected function qNextCallNumber($branchId, $dayStart) {
        return $this->qCount("
            SELECT IFNULL(MAX(call_number), 0) + 1
            FROM {$this->pos}kiosk_order
            WHERE branch_id = ?
                AND created_at >= ?
        ", [$branchId, $dayStart]);
    }

    // Pedidos de ese kiosco desde $since (tope por hora: el enlace es publico).
    protected function qKioskOrdersSince($kioskId, $since) {
        return $this->qCount("SELECT COUNT(*) FROM {$this->pos}kiosk_order WHERE kiosk_id = ? AND created_at >= ?", [$kioskId, $since]);
    }

    // El ultimo pedido de ese kiosco desde $since, con su numero de renglones (doble toque en «Confirmar»).
    protected function qRecentKioskOrder($kioskId, $since) {
        return $this->qRow("
            SELECT
                ko.id,
                ko.total,
                ko.service,
                (SELECT COUNT(*) FROM {$this->pos}kiosk_order_line l WHERE l.kiosk_order_id = ko.id) AS lines_count
            FROM {$this->pos}kiosk_order ko
            WHERE ko.kiosk_id = ?
                AND ko.created_at >= ?
            ORDER BY ko.id DESC
            LIMIT 1
        ", [$kioskId, $since]);
    }

    protected function qKioskOrderBrief($id) {
        return $this->qRow("SELECT id, call_number, service, total, created_at FROM {$this->pos}kiosk_order WHERE id = ? LIMIT 1", [$id]);
    }

    protected function qCreateKioskOrder($array) {
        return $this->qInsertInto('kiosk_order', $array);
    }

    protected function qCreateKioskLine($array) {
        return $this->qInsertInto('kiosk_order_line', $array);
    }

    // -- Ticket (Ventas) --

    // El ticket de esta sucursal con su estado; $lock = true lo aparta (cobro).
    protected function qKioskTicket($id, $branchId, $lock = false) {
        return $this->qRow("
            SELECT
                ko.id,
                ko.branch_id,
                ko.call_number,
                ko.service,
                ko.status,
                ko.total,
                ko.sale_id,
                ko.created_at,
                IFNULL(k.name, '') AS kiosk
            FROM {$this->pos}kiosk_order ko
            LEFT JOIN {$this->pos}kiosk k ON k.id = ko.kiosk_id
            WHERE ko.id = ?
                AND ko.branch_id = ?
            LIMIT 1
            " . ($lock ? 'FOR UPDATE' : '') . "
        ", [$id, $branchId]);
    }

    protected function qKioskTicketLines($orderId) {
        return $this->qRows("
            SELECT product_id, name, price, quantity
            FROM {$this->pos}kiosk_order_line
            WHERE kiosk_order_id = ?
            ORDER BY id
        ", [$orderId]);
    }

    protected function qMarkKioskPaid($orderId, $saleId) {
        return $this->_CUD("
            UPDATE {$this->pos}kiosk_order
            SET status = 'paid', sale_id = ?, paid_at = NOW()
            WHERE id = ?
                AND status = 'open'
        ", [$saleId, $orderId]);
    }
}
