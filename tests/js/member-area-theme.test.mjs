import assert from 'node:assert/strict';
import test from 'node:test';
import { contrast } from '../../resources/js/lib/colorTools.js';
import { memberAreaThemeVars } from '../../resources/js/lib/memberAreaTheme.js';

const wine = { custom_enabled: true, primary: '#65152d', background: '#faf4eb', text: '#351d24', accent: '#b78a48' };

test('sem a opção ligada, o visual padrão continua', () => {
    assert.equal(memberAreaThemeVars({ ...wine, custom_enabled: false }), null);
    assert.equal(memberAreaThemeVars(undefined), null);
    assert.equal(memberAreaThemeVars({ custom_enabled: true, primary: 'red;}' }), null);
});

test('fundo claro vira tom escuro e tudo fica legível', () => {
    const vars = memberAreaThemeVars(wine);
    assert.ok(contrast(vars['--ma-bg'], '#ffffff') > 14);
    assert.ok(contrast(vars['--ma-text'], vars['--ma-bg']) > 12);
    assert.ok(contrast(vars['--ma-primary'], vars['--ma-bg']) >= 4.5);
    assert.ok(contrast(vars['--color-zinc-400'], vars['--color-zinc-800']) >= 4.5);
});

test('fundo escuro escolhido é respeitado', () => {
    assert.equal(memberAreaThemeVars({ ...wine, background: '#101820' })['--ma-bg'], '#101820');
});
