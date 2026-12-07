<?php
require_once __DIR__ . '/../../../core/security/_Session.php';
if (empty($_POST['opc'])) exit(0);

require_once __DIR__ . '/core-catalogo.php';

/*  Pestaña Categorías: cada categoria es de una sucursal.
    Ícono (28/11/2026): el que se ve en el POS (Ventas, captura de pedidos y la
    tienda en línea). Sin elegir (NULL), el POS lo adivina por el nombre con
    las mismas reglas de categoryAutoRules (core-catalogo.php).
    Color (06/12/2026): el del distintivo; sin elegir (NULL), gris. */
class ctrl extends core {

    // Íconos para elegir, con su dibujo, y las reglas del automático (la vista previa del modal).
    public function formOptions() {
        $icons = [];

        foreach ($this->categoryIcons() as $name => $icon) {
            $icons[] = ['id' => $name, 'valor' => $icon[0], 'svg' => $this->categoryIconSvg($name, 22)];
        }

        $rules = array_map(fn ($rule) => ['pattern' => $rule[0], 'icon' => $rule[1]], $this->categoryAutoRules());

        return ['status' => 200, 'icons' => $icons, 'autoRules' => $rules, 'autoDefault' => 'package'];
    }

    public function lsCategories() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $branch = $this->branchId();
        $row    = [];

        foreach ($this->qListCategories($branch, $this->activeFilter()) as $item) {
            $id   = (int) $item['id'];
            $subs = (int) $item['subcategories'];

            $row[] = [
                'id'            => $id,
                'Categoría'     => $this->categoryCell($item),
                'Descripción'   => $this->shortDescription($item['description']),
                // Sin subcategorías: la raya gris de las celdas vacías (como Descripción), no un 0.
                'Subcategorías' => $subs > 0 ? $subs : '<span class="cp-celda-sub">—</span>',
                'Productos'     => (int) $item['products'],
                'Estado'        => renderActive($item['active']),
                'a'             => $this->rowActions('categories', $id, $item['active'])
            ];
        }

        return ['status' => 200, 'row' => $row, 'count' => $this->qCountCategories($branch)];
    }

    public function getCategory() {
        $data = $this->qGetCategory($this->postId(), $this->branchId());

        return $data ? ['status' => 200, 'data' => $data] : $this->fail(404, 'La categoría no existe.');
    }

    public function addCategory() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $in = $this->categoryInput();
        if (isset($in['status'])) return $in;

        $dup = $this->qFindCategoryByName($this->branchId(), $in['name']);
        if ($dup) return $this->duplicated($dup, 'una categoría con ese nombre');

        return $this->attempt(function () use ($in) {
            $this->must($this->qCreateCategory([
                'values' => ['name', 'description', 'icon', 'color', 'branch_id', 'active'],
                'data'   => [$in['name'], $in['description'], $in['icon'], $in['color'], $this->branchId(), 1]
            ]), 'addCategory');

            return $this->ok('Categoría creada.');
        }, 'No se pudo guardar la categoría.');
    }

    public function editCategory() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();
        if (!$this->qGetCategory($id, $this->branchId())) return $this->fail(404, 'La categoría no existe.');

        $in = $this->categoryInput();
        if (isset($in['status'])) return $in;

        $dup = $this->qFindCategoryByName($this->branchId(), $in['name'], $id);
        if ($dup) return $this->duplicated($dup, 'una categoría con ese nombre');

        return $this->attempt(function () use ($in, $id) {
            $this->must($this->qUpdateCategory([
                'values' => ['name', 'description', 'icon', 'color', 'updated_at = NOW()'],
                'where'  => ['id'],
                'data'   => [$in['name'], $in['description'], $in['icon'], $in['color'], $id]
            ]), 'editCategory');

            return $this->ok('Categoría actualizada.');
        }, 'No se pudo guardar la categoría.');
    }

    public function statusCategory() {
        $fail = $this->needBranch();
        if ($fail) return $fail;

        $id = $this->postId();
        if (!$this->qGetCategory($id, $this->branchId())) return $this->fail(404, 'La categoría no existe.');

        $active = $this->flag('active');

        return $this->attempt(function () use ($active, $id) {
            $this->must($this->qUpdateCategory([
                'values' => ['active', 'updated_at = NOW()'],
                'where'  => ['id'],
                'data'   => [$active, $id]
            ]), 'statusCategory');

            return $this->ok($active === 1 ? 'Categoría activada.' : 'Categoría desactivada.');
        }, 'No se pudo cambiar el estado de la categoría.');
    }

    // -- Auxiliares --

    // Devuelve ['name','description','icon','color'] o una respuesta de error (trae 'status').
    // icon null = automático; color null = gris.
    private function categoryInput() {
        $name        = $this->nameInput();
        $description = $this->textOrNull('description');
        $icon        = $this->textOrNull('icon');
        $color       = $this->textOrNull('color');

        if ($name === '')                       return $this->fail(400, 'Escribe el nombre de la categoría.');
        if ($this->tooLong($name, 255))         return $this->fail(400, 'El nombre admite hasta 255 caracteres.');
        if ($this->tooLong($description, 1000)) return $this->fail(400, 'La descripción admite hasta 1000 caracteres.');

        if ($icon !== null && !isset($this->categoryIcons()[$icon])) {
            return $this->fail(400, 'El ícono elegido no es válido.');
        }

        if ($color !== null && !preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            return $this->fail(400, 'El color debe ir como #RRGGBB, por ejemplo #16A34A.');
        }

        return [
            'name'        => $name,
            'description' => $description,
            'icon'        => $icon,
            'color'       => $color === null ? null : strtoupper($color)
        ];
    }

    // -- Ícono (lista, automático y dibujo viven en core-catalogo.php: categoryIcons, categoryIconFor, categoryIconSvg) --

    /*  Distintivo con el ícono y el nombre. Con color elegido, ese color;
        sin color, gris (.cp-cat-badge en catalogo.css), aunque el ícono sea elegido. */
    private function categoryCell($item) {
        $chosen = trim((string) $item['icon']) !== '';
        $label  = $chosen ? 'Ícono elegido' : 'Ícono automático, según el nombre';
        $color  = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $item['color']) ? strtoupper($item['color']) : '';
        $style  = $color !== '' ? ' style="--pm-color:' . $color . '"' : '';

        return '<div class="flex items-center gap-3">'
            . '<span class="cp-pm-badge cp-cat-badge"' . $style . ' role="img" aria-label="' . $label . '" title="' . $label . '">'
            . $this->categoryIconSvg($this->categoryIconFor($item))
            . '</span>'
            . '<div class="min-w-0">' . cellTitle($item['name']) . '</div>'
            . '</div>';
    }

    private function shortDescription($text) {
        $text = trim((string) $text);

        if ($text === '') return '<span class="cp-celda-sub">—</span>';

        return h(mb_strlen($text, 'UTF-8') > 90 ? mb_substr($text, 0, 90, 'UTF-8') . '…' : $text);
    }
}

Permission::dispatch(new ctrl(), 'catalogo');
