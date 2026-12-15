<?php

namespace App\Services\Push;

use App\Models\PanelPushSubscription;
use App\Support\NativeAppPushSettings;
use App\Support\PanelPushSettings;
use Illuminate\Support\Collection;

class PanelPushDispatcher
{
    public function __construct(
        protected VapidPushChannel $vapid,
        protected FcmPushChannel $fcm,
        protected NativeAppPushChannel $app,
    ) {}

    /**
     * Navegador (PWA) pelo provedor ativo (VAPID ou FCM web) e, à parte, os aparelhos do app das lojas.
     *
     * @param  Collection<int, PanelPushSubscription>  $subscriptions
     * @return array{sent:int,failed:int,invalid:int,expired:int,total:int}
     */
    public function send(Collection $subscriptions, string $title, string $body, ?string $url = null, ?string $tag = null, ?string $image = null): array
    {
        $result = ['sent' => 0, 'failed' => 0, 'invalid' => 0, 'expired' => 0, 'total' => 0];

        $appSubs = $subscriptions->filter(fn (PanelPushSubscription $s) => $s->isApp());
        if ($appSubs->isNotEmpty() && NativeAppPushSettings::isConfigured()) {
            $result = $this->sum($result, $this->app->send($appSubs, $title, $body, $url, $tag, $image));
        }

        $provider = PanelPushSettings::activeProvider();
        $web = $subscriptions->filter(function (PanelPushSubscription $s) use ($provider) {
            if ($s->isApp()) {
                return false;
            }
            if ($provider === PanelPushSettings::PROVIDER_FCM) {
                return $s->isFcm();
            }

            return ! $s->isFcm();
        });

        if ($web->isEmpty()) {
            return $result;
        }

        $channel = $provider === PanelPushSettings::PROVIDER_FCM ? $this->fcm : $this->vapid;

        return $this->sum($result, $channel->send($web, $title, $body, $url, $tag, $image));
    }

    /**
     * @param  array<string, int>  $a
     * @param  array<string, int>  $b
     * @return array{sent:int,failed:int,invalid:int,expired:int,total:int}
     */
    private function sum(array $a, array $b): array
    {
        foreach (['sent', 'failed', 'invalid', 'expired', 'total'] as $k) {
            $a[$k] = (int) ($a[$k] ?? 0) + (int) ($b[$k] ?? 0);
        }

        return $a;
    }
}
