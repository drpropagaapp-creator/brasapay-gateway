package br.com.brasapay.app;

import android.content.Intent;
import android.net.Uri;
import android.os.Bundle;
import android.webkit.WebView;
import androidx.activity.OnBackPressedCallback;
import com.getcapacitor.BridgeActivity;

/**
 * Casca do app da BrasaPay (mesmo modelo do app EVIA): o WebView abre o painel em produção (capacitor.config.ts).
 *
 * Aqui ficam só duas regras que a página não consegue decidir sozinha:
 * - o botão voltar quando a página não tem a ponte (login, sem conexão);
 * - os links da BrasaPay entregues pelo Android (App Links), que abrem dentro do app.
 */
public class MainActivity extends BridgeActivity {

    /** Raiz de quem ainda não entrou: voltar dali é sair do app, não rodar o histórico. */
    private static final String LOGIN_PATH = "/login";

    @Override
    protected void onCreate(Bundle savedInstanceState) {
        // Plugins próprios do app entram antes de a ponte nascer.
        registerPlugin(PushReadyPlugin.class);
        super.onCreate(savedInstanceState);
        if (bridge == null) return;
        // Registrado depois dos plugins: é consultado antes deles.
        getOnBackPressedDispatcher().addCallback(this, backFallback);
        // Só na primeira criação: ao recriar a tela, o Android devolve o mesmo intent de abertura.
        if (savedInstanceState == null) openLink(getIntent());
    }

    @Override
    protected void onNewIntent(Intent intent) {
        super.onNewIntent(intent);
        openLink(intent);
    }

    /** Link https da BrasaPay entregue pelo Android: abre no próprio WebView. */
    private void openLink(Intent intent) {
        if (bridge == null || intent == null || !Intent.ACTION_VIEW.equals(intent.getAction())) return;
        Uri link = intent.getData();
        if (link == null || !"https".equals(link.getScheme()) || !inApp(link)) return;
        bridge.getWebView().loadUrl(link.toString());
    }

    /** O endereço navega dentro do app? (A origem do app e os hosts de `server.allowNavigation`.) */
    private boolean inApp(Uri link) {
        String host = link.getHost();
        return host != null && (host.equals(Uri.parse(bridge.getAppUrl()).getHost()) || bridge.getAppAllowNavigationMask().matches(host));
    }

    /**
     * Botão voltar. Na origem do app quem decide é a página (resources/js/lib/nativeApp.js), pelo plugin App.
     * Sem ponte (página sem conexão) ou no login: volta uma tela e, sem histórico, o app vai para o segundo plano.
     */
    private final OnBackPressedCallback backFallback = new OnBackPressedCallback(true) {
        @Override
        public void handleOnBackPressed() {
            WebView view = bridge.getWebView();
            Uri page = view.getUrl() == null ? null : Uri.parse(view.getUrl());
            if (!view.canGoBack() || isRoot(view.getUrl(), page)) {
                moveTaskToBack(true);
            } else if (onAppOrigin(page)) {
                // Passa a vez ao plugin App, que avisa a página.
                setEnabled(false);
                getOnBackPressedDispatcher().onBackPressed();
                setEnabled(true);
            } else {
                view.goBack();
            }
        }
    };

    /** Telas de onde voltar é sair: o login e a página sem conexão (voltar dela só repetiria a falha). */
    private boolean isRoot(String url, Uri page) {
        if (url == null || page == null) return false;
        return url.equals(bridge.getErrorUrl()) || LOGIN_PATH.equals(page.getPath());
    }

    private boolean onAppOrigin(Uri page) {
        if (page == null || page.getHost() == null) return false;
        Uri app = Uri.parse(bridge.getAppUrl());
        return page.getHost().equals(app.getHost()) && page.getPort() == app.getPort() && String.valueOf(page.getScheme()).equals(app.getScheme());
    }
}
