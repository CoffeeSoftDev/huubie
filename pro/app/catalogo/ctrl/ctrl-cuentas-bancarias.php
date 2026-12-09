<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-catalogo.php';

/*  Pestaña Cuentas bancarias: a dónde entra lo cobrado con tarjeta o
    transferencia. El cobro de Ventas pide elegir una para esas formas.

    - Bancos y consultas: trait BankAccounts (order/mdl/trait-cuentas-bancarias.php).
    - Alcance: de toda la empresa (branch_id NULL) o solo de esta sucursal.
      Aquí se ven las de la empresa y las de la sucursal activa.
    - Formas de pago: cada cuenta pertenece a una o varias formas con cuenta
      (tarjeta, transferencia) de las que ve la sucursal. Al guardar solo se
      tocan esas: las terminales de otra sucursal que ya tenía se quedan.
    - Dar de alta, editar, activar/desactivar y borrar piden la casilla «Dar de
      alta cuentas bancarias» de Nueva Venta (core-order.php BANK_ACCOUNT; hoy
      Dueño y Supervisor). Sin ella la lista se ve, sin botones.
    - Borrar es definitivo y solo si ningún pago entró a ella; con pagos, solo
      se desactiva (la quita del cobro; los pagos no cambian). */
class ctrl extends core {

    // Misma casilla que core-order.php (BANK_ACCOUNT), en la sección de Nueva Venta.
    const BANK_SECTION = 'pos-ventas';
    const BANK_ACCOUNT = 'alta-cuenta-bancaria';

