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
 * Una fila de regalo: producto origen (+ combinación o 0 = cualquiera) → producto regalo
 * (+ combinación). Al guardarla crea o actualiza sus reglas de carrito nativas: el núcleo
 * regala 1 unidad por regla, así que «cantidad N» = N reglas, enlazadas en
 * zeyvro_productgift_rule. Desactivar la fila desactiva sus reglas; borrarla las borra.
 */
class ZeyvroProductgiftRow extends ObjectModel
{
    public const MODULE_NAME = 'zeyvro_productgift';
    public const MAX_QUANTITY = 10;
    /** Cantidades «altas» de la regla: el núcleo resta 1 en cada pedido. */
    public const RULE_QUANTITY = 99999999;
    public const RULE_DATE_TO = '2099-12-31 23:59:59';

    /** @var int */
    public $id_shop = 1;
    /** @var int */
    public $id_product = 0;
    /** @var int */
    public $id_product_attribute = 0;
    /** @var int */
    public $id_gift_product = 0;
    /** @var int */
    public $id_gift_attribute = 0;
    /** @var int */
    public $quantity = 1;
    /** @var bool */
    public $active = true;
    /** @var string */
    public $date_add;
    /** @var string */
    public $date_upd;

    /** @var array<string, mixed> */
    public static $definition = [
        'table' => 'zeyvro_productgift',
        'primary' => 'id_zeyvro_productgift',
        'fields' => [
            'id_shop' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'id_product' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'id_product_attribute' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'id_gift_product' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedId'],
            'id_gift_attribute' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'quantity' => ['type' => self::TYPE_INT, 'validate' => 'isUnsignedInt'],
            'active' => ['type' => self::TYPE_BOOL, 'validate' => 'isBool'],
            'date_add' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
            'date_upd' => ['type' => self::TYPE_DATE, 'validate' => 'isDate'],
        ],
    ];

    public function add($auto_date = true, $null_values = false): bool
    {
        if (!parent::add($auto_date, $null_values)) {
            return false;
        }
        $ok = $this->syncCartRules();
        ZeyvroProductgiftSticker::sync();

        return $ok;
    }

    public function update($null_values = false): bool
    {
        if (!parent::update($null_values)) {
            return false;
        }
        $ok = $this->syncCartRules();
        ZeyvroProductgiftSticker::sync();

        return $ok;
    }

    public function delete(): bool
    {
        $this->deleteCartRules();
        $ok = (bool) parent::delete();
        ZeyvroProductgiftSticker::sync();

        return $ok;
    }

    /* =====================================================================
     * Reglas de carrito nativas
     * =================================================================== */

    /**
     * Deja la fila con exactamente max(1, quantity) reglas de carrito, todas con los datos
     * actuales de la fila (nombre, regalo, restricción de producto, activa o no).
     */
    public function syncCartRules(): bool
    {
        if (!$this->id) {
            return false;
        }
        try {
            $want = max(1, min(self::MAX_QUANTITY, (int) $this->quantity));
            $ids = $this->getCartRuleIds();
            $kept = [];
            foreach ($ids as $idCartRule) {
                $cartRule = new CartRule($idCartRule);
                if (!Validate::isLoadedObject($cartRule)) {
                    // Borrada a mano desde Descuentos: se olvida el enlace y se crea otra.
                    $this->unlinkCartRule($idCartRule);
                    continue;
                }
                if (count($kept) >= $want) {
                    self::releaseOpenCarts((int) $cartRule->id);
                    $cartRule->delete();
                    $this->unlinkCartRule($idCartRule);
                    continue;
                }
                // Desactivada o con otro regalo: fuera de los carritos abiertos antes de cambiarla, para que
                // Cart::removeCartRule quite el regalo que puso (el núcleo no lo hace solo).
                if (!$this->active
                    || (int) $cartRule->gift_product !== (int) $this->id_gift_product
                    || (int) $cartRule->gift_product_attribute !== (int) $this->id_gift_attribute
                ) {
                    self::releaseOpenCarts((int) $cartRule->id);
                }
                $this->fillCartRule($cartRule);
                if (!$cartRule->update()) {
                    return false;
                }
                $this->writeRestrictions((int) $cartRule->id);
                $kept[] = (int) $cartRule->id;
            }
            while (count($kept) < $want) {
                $cartRule = new CartRule();
                $this->fillCartRule($cartRule);
                if (!$cartRule->add()) {
                    return false;
                }
                Db::getInstance()->insert('zeyvro_productgift_rule', [
                    'id_cart_rule' => (int) $cartRule->id,
                    'id_zeyvro_productgift' => (int) $this->id,
                ]);
                $this->writeRestrictions((int) $cartRule->id);
                $kept[] = (int) $cartRule->id;
            }
            // Una regla nueva activa el uso de descuentos en el núcleo (lo hace CartRule::add,
            // pero se repite por si la tienda lo tenía apagado).
            if ($this->active) {
                Configuration::updateGlobalValue('PS_CART_RULE_FEATURE_ACTIVE', '1');
            }

            return true;
        } catch (Throwable $t) {
            self::log('syncCartRules #' . (int) $this->id . ': ' . $t->getMessage());

            return false;
        }
    }

