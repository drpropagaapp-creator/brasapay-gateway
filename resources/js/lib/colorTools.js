/** Contas de cor usadas pelas telas que aceitam as cores do vendedor. */
export function toRgb(hex) {
    let h = String(hex ?? '').trim().replace(/^#/, '');
    if (/^[0-9a-f]{3}$/i.test(h)) h = h.replace(/./g, '$&$&');
    if (!/^[0-9a-f]{6}$/i.test(h)) return null;
    return [0, 2, 4].map((i) => parseInt(h.slice(i, i + 2), 16));
}

export const toHex = (rgb) => `#${rgb.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('')}`;

/** Mistura `amount` (0 a 1) de `a` em `b`. */
export const mix = (a, b, amount) => a.map((v, i) => v * amount + b[i] * (1 - amount));

export function luminance(rgb) {
    const [r, g, b] = rgb.map((v) => {
        const c = v / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

/** Contraste (WCAG) entre duas cores em hexadecimal. */
export function contrast(a, b) {
    const [hi, lo] = [luminance(toRgb(a)), luminance(toRgb(b))].sort((x, y) => y - x);
    return (hi + 0.05) / (lo + 0.05);
}
