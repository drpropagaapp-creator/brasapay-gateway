<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\InfinitePay\InfinitePayPaymentConfirmation;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /checkout/infinitepay/retorno/{order} — a InfinitePay devolve o comprador com
 * ?order_nsu&transaction_nsu&slug&capture_method&receipt_url. Os parâmetros não são
 * assinados: só servem para perguntar à API se o pedido foi pago.
 *
 * O pagamento normalmente acontece numa janela aberta por cima do checkout: esta página avisa
 * o checkout (postMessage, mesma origem) e fecha a janela; o checkout segue para o obrigado.
 * Sem janela (navegador bloqueou o pop-up), vai direto para a página de obrigado, que só
 * mostra o pedido a quem o criou neste navegador.
 */
class InfinitePayReturnController extends Controller
{
    public function __invoke(Request $request, int $order, InfinitePayPaymentConfirmation $confirmation): Response
    {
        $model = Order::query()->find($order);
        $thankYouUrl = route('checkout.thank-you', ['order_id' => $order]);
        $paid = false;

        if ($model !== null && $model->gateway === 'infinitepay') {
            $orderNsu = trim((string) $request->query('order_nsu', ''));
            $transactionNsu = trim((string) $request->query('transaction_nsu', ''));
            $slug = trim((string) $request->query('slug', ''));
            if ($orderNsu !== '' && hash_equals((string) $model->gateway_id, $orderNsu) && $transactionNsu !== '' && $slug !== '') {
                $paid = $confirmation->confirm($model, $transactionNsu, $slug, 'retorno', [
                    'capture_method' => $request->query('capture_method'),
                    'receipt_url' => $request->query('receipt_url'),
                ]);
            }
        }

        $urlJson = json_encode($thankYouUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        $urlHtml = e($thankYouUrl);
        $message = $paid ? 'Pagamento confirmado. Voltando para a loja…' : 'Voltando para a loja…';
        $html = <<<HTML
<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Pagamento</title>
</head>
<body style="font-family:system-ui,sans-serif;text-align:center;margin-top:35vh;color:#444">
<p>{$message}</p>
<p><a href="{$urlHtml}">Continuar</a></p>
<script>
(function () {
  var url = {$urlJson};
  try {
    if (window.opener && !window.opener.closed && window.opener.location.origin === window.location.origin) {
      window.opener.postMessage({ type: 'brasapay:infinitepay-return' }, window.location.origin);
      window.close();
      setTimeout(function () { window.location.replace(url); }, 1500);
      return;
    }
  } catch (e) {}
  window.location.replace(url);
})();
</script>
</body>
</html>
HTML;

        return response($html, 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
