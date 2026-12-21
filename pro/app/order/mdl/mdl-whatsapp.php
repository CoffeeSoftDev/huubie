<?php
require_once __DIR__ . '/../../../core/helpers/_WhatsApp.php';

/*  Avisos de WhatsApp: pedido nuevo, cierre de turno y cierre del dia.

    Va aparte de mdl-order.php, que no se toca. Lo usan con `use WhatsAppNotices;`
    ctrl-whatsapp (la pagina) y los ctrl que disparan un aviso:
      ctrl-cobro    payOrder           el primer cobro de una cotizacion = pedido nuevo.
      ctrl-cobro    deletePayment      «Pago quitado»: el pago de otra sucursal, si se marca avisar (notifyPayRemoved).
      ctrl-pedidos  addOrder           el pedido que se guarda Pendiente sin anticipo.
      ctrl-pedidos  resendOrderNotice  «Enviar por WhatsApp» del detalle (lo manda otra vez).
      ctrl-pedidos  editOrderDelivery / editPaidOrder, y ctrl-calendario editOrderDelivery:
                    «Pedido editado» con lo que cambió de la entrega (notifyOrderEdit).
      ctrl-turno    closeTurn          el corte Z.
      ctrl-turno    fixCount           la corrección de la declaración de caja.
      ctrl-cierre   closeDay           el cierre del dia.

    Reglas que no se ven en el codigo de un vistazo:
      - El envio es el de alpha (core/helpers/_WhatsApp.php); el proveedor y su
        token viven en el .env. Sin proveedor sale «simulado»: no va a la red.
      - Un aviso nunca tumba lo que lo disparo: notify* atrapa todo, y se llama
        DESPUES de la transaccion y de rememberToken.
      - Sin fila en wa_notice = la plantilla de fabrica (waDefaults) y encendido.
      - Destinatarios: los de la empresa con branch_id NULL (todas) o de la
        sucursal, activos y con el aviso marcado. can_ask (F6) no es un aviso:
        deja a ese numero preguntarle al agente del dueño (mdl-whatsapp-dueno.php).
      - El aviso de un pedido sale una sola vez por referencia («Pedido P123»),
        salvo el reenvío a mano del detalle. Los cierres salen cada vez: un turno
        reabierto y vuelto a cerrar avisa otra vez con las cifras nuevas.
      - El del pedido lleva sus fotos, como alpha (waOrderPhotos): la primera
        arriba del mensaje y las demás detrás, cada una «Pedido P123 · foto 2 de 3»
        en el historial.
      - Todo es protected: Permission::dispatch ejecuta cualquier metodo publico
        del ctrl que llegue en `opc`, y los de un trait cuentan como suyos. */
trait WhatsAppNotices {

    // -- Tipos y plantillas --

    // Lo que la pagina pinta de cada aviso: nombre, cuando sale y sus variables.
    protected function waTypes() {
        return [
            'order' => [
                'name' => 'Pedido nuevo',
                'when' => 'Sale cuando se termina el pedido: con el primer cobro (el anticipo que vuelve pedido a la cotización) o al guardarlo Pendiente sin anticipo. Una sola vez por pedido; desde el detalle se puede enviar otra vez.',
                'note' => 'Lleva las fotos del pedido: la primera va arriba del mensaje (la del pastel personalizado o, si no hay, la del catálogo del producto) y las demás llegan detrás.',
                'vars' => [
                    'folio' => 'Folio (P123)', 'sucursal' => 'Sucursal', 'capturo' => 'Quién lo capturó',
                    'fecha_larga' => 'Día de entrega', 'hora' => 'Hora de entrega', 'entrega' => 'Recoge o a domicilio',
                    'cliente' => 'Cliente', 'telefono' => 'Teléfono', 'productos' => 'Productos', 'descripcion' => 'Nota del pedido',
                    'total' => 'Total', 'descuento' => 'Descuento', 'anticipo' => 'Pagado', 'forma_pago' => 'Forma de pago',
                    'restante' => 'Lo que resta', 'estatus' => 'Estado'
                ]
            ],
            // El 4.º aviso de alpha (wa_plantillas 'edicion'). Le llega a quien recibe «Pedido nuevo» (notify_order).
            'edit' => [
                'name' => 'Pedido editado',
                'when' => 'Sale al guardar los cambios de un pedido que ya se avisó con «Pedido nuevo». Dice qué cambió y cómo quedó; si no cambió nada, no sale. Le llega a quien recibe «Pedido nuevo».',
                'note' => 'La primera foto del pedido va arriba del mensaje.',
                'vars' => [
                    'folio' => 'Folio (P123)', 'sucursal' => 'Sucursal', 'edito' => 'Quién lo editó', 'cambios' => 'Qué cambió (uno por renglón)',
                    'fecha_larga' => 'Día de entrega', 'hora' => 'Hora de entrega', 'entrega' => 'Recoge o a domicilio',
                    'cliente' => 'Cliente', 'telefono' => 'Teléfono', 'productos' => 'Productos', 'descripcion' => 'Nota del pedido',
                    'total' => 'Total', 'descuento' => 'Descuento', 'anticipo' => 'Pagado', 'forma_pago' => 'Forma de pago',
                    'restante' => 'Lo que resta', 'estatus' => 'Estado'
                ]
            ],
            // 17/12/2026: el pago que cobró una sucursal y quitó otra. Le llega a quien recibe «Cierre de turno» de la que cobró.
            // Clave corta: wa_log.type y wa_notice.type son varchar(10).
            'pay_del' => [
                'name' => 'Pago quitado',
                'when' => 'Sale cuando una sucursal quita un pago que cobró otra y marca «Avisar por WhatsApp». Le llega a quien recibe «Cierre de turno» de la sucursal que lo cobró.',
                'vars' => [
                    'folio' => 'Folio (P123)', 'sucursal' => 'Sucursal que cobró', 'turno' => 'Turno del cobro', 'cobro' => 'Quién lo cobró',
                    'fecha_pago' => 'Cuándo se cobró', 'forma_pago' => 'Forma de pago', 'importe' => 'Importe',
                    'quito' => 'Quién lo quitó', 'desde' => 'Sucursal desde donde se quitó', 'motivo' => 'Motivo',
                    'cliente' => 'Cliente', 'restante' => 'Lo que resta del pedido'
                ]
            ],
            'turn' => [
                'name' => 'Cierre de turno',
                'when' => 'Sale al cerrar un turno (corte Z).',
                // Las de alpha (ctrl-pedidos › notifyShiftClosed) con sus mismos nombres, y las que pro sabe de más.
                'vars' => [
                    'folio' => 'Folio del turno', 'sucursal' => 'Sucursal', 'fecha' => 'Día', 'cajero' => 'Quién abrió',
                    'cerro' => 'Quién cerró', 'apertura' => 'Hora de apertura', 'cierre' => 'Hora de cierre',
                    'fondo_inicial' => 'Inicio de caja', 'ventas' => 'Venta del turno', 'cobrado_turno' => 'Cobrado de pedidos del turno',
                    'abonos_n' => 'Abonos a pedidos anteriores (cuántos)', 'abonos_ant' => 'Abonos a pedidos anteriores',
                    'total_caja' => 'Total caja (todo lo cobrado)', 'metodos' => 'Métodos de pago (uno por renglón)',
                    'efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia',
                    'esperado' => 'Esperado en caja', 'contado' => 'Contado', 'diferencia' => 'Cuadra, sobra o falta',
                    'pedidos' => 'Pedidos del turno', 'mostrador' => 'Ventas de mostrador',
                    'pagados' => 'Pagados', 'pendientes' => 'Pendientes', 'cotizaciones' => 'Cotizaciones', 'cancelados' => 'Cancelados'
                ]
            ],
            'day' => [
                'name' => 'Cierre del día',
                'when' => 'Sale al cerrar el día de la sucursal.',
                // Las de alpha (ctrl-cierre › notifyDailyClosed): el «Resumen del día» del Corte Z. Después, las que pro sabe de más.
                'vars' => [
                    'sucursal' => 'Sucursal', 'fecha' => 'Día', 'cajero' => 'Quién cerró',
                    'venta_bruta' => 'Venta bruta', 'pendiente' => 'Pendiente por cobrar', 'pedidos_dia' => 'Cobrado de pedidos y ventas del día',
                    'abonos_ant' => 'Abonos a pedidos anteriores', 'en_caja' => 'En caja (todo lo cobrado)',
                    'metodos' => 'Métodos de pago (uno por renglón)', 'fondo_inicial' => 'Fondo inicial',
                    'pagadas' => 'Pagadas', 'pendientes' => 'Pendientes', 'cotizaciones' => 'Cotizaciones', 'canceladas' => 'Canceladas',
                    'cuentas' => 'Cuentas (pagadas, pendientes y cotizaciones)', 'con_descuento' => 'Cuentas con descuento',
                    'ticket_promedio' => 'Ticket promedio', 'turnos' => 'Turnos',
                    'vendido' => 'Vendido', 'descuento' => 'Descuentos', 'propina' => 'Propinas', 'abonos' => 'Abonos de otros días',
                    'cobrado' => 'Cobrado', 'efectivo' => 'Efectivo', 'pedidos' => 'Pedidos', 'ventas' => 'Ventas de mostrador',
                    'nota' => 'Nota del cierre'
                ]
            ]
        ];
    }

