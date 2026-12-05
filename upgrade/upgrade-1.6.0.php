<?php
/**
 * 1.6.0: posición del botón del pie, aviso de portes en el checkout y
 * reparación de los textos guardados con barras y "\r\n" de más.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_6_0($module)
{
    $module->installConfiguration();
    $module->repararTextosGuardados();
    $module->registerHooks();

    return $module->getUpdater()->registerHooks();
}
