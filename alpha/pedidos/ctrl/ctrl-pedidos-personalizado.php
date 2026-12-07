<?php
session_start();
if (empty($_POST['opc'])) exit(0);

header("Access-Control-Allow-Origin: *"); // Permite solicitudes de cualquier origen
header("Access-Control-Allow-Methods: GET, POST, OPTIONS"); // Métodos permitidos
header("Access-Control-Allow-Headers: Content-Type"); // Encabezados permitidos

require_once '../mdl/mdl-pedidos-personalizado.php';
require_once 'saldo-pedido.php';

class OrderCustomController extends OrderCustom {
    // Reglas de saldo del pedido (ctrl/saldo-pedido.php).
    private $saldo = null;

    private function saldo() {
        if (!$this->saldo) $this->saldo = new SaldoPedido();
        return $this->saldo;
    }

    // Editar un pastel ya capturado: su precio nuevo no puede dejar el pedido abajo
    // de lo cobrado.
    private function customPriceDenial($orderPackage, $priceReal) {
        $pedidoId = $orderPackage['pedidos_id'] ?? null;

        if (!$pedidoId) return null;

        $cantidad = intval($orderPackage['quantity'] ?? 1);
        $anterior = 0;

        foreach ((array) $this->getOrderById([$pedidoId]) as $l) {
            if ($l['id'] == $orderPackage['id']) $anterior = floatval($l['price'] ?? 0);
        }

        $total      = $this->saldo()->linesTotal($pedidoId);
        $nuevoTotal = $total - $anterior * $cantidad + floatval($priceReal) * $cantidad;

        return $nuevoTotal < $total ? $this->saldo()->belowPaidDenial($pedidoId, $nuevoTotal) : null;
    }
    // PEDIDOS PERSONALIZADOS ----------------------------------
    // Obtener pedido personalizado
    function getCustomOrder() {
        $status  = 404;
        $message = 'Error al obtener el pedido personalizado';
        $data    = null;

        $get = $this->getByIdCustomOrder([$_POST['id']]);
        
        if ($get) {
            $status  = 200;
            $message = 'Datos obtenidos correctamente';
            $data    = [
            ];
        }

        return [
            'status'  => $status,
            'message' => $message,
            'data'    => $data
        ];
    }

    // Obtener pedido personalizado por ID de paquete en orden
    function getCustomOrderByPackageId() {
        $status  = 404;
        $message = 'Error al obtener el pedido personalizado';
        $data    = null;

        $orderPackage = $this->getOrderPackageById([$_POST['id']]);
        
        if ($orderPackage && $orderPackage['custom_id']) {
            $customOrder = $this->getByIdCustomOrder([$orderPackage['custom_id']]);
            
            if ($customOrder) {
                // Obtener items del pedido personalizado
                $items = $this->getProductsInOrderCustom([$customOrder['id']]);
                
                // Obtener imágenes del pedido
                $images = $this->getImagesByOrderPackageId([$_POST['id']]);
                
                $status  = 200;
                $message = 'Datos obtenidos correctamente';
                $data    = [
                    'id'            => $customOrder['id'],
                    'name'          => $customOrder['name'],
                    'price'         => $customOrder['price'],
                    'price_real'    => $customOrder['price_real'],
                    'portion_qty'   => $customOrder['portion_qty'],
                    'dedication'    => $orderPackage['dedication'],
                    'order_details' => $orderPackage['order_details'],
                    'items'         => $items,
                ];
            }
         
        }

        return [
            'status'  => $status,
            'message' => $message,
            'data'    => $data
        ];
    }

