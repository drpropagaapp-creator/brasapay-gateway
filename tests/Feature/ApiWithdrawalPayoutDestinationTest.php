<?php

namespace Tests\Feature;

use App\Models\GatewayCredential;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\Payout\WithdrawalPayoutDestination;
use App\Services\Withdrawal\WithdrawalPolicyService;
use App\Services\WithdrawalPixReceiptService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Saque pedido via API: a aprovação manual (CajuPay) paga na chave enviada no payload,
 * não na chave master cadastrada no painel do seller.
 */
class ApiWithdrawalPayoutDestinationTest extends TestCase
{
    private function connectCajuPay(): GatewayCredential
    {
        $cred = GatewayCredential::query()->firstOrNew(['tenant_id' => null, 'gateway_slug' => 'cajupay']);
        $cred->is_connected = true;
        $cred->setEncryptedCredentials([
            'public_key' => 'test-public',
            'secret_key' => 'test-secret',
            'cajupay_payout_min_brl' => '0',
            'cajupay_admin_fee_pix_brl' => '0',
            'cajupay_admin_fee_payout_brl' => '0',
        ]);
        $cred->save();

        return $cred;
    }

    /**
     * @param  array<string, string>  $destination
     * @param  array<string, string>  $panelSettings
     * @return array{admin: User, withdrawal: Withdrawal}
     */
    private function fixture(array $destination, array $panelSettings): array
    {
        WithdrawalPolicyService::setManualApprovalPin('1234');
        $admin = User::factory()->create(['role' => User::ROLE_PLATFORM_ADMIN, 'tenant_id' => null]);
        $seller = User::factory()->create(['role' => User::ROLE_INFOPRODUTOR]);
        $seller->forceFill(['tenant_id' => $seller->id, 'payout_settings' => $panelSettings])->save();

        $withdrawal = Withdrawal::query()->create([
            'tenant_id' => $seller->id,
            'user_id' => $seller->id,
            'amount' => 50,
            'fee_amount' => 0,
            'net_amount' => 50,
            'bucket' => 'pix',
            'status' => 'pending',
            'currency' => 'BRL',
        ]);
        WithdrawalPayoutDestination::attach($withdrawal, $destination, 'api_request');

        return ['admin' => $admin, 'withdrawal' => $withdrawal->fresh()];
    }

    public function test_cajupay_approval_pays_the_pix_key_sent_by_the_api(): void
    {
        if (! Schema::hasTable('withdrawals')) {
            $this->markTestSkipped('withdrawals table');
        }
        config(['services.cajupay.base_url' => 'https://api.cajupay.com.br']);
        Http::fake(['https://api.cajupay.com.br/*' => Http::response(['id' => 'payout-api-1'], 200)]);
        $cred = $this->connectCajuPay();

        // Painel tem outra chave e está sem o documento do titular: não pode ser usado.
        $f = $this->fixture(
            ['pix_key' => '+5564999622666', 'pix_key_type' => 'phone', 'key_owner_document' => '52998224725'],
            ['payout_pix_key' => '11144477735', 'payout_pix_key_type' => 'cpf'],
        );

        $response = $this->actingAs($f['admin'])->post(route('plataforma.financeiro.saques.approve', $f['withdrawal']), [
            'manual_approval_pin' => '1234',
            'payout_acquirer' => 'cajupay',
        ]);
        $response->assertRedirect(route('plataforma.saques.index'));
        $response->assertSessionHasNoErrors();
        $this->assertNull(session('error'), (string) session('error'));

        Http::assertSent(function ($request) {
            $json = json_decode($request->body(), true);

            return str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/payouts')
                && ($json['pix_key'] ?? null) === '5564999622666'
                && ($json['pix_key_type'] ?? null) === 'phone'
                && ($json['key_owner_document'] ?? null) === '52998224725';
        });

        $fresh = $f['withdrawal']->fresh();
        $this->assertSame('cajupay', $fresh->payout_provider);
        $this->assertSame('payout-api-1', $fresh->payout_external_id);
        // O destino da API continua gravado para comprovante e auditoria.
        $this->assertSame('+5564999622666', $fresh->payout_meta['destination_snapshot']['pix_key'] ?? null);

        $item = app(WithdrawalPixReceiptService::class)->mapWithdrawalListItem($fresh);
        $this->assertSame('+5564999622666', $item['payout_destination']['pix_key'] ?? null);
        $this->assertSame('529.***.***-25', $item['payout_destination']['key_owner_document'] ?? null);

        $cred->delete();
    }

