import { contrast, mix, toHex, toRgb } from './colorTools.js';

/**
 * Cores próprias do checkout (opcional, `appearance.custom_enabled`), ou null no visual padrão.
 *
 * O botão de pagar tem texto branco: se a cor principal for clara demais, ela escurece até
 * o texto ficar legível.
 */
export function checkoutTheme(appearance) {
    if (!appearance?.custom_enabled) return null;
    let primary = toRgb(appearance.primary_color);
    if (!primary) return null;
    for (let i = 0; i < 20 && contrast(toHex(primary), '#ffffff') < 4.5; i += 1) primary = mix([0, 0, 0], primary, 0.1);

    const hex = toHex(primary);
    const background = toRgb(appearance.background_color);
    const bump = toRgb(appearance.order_bump_color);

    return {
        primary: hex,
        background: background ? toHex(background) : 'transparent',
        orderBump: bump ? toHex(bump) : hex,
        vars: { '--lime-300': hex, '--focus-ring': `${hex}33`, '--shadow-glow': `0 10px 26px -8px ${hex}99` },
    };
}
