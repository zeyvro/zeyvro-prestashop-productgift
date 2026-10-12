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
 * 0.1.2: hook actionPresentCart (el carrito muestra el regalo como regalo). Sin cambios de esquema.
 *
 * @param Zeyvro_Productgift $module
 *
 * @return bool
 */
function upgrade_module_0_1_2($module)
{
    $ok = (bool) $module->registerHook('actionPresentCart');
    if (method_exists($module, 'clearAllCaches')) {
        $module->clearAllCaches();
    }

    return $ok;
}
