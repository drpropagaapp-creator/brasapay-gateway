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

    // Impressões SHA-256 das chaves que assinam o app Android: a de envio e a do "Play App Signing"
    // (Play Console → Configuração → Integridade do app). Separadas por vírgula. Vazio: os links abrem no navegador.
    // Nunca colocar a chave de desenvolvimento de uma máquina: quem a copiasse receberia os links num app falso.
    'android_sha256' => array_values(array_filter(array_map('trim', explode(',', (string) env('BRASAPAY_APP_ANDROID_SHA256', ''))))),

    // Caminhos do painel que abrem o app. Checkout e área de membros ficam no navegador.
    'link_paths' => ['/abrir-app', '/dashboard', '/dashboard/*', '/vendas', '/vendas/*', '/financeiro', '/financeiro/*'],
];
