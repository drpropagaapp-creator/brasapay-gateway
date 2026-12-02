<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\GatewayCredential;
use App\Models\Order;
use App\Support\PaymentWebhookDispatcher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * POST /webhooks/gateways/cakto — corpo { secret, event, data }.
 *
 * Origem: X-Cakto-Signature = v1=HMAC-SHA256(secret, "{X-Cakto-Timestamp}.{corpo cru}").
 * Pagamento e reembolso são sempre reconferidos na API (GET /public_api/orders/{id}/)
 * pelo ProcessPaymentWebhook; contestação (chargeback/MED) só com assinatura válida.
 *
 * @see https://docs.cakto.com.br/conceitos/webhooks
 */
class CaktoWebhookController extends Controller
{
    private const SLUG = 'cakto';

    private const TOLERANCE_SECONDS = 300;

    public function handle(Request $request): JsonResponse
    {
        $payload = $request->json()->all();
        $event = strtolower(trim((string) ($payload['event'] ?? '')));
        $data = $payload['data'] ?? null;
        // Webhook V2 manda data como lista (pedido principal + order bumps); o BrasaPay usa só um item.
        if (is_array($data) && array_is_list($data)) {
            $data = $data[0] ?? null;
        }
        if (! is_array($data)) {
            return response()->json(['received' => true, 'ignored' => true]);
        }

        $caktoOrderId = trim((string) ($data['id'] ?? ''));
        if ($caktoOrderId === '') {
            return response()->json(['received' => true, 'ignored' => true]);
        }

        $order = Order::query()->where('gateway', self::SLUG)->where('gateway_id', $caktoOrderId)->first();
        $hostedCallback = '';
        if (! $order) {
            // Pagamento pela página da Cakto (Apple Pay, Google Pay, PicPay): o pedido BrasaPay
            // vem pelo token ?callback= que o BrasaPay pôs no link.
            $hostedCallback = trim((string) ($data['callback'] ?? ''));
            if ($hostedCallback !== '') {
                $candidate = \App\Http\Controllers\CheckoutController::findCaktoHostedOrderByCallback($hostedCallback);
                $candidateMeta = $candidate && is_array($candidate->metadata) ? $candidate->metadata : [];
                if ($candidate && ! empty($candidateMeta['cakto_hosted']) && trim((string) $candidate->gateway_id) === '') {
                    $order = $candidate;
                }
            }
        }
        if (! $order) {
            // Vendas feitas direto no checkout da Cakto (fora do BrasaPay) também chegam aqui.
            return response()->json(['received' => true, 'ignored' => true]);
        }

        $credential = GatewayCredential::resolveForPayment($order->tenant_id, self::SLUG);
        $secret = $credential ? trim((string) ($credential->getDecryptedCredentials()['webhook_secret'] ?? '')) : '';
        $signed = false;
        if ($secret !== '') {
            if (! self::verifySignature(
                $request->getContent(),
                (string) $request->header('X-Cakto-Timestamp', ''),
                (string) $request->header('X-Cakto-Signature', ''),
                $secret
            )) {
                Log::warning('CaktoWebhook: assinatura inválida', ['order_id' => $order->id, 'event' => $event]);

                return response()->json(['message' => 'Unauthorized'], 401);
            }
            $signed = true;
        }

        $status = strtolower(trim((string) ($data['status'] ?? '')));

        if ($hostedCallback !== '') {
            // Pedido da página da Cakto ainda sem id: só um pagamento aprovado, conferido na API, liga os dois.
            if (! ($event === 'purchase_approved' || $status === 'paid')) {
                return response()->json(['received' => true, 'ignored' => true]);
            }
            $bound = $credential ? $this->bindHostedOrder($order, $caktoOrderId, $hostedCallback, $credential->getDecryptedCredentials()) : false;
            if (! $bound) {
                // 5xx: a Cakto não reenvia respostas 4xx; a conferência pode ter falhado só por instabilidade.
                return response()->json(['message' => 'Payment not confirmed'], 503);
            }
        }

        if ($event === 'purchase_approved' || $status === 'paid') {
            PaymentWebhookDispatcher::dispatch(self::SLUG, $caktoOrderId, 'order.paid', 'paid', $payload);

            return response()->json(['received' => true]);
        }

        if ($event === 'refund' || $status === 'refunded') {
            PaymentWebhookDispatcher::dispatch(self::SLUG, $caktoOrderId, 'order.refunded', 'refunded', $payload);

            return response()->json(['received' => true]);
        }

        if ($signed && ($event === 'chargeback' || $status === 'chargedback')) {
            PaymentWebhookDispatcher::dispatch(self::SLUG, $caktoOrderId, 'order.disputed', 'chargeback', $payload);

            return response()->json(['received' => true]);
        }

        if ($event === 'purchase_refused' || in_array($status, ['refused', 'declined', 'canceled', 'cancelled'], true)) {
            PaymentWebhookDispatcher::dispatch(self::SLUG, $caktoOrderId, 'order.rejected', 'rejected', $payload);

            return response()->json(['received' => true]);
        }

        return response()->json(['received' => true, 'ignored' => true]);
    }

