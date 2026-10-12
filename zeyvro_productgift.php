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

require_once dirname(__FILE__) . '/classes/ZeyvroModuleTrait.php';
require_once dirname(__FILE__) . '/classes/ZeyvroProductgiftRow.php';

/**
 * Regalo con producto: cada fila del BO (producto origen → producto regalo) se convierte en
 * reglas de carrito NATIVAS de PrestaShop (sin código, acción «regalar producto»). Carrito,
 * stock y factura los hace el núcleo; el módulo solo gestiona las reglas y pinta el aviso
 * «🎁 REGALO» en la ficha.
 */
class Zeyvro_Productgift extends Module
{
    use ZeyvroModuleTrait;

    // ── Base común: constantes de identidad ──────────────────────────────────
    public const ZV_TAB_CLASS = 'AdminZeyvroProductgift';
    public const ZV_TAB_NAME = 'Product Gift';       // visible name in BO sidebar
    public const ZV_TAB_ICON = 'card_giftcard';      // Material Design icon
    public const ZV_ADS_VARIANT = 'free';              // 'free' | 'paid'
    public const ZV_LICENSE_TYPE = 'free';             // 'free' | 'paid' | 'addons' — build injects @license + LICENSE
    public const ZV_SCHEMA_TABV = 'A';               // bump only when tab structure changes
    public const ZV_SCHEMA_KEY = 'ZEYVROPRODUCTGIFT_TABV';
    public const ZV_HOOKS = ['displayUnderProductVariants', 'actionFrontControllerSetMedia'];

    public function __construct()
    {
        $this->name = 'zeyvro_productgift';
        $this->tab = 'pricing_promotion';
        $this->version = '0.1.0';
        $this->author = 'Zeyvro';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.2.0', 'max' => '8.99.99'];
        $this->bootstrap = true;

        parent::__construct();

        $this->displayName = $this->l('Zeyvro Product Gift');
        $this->description = $this->l('Give a free product with another product or pack, using native PrestaShop cart rules.');

        // §7.1 — Auto-upgrade when uploading a new ZIP via BO
        if (defined('_PS_ADMIN_DIR_') && !defined('ZEYVROPRODUCTGIFT_UPGRADING')) {
            $this->runAutoUpgrade();
        }
    }

    /* =====================================================================
     * INSTALL / UNINSTALL
     * =================================================================== */

    public function install(): bool
    {
        if (!parent::install()
            || !$this->installBase()         // trait: hook auto-repair + ensureTabs + clearAllCaches
            || !$this->installSql()
        ) {
            return false;
        }
        foreach (self::ZV_HOOKS as $hook) {
            if (!$this->registerHook($hook)) {
                return false;
            }
        }
        Configuration::updateValue('ZEYVROPRODUCTGIFT_VERSION', $this->version);
        // Reinstalación: las filas sobreviven al uninstall; sus reglas se reactivan aquí.
        ZeyvroProductgiftRow::resyncAll();

        return true;
    }

    public function uninstall(): bool
    {
        // PRESERVATIVE: tables and config survive uninstall.
        // Las reglas de carrito del módulo se DESACTIVAN (no se borran): sin módulo no hay
        // panel para gestionarlas y seguirían regalando. Pedidos hechos: intactos.
        ZeyvroProductgiftRow::disableAllCartRules();
        $this->uninstallBase();             // trait: zvUninstallTab + unregister auto-repair
        foreach (self::ZV_HOOKS as $hook) {
            $this->unregisterHook($hook);
        }

        return parent::uninstall();
    }

