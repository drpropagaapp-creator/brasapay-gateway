import { contrast, mix, toHex, toRgb } from './colorTools.js';
import { isKnownFont } from './landingFonts.js';

/** Escurece a cor até o texto branco por cima ficar legível. */
function underWhiteText(rgb) {
    let color = rgb;
    for (let i = 0; i < 20 && contrast(toHex(color), '#ffffff') < 4.5; i += 1) color = mix([0, 0, 0], color, 0.1);
    return toHex(color);
}

/**
 * Cores próprias do checkout (opcional, `appearance.custom_enabled`), ou null no visual padrão.
 *
 * O botão de pagar tem texto branco: se a cor for clara demais, ela escurece até o texto
 * ficar legível.
 */
export function checkoutTheme(appearance) {
    if (!appearance?.custom_enabled) return null;
    const primary = toRgb(appearance.primary_color);
    if (!primary) return null;

    const hex = underWhiteText(primary);
    const background = toRgb(appearance.background_color);
    const bump = toRgb(appearance.order_bump_color);
    const button = toRgb(appearance.button_color);

    return {
        primary: hex,
        background: background ? toHex(background) : 'transparent',
        orderBump: bump ? toHex(bump) : hex,
        button: button ? underWhiteText(button) : hex,
        vars: { '--lime-300': hex, '--focus-ring': `${hex}33`, '--shadow-glow': `0 10px 26px -8px ${hex}99` },
    };
}

/** Estilo para aplicar uma fonte da lista em um trecho da página; vazio se não houver escolha. */
export function fontStyle(name) {
    if (!isKnownFont(name)) return {};
    const family = `'${name}', system-ui, sans-serif`;
    return { fontFamily: family, '--font-body': family, '--font-display': family };
}

const BRAND = { background: '#151718', text: '#E1FB4D' };
const color = (value) => {
    const rgb = toRgb(value);
    return rgb ? toHex(rgb) : null;
};

/** Preto e branco era o padrão gravado antes de existir a opção: não conta como escolha do vendedor. */
function timerHasOwnColors(timer) {
    if (typeof timer?.custom_enabled === 'boolean') return timer.custom_enabled;
    const background = color(timer?.background_color);
    const text = color(timer?.text_color);
    return Boolean((background && background !== '#000000') || (text && text !== '#ffffff'));
}

/** Cores do cronômetro: as escolhidas nele, senão as do checkout, senão as da plataforma. */
export function timerColors(timer, theme = null) {
    if (timerHasOwnColors(timer)) {
        const text = color(timer.text_color) ?? BRAND.text;
        return { custom: true, background: color(timer.background_color) ?? BRAND.background, text, time: color(timer.time_color) ?? text };
    }
    if (theme) return { custom: false, background: theme.primary, text: '#ffffff', time: '#ffffff' };
    return { custom: false, ...BRAND, time: BRAND.text };
}

/** Cores da notificação de venda, ou null no visual padrão. */
export function notificationColors(config) {
    if (!config?.custom_enabled) return null;
    return { background: color(config.background_color) ?? '#ffffff', text: color(config.text_color) ?? '#111827' };
}
