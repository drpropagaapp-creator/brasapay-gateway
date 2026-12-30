/**
 * Cores próprias da área de membros (opcional, `theme.custom_enabled`).
 *
 * As telas da área têm textos claros. Por isso, quando a cor de fundo escolhida é clara,
 * o fundo vira um tom bem escuro da cor principal. O destaque usa a cor de acento e é
 * clareado até ficar legível sobre o fundo.
 */
function toRgb(hex) {
    let h = String(hex ?? '').trim().replace(/^#/, '');
    if (/^[0-9a-f]{3}$/i.test(h)) h = h.replace(/./g, '$&$&');
    if (!/^[0-9a-f]{6}$/i.test(h)) return null;
    return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16));
}

const toHex = (rgb) => `#${rgb.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('')}`;

/** Mistura `amount` (0 a 1) de `a` em `b`. */
const mix = (a, b, amount) => a.map((v, i) => v * amount + b[i] * (1 - amount));

function luminance(rgb) {
    const [r, g, b] = rgb.map((v) => {
        const c = v / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function contrast(a, b) {
    const [hi, lo] = [luminance(toRgb(a)), luminance(toRgb(b))].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
}

const BLACK = [10, 6, 8];
const WHITE = [255, 255, 255];

/** Variáveis CSS do tema, ou null quando a área usa o visual padrão. */
export function memberAreaThemeVars(theme) {
    if (!theme?.custom_enabled) return null;
    const primary = toRgb(theme.primary);
    if (!primary) return null;

    const chosen = toRgb(theme.background);
    const background = chosen && luminance(chosen) < 0.06 ? chosen : mix(primary, BLACK, 0.3);
    const bg = toHex(background);

    const chosenText = toRgb(theme.text);
    const text = chosenText && luminance(chosenText) > 0.6 ? chosenText : mix(WHITE, primary, 0.94);

    let accent = toRgb(theme.accent) ?? primary;
    for (let i = 0; i < 12 && contrast(toHex(accent), bg) < 6; i += 1) accent = mix(WHITE, accent, 0.12);

    const tone = (amount) => toHex(mix(text, background, amount));

    return {
        '--ma-primary': toHex(accent),
        '--ma-bg': bg,
        '--ma-sidebar-bg': tone(0.07),
        '--ma-text': toHex(text),
        '--lime-300': toHex(accent),
        '--lime-200': toHex(mix(WHITE, accent, 0.25)),
        '--shadow-glow': `0 0 24px ${toHex(accent)}55`,
        '--color-zinc-950': bg,
        '--color-zinc-900': tone(0.05),
        '--color-zinc-800': tone(0.1),
        '--color-zinc-700': tone(0.17),
        '--color-zinc-600': tone(0.27),
        '--color-zinc-500': tone(0.56),
        '--color-zinc-400': tone(0.7),
        '--color-zinc-300': tone(0.82),
        '--color-zinc-200': tone(0.91),
        '--color-zinc-100': toHex(text),
    };
}

/**
 * Aplica as variáveis na página toda, porque os painéis e modais são desenhados fora da área.
 * Devolve a função que desfaz.
 */
export function applyMemberAreaTheme(theme, root = document.documentElement) {
    const vars = memberAreaThemeVars(theme);
    if (!vars) return () => {};
    const previous = Object.keys(vars).map((name) => [name, root.style.getPropertyValue(name)]);
    Object.entries(vars).forEach(([name, value]) => root.style.setProperty(name, value));

    return () => previous.forEach(([name, value]) => (value ? root.style.setProperty(name, value) : root.style.removeProperty(name)));
}
