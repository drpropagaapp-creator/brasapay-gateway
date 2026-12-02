<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureInstalled;
use App\Models\GatewayCredential;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Services\PaymentService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Apple Pay, Google Pay e PicPay pela página da Cakto: o pedido BrasaPay vai com ?callback=
 * e só é liberado quando a API da Cakto confirma pagamento da mesma oferta.
 */
class CaktoHostedCheckoutTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureInstalled::class, \App\Http\Middleware\EnsureDockerSetup::class, ValidateCsrfToken::class, ThrottleRequests::class]);
        config(['queue.default' => 'sync', 'getfy.api.inbound_webhooks_async' => false]);
        Cache::flush();
        Event::fake();

        GatewayCredential::query()->delete();
        $cred = GatewayCredential::query()->firstOrNew(['tenant_id' => null, 'gateway_slug' => 'cakto']);
        $cred->is_connected = true;
        $cred->is_enabled = true;
        $cred->setEncryptedCredentials(['client_id' => 'cid', 'client_secret' => 'sec', 'product_id' => 'prod-authority']);
        $cred->save();

        Setting::set('gateway_order', json_encode(['pix' => [], 'card' => ['cakto'], 'wallet' => ['cakto']]), null);
        Setting::set('platform_payment_methods_enabled', ['pix' => false, 'card' => true, 'apple_pay' => true, 'google_pay' => true, 'picpay' => true, 'paypal' => false], null);
    }

    public function test_checkout_lists_wallets_through_cakto_only_when_cakto_comes_first(): void
    {
        $product = $this->product();

        $ids = array_column(app(PaymentService::class)->availablePaymentMethodsForCheckout($product), 'id');
        $this->assertContains('cakto_apple_pay', $ids);
        $this->assertContains('cakto_google_pay', $ids);
        $this->assertContains('cakto_picpay', $ids);
        $this->assertNotContains('apple_pay', $ids);

        Setting::set('gateway_order', json_encode(['pix' => [], 'card' => ['cakto'], 'wallet' => ['stripe']]), null);
        $ids = array_column(app(PaymentService::class)->availablePaymentMethodsForCheckout($product->fresh()), 'id');
        $this->assertNotContains('cakto_apple_pay', $ids);
        $this->assertNotContains('cakto_picpay', $ids);
    }

    public function test_hosted_create_returns_cakto_link_with_offer_named_after_the_product(): void
    {
        $this->fakeCakto();
        $product = $this->product();

        $res = $this->postJson('/checkout/cakto/hosted', $this->buyer($product, 'cakto_google_pay'));
        $this->assertSame(200, $res->status(), json_encode($res->json()));

        $order = Order::query()->findOrFail($res->json('order_id'));
        $meta = $order->metadata;
        $this->assertSame('cakto', $order->gateway);
        $this->assertSame('pending', $order->status);
        $this->assertSame('google_pay', $order->payment_method);
        $this->assertTrue($meta['cakto_hosted']);
        $this->assertSame('OFFX1', $meta['cakto_offer_id']);
        $this->assertSame('https://pay.cakto.com.br/OFFX1?callback='.$meta['cakto_callback'], $res->json('redirect_url'));

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/public_api/offers/')
            && $r['name'] === 'Checkup CNPJ'
            && $r['product'] === 'prod-authority'
            && (float) $r['price'] === 39.9);

        // Segundo clique do mesmo comprador: mesmo pedido, mesmo link.
        $again = $this->postJson('/checkout/cakto/hosted', $this->buyer($product, 'cakto_google_pay'))->assertOk();
        $this->assertSame($order->id, $again->json('order_id'));
        $this->assertSame($res->json('redirect_url'), $again->json('redirect_url'));
    }

    public function test_paid_webhook_with_callback_completes_order_after_api_check(): void
    {
        $order = $this->hostedOrder();
        $callback = $order->metadata['cakto_callback'];
        $this->fakeCakto(['cakto-ord-1' => [
            'id' => 'cakto-ord-1', 'status' => 'paid', 'paymentMethod' => 'googlepay',
            'callback' => $callback, 'offer' => ['id' => 'OFFX1'], 'currency' => 'BRL', 'baseAmount' => '39.90',
        ]]);

        $this->postJson('/webhooks/gateways/cakto', [
            'event' => 'purchase_approved',
            'data' => ['id' => 'cakto-ord-1', 'status' => 'paid', 'callback' => $callback],
        ])->assertOk();

        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertSame('cakto-ord-1', $order->gateway_id);
        $this->assertSame('google_pay', $order->payment_method);
        $this->assertSame('googlepay', $order->metadata['cakto_payment_method']);
    }

    public function test_payment_of_another_offer_does_not_release_the_order(): void
    {
        $order = $this->hostedOrder();
        $callback = $order->metadata['cakto_callback'];
        $this->fakeCakto(['cakto-ord-2' => [
            'id' => 'cakto-ord-2', 'status' => 'paid', 'paymentMethod' => 'pix',
            'callback' => $callback, 'offer' => ['id' => 'CHEAP5'], 'currency' => 'BRL', 'baseAmount' => '5.00',
        ]]);

        $this->postJson('/webhooks/gateways/cakto', [
            'event' => 'purchase_approved',
            'data' => ['id' => 'cakto-ord-2', 'status' => 'paid', 'callback' => $callback],
        ])->assertStatus(503);

        $order->refresh();
        $this->assertSame('pending', $order->status);
        $this->assertNull($order->gateway_id);
    }

    public function test_return_page_redirects_to_thank_you(): void
    {
        $order = $this->hostedOrder();

        $this->get('/checkout/cakto/retorno/'.$order->metadata['cakto_callback'])
            ->assertRedirectContains('/checkout/obrigado');
        $this->get('/checkout/cakto/retorno/desconhecido-123')->assertRedirect('/');
    }

    private function hostedOrder(): Order
    {
        $this->fakeCakto();
        $product = $this->product();
        $res = $this->postJson('/checkout/cakto/hosted', $this->buyer($product, 'cakto_picpay'))->assertOk();
        Http::swap(new \Illuminate\Http\Client\Factory);

        return Order::query()->findOrFail($res->json('order_id'));
    }

    /**
     * @param  array<string, array<string, mixed>>  $orders
     */
    private function fakeCakto(array $orders = []): void
    {
        $fakes = [
            'api.cakto.com.br/public_api/token/' => Http::response(['access_token' => 'tkn', 'expires_in' => 36000]),
            'api.cakto.com.br/public_api/offers/' => Http::response(['id' => 'OFFX1', 'price' => '39.90'], 201),
        ];
        foreach ($orders as $id => $body) {
            $fakes['api.cakto.com.br/public_api/orders/'.$id.'/'] = Http::response($body);
        }
        Http::fake($fakes);
    }

    private function product(): Product
    {
        $product = $this->createTestProduct([
            'name' => 'Checkup CNPJ',
            'price' => 39.9,
            'checkout_slug' => 'ck'.substr(uniqid(), -6),
            'approval_status' => Product::APPROVAL_APPROVED,
        ]);

        // Sessão aberta pela página do checkout (o antiabuso exige uma recente e com alguns segundos).
        $session = \App\Models\CheckoutSession::query()->create([
            'tenant_id' => $product->tenant_id,
            'product_id' => $product->id,
            'session_token' => 'sess-'.$product->id,
            'checkout_slug' => $product->checkout_slug,
        ]);
        $session->forceFill(['created_at' => now()->subMinute()])->save();

        return $product;
    }

    /**
     * @return array<string, mixed>
     */
    private function buyer(Product $product, string $method): array
    {
        return [
            'product_id' => $product->id,
            'payment_method' => $method,
            'checkout_session_token' => 'sess-'.$product->id,
            'email' => 'maria@exemplo.com',
            'name' => 'Maria Souza',
            'cpf' => '52998224725',
            'phone' => '64999990000',
        ];
    }
}
