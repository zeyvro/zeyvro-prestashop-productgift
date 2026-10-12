/**
 * Zeyvro PrestaShop Module
 *
 * @author    Zeyvro <admin@zeyvro.com>
 * @copyright 2026 Zeyvro
 * @license   https://opensource.org/licenses/MIT  MIT License
 */
/*
 * Foto del regalo en el sitio de su precio (carrito, desplegable, checkout, confirmación).
 * El módulo deja en ese sitio una marca invisible (U+2063); aquí se cambia por la foto. Sin la
 * marca o sin este fichero, el precio del regalo queda simplemente vacío. Vale para cualquier tema
 * y se repite cuando el tema o el checkout repintan el carrito por ajax.
 */
(function () {
  'use strict';

  var MARK = '⁣';
  var SKIP = { SCRIPT: 1, STYLE: 1, TEXTAREA: 1, NOSCRIPT: 1, TITLE: 1, OPTION: 1 };
  var queued = false;

  function gifts() {
    var data = window.zvProductGift;

    return data && data.gifts && data.gifts.length ? data.gifts : [];
  }

  // El regalo de una marca: el único que hay, o el cuyo nombre aparece más cerca de la marca.
  function pick(node, list) {
    if (list.length === 1) {
      return list[0];
    }
    for (var el = node.parentNode, i = 0; el && i < 6; el = el.parentNode, i++) {
      var text = el.textContent || '';
      var best = null;
      for (var j = 0; j < list.length; j++) {
        if (text.indexOf(list[j].name) !== -1 && (!best || list[j].name.length > best.name.length)) {
          best = list[j];
        }
      }
      if (best) {
        return best;
      }
    }

    return null;
  }

  function apply() {
    queued = false;
    var list = gifts();
    if (!list.length || !document.body) {
      return;
    }
    var walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, null);
    var found = [];
    while (walker.nextNode()) {
      var n = walker.currentNode;
      if (n.nodeValue.indexOf(MARK) !== -1 && n.parentNode && !SKIP[n.parentNode.nodeName]) {
        found.push(n);
      }
    }
    for (var k = 0; k < found.length; k++) {
      var node = found[k];
      var gift = pick(node, list);
      node.nodeValue = node.nodeValue.split(MARK).join('');
      if (!gift || !gift.img) {
        continue;
      }
      var img = document.createElement('img');
      img.className = 'zv-productgift__price-img';
      img.src = gift.img;
      img.width = gift.w;
      img.height = gift.h;
      img.alt = gift.alt;
      img.loading = 'lazy';
      node.parentNode.insertBefore(img, node);
    }
  }

  function queue() {
    if (!queued) {
      queued = true;
      // setTimeout y no requestAnimationFrame: este último no corre con la pestaña en segundo plano.
      window.setTimeout(apply, 0);
    }
  }

  function start() {
    apply();
    if (window.MutationObserver) {
      new MutationObserver(queue).observe(document.body, { childList: true, subtree: true, characterData: true });
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
  } else {
    start();
  }
})();
