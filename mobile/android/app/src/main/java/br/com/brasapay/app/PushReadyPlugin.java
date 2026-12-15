package br.com.brasapay.app;

import android.content.Context;
import com.getcapacitor.JSObject;
import com.getcapacitor.Plugin;
import com.getcapacitor.PluginCall;
import com.getcapacitor.PluginMethod;
import com.getcapacitor.annotation.CapacitorPlugin;
import java.util.List;

/**
 * O push está pronto neste app? Só está quando a build foi feita com o `google-services.json` do projeto Firebase.
 * Sem ele, pedir o registro ao plugin de push derruba o app; por isso a página pergunta aqui antes.
 * Por reflexão, para o app não depender do Firebase na compilação (mesmo plugin do app EVIA).
 */
@CapacitorPlugin(name = "BrasaPayPush")
public class PushReadyPlugin extends Plugin {

    @PluginMethod
    public void isReady(PluginCall call) {
        boolean ready = false;
        try {
            Class<?> firebase = Class.forName("com.google.firebase.FirebaseApp");
            Object apps = firebase.getMethod("getApps", Context.class).invoke(null, getContext());
            ready = apps instanceof List && !((List<?>) apps).isEmpty();
        } catch (Exception | LinkageError ignored) {
            // Sem a biblioteca ou sem configuração: não está pronto.
        }
        JSObject result = new JSObject();
        result.put("ready", ready);
        call.resolve(result);
    }
}
