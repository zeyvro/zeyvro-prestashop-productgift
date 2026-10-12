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
 * 0.1.6: cambia classes/ZeyvroProductgiftRow.php (las reglas desactivadas o borradas salen de los
 * carritos abiertos). Sin hooks ni esquema nuevos: solo limpia cachés.
 *
 * @param Zeyvro_Productgift $module
 *
 * @return bool
 */
function upgrade_module_0_1_6($module)
{
    if (method_exists($module, 'clearAllCaches')) {
        $module->clearAllCaches();
    }

    return true;
}
