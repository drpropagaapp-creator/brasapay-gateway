<?php

namespace App\Services\InfinitePay;

use App\Gateways\InfinitePay\InfinitePayDriver;
use App\Models\Order;
use App\Support\GatewayPaymentCredentials;
use App\Support\PaymentWebhookDispatcher;
use Illuminate\Support\Facades\Log;

/**
 * Webhook e retorno da InfinitePay chegam sem assinatura: transaction_nsu e slug só são
 * gravados no pedido, e o pagamento só é liberado, depois que POST /payment_check confirma
 * paid=true para este order_nsu com o valor do pedido.
 */
final class InfinitePayPaymentConfirmation
{
    public function __construct(private readonly InfinitePayDriver $driver) {}

    public function findOrder(string $orderNsu): ?Order
    {
        if ($orderNsu === '') {
            return null;
        }

        return Order::query()->where('gateway', 'infinitepay')->where('gateway_id', $orderNsu)->first();
    }

    /**
     * @param  array<string, mixed>  $extra  campos informativos (capture_method, receipt_url, installments)
     */
    public function confirm(Order $order, string $transactionNsu, string $slug, string $source, array $extra = []): bool
    {
        if ($order->gateway !== 'infinitepay' || (string) $order->gateway_id === '') {
            return false;
        }
        if ($order->status === 'completed') {
            return true;
        }

        $credentials = GatewayPaymentCredentials::resolve($order->tenant_id, 'infinitepay', $order);
        if ($credentials === null) {
            Log::warning('InfinitePay: sem credencial para confirmar pagamento', ['order_id' => $order->id]);

            return false;
        }

        $orderNsu = (string) $order->gateway_id;
        if (! $this->driver->isPaid($credentials, $orderNsu, $transactionNsu, $slug, (float) $order->amount)) {
            Log::info('InfinitePay: aviso de pagamento não confirmado na API', [
                'order_id' => $order->id,
                'source' => $source,
            ]);

            return false;
        }

        $metadata = is_array($order->metadata) ? $order->metadata : [];
        $metadata[InfinitePayDriver::META_KEY] = array_merge(
            is_array($metadata[InfinitePayDriver::META_KEY] ?? null) ? $metadata[InfinitePayDriver::META_KEY] : [],
            array_filter([
                'order_nsu' => $orderNsu,
                'transaction_nsu' => $transactionNsu,
                'slug' => $slug,
                'capture_method' => isset($extra['capture_method']) ? (string) $extra['capture_method'] : null,
                'receipt_url' => isset($extra['receipt_url']) ? (string) $extra['receipt_url'] : null,
                'installments' => isset($extra['installments']) ? (int) $extra['installments'] : null,
                'confirmed_via' => $source,
            ], fn ($v) => $v !== null && $v !== '')
        );
        $order->forceFill(['metadata' => $metadata])->save();

        PaymentWebhookDispatcher::dispatch(
            'infinitepay',
            $orderNsu,
            'order.paid',
            'paid',
            ['webhook_source' => 'infinitepay_'.$source, 'transaction_nsu' => $transactionNsu, 'slug' => $slug]
        );

        return true;
    }
}
