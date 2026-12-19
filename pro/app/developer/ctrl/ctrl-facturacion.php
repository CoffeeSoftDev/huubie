<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-developer.php';
require_once __DIR__ . '/../../../core/billing/_Coupon.php';

// Seccion Facturacion: empresas, planes, suscripciones, pagos, cupones y canjes.
class ctrl extends core {

    function init() {
        return [
            'status'                    => 200,
            'statusFilter'              => [
                ['id' => '1', 'valor' => 'Activos'],
                ['id' => '0', 'valor' => 'Inactivos']
            ],
            'companyStatusFilter'       => [
                ['id' => 'active',    'valor' => 'Activas'],
                ['id' => 'pending',   'valor' => 'Pendientes'],
                ['id' => 'suspended', 'valor' => 'Suspendidas'],
                ['id' => 'cancelled', 'valor' => 'Canceladas']
            ],
            'subscriptionStatusFilter'  => [
                ['id' => 'active',    'valor' => 'Activas'],
                ['id' => 'trial',     'valor' => 'Prueba'],
                ['id' => 'past_due',  'valor' => 'Vencidas'],
                ['id' => 'cancelled', 'valor' => 'Canceladas'],
                ['id' => 'expired',   'valor' => 'Expiradas']
            ],
            'billingCycles'             => [
                ['id' => 'monthly',  'valor' => 'Mensual'],
                ['id' => 'yearly',   'valor' => 'Anual'],
                ['id' => 'lifetime', 'valor' => 'De por vida']
            ],
            'companyStatusOptions'      => [
                ['id' => 'pending',   'valor' => 'Pendiente'],
                ['id' => 'active',    'valor' => 'Activa'],
                ['id' => 'suspended', 'valor' => 'Suspendida'],
                ['id' => 'cancelled', 'valor' => 'Cancelada']
            ],
            'subscriptionStatusOptions' => [
                ['id' => 'trial',     'valor' => 'Prueba'],
                ['id' => 'active',    'valor' => 'Activa'],
                ['id' => 'past_due',  'valor' => 'Vencida'],
                ['id' => 'cancelled', 'valor' => 'Cancelada'],
                ['id' => 'expired',   'valor' => 'Expirada']
            ],
            'paymentStatusFilter'       => [
                ['id' => 'paid',     'valor' => 'Pagados'],
                ['id' => 'pending',  'valor' => 'Pendientes'],
                ['id' => 'failed',   'valor' => 'Fallidos'],
                ['id' => 'refunded', 'valor' => 'Reembolsados']
            ],
            'paymentStatusOptions'      => [
                ['id' => 'pending',  'valor' => 'Pendiente'],
                ['id' => 'paid',     'valor' => 'Pagado'],
                ['id' => 'failed',   'valor' => 'Fallido'],
                ['id' => 'refunded', 'valor' => 'Reembolsado']
            ],
            'discountTypeOptions'       => [
                ['id' => 'percent', 'valor' => 'Porcentaje (%)'],
                ['id' => 'fixed',   'valor' => 'Monto fijo']
            ],
            'modulesModes'              => [
                ['id' => 'included', 'valor' => 'Kit fijo: los módulos que elijas abajo'],
                ['id' => 'pick',     'valor' => 'A elegir: el cliente escoge de la lista'],
                ['id' => 'all',      'valor' => 'Todos los módulos'],
                ['id' => 'custom',   'valor' => 'Personalizado: elige y paga por módulo']
            ],
            'featuredOptions'           => [
                ['id' => '0', 'valor' => 'No'],
                ['id' => '1', 'valor' => 'Sí: «Más elegido» en su página']
            ],
            // Los que se venden, con su precio mensual (plan Personalizado).
            'sellModules'               => $this->qSellableModules(),
            // Las páginas donde se publican los planes (Planes las usa como secciones).
            'classifications'           => $this->qClassificationsForSelect(),
            'companies'                 => $this->qCompaniesForSelect(),
            'plans'                     => $this->qPlansForSelect(),
            'subscriptions'             => $this->qSubscriptionsForSelect()
        ];
    }

    /* ===== Empresas (companies) ===== */

    function lsCompanies() {
        $status = $this->companyStatusIn($_POST['status'] ?? 'active');
        $ls = $this->qCompanies([$status]);

        $row = [];
        foreach ($ls as $c) {
            $a = [];
            $a[] = [
                'class'   => $this->actionBtnClass('neutral'),
                'html'    => '<i class="icon-pencil"></i>',
                'onclick' => 'companies.editCompany(' . $c['id'] . ')'
            ];
            $a[] = [
                'class'   => $this->actionBtnClass('neutral'),
                'html'    => '<i class="icon-palette"></i>',
                'title'   => 'Temas',
                'onclick' => 'companies.editCompanyThemes(' . $c['id'] . ')'
            ];
            $a[] = [
                'class'   => $this->actionBtnClass('neutral', true),
                'html'    => '<i class="icon-cog"></i>',
                'onclick' => "companies.changeStatus(" . $c['id'] . ", '" . $c['status'] . "')"
            ];

            $row[] = [
                'id'        => $c['id'],
                'Empresa'   => renderAvatar($c['name'] ?? ''),
                'RFC'       => $c['rfc'] ?: '-',
                'Base de datos' => $c['database_name'] ?: '-',
                'Ubicación' => $c['ubication'] ?: '-',
                'Estado'    => renderCompanyStatus($c['status']),
                'Creación'  => $c['created'] ?: '-',
                'a'         => $a
            ];
        }

        return ['status' => 200, 'row' => $row, 'ls' => $ls];
    }

    function getCompany() {
        $data = $this->qCompany([(int) $_POST['id']]);
        return [
            'status'  => $data ? 200 : 404,
            'message' => $data ? 'OK' : 'Empresa no encontrada',
            'data'    => $data
        ];
    }

    function addCompany() {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            return ['status' => 400, 'message' => 'El nombre de la empresa es obligatorio'];
        }
        $status = $this->companyStatusIn($_POST['status'] ?? 'pending');

