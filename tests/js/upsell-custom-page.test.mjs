import assert from 'node:assert/strict';
import test from 'node:test';
import { buildUpsellSrcdoc, previewOffers, resolveClickedOffer, upsellPageData } from '../../resources/js/lib/upsellCustomPage.js';

const offers = [
    { index: 1, product_id: 'b', name: 'Duas', price: 349, currency: 'BRL', price_formatted: 'R$ 349,00', checkout_slug: 'x' },
    { index: 2, product_id: 'c', name: 'Três', price: 497, currency: 'BRL', price_formatted: 'R$ 497,00', checkout_slug: 'y' },
];

test('botão leva à oferta do número dele, mesmo com ofertas fora da lista', () => {
    assert.equal(resolveClickedOffer(offers, 2).product_id, 'c');
    assert.equal(resolveClickedOffer(offers, 1).product_id, 'b');
    assert.equal(resolveClickedOffer(offers, 0), null);
});

test('botão sem número leva à primeira oferta disponível', () => {
    assert.equal(resolveClickedOffer(offers, null).product_id, 'b');
    assert.equal(resolveClickedOffer([], null), null);
});

test('todo script embutido recebe o nonce e os dados entram antes do script da página', () => {
    const html = '<!DOCTYPE html><html><head><title>x</title><script>pagina()</script></head><body><script src="https://a.b/c.js"></script></body></html>';
    const doc = buildUpsellSrcdoc(html, 'abc123==', upsellPageData(offers, 60));
    assert.ok(doc.startsWith('<!DOCTYPE html>'));
    assert.equal(doc.match(/<script nonce="abc123==">/g).length, 3);
    assert.ok(doc.includes('<script src="https://a.b/c.js">'));
    assert.ok(doc.indexOf('window.UPSELL=') < doc.indexOf('pagina()'));
});

test('dados da página não levam campos internos nem fecham o script', () => {
    const data = upsellPageData([{ ...offers[0], name: '</script><b>' }], null);
    assert.deepEqual(Object.keys(data.offers[0]), ['index', 'name', 'price', 'currency', 'price_formatted']);
    assert.ok(!buildUpsellSrcdoc('<p>oi</p>', '', data).includes('</script><b>'));
});

test('prévia do editor usa o preço cadastrado e mantém a posição das ofertas', () => {
    const products = [
        { id: 'b', name: 'Duas', price: 349, price_formatted: 'R$ 349,00', offers: [{ id: 7, name: 'Promo', price: 299, price_formatted: 'R$ 299,00' }] },
    ];
    const items = [{ product_id: 'fora-de-venda' }, { product_id: 'b', title_override: 'Duas áreas' }, { product_id: 'b', product_offer_id: 7 }];
    assert.deepEqual(previewOffers(items, products).map((o) => [o.index, o.name, o.price_formatted]), [
        [1, 'Duas áreas', 'R$ 349,00'],
        [2, 'Promo', 'R$ 299,00'],
    ]);
});