    /*  Las de alpha (wa_plantillas) con lo que pro sabe de mas: folio del turno,
        esperado contra contado, propinas y la nota del cierre. Un renglon con
        todas sus variables vacias no sale (WhatsApp::fill). */
    protected function waDefaults() {
        return [
            // La de alpha (admin/ctrl-wa-config › defaultTemplates 'personalizado'): el descuento arriba del total, con «-».
            'order' => "🎂 *PEDIDO {folio}*\n📍 {sucursal}\n🖊️ Capturó: {capturo}\n\n📅 *{fecha_larga}*\n⏰ *{hora}*\n{entrega}\n👤 {cliente}\n📱 {telefono}\n\n{productos}\n\n📝 *Descripción:* {descripcion}\n\n🏷️ Descuento: -{descuento}\n💰 Total: {total}\n💵 Anticipo: {anticipo} ({forma_pago})\n🧾 *Resta: {restante}*\n{estatus}",

            // La de alpha (admin/ctrl-wa-config › defaultTemplates 'edicion').
            'edit' => "✏️ *CAMBIO EN PEDIDO {folio}*\n📍 {sucursal}\n🖊️ Editó: {edito}\n\n*Qué cambió:*\n{cambios}\n\n*Así queda:*\n📅 *{fecha_larga}*\n⏰ *{hora}*\n{entrega}\n👤 {cliente}\n📱 {telefono}\n\n{productos}\n\n📝 *Descripción:* {descripcion}\n\n🏷️ Descuento: -{descuento}\n🧾 *Resta: {restante}*\n{estatus}",

            'pay_del' => "⚠️ *PAGO QUITADO · PEDIDO {folio}*\n📍 Lo cobró {sucursal} · turno {turno}\n👤 Cobró: {cobro} ({fecha_pago})\n\n💵 {forma_pago}: *{importe}*\n👤 Cliente: {cliente}\n\n🗑️ Lo quitó: {quito} desde {desde}\n📝 Motivo: {motivo}\n🧾 Resta del pedido: {restante}",

            // La de alpha (admin/ctrl-wa-config › defaultTemplates 'turno'), renglón por renglón. {metodos}
            // pinta «💵 Efectivo: $X» como sus tres renglones fijos, más las formas que alpha no tenía (Mercado Pago).
            'turn' => "*CIERRE DE TURNO*\n📍 {sucursal} · 📅 {fecha}\n👤 {cajero} · 🕒 {apertura} – {cierre}\n💼 Inicio de caja: \${fondo_inicial}\n\n*TOTALES*\n💰 Venta del turno: \${ventas}\n🛍️ Cobrado de pedidos: \${cobrado_turno}\n↩️ Abonos ant. ({abonos_n}): \${abonos_ant}\n✅ *Total caja: \${total_caja}*\n\n*MÉTODOS DE PAGO*\n{metodos}\n\n*PEDIDOS DEL TURNO*\n🧾 Pedidos: {pedidos}\n✔️ Pagados: {pagados}\n🕒 Pendientes: {pendientes}\n📝 Cotizaciones: {cotizaciones}\n❌ Cancelados: {cancelados}",

            // La de alpha (admin/ctrl-wa-config › defaultTemplates 'cierre'), renglón por renglón. {metodos}
            // pinta «💵 Efectivo (21): $X» como sus tres renglones fijos, más las formas que alpha no tenía.
            'day' => "*CIERRE DEL DÍA*\n📍 {sucursal} · 📅 {fecha}\n👤 Cerró: {cajero}\n\n*TOTALES*\n💰 Venta bruta: \${venta_bruta}\n⏳ Pendiente: \${pendiente}\n🛍️ Pedidos del día: \${pedidos_dia}\n↩️ Abonos ant.: \${abonos_ant}\n✅ *En caja: \${en_caja}*\n\n*MÉTODOS DE PAGO*\n{metodos}\n\n*CUENTAS*\n✔️ Pagadas: {pagadas}\n🕒 Pendientes: {pendientes}\n📝 Cotizaciones: {cotizaciones}\n❌ Canceladas: {canceladas}\n🎟️ Ticket promedio: \${ticket_promedio}\n\n🔄 *Turnos:* {turnos}"
        ];
    }

