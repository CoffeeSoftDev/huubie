<?php
/*  LOS CUPONES DE HUUBIE: descuentos sobre el primer cobro de una suscripción.

    Se dan de alta en Developer › Facturación › Cupones. Llegan a una
    suscripción por dos caminos, y quedan en subscriptions.coupon_id como
    "pendiente para el siguiente cobro":

      el developer  lo elige en Facturación › Suscripciones. Es una decisión
                    de Huubie: el canje se cuenta al guardar.
      el dueño      escribe el código en Configuración › Plan y pagos. Se
                    valida, pero el canje se cuenta hasta que el pago queda
                    confirmado (Billing::activate): sin pago, no hay canje.

    Billing::checkout() lo manda a Stripe como descuento de una sola vez
    (duration=once) y Billing::activate(), con el pago confirmado, cuenta el
    canje (si aún no estaba) y lo saca de la suscripción. Las renovaciones
    van a precio completo.

    times_redeemed siempre se recalcula contando coupon_redemptions (una fila
    por cupón y suscripción, llave única): repetir un canje no cuenta doble. */
require_once __DIR__ . '/../database/_CRUD.php';

class Coupon extends CRUD {

    function byCode($code) {
        $sql = $this->_Read("
            SELECT id, code, description, discount_type, discount_value,
                   max_redemptions, times_redeemed, valid_from, valid_to, is_active
            FROM coupons
            WHERE LOWER(code) = LOWER(?)
            LIMIT 1
        ", [trim((string) $code)]);

        return empty($sql) ? null : $sql[0];
    }

    function byId($id) {
        $sql = $this->_Read("
            SELECT id, code, description, discount_type, discount_value,
                   max_redemptions, times_redeemed, valid_from, valid_to, is_active
            FROM coupons
            WHERE id = ?
            LIMIT 1
        ", [(int) $id]);

        return empty($sql) ? null : $sql[0];
    }

    /*  El cupón pendiente de una suscripción, con redeemed = 1 si su canje ya
        se contó (lo puso el developer). null si no tiene. */
    function pending($subscriptionId) {
        $sql = $this->_Read("
            SELECT co.id, co.code, co.description, co.discount_type, co.discount_value,
                   co.max_redemptions, co.times_redeemed, co.valid_from, co.valid_to, co.is_active,
                   (SELECT COUNT(*) FROM coupon_redemptions cr
                     WHERE cr.coupon_id = co.id AND cr.subscription_id = s.id) AS redeemed
            FROM subscriptions s
            INNER JOIN coupons co ON co.id = s.coupon_id
            WHERE s.id = ?
            LIMIT 1
        ", [(int) $subscriptionId]);

        return empty($sql) ? null : $sql[0];
    }

    /*  ¿Se puede canjear hoy? Devuelve el motivo por el que no, o null.
        La vigencia cuenta días completos: "hasta el 31" incluye el 31. */
    function error($c) {
        if (!$c)                         return 'Ese cupón no existe.';
        if ((int) $c['is_active'] !== 1) return 'Ese cupón ya no está disponible.';

        $today = date('Y-m-d');
        if ($c['valid_from'] && substr($c['valid_from'], 0, 10) > $today) return 'Ese cupón todavía no está vigente.';
        if ($c['valid_to'] && substr($c['valid_to'], 0, 10) < $today)     return 'Ese cupón ya venció.';

        if ($c['max_redemptions'] !== null && (int) $c['times_redeemed'] >= (int) $c['max_redemptions']) {
            return 'Ese cupón ya se usó todas las veces permitidas.';
        }

        return null;
    }

    // Cuánto descuenta sobre $amount (sin IVA). Nunca más que $amount.
    function discount($c, $amount) {
        $value = (float) $c['discount_value'];
        $off   = $c['discount_type'] === 'percent' ? $amount * $value / 100 : $value;

        return round(min($off, $amount), 2);
    }

    // "30%" o "$100.00": lo que se le enseña a la gente.
    function label($c) {
        $value = (float) $c['discount_value'];
        if ($c['discount_type'] === 'percent') return rtrim(rtrim(number_format($value, 2), '0'), '.') . '%';

        return '$' . number_format($value, 2);
    }

    function assign($subscriptionId, $couponId) {
        return $this->_CUD("UPDATE subscriptions SET coupon_id = ?, updated_at = NOW() WHERE id = ?", [$couponId ?: null, (int) $subscriptionId]);
    }

    // Cuenta el canje (una vez por cupón y suscripción).
    function redeem($couponId, $subscriptionId, $companyId) {
        $this->_CUD("
            INSERT IGNORE INTO coupon_redemptions (coupon_id, company_id, subscription_id, redeemed_at)
            VALUES (?, ?, ?, NOW())
        ", [(int) $couponId, (int) $companyId, (int) $subscriptionId]);

        return $this->recount($couponId);
    }

    // Deshace un canje que aún no se cobró (el developer quita o cambia el cupón).
    function unredeem($couponId, $subscriptionId) {
        $this->_CUD("DELETE FROM coupon_redemptions WHERE coupon_id = ? AND subscription_id = ?", [(int) $couponId, (int) $subscriptionId]);

        return $this->recount($couponId);
    }

    private function recount($couponId) {
        return $this->_CUD("
            UPDATE coupons
               SET times_redeemed = (SELECT COUNT(*) FROM coupon_redemptions WHERE coupon_id = ?)
             WHERE id = ?
        ", [(int) $couponId, (int) $couponId]);
    }
}
