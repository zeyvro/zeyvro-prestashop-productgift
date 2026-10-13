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

require_once _PS_MODULE_DIR_ . 'zeyvro_productgift/classes/ZeyvroProductgiftRow.php';

/**
 * Lista de regalos: alta, edición, activar/desactivar y baja. Cada guardado sincroniza las
 * reglas de carrito nativas (ZeyvroProductgiftRow::syncCartRules).
 *
 * @property Zeyvro_Productgift $module
 */
class AdminZeyvroProductgiftController extends ModuleAdminController
{
    public function __construct()
    {
        $this->bootstrap = true;
        $this->table = 'zeyvro_productgift';
        $this->className = 'ZeyvroProductgiftRow';
        $this->identifier = 'id_zeyvro_productgift';
        $this->lang = false;
        $this->_defaultOrderBy = 'id_zeyvro_productgift';
        $this->_defaultOrderWay = 'DESC';
        $this->addRowAction('edit');
        $this->addRowAction('delete');

        parent::__construct();

        $this->meta_title = $this->l('Product Gift');
        $this->bulk_actions = [
            'delete' => [
                'text' => $this->l('Delete selected'),
                'icon' => 'icon-trash',
                'confirm' => $this->l('Delete the selected gifts and their cart rules?'),
            ],
        ];

        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $this->_select = 'po.`name` AS `origin_name`, pg.`name` AS `gift_name`,
            (SELECT GROUP_CONCAT(r.`id_cart_rule` ORDER BY r.`id_cart_rule` SEPARATOR ", ")
             FROM `' . _DB_PREFIX_ . 'zeyvro_productgift_rule` r
             WHERE r.`id_zeyvro_productgift` = a.`id_zeyvro_productgift`) AS `cart_rules`';
        $this->_join = '
            LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` po ON (po.`id_product` = a.`id_product`
                AND po.`id_lang` = ' . $idLang . ' AND po.`id_shop` = ' . $idShop . ')
            LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pg ON (pg.`id_product` = a.`id_gift_product`
                AND pg.`id_lang` = ' . $idLang . ' AND pg.`id_shop` = ' . $idShop . ')';
        $this->_where = 'AND a.`id_shop` = ' . $idShop;

        $this->fields_list = [
            'id_zeyvro_productgift' => ['title' => $this->l('ID'), 'align' => 'center', 'class' => 'fixed-width-xs'],
            'origin_name' => [
                'title' => $this->l('Product'),
                'filter_key' => 'po!name',
                'callback' => 'displayOrigin',
            ],
            'gift_name' => [
                'title' => $this->l('Gift'),
                'filter_key' => 'pg!name',
                'callback' => 'displayGift',
            ],
            'quantity' => ['title' => $this->l('Quantity'), 'align' => 'center', 'class' => 'fixed-width-sm'],
            'active' => [
                'title' => $this->l('Active'),
                'active' => 'status',
                'type' => 'bool',
                'align' => 'center',
                'class' => 'fixed-width-sm',
                'orderby' => false,
            ],
            'cart_rules' => [
                'title' => $this->l('Cart rules'),
                'search' => false,
                'orderby' => false,
                'class' => 'fixed-width-md',
            ],
        ];
    }

    /**
     * PS8/PS9 compatibility: ModuleAdminControllerCore::l() exists in PS8 with
     * signature ($string, $class, $addslashes, $htmlentities); PS9 removed it.
     * Signature must match the PS8 parent to avoid Compile Error on PS8.
     * Delegates to Module::l() which handles i18n uniformly on both versions.
     */
    public function l($string, $class = null, $addslashes = false, $htmlentities = true): string
    {
        return $this->module->l($string);
    }

    public function initPageHeaderToolbar()
    {
        if (empty($this->display)) {
            $this->page_header_toolbar_btn['new_gift'] = [
                'href' => self::$currentIndex . '&add' . $this->table . '&token=' . $this->token,
                'desc' => $this->l('Add new gift'),
                'icon' => 'process-icon-new',
            ];
        }
        parent::initPageHeaderToolbar();
    }

    public function initContent()
    {
        parent::initContent();
        if (empty($this->display) || $this->display === 'list') {
            $this->content .= $this->module->renderZeyvroAds();
            $this->context->smarty->assign('content', $this->content);
        }
    }

    /* =====================================================================
     * Lista
     * =================================================================== */

    /**
     * @param array<string, mixed> $row
     */
    public function displayOrigin($value, $row): string
    {
        return $this->describe((int) $row['id_product'], (int) $row['id_product_attribute'], (string) $value, true);
    }

    /**
     * @param array<string, mixed> $row
     */
    public function displayGift($value, $row): string
    {
        return $this->describe((int) $row['id_gift_product'], (int) $row['id_gift_attribute'], (string) $value, false);
    }

    private function describe(int $idProduct, int $idAttribute, string $name, bool $isOrigin): string
    {
        $label = '#' . $idProduct . ' ' . $name;
        if ($idAttribute > 0) {
            $label .= ' — ' . $this->getCombinationLabel($idAttribute);
        } elseif ($isOrigin && Product::getProductAttributesIds($idProduct)) {
            $label .= ' — ' . $this->l('any combination');
        }

        return htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
    }

    /* =====================================================================
     * Formulario
     * =================================================================== */

    public function renderForm()
    {
        /** @var ZeyvroProductgiftRow|false $gift */
        $gift = $this->loadObject(true);
        if (!$gift) {
            return '';
        }
        $this->fields_form = [
            'legend' => [
                'title' => $this->l('Gift'),
                'icon' => 'icon-gift',
            ],
            'description' => $this->l('Saving creates or updates a native cart rule (Catalog > Discounts): no code, product condition = the product, action = send the gift. Orders already placed are never changed.'),
            'input' => [
                [
                    'type' => 'select',
                    'label' => $this->l('Product'),
                    'name' => 'zv_origin',
                    'required' => true,
                    'class' => 'chosen',
                    'desc' => $this->l('Simple product or pack. If it has combinations, choose any combination or a specific one.'),
                    'options' => ['query' => $this->getProductOptions(true), 'id' => 'id', 'name' => 'name'],
                ],
                [
                    'type' => 'select',
                    'label' => $this->l('Gift product'),
                    'name' => 'zv_gift',
                    'required' => true,
                    'class' => 'chosen',
                    'desc' => $this->l('If the gift has combinations, choose the one to send.'),
                    'options' => ['query' => $this->getProductOptions(false), 'id' => 'id', 'name' => 'name'],
                ],
                [
                    'type' => 'text',
                    'label' => $this->l('Gift quantity'),
                    'name' => 'quantity',
                    'required' => true,
                    'class' => 'fixed-width-sm',
                    'desc' => sprintf($this->l('From 1 to %d. Each unit is one cart rule.'), ZeyvroProductgiftRow::MAX_QUANTITY),
                ],
                [
                    'type' => 'switch',
                    'label' => $this->l('Active'),
                    'name' => 'active',
                    'is_bool' => true,
                    'values' => [
                        ['id' => 'active_on', 'value' => 1, 'label' => $this->l('Yes')],
                        ['id' => 'active_off', 'value' => 0, 'label' => $this->l('No')],
                    ],
                ],
            ],
            'submit' => ['title' => $this->l('Save')],
        ];
        $this->fields_value = [
            'zv_origin' => $gift->id ? (int) $gift->id_product . '-' . (int) $gift->id_product_attribute : '',
            'zv_gift' => $gift->id ? (int) $gift->id_gift_product . '-' . (int) $gift->id_gift_attribute : '',
        ];

        return parent::renderForm();
    }

    /**
     * @return array<int, array{id: string, name: string}>
     */
    private function getProductOptions(bool $isOrigin): array
    {
        $idLang = (int) $this->context->language->id;
        $idShop = (int) $this->context->shop->id;
        $options = [['id' => '', 'name' => '—']];
        $products = Db::getInstance()->executeS(
            'SELECT p.`id_product`, p.`reference`, p.`ean13`, p.`cache_is_pack`, ps.`active`, pl.`name`
             FROM `' . _DB_PREFIX_ . 'product` p
             INNER JOIN `' . _DB_PREFIX_ . 'product_shop` ps ON (ps.`id_product` = p.`id_product` AND ps.`id_shop` = ' . $idShop . ')
             LEFT JOIN `' . _DB_PREFIX_ . 'product_lang` pl ON (pl.`id_product` = p.`id_product`
                 AND pl.`id_lang` = ' . $idLang . ' AND pl.`id_shop` = ' . $idShop . ')
             ORDER BY pl.`name` ASC, p.`id_product` ASC'
        );
        $combinations = $this->getCombinationLabels();
        $combinationCodes = $this->getCombinationCodes();
        foreach (is_array($products) ? $products : [] as $product) {
            $idProduct = (int) $product['id_product'];
            $label = '#' . $idProduct . ' ' . $product['name']
                . $this->formatCodes((string) $product['reference'], (string) $product['ean13']);
            if ((int) $product['cache_is_pack']) {
                $label .= ' [' . $this->l('pack') . ']';
            }
            if (!(int) $product['active']) {
                $label .= ' (' . $this->l('inactive') . ')';
            }
            if (empty($combinations[$idProduct])) {
                $options[] = ['id' => $idProduct . '-0', 'name' => $label];
                continue;
            }
            if ($isOrigin) {
                $options[] = ['id' => $idProduct . '-0', 'name' => $label . ' — ' . $this->l('any combination')];
            }
            foreach ($combinations[$idProduct] as $idAttribute => $combinationLabel) {
                $options[] = [
                    'id' => $idProduct . '-' . $idAttribute,
                    'name' => $label . ' — ' . $combinationLabel . ($combinationCodes[$idAttribute] ?? ''),
                ];
            }
        }

        return $options;
    }

    /**
     * « [ref. X · EAN Y]» para que el buscador de los desplegables encuentre por referencia o EAN13.
     */
    private function formatCodes(string $reference, string $ean13): string
    {
        $parts = [];
        if (trim($reference) !== '') {
            $parts[] = $this->l('ref.') . ' ' . trim($reference);
        }
        if (trim($ean13) !== '') {
            $parts[] = 'EAN ' . trim($ean13);
        }

        return $parts ? ' [' . implode(' · ', $parts) . ']' : '';
    }

    /**
     * @return array<int, string> [id_product_attribute => « [ref. X · EAN Y]»] (solo combinaciones con alguno)
     */
    private function getCombinationCodes(): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `id_product_attribute`, `reference`, `ean13` FROM `' . _DB_PREFIX_ . 'product_attribute`
             WHERE `reference` <> \'\' OR `ean13` <> \'\''
        );
        $codes = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $codes[(int) $row['id_product_attribute']] = $this->formatCodes((string) $row['reference'], (string) $row['ean13']);
        }

        return $codes;
    }

    /**
     * @return array<int, array<int, string>> [id_product => [id_product_attribute => «Grupo: valor, …»]]
     */
    private function getCombinationLabels(int $idProductAttribute = 0): array
    {
        $idLang = (int) $this->context->language->id;
        $rows = Db::getInstance()->executeS(
            'SELECT pa.`id_product`, pa.`id_product_attribute`,
                    GROUP_CONCAT(CONCAT(agl.`name`, ": ", al.`name`) ORDER BY ag.`position` SEPARATOR ", ") AS `label`
             FROM `' . _DB_PREFIX_ . 'product_attribute` pa
             INNER JOIN `' . _DB_PREFIX_ . 'product_attribute_combination` pac ON (pac.`id_product_attribute` = pa.`id_product_attribute`)
             INNER JOIN `' . _DB_PREFIX_ . 'attribute` at ON (at.`id_attribute` = pac.`id_attribute`)
             INNER JOIN `' . _DB_PREFIX_ . 'attribute_group` ag ON (ag.`id_attribute_group` = at.`id_attribute_group`)
             LEFT JOIN `' . _DB_PREFIX_ . 'attribute_lang` al ON (al.`id_attribute` = at.`id_attribute` AND al.`id_lang` = ' . $idLang . ')
             LEFT JOIN `' . _DB_PREFIX_ . 'attribute_group_lang` agl ON (agl.`id_attribute_group` = ag.`id_attribute_group` AND agl.`id_lang` = ' . $idLang . ')
             ' . ($idProductAttribute > 0 ? 'WHERE pa.`id_product_attribute` = ' . (int) $idProductAttribute : '') . '
             GROUP BY pa.`id_product`, pa.`id_product_attribute`
             ORDER BY pa.`id_product`, pa.`id_product_attribute`'
        );
        $labels = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $labels[(int) $row['id_product']][(int) $row['id_product_attribute']] = (string) $row['label'];
        }

        return $labels;
    }

    private function getCombinationLabel(int $idProductAttribute): string
    {
        foreach ($this->getCombinationLabels($idProductAttribute) as $byAttribute) {
            if (isset($byAttribute[$idProductAttribute])) {
                return $byAttribute[$idProductAttribute];
            }
        }

        return '#' . $idProductAttribute;
    }

    /* =====================================================================
     * Guardado
     * =================================================================== */

    /**
     * «261-0» → [261, 0]
     *
     * @return array{0: int, 1: int}
     */
    private static function parsePair(string $value): array
    {
        if (!preg_match('/^(\d+)-(\d+)$/', $value, $m)) {
            return [0, 0];
        }

        return [(int) $m[1], (int) $m[2]];
    }

    private static function combinationBelongsTo(int $idProductAttribute, int $idProduct): bool
    {
        return (int) Db::getInstance()->getValue(
            'SELECT `id_product` FROM `' . _DB_PREFIX_ . 'product_attribute`
             WHERE `id_product_attribute` = ' . (int) $idProductAttribute
        ) === $idProduct;
    }

    protected function _childValidation()
    {
        [$idProduct, $idAttribute] = self::parsePair((string) Tools::getValue('zv_origin'));
        [$idGift, $idGiftAttribute] = self::parsePair((string) Tools::getValue('zv_gift'));
        $quantity = (int) Tools::getValue('quantity');

        if ($idProduct <= 0 || !Validate::isLoadedObject(new Product($idProduct))) {
            $this->errors[] = $this->l('Choose the product that carries the gift.');
        } elseif ($idAttribute > 0 && !self::combinationBelongsTo($idAttribute, $idProduct)) {
            $this->errors[] = $this->l('The chosen combination does not exist.');
        }
        if ($idGift <= 0 || !Validate::isLoadedObject(new Product($idGift))) {
            $this->errors[] = $this->l('Choose the gift product.');
        } elseif ($idGiftAttribute === 0 && Product::getProductAttributesIds($idGift)) {
            $this->errors[] = $this->l('The gift has combinations: choose the one to send.');
        } elseif ($idGiftAttribute > 0 && !self::combinationBelongsTo($idGiftAttribute, $idGift)) {
            $this->errors[] = $this->l('The chosen combination does not exist.');
        }
        if ($idProduct > 0 && $idProduct === $idGift) {
            $this->errors[] = $this->l('The gift must be a different product.');
        }
        if ($quantity < 1 || $quantity > ZeyvroProductgiftRow::MAX_QUANTITY) {
            $this->errors[] = sprintf($this->l('Gift quantity must be between 1 and %d.'), ZeyvroProductgiftRow::MAX_QUANTITY);
        }
        if (!$this->errors && ZeyvroProductgiftRow::existsDuplicate(
            (int) $this->context->shop->id,
            $idProduct,
            $idAttribute,
            $idGift,
            $idGiftAttribute,
            (int) Tools::getValue($this->identifier)
        )) {
            $this->errors[] = $this->l('This gift already exists for this product.');
        }
    }

    protected function copyFromPost(&$object, $table)
    {
        parent::copyFromPost($object, $table);
        [$object->id_product, $object->id_product_attribute] = self::parsePair((string) Tools::getValue('zv_origin'));
        [$object->id_gift_product, $object->id_gift_attribute] = self::parsePair((string) Tools::getValue('zv_gift'));
        $object->id_shop = (int) $this->context->shop->id;
        $object->quantity = (int) Tools::getValue('quantity');
        $object->active = (bool) Tools::getValue('active');
    }
}
