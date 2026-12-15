<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureStackerLicense;
use App\Models\User;
use App\Support\DiditKycSettings;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DiditKycReconcileTest extends TestCase
{
    private User $admin;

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
        $this->actingAs($this->admin)
            ->put('/plataforma/configuracoes', [
                'kyc_didit_enabled' => '1',
                'kyc_didit_workflow_id' => '11111111-1111-1111-1111-111111111111',
                'kyc_didit_api_key' => 'test-api-key',
                'kyc_didit_webhook_secret' => 'whsec-test',
            ])
            ->assertRedirect();
    }

    public function test_didit_approved_but_webhook_missed_is_released_without_admin_action(): void
    {
        $seller = $this->sellerWithSession();
        $this->fakeDidit('Approved');

        // O admin só abriu a tela: o BrasaPay busca na Didit e libera sozinho.
        $this->actingAs($this->admin)
            ->getJson("/plataforma/verificacoes-kyc/usuario/{$seller->id}/didit")
            ->assertOk()
            ->assertJsonPath('code', 'ok_approved')
            ->assertJsonPath('auto_synced', true)
            ->assertJsonPath('can_sync', false)
            ->assertJsonPath('didit.status_label', 'Aprovado')
            ->assertJsonPath('didit.full_name', 'Maria Teste');

        $this->assertSame(User::KYC_APPROVED, $seller->fresh()->kyc_status);
        $this->assertSame('approved', $seller->fresh()->account_status);
    }

    public function test_admin_brings_didit_result_into_brasapay(): void
    {
        $seller = $this->sellerWithSession();
        $this->fakeDidit('Approved');

        $this->actingAs($this->admin)
            ->post("/plataforma/verificacoes-kyc/usuario/{$seller->id}/didit/sincronizar")
            ->assertRedirect("/plataforma/verificacoes-kyc/usuario/{$seller->id}")
            ->assertSessionHas('success');

        $this->assertSame(User::KYC_APPROVED, $seller->fresh()->kyc_status);
    }

    public function test_not_started_is_not_a_mismatch(): void
    {
        $seller = $this->sellerWithSession();
        $this->fakeDidit('Not Started');

        $this->actingAs($this->admin)
            ->getJson("/plataforma/verificacoes-kyc/usuario/{$seller->id}/didit")
            ->assertOk()
            ->assertJsonPath('code', 'not_started')
            ->assertJsonPath('can_sync', false);
    }

    public function test_scheduled_check_fixes_missed_webhook(): void
    {
        $seller = $this->sellerWithSession();
        $this->fakeDidit('Approved');

        $this->artisan('kyc:reconcile-didit')->assertSuccessful();

        $this->assertSame(User::KYC_APPROVED, $seller->fresh()->kyc_status);
    }

    public function test_admin_releases_manually_with_reason_and_didit_cannot_undo(): void
    {
        $seller = $this->sellerWithSession();

        $this->actingAs($this->admin)
            ->post("/plataforma/verificacoes-kyc/usuario/{$seller->id}/liberar-manual", ['reason' => ''])
            ->assertSessionHasErrors('reason');
        $this->assertSame(User::KYC_NOT_SUBMITTED, $seller->fresh()->kyc_status);

        $this->actingAs($this->admin)
            ->post("/plataforma/verificacoes-kyc/usuario/{$seller->id}/liberar-manual", ['reason' => 'Conferi por videochamada.'])
            ->assertRedirect("/plataforma/verificacoes-kyc/usuario/{$seller->id}");

        $fresh = $seller->fresh();
        $this->assertSame(User::KYC_APPROVED, $fresh->kyc_status);
        $this->assertSame('approved', $fresh->account_status);
        $this->assertSame(DiditKycSettings::MANUAL, $fresh->kyc_provider);
        $this->assertSame($this->admin->id, (int) $fresh->kyc_reviewed_by);

        // Recusa atrasada da Didit não desfaz a decisão da plataforma
        $this->fakeDidit('Declined');
        $this->artisan('kyc:reconcile-didit', ['--user' => $seller->id])->assertSuccessful();
        $this->assertSame(User::KYC_APPROVED, $seller->fresh()->kyc_status);
    }

    public function test_manual_release_refuses_blocked_account(): void
    {
        $seller = $this->sellerWithSession();
        $seller->forceFill(['kyc_status' => User::KYC_BLOCKED])->save();

        $this->actingAs($this->admin)
            ->post("/plataforma/verificacoes-kyc/usuario/{$seller->id}/liberar-manual", ['reason' => 'Tentativa indevida.'])
            ->assertStatus(422);
    }

    public function test_didit_tab_lists_sellers_and_fixes_missed_results(): void
    {
        $seller = $this->sellerWithSession();
        $this->fakeDidit('Approved');

        $this->actingAs($this->admin)
            ->get('/plataforma/verificacoes-kyc?status=didit')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Platform/Kyc/Index')
                ->where('users.data.0.id', $seller->id)
                ->where('users.data.0.didit_mismatch', false)
                ->where('users.data.0.kyc_status', User::KYC_APPROVED)
                ->where('users.data.0.didit_status_label', 'Aprovado'));
    }

    private function sellerWithSession(): User
    {
        $seller = User::factory()->create([
            'role' => User::ROLE_INFOPRODUTOR,
            'account_status' => 'pending',
            'kyc_status' => User::KYC_NOT_SUBMITTED,
            'person_type' => 'pf',
        ]);
        $seller->forceFill([
            'tenant_id' => $seller->id,
            'kyc_provider' => DiditKycSettings::PROVIDER,
            'kyc_external_session_id' => 'sess-reconcile-1',
        ])->save();

        return $seller->fresh();
    }

    private function fakeDidit(string $status): void
    {
        Http::fake([
            'verification.didit.me/v3/session/*/decision/' => Http::response([
                'session_id' => 'sess-reconcile-1',
                'session_number' => 7,
                'status' => $status,
                'id_verifications' => [[
                    'status' => $status,
                    'full_name' => 'Maria Teste',
                    'document_type' => 'Identity Card',
                    'warnings' => [],
                ]],
            ], 200),
        ]);
    }
}
