<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-catalogo.php';

/*  Pestaña Métodos de pago (decisión del usuario, 30/11/2026):
    - Base (Efectivo, Tarjeta, Transferencia, Monedero): de la empresa, branch_id NULL.
      Cualquier sucursal la edita, la ordena o la desactiva, y el cambio es para todas.
    - Terminal: de una sola sucursal y sale siempre después de las base.
    - Alcance (09/12/2026, igual que las cuentas bancarias): al crear o editar se
      elige «Toda la empresa» (base) o «Solo esta sucursal» (terminal). Una base que
      otra sucursal ya cobró no puede quedar solo para esta.
    company_id NULL es del sistema (hoy ninguno). */
class ctrl extends core {

    public function formOptions() {
        $fail = $this->needCompany();
        if ($fail) return $fail;

        $icons = [];

        foreach ($this->paymentIcons() as $name => $icon) {
            $icons[] = ['id' => $name, 'valor' => $icon[0], 'svg' => $this->iconSvg($name, 22)];
        }

        return [
            'status'       => 200,
            'kinds'        => $this->paymentKinds(),
            'icons'        => $icons,
            'kindIcons'    => $this->kindIcons(),
            'defaultColor' => self::DEFAULT_COLOR,
            'branch'       => $this->scope()['branch']
        ];
    }

    public function lsPaymentMethods() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $branch = $this->branchId();
        $items  = $this->qListPaymentMethods($branch, $this->activeFilter());
        $row    = [];

        foreach ($items as $item) {
            $id = (int) $item['id'];

            $row[] = [
                'id'       => $id,
                'Método'   => $this->methodCell($item),
                'Tipo'     => $this->kindLabel($item['kind']),
                'Comisión' => (float) $item['commission'] . '%',
                'Efectivo' => yesNo($item['is_cash']),
                'Visible'  => yesNo($item['is_visible']),
                'Puntos'   => yesNo($item['earns_points']),
                'Alcance'  => $this->scopeChip($item),
                'Estado'   => renderActive($item['active']),
                'a'        => $this->rowActions('paymentMethods', $id, $item['active'], $this->isTemplate($item))
            ];
        }

