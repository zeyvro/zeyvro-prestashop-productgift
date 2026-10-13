{*
 * Zeyvro PrestaShop Module
 *
 * @author    Zeyvro <admin@zeyvro.com>
 * @copyright 2026 Zeyvro
 * @license   https://opensource.org/licenses/MIT  MIT License
 *}
<div class="zv-productgift">
  {foreach from=$zv_pgift_items item=zv_gift}
    <div class="zv-productgift__item">
      {if $zv_gift.image}
        <img class="zv-productgift__img" src="{$zv_gift.image.url|escape:'html':'UTF-8'}" alt="{$zv_gift.name|escape:'html':'UTF-8'}"{if $zv_gift.image.width} width="{$zv_gift.image.width|intval}" height="{$zv_gift.image.height|intval}"{/if} loading="lazy">
      {/if}
      <span class="zv-productgift__text">
        <span class="zv-productgift__badge"><span class="zv-productgift__icon" aria-hidden="true">🎁</span>{l s='GIFT' mod='zeyvro_productgift'}</span>
        <span class="zv-productgift__name">{if $zv_gift.quantity > 1}{$zv_gift.quantity|intval} × {/if}{$zv_gift.name|escape:'html':'UTF-8'}</span>
      </span>
    </div>
  {/foreach}
</div>
