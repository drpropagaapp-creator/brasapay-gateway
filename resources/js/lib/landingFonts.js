/**
 * Fontes do Google usadas no CSS dos blocos da landing do checkout.
 *
 * O CSS do vendedor não pode ter @import nem @font-face, então a página carrega a fonte
 * por ele: basta citar o nome em font-family. Só entram as fontes desta lista.
 */
const FONTS = {
    'Playfair Display': 'ital,wght@0,500..800;1,500..800',
    'Cormorant Garamond': 'ital,wght@0,500;0,600;0,700;1,500;1,600',
    'DM Serif Display': 'ital@0;1',
    Lora: 'ital,wght@0,400..700;1,400..700',
    'DM Sans': 'wght@400..800',
    Montserrat: 'wght@400..800',
    Poppins: 'wght@400;500;600;700;800',
    Inter: 'wght@400..800',
    Raleway: 'wght@400..800',
    Oswald: 'wght@400..700',
    'Bebas Neue': null,
};

/** Endereço do Google Fonts com as fontes citadas nos blocos, ou null se não houver nenhuma. */
export function landingFontsUrl(blocks) {
    const css = (Array.isArray(blocks) ? blocks : [])
        .filter((b) => b?.type === 'html')
        .map((b) => `${b.props?.css_scoped ?? b.props?.css ?? ''}\n${b.props?.html ?? ''}`)
        .join('\n');
    const declared = (css.match(/font(?:-family)?\s*:[^;}]+/gi) ?? []).join('\n').toLowerCase();
    const families = Object.entries(FONTS)
        .filter(([name]) => new RegExp(`(^|[\\s,:'"])${name.toLowerCase()}($|[\\s,;'"!])`, 'm').test(declared))
        .map(([name, axes]) => `family=${name.replace(/ /g, '+')}${axes ? `:${axes}` : ''}`);

    return families.length ? `https://fonts.googleapis.com/css2?${families.join('&')}&display=swap` : null;
}

/** Coloca a folha de fontes na página uma vez só. */
export function loadLandingFonts(blocks, doc = document) {
    const href = landingFontsUrl(blocks);
    if (!href || Array.from(doc.querySelectorAll('link[data-landing-fonts]')).some((l) => l.href === href)) return;
    const link = doc.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    link.setAttribute('data-landing-fonts', '');
    doc.head.appendChild(link);
}
