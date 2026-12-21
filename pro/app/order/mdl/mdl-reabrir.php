<?php
/*  Reabrir una venta de mostrador («Editar», 21/12/2026): vuelve a la caja
    con el MISMO folio para cambiarle productos, cliente, descuento o forma de
    pago, y se cobra otra vez. Como «Reabrir cuenta» de Soft Restaurant.

    Lo usan ctrl-historial (que salga «Editar» en la lista y en el detalle) y
    ctrl-ventas (contraseña, abrirla en la caja y guardarla). Va con
    `use SaleReopen;`.

    Reglas que no se ven en el codigo de un vistazo:
      - Casilla «Reabrir venta» de pos-ventas (core::REOPEN_SALE, migración
        2026-12-21_permiso-reabrir-venta). Antes de abrirla pide la
        contraseña de quien edita (ctrl-ventas › reopenKey): deja un pase en
        la sesión para esa venta (REOPEN_PASS_TTL) que editSale gasta.
      - Solo una V viva de la sucursal activa y del turno abierto: el corte de
        un turno cerrado no cambia. Un apartado no se edita (se entrega o se
        cancela). Una venta con tarjeta de lealtad tampoco: sus puntos,
        sellos, premio o regalo no se recalculan; se cancela y se vende otra vez.
      - version: la foto de la venta al abrirla (total, estado, cliente y sus
        pagos vivos). Si mientras se edita alguien la cobra, le abona, le
        quita un pago o la cancela, no se guarda (409) y se abre otra vez.
      - Todo es protected: Permission::dispatch ejecuta cualquier metodo
        publico del ctrl que llegue en `opc`, y los de un trait cuentan como suyos. */
trait SaleReopen {

    // -- Lectura --

