import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { checkoutTheme, fontStyle, notificationColors, timerColors } from '../../resources/js/lib/checkoutTheme.js';
import { FONT_NAMES } from '../../resources/js/lib/landingFonts.js';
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

test('botão de pagar pode ter cor própria', () => {
    assert.equal(checkoutTheme(look).button, '#65152d');
    assert.equal(checkoutTheme({ ...look, button_color: '#15803D' }).button, '#15803d');
});

test('cronômetro: cores escolhidas, senão as do checkout, senão as da plataforma', () => {
    const legacy = { background_color: '#000000', text_color: '#FFFFFF' };
    assert.deepEqual(timerColors(legacy), { custom: false, background: '#151718', text: '#E1FB4D', time: '#E1FB4D' });
    assert.equal(timerColors(legacy, checkoutTheme(look)).background, '#65152d');
    // Preto e branco escolhidos de propósito valem
    assert.deepEqual(timerColors({ ...legacy, custom_enabled: true }), { custom: true, background: '#000000', text: '#ffffff', time: '#ffffff' });
    // Quem já tinha trocado a cor antes desta opção continua igual
    assert.equal(timerColors({ background_color: '#B91C1C', text_color: '#FFFFFF' }).background, '#b91c1c');
    assert.equal(timerColors({ background_color: '#B91C1C', custom_enabled: false }).background, '#151718');
});

test('notificação só muda com a opção ligada', () => {
    assert.equal(notificationColors({ background_color: '#101010' }), null);
    assert.deepEqual(notificationColors({ custom_enabled: true, background_color: '#101010', text_color: '#fff' }), { background: '#101010', text: '#ffffff' });
});

test('fonte: só as da lista, que é a mesma do servidor', () => {
    assert.deepEqual(fontStyle('Comic Sans; color:red'), {});
    assert.match(fontStyle('Poppins').fontFamily, /^'Poppins'/);
    const php = readFileSync(new URL('../../app/Services/Mcp/McpCheckoutService.php', import.meta.url), 'utf8');
    const list = [...php.match(/const FONTS = \[(.*?)\];/)[1].matchAll(/'([^']*)'/g)].map((m) => m[1]);
    assert.deepEqual(list, ['', ...FONT_NAMES]);
});
