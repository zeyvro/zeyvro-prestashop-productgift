-- zeyvro_productgift — install.sql
-- Documentation only: the module creates these tables in installSql() (zeyvro_productgift.php).
-- PREFIX_ = _DB_PREFIX_

CREATE TABLE IF NOT EXISTS `PREFIX_zeyvro_productgift` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per native cart rule created by the module (1 rule = 1 gifted unit).
CREATE TABLE IF NOT EXISTS `PREFIX_zeyvro_productgift_rule` (
    `id_cart_rule` INT(11) UNSIGNED NOT NULL,
    `id_zeyvro_productgift` INT(11) UNSIGNED NOT NULL,
    PRIMARY KEY (`id_cart_rule`),
    KEY `idx_gift` (`id_zeyvro_productgift`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
