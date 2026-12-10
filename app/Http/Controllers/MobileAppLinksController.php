<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;

/**
 * Vínculo do domínio com o app das lojas (links do painel que abrem o app).
 * - Android: /.well-known/assetlinks.json (App Links). O Android não segue redirecionamento.
 * - iPhone: /.well-known/apple-app-site-association (Universal Links), JSON sem extensão.
 */
class MobileAppLinksController extends Controller
{
    public function assetLinks(): JsonResponse
    {
        $fingerprints = (array) config('mobile_app.android_sha256', []);
        $statements = $fingerprints === [] ? [] : [[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => (string) config('mobile_app.bundle_id'),
                'sha256_cert_fingerprints' => array_values($fingerprints),
            ],
        ]];

        return response()->json($statements, 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }

    public function appleAppSiteAssociation(): JsonResponse
    {
        $appId = config('mobile_app.apple_team_id').'.'.config('mobile_app.bundle_id');
        $components = array_map(fn (string $path) => ['/' => $path], (array) config('mobile_app.link_paths', []));

        return response()->json([
            'applinks' => [
                'details' => [[
                    'appIDs' => [$appId],
                    'components' => $components,
                ]],
            ],
        ], 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }

    /** "Abrir no app": com o app instalado o celular abre o app; sem ele, cai no painel na web. */
    public function open(): RedirectResponse
    {
        return redirect('/dashboard');
    }
}
