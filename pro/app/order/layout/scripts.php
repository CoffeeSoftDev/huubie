    <script src="../../assets/plugins/jquery/jquery-3.7.0.min.js"></script>
    <script src="../../assets/plugins/bootstrap-5/js/bootstrap.bundle.min.js"></script>
    <script src="../../assets/plugins/select2/bootstrap/select2.min.js"></script>
    <script src="../../assets/plugins/bootbox.min.js"></script>
    <script src="../../assets/plugins/sweetalert2/sweetalert2.all.min.js"></script>
    <script src="../../assets/plugins/datatables/datatables.min.js"></script>
    <script src="../../assets/plugins/datatables/dataTables.responsive.min.js"></script>
    <script src="../../assets/plugins/datatables/1.13.6/js/dataTables.bootstrap5.min.js"></script>
    <!-- Calendario de periodo: dataPicker() de plugins.js necesita moment y daterangepicker. -->
    <script src="../../assets/plugins/daterangepicker/moment.min.js"></script>
    <script src="../../assets/plugins/daterangepicker/daterangepicker.js"></script>
    <script src="../../assets/plugins/lucide/lucide.min.js"></script>
    <?php if ($script === 'calendario' || $script === 'lista-pedidos'): ?>
    <!-- Calendario (página sola y vista Calendario de Pedidos): FullCalendar 6.1.14, la misma version que alpha, con su idioma español. -->
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.14/index.global.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/@fullcalendar/core@6.1.14/locales/es.global.min.js"></script>
    <?php endif; ?>
    <?php if ($script === 'dashboard'): ?>
    <!-- Dashboard: Chart.js 4.4.0 (alpha usa Chart.js; aquí con versión fija). -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
    <?php endif; ?>

    <!-- CoffeeSoft: el framework, y alert()/send_ajax() de complementos.js -->
    <script src="<?= $asset('assets/js/coffeeSoft.js') ?>"></script>
    <script src="<?= $asset('assets/js/plugins.js') ?>"></script>
    <script src="<?= $asset('assets/js/complementos.js') ?>"></script>
    <!-- Huubie Impresión: ordPrintDoc le manda los tickets y hojas (se configura en Configuración › Impresoras). -->
    <script src="<?= $asset('assets/js/huubie-impresion.js') ?>"></script>

    <!-- Barra y rail: los de pro, los mismos de todas las paginas. Cada uno trae su propio CSS. -->
    <script src="<?= $asset('assets/js/avatar-art.js') ?>"></script>
    <script src="<?= $asset('auth/src/js/navbar.js') ?>"></script>
    <script src="<?= $asset('auth/src/js/sidebar.js') ?>"></script>

    <!-- Componentes compartidos: cuelgan de Templates. Van antes del modulo.
         posCatalog y posTicket/Lines/Totals aprobados el 13/11/2026. -->
    <script src="<?= $asset('assets/components/cs-modal.js') ?>"></script>
    <!-- Modal compacto de alpha (Abrir turno igual al de alpha/pedidos). -->
    <script src="<?= $asset('assets/components/coffee-modal-form.js') ?>"></script>
    <script src="<?= $asset('assets/components/pos-catalog.js') ?>"></script>
    <script src="<?= $asset('assets/components/pos-ticket.js') ?>"></script>
    <?php if ($script === 'ventas'): ?>
    <!-- Promociones automáticas: la misma cuenta que mdl-promociones.php (Vender pinta el ticket con ella). -->
    <script src="<?= $asset('assets/components/promo-engine.js') ?>"></script>
    <?php endif; ?>

    <?php
    /*  Primero el detalle (ayudantes esc/money), luego la captura (usa los
        componentes POS), la franja de caja (la usa el turno), el turno y el
        cobro, y al final la pagina, que los
        instancia. index.php sin secciones llega con $script vacio: nada. */
    $local = function ($name) {
        $file = __DIR__ . '/../src/js/' . $name . '.js';
        return is_file($file) ? 'src/js/' . $name . '.js?v=' . filemtime($file) : '';
    };

    $files = $script !== '' ? ['pedido-detalle', 'components/pos-cake', 'components/pos-time', 'pedido-captura', 'components/caja-strip', 'pedido-turno', 'pedido-cobro', 'pedido-cierre', 'components/ticket-share', $script] : [];

    // WhatsApp: la bandeja, los recordatorios y las metricas del agente van antes de la pagina, que los instancia.
    if ($script === 'whatsapp') array_splice($files, -1, 0, ['whatsapp-bandeja', 'whatsapp-recordatorios', 'whatsapp-metricas']);

    // El calendario (OrderCalendar) lo usan su página sola y la vista Calendario de Pedidos.
    if ($script === 'calendario' || $script === 'lista-pedidos') array_splice($files, -1, 0, ['components/order-calendar']);

    // El tablero (OrderBoard) es la vista Tablero de Pedidos.
    if ($script === 'lista-pedidos') array_splice($files, -1, 0, ['components/order-board']);

    foreach ($files as $name):
        $src = $local($name);
        if ($src === '') continue;
    ?>
    <script src="<?= $src ?>"></script>
    <?php endforeach; ?>
</body>

</html>
