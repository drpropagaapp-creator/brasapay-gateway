<?php

namespace Tests\Feature;

use App\Models\GatewayCredential;
use App\Models\Product;
use App\Models\Setting;
use App\Services\PaymentService;
use App\Support\CheckoutCardErrorMessage;
use Tests\TestCase;

class CheckoutDoisCartoesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Setting::set('gateway_order', ['pix' => ['efi'], 'card' => ['efi'], 'boleto' => ['efi'], 'pix_auto' => []], null);
        $this->connect('paypal', ['client_id' => 'id', 'client_secret' => 'secret', 'sandbox' => true]);
    }

    private function connect(string $slug, array $credentials): void
    {
        $credential = new GatewayCredential(['tenant_id' => 1, 'gateway_slug' => $slug, 'is_connected' => true]);
        $credential->setEncryptedCredentials($credentials);
        $credential->save();
    }

    /** @return list<string> */
    private function ids(array $enabled = []): array
    {
        $product = $this->createTestProduct(['tenant_id' => 1]);
        $config = array_replace_recursive(Product::defaultCheckoutConfig(), is_array($product->checkout_config) ? $product->checkout_config : []);
        $config['payment_methods_enabled'] = array_merge($config['payment_methods_enabled'] ?? [], $enabled);
        $product->checkout_config = $config;
        $product->save();

        return array_column(app(PaymentService::class)->availablePaymentMethodsForCheckout($product->fresh(), null, null), 'id');
    }

    /** @param list<string> $ids @return list<string> */
    private function cards(array $ids): array
    {
        return array_values(array_intersect($ids, ['card', 'paypal_card', 'paypal']));
    }

    public function test_cartao_direto_e_cartao_do_paypal_aparecem_juntos(): void
    {
        $this->connect('efi', ['payee_code' => '123', 'sandbox' => true]);

        $this->assertSame(['card', 'paypal_card', 'paypal'], $this->cards($this->ids()));
    }

    public function test_sem_cartao_direto_fica_so_o_do_paypal(): void
    {
        $this->assertSame(['paypal_card', 'paypal'], $this->cards($this->ids()));
    }

    public function test_seller_que_desligou_cartao_nao_recebe_nenhum_dos_dois(): void
    {
        $this->connect('efi', ['payee_code' => '123', 'sandbox' => true]);

        $this->assertSame(['paypal'], $this->cards($this->ids(['card' => false])));
    }

    public function test_paypal_desligado_no_produto_deixa_so_o_cartao_direto(): void
    {
        $this->connect('efi', ['payee_code' => '123', 'sandbox' => true]);

        $this->assertSame(['card'], $this->cards($this->ids(['paypal' => false])));
    }

    public function test_erro_do_cartao_nao_mostra_o_nome_da_adquirente(): void
    {
        $this->assertSame(
            'Token do cartão ausente. Preencha o cartão novamente.',
            CheckoutCardErrorMessage::forBuyer(new \RuntimeException('Cakto: token do cartão ausente. Preencha o cartão novamente.'))
        );
        $this->assertSame(
            'Não foi possível processar o pagamento. Tente novamente.',
            CheckoutCardErrorMessage::forBuyer(new \RuntimeException(''))
        );
    }
}
