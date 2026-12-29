/**
 * Página de upsell com design próprio: monta o documento do iframe isolado.
 *
 * O iframe herda a política de segurança (CSP) da página, que só executa scripts com o nonce
 * do carregamento. Sem ele, os botões data-upsell param de responder e o comprador fica preso.
 */
const BRIDGE = '(function(){document.addEventListener("click",function(e){var el=e.target&&e.target.closest?e.target.closest("[data-upsell]"):null;if(!el)return;e.preventDefault();var a=(el.getAttribute("data-upsell")||"").toLowerCase();parent.postMessage({type:"brasapay-upsell",action:(a==="recusar"||a==="decline")?"decline":"accept",offer:parseInt(el.getAttribute("data-upsell-offer")||"0",10)||0},"*");});})();';

/** O navegador esconde o atributo nonce; o valor só sai pela propriedade do elemento. */
export function pageNonce(doc = document) {
    for (const el of doc.querySelectorAll('script')) {
        if (el.nonce) return el.nonce;
    }
    return '';
}

export function buildUpsellSrcdoc(html, nonce = '') {
    const attr = /^[A-Za-z0-9+/=_-]+$/.test(nonce) ? ` nonce="${nonce}"` : '';
    // Só scripts embutidos no próprio HTML recebem o nonce; os externos continuam bloqueados.
    const page = attr
        ? html.replace(/<script\b(?![^>]*\bsrc\s*=)(?![^>]*\bnonce\s*=)/gi, (tag) => tag + attr)
        : html;
    const bridge = `<script${attr}>${BRIDGE}<\/script>`;
    const end = page.toLowerCase().lastIndexOf('</body>');

    return end === -1 ? page + bridge : page.slice(0, end) + bridge + page.slice(end);
}
