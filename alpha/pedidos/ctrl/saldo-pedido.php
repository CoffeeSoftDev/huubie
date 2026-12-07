<?php
require_once __DIR__ . '/../mdl/mdl-pedidos.php';

// -- Reglas de saldo del pedido --
// Las comparten los ctrl que cambian el armado y el total de un pedido: el catalogo
// (ctrl-pedidos-catalogo.php) y los pasteles personalizados (ctrl-pedidos-personalizado.php).
//   - Pagado y entregado: el armado ya no cambia.
//   - Con dinero cobrado, el pedido no puede quedar valiendo menos de lo cobrado.
//   - Tras cambiar el total, el estado sigue al saldo: un pagado que queda con saldo
//     regresa a PENDIENTE; un pendiente que queda cubierto regresa a PAGADO.
class SaldoPedido extends MPedidos {

    // Suma de las partidas, igual que updateTotalOrder() de los ctrl.
    function linesTotal($orderId) {
        $total = 0;

        foreach ((array) $this->getOrderById([$orderId]) as $l) {
            $total += floatval($l['price'] ?? 0) * intval($l['quantity'] ?? 0);
        }

        return $total;
    }

    function deliveredDenial($orderId) {
        $s = $this->getOrderPayState([$orderId]);

        if ($s && intval($s['status']) === 3 && intval($s['is_delivered']) === 1) {
            return [
                'status'  => 403,
                'message' => 'El pedido ya se pagó y se entregó: ya no se le pueden agregar ni cambiar productos.'
            ];
        }

        return null;
    }

    // $nuevoTotal: suma de partidas que quedaria, sin descuento.
    function belowPaidDenial($orderId, $nuevoTotal) {
        $s = $this->getOrderPayState([$orderId]);

        if (!$s) return null;

        $pagado = floatval($s['paid']);
        $neto   = $nuevoTotal - floatval($s['discount']);

        if ($pagado > 0 && $neto < $pagado - 0.009) {
            return [
                'status'  => 409,
                'message' => 'El pedido quedaría en ' . $this->money($neto) . ' y ya tiene '
                           . $this->money($pagado) . ' cobrados. No puede valer menos de lo cobrado.'
            ];
        }

        return null;
    }

    // Partida agregada despues del ultimo cobro: es lo que el cliente aun no paga, asi
    // que se puede quitar mientras el pedido no baje de lo cobrado.
    function addedAfterLastPayment($orderId, $linea) {
        $s = $this->getOrderPayState([$orderId]);

        if (!$s || empty($s['last_pay']) || empty($linea['date_creation'])) return false;

        return strtotime($linea['date_creation']) > strtotime($s['last_pay']);
    }

    // Llamar despues de recalcular total_pay. Devuelve el estado nuevo (2 o 3) si
    // cambio, o null.
    function syncStatus($orderId) {
        $s = $this->getOrderPayState([$orderId]);

        if (!$s || floatval($s['paid']) <= 0 || !in_array(intval($s['status']), [2, 3], true)) return null;

        $saldo = floatval($s['total_pay']) - floatval($s['discount']) - floatval($s['paid']);
        $nuevo = $saldo > 0.009 ? 2 : 3;

        if ($nuevo === intval($s['status'])) return null;

        $this->updateOrder($this->util->sql([
            'type_id' => $nuevo,
            'status'  => $nuevo,
            'id'      => $orderId
        ], 1));

        $this->logOrderHistory(
            $orderId,
            $nuevo === 2
                ? 'El total del pedido pagado subió. Regresó a PENDIENTE con saldo de ' . $this->money($saldo) . ' por cobrar.'
                : 'El total volvió a quedar cubierto con lo cobrado. Regresó a PAGADO.',
            'payment',
            $nuevo === 2 ? 'Regresó a pendiente' : 'Regresó a pagado'
        );

        return $nuevo;
    }

    private function money($v) {
        return '$' . number_format(floatval($v), 2);
    }
}