    /*  La venta como la necesita reabrir. $lock: bloqueada hasta el commit
        (solo dentro de transaction(), después del turno). payment_ids: los
        pagos vivos, para la version. */
    protected function qReopenSale($id, $lock = false) {
        $for = $lock ? 'FOR UPDATE' : '';

        return $this->qRow("
            SELECT
                s.id,
                s.folio,
                s.branch_id,
                s.customer_id,
                s.sale_status_id,
                s.delivery_status,
                s.turn_id,
                s.card_id,
                s.note,
                s.subtotal,
                s.discount_amount,
                s.discount_percent,
                s.discount_reason_id,
                s.discount_note,
                s.promotion_id,
                IFNULL(s.tip_amount, 0) AS tip_amount,
                s.total,
                s.updated_at,
                {$this->qCutSql('s')},
                {$this->qPaidSql('s')} AS paid,
                (SELECT GROUP_CONCAT(p.id ORDER BY p.id)
                   FROM {$this->pos}payment p
                  WHERE p.sale_id = s.id
                    AND IFNULL(p.active, 1) = 1
                    AND p.deleted_at IS NULL) AS payment_ids
            FROM {$this->pos}sale s
            WHERE s.id = ?
                AND s.branch_id = ?
                AND s.sale_type_id = 3
                AND IFNULL(s.active, 1) = 1
            LIMIT 1
            {$for}
        ", [$id, $this->branchId()]);
    }

    // Los renglones vivos con su descuento manual (motivo) o su promoción, para volver a armar el ticket.
    protected function qReopenLines($saleId) {
        return $this->qRows("
            SELECT
                d.product_id,
                IFNULL(d.name, '')            AS name,
                d.price,
                d.quantity,
                IFNULL(d.details, '')         AS details,
                IFNULL(d.discount_amount, 0)  AS discount_amount,
                d.discount_reason_id,
                d.promotion_id
            FROM {$this->pos}detail_sale d
            WHERE d.sale_id = ?
                AND IFNULL(d.active, 1) = 1
            ORDER BY d.id
        ", [$saleId]);
    }

    // La clave del cupón que usó la venta (promoción de la venta o de un renglón). '' = ninguno.
    protected function qReopenCoupon($saleId) {
        $row = $this->qRow("
            SELECT pr.code
            FROM {$this->pos}promotion pr
            WHERE IFNULL(pr.code, '') <> ''
                AND (
                    pr.id = (SELECT s.promotion_id FROM {$this->pos}sale s WHERE s.id = ?)
                    OR pr.id IN (SELECT d.promotion_id FROM {$this->pos}detail_sale d WHERE d.sale_id = ? AND IFNULL(d.active, 1) = 1)
                )
            LIMIT 1
        ", [$saleId, $saleId]);

        return $row ? (string) $row['code'] : '';
    }

    // El turno abierto de la sucursal activa (0 = ninguno). Sin bloqueo: para la pantalla.
    protected function reopenTurnId() {
        $turn = $this->qOpenTurn($this->branchId());

        return $turn ? (int) $turn['id'] : 0;
    }

    // -- Reglas --

    // Casilla «Reabrir venta» (al inicio solo el Dueño; se da a otro rol en Configuración › Roles).
    protected function canReopen() {
        return Permission::can('pos-ventas', self::REOPEN_SALE);
    }

    protected function needReopen() {
        if ($this->canReopen()) return null;

        return ['status' => 403, 'message' => 'Tu rol no tiene permiso para reabrir ventas: lo autoriza el Dueño en Configuración › Roles («Reabrir venta»).', 'row' => []];
    }

    /*  '' = se puede reabrir; si no, por qué. $sale de qReopenSale (null = no
        está en la sucursal activa); $turnId = el turno abierto de la sucursal
        (0 = ninguno). */
    protected function saleReopenBlock($sale, $turnId) {
        if (!$sale) return 'Esa venta no existe en ' . $this->scope()['branch'] . '.';

        $folio = 'V' . ($sale['folio'] ?: $sale['id']);

        if ((int) $sale['sale_status_id'] === self::CANCELLED) return "La venta {$folio} está cancelada.";
        if ((int) $sale['delivery_status'] === 0)              return 'Un apartado no se edita: se entrega o se cancela.';

        if ((int) $sale['card_id'] > 0) {
            return 'La venta usó tarjeta de lealtad (puntos, sellos o premio) y eso no se recalcula. Para cambiarla, cancélala y véndela otra vez.';
        }

        if ((int) $turnId <= 0) return 'Abre un turno de caja para editar ventas.';

        if ((int) $sale['turn_id'] !== (int) $turnId) {
            $turn = $sale['turn_folio'] !== '' ? " es del turno {$sale['turn_folio']}, que ya cerró" : ' no es del turno abierto';

            return "Solo se edita una venta del turno abierto: la {$folio}{$turn}. Para cambiarla, cancélala y véndela otra vez.";
        }

        return '';
    }

    // La foto de la venta al abrirla: si cambia mientras se edita, no se guarda.
    protected function reopenVersion($sale) {
        return sha1(implode('|', [
            (string) $sale['updated_at'],
            (int) $sale['sale_status_id'],
            (int) $sale['customer_id'],
            number_format((float) $sale['total'], 2, '.', ''),
            number_format((float) $sale['paid'], 2, '.', ''),
            (string) $sale['payment_ids']
        ]));
    }

    // -- Pase de la contraseña --

    // null = sin pase (o venció); si no, ['at', 'user_id'].
    protected function reopenPass($id) {
        $pass = isset($_SESSION['sale_reopen'][(int) $id]) ? $_SESSION['sale_reopen'][(int) $id] : null;

        return is_array($pass) && (int) ($pass['at'] ?? 0) > time() - self::REOPEN_PASS_TTL && (int) ($pass['user_id'] ?? 0) === $this->userId() ? $pass : null;
    }

    protected function grantReopenPass($id) {
        if (!isset($_SESSION['sale_reopen']) || !is_array($_SESSION['sale_reopen'])) $_SESSION['sale_reopen'] = [];

        $_SESSION['sale_reopen'][(int) $id] = ['at' => time(), 'user_id' => $this->userId()];
    }

    protected function dropReopenPass($id) {
        unset($_SESSION['sale_reopen'][(int) $id]);
    }
}
