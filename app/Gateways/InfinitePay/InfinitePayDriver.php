<?php

namespace App\Gateways\InfinitePay;

use App\Gateways\Contracts\GatewayDriver;
use App\Models\Order;
use App\Support\GatewayWebhookUrl;
use App\Support\PublicAppUrl;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * InfinitePay "Checkout Integrado": cartão (até 12x), Pix, Apple Pay e Google Pay na página
 * HOSPEDADA da InfinitePay. Não existe API de cartão transparente nem tokenização.
 *
 * Fluxo:
 * 1. POST /links (X-Api-Key) cria o link do pedido; o comprador é redirecionado para ele.
 * 2. A InfinitePay avisa por webhook (SEM assinatura) e redireciona o comprador de volta com
 *    transaction_nsu + slug.
 * 3. Nada é liberado sem POST /payment_check confirmando paid=true para aquele order_nsu,
 *    transaction_nsu e slug, com o valor do pedido.
 *
 * Sem split nem subconta: todo o valor cai na conta dona da chave. Por contrato (cl. 4.3 do
 * contrato de afiliação), a venda tem de ser do dono da conta; por isso a adquirente só é
 * oferecida aos tenants em allowed_tenant_ids (ver InfinitePayTenantGuard).
 *
 * Estorno e cancelamento só pelo app/Conta Web da InfinitePay (a API não tem).
 *
 * @see https://www.infinitepay.io/checkout-documentacao
 */
class InfinitePayDriver implements GatewayDriver
{
    public const DEFAULT_BASE_URL = 'https://api.checkout.infinitepay.io';

    /** Pagamento mínimo aceito pela InfinitePay (R$). */
    public const MIN_AMOUNT_BRL = 1.0;

