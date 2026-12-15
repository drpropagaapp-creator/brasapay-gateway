<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\AccountManager;
use App\Models\BrandingSetting;
use App\Models\PanelPushCampaign;
use App\Models\PanelPushSubscription;
use App\Models\User;
use App\Services\PanelPushCampaignService;
use App\Services\PanelPushService;
use App\Services\StorageService;
use App\Support\BrandingAssetUrls;
use App\Support\NativeAppPushSettings;
use App\Support\PanelPushAudienceResolver;
use App\Support\PanelPushSettings;
use App\Support\PanelPushTargetUrl;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Página "Campanhas push" do admin: escrever o aviso, ver a prévia no celular, saber quantos vão receber,
 * mandar um teste para si mesmo e enviar ou agendar. O envio em si usa as mesmas rotas de App → Notificações push.
 */
class PushCampaignsController extends Controller
{
    public function index(): Response
    {
        $row = BrandingSetting::query()->whereNull('tenant_id')->first();
        $data = BrandingAssetUrls::resolveData([
            'app_name' => (string) ((is_array($row?->data) ? $row->data : [])['app_name'] ?? config('getfy.app_name', 'BrasaPay')),
            'pwa_icon_192' => (string) ((is_array($row?->data) ? $row->data : [])['pwa_icon_192'] ?? config('getfy.pwa_icon_192', '')),
        ]);

        return Inertia::render('Platform/CampanhasPush/Index', [
            'app_name' => $data['app_name'] ?: 'BrasaPay',
            'app_icon' => $data['pwa_icon_192'] ?: null,
            'push_ready' => PanelPushSettings::isPushEnabled() || NativeAppPushSettings::isConfigured(),
            'audiences' => PanelPushCampaign::audienceLabels(),
            'account_managers' => Schema::hasTable('account_managers')
                ? AccountManager::query()->active()->orderBy('name')->get(['id', 'name'])
                    ->map(fn (AccountManager $m) => ['id' => $m->id, 'name' => $m->name])
                    ->values()
                    ->all()
                : [],
            'devices' => [
                'app_android' => PanelPushSubscription::query()->where('provider', PanelPushSubscription::PROVIDER_APP)
                    ->where('platform', PanelPushSubscription::PLATFORM_ANDROID)->count(),
                'app_ios' => PanelPushSubscription::query()->where('provider', PanelPushSubscription::PROVIDER_APP)
                    ->where('platform', PanelPushSubscription::PLATFORM_IOS)->count(),
                'total' => PanelPushSubscription::query()->count(),
            ],
            'timezone' => config('app.timezone', 'America/Sao_Paulo'),
        ]);
    }

    /** Quantas pessoas e aparelhos recebem com o público escolhido. */
    public function reach(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'audience' => ['required', 'string', 'max:64'],
            'audience_filters' => ['nullable', 'array'],
        ]);
        if (! array_key_exists($validated['audience'], PanelPushCampaign::audienceLabels())) {
            return response()->json(['ok' => false, 'message' => 'Público inválido.'], 422);
        }

        return response()->json([
            'ok' => true,
            'reach' => PanelPushAudienceResolver::reach($validated['audience'], $validated['audience_filters'] ?? []),
        ]);
    }

    /** Manda o aviso que está sendo escrito só para os aparelhos do próprio admin. Não entra no histórico. */
    public function test(Request $request, PanelPushService $push): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:500'],
            'url' => ['nullable', 'string', 'max:2048'],
            'image_url' => ['nullable', 'string', 'max:2048'],
        ]);

        if (! PanelPushSettings::isPushEnabled() && ! NativeAppPushSettings::isConfigured()) {
            return response()->json(['ok' => false, 'message' => 'O push ainda não está configurado (App → Notificações push).'], 422);
        }

        try {
            $url = PanelPushTargetUrl::normalize($validated['url'] ?? null);
            $image = PanelPushCampaignService::normalizeImageUrl($validated['image_url'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        $subs = PanelPushSubscription::query()->where('user_id', $request->user()->id)->get();
        if ($subs->isEmpty()) {
            return response()->json([
                'ok' => false,
                'message' => 'Você ainda não tem nenhum aparelho com aviso ativo. Entre no app da BrasaPay com esta conta ou ative as notificações no navegador.',
            ], 422);
        }

        $result = $push->sendToSubscriptions(
            $subs,
            trim(strip_tags($validated['title'])),
            trim(strip_tags($validated['body'])),
            $url,
            'campaign_test_'.$request->user()->id,
            $image
        );
        $sent = (int) ($result['sent'] ?? 0);

        return response()->json([
            'ok' => $sent > 0,
            'message' => $sent > 0
                ? "Teste enviado para {$sent} aparelho(s) seu(s)."
                : 'Nenhum aparelho seu recebeu o teste. Confira as notificações do app ou do navegador.',
            'result' => $result,
        ], $sent > 0 ? 200 : 422);
    }

    /** Sobe a imagem grande da campanha e devolve o endereço https dela. */
    public function uploadImage(Request $request, StorageService $storage): JsonResponse
    {
        $request->validate([
            // Google recomenda até 1 MB para a imagem do aviso no Android.
            'file' => ['required', 'file', 'max:1024', 'mimes:jpg,jpeg,png,webp'],
        ]);

        $uploaded = $storage->storeUploadedPublicFile($request->file('file'), 'push-campaigns');
        $url = (string) $uploaded['url'];
        if (str_starts_with($url, '/')) {
            $url = url($url);
        }
        if (! str_starts_with(strtolower($url), 'https://') && app()->environment('production')) {
            return response()->json(['ok' => false, 'message' => 'A imagem foi salva, mas sem endereço https. Ela não pode ir no aviso.'], 422);
        }

        return response()->json(['ok' => true, 'url' => $url]);
    }

    /** Busca de infoprodutores para o público "Infoprodutores selecionados". */
    public function merchants(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        $ids = array_values(array_filter(array_map('intval', (array) $request->query('ids', []))));

        $query = User::query()->where('role', User::ROLE_INFOPRODUTOR);
        if ($ids !== []) {
            $query->whereIn('id', $ids);
        } elseif (mb_strlen($q) >= 2) {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
            $query->where(function ($w) use ($like, $q) {
                $w->where('name', 'like', $like)->orWhere('email', 'like', $like);
                if (ctype_digit($q)) {
                    $w->orWhere('id', (int) $q);
                }
            });
        } else {
            return response()->json(['data' => []]);
        }

        $rows = $query->orderBy('name')->limit(20)->get(['id', 'name', 'email']);

        return response()->json([
            'data' => $rows->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email])->values(),
        ]);
    }
}
