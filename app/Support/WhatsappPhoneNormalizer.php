<?php

namespace App\Support;

/**
 * Normaliza WhatsApp para dígitos E.164 (sem "+").
 * Sem DDI explícito, assume Brasil (55) para 10–11 dígitos — UX atual.
 */
final class WhatsappPhoneNormalizer
{
    /**
     * @return non-empty-string|null
     */
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        $explicitIntl = str_starts_with($trimmed, '+')
            || (bool) preg_match('/^\s*00\d/', $trimmed);

        $digits = preg_replace('/\D+/', '', $trimmed);
        if (! is_string($digits) || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
            $explicitIntl = true;
        }

        $len = strlen($digits);
        if ($len < 8 || $len > 15) {
            return null;
        }

        // +DDI / 00DDI: mantém o E.164 informado, sem o 0 de discagem nacional.
        if ($explicitIntl) {
            return self::stripTrunkZero($digits);
        }

        // Brasil com DDI.
        if (str_starts_with($digits, '55') && $len >= 12 && $len <= 13) {
            return $digits;
        }

        // Local BR (DDD + número) sem DDI → prefixa 55.
        // Celular BR tem 11 dígitos com o 3º = 9; fixo BR tem 10 com o 3º entre 2 e 8.
        // Fora disso é número internacional gravado sem "+" (ex.: EUA "18575551233").
        if ($len === 11) {
            return $digits[2] === '9' ? '55'.$digits : $digits;
        }
        if ($len === 10) {
            return ($digits[2] >= '2' && $digits[2] <= '8') ? '55'.$digits : $digits;
        }

        // Já veio com DDI internacional (12–15 dígitos, fora do padrão BR 55+12/13).
        if ($len >= 12 && $len <= 15) {
            return self::stripTrunkZero($digits);
        }

        return null;
    }

    /**
     * DDIs de países onde, dentro do país, se disca um "0" antes do número (Reino Unido 07…,
     * Holanda 06…). Em formato internacional esse 0 não existe e o WhatsApp recusa o número.
     * Itália (39) fica de fora: lá o 0 faz parte do número fixo. Mesma lista do checkout
     * (resources/js/lib/phoneCountries.js).
     */
    private const TRUNK_ZERO_CODES = [
        '20', '27', '31', '32', '33', '40', '41', '43', '44', '46', '49', '51', '54', '58', '61', '62',
        '63', '64', '66', '81', '82', '84', '86', '90', '91', '92', '94', '212', '233', '234', '254',
        '353', '358', '380', '591', '593', '595', '598', '880', '972',
    ];

    /**
     * "4407911123456" → "447911123456". DDIs não se sobrepõem (nenhum é começo de outro),
     * então começar com DDI + "0" identifica o país sem ambiguidade.
     */
    private static function stripTrunkZero(string $digits): string
    {
        foreach (self::TRUNK_ZERO_CODES as $code) {
            if (str_starts_with($digits, $code.'0') && strlen($digits) - 1 >= 8) {
                return $code.substr($digits, strlen($code) + 1);
            }
        }

        return $digits;
    }
}