    public function test_cajupay_approval_without_owner_document_in_api_payload_does_not_fall_back_to_panel_key(): void
    {
        if (! Schema::hasTable('withdrawals')) {
            $this->markTestSkipped('withdrawals table');
        }
        config(['services.cajupay.base_url' => 'https://api.cajupay.com.br']);
        Http::fake(['https://api.cajupay.com.br/*' => Http::response(['id' => 'nao-deve-enviar'], 200)]);
        $cred = $this->connectCajuPay();

        $f = $this->fixture(
            ['pix_key' => 'cliente@example.com', 'pix_key_type' => 'email'],
            [
                'cajupay_pix_key' => 'painel@example.com',
                'cajupay_pix_key_type' => 'email',
                'cajupay_pix_key_owner_document' => '52998224725',
            ],
        );

        $this->actingAs($f['admin'])->post(route('plataforma.financeiro.saques.approve', $f['withdrawal']), [
            'manual_approval_pin' => '1234',
            'payout_acquirer' => 'cajupay',
        ])->assertRedirect(route('plataforma.saques.index'));

        Http::assertNotSent(fn ($request) => str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/payouts'));
        $fresh = $f['withdrawal']->fresh();
        $this->assertSame('pending', $fresh->status);
        $this->assertStringContainsString('key_owner_document', (string) ($fresh->payout_meta['last_error'] ?? ''));

        $cred->delete();
    }

    public function test_panel_withdrawal_without_api_destination_still_uses_panel_key(): void
    {
        if (! Schema::hasTable('withdrawals')) {
            $this->markTestSkipped('withdrawals table');
        }
        config(['services.cajupay.base_url' => 'https://api.cajupay.com.br']);
        Http::fake(['https://api.cajupay.com.br/*' => Http::response(['id' => 'payout-painel-1'], 200)]);
        $cred = $this->connectCajuPay();

        WithdrawalPolicyService::setManualApprovalPin('1234');
        $admin = User::factory()->create(['role' => User::ROLE_PLATFORM_ADMIN, 'tenant_id' => null]);
        $seller = User::factory()->create(['role' => User::ROLE_INFOPRODUTOR]);
        $seller->forceFill(['tenant_id' => $seller->id, 'payout_settings' => [
            'cajupay_pix_key' => 'painel@example.com',
            'cajupay_pix_key_type' => 'email',
            'cajupay_pix_key_owner_document' => '52998224725',
        ]])->save();
        $withdrawal = Withdrawal::query()->create([
            'tenant_id' => $seller->id, 'user_id' => $seller->id, 'amount' => 50, 'fee_amount' => 0,
            'net_amount' => 50, 'bucket' => 'pix', 'status' => 'pending', 'currency' => 'BRL',
        ]);

        $this->actingAs($admin)->post(route('plataforma.financeiro.saques.approve', $withdrawal), [
            'manual_approval_pin' => '1234',
            'payout_acquirer' => 'cajupay',
        ])->assertRedirect(route('plataforma.saques.index'));

        Http::assertSent(fn ($request) => (json_decode($request->body(), true)['pix_key'] ?? null) === 'painel@example.com');
        $this->assertNull(app(WithdrawalPixReceiptService::class)->mapWithdrawalListItem($withdrawal->fresh())['payout_destination']);

        $cred->delete();
    }
}
