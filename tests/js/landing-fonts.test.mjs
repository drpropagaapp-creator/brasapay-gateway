import assert from 'node:assert/strict';
import test from 'node:test';
import { landingFontsUrl } from '../../resources/js/lib/landingFonts.js';

const html = (css, body = '') => [{ type: 'html', props: { css_scoped: css, html: body } }];

test('carrega só as fontes da lista citadas no CSS do bloco', () => {
    const url = landingFontsUrl(html('.lpb-a h1{font-family:Playfair Display,Georgia,serif}.lpb-a p{font:400 16px DM Sans,sans-serif}'));
    assert.match(url, /^https:\/\/fonts\.googleapis\.com\/css2\?/);
    assert.match(url, /family=Playfair\+Display/);
    assert.match(url, /family=DM\+Sans/);
    assert.doesNotMatch(url, /Lora|Inter/);
});

test('fonte fora da lista, texto comum e outros blocos não carregam nada', () => {
    assert.equal(landingFontsUrl(html('.lpb-a h1{font-family:Minha Fonte}', '<p>Montserrat é uma fonte</p>')), null);
    assert.equal(landingFontsUrl([{ type: 'text', props: { html: '<p style="font-family:Lora">a</p>' } }]), null);
    assert.equal(landingFontsUrl(null), null);
});

test('aceita fonte no estilo da própria tag', () => {
    assert.match(landingFontsUrl(html('', '<h1 style="font-family: \'Lora\', serif">a</h1>')), /family=Lora/);
});