    public function deleteCartRules(): void
    {
        foreach ($this->getCartRuleIds() as $idCartRule) {
            $cartRule = new CartRule($idCartRule);
            if (Validate::isLoadedObject($cartRule)) {
                self::releaseOpenCarts($idCartRule);
                $cartRule->delete();
            }
            $this->unlinkCartRule($idCartRule);
        }
    }

    /**
     * Quita la regla de los carritos que aún no son pedido, por Cart::removeCartRule, que también
     * quita su regalo. El núcleo deja en el carrito una regla ya aplicada aunque luego se desactive
     * (CartRule::checkValidity con $alreadyInCart), y el regalo seguiría ahí. Los pedidos no se tocan.
     */
    public static function releaseOpenCarts(int $idCartRule): void
    {
        try {
            $rows = Db::getInstance()->executeS(
                'SELECT ccr.`id_cart` FROM `' . _DB_PREFIX_ . 'cart_cart_rule` ccr
                 LEFT JOIN `' . _DB_PREFIX_ . 'orders` o ON (o.`id_cart` = ccr.`id_cart`)
                 WHERE ccr.`id_cart_rule` = ' . (int) $idCartRule . ' AND o.`id_order` IS NULL'
            );
            foreach (is_array($rows) ? $rows : [] as $row) {
                $cart = new Cart((int) $row['id_cart']);
                if (Validate::isLoadedObject($cart)) {
                    $cart->removeCartRule($idCartRule);
                }
            }
        } catch (Throwable $t) {
            self::log('releaseOpenCarts #' . $idCartRule . ': ' . $t->getMessage());
        }
    }

    /**
     * @return int[]
     */
    public function getCartRuleIds(): array
    {
        if (!$this->id) {
            return [];
        }
        $rows = Db::getInstance()->executeS(
            'SELECT `id_cart_rule` FROM `' . _DB_PREFIX_ . 'zeyvro_productgift_rule`
             WHERE `id_zeyvro_productgift` = ' . (int) $this->id . '
             ORDER BY `id_cart_rule` ASC'
        );

        return is_array($rows) ? array_map('intval', array_column($rows, 'id_cart_rule')) : [];
    }

    private function unlinkCartRule(int $idCartRule): void
    {
        Db::getInstance()->delete('zeyvro_productgift_rule', '`id_cart_rule` = ' . (int) $idCartRule);
    }

