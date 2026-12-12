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
require_once __DIR__ . '/classes/ZeyvroPhoneHome.php';

require_once dirname(__FILE__) . '/classes/ZeyvroModuleTrait.php';
require_once dirname(__FILE__) . '/classes/ZeyvroProductgiftRow.php';
require_once dirname(__FILE__) . '/classes/ZeyvroProductgiftSticker.php';

/**
 * Regalo con producto: cada fila del BO (producto origen → producto regalo) se convierte en
 * reglas de carrito NATIVAS de PrestaShop (sin código, acción «regalar producto»). Carrito,
 * stock y factura los hace el núcleo; el módulo gestiona las reglas, pinta el aviso
 * «🎁 REGALO» en la ficha y hace que carrito, confirmación y correo muestren el regalo como regalo.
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
    /** Marca invisible (U+2063) en el sitio del precio del regalo; views/js/front.js la cambia por su foto. */
    public const GIFT_PRICE_MARK = "\u{2063}";
    /** Lado, en px, de la foto del regalo en el sitio del precio (fijo: no mueve el layout). */
    public const GIFT_PRICE_IMG = 40;

    public const ZV_HOOKS = [
        'displayUnderProductVariants',
        'actionFrontControllerSetMedia',
        'actionPresentCart',
        'actionPresentOrder',
        'actionPaymentModuleProductVarTplAfter',
        'actionEmailSendBefore',
        'actionProductFlagsModifier',
    ];

    /** @var bool true mientras hookActionPresentOrder lee las líneas del pedido (el carrito va sin tocar) */
    private static $zvSkipCartPresent = false;
    /** @var array<int, array<string, array{id_product: int, id_product_attribute: int, units: int, wt: float, te: float}>> regalos por carrito, al montar el correo */
    private static $zvMailGiftsByCart = [];
    /** @var array<int, array<string, bool>> líneas del correo marcadas como regalo, por pedido */
    private static $zvMailMarked = [];
    /** @var array<int, array<int, bool>> productos origen con fila activa, por tienda (insignia nativa) */
    private static $zvFlagOrigins = [];

    public function __construct()
    {
        $this->name = 'zeyvro_productgift';
        $this->tab = 'advertising_marketing';
        $this->version = '1.8.2';
        $this->author = 'Zeyvro';
        $this->need_instance = 0;
        $this->ps_versions_compliancy = ['min' => '8.2.0', 'max' => '9.2.1'];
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
        // Pegatina «REGALO» de Panda (solo si ststickers está instalado y activo).
        ZeyvroProductgiftSticker::install();

        // lista 1 (#670): aviso con dominio y versiones; nunca hace fallar la instalación.
        (new ZeyvroPhoneHome($this, $this->context))->sendInstallNotice('install');

        return true;
    }

    public function uninstall(): bool
    {
        // PRESERVATIVE: tables and config survive uninstall.
        // Las reglas de carrito del módulo se DESACTIVAN (no se borran): sin módulo no hay
        // panel para gestionarlas y seguirían regalando. Pedidos hechos: intactos.
        ZeyvroProductgiftRow::disableAllCartRules();
        ZeyvroProductgiftSticker::disable();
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
     * CSS y JS solo donde hay regalo: fichas con regalo (el bloque, y el carrito desplegable al
     * añadir el producto), páginas con un carrito que lleva un regalo del módulo y la confirmación
     * o el detalle de un pedido con regalo. El JS cambia la marca del precio por la foto del regalo.
     * Con CCC ambos se funden en los ficheros del tema: cero peticiones extra.
     */
    public function hookActionFrontControllerSetMedia($params): void
    {
        try {
            $controller = $this->context->controller;
            $keys = $this->zvFrontGiftKeys($controller);
            if (!$keys) {
                return;
            }
            $controller->registerStylesheet(
                'module-zeyvro-productgift',
                'modules/' . $this->name . '/views/css/front.css',
                ['media' => 'all', 'priority' => 200]
            );
            $gifts = $this->zvFrontGiftData($keys);
            if ($gifts) {
                Media::addJsDef(['zvProductGift' => ['gifts' => $gifts]]);
                $controller->registerJavascript(
                    'module-zeyvro-productgift',
                    'modules/' . $this->name . '/views/js/front.js',
                    ['position' => 'bottom', 'priority' => 200]
                );
            }
        } catch (Throwable $t) {
            $this->zvLog('zeyvro_productgift setMedia: ' . $t->getMessage(), 3);
        }
    }

    /**
     * Regalos que puede pintar la página: los de la ficha (filas activas), los del carrito y los
     * del pedido de la confirmación o del detalle (solo si el pedido es del cliente).
     *
     * @param mixed $controller
     *
     * @return array<string, array{0: int, 1: int}> "producto-combinación" => [id_product, id_product_attribute]
     */
    private function zvFrontGiftKeys($controller): array
    {
        $keys = [];
        $page = isset($controller->php_self) ? (string) $controller->php_self : '';
        if ($page === 'product') {
            $idProduct = (int) Tools::getValue('id_product');
            if ($idProduct > 0) {
                foreach (ZeyvroProductgiftRow::getActiveForProduct($idProduct, (int) $this->context->shop->id) as $row) {
                    $keys[(int) $row['id_gift_product'] . '-' . (int) $row['id_gift_attribute']] = [(int) $row['id_gift_product'], (int) $row['id_gift_attribute']];
                }
            }
        }
        $cart = $this->context->cart;
        if ($cart instanceof Cart && $cart->id && self::cartHasModuleGift((int) $cart->id)) {
            foreach (self::getModuleGiftRules($cart) as $gift) {
                $keys[$gift['id_product'] . '-' . $gift['id_product_attribute']] = [$gift['id_product'], $gift['id_product_attribute']];
            }
        }
        if ($page === 'order-confirmation' || $page === 'order-detail') {
            $idOrder = (int) Tools::getValue('id_order');
            $customer = $this->context->customer;
            if ($idOrder > 0 && $customer instanceof Customer && $customer->id
                && (int) Db::getInstance()->getValue('SELECT `id_customer` FROM `' . _DB_PREFIX_ . 'orders` WHERE `id_order` = ' . $idOrder) === (int) $customer->id
            ) {
                foreach (self::getOrderGifts($idOrder) as $gift) {
                    $keys[$gift['id_product'] . '-' . $gift['id_product_attribute']] = [$gift['id_product'], $gift['id_product_attribute']];
                }
            }
        }

        return $keys;
    }

    /**
     * Datos de cada regalo para el JS: nombre del producto (para encontrar su línea), alt con la
     * combinación, foto de portada y tamaño fijo.
     *
     * @param array<string, array{0: int, 1: int}> $keys
     *
     * @return array<int, array{name: string, alt: string, img: string, w: int, h: int}>
     */
    private function zvFrontGiftData(array $keys): array
    {
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $imageType = $this->getImageType();
        $data = [];
        foreach ($keys as [$idProduct, $idAttribute]) {
            $gift = new Product($idProduct, false, $idLang, $idShop);
            if (!Validate::isLoadedObject($gift)) {
                continue;
            }
            $image = $this->getGiftImage($gift, $idAttribute, $imageType);
            $data[] = [
                'name' => (string) $gift->name,
                'alt' => (string) Product::getProductName($idProduct, $idAttribute ?: null, $idLang),
                'img' => $image === null ? '' : $image['url'],
                'w' => self::GIFT_PRICE_IMG,
                'h' => self::GIFT_PRICE_IMG,
            ];
        }

        return $data;
    }

    /**
     * Carrito con regalos de este módulo, en cualquier sitio donde se presente (página del carrito,
     * carrito desplegable, checkout del núcleo o de un módulo): el producto regalado no se pinta
     * como una línea de producto; se queda en la línea de su regla («REGALO: <nombre>», sin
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
        if (self::$zvSkipCartPresent) {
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
            $label = $this->l('GIFT') . ': ';
            foreach ($vouchers['added'] as $key => $voucher) {
                $idCartRule = (int) ($voucher['id_cart_rule'] ?? 0);
                if (!isset($names[$idCartRule])) {
                    continue;
                }
                $vouchers['added'][$key]['name'] = $label . $names[$idCartRule];
                $vouchers['added'][$key]['reduction_formatted'] = self::GIFT_PRICE_MARK;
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
     * Confirmación del pedido e historial del cliente (OrderPresenter): la línea del producto
     * regalado se queda, con su foto, pero sin precio; el subtotal de productos y el de descuentos
     * dejan de contar el regalo. El pedido real no cambia: solo cambia lo que se pinta.
     */
    public function hookActionPresentOrder($params): void
    {
        if (!isset($params['presentedOrder'])
            || !$params['presentedOrder'] instanceof \PrestaShop\PrestaShop\Adapter\Presenter\Order\OrderLazyArray
        ) {
            return;
        }
        try {
            $presented = $params['presentedOrder'];
            $order = self::zvReadProperty(new ReflectionClass($presented), $presented, 'order');
            if (!$order instanceof Order || !$order->id) {
                return;
            }
            $units = self::zvGiftUnits(self::getOrderGifts((int) $order->id));
            if (!$units) {
                return;
            }
            // Las líneas del pedido se cruzan con el carrito presentado para sacar la foto: con el
            // carrito tal cual (sin pasar por hookActionPresentCart), el regalo conserva la suya.
            self::$zvSkipCartPresent = true;
            try {
                $products = $presented['products'];
            } finally {
                self::$zvSkipCartPresent = false;
            }
            $withTax = (new \PrestaShop\PrestaShop\Adapter\Presenter\Cart\CartPresenter())->includeTaxes();
            $amount = 0.0;
            foreach ($products as $key => $product) {
                $k = (int) $product['product_id'] . '-' . (int) $product['product_attribute_id'];
                if (!isset($units[$k]) || (int) $product['product_quantity'] !== $units[$k]['units']) {
                    continue;
                }
                $products[$key]['price'] = self::GIFT_PRICE_MARK;
                $products[$key]['total'] = '';
                $products[$key]['unit_price_full'] = '';
                $products[$key]['zv_gift'] = true;
                $amount += $withTax ? $units[$k]['wt'] : $units[$k]['te'];
            }
            if ($amount <= 0) {
                return;
            }
            $presented->offsetSet('products', $products, true);

            $currency = Currency::getCurrencyInstance((int) $order->id_currency);
            $formatter = new \PrestaShop\PrestaShop\Adapter\Product\PriceFormatter();
            $subtotals = [];
            foreach ($presented['subtotals'] as $name => $subtotal) {
                $subtotals[$name] = $subtotal;
            }
            if (isset($subtotals['products']['amount'])) {
                $subtotals['products']['amount'] = max(0.0, (float) $subtotals['products']['amount'] - $amount);
                $subtotals['products']['value'] = $formatter->format($subtotals['products']['amount'], $currency);
            }
            if (!empty($subtotals['discounts']['amount'])) {
                $rest = (float) $subtotals['discounts']['amount'] - $amount;
                if ($rest < 0.005) {
                    $subtotals['discounts'] = ['type' => 'discount', 'label' => null, 'amount' => null, 'value' => ''];
                } else {
                    $subtotals['discounts']['amount'] = $rest;
                    $subtotals['discounts']['value'] = $formatter->format($rest, $currency);
                }
            }
            $presented->offsetSet('subtotals', $subtotals, true);
        } catch (ReflectionException $e) {
            // Otra versión del núcleo sin esa propiedad: la confirmación se queda como la da el núcleo.
        } catch (Throwable $t) {
            $this->zvLog('zeyvro_productgift presentOrder: ' . $t->getMessage(), 3);
        }
    }

    /**
     * Correo de confirmación, línea a línea: la del regalo va sin precio unitario y con una marca
     * en el importe, que hookActionEmailSendBefore cambia por la foto del regalo.
     */
    public function hookActionPaymentModuleProductVarTplAfter($params): void
    {
        try {
            if (!isset($params['product_var_tpl'], $params['order']) || !$params['order'] instanceof Order) {
                return;
            }
            $order = $params['order'];
            $idCart = (int) $order->id_cart;
            if (!isset(self::$zvMailGiftsByCart[$idCart])) {
                self::$zvMailGiftsByCart[$idCart] = self::zvGiftUnits(self::getModuleGiftRules(new Cart($idCart)));
            }
            $units = self::$zvMailGiftsByCart[$idCart];
            $line = $params['product_var_tpl'];
            $k = (int) $line['id_product'] . '-' . (int) $line['id_product_attribute'];
            if (!isset($units[$k]) || (int) $line['quantity'] !== $units[$k]['units']) {
                return;
            }
            $params['product_var_tpl']['unit_price'] = '';
            $params['product_var_tpl']['unit_price_full'] = '';
            $params['product_var_tpl']['price'] = self::zvMailToken($k);
            self::$zvMailMarked[(int) $order->id][$k] = true;
        } catch (Throwable $t) {
            $this->zvLog('zeyvro_productgift mail line: ' . $t->getMessage(), 3);
        }
    }

    /**
     * Correo de confirmación, al enviarlo: foto del regalo en el sitio de su importe, sin la línea
     * de su regla en los descuentos, y «Productos» / «Descuentos» sin el regalo. Nunca para el envío.
     */
    public function hookActionEmailSendBefore($params): bool
    {
        try {
            if (!isset($params['template'], $params['templateVars'])
                || $params['template'] !== 'order_conf'
                || !is_array($params['templateVars'])
            ) {
                return true;
            }
            $idOrder = (int) ($params['templateVars']['{id_order}'] ?? 0);
            if ($idOrder <= 0 || empty(self::$zvMailMarked[$idOrder])) {
                return true;
            }
            $marked = self::$zvMailMarked[$idOrder];
            unset(self::$zvMailMarked[$idOrder]);
            $order = new Order($idOrder);
            $gifts = self::getOrderGifts($idOrder);
            $units = self::zvGiftUnits($gifts);
            $withTax = Product::getTaxCalculationMethod() != PS_TAX_EXC;
            $amount = 0.0;
            foreach (array_keys($marked) as $k) {
                $token = self::zvMailToken($k);
                $image = isset($units[$k])
                    ? $this->zvMailImageTag($units[$k]['id_product'], $units[$k]['id_product_attribute'], (int) $order->id_lang)
                    : '';
                if (isset($params['templateVars']['{products}'])) {
                    $params['templateVars']['{products}'] = str_replace($token, $image, (string) $params['templateVars']['{products}']);
                }
                if (isset($params['templateVars']['{products_txt}'])) {
                    $params['templateVars']['{products_txt}'] = str_replace($token, $this->l('GIFT'), (string) $params['templateVars']['{products_txt}']);
                }
                if (isset($units[$k])) {
                    $amount += $withTax ? $units[$k]['wt'] : $units[$k]['te'];
                }
            }
            foreach ($gifts as $gift) {
                if (!isset($marked[$gift['id_product'] . '-' . $gift['id_product_attribute']])) {
                    continue;
                }
                if (isset($params['templateVars']['{discounts}'])) {
                    $params['templateVars']['{discounts}'] = self::zvDropRuleRow((string) $params['templateVars']['{discounts}'], $gift['name']);
                }
                if (isset($params['templateVars']['{discounts_txt}'])) {
                    $kept = [];
                    foreach (explode("\n", (string) $params['templateVars']['{discounts_txt}']) as $txtLine) {
                        if (strpos($txtLine, $gift['name']) === false) {
                            $kept[] = $txtLine;
                        }
                    }
                    $params['templateVars']['{discounts_txt}'] = implode("\n", $kept);
                }
            }
            if ($amount > 0) {
                $locale = Tools::getContextLocale($this->context);
                $iso = (string) (new Currency((int) $order->id_currency))->iso_code;
                $products = ($withTax ? (float) $order->total_products_wt : (float) $order->total_products) - $amount;
                $discounts = ($withTax ? (float) $order->total_discounts : (float) $order->total_discounts_tax_excl) - $amount;
                $params['templateVars']['{total_products}'] = $locale->formatPrice(max(0.0, $products), $iso);
                $params['templateVars']['{total_discounts}'] = $locale->formatPrice(max(0.0, $discounts), $iso);
            }
        } catch (Throwable $t) {
            $this->zvLog('zeyvro_productgift mail: ' . $t->getMessage(), 3);
        }

        return true;
    }

    /**
     * Reglas de este módulo aplicadas a un pedido, con el producto que regalan y su importe.
     *
     * @return array<int, array{id_product: int, id_product_attribute: int, wt: float, te: float, name: string}>
     */
    private static function getOrderGifts(int $idOrder): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT ocr.`id_cart_rule`, ocr.`name`, ocr.`value`, ocr.`value_tax_excl`, cr.`gift_product`, cr.`gift_product_attribute`
             FROM `' . _DB_PREFIX_ . 'order_cart_rule` ocr
             INNER JOIN `' . _DB_PREFIX_ . 'zeyvro_productgift_rule` r ON (r.`id_cart_rule` = ocr.`id_cart_rule`)
             INNER JOIN `' . _DB_PREFIX_ . 'cart_rule` cr ON (cr.`id_cart_rule` = ocr.`id_cart_rule`)
             WHERE ocr.`id_order` = ' . (int) $idOrder . ' AND ocr.`deleted` = 0 AND cr.`gift_product` > 0'
        );
        $gifts = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $gifts[(int) $row['id_cart_rule']] = [
                'id_product' => (int) $row['gift_product'],
                'id_product_attribute' => (int) $row['gift_product_attribute'],
                'wt' => (float) $row['value'],
                'te' => (float) $row['value_tax_excl'],
                'name' => (string) $row['name'],
            ];
        }

        return $gifts;
    }

    /**
     * Agrupa los regalos por producto y combinación: unidades regaladas e importe.
     *
     * @param array<int, array{id_product: int, id_product_attribute: int, wt: float, te: float}> $gifts
     *
     * @return array<string, array{id_product: int, id_product_attribute: int, units: int, wt: float, te: float}>
     */
    private static function zvGiftUnits(array $gifts): array
    {
        $units = [];
        foreach ($gifts as $gift) {
            $k = $gift['id_product'] . '-' . $gift['id_product_attribute'];
            if (!isset($units[$k])) {
                $units[$k] = [
                    'id_product' => $gift['id_product'],
                    'id_product_attribute' => $gift['id_product_attribute'],
                    'units' => 0,
                    'wt' => 0.0,
                    'te' => 0.0,
                ];
            }
            ++$units[$k]['units'];
            $units[$k]['wt'] += $gift['wt'];
            $units[$k]['te'] += $gift['te'];
        }

        return $units;
    }

    private static function zvMailToken(string $key): string
    {
        return '[zv-pgift:' . $key . ']';
    }

    /**
     * Quita del HTML de descuentos del correo la fila de una regla (las filas empiezan por
     * <tr class="conf_body">). Si la plantilla es otra y no la encuentra, lo deja como está.
     */
    private static function zvDropRuleRow(string $html, string $name): string
    {
        $parts = preg_split('/(?=<tr class="conf_body">)/', $html);
        if (!is_array($parts)) {
            return $html;
        }
        $escaped = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $kept = [];
        foreach ($parts as $part) {
            if (strpos($part, '<tr class="conf_body">') === 0
                && (strpos($part, $escaped) !== false || strpos($part, $name) !== false)
            ) {
                continue;
            }
            $kept[] = $part;
        }

        return implode('', $kept);
    }

    /**
     * Foto de portada del regalo para el correo (URL absoluta, sin cargas del front).
     */
    private function zvMailImageTag(int $idProduct, int $idAttribute, int $idLang): string
    {
        $gift = new Product($idProduct, false, $idLang);
        if (!Validate::isLoadedObject($gift)) {
            return '';
        }
        $image = $this->getGiftImage($gift, $idAttribute, $this->getImageType());
        if ($image === null) {
            return '';
        }
        $name = (string) Product::getProductName($idProduct, $idAttribute ?: null, $idLang);
        $width = $image['width'] > 0 ? min(60, $image['width']) : 60;

        $tpl = $this->context->smarty->createTemplate($this->local_path . 'views/templates/hook/mail-image.tpl');
        $tpl->assign([
            'zv_mail_img_url' => (string) $image['url'],
            'zv_mail_img_width' => (int) $width,
            'zv_mail_img_alt' => $name,
        ]);

        return trim((string) $tpl->fetch());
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
     * Respaldo para temas sin la pegatina de Panda: insignia nativa «REGALO» en los productos
     * origen de una fila activa. Con la pegatina de ststickers activa no se añade (no duplicar).
     */
    public function hookActionProductFlagsModifier($params): void
    {
        try {
            if (!isset($params['flags'], $params['product']) || ZeyvroProductgiftSticker::inUse()) {
                return;
            }
            $product = $params['product'];
            $idProduct = (is_array($product) || $product instanceof ArrayAccess) && isset($product['id_product'])
                ? (int) $product['id_product'] : 0;
            if ($idProduct <= 0) {
                return;
            }
            $idShop = (int) $this->context->shop->id;
            if (!isset(self::$zvFlagOrigins[$idShop])) {
                $rows = Db::getInstance()->executeS(
                    'SELECT DISTINCT `id_product` FROM `' . _DB_PREFIX_ . 'zeyvro_productgift`
                     WHERE `active` = 1 AND `id_shop` = ' . $idShop
                );
                self::$zvFlagOrigins[$idShop] = is_array($rows)
                    ? array_fill_keys(array_map('intval', array_column($rows, 'id_product')), true) : [];
            }
            if (isset(self::$zvFlagOrigins[$idShop][$idProduct])) {
                $params['flags']['zv-gift'] = ['type' => 'zv-gift', 'label' => $this->l('GIFT')];
            }
        } catch (Throwable $t) {
            $this->zvLog('zeyvro_productgift flags: ' . $t->getMessage(), 3);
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
