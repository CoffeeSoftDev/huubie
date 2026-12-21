    <script src="../../assets/plugins/jquery/jquery-3.7.0.min.js"></script>
    <script src="../../assets/plugins/bootstrap-5/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/plugins/select2/bootstrap/select2.min.js"></script>
    <!-- Rango de fechas de Promociones › Resultados: dataPicker() de plugins.js necesita moment y daterangepicker. -->
    <script src="../../assets/plugins/daterangepicker/moment.min.js"></script>
    <script src="../../assets/plugins/daterangepicker/daterangepicker.js"></script>
    <script src="../../assets/plugins/bootbox.min.js"></script>
    <script src="../../assets/plugins/sweetalert2/sweetalert2.all.min.js"></script>
    <script src="../../assets/plugins/datatables/datatables.min.js"></script>
    <script src="../../assets/plugins/datatables/dataTables.responsive.min.js"></script>
    <script src="../../assets/plugins/datatables/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <script src="../../assets/plugins/lucide/lucide.min.js"></script>
    <!-- Arrastrar para ordenar los métodos de pago (la misma versión que developer). -->
    <script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>

    <!-- CoffeeSoft: el framework, y alert()/send_ajax() de complementos.js -->
    <script src="<?= $asset('assets/js/coffeeSoft.js') ?>"></script>
    <script src="<?= $asset('assets/js/plugins.js') ?>"></script>
    <script src="<?= $asset('assets/js/complementos.js') ?>"></script>

    <!-- Barra y rail: los de pro, los mismos de todas las paginas. Cada uno trae su propio CSS. -->
    <script src="<?= $asset('assets/js/avatar-art.js') ?>"></script>
    <script src="<?= $asset('auth/src/js/navbar.js') ?>"></script>
    <script src="<?= $asset('auth/src/js/sidebar.js') ?>"></script>

    <!-- Pestañas y modal de CostSys: cuelgan sus metodos de Templates. Van antes del modulo. -->
    <script src="<?= $asset('assets/components/cs-tabs.js') ?>"></script>
    <script src="<?= $asset('assets/components/cs-modal.js') ?>"></script>
    <!-- La misma cuenta de promociones que Vender: el ticket de ejemplo de Promociones la usa. -->
    <script src="<?= $asset('assets/components/promo-engine.js') ?>"></script>

    <?php
    /*  Una clase por pestaña y al final la pagina, que las instancia. Una
        pestaña cuyo archivo aun no existe se salta sin romper la pagina. */
    $local = function ($name) {
        $file = __DIR__ . '/../src/js/' . $name . '.js';
        return is_file($file) ? 'src/js/' . $name . '.js?v=' . filemtime($file) : '';
    };

    /*  La pagina puede traer su propia lista en $tabs (promociones.php no
        trae ninguna: todo va en promociones.js).
        foto-producto: el campo y la vista previa de la foto (los usa también el Catálogo de insumos). */
    $tabs = isset($tabs) ? $tabs : ['foto-producto', 'productos', 'categorias', 'subcategorias', 'grupos-modificadores', 'modificadores', 'paquetes', 'metodos-pago', 'cuentas-bancarias', 'descuentos'];
    $tabs = array_merge($tabs, [$script]);

    foreach ($tabs as $name):
        $src = $local($name);
        if ($src === '') continue;
    ?>
    <script src="<?= $src ?>"></script>
    <?php endforeach; ?>
</body>

</html>
