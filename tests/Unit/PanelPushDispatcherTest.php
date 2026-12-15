<?php

namespace Tests\Unit;

use App\Models\PanelPushSubscription;
use App\Services\Push\FcmPushChannel;
use App\Services\Push\NativeAppPushChannel;
use App\Services\Push\PanelPushDispatcher;
use App\Services\Push\VapidPushChannel;
use App\Support\PanelPushSettings;
use Illuminate\Support\Collection;
use Mockery;
use Tests\TestCase;

class PanelPushDispatcherTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_dispatcher_uses_vapid_channel_for_vapid_subscriptions(): void
    {
        config(['getfy.pwa.push_provider' => PanelPushSettings::PROVIDER_VAPID]);

        $vapid = Mockery::mock(VapidPushChannel::class);
        $fcm = Mockery::mock(FcmPushChannel::class);
        $app = Mockery::mock(NativeAppPushChannel::class);
        $vapid->shouldReceive('send')->once()->andReturn([
            'sent' => 1, 'failed' => 0, 'invalid' => 0, 'expired' => 0, 'total' => 1,
        ]);
        $fcm->shouldNotReceive('send');
        $app->shouldNotReceive('send');

        $sub = new PanelPushSubscription([
            'provider' => PanelPushSubscription::PROVIDER_VAPID,
            'endpoint' => 'https://example.com/push',
        ]);

        $dispatcher = new PanelPushDispatcher($vapid, $fcm, $app);
        $result = $dispatcher->send(Collection::make([$sub]), 'T', 'B', null);

        $this->assertSame(1, $result['sent']);
    }

    public function test_dispatcher_filters_fcm_when_provider_is_vapid(): void
    {
        config(['getfy.pwa.push_provider' => PanelPushSettings::PROVIDER_VAPID]);

        $vapid = Mockery::mock(VapidPushChannel::class);
        $fcm = Mockery::mock(FcmPushChannel::class);
        $app = Mockery::mock(NativeAppPushChannel::class);
        $vapid->shouldNotReceive('send');
        $fcm->shouldNotReceive('send');
        $app->shouldNotReceive('send');

        $sub = new PanelPushSubscription([
            'provider' => PanelPushSubscription::PROVIDER_FCM,
            'fcm_token' => 'token123',
        ]);

        $dispatcher = new PanelPushDispatcher($vapid, $fcm, $app);
        $result = $dispatcher->send(Collection::make([$sub]), 'T', 'B', null);

        $this->assertSame(0, $result['total']);
    }

    public function test_app_devices_never_go_to_the_web_channels(): void
    {
        config(['getfy.pwa.push_provider' => PanelPushSettings::PROVIDER_FCM]);

        $vapid = Mockery::mock(VapidPushChannel::class);
        $fcm = Mockery::mock(FcmPushChannel::class);
        $app = Mockery::mock(NativeAppPushChannel::class);
        $vapid->shouldNotReceive('send');
        $fcm->shouldNotReceive('send');
        $app->shouldNotReceive('send'); // sem Firebase nem chave da Apple configurados, nada sai

        $sub = new PanelPushSubscription([
            'provider' => PanelPushSubscription::PROVIDER_APP,
            'platform' => PanelPushSubscription::PLATFORM_ANDROID,
            'fcm_token' => 'token-do-aparelho',
        ]);

        $dispatcher = new PanelPushDispatcher($vapid, $fcm, $app);
        $result = $dispatcher->send(Collection::make([$sub]), 'T', 'B', null);

        $this->assertSame(0, $result['total']);
    }

    public function test_app_device_is_valid_whatever_the_web_provider(): void
    {
        config(['getfy.pwa.push_provider' => PanelPushSettings::PROVIDER_VAPID]);

        $android = new PanelPushSubscription([
            'provider' => PanelPushSubscription::PROVIDER_APP,
            'platform' => PanelPushSubscription::PLATFORM_ANDROID,
            'fcm_token' => 'token-do-aparelho',
        ]);
        $semPlataforma = new PanelPushSubscription([
            'provider' => PanelPushSubscription::PROVIDER_APP,
            'fcm_token' => 'token-do-aparelho',
        ]);

        $this->assertTrue($android->isValidForPush());
        $this->assertFalse($semPlataforma->isValidForPush());
        $this->assertSame('app:token-do-aparelho', $android->deliveryKey());
    }
}