        $ok = $this->qInsertCompany([
            $name,
            trim($_POST['database_name'] ?? '') ?: null,
            trim($_POST['ubication'] ?? '') ?: null,
            trim($_POST['rfc'] ?? '') ?: null,
            $status
        ]);

        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Empresa creada correctamente' : 'No se pudo crear la empresa'
        ];
    }

    function editCompany() {
        $id   = (int) $_POST['id'];
        $name = trim($_POST['name'] ?? '');
        if ($name === '') {
            return ['status' => 400, 'message' => 'El nombre de la empresa es obligatorio'];
        }
        if (!$this->qCompany([$id])) {
            return ['status' => 404, 'message' => 'Empresa no encontrada'];
        }

        $ok = $this->qUpdateCompany([
            $name,
            trim($_POST['database_name'] ?? '') ?: null,
            trim($_POST['ubication'] ?? '') ?: null,
            trim($_POST['rfc'] ?? '') ?: null,
            $id
        ]);

        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Empresa actualizada correctamente' : 'No se pudo actualizar la empresa'
        ];
    }

    function changeCompanyStatus() {
        $id     = (int) $_POST['id'];
        $status = $this->companyStatusIn($_POST['status'] ?? '');
        if (!in_array($_POST['status'] ?? '', $this->companyStatuses, true)) {
            return ['status' => 400, 'message' => 'Estado de empresa no válido'];
        }
        if (!$this->qCompany([$id])) {
            return ['status' => 404, 'message' => 'Empresa no encontrada'];
        }

        $ok = $this->qSetCompanyStatus([$status, $id]);
        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Estado de la empresa actualizado' : 'No se pudo actualizar el estado'
        ];
    }

    /* ===== Temas por empresa (company_themes) ===== */

    // Temas asignables y los que ya tiene la empresa, para el modal "Temas".
    function getCompanyThemes() {
        $companyId = (int) $_POST['company_id'];
        $company   = $this->qCompany([$companyId]);

        if (!$company) {
            return ['status' => 404, 'message' => 'Empresa no encontrada'];
        }

        return [
            'status'   => 200,
            'company'  => $company['name'],
            'themes'   => $this->lsAssignableThemes(),
            'selected' => array_map('intval', array_column($this->listCompanyThemes([$companyId]), 'theme_id'))
        ];
    }

    // Reemplaza los temas de la empresa por los marcados. El modal manda un checkbox por
    // tema (theme_9=true) y solo viajan los marcados. Solo entran temas asignables:
    // el de por defecto lo ven todas las empresas siempre.
    function editCompanyThemes() {
        $companyId = (int) $_POST['company_id'];

        if (!$this->qCompany([$companyId])) {
            return ['status' => 404, 'message' => 'Empresa no encontrada'];
        }

        $checked = [];
        foreach ($_POST as $key => $value) {
            if (preg_match('/^theme_(\d+)$/', $key, $m) && $value === 'true') $checked[] = (int) $m[1];
        }

        $assignable = array_map('intval', array_column($this->lsAssignableThemes(), 'id'));
        $selected   = array_intersect($assignable, $checked);

        $this->deleteCompanyThemesById([
            'where' => 'company_id',
            'data'  => [$companyId]
        ]);

        $now    = date('Y-m-d H:i:s');
        $failed = 0;

        foreach ($selected as $themeId) {
            $ok = $this->createCompanyTheme($this->util->sql([
                'company_id' => $companyId,
                'theme_id'   => $themeId,
                'created_at' => $now
            ]));

            if (!$ok) $failed++;
        }

        return [
            'status'  => $failed === 0 ? 200 : 500,
            'message' => $failed === 0 ? 'Temas de la empresa actualizados' : 'No se pudieron guardar todos los temas'
        ];
    }

    /* ===== Planes (plans) ===== */

    function lsPlans() {
        $active = isset($_POST['active']) ? (int) $_POST['active'] : 1;
        $ls = $this->qPlans([$active]);

        $row = [];
        foreach ($ls as $p) {
            $a = [];
            $a[] = [
                'class'   => $this->actionBtnClass('neutral'),
                'html'    => '<i class="icon-pencil"></i>',
                'onclick' => 'plans.editPlan(' . $p['id'] . ')'
            ];
            if ($p['is_active'] == 1) {
                $a[] = [
                    'class'   => $this->actionBtnClass('danger', true),
                    'html'    => '<i class="icon-toggle-on"></i>',
                    'onclick' => 'plans.togglePlan(' . $p['id'] . ', 0)'
                ];
            } else {
                $a[] = [
                    'class'   => $this->actionBtnClass('neutral', true),
                    'html'    => '<i class="icon-toggle-off"></i>',
                    'onclick' => 'plans.togglePlan(' . $p['id'] . ', 1)'
                ];
            }

            $price = $p['modules_mode'] === 'custom'
                ? 'Por módulo'
                : number_format((float) $p['price'], 2) . ' ' . ($p['currency'] ?: '');
            $row[] = [
                'id'         => $p['id'],
                'Código'     => $p['code'] ?: '-',
                'Plan'       => htmlspecialchars($p['name'] ?? ''),
                'Precio'     => trim($price),
                'Ciclo'      => renderBillingCycle($p['billing_cycle']),
                'Usuarios'   => $p['max_users'] ?? '∞',
                'Sucursales' => $p['max_branches'] ?? '∞',
                'Prueba'     => ($p['trial_days'] ?? 0) . ' días',
                'Estado'     => renderActive($p['is_active']),
                'a'          => $a
            ];
        }

        // Las tarjetas leen ls: lo que incluye como lista; módulos y clasificaciones como ids.
        $ls = array_map(function ($p) {
            $p['features']           = $this->planFeatures($p['features']);
            $p['module_ids']         = $this->idList($p['module_ids']);
            $p['classification_ids'] = $this->idList($p['classification_ids']);
            $p['modules_pick']       = $p['modules_pick'] !== null ? (int) $p['modules_pick'] : null;
            $p['subscriptions']      = (int) $p['subscriptions'];
            $p['live_subscriptions'] = (int) $p['live_subscriptions'];
            return $p;
        }, $ls);

        return ['status' => 200, 'row' => $row, 'ls' => $ls];
    }

    function getPlan() {
        $data = $this->qPlan([(int) $_POST['id']]);
        if ($data) {
            // El textarea lleva lo que incluye un renglón por punto.
            $data['features']           = implode("\n", $this->planFeatures($data['features']));
            $data['featured']           = (string) (int) $data['featured'];
            $data['module_ids']         = $this->qPlanModuleIds([(int) $data['id']]);
            $data['classification_ids'] = $this->qPlanClassificationIds([(int) $data['id']]);
        }
        return [
            'status'  => $data ? 200 : 404,
            'message' => $data ? 'OK' : 'Plan no encontrado',
            'data'    => $data
        ];
    }

    function addPlan() {
        $input = $this->planInput();
        if (isset($input['error'])) return ['status' => 400, 'message' => $input['error']];

        return $this->saveInTransaction(function () use ($input) {
            if (!$this->qInsertPlan($input['values'])) throw new \Exception('insert');

            $id = $this->qLastInsertId();
            if (!$id) throw new \Exception('No se pudo obtener el id del plan creado');
            $this->syncPlanModules($id, $input['modules']);
            $this->syncPlanClassifications($id, $input['classifications']);

            return ['status' => 200, 'message' => 'Plan creado correctamente'];
        }, 'No se pudo crear el plan');
    }

    function editPlan() {
        $id = (int) $_POST['id'];
        if (!$this->qPlan([$id])) {
            return ['status' => 404, 'message' => 'Plan no encontrado'];
        }
        $input = $this->planInput();
        if (isset($input['error'])) return ['status' => 400, 'message' => $input['error']];

        // El formulario solo ofrece las clasificaciones activas: las apagadas que
        // ya tenía se conservan para cuando se vuelvan a encender.
        $inactive = array_map('intval', array_column($this->qClassifications([0]), 'id'));
        $kept     = array_intersect($this->qPlanClassificationIds([$id]), $inactive);
        $input['classifications'] = array_values(array_unique(array_merge($input['classifications'], $kept)));

        return $this->saveInTransaction(function () use ($id, $input) {
            if (!$this->qUpdatePlan(array_merge($input['values'], [$id]))) throw new \Exception('update');
            $this->syncPlanModules($id, $input['modules']);
            $this->syncPlanClassifications($id, $input['classifications']);

            return ['status' => 200, 'message' => 'Plan actualizado correctamente'];
        }, 'No se pudo actualizar el plan');
    }

    /*  Lo que llega del formulario del plan, ya validado.
        modules_mode: 'included' trae los módulos elegidos (module_ids, al menos
        uno), 'pick' deja que el cliente escoja modules_pick de todos los que se
        venden, 'all' los trae todos y 'custom' los que elija cada empresa; este
        último no tiene precio fijo: se cobra la suma de sus módulos.
        classification_ids: las páginas donde se publica; puede no tener ninguna. */
    private function planInput() {
        $name = trim($_POST['name'] ?? '');
        if ($name === '') return ['error' => 'El nombre del plan es obligatorio'];

        $mode  = in_array($_POST['modules_mode'] ?? '', $this->modulesModes, true) ? $_POST['modules_mode'] : 'included';
        $cycle = in_array($_POST['billing_cycle'] ?? '', $this->billingCycles, true) ? $_POST['billing_cycle'] : 'monthly';

        $modules = $mode === 'included' ? $this->sellableIds($this->postedIds('module_ids')) : [];
        if ($mode === 'included' && !$modules) return ['error' => 'Elige al menos un módulo del plan'];

        $pick = null;
        if ($mode === 'pick') {
            $pick      = (int) ($_POST['modules_pick'] ?? 0);
            $available = count($this->qSellableModules());
            if ($pick < 1) return ['error' => 'Indica cuántos módulos elige el cliente'];
            if ($pick > $available) return ['error' => "Solo hay {$available} módulos a la venta: el cliente no puede elegir {$pick}"];
        }

        $classifications = array_values(array_intersect(
            $this->postedIds('classification_ids'),
            array_map('intval', array_column($this->qClassificationsForSelect(), 'id'))
        ));

        $features = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($_POST['features'] ?? '')))));

        return [
            'modules'         => $modules,
            'classifications' => $classifications,
            'values'          => [
                trim($_POST['code'] ?? '') ?: null,
                $name,
                $mode === 'custom' ? null : round((float) ($_POST['price'] ?? 0), 2),
                $this->moneyOrNull($_POST['price_before'] ?? ''),
                trim($_POST['currency'] ?? '') ?: 'MXN',
                $cycle,
                $this->intOrNull($_POST['max_users'] ?? ''),
                $this->intOrNull($_POST['max_branches'] ?? ''),
                $this->intOrNull($_POST['trial_days'] ?? ''),
                $features ? json_encode($features, JSON_UNESCAPED_UNICODE) : null,
                $mode,
                $pick,
                trim($_POST['description'] ?? '') ?: null,
                (int) ($_POST['featured'] ?? 0) === 1 ? 1 : 0
            ]
        ];
    }

    // plan_module queda con exactamente esos módulos (vacío en 'pick', 'all' y 'custom').
    private function syncPlanModules($planId, $moduleIds) {
        $this->qDeletePlanModules([$planId]);
        foreach ($moduleIds as $moduleId) {
            if (!$this->qInsertPlanModule([$planId, $moduleId])) throw new \Exception('plan_module');
        }
    }

    private function syncPlanClassifications($planId, $classificationIds) {
        $this->qDeletePlanClassifications([$planId]);
        foreach ($classificationIds as $classificationId) {
            if (!$this->qInsertPlanClassification([$classificationId, $planId])) throw new \Exception('classification_plan');
        }
    }

    // "1,3" (GROUP_CONCAT) -> [1, 3]
    private function idList($csv) {
        return $csv ? array_map('intval', explode(',', $csv)) : [];
    }

    // plans.features es un JSON con la lista de lo que incluye el plan.
    private function planFeatures($json) {
        $list = json_decode((string) $json, true);
        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    // Solo los que se venden: Developer y los apagados no entran en un plan.
    private function sellableIds($ids) {
        $sellable = array_map('intval', array_column($this->qSellableModules(), 'id'));
        return array_values(array_intersect($ids, $sellable));
    }

    // La transacción relanza el error y el dispatcher no lo atrapa: aquí se
    // vuelve una respuesta 500 en vez de una página de error de PHP.
    private function saveInTransaction(callable $fn, $errorMessage) {
        try {
            return $this->transaction($fn);
        } catch (\Throwable $e) {
            return ['status' => 500, 'message' => $errorMessage];
        }
    }

    /*  Dar de baja (active 0) o de alta (1). De baja deja de ofrecerse: no sale
        en las paginas de precios ni al asignar una suscripcion. Las empresas que
        ya lo tienen lo conservan. */
    function togglePlan() {
        $id     = (int) $_POST['id'];
        $active = (int) $_POST['active'] === 1 ? 1 : 0;
        if (!$this->qPlan([$id])) {
            return ['status' => 404, 'message' => 'Plan no encontrado'];
        }

        $ok = $this->qSetPlanActive([$active, $id]);
        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? ($active ? 'Plan dado de alta' : 'Plan dado de baja') : 'No se pudo actualizar el estado'
        ];
    }

    /*  Eliminar por completo. Solo uno dado de baja y que nadie haya contratado
        nunca: borrar un plan se lleva en cascada sus suscripciones, y con ellas
        los pagos, los cupones canjeados y los modulos contratados. */
    function deletePlan() {
        $id   = (int) ($_POST['id'] ?? 0);
        $plan = $this->qPlan([$id]);

        if (!$plan) return ['status' => 404, 'message' => 'Plan no encontrado'];
        if ((int) $plan['is_active'] === 1) {
            return ['status' => 400, 'message' => 'Dalo de baja primero: solo se elimina un plan inactivo'];
        }

        $subs = $this->qCountPlanSubscriptions([$id]);
        if ($subs > 0) {
            return [
                'status'  => 400,
                'message' => 'No se puede eliminar: ' . $subs . ($subs === 1 ? ' suscripción lo usa' : ' suscripciones lo usan')
                           . ' y se borrarían con su historial de pagos. Déjalo de baja.'
            ];
        }

        // plan_module y classification_plan se borran a mano: no dependen de que la llave foranea exista.
        return $this->saveInTransaction(function () use ($id, $plan) {
            $this->qDeletePlanModules([$id]);
            $this->qDeletePlanClassifications([$id]);
            if ($this->qDeletePlan([$id]) !== true) throw new \Exception('plans');

            return ['status' => 200, 'message' => 'Plan «' . $plan['name'] . '» eliminado'];
        }, 'No se pudo eliminar el plan');
    }

    /* ===== Clasificaciones de planes (plans_classification) =====
       La página donde se publica un plan: Huubie · Pedidos, CoffeeSoft... */

    function lsClassifications() {
        $active = (int) $_POST['active'] === 0 ? 0 : 1;
        $ls     = $this->qClassifications([$active]);

        $row = [];
        foreach ($ls as $c) {
            $on = (int) $c['active'] === 1;
            $a  = [];
            $a[] = [
                'class'   => $this->actionBtnClass('neutral'),
                'html'    => '<i class="icon-pencil"></i>',
                'onclick' => 'classifications.editClassification(' . $c['id'] . ')'
            ];
            $a[] = [
                'class'   => $this->actionBtnClass($on ? 'danger' : 'neutral', true),
                'html'    => '<i class="icon-toggle-' . ($on ? 'on' : 'off') . '"></i>',
                'onclick' => 'classifications.statusClassification(' . $c['id'] . ', ' . ($on ? 0 : 1) . ')'
            ];

            $row[] = [
                'id'            => $c['id'],
                'Clasificación' => htmlspecialchars($c['name']),
                'Código'        => $c['code'] ? htmlspecialchars($c['code']) : '-',
                'Descripción'   => $c['description'] ? htmlspecialchars($c['description']) : '-',
                'Planes'        => (int) $c['plans'],
                'Estado'        => renderActive($c['active']),
                'a'             => $a
            ];
        }

        return ['status' => 200, 'row' => $row, 'ls' => $ls];
    }

    function getClassification() {
        $data = $this->qClassification([(int) $_POST['id']]);
        return [
            'status'  => $data ? 200 : 404,
            'message' => $data ? 'OK' : 'Clasificación no encontrada',
            'data'    => $data
        ];
    }

    function addClassification() {
        $input = $this->classificationInput(0);
        if (isset($input['error'])) return ['status' => 400, 'message' => $input['error']];

        $ok = $this->qInsertClassification($input['values']);
        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Clasificación creada correctamente' : 'No se pudo crear la clasificación'
        ];
    }

    function editClassification() {
        $id = (int) $_POST['id'];
        if (!$this->qClassification([$id])) {
            return ['status' => 404, 'message' => 'Clasificación no encontrada'];
        }
        $input = $this->classificationInput($id);
        if (isset($input['error'])) return ['status' => 400, 'message' => $input['error']];

        $ok = $this->qUpdateClassification(array_merge($input['values'], [$id]));
        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Clasificación actualizada correctamente' : 'No se pudo actualizar la clasificación'
        ];
    }

    // Apagarla la quita de Planes y de los formularios; sus planes la conservan.
    function statusClassification() {
        $id     = (int) $_POST['id'];
        $active = (int) $_POST['active'] === 1 ? 1 : 0;
        if (!$this->qClassification([$id])) {
            return ['status' => 404, 'message' => 'Clasificación no encontrada'];
        }

        $ok = $this->qSetClassificationActive([$active, $id]);
        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? ($active ? 'Clasificación activada' : 'Clasificación desactivada') : 'No se pudo actualizar el estado'
        ];
    }

    /*  code es lo que pide cada página para traer sus planes ('huubie-pedidos'):
        minúsculas, sin acentos ni espacios. Vacío, sale del nombre. */
    private function classificationInput($id) {
        $name = trim($_POST['name']);
        if ($name === '') return ['error' => 'El nombre de la clasificación es obligatorio'];

        $code = $this->slug(trim($_POST['code']) !== '' ? $_POST['code'] : $name);
        if ($code === '') return ['error' => 'El código debe tener al menos una letra o número'];
        if ($this->qClassificationCodeExists([$code, $id])) {
            return ['error' => "El código «{$code}» ya lo usa otra clasificación"];
        }

        $description = trim($_POST['description']);
        return ['values' => [$name, $code, $description !== '' ? $description : null]];
    }

    // "Huubie · Pedidos" -> "huubie-pedidos"
    private function slug($text) {
        $text = strtr(trim((string) $text), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u', 'Ñ' => 'n'
        ]);
        return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-');
    }

    /* ===== Suscripciones (subscriptions) ===== */

    function lsSubscriptions() {
        $status = $this->subStatusIn($_POST['status'] ?? 'active');
        $ls = $this->qSubscriptions([$status]);

        $row = [];
        foreach ($ls as $s) {
            $a = [];
            $a[] = [
                'class'   => $this->actionBtnClass('neutral'),
                'html'    => '<i class="icon-pencil"></i>',
                'onclick' => 'subscriptions.editSubscription(' . $s['id'] . ')'
            ];
            $a[] = [
                'class'   => $this->actionBtnClass('neutral', true),
                'html'    => '<i class="icon-cog"></i>',
                'onclick' => "subscriptions.changeStatus(" . $s['id'] . ", '" . $s['status'] . "')"
            ];

            // Personalizado y a elegir: sus módulos debajo del plan. En el
            // Personalizado el precio es su suma; en el de elegir, el del plan.
            $custom = $s['modules_mode'] === 'custom';
            $plan   = htmlspecialchars($s['plan_name'] ?? '—');
            if ($custom || $s['modules_mode'] === 'pick') {
                $plan .= '<p class="text-[11px] text-gray-400 mb-0">' . htmlspecialchars($s['module_names'] ?: 'Sin módulos elegidos') . '</p>';
            }
            $price = $custom ? $s['modules_price'] : $s['plan_price'];
            $priceText = $price !== null ? '$' . number_format((float) $price, 2) . ' ' . ($s['currency'] ?: 'MXN') : '—';
            if ($s['coupon_code']) {
                $priceText .= '<p class="text-[11px] text-blue-600 mb-0">Cupón ' . htmlspecialchars($s['coupon_code']) . ' en el próximo cobro</p>';
            }

            $row[] = [
                'id'        => $s['id'],
                'Empresa'   => htmlspecialchars($s['company_name'] ?? '—'),
                'Plan'      => $plan,
                'Precio'    => $priceText,
                'Inicio'    => $s['starts'] ?: '-',
                'Fin'       => $s['ends'] ?: '-',
                'Próx. cobro' => $s['next_billing'] ?: '-',
                'Estado'    => renderSubStatus($s['status']),
                'a'         => $a
            ];
        }

        return ['status' => 200, 'row' => $row, 'ls' => $ls];
    }

    function getSubscription() {
        $data = $this->qSubscription([(int) $_POST['id']]);
        if ($data) {
            // El front espera strings para autorrellenar selects.
            $data['company_id'] = (string) $data['company_id'];
            $data['plan_id']    = (string) $data['plan_id'];
            $data['coupon_id']  = $data['coupon_id'] !== null ? (string) $data['coupon_id'] : '0';
            // Los inputs type=date esperan 'YYYY-MM-DD' (recortar la parte de hora).
            $data['starts_at']         = $data['starts_at']         ? substr($data['starts_at'], 0, 10)         : '';
            $data['ends_at']           = $data['ends_at']           ? substr($data['ends_at'], 0, 10)           : '';
            $data['next_billing_date'] = $data['next_billing_date'] ? substr($data['next_billing_date'], 0, 10) : '';
            // Personalizado: los módulos elegidos y el precio con el que se contrató cada uno.
            $data['modules'] = array_map(function ($m) {
                return ['id' => (int) $m['module_id'], 'price' => (float) $m['price']];
            }, $this->qSubscriptionModules([(int) $data['id']]));
        }
        return [
            'status'  => $data ? 200 : 404,
            'message' => $data ? 'OK' : 'Suscripción no encontrada',
            'data'    => $data
        ];
    }

    function addSubscription() {
        $companyId = (int) ($_POST['company_id'] ?? 0);
        $planId    = (int) ($_POST['plan_id'] ?? 0);
        $status    = $this->subStatusIn($_POST['status'] ?? 'trial');

        if ($companyId <= 0 || $planId <= 0) {
            return ['status' => 400, 'message' => 'Empresa y plan son obligatorios'];
        }
        if (!$this->qCompanyHasSubscription([$companyId])) {
            return ['status' => 400, 'message' => 'La empresa seleccionada no es válida'];
        }
        $plan = $this->qPlan([$planId]);
        if (!$plan) {
            return ['status' => 400, 'message' => 'El plan seleccionado no es válido'];
        }
        $modules = $this->subscriptionModulesInput($plan);
        if (isset($modules['error'])) return ['status' => 400, 'message' => $modules['error']];

        $couponId = (int) $_POST['coupon_id'];
        $couponError = $this->subscriptionCouponError($couponId, 0, $companyId);
        if ($couponError) return ['status' => 400, 'message' => $couponError];

        $newId = 0;
        $result = $this->saveInTransaction(function () use ($companyId, $planId, $status, $modules, $plan, &$newId) {
            $ok = $this->qInsertSubscription([
                $companyId,
                $planId,
                $status,
                $this->dateOrNull($_POST['starts_at'] ?? ''),
                $this->trialEnd($status, $plan),
                $this->dateOrNull($_POST['next_billing_date'] ?? ''),
                trim($_POST['external_reference'] ?? '') ?: null
            ]);
            if (!$ok) throw new \Exception('insert');

            $id = $this->qLastInsertId();
            if (!$id) throw new \Exception('No se pudo obtener el id de la suscripción creada');
            $this->syncSubscriptionModules($id, $modules['prices']);
            $newId = (int) $id;

            return ['status' => 200, 'message' => 'Suscripción creada correctamente'];
        }, 'No se pudo crear la suscripción');

        if ($result['status'] === 200) $this->syncSubscriptionCoupon($newId, $companyId, 0, $couponId);
        return $result;
    }

    function editSubscription() {
        $id        = (int) $_POST['id'];
        $companyId = (int) ($_POST['company_id'] ?? 0);
        $planId    = (int) ($_POST['plan_id'] ?? 0);
        $status    = $this->subStatusIn($_POST['status'] ?? 'trial');

        if ($companyId <= 0 || $planId <= 0) {
            return ['status' => 400, 'message' => 'Empresa y plan son obligatorios'];
        }
        $current = $this->qSubscription([$id]);
        if (!$current) {
            return ['status' => 404, 'message' => 'Suscripción no encontrada'];
        }
        $plan = $this->qPlan([$planId]);
        if (!$plan) {
            return ['status' => 400, 'message' => 'El plan seleccionado no es válido'];
        }

        // Los módulos que ya tenía conservan el precio con el que se contrataron,
        // solo si venía de un Personalizado: los de un plan a elegir van en 0.
        $kept = [];
        $was  = $this->qPlan([(int) $current['plan_id']]);
        if ($was && $was['modules_mode'] === 'custom') {
            foreach ($this->qSubscriptionModules([$id]) as $m) $kept[(int) $m['module_id']] = (float) $m['price'];
        }

        $modules = $this->subscriptionModulesInput($plan, $kept);
        if (isset($modules['error'])) return ['status' => 400, 'message' => $modules['error']];

        $before   = (int) $current['coupon_id'];
        $couponId = (int) $_POST['coupon_id'];
        $couponError = $couponId !== $before ? $this->subscriptionCouponError($couponId, $id, $companyId) : null;
        if ($couponError) return ['status' => 400, 'message' => $couponError];

        $result = $this->saveInTransaction(function () use ($id, $companyId, $planId, $status, $modules, $plan) {
            $ok = $this->qUpdateSubscription([
                $companyId,
                $planId,
                $status,
                $this->dateOrNull($_POST['starts_at'] ?? ''),
                $this->trialEnd($status, $plan),
                $this->dateOrNull($_POST['next_billing_date'] ?? ''),
                trim($_POST['external_reference'] ?? '') ?: null,
                $id
            ]);
            if (!$ok) throw new \Exception('update');
            $this->syncSubscriptionModules($id, $modules['prices']);

            return ['status' => 200, 'message' => 'Suscripción actualizada correctamente'];
        }, 'No se pudo actualizar la suscripción');

        if ($result['status'] === 200) $this->syncSubscriptionCoupon($id, $companyId, $before, $couponId);
        return $result;
    }

    /*  CUPON DE LA SUSCRIPCION (core/billing/_Coupon.php). El que elige el
        developer queda pendiente para el siguiente cobro de Stripe y su canje
        se cuenta al guardar. 0 = sin cupon. Un cupon se usa una vez por empresa. */
    private function subscriptionCouponError($couponId, $subscriptionId, $companyId) {
        if ($couponId <= 0) return null;

        $coupons = new Coupon();
        $error   = $coupons->error($coupons->byId($couponId));
        if ($error) return 'Cupón: ' . $error;

        if ($this->existsCouponRedemption([$couponId, $companyId, $subscriptionId])) {
            return 'Esa empresa ya usó ese cupón.';
        }

        return null;
    }

    /*  Despues de guardar (fuera de la transaccion: _Coupon usa su propia
        conexion). Quitar o cambiar el cupon deshace el canje del anterior:
        aun no se cobraba, o ya no estaria pendiente. */
    private function syncSubscriptionCoupon($subscriptionId, $companyId, $before, $after) {
        if (!$subscriptionId || $before === $after) return;

        $coupons = new Coupon();
        if ($before > 0) $coupons->unredeem($before, $subscriptionId);

        $coupons->assign($subscriptionId, $after > 0 ? $after : null);
        if ($after > 0) $coupons->redeem($after, $subscriptionId, $companyId);
    }

    // Opciones del select Cupón de la suscripción: los vigentes con canjes
    // disponibles, mas el que ya tenga (aunque ya no lo este).
    function getCouponOptions() {
        $current = (int) $_POST['current'];
        $coupons = new Coupon();
        $options = [];

        foreach ($this->lsCouponOptions([$current]) as $c) {
            if ((int) $c['id'] !== $current && $coupons->error($c)) continue;

            $options[] = [
                'id'    => (string) $c['id'],
                'valor' => $c['code'] . ' · ' . $coupons->label($c) . ((int) $c['id'] === $current && $coupons->error($c) ? ' (ya no vigente)' : ''),
            ];
        }

        return ['status' => 200, 'data' => $options];
    }

    /*  El fin de vigencia que se guarda. Una PRUEBA siempre lleva fecha de
        caducidad: si no se capturó, es su inicio (u hoy) más los días de prueba
        del plan, o Plan::TRIAL_DAYS si el plan no dice cuántos. Sin fecha, la
        prueba no tendría con qué vencer (core/security/_Plan.php). */
    private function trialEnd($status, $plan) {
        $end = $this->dateOrNull($_POST['ends_at'] ?? '');
        if ($status !== 'trial' || $end !== null) return $end;

        $days  = (int) ($plan['trial_days'] ?? 0) ?: Plan::TRIAL_DAYS;
        $start = $this->dateOrNull($_POST['starts_at'] ?? '') ?: date('Y-m-d');

        return date('Y-m-d', strtotime($start . " +{$days} days"));
    }

    /*  Los módulos de una suscripción a un plan Personalizado (module_ids), con
        el precio que se le cobra por cada uno: el que ya tenía contratado o, si es
        nuevo, el precio actual del módulo. En un plan a elegir (pick) son
        exactamente modules_pick de los que se venden y van en 0: se cobra el
        precio del plan. Otro tipo de plan no guarda módulos.
        prices: [module_id => precio]. */
    private function subscriptionModulesInput($plan, $kept = []) {
        if ($plan['modules_mode'] === 'pick') return $this->pickedModulesInput($plan);
        if ($plan['modules_mode'] !== 'custom') return ['prices' => []];

        $catalog = [];
        foreach ($this->qSellableModules() as $m) $catalog[(int) $m['id']] = $m;

        $prices = [];
        foreach ($this->postedIds('module_ids') as $moduleId) {
            if (isset($kept[$moduleId])) {
                $prices[$moduleId] = $kept[$moduleId];
                continue;
            }
            if (!isset($catalog[$moduleId])) continue;
            if ($catalog[$moduleId]['price'] === null) {
                return ['error' => 'El módulo ' . $catalog[$moduleId]['valor'] . ' no tiene precio. Ponlo en Accesos › Módulos.'];
            }
            $prices[$moduleId] = (float) $catalog[$moduleId]['price'];
        }

        if (!$prices) return ['error' => 'El plan ' . $plan['name'] . ' se arma por módulos: elige al menos uno'];
        return ['prices' => $prices];
    }

    private function pickedModulesInput($plan) {
        $pick   = (int) $plan['modules_pick'];
        $picked = $this->sellableIds($this->postedIds('module_ids'));

        if ($pick < 1) return ['error' => 'El plan ' . $plan['name'] . ' no dice cuántos módulos se eligen. Corrígelo en Planes.'];
        if (count($picked) !== $pick) {
            return ['error' => 'El plan ' . $plan['name'] . ' incluye ' . $pick . ' ' . ($pick === 1 ? 'módulo' : 'módulos') . ' a elegir: marca exactamente ' . $pick];
        }
        return ['prices' => array_fill_keys($picked, 0.0)];
    }

    private function syncSubscriptionModules($subscriptionId, $prices) {
        $this->qDeleteSubscriptionModules([$subscriptionId]);
        foreach ($prices as $moduleId => $price) {
            if (!$this->qInsertSubscriptionModule([$subscriptionId, $moduleId, $price])) throw new \Exception('subscription_module');
        }
    }

    function changeSubscriptionStatus() {
        $id = (int) $_POST['id'];
        if (!in_array($_POST['status'] ?? '', $this->subStatuses, true)) {
            return ['status' => 400, 'message' => 'Estado de suscripción no válido'];
        }
        if (!$this->qSubscription([$id])) {
            return ['status' => 404, 'message' => 'Suscripción no encontrada'];
        }

        $ok = $this->qSetSubscriptionStatus([$_POST['status'], $id]);
        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Estado de la suscripción actualizado' : 'No se pudo actualizar el estado'
        ];
    }

    /* ===== Pagos (payment_history) ===== */

    function lsPayments() {
        $status = $this->paymentStatusIn($_POST['status'] ?? 'paid');
        $ls = $this->qPayments([$status]);

        $row = [];
        foreach ($ls as $p) {
            // El me-1 de "cambiar estado" depende de si el boton de factura la
            // sigue en la fila: si no hay factura, "cambiar estado" es el ultimo.
            $hasInvoice = !empty($p['invoice_url']);
            $a = [];
            $a[] = [
                'class'   => $this->actionBtnClass('neutral'),
                'html'    => '<i class="icon-pencil"></i>',
                'onclick' => 'payments.editPayment(' . $p['id'] . ')'
            ];
            $a[] = [
                'class'   => $this->actionBtnClass('neutral', !$hasInvoice),
                'html'    => '<i class="icon-cog"></i>',
                'onclick' => "payments.changeStatus(" . $p['id'] . ", '" . $p['status'] . "')"
            ];
            if ($hasInvoice) {
                $a[] = [
                    'class'   => $this->actionBtnClass('neutral', true),
                    'html'    => '<i class="icon-link-ext"></i>',
                    'onclick' => "window.open('" . htmlspecialchars($p['invoice_url'], ENT_QUOTES) . "', '_blank')"
                ];
            }

            $amount = number_format((float) $p['amount'], 2) . ' ' . ($p['currency'] ?: '');
            $row[] = [
                'id'        => $p['id'],
                'Empresa'   => htmlspecialchars($p['company_name'] ?? '—'),
                'Monto'     => trim($amount),
                'Pasarela'  => $p['gateway'] ?: '-',
                'Transacción' => $p['transaction_id'] ?: '-',
                'Pagado'    => $p['paid'] ?: '-',
                'Estado'    => renderPaymentStatus($p['status']),
                'a'         => $a
            ];
        }

        return ['status' => 200, 'row' => $row, 'ls' => $ls];
    }

    function getPayment() {
        $data = $this->qPayment([(int) $_POST['id']]);
        if ($data) {
            $data['company_id']      = (string) $data['company_id'];
            $data['subscription_id'] = $data['subscription_id'] !== null ? (string) $data['subscription_id'] : '';
            $data['paid_at']         = $data['paid_at'] ? substr($data['paid_at'], 0, 10) : '';
        }
        return [
            'status'  => $data ? 200 : 404,
            'message' => $data ? 'OK' : 'Pago no encontrado',
            'data'    => $data
        ];
    }

    function addPayment() {
        $companyId = (int) ($_POST['company_id'] ?? 0);
        $amount    = (float) ($_POST['amount'] ?? 0);
        if ($companyId <= 0) {
            return ['status' => 400, 'message' => 'La empresa es obligatoria'];
        }
        if ($amount <= 0) {
            return ['status' => 400, 'message' => 'El monto debe ser mayor a 0'];
        }
        if (!$this->qCompanyHasSubscription([$companyId])) {
            return ['status' => 400, 'message' => 'La empresa seleccionada no es válida'];
        }
        $status = $this->paymentStatusIn($_POST['status'] ?? 'pending');

        $ok = $this->qInsertPayment([
            $companyId,
            $this->selectOrNull($_POST['subscription_id'] ?? ''),
            $amount,
            trim($_POST['currency'] ?? '') ?: 'MXN',
            $status,
            trim($_POST['gateway'] ?? '') ?: null,
            $this->intOrNull($_POST['transaction_id'] ?? ''),
            $this->dateOrNull($_POST['paid_at'] ?? ''),
            trim($_POST['invoice_url'] ?? '') ?: null
        ]);

        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Pago registrado correctamente' : 'No se pudo registrar el pago'
        ];
    }

    function editPayment() {
        $id        = (int) $_POST['id'];
        $companyId = (int) ($_POST['company_id'] ?? 0);
        $amount    = (float) ($_POST['amount'] ?? 0);
        if ($companyId <= 0) {
            return ['status' => 400, 'message' => 'La empresa es obligatoria'];
        }
        if ($amount <= 0) {
            return ['status' => 400, 'message' => 'El monto debe ser mayor a 0'];
        }
        if (!$this->qPayment([$id])) {
            return ['status' => 404, 'message' => 'Pago no encontrado'];
        }
        $status = $this->paymentStatusIn($_POST['status'] ?? 'pending');

        $ok = $this->qUpdatePayment([
            $companyId,
            $this->selectOrNull($_POST['subscription_id'] ?? ''),
            $amount,
            trim($_POST['currency'] ?? '') ?: 'MXN',
            $status,
            trim($_POST['gateway'] ?? '') ?: null,
            $this->intOrNull($_POST['transaction_id'] ?? ''),
            $this->dateOrNull($_POST['paid_at'] ?? ''),
            trim($_POST['invoice_url'] ?? '') ?: null,
            $id
        ]);

        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Pago actualizado correctamente' : 'No se pudo actualizar el pago'
        ];
    }

    function changePaymentStatus() {
        $id = (int) $_POST['id'];
        if (!in_array($_POST['status'] ?? '', $this->paymentStatuses, true)) {
            return ['status' => 400, 'message' => 'Estado de pago no válido'];
        }
        if (!$this->qPayment([$id])) {
            return ['status' => 404, 'message' => 'Pago no encontrado'];
        }

        $ok = $this->qSetPaymentStatus([$_POST['status'], $id]);
        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Estado del pago actualizado' : 'No se pudo actualizar el estado'
        ];
    }

    /* ===== Cupones (coupons) ===== */

    function lsCoupons() {
        $active = (int) $_POST['active'];

        return ['status' => 200, 'ls' => $this->qCoupons([$active])];
    }

    function getCoupon() {
        $data = $this->qCoupon([(int) $_POST['id']]);
        if ($data) {
            $data['valid_from']      = $data['valid_from'] ? substr($data['valid_from'], 0, 10) : '';
            $data['valid_to']        = $data['valid_to']   ? substr($data['valid_to'], 0, 10)   : '';
            $data['discount_value']  = $data['discount_value'] !== null ? (float) $data['discount_value'] : '';
        }
        return [
            'status'  => $data ? 200 : 404,
            'message' => $data ? 'OK' : 'Cupón no encontrado',
            'data'    => $data
        ];
    }

    function addCoupon() {
        $input = $this->couponInput(0);
        if (isset($input['error'])) return ['status' => $input['code'], 'message' => $input['error']];

        $ok = $this->qInsertCoupon($input['values']);

        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Cupón creado correctamente' : 'No se pudo crear el cupón'
        ];
    }

    function editCoupon() {
        $id      = (int) $_POST['id'];
        $current = $this->qCoupon([$id]);
        if (!$current) {
            return ['status' => 404, 'message' => 'Cupón no encontrado'];
        }

        $input = $this->couponInput($id, (int) $current['times_redeemed']);
        if (isset($input['error'])) return ['status' => $input['code'], 'message' => $input['error']];

        $values   = $input['values'];
        $values[] = $id;
        $ok = $this->qUpdateCoupon($values);

        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Cupón actualizado correctamente' : 'No se pudo actualizar el cupón'
        ];
    }

    /*  Lo capturado en el formulario del cupón, ya validado, en el orden de
        qInsertCoupon / qUpdateCoupon. Máx. canjes vacío = ilimitado (NULL);
        al editar no puede quedar por debajo de los canjes que ya lleva. */
    private function couponInput($id, $redeemed = 0) {
        $code  = trim($_POST['code']);
        $type  = $_POST['discount_type'];
        $raw   = trim($_POST['discount_value']);
        $value = round((float) $raw, 2);
        $max   = $this->intOrNull($_POST['max_redemptions']);
        $from  = $this->dateOrNull($_POST['valid_from']);
        $to    = $this->dateOrNull($_POST['valid_to']);

        $fail = function ($message, $code = 400) {
            return ['error' => $message, 'code' => $code];
        };

        if ($code === '') return $fail('El código del cupón es obligatorio');
        if ($id ? $this->qCodeExistsExcept([$code, $id]) : $this->qCodeExists([$code])) {
            return $fail($id ? 'Ya existe otro cupón con ese código' : 'Ya existe un cupón con ese código', 409);
        }
        if (!in_array($type, $this->discountTypes, true)) return $fail('Elige el tipo de descuento');
        if ($raw === '' || !is_numeric($raw) || $value <= 0) return $fail('El valor del descuento debe ser mayor a 0');
        if ($type === 'percent' && $value > 100) return $fail('Un descuento en porcentaje no puede pasar de 100%');
        if ($max !== null && $max < 1) return $fail('Máx. canjes debe ser 1 o más; déjalo vacío para que sea ilimitado');
        if ($max !== null && $max < $redeemed) {
            return $fail('Este cupón ya se canjeó ' . $redeemed . ' ' . ($redeemed === 1 ? 'vez' : 'veces') . ': Máx. canjes no puede ser menor');
        }
        if ($from !== null && $to !== null && $to < $from) return $fail('La fecha "Válido hasta" no puede ser anterior a "Válido desde"');

        $description = trim($_POST['description']);

        return ['values' => [$code, $description !== '' ? $description : null, $type, $value, $max, $from, $to]];
    }

    function toggleCoupon() {
        $id     = (int) $_POST['id'];
        $active = (int) $_POST['active'];
        if (!$this->qCoupon([$id])) {
            return ['status' => 404, 'message' => 'Cupón no encontrado'];
        }

        $ok = $this->qSetCouponActive([$active, $id]);
        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? ($active ? 'Cupón activado' : 'Cupón desactivado') : 'No se pudo actualizar el estado'
        ];
    }

    /* ===== Canjes de cupón (coupon_redemptions) ===== */

    function lsRedemptions() {
        $ls = $this->qRedemptions([]);

        $row = [];
        foreach ($ls as $r) {
            $row[] = [
                'id'          => $r['id'],
                'Cupón'       => $r['coupon_code'] ? htmlspecialchars($r['coupon_code']) : '—',
                'Empresa'     => htmlspecialchars($r['company_name'] ?? '—'),
                'Suscripción' => $r['subscription_id'] ? '#' . $r['subscription_id'] : '-',
                'Canjeado'    => $r['redeemed'] ?: '-'
            ];
        }

        return ['status' => 200, 'row' => $row, 'ls' => $ls];
    }

    /* ===== Empresas: la cartera de clientes vista por el developer =====
       Todo lo de cada empresa: plan vigente, consumo, sucursales, usuarios,
       módulos, pagos e historial (pestaña Empresas). Pagos usa lsPanelPayments. */

    // Listado: una fila por empresa con su plan vigente, su consumo y su cobranza.
    function lsCompanyPanel() {
        $subs   = $this->groupBy($this->qPanelSubscriptions([0, 0]), 'company_id');
        $totals = [];
        foreach ($this->qPanelPaymentTotals() as $t) $totals[$t['company_id']] = $t;

        $rows = [];
        foreach ($this->qPanelCompanies([0, 0]) as $c) {
            $id  = (int) $c['id'];
            $t   = $totals[$id] ?? null;

            $rows[] = array_merge($this->companySummary($c, $this->currentSubscription($subs[$id] ?? [])), [
                'paid_total'    => $t ? (float) $t['paid_total'] : 0,
                'pending_total' => $t ? (float) $t['pending_total'] : 0,
                'last_paid'     => $t ? $t['last_paid'] : null
            ]);
        }

        return ['status' => 200, 'companies' => $rows, 'plans' => $this->qPlansForSelect()];
    }

    // Detalle de una empresa: todo lo que se puede rescatar de ella.
    function getCompanyPanel() {
        $id       = (int) ($_POST['id'] ?? 0);
        $found    = $this->qPanelCompanies([$id, $id]);
        $company  = $id > 0 && $found ? $found[0] : null;
        if (!$company) return ['status' => 404, 'message' => 'Empresa no encontrada'];

        $subs    = $this->qPanelSubscriptions([$id, $id]);
        $current = $this->currentSubscription($subs);

        // Usuarios de la empresa con sus accesos. root entra a todas las sucursales
        // sin ser de la empresa: no cuenta en los usuarios por sucursal.
        $access = $this->groupBy($this->qPanelAccess([$id]), 'user_id');
        $users  = [];
        foreach ($this->qPanelUsers([$id]) as $u) {
            $users[] = [
                'id'            => (int) $u['id'],
                'name'          => trim($u['name'] . ' ' . ($u['last_name'] ?? '')),
                'email'         => $u['email'] ?: '',
                'status'        => $u['status'],
                'is_owner'      => (int) $u['is_owner'] === 1,
                'color'         => $u['color'] ?: '',
                'branch_id'     => (int) $u['branch_id'],
                'last_activity' => $u['last_activity'],
                'access'        => array_map(function ($a) {
                    return [
                        'branch_id'   => (int) $a['branch_id'],
                        'branch_name' => $a['branch_name'],
                        'role_name'   => $a['role_name'] ?: 'Sin rol'
                    ];
                }, $access[$u['id']] ?? [])
            ];
        }

        $branches = array_map(function ($b) use ($users) {
            $id = (int) $b['id'];
            return [
                'id'        => $id,
                'name'      => $b['name'],
                'ubication' => $b['ubication'] ?: '',
                'is_active' => (int) $b['is_active'],
                'created'   => $b['created'],
                // Con acceso (users_braches) y los que pertenecen a ella (users.branch_id).
                'users'     => count(array_filter($users, function ($u) use ($id) {
                    return in_array($id, array_column($u['access'], 'branch_id'), true);
                })),
                'home'      => count(array_filter($users, function ($u) use ($id) { return $u['branch_id'] === $id; }))
            ];
        }, $this->qBranches([$id]));

        // Pagados: los del plan vigente (ver paidModules). En uso: los que sus roles abren.
        $catalog = $this->qModulesCatalog();
        $inPlan  = $this->contracted($current) ? $this->paidModules($current, $this->moduleSources($catalog)) : [];
        $enabled = [];
        foreach ($this->qPanelEnabledModules([$id, $id]) as $m) $enabled[(int) $m['module_id']] = (int) $m['sections'];

        $modules = array_map(function ($m) use ($inPlan, $enabled) {
            return [
                'id'          => (int) $m['id'],
                'name'        => $m['name'],
                'icon'        => $m['icon'] ?: 'layout-grid',
                'description' => $m['description'] ?: '',
                'is_active'   => (int) $m['is_active'],
                'in_plan'     => in_array((int) $m['id'], $inPlan, true),
                'sections'    => $enabled[(int) $m['id']] ?? 0
            ];
        }, $catalog);

        return [
            'status'        => 200,
            'company'       => array_merge($this->companySummary($company, $current), ['database' => $company['database_name'] ?: '']),
            'branches'      => $branches,
            'users'         => $users,
            'modules'       => $modules,
            'payments'      => array_map(function ($p) { return $this->paymentRow($p); }, $this->qPanelPayments([$id, $id])),
            'subscriptions' => array_map(function ($s) { return $this->subscriptionRow($s); }, $subs),
            'redemptions'   => $this->qPanelRedemptions([$id])
        ];
    }

    // Pagos de todas las empresas, para la vista Pagos del panel.
    function lsPanelPayments() {
        return [
            'status'   => 200,
            'payments' => array_map(function ($p) { return $this->paymentRow($p); }, $this->qPanelPayments([0, 0]))
        ];
    }

    /* ===== Módulos: su facturación =====
       Cada módulo que se vende (Developer no): su precio en el plan
       Personalizado, qué ofrece, en qué planes viene, qué empresas lo pagan y
       cuáles lo usan, y lo que deja al mes por suscripciones Personalizado.
       "Qué ofrece" (modules.features) llega con la migración
       2026-10-31_modulos-que-ofrece.sql: sin ella todo funciona menos esa lista
       (hasFeatures avisa al front). */

    function lsBillingModules() {
        $catalog = $this->qModulesBilling();
        $sources = $this->moduleSources($catalog);

        // Los módulos que paga cada empresa con su suscripción vigente.
        $paidBy = [];
        foreach ($this->groupBy($this->qPanelSubscriptions([0, 0]), 'company_id') as $companyId => $list) {
            $current = $this->currentSubscription($list);
            if ($this->contracted($current)) $paidBy[(int) $companyId] = $this->paidModules($current, $sources);
        }

        $used    = $this->groupBy($this->qPanelEnabledModules([0, 0]), 'module_id');
        $revenue = [];
        foreach ($this->qCustomModuleRevenue() as $r) $revenue[(int) $r['module_id']] = $r;
        $names   = [];
        foreach ($this->qPanelCompanies([0, 0]) as $c) $names[(int) $c['id']] = $c['name'];
        $plans   = $this->qPlans([1]);

        $modules = [];
        foreach ($catalog as $m) {
            if ($m['code'] === 'developer') continue;
            $id = (int) $m['id'];

            $paying = [];
            foreach ($paidBy as $companyId => $moduleIds) {
                if (in_array($id, $moduleIds, true)) $paying[] = $names[$companyId] ?? ('#' . $companyId);
            }
            $using = array_map(function ($u) use ($names) {
                return $names[(int) $u['company_id']] ?? ('#' . $u['company_id']);
            }, $used[$id] ?? []);

            // Los planes activos que lo traen; el Personalizado, si tiene precio para
            // elegirlo; los de elegir, si está encendido para que se pueda escoger.
            $inPlans = [];
            foreach ($plans as $p) {
                $ids = $this->idList($p['module_ids']);
                if ($p['modules_mode'] === 'all'
                    || ($p['modules_mode'] === 'included' && in_array($id, $ids, true))
                    || ($p['modules_mode'] === 'custom' && $m['price'] !== null)) {
                    $inPlans[] = $p['name'];
                } elseif ($p['modules_mode'] === 'pick' && (int) $m['is_active'] === 1) {
                    $inPlans[] = $p['name'] . ' (a elegir)';
                }
            }

            $modules[] = [
                'id'          => $id,
                'name'        => $m['name'],
                'icon'        => $m['icon'] ?: 'layout-grid',
                'description' => $m['description'] ?: '',
                'price'       => $m['price'] !== null ? (float) $m['price'] : null,
                'features'    => $this->planFeatures($m['features'] ?? null),
                'is_active'   => (int) $m['is_active'],
                'plans'       => $inPlans,
                'paying'      => $paying,
                'using'       => array_values($using),
                'revenue'     => isset($revenue[$id]) ? (float) $revenue[$id]['total'] : 0,
                'custom_subs' => isset($revenue[$id]) ? (int) $revenue[$id]['subs'] : 0
            ];
        }

        return [
            'status'      => 200,
            'modules'     => $modules,
            'companies'   => count($names),
            'hasFeatures' => $this->qModulesHaveFeatures()
        ];
    }

    // Lo que se cobra del módulo; nombre, ícono y ruta se editan en Accesos › Módulos.
    // Sin precio no se puede elegir en un Personalizado; lo ya contratado conserva el suyo.
    function editModuleBilling() {
        $id     = (int) ($_POST['id'] ?? 0);
        $module = $this->qModule([$id]);
        if (!$module) return ['status' => 404, 'message' => 'Módulo no encontrado'];
        if ($module['code'] === 'developer') {
            return ['status' => 400, 'message' => 'Developer no se vende: es la administración de la plataforma'];
        }

        $price = $this->moneyOrNull($_POST['price'] ?? '');
        if ($price !== null && $price < 0) return ['status' => 400, 'message' => 'El precio no puede ser negativo'];

        $features = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($_POST['features'] ?? '')))));

        return $this->saveInTransaction(function () use ($id, $price, $features) {
            if (!$this->qUpdateModuleBilling([$price, trim($_POST['description'] ?? '') ?: null, $id])) throw new \Exception('update');
            if (isset($_POST['features']) && $this->qModulesHaveFeatures()) {
                $json = $features ? json_encode($features, JSON_UNESCAPED_UNICODE) : null;
                if (!$this->qUpdateModuleFeatures([$json, $id])) throw new \Exception('features');
            }
            return ['status' => 200, 'message' => 'Módulo actualizado correctamente'];
        }, 'No se pudo actualizar el módulo');
    }

    /*  Los módulos que paga una suscripción, según el modo de su plan:
        included  los del plan (plan_module)
        all       todos los que se venden (encendidos y sin Developer)
        custom    los que eligió la empresa (subscription_module)
        pick      los que escogió de todos, igual que el Personalizado */
    private function paidModules($sub, $sources) {
        switch ($sub['modules_mode'] ?? 'included') {
            case 'all':    return $sources['sellable'];
            case 'pick':
            case 'custom': return array_map('intval', array_column($sources['bySubscription'][$sub['id']] ?? [], 'module_id'));
            default:       return array_map('intval', array_column($sources['byPlan'][$sub['plan_id']] ?? [], 'module_id'));
        }
    }

    // Lo que necesita paidModules, leído una sola vez para todas las empresas.
    private function moduleSources($catalog) {
        $sellable = [];
        foreach ($catalog as $m) {
            if ((int) $m['is_active'] === 1 && $m['code'] !== 'developer') $sellable[] = (int) $m['id'];
        }
        return [
            'sellable'       => $sellable,
            'byPlan'         => $this->groupBy($this->qPlanModulesAll(), 'plan_id'),
            'bySubscription' => $this->groupBy($this->qSubscriptionModulesAll(), 'subscription_id')
        ];
    }

    // Lo que cuesta la suscripción: el precio del plan o, en un Personalizado,
    // la suma de los módulos que eligió. null si el plan ya no existe.
    private function subscriptionPrice($sub) {
        if (($sub['modules_mode'] ?? '') === 'custom') return (float) ($sub['modules_price'] ?? 0);
        return $sub['price'] !== null ? (float) $sub['price'] : null;
    }

    // La suscripción que manda: la más nueva activa o en prueba; si no hay, la
    // última que tuvo (vencida o cancelada), para decir cómo terminó.
    private function currentSubscription($list) {
        foreach ($list as $s) {
            if (in_array($s['status'], ['active', 'trial'], true)) return $s;
        }
        return $list ? $list[0] : null;
    }

    // Sigue contratada aunque deba un pago; cancelada o expirada ya no incluye módulos.
    private function contracted($sub) {
        return $sub && in_array($sub['status'], ['active', 'trial', 'past_due'], true);
    }

    private function companySummary($c, $sub) {
        $plan = $sub && $sub['plan_name'] !== null ? [
            'id'           => (int) $sub['plan_id'],
            'name'         => $sub['plan_name'],
            'price'        => (float) $this->subscriptionPrice($sub),
            'mode'         => $sub['modules_mode'],
            'currency'     => $sub['currency'] ?: 'MXN',
            'cycle'        => $sub['billing_cycle'],
            'max_users'    => $sub['max_users'] !== null ? (int) $sub['max_users'] : null,
            'max_branches' => $sub['max_branches'] !== null ? (int) $sub['max_branches'] : null
        ] : null;

        return [
            'id'              => (int) $c['id'],
            'name'            => $c['name'],
            'rfc'             => $c['rfc'] ?: '',
            'ubication'       => $c['ubication'] ?: '',
            'status'          => $c['status'],
            'created'         => $c['created'],
            'branches'        => (int) $c['branches'],
            'branches_active' => (int) $c['branches_active'],
            'users'           => (int) $c['users'],
            'users_active'    => (int) $c['users_active'],
            'owners'          => $c['owners'] ?: '',
            'plan'            => $plan,
            'subscription'    => $sub ? $this->subscriptionRow($sub) : null,
            'monthly'         => $this->monthlyAmount($sub),
            'state'           => $this->companyState($c, $sub)
        ];
    }

    // Lo que paga al mes: anual entre 12; de por vida y en prueba no cuentan.
    private function monthlyAmount($sub) {
        $price = $sub ? $this->subscriptionPrice($sub) : null;
        if (!$sub || $sub['status'] !== 'active' || $price === null) return 0;
        if ($sub['billing_cycle'] === 'yearly') return round($price / 12, 2);
        if ($sub['billing_cycle'] === 'lifetime') return 0;
        return $price;
    }

    /*  El estado que ve el developer: primero el de la empresa (suspendida o
        cancelada manda), luego el de su suscripción y cuánto le falta para vencer.
        days: días para el fin de la vigencia o el siguiente cobro. */
    private function companyState($c, $sub) {
        $state = function ($key, $label, $tone, $days = null) {
            return ['key' => $key, 'label' => $label, 'tone' => $tone, 'days' => $days];
        };

        if ($c['status'] === 'suspended') return $state('suspendida', 'Suspendida', 'bad');
        if ($c['status'] === 'cancelled') return $state('suspendida', 'Cancelada', 'bad');
        if (!$sub) return $state('sin_plan', 'Sin plan', 'neutral');

        $end  = $sub['ends'] ?: $sub['next_billing'];
        $days = $end ? (int) floor((strtotime($end) - strtotime(date('Y-m-d'))) / 86400) : null;

        $closed = ['past_due' => 'Pago vencido', 'expired' => 'Expirada', 'cancelled' => 'Cancelada'];
        if (isset($closed[$sub['status']])) return $state('vencida', $closed[$sub['status']], 'bad', $days);
        if ($days !== null && $days < 0) return $state('vencida', 'Vencida', 'bad', $days);
        if ($sub['status'] === 'trial') return $state('activa', 'En prueba', 'info', $days);
        if ($days !== null && $days <= 15) return $state('por_vencer', 'Por vencer', 'warn', $days);
        if ($c['status'] === 'pending') return $state('activa', 'Pendiente', 'warn', $days);
        return $state('activa', 'Activa', 'ok', $days);
    }

    private function subscriptionRow($s) {
        return [
            'id'           => (int) $s['id'],
            'plan'         => $s['plan_name'] ?: 'Plan eliminado',
            'status'       => $s['status'],
            'starts'       => $s['starts'],
            'ends'         => $s['ends'],
            'next_billing' => $s['next_billing'],
            'created'      => $s['created'],
            'reference'    => $s['external_reference'] ?: '',
            'price'        => $this->subscriptionPrice($s),
            'currency'     => $s['currency'] ?: 'MXN',
            'cycle'        => $s['billing_cycle']
        ];
    }

    private function paymentRow($p) {
        return [
            'id'         => (int) $p['id'],
            'company_id' => (int) $p['company_id'],
            'company'    => $p['company_name'] ?: '',
            'amount'     => (float) $p['amount'],
            'currency'   => $p['currency'] ?: 'MXN',
            'status'     => $p['status'],
            'gateway'    => $p['gateway'] ?: '',
            'reference'  => $p['transaction_id'] ? (string) $p['transaction_id'] : '',
            'date'       => $p['paid'] ?: $p['created'],
            'paid'       => $p['paid'],
            'invoice'    => $p['invoice_url'] ?: '',
            'plan'       => $p['plan_name'] ?: ''
        ];
    }

    private function groupBy($rows, $key) {
        $out = [];
        foreach ($rows as $r) $out[$r[$key]][] = $r;
        return $out;
    }

    /* ===== Sucursales de una empresa (desde su detalle en Empresas) ===== */

    function addBranch() {
        $companyId = (int) ($_POST['company_id'] ?? 0);
        $name      = trim($_POST['name'] ?? '');

        if ($name === '') {
            return ['status' => 400, 'message' => 'El nombre de la sucursal es obligatorio'];
        }
        if (!$this->qCompanyHasSubscription([$companyId])) {
            return ['status' => 404, 'message' => 'Empresa no encontrada'];
        }
        if ($this->qBranchNameExists([$name, $companyId])) {
            return ['status' => 400, 'message' => 'Ya existe una sucursal con ese nombre'];
        }

        $error = $this->branchLimitError($companyId);
        if ($error) return ['status' => 400, 'message' => $error];

        $ok = $this->qInsertBranch([$name, trim($_POST['ubication'] ?? '') ?: null, $companyId]);
        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Sucursal «' . $name . '» creada correctamente' : 'No se pudo crear la sucursal'
        ];
    }

    function editBranch() {
        $id   = (int) ($_POST['id'] ?? 0);
        $name = trim($_POST['name'] ?? '');

        if ($name === '') {
            return ['status' => 400, 'message' => 'El nombre de la sucursal es obligatorio'];
        }
        $branch = $this->qBranch([$id]);
        if (!$branch) {
            return ['status' => 404, 'message' => 'Sucursal no encontrada'];
        }
        if ($this->qBranchNameExistsExcept([$name, (int) $branch['company_id'], $id])) {
            return ['status' => 400, 'message' => 'Ya existe una sucursal con ese nombre'];
        }

        $ok = $this->qUpdateBranch([$name, trim($_POST['ubication'] ?? '') ?: null, $id]);
        return [
            'status'  => $ok ? 200 : 500,
            'message' => $ok ? 'Sucursal actualizada' : 'No se pudo actualizar la sucursal'
        ];
    }

    // Desactivar no borra la gente: las asignaciones quedan guardadas para cuando
    // se reactive. Reactivar respeta el límite del plan, igual que dar de alta.
    function toggleBranch() {
        $id     = (int) ($_POST['id'] ?? 0);
        $active = (int) ($_POST['active'] ?? 0) === 1 ? 1 : 0;

        $branch = $this->qBranch([$id]);
        if (!$branch) {
            return ['status' => 404, 'message' => 'Sucursal no encontrada'];
        }
        if ($active && (int) $branch['is_active'] !== 1) {
            $error = $this->branchLimitError((int) $branch['company_id']);
            if ($error) return ['status' => 400, 'message' => $error];
        }

        $ok = $this->qSetBranchActive([$active, $id]);
        if (!$ok) {
            return ['status' => 500, 'message' => 'No se pudo actualizar el estado'];
        }
        if ($active) {
            return ['status' => 200, 'message' => 'Sucursal «' . $branch['name'] . '» activada'];
        }

        $kept = $this->qCountBranchAssignments([$id]);
        return [
            'status'  => 200,
            'message' => $kept > 0
                ? 'Sucursal desactivada. ' . $kept . ' asignaciones quedan guardadas.'
                : 'Sucursal desactivada'
        ];
    }

    // null si el plan vigente admite otra sucursal activa (o no tiene tope).
    private function branchLimitError($companyId) {
        $plan = $this->qPlanActiveByCompany([$companyId]);
        if ($plan && $plan['max_branches'] !== null
            && $this->qCountActiveBranches([$companyId]) >= (int) $plan['max_branches']) {
            return 'El plan ' . $plan['name'] . ' permite ' . (int) $plan['max_branches'] . ' sucursales activas';
        }
        return null;
    }
}

Permission::dispatch(new ctrl(), 'facturacion');
