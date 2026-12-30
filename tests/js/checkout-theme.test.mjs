import assert from 'node:assert/strict';
import test from 'node:test';
import { checkoutTheme } from '../../resources/js/lib/checkoutTheme.js';
import { contrast } from '../../resources/js/lib/colorTools.js';

const look = { custom_enabled: true, primary_color: '#65152D', background_color: '#FAF4EB', order_bump_color: '#B78A48' };

test('sem a opção ligada ou com cor inválida, o visual padrão continua', () => {
    assert.equal(checkoutTheme({ ...look, custom_enabled: false }), null);
    assert.equal(checkoutTheme(undefined), null);
    assert.equal(checkoutTheme({ ...look, primary_color: 'red' }), null);
});

test('usa as cores do vendedor', () => {
    const theme = checkoutTheme(look);
    assert.equal(theme.primary, '#65152d');
    assert.equal(theme.background, '#faf4eb');
    assert.equal(theme.orderBump, '#b78a48');
});

test('cor clara escurece até o texto branco do botão ficar legível', () => {
    assert.ok(contrast(checkoutTheme({ ...look, primary_color: '#ffe066' }).primary, '#ffffff') >= 4.5);
});
