<?php

namespace App\Support;

/**
 * Erro de cartão como o comprador deve ler: sem o nome da adquirente, que não diz nada a ele.
 * O texto original continua nos logs.
 */
class CheckoutCardErrorMessage
{
    private const FALLBACK = 'Não foi possível processar o pagamento. Tente novamente.';

    public static function forBuyer(\Throwable $e): string
    {
        $message = trim((string) preg_replace('/^\s*Cakto\s*:\s*/iu', '', $e->getMessage()));
        $message = trim((string) preg_replace('/\bCakto\b/iu', 'processador do cartão', $message));

        return $message === '' ? self::FALLBACK : mb_strtoupper(mb_substr($message, 0, 1)).mb_substr($message, 1);
    }
}