    private function fillCartRule(CartRule $cartRule): void
    {
        $idCurrency = (int) Configuration::get('PS_CURRENCY_DEFAULT');
        $cartRule->name = [];
        foreach (Language::getLanguages(false) as $lang) {
            $idLang = (int) $lang['id_lang'];
            $label = Translate::getModuleTranslation(
                self::MODULE_NAME,
                'Gift: %s',
                self::MODULE_NAME,
                null,
                false,
                isset($lang['locale']) ? (string) $lang['locale'] : null,
                true,
                false
            );
            $giftName = (string) Product::getProductName(
                (int) $this->id_gift_product,
                (int) $this->id_gift_attribute ?: null,
                $idLang
            );
            $name = trim(str_replace(['<', '>', '{', '}'], '', sprintf($label, $giftName)));
            $cartRule->name[$idLang] = Tools::substr($name, 0, 254);
        }
        $cartRule->description = 'zeyvro_productgift #' . (int) $this->id;
        $cartRule->code = '';
        $cartRule->id_customer = 0;
        if (!$cartRule->id || !Validate::isDate($cartRule->date_from)) {
            // Ayer a las 00:00: el núcleo compara con NOW() de MySQL, que puede ir en otra zona horaria.
            $cartRule->date_from = date('Y-m-d 00:00:00', strtotime('-1 day'));
        }
        $cartRule->date_to = self::RULE_DATE_TO;
        $cartRule->quantity = self::RULE_QUANTITY;
        $cartRule->quantity_per_user = self::RULE_QUANTITY;
        $cartRule->priority = 1;
        $cartRule->partial_use = false;
        $cartRule->minimum_amount = 0;
        $cartRule->minimum_amount_tax = false;
        $cartRule->minimum_amount_currency = $idCurrency;
        $cartRule->minimum_amount_shipping = false;
        $cartRule->country_restriction = false;
        $cartRule->carrier_restriction = false;
        $cartRule->group_restriction = false;
        $cartRule->cart_rule_restriction = false;
        $cartRule->product_restriction = true;
        $cartRule->shop_restriction = Shop::isFeatureActive();
        $cartRule->free_shipping = false;
        $cartRule->reduction_percent = 0;
        $cartRule->reduction_amount = 0;
        $cartRule->reduction_tax = false;
        $cartRule->reduction_currency = $idCurrency;
        $cartRule->reduction_product = 0;
        $cartRule->reduction_exclude_special = false;
        $cartRule->gift_product = (int) $this->id_gift_product;
        $cartRule->gift_product_attribute = (int) $this->id_gift_attribute;
        $cartRule->highlight = false;
        $cartRule->active = (bool) $this->active;
    }

    /**
     * Restricción de producto (cantidad mínima 1) = producto origen. Con una combinación
     * concreta se añade un grupo por atributo de esa combinación: los grupos se cumplen
     * todos a la vez (Y) y el núcleo empareja atributos, no combinaciones.
     */
    private function writeRestrictions(int $idCartRule): void
    {
        $db = Db::getInstance();
        $db->execute(
            'DELETE prv FROM `' . _DB_PREFIX_ . 'cart_rule_product_rule_value` prv
             INNER JOIN `' . _DB_PREFIX_ . 'cart_rule_product_rule` pr ON (pr.`id_product_rule` = prv.`id_product_rule`)
             INNER JOIN `' . _DB_PREFIX_ . 'cart_rule_product_rule_group` prg ON (prg.`id_product_rule_group` = pr.`id_product_rule_group`)
             WHERE prg.`id_cart_rule` = ' . (int) $idCartRule
        );
        $db->execute(
            'DELETE pr FROM `' . _DB_PREFIX_ . 'cart_rule_product_rule` pr
             INNER JOIN `' . _DB_PREFIX_ . 'cart_rule_product_rule_group` prg ON (prg.`id_product_rule_group` = pr.`id_product_rule_group`)
             WHERE prg.`id_cart_rule` = ' . (int) $idCartRule
        );
        $db->delete('cart_rule_product_rule_group', '`id_cart_rule` = ' . (int) $idCartRule);

        $this->addRuleGroup($idCartRule, 'products', [(int) $this->id_product]);
        if ((int) $this->id_product_attribute > 0) {
            $attributes = $db->executeS(
                'SELECT `id_attribute` FROM `' . _DB_PREFIX_ . 'product_attribute_combination`
                 WHERE `id_product_attribute` = ' . (int) $this->id_product_attribute
            );
            foreach (is_array($attributes) ? $attributes : [] as $attribute) {
                $this->addRuleGroup($idCartRule, 'attributes', [(int) $attribute['id_attribute']]);
            }
        }

        $db->delete('cart_rule_shop', '`id_cart_rule` = ' . (int) $idCartRule);
        if (Shop::isFeatureActive()) {
            $db->insert('cart_rule_shop', ['id_cart_rule' => (int) $idCartRule, 'id_shop' => (int) $this->id_shop]);
        }
    }

