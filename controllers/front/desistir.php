<?php
/**
 * Controlador front: solicitud de desistimiento en dos pasos.
 *
 * Paso 1 (formulario): datos del cliente, pedido y motivo.
 * Paso 2 (productos):  qué productos y cuántas unidades devuelve, fotos
 *                      opcionales y botón "Confirmar desistimiento".
 * Después: acuse de recibo y, si está activa, oferta de saldo o cambio.
 *
 * Compatible PS 1.7 / 8 / 9.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class JosradesistimientoDesistirModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function initContent()
    {
        // Formulario modelo de desistimiento (Anexo I.B): PDF, o página imprimible si no hay TCPDF
        if (Tools::getValue('action') === 'modelo') {
            $pdf = $this->module->generarPdfModelo();
            if ($pdf !== null) {
                header('Content-Type: application/pdf');
                header('Content-Disposition: inline; filename="formulario_desistimiento.pdf"');
                header('Content-Length: ' . strlen($pdf));
                echo $pdf;
                exit;
            }
        }

        parent::initContent();

        if (Tools::getValue('action') === 'modelo') {
            $this->context->smarty->assign('josra_modelo', $this->module->getDatosModelo());
            $this->setTemplate('module:josradesistimiento/views/templates/front/modelo.tpl');

            return;
        }

        switch (Tools::getValue('action', 'formulario')) {
            case 'enviar':
                $this->procesarPaso1();
                break;
            case 'confirmar_envio':
                $this->procesarPaso2();
                break;
            case 'retencion':
                $this->procesarRetencion();
                break;
            default:
                $this->mostrarFormulario();
                break;
        }
    }

    private function t($texto)
    {
        return $this->module->l($texto, 'desistir');
    }

    /* =========================================================
     *  PASO 1: formulario
     * ========================================================= */

    private function mostrarFormulario(array $valores = [])
    {
        $idLang = (int) $this->context->language->id;
        $dias = max(14, (int) Configuration::get('JOSRA_DESIST_DIAS'));

        $nombre = isset($valores['nombre']) ? $valores['nombre'] : '';
        $email = isset($valores['email']) ? $valores['email'] : '';
        $pedidos = ['disponibles' => [], 'no_disponibles' => []];
        $logueado = (bool) $this->context->customer->isLogged();

        if ($logueado) {
            if ($nombre === '') {
                $nombre = $this->context->customer->firstname . ' ' . $this->context->customer->lastname;
            }
            if ($email === '') {
                $email = $this->context->customer->email;
            }
            $pedidos = $this->getPedidosCliente((int) $this->context->customer->id);
        }

        $referencia = isset($valores['referencia']) ? $valores['referencia'] : (string) Tools::getValue('josra_referencia', '');

        $this->context->smarty->assign([
            'josra_dias'                    => $dias,
            'josra_nombre'                  => $nombre,
            'josra_email'                   => $email,
            'josra_referencia'              => $referencia,
            'josra_motivo_sel'              => isset($valores['motivo']) ? $valores['motivo'] : '',
            'josra_comentario'              => isset($valores['comentario']) ? $valores['comentario'] : '',
            'josra_logueado'                => $logueado,
            'josra_pedidos'                 => $pedidos['disponibles'],
            'josra_pedidos_no_disponibles'  => $pedidos['no_disponibles'],
            'josra_motivos'                 => $this->module->getMotivos($idLang),
            'josra_motivo_otro_obligatorio' => (bool) Configuration::get('JOSRA_DESIST_MOTIVO_OTRO_OBLIGATORIO'),
            'josra_direccion_devolucion'    => Configuration::get('JOSRA_DESIST_DIRECCION_DEVOLUCION'),
            'josra_gastos_devolucion'       => Configuration::get('JOSRA_DESIST_GASTOS_DEVOLUCION') ?: 'cliente',
            'josra_politica_texto'          => Configuration::get('JOSRA_DESIST_POLITICA_TEXTO_' . $idLang),
            'josra_politica_url'            => $this->module->getUrlPolitica(),
            'josra_url_modelo'              => $this->context->link->getModuleLink('josradesistimiento', 'desistir', ['action' => 'modelo'], true),
            'josra_action_url'              => $this->context->link->getModuleLink('josradesistimiento', 'desistir', [], true),
            'josra_url_seguimiento'         => $this->context->link->getModuleLink('josradesistimiento', 'seguimiento', [], true),
            'josra_token'                   => Tools::getToken(false),
        ]);

        $this->setTemplate('module:josradesistimiento/views/templates/front/formulario.tpl');
    }

    /**
     * Lee y valida los datos del paso 1 (llegan también ocultos en el paso 2).
     *
     * @return array [$valores, $errores, $order]
     */
    private function validarDatos()
    {
        $valores = [
            'nombre'     => trim((string) Tools::getValue('josra_nombre', '')),
            'email'      => trim((string) Tools::getValue('josra_email', '')),
            'referencia' => trim((string) Tools::getValue('josra_referencia', '')),
            'motivo'     => (string) Tools::getValue('josra_motivo', ''),
            'comentario' => trim((string) Tools::getValue('josra_comentario', '')),
        ];
        $valores['nombre'] = Tools::substr(strip_tags($valores['nombre']), 0, 150);
        $valores['comentario'] = Tools::substr(strip_tags($valores['comentario']), 0, 1000);

        $errores = [];
        if (!Tools::getToken(false) || Tools::getValue('token') !== Tools::getToken(false)) {
            $errores[] = $this->t('La página ha caducado por seguridad. Vuelve a enviar el formulario.');
        }
        if (Tools::strlen($valores['nombre']) < 2) {
            $errores[] = $this->t('El nombre es obligatorio.');
        }
        if (!Validate::isEmail($valores['email'])) {
            $errores[] = $this->t('El email no es válido.');
        }
        if ($valores['referencia'] === '') {
            $errores[] = $this->t('La referencia del pedido es obligatoria.');
        }

        $motivos = $this->module->getMotivos((int) $this->context->language->id);
        // El motivo es opcional: el consumidor no tiene que justificar el desistimiento (art. 9.1)
        if ($valores['motivo'] !== '' && !isset($motivos[$valores['motivo']])) {
            $valores['motivo'] = '';
        }
        if ($valores['motivo'] === 'otro'
            && Configuration::get('JOSRA_DESIST_MOTIVO_OTRO_OBLIGATORIO')
            && $valores['comentario'] === ''
        ) {
            $errores[] = $this->t('Has elegido "Otro motivo": cuéntanos el motivo en el campo de comentario.');
        }

        $order = null;
        if ($valores['referencia'] !== '' && Validate::isEmail($valores['email'])) {
            $order = $this->getOrderByReferenceAndEmail($valores['referencia'], $valores['email']);
            if (!$order) {
                // Mismo mensaje exista o no el pedido: no revelamos pedidos de otros
                $errores[] = $this->t('No encontramos ningún pedido con esa referencia y ese email. Revisa que sean los del correo de confirmación del pedido.');
            } else {
                $elegibilidad = $this->module->esPedidoElegible($order);
                if (!$elegibilidad['elegible']) {
                    $errores[] = $elegibilidad['motivo'];
                    $order = null;
                } elseif ($this->module->getUnidadesDisponibles($order) === 0) {
                    $errores[] = $this->motivoSinUnidades($order);
                    $order = null;
                }
            }
        }

        return [$valores, $errores, $order];
    }

    /** Explica por qué no queda nada que devolver en un pedido */
    private function motivoSinUnidades(Order $order)
    {
        $motivos = [];
        foreach ($this->module->getLineasPedido($order) as $l) {
            if ($l['motivo_bloqueo'] !== '') {
                $motivos[$l['motivo_bloqueo']] = true;
            }
        }

        return $this->t('En este pedido no queda ningún producto que se pueda devolver.') . ' ' . implode(' ', array_keys($motivos));
    }

    private function procesarPaso1()
    {
        list($valores, $errores, $order) = $this->validarDatos();
        if (!empty($errores)) {
            $this->context->smarty->assign('josra_errores', $errores);
            $this->mostrarFormulario($valores);

            return;
        }

        $this->mostrarProductos($valores, $order);
    }

    /* =========================================================
     *  PASO 2: productos, fotos y confirmación
     * ========================================================= */

    private function mostrarProductos(array $valores, Order $order, array $seleccion = [])
    {
        $lineas = $this->module->getLineasPedido($order);
        $currency = Currency::getCurrencyInstance((int) $order->id_currency);
        foreach ($lineas as &$l) {
            $l['precio_formateado'] = $this->module->formatearPrecio($l['precio_unitario'], $currency);
            $l['marcada'] = empty($seleccion) ? ($l['disponibles'] > 0) : isset($seleccion[$l['id_order_detail']]);
            $l['cantidad_sel'] = isset($seleccion[$l['id_order_detail']]) ? (int) $seleccion[$l['id_order_detail']] : $l['disponibles'];
        }
        unset($l);

        $entrega = $this->module->getFechaEntregaPedido($order);

        $this->context->smarty->assign([
            'josra_valores'       => $valores,
            'josra_motivo_label'  => $this->module->getMotivoLabel($valores['motivo']),
            'josra_lineas'        => $lineas,
            'josra_fecha_entrega' => $entrega['ts'] !== null ? date('d/m/Y', $entrega['ts']) : '',
            'josra_adjuntos'      => (bool) Configuration::get('JOSRA_DESIST_ADJUNTOS'),
            'josra_adjuntos_max'  => (int) Configuration::get('JOSRA_DESIST_ADJUNTOS_MAX') ?: 5,
            'josra_adjuntos_mb'   => (int) Configuration::get('JOSRA_DESIST_ADJUNTOS_MB') ?: 5,
            'josra_action_url'    => $this->context->link->getModuleLink('josradesistimiento', 'desistir', [], true),
            'josra_token'         => Tools::getToken(false),
        ]);

        $this->setTemplate('module:josradesistimiento/views/templates/front/productos.tpl');
    }

    private function procesarPaso2()
    {
        list($valores, $errores, $order) = $this->validarDatos();
        if (!empty($errores) || !$order) {
            $this->context->smarty->assign('josra_errores', $errores);
            $this->mostrarFormulario($valores);

            return;
        }

        // Productos y unidades elegidos
        $lineasPedido = $this->module->getLineasPedido($order);
        $marcadas = (array) Tools::getValue('josra_linea', []);
        $cantidades = (array) Tools::getValue('josra_cantidad', []);
        $seleccion = [];
        $erroresPaso2 = [];

        foreach ($marcadas as $idDetail => $on) {
            $idDetail = (int) $idDetail;
            if (!$on || !isset($lineasPedido[$idDetail])) {
                continue;
            }
            $l = $lineasPedido[$idDetail];
            $cantidad = isset($cantidades[$idDetail]) ? (int) $cantidades[$idDetail] : $l['disponibles'];
            if ($l['disponibles'] <= 0) {
                $erroresPaso2[] = sprintf($this->t('"%s": %s'), $l['nombre'], $l['motivo_bloqueo']);
                continue;
            }
            if ($cantidad < 1 || $cantidad > $l['disponibles']) {
                $erroresPaso2[] = sprintf($this->t('"%s": puedes devolver entre 1 y %d unidades.'), $l['nombre'], $l['disponibles']);
                continue;
            }
            $seleccion[$idDetail] = $cantidad;
        }
        if (empty($seleccion) && empty($erroresPaso2)) {
            $erroresPaso2[] = $this->t('Marca al menos un producto para devolver.');
        }

        $fotos = $this->module->validarAdjuntos('josra_fotos');
        $erroresPaso2 = array_merge($erroresPaso2, $fotos['errores']);

        if (!empty($erroresPaso2)) {
            $this->context->smarty->assign('josra_errores', $erroresPaso2);
            $this->mostrarProductos($valores, $order, $seleccion);

            return;
        }

        // ---- Guardar la solicitud ----
        $token = Tools::passwdGen(32);
        $ahora = date('Y-m-d H:i:s');
        $slaReembolso = max(1, (int) Configuration::get('JOSRA_DESIST_SLA_REEMBOLSO') ?: 14);

        $ok = Db::getInstance()->insert('josra_desistimiento', [
            'id_order'        => (int) $order->id,
            'id_customer'     => (int) $order->id_customer,
            'reference'       => pSQL($order->reference),
            'nombre'          => pSQL($valores['nombre']),
            'email'           => pSQL($valores['email']),
            'motivo'          => pSQL(Tools::substr($valores['motivo'], 0, 20)),
            'comentario'      => pSQL($valores['comentario']),
            'estado'          => 'pendiente',
            'ip'              => pSQL(Tools::getRemoteAddr()),
            'fecha_solicitud' => $ahora,
            'fecha_limite'    => date('Y-m-d H:i:s', strtotime('+' . $slaReembolso . ' days')),
            'token'           => pSQL($token),
        ]);
        $idDesistimiento = (int) Db::getInstance()->Insert_ID();

        if (!$ok || !$idDesistimiento) {
            $this->context->smarty->assign('josra_errores', [
                $this->t('No hemos podido registrar tu solicitud por un error técnico. Inténtalo de nuevo en unos minutos o escríbenos indicando la referencia del pedido.'),
            ]);
            $this->mostrarProductos($valores, $order, $seleccion);

            return;
        }

        foreach ($seleccion as $idDetail => $cantidad) {
            $l = $lineasPedido[$idDetail];
            Db::getInstance()->insert('josra_desistimiento_linea', [
                'id_desistimiento'     => $idDesistimiento,
                'id_order_detail'      => (int) $idDetail,
                'id_product'           => (int) $l['id_product'],
                'id_product_attribute' => (int) $l['id_product_attribute'],
                'nombre_producto'      => pSQL(Tools::substr($l['nombre'], 0, 255)),
                'referencia_producto'  => pSQL(Tools::substr($l['referencia'], 0, 64)),
                'cantidad'             => (int) $cantidad,
                'precio_unitario'      => (float) $l['precio_unitario'],
            ]);
        }

        $numFotos = !empty($fotos['ficheros']) ? $this->module->guardarAdjuntos($idDesistimiento, $fotos['ficheros']) : 0;

        $this->module->addAuditoria($idDesistimiento, sprintf(
            $this->t('Solicitud registrada por el cliente desde la web (IP %s): %d producto(s), %d foto(s).'),
            Tools::getRemoteAddr(),
            count($seleccion),
            $numFotos
        ));
        $this->module->marcarPedidoEnDesistimiento($order, $idDesistimiento);

        if (Configuration::get('JOSRA_DESIST_EMAIL')) {
            $enviado = $this->module->enviarAcuse($idDesistimiento);
            $this->module->addAuditoria($idDesistimiento, $enviado
                ? sprintf($this->t('Acuse de recibo enviado a %s.'), $valores['email'])
                : sprintf($this->t('No se pudo enviar el acuse de recibo a %s.'), $valores['email']));
        }
        $this->module->enviarAvisoComercio($idDesistimiento);

        $this->mostrarConfirmacion($idDesistimiento);
    }

    private function mostrarConfirmacion($idDesistimiento)
    {
        $s = $this->module->getSolicitud($idDesistimiento);
        $bonoPct = (int) Configuration::get('JOSRA_DESIST_BONO_PORCENT');
        $fecha = $this->module->formatearFecha($s['fecha_solicitud']);

        $this->context->smarty->assign([
            'josra_nombre'           => $s['nombre'],
            'josra_email'            => $s['email'],
            'josra_referencia'       => $s['reference'],
            'josra_id_desistimiento' => (int) $s['id_desistimiento'],
            'josra_token_solicitud'  => $s['token'],
            'josra_retencion'        => (int) Configuration::get('JOSRA_DESIST_RETENCION'),
            'josra_bono_pct'         => $bonoPct,
            'josra_texto_saldo'      => sprintf($this->t('Saldo en tienda con %d%% de bonificación'), $bonoPct),
            'josra_desc_saldo'       => sprintf($this->t('En lugar del reembolso, recibe saldo en tienda con un %d%% extra.'), $bonoPct),
            'josra_fecha'            => $fecha,
            'josra_msg_recibido'     => sprintf($this->t('Hemos recibido tu solicitud de desistimiento del pedido %s el %s.'), $s['reference'], $fecha),
            'josra_msg_email'        => Configuration::get('JOSRA_DESIST_EMAIL')
                ? sprintf($this->t('Te hemos enviado el acuse de recibo a %s, con un PDF que puedes guardar como justificante.'), $s['email'])
                : '',
            'josra_lineas'           => $this->module->getLineasSolicitud($idDesistimiento),
            'josra_url_seguimiento'  => $this->module->getEnlaceSeguimiento($s),
            'josra_url_pdf'          => $this->context->link->getModuleLink('josradesistimiento', 'seguimiento', [
                'action' => 'pdf', 'id' => (int) $s['id_desistimiento'], 't' => $s['token'],
            ], true),
            'josra_action_url'       => $this->context->link->getModuleLink('josradesistimiento', 'desistir', [], true),
        ]);

        $this->setTemplate('module:josradesistimiento/views/templates/front/confirmacion.tpl');
    }

    /* =========================================================
     *  Retención (saldo o cambio)
     * ========================================================= */

    private function procesarRetencion()
    {
        $idDesistimiento = (int) Tools::getValue('josra_id_desistimiento');
        $tokenSolicitud  = (string) Tools::getValue('josra_token_solicitud', '');
        $opcion          = (string) Tools::getValue('josra_opcion_retencion', '');

        $row = $this->module->getSolicitud($idDesistimiento);
        if (!$row || $tokenSolicitud === '' || !hash_equals((string) $row['token'], $tokenSolicitud)) {
            $this->mostrarError($this->t('No encontramos la solicitud. Usa el enlace del correo de acuse para consultarla.'));

            return;
        }
        if ($row['estado'] !== 'pendiente' || $row['opcion_retencion'] !== '') {
            Tools::redirect($this->module->getEnlaceSeguimiento($row));
        }

        if (!in_array($opcion, ['saldo', 'cambio', 'continuar'], true)) {
            $opcion = 'continuar';
        }

        Db::getInstance()->update('josra_desistimiento', [
            'opcion_retencion' => pSQL($opcion),
            'estado'           => $opcion === 'continuar' ? 'pendiente' : 'retenido',
        ], 'id_desistimiento = ' . $idDesistimiento);
        $this->module->addAuditoria($idDesistimiento, sprintf($this->t('El cliente elige: %s.'), $this->module->getOpcionRetencionLabel($opcion)));

        $this->context->smarty->assign([
            'josra_opcion'          => $opcion,
            'josra_referencia'      => $row['reference'],
            'josra_bono_pct'        => (int) Configuration::get('JOSRA_DESIST_BONO_PORCENT'),
            'josra_nombre'          => $row['nombre'],
            'josra_url_seguimiento' => $this->module->getEnlaceSeguimiento($row),
        ]);

        $this->setTemplate('module:josradesistimiento/views/templates/front/retencion_ok.tpl');
    }

    /* =========================================================
     *  HELPERS
     * ========================================================= */

    private function mostrarError($mensaje)
    {
        $this->context->smarty->assign('josra_error_fatal', $mensaje);
        $this->setTemplate('module:josradesistimiento/views/templates/front/error.tpl');
    }

    /**
     * Pedidos del cliente con algún producto que todavía se pueda devolver.
     */
    /**
     * Pedidos recientes del cliente: los que aún tienen algo que devolver y,
     * aparte, los que no, con el motivo (para explicárselo).
     *
     * @return array ['disponibles' => [...], 'no_disponibles' => [...]]
     */
    private function getPedidosCliente($idCustomer)
    {
        $maxDias = max(14, (int) Configuration::get('JOSRA_DESIST_DIAS'));
        $ampliado = (int) Db::getInstance()->getValue(
            'SELECT MAX(`dias_ampliados`) FROM `' . _DB_PREFIX_ . 'josra_desistimiento_exclusion` WHERE `modo` = \'ampliar\''
        );
        // Margen para pedidos que tardan en entregarse
        $desde = date('Y-m-d H:i:s', strtotime('-' . (max($maxDias, $ampliado) + 90) . ' days'));

        $pedidos = Db::getInstance()->executeS(
            'SELECT o.`id_order`, o.`reference`, o.`date_add`, o.`total_paid_tax_incl`, o.`id_currency`
             FROM `' . _DB_PREFIX_ . 'orders` o
             WHERE o.`id_customer` = ' . (int) $idCustomer . '
             AND o.`date_add` >= \'' . pSQL($desde) . '\'
             ORDER BY o.`date_add` DESC
             LIMIT 30'
        );

        $res = ['disponibles' => [], 'no_disponibles' => []];
        foreach ($pedidos ?: [] as $p) {
            $order = new Order((int) $p['id_order']);
            $p['precio_formateado'] = $this->module->formatearPrecio($p['total_paid_tax_incl'], Currency::getCurrencyInstance((int) $p['id_currency']));
            $p['fecha'] = date('d/m/Y', strtotime($p['date_add']));

            $elegibilidad = $this->module->esPedidoElegible($order);
            if (!$elegibilidad['elegible']) {
                $p['motivo'] = $elegibilidad['motivo'];
                $res['no_disponibles'][] = $p;
                continue;
            }

            $fin = 0;
            $unidades = 0;
            $motivos = [];
            foreach ($this->module->getLineasPedido($order) as $l) {
                $unidades += $l['disponibles'];
                if ($l['disponibles'] > 0) {
                    $fin = max($fin, (int) $l['fin_ts']);
                } elseif ($l['motivo_bloqueo'] !== '') {
                    $motivos[$l['motivo_bloqueo']] = true;
                }
            }
            if ($unidades > 0) {
                $p['plazo'] = $fin ? date('d/m/Y', $fin) : '';
                $res['disponibles'][] = $p;
            } else {
                $p['motivo'] = implode(' ', array_keys($motivos));
                $res['no_disponibles'][] = $p;
            }
        }

        return $res;
    }

    /**
     * Pedido por referencia cuyo email (cliente o invitado) coincide.
     * Varias tiendas pueden repetir referencia entre pedidos de un mismo carrito:
     * se devuelve el primero que encaja con el email.
     */
    private function getOrderByReferenceAndEmail($referencia, $email)
    {
        $rows = Db::getInstance()->executeS(
            'SELECT o.`id_order`, c.`email`
             FROM `' . _DB_PREFIX_ . 'orders` o
             INNER JOIN `' . _DB_PREFIX_ . 'customer` c ON c.`id_customer` = o.`id_customer`
             WHERE o.`reference` = \'' . pSQL($referencia) . '\'' .
            (ctype_digit($referencia) ? ' OR o.`id_order` = ' . (int) $referencia : '') . '
             ORDER BY o.`id_order` ASC'
        );
        foreach ($rows ?: [] as $r) {
            if (Tools::strtolower(trim($r['email'])) === Tools::strtolower(trim($email))) {
                $order = new Order((int) $r['id_order']);
                if (Validate::isLoadedObject($order)) {
                    return $order;
                }
            }
        }

        return null;
    }
}
