<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\CheckoutTurnstileSettings;
use App\Support\RegistrationTurnstileSettings;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * P1.4 — R2-18 (rate), R3-17/R2-35 (alias), respostas uniformes.
 * Turnstile do cadastro vale só no POST final (etapa da senha), não nos oráculos.
 */
class P1_4RegistrationOracleAliasTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('registration-validate:burst:127.0.0.1');
        RateLimiter::clear('registration-validate:hour:127.0.0.1');
        User::query()->create([
            'name' => 'Admin',
            'email' => 'admin-p14@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_PLATFORM_ADMIN,
            'tenant_id' => null,
        ]);
    }

    public function test_email_oracle_uses_uniform_unavailable_message(): void
    {
        User::query()->create([
            'name' => 'Taken',
            'email' => 'taken@example.com',
            'password' => Hash::make('password'),
            'role' => User::ROLE_INFOPRODUTOR,
            'tenant_id' => 10,
        ]);

        $this->postJson('/cadastro/validar-email', ['email' => 'taken@example.com'])
            ->assertOk()
            ->assertJson([
                'available' => false,
                'message' => 'Este e-mail não está disponível.',
            ]);

        $this->postJson('/cadastro/validar-email', ['email' => 'taken+alias@example.com'])
            ->assertOk()
            ->assertJson([
                'available' => false,
                'message' => 'Este e-mail não está disponível.',
            ]);

        $this->postJson('/cadastro/validar-email', ['email' => 'fresh-p14@example.com'])
            ->assertOk()
            ->assertJson([
                'available' => true,
                'message' => null,
            ]);
    }

    public function test_cnpj_lookup_skips_turnstile_and_store_still_requires_it(): void
    {
        Setting::set('registration_turnstile_enabled', '1', null);
        Setting::set('checkout_turnstile_site_key', 'site-p14', null);
        Setting::set('checkout_turnstile_secret_key', encrypt('secret-p14'), null);

        Http::fake([
            'brasilapi.com.br/api/cnpj/v1/*' => Http::response([
                'cnpj' => '11222333000181',
                'razao_social' => 'EMPRESA SIGILOSA LTDA',
                'descricao_situacao_cadastral' => 'ATIVA',
            ], 200),
            'challenges.cloudflare.com/*' => Http::response(['success' => true], 200),
        ]);

        $this->assertTrue(CheckoutTurnstileSettings::keysConfigured());
        $this->assertTrue(RegistrationTurnstileSettings::isRequired());

        $this->postJson('/cadastro/consultar-cnpj', ['document' => '11222333000181'])
            ->assertOk()
            ->assertJsonPath('razao_social', 'EMPRESA SIGILOSA LTDA');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'challenges.cloudflare.com'));

        $this->from('/cadastro')->post('/cadastro', [
            'person_type' => 'pf',
            'name' => 'Vendedor Teste',
            'email' => 'vendedor-p14@example.com',
            'phone' => '11999887766',
            'birth_date' => '1990-05-15',
            'document' => '52998224725',
            'address_zip' => '01310100',
            'address_street' => 'Av Paulista',
            'address_number' => '1000',
            'address_neighborhood' => 'Bela Vista',
            'address_city' => 'São Paulo',
            'address_state' => 'SP',
            'monthly_revenue_range' => 'up_to_10k',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
            'accept_terms_privacy' => '1',
        ])->assertRedirect('/cadastro')
            ->assertSessionHasErrors('turnstile_token');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'challenges.cloudflare.com'));
    }

    public function test_registration_validate_rate_limit_is_ip_based(): void
    {
        for ($i = 0; $i < 8; $i++) {
            $this->postJson('/cadastro/validar-email', [
                'email' => "u{$i}@example.com",
            ])->assertOk();
        }

        $this->postJson('/cadastro/validar-email', [
            'email' => 'overflow@example.com',
        ])->assertStatus(429);
    }
}
