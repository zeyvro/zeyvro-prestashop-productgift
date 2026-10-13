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
 * Pegatina «REGALO» del tema Panda (módulo ststickers): una pegatina de texto propia y un mapa
 * por producto (location=1, id_products ",id,id,") con los productos origen de las filas activas.
 * Si ststickers no está instalado y activo, o faltan sus tablas, no se toca nada y la insignia
 * sale por el respaldo nativo (actionProductFlagsModifier).
 */
class ZeyvroProductgiftSticker
{
    public const CONFIG_ID = 'ZEYVROPRODUCTGIFT_STICKER_ID';
    public const STICKER_MODULE = 'ststickers';
    /** Abajo a la izquierda de la imagen: libre en el tema y lejos de las de arriba. */
    public const POSITION = 7;
    public const BG_COLOR = '#C8102E';
    public const TEXT_COLOR = '#ffffff';
    /** Texto por iso de idioma; el resto de idiomas usa GIFT. */
    public const TEXTS = ['es' => 'REGALO', 'fr' => 'CADEAU', 'pl' => 'PREZENT', 'en' => 'GIFT'];

    /** @var bool|null */
    private static $available;

    /**
     * true si ststickers está instalado y activo y existen sus cinco tablas.
     */
    public static function isAvailable(): bool
    {
        if (self::$available !== null) {
            return self::$available;
        }
        self::$available = false;
        try {
            if (!Module::isInstalled(self::STICKER_MODULE) || !Module::isEnabled(self::STICKER_MODULE)) {
                return false;
            }
            $tables = Db::getInstance()->executeS(
                'SELECT `TABLE_NAME` FROM `information_schema`.`TABLES`
                 WHERE `TABLE_SCHEMA` = DATABASE()
                   AND `TABLE_NAME` IN (\'' . implode('\',\'', array_map('pSQL', self::tableNames())) . '\')'
            );
            self::$available = is_array($tables) && count($tables) === count(self::tableNames());
        } catch (Throwable $t) {
            self::log('isAvailable: ' . $t->getMessage());
        }

        return self::$available;
    }

    /**
     * true si la insignia la pinta la pegatina de Panda (ststickers disponible y pegatina activa):
     * entonces el respaldo nativo no añade la suya.
     */
    public static function inUse(): bool
    {
        if (!self::isAvailable()) {
            return false;
        }
        $id = self::getId();

        return $id > 0 && (bool) Db::getInstance()->getValue(
            'SELECT `active` FROM `' . _DB_PREFIX_ . 'st_sticker` WHERE `id_st_sticker` = ' . $id
        );
    }

    /**
     * Crea la pegatina (o reutiliza la guardada en Configuration y la deja activa) y sincroniza su mapa.
     */
    public static function install(): bool
    {
        if (!self::isAvailable()) {
            return true;
        }
        try {
            $db = Db::getInstance();
            $id = self::getId();
            if ($id > 0) {
                $db->update('st_sticker', ['active' => 1], '`id_st_sticker` = ' . $id);
            } else {
                $ok = $db->insert('st_sticker', [
                    'type' => 0,
                    'text_color' => self::TEXT_COLOR,
                    'bg_color' => self::BG_COLOR,
                    'border_color' => '',
                    'border_width' => 0,
                    'border_radius' => 0,
                    'bg_opacity' => 1,
                    'text_width' => 0,
                    'text_height' => 0,
                    'sticker_position' => self::POSITION,
                    'active' => 1,
                    'hide_on_mobile' => 0,
                    'offset_x' => 0,
                    'offset_y' => 0,
                    'font_size' => 0,
                    'text_font' => '',
                    'text_font_weight' => 'regular',
                    'position' => 0,
                ]);
                $id = $ok ? (int) $db->Insert_ID() : 0;
                if ($id <= 0) {
                    self::log('install: no se pudo crear la pegatina');

                    return false;
                }
                Configuration::updateGlobalValue(self::CONFIG_ID, $id);
            }
            self::writeLangShopGroup($id);
            self::sync();

            return true;
        } catch (Throwable $t) {
            self::log('install: ' . $t->getMessage());

            return false;
        }
    }

    /**
     * Deja el mapa de la pegatina con los productos origen de las filas activas (todas las tiendas).
     * Sin filas activas, el mapa queda desactivado y vacío.
     */
    public static function sync(): void
    {
        if (!self::isAvailable()) {
            return;
        }
        $id = self::getId();
        if ($id <= 0) {
            return;
        }
        try {
            $db = Db::getInstance();
            $rows = $db->executeS(
                'SELECT DISTINCT `id_product` FROM `' . _DB_PREFIX_ . 'zeyvro_productgift`
                 WHERE `active` = 1 ORDER BY `id_product` ASC'
            );
            $ids = is_array($rows) ? array_values(array_filter(array_map('intval', array_column($rows, 'id_product')))) : [];
            $data = [
                'id_st_sticker' => $id,
                'location' => 1,
                'id_category' => 0,
                'id_manufacturer' => 0,
                'id_products' => $ids ? ',' . implode(',', $ids) . ',' : '',
                'active' => $ids ? 1 : 0,
            ];
            $idMap = (int) $db->getValue(
                'SELECT `id_st_sticker_map` FROM `' . _DB_PREFIX_ . 'st_sticker_map`
                 WHERE `id_st_sticker` = ' . $id . ' ORDER BY `id_st_sticker_map` ASC'
            );
            if ($idMap > 0) {
                $db->update('st_sticker_map', $data, '`id_st_sticker_map` = ' . $idMap);
            } else {
                $db->insert('st_sticker_map', $data);
            }
            self::clearStickersCache();
        } catch (Throwable $t) {
            self::log('sync: ' . $t->getMessage());
        }
    }

    /**
     * Desinstalación: desactiva (no borra) la pegatina y sus mapas.
     */
    public static function disable(): void
    {
        if (!self::isAvailable()) {
            return;
        }
        $id = self::getId();
        if ($id <= 0) {
            return;
        }
        try {
            $db = Db::getInstance();
            $db->update('st_sticker', ['active' => 0], '`id_st_sticker` = ' . $id);
            $db->update('st_sticker_map', ['active' => 0], '`id_st_sticker` = ' . $id);
            self::clearStickersCache();
        } catch (Throwable $t) {
            self::log('disable: ' . $t->getMessage());
        }
    }

    public static function getId(): int
    {
        $id = (int) Configuration::getGlobalValue(self::CONFIG_ID);
        if ($id <= 0) {
            return 0;
        }
        $exists = (int) Db::getInstance()->getValue(
            'SELECT `id_st_sticker` FROM `' . _DB_PREFIX_ . 'st_sticker` WHERE `id_st_sticker` = ' . $id
        );

        return $exists === $id ? $id : 0;
    }

    /**
     * Texto en todos los idiomas, la tienda (todas) y todos los grupos de clientes, como las del tema.
     */
    private static function writeLangShopGroup(int $id): void
    {
        $db = Db::getInstance();
        foreach (Language::getLanguages(false) as $lang) {
            $iso = Tools::strtolower((string) $lang['iso_code']);
            // Del catálogo del módulo (translations/<iso>.php); sin traducción, la tabla fija.
            $text = (string) Translate::getModuleTranslation(
                ZeyvroProductgiftRow::MODULE_NAME,
                'GIFT',
                ZeyvroProductgiftRow::MODULE_NAME,
                null,
                false,
                isset($lang['locale']) ? (string) $lang['locale'] : null,
                true,
                false
            );
            if ($text === '' || ($text === 'GIFT' && isset(self::TEXTS[$iso]))) {
                $text = self::TEXTS[$iso] ?? self::TEXTS['en'];
            }
            $idLang = (int) $lang['id_lang'];
            $db->execute(
                'INSERT INTO `' . _DB_PREFIX_ . 'st_sticker_lang`
                 (`id_st_sticker`, `id_lang`, `name`, `text`, `image_multi_lang`, `image_lang_default`, `width`, `height`)
                 VALUES (' . $id . ', ' . $idLang . ', \'' . pSQL($text) . '\', \'' . pSQL($text) . '\', \'\', \'\', 0, 0)
                 ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `text` = VALUES(`text`)'
            );
        }
        foreach (Shop::getShops(false, null, true) as $idShop) {
            $db->execute(
                'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'st_sticker_shop` (`id_st_sticker`, `id_shop`)
                 VALUES (' . $id . ', ' . (int) $idShop . ')'
            );
        }
        foreach (Group::getGroups((int) Configuration::get('PS_LANG_DEFAULT')) as $group) {
            $db->execute(
                'INSERT IGNORE INTO `' . _DB_PREFIX_ . 'st_sticker_group` (`id_st_sticker`, `id_group`)
                 VALUES (' . $id . ', ' . (int) $group['id_group'] . ')'
            );
        }
    }

    /**
     * Solo la caché de Smarty de ststickers (su header.tpl con el CSS de cada pegatina activa),
     * igual que hace el propio ststickers al guardar una pegatina.
     */
    private static function clearStickersCache(): void
    {
        try {
            // Smarty null: el núcleo usa el del contexto; $tpl false + cache_id = solo lo de ststickers.
            Tools::clearCache(null, false, self::STICKER_MODULE);
        } catch (Throwable $t) {
            self::log('clearStickersCache: ' . $t->getMessage());
        }
    }

    /**
     * @return string[]
     */
    private static function tableNames(): array
    {
        $names = [];
        foreach (['', '_group', '_lang', '_map', '_shop'] as $suffix) {
            $names[] = _DB_PREFIX_ . 'st_sticker' . $suffix;
        }

        return $names;
    }

    private static function log(string $message): void
    {
        $module = Module::getInstanceByName(ZeyvroProductgiftRow::MODULE_NAME);
        if ($module && method_exists($module, 'zvLog')) {
            $module->zvLog('zeyvro_productgift sticker ' . $message, 3);
        }
    }
}
