<?php

namespace App\Services\Payout;

use App\Models\User;
use App\Support\BrazilianDocumentDigits;

/**
 * Valida e normaliza destino PIX para saque (painel, API e auto-payout).
 */
class PayoutDestinationValidator
{
    /** @var list<string> */
    public const CAJUPAY_PIX_KEY_TYPES = ['cpf', 'cnpj', 'email', 'phone', 'evp'];

    /** @var list<string> */
    public const API_PIX_KEY_TYPES = ['cpf', 'cnpj', 'email', 'phone', 'evp', 'random'];

    /**
     * Normaliza tipo de chave da API (random → evp).
     */
    public static function normalizePixKeyType(string $pixKeyType): string
    {
        $type = strtolower(trim($pixKeyType));

        return $type === 'random' ? 'evp' : $type;
    }

    /**
     * Coloca a chave no formato aceito pelo DICT/adquirente (mesmas regras do cadastro no painel):
     * CPF/CNPJ e telefone só com dígitos; e-mail e EVP em minúsculas. Sem isso, chaves enviadas
     * pela API com máscara ("123.456.789-09", "(11) 99999-9999") são recusadas pelo adquirente.
     */
    public static function normalizePixKey(string $pixKeyType, string $pixKey): string
    {
        $key = trim($pixKey);

        return match (self::normalizePixKeyType($pixKeyType)) {
            'cpf', 'cnpj', 'phone' => BrazilianDocumentDigits::onlyDigits($key),
            'email', 'evp' => strtolower($key),
            default => $key,
        };
    }

    /**
     * Resolve CPF/CNPJ do titular para Cajupay (auto-derive em chaves cpf/cnpj).
     * Em chaves cpf/cnpj o titular é sempre o próprio documento da chave (regra da CajuPay).
     */
    public static function resolveOwnerDocument(string $pixKeyType, string $pixKey, ?string $keyOwnerDocument): ?string
    {
        $type = self::normalizePixKeyType($pixKeyType);

        if (in_array($type, ['cpf', 'cnpj'], true)) {
            $fromKey = BrazilianDocumentDigits::onlyDigits($pixKey);
            if ($fromKey !== '' && BrazilianDocumentDigits::isValidCpfOrCnpjLength($fromKey)) {
                return $fromKey;
            }
        }

        $doc = BrazilianDocumentDigits::onlyDigits((string) $keyOwnerDocument);
        if ($doc !== '' && BrazilianDocumentDigits::isValidCpfOrCnpjLength($doc)) {
            return $doc;
        }

        return null;
    }

    /**
     * Valida payload de PUT /payout-destination para o gateway ativo.
     *
     * @param  array{pix_key: string, pix_key_type: string, key_owner_document?: string|null}  $input
     * @return array{ok: true, pix_key: string, pix_key_type: string, key_owner_document: string}|array{ok: false, field: string, message: string}
     */
    public static function validateForUpdate(array $input, ?string $gatewaySlug = null): array
    {
        $slug = $gatewaySlug ?? PlatformPayoutGateway::activeSlug();
        $pixKey = trim((string) ($input['pix_key'] ?? ''));
        $pixKeyType = strtolower(trim((string) ($input['pix_key_type'] ?? '')));

        if ($pixKey === '') {
            return ['ok' => false, 'field' => 'pix_key', 'message' => 'Informe a chave PIX.'];
        }

        if ($slug === null) {
            return ['ok' => false, 'field' => 'pix_key', 'message' => 'Saque automático não configurado na plataforma.'];
        }

        if ($slug === 'cajupay' || $slug === 'versell') {
            if (! in_array($pixKeyType, self::API_PIX_KEY_TYPES, true)) {
                return ['ok' => false, 'field' => 'pix_key_type', 'message' => 'Tipo de chave PIX inválido.'];
            }

            $normalizedType = self::normalizePixKeyType($pixKeyType);
            if (! in_array($normalizedType, self::CAJUPAY_PIX_KEY_TYPES, true)) {
                return ['ok' => false, 'field' => 'pix_key_type', 'message' => 'Tipo de chave PIX inválido.'];
            }

            $pixKey = self::normalizePixKey($normalizedType, $pixKey);
            $keyError = self::keyFormatError($normalizedType, $pixKey);
            if ($keyError !== null) {
                return ['ok' => false, 'field' => 'pix_key', 'message' => $keyError];
            }

            $ownerDoc = self::resolveOwnerDocument(
                $pixKeyType,
                $pixKey,
                $input['key_owner_document'] ?? null
            );

            if ($ownerDoc === null) {
                $needsExplicit = in_array($normalizedType, ['email', 'phone', 'evp'], true);

                return [
                    'ok' => false,
                    'field' => 'key_owner_document',
                    'message' => $needsExplicit
                        ? 'Informe o CPF ou CNPJ do titular da chave PIX em key_owner_document.'
                        : 'CPF ou CNPJ do titular inválido.',
                ];
            }

            return [
                'ok' => true,
                'pix_key' => $pixKey,
                'pix_key_type' => $normalizedType,
                'key_owner_document' => $ownerDoc,
            ];
        }

        if ($slug === 'pushinpay') {
            if (! in_array($pixKeyType, ['cpf', 'cnpj'], true)) {
                return ['ok' => false, 'field' => 'pix_key_type', 'message' => 'A Pushin Pay só aceita chave PIX do tipo CPF ou CNPJ.'];
            }

            $digits = BrazilianDocumentDigits::onlyDigits($pixKey);
            if (! BrazilianDocumentDigits::isValidCpfOrCnpjLength($digits)) {
                return ['ok' => false, 'field' => 'pix_key', 'message' => 'Informe um CPF ou CNPJ válido como chave PIX.'];
            }

            return [
                'ok' => true,
                'pix_key' => $digits,
                'pix_key_type' => $pixKeyType,
                'key_owner_document' => $digits,
            ];
        }

        if (in_array($slug, ['spacepag', 'woovi', 'bspay', 'assetpay', 'onlyup', 'xflow', 'okto', 'xpag'], true)) {
            if (! in_array($pixKeyType, ['cpf', 'cnpj', 'email', 'phone', 'evp', 'random'], true)) {
                return ['ok' => false, 'field' => 'pix_key_type', 'message' => 'Tipo de chave PIX inválido.'];
            }

            return [
                'ok' => true,
                'pix_key' => $pixKey,
                'pix_key_type' => self::normalizePixKeyType($pixKeyType),
                'key_owner_document' => BrazilianDocumentDigits::onlyDigits((string) ($input['key_owner_document'] ?? '')),
            ];
        }

        return ['ok' => false, 'field' => 'pix_key', 'message' => 'Saque automático não configurado na plataforma.'];
    }

