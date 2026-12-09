<?php
/*  Cuentas bancarias de la empresa (fayxzvov_pos.bank_account): a dónde entra lo
    cobrado con tarjeta o transferencia (maqueta D:\desktop\server\index.html).

    Trait del modelo porque lo usan dos módulos:
      - Pedidos › Ventas: el cobro elige la cuenta de cada pago y puede dar de
        alta una nueva (ctrl-ventas.php, addBankAccount).
      - Catálogo › Cuentas bancarias: lista, alta, edición, estado y borrado
        (catalogo/ctrl/ctrl-cuentas-bancarias.php).
    Dar de alta, editar, desactivar o borrar pide la casilla «Dar de alta
    cuentas bancarias» de pos-ventas (alta-cuenta-bancaria; hoy Dueño y Supervisor).

    - Una cuenta = banco + últimos 4 dígitos, sin repetirse en la empresa
      (activa o no, de cualquier sucursal). El cobro solo ofrece las activas.
    - Alcance (branch_id): NULL = toda la empresa; con valor = solo esa
      sucursal. Cada sucursal ve las de la empresa y las suyas.
    - Cada cuenta pertenece a varias formas de pago (bank_account_method): al
      cobrar, una forma ofrece solo sus cuentas. Solo formas de kind
      accountKinds() (tarjeta y transferencia).
    - Se borra de verdad solo si ningún pago entró a ella; si no, se desactiva.

    Necesita del modelo: $this->pos, qRows, qRow, qInsertInto, qUpdateIn y _CUD.
    Las escrituras que piden el id nuevo van dentro de transaction(). */
trait BankAccounts {

    // Bancos que se pueden elegir: clave => [nombre, color del logo]. bank_account.bank guarda la clave.
    public function banks() {
        return [
            'bbva'        => ['BBVA', '#00448E'],
            'banamex'     => ['Banamex', '#E4002B'],
            'santander'   => ['Santander', '#EC0000'],
            'banorte'     => ['Banorte', '#EB0029'],
            'hsbc'        => ['HSBC', '#DB0011'],
            'scotiabank'  => ['Scotiabank', '#EC111A'],
            'mercadopago' => ['Mercado Pago', '#009EE3'],
            'clip'        => ['Clip', '#FF5C39'],
            'otro'        => ['Otro banco', '#64748B']
        ];
    }

    // Formas de pago que entran a una cuenta bancaria (payment_method.kind). El resto va a caja o a ninguna.
    public function accountKinds() {
        return ['tarjeta', 'transferencia'];
    }

    public function needsAccount($method) {
        return in_array((string) ($method['kind'] ?? ''), $this->accountKinds(), true);
    }

    // [{code, name, color}] para los selectores.
    public function bankList() {
        $list = [];

        foreach ($this->banks() as $code => [$name, $color]) {
            $list[] = ['code' => $code, 'name' => $name, 'color' => $color];
        }

        return $list;
    }

    public function bankName($code) {
        $banks = $this->banks();

        return isset($banks[$code]) ? $banks[$code][0] : (string) $code;
    }

    public function bankColor($code) {
        $banks = $this->banks();

        return isset($banks[$code]) ? $banks[$code][1] : '#64748B';
    }

    // methods: ids de sus formas de pago ('2,17' de GROUP_CONCAT). branch_id null = toda la empresa.
    public function bankAccountView(array $a) {
        return [
            'id'        => (int) $a['id'],
            'bank'      => (string) $a['bank'],
            'last4'     => (string) $a['last4'],
            'alias'     => (string) $a['alias'],
            'branch_id' => isset($a['branch_id']) && $a['branch_id'] !== null ? (int) $a['branch_id'] : null,
            'methods'   => $this->idList($a['methods'] ?? '')
        ];
    }

    // Alcance que llega del formulario: 'company' = toda la empresa (NULL); 'branch' = la sucursal activa.
    public function bankAccountScopeInput($raw, $branchId) {
        return (string) $raw === 'branch' ? (int) $branchId : null;
    }

