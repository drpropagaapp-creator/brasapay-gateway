<?php

namespace Tests\Feature;

use App\Http\Controllers\EmailVerificationController;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureStackerLicense;
use App\Models\Setting;
use App\Models\User;
use App\Services\MerchantOperationalGuard;
use App\Support\KycEnforcement;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Cadastro simples: confirma o e-mail, entra e já vende. Documentos (Didit) só travam o saque.
 */
class KycWithdrawalSelfServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            EnsureInstalled::class,
            EnsureStackerLicense::class,
            ValidateCsrfToken::class,
        ]);
        Setting::set(KycEnforcement::KEY, KycEnforcement::WITHDRAWAL, null);
        Setting::set('registration_email_verification_enabled', '1', null);
    }

    public function test_new_seller_confirms_email_and_sells_but_cannot_withdraw_without_documents(): void
    {
        $seller = $this->newSeller();

        // Antes de confirmar o e-mail: segura na tela de confirmação e não vende.
        $this->actingAs($seller)->get('/dashboard')->assertRedirect(route('verification.notice'));
        $this->assertSame('pending', $seller->fresh()->account_status);

        // Confirma o e-mail pelo link: entra direto no painel, conta pronta para vender.
        $this->actingAs($seller)
            ->get(EmailVerificationController::signedVerificationUrl($seller))
            ->assertRedirect('/dashboard');

        $fresh = $seller->fresh();
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertSame('approved', $fresh->account_status);
        $this->assertSame(User::KYC_NOT_SUBMITTED, $fresh->kyc_status);
        $this->assertTrue($fresh->isMerchantOperationallyApproved());
        MerchantOperationalGuard::assertCanAcceptPayments((int) $fresh->tenant_id);

        // O painel não prende mais na tela de documentos.
        $response = $this->actingAs($fresh)->get('/dashboard');
        $this->assertNotSame(url('/financeiro?tab=seus-dados'), $response->headers->get('Location'));

        // Saque continua travado até a verificação de identidade.
        try {
            MerchantOperationalGuard::assertCanRequestWithdrawal($fresh);
            $this->fail('Saque deveria exigir a verificação de identidade.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }
    }

    public function test_existing_pending_seller_with_verified_email_is_released_on_next_visit(): void
    {
        $seller = $this->newSeller();
        $seller->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($seller->fresh())->get('/dashboard');

        $this->assertSame('approved', $seller->fresh()->account_status);
    }

    public function test_blocked_or_rejected_accounts_are_not_released(): void
    {
        $blocked = $this->newSeller();
        $blocked->forceFill(['email_verified_at' => now(), 'kyc_status' => User::KYC_BLOCKED])->save();
        $this->assertFalse(KycEnforcement::grantSelfServiceBasicApproval($blocked->fresh()));

        $rejected = $this->newSeller();
        $rejected->forceFill(['email_verified_at' => now(), 'account_status' => 'rejected'])->save();
        $this->assertFalse(KycEnforcement::grantSelfServiceBasicApproval($rejected->fresh()));
        $this->assertSame('rejected', $rejected->fresh()->account_status);
    }

    public function test_onboarding_mode_keeps_requiring_documents_before_selling(): void
    {
        Setting::set(KycEnforcement::KEY, KycEnforcement::ONBOARDING, null);
        $seller = $this->newSeller();

        $this->actingAs($seller)
            ->get(EmailVerificationController::signedVerificationUrl($seller))
            ->assertRedirect('/financeiro?tab=seus-dados');

        $this->assertSame('pending', $seller->fresh()->account_status);
        $this->assertFalse($seller->fresh()->isMerchantOperationallyApproved());
    }

    private function newSeller(): User
    {
        $seller = User::factory()->create([
            'role' => User::ROLE_INFOPRODUTOR,
            'account_status' => 'pending',
            'kyc_status' => User::KYC_NOT_SUBMITTED,
            'email_verified_at' => null,
        ]);
        $seller->forceFill(['tenant_id' => $seller->id, 'email_verified_at' => null])->save();

        return $seller->fresh();
    }
}
