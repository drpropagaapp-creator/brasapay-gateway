<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureStackerLicense;
use App\Models\User;
use App\Support\CustomerImpersonation;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SellerImpersonationTest extends TestCase
{
    private User $admin;

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            EnsureInstalled::class,
            EnsureStackerLicense::class,
            ValidateCsrfToken::class,
        ]);

        $this->admin = User::factory()->create([
            'role' => User::ROLE_PLATFORM_ADMIN,
            'tenant_id' => null,
        ]);

        $seller = User::factory()->create([
            'role' => User::ROLE_INFOPRODUTOR,
            'account_status' => 'approved',
            'kyc_status' => User::KYC_APPROVED,
        ]);
        $seller->forceFill(['tenant_id' => $seller->id])->save();
        $this->seller = $seller->fresh();
    }

    public function test_admin_opens_seller_panel_without_password_read_only_and_returns(): void
    {
        $this->actingAs($this->admin)
            ->post("/plataforma/usuarios/{$this->seller->id}/acessar-painel")
            ->assertRedirect('/dashboard')
            ->assertSessionHas(CustomerImpersonation::MODE, CustomerImpersonation::MODE_SELLER);

        // Painel do vendedor abre como se fosse ele, com a faixa de aviso.
        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.id', $this->seller->id)
                ->where('customer_impersonation.mode', 'seller'));

        // Nada pode ser alterado na conta dele.
        $this->post('/kyc/didit')->assertForbidden();

        // A aba da plataforma continua com o login do admin.
        $this->get('/plataforma/usuarios/'.$this->seller->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('auth.user.id', $this->admin->id));

        // Sair volta para a ficha do vendedor no admin.
        $this->post('/acessar-como-cliente/sair')
            ->assertRedirect(url('/plataforma/usuarios/'.$this->seller->id))
            ->assertSessionMissing(CustomerImpersonation::MODE);

        if (Schema::hasTable('platform_audit_logs')) {
            $this->assertTrue(DB::table('platform_audit_logs')->where('action', 'platform.seller.impersonation_started')->exists());
            $this->assertTrue(DB::table('platform_audit_logs')->where('action', 'platform.seller.impersonation_ended')->exists());
        }
    }

    public function test_seller_cannot_use_the_access_button(): void
    {
        $other = User::factory()->create(['role' => User::ROLE_INFOPRODUTOR, 'account_status' => 'approved', 'kyc_status' => User::KYC_APPROVED]);
        $other->forceFill(['tenant_id' => $other->id])->save();

        $response = $this->actingAs($this->seller)->post("/plataforma/usuarios/{$other->id}/acessar-painel");

        $this->assertNotSame(url('/dashboard'), $response->headers->get('Location'));
        $this->assertNull(session(CustomerImpersonation::MODE));
    }

    public function test_cannot_open_panel_of_a_platform_admin(): void
    {
        $otherAdmin = User::factory()->create(['role' => User::ROLE_PLATFORM_ADMIN, 'tenant_id' => null]);

        $response = $this->actingAs($this->admin)->post("/plataforma/usuarios/{$otherAdmin->id}/acessar-painel");

        $this->assertContains($response->getStatusCode(), [403, 404]);
        $this->assertNull(session(CustomerImpersonation::MODE));
    }
}