    // «Terminal MP · Mercado Pago *9034»: para la bitácora de la venta.
    public function bankAccountLabel(array $a) {
        return ($a['alias'] !== '' ? $a['alias'] . ' · ' : '') . $this->bankName($a['bank']) . ' *' . $a['last4'];
    }

    // Texto del primer problema de banco, dígitos o alias; '' si están bien.
    public function bankAccountProblem($bank, $last4, $alias) {
        if (!isset($this->banks()[$bank]))   return 'Elige el banco de la cuenta.';
        if (!preg_match('/^\d{4}$/', $last4)) return 'Deben ser exactamente 4 dígitos.';
        if (mb_strlen($alias, 'UTF-8') > 30)  return 'El nombre de la cuenta admite hasta 30 caracteres.';

        return '';
    }

    /*  Las formas de pago elegidas ('2,17'), solo de las permitidas ($allowed: ids
        de formas con cuenta que ve la sucursal). null = trae alguna que no vale. */
    public function bankAccountMethodsInput($raw, array $allowed) {
        $ids = $this->idList($raw);

        return array_diff($ids, $allowed) ? null : $ids;
    }

    // «Esa cuenta ya existe: Terminal.» (+ dónde está: otra sucursal o desactivada).
    public function bankAccountTwinText(array $twin, $branchId) {
        $text = 'Esa cuenta ya existe' . ($twin['alias'] !== '' ? ': ' . $twin['alias'] : '') . '.';

        if ($twin['branch_id'] !== null && (int) $twin['branch_id'] !== (int) $branchId) return $text . ' Es de otra sucursal.';

        return (int) $twin['active'] === 1 ? $text : $text . ' Está desactivada: actívala en Catálogo › Cuentas bancarias.';
    }

    // '2,17' -> [2, 17], sin ceros ni repetidos.
    private function idList($raw) {
        $ids = array_map('intval', is_array($raw) ? $raw : explode(',', (string) $raw));

        return array_values(array_unique(array_filter($ids, fn ($id) => $id > 0)));
    }

    // -- Consultas --

    // Lo que ve una sucursal: las de toda la empresa y las suyas. Pide company_id y branch_id.
    private function bankAccountScope($alias = 'ba') {
        return "{$alias}.company_id = ? AND ({$alias}.branch_id IS NULL OR {$alias}.branch_id = ?)";
    }