    // Editar pedido personalizado
    function editCustomOrder() {
        $status  = 500;
        $message = 'No se pudo actualizar el pedido personalizado';

        $items = ($_POST['items'] ? json_decode($_POST['items'], true) : []);
        $orderPackageId = $_POST['id'];
        $idCustom = $_POST['idCustom'];


        unset($_POST['items']);
        unset($_POST['id']);
        unset($_POST['idCustom']);

        // Obtener el custom_id del order_package
        $orderPackage = $this->getOrderPackageById([$orderPackageId]);

        $denegado = $orderPackage ? $this->customPriceDenial($orderPackage, $_POST['price_real'] ?? 0) : null;

        if ($denegado) return $denegado;

        $customData = [];
        $customData = [
            'name'        => $_POST['name'],
            'price'       => $_POST['price'],
            'price_real'  => $_POST['price_real'],
            'portion_qty' => $_POST['portion_qty'],
            'id'          => $idCustom,
        ];
        
        // Actualizar el pedido personalizado
        $update = $this->updateCustomOrder($this->util->sql($customData, 1));

        if ($update) {
            // Eliminar productos anteriores
            $this->deleteProductsInOrderCustom([$idCustom]);
            
            // Agregar nuevos productos
            if (!empty($items)) {
                $productos = [];
                foreach ($items as $item) {
                    $productos[] = [
                        'modifier_id'  => $item['modifier_id'],
                        'quantity'     => $item['quantity'],
                        'price'        => $item['price'],
                        'date_created' => date('Y-m-d H:i:s'),
                        'custom_id'    => $idCustom
                    ];
                }
                $this->createProductInOrderCustom($this->util->sql($productos));
            }

            // Actualizar el total de la orden. Se recalcula el pedido de la linea
            // (pedidos_id): con el id de la linea se recalculaba otro pedido y el editado
            // se quedaba con el total viejo.
            if (!empty($orderPackage['pedidos_id'])) {
                $this->updateTotalOrder($orderPackage['pedidos_id']);
                $this->saldo()->syncStatus($orderPackage['pedidos_id']);
            }
            
            $status  = 200;
            $message = 'Pedido personalizado actualizado correctamente';
        }

        return [
            'status'  => $status,
            'message' => $message,
            'data'    => [
                'id' => $idCustom ?? null,
                'orderId' => $orderPackageId
            ]
        ];
    }

    // Agregar pedido personalizado
    function addCustomOrder() {
        $status  = 500;
        $message = 'No se pudo agregar el pedido personalizado';
        $max = null;
        $maxOrden = null;

        $items   = ($_POST['items'] ? json_decode($_POST['items'], true) : []);
        unset($_POST['items']);
        $idPedido   = $_POST['orderId'];
        unset($_POST['orderId']);

        // Pagado y entregado: no se agrega. Pagado sin entregar si (regresa a PENDIENTE).
        $denegado = $idPedido ? $this->saldo()->deliveredDenial($idPedido) : null;

        if ($denegado) return $denegado;

        $insert = $this->createCustomOrder($this->util->sql($_POST));

        if ($insert) {
            $status  = 200;
            $message = 'Pedido personalizado agregado correctamente';
            // El id sale del propio INSERT, no de un MAX(id): con dos cajas guardando a
            // la vez el MAX devolvia el pedido del otro cajero y las fotos y los
            // modificadores se pegaban al pastel equivocado.
            $max = $this->lastInsertId();

             if ($max != null) {
                // Agregar ala orden
                $this->createOrderPackage($this->util->sql([
                    'custom_id'     => $max,
                    'pedidos_id'    => $idPedido,
                    'quantity'      => 1,
                    'date_creation' => date('Y-m-d H:i:s'),
                    'status'        => 1
                ]));
                // El ID del nuevo paquete en la orden
                $maxOrden = $this->lastInsertId();

                // Agregar productos al pedido personalizado
                $productos = [];
                foreach ($items as $item) {
                    $productos[] = [
                        'modifier_id'  => $item['modifier_id'],
                        'quantity'     => $item['quantity'],
                        'price'        => $item['price'],
                        'date_created' => date('Y-m-d H:i:s'),
                        'custom_id'    => $max
                    ];
                }
                $add = $this->createProductInOrderCustom($this->util->sql($productos));

                   $this->updateTotalOrder($idPedido);
                   $this->saldo()->syncStatus($idPedido);
            }
        }

        return [
            'status'  => $status,
            'message' => 'oli',
            'data'    => [
                'id' => $max, 
                'orderId' => $maxOrden
            ],
            'items' => $items,
        ];
    }

