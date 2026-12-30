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

export const FONT_NAMES = Object.keys(FONTS);
export const isKnownFont = (name) => typeof name === 'string' && Object.hasOwn(FONTS, name);

function fontsUrl(names) {
    const families = names.map((name) => `family=${name.replace(/ /g, '+')}${FONTS[name] ? `:${FONTS[name]}` : ''}`);

    return families.length ? `https://fonts.googleapis.com/css2?${families.join('&')}&display=swap` : null;
}

function addStylesheet(href, doc) {
    if (!href || Array.from(doc.querySelectorAll('link[data-landing-fonts]')).some((l) => l.href === href)) return;
    const link = doc.createElement('link');
    link.rel = 'stylesheet';
    link.href = href;
    link.setAttribute('data-landing-fonts', '');
    doc.head.appendChild(link);
}

/** Endereço do Google Fonts com as fontes citadas nos blocos, ou null se não houver nenhuma. */
export function landingFontsUrl(blocks) {
    const css = (Array.isArray(blocks) ? blocks : [])
        .filter((b) => b?.type === 'html')
        .map((b) => `${b.props?.css_scoped ?? b.props?.css ?? ''}\n${b.props?.html ?? ''}`)
        .join('\n');
    const declared = (css.match(/font(?:-family)?\s*:[^;}]+/gi) ?? []).join('\n').toLowerCase();

    return fontsUrl(FONT_NAMES.filter((name) => new RegExp(`(^|[\\s,:'"])${name.toLowerCase()}($|[\\s,;'"!])`, 'm').test(declared)));
}

/** Coloca a folha de fontes na página uma vez só. */
export function loadLandingFonts(blocks, doc = document) {
    addStylesheet(landingFontsUrl(blocks), doc);
}

/** Carrega as fontes escolhidas pelo nome; ignora as que não estão na lista. */
export function loadFonts(names, doc = document) {
    addStylesheet(fontsUrl([...new Set(names)].filter(isKnownFont)), doc);
}
