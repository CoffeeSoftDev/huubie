<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-catalogo.php';

/*  Pestaña Descuentos: motivos de descuento por empresa, con su tope (%) y si
    piden autorización. Son los que ofrecen el cobro de Pedidos y Ventas.

    - company_id NULL es plantilla de Huubie. Al editarla, activarla o
      desactivarla se guarda la copia de la empresa (misma clave), que la
      reemplaza solo para ella. Las demás empresas siguen con la plantilla.
    - Dar de alta, editar y activar/desactivar piden la casilla «Autorizar
      descuento» de Nueva Venta (core-order.php AUTH_DISCOUNT; hoy Dueño y
      Supervisor): quien tiene tope no puede subírselo. Sin ella la lista se ve,
      sin botones. */
class ctrl extends core {

    // Misma casilla que core-order.php (AUTH_DISCOUNT), en la sección de Nueva Venta.
    const SALES         = 'pos-ventas';
    const AUTH_DISCOUNT = 'autorizar-descuento';

    public function formOptions() {
        return ['status' => 200, 'can' => $this->canManage()];
    }

    public function lsDiscounts() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        $company = $this->companyId();
        $can     = $this->canManage();
        $row     = [];

        foreach ($this->qListDiscounts($company, $this->activeFilter()) as $item) {
            $id = (int) $item['id'];

            $row[] = [
                'id'           => $id,
                'Motivo'       => cellTitle($item['name'], $item['code']),
                'Tope'         => $this->percentCell($item['max_percent']),
                'Autorización' => yesNo($item['requires_authorization']),
                'Origen'       => originBadge($item['company_id']),
                'Estado'       => renderActive($item['active']),
                'a'            => $can ? $this->rowActions('discounts', $id, $item['active']) : []
            ];
        }