    function editOrderPackage() {
        $status  = 500;
        $message = 'No se pudo actualizar el paquete en la orden';

        $update = $this->updateOrderPackage($this->util->sql($_POST, 1));

        if ($update) {
            $status  = 200;
            $message = 'Paquete en la orden actualizado correctamente';
        }

        return [
            'status'  => $status,
            'message' => $message
        ];
    }

    // Cancelar pedido personalizado
    function cancelCustomOrder() {
        $status  = 500;
        $message = 'Error al cancelar el pedido personalizado.';

        $update = $this->updateCustomOrder($this->util->sql($_POST, 1));

        if ($update) {
            $status  = 200;
            $message = 'Pedido personalizado cancelado correctamente.';
        }

        return [
            'status'  => $status,
            'message' => $message,
        ];
    }

    // MODIFICADORES Y PRODUCTOS DE LOS MODIFICADORES -------------
    // Agregar producto de modificador
    function addModifierProduct() {
        $status  = 500;
        $message = 'Error al agregar el producto del modificador';

        $_POST['date_creation'] = date('Y-m-d H:i:s');
        $_POST['active'] = 1;
        $insert = $this->createOrderModifierProduct($this->util->sql($_POST));

        if ($insert) {
            $status  = 200;
            $message = 'Producto del modificador agregado correctamente';
            $max = $this->lastInsertId();
        }

        return [
            'status'  => $status,
            'message' => $message,
            'data'    => ['id' => $max]
        ];
    }

    // Agregar imagenes del pedido personalizado
    function addOrderImages() {

        $status    = 500;
        $message   = 'Error al agregar las imágenes del pedido personalizado';
        $company   = $_SESSION['COMPANY'] ?? '';
        $sub       = $_SESSION['SUBSIDIARIE_NAME'] ?? '';
        $packageId = $_POST['id'] ?? null;
        $files     = $_FILES['archivos'] ?? null;

        // Sin archivos nuevos no se toca nada.
        if (empty($packageId) || empty($files) || empty($files['name'][0])) {
            return [
                'status'  => 400,
                'message' => 'No se recibieron imágenes para guardar',
                'data'    => ['saved' => 0]
            ];
        }

        // Las fotos se acumulan: cada envio agrega a las que ya tiene el pedido. Para
        // quitar una se usa deleteOrderImage, que borra esa sola.

        // Configurar ruta para nuevas imágenes
        $ruta    = 'alpha_files/' .$company. '/' . $sub . '/order/images/custom/';
        $oldFile = $_SERVER['DOCUMENT_ROOT'] . '/' . $ruta;

        if (!file_exists($oldFile)) {
            mkdir($oldFile, 0777, true);
        }

        $allowed  = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $values   = [];
        $rejected = [];

        foreach ($files['name'] as $i => $nombreOriginal) {

            if ($files['error'][$i] != UPLOAD_ERR_OK) {
                $rejected[] = $nombreOriginal . ' (la foto no llegó completa al servidor)';
                continue;
            }

            $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));

            if (!in_array($ext, $allowed)) {
                $rejected[] = $nombreOriginal . ' (formato no permitido)';
                continue;
            }

            $randomDigits = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
            $hour         = date('H');
            // El sufijo unico evita que dos fotos de la misma hora caigan en el mismo
            // nombre y una sobrescriba a la otra.
            $nuevoNombre  = 'cake_' . $randomDigits . '_' . $hour . 'hrs_' . substr(md5(uniqid('', true)), 0, 6) . '.' . $ext;
            $destino      = $oldFile . $nuevoNombre;

