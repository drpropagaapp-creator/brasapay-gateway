/**
 * Ponte com o app das lojas (Capacitor). Só é importada quando a ponte existe (`hasBridge()` em ./nativeApp): os
 * plugins ficam num pedaço à parte do JS e quem está no navegador nunca os baixa.
 *
 * A versão dos plugins aqui acompanha a do app (mesma versão maior do Capacitor, mobile/package.json): o app das
 * lojas não muda quando o painel é publicado. Todo plugin é conferido antes (`isPluginAvailable`) e tem plano B.
 */
import { Capacitor, registerPlugin } from '@capacitor/core';
import { App } from '@capacitor/app';
import { Browser } from '@capacitor/browser';
import { PushNotifications } from '@capacitor/push-notifications';
import { SplashScreen } from '@capacitor/splash-screen';
import axios from 'axios';
import { router } from '@inertiajs/vue3';
import { backAction } from './nativeApp';

/** Android: o push só está pronto quando a build tem o google-services.json (plugin próprio, MainActivity). */
const BrasaPayPush = registerPlugin('BrasaPayPush');

/** Canal do Android: o servidor manda para este id (NativeAppPushSettings::ANDROID_CHANNEL). */
const CHANNEL = 'avisos';

let tapHandled = false;

export function startBridge() {
    // A abertura sai assim que a página pinta.
    requestAnimationFrame(() => requestAnimationFrame(() => void SplashScreen.hide().catch(() => {})));

    if (Capacitor.isPluginAvailable('App')) {
        App.addListener('backButton', ({ canGoBack }) => {
            if (backAction(window.location.pathname, canGoBack) === 'voltar') window.history.back();
            else void App.minimizeApp().catch(() => {});
        });
        // Link da BrasaPay aberto pelo celular (Universal Links no iPhone; no Android o MainActivity já carrega).
        // Ex.: o link de confirmação do e-mail volta para o app em vez de ficar no navegador.
        App.addListener('appUrlOpen', ({ url }) => openLinkInApp(url));
        void App.getLaunchUrl()
            .then((launch) => openLinkInApp(launch?.url, true))
            .catch(() => {});
    }

    // Toque num aviso: abre a tela dele (só endereço do próprio painel).
    if (Capacitor.isPluginAvailable('PushNotifications') && !tapHandled) {
        tapHandled = true;
        PushNotifications.addListener('pushNotificationActionPerformed', (action) => {
            const url = action?.notification?.data?.url;
            openPanelUrl(url);
        });
    }
}

/** Carrega no próprio app um link https do mesmo site (só uma vez por link, para não repetir ao recarregar). */
function openLinkInApp(url, onlyOnce = false) {
    if (typeof url !== 'string' || !url) return;
    try {
        const target = new URL(url);
        if (target.protocol !== 'https:' || target.host !== window.location.host) return;
        if (target.href === window.location.href) return;
        if (onlyOnce) {
            const key = 'bp_launch_url_done';
            if (window.sessionStorage.getItem(key) === target.href) return;
            window.sessionStorage.setItem(key, target.href);
        }
        window.location.assign(target.href);
    } catch {
        //
    }
}

function openPanelUrl(url) {
    if (typeof url !== 'string' || !url) return;
    try {
        const target = new URL(url, window.location.href);
        if (target.host !== window.location.host) return;
        router.visit(target.pathname + target.search);
    } catch {
        //
    }
}

export async function openInBrowser(url) {
    if (Capacitor.isPluginAvailable('Browser')) {
        await Browser.open({ url });
        return;
    }
    window.location.assign(url);
}

async function pushReady() {
    if (!Capacitor.isPluginAvailable('PushNotifications')) return false;
    if (Capacitor.getPlatform() === 'ios') return true;
    if (!Capacitor.isPluginAvailable('BrasaPayPush')) return false;
    return BrasaPayPush.isReady().then((r) => !!r?.ready, () => false);
}

async function ensureChannel() {
    if (Capacitor.getPlatform() !== 'android') return;
    await PushNotifications.createChannel({
        id: CHANNEL,
        name: 'Vendas e avisos',
        description: 'Vendas aprovadas, Pix e boletos gerados, saques e avisos da BrasaPay',
        importance: 4,
        vibration: true,
    }).catch(() => {});
}

/** Token do aparelho, ou null (sem permissão, sem push nesta build, ou o registro falhou). */
async function deviceToken(ask) {
    let { receive } = await PushNotifications.checkPermissions();
    if (receive !== 'granted') {
        if (!ask || receive === 'denied') return null;
        receive = (await PushNotifications.requestPermissions()).receive;
        if (receive !== 'granted') return null;
    }
    await ensureChannel();
    return new Promise((resolve) => {
        const handles = [];
        let done = false;
        const finish = (token) => {
            if (done) return;
            done = true;
            for (const h of handles) void h.then((x) => x.remove()).catch(() => {});
            resolve(token);
        };
        handles.push(PushNotifications.addListener('registration', (t) => finish(t?.value || null)));
        handles.push(PushNotifications.addListener('registrationError', () => finish(null)));
        void PushNotifications.register().catch(() => finish(null));
        setTimeout(() => finish(null), 15000);
    });
}

export async function registerPush(ask) {
    if (!(await pushReady())) return false;
    const token = await deviceToken(ask);
    if (!token) return false;
    try {
        const { data } = await axios.post('/painel/app-dispositivo', {
            platform: Capacitor.getPlatform() === 'ios' ? 'ios' : 'android',
            token,
            device_label: Capacitor.getPlatform() === 'ios' ? 'App iPhone' : 'App Android',
        });
        return !!data?.success;
    } catch {
        return false;
    }
}