    /**
     * Verifica se o infoprodutor tem destino PIX completo para saque.
     *
     * @return array{ok: true}|array{ok: false, message: string}
     */
    public static function assertReadyForWithdrawal(User $owner, ?string $gatewaySlug = null): array
    {
        $slug = $gatewaySlug ?? PlatformPayoutGateway::activeSlugForTenant((int) ($owner->tenant_id ?? $owner->id));
        if ($slug === null) {
            return [
                'ok' => false,
                'message' => 'Saque automático não disponível. Configure o destino PIX ou contate o suporte.',
            ];
        }

        $settings = is_array($owner->payout_settings) ? $owner->payout_settings : [];

        if ($slug === 'cajupay' || $slug === 'versell') {
            $pixKey = PayoutUserSettings::cajuPixKey($settings);
            $pixKeyType = PayoutUserSettings::cajuPixKeyType($settings);
            $ownerDoc = PayoutUserSettings::cajuPixOwnerDocument($settings);

            if ($pixKey === '' || $pixKeyType === '') {
                return [
                    'ok' => false,
                    'message' => 'Configure a chave PIX de destino com PUT /payout-destination antes de solicitar saque.',
                ];
            }

            if ($ownerDoc === '') {
                $derived = self::resolveOwnerDocument($pixKeyType, $pixKey, null);
                if ($derived === null) {
                    return [
                        'ok' => false,
                        'message' => 'Configure a chave PIX de destino com PUT /payout-destination (incluindo CPF/CNPJ do titular).',
                    ];
                }
            }

            if (! in_array(self::normalizePixKeyType($pixKeyType), self::CAJUPAY_PIX_KEY_TYPES, true)) {
                return [
                    'ok' => false,
                    'message' => 'Tipo de chave PIX de destino inválido. Atualize com PUT /payout-destination.',
                ];
            }

            return ['ok' => true];
        }

        if ($slug === 'pushinpay') {
            $pixKey = PayoutUserSettings::pixKey($settings);
            $pixKeyType = strtolower(PayoutUserSettings::pixKeyType($settings));
            if ($pixKey === '' || ! in_array($pixKeyType, ['cpf', 'cnpj'], true)) {
                return [
                    'ok' => false,
                    'message' => 'Configure a chave PIX de destino (CPF ou CNPJ) com PUT /payout-destination antes de solicitar saque.',
                ];
            }

            $digits = BrazilianDocumentDigits::onlyDigits($pixKey);
            if (! BrazilianDocumentDigits::isValidCpfOrCnpjLength($digits)) {
                return [
                    'ok' => false,
                    'message' => 'A chave PIX de destino precisa ser um CPF ou CNPJ válido.',
                ];
            }

            return ['ok' => true];
        }

        if (in_array($slug, ['spacepag', 'woovi', 'bspay', 'assetpay', 'onlyup', 'xflow', 'okto', 'xpag'], true)) {
            $pixKey = PayoutUserSettings::pixKey($settings);
            if ($pixKey === '') {
                return [
                    'ok' => false,
                    'message' => 'Configure a chave PIX de destino com PUT /payout-destination antes de solicitar saque.',
                ];
            }

            return ['ok' => true];
        }

        return [
            'ok' => false,
            'message' => 'Saque automático não disponível para esta conta.',
        ];
    }

    /**
     * Recusa chaves que claramente não batem com o tipo, com mensagem clara (antes de ir ao adquirente).
     * Recebe a chave já normalizada.
     */
    private static function keyFormatError(string $normalizedType, string $pixKey): ?string
    {
        $len = strlen($pixKey);

        return match ($normalizedType) {
            'cpf' => $len === 11 ? null : 'Chave PIX do tipo cpf deve ter 11 dígitos.',
            'cnpj' => $len === 14 ? null : 'Chave PIX do tipo cnpj deve ter 14 dígitos.',
            'phone' => ($len >= 10 && $len <= 13) ? null : 'Chave PIX do tipo phone deve ter DDD + número (ex.: 11999999999).',
            'email' => str_contains($pixKey, '@') ? null : 'Chave PIX do tipo email inválida.',
            default => $pixKey === '' ? 'Informe a chave PIX.' : null,
        };
    }

    public static function maskDocument(string $digits): string
    {
        $len = strlen($digits);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - 4).substr($digits, -4);
    }
}
