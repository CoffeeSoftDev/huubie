<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-catalogo.php';

/*  Promociones, sección propia de POS › Administración (pos-promociones;
    antes pestaña de Catálogo). Fase P1 de propuesta-promociones.html: reglas que
    Vender aplica solas. Son de la empresa; las sucursales donde valen van en
    all_branches / promotion_branch.

    Reglas que no se ven en el código de un vistazo:
      - Productos y categorías se eligen por NOMBRE y se guardan todos los ids
        de la empresa con ese nombre (decisión A7): así entra el de todas las
        sucursales y el «propio» de cada una. Uno que se dé de alta después
        con el mismo nombre no entra solo: hay que volver a guardar la promo.
      - Una promoción nunca se borra: se apaga (active = 0).
      - Duplicar crea una copia APAGADA: se cambian fechas y se enciende.
      - La clave de cupón no se repite entre las encendidas de la empresa.
      - El estado (Vigente, Programada, Vencida, Apagada, Agotada, Hoy no, Hoy
        de tal a tal hora) se calcula con la fecha y la hora; no se guarda.
      - Vender lee on_pos; on_orders y on_store esperan a la fase P6 y no se
        ofrecen todavía en el formulario. */
class ctrl extends core {

    const KINDS = ['percent', 'price', 'nxm', 'nth', 'order'];

    /*  root sin empresa elegida (company_id 0 en sesión): core la cambiaría por
        la primera empresa, que puede no tener productos ni promociones, y la
        página saldría vacía sin decir por qué. Aquí se le pide entrar a una
        empresa desde Empresas (pickCompany lo lee promociones.js). */
    protected function needCompany() {
        if (!empty($_SESSION['is_root']) && (int) ($_SESSION['company_id'] ?? 0) === 0) {
            return ['status' => 409, 'pickCompany' => true, 'message' => 'Elige una empresa para ver sus promociones.', 'row' => []];
        }

        return parent::needCompany();
    }

    // -- Arranque de la página: empresa y sucursal para el encabezado --

    public function init() {
        $scope = $this->scope();
        $fail  = $this->needCompany();

        if ($fail) return array_merge($fail, ['scope' => !empty($fail['pickCompany']) ? [] : $scope]);

        return ['status' => 200, 'scope' => $scope];
    }

    // -- Lista --

    public function lsPromotions() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        $state = $this->post('state') === 'all' ? '' : $this->post('state');
        $rows  = $this->qListPromotions($this->companyId());
        $ids   = array_map(fn ($r) => (int) $r['id'], $rows);
        $prods = $this->qPromotionProductNames($ids);
        $cats  = $this->qPromotionCategoryNames($ids);
        $where = $this->qPromotionBranches($ids);
        $stats = $this->qPromotionStats($ids);
        $out   = [];

        foreach ($rows as $item) {
            $id     = (int) $item['id'];
            $stat   = $stats[$id] ?? ['sales' => 0, 'pieces' => 0, 'saved' => 0];
            $status = $this->promoState($item, $stat['sales']);

            if ($state !== '' && $status['key'] !== $state) continue;

            $out[] = [
                'id'        => $id,
                'Promoción' => cellTitle($item['name'], $this->whereText($item, $where[$id] ?? []) . ((string) $item['code'] !== '' ? ' · Cupón ' . $item['code'] : '')),
                'Tipo'      => $this->kindCell($item),
                'Aplica a'  => $this->targetCell($item, $prods[$id] ?? [], $cats[$id] ?? []),
                'Vigencia'  => $this->datesCell($item),
                'Días'      => cellTitle($this->daysText($item['weekdays']), $this->hoursText($item)),
                'Usos'      => $stat['sales'] > 0
                    ? cellTitle($stat['sales'] . ($stat['sales'] === 1 ? ' venta' : ' ventas') . ((int) $item['max_uses'] > 0 ? ' de ' . (int) $item['max_uses'] : ''), 'Ahorro ' . money($stat['saved']))
                    : '<span class="cp-celda-sub">' . ((int) $item['max_uses'] > 0 ? '0 de ' . (int) $item['max_uses'] : 'Sin usos') . '</span>',
                'Estado'    => chip($status['text'], $status['tone']),
                'a'         => $this->promoActions($id, $item['active'])
            ];
        }

