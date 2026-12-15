<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Services\InfinitePay\InfinitePayPaymentConfirmation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /webhooks/gateways/infinitepay — aviso SEM assinatura da InfinitePay
 * ({ invoice_slug, transaction_nsu, order_nsu, amount, paid_amount, capture_method, receipt_url, ... }).
 *
 * Nunca libera nada por conta do aviso: confirma na API (/payment_check) antes.
 * Pedido desconhecido ou pagamento não confirmado → 200 ignored (não faz a InfinitePay
 * reenviar à toa nem revela se o pedido existe).
 */
class InfinitePayWebhookController extends Controller
{
    public function handle(Request $request, InfinitePayPaymentConfirmation $confirmation): JsonResponse
    {
        $orderNsu = trim((string) $request->input('order_nsu', ''));
        $transactionNsu = trim((string) $request->input('transaction_nsu', ''));
        $slug = trim((string) ($request->input('invoice_slug') ?? $request->input('slug', '')));

        if ($orderNsu === '' || $transactionNsu === '' || $slug === '') {
            return response()->json(['received' => true, 'ignored' => true]);
        }

        $order = $confirmation->findOrder($orderNsu);
        if ($order === null) {
            return response()->json(['received' => true, 'ignored' => true]);
        }

        $confirmed = $confirmation->confirm($order, $transactionNsu, $slug, 'webhook', [
            'capture_method' => $request->input('capture_method'),
            'receipt_url' => $request->input('receipt_url'),
            'installments' => $request->input('installments'),
        ]);

        return response()->json(['received' => true, 'ignored' => ! $confirmed]);
    }
}