    public function formOptions() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        return [
            'status'  => 200,
            'banks'   => array_map(fn ($b) => ['id' => $b['code'], 'valor' => $b['name']], $this->bankList()),
            'methods' => array_map(fn ($m) => ['id' => (int) $m['id'], 'valor' => $m['name']], $this->accountMethods()),
            'branch'  => $this->scope()['branch'],
            'can'     => $this->canManage()
        ];
    }

    public function lsBankAccounts() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $can = $this->canManage();
        $row = [];

        foreach ($this->qListBankAccounts($this->companyId(), $this->branchId(), $this->activeFilter()) as $item) {
            $id = (int) $item['id'];

            $row[] = [
                'id'             => $id,
                'Cuenta'         => $this->accountCell($item),
                'Formas de pago' => $this->methodsCell($item['method_names']),
                'Alcance'        => $item['branch_id'] === null ? chip('Toda la empresa', 'sky') : chip('Solo esta sucursal', 'slate'),
                'Estado'         => renderActive($item['active']),
                'a'              => $can ? $this->accountActions($id, $item) : []
            ];
        }

        return [
            'status' => 200,
            'row'    => $row,
            'count'  => $this->qCountBankAccounts($this->companyId(), $this->branchId()),
            'can'    => $can
        ];
    }

    public function getBankAccount() {
        $data = $this->qGetBankAccount($this->postId(), $this->companyId(), $this->branchId());

        if (!$data) return $this->fail(404, 'La cuenta bancaria no existe.');

        $view = $this->bankAccountView($data);

        return ['status' => 200, 'data' => $view + ['scope' => $view['branch_id'] === null ? 'company' : 'branch']];
    }

    public function addBankAccount() {
        $fail = $this->needBranch() ?: $this->needPermission();
        if ($fail) return $fail;

        $in = $this->accountInput();
        if (isset($in['status'])) return $in;

        return $this->attempt(function () use ($in) {
            return $this->transaction(function () use ($in) {
                $twin = $this->qBankAccountTwin($this->companyId(), $in['bank'], $in['last4']);

                if ($twin) return $this->fail(409, $this->bankAccountTwinText($twin, $this->branchId()));

                $this->must($this->qCreateBankAccount([
                    'values' => ['company_id', 'branch_id', 'bank', 'last4', 'alias', 'user_id', 'active'],
                    'data'   => [$this->companyId(), $in['branch_id'], $in['bank'], $in['last4'], $in['alias'], Session::user() ?: null, 1]
                ]), 'addBankAccount');

                $id = $this->qLastInsertId();

                if ($id <= 0) throw new RuntimeException('addBankAccount: sin id');

                $this->must($this->qSetBankAccountMethods($id, $in['scope'], $in['methods']), 'addBankAccount formas');

                return $this->ok('Cuenta bancaria agregada.');
            });
        }, 'No se pudo guardar la cuenta bancaria.');
    }

    public function editBankAccount() {
        $fail = $this->needBranch() ?: $this->needPermission();
        if ($fail) return $fail;

        $id = $this->postId();

        if (!$this->qGetBankAccount($id, $this->companyId(), $this->branchId())) return $this->fail(404, 'La cuenta bancaria no existe.');

        $in = $this->accountInput();
        if (isset($in['status'])) return $in;

        return $this->attempt(function () use ($in, $id) {
            return $this->transaction(function () use ($in, $id) {
                $twin = $this->qBankAccountTwin($this->companyId(), $in['bank'], $in['last4'], $id);

                if ($twin) return $this->fail(409, $this->bankAccountTwinText($twin, $this->branchId()));

                $this->must($this->qUpdateBankAccount([
                    'values' => ['branch_id', 'bank', 'last4', 'alias', 'updated_at = NOW()'],
                    'where'  => ['id'],
                    'data'   => [$in['branch_id'], $in['bank'], $in['last4'], $in['alias'], $id]
                ]), 'editBankAccount');

                $this->must($this->qSetBankAccountMethods($id, $in['scope'], $in['methods']), 'editBankAccount formas');

                return $this->ok('Cuenta bancaria actualizada.');
            });
        }, 'No se pudo guardar la cuenta bancaria.');
    }

    public function statusBankAccount() {
        $fail = $this->needBranch() ?: $this->needPermission();
        if ($fail) return $fail;

        $id = $this->postId();

        if (!$this->qGetBankAccount($id, $this->companyId(), $this->branchId())) return $this->fail(404, 'La cuenta bancaria no existe.');

        $active = $this->flag('active');

        return $this->attempt(function () use ($active, $id) {
            $this->must($this->qUpdateBankAccount([
                'values' => ['active', 'updated_at = NOW()'],
                'where'  => ['id'],
                'data'   => [$active, $id]
            ]), 'statusBankAccount');

            return $this->ok($active === 1 ? 'Cuenta bancaria activada.' : 'Cuenta bancaria desactivada.');
        }, 'No se pudo cambiar el estado de la cuenta bancaria.');
    }

    // Borrado definitivo: solo una cuenta a la que no ha entrado ningún pago.
    public function deleteBankAccount() {
        $fail = $this->needBranch() ?: $this->needPermission();
        if ($fail) return $fail;

        $id      = $this->postId();
        $account = $this->qGetBankAccount($id, $this->companyId(), $this->branchId());

        if (!$account) return $this->fail(404, 'La cuenta bancaria no existe.');

        if ((int) $account['payments'] > 0) {
            return $this->fail(409, $this->movementsText((int) $account['payments']));
        }

        return $this->attempt(function () use ($id) {
            return $this->transaction(function () use ($id) {
                $this->must($this->qDeleteBankAccount($id), 'deleteBankAccount');

                return $this->ok('Cuenta bancaria borrada.');
            });
        }, 'No se pudo borrar la cuenta bancaria.');
    }

    // -- Auxiliares --

    private function canManage() {
        return Permission::can(self::BANK_SECTION, self::BANK_ACCOUNT);
    }

    private function needPermission() {
        return $this->canManage() ? null : $this->fail(403, 'Solo el Dueño o el Supervisor dan de alta cuentas bancarias.');
    }

    // Formas de pago activas de la sucursal que entran a una cuenta (tarjeta y transferencia).
    private function accountMethods() {
        return array_values(array_filter(
            $this->qListPaymentMethods($this->branchId(), 1),
            fn ($m) => $this->needsAccount($m)
        ));
    }

    private function movementsText($payments) {
        $what = $payments === 1 ? '1 pago' : "{$payments} pagos";

        return "Esta cuenta ya recibió {$what}: no se puede borrar, solo desactivar.";
    }

    // Banco, dígitos, alias, alcance y formas limpios; o la respuesta de error (trae 'status').
    private function accountInput() {
        $bank  = strtolower($this->post('bank'));
        $last4 = $this->post('last4');
        $alias = trim((string) preg_replace('/\s+/u', ' ', $this->post('alias')));

        $problem = $this->bankAccountProblem($bank, $last4, $alias);
        if ($problem !== '') return $this->fail(400, $problem);

        $scope   = array_map(fn ($m) => (int) $m['id'], $this->accountMethods());
        $methods = $this->bankAccountMethodsInput($this->post('methods'), $scope);

        if ($methods === null) return $this->fail(400, 'Una de las formas de pago ya no está disponible. Recarga la página.');
        if (!$methods)         return $this->fail(400, 'Marca al menos una forma de pago de la cuenta.');

        return [
            'bank'      => $bank,
            'last4'     => $last4,
            'alias'     => $alias === '' ? null : $alias,
            'branch_id' => $this->bankAccountScopeInput($this->post('scope'), $this->branchId()),
            'scope'     => $scope,
            'methods'   => $methods
        ];
    }

    // Editar, activar/desactivar y borrar. Con pagos, el bote solo avisa que no se puede.
    private function accountActions($id, $item) {
        $payments = (int) $item['payments'];
        $actions  = $this->rowActions('bankAccounts', $id, $item['active']);

        $actions[] = [
            'class'      => $this->actionBtnClass('danger'),
            'html'       => $this->lucideSvg('trash-2'),
            'aria-label' => $payments > 0 ? 'Tiene pagos: solo se puede desactivar' : 'Borrar',
            'onclick'    => $payments > 0 ? "bankAccounts.cantDelete({$payments})" : "bankAccounts.remove({$id})"
        ];

        return $actions;
    }

    // Distintivo con las iniciales del banco en su color, y al lado el alias (o el banco) y su terminación.
    private function accountCell($item) {
        $bank = $this->bankName($item['bank']);

        return '<div class="flex items-center gap-2">'
            . '<span class="cp-pm-badge cp-pm-badge--text" style="--pm-color:' . h($this->bankColor($item['bank'])) . '">' . h(mb_strtoupper(mb_substr($bank, 0, 2, 'UTF-8'), 'UTF-8')) . '</span>'
            . '<div class="min-w-0 ml-1">' . cellTitle($item['alias'] !== '' ? $item['alias'] : $bank, $bank . ' ···· ' . $item['last4']) . '</div>'
            . '</div>';
    }

    // Un chip por forma de pago; sin ninguna, el aviso de que no sale al cobrar.
    private function methodsCell($names) {
        $names = array_filter(explode('|', (string) $names), 'strlen');

        if (!$names) return chip('Sin formas: no sale al cobrar', 'amber');

        return '<div class="flex flex-wrap gap-1">' . implode('', array_map(fn ($n) => chip($n, 'violet'), $names)) . '</div>';
    }
}

Permission::dispatch(new ctrl(), 'catalogo');
