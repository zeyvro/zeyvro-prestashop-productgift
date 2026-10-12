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
 * stock y factura los hace el núcleo; el módulo gestiona las reglas, pinta el aviso
 * «🎁 REGALO» en la ficha y hace que el carrito muestre el regalo como regalo.
 */
class Zeyvro_Productgift extends Module
{
    use ZeyvroModuleTrait;

    // ── Base común: constantes de identidad ──────────────────────────────────
    public const ZV_TAB_CLASS = 'AdminZeyvroProductgift';
    public const ZV_TAB_NAME = 'Product Gift';       // visible name in BO sidebar
    public const ZV_TAB_ICON = 'card_giftcard';      // Material Design icon
    public const ZV_ADS_VARIANT = 'free';              // 'free' | 'paid'
    public const ZV_LICENSE_TYPE = 'free';             // 'free' | 'paid' | 'addons' — the build stamps the license header + LICENSE
    public const ZV_SCHEMA_TABV = 'A';               // bump only when tab structure changes
    public const ZV_SCHEMA_KEY = 'ZEYVROPRODUCTGIFT_TABV';
    /** delete_url de la línea de una regla del módulo (front.css oculta ese enlace). */
    public const GIFT_RULE_ANCHOR = '#zv-productgift';

    public const ZV_HOOKS = ['displayUnderProductVariants', 'actionFrontControllerSetMedia', 'actionPresentCart'];

