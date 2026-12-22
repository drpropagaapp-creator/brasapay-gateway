<?php

namespace Tests\Feature;

use App\Models\ApiApplication;
use App\Models\ApiKey;
use App\Models\User;
use App\Support\ApiScopes;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlatformUserShowApiKeysTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function platformAdmin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_PLATFORM_ADMIN,
            'tenant_id' => null,
        ]);
    }

    private function seller(): User
    {
        $seller = User::factory()->create([
            'role' => User::ROLE_INFOPRODUTOR,
            'account_status' => 'approved',
            'password' => Hash::make('password'),
        ]);
        $seller->forceFill(['tenant_id' => $seller->id])->save();

        return $seller->fresh();
    }

    /**
     * @return array{0: ApiApplication, 1: string}
     */
    private function application(User $seller, array $overrides = []): array
    {
        $secret = ApiApplication::generateSecretKey();
        $app = ApiApplication::create(array_merge([
            'tenant_id' => $seller->tenant_id,
            'name' => 'Integração API PIX',
            'slug' => ApiApplication::SLUG_GLOBAL_PIX_API,
            'api_key_hash' => ApiApplication::hashApiKey('legacy-key'),
            'public_key' => ApiApplication::generatePublicKey(),
            'secret_key_hash' => ApiApplication::hashSecretKey($secret),
            'secret_encrypted' => ApiApplication::encryptSecretForStorage($secret),
            'payment_gateways' => ApiApplication::defaultPaymentGateways(),
            'allowed_ips' => [],
            'is_active' => true,
            'is_legacy' => true,
            'scopes' => ApiScopes::legacyDefaults(),
        ], $overrides));

        return [$app, $secret];
    }

    public function test_admin_can_list_in_use_api_keys_without_secret(): void
    {
        if (! Schema::hasTable('api_applications') || ! Schema::hasTable('api_keys')) {
            $this->markTestSkipped('api tables');
        }

        $admin = $this->platformAdmin();
        $seller = $this->seller();
        $other = $this->seller();

        [$app, $legacySecret] = $this->application($seller);
        $scopedSecret = ApiKey::generateSecretKey();
        $scopedPublic = ApiKey::generatePublicKey();
        $scoped = ApiKey::create([
            'tenant_id' => $seller->id,
            'api_application_id' => $app->id,
            'name' => 'Checkout produção',
            'public_key' => $scopedPublic,
            'secret_key_hash' => ApiKey::hashSecretKey($scopedSecret),
            'secret_encrypted' => ApiKey::encryptSecretForStorage($scopedSecret),
            'scopes' => [ApiScopes::PAYMENTS_READ, ApiScopes::PAYMENTS_WRITE],
            'is_active' => true,
        ]);

        $revokedSecret = ApiKey::generateSecretKey();
        ApiKey::create([
            'tenant_id' => $seller->id,
            'api_application_id' => $app->id,
            'name' => 'Chave revogada',
            'public_key' => ApiKey::generatePublicKey(),
            'secret_key_hash' => ApiKey::hashSecretKey($revokedSecret),
            'secret_encrypted' => ApiKey::encryptSecretForStorage($revokedSecret),
            'scopes' => [ApiScopes::PAYMENTS_READ],
            'is_active' => false,
        ]);

        [$otherApp, $otherSecret] = $this->application($other, [
            'slug' => ApiApplication::SLUG_GLOBAL_PIX_API,
            'name' => 'Outro seller',
        ]);

        $response = $this->actingAs($admin)
            ->get(route('plataforma.usuarios.show', ['user' => $seller, 'tab' => 'api']));

        $response->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Platform/Users/Show')
                ->where('tab', 'api')
                ->where('api_keys_total', 2)
                ->has('api_keys', 2)
                ->where('api_keys.0.name', 'Integração API PIX')
                ->where('api_keys.0.type', 'legacy')
                ->where('api_keys.1.id', $scoped->id)
                ->where('api_keys.1.name', 'Checkout produção')
                ->where('api_keys.1.public_key_masked', substr($scopedPublic, 0, 10).'...'.substr($scopedPublic, -6))
                ->missing('api_keys.0.secret_key')
                ->missing('api_keys.0.secret_encrypted')
                ->missing('api_keys.0.secret_key_hash')
                ->missing('api_keys.0.public_key')
                ->missing('api_keys.1.secret_key')
                ->missing('api_keys.1.secret_encrypted')
                ->missing('api_keys.1.secret_key_hash')
                ->missing('api_keys.1.public_key')
            );

        $payload = (string) $response->getContent();
        $this->assertStringNotContainsString($legacySecret, $payload);
        $this->assertStringNotContainsString($scopedSecret, $payload);
        $this->assertStringNotContainsString($otherSecret, $payload);
        $this->assertStringNotContainsString((string) $otherApp->public_key, $payload);
        $this->assertStringNotContainsString('Chave revogada', $payload);
        $this->assertStringNotContainsString('secret_encrypted', $payload);
        $this->assertStringNotContainsString('secret_key_hash', $payload);
    }

    public function test_overview_exposes_api_key_count_without_listing_keys(): void
    {
        if (! Schema::hasTable('api_applications')) {
            $this->markTestSkipped('api_applications');
        }

        $admin = $this->platformAdmin();
        $seller = $this->seller();
        $this->application($seller);

        $this->actingAs($admin)
            ->get(route('plataforma.usuarios.show', $seller))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('tab', 'overview')
                ->where('api_keys_total', 1)
                ->where('api_keys', null)
            );
    }

    public function test_seller_cannot_open_admin_api_tab(): void
    {
        $seller = $this->seller();
        $other = $this->seller();

        $this->actingAs($seller)
            ->get(route('plataforma.usuarios.show', ['user' => $other, 'tab' => 'api']))
            ->assertForbidden();
    }

    public function test_admin_does_not_create_api_keys_when_opening_tab(): void
    {
        if (! Schema::hasTable('api_applications')) {
            $this->markTestSkipped('api_applications');
        }

        $admin = $this->platformAdmin();
        $seller = $this->seller();

        $this->actingAs($admin)
            ->get(route('plataforma.usuarios.show', ['user' => $seller, 'tab' => 'api']))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('tab', 'api')
                ->where('api_keys_total', 0)
                ->has('api_keys', 0)
            );

        $this->assertSame(0, ApiApplication::query()->where('tenant_id', $seller->id)->count());
    }
}
