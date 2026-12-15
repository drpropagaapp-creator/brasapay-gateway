import type { CapacitorConfig } from "@capacitor/cli";
import app from "./version.json";

/**
 * App da BrasaPay para o seller (Capacitor, estratégia "Hosted", igual ao app EVIA).
 *
 * O app é uma casca que abre o painel em produção. Tudo o que o seller vê no painel web aparece no app na hora, sem
 * build nova. Dentro do app ficam só a abertura, a página "sem conexão" e a ponte dos plugins (push, voltar, navegador).
 *
 * - Só brasapay.com.br navega dentro do app. Links de outros hosts (domínios dos sellers, áreas de membros por domínio
 *   próprio, bancos, adquirentes) abrem no navegador do aparelho.
 * - Checkout e área de membros, mesmo em brasapay.com.br, abrem no navegador do sistema: quem decide é o painel
 *   (resources/js/lib/nativeApp.js), porque o app não vende nada.
 * - O servidor reconhece o app pela marca `BrasaPay-App/<android|ios>/<versão>` no user agent.
 */

/** Tela inicial. `BRASAPAY_APP_URL` troca o destino em builds de teste (servidor local ou de homologação). */
export const APP_URL = process.env.BRASAPAY_APP_URL?.trim() || "https://brasapay.com.br/dashboard";

const target = new URL(APP_URL);
const local = target.protocol === "http:";

/** Só estes hosts navegam dentro do app. */
export const ALLOWED_HOSTS = local ? [target.hostname] : ["brasapay.com.br"];

/** Fundo da abertura e da página sem conexão: o mesmo fundo escuro do painel (manifest do PWA). */
const BACKGROUND = "#18181B";

const config: CapacitorConfig = {
  // Identificador nas lojas. Depois do primeiro envio ao Google Play / App Store não muda mais.
  appId: "br.com.brasapay.app",
  appName: "BrasaPay",
  webDir: "shell",
  backgroundColor: BACKGROUND,
  server: {
    url: APP_URL,
    allowNavigation: ALLOWED_HOSTS,
    errorPath: "offline.html",
    cleartext: local,
  },
  android: {
    appendUserAgent: `BrasaPay-App/android/${app.version}`,
    // Depuração do WebView só em build de desenvolvimento (padrão do Capacitor).
  },
  ios: {
    appendUserAgent: `BrasaPay-App/ios/${app.version}`,
    contentInset: "never",
  },
  plugins: {
    // A página esconde a abertura assim que pinta (resources/js/lib/nativeApp.js); o teto evita prender o seller
    // na abertura quando a página não tem a ponte (ex.: sem conexão).
    SplashScreen: { launchShowDuration: 3000, launchAutoHide: true, backgroundColor: BACKGROUND, showSpinner: false },
    // O painel é escuro: ícones claros nas barras do sistema.
    SystemBars: { style: "DARK", insetsHandling: "css", initialViewportFitValueHint: "cover" },
    Keyboard: { resize: "native" },
    // Com o app aberto, o aviso de venda também aparece como notificação.
    PushNotifications: { presentationOptions: ["badge", "sound", "alert"] },
  },
};

export default config;
