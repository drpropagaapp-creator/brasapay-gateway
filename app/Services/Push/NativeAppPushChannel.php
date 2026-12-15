<?php

namespace App\Services\Push;

use App\Models\PanelPushSubscription;
use App\Services\Push\Contracts\PanelPushChannel;
use App\Support\NativeAppPushSettings;
use App\Support\PanelPushSettings;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Factory;
use Kreait\Firebase\Messaging\CloudMessage;

/**
 * Push no app da BrasaPay das lojas.
 *
 * - Android: FCM com bloco `notification` (o sistema mostra a notificação, mesmo com o app fechado), canal "avisos"
 *   e o endereço a abrir em `data.url`.
 * - iPhone: APNs direto (ApnsClient).
 *
 * Aparelho que a Google ou a Apple dizem não existir mais é apagado. O token nunca vai para o log.
 */
class NativeAppPushChannel implements PanelPushChannel
{
    public function __construct(
        protected ApnsClient $apns,
    ) {}

    /**
     * @param  Collection<int, PanelPushSubscription>  $subscriptions
     */
    public function send(Collection $subscriptions, string $title, string $body, ?string $url = null, ?string $tag = null, ?string $image = null): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'invalid' => 0, 'expired' => 0, 'total' => 0];
        $app = $subscriptions->filter(fn (PanelPushSubscription $s) => $s->isApp());
        $result['total'] = $app->count();
        if ($app->isEmpty()) {
            return $result;
        }

        $android = $app->filter(fn (PanelPushSubscription $s) => $s->platform === PanelPushSubscription::PLATFORM_ANDROID);
        $ios = $app->filter(fn (PanelPushSubscription $s) => $s->platform === PanelPushSubscription::PLATFORM_IOS);

        $this->sendAndroid($android, $title, $body, $url, $tag, $result, $image);
        $this->sendIos($ios, $title, $body, $url, $tag, $result);

        return $result;
    }

    /**
     * @param  Collection<int, PanelPushSubscription>  $subscriptions
     * @param  array{sent:int,failed:int,invalid:int,expired:int,total:int}  $result
     */
    private function sendAndroid(Collection $subscriptions, string $title, string $body, ?string $url, ?string $tag, array &$result, ?string $image = null): void
    {
        if ($subscriptions->isEmpty()) {
            return;
        }

        $serviceAccount = PanelPushSettings::globalData()['firebase_service_account'] ?? null;
        if (! is_string($serviceAccount) || trim($serviceAccount) === '') {
            Log::warning('NativeAppPushChannel: Android sem conta de serviço do Firebase');
            $result['failed'] += $subscriptions->count();

            return;
        }

        try {
            $messaging = (new Factory)->withServiceAccount($serviceAccount)->createMessaging();
        } catch (\Throwable $e) {
            Log::error('NativeAppPushChannel: falha ao iniciar o Firebase', ['message' => $e->getMessage()]);
            $result['failed'] += $subscriptions->count();

            return;
        }

        foreach ($subscriptions as $sub) {
            $token = trim((string) $sub->fcm_token);
            if ($token === '') {
                $result['invalid']++;

                continue;
            }

            $android = ['priority' => 'high', 'notification' => ['channel_id' => NativeAppPushSettings::ANDROID_CHANNEL, 'sound' => 'default']];
            if ($tag !== null && $tag !== '') {
                $android['notification']['tag'] = mb_substr($tag, 0, 64);
            }

            try {
                $messaging->send(CloudMessage::fromArray([
                    'token' => $token,
                    // A imagem grande aparece no Android. No iPhone ela exigiria uma extensão no app (fica para depois).
                    'notification' => array_filter(['title' => $title, 'body' => $body, 'image' => $image], fn ($v) => $v !== null && $v !== ''),
                    'data' => array_filter(['url' => $url ?? ''], fn ($v) => $v !== ''),
                    'android' => $android,
                ]));
                $result['sent']++;
                $sub->update(['last_used_at' => now()]);
            } catch (\Throwable $e) {
                if ($this->isGoneFcmToken($e)) {
                    $result['expired']++;
                    $sub->delete();
                    Log::info('NativeAppPushChannel: aparelho Android removido (token inválido)', ['subscription_id' => $sub->id]);
                } else {
                    $result['failed']++;
                    Log::warning('NativeAppPushChannel: falha no envio Android', ['subscription_id' => $sub->id, 'message' => $e->getMessage()]);
                }
            }
        }
    }

    /**
     * @param  Collection<int, PanelPushSubscription>  $subscriptions
     * @param  array{sent:int,failed:int,invalid:int,expired:int,total:int}  $result
     */
    private function sendIos(Collection $subscriptions, string $title, string $body, ?string $url, ?string $tag, array &$result): void
    {
        if ($subscriptions->isEmpty()) {
            return;
        }

        if (! NativeAppPushSettings::isIosConfigured()) {
            Log::warning('NativeAppPushChannel: iPhone sem a chave de push da Apple (APNs)');
            $result['failed'] += $subscriptions->count();

            return;
        }
        $key = NativeAppPushSettings::apns();

        foreach ($subscriptions as $sub) {
            try {
                $sent = $this->apns->send($key, trim((string) $sub->fcm_token), $title, $body, $url, $tag);
            } catch (\Throwable $e) {
                $result['failed']++;
                Log::warning('NativeAppPushChannel: falha no envio iPhone', ['subscription_id' => $sub->id, 'message' => $e->getMessage()]);

                continue;
            }

            if ($sent['ok']) {
                $result['sent']++;
                $sub->update(['last_used_at' => now()]);
            } elseif ($sent['invalid_token']) {
                $result['expired']++;
                $sub->delete();
                Log::info('NativeAppPushChannel: aparelho iPhone removido (token inválido)', ['subscription_id' => $sub->id, 'reason' => $sent['reason']]);
            } else {
                $result['failed']++;
                Log::warning('NativeAppPushChannel: Apple recusou o envio', ['subscription_id' => $sub->id, 'status' => $sent['status'], 'reason' => $sent['reason']]);
            }
        }
    }

    private function isGoneFcmToken(\Throwable $e): bool
    {
        if ($e instanceof \Kreait\Firebase\Exception\Messaging\NotFound) {
            return true;
        }
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'unregistered')
            || str_contains($msg, 'requested entity was not found')
            || str_contains($msg, 'registration token is not a valid')
            || str_contains($msg, 'sender_id_mismatch');
    }
}