        return ['status' => 200, 'row' => $row, 'count' => $this->qCountDiscounts($company)];
    }

    public function getDiscount() {
        $data = $this->findDiscount($this->postId());

        return $data ? ['status' => 200, 'data' => $data] : $this->fail(404, 'El descuento no existe.');
    }

    public function addDiscount() {
        $fail = $this->needCompany() ?: $this->needPermission();
        if ($fail) return $fail;

        $in = $this->discountInput();
        if (isset($in['status'])) return $in;

        $dup = $this->duplicateError($in);
        if ($dup) return $dup;

        return $this->attempt(function () use ($in) {
            $this->must($this->qCreateDiscount([
                'values' => ['code', 'name', 'max_percent', 'requires_authorization', 'company_id', 'active'],
                'data'   => [$in['code'], $in['name'], $in['max_percent'], $in['requires_authorization'], $this->companyId(), 1]
            ]), 'addDiscount');

            return $this->ok('Descuento creado.');
        }, 'No se pudo guardar el descuento.');
    }

    public function editDiscount() {
        $fail = $this->needCompany() ?: $this->needPermission();
        if ($fail) return $fail;

        $item = $this->findDiscount($this->postId());
        if (!$item) return $this->fail(404, 'El descuento no existe.');

        $in = $this->discountInput();
        if (isset($in['status'])) return $in;

        // La clave une a la copia con su plantilla: si cambiara, la plantilla volvería a salir en caja.
        if ((int) $item['from_template'] === 1) $in['code'] = $item['code'];

        $dup = $this->duplicateError($in, (int) $item['id']);
        if ($dup) return $dup;

        return $this->attempt(function () use ($in, $item) {
            $this->saveDiscount($item, $in, 'editDiscount');

            return $this->ok('Descuento actualizado.');
        }, 'No se pudo guardar el descuento.');
    }

    public function statusDiscount() {
        $fail = $this->needCompany() ?: $this->needPermission();
        if ($fail) return $fail;

        $item = $this->findDiscount($this->postId());
        if (!$item) return $this->fail(404, 'El descuento no existe.');

        $active = $this->flag('active');

        return $this->attempt(function () use ($active, $item) {
            $this->saveDiscount($item, ['active' => $active], 'statusDiscount');

            return $this->ok($active === 1 ? 'Descuento activado.' : 'Descuento desactivado.');
        }, 'No se pudo cambiar el estado del descuento.');
    }

    // -- Auxiliares --

    private function canManage() {
        return Permission::can(self::SALES, self::AUTH_DISCOUNT);
    }

    private function needPermission() {
        return $this->canManage() ? null : $this->fail(403, 'Los motivos y sus topes los cambia quien autoriza descuentos: el Dueño o el Supervisor.');
    }

    // El motivo como lo tiene la empresa: si ya reemplazó la plantilla, su copia (la página pudo abrirse antes).
    private function findDiscount($id) {
        $item = $this->qGetDiscount($id, $this->companyId());

        if (!$this->isTemplate($item)) return $item;

        $own = $this->qOwnDiscountId($this->companyId(), $item['code']);

        return $own ? $this->qGetDiscount((int) $own['id'], $this->companyId()) : $item;
    }

    // Guarda los cambios. Sobre una plantilla crea la copia de la empresa, que la reemplaza solo para ella.
    private function saveDiscount($item, $changes, $what) {
        if ($this->isTemplate($item)) {
            $copy = array_merge([
                'code'                   => $item['code'],
                'name'                   => $item['name'],
                'max_percent'            => $item['max_percent'],
                'requires_authorization' => $item['requires_authorization'],
                'company_id'             => $this->companyId(),
                'active'                 => 1
            ], $changes);

            $this->must($this->qCreateDiscount(['values' => array_keys($copy), 'data' => array_values($copy)]), $what);
            return;
        }

        $this->must($this->qUpdateDiscount([
            'values' => array_merge(array_keys($changes), ['updated_at = NOW()']),
            'where'  => ['id'],
            'data'   => array_merge(array_values($changes), [(int) $item['id']])
        ]), $what);
    }

    // Devuelve los campos del descuento o una respuesta de error (trae 'status').
    private function discountInput() {
        $name    = $this->nameInput();
        $code    = $this->code('code');
        $percent = $this->percent('max_percent', 0);

        if ($name === '')              return $this->fail(400, 'Escribe el motivo del descuento.');
        if ($this->tooLong($name, 80)) return $this->fail(400, 'El motivo admite hasta 80 caracteres.');
        if ($this->tooLong($code, 20)) return $this->fail(400, 'La clave admite hasta 20 caracteres.');
        if ($percent === null)         return $this->fail(400, 'El tope debe ser un número de 0 a 100.');

        return [
            'name'                   => $name,
            'code'                   => $code,
            'max_percent'            => $percent,
            'requires_authorization' => $this->flag('requires_authorization')
        ];
    }

    // Respuesta 409 si el nombre o la clave ya están ocupados; null si están libres.
    private function duplicateError($in, $exceptId = 0) {
        $company = $this->companyId();

        $dup = $this->qFindDiscountByName($company, $in['name'], $exceptId);

        if ($dup) {
            return $this->isTemplate($dup)
                ? $this->fail(409, 'Ya existe una plantilla de Huubie con ese nombre.')
                : $this->duplicated($dup, 'un descuento con ese nombre');
        }

        if ($in['code'] === null) return null;

        $dup = $this->qFindDiscountByCode($company, $in['code'], $exceptId);

        if (!$dup) return null;

        return $this->isTemplate($dup)
            ? $this->fail(409, 'Ya existe una plantilla de Huubie con esa clave.')
            : $this->duplicated($dup, 'un descuento con esa clave');
    }

    // Hasta 2 decimales, sin ceros de relleno: 12.50 -> 12.5%; 20.00 -> 20%.
    private function percentCell($value) {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ','), '0'), '.') . '%';
    }
}

Permission::dispatch(new ctrl(), 'catalogo');
