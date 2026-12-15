<?php

/**
 * App da BrasaPay nas lojas (pasta mobile/). Usado pelos arquivos de /.well-known que ligam o domínio ao app
 * (links do painel que abrem o app no celular).
 */
return [
    // Contato publicado nas páginas /ajuda e /excluir-conta (URL de suporte exigida pela App Store).
    'support_email' => env('BRASAPAY_SUPPORT_EMAIL'),

    'bundle_id' => env('BRASAPAY_APP_ID', 'br.com.brasapay.app'),

    // Team ID da conta Apple Developer (o mesmo do ExportOptions.plist do app de iPhone).
    'apple_team_id' => env('BRASAPAY_APP_APPLE_TEAM_ID', '5BGK7Q9KNJ'),

    // Impressões SHA-256 dos certificados que assinam o app Android (dados públicos, ficam no código porque o .env do
    // servidor não chega ao container):
    // - assinatura do Google Play ("Play App Signing", Play Console → Integridade do app), que assina o app instalado pela loja;
    // - chave de envio da empresa (brasapay-envio.jks), que assina o pacote enviado ao Play.
    // Nunca colocar a chave de desenvolvimento de uma máquina: quem a copiasse receberia os links num app falso.
    'android_sha256' => array_values(array_filter(array_map('trim', explode(',', (string) env(
        'BRASAPAY_APP_ANDROID_SHA256',
        '10:E8:E5:9F:2C:65:F8:2E:D8:14:F3:12:D3:A5:33:66:F6:D4:5D:9F:51:D9:7E:5F:77:2A:BF:25:05:73:29:29,'
        .'60:BA:20:16:B6:2B:E8:27:D0:65:08:3F:44:01:9C:7A:A1:98:25:1C:E1:60:E2:22:04:EB:E6:DD:D0:45:47:3F'
    ))))),

    // Caminhos do painel que abrem o app. Checkout e área de membros ficam no navegador.
    // Páginas das lojas (tela "E-mail confirmado" de quem abre o link sem o app).
    'app_store_url' => env('BRASAPAY_APP_STORE_URL', 'https://apps.apple.com/br/app/id6847475037'),
    'play_store_url' => env('BRASAPAY_PLAY_STORE_URL', 'https://play.google.com/store/apps/details?id=br.com.brasapay.app'),

    'link_paths' => ['/abrir-app', '/dashboard', '/dashboard/*', '/vendas', '/vendas/*', '/financeiro', '/financeiro/*'],
];