    // Las activas que ve la sucursal, con sus formas de pago: las que ofrece el cobro.
    public function qBankAccounts($companyId, $branchId) {
        return $this->qRows("
            SELECT
                ba.id, ba.branch_id, ba.bank, ba.last4, IFNULL(ba.alias, '') AS alias,
                IFNULL(GROUP_CONCAT(bam.payment_method_id ORDER BY bam.payment_method_id), '') AS methods
            FROM {$this->pos}bank_account ba
            LEFT JOIN {$this->pos}bank_account_method bam ON bam.bank_account_id = ba.id
            WHERE {$this->bankAccountScope()}
                AND ba.active = 1
            GROUP BY ba.id
            ORDER BY ba.branch_id IS NOT NULL, ba.id
        ", [$companyId, $branchId]);
    }

    // Catálogo: las activas o las inactivas que ve la sucursal, con los nombres de sus formas y cuántos pagos entraron a ella.
    public function qListBankAccounts($companyId, $branchId, $active) {
        return $this->qRows("
            SELECT
                ba.id, ba.branch_id, ba.bank, ba.last4, IFNULL(ba.alias, '') AS alias, ba.active,
                IFNULL(GROUP_CONCAT(pm.name ORDER BY pm.branch_id IS NOT NULL, pm.sort, pm.name SEPARATOR '|'), '') AS method_names,
                (SELECT COUNT(*) FROM {$this->pos}payment p WHERE p.bank_account_id = ba.id) AS payments
            FROM {$this->pos}bank_account ba
            LEFT JOIN {$this->pos}bank_account_method bam ON bam.bank_account_id = ba.id
            LEFT JOIN {$this->pos}payment_method pm      ON pm.id = bam.payment_method_id
            WHERE {$this->bankAccountScope()}
                AND ba.active = ?
            GROUP BY ba.id
            ORDER BY ba.branch_id IS NOT NULL, ba.id
        ", [$companyId, $branchId, $active]);
    }

    public function qGetBankAccount($id, $companyId, $branchId) {
        return $this->qRow("
            SELECT
                ba.id, ba.branch_id, ba.bank, ba.last4, IFNULL(ba.alias, '') AS alias, ba.active,
                IFNULL(GROUP_CONCAT(bam.payment_method_id ORDER BY bam.payment_method_id), '') AS methods,
                (SELECT COUNT(*) FROM {$this->pos}payment p WHERE p.bank_account_id = ba.id) AS payments
            FROM {$this->pos}bank_account ba
            LEFT JOIN {$this->pos}bank_account_method bam ON bam.bank_account_id = ba.id
            WHERE ba.id = ?
                AND {$this->bankAccountScope()}
            GROUP BY ba.id
            LIMIT 1
        ", [$id, $companyId, $branchId]);
    }

    public function qCountBankAccounts($companyId, $branchId) {
        $row = $this->qRow("
            SELECT COUNT(*) AS total
            FROM {$this->pos}bank_account ba
            WHERE {$this->bankAccountScope()}
                AND ba.active = 1
        ", [$companyId, $branchId]);

        return $row ? (int) $row['total'] : 0;
    }

    // La misma cuenta (banco y últimos 4 dígitos) en la empresa, activa o no, de cualquier sucursal. null = no hay.
    public function qBankAccountTwin($companyId, $bank, $last4, $exceptId = 0) {
        return $this->qRow("
            SELECT id, branch_id, IFNULL(alias, '') AS alias, active
            FROM {$this->pos}bank_account
            WHERE company_id = ?
                AND bank = ?
                AND last4 = ?
                AND id <> ?
            LIMIT 1
        ", [$companyId, $bank, $last4, $exceptId]);
    }

    public function qCreateBankAccount($array) {
        return $this->qInsertInto('bank_account', $array);
    }

    public function qUpdateBankAccount($array) {
        return $this->qUpdateIn('bank_account', $array);
    }

    /*  Deja a la cuenta con las formas $ids. Solo toca las de $scope (las formas
        con cuenta que ve esta sucursal): las terminales de otras sucursales que
        ya tenía se quedan. Devuelve true o el error de la base. */
    public function qSetBankAccountMethods($accountId, array $scope, array $ids) {
        if ($scope) {
            $in  = implode(',', array_fill(0, count($scope), '?'));
            $del = $this->_CUD("
                DELETE FROM {$this->pos}bank_account_method
                WHERE bank_account_id = ?
                    AND payment_method_id IN ({$in})
            ", array_merge([$accountId], $scope));

            if ($del !== true) return $del;
        }

        if (!$ids) return true;

        return $this->qInsertInto('bank_account_method', [
            'values' => ['bank_account_id', 'payment_method_id'],
            'data'   => array_map(fn ($id) => [$accountId, $id], $ids)
        ]);
    }

    // Borra la cuenta y sus formas. Solo para una sin pagos (lo revisa el ctrl).
    public function qDeleteBankAccount($accountId) {
        $del = $this->_CUD("DELETE FROM {$this->pos}bank_account_method WHERE bank_account_id = ?", [$accountId]);

        if ($del !== true) return $del;

        return $this->_CUD("DELETE FROM {$this->pos}bank_account WHERE id = ? AND NOT EXISTS (SELECT 1 FROM {$this->pos}payment p WHERE p.bank_account_id = ?)", [$accountId, $accountId]);
    }
}
