<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\EnsureStackerLicense;
use App\Models\Setting;
use App\Models\User;
use App\Services\EffectiveMerchantFees;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Tests\TestCase;

class ApiPixMinimumFeeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            EnsureInstalled::class,
            EnsureStackerLicense::class,
            ValidateCsrfToken::class,
        ]);
    }

    private function platformRules(float $apiMin): void
    {
        Setting::set('merchant_fee_rules', [
            'pix' => ['percent' => 1.5, 'fixed' => 0.0],
            'api_pix' => ['percent' => 1.5, 'fixed' => 0.0, 'min' => $apiMin],
            'card' => ['percent' => 5.0, 'fixed' => 0.0],
            'boleto' => ['percent' => 3.0, 'fixed' => 0.0],
            'withdrawal' => ['percent' => 0.0, 'fixed' => 2.5],
        ], null);
    }

    private function seller(?array $fees = null): User
    {
        $seller = User::factory()->create(['role' => User::ROLE_INFOPRODUTOR]);
        $seller->forceFill(['tenant_id' => $seller->id, 'merchant_fees' => $fees])->save();

        return $seller;
    }

    public function test_minimum_fee_applies_only_when_percent_fee_is_lower(): void
    {
        $this->platformRules(1.40);
        $seller = $this->seller();

        $small = EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 10.00, 'api');
        $this->assertSame(1.40, $small['fee']);
        $this->assertSame(8.60, $small['net']);
        $this->assertTrue($small['min_applied']);

        $big = EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 200.00, 'api');
        $this->assertSame(3.00, $big['fee']);
        $this->assertFalse($big['min_applied']);

        $hosted = EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 10.00, 'api_checkout_pro');
        $this->assertSame(1.40, $hosted['fee']);
    }

    public function test_checkout_pix_and_card_are_not_affected(): void
    {
        $this->platformRules(1.40);
        $seller = $this->seller();

        $this->assertSame(0.15, EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 10.00, 'checkout')['fee']);
        $this->assertSame(0.15, EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 10.00)['fee']);
        $this->assertSame(0.50, EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'card', 10.00, 'api')['fee']);
    }

    public function test_minimum_applies_to_sellers_with_own_api_pix_fee(): void
    {
        $this->platformRules(1.40);
        $seller = $this->seller([
            'pix' => ['percent' => 2.9, 'fixed' => 1.0],
            'api_pix' => ['percent' => 2.5, 'fixed' => 1.0],
        ]);

        // 2,5% de R$10 + R$1 = R$1,25 -> sobe para R$1,40
        $this->assertSame(1.40, EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 10.00, 'api')['fee']);
        // 2,5% de R$41 + R$1 = R$2,03 -> fica como está
        $this->assertSame(2.03, EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 41.00, 'api')['fee']);
    }

    public function test_minimum_survives_api_pix_inheriting_seller_pix_fee(): void
    {
        $this->platformRules(1.40);
        $seller = $this->seller(['pix' => ['percent' => 0.0, 'fixed' => 0.6]]);

        $rules = EffectiveMerchantFees::forTenant((int) $seller->id);
        $this->assertSame(0.6, $rules['api_pix']['fixed']);
        $this->assertSame(1.40, $rules['api_pix']['min']);
        $this->assertSame(1.40, EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 30.00, 'api')['fee']);
    }

    public function test_fee_never_exceeds_gross_and_zero_disables(): void
    {
        $this->platformRules(1.40);
        $seller = $this->seller();
        $tiny = EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 1.00, 'api');
        $this->assertSame(1.00, $tiny['fee']);
        $this->assertSame(0.00, $tiny['net']);

        $this->platformRules(0.0);
        $this->assertSame(0.15, EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 10.00, 'api')['fee']);
    }

    public function test_seller_override_can_set_own_minimum(): void
    {
        $this->platformRules(1.40);
        $seller = $this->seller(['api_pix' => ['percent' => 1.0, 'fixed' => 0.0, 'min' => 2.0]]);
        $this->assertSame(2.00, EffectiveMerchantFees::calculateSaleFee((int) $seller->id, 'pix', 10.00, 'api')['fee']);
    }

    public function test_flat_fee_up_to_limit_then_percent_above(): void
    {
        $this->platformRules(1.40);
        $seller = $this->seller([
            'api_pix' => ['percent' => 2.0, 'fixed' => 0.0, 'min' => 1.40, 'flat_up_to' => 100],
            'withdrawal' => ['percent' => 0.0, 'fixed' => 1.0],
        ]);
        $id = (int) $seller->id;

        $this->assertSame(1.40, EffectiveMerchantFees::calculateSaleFee($id, 'pix', 10.00, 'api')['fee']);
        // 2% de R$90 seria R$1,80, mas até R$100 é R$1,40 fixo
        $this->assertSame(1.40, EffectiveMerchantFees::calculateSaleFee($id, 'pix', 90.00, 'api')['fee']);
        $this->assertSame(1.40, EffectiveMerchantFees::calculateSaleFee($id, 'pix', 100.00, 'api')['fee']);
        $this->assertSame(2.00, EffectiveMerchantFees::calculateSaleFee($id, 'pix', 100.01, 'api')['fee']);
        $this->assertSame(5.00, EffectiveMerchantFees::calculateSaleFee($id, 'pix', 250.00, 'api')['fee']);
        $this->assertSame(1.00, EffectiveMerchantFees::calculateWithdrawalFee($id, 500.00)['fee']);
        // PIX do checkout do mesmo seller segue a regra normal
        $this->assertSame(0.15, EffectiveMerchantFees::calculateSaleFee($id, 'pix', 10.00, 'checkout')['fee']);
    }

    public function test_flat_limit_survives_inheritance_and_needs_minimum(): void
    {
        $this->platformRules(0.0);
        $noMin = $this->seller(['api_pix' => ['percent' => 2.0, 'fixed' => 0.0, 'flat_up_to' => 100]]);
        $this->assertSame(1.80, EffectiveMerchantFees::calculateSaleFee((int) $noMin->id, 'pix', 90.00, 'api')['fee']);

        $this->platformRules(1.40);
        $inherit = $this->seller([
            'pix' => ['percent' => 2.0, 'fixed' => 0.0],
            'api_pix' => ['flat_up_to' => 100],
        ]);
        $this->assertSame(1.40, EffectiveMerchantFees::calculateSaleFee((int) $inherit->id, 'pix', 90.00, 'api')['fee']);
        $this->assertSame(4.00, EffectiveMerchantFees::calculateSaleFee((int) $inherit->id, 'pix', 200.00, 'api')['fee']);
    }

    public function test_admin_saves_seller_api_pix_minimum_and_flat_limit(): void
    {
        $this->platformRules(1.40);
        $admin = User::factory()->create(['role' => User::ROLE_PLATFORM_ADMIN, 'tenant_id' => null]);
        $merchant = $this->seller();
        $merchant->forceFill(['kyc_status' => User::KYC_APPROVED, 'account_status' => 'approved'])->save();

        $this->actingAs($admin)->put(route('plataforma.usuarios.update', $merchant), [
            'name' => $merchant->name,
            'email' => $merchant->email,
            'account_status' => 'approved',
            'merchant_fees' => [
                'api_pix' => ['percent' => 2, 'fixed' => 0, 'min' => '1,40', 'flat_up_to' => 100],
                'withdrawal' => ['percent' => 0, 'fixed' => 1],
            ],
            'merchant_settlement_overrides' => null,
            'merchant_gateway_order' => null,
        ])->assertRedirect(route('plataforma.usuarios.show', $merchant));

        $merchant->refresh();
        $this->assertSame(1.4, $merchant->merchant_fees['api_pix']['min']);
        $this->assertSame(100.0, (float) $merchant->merchant_fees['api_pix']['flat_up_to']);
        $this->assertSame(1.40, EffectiveMerchantFees::calculateSaleFee((int) $merchant->id, 'pix', 95.00, 'api')['fee']);
    }

    public function test_admin_saves_minimum_and_keeps_it_when_not_sent(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_PLATFORM_ADMIN, 'tenant_id' => null]);
        $rules = [
            'pix' => ['percent' => 3.0, 'fixed' => 1.5],
            'api_pix' => ['percent' => 3.0, 'fixed' => 0.0, 'min' => 1.4],
            'pixgo' => ['percent' => 3.0, 'fixed' => 0.0],
            'open_finance' => ['percent' => 3.0, 'fixed' => 0.0],
            'card' => ['percent' => 5.99, 'fixed' => 1.7],
            'apple_pay' => ['percent' => 5.99, 'fixed' => 1.7],
            'google_pay' => ['percent' => 5.99, 'fixed' => 1.7],
            'boleto' => ['percent' => 3.99, 'fixed' => 0.0],
            'withdrawal' => ['percent' => 0.0, 'fixed' => 2.5],
        ];

        $this->actingAs($admin)->put(route('plataforma.financeiro.taxas.update'), [
            'merchant_fee_rules' => $rules,
            'api_pix_enabled' => true,
        ])->assertRedirect();
        $this->assertSame(1.40, EffectiveMerchantFees::platformDefaults()['api_pix']['min']);

        unset($rules['api_pix']['min']);
        $this->actingAs($admin)->put(route('plataforma.financeiro.taxas.update'), [
            'merchant_fee_rules' => $rules,
            'api_pix_enabled' => true,
        ])->assertRedirect();
        $this->assertSame(1.40, EffectiveMerchantFees::platformDefaults()['api_pix']['min']);
        $this->assertSame(3.0, EffectiveMerchantFees::platformDefaults()['api_pix']['percent']);

        $rules['api_pix']['min'] = 0;
        $this->actingAs($admin)->put(route('plataforma.financeiro.taxas.update'), [
            'merchant_fee_rules' => $rules,
            'api_pix_enabled' => true,
        ])->assertRedirect();
        $this->assertSame(0.0, EffectiveMerchantFees::platformDefaults()['api_pix']['min']);
    }
}