    /**
     * @param int[] $items
     */
    private function addRuleGroup(int $idCartRule, string $type, array $items): void
    {
        $db = Db::getInstance();
        $db->insert('cart_rule_product_rule_group', ['id_cart_rule' => (int) $idCartRule, 'quantity' => 1]);
        $idGroup = (int) $db->Insert_ID();
        $db->insert('cart_rule_product_rule', ['id_product_rule_group' => $idGroup, 'type' => pSQL($type)]);
        $idRule = (int) $db->Insert_ID();
        foreach ($items as $idItem) {
            $db->insert('cart_rule_product_rule_value', ['id_product_rule' => $idRule, 'id_item' => (int) $idItem]);
        }
    }

    /* =====================================================================
     * Consultas y operaciones de módulo
     * =================================================================== */

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function getActiveForProduct(int $idProduct, int $idShop): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT * FROM `' . _DB_PREFIX_ . 'zeyvro_productgift`
             WHERE `id_product` = ' . (int) $idProduct . '
               AND `id_shop` = ' . (int) $idShop . '
               AND `active` = 1
             ORDER BY `id_zeyvro_productgift` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * true si ya hay otra fila con el mismo origen y el mismo regalo.
     */
    public static function existsDuplicate(int $idShop, int $idProduct, int $idAttribute, int $idGift, int $idGiftAttribute, int $exceptId): bool
    {
        return (bool) Db::getInstance()->getValue(
            'SELECT `id_zeyvro_productgift` FROM `' . _DB_PREFIX_ . 'zeyvro_productgift`
             WHERE `id_shop` = ' . (int) $idShop . '
               AND `id_product` = ' . (int) $idProduct . '
               AND `id_product_attribute` = ' . (int) $idAttribute . '
               AND `id_gift_product` = ' . (int) $idGift . '
               AND `id_gift_attribute` = ' . (int) $idGiftAttribute . '
               AND `id_zeyvro_productgift` <> ' . (int) $exceptId
        );
    }

    /**
     * Reinstalación: rehace las reglas de todas las filas (activas o no) con su estado actual.
     */
    public static function resyncAll(): void
    {
        $rows = Db::getInstance()->executeS('SELECT `id_zeyvro_productgift` FROM `' . _DB_PREFIX_ . 'zeyvro_productgift`');
        foreach (is_array($rows) ? $rows : [] as $row) {
            $gift = new self((int) $row['id_zeyvro_productgift']);
            if (Validate::isLoadedObject($gift)) {
                $gift->syncCartRules();
            }
        }
        ZeyvroProductgiftSticker::sync();
    }

    /**
     * Desinstalación: desactiva (no borra) las reglas del módulo y las saca de los carritos abiertos.
     */
    public static function disableAllCartRules(): void
    {
        $rows = Db::getInstance()->executeS('SELECT `id_cart_rule` FROM `' . _DB_PREFIX_ . 'zeyvro_productgift_rule`');
        foreach (is_array($rows) ? $rows : [] as $row) {
            self::releaseOpenCarts((int) $row['id_cart_rule']);
        }
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'cart_rule` cr
             INNER JOIN `' . _DB_PREFIX_ . 'zeyvro_productgift_rule` r ON (r.`id_cart_rule` = cr.`id_cart_rule`)
             SET cr.`active` = 0, cr.`date_upd` = NOW()'
        );
    }

    private static function log(string $message): void
    {
        $module = Module::getInstanceByName(self::MODULE_NAME);
        if ($module && method_exists($module, 'zvLog')) {
            $module->zvLog('zeyvro_productgift ' . $message, 3);
        }
    }
}
