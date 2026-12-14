# Zeyvro Product Gift - Free Gift with Purchase for PrestaShop 8 & 9

![Version](https://img.shields.io/badge/version-0.1.6-6C63FF)
![PrestaShop](https://img.shields.io/badge/PrestaShop-8.2-00D9A3)
![PHP](https://img.shields.io/badge/PHP-8.2-blue)
![License](https://img.shields.io/badge/license-MIT-green)

---

## EN — What it does

Give a free product with another product or pack.

- Back office list (**Zeyvro > Product Gift**): add, edit, enable/disable and delete gifts.
  Each row = product (simple or pack; if it has combinations, *any combination* or a specific one) →
  gift product (and its combination) · gift quantity (default 1) · active.
- Saving a row creates or updates a **native PrestaShop cart rule**: no code, product condition = the
  product (minimum quantity 1), action = send the gift, name per language «Gift: <gift name>»,
  high total and per-customer quantities, no practical end date. The core gives 1 unit per rule, so
  quantity N = N cart rules. The link row ↔ cart rule lives in the module's own table.
- Disabling a row disables its cart rules; deleting it deletes them. Orders already placed are never changed.
  Cart, stock and invoice are handled by PrestaShop.
- Product page: a block with the gift's image, name and the label «🎁 GIFT», no price. It is hidden when
  the gift is out of stock. Hook: `displayUnderProductVariants`.

### Requirements

- PrestaShop 8.2 · PHP 8.2 (other versions: not tested yet).

### Uninstall

Uninstalling keeps the gifts and **disables** their cart rules (it does not delete them).
Reinstalling turns them back on. Full cleanup: see `sql/uninstall.sql`.

---

## ES — Qué hace

Regala un producto con otro producto o pack.

- Lista en el BO (**Zeyvro > Product Gift**): alta, edición, activar/desactivar y baja.
  Cada fila = producto (simple o pack; si tiene combinaciones, *cualquier combinación* o una concreta) →
  producto regalo (y su combinación) · cantidad de regalo (por defecto 1) · activo.
- Al guardar, se crea o actualiza una **regla de carrito nativa** de PrestaShop: sin código, condición de
  producto = el producto (cantidad mínima 1), acción = regalar el producto, nombre por idioma
  «Regalo: <nombre del regalo>», cantidades totales y por cliente altas, sin fecha de fin práctica. El
  núcleo regala 1 unidad por regla: cantidad N = N reglas. La relación fila ↔ regla va en una tabla propia.
- Desactivar la fila desactiva sus reglas; borrarla las borra. Los pedidos ya hechos no se tocan.
  Carrito, stock y factura los hace PrestaShop.
- Ficha: bloque con la imagen del regalo, el nombre y la etiqueta «🎁 REGALO», sin precio. No sale si el
  regalo no tiene stock. Hook: `displayUnderProductVariants`.

### Desinstalar

Desinstalar conserva los regalos y **desactiva** sus reglas (no las borra). Reinstalar las reactiva.
Limpieza completa: `sql/uninstall.sql`.

## Aviso de instalación / Install notice

**ES.** Al instalar o actualizar el módulo, se envía a zeyvro.com el dominio de la tienda, la versión del módulo y las versiones de PrestaShop y PHP, para saber dónde se usan nuestros módulos y qué versiones mantener. No se envía ningún correo ni dato personal, y no se avisa desde dominios locales o de pruebas. Responsable: Zeyvro (zeyvro.com). Base legal: interés legítimo (RGPD art. 6.1.f). Puedes oponerte escribiendo a admin@zeyvro.com.

**EN.** When the module is installed or updated, it sends to zeyvro.com the shop domain, the module version and the PrestaShop and PHP versions, to know where our modules are used and which versions to support. No email or personal data is sent, and local or test domains are not reported. Controller: Zeyvro (zeyvro.com). Legal basis: legitimate interest (GDPR art. 6.1.f). You can object by writing to admin@zeyvro.com.

<!-- zeyvro-links-2026-12 -->
## Made by Zeyvro

- PrestaShop fixes, audits and paid modules (SEO Redirect 301, Merchandiser, Smart Search): [zeyvro.com](https://zeyvro.com/)
- Who builds and supports this module: [Alex, Zeyvro](https://zeyvro.com/en/about-alex/) · Support: hola@zeyvro.com