    // Datos de ejemplo para la vista previa de la pagina.
    protected function waSample($type) {
        $branch = $this->scope()['branch'];
        $today  = date('Y-m-d');

        if ($type === 'order' || $type === 'edit') {
            $order = [
                'folio' => 'P1024', 'sucursal' => $branch, 'capturo' => 'Ana López',
                'fecha_larga' => $this->waLongDate(date('Y-m-d', strtotime('+2 days'))), 'hora' => '4:00 PM',
                'entrega' => '🏠 Recoge en sucursal', 'cliente' => 'María Pérez', 'telefono' => '9621234567',
                'productos' => "🍰 *1 Pastel personalizado «Cumple Sofi»*\n- Porciones: 20\n- Pan: vainilla\n- Relleno: fresa\n> ✍️ *Feliz cumpleaños Sofi*\n\n🍰 *12 Cupcake de chocolate*",
                'descripcion' => 'Decoración en tonos rosa.', 'total' => '$1,350.00', 'descuento' => '',
                'anticipo' => '$500.00', 'forma_pago' => 'Efectivo', 'restante' => '$850.00', 'estatus' => '🟡 PENDIENTE'
            ];

            if ($type === 'order') return $order;

            return $order + [
                'edito'   => 'Luis Gómez',
                'cambios' => $this->waChanges([
                    'Hora: 3:00 PM » 4:00 PM',
                    'Agregó Cupcake de chocolate ×12',
                    'Total: $1,080.00 » $1,350.00'
                ])
            ];
        }

        if ($type === 'pay_del') {
            return [
                'folio' => 'P1971', 'sucursal' => 'Reginas Cuarta', 'turno' => '1092', 'cobro' => 'Ana López',
                'fecha_pago' => dmy($today) . ' 9:35 AM', 'forma_pago' => 'Efectivo', 'importe' => '$450.00',
                'quito' => 'Luis Gómez', 'desde' => $branch, 'motivo' => 'Se registró dos veces.',
                'cliente' => 'María Pérez', 'restante' => '$450.00'
            ];
        }

        if ($type === 'turn') {
            return [
                'folio' => '993', 'sucursal' => $branch, 'fecha' => dmy($today), 'cajero' => 'Ana López', 'cerro' => 'Ana López',
                'apertura' => '08:02 AM', 'cierre' => '04:15 PM', 'fondo_inicial' => '500.00', 'ventas' => '8,420.00',
                'cobrado_turno' => '5,980.00', 'abonos_n' => '2', 'abonos_ant' => '1,200.00', 'total_caja' => '7,180.00',
                'metodos' => "💵 Efectivo: \$4,250.00\n💳 Tarjeta: \$2,130.00\n🏦 Transferencia: \$800.00",
                'efectivo' => '4,250.00', 'tarjeta' => '2,130.00', 'transferencia' => '800.00',
                'esperado' => '4,750.00', 'contado' => '4,750.00', 'diferencia' => 'La caja cuadra.',
                'pedidos' => '25', 'mostrador' => '14', 'pagados' => '18', 'pendientes' => '5', 'cotizaciones' => '2', 'cancelados' => '-'
            ];
        }

        return [
            'venta_bruta' => '15,980.00', 'pendiente' => '2,620.00', 'pedidos_dia' => '13,360.00', 'abonos_ant' => '1,200.00',
            'en_caja' => '14,560.00', 'fondo_inicial' => '1,000.00', 'cuentas' => '46', 'con_descuento' => '4',
            'sucursal' => $branch, 'fecha' => dmy($today), 'cajero' => 'Ana López', 'vendido' => '15,980.00',
            'descuento' => '320.00', 'propina' => '', 'abonos' => '1,200.00', 'cobrado' => '14,560.00', 'efectivo' => '8,110.00',
            'metodos' => "💵 Efectivo (21): $8,110.00\n💳 Tarjeta (9): $4,650.00\n🏦 Transferencia (4): $1,800.00",
            'pedidos' => '16', 'ventas' => '27', 'pagadas' => '35', 'pendientes' => '8', 'cotizaciones' => '3', 'canceladas' => '1',
            'ticket_promedio' => '371.63', 'turnos' => '2 (993, 994)', 'nota' => ''
        ];
    }

    // La plantilla vigente: la guardada o la de fabrica. active 0 = pausado.
    protected function waNotice($companyId, $type) {
        $row      = $this->qWaNotice($companyId, $type);
        $defaults = $this->waDefaults();

        return [
            'type'       => $type,
            'body'       => $row ? (string) $row['body'] : $defaults[$type],
            'active'     => $row ? (int) $row['active'] : 1,
            'custom'     => $row ? (string) $row['body'] !== $defaults[$type] : false,
            'updated_at' => $row ? $row['updated_at'] : null
        ];
    }

    // -- Envio --

    /*  Llena la plantilla y la manda a cada destinatario; cada intento queda en
        wa_log. Nunca lanza: devuelve cuantos salieron y, si no salio nada, por que
        (skipped: repeated | paused | nobody | error).
        $photos (el aviso() de alpha): [file, name, caption, reference] por foto.
        La primera va arriba del mensaje y el texto es su pie; si falla, el aviso
        sale como texto solo. Las demas llegan detras, una por mensaje, cada una
        con su renglon en el historial. El conteo es el del aviso, no el de fotos. */
    // $branch: la sucursal de los destinatarios (por omisión, la de la sesión). «Pago quitado» va a la que cobró.
    protected function waSend($type, array $vars, $reference, $once = false, array $photos = [], $branch = null) {
        $result = ['sent' => 0, 'failed' => 0, 'simulated' => 0, 'skipped' => ''];

        try {
            $companyId = $this->companyId();
            $branchId  = $branch !== null ? (int) $branch : $this->branchId();

            if ($companyId === 0) return array_merge($result, ['skipped' => 'nobody']);

            if ($once && $this->qWaSentRef($companyId, $type, $reference) > 0) return array_merge($result, ['skipped' => 'repeated']);

            $notice = $this->waNotice($companyId, $type);
            if ($notice['active'] !== 1) return array_merge($result, ['skipped' => 'paused']);

            $recipients = $this->qWaRecipients($companyId, $branchId, $type);
            if (!$recipients) return array_merge($result, ['skipped' => 'nobody']);

            $text   = WhatsApp::fill($notice['body'], $vars);
            $wa     = new WhatsApp();
            $photos = $photos ? $wa->photos($photos) : [];

            $log = function ($recipient, $ref, $sent, $body) use ($branchId, $type) {
                $this->waLog([
                    'branch_id'    => $branchId ?: null,
                    'type'         => $type,
                    'reference'    => $ref,
                    'recipient_id' => (int) $recipient['id'],
                    'phone'        => (string) $recipient['phone'],
                    'provider'     => $sent['provider'],
                    'status'       => $sent['status'],
                    'error'        => $sent['detail'] !== '' ? $sent['detail'] : null,
                    'body'         => $body
                ]);
            };

            foreach ($recipients as $recipient) {
                $sent = null;
                $rest = '';

                if ($photos) {
                    [$caption, $rest] = WhatsApp::caption($text);

                    $sent = $wa->send($recipient['phone'], $caption, $photos[0]);

                    if (!$sent['ok']) {
                        $log($recipient, $photos[0]['reference'], $sent, $photos[0]['caption']);
                        $sent = null;
                        $rest = '';
                    }
                }

                if (!$sent) $sent = $wa->send($recipient['phone'], $text);

                $result[$sent['status']] = ($result[$sent['status']] ?? 0) + 1;

                $log($recipient, $reference, $sent, $text);

                // Si el aviso no salio, las fotos llegarian sueltas y sin contexto.
                if (!$sent['ok']) continue;

                // Lo que no cupo en el pie de la foto.
                if ($rest !== '') {
                    $more = $wa->send($recipient['phone'], $rest);
                    if (!$more['ok']) $log($recipient, $reference . ' · continuación', $more, $rest);
                }

                foreach (array_slice($photos, 1) as $photo) {
                    $log($recipient, $photo['reference'], $wa->send($recipient['phone'], $photo['caption'], $photo), $photo['caption']);
                }
            }
        } catch (Throwable $e) {
            $this->writeToLog('[ WHATSAPP ] :: ' . $type . ' ' . $reference . ' :: ' . $e->getMessage());

            return array_merge($result, ['skipped' => 'error']);
        }

        return $result;
    }

