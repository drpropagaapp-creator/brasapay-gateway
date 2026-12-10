<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\InfinitePay\InfinitePayPaymentConfirmation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * GET /checkout/infinitepay/retorno/{order} — a InfinitePay devolve o comprador com
 * ?order_nsu&transaction_nsu&slug&capture_method&receipt_url. Os parâmetros não são
 * assinados: só servem para perguntar à API se o pedido foi pago. Depois segue para a
 * página de obrigado (que só mostra o pedido a quem o criou neste navegador).
 */
class InfinitePayReturnController extends Controller
{
    public function __invoke(Request $request, int $order, InfinitePayPaymentConfirmation $confirmation): RedirectResponse
    {
        $model = Order::query()->find($order);
        $thankYou = redirect()->route('checkout.thank-you', ['order_id' => $order]);
        if ($model === null || $model->gateway !== 'infinitepay') {
            return $thankYou;
        }

        $orderNsu = trim((string) $request->query('order_nsu', ''));
        $transactionNsu = trim((string) $request->query('transaction_nsu', ''));
        $slug = trim((string) $request->query('slug', ''));
        if ($orderNsu !== '' && hash_equals((string) $model->gateway_id, $orderNsu) && $transactionNsu !== '' && $slug !== '') {
            $confirmation->confirm($model, $transactionNsu, $slug, 'retorno', [
                'capture_method' => $request->query('capture_method'),
                'receipt_url' => $request->query('receipt_url'),
            ]);
        }

        return $thankYou;
    }
}