        return ['status' => 200, 'row' => $row, 'count' => $this->qCountPaymentMethods($branch)];
    }

    public function getPaymentMethod() {
        $data = $this->qGetPaymentMethod($this->postId(), $this->branchId());

        if (!$data) return $this->fail(404, 'El método de pago no existe.');

        return ['status' => 200, 'data' => $data + ['scope' => $this->isBase($data) ? 'company' : 'branch']];
    }

    public function addPaymentMethod() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $in = $this->paymentMethodInput();
        if (isset($in['status'])) return $in;

        $dup = $this->duplicateError($in, 0, $in['branch_id'] === null);
        if ($dup) return $dup;

        return $this->attempt(function () use ($in) {
            $this->must($this->qCreatePaymentMethod([
                'values' => ['name', 'code', 'kind', 'icon', 'color', 'commission', 'sort', 'is_cash', 'is_visible', 'earns_points', 'company_id', 'branch_id', 'active'],
                'data'   => [
                    $in['name'], $in['code'], $in['kind'], $in['icon'], $in['color'], $in['commission'], $in['sort'],
                    $in['is_cash'], $in['is_visible'], $in['earns_points'], $this->companyId(), $in['branch_id'], 1
                ]
            ]), 'addPaymentMethod');

            return $this->ok($in['branch_id'] === null ? 'Método de pago creado para toda la empresa.' : 'Método de pago creado para esta sucursal.');
        }, 'No se pudo guardar el método de pago.');
    }

    public function editPaymentMethod() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $id   = $this->postId();
        $fail = $this->changeBlocked($id);
        if ($fail) return $fail;

        $in = $this->paymentMethodInput();
        if (isset($in['status'])) return $in;

        $item = $this->qGetPaymentMethod($id, $this->branchId());
        $fail = $this->narrowingBlocked($item, $in['branch_id']);
        if ($fail) return $fail;

        $dup = $this->duplicateError($in, $id, $in['branch_id'] === null);
        if ($dup) return $dup;

        return $this->attempt(function () use ($in, $id) {
            $this->must($this->qUpdatePaymentMethod([
                'values' => ['name', 'code', 'kind', 'icon', 'color', 'commission', 'sort', 'is_cash', 'is_visible', 'earns_points', 'branch_id', 'updated_at = NOW()'],
                'where'  => ['id'],
                'data'   => [
                    $in['name'], $in['code'], $in['kind'], $in['icon'], $in['color'], $in['commission'], $in['sort'],
                    $in['is_cash'], $in['is_visible'], $in['earns_points'], $in['branch_id'], $id
                ]
            ]), 'editPaymentMethod');

            return $this->ok('Método de pago actualizado.');
        }, 'No se pudo guardar el método de pago.');
    }

    public function statusPaymentMethod() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $id   = $this->postId();
        $fail = $this->changeBlocked($id);
        if ($fail) return $fail;

        $active = $this->flag('active');
        $where  = $this->isBase($this->qGetPaymentMethod($id, $this->branchId())) ? ' en todas las sucursales' : '';

        return $this->attempt(function () use ($active, $id, $where) {
            $this->must($this->qUpdatePaymentMethod([
                'values' => ['active', 'updated_at = NOW()'],
                'where'  => ['id'],
                'data'   => [$active, $id]
            ]), 'statusPaymentMethod');

            return $this->ok(($active === 1 ? 'Método de pago activado' : 'Método de pago desactivado') . $where . '.');
        }, 'No se pudo cambiar el estado del método de pago.');
    }

    /*  Orden manual arrastrando la fila (paymentMethods.bindSort). ids: los de
        la tabla, separados por coma, en el orden en que quedaron. Las base y
        las terminales se ordenan cada una en su grupo (las terminales siempre
        van después): esos ids se acomodan en los lugares que ya ocupaban, los
        del otro estado no se mueven, y el grupo se renumera 1, 2, 3…, activos
        primero. El orden de las base es el de todas las sucursales. Es el que
        sale al cobrar, en el turno y en los cierres. */
    public function orderPaymentMethods() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $given = array_map('intval', array_filter(explode(',', (string) $this->post('ids')), 'strlen'));
        $base  = $this->qBasePaymentMethods($this->branchId());
        $own   = $this->qOwnPaymentMethods($this->branchId());
        $known = array_map(fn ($row) => (int) $row['id'], array_merge($base, $own));

        // Solo base de la empresa y terminales de la sucursal, sin repetir (las plantillas no se ordenan).
        if (!$given || count(array_unique($given)) !== count($given) || array_diff($given, $known)) {
            return $this->fail(400, 'El orden no es válido. Recarga la tabla e inténtalo de nuevo.');
        }

        $plan    = $this->sortPlan($base, $given) + $this->sortPlan($own, $given);
        $current = array_column(array_merge($base, $own), 'sort', 'id');

        return $this->attempt(function () use ($plan, $current) {
            $this->transaction(function () use ($plan, $current) {
                foreach ($plan as $methodId => $sort) {
                    if ((int) $current[$methodId] === $sort) continue;

                    $this->must($this->qUpdatePaymentMethod([
                        'values' => ['sort'],
                        'where'  => ['id'],
                        'data'   => [$sort, $methodId]
                    ]), 'orderPaymentMethods');
                }
            });

            return $this->ok('Orden actualizado.');
        }, 'No se pudo cambiar el orden.');
    }

    // [id => sort nuevo] de un grupo: cada lugar que ocupaba uno de la tabla lo toma el siguiente en el orden nuevo.
    // Grupo que no viene en la tabla = [] (no se renumera).
    private function sortPlan(array $rows, array $given) {
        $ids   = array_map(fn ($row) => (int) $row['id'], $rows);
        $moved = array_values(array_intersect($given, $ids));

        if (!$moved) return [];

        $queue = $moved;
        $plan  = [];
        foreach ($ids as $i => $id) {
            $plan[in_array($id, $moved, true) ? array_shift($queue) : $id] = $i + 1;
        }

        return $plan;
    }

    // -- Anticipo de apartado --

    /*  Lo mínimo que se cobra al apartar en Ventas, en % del total (plan-ventas-saldo.html, D2).
        Vive en fayxzvov_pos.branch_setting, una fila por sucursal; sin fila vale 30. */
    public function getSaleRules() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        return ['status' => 200, 'data' => ['layaway_min_percent' => $this->qLayawayMinPercent($this->branchId())]];
    }

    public function editSaleRules() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $percent = $this->percent('layaway_min_percent', null);

        if ($percent === null) return $this->fail(400, 'El anticipo mínimo debe ser un número de 0 a 100.');

        return $this->attempt(function () use ($percent) {
            $this->must($this->qSaveLayawayMinPercent($this->branchId(), $percent), 'editSaleRules');

            return $this->ok($percent > 0
                ? 'Anticipo mínimo de apartado: ' . (float) $percent . ' %.'
                : 'Los apartados ya no piden anticipo mínimo.');
        }, 'No se pudo guardar el anticipo mínimo.');
    }

    // -- Auxiliares --

    // Devuelve los campos del método o una respuesta de error (trae 'status').
    private function paymentMethodInput() {
        $name       = $this->nameInput();
        $code       = $this->code('code');
        $kind       = $this->textOrNull('kind');
        $commission = $this->percent('commission', 0);
        $sort       = $this->post('sort') === '' ? 0 : $this->intOrNull('sort');
        $icon       = $this->textOrNull('icon');
        $color      = $this->textOrNull('color');
        $scope      = (string) $this->post('scope');

        if ($name === '')                return $this->fail(400, 'Escribe el nombre del método de pago.');
        if (!in_array($scope, ['company', 'branch'], true)) {
            return $this->fail(400, 'Elige si el método es de toda la empresa o solo de esta sucursal.');
        }
        if ($icon !== null && !isset($this->paymentIcons()[$icon])) {
            return $this->fail(400, 'El icono elegido no es válido.');
        }
        if ($color !== null && !preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            return $this->fail(400, 'El color debe ir como #RRGGBB, por ejemplo #16A34A.');
        }
        if ($this->tooLong($name, 50))   return $this->fail(400, 'El nombre admite hasta 50 caracteres.');
        if ($this->tooLong($code, 20))   return $this->fail(400, 'La clave admite hasta 20 caracteres.');
        if ($kind !== null && !in_array($kind, array_column($this->paymentKinds(), 'id'), true)) {
            return $this->fail(400, 'El tipo de pago no es válido.');
        }
        if ($commission === null)        return $this->fail(400, 'La comisión debe ser un número de 0 a 100.');
        if ($sort === null || $sort < 0) return $this->fail(400, 'El orden debe ser un número entero de 0 en adelante.');

        return [
            'name'         => $name,
            'code'         => $code,
            'kind'         => $kind,
            'icon'         => $icon,
            'color'        => $color === null ? null : strtoupper($color),
            'commission'   => $commission,
            'sort'         => $sort,
            'is_cash'      => $this->flag('is_cash'),
            'is_visible'   => $this->flag('is_visible'),
            'earns_points' => $this->flag('earns_points'),
            'branch_id'    => $scope === 'branch' ? $this->branchId() : null
        ];
    }

    /*  Respuesta 409 si una base pasaría a ser solo de esta sucursal y otra ya
        cobró con ella (en su turno y en sus cierres dejaría de salir); null si se puede. */
    private function narrowingBlocked($item, $branchId) {
        if (!$this->isBase($item) || $branchId === null) return null;

        $uses = $this->qPaymentMethodUsesElsewhere((int) $item['id'], $branchId);

        if ($uses === 0) return null;

        $times = $uses === 1 ? '1 cobro' : number_format($uses) . ' cobros';

        return $this->fail(409, "Otras sucursales ya tienen {$times} con «{$item['name']}»: no puede quedar solo para "
            . $this->scope()['branch'] . '. Déjalo para toda la empresa o desactívalo.');
    }

    /*  Respuesta 409 si el nombre o la clave ya están ocupados; null si están libres.
        $isBase: una base se ve en todas las sucursales, así que choca también con
        las terminales de las demás. */
    private function duplicateError($in, $exceptId = 0, $isBase = false) {
        $branch = $this->branchId();

        $dup = $this->qFindPaymentMethodByName($branch, $in['name'], $exceptId, $isBase);

        if ($dup) return $this->duplicateOf($dup, 'ese nombre');

        if ($in['code'] === null) return null;

        $dup = $this->qFindPaymentMethodByCode($branch, $in['code'], $exceptId, $isBase);

        return $dup ? $this->duplicateOf($dup, 'esa clave') : null;
    }

    private function duplicateOf($dup, $what) {
        if ($this->isTemplate($dup)) return $this->fail(409, "Ya existe un método del sistema con {$what}.");

        if ($dup['branch_id'] !== null && (int) $dup['branch_id'] !== $this->branchId()) {
            return $this->fail(409, "Otra sucursal ya tiene un método de pago con {$what}.");
        }

        return $this->duplicated($dup, "un método de pago con {$what}");
    }

    // Base = de la empresa (branch_id NULL), la ven todas sus sucursales.
    private function isBase($item) {
        return $item && $item['company_id'] !== null && $item['branch_id'] === null;
    }

    private function scopeChip($item) {
        if ($this->isTemplate($item)) return originBadge(null);

        return $this->isBase($item) ? chip('Toda la empresa', 'sky') : chip('Solo esta sucursal', 'slate');
    }

    // Respuesta de error si el método no existe en la sucursal o es del sistema; null si se puede cambiar.
    private function changeBlocked($id) {
        $item = $this->qGetPaymentMethod($id, $this->branchId());

        if (!$item) return $this->fail(404, 'El método de pago no existe.');

        return $this->isTemplate($item) ? $this->lockedTemplate() : null;
    }

    // -- Icono y color --

    // Gris de los métodos sin color propio.
    const DEFAULT_COLOR = '#64748B';

    /*  Iconos que se pueden elegir: nombre Lucide => [etiqueta, trazos SVG].
        Lista fija y no las 1,800 de Lucide: el trazo se dibuja aquí, en el
        servidor, para que la tabla lo muestre en cualquier página de DataTables. */
    private function paymentIcons() {
        return [
            'banknote'         => ['Billete', '<rect width="20" height="12" x="2" y="6" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/>'],
            'coins'            => ['Monedas', '<path d="M13.744 17.736a6 6 0 1 1-7.48-7.48"/><path d="M15 6h1v4"/><path d="m6.134 14.768.866-.5 2 3.464"/><circle cx="16" cy="8" r="6"/>'],
            'credit-card'      => ['Tarjeta', '<rect width="20" height="14" x="2" y="5" rx="2"/><line x1="2" x2="22" y1="10" y2="10"/>'],
            'arrow-left-right' => ['Transferencia', '<path d="M8 3 4 7l4 4"/><path d="M4 7h16"/><path d="m16 21 4-4-4-4"/><path d="M20 17H4"/>'],
            'landmark'         => ['Banco', '<path d="M10 18v-7"/><path d="M11.12 2.198a2 2 0 0 1 1.76.006l7.866 3.847c.476.233.31.949-.22.949H3.474c-.53 0-.695-.716-.22-.949z"/><path d="M14 18v-7"/><path d="M18 18v-7"/><path d="M3 22h18"/><path d="M6 18v-7"/>'],
            'smartphone'       => ['Celular', '<rect width="14" height="20" x="5" y="2" rx="2" ry="2"/><path d="M12 18h.01"/>'],
            'qr-code'          => ['Código QR', '<rect width="5" height="5" x="3" y="3" rx="1"/><rect width="5" height="5" x="16" y="3" rx="1"/><rect width="5" height="5" x="3" y="16" rx="1"/><path d="M21 16h-3a2 2 0 0 0-2 2v3"/><path d="M21 21v.01"/><path d="M12 7v3a2 2 0 0 1-2 2H7"/><path d="M3 12h.01"/><path d="M12 3h.01"/><path d="M12 16v.01"/><path d="M16 12h1"/><path d="M21 12v.01"/><path d="M12 21v-1"/>'],
            'wallet'           => ['Monedero', '<path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/>'],
            'ticket'           => ['Vale', '<path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/>'],
            'gift'             => ['Tarjeta de regalo', '<path d="M12 7v14"/><path d="M20 11v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-8"/><path d="M7.5 7a1 1 0 0 1 0-5A4.8 8 0 0 1 12 7a4.8 8 0 0 1 4.5-5 1 1 0 0 1 0 5"/><rect x="3" y="7" width="18" height="4" rx="1"/>'],
            'star'             => ['Puntos', '<path d="M11.525 2.295a.53.53 0 0 1 .95 0l2.31 4.679a2.123 2.123 0 0 0 1.595 1.16l5.166.756a.53.53 0 0 1 .294.904l-3.736 3.638a2.123 2.123 0 0 0-.611 1.878l.882 5.14a.53.53 0 0 1-.771.56l-4.618-2.428a2.122 2.122 0 0 0-1.973 0L6.396 21.01a.53.53 0 0 1-.77-.56l.881-5.139a2.122 2.122 0 0 0-.611-1.879L2.16 9.795a.53.53 0 0 1 .294-.906l5.165-.755a2.122 2.122 0 0 0 1.597-1.16z"/>'],
            'hand-coins'       => ['Pago en mano', '<path d="M11 15h2a2 2 0 1 0 0-4h-3c-.6 0-1.1.2-1.4.6L3 17"/><path d="m7 21 1.6-1.4c.3-.4.8-.6 1.4-.6h4c1.1 0 2.1-.4 2.8-1.2l4.6-4.4a2 2 0 0 0-2.75-2.91l-4.2 3.9"/><path d="m2 16 6 6"/><circle cx="16" cy="9" r="2.9"/><circle cx="6" cy="5" r="3"/>']
        ];
    }

    private function iconSvg($name, $size = 18) {
        $icons = $this->paymentIcons();
        $paths = isset($icons[$name]) ? $icons[$name][1] : $icons['wallet'][1];

        return '<svg xmlns="http://www.w3.org/2000/svg" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none"'
             . ' stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths . '</svg>';
    }

    // Icono de cada tipo de pago, para el método que no eligió uno.
    private function kindIcons() {
        return ['efectivo' => 'banknote', 'tarjeta' => 'credit-card', 'transferencia' => 'arrow-left-right', 'vales' => 'ticket', 'puntos' => 'star'];
    }

    // Sin icono elegido: el que corresponde a su tipo.
    private function iconFor($item) {
        $icon = trim((string) $item['icon']);

        if ($icon !== '' && isset($this->paymentIcons()[$icon])) return $icon;

        $byKind = $this->kindIcons();
        $kind   = trim((string) $item['kind']);

        return isset($byKind[$kind]) ? $byKind[$kind] : 'wallet';
    }

    // Agarradera para ordenar, distintivo de color con el icono, y al lado nombre y clave.
    private function methodCell($item) {
        $color = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $item['color']) ? strtoupper($item['color']) : self::DEFAULT_COLOR;

        return '<div class="flex items-center gap-2">'
            . $this->sortGrip($item)
            . '<span class="cp-pm-badge" style="--pm-color:' . $color . '">' . $this->iconSvg($this->iconFor($item)) . '</span>'
            . '<div class="min-w-0 ml-1">' . cellTitle($item['name'], $item['code']) . '</div>'
            . '</div>';
    }

    /*  Agarradera para arrastrar la fila (paymentMethods.bindSort la busca por
        .cp-orden-grip). data-group: una base solo se mueve entre las base y una
        terminal entre las terminales. Las plantillas de Huubie no se arrastran:
        llevan un hueco del mismo ancho para que los distintivos queden alineados. */
    private function sortGrip($item) {
        if ($this->isTemplate($item)) return '<span class="cp-orden-hueco" aria-hidden="true"></span>';

        return '<span class="cp-orden-grip" data-id="' . (int) $item['id'] . '" data-group="' . ($this->isBase($item) ? 'base' : 'own') . '"'
             . ' role="button" aria-label="Arrastra para cambiar el orden">'
             . $this->lucideSvg('grip-vertical')
             . '</span>';
    }

    private function kindLabel($kind) {
        $kind = trim((string) $kind);

        if ($kind === '') return '<span class="cp-celda-sub">—</span>';

        $labels = array_column($this->paymentKinds(), 'valor', 'id');

        return h(isset($labels[$kind]) ? $labels[$kind] : $kind);
    }
}

Permission::dispatch(new ctrl(), 'catalogo');
