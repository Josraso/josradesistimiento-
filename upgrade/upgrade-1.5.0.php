<?php
/**
 * 1.5.0: aviso de desistimiento en la ficha de producto, estados de "entregado",
 * formulario modelo e información en el correo de confirmación del pedido.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

function upgrade_module_1_5_0($module)
{
    // Configuración nueva sin pisar la existente (la posición del aviso
    // respeta si antes se mostraba o no el botón en la ficha de producto)
    $module->installConfiguration();
    $module->registerHooks();

    // El alias antiguo de 1.7 ya no pinta nada: se quita para no duplicar
    if ($module->isRegisteredInHook('displayProductButtons')) {
        $module->unregisterHook('displayProductButtons');
    }

    return $module->getUpdater()->registerHooks();
}