    private function installSql(): bool
    {
        $db = Db::getInstance();

        return $db->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'zeyvro_productgift` (
                `id_zeyvro_productgift` INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_shop` INT(11) UNSIGNED NOT NULL DEFAULT 1,
                `id_product` INT(11) UNSIGNED NOT NULL,
                `id_product_attribute` INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `id_gift_product` INT(11) UNSIGNED NOT NULL,
                `id_gift_attribute` INT(11) UNSIGNED NOT NULL DEFAULT 0,
                `quantity` INT(11) UNSIGNED NOT NULL DEFAULT 1,
                `active` TINYINT(1) UNSIGNED NOT NULL DEFAULT 1,
                `date_add` DATETIME NOT NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_zeyvro_productgift`),
                KEY `idx_origin` (`id_shop`, `id_product`, `active`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4')
            && $db->execute('CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'zeyvro_productgift_rule` (
                `id_cart_rule` INT(11) UNSIGNED NOT NULL,
                `id_zeyvro_productgift` INT(11) UNSIGNED NOT NULL,
                PRIMARY KEY (`id_cart_rule`),
                KEY `idx_gift` (`id_zeyvro_productgift`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    }

    public function getContent()
    {
        // Redirect to the admin controller panel
        Tools::redirectAdmin(
            $this->context->link->getAdminLink('AdminZeyvroProductgift')
        );
    }

    /* =====================================================================
     * HOOKS (front)
     * =================================================================== */

    /**
     * CSS del bloque solo en fichas que tienen regalo (con CCC se funde en la hoja del tema:
     * cero peticiones extra).
     */
    public function hookActionFrontControllerSetMedia($params): void
    {
        try {
            $controller = $this->context->controller;
            if (!isset($controller->php_self) || $controller->php_self !== 'product') {
                return;
            }
            $idProduct = (int) Tools::getValue('id_product');
            if ($idProduct <= 0 || !ZeyvroProductgiftRow::getActiveForProduct($idProduct, (int) $this->context->shop->id)) {
                return;
            }
            $controller->registerStylesheet(
                'module-zeyvro-productgift',
                'modules/' . $this->name . '/views/css/front.css',
                ['media' => 'all', 'priority' => 200]
            );
        } catch (Throwable $t) {
            $this->zvLog('zeyvro_productgift setMedia: ' . $t->getMessage(), 3);
        }
    }

    /**
     * Bloque «🎁 REGALO» en la ficha. Panda pinta este hook al final del bloque de
     * variantes, que es lo más cercano por encima del botón «Añadir al carrito»
     * (entre la lista del pack y el botón no hay ningún hook). Sin parámetros: el
     * producto se lee de la variable Smarty «product» de la ficha.
     */
    public function hookDisplayUnderProductVariants($params): string
    {
        try {
            [$idProduct, $idAttribute] = $this->getCurrentProduct($params);
            if ($idProduct <= 0) {
                return '';
            }
            $items = $this->getVisibleGifts($idProduct, $idAttribute);
            if (!$items) {
                return '';
            }
            $this->context->smarty->assign(['zv_pgift_items' => $items]);

            return $this->fetch('module:' . $this->name . '/views/templates/hook/gift.tpl');
        } catch (Throwable $t) {
            $this->zvLog('zeyvro_productgift display: ' . $t->getMessage(), 3);

            return '';
        }
    }

    /**
     * @return array{0: int, 1: int} [id_product, id_product_attribute]
     */
    private function getCurrentProduct($params): array
    {
        $product = (is_array($params) && isset($params['product'])) ? $params['product'] : null;
        if ($product === null) {
            $product = $this->context->smarty->getTemplateVars('product');
        }
        $idProduct = 0;
        $idAttribute = 0;
        if (is_array($product) || $product instanceof ArrayAccess) {
            $idProduct = isset($product['id_product']) ? (int) $product['id_product'] : 0;
            $idAttribute = isset($product['id_product_attribute']) ? (int) $product['id_product_attribute'] : 0;
        } elseif ($product instanceof Product) {
            $idProduct = (int) $product->id;
        }
        if ($idProduct <= 0) {
            $idProduct = (int) Tools::getValue('id_product');
            $idAttribute = (int) Tools::getValue('id_product_attribute');
        }

        return [$idProduct, $idAttribute];
    }

    /**
     * Regalos activos del producto que se pueden mostrar: regalo activo y con stock
     * (si el regalo no tiene stock, el bloque no sale).
     *
     * @return array<int, array<string, mixed>>
     */
    private function getVisibleGifts(int $idProduct, int $idAttribute): array
    {
        $idShop = (int) $this->context->shop->id;
        $idLang = (int) $this->context->language->id;
        $stockManagement = (bool) Configuration::get('PS_STOCK_MANAGEMENT');
        $imageType = $this->getImageType();
        $items = [];
        foreach (ZeyvroProductgiftRow::getActiveForProduct($idProduct, $idShop) as $row) {
            $rowAttribute = (int) $row['id_product_attribute'];
            if ($rowAttribute > 0 && $rowAttribute !== $idAttribute) {
                continue;
            }
            $idGift = (int) $row['id_gift_product'];
            $idGiftAttribute = (int) $row['id_gift_attribute'];
            $gift = new Product($idGift, false, $idLang, $idShop);
            if (!Validate::isLoadedObject($gift) || !$gift->active) {
                continue;
            }
            if ($stockManagement
                && (int) StockAvailable::getQuantityAvailableByProduct($idGift, $idGiftAttribute, $idShop) < 1
            ) {
                continue;
            }
            $name = (string) Product::getProductName($idGift, $idGiftAttribute ?: null, $idLang);
            $items[] = [
                'name' => $name,
                'quantity' => max(1, (int) $row['quantity']),
                'image' => $this->getGiftImage($gift, $idGiftAttribute, $imageType),
            ];
        }

        return $items;
    }

    /**
     * @return array{name: string, width: int, height: int}
     */
    private function getImageType(): array
    {
        foreach (['small_default', 'cart_default', 'home_default'] as $name) {
            $type = ImageType::getByNameNType($name, 'products');
            if (is_array($type) && !empty($type['name'])) {
                return ['name' => (string) $type['name'], 'width' => (int) $type['width'], 'height' => (int) $type['height']];
            }
        }

        return ['name' => '', 'width' => 0, 'height' => 0];
    }

    /**
     * @param array{name: string, width: int, height: int} $imageType
     *
     * @return array{url: string, width: int, height: int}|null
     */
    private function getGiftImage(Product $gift, int $idGiftAttribute, array $imageType): ?array
    {
        if ($imageType['name'] === '') {
            return null;
        }
        $idImage = 0;
        if ($idGiftAttribute > 0) {
            $idImage = (int) Db::getInstance()->getValue(
                'SELECT pai.`id_image` FROM `' . _DB_PREFIX_ . 'product_attribute_image` pai
                 INNER JOIN `' . _DB_PREFIX_ . 'image` i ON (i.`id_image` = pai.`id_image`)
                 WHERE pai.`id_product_attribute` = ' . (int) $idGiftAttribute . '
                 ORDER BY i.`position` ASC'
            );
        }
        if ($idImage <= 0) {
            $cover = Image::getCover((int) $gift->id);
            $idImage = is_array($cover) ? (int) $cover['id_image'] : 0;
        }
        if ($idImage <= 0) {
            return null;
        }
        $linkRewrite = is_array($gift->link_rewrite) ? (string) reset($gift->link_rewrite) : (string) $gift->link_rewrite;

        return [
            'url' => (string) $this->context->link->getImageLink($linkRewrite, (string) $idImage, $imageType['name']),
            'width' => $imageType['width'],
            'height' => $imageType['height'],
        ];
    }

    /* =====================================================================
     * AUTO-UPGRADE §7.1
     * Do NOT modify — identical in all Zeyvro modules
     * =================================================================== */

    private function runAutoUpgrade(): void
    {
        // v1.0.1 — En la gestión de módulos del BO (subir el ZIP, «Actualizar»…) el core ya ejecuta él mismo los
        // upgrade/*.php. Adelantarlos aquí hace que PS 9.1 los vea duplicados (Module::runUpgradeModule) y responda
        // status=false aunque la actualización se haya hecho. En el resto de peticiones del BO sigue igual: PS 9.0.0
        // no aplica los upgrade/*.php al subir el ZIP y es esto lo que lo cubre.
        if (self::isModuleManagerRequest()) {
            return;
        }

        try {
            // v1.0.2 — Manda la versión que PrestaShop da por instalada (ps_module.version). La clave
            // ZEYVROPRODUCTGIFT_VERSION solo se usa si esa falta: se queda tras desinstalar y engañaba al auto-upgrade.
            $installed = (string) Db::getInstance()->getValue(
                'SELECT `version` FROM `' . _DB_PREFIX_ . 'module`
                 WHERE `name` = "zeyvro_productgift"'
            );
            if (!$installed || !preg_match('/^\d+\.\d+\.\d+$/', $installed)) {
                $installed = (string) Configuration::get('ZEYVROPRODUCTGIFT_VERSION');
            }
            if (!$installed || !preg_match('/^\d+\.\d+\.\d+$/', $installed)) {
                return;
            }
            $xmlPath = dirname(__FILE__) . '/config.xml';
            if (!file_exists($xmlPath)) {
                return;
            }
            $xml = @simplexml_load_file($xmlPath);
            if (!$xml) {
                return;
            }
            $target = (string) $xml->version;
            if (!preg_match('/^\d+\.\d+\.\d+$/', $target)) {
                return;
            }
            if (version_compare($installed, $target, '>=')) {
                return;
            }
            define('ZEYVROPRODUCTGIFT_UPGRADING', true);
            $scripts = glob(dirname(__FILE__) . '/upgrade/upgrade-*.php');
            if ($scripts) {
                usort($scripts, function ($a, $b) {
                    $va = preg_replace('/.*upgrade-(.+)\.php$/', '$1', $a);
                    $vb = preg_replace('/.*upgrade-(.+)\.php$/', '$1', $b);

                    return version_compare($va, $vb);
                });
                foreach ($scripts as $script) {
                    $sv = preg_replace('/.*upgrade-(.+)\.php$/', '$1', $script);
                    if (version_compare($sv, $installed, '>') && version_compare($sv, $target, '<=')) {
                        include_once $script;
                        $fn = 'upgrade_module_' . str_replace('.', '_', $sv);
                        if (function_exists($fn) && !$fn($this)) {
                            $this->zvLog('zeyvro_productgift: upgrade script ' . $sv . ' failed', 3);

                            return;
                        }
                    }
                }
            }
            Configuration::updateValue('ZEYVROPRODUCTGIFT_VERSION', $target);
            Db::getInstance()->execute(
                'UPDATE `' . _DB_PREFIX_ . 'module` SET `version` = "' . pSQL($target) . '"
                 WHERE `name` = "zeyvro_productgift"'
            );
            $this->ensureTabs();
            $this->clearAllCaches();
        } catch (Exception $e) {
            $this->zvLog('zeyvro_productgift auto-upgrade error: ' . $e->getMessage(), 3);
        }
    }

    /**
     * true = la petición actual es la gestión de módulos del BO (rutas Symfony /improve/modules/…:
     * admin_module_import, admin_module_manage_action, admin_module_manage_update_all…), donde
     * ModuleManager ya ejecuta los upgrade/*.php.
     */
    private static function isModuleManagerRequest(): bool
    {
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';

        return strpos($uri, '/improve/modules/') !== false;
    }
}
