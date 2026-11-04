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
 * Upgrade to version 0.1.8
 * Summary: no schema or configuration changes (PHP and template only). Idempotent.
 */
function upgrade_module_0_1_8(Module $module): bool
{
    return true;
}
