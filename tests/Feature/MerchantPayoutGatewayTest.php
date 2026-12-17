<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureStackerLicense;
use App\Models\GatewayCredential;
use App\Models\Setting;
use App\Models\User;
use App\Services\Payout\PlatformPayoutGateway;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

class MerchantPayoutGatewayTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureInstalled::class, EnsureStackerLicense::class, ValidateCsrfToken::class]);
        GatewayCredential::query()->delete();
        $this->connect('cajupay');
        $this->connect('assetpay', [
            'secret_key' => 'sk', 'public_key' => 'pk',
            'cashout_secret_key' => 'sk-out', 'cashout_public_key' => 'pk-out',
        ]);
        Setting::set('platform_payout_gateway', null, null);
        Setting::set('gateway_order', json_encode(['pix' => ['cajupay', 'assetpay'], 'card' => ['stripe']]), null);
    }

    public function test_seller_choice_overrides_platform_payout_only_for_that_seller(): void
    {
        $this->assertSame('cajupay', PlatformPayoutGateway::activeSlug());

        PlatformPayoutGateway::setTenantPreference(1310, 'assetpay');
        $this->assertSame('assetpay', PlatformPayoutGateway::tenantPreference(1310));
        $this->assertSame('assetpay', PlatformPayoutGateway::activeSlugForTenant(1310));
        $this->assertSame('cajupay', PlatformPayoutGateway::activeSlugForTenant(999));
        $this->assertSame('cajupay', PlatformPayoutGateway::activeSlug());

        PlatformPayoutGateway::setTenantPreference(1310, null);
        $this->assertNull(PlatformPayoutGateway::tenantPreference(1310));
        $this->assertSame('cajupay', PlatformPayoutGateway::activeSlugForTenant(1310));
    }

    public function test_disconnected_choice_falls_back_to_platform(): void
    {
        PlatformPayoutGateway::setTenantPreference(1310, 'assetpay');
        GatewayCredential::query()->where('gateway_slug', 'assetpay')->update(['is_connected' => false]);
        $this->assertSame('cajupay', PlatformPayoutGateway::activeSlugForTenant(1310));
    }

    public function test_unknown_slug_is_ignored(): void
    {
        Setting::set(PlatformPayoutGateway::TENANT_SETTING, 'stripe', 1310);
        $this->assertNull(PlatformPayoutGateway::tenantPreference(1310));
        $this->assertSame('cajupay', PlatformPayoutGateway::activeSlugForTenant(1310));
    }

    public function test_admin_sets_and_clears_seller_payout_gateway(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_PLATFORM_ADMIN, 'tenant_id' => null]);
        $merchant = User::factory()->create(['role' => User::ROLE_INFOPRODUTOR]);
        $merchant->forceFill(['tenant_id' => $merchant->id, 'kyc_status' => User::KYC_APPROVED, 'account_status' => 'approved'])->save();
        $tid = (int) $merchant->id;

        $base = ['name' => $merchant->name, 'email' => $merchant->email, 'account_status' => 'approved'];

        $this->actingAs($admin)->put(route('plataforma.usuarios.update', $merchant), $base + ['payout_gateway' => 'assetpay'])
            ->assertRedirect(route('plataforma.usuarios.show', $merchant));
        $this->assertSame('assetpay', PlatformPayoutGateway::activeSlugForTenant($tid));

        $this->actingAs($admin)->put(route('plataforma.usuarios.update', $merchant), $base + ['payout_gateway' => 'woovi'])
            ->assertSessionHasErrors('payout_gateway');
        $this->assertSame('assetpay', PlatformPayoutGateway::tenantPreference($tid));

        $this->actingAs($admin)->put(route('plataforma.usuarios.update', $merchant), $base + ['payout_gateway' => 'inherit'])
            ->assertRedirect(route('plataforma.usuarios.show', $merchant));
        $this->assertNull(PlatformPayoutGateway::tenantPreference($tid));
        $this->assertSame('cajupay', PlatformPayoutGateway::activeSlugForTenant($tid));
    }

    /**
     * @param  array<string, string>  $credentials
     */
    private function connect(string $slug, array $credentials = []): void
    {
        $cred = GatewayCredential::query()->firstOrNew(['tenant_id' => null, 'gateway_slug' => $slug]);
        $cred->is_connected = true;
        $cred->is_enabled = true;
        $cred->setEncryptedCredentials($credentials);
        $cred->save();
    }
}
