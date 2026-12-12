# Changelog — zeyvro_productgift

All notable changes are documented here.
Format: [Keep a Changelog](https://keepachangelog.com/en/1.0.0/) · [Semantic Versioning](https://semver.org/)

---

## 1.8.2 — 2026-12-12

### Cambiado (ES)
- **Aviso de instalación con el dominio.** Al instalar o actualizar, el módulo avisa a zeyvro.com con el dominio de la tienda, la versión del módulo y las de PrestaShop y PHP. Sin correo ni nombre de tienda. El texto de la configuración lo explica. La casilla de novedades por correo (con doble opt-in) sigue igual.
- `upgrade/upgrade-1.8.2.php` solo manda el aviso; no migra nada.

### Changed (EN)
- **Install notice with the domain.** On install or update, the module tells zeyvro.com the shop domain, the module version and the PrestaShop and PHP versions. No email or shop name. The settings text explains it. The email news checkbox (double opt-in) is unchanged.
- `upgrade/upgrade-1.8.2.php` only sends the notice; it migrates nothing.

## 1.8.1 - 2026-11-12

### Corregido (ES)
- `ZeyvroProductgiftRow::add()`, `update()` y `delete()` declaran el tipo de retorno `bool`. Sin cambios de comportamiento.
- Upgrade 1.8.1 sin cambios de esquema ni de configuración.
- La 1.8.0 no se publicó.

### Fixed (EN)
- `ZeyvroProductgiftRow::add()`, `update()` and `delete()` declare the `bool` return type. No behaviour changes.
- 1.8.1 upgrade with no schema or configuration changes.
- 1.8.0 was not released.

## 1.8.0 - 2026-11-12

### Cambiado (ES)
- Fin del desarrollo: la versión pasa de 0.1.8 a 1.8.0 (decisión de Alex, 2026-11-12). Sin cambios de funciones.
- Compatibilidad declarada: PrestaShop 8.2.0 – 9.2.0 (antes 8.2.0 – 8.99.99): el máximo es la versión más alta que
  prueba el banco de pruebas.
- Upgrade 1.8.0 sin cambios de esquema ni de configuración.

### Changed (EN)
- Development finished: version moves from 0.1.8 to 1.8.0. No functional changes.
- Declared compatibility: PrestaShop 8.2.0 – 9.2.0 (was 8.2.0 – 8.99.99).
- 1.8.0 upgrade with no schema or configuration changes.

## 0.1.8 - 2026-11-04

### Corregido (ES)
- Pestaña del módulo `advertising_marketing` (el Validator rechazaba `promotions`).
- La foto del regalo en el correo sale de la plantilla `views/templates/hook/mail-image.tpl` en lugar de HTML en PHP.
- Upgrade 0.1.8 sin cambios de esquema ni de configuración.

## 0.1.7 — 2026-10-13

### Añadido (ES)
- Pegatina «REGALO» sobre las imágenes en el tema Panda (módulo `ststickers`): el módulo crea una pegatina de texto
  (abajo a la izquierda, texto por idioma desde sus traducciones) y un mapa por producto con los productos origen de las
  filas activas; lo resincroniza al guardar, activar, desactivar, borrar y en la reinstalación. Al desinstalar, la pegatina
  y su mapa se desactivan, no se borran. Id en `ZEYVROPRODUCTGIFT_STICKER_ID`. Sin `ststickers` activo no toca nada de Panda.
- Respaldo para temas sin Panda: insignia nativa «REGALO» (hook `actionProductFlagsModifier`) en los productos origen,
  solo cuando no está la pegatina de Panda.
- Traducciones `fr.php` y `pl.php` con todas las cadenas; `es.php` con la nueva («ref.»).
- Desplegables de producto y regalo del BO: la etiqueta lleva la referencia del producto, la de la combinación y el EAN13,
  así el buscador los encuentra por referencia (el núcleo ya busca dentro del texto: `search_contains`).

### Cambiado (ES)
- Bloque de la ficha: el 🎁 va en su propio `span` (`.zv-productgift__icon`) a 22px, alineado con «REGALO».

### Added (EN)
- «GIFT» sticker over product images in the Panda theme (`ststickers`), kept in sync with the active rows; disabled, not deleted, on uninstall.
- Fallback native product flag «GIFT» (`actionProductFlagsModifier`) when the Panda sticker is not in use.
- `fr.php` and `pl.php` translations with every string.
- BO product/gift selects show product reference, combination reference and EAN13, so they can be searched by reference.

### Changed (EN)
- Product page block: bigger 🎁 icon (22px) in its own span, aligned with «GIFT».

---

## 0.1.6 — 2026-10-12

### Corregido (ES)
- Desactivar o borrar una fila (o cambiarle el regalo, o desinstalar) saca su regla de los carritos que aún no son
  pedido, con el regalo: el núcleo deja en el carrito una regla ya aplicada aunque se desactive y el regalo seguía ahí
  (medido en DEV 8.2.8). Los pedidos no se tocan.

### Fixed (EN)
- Disabling or deleting a row (or changing its gift, or uninstalling) removes its cart rule, and the gift, from carts
  that are not orders yet. Orders are left untouched.

---

## 0.1.5 — 2026-10-12

### Corregido (ES)
- `views/js/front.js`: el repintado tras una recarga por ajax usa `setTimeout`; con `requestAnimationFrame` no corría con la
  pestaña en segundo plano y la línea repintada se quedaba sin foto (medido en DEV con el resumen de steasycheckout).

### Fixed (EN)
- `views/js/front.js`: re-apply after ajax re-renders with `setTimeout` (`requestAnimationFrame` does not run in background tabs).

---

## 0.1.4 — 2026-10-12

### Añadido (ES)
- Foto del regalo en el sitio de su precio en carrito, desplegable, checkout, confirmación y detalle del pedido
  (`views/js/front.js`, sin librerías, 40×40 px fijos, alt = nombre del regalo). El módulo deja una marca invisible
  en ese sitio y el JS la cambia por la foto; sin JS el precio queda vacío. JS y CSS solo en páginas con regalo.

### Added (EN)
- Gift picture in place of its price on cart, cart dropdown, checkout, order confirmation and order detail
  (`views/js/front.js`, no libraries, fixed 40×40 px, alt = gift name). Loaded only on pages with a gift.

---

## 0.1.3 — 2026-10-12

### Añadido (ES)
- Confirmación del pedido e historial (`actionPresentOrder`): la línea del regalo, con su foto, sin precio; Subtotal y Descuento sin el regalo. Arregla la 0.1.2, con la que la línea del regalo de la confirmación se quedaba sin foto.
- Correo de confirmación (`actionPaymentModuleProductVarTplAfter` + `actionEmailSendBefore`): foto del regalo en el sitio de su importe, sin precio unitario; su regla fuera de los descuentos; «Productos» y «Descuentos» sin el regalo.
- La línea de la regla en el carrito pasa a «REGALO: <nombre>» (sin emoji).
- `upgrade/upgrade-0.1.3.php`: registra los hooks nuevos.

### Added (EN)
- Order confirmation and history: the gift line keeps its picture and has no price; Subtotal and Discount exclude the gift.
- Order confirmation e-mail: the gift picture replaces its amount; its cart rule is removed from the discounts; Products and Discounts totals exclude the gift.
- The cart rule line reads «GIFT: <name>» (no emoji).

---

## 0.1.2 — 2026-10-12

### Añadido (ES)
- Hook `actionPresentCart`: en carrito, carrito desplegable y checkout (del núcleo o de un módulo) el producto regalado ya no sale como línea de producto; va en la línea de su regla, «🎁 REGALO: <nombre>», sin importe y sin botón de quitar. Subtotal de productos y de descuentos sin el regalo, para que cuadren con el total. El carrito y el pedido reales no cambian.
- `upgrade/upgrade-0.1.2.php`: registra el hook nuevo en instalaciones existentes.

### Added (EN)
- `actionPresentCart` hook: in cart, cart dropdown and checkout the gift product is no longer a product line; it is shown on its cart rule line («🎁 GIFT: <name>»), with no amount and no remove link. Products and discounts subtotals exclude the gift so they add up to the total.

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
