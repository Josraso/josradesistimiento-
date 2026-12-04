<?php
/**
 * Controlador front: el cliente consulta sus solicitudes de desistimiento.
 *
 * - Clientes con cuenta: lista de sus solicitudes.
 * - Invitados: búsqueda con referencia del pedido + email.
 * - Ficha de la solicitud (enlace con clave privada, el del correo de acuse),
 *   descarga del acuse en PDF y cancelación mientras siga pendiente.
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class JosradesistimientoSeguimientoModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    private function t($texto)
    {
        return $this->module->l($texto, 'seguimiento');
    }

    public function initContent()
    {
        $action = (string) Tools::getValue('action', '');

        // El PDF sale antes de pintar la página
        if ($action === 'pdf') {
            $s = $this->cargarSolicitud();
            if (!$s) {
                Tools::redirect($this->context->link->getModuleLink('josradesistimiento', 'seguimiento', [], true));
            }
            $this->module->servirPdf((int) $s['id_desistimiento']);
        }

        parent::initContent();

        switch ($action) {
            case 'buscar':
                $this->procesarBusqueda();
                break;
            case 'ver':
                $this->mostrarSolicitud();
                break;
            case 'cancelar':
                $this->procesarCancelacion();
                break;
            default:
                $this->context->customer->isLogged() ? $this->mostrarLista() : $this->mostrarBusqueda();
                break;
        }
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        if ($this->context->customer->isLogged()) {
            $breadcrumb['links'][] = $this->addMyAccountToBreadcrumb();
        }
        $breadcrumb['links'][] = [
            'title' => $this->t('Mis desistimientos'),
            'url'   => $this->context->link->getModuleLink('josradesistimiento', 'seguimiento', [], true),
        ];

        return $breadcrumb;
    }

    /**
     * Carga la solicitud si quien la pide tiene derecho: la clave del enlace
     * o ser el cliente con sesión iniciada dueño del pedido.
     */
    private function cargarSolicitud()
    {
        $s = $this->module->getSolicitud((int) Tools::getValue('id'));
        if (!$s) {
            return null;
        }
        $t = (string) Tools::getValue('t', '');
        if ($t !== '' && $s['token'] !== '' && hash_equals((string) $s['token'], $t)) {
            return $s;
        }
        if ($this->context->customer->isLogged() && (int) $s['id_customer'] === (int) $this->context->customer->id) {
            return $s;
        }

        return null;
    }

    private function filasParaPlantilla(array $rows)
    {
        $estados = $this->module->getEstados();
        foreach ($rows as &$r) {
            $r['estado_label'] = $this->module->getEstadoLabel($r['estado']);
            $r['estado_clase'] = isset($estados[$r['estado']]) ? $estados[$r['estado']]['clase'] : 'default';
            $r['fecha'] = $this->module->formatearFecha($r['fecha_solicitud']);
            $r['url'] = $this->module->getEnlaceSeguimiento($r);
        }
        unset($r);

        return $rows;
    }

    private function mostrarLista()
    {
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento`
             WHERE `id_customer` = ' . (int) $this->context->customer->id . '
             ORDER BY `fecha_solicitud` DESC'
        ) ?: [];

        $this->context->smarty->assign([
            'josra_solicitudes'  => $this->filasParaPlantilla($rows),
            'josra_url_desistir' => $this->context->link->getModuleLink('josradesistimiento', 'desistir', [], true),
            'josra_es_busqueda'  => false,
            'josra_layout'       => 'customer/page.tpl',
        ]);
        $this->setTemplate('module:josradesistimiento/views/templates/front/seguimiento_lista.tpl');
    }

    private function mostrarBusqueda(array $errores = [])
    {
        $this->context->smarty->assign([
            'josra_errores'    => $errores,
            'josra_referencia' => (string) Tools::getValue('josra_referencia', ''),
            'josra_email'      => (string) Tools::getValue('josra_email', ''),
            'josra_action_url' => $this->context->link->getModuleLink('josradesistimiento', 'seguimiento', [], true),
            'josra_token'      => Tools::getToken(false),
        ]);
        $this->setTemplate('module:josradesistimiento/views/templates/front/seguimiento_buscar.tpl');
    }

    private function procesarBusqueda()
    {
        $referencia = trim((string) Tools::getValue('josra_referencia', ''));
        $email = trim((string) Tools::getValue('josra_email', ''));

        if (Tools::getValue('token') !== Tools::getToken(false)) {
            $this->mostrarBusqueda([$this->t('La página ha caducado por seguridad. Vuelve a intentarlo.')]);

            return;
        }
        if ($referencia === '' || !Validate::isEmail($email)) {
            $this->mostrarBusqueda([$this->t('Indica la referencia del pedido y el email con el que compraste.')]);

            return;
        }

        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'josra_desistimiento`
             WHERE (`reference` = \'' . pSQL($referencia) . '\'' . (ctype_digit($referencia) ? ' OR `id_order` = ' . (int) $referencia : '') . ')
             AND LOWER(`email`) = \'' . pSQL(Tools::strtolower($email)) . '\'
             ORDER BY `fecha_solicitud` DESC'
        ) ?: [];

        if (empty($rows)) {
            $this->mostrarBusqueda([$this->t('No hay ninguna solicitud de desistimiento con esa referencia y ese email.')]);

            return;
        }
        if (count($rows) === 1) {
            Tools::redirect($this->module->getEnlaceSeguimiento($rows[0]));
        }

        $this->context->smarty->assign([
            'josra_solicitudes'  => $this->filasParaPlantilla($rows),
            'josra_url_desistir' => $this->context->link->getModuleLink('josradesistimiento', 'desistir', [], true),
            'josra_es_busqueda'  => true,
            'josra_layout'       => 'page.tpl',
        ]);
        $this->setTemplate('module:josradesistimiento/views/templates/front/seguimiento_lista.tpl');
    }

    private function mostrarSolicitud(array $mensajes = [])
    {
        $s = $this->cargarSolicitud();
        if (!$s) {
            $this->mostrarBusqueda([$this->t('El enlace no es válido o ha caducado. Busca tu solicitud con la referencia del pedido y tu email.')]);

            return;
        }
        $estados = $this->module->getEstados();

        // Línea de tiempo pública (sin notas internas)
        $pasos = [['fecha' => $s['fecha_solicitud'], 'texto' => $this->t('Solicitud recibida')]];
        if ($s['opcion_retencion'] === 'saldo' || $s['opcion_retencion'] === 'cambio') {
            $pasos[] = ['fecha' => null, 'texto' => sprintf($this->t('Has elegido: %s'), $this->module->getOpcionRetencionLabel($s['opcion_retencion']))];
        }
        foreach ([
            'fecha_aprobado'    => $this->t('Aprobada: ya puedes enviarnos los productos'),
            'fecha_recibido'    => $this->t('Hemos recibido los productos'),
            'fecha_reembolsado' => $this->t('Reembolso tramitado'),
            'fecha_rechazado'   => $this->t('Rechazada'),
            'fecha_cancelado'   => $this->t('Cancelada por ti'),
        ] as $campo => $texto) {
            if (!empty($s[$campo])) {
                $pasos[] = ['fecha' => $s[$campo], 'texto' => $texto];
            }
        }
        foreach ($pasos as &$p) {
            $p['fecha'] = $p['fecha'] ? $this->module->formatearFecha($p['fecha']) : '';
        }
        unset($p);

        $this->context->smarty->assign([
            'josra_mensajes'        => $mensajes,
            'josra_s'               => $s,
            'josra_estado_label'    => $this->module->getEstadoLabel($s['estado']),
            'josra_estado_clase'    => isset($estados[$s['estado']]) ? $estados[$s['estado']]['clase'] : 'default',
            'josra_motivo_label'    => $this->module->getMotivoLabel($s['motivo']),
            'josra_lineas'          => $this->module->getLineasSolicitud((int) $s['id_desistimiento']),
            'josra_num_fotos'       => count($this->module->getAdjuntosSolicitud((int) $s['id_desistimiento'])),
            'josra_pasos'           => $pasos,
            'josra_cancelable'      => in_array($s['estado'], ['pendiente', 'retenido'], true),
            'josra_direccion'       => Configuration::get('JOSRA_DESIST_DIRECCION_DEVOLUCION'),
            'josra_gastos'          => Configuration::get('JOSRA_DESIST_GASTOS_DEVOLUCION') ?: 'cliente',
            'josra_url_pdf'         => $this->context->link->getModuleLink('josradesistimiento', 'seguimiento', [
                'action' => 'pdf', 'id' => (int) $s['id_desistimiento'], 't' => $s['token'],
            ], true),
            'josra_action_url'      => $this->context->link->getModuleLink('josradesistimiento', 'seguimiento', [], true),
            'josra_token'           => Tools::getToken(false),
            'josra_url_lista'       => $this->context->link->getModuleLink('josradesistimiento', 'seguimiento', [], true),
        ]);
        $this->setTemplate('module:josradesistimiento/views/templates/front/seguimiento_ver.tpl');
    }

    private function procesarCancelacion()
    {
        $s = $this->cargarSolicitud();
        if (!$s) {
            $this->mostrarBusqueda([$this->t('El enlace no es válido. Busca tu solicitud con la referencia del pedido y tu email.')]);

            return;
        }
        if (Tools::getValue('token') !== Tools::getToken(false)) {
            $this->mostrarSolicitud([['tipo' => 'danger', 'texto' => $this->t('La página ha caducado por seguridad. Vuelve a pulsar el botón.')]]);

            return;
        }
        if (!in_array($s['estado'], ['pendiente', 'retenido'], true)) {
            $this->mostrarSolicitud([['tipo' => 'danger', 'texto' => $this->t('Esta solicitud ya no se puede cancelar desde aquí porque la tienda ya la ha tramitado. Escríbenos si necesitas cambiar algo.')]]);

            return;
        }

        $id = (int) $s['id_desistimiento'];
        Db::getInstance()->update('josra_desistimiento', [
            'estado'          => 'cancelado',
            'fecha_cancelado' => date('Y-m-d H:i:s'),
            'fecha_procesado' => date('Y-m-d H:i:s'),
        ], 'id_desistimiento = ' . $id);
        $this->module->addAuditoria($id, sprintf($this->t('Cancelada por el cliente desde la web (IP %s).'), Tools::getRemoteAddr()));
        $this->module->restaurarEstadoPedido((int) $s['id_order']);
        $this->module->enviarAvisoComercio($id, 'desistimiento_cancelado');

        $this->mostrarSolicitud([['tipo' => 'success', 'texto' => $this->t('Has cancelado la solicitud. El pedido sigue siendo tuyo como hasta ahora.')]]);
    }
}
