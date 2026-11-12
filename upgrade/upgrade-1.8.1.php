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
 * Upgrade to version 1.8.1
 * Summary: version bump only, no schema or configuration changes. Idempotent.
 */
function upgrade_module_1_8_1(Module $module): bool
{
    return true;
}
