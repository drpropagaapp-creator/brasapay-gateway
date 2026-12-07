<?php

namespace App\Support;

use App\Models\GatewayCredential;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Verificação de webhooks inbound de gateways (fail-closed sem webhook_secret).
 */
final class GatewayInboundWebhookAuth
{
    /**
     * HMAC SHA-256 no corpo (header sha256=... ou valor bruto).
     */
    public static function verifyHmacSha256Body(Request $request, string $gatewaySlug, ?int $tenantId, string ...$headerNames): bool
    {
        $secret = self::webhookSecret($gatewaySlug, $tenantId);
        if ($secret === null) {
            Log::warning('GatewayInboundWebhookAuth: webhook_secret não configurado', [
                'gateway' => $gatewaySlug,
                'tenant_id' => $tenantId,
            ]);

            return false;
        }

        $signature = null;
        foreach ($headerNames as $name) {
            $v = $request->header($name);
            if (is_string($v) && $v !== '') {
                $signature = $v;
                break;
            }
        }
        if ($signature === null) {
            return false;
        }

        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        $alt = hash_hmac('sha256', $request->getContent(), $secret);

        return hash_equals($expected, $signature) || hash_equals($alt, $signature);
    }

    /**
     * Asaas: authToken configurado no webhook, enviado no header asaas-access-token.
     */
    public static function verifyAsaas(Request $request, ?int $tenantId): bool
    {
        $secret = self::webhookSecret('asaas', $tenantId);
        if ($secret === null) {
            Log::warning('GatewayInboundWebhookAuth: webhook_secret não configurado', [
                'gateway' => 'asaas',
                'tenant_id' => $tenantId,
            ]);

            return false;
        }

        $token = $request->header('asaas-access-token') ?? $request->header('Asaas-Access-Token');
        if (! is_string($token) || $token === '') {
            return false;
        }

        return hash_equals($secret, $token);
    }

    /**
     * OpenPix/Woovi: Authorization header com valor igual ao webhook_secret ou HMAC.
     */
    public static function verifyWoovi(Request $request, ?int $tenantId): bool
    {
        $secret = self::webhookSecret('woovi', $tenantId);
        if ($secret === null) {
            Log::warning('GatewayInboundWebhookAuth: woovi webhook_secret não configurado', [
                'tenant_id' => $tenantId,
            ]);

            return false;
        }

        $auth = $request->header('Authorization');
        if (is_string($auth) && $auth !== '') {
            $token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : $auth;
            if (hash_equals($secret, trim($token))) {
                return true;
            }
        }

        $signature = $request->header('X-OpenPix-Signature') ?? $request->header('X-Webhook-Signature');
        if (is_string($signature) && $signature !== '') {
            $expected = hash_hmac('sha256', $request->getContent(), $secret);

            return hash_equals($expected, $signature) || hash_equals($secret, $signature);
        }

        return false;
    }

    /**
     * BSPay: HMAC SHA-256 do raw body em X-Webhook-Signature / X-BSPay-Signature + timestamp ±300s.
     */
    public static function verifyBspay(Request $request, ?int $tenantId): bool
    {
        $secret = self::webhookSecret('bspay', $tenantId);
        $signature = $request->header('X-Webhook-Signature') ?: $request->header('X-BSPay-Signature');
        $hasSignature = is_string($signature) && $signature !== '';

        // Cashin BSPay não usa HMAC inbound. Só valida se ainda houver secret legado e header.
        if ($secret === null || ! $hasSignature) {
            return true;
        }

        $timestamp = $request->header('X-Webhook-Timestamp') ?: $request->header('X-BSPay-Timestamp');
        if (! is_string($timestamp) || ! ctype_digit($timestamp)) {
            return false;
        }
        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        $given = strtolower(trim($signature));
        if (str_starts_with($given, 'sha256=')) {
            $given = substr($given, 7);
        }

        return hash_equals($expected, $given);
    }

