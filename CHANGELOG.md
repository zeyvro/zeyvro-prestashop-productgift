# Changelog — zeyvro_productgift

All notable changes are documented here.
Format: [Keep a Changelog](https://keepachangelog.com/en/1.0.0/) · [Semantic Versioning](https://semver.org/)

---

## 0.1.1 — 2026-10-12

### Corregido (ES)
- Portada del regalo con `Product::getCover` (PHPStan contra el núcleo real 8.2.8: `Image::getCover` está documentado como `bool`). Sin cambios de funcionamiento.

### Fixed (EN)
- Gift cover image read with `Product::getCover` (PHPStan against the real 8.2.8 core: `Image::getCover` is documented as `bool`). No behaviour change.

## 0.1.0 — 2026-10-12

### Añadido (ES)
- Primera versión (camino A, solo PrestaShop 8.2 / PHP 8.2). Lista de regalos en el BO con alta, edición, activar/desactivar y baja.
- Cada fila crea o actualiza reglas de carrito nativas (1 regla por unidad regalada), enlazadas en `zeyvro_productgift_rule`.
- Bloque «🎁 REGALO» en la ficha (hook `displayUnderProductVariants`), oculto si el regalo no tiene stock.
- Desinstalar conserva los datos y desactiva las reglas; reinstalar las reactiva.

### Added (EN)
- First version (path A, PrestaShop 8.2 / PHP 8.2 only). Back office gift list with add, edit, enable/disable and delete.
- Each row creates or updates native cart rules (1 rule per gifted unit), linked in `zeyvro_productgift_rule`.
- «🎁 GIFT» block on the product page (hook `displayUnderProductVariants`), hidden when the gift is out of stock.
- Uninstall keeps the data and disables the rules; reinstall turns them back on.
