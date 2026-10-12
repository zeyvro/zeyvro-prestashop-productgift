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
 * 0.1.4: views/js/front.js nuevo (foto del regalo en el sitio del precio). Sin hooks ni esquema nuevos:
 * solo limpia cachés para que CCC y Smarty recojan los ficheros.
 *
 * @param Zeyvro_Productgift $module
 *
 * @return bool
 */
function upgrade_module_0_1_4($module)
{
    if (method_exists($module, 'clearAllCaches')) {
        $module->clearAllCaches();
    }

    return true;
}