    // Un renglon del historial. Si la base falla, el envio ya salio: solo se anota.
    protected function waLog(array $row) {
        $saved = $this->qInsertInto('wa_log', [
            'values' => ['company_id', 'branch_id', 'type', 'reference', 'recipient_id', 'phone', 'provider', 'status', 'error', 'body', 'user_id', 'created_at'],
            'data'   => [
                $this->companyId(), $row['branch_id'], $row['type'], mb_substr($row['reference'], 0, 80, 'UTF-8'),
                $row['recipient_id'], mb_substr($row['phone'], 0, 60, 'UTF-8'), $row['provider'], $row['status'],
                $row['error'] !== null ? mb_substr($row['error'], 0, 255, 'UTF-8') : null, $row['body'],
                $this->userId() ?: null, date('Y-m-d H:i:s')
            ]
        ]);

        if ($saved !== true) $this->writeToLog('[ WHATSAPP wa_log ] :: ' . (is_string($saved) ? $saved : 'sin respuesta de la base'));
    }

    // -- Disparadores --

    // Pedido terminado (primer cobro o Pendiente sin anticipo). Sale una vez por pedido;
    // $resend = el «Enviar por WhatsApp» del detalle: sale otra vez con los datos de hoy.
    protected function notifyOrder($saleId, $resend = false) {
        try {
            $data = $this->waOrderData($saleId);
            if (!$data) return null;

            $photos = $this->waOrderPhotos($data['lines'], $data['vars']['folio']);

            return $this->waSend('order', $data['vars'], 'Pedido P' . (int) $saleId, !$resend, $photos);
        } catch (Throwable $e) {
            $this->writeToLog('[ WHATSAPP notifyOrder ] :: ' . $e->getMessage());
            return null;
        }
    }

    /*  Pedido editado (alpha › 'edicion'): al guardar los cambios de un pedido
        que ya avisó «Pedido nuevo» (wa_log sent o simulated con «Pedido P123»).
        {cambios} = lo mismo que la bitácora de editOrder; el resto, cómo quedó.
        La primera foto del pedido va arriba del mensaje. Sin aviso previo (una
        cotización) o sin cambios, no sale. Nunca lanza. */
    protected function notifyOrderEdit($saleId, array $changes) {
        try {
            if (!$changes) return null;
            if ($this->qWaSentRef($this->companyId(), 'order', 'Pedido P' . (int) $saleId) < 1) return null;

            $data = $this->waOrderData($saleId);
            if (!$data) return null;

            $vars = $data['vars'] + [
                'edito'   => $this->waOneLine($this->qWaUserName($this->userId())),
                'cambios' => $this->waChanges($changes)
            ];

            $photos = array_slice($this->waOrderPhotos($data['lines'], $vars['folio']), 0, 1);

            return $this->waSend('edit', $vars, 'Pedido P' . (int) $saleId . ' · editado', false, $photos);
        } catch (Throwable $e) {
            $this->writeToLog('[ WHATSAPP notifyOrderEdit ] :: ' . $e->getMessage());
            return null;
        }
    }

    /*  Pago quitado (17/12/2026): una sucursal quitó un pago que cobró otra y
        marcó «Avisar por WhatsApp». Va a los destinatarios de «Cierre de turno»
        de la sucursal que lo cobró. $p = el pago (qGetPayment) + reason y left.
        Nunca lanza: el pago ya se quitó. */
    protected function notifyPayRemoved($saleId, array $p) {
        try {
            $order = $this->qGetOrder((int) $saleId, $this->branchId());
            $home  = $this->homeBranchId();
            $paid  = (string) $p['paid_at'];

            $vars = [
                'folio'      => 'P' . ($order && $order['folio'] !== null && $order['folio'] !== '' ? $order['folio'] : (int) $saleId),
                'sucursal'   => $this->waOneLine((string) $p['branch']),
                'turno'      => (string) $p['turn_folio'],
                'cobro'      => $this->waOneLine((string) $p['received_by']),
                'fecha_pago' => $paid !== '' ? dmy(substr($paid, 0, 10)) . ' ' . date('g:i A', strtotime($paid)) : '',
                'forma_pago' => (string) $p['method'],
                'importe'    => money($p['amount']),
                'quito'      => $this->waOneLine($this->qWaUserName($this->userId())),
                'desde'      => $this->waOneLine((string) ($this->qBranch($home)['name'] ?? '')),
                'motivo'     => $this->waOneLine((string) $p['reason']),
                'cliente'    => $order ? $this->waOneLine((string) $order['customer']) : '',
                'restante'   => money($p['left'])
            ];

            return $this->waSend('pay_del', $vars, 'Pedido P' . (int) $saleId . ' · pago quitado ' . (int) $p['id'], false, [], (int) $p['branch_id']);
        } catch (Throwable $e) {
            $this->writeToLog('[ WHATSAPP notifyPayRemoved ] :: ' . $e->getMessage());
            return null;
        }
    }

    /*  Lo que dice la bitácora de editOrder, como el {cambios} de alpha: «Campo:
        antes » ahora» = «- Campo: ~antes~ → *ahora*»; lo agregado ➕ y lo quitado ➖. */
    protected function waChanges(array $changes) {
        $rows = [];

        foreach ($changes as $change) {
            $text = $this->waOneLine($change);

            if ($text === '') continue;

            if (preg_match('/^Agreg[oó] /u', $text)) {
                $rows[] = '➕ ' . $text;
            } elseif (preg_match('/^Quit[oó] /u', $text)) {
                $rows[] = '➖ ' . $text;
            } elseif (preg_match('/^(.+?): (.+) » (.+)$/u', $text, $m)) {
                // El renglón de un producto dice el campo antes del valor: «Pastel: cantidad 1 » 2».
                if (preg_match('/^(cantidad|precio) (.+)$/u', $m[2], $f)) {
                    $rows[] = "- {$m[1]} · {$f[1]}: ~{$f[2]}~ → *{$m[3]}*";
                } elseif ($m[2] === 'nombre') {
                    $rows[] = "- {$m[1]}: ahora *{$m[3]}*";
                } else {
                    $rows[] = "- {$m[1]}: ~{$m[2]}~ → *{$m[3]}*";
                }
            } else {
                $rows[] = '- ' . $text;
            }
        }

        return implode("\n", $rows);
    }

