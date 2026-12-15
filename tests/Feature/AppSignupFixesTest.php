<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use App\Services\PlatformEmailNotifications;
use Tests\TestCase;

/**
 * Cadastro pelo app das lojas: CEP pelo servidor, link do e-mail que volta para o app
 * e "Encerrar minha conta" liberado antes do e-mail e dos documentos.
 */
class AppSignupFixesTest extends TestCase
{
    private const APP_UA = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 BrasaPay-App/ios/1.0.0';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureInstalled::class]);
    }

    private function pendingSeller(string $email): User
    {
        $seller = User::query()->create([
            'name' => 'Seller Novo',
            'email' => $email,
            'password' => Hash::make('password'),
            'role' => User::ROLE_INFOPRODUTOR,
            'kyc_status' => User::KYC_NOT_SUBMITTED,
            'account_status' => 'pending',
            'email_verified_at' => null,
        ]);
        $seller->update(['tenant_id' => $seller->id]);

        return $seller;
    }

    private function verifyUrl(User $seller): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $seller->id,
            'hash' => sha1($seller->getEmailForVerification()),
        ]);
    }

    public function test_cep_lookup_goes_through_the_server(): void
    {
        Http::fake([
            'viacep.com.br/*' => Http::response(['logradouro' => 'Avenida Paulista', 'bairro' => 'Bela Vista', 'localidade' => 'São Paulo', 'uf' => 'SP']),
        ]);

        $this->postJson('/cadastro/consultar-cep', ['cep' => '01310-100'])
            ->assertOk()
            ->assertJson(['ok' => true, 'address' => ['street' => 'Avenida Paulista', 'city' => 'São Paulo', 'uf' => 'SP']]);
    }

    public function test_cep_lookup_falls_back_to_brasilapi(): void
    {
        Http::fake([
            'viacep.com.br/*' => Http::response('', 500),
            'brasilapi.com.br/*' => Http::response(['street' => 'Rua Um', 'neighborhood' => 'Centro', 'city' => 'Rio Verde', 'state' => 'GO']),
        ]);

        $this->postJson('/cadastro/consultar-cep', ['cep' => '75901000'])
            ->assertOk()
            ->assertJson(['ok' => true, 'address' => ['city' => 'Rio Verde', 'uf' => 'GO']]);
    }

    public function test_verify_link_lives_under_dashboard_so_the_app_opens_it(): void
    {
        $seller = $this->pendingSeller('path-verify@example.com');

        $this->assertStringContainsString('/dashboard/confirmar-email/', $this->verifyUrl($seller));
    }

    public function test_verify_link_outside_app_shows_email_confirmed_page(): void
    {
        Setting::set('registration_email_verification_enabled', '1', null);
        $seller = $this->pendingSeller('browser-verify@example.com');

        $this->get($this->verifyUrl($seller))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/EmailConfirmed')->has('play_store_url'));

        $this->assertNotNull($seller->fresh()->email_verified_at);
    }

    public function test_welcome_email_goes_out_when_the_email_is_confirmed(): void
    {
        Setting::set('registration_email_verification_enabled', '1', null);
        $seller = $this->pendingSeller('welcome-after@example.com');

        $mail = $this->mock(PlatformEmailNotifications::class);
        $mail->shouldReceive('welcomeInfoprodutor')->once();

        $this->get($this->verifyUrl($seller))->assertOk();
        // Clicar de novo no link não repete as boas-vindas.
        $this->get($this->verifyUrl($seller->fresh()))->assertOk();
    }

    public function test_verify_link_inside_app_with_session_goes_to_documents(): void
    {
        Setting::set('registration_email_verification_enabled', '1', null);
        $seller = $this->pendingSeller('app-verify@example.com');

        $this->actingAs($seller)
            ->withHeader('User-Agent', self::APP_UA)
            ->get($this->verifyUrl($seller))
            ->assertRedirect('/financeiro?tab=seus-dados');
    }

    public function test_old_verify_links_still_work(): void
    {
        Setting::set('registration_email_verification_enabled', '1', null);
        $seller = $this->pendingSeller('legacy-link@example.com');

        $url = URL::temporarySignedRoute('verification.verify.legacy', now()->addHour(), [
            'id' => $seller->id,
            'hash' => sha1($seller->getEmailForVerification()),
        ]);

        $this->get($url)->assertOk();
        $this->assertNotNull($seller->fresh()->email_verified_at);
    }

    public function test_seller_without_documents_can_request_account_deletion(): void
    {
        $seller = $this->pendingSeller('delete-early@example.com');
        $seller->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($seller)
            ->post('/meu-perfil/encerrar-conta', ['current_password' => 'password'])
            ->assertRedirect(route('profile.index'));

        $this->assertDatabaseHas('account_deletion_requests', ['user_id' => $seller->id, 'status' => 'pending']);
    }
}