    public function __construct()
    {
        $this->name = 'zeyvro_productgift';
        $this->tab = 'promotions';
        $this->version = '0.1.2';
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
     * CSS solo donde hace falta: fichas con regalo (el bloque) y páginas con un carrito que lleva
     * un regalo del módulo (ocultar el «quitar» de su regla). Con CCC se funde en la hoja del
     * tema: cero peticiones extra.
     */
    public function hookActionFrontControllerSetMedia($params): void
    {
        try {
            $controller = $this->context->controller;
            if (!$this->zvNeedsFrontCss($controller)) {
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
     * @param mixed $controller
     */
    private function zvNeedsFrontCss($controller): bool
    {
        if (isset($controller->php_self) && $controller->php_self === 'product') {
            $idProduct = (int) Tools::getValue('id_product');
            if ($idProduct > 0 && ZeyvroProductgiftRow::getActiveForProduct($idProduct, (int) $this->context->shop->id)) {
                return true;
            }
        }
        $cart = $this->context->cart;

        return $cart instanceof Cart && $cart->id && self::cartHasModuleGift((int) $cart->id);
    }

    /**
     * Carrito con regalos de este módulo, en cualquier sitio donde se presente (página del carrito,
     * carrito desplegable, checkout del núcleo o de un módulo): el producto regalado no se pinta
     * como una línea de producto; se queda en la línea de su regla («🎁 REGALO: <nombre>», sin
     * importe y sin botón de quitar). Para que cuadre con el total, el subtotal de productos y el
     * de descuentos dejan de contar el regalo (su precio y su descuento son el mismo importe).
     * El carrito y el pedido reales no cambian: solo cambia lo que se pinta.
     */
    public function hookActionPresentCart($params): void
    {
        if (!isset($params['presentedCart'])
            || !$params['presentedCart'] instanceof \PrestaShop\PrestaShop\Adapter\Presenter\Cart\CartLazyArray
        ) {
            return;
        }
        try {
            $presented = $params['presentedCart'];
            $class = new ReflectionClass($presented);
            $cart = self::zvReadProperty($class, $presented, 'cart');
            if (!$cart instanceof Cart || !$cart->id) {
                return;
            }
            $gifts = self::getModuleGiftRules($cart);
            if (!$gifts) {
                return;
            }
            $presenter = self::zvReadProperty($class, $presented, 'cartPresenter');
            if (!$presenter instanceof \PrestaShop\PrestaShop\Adapter\Presenter\Cart\CartPresenter) {
                $presenter = new \PrestaShop\PrestaShop\Adapter\Presenter\Cart\CartPresenter();
            }
            if (!self::zvReadProperty($class, $presented, 'shouldSeparateGifts')) {
                // Solo con los regalos separados se distingue la unidad regalada de la comprada.
                // La llamada anidada vuelve a pasar por este hook, ya separada, y la deja lista.
                $params['presentedCart'] = $presenter->present($cart, true);

                return;
            }
            $this->zvMoveGiftsToRules($presented, $presenter, $gifts);
        } catch (ReflectionException $e) {
            // Otra versión del núcleo sin esas propiedades: el carrito se queda como lo da el núcleo.
        } catch (Throwable $t) {
            $this->zvLog('zeyvro_productgift presentCart: ' . $t->getMessage(), 3);
        }
    }

    /**
     * Quita del carrito presentado (con regalos separados) la unidad que regala cada regla del
     * módulo y la anota en la línea de la regla.
     *
     * @param array<int, array{id_product: int, id_product_attribute: int, wt: float, te: float}> $gifts
     */
    private function zvMoveGiftsToRules(
        \PrestaShop\PrestaShop\Adapter\Presenter\Cart\CartLazyArray $presented,
        \PrestaShop\PrestaShop\Adapter\Presenter\Cart\CartPresenter $presenter,
        array $gifts
    ): void {
        $withTax = $presenter->includeTaxes();
        $products = $presented['products'];
        $names = [];
        $amount = 0.0;
        $units = 0;
        foreach ($gifts as $idCartRule => $gift) {
            foreach ($products as $key => $product) {
                if (empty($product['is_gift'])
                    || (int) $product['id_product'] !== $gift['id_product']
                    || (int) $product['id_product_attribute'] !== $gift['id_product_attribute']
                ) {
                    continue;
                }
                $names[$idCartRule] = (string) $product['name'];
                $amount += $withTax ? $gift['wt'] : $gift['te'];
                ++$units;
                // Cada regla regala una unidad: si dos reglas regalan lo mismo, la línea lleva 2.
                if ((int) $product['quantity'] > 1) {
                    $products[$key]['quantity'] = (int) $product['quantity'] - 1;
                } else {
                    unset($products[$key]);
                }
                break;
            }
        }
        if (!$names) {
            return;
        }
        $formatter = new \PrestaShop\PrestaShop\Adapter\Product\PriceFormatter();
        $presented->offsetSet('products', array_values($products), true);

        $subtotals = $presented['subtotals'];
        if (isset($subtotals['products']['amount'])) {
            $subtotals['products']['amount'] = max(0.0, (float) $subtotals['products']['amount'] - $amount);
            $subtotals['products']['value'] = $formatter->format($subtotals['products']['amount']);
        }
        if (!empty($subtotals['discounts']['amount'])) {
            $rest = (float) $subtotals['discounts']['amount'] - $amount;
            if ($rest < 0.005) {
                $subtotals['discounts'] = null;
            } else {
                $subtotals['discounts']['amount'] = $rest;
                $subtotals['discounts']['value'] = $formatter->format($rest);
            }
        }
        $presented->offsetSet('subtotals', $subtotals, true);

        $count = max(0, (int) $presented['products_count'] - $units);
        $presented->offsetSet('products_count', $count, true);
        $translator = $this->context->getTranslator();
        $presented->offsetSet(
            'summary_string',
            $count === 1
                ? $translator->trans('1 item', [], 'Shop.Theme.Checkout')
                : $translator->trans('%count% items', ['%count%' => $count], 'Shop.Theme.Checkout'),
            true
        );

        $vouchers = $presented['vouchers'];
        if (!empty($vouchers['added']) && is_array($vouchers['added'])) {
            $label = '🎁 ' . $this->l('GIFT') . ': ';
            foreach ($vouchers['added'] as $key => $voucher) {
                $idCartRule = (int) ($voucher['id_cart_rule'] ?? 0);
                if (!isset($names[$idCartRule])) {
                    continue;
                }
                $vouchers['added'][$key]['name'] = $label . $names[$idCartRule];
                $vouchers['added'][$key]['reduction_formatted'] = '';
                $vouchers['added'][$key]['code'] = '';
                // Sin enlace de quitar: los temas que lo pintan siempre lo ven oculto por front.css.
                $vouchers['added'][$key]['delete_url'] = self::GIFT_RULE_ANCHOR;
            }
            $presented->offsetSet('vouchers', $vouchers, true);
        }
    }

    /**
     * Reglas de este módulo aplicadas al carrito, con el producto que regalan y su importe.
     *
     * @return array<int, array{id_product: int, id_product_attribute: int, wt: float, te: float}>
     */
    private static function getModuleGiftRules(Cart $cart): array
    {
        $own = Db::getInstance()->executeS(
            'SELECT ccr.`id_cart_rule` FROM `' . _DB_PREFIX_ . 'cart_cart_rule` ccr
             INNER JOIN `' . _DB_PREFIX_ . 'zeyvro_productgift_rule` r ON (r.`id_cart_rule` = ccr.`id_cart_rule`)
             WHERE ccr.`id_cart` = ' . (int) $cart->id
        );
        if (!$own) {
            return [];
        }
        $own = array_flip(array_map('intval', array_column($own, 'id_cart_rule')));
        $gifts = [];
        foreach ($cart->getCartRules(CartRule::FILTER_ACTION_GIFT) as $row) {
            $idCartRule = (int) $row['id_cart_rule'];
            if (!isset($own[$idCartRule]) || (int) $row['gift_product'] <= 0) {
                continue;
            }
            $gifts[$idCartRule] = [
                'id_product' => (int) $row['gift_product'],
                'id_product_attribute' => (int) $row['gift_product_attribute'],
                'wt' => (float) $row['value_real'],
                'te' => (float) $row['value_tax_exc'],
            ];
        }

        return $gifts;
    }

    /**
     * true si el carrito lleva alguna regla de carrito creada por este módulo.
     */
    private static function cartHasModuleGift(int $idCart): bool
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT ccr.`id_cart_rule` FROM `' . _DB_PREFIX_ . 'cart_cart_rule` ccr
             INNER JOIN `' . _DB_PREFIX_ . 'zeyvro_productgift_rule` r ON (r.`id_cart_rule` = ccr.`id_cart_rule`)
             WHERE ccr.`id_cart` = ' . (int) $idCart
        );
    }

    /**
     * @return mixed
     *
     * @throws ReflectionException
     */
    private static function zvReadProperty(ReflectionClass $class, object $object, string $name)
    {
        $property = $class->getProperty($name);
        $property->setAccessible(true);

        return $property->getValue($object);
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
            $cover = Product::getCover((int) $gift->id);
            $idImage = (int) ($cover['id_image'] ?? 0);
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
