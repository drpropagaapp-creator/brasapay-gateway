import assert from 'node:assert/strict';
import test from 'node:test';
import { groupItems, isHidden, parsePage, previewPage, readPage, renderPage } from '../../resources/js/lib/customPageContent.js';
import { buildUpsellSrcdoc } from '../../resources/js/lib/upsellCustomPage.js';

const html = `<!DOCTYPE html><html><head><title>Fora</title><style>p{color:red}</style></head><body>
<header><h1>Você já tem <em>o guia</em></h1><picture><source srcset="/a.webp"><img class="x" src="/a.jpg?a=1&amp;b=2" srcset="/a2.jpg 2x" alt="Sala"></picture></header>
<section><h2>Dúvidas &amp; respostas</h2><p>Vale a pena?&nbsp;Sim</p><p>Custa <b data-upsell-price="0">R$ 10</b></p><button data-upsell="aceitar">Quero</button><svg><text>não</text></svg></section>
<script type="application/json" data-textos>{"Planos":[{"Nome":"Uma área","Itens":["Um","Dois"]}]}</script>
<script>var x = "<p>código</p>";</script></body></html>`;
const items = parsePage(html);
const id = (value) => items.find((i) => i.value === value).id;

test('acha textos, imagens e dados; ignora código, título da aba e preço do gateway', () => {
    assert.deepEqual(items.map((i) => i.value), [
        'Você já tem', 'o guia', '/a.jpg?a=1&b=2', 'Dúvidas & respostas', 'Vale a pena?\u00a0Sim', 'Custa', 'Quero', 'Uma área', 'Um', 'Dois',
    ]);
    const groups = groupItems(items);
    assert.deepEqual(groups.map((g) => g.title), ['Você já tem o guia', 'Dúvidas & respostas', 'Planos']);
    assert.deepEqual(groups[0].blocks.map((b) => [b.label, b.items.length]), [['Título', 2], ['Sala', 1]]);
});

test('sem edição o HTML fica idêntico', () => {
    assert.equal(renderPage(html, items), html);
    assert.equal(renderPage(html, items, { [id('Quero')]: 'Quero' }), html);
});

test('troca só o trecho editado e escapa o que a pessoa digita', () => {
    assert.equal(renderPage(html, items, { [id('o guia')]: 'a <planta> & fotos' }), html.replace('<em>o guia</em>', '<em>a &lt;planta&gt; &amp; fotos</em>'));
});

test('trocar a imagem tira as versões antigas dela', () => {
    const changed = renderPage(html, items, { [id('/a.jpg?a=1&b=2')]: 'https://x.test/n.jpg?a=1&b="' });
    assert.match(changed, /<picture><img class="x" src="https:\/\/x\.test\/n\.jpg\?a=1&amp;b=&quot;" alt="Sala"><\/picture>/);
});

test('excluir esconde o bloco sem apagar o código, e dá para trazer de volta depois de salvar', () => {
    const of = (list, value) => list.find((i) => i.value === value);
    const saved = renderPage(html, items, {}, { removals: { [of(items, 'Quero').target.id]: true, [of(items, '/a.jpg?a=1&b=2').target.id]: true } });
    assert.equal(saved, html.replace('<button ', '<button data-excluido ').replace('<img ', '<img data-excluido '));

    const again = parsePage(saved);
    const button = of(again, 'Quero').target;
    assert.equal(button.removed, true);
    assert.equal(renderPage(saved, again), saved);
    assert.equal(renderPage(saved, again, {}, { removals: { [button.id]: false, [of(again, '/a.jpg?a=1&b=2').target.id]: false } }), html);
    assert.match(buildUpsellSrcdoc(saved), /\[data-excluido\]\{display:none!important\}/);
    assert.doesNotMatch(buildUpsellSrcdoc(html), /data-excluido/);
});

test('excluir a seção também esconde os botões dela', () => {
    const { items: list, actions } = readPage(html);
    const { section } = list.find((i) => i.value === 'Quero');
    assert.equal(actions.length, 1);
    assert.equal(isHidden(actions[0].parents, {}), false);
    assert.equal(isHidden(actions[0].parents, { [section.id]: true }), true);
    assert.match(renderPage(html, list, {}, { removals: { [section.id]: true } }), /<section data-excluido><h2>/);
});

test('cartões juntam pergunta e resposta; item de lista dos dados sai da lista', () => {
    const faq = '<section><h2>Dúvidas</h2><details><summary>Um?</summary><p>Sim</p></details><ul><li>Solto</li></ul></section>';
    const [group] = groupItems(parsePage(faq));
    assert.deepEqual(group.parts.map((p) => [p.card?.tag ?? null, p.blocks.length]), [[null, 1], ['details', 2], [null, 1]]);

    const first = items.find((i) => i.value === 'Um').target;
    const second = id('Dois');
    const out = renderPage(html, items, { [second]: 'Novo' }, { removals: { [first.id]: true } });
    assert.deepEqual(JSON.parse(out.match(/data-textos>([\s\S]*?)<\/script>/)[1]).Planos[0].Itens, ['Novo']);
    assert.equal(items.find((i) => i.value === 'Uma área').target, null);
});

test('textos do bloco de dados continuam JSON válido e não fecham o script', () => {
    const out = renderPage(html, items, { [id('Dois')]: 'Novo </script> "item"', [id('Uma área')]: '1 área' });
    const block = out.match(/data-textos>([\s\S]*?)<\/script>/)[1];
    assert.deepEqual(JSON.parse(block), { Planos: [{ Nome: '1 área', Itens: ['Um', 'Novo </script> "item"'] }] });
});

test('prévia leva as marcas; o HTML salvo não', () => {
    const page = previewPage(html, items, { [id('Quero')]: 'Comprar' });
    assert.match(page, new RegExp(`<!--pv:${id('Quero')}-->Comprar</button>`));
    assert.match(page, /<img data-pve="\d+" data-pv="p2" class="x"/);
    assert.doesNotMatch(renderPage(html, items, { [id('Quero')]: 'Comprar' }), /pv:|data-pv/);
});

test('HTML incompleto não quebra', () => {
    for (const broken of ['', '<p>oi', '<p>a</div>b', '<script data-textos>{', '<img src=x>', 'só texto']) {
        assert.equal(renderPage(broken, parsePage(broken)), broken);
    }
});
