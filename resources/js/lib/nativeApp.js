/**
 * App da BrasaPay nas lojas (Capacitor, pasta mobile/), visto pelo painel.
 *
 * O app é uma casca que abre este mesmo painel. Aqui o painel:
 * - sabe que está dentro do app (marca `BrasaPay-App/<android|ios>/<versão>` no user agent);
 * - esconde a abertura, cuida do botão voltar do Android e abre no navegador do aparelho o que não é do painel
 *   (checkout, área de membros, outros sites) — o app não vende nada;
 * - registra o aparelho para os avisos de venda (push nativo), pedindo a permissão na primeira vez que o seller abre.
 *
 * Este arquivo não importa o Capacitor: quem está no navegador não baixa nada dele. Os plugins vêm de `./nativeBridge`,
 * carregado só quando a ponte existe.
 */

const MARKER = /\bBrasaPay-App\/(ios|android)(?:\/([0-9][0-9A-Za-z.-]{0,20}))?/;

/** Plataforma do app ou null no navegador/PWA. */
export function appPlatform(userAgent = typeof navigator !== 'undefined' ? navigator.userAgent : '') {
    const m = userAgent ? MARKER.exec(userAgent) : null;
    return m ? m[1] : null;
}

/** A página está dentro do app das lojas? */
export function inApp(userAgent) {
    return appPlatform(userAgent) !== null;
}

/** A ponte dos plugins está nesta página? (O Capacitor só a injeta na origem de `server.url`.) */
export function hasBridge() {
    if (typeof window === 'undefined') return false;
    return Boolean(window.Capacitor?.isNativePlatform?.());
}

/** Caminhos de brasapay.com.br que não são do painel: abrem no navegador do aparelho. */
const OUTSIDE_PANEL = /^\/(c\/|checkout(\/|$)|m\/|painel-cliente(\/|$)|area-membros(\/|$))/;

/** O link deve sair do app? (Outro host, ou checkout/área de membros no mesmo host.) */
export function opensOutside(href, here = typeof window !== 'undefined' ? window.location : null) {
    if (!href || !here) return false;
    let url;
    try {
        url = new URL(href, here.href);
    } catch {
        return false;
    }
    if (url.protocol !== 'http:' && url.protocol !== 'https:') return false;
    if (url.host !== here.host) return true;
    return OUTSIDE_PANEL.test(url.pathname);
}

/** Telas de onde o botão voltar do Android põe o app em segundo plano, em vez de voltar. */
const HOME = /^\/(dashboard|login)\/?$/;

export function backAction(pathname, canGoBack) {
    return canGoBack && !HOME.test(pathname) ? 'voltar' : 'minimizar';
}

let started = false;

/** Liga o app nesta página (chamado uma vez, no boot do painel). */
export function startNativeApp() {
    if (started || !inApp()) return;
    started = true;
    document.documentElement.classList.add('in-native-app');

    // Links que saem do painel abrem no navegador do aparelho. Fase de captura: vale também para links do Inertia.
    document.addEventListener(
        'click',
        (event) => {
            if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;
            const link = event.target?.closest?.('a[href]');
            if (!link || link.hasAttribute('download')) return;
            const href = link.getAttribute('href');
            if (!href || href.startsWith('#') || !opensOutside(href)) return;
            event.preventDefault();
            event.stopPropagation();
            openOutside(new URL(href, window.location.href).toString());
        },
        true,
    );

    // window.open (botões "ver checkout", "abrir link"): mesma regra.
    const nativeOpen = window.open?.bind(window);
    window.open = (url, ...rest) => {
        if (typeof url === 'string' && url && opensOutside(url)) {
            openOutside(new URL(url, window.location.href).toString());
            return null;
        }
        return nativeOpen ? nativeOpen(url, ...rest) : null;
    };

    if (!hasBridge()) return;
    import('./nativeBridge')
        .then((bridge) => bridge.startBridge())
        .catch(() => {});
}

/** Abre um endereço fora do app: navegador do aparelho (aba integrada), ou a navegação normal sem a ponte. */
export function openOutside(url) {
    if (hasBridge()) {
        import('./nativeBridge')
            .then((bridge) => bridge.openInBrowser(url))
            .catch(() => window.location.assign(url));
        return;
    }
    window.location.assign(url);
}

/**
 * Registra este aparelho para os avisos de venda. `ask`: pode pedir a permissão (o painel pede na primeira vez que
 * o seller entra pelo app). Sem ponte ou fora do app, não faz nada.
 */
export async function registerAppPush(ask = true) {
    if (!inApp() || !hasBridge()) return false;
    try {
        const bridge = await import('./nativeBridge');
        return await bridge.registerPush(ask);
    } catch {
        return false;
    }
}
