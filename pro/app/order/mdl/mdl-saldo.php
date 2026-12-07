<?php
/*  Apartado y cuenta pendiente (plan-ventas-saldo.html, 29/11/2026).

    Va aparte de mdl-order.php, que es compartido con Pedidos y no se toca.
    Lo usan ctrl-ventas, ctrl-historial, ctrl-tickets, ctrl-clientes y
    ticket.php con `use SaleBalance;`.

    Reglas que no se ven en el codigo de un vistazo:
      - Las dos formas de dejar saldo son la misma venta V en estado 2
        (Pendiente). Lo cobrado hoy es payment y entra al corte.
          credito    entregada + cargo en receivable (CreditLedger), con el
                     tope del cliente o sin tope; pide la casilla «Vender a
                     crédito» (core::SELL_CREDIT)
          apartado   SIN entregar (delivery_status 0), fecha para recoger en
                     sale.delivery_date, sin cargo y sin salir del almacen
      - La «cuenta pendiente» (cargo «Pendiente venta V…») ya no se crea desde
        el 06/12/2026: es el credito sin tope. Solo se sigue leyendo.
      - El anticipo minimo del apartado es de la sucursal (branch_setting,
        Catalogo > Metodos de pago). Sin fila vale LAYAWAY_MIN_DEFAULT, el
        mismo DEFAULT de la columna.
      - Todo es protected: Permission::dispatch ejecuta cualquier metodo publico
        del ctrl que llegue en `opc`, y los de un trait cuentan como suyos. */
trait SaleBalance {

    // -- Reglas de la sucursal --

    // Anticipo minimo de un apartado, en % del total.
    protected function qLayawayMinPercent($branchId) {
        $row = $this->qRow("
            SELECT layaway_min_percent
            FROM {$this->pos}branch_setting
            WHERE branch_id = ?
            LIMIT 1
        ", [$branchId]);

        return $row ? (float) $row['layaway_min_percent'] : 30.0;
    }

    // Lo minimo que se cobra al apartar $due, redondeado al centavo hacia arriba.
    protected function layawayMinimum($due, $percent) {
        return round(ceil(round($due * $percent, 4)) / 100, 2);
    }

    // -- Apartado --

    // Un apartado vivo: venta V sin entregar. Toda V que no se aparta nace entregada.
    protected function isLayaway($sale) {
        return (int) $sale['sale_status_id'] !== self::CANCELLED && (int) $sale['delivery_status'] === 0;
    }

    /*  ready = ya no resta nada (se entrega aunque haya vencido) · expired =
        resta y paso la fecha (D3b: sigue apartado hasta que el Dueño decida) ·
        open = resta y sigue en plazo. */
    protected function layawayState($pickup, $balance) {
        if ($balance <= 0.005) return 'ready';

        return (string) $pickup !== '' && $pickup < date('Y-m-d') ? 'expired' : 'open';
    }

    // '' = la fecha para recoger sirve. $date viene de postDate (null = invalida o vacia).
    protected function pickupProblem($date) {
        if ($date === null)                              return 'Elige hasta qué día se aparta.';
        if ($date < date('Y-m-d'))                       return 'La fecha para recoger no puede ser de un día pasado.';
        if ($date > date('Y-m-d', strtotime('+1 year'))) return 'Un apartado dura a lo más un año.';

        return '';
    }

    // -- Cuenta pendiente: lectura --

    /*  El cargo vivo de la venta con lo que separa un credito de una cuenta
        pendiente: las dos son 'cargo' en receivable y la pendiente nacio con la
        descripcion «Pendiente venta V…». Null = sin cargo. */
    protected function qSaleChargeInfo($saleId) {
        return $this->qRow("
            SELECT id, amount, customer_id, IFNULL(description, '') AS description, due_date
            FROM {$this->pos}receivable
            WHERE sale_id = ?
                AND kind = 'cargo'
                AND IFNULL(active, 1) = 1
                AND deleted_at IS NULL
            ORDER BY id
            LIMIT 1
        ", [$saleId]);
    }

    protected function isPendingCharge($charge) {
        return $charge && strpos((string) $charge['description'], 'Pendiente venta ') === 0;
    }

    /*  Lo que el cliente debe en cuentas pendientes: cargos «Pendiente venta V…»
        menos sus abonos (cada abono lleva su sale_id). Es parte de qCreditDebt,
        que suma todos los cargos. */
    protected function qPendingDebt($customerId) {
        $row = $this->qRow("
            SELECT IFNULL(SUM(IF(r.kind = 'cargo', r.amount, -r.amount)), 0) AS debt
            FROM {$this->pos}receivable r
            INNER JOIN {$this->pos}receivable c
                ON c.sale_id = r.sale_id
                AND c.kind = 'cargo'
                AND c.description LIKE 'Pendiente venta %'
                AND IFNULL(c.active, 1) = 1
                AND c.deleted_at IS NULL
            WHERE r.customer_id = ?
                AND r.kind IN ('cargo', 'abono')
                AND IFNULL(r.active, 1) = 1
                AND r.deleted_at IS NULL
        ", [$customerId]);

        return $row ? max(round((float) $row['debt'], 2), 0) : 0.0;
    }
}