    public const META_KEY = 'infinitepay';

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function baseUrl(array $credentials): string
    {
        $url = trim((string) ($credentials['base_url'] ?? ''));

        return rtrim($url !== '' ? $url : self::DEFAULT_BASE_URL, '/');
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function apiKey(array $credentials): string
    {
        return trim((string) ($credentials['api_key'] ?? ''));
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function handle(array $credentials): string
    {
        return ltrim(trim((string) ($credentials['handle'] ?? '')), '$');
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function http(array $credentials): \Illuminate\Http\Client\PendingRequest
    {
        return Http::timeout(15)
            ->acceptJson()
            ->asJson()
            ->withHeaders(['X-Api-Key' => $this->apiKey($credentials)]);
    }

    /**
     * Sem endpoint de "ping" e sem sandbox: qualquer chamada a /links cria um link real.
     * Valida só o formato da chave (inchk_...) e consulta um pagamento inexistente,
     * que responde 200 (success=false) com chave válida e 401/403 com chave inválida.
     *
     * @param  array<string, mixed>  $credentials
     */
    public function testConnection(array $credentials): bool
    {
        $key = $this->apiKey($credentials);
        if (! str_starts_with($key, 'inchk_')) {
            return false;
        }

        try {
            $payload = array_filter([
                'handle' => $this->handle($credentials) ?: null,
                'order_nsu' => 'brasapay-teste-conexao',
                'transaction_nsu' => '00000000-0000-0000-0000-000000000000',
                'slug' => 'teste',
            ]);
            $response = $this->http($credentials)->post($this->baseUrl($credentials).'/payment_check', $payload);

            return ! in_array($response->status(), [401, 403], true) && $response->status() < 500;
        } catch (\Throwable $e) {
            Log::warning('InfinitePay: teste de conexão falhou', ['error' => mb_substr($e->getMessage(), 0, 300)]);

            return false;
        }
    }

    public static function orderNsu(string $externalId): string
    {
        return 'brasapay-'.$externalId;
    }

    /**
     * Cria o link de pagamento do pedido e devolve requires_action + redirect_url.
     *
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $consumer
     * @param  array<string, mixed>  $card
     * @return array<string, mixed>
     */
    public function createCardPayment(array $credentials, float $amount, array $consumer, string $externalId, array $card): array
    {
        if ($this->apiKey($credentials) === '') {
            throw new \RuntimeException('InfinitePay: chave da API não configurada.');
        }
        if ($amount < self::MIN_AMOUNT_BRL) {
            throw new \RuntimeException('InfinitePay: valor mínimo é R$ 1,00.');
        }

        $order = Order::with('product')->find((int) $externalId);
        $orderNsu = self::orderNsu($externalId);
        $description = trim((string) ($order?->product?->name ?? ''));
        if ($description === '') {
            $description = 'Pedido '.$externalId;
        }

        $payload = [
            'items' => [[
                'quantity' => 1,
                'price' => (int) round($amount * 100),
                'description' => mb_substr($description, 0, 255),
            ]],
            'order_nsu' => $orderNsu,
            'redirect_url' => rtrim(PublicAppUrl::base(), '/').'/checkout/infinitepay/retorno/'.$externalId,
            'webhook' => [
                'url' => GatewayWebhookUrl::forGateway('infinitepay'),
                'events' => ['paid', 'refunded', 'canceled'],
            ],
        ];
        $handle = $this->handle($credentials);
        if ($handle !== '') {
            $payload['handle'] = $handle;
        }

        $customer = array_filter([
            'name' => trim((string) ($consumer['name'] ?? '')) ?: null,
            'email' => trim((string) ($consumer['email'] ?? '')) ?: null,
            'phone_number' => self::phoneE164((string) ($consumer['phone'] ?? '')),
        ]);
        if ($customer !== []) {
            $payload['customer'] = $customer;
        }

        $response = $this->http($credentials)->post($this->baseUrl($credentials).'/links', $payload);
        if (! $response->successful()) {
            Log::warning('InfinitePay: falha ao criar link', [
                'order_id' => $externalId,
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);
            throw new \RuntimeException('InfinitePay: não foi possível criar o link de pagamento (HTTP '.$response->status().').');
        }

        $url = self::linkUrlFromResponse((array) $response->json());
        if ($url === null) {
            Log::warning('InfinitePay: resposta sem URL do link', [
                'order_id' => $externalId,
                'body' => mb_substr($response->body(), 0, 500),
            ]);
            throw new \RuntimeException('InfinitePay: resposta sem o link de pagamento.');
        }

        return [
            'transaction_id' => $orderNsu,
            'status' => 'requires_action',
            'redirect_url' => $url,
            'metadata' => [
                self::META_KEY => ['order_nsu' => $orderNsu, 'link_url' => $url],
            ],
        ];
    }

    /**
     * A documentação não mostra o JSON de resposta de /links; aceita os nomes prováveis
     * e só URLs https da InfinitePay.
     *
     * @param  array<string, mixed>  $json
     */
    public static function linkUrlFromResponse(array $json): ?string
    {
        $candidates = [];
        foreach (['url', 'link', 'checkout_url', 'payment_url', 'link_url'] as $key) {
            $candidates[] = $json[$key] ?? null;
            $candidates[] = $json['data'][$key] ?? null;
        }
        foreach ($candidates as $candidate) {
            if (! is_string($candidate) || $candidate === '') {
                continue;
            }
            $host = strtolower((string) parse_url($candidate, PHP_URL_HOST));
            if (str_starts_with($candidate, 'https://')
                && ($host === 'infinitepay.io' || str_ends_with($host, '.infinitepay.io'))) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Consulta a InfinitePay: o pagamento (order_nsu + transaction_nsu + slug) está pago
     * com pelo menos o valor esperado (em reais)?
     *
     * @param  array<string, mixed>  $credentials
     */
    public function isPaid(array $credentials, string $orderNsu, string $transactionNsu, string $slug, float $expectedAmount): bool
    {
        if ($orderNsu === '' || $transactionNsu === '' || $slug === '') {
            return false;
        }

        $payload = [
            'order_nsu' => $orderNsu,
            'transaction_nsu' => $transactionNsu,
            'slug' => $slug,
        ];
        $handle = $this->handle($credentials);
        if ($handle !== '') {
            $payload['handle'] = $handle;
        }

        try {
            $response = $this->http($credentials)->post($this->baseUrl($credentials).'/payment_check', $payload);
        } catch (\Throwable $e) {
            Log::warning('InfinitePay: payment_check falhou', ['order_nsu' => $orderNsu, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return false;
        }
        if (! $response->successful()) {
            return false;
        }

        $json = (array) $response->json();
        if (($json['success'] ?? false) !== true || ($json['paid'] ?? false) !== true) {
            return false;
        }

        // amount = valor cobrado (centavos); paid_amount pode ser maior (juros do parcelamento pagos pelo comprador).
        $expectedCents = (int) round($expectedAmount * 100);
        $amount = (int) ($json['amount'] ?? 0);

        return $amount >= $expectedCents;
    }

    /**
     * Reconfirmação usada pelo ProcessPaymentWebhook e pelo polling do checkout.
     * $transactionId = order_nsu; transaction_nsu e slug ficam no metadata do pedido, gravados
     * só depois de uma confirmação na API (webhook ou retorno do comprador).
     *
     * @param  array<string, mixed>  $credentials
     */
    public function getTransactionStatus(string $transactionId, array $credentials): ?string
    {
        $order = Order::query()->where('gateway', 'infinitepay')->where('gateway_id', $transactionId)->first();
        if ($order === null) {
            return null;
        }
        $meta = is_array($order->metadata) ? ($order->metadata[self::META_KEY] ?? []) : [];
        $transactionNsu = (string) ($meta['transaction_nsu'] ?? '');
        $slug = (string) ($meta['slug'] ?? '');
        if ($transactionNsu === '' || $slug === '') {
            return 'pending';
        }

        return $this->isPaid($credentials, $transactionId, $transactionNsu, $slug, (float) $order->amount) ? 'paid' : 'pending';
    }

    private static function phoneE164(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';
        if ($digits === '') {
            return null;
        }
        if (strlen($digits) <= 11) {
            $digits = '55'.$digits;
        }

        return '+'.$digits;
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $consumer
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    public function createPixPayment(array $credentials, float $amount, array $consumer, string $externalId, string $postbackUrl, array $options = []): array
    {
        throw new \RuntimeException('InfinitePay está habilitada no BrasaPay só para cartão.');
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @param  array<string, mixed>  $consumer
     * @return array<string, mixed>
     */
    public function createBoletoPayment(array $credentials, float $amount, array $consumer, string $externalId, string $notificationUrl): array
    {
        throw new \RuntimeException('InfinitePay não oferece boleto.');
    }
}
