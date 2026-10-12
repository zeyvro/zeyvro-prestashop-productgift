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
 * 0.1.5: views/js/front.js cambiado (repintado con setTimeout). Sin hooks ni esquema nuevos:
 * solo limpia cachés para que CCC recoja el fichero.
 *
 * @param Zeyvro_Productgift $module
 *
 * @return bool
 */
function upgrade_module_0_1_5($module)
{
    if (method_exists($module, 'clearAllCaches')) {
        $module->clearAllCaches();
    }

    return true;
}