    // Las variables del aviso del pedido (Pedido nuevo y Pedido editado) y sus renglones. null = no existe.
    private function waOrderData($saleId) {
        $order = $this->qGetOrder($saleId, $this->branchId());
        if (!$order) return null;

        $lines  = $this->qOrderLines($saleId);
        $custom = [];

        foreach ($lines as $line) {
            if ((int) $line['is_custom'] === 1 && (int) $line['product_id'] > 0) $custom[] = (int) $line['product_id'];
        }

        $modifiers = $this->groupBy($this->qProductModifiers(array_values(array_unique($custom))), 'product_id');
        $payments  = $this->qPayments($saleId);

        $total    = round((float) $order['total'], 2);
        $paid     = round((float) $order['paid'], 2);
        $discount = round((float) $order['discount_amount'], 2);
        $place    = $this->waOneLine($order['location']);
        $delivery = (int) $order['delivery_method'] === 1
            ? '🛵 A domicilio' . ($place !== '' ? ': ' . $place : '')
            : '🏠 Recoge en sucursal';

        $vars = [
            'folio'       => 'P' . (int) $order['id'],
            'sucursal'    => $this->scope()['branch'],
            'capturo'     => $this->waOneLine($order['created_by']),
            'fecha_larga' => $this->waLongDate($order['delivery_date']),
            'hora'        => $order['delivery_time'] ? hour12($order['delivery_time']) : '',
            'entrega'     => $delivery,
            'cliente'     => $this->waOneLine($order['customer']),
            'telefono'    => $this->waOneLine($order['phone']),
            'productos'   => $this->waProducts($lines, $modifiers),
            'descripcion' => $this->waOneLine($order['note']),
            'total'       => money($total),
            'descuento'   => $discount > 0 ? money($discount) : '',
            'anticipo'    => $paid > 0 ? money($paid) : '',
            'forma_pago'  => $this->waPaidWith($payments),
            'restante'    => money(max(0, $total - $paid)),
            'estatus'     => $this->waStatusText((int) $order['sale_status_id'])
        ];

        return ['vars' => $vars, 'lines' => $lines];
    }

    /*  Las fotos del aviso del pedido, como alpha (orderNoticePhotos +
        orderNoticeImages): primero las subidas al pedido (la primera va arriba
        del mensaje) y despues la del catalogo de cada producto que no trae foto
        propia; el personalizado no tiene foto de catalogo. Una de catalogo
        repetida sale una vez. La que ya no esta en este servidor no se manda
        (las de alpha_files viven en otro): solo queda en whatsapp.log. */
    private function waOrderPhotos(array $lines, $folio) {
        $images  = $this->groupBy($this->qLineImages(array_map(function ($line) { return (int) $line['id']; }, $lines)), 'detail_sale_id');
        $root    = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');
        $found   = [];
        $catalog = [];
        $missing = [];

        $add = function ($path, $cake, &$list) use ($root, &$missing) {
            $path = trim((string) $path);

            if ($path === '' || preg_match('#^https?://#i', $path)) return;

            $file = $root . '/' . ltrim($path, '/');

            if (!is_file($file)) {
                $missing[] = $path;
                return;
            }

            $list[] = ['path' => $path, 'file' => $file, 'name' => basename($path), 'cake' => $cake];
        };

        foreach ($lines as $line) {
            $cake = $this->waOneLine($line['name'] !== '' ? $line['name'] : $line['product_name']);
            $own  = $images[(int) $line['id']] ?? [];

            foreach ($own as $image) $add($image['path'], $cake, $found);

            if ((int) $line['is_custom'] === 1 || $own) continue;
            if (in_array(trim((string) $line['image']), array_column($catalog, 'path'), true)) continue;

            $add($line['image'], $cake, $catalog);
        }

        if ($missing) (new WhatsApp())->writeToLog('[ WHATSAPP fotos ' . $folio . ' ] :: no están en el servidor: ' . implode(', ', array_unique($missing)));

        $photos = array_merge($found, $catalog);
        $total  = count($photos);

        // El pie dice qué foto es y de qué pedido; el pastel, solo si hay fotos de más de uno.
        $several = count(array_unique(array_column($photos, 'cake'))) > 1;

        foreach ($photos as $index => $photo) {
            $count = ($index + 1) . " de {$total}";

            $photos[$index]['caption']   = "📷 Foto {$count} · Pedido {$folio}" . ($several && $photo['cake'] !== '' ? " · «{$photo['cake']}»" : '');
            $photos[$index]['reference'] = "Pedido {$folio} · foto {$count}";
        }

        return $photos;
    }

    /*  Corte Z, con las cifras del aviso de alpha (ctrl-pedidos › notifyShiftClosed):
        venta del turno, lo cobrado de sus pedidos, los abonos a pedidos de otros
        turnos y el total en caja; pedidos = todo lo creado en el turno menos lo
        cancelado (cotizaciones, pendientes y pagados). Ceros como «-», igual que
        alpha. Se lee el turno ya cerrado: cifras congeladas y quien cerro. */
    protected function notifyTurn($turnId) {
        try {
            $turn = $this->qGetTurn($turnId, $this->branchId());
            if (!$turn) return null;

            $methods   = $this->qTurnMethods($turnId);
            $counts    = $this->waStatusCounts($this->qTurnStatuses($turnId));
            $own       = $this->qShiftSales($turnId);
            $prev      = $this->qShiftPrevSales($turnId, $turn['closed_at'] ?: date('Y-m-d H:i:s'));
            $collected = 0;

            foreach ($methods as $method) $collected += (float) $method['amount'];

            $difference = round((float) $turn['counted_cash'] - (float) $turn['expected_cash'], 2);
            $folio      = (string) $turn['folio'] !== '' ? (string) $turn['folio'] : (string) $turnId;
            $byKind     = $this->waMethodKinds($methods);

            $vars = [
                'folio'         => $folio,
                'sucursal'      => $this->scope()['branch'],
                'fecha'         => dmy($turn['opened_at']),
                'cajero'        => $this->waOneLine($turn['opened_by']),
                'cerro'         => $this->waOneLine($turn['closed_by']),
                'apertura'      => $this->waClock($turn['opened_at']),
                'cierre'        => $this->waClock($turn['closed_at']),
                'fondo_inicial' => $this->waAmount($turn['opening_cash']),
                'ventas'        => $this->waAmount($turn['total_sales']),
                'cobrado_turno' => $this->waAmount(array_sum(array_column($own, 'paid'))),
                'abonos_n'      => $this->waCount(count($prev)),
                'abonos_ant'    => $this->waAmount(array_sum(array_column($prev, 'paid'))),
                'total_caja'    => $this->waAmount($collected),
                'metodos'       => $this->waTurnMethodLines($methods),
                'efectivo'      => $this->waAmount($byKind['cash']),
                'tarjeta'       => $this->waAmount($byKind['card']),
                'transferencia' => $this->waAmount($byKind['transfer']),
                'esperado'      => $this->waAmount($turn['expected_cash']),
                'contado'       => $this->waAmount($turn['counted_cash']),
                'diferencia'    => $this->waDifference($difference),
                'pedidos'       => $this->waCount($counts[1] + $counts[2] + $counts[3]),
                'mostrador'     => (int) $turn['sales_count'] > 0 ? (string) (int) $turn['sales_count'] : '',
                'pagados'       => $this->waCount($counts[3]),
                'pendientes'    => $this->waCount($counts[2]),
                'cotizaciones'  => $this->waCount($counts[1]),
                'cancelados'    => $this->waCount($counts[4]),
                // Las de antes, por si una plantilla guardada todavía las usa.
                'vendido'       => $this->waAmount($turn['total_sales']),
                'cobrado'       => $this->waAmount($collected)
            ];

            return $this->waSend('turn', $vars, 'Turno ' . $folio);
        } catch (Throwable $e) {
            $this->writeToLog('[ WHATSAPP notifyTurn ] :: ' . $e->getMessage());
            return null;
        }
    }

