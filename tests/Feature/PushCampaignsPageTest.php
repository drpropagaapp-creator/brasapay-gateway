<?php

namespace Tests\Feature;

use App\Jobs\ProcessPanelPushCampaignJob;
use App\Models\PanelPushCampaign;
use App\Models\PanelPushSubscription;
use App\Models\User;
use App\Services\PanelPushCampaignService;
use App\Services\Push\PanelPushDispatcher;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\Concerns\UsesTestVapidKeys;
use Tests\TestCase;

class PushCampaignsPageTest extends TestCase
{
    use UsesTestVapidKeys;

    private const IMAGE = 'https://cdn.example.com/push/banner.png';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPushFeatureTests();
        if (! Schema::hasTable('panel_push_campaigns')) {
            $this->markTestSkipped('Migração de campanhas push não aplicada.');
        }
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_PLATFORM_ADMIN,
            'tenant_id' => null,
        ]);
    }

    private function seller(string $name = 'Seller'): User
    {
        $attrs = [
            'name' => $name,
            'role' => User::ROLE_INFOPRODUTOR,
            'account_status' => 'approved',
            'password' => Hash::make('password'),
        ];
        if (Schema::hasColumn('users', 'kyc_status')) {
            $attrs['kyc_status'] = User::KYC_APPROVED;
        }
        $seller = User::factory()->create($attrs);
        $seller->forceFill(['tenant_id' => $seller->id])->save();

        return $seller->fresh();
    }

    private function appDevice(User $user, string $platform, string $token): PanelPushSubscription
    {
        return PanelPushSubscription::query()->create([
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'provider' => PanelPushSubscription::PROVIDER_APP,
            'platform' => $platform,
            'endpoint' => 'app:'.$platform.':'.hash('sha256', $token),
            'fcm_token' => $token,
        ]);
    }

    private function browser(User $user, string $endpoint): PanelPushSubscription
    {
        return PanelPushSubscription::query()->create([
            'user_id' => $user->id,
            'tenant_id' => $user->tenant_id,
            'provider' => PanelPushSubscription::PROVIDER_VAPID,
            'endpoint' => $endpoint,
            'keys' => ['auth' => 'dGVzdA', 'p256dh' => 'dGVzdA'],
            'vapid_public_key' => config('getfy.pwa.vapid_public'),
        ]);
    }

    public function test_admin_opens_the_campaigns_page(): void
    {
        $this->actingAs($this->platformAdmin())
            ->get(route('plataforma.push-campaigns.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Platform/CampanhasPush/Index')
                ->has('audiences')
                ->has('devices'));
    }

    public function test_seller_cannot_use_the_campaigns_endpoints(): void
    {
        $seller = $this->seller();

        $this->actingAs($seller)
            ->postJson(route('plataforma.push-campaigns.reach'), ['audience' => PanelPushCampaign::AUDIENCE_ALL_MERCHANTS])
            ->assertStatus(403);
    }

    public function test_reach_counts_people_and_devices_by_kind(): void
    {
        $this->configureTestVapidPush();
        $withDevices = $this->seller('Com avisos');
        $this->seller('Sem avisos');

        $this->appDevice($withDevices, PanelPushSubscription::PLATFORM_ANDROID, 'tok-android');
        $this->appDevice($withDevices, PanelPushSubscription::PLATFORM_IOS, 'tok-ios');
        $this->browser($withDevices, 'https://push.example.com/a');
        // Mesmo aparelho repetido conta uma vez só (é assim que o envio faz).
        $this->appDevice($withDevices, PanelPushSubscription::PLATFORM_ANDROID, 'tok-android');

        $this->actingAs($this->platformAdmin())
            ->postJson(route('plataforma.push-campaigns.reach'), ['audience' => PanelPushCampaign::AUDIENCE_ALL_MERCHANTS])
            ->assertOk()
            ->assertJsonPath('reach.people', 1)
            ->assertJsonPath('reach.devices', 3)
            ->assertJsonPath('reach.app_android', 1)
            ->assertJsonPath('reach.app_ios', 1)
            ->assertJsonPath('reach.browser', 1)
            ->assertJsonPath('reach.merchants', 2);
    }

    public function test_test_send_goes_only_to_the_admin_devices_with_the_image(): void
    {
        $this->configureTestVapidPush();
        $admin = $this->platformAdmin();
        $other = $this->seller();
        $this->browser($admin, 'https://push.example.com/admin');
        $this->browser($other, 'https://push.example.com/seller');

        $dispatcher = Mockery::mock(PanelPushDispatcher::class);
        $dispatcher->shouldReceive('send')
            ->once()
            ->withArgs(function ($subs, $title, $body, $url, $tag, $image = null) use ($admin) {
                return $subs->count() === 1
                    && (int) $subs->first()->user_id === $admin->id
                    && $title === 'Novidade'
                    && $url === '/vendas'
                    && $image === self::IMAGE;
            })
            ->andReturn(['sent' => 1, 'failed' => 0, 'invalid' => 0, 'expired' => 0, 'total' => 1]);
        $this->app->instance(PanelPushDispatcher::class, $dispatcher);

        $this->actingAs($admin)
            ->postJson(route('plataforma.push-campaigns.test'), [
                'title' => 'Novidade',
                'body' => 'Texto do aviso',
                'url' => '/vendas',
                'image_url' => self::IMAGE,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSame(0, PanelPushCampaign::query()->count());
    }

    public function test_test_send_explains_when_admin_has_no_device(): void
    {
        $this->configureTestVapidPush();

        $this->actingAs($this->platformAdmin())
            ->postJson(route('plataforma.push-campaigns.test'), ['title' => 'T', 'body' => 'B'])
            ->assertStatus(422)
            ->assertJsonPath('ok', false);
    }

    public function test_campaign_keeps_the_image_and_sends_it(): void
    {
        Bus::fake([ProcessPanelPushCampaignJob::class]);
        $this->configureTestVapidPush();
        $seller = $this->seller();
        $this->browser($seller, 'https://push.example.com/s');

        $this->actingAs($this->platformAdmin())
            ->postJson(route('plataforma.app.push.send'), [
                'title' => 'Com imagem',
                'body' => 'Olha a imagem',
                'image_url' => self::IMAGE,
                'audience' => PanelPushCampaign::AUDIENCE_ALL_MERCHANTS,
                'send_mode' => 'now',
                'confirm_global' => true,
            ])
            ->assertOk()
            ->assertJsonPath('campaign.image_url', self::IMAGE);

        $campaign = PanelPushCampaign::query()->firstOrFail();

        $dispatcher = Mockery::mock(PanelPushDispatcher::class);
        $dispatcher->shouldReceive('send')
            ->once()
            ->withArgs(fn ($subs, $title, $body, $url, $tag, $image = null) => $image === self::IMAGE && $subs->count() === 1)
            ->andReturn(['sent' => 1, 'failed' => 0, 'invalid' => 0, 'expired' => 0, 'total' => 1]);
        $this->app->instance(PanelPushDispatcher::class, $dispatcher);

        app(PanelPushCampaignService::class)->process($campaign->id);

        $fresh = $campaign->fresh();
        $this->assertSame(PanelPushCampaign::STATUS_SENT, $fresh->status);
        $this->assertSame(1, (int) $fresh->sent_count);
    }

    public function test_campaign_rejects_image_without_https(): void
    {
        Bus::fake([ProcessPanelPushCampaignJob::class]);
        $this->configureTestVapidPush();

        $this->actingAs($this->platformAdmin())
            ->postJson(route('plataforma.app.push.send'), [
                'title' => 'Sem https',
                'body' => 'Imagem insegura',
                'image_url' => 'http://example.com/a.png',
                'audience' => PanelPushCampaign::AUDIENCE_ALL_MERCHANTS,
                'send_mode' => 'now',
                'confirm_global' => true,
            ])
            ->assertStatus(422);

        $this->assertSame(0, PanelPushCampaign::query()->count());
    }

    public function test_merchant_search_returns_only_sellers(): void
    {
        $seller = $this->seller('Maria Produtora');
        User::factory()->create(['name' => 'Maria Admin', 'role' => User::ROLE_PLATFORM_ADMIN, 'tenant_id' => null]);

        $this->actingAs($this->platformAdmin())
            ->getJson(route('plataforma.push-campaigns.merchants', ['q' => 'Maria']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $seller->id);
    }
}
