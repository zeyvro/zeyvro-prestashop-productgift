<?php
/**
 * Zeyvro PrestaShop Module
 *
 * @author    Zeyvro <admin@zeyvro.com>
 * @copyright 2026 Zeyvro
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * 0.1.3: hooks de la confirmación del pedido y del correo de pedido. Sin cambios de esquema.
 *
 * @param Zeyvro_Productgift $module
 *
 * @return bool
 */
function upgrade_module_0_1_3($module)
{
    $ok = true;
    foreach (['actionPresentOrder', 'actionPaymentModuleProductVarTplAfter', 'actionEmailSendBefore'] as $hook) {
        $ok = (bool) $module->registerHook($hook) && $ok;
    }
    if (method_exists($module, 'clearAllCaches')) {
        $module->clearAllCaches();
    }

    return $ok;
}
