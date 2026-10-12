# FUNCIONES — zeyvro_productgift 0.1.1

- Fecha: 2026-10-12 (Code, sesión PGIFT, camino A)
- Medido en: el código de este repo, el mismo que empaqueta `build-module-zip.py` (rangos sacados con un script: firma → llave de cierre).
- Líneas: `fichero:inicio-fin`. Sin fichero = `zeyvro_productgift.php`. `Row` = `classes/ZeyvroProductgiftRow.php`. `Ctrl` = `controllers/admin/AdminZeyvroProductgiftController.php`. `Trait` = `classes/ZeyvroModuleTrait.php`.

| ID | Función | Dónde | Qué hace |
|---|---|---|---|
| F1 | Instalación | `install` :61-79 · `installSql` :95-119 · `Trait` `installBase` :492-501 | Instala, pestaña y auto-reparación, tablas `zeyvro_productgift` y `zeyvro_productgift_rule`, hooks de `ZV_HOOKS` y `Row::resyncAll()` (reactiva las reglas de las filas que ya hubiera). |
| F2 | Desinstalación conservadora | `uninstall` :81-93 · `Row` `disableAllCartRules` :349-356 · `Trait` `uninstallBase` :507-512 | Desactiva las reglas de carrito del módulo, quita pestaña y hooks; tablas, filas y reglas se quedan. |
| F3 | Lista de regalos en el BO | `getContent` :121-127 · `Ctrl` `__construct` :23-87 · `initPageHeaderToolbar` :100-110 · `initContent` :112-119 · `displayOrigin` :128-131 · `displayGift` :136-139 · `describe` :141-151 | Listado (origen, regalo, cantidad, activo, reglas), alta, edición, activar/desactivar, borrado y borrado masivo. «Configurar» lleva aquí. |
| F4 | Formulario y validación | `Ctrl` `renderForm` :157-216 · `getProductOptions` :221-257 · `getCombinationLabels` :262-284 · `getCombinationLabel` :286-295 · `parsePair` :306-313 · `combinationBelongsTo` :315-321 · `_childValidation` :323-357 · `copyFromPost` :359-367 | Selects de producto+combinación («cualquier combinación» solo en el origen), cantidad 1-10, sin duplicados, regalo ≠ origen. |
| F5 | Reglas de carrito nativas | `Row` `add` :63-70 · `update` :72-79 · `delete` :81-86 · `syncCartRules` :96-149 · `deleteCartRules` :151-160 · `getCartRuleIds` :165-177 · `unlinkCartRule` :179-182 · `fillCartRule` :184-241 · `writeRestrictions` :248-279 · `addRuleGroup` :284-294 · `resyncAll` :335-344 | Al guardar: N reglas (1 unidad por regla), sin código, condición de producto = el origen, `gift_product`, nombre «Regalo: <nombre>» por idioma, cantidades 99999999, fin 2099-12-31. Desactivar → reglas inactivas; borrar → reglas borradas (`CartRule::delete`). |
| F6 | Consultas | `Row` `getActiveForProduct` :303-314 · `existsDuplicate` :319-330 · `log` :358-364 | Filas activas de un producto · duplicados · log que no lanza. |
| F7 | Bloque en la ficha | `hookDisplayUnderProductVariants` :164-183 · `getCurrentProduct` :188-208 · `getVisibleGifts` :216-248 · `getImageType` :253-263 · `getGiftImage` :270-298 · `views/templates/hook/gift.tpl` | Imagen, nombre y «🎁 REGALO», sin precio. Oculto si el regalo está inactivo o sin stock (con gestión de stock). |
| F8 | CSS de la ficha | `hookActionFrontControllerSetMedia` :137-156 · `views/css/front.css` | Solo en `product` y solo si hay filas activas. |
| F9 | Auto-upgrade | `runAutoUpgrade` :305-375 · `isModuleManagerRequest` :382-387 | Igual que la plantilla (clave `ZEYVROPRODUCTGIFT_VERSION`). Sin `upgrade-*.php` (0.1.0 y 0.1.1 sin cambios de esquema). |
| F10 | Pestañas y auto-reparación | `Trait` `ensureTabs` :227-243 · `zvEnsureParentTab` :258-313 · `zvEnsureChildTab` :319-348 · `zvUninstallTab` :353-369 · `hookActionAdminControllerSetMedia` :432-440 · `zvEnsureHooks` :450-482 | Pestaña bajo `AdminZeyvroParent` y hooks que falten. |
| F11 | Log, OPcache y ayudas | `Trait` `zvLog` :63-72 · `zvInvalidateOwnOpcache` :86-112 · `zvEscapeLike` :121-124 · `zvDbWrite` :131-140 · `zvStripBasePath` :146-160 · `zvToShopPath` :170-182 · `zvShopBaseUri` :189-199 · `zvIsAllowedRedirectUrl` :206-216 | Comunes a todos los módulos. |
| F12 | Anuncios Zeyvro | `Trait` `renderZeyvroAds` :582-599 · `zvLoadPromoCards` :605-682 · `zvFetchPromoFeed` :688-712 · `zvRenderGenericBanner` :719-751 · `zvBuildAdsHtml` :757-804 | Variante `free`, al pie de la lista. |

Compatibilidad declarada: PrestaShop 8.2.0 – 8.99.99 (`zeyvro_productgift.php`, `config.xml`). Probado solo en 8.2.8 / PHP 8.2.
