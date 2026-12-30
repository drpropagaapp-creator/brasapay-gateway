/**
 * Páginas de upsell e downsell com design próprio: monta o documento do iframe isolado.
 *
 * O iframe herda a política de segurança (CSP) da página, que só executa scripts com o nonce
 * do carregamento. Sem ele, os botões data-upsell param de responder e o comprador fica preso.
 *
 * A página recebe os dados reais da oferta em window.UPSELL ({ offers, expires_in }) e pode usar:
 *   data-upsell-price="0"   preço da oferta 0, sempre igual ao cobrado
 *   data-upsell-timer       tempo real até o link desta página expirar (mm:ss)
 */
function bridge() {
    const data = window.UPSELL || {};
    const offers = data.offers || [];
    const each = (selector, fn) => Array.prototype.forEach.call(document.querySelectorAll(selector), fn);
    const offerAt = (index) => offers.filter((o) => o.index === index)[0];

    each('[data-upsell-price]', (el) => {
        const offer = offerAt(parseInt(el.getAttribute('data-upsell-price') || '0', 10) || 0);
        if (offer) el.textContent = offer.price_formatted;
    });

    if (offers.length) {
        each('[data-upsell][data-upsell-offer]', (el) => {
            if (/^(recusar|decline)$/i.test(el.getAttribute('data-upsell') || '')) return;
            if (offerAt(parseInt(el.getAttribute('data-upsell-offer'), 10))) return;
            el.setAttribute('aria-disabled', 'true');
            el.disabled = true;
            el.textContent = 'Opção indisponível para você';
        });
    }

    const end = Date.now() + (data.expires_in || 0) * 1000;
    const tick = () => {
        const left = Math.max(0, Math.round((end - Date.now()) / 1000));
        const text = `${String(Math.floor(left / 60)).padStart(2, '0')}:${String(left % 60).padStart(2, '0')}`;
        each('[data-upsell-timer]', (el) => { el.textContent = text; });
        if (left > 0) setTimeout(tick, 1000);
    };
    if (data.expires_in > 0) tick();

    document.addEventListener('click', (e) => {
        const target = e.target && e.target.closest ? e.target : null;
        if (!target) return;
        const button = target.closest('[data-upsell]');
        if (button) {
            e.preventDefault();
            const action = (button.getAttribute('data-upsell') || '').toLowerCase();
            const offer = parseInt(button.getAttribute('data-upsell-offer'), 10);
            parent.postMessage({
                type: 'brasapay-upsell',
                action: action === 'recusar' || action === 'decline' ? 'decline' : 'accept',
                offer: Number.isNaN(offer) ? null : offer,
            }, '*');
            return;
        }
        // Dentro do iframe, "#secao" é resolvido com o endereço da página de fora.
        const link = target.closest('a[href^="#"]');
        if (link) {
            e.preventDefault();
            const section = document.getElementById(decodeURIComponent(link.getAttribute('href').slice(1)));
            if (section) section.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
}

/** O navegador esconde o atributo nonce; o valor só sai pela propriedade do elemento. */
export function pageNonce(doc = document) {
    for (const el of doc.querySelectorAll('script')) {
        if (el.nonce) return el.nonce;
    }
    return '';
}

/** Dados que a página do vendedor pode ler: só a oferta, nada do comprador nem do pedido. */
export function upsellPageData(offers = [], expiresIn = null) {
    return {
        offers: offers.map((offer, position) => ({
            index: Number.isInteger(offer.index) ? offer.index : position,
            name: offer.name,
            price: offer.price,
            currency: offer.currency ?? null,
            price_formatted: offer.price_formatted,
        })),
        expires_in: expiresIn,
    };
}

/**
 * Ofertas para a prévia do editor, com o preço cadastrado. Produto que não está mais à venda fica
 * de fora, como na compra; a posição na lista do vendedor é mantida.
 */
export function previewOffers(items = [], products = []) {
    return items.flatMap((item, index) => {
        const product = products.find((p) => p.id === item.product_id);
        if (!product) return [];
        const source = product.offers?.find((o) => o.id === item.product_offer_id) ?? product;

        return [{ index, name: item.title_override || source.name, price: source.price, price_formatted: source.price_formatted }];
    });
}

/**
 * Oferta do botão clicado. O número do botão é a posição na lista do vendedor; ofertas que o
 * comprador já tem saem da lista, então nunca se usa a posição na lista filtrada.
 */
export function resolveClickedOffer(offers, index) {
    if (!Number.isInteger(index)) return offers[0] ?? null;

    return offers.find((offer, position) => (Number.isInteger(offer.index) ? offer.index : position) === index) ?? null;
}

export function buildUpsellSrcdoc(html, nonce = '', data = null) {
    const attr = /^[A-Za-z0-9+/=_-]+$/.test(nonce) ? ` nonce="${nonce}"` : '';
    // Só scripts embutidos no próprio HTML recebem o nonce; os externos continuam bloqueados.
    let page = attr
        ? html.replace(/<script\b(?![^>]*\bsrc\s*=)(?![^>]*\bnonce\s*=)/gi, (tag) => tag + attr)
        : html;

    if (data) {
        const json = JSON.stringify(data).replace(/</g, '\\u003c');
        const script = `<script${attr}>window.UPSELL=${json};<\/script>`;
        const opening = page.match(/<head\b[^>]*>/i) ?? page.match(/<html\b[^>]*>/i) ?? page.match(/<!doctype[^>]*>/i);
        const at = opening ? opening.index + opening[0].length : 0;
        page = page.slice(0, at) + script + page.slice(at);
    }

    // Blocos que o vendedor excluiu no editor.
    const hidden = page.includes('data-excluido') ? '<style>[data-excluido]{display:none!important}</style>' : '';
    const script = `${hidden}<script${attr}>(${bridge.toString()})();<\/script>`;
    const end = page.toLowerCase().lastIndexOf('</body>');

    return end === -1 ? page + script : page.slice(0, end) + script + page.slice(end);
}
