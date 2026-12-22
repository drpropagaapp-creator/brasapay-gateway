<?php

namespace Tests\Feature;

use App\Events\OrderCancelled;
use App\Models\CajuPayAccount;
use App\Models\GatewayCredential;
use App\Models\Order;
use App\Models\TenantWallet;
use App\Models\TreasuryDiscrepancy;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Models\Withdrawal;
use App\Services\Treasury\TreasuryReconciliationService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CajuPayConciliacaoTest extends TestCase
{
    private const SECRET = 'whsec_conciliacao';

    private User $seller;

    protected function setUp(): void
    {
        parent::setUp();

        // Igual à produção: a CajuPay só existe em cajupay_accounts.
        GatewayCredential::query()->where('gateway_slug', 'cajupay')->delete();
        CajuPayAccount::query()->delete();
        $account = CajuPayAccount::create(['name' => 'Conta padrão', 'is_default' => true, 'is_connected' => true, 'is_enabled' => true]);
        $account->setEncryptedCredentials(['public_key' => 'pk', 'secret_key' => 'sk', 'checkout_webhook_signing_secret' => self::SECRET]);
        $account->save();

        $this->seller = User::factory()->create(['role' => User::ROLE_INFOPRODUTOR]);
        $this->seller->forceFill(['tenant_id' => $this->seller->id])->save();
    }

    private function order(string $paymentId, array $attrs = []): Order
    {
        $product = $this->createTestProduct(['tenant_id' => $this->seller->id]);
        $order = Order::create([
            'tenant_id' => $this->seller->id, 'user_id' => $this->seller->id, 'product_id' => $product->id,
            'status' => 'pending', 'amount' => 99, 'email' => 'comprador@example.com',
            'gateway' => 'cajupay', 'gateway_id' => $paymentId, 'payment_method' => 'pix', 'metadata' => [],
        ]);
        if ($attrs !== []) {
            $order->forceFill($attrs)->save();
        }

        return $order;
    }

    private function fakePayment(string $status): void
    {
        Http::fake([
            'https://api.cajupay.com.br/api/payments/*' => Http::response(['payment_id' => 'x', 'status' => $status], 200),
            'https://api.cajupay.com.br/*' => Http::response([], 404),
        ]);
    }

    private function reconcilePayments(): void
    {
        Artisan::call('payments:reconcile-pending', ['--limit' => 200, '--days' => 45, '--min-age-minutes' => 0]);
    }

    public function test_pix_pago_na_cajupay_sem_webhook_e_aprovado(): void
    {
        Event::fake();
        $order = $this->order('pay-sem-aviso');
        $this->fakePayment('paid');

        $this->reconcilePayments();

        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_pix_nao_pago_continua_pendente_e_nao_avisa_cancelamento(): void
    {
        Event::fake();
        $order = $this->order('pay-expirado');
        $this->fakePayment('failed');

        $this->reconcilePayments();

        $this->assertStringContainsString('Checados: 1', Artisan::output());
        $this->assertSame('pending', $order->fresh()->status);
        Event::assertNotDispatched(OrderCancelled::class);
    }

    public function test_conta_cajupay_desligada_nao_e_consultada(): void
    {
        CajuPayAccount::query()->update(['is_enabled' => false]);
        $this->order('pay-conta-off');
        $this->fakePayment('paid');

        $this->reconcilePayments();

        $this->assertStringContainsString('Checados: 0', Artisan::output());
    }

    public function test_pedido_antigo_e_consultado_uma_vez_a_cada_duas_horas(): void
    {
        Event::fake();
        $this->order('pay-antigo', ['created_at' => now()->subDays(3)]);
        $this->fakePayment('failed');

        $checked = 0;
        for ($i = 0; $i < 60; $i++) {
            $this->reconcilePayments();
            $checked += str_contains(Artisan::output(), 'Checados: 1') ? 1 : 0;
            $this->travel(2)->minutes();
        }

        $this->assertSame(1, $checked);
    }

    private function withdrawal(string $payoutId): Withdrawal
    {
        TenantWallet::query()->updateOrCreate(['tenant_id' => $this->seller->id], ['available_pix' => 0.0]);
        $w = Withdrawal::query()->create([
            'tenant_id' => $this->seller->id, 'user_id' => $this->seller->id,
            'amount' => 65.72, 'fee_amount' => 2.50, 'net_amount' => 63.22, 'bucket' => 'pix', 'currency' => 'BRL',
            'status' => 'pending', 'payout_provider' => 'cajupay', 'payout_external_id' => $payoutId,
        ]);
        WalletTransaction::query()->create([
            'tenant_id' => $this->seller->id, 'withdrawal_id' => $w->id, 'bucket' => 'pix', 'type' => WalletTransaction::TYPE_WITHDRAWAL_REQUEST,
            'amount_gross' => 65.72, 'amount_fee' => 2.50, 'amount_net' => 63.22,
        ]);

        return $w;
    }

    /** @var array<string, string> */
    private array $payoutStatus = [];

    private function fakePayouts(): void
    {
        Http::fake(function ($request) {
            $id = basename((string) parse_url($request->url(), PHP_URL_PATH));

            return Http::response(['payout_id' => $id, 'status' => $this->payoutStatus[$id] ?? 'pending'], 200);
        });
    }

    private function webhook(string $payoutId, string $event, string $status): void
    {
        $raw = json_encode(['type' => $event, 'data' => ['object' => ['cajupay_payout_id' => $payoutId, 'status' => $status]]], JSON_THROW_ON_ERROR);
        $ts = now()->getTimestamp();
        // O controller confere o carimbo com time(); a viagem no tempo dos testes não o altera.
        $ts = abs(time() - $ts) > 200 ? time() : $ts;
        $this->call('POST', route('webhooks.cajupay.payout'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CAJUPAY_SIGNATURE' => 't='.$ts.',v1='.hash_hmac('sha256', $ts.'.'.$raw, self::SECRET),
        ], $raw)->assertOk();
    }

    private function reconcilePayouts(): void
    {
        Artisan::call('withdrawals:reconcile-cajupay', ['--limit' => 80, '--min-age-minutes' => 0]);
    }

    private function available(): float
    {
        return (float) TenantWallet::query()->where('tenant_id', $this->seller->id)->value('available_pix');
    }

    /** Sequência real do saque 396: falha na consulta, "cancelled" no webhook e "paid" 4 minutos depois. */
    public function test_saque_cancelado_e_pago_minutos_depois_nao_devolve_o_saldo(): void
    {
        $w = $this->withdrawal('payout-396');
        $this->fakePayouts();

        $this->payoutStatus['payout-396'] = 'failed';
        $this->reconcilePayouts();
        $this->travel(2)->minutes();
        $this->webhook('payout-396', 'payout.failed', 'cancelled');
        $this->assertSame('pending', $w->fresh()->status);
        $this->assertSame(0.0, $this->available());

        $this->travel(2)->minutes();
        $this->payoutStatus['payout-396'] = 'paid';
        $this->webhook('payout-396', 'payout.paid', 'paid');

        $this->assertSame('paid', $w->fresh()->status);
        $this->assertSame(0.0, $this->available());
        $this->assertFalse(WalletTransaction::query()->where('withdrawal_id', $w->id)->where('type', WalletTransaction::TYPE_WITHDRAWAL_REFUND)->exists());
    }

    public function test_falha_mantida_devolve_o_saldo_uma_vez_depois_da_espera(): void
    {
        $w = $this->withdrawal('payout-falho');
        $this->fakePayouts();
        $this->payoutStatus['payout-falho'] = 'cancelled';
        $this->webhook('payout-falho', 'payout.failed', 'cancelled');

        $this->travel(14)->minutes();
        $this->reconcilePayouts();
        $this->assertSame('pending', $w->fresh()->status);

        $this->travel(2)->minutes();
        $this->reconcilePayouts();
        $this->reconcilePayouts();

        $this->assertSame('failed', $w->fresh()->status);
        $this->assertStringContainsString('webhook', (string) $w->fresh()->failed_reason);
        $this->assertEqualsWithDelta(65.72, $this->available(), 0.001);
    }

    public function test_nova_tentativa_ou_reenvio_recomeca_a_espera(): void
    {
        $w = $this->withdrawal('payout-a');
        $this->fakePayouts();
        $this->payoutStatus['payout-a'] = 'failed';
        $this->reconcilePayouts();

        $this->travel(10)->minutes();
        $this->payoutStatus['payout-a'] = 'processing';
        $this->reconcilePayouts();
        $this->payoutStatus['payout-a'] = 'failed';
        $this->reconcilePayouts();
        $this->travel(10)->minutes();
        $this->reconcilePayouts();
        $this->assertSame('pending', $w->fresh()->status);

        $w->fresh()->update(['payout_external_id' => 'payout-b']);
        $this->payoutStatus['payout-b'] = 'failed';
        $this->travel(10)->minutes();
        $this->reconcilePayouts();
        $this->assertSame('pending', $w->fresh()->status);
    }

    public function test_pago_depois_da_devolucao_aparece_na_tesouraria_sem_mexer_no_saldo(): void
    {
        $w = $this->withdrawal('payout-tarde');
        $this->fakePayouts();
        $this->payoutStatus['payout-tarde'] = 'cancelled';
        $this->reconcilePayouts();
        $this->travel(16)->minutes();
        $this->reconcilePayouts();
        $this->assertSame('failed', $w->fresh()->status);

        $this->webhook('payout-tarde', 'payout.paid', 'paid');
        app(TreasuryReconciliationService::class)->run();

        $this->assertSame('failed', $w->fresh()->status);
        $this->assertEqualsWithDelta(65.72, $this->available(), 0.001);
        $this->assertTrue(TreasuryDiscrepancy::query()->where('withdrawal_id', $w->id)->where('kind', 'withdrawal_paid_after_refund')->exists());
    }
}
