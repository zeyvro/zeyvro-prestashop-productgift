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
 * 0.1.7: pegatina «REGALO» del tema Panda (ststickers) con su mapa por producto, insignia nativa de
 * respaldo (hook actionProductFlagsModifier), icono más grande en la ficha, traducciones FR/PL y
 * referencia/EAN en los desplegables del BO. Sin cambios de esquema propio.
 *
 * @param Zeyvro_Productgift $module
 *
 * @return bool
 */
function upgrade_module_0_1_7($module)
{
    if (!class_exists('ZeyvroProductgiftSticker')) {
        require_once dirname(__FILE__) . '/../classes/ZeyvroProductgiftSticker.php';
    }
    if (!$module->isRegisteredInHook('actionProductFlagsModifier')
        && !$module->registerHook('actionProductFlagsModifier')
    ) {
        return false;
    }
    // Crea o reutiliza la pegatina (solo si ststickers está instalado y activo) y sincroniza su mapa.
    if (!ZeyvroProductgiftSticker::install()) {
        return false;
    }
    if (method_exists($module, 'clearAllCaches')) {
        $module->clearAllCaches();
    }

    return true;
}