        return ['status' => 200, 'row' => $out, 'count' => $this->qCountPromotions($this->companyId())];
    }

    /*  Lo que necesita el formulario: productos (nombre, precio en texto, el
        más bajo y el más alto entre sucursales, y sus categorías), categorías
        y sucursales. min/max/cats son para el ticket de ejemplo del resumen. */
    public function formOptions() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        $company = $this->companyId();

        return [
            'status'     => 200,
            'products'   => array_map(fn ($p) => [
                'name'  => $p['name'],
                'price' => (float) $p['price_min'] === (float) $p['price_max'] ? money($p['price_min']) : money($p['price_min']) . ' a ' . money($p['price_max']),
                'min'   => (float) $p['price_min'],
                'max'   => (float) $p['price_max'],
                'cats'  => array_values(array_filter(explode('||', (string) ($p['cats'] ?? '')), 'strlen'))
            ], $this->qPromoProductOptions($company)),
            'categories' => array_column($this->qPromoCategoryOptions($company), 'name'),
            'branches'   => array_map(fn ($b) => ['id' => (int) $b['id'], 'name' => $b['name']], $this->qCompanyBranches($company))
        ];
    }

    public function getPromotion() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        $data = $this->qGetPromotion($this->postId(), $this->companyId());

        if (!$data) return $this->fail(404, 'La promoción no existe.');

        $id = (int) $data['id'];

        return [
            'status'     => 200,
            'data'       => $data,
            'products'   => $this->qPromotionProductNames([$id])[$id] ?? [],
            'categories' => $this->qPromotionCategoryNames([$id])[$id] ?? [],
            'branches'   => array_column($this->qPromotionBranches([$id])[$id] ?? [], 'id')
        ];
    }

    // -- Altas y cambios --

    public function addPromotion() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        $in = $this->promotionInput();
        if (isset($in['status'])) return $in;

        $dup = $this->duplicateError($in, 0, true);
        if ($dup) return $dup;

        return $this->attempt(function () use ($in) {
            $this->transaction(function () use ($in) {
                $this->must($this->qCreatePromotion([
                    'values' => array_merge(array_keys($in['row']), ['company_id', 'user_id', 'active']),
                    'data'   => array_merge(array_values($in['row']), [$this->companyId(), $this->sessionUser(), 1])
                ]), 'addPromotion');

                $id = $this->qLastInsertId();

                if ($id <= 0) throw new RuntimeException('addPromotion: sin id');

                $this->savePivots($id, $in);
            });

            return $this->ok('Promoción creada.');
        }, 'No se pudo guardar la promoción.');
    }

    public function editPromotion() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        $id      = $this->postId();
        $current = $this->qGetPromotion($id, $this->companyId());

        if (!$current) return $this->fail(404, 'La promoción no existe.');

        $in = $this->promotionInput();
        if (isset($in['status'])) return $in;

        $dup = $this->duplicateError($in, $id, (int) $current['active'] === 1);
        if ($dup) return $dup;

        return $this->attempt(function () use ($in, $id) {
            $this->transaction(function () use ($in, $id) {
                $this->must($this->qUpdatePromotion([
                    'values' => array_merge(array_keys($in['row']), ['updated_at = NOW()']),
                    'where'  => ['id'],
                    'data'   => array_merge(array_values($in['row']), [$id])
                ]), 'editPromotion');

                $this->must($this->qClearPromotionPivots($id), 'editPromotion: pivotes');
                $this->savePivots($id, $in);
            });

            return $this->ok('Promoción actualizada. Las ventas ya cobradas no cambian.');
        }, 'No se pudo guardar la promoción.');
    }

    public function statusPromotion() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        $id      = $this->postId();
        $current = $this->qGetPromotion($id, $this->companyId());

        if (!$current) return $this->fail(404, 'La promoción no existe.');

        $active = $this->flag('active');

        // Al encenderla, su cupón no puede chocar con otra encendida.
        if ($active === 1 && (string) $current['code'] !== '') {
            $dup = $this->qFindActivePromotionByCode($this->companyId(), $current['code'], $id);

            if ($dup) return $this->fail(409, "La clave {$current['code']} ya la usa la promoción encendida «{$dup['name']}». Cámbiala antes de encender esta.");
        }

        return $this->attempt(function () use ($active, $id) {
            $this->must($this->qUpdatePromotion([
                'values' => ['active', 'updated_at = NOW()'],
                'where'  => ['id'],
                'data'   => [$active, $id]
            ]), 'statusPromotion');

            return $this->ok($active === 1 ? 'Promoción encendida.' : 'Promoción apagada. Las ventas ya cobradas no cambian.');
        }, 'No se pudo cambiar la promoción.');
    }

    // Una copia apagada, con lo mismo: para repetirla con otras fechas.
    public function copyPromotion() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        $id      = $this->postId();
        $current = $this->qGetPromotion($id, $this->companyId());

        if (!$current) return $this->fail(404, 'La promoción no existe.');

        $name = $this->copyName($current['name']);

        return $this->attempt(function () use ($current, $id, $name) {
            $this->transaction(function () use ($current, $id, $name) {
                $row = [
                    'name' => $name, 'description' => $current['description'] !== '' ? $current['description'] : null,
                    'kind' => $current['kind'], 'scope' => $current['scope'],
                    'code' => (string) $current['code'] !== '' ? $current['code'] : null,
                    'buy_qty' => (int) $current['buy_qty'], 'pay_qty' => (int) $current['pay_qty'],
                    'percent' => (float) $current['percent'], 'amount' => (float) $current['amount'], 'min_amount' => (float) $current['min_amount'],
                    'max_discount' => $current['max_discount'], 'max_uses' => $current['max_uses'], 'max_per_customer' => $current['max_per_customer'],
                    'weekdays' => $current['weekdays'],
                    'start_time' => $current['start_time'] !== '' ? $current['start_time'] : null,
                    'end_time' => $current['end_time'] !== '' ? $current['end_time'] : null,
                    'start_date' => $current['start_date'] !== '' ? $current['start_date'] : null,
                    'end_date' => $current['end_date'] !== '' ? $current['end_date'] : null,
                    'on_pos' => 1, 'stacks_card' => (int) $current['stacks_card'], 'all_branches' => (int) $current['all_branches']
                ];

                $this->must($this->qCreatePromotion([
                    'values' => array_merge(array_keys($row), ['company_id', 'user_id', 'active']),
                    'data'   => array_merge(array_values($row), [$this->companyId(), $this->sessionUser(), 0])
                ]), 'copyPromotion');

                $copy = $this->qLastInsertId();

                if ($copy <= 0) throw new RuntimeException('copyPromotion: sin id');

                $this->savePivots($copy, [
                    'product_ids'  => $this->qProductIdsByNames($this->companyId(), $this->qPromotionProductNames([$id])[$id] ?? []),
                    'category_ids' => $this->qCategoryIdsByNames($this->companyId(), $this->qPromotionCategoryNames([$id])[$id] ?? []),
                    'branch_ids'   => array_column($this->qPromotionBranches([$id])[$id] ?? [], 'id')
                ]);
            });

            return $this->ok("Copia creada y apagada: «{$name}». Cambia lo que haga falta y enciéndela.");
        }, 'No se pudo copiar la promoción.');
    }

    // -- Resultados (P4) --

    /*  Cuánto dio una promo entre dos fechas (fi, ff del calendario): una fila
        por sucursal para createCoffeeTable3 (con Total al pie si son varias) y
        los totales para los indicadores (summary). */
    public function resultsPromotion() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        $promo = $this->qGetPromotion($this->postId(), $this->companyId());

        if (!$promo) return $this->fail(404, 'La promoción no existe.');

        $from = $this->post('fi');
        $to   = $this->post('ff');

        if (!$this->isDate($from) || !$this->isDate($to)) return $this->fail(422, 'Elige el rango de fechas.');
        if ($to < $from) return $this->fail(422, 'La fecha final no puede ser antes de la inicial.');

        $end  = date('Y-m-d', strtotime($to . ' +1 day'));
        $data = $this->qPromotionResults((int) $promo['id'], $from . ' 00:00:00', $end . ' 00:00:00');
        $sum  = ['sales' => 0, 'pieces' => 0, 'saved' => 0, 'sold' => 0];
        $row  = [];

        foreach ($data as $item) {
            $line = [
                'sales'  => (int) $item['sales'],
                'pieces' => round((float) $item['pieces'], 3),
                'saved'  => round((float) $item['saved'], 2),
                'sold'   => round((float) $item['sold'], 2)
            ];

            foreach ($line as $key => $value) $sum[$key] += $value;

            $row[] = ['id' => (int) $item['branch_id']] + $this->resultCells($item['branch'], $line);
        }

        if (count($row) > 1) {
            $row[] = ['id' => 0] + $this->resultCells('<b>Total</b>', $sum, true) + ['opc' => 2];
        }

        return ['status' => 200, 'name' => $promo['name'], 'row' => $row, 'summary' => $sum];
    }

    // Una fila de Resultados: Sucursal, Ventas, Piezas, Ahorro dado y Cobrado.
    private function resultCells($branch, array $line, $bold = false) {
        $wrap = fn ($text) => $bold ? "<b>{$text}</b>" : $text;

        return [
            'Sucursal'    => $bold ? $branch : htmlspecialchars($branch, ENT_QUOTES, 'UTF-8'),
            'Ventas'      => $wrap(number_format($line['sales'])),
            'Piezas'      => $wrap(rtrim(rtrim(number_format($line['pieces'], 3), '0'), '.')),
            'Ahorro dado' => $wrap(money($line['saved'])),
            'Cobrado'     => $wrap(money($line['sold']))
        ];
    }

    // -- Lectura y validación --

    /*  Devuelve ['row' => columnas de promotion, 'product_ids', 'category_ids',
        'branch_ids'] o una respuesta de error (trae 'status'). */
    private function promotionInput() {
        $name = $this->nameInput();
        $kind = $this->post('kind');
        $code = $this->code('code');

        if ($name === '')                         return $this->fail(400, 'Escribe el nombre de la promoción.');
        if ($this->tooLong($name, 80))            return $this->fail(400, 'El nombre admite hasta 80 caracteres.');
        if (!in_array($kind, self::KINDS, true))  return $this->fail(400, 'Elige el tipo de promoción.');
        if ($this->tooLong($code, 20))            return $this->fail(400, 'La clave del cupón admite hasta 20 caracteres.');

        $row = [
            'name' => $name, 'description' => null, 'kind' => $kind, 'scope' => 'all', 'code' => $code,
            'buy_qty' => 0, 'pay_qty' => 0, 'percent' => 0, 'amount' => 0, 'min_amount' => 0
        ];

        // -- Valores según el tipo --

        if ($kind === 'percent' || $kind === 'nth') {
            $percent = $this->percent('percent', null);

            if ($percent === null || $percent <= 0) return $this->fail(400, 'El porcentaje va de 1 a 100.');

            $row['percent'] = $percent;
        }

        if ($kind === 'price') {
            $amount = $this->amount('amount', null);

            if ($amount === null || $amount <= 0) return $this->fail(400, 'Escribe el precio especial: un número mayor a 0.');

            $row['amount'] = $amount;
        }

        if ($kind === 'nxm' || $kind === 'nth') {
            $buy = $this->intOrNull('buy_qty');

            if ($buy === null || $buy < 2 || $buy > 99) return $this->fail(400, $kind === 'nxm' ? '«Lleva» va de 2 a 99 piezas.' : 'La pieza va de la 2.ª a la 99.ª.');

            $row['buy_qty'] = $buy;
        }

        if ($kind === 'nxm') {
            $pay = $this->intOrNull('pay_qty');

            if ($pay === null || $pay < 1 || $pay >= $row['buy_qty']) return $this->fail(400, '«Paga» tiene que ser al menos 1 y menos que «Lleva».');

            $row['pay_qty'] = $pay;
        }

        if ($kind === 'order') {
            $min  = $this->amount('min_amount', null);
            $mode = $this->post('order_mode') === 'amount' ? 'amount' : 'percent';

            if ($min === null || $min <= 0) return $this->fail(400, 'Escribe la compra mínima: un número mayor a 0.');

            if ($mode === 'percent') {
                $percent = $this->percent('percent', null);

                if ($percent === null || $percent <= 0) return $this->fail(400, 'El porcentaje va de 1 a 100.');

                $row['percent'] = $percent;
            } else {
                $amount = $this->amount('amount', null);

                if ($amount === null || $amount <= 0) return $this->fail(400, 'Escribe cuántos pesos se descuentan.');
                if ($amount >= $min) return $this->fail(400, 'El descuento tiene que ser menor que la compra mínima.');

                $row['amount'] = $amount;
            }

            $row['min_amount'] = $min;
        }

        // -- A qué se aplica --

        $productIds  = [];
        $categoryIds = [];

        if ($kind !== 'order') {
            $scope = $this->post('scope');

            if (!in_array($scope, ['product', 'category', 'all'], true)) return $this->fail(400, 'Elige a qué se aplica.');

            $row['scope'] = $scope;

            if ($scope === 'product') {
                $productIds = $this->qProductIdsByNames($this->companyId(), $this->namesInput('products'));

                if (!$productIds) return $this->fail(400, 'Elige al menos un producto.');
            }

            if ($scope === 'category') {
                $categoryIds = $this->qCategoryIdsByNames($this->companyId(), $this->namesInput('categories'));

                if (!$categoryIds) return $this->fail(400, 'Elige al menos una categoría.');
            }
        }

        // -- Cuándo --

        $days = array_values(array_unique(array_filter(array_map('intval', explode(',', $this->post('weekdays'))), fn ($d) => $d >= 1 && $d <= 7)));

        sort($days);

        if (!$days) return $this->fail(400, 'Elige al menos un día de la semana.');

        $start = $this->post('start_date');
        $end   = $this->post('end_date');

        if ($start !== '' && !$this->isDate($start)) return $this->fail(400, 'La fecha «Desde» no es válida.');
        if ($end !== '' && !$this->isDate($end))     return $this->fail(400, 'La fecha «Hasta» no es válida.');
        if ($start !== '' && $end !== '' && $end < $start) return $this->fail(400, '«Hasta» no puede ser antes de «Desde».');

        $from = $this->post('start_time');
        $to   = $this->post('end_time');

        if ($from !== '' || $to !== '') {
            if (!$this->isTime($from) || !$this->isTime($to)) return $this->fail(400, 'Escribe la hora de inicio y la de fin, o deja «Todo el día».');
            if ($from === $to) return $this->fail(400, 'La hora de inicio y la de fin no pueden ser iguales.');
        }

        // -- Dónde --

        $all       = $this->flag('all_branches');
        $branchIds = [];

        if ($all === 0) {
            $mine      = array_map(fn ($b) => (int) $b['id'], $this->qCompanyBranches($this->companyId()));
            $branchIds = array_values(array_intersect($mine, array_map('intval', $this->postedJson('branches') ?: [])));

            if (!$branchIds) return $this->fail(400, 'Elige al menos una sucursal.');
        }

        // -- Reglas --

        $maxDiscount = $this->amount('max_discount', null);
        $maxUses     = $this->post('max_uses') === '' ? null : $this->intOrNull('max_uses');
        $maxCustomer = $this->post('max_per_customer') === '' ? null : $this->intOrNull('max_per_customer');

        if ($this->post('max_discount') !== '' && ($maxDiscount === null || $maxDiscount <= 0)) return $this->fail(400, 'El tope por venta tiene que ser mayor a 0, o déjalo vacío.');
        if ($this->post('max_uses') !== '' && ($maxUses === null || $maxUses < 1))               return $this->fail(400, 'El límite de ventas tiene que ser 1 o más, o déjalo vacío.');
        if ($this->post('max_per_customer') !== '' && ($maxCustomer === null || $maxCustomer < 1)) return $this->fail(400, 'El límite por cliente tiene que ser 1 o más, o déjalo vacío.');

        $row += [
            'max_discount'     => $this->post('max_discount') === '' ? null : $maxDiscount,
            'max_uses'         => $maxUses,
            'max_per_customer' => $maxCustomer,
            'weekdays'         => implode(',', $days),
            'start_time'       => $from !== '' ? $from : null,
            'end_time'         => $to !== '' ? $to : null,
            'start_date'       => $start !== '' ? $start : null,
            'end_date'         => $end !== '' ? $end : null,
            'on_pos'           => 1,
            // La promo por monto no se junta con la tarjeta que descuenta (ctrl-ventas).
            'stacks_card'      => $kind === 'order' ? 0 : $this->flag('stacks_card'),
            'all_branches'     => $all
        ];

        return ['row' => $row, 'product_ids' => $productIds, 'category_ids' => $categoryIds, 'branch_ids' => $branchIds];
    }

    // Lista de nombres mandada como JSON: limpios y sin repetir.
    private function namesInput($key) {
        $names = [];

        foreach ($this->postedJson($key) ?: [] as $name) {
            $name = trim((string) preg_replace('/\s+/u', ' ', (string) $name));

            if ($name !== '' && mb_strlen($name, 'UTF-8') <= 255) $names[mb_strtolower($name, 'UTF-8')] = $name;
        }

        return array_values($names);
    }

    // 409 si el nombre ya lo usa otra promo, o si la clave la usa otra encendida. $checkCode: esta queda encendida.
    private function duplicateError(array $in, $exceptId, $checkCode) {
        $dup = $this->qFindPromotionByName($this->companyId(), $in['row']['name'], $exceptId);

        if ($dup) return $this->fail(409, 'Ya existe una promoción con ese nombre' . ((int) $dup['active'] === 0 ? ' (está apagada).' : '.'));

        if (!$checkCode || $in['row']['code'] === null) return null;

        $dup = $this->qFindActivePromotionByCode($this->companyId(), $in['row']['code'], $exceptId);

        return $dup ? $this->fail(409, "La clave {$in['row']['code']} ya la usa la promoción encendida «{$dup['name']}».") : null;
    }

    private function savePivots($id, array $in) {
        $this->must($this->qFillPromotionPivot('promotion_product', 'product_id', $id, $in['product_ids']), 'promoción: productos');
        $this->must($this->qFillPromotionPivot('promotion_category', 'category_id', $id, $in['category_ids']), 'promoción: categorías');
        $this->must($this->qFillPromotionPivot('promotion_branch', 'branch_id', $id, $in['branch_ids']), 'promoción: sucursales');
    }

    // «2x1 en pan dulce (copia)», y si ya existe, «(copia 2)», «(copia 3)»...
    private function copyName($name) {
        $base = mb_substr($name, 0, 68, 'UTF-8');

        for ($n = 1; $n < 50; $n++) {
            $try = $base . ($n === 1 ? ' (copia)' : " (copia {$n})");

            if (!$this->qFindPromotionByName($this->companyId(), $try)) return $try;
        }

        return $base . ' (copia ' . date('His') . ')';
    }

    private function sessionUser() {
        $id = isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : (isset($_SESSION['id']) ? (int) $_SESSION['id'] : 0);

        return $id > 0 ? $id : null;
    }

    private function isDate($value) {
        $d = DateTime::createFromFormat('Y-m-d', (string) $value);

        return $d && $d->format('Y-m-d') === $value;
    }

    private function isTime($value) {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $value);
    }

    // -- Celdas --

    /*  El estado con la fecha y la hora de ahora. key: el del filtro.
        $sales: ventas que ya la usaron (para «Agotada»). */
    private function promoState(array $p, $sales) {
        $today = date('Y-m-d');
        $now   = date('H:i');
        $days  = array_map('intval', explode(',', (string) $p['weekdays']));

        if ((int) $p['active'] === 0)                              return ['key' => 'off', 'text' => 'Apagada', 'tone' => 'slate'];
        if ($p['end_date'] !== '' && $p['end_date'] < $today)      return ['key' => 'expired', 'text' => 'Vencida', 'tone' => 'red'];
        if ((int) $p['max_uses'] > 0 && $sales >= (int) $p['max_uses']) return ['key' => 'expired', 'text' => 'Agotada', 'tone' => 'red'];
        if ($p['start_date'] !== '' && $p['start_date'] > $today)  return ['key' => 'scheduled', 'text' => 'Desde ' . $this->dmy($p['start_date']), 'tone' => 'amber'];
        if (!in_array((int) date('N'), $days, true))                return ['key' => 'live', 'text' => 'Hoy no', 'tone' => 'slate'];

        if ($p['start_time'] !== '' && $p['end_time'] !== '') {
            $from = $p['start_time'];
            $to   = $p['end_time'];
            $in   = $from < $to ? ($now >= $from && $now < $to) : ($now >= $from || $now < $to);

            return $in
                ? ['key' => 'live', 'text' => 'Vigente hasta ' . $this->hm($to), 'tone' => 'emerald']
                : ['key' => 'live', 'text' => 'Hoy ' . $this->hm($from) . '–' . $this->hm($to), 'tone' => 'sky'];
        }

        return ['key' => 'live', 'text' => 'Vigente', 'tone' => 'emerald'];
    }

    private function kindCell(array $p) {
        $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');

        switch ($p['kind']) {
            case 'percent': return cellTitle($num($p['percent']) . ' % de descuento');
            case 'price':   return cellTitle('Precio especial', money($p['amount']));
            case 'nxm':     return cellTitle('Lleva ' . (int) $p['buy_qty'] . ', paga ' . (int) $p['pay_qty'], (int) $p['buy_qty'] . 'x' . (int) $p['pay_qty']);
            case 'nth':     return cellTitle((int) $p['buy_qty'] . '.ª pieza al ' . $num($p['percent']) . ' %');
            case 'order':
                $off = (float) $p['percent'] > 0 ? $num($p['percent']) . ' %' : money($p['amount']);

                return cellTitle('Por monto: ' . $off . ' menos', 'Desde ' . money($p['min_amount']));
        }

        return cellTitle($p['kind']);
    }

    private function targetCell(array $p, array $products, array $categories) {
        if ($p['kind'] === 'order' || $p['scope'] === 'all') return cellTitle($p['kind'] === 'order' ? 'Toda la venta' : 'Toda la tienda');

        $list  = $p['scope'] === 'category' ? $categories : $products;
        $label = $p['scope'] === 'category' ? (count($list) === 1 ? 'Categoría' : 'Categorías') : (count($list) === 1 ? 'Producto' : 'Productos');
        $text  = count($list) > 3 ? implode(', ', array_slice($list, 0, 3)) . ' y ' . (count($list) - 3) . ' más' : implode(', ', $list);

        return cellTitle($text !== '' ? $text : '—', $label);
    }

    private function datesCell(array $p) {
        $from = $p['start_date'];
        $to   = $p['end_date'];

        if ($from === '' && $to === '') return '<span class="cp-celda-sub">Sin fin</span>';
        if ($from !== '' && $to !== '') return $from === $to ? h($this->dmy($from)) : h($this->dmy($from) . ' – ' . $this->dmy($to));

        return h($from !== '' ? 'Desde ' . $this->dmy($from) : 'Hasta ' . $this->dmy($to));
    }

    private function whereText(array $p, array $branches) {
        if ((int) $p['all_branches'] === 1) return 'Todas las sucursales';

        $names = array_column($branches, 'name');

        return count($names) > 2 ? count($names) . ' sucursales' : implode(', ', $names);
    }

    // «Lun a vie», «Todos los días», «Sáb y dom» (las mismas frases que PromoEngine.days).
    private function daysText($weekdays) {
        $names = ['', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
        $d     = array_values(array_filter(array_map('intval', explode(',', (string) $weekdays)), fn ($n) => $n >= 1 && $n <= 7));

        sort($d);

        if (count($d) === 7) return 'Todos los días';
        if (!$d) return 'Ningún día';

        $run = true;

        foreach ($d as $k => $n) {
            if ($k > 0 && $n !== $d[$k - 1] + 1) $run = false;
        }

        if ($run && count($d) > 2) return $names[$d[0]] . ' a ' . mb_strtolower($names[end($d)], 'UTF-8');

        $parts = array_map(fn ($n, $k) => $k === 0 ? $names[$n] : mb_strtolower($names[$n], 'UTF-8'), $d, array_keys($d));

        return count($parts) === 1 ? $parts[0] : implode(', ', array_slice($parts, 0, -1)) . ' y ' . end($parts);
    }

    private function hoursText(array $p) {
        return $p['start_time'] !== '' && $p['end_time'] !== '' ? $this->hm($p['start_time']) . ' a ' . $this->hm($p['end_time']) : 'Todo el día';
    }

    private function hm($time) {
        return preg_replace('/^0(\d)/', '$1', substr((string) $time, 0, 5));
    }

    private function dmy($date) {
        $d = DateTime::createFromFormat('Y-m-d', (string) $date);

        return $d ? $d->format('d/m/Y') : (string) $date;
    }

    // Editar, duplicar, resultados y encender/apagar (botones cuadrados de costsys).
    private function promoActions($id, $active) {
        $isActive = (int) $active === 1;
        $chart    = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></svg>';

        return [
            ['class' => $this->actionBtnClass(), 'html' => $this->lucideSvg('pencil'), 'aria-label' => 'Editar', 'onclick' => "promotions.edit({$id})"],
            ['class' => $this->actionBtnClass(), 'html' => $this->lucideSvg('copy'), 'aria-label' => 'Duplicar', 'onclick' => "promotions.copy({$id})"],
            ['class' => $this->actionBtnClass(), 'html' => $chart, 'aria-label' => 'Resultados', 'onclick' => "promotions.results({$id})"],
            [
                'class'      => $this->actionBtnClass($isActive ? 'warn' : 'ok'),
                'html'       => $this->lucideSvg($isActive ? 'toggle-right' : 'toggle-left'),
                'aria-label' => $isActive ? 'Apagar' : 'Encender',
                'onclick'    => "promotions.status({$id}, " . ($isActive ? 0 : 1) . ')'
            ]
        ];
    }
}

Permission::dispatch(new ctrl(), 'pos-promociones');