    /*  Cierre del dia $day ('AAAA-MM-DD'), en vivo: el cierre se acaba de guardar con estas mismas cifras.
        $report (opcional) devuelve el Corte Z del día (ctrl-cierre › dayReport): de ahí salen las
        cifras del «Resumen del día», como alpha (ctrl-cierre › dailyNoticeSummary). Va dentro del
        try: si falla, el aviso sale con las de abajo. */
    protected function notifyDay($day, $note = null, ?callable $report = null) {
        try {
            $branchId    = $this->branchId();
            [$from, $to] = $this->opRange($day);   // los turnos del día de operación (core-order)

            $totals = $this->qDayTotals($branchId, $from, $to) ?: [];
            $turns  = $this->qDayTurns($branchId, $from, $to);
            $counts = $this->waStatusCounts($this->qDayStatuses($branchId, $from, $to));

            // qDayMethods trae un renglon por metodo y origen: aqui van juntos.
            $methods = [];
            $abonos  = 0;
            $cash    = 0;
            $collect = 0;

            foreach ($this->qDayMethods($branchId, $from, $to) as $row) {
                $key    = (string) $row['id'];
                $amount = (float) $row['amount'];

                if (!isset($methods[$key])) $methods[$key] = ['name' => $row['name'], 'is_cash' => $row['is_cash'], 'payments' => 0, 'amount' => 0];

                $methods[$key]['payments'] += (int) $row['payments'];
                $methods[$key]['amount']   += $amount;
                $collect += $amount;

                if ($row['source'] === 'abono')     $abonos += $amount;
                if ((int) $row['is_cash'] === 1)    $cash   += $amount;
            }

            $total    = (float) ($totals['total'] ?? 0);
            $tickets  = (int) ($totals['orders_count'] ?? 0) + (int) ($totals['sales_count'] ?? 0);
            $discount = (float) ($totals['discount'] ?? 0);
            $tip      = (float) ($totals['tip'] ?? 0);
            $folios   = array_map(function ($turn) { return (string) $turn['folio'] !== '' ? (string) $turn['folio'] : (string) $turn['id']; }, $turns);

            $vars = [
                'sucursal'        => $this->scope()['branch'],
                'fecha'           => dmy($day),
                'cajero'          => $this->waOneLine($this->qWaUserName($this->userId())),
                'vendido'         => $this->waAmount($total),
                'descuento'       => $discount >= 0.005 ? number_format($discount, 2) : '',
                'propina'         => $tip >= 0.005 ? number_format($tip, 2) : '',
                'abonos'          => $abonos >= 0.005 ? number_format($abonos, 2) : '',
                'cobrado'         => $this->waAmount($collect),
                'efectivo'        => $this->waAmount($cash),
                'metodos'         => $this->waMethodLines(array_values($methods)),
                'pedidos'         => (string) (int) ($totals['orders_count'] ?? 0),
                'ventas'          => (int) ($totals['sales_count'] ?? 0) > 0 ? (string) (int) $totals['sales_count'] : '',
                'pagadas'         => (string) $counts[3],
                'pendientes'      => (string) $counts[2],
                'cotizaciones'    => (string) $counts[1],
                'canceladas'      => (string) $counts[4],
                'ticket_promedio' => $tickets > 0 ? number_format($total / $tickets, 2) : '',
                'turnos'          => $folios ? count($folios) . ' (' . implode(', ', $folios) . ')' : '',
                'nota'            => $this->waOneLine($note)
            ];

            // Las del Corte Z ganan: cuentas por saldo (no por estado) y los métodos con su conteo.
            $summary = [];

            try {
                if ($report) $summary = $this->waDaySummary($report());
            } catch (Throwable $e) {
                $this->writeToLog('[ WHATSAPP notifyDay Corte Z ] :: ' . $e->getMessage());
            }

            return $this->waSend('day', array_merge($vars, $summary), 'Día ' . dmy($day));
        } catch (Throwable $e) {
            $this->writeToLog('[ WHATSAPP notifyDay ] :: ' . $e->getMessage());
            return null;
        }
    }

    /*  El «Resumen del día» del Corte Z (pedido-cierre.js › dayReport) con los nombres
        de alpha: venta bruta y pendiente de lo vendido (pagado o pendiente), lo
        cobrado del día y de días anteriores, en caja, las cuentas por saldo al
        terminar el día y el ticket promedio. Ceros como «-», igual que alpha. */
    private function waDaySummary($r) {
        if (!is_array($r)) return [];

        $sales   = $r['sales'] ?? [];
        $methods = $r['methods'] ?? [];
        $sold    = array_values(array_filter($sales, fn ($s) => in_array((int) $s['status_id'], [2, 3], true)));
        $gross   = array_sum(array_column($sold, 'total'));
        $ofDay   = array_sum(array_column($methods, 'sale_amount'));
        $ofPrev  = array_sum(array_column($methods, 'prev_amount'));
        $paidOff = count(array_filter($sold, fn ($s) => (float) $s['left'] <= 0.005));
        $owing   = count($sold) - $paidOff;
        $quotes  = count(array_filter($sales, fn ($s) => (int) $s['status_id'] === 1));

        return [
            'venta_bruta'     => $this->waAmount($gross),
            'pendiente'       => $this->waAmount(array_sum(array_column($sold, 'left'))),
            'pedidos_dia'     => $this->waAmount($ofDay),
            'abonos_ant'      => $this->waAmount($ofPrev),
            'en_caja'         => $this->waAmount($ofDay + $ofPrev),
            'metodos'         => $this->waTurnMethodLines($methods, true),
            'fondo_inicial'   => $this->waAmount($r['opening'] ?? 0),
            'pagadas'         => $this->waCount($paidOff),
            'pendientes'      => $this->waCount($owing),
            'cotizaciones'    => $this->waCount($quotes),
            'canceladas'      => $this->waCount(count(array_filter($sales, fn ($s) => (int) $s['status_id'] === 4))),
            'cuentas'         => $this->waCount($paidOff + $owing + $quotes),
            'con_descuento'   => $this->waCount(count(array_filter($sold, fn ($s) => (float) $s['discount'] > 0.005))),
            'ticket_promedio' => $sold ? $this->waAmount($gross / count($sold)) : '-'
        ];
    }

