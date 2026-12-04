<?php
/**
 * 1.4.0: desistimiento por productos, fotos, fecha real de entrega, plazos de
 * reembolso, consulta y cancelación por el cliente, correos de decisión y
 * servidor de actualizaciones.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_4_0($module)
{
    // Tablas nuevas y columnas que falten (no toca los datos existentes)
    $ok = $module->installSql();

    // Configuración nueva sin pisar la del comercio
    $module->installConfiguration();

    // El plazo mínimo legal es 14 días
    if ((int) Configuration::get('JOSRA_DESIST_DIAS') < 14) {
        Configuration::updateValue('JOSRA_DESIST_DIAS', 14);
    }

    // fecha_limite pasa a ser el plazo legal de reembolso: 14 días desde la solicitud
    Db::getInstance()->execute(
        'UPDATE `' . _DB_PREFIX_ . 'josra_desistimiento`
         SET `fecha_limite` = DATE_ADD(`fecha_solicitud`, INTERVAL ' . max(1, (int) Configuration::get('JOSRA_DESIST_SLA_REEMBOLSO')) . ' DAY),
             `recordatorio_enviado` = 0
         WHERE `estado` NOT IN (\'rechazado\', \'completado\', \'cancelado\', \'expirado\')'
    );

    // Las solicitudes "expiradas" por la tarea antigua vuelven a estar abiertas:
    // el derecho del cliente no caduca porque la tienda no responda
    Db::getInstance()->execute(
        'UPDATE `' . _DB_PREFIX_ . 'josra_desistimiento` SET `estado` = \'pendiente\'
         WHERE `estado` = \'expirado\' AND `reembolsado` = 0'
    );

    // Solicitudes antiguas sin clave para el enlace de seguimiento
    $sinToken = Db::getInstance()->executeS(
        'SELECT `id_desistimiento` FROM `' . _DB_PREFIX_ . 'josra_desistimiento` WHERE `token` = \'\''
    );
    foreach ($sinToken ?: [] as $row) {
        Db::getInstance()->update('josra_desistimiento', ['token' => Tools::passwdGen(32)], 'id_desistimiento = ' . (int) $row['id_desistimiento']);
    }

    $module->registerHooks();

    return $module->getUpdater()->registerHooks() && $ok;
}