    /**
     * BSPay para eventos que mexem em dinheiro sem reconsulta na API (MED/chargeback e saques):
     * exige secret configurado e assinatura válida. Sem isso, falha fechada: em 2026-12 o
     * webhook sem assinatura foi bombardeado com cashin/cashout forjados.
     */
    public static function verifyBspaySigned(Request $request, ?int $tenantId): bool
    {
        $secret = self::webhookSecret('bspay', $tenantId);
        $signature = $request->header('X-Webhook-Signature') ?: $request->header('X-BSPay-Signature');
        if ($secret === null || ! is_string($signature) || $signature === '') {
            return false;
        }

        return self::verifyBspay($request, $tenantId);
    }

    /**
     * AssetPay (Oceanfy): webhooks do painel trazem X-Oceanfy-Signature = "sha256=" +
     * HMAC-SHA256("{X-Oceanfy-Timestamp}.{corpo bruto}") com a chave de assinatura do webhook.
     * Postbacks por postbackUrl não são assinados: são aceitos, e o controller SEMPRE
     * reconsulta a API (cobrança, transferência ou infração) antes de mudar qualquer coisa.
     * Com chave configurada e assinatura presente, falha fechada se inválida ou velha.
     */
    public static function verifyAssetPay(Request $request, ?int $tenantId): bool
    {
        $secret = self::webhookSecret('assetpay', $tenantId);
        $signature = $request->header('X-Oceanfy-Signature');
        $hasSignature = is_string($signature) && $signature !== '';

        if ($secret === null || ! $hasSignature) {
            return true;
        }

        $timestamp = trim((string) $request->header('X-Oceanfy-Timestamp', ''));
        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 900) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$request->getContent(), $secret);
        $given = strtolower(trim($signature));
        if (str_starts_with($given, 'sha256=')) {
            $given = substr($given, 7);
        }

        return hash_equals($expected, $given);
    }

    /**
     * Reven: X-Signature = HMAC-SHA256 do corpo com o whsec_ do painel.
     *
     * Fail-open deliberado quando o header está ausente: os postbacks por
     * callbackUrl (enviados em cada cobrança) podem vir sem assinatura, e
     * rejeitá-los quebraria a confirmação instantânea. A integridade é
     * garantida por controle compensatório: ProcessPaymentWebhook SEMPRE
     * reconsulta a API da Reven antes de liberar o pedido (coberto por teste).
     * Quando presente, a assinatura é validada e falha fechada se inválida.
     */
    public static function verifyReven(Request $request, ?int $tenantId): bool
    {
        $secret = self::webhookSecret('reven', $tenantId);
        $signature = $request->header('X-Signature') ?: $request->header('X-Webhook-Signature');
        $hasSignature = is_string($signature) && $signature !== '';

        if ($secret === null) {
            return true;
        }
        if (! $hasSignature) {
            // Visibilidade para futuramente falhar fechado, se confirmarmos que
            // todos os callbacks da Reven são assinados (doc §4.1).
            Log::info('GatewayInboundWebhookAuth: webhook Reven sem X-Signature (secret configurado); aceito com reconfirmação obrigatória na API.', [
                'tenant_id' => $tenantId,
            ]);

            return true;
        }

        $expected = hash_hmac('sha256', $request->getContent(), $secret);
        $given = strtolower(trim($signature));
        if (str_starts_with($given, 'sha256=')) {
            $given = substr($given, 7);
        }

        return hash_equals($expected, $given);
    }

    public static function webhookSecret(string $gatewaySlug, ?int $tenantId): ?string
    {
        $credential = GatewayCredential::resolveForPayment($tenantId, $gatewaySlug);
        if (! $credential) {
            return null;
        }
        $credentials = $credential->getDecryptedCredentials();
        $secret = $credentials['webhook_secret'] ?? null;
        if (! is_string($secret) || trim($secret) === '') {
            return null;
        }

        return trim($secret);
    }
}