    // -- Formato --

    private function waOneLine($value) {
        return trim((string) preg_replace('/\s*(?:\r\n|\r|\n)\s*/', ' ', (string) $value));
    }

    // Para ${variable}: la plantilla pone el "$". Cero = "-", como alpha.
    private function waAmount($value) {
        $value = round((float) $value, 2);

        return abs($value) < 0.005 ? '-' : number_format($value, 2);
    }

    // «08:02 AM», como alpha (date('h:i A')).
    private function waClock($datetime) {
        $time = $datetime ? strtotime((string) $datetime) : false;

        return $time ? date('h:i A', $time) : '';
    }

    // Conteos: cero = "-", como alpha.
    private function waCount($value) {
        return (int) $value === 0 ? '-' : (string) (int) $value;
    }

    private function waDifference($difference) {
        if (abs($difference) < 0.005) return 'La caja cuadra.';

        return ($difference > 0 ? 'Sobran ' : 'Faltan ') . money(abs($difference)) . '.';
    }

    // 'AAAA-MM-DD' -> «Domingo 15 de noviembre» (con el año si no es el actual).
    private function waLongDate($date) {
        $day = $date ? DateTime::createFromFormat('!Y-m-d', substr((string) $date, 0, 10)) : false;
        if (!$day) return '';

        $days   = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
        $months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $text   = $days[(int) $day->format('w')] . ' ' . $day->format('j') . ' de ' . $months[(int) $day->format('n') - 1];

        return $day->format('Y') === date('Y') ? $text : $text . ' de ' . $day->format('Y');
    }

    private function waStatusText($status) {
        $names = [1 => '📝 COTIZACIÓN', 2 => '🟡 PENDIENTE', 3 => '🟢 PAGADO', 4 => '🔴 CANCELADO'];

        return $names[$status] ?? '';
    }

    // Conteo por estado: [1 cotizacion, 2 pendiente, 3 pagado, 4 cancelado].
    private function waStatusCounts(array $rows) {
        $counts = [1 => 0, 2 => 0, 3 => 0, 4 => 0];

        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if (isset($counts[$id])) $counts[$id] += (int) $row['orders'];
        }

