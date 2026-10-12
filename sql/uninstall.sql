-- zeyvro_productgift — uninstall.sql
-- NOT executed by uninstall(): uninstall keeps the data and only DISABLES the module's cart rules.
-- Manual full cleanup (PREFIX_ = _DB_PREFIX_). Delete the cart rules first, from
-- Catalog > Discounts (their ids are in PREFIX_zeyvro_productgift_rule), then:

-- DROP TABLE IF EXISTS `PREFIX_zeyvro_productgift_rule`;
-- DROP TABLE IF EXISTS `PREFIX_zeyvro_productgift`;
-- DELETE FROM `PREFIX_configuration` WHERE `name` LIKE 'ZEYVROPRODUCTGIFT\_%';
