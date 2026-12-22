<?php

namespace App\Services\CajuPay;

use App\Models\Withdrawal;
use App\Services\MerchantWithdrawalService;
use App\Services\WithdrawalPixReceiptService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Consulta status do payout na CajuPay e aplica paid/failed no saque local.
 */
class CajuPayWithdrawalReconcileService
{
    /**
     * Espera entre a primeira falha informada e a devolução do saldo.
     * A CajuPay já avisou "cancelled" e pagou o mesmo saque minutos depois; devolver na hora
     * libera o saldo para um segundo saque e o seller recebe em dobro.
     */
    public const REFUND_HOLD_MINUTES = 15;

    private const DEFAULT_FAILURE_REASON = 'Payout CajuPay cancelado ou falhou (reconciliação).';

    public function __construct(
        private CajuPayPayoutService $payoutService,
        private WithdrawalPixReceiptService $receiptService,
    ) {}

    /**
     * @return array{result: 'paid'|'failed'|'pending'|null, message: string, api_status: ?string}
     */
    public function reconcile(Withdrawal $withdrawal): array
    {
        if (! in_array($withdrawal->status, ['pending', 'processing'], true) || $withdrawal->payout_provider !== 'cajupay') {
            return [
                'result' => null,
                'message' => 'Saque ignorado (não está pending/processing cajupay).',
                'api_status' => null,
            ];
        }

        $externalId = trim((string) $withdrawal->payout_external_id);
        if ($externalId === '') {
            return [
                'result' => null,
                'message' => 'Saque sem payout_external_id; não é possível consultar na CajuPay.',
                'api_status' => null,
            ];
        }

        try {
            $apiStatus = $this->payoutService->getPayoutSettlementStatus($externalId, (int) $withdrawal->tenant_id);
        } catch (\Throwable $e) {
            Log::warning('CajuPayWithdrawalReconcileService: falha na consulta', [
                'withdrawal_id' => $withdrawal->id,
                'message' => $e->getMessage(),
            ]);

            $this->touchMeta($withdrawal, null, [
                'reconcile_last_error' => $e->getMessage(),
            ]);

            return [
                'result' => null,
                'message' => 'Falha ao consultar CajuPay: '.$e->getMessage(),
                'api_status' => null,
            ];
        }

        $this->touchMeta($withdrawal, $apiStatus);

        if ($apiStatus === 'paid') {
            $fresh = $withdrawal->fresh();
            $this->receiptService->enrichFromCajuPay($fresh);
            MerchantWithdrawalService::markPaid($fresh);

            return [
                'result' => 'paid',
                'message' => 'Saque marcado como pago.',
                'api_status' => $apiStatus,
            ];
        }

        if ($apiStatus === 'failed') {
            $firstSeen = $this->registerFailure($withdrawal->fresh());
            if ($firstSeen->greaterThan(now()->subMinutes(self::REFUND_HOLD_MINUTES))) {
                return [
                    'result' => 'pending',
                    'message' => 'A CajuPay informou falha. O saldo volta ao seller em até '.self::REFUND_HOLD_MINUTES.' minutos, se ela não pagar nesse tempo.',
                    'api_status' => $apiStatus,
                ];
            }

            $fresh = $withdrawal->fresh();
            $reason = trim((string) ($fresh->payout_meta['payout_failure_reason'] ?? ''));
            MerchantWithdrawalService::markFailed($fresh, $reason !== '' ? $reason : self::DEFAULT_FAILURE_REASON);

            return [
                'result' => 'failed',
                'message' => 'Saque marcado como falho e saldo devolvido.',
                'api_status' => $apiStatus,
            ];
        }

        if ($apiStatus === 'pending') {
            $this->clearFailure($withdrawal->fresh());
        }

        return [
            'result' => $apiStatus === 'pending' ? 'pending' : null,
            'message' => 'API retornou status: '.($apiStatus ?? 'null').' (esperado paid ou failed/cancelled).',
            'api_status' => $apiStatus,
        ];
    }

    /**
     * Anota a falha sem devolver o saldo. A devolução só sai em reconcile(), depois da espera
     * e com a CajuPay ainda informando falha.
     */
    public function registerFailure(Withdrawal $withdrawal, ?string $reason = null): Carbon
    {
        $meta = is_array($withdrawal->payout_meta) ? $withdrawal->payout_meta : [];
        $externalId = trim((string) $withdrawal->payout_external_id);

        // Saque reenviado tem outro id na CajuPay: a espera recomeça para o novo envio.
        if (($meta['payout_failure_external_id'] ?? null) !== $externalId) {
            unset($meta['payout_failure_first_seen_at'], $meta['payout_failure_reason']);
        }

        try {
            $firstSeen = Carbon::parse($meta['payout_failure_first_seen_at'] ?? now());
        } catch (\Throwable) {
            $firstSeen = now();
        }

        $meta['payout_failure_external_id'] = $externalId;
        $meta['payout_failure_first_seen_at'] = $firstSeen->toIso8601String();
        if ($reason !== null && trim($reason) !== '') {
            $meta['payout_failure_reason'] = trim($reason);
        }
        $withdrawal->update(['payout_meta' => $meta]);

        return $firstSeen;
    }

    private function clearFailure(Withdrawal $withdrawal): void
    {
        $meta = is_array($withdrawal->payout_meta) ? $withdrawal->payout_meta : [];
        if (! isset($meta['payout_failure_first_seen_at'])) {
            return;
        }
        unset($meta['payout_failure_external_id'], $meta['payout_failure_first_seen_at'], $meta['payout_failure_reason']);
        $withdrawal->update(['payout_meta' => $meta]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function touchMeta(Withdrawal $withdrawal, ?string $apiStatus, array $extra = []): void
    {
        $meta = is_array($withdrawal->payout_meta) ? $withdrawal->payout_meta : [];
        $meta['reconcile_last_at'] = now()->toIso8601String();
        $meta['reconcile_last_api_status'] = $apiStatus;
        foreach ($extra as $key => $value) {
            $meta[$key] = $value;
        }
        $withdrawal->update(['payout_meta' => $meta]);
    }
}
