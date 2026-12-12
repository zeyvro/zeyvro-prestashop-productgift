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
 * v1.8.2 - Aviso de instalacion con dominio (lista 1, tarea #670): al actualizar se avisa a zeyvro.com con el
 * dominio y las versiones (sin correo ni nombre de tienda). No migra base de datos, hooks ni configuracion.
 * Nunca hace fallar la actualizacion. Idempotente.
 */
function upgrade_module_1_8_2($module)
{
    try {
        if (!class_exists('ZeyvroPhoneHome', false)) {
            require_once dirname(__DIR__) . '/classes/ZeyvroPhoneHome.php';
        }
        (new ZeyvroPhoneHome($module))->sendInstallNotice('upgrade');
    } catch (Throwable $e) {
        // Sin red o sin cURL: la actualizacion sigue.
    }

    return true;
}
