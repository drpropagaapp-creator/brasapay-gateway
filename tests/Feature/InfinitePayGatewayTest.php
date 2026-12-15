<?php

namespace Tests\Feature;

use App\Gateways\InfinitePay\InfinitePayDriver;
use App\Http\Middleware\EnsureInstalled;
use App\Models\CheckoutSession;
use App\Models\GatewayCredential;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\PaymentService;
use App\Support\InfinitePayTenantGuard;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class InfinitePayGatewayTest extends TestCase
{
    private const LINK = 'https://checkout.infinitepay.io/minhaloja/abc123';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config([
            'queue.default' => 'sync',
            'getfy.api.inbound_webhooks_async' => false,
        ]);
        $this->withoutMiddleware([EnsureInstalled::class, ValidateCsrfToken::class]);
    }

    private function seller(): User
    {
        $seller = User::factory()->create(['role' => User::ROLE_INFOPRODUTOR]);
        $seller->forceFill([
            'tenant_id' => $seller->id,
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
        ])->save();

        return $seller;
    }

    private function connect(string $allowed): void
    {
        $cred = new GatewayCredential([
            'tenant_id' => null,
            'gateway_slug' => 'infinitepay',
            'is_connected' => true,
            'is_enabled' => true,
        ]);
        $cred->setEncryptedCredentials([
            'api_key' => 'inchk_teste',
            'handle' => 'minhaloja',
            'allowed_tenant_ids' => $allowed,
        ]);
        $cred->save();
    }

    private function setCardOrder(array $slugs): void
    {
        Setting::set('gateway_order', ['pix' => [], 'card' => $slugs, 'boleto' => [], 'pix_auto' => []], null);
    }

    private function pendingOrder(User $seller, float $amount = 49.90): Order
    {
        $product = $this->createTestProduct(['tenant_id' => $seller->id, 'name' => 'Curso Teste']);
        $buyer = User::factory()->create(['role' => User::ROLE_ALUNO]);

        return Order::create([
            'tenant_id' => $seller->id,
            'user_id' => $buyer->id,
            'product_id' => $product->id,
            'status' => 'pending',
            'amount' => $amount,
            'email' => 'comprador@example.com',
            'payment_method' => 'card',
            'gateway' => 'infinitepay',
            'gateway_id' => InfinitePayDriver::orderNsu('999'),
            'metadata' => [],
        ]);
    }

    private function fakePaymentCheck(array $response): void
    {
        Http::fake(['https://api.checkout.infinitepay.io/payment_check' => Http::response($response, 200)]);
    }

    public function test_driver_creates_link_in_cents_and_returns_redirect(): void
    {
        Http::fake(['https://api.checkout.infinitepay.io/links' => Http::response(['url' => self::LINK], 200)]);
        $seller = $this->seller();
        $product = $this->createTestProduct(['tenant_id' => $seller->id, 'name' => 'Curso Teste']);
        $order = Order::create([
            'tenant_id' => $seller->id, 'product_id' => $product->id, 'status' => 'pending',
            'amount' => 49.90, 'email' => 'comprador@example.com', 'payment_method' => 'card', 'metadata' => [],
        ]);

        $result = app(InfinitePayDriver::class)->createCardPayment(
            ['api_key' => 'inchk_teste', 'handle' => '$minhaloja'],
            49.90,
            ['name' => 'Fulano', 'email' => 'comprador@example.com', 'phone' => '11999998888'],
            (string) $order->id,
            []
        );

        $this->assertSame('requires_action', $result['status']);
        $this->assertSame(self::LINK, $result['redirect_url']);
        $this->assertSame('brasapay-'.$order->id, $result['transaction_id']);
        Http::assertSent(function (HttpRequest $req) use ($order) {
            $body = $req->data();

            return $req->url() === 'https://api.checkout.infinitepay.io/links'
                && $req->hasHeader('X-Api-Key', 'inchk_teste')
                && $body['handle'] === 'minhaloja'
                && $body['items'][0]['price'] === 4990
                && $body['items'][0]['description'] === 'Curso Teste'
                && $body['order_nsu'] === 'brasapay-'.$order->id
                && $body['customer']['phone_number'] === '+5511999998888'
                && str_ends_with($body['redirect_url'], '/checkout/infinitepay/retorno/'.$order->id)
                && str_ends_with($body['webhook']['url'], '/webhooks/gateways/infinitepay');
        });
    }

    public function test_link_url_only_accepts_infinitepay_https_hosts(): void
    {
        $this->assertSame(self::LINK, InfinitePayDriver::linkUrlFromResponse(['url' => self::LINK]));
        $this->assertSame(self::LINK, InfinitePayDriver::linkUrlFromResponse(['data' => ['link' => self::LINK]]));
        $this->assertNull(InfinitePayDriver::linkUrlFromResponse(['url' => 'https://evil.example.com/x']));
        $this->assertNull(InfinitePayDriver::linkUrlFromResponse(['url' => 'http://checkout.infinitepay.io/x']));
        $this->assertNull(InfinitePayDriver::linkUrlFromResponse(['url' => 'https://infinitepay.io.evil.com/x']));
    }

    public function test_guard_only_offers_infinitepay_to_allowed_tenants(): void
    {
        $mine = $this->seller();
        $other = $this->seller();
        $this->connect((string) $mine->id);

        $this->assertTrue(InfinitePayTenantGuard::allows($mine->id));
        $this->assertFalse(InfinitePayTenantGuard::allows($other->id));
        $this->assertSame(['cakto'], InfinitePayTenantGuard::filter($other->id, ['cakto', 'infinitepay']));
        $this->assertSame(['cakto', 'infinitepay'], InfinitePayTenantGuard::filter($mine->id, ['cakto', 'infinitepay']));

        $this->setCardOrder(['infinitepay']);
        $service = app(PaymentService::class);
        $this->assertContains('infinitepay', $service->getGatewayOrderForMethod($mine->id, 'card'));
        $this->assertNotContains('infinitepay', $service->getGatewayOrderForMethod($other->id, 'card'));
    }

    public function test_star_allows_every_seller_including_new_ones(): void
    {
        $this->connect('*');
        $existing = $this->seller();
        $new = $this->seller();

        $this->assertTrue(InfinitePayTenantGuard::allows($existing->id));
        $this->assertTrue(InfinitePayTenantGuard::allows($new->id));
        $this->assertFalse(InfinitePayTenantGuard::allows(null));
        $this->assertSame(['infinitepay', 'cakto'], InfinitePayTenantGuard::filter($new->id, ['infinitepay', 'cakto']));
    }

    public function test_empty_allow_list_blocks_everyone(): void
    {
        $seller = $this->seller();
        $this->connect('');

        $this->assertFalse(InfinitePayTenantGuard::allows($seller->id));
    }

    public function test_forged_webhook_does_not_complete_order(): void
    {
        $seller = $this->seller();
        $this->connect((string) $seller->id);
        $order = $this->pendingOrder($seller);
        $this->fakePaymentCheck(['success' => false, 'paid' => false]);

        $this->postJson('/webhooks/gateways/infinitepay', [
            'order_nsu' => $order->gateway_id,
            'transaction_nsu' => 'forjado',
            'invoice_slug' => 'forjado',
            'amount' => 4990,
        ])->assertOk()->assertJson(['ignored' => true]);

        $order->refresh();
        $this->assertSame('pending', $order->status);
        $this->assertArrayNotHasKey('infinitepay', $order->metadata ?? []);
    }

    public function test_confirmed_webhook_completes_order(): void
    {
        $seller = $this->seller();
        $this->connect((string) $seller->id);
        $order = $this->pendingOrder($seller);
        $this->fakePaymentCheck(['success' => true, 'paid' => true, 'amount' => 4990, 'paid_amount' => 5150, 'installments' => 3, 'capture_method' => 'credit_card']);

        $this->postJson('/webhooks/gateways/infinitepay', [
            'order_nsu' => $order->gateway_id,
            'transaction_nsu' => 'tx-uuid',
            'invoice_slug' => 'slug-1',
            'amount' => 4990,
            'capture_method' => 'credit_card',
        ])->assertOk()->assertJson(['ignored' => false]);

        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertSame('tx-uuid', $order->metadata['infinitepay']['transaction_nsu'] ?? null);
        Http::assertSent(fn (HttpRequest $req) => $req->url() === 'https://api.checkout.infinitepay.io/payment_check'
            && $req->data()['order_nsu'] === $order->gateway_id
            && $req->data()['slug'] === 'slug-1');
    }

    public function test_payment_below_order_amount_is_not_accepted(): void
    {
        $seller = $this->seller();
        $this->connect((string) $seller->id);
        $order = $this->pendingOrder($seller, 49.90);
        $this->fakePaymentCheck(['success' => true, 'paid' => true, 'amount' => 100, 'paid_amount' => 100]);

        $this->postJson('/webhooks/gateways/infinitepay', [
            'order_nsu' => $order->gateway_id,
            'transaction_nsu' => 'tx-barato',
            'invoice_slug' => 'slug-barato',
        ])->assertOk();

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_buyer_return_confirms_and_goes_to_thank_you(): void
    {
        $seller = $this->seller();
        $this->connect((string) $seller->id);
        $order = $this->pendingOrder($seller);
        $this->fakePaymentCheck(['success' => true, 'paid' => true, 'amount' => 4990, 'paid_amount' => 4990]);

        $this->get('/checkout/infinitepay/retorno/'.$order->id.'?'.http_build_query([
            'order_nsu' => $order->gateway_id,
            'transaction_nsu' => 'tx-retorno',
            'slug' => 'slug-retorno',
            'capture_method' => 'credit_card',
        ]))->assertOk()
            ->assertSee('brasapay:infinitepay-return', false)
            ->assertSee('/checkout/obrigado?order_id='.$order->id, false)
            ->assertSee('Pagamento confirmado', false);

        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_return_with_other_order_nsu_does_nothing(): void
    {
        $seller = $this->seller();
        $this->connect((string) $seller->id);
        $order = $this->pendingOrder($seller);
        Http::fake();

        $this->get('/checkout/infinitepay/retorno/'.$order->id.'?order_nsu=brasapay-1&transaction_nsu=x&slug=y')
            ->assertOk()
            ->assertDontSee('Pagamento confirmado', false);

        Http::assertNothingSent();
        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_checkout_card_redirects_buyer_to_infinitepay(): void
    {
        Event::fake();
        Http::fake(['https://api.checkout.infinitepay.io/links' => Http::response(['url' => self::LINK], 200)]);
        $seller = $this->seller();
        $this->connect((string) $seller->id);
        $this->setCardOrder(['infinitepay']);

        $product = $this->createTestProduct([
            'tenant_id' => $seller->id,
            'checkout_slug' => strtolower(Str::random(7)),
            'price' => 49.90,
        ]);
        $session = CheckoutSession::create([
            'tenant_id' => $product->tenant_id,
            'product_id' => $product->id,
            'checkout_slug' => $product->checkout_slug,
            'session_token' => (string) Str::uuid(),
            'step' => CheckoutSession::STEP_VISIT,
            'customer_ip' => '127.0.0.1',
        ]);
        CheckoutSession::query()->whereKey($session->id)->update(['created_at' => now()->subSeconds(30), 'updated_at' => now()->subSeconds(30)]);

        $response = $this->postJson('/checkout', [
            'product_id' => $product->id,
            'payment_method' => 'card',
            'email' => 'comprador-ip@example.com',
            'name' => 'Comprador InfinitePay',
            'cpf' => '52998224725',
            'phone' => '11999999999',
            'checkout_session_token' => $session->session_token,
            'website' => '',
        ]);

        $response->assertOk()->assertJson(['requires_action' => true, 'redirect_url' => self::LINK]);
        $order = Order::query()->latest('id')->first();
        $this->assertSame('infinitepay', $order->gateway);
        $this->assertSame('pending', $order->status);
    }
}