    /**
     * Confere na API da Cakto que o pedido dela foi pago, é desta oferta e deste callback,
     * e então grava o id da Cakto no pedido BrasaPay (e a forma de pagamento que o comprador usou).
     *
     * @param  array<string, mixed>  $credentials
     */
    private function bindHostedOrder(Order $order, string $caktoOrderId, string $callback, array $credentials): bool
    {
        $api = app(\App\Gateways\Cakto\CaktoDriver::class)->getOrder($caktoOrderId, $credentials);
        if ($api === null) {
            Log::warning('CaktoWebhook: pedido da página da Cakto não conferido na API', ['order_id' => $order->id, 'cakto_order_id' => $caktoOrderId]);

            return false;
        }

        $meta = is_array($order->metadata) ? $order->metadata : [];
        $apiStatus = \App\Gateways\Cakto\CaktoDriver::mapOrderStatus((string) ($api['status'] ?? ''));
        $apiCallback = array_key_exists('callback', $api) ? trim((string) $api['callback']) : null;
        $apiOffer = $api['offer'] ?? null;
        $apiOfferId = is_array($apiOffer) ? trim((string) ($apiOffer['id'] ?? '')) : trim((string) $apiOffer);
        $expectedOffer = trim((string) ($meta['cakto_offer_id'] ?? ''));

        $offerOk = $apiOfferId !== '' && $expectedOffer !== '' && hash_equals($expectedOffer, $apiOfferId);
        if (! $offerOk && $apiOfferId === '') {
            // Sem oferta na resposta: aceita pelo valor em reais (nunca menor que o cobrado).
            $currency = strtoupper(trim((string) ($api['currency'] ?? 'BRL')));
            $base = (float) ($api['baseAmount'] ?? $api['amount'] ?? 0);
            $offerOk = $currency === 'BRL' && $base + 0.01 >= (float) ($meta['cakto_expected_amount'] ?? PHP_FLOAT_MAX);
        }
        $alreadyUsed = Order::query()->where('gateway', self::SLUG)->where('gateway_id', $caktoOrderId)->where('id', '!=', $order->id)->exists();

        if ($apiStatus !== 'paid' || ! $offerOk || ($apiCallback !== null && $apiCallback !== $callback) || $alreadyUsed) {
            Log::warning('CaktoWebhook: pagamento da página da Cakto recusado na conferência', [
                'order_id' => $order->id,
                'cakto_order_id' => $caktoOrderId,
                'api_status' => $api['status'] ?? null,
                'offer_ok' => $offerOk,
                'callback_ok' => $apiCallback === null || $apiCallback === $callback,
                'already_used' => $alreadyUsed,
            ]);

            return false;
        }

        $caktoMethod = (string) ($api['paymentMethod'] ?? '');
        $order->update([
            'gateway_id' => $caktoOrderId,
            'payment_method' => \App\Gateways\Cakto\CaktoDriver::orderPaymentMethodFor($caktoMethod),
            'metadata' => array_merge($meta, array_filter([
                'cakto_order_id' => $caktoOrderId,
                'cakto_ref_id' => (string) ($api['refId'] ?? ''),
                'cakto_payment_method' => $caktoMethod,
                'cakto_currency' => (string) ($api['currency'] ?? ''),
            ], fn ($v) => $v !== '')),
        ]);

        return true;
    }

    public static function verifySignature(string $rawBody, string $timestamp, string $signatureHeader, string $secret, ?int $now = null): bool
    {
        if ($timestamp === '' || ! ctype_digit($timestamp) || $signatureHeader === '') {
            return false;
        }
        $now ??= time();
        if (abs($now - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }
        $expected = 'v1='.hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
        foreach (explode(',', $signatureHeader) as $candidate) {
            if (hash_equals($expected, trim($candidate))) {
                return true;
            }
        }

        return false;
    }
}