        return $counts;
    }

    // «💵 Efectivo (3): $1,250.00», un renglon por metodo con dinero.
    private function waMethodLines(array $methods) {
        $lines = [];

        foreach ($methods as $method) {
            $amount = round((float) $method['amount'], 2);
            if (abs($amount) < 0.005) continue;

            $name = $this->waOneLine($method['name']);

            $lines[] = $this->waMethodIcon($method) . ' ' . $name . ' (' . (int) $method['payments'] . '): ' . money($amount);
        }

        return implode("\n", $lines);
    }

    /*  {metodos} de los cierres, como los renglones fijos de alpha
        («💵 Efectivo: $4,250.00», sin cobro = «-» sin el signo): todas las formas dadas de alta en
        la sucursal, en su orden, y después las cobradas que no están en la lista.
        $counted (cierre del día): con cuántos cobros, «💵 Efectivo (21): $8,110.00». */
    private function waTurnMethodLines(array $methods, $counted = false) {
        $paid = [];

        foreach ($methods as $method) {
            $key = $method['id'] === null ? 'none' : (int) $method['id'];

            if (!isset($paid[$key])) $paid[$key] = ['name' => $method['name'], 'is_cash' => $method['is_cash'], 'code' => $method['code'] ?? '', 'amount' => 0, 'payments' => 0];

            $paid[$key]['amount']   += (float) $method['amount'];
            $paid[$key]['payments'] += (int) ($method['payments'] ?? 0);
        }

        $list = [];

        foreach ($this->qPaymentMethods($this->branchId()) as $method) {
            $id = (int) $method['id'];

            $list[] = ['name' => $method['name'], 'is_cash' => $method['is_cash'], 'code' => $method['code'], 'amount' => $paid[$id]['amount'] ?? 0, 'payments' => $paid[$id]['payments'] ?? 0];

            unset($paid[$id]);
        }

        $lines = [];

        foreach (array_merge($list, array_values($paid)) as $method) {
            $count   = $counted ? ' (' . $this->waCount($method['payments']) . ')' : '';
            $amount  = $this->waAmount($method['amount']);
            $lines[] = $this->waMethodIcon($method) . ' ' . $this->waOneLine($method['name']) . $count . ': ' . ($amount === '-' ? '-' : '$' . $amount);
        }

        return implode("\n", $lines);
    }

    // {efectivo}, {tarjeta} y {transferencia} de alpha: lo cobrado en cada tipo de forma de pago.
    private function waMethodKinds(array $methods) {
        $kinds = ['cash' => 0, 'card' => 0, 'transfer' => 0];

        foreach ($methods as $method) {
            $icon = $this->waMethodIcon($method);
            $kind = ['💵' => 'cash', '💳' => 'card', '🏦' => 'transfer'][$icon] ?? '';

            if ($kind !== '') $kinds[$kind] += (float) $method['amount'];
        }

        return $kinds;
    }

    // 💵 efectivo, 💳 tarjeta, 🏦 transferencia (por código o por nombre) y 🔹 lo demás.
    private function waMethodIcon(array $method) {
        $code = strtoupper(trim((string) ($method['code'] ?? '')));
        $low  = mb_strtolower((string) $method['name'], 'UTF-8');

        if ((int) $method['is_cash'] === 1 || $code === 'CASH')                return '💵';
        if ($code === 'CARD' || strpos($low, 'tarjeta') !== false)              return '💳';
        if ($code === 'TRANSFER' || strpos($low, 'transfer') !== false)         return '🏦';

        return '🔹';
    }

    // Un metodo = su nombre. Varios = «Efectivo $500.00 · Tarjeta $300.00».
    private function waPaidWith(array $payments) {
        $byMethod = [];

        foreach ($payments as $payment) {
            $name = $this->waOneLine($payment['method']) ?: 'Sin método';
            $byMethod[$name] = ($byMethod[$name] ?? 0) + (float) $payment['amount'];
        }

        if (count($byMethod) <= 1) return (string) key($byMethod);

        $parts = [];
        foreach ($byMethod as $name => $amount) $parts[] = $name . ' ' . money($amount);

        return implode(' · ', $parts);
    }

    /*  {productos}: un bloque por linea, como alpha. Los detalles van como lista
        de WhatsApp ("- ") y la dedicatoria en una cita. */
    private function waProducts(array $lines, array $modifiers) {
        $blocks = [];

        foreach ($lines as $line) {
            $qty  = rtrim(rtrim(number_format((float) $line['quantity'], 2, '.', ''), '0'), '.');
            $name = $this->waOneLine($line['name'] !== '' ? $line['name'] : $line['product_name']);
            $rows = [];

            if ((int) $line['is_custom'] === 1) {
                $title = "🍰 *{$qty} Pastel personalizado" . ($name !== '' ? " «{$name}»" : '') . '*';
                $rows  = $this->waCustomRows($line, $modifiers[$line['product_id']] ?? []);
            } else {
                $title = "🍰 *{$qty} {$name}*";
            }

            $notes = $this->waOneLine($line['details']);
            if ($notes !== '') $rows[] = 'Notas: ' . $notes;

            $block = $title . ($rows ? "\n- " . implode("\n- ", $rows) : '');

            $dedication = $this->waOneLine($line['dedication']);
            if ($dedication !== '') $block .= "\n> ✍️ *" . $dedication . '*';

            $blocks[] = $block;
        }

        return implode("\n\n", $blocks);
    }

    // Porciones y modificadores agrupados («Relleno: fresa, nuez x2»), en minusculas parejas.
    private function waCustomRows(array $line, array $modifiers) {
        $rows     = [];
        $portions = (int) $line['portion_qty'];

        if ($portions > 0) $rows[] = 'Porciones: ' . $portions;

        $groups = [];

        foreach ($modifiers as $item) {
            $group = mb_strtolower(trim((string) $item['group_name']), 'UTF-8');
            $label = mb_strtoupper(mb_substr($group, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($group, 1, null, 'UTF-8');
            $count = (int) $item['quantity'];

            $groups[$label][] = mb_strtolower(trim((string) $item['name']), 'UTF-8') . ($count > 1 ? " x{$count}" : '');
        }

        foreach ($groups as $label => $names) $rows[] = $label . ': ' . implode(', ', $names);

        return $rows;
    }

    // -- Consultas (fayxzvov_crm; clientes y ventas siguen en fayxzvov_pos) --

    protected function qWaNotice($companyId, $type) {
        return $this->qRow("
            SELECT id, type, body, active, updated_at
            FROM {$this->crm}wa_notice
            WHERE company_id = ? AND type = ?
            LIMIT 1
        ", [$companyId, $type]);
    }

    protected function qWaRecipients($companyId, $branchId, $type) {
        // «Pedido editado» le llega a quien recibe «Pedido nuevo» (no tiene casilla propia).
        // «Pago quitado» le llega a quien recibe «Cierre de turno» (de la sucursal que cobró: waSend recibe esa sucursal).
        $column = ['order' => 'notify_order', 'edit' => 'notify_order', 'turn' => 'notify_turn', 'pay_del' => 'notify_turn', 'day' => 'notify_day'][$type] ?? '';
        if ($column === '') return [];

        return $this->qRows("
            SELECT id, name, phone
            FROM {$this->crm}wa_recipient
            WHERE company_id = ?
                AND (branch_id IS NULL OR branch_id = ?)
                AND active = 1
                AND {$column} = 1
            ORDER BY id
        ", [$companyId, $branchId]);
    }

    protected function qWaRecipientList($companyId) {
        return $this->qRows("
            SELECT r.id, r.name, r.phone, r.branch_id, IFNULL(b.name, '') AS branch,
                   r.notify_order, r.notify_turn, r.notify_day, IFNULL(r.can_ask, 0) AS can_ask, r.active, r.updated_at
            FROM {$this->crm}wa_recipient r
            LEFT JOIN {$this->bd}branches b ON b.id = r.branch_id
            WHERE r.company_id = ?
            ORDER BY r.active DESC, r.name, r.id
        ", [$companyId]);
    }

    protected function qWaRecipient($id, $companyId) {
        return $this->qRow("
            SELECT id, name, phone, branch_id, notify_order, notify_turn, notify_day, IFNULL(can_ask, 0) AS can_ask, active
            FROM {$this->crm}wa_recipient
            WHERE id = ? AND company_id = ?
            LIMIT 1
        ", [$id, $companyId]);
    }

    // Envios que si salieron (o se simularon) con esa referencia.
    protected function qWaSentRef($companyId, $type, $reference) {
        return $this->qCount("
            SELECT COUNT(*)
            FROM {$this->crm}wa_log
            WHERE company_id = ? AND type = ? AND reference = ?
                AND status IN ('sent', 'simulated')
        ", [$companyId, $type, $reference]);
    }

    // El historial en [$from, $to). $type '' = todos.
    protected function qWaLog($companyId, $from, $to, $type = '') {
        $where = $type !== '' ? ' AND l.type = ?' : '';
        $data  = $type !== '' ? [$companyId, $from, $to, $type] : [$companyId, $from, $to];

        return $this->qRows("
            SELECT l.id, l.type, l.reference, l.phone, l.provider, l.status, IFNULL(l.error, '') AS error, l.created_at,
                   IFNULL(r.name, '') AS recipient, IFNULL(b.name, '') AS branch,
                   CONCAT_WS(' ', u.name, u.last_name) AS user
            FROM {$this->crm}wa_log l
            LEFT JOIN {$this->crm}wa_recipient r ON r.id = l.recipient_id
            LEFT JOIN {$this->bd}branches b      ON b.id = l.branch_id
            LEFT JOIN {$this->bd}users u         ON u.id = l.user_id
            WHERE l.company_id = ?
                AND l.created_at >= ? AND l.created_at < ?{$where}
            ORDER BY l.id DESC
            LIMIT 500
        ", $data);
    }

    protected function qWaLogRow($id, $companyId) {
        return $this->qRow("
            SELECT l.id, l.type, l.reference, l.phone, l.provider, l.status, IFNULL(l.error, '') AS error,
                   IFNULL(l.body, '') AS body, l.created_at, IFNULL(r.name, '') AS recipient
            FROM {$this->crm}wa_log l
            LEFT JOIN {$this->crm}wa_recipient r ON r.id = l.recipient_id
            WHERE l.id = ? AND l.company_id = ?
            LIMIT 1
        ", [$id, $companyId]);
    }

    protected function qWaUserName($userId) {
        if ((int) $userId <= 0) return '';

        $row = $this->qRow("SELECT CONCAT_WS(' ', name, last_name) AS name FROM {$this->bd}users WHERE id = ? LIMIT 1", [$userId]);

        return $row ? (string) $row['name'] : '';
    }
}