            if (!move_uploaded_file($files['tmp_name'][$i], $destino)) {
                $rejected[] = $nombreOriginal . ' (no se pudo guardar en el servidor)';
                continue;
            }

            $values[] = [
                'path'          => $ruta.$nuevoNombre,
                'name'          => $nuevoNombre,
                'original_name' => $nombreOriginal,
                'date_created'  => date('Y-m-d H:i:s'),
                'package_id'    => $packageId
            ];
        }

        // Un solo insert con todas las filas. Hacerlo dentro del ciclo reinsertaba el
        // acumulado y dejaba cada foto repetida n(n+1)/2 veces.
        if (!empty($values) && $this->createOrderImages($this->util->sql($values))) {
            $status  = 200;
            $message = 'Imágenes del pedido personalizado agregadas correctamente';
        }

        if (!empty($rejected)) {
            $message .= '. No se guardaron: ' . implode(', ', $rejected);
        }

        return [
            'status'  => $status,
            'message' => $message,
            'data'    => [
                'saved'    => count($values),
                'rejected' => $rejected,
                'ruta'     => $ruta
            ]
        ];
    }

    // Obtener imágenes de un pedido
    function getOrderImages() {
        $status  = 404;
        $message = 'No se encontraron imágenes';
        $data    = [];

        $images = $this->getImagesByOrderPackageId([$_POST['order_package_id']]);
        
        if ($images > 0) {
            $status  = 200;
            $message = 'Imágenes obtenidas correctamente';
            $data    = $images;
        }

        return [
            'status'  => $status,
            'message' => $message,
            'data'    => $data
        ];
    }

    // Eliminar imagen de un pedido
    function deleteOrderImage() {
        $status  = 500;
        $message = 'No se pudo eliminar la imagen';

        // Obtener información de la imagen antes de eliminarla
        $image = $this->getImageById([$_POST['id']]);
        
        // if ($image > 0) {
            // Eliminar de la base de datos
        $delete = $this->deleteImageById([$_POST['id']]);
        
        if ($delete) {
            // Eliminar archivo físico del servidor
            $imagePath = $image['path'] ?? $image['image_path'] ?? '';
            
            if (!empty($imagePath)) {
                // Construir ruta completa del archivo
                $fullPath = $_SERVER['DOCUMENT_ROOT'] . '/' . ltrim($imagePath, '/');
                
                // Verificar si el archivo existe y eliminarlo
                if (file_exists($fullPath)) {
                    if (unlink($fullPath)) {
                        $status  = 200;
                        $message = 'Imagen eliminada correctamente del servidor y base de datos';
                    } else {
                        $status  = 200;
                        $message = 'Imagen eliminada de la base de datos, pero no se pudo eliminar del servidor';
                    }
                } else {
                    $status  = 200;
                    $message = 'Imagen eliminada de la base de datos (archivo no encontrado en servidor)';
                }
            } else {
                $status  = 200;
                $message = 'Imagen eliminada de la base de datos';
            }
        }
        // }

        return [
            'status'  => $status,
            'message' => $message,
        ];
    }


    // Helper function to update order total
    private function updateTotalOrder($pedidos_id) {
        $orderProducts = $this->getOrderById([$pedidos_id]);
        
        if (is_array($orderProducts)) {
            $total = 0;
            foreach ($orderProducts as $product) {
                $price = floatval($product['price'] ?? 0);
                $qty = intval($product['quantity'] ?? 0);
                $total += $price * $qty;
            }
            
            // Actualizar el total_pay en la orden
            $this->updateOrder($this->util->sql([
                'total_pay' => $total,
                'id' => $pedidos_id
            ], 1));
            
            return $total;
        }
        
        return 0;
    }
}


$obj    = new OrderCustomController();
$fn     = $_POST['opc'];

$encode = [];
$encode = $obj->$fn();
echo json_encode($encode);


?>