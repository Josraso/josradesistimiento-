<?php
/**
 * Controlador front: tarea programada diaria.
 * Avisa al comercio de las solicitudes cuyo plazo de reembolso vence en 3 días
 * o ya ha vencido. Se protege con la clave de la URL (sin sesión ni CSRF).
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

class JosradesistimientoCronModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function initContent()
    {
        header('Content-Type: application/json; charset=utf-8');

        $token = (string) Tools::getValue('token');
        $configurado = (string) Configuration::get('JOSRA_DESIST_CRON_TOKEN');

        if ($configurado === '' || $token === '' || !hash_equals($configurado, $token)) {
            header('HTTP/1.1 403 Forbidden');
            echo json_encode(['ok' => false, 'error' => 'La clave de la URL no es correcta. Cópiala de nuevo desde la configuración del módulo.']);
            exit;
        }

        $resultado = $this->module->ejecutarCron();
        $resultado['fecha'] = date('d/m/Y H:i:s');

        echo json_encode($resultado);
        exit;
    }
}
