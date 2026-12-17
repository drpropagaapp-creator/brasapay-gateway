<?php

namespace App\Services\Api;

use App\Jobs\ProcessWithdrawalPayoutJob;
use App\Models\User;
use App\Models\Withdrawal;
use App\Services\EffectiveMerchantFees;
use App\Services\MerchantOperationalGuard;
use App\Services\MerchantWithdrawalService;
use App\Services\Payout\PayoutDestinationValidator;
use App\Services\Payout\WithdrawalPayoutDestination;
use App\Services\Withdrawal\WithdrawalPolicyService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class ApiWithdrawalService
{
    public function __construct(
        private ApiWithdrawalWebhookService $webhookService,
    ) {}

    /**
     * @param  array{pix_key: string, pix_key_type: string, key_owner_document?: string|null}|null  $destination
     *
     * @throws ValidationException
     */
    public function createWithdrawal(
        User $owner,
        float $amount,
        string $bucket,
        int $apiApplicationId,
        ?int $apiKeyId = null,
        ?string $notes = null,
        ?array $destination = null,
    ): Withdrawal {
        $this->assertVelocityLimits((int) $owner->tenant_id);

        if ($destination === null) {
            throw ValidationException::withMessages([
                'pix_key' => 'Informe pix_key e pix_key_type no POST /withdrawals. A chave master do infoprodutor não é usada nem alterada por saques via API.',
            ]);
        }

        $validatedDestination = PayoutDestinationValidator::validateForUpdate(
            $destination,
            \App\Services\Payout\PlatformPayoutGateway::activeSlugForTenant((int) $owner->tenant_id)
        );
        if (! ($validatedDestination['ok'] ?? false)) {
            throw ValidationException::withMessages([
                $validatedDestination['field'] => $validatedDestination['message'],
            ]);
        }

        // Saque via API: `amount` é o valor que o destinatário recebe no PIX. A taxa de saque é somada
        // e debitada do saldo do seller (total debitado = amount + taxa).
        $tenantId = (int) ($owner->tenant_id ?? $owner->id);
        $amount = round($amount, 2);
        $gross = EffectiveMerchantFees::minimumWithdrawalGrossForTargetNet($tenantId, $amount);
        if ($gross === null) {
            throw ValidationException::withMessages([
                'amount' => 'Não foi possível calcular a taxa de saque para este valor.',
            ]);
        }

        $withdrawal = MerchantWithdrawalService::requestWithdrawal($owner, max($gross, $amount), $bucket, $notes, $amount);

        WithdrawalPayoutDestination::attach($withdrawal, [
            'pix_key' => $validatedDestination['pix_key'],
            'pix_key_type' => $validatedDestination['pix_key_type'],
            'key_owner_document' => $validatedDestination['key_owner_document'] ?? '',
        ], 'api_request');

        if (Schema::hasColumn($withdrawal->getTable(), 'api_application_id')) {
            $withdrawal->forceFill([
                'api_application_id' => $apiApplicationId,
                'api_key_id' => $apiKeyId,
            ])->save();
        }

        $this->webhookService->dispatchForWithdrawal($withdrawal->fresh(), 'withdrawal.created');

        if (WithdrawalPolicyService::autoWithdrawalEnabledForTenant((int) $withdrawal->tenant_id)) {
            ProcessWithdrawalPayoutJob::dispatch($withdrawal->id);
        }

        return $withdrawal->fresh();
    }

    private function assertVelocityLimits(int $tenantId): void
    {
        $maxPerDay = (int) config('getfy.api.withdrawals.max_per_day', 50);
        $maxAmountPerDay = (float) config('getfy.api.withdrawals.max_amount_per_day', 500000);

        $cacheKey = 'api_withdrawal_velocity:'.$tenantId.':'.now()->format('Y-m-d');
        $stats = Cache::get($cacheKey, ['count' => 0, 'amount' => 0.0]);

        if ((int) ($stats['count'] ?? 0) >= $maxPerDay) {
            throw ValidationException::withMessages([
                'amount' => 'Limite diário de saques via API atingido.',
            ]);
        }

        if ((float) ($stats['amount'] ?? 0) >= $maxAmountPerDay) {
            throw ValidationException::withMessages([
                'amount' => 'Limite diário de valor de saques via API atingido.',
            ]);
        }
    }

    public function recordVelocity(int $tenantId, float $amount): void
    {
        $cacheKey = 'api_withdrawal_velocity:'.$tenantId.':'.now()->format('Y-m-d');
        $stats = Cache::get($cacheKey, ['count' => 0, 'amount' => 0.0]);
        Cache::put($cacheKey, [
            'count' => (int) ($stats['count'] ?? 0) + 1,
            'amount' => round((float) ($stats['amount'] ?? 0) + $amount, 2),
        ], now()->endOfDay());
    }

    public static function resolveInfoprodutor(int $tenantId): User
    {
        $user = User::query()
            ->where('tenant_id', $tenantId)
            ->where('role', User::ROLE_INFOPRODUTOR)
            ->first();

        if ($user === null) {
            $user = User::query()->where('id', $tenantId)->where('role', User::ROLE_INFOPRODUTOR)->first();
        }

        if ($user === null) {
            throw ValidationException::withMessages(['amount' => 'Conta de infoprodutor não encontrada.']);
        }

        MerchantOperationalGuard::assertCanRequestWithdrawal($user);

        return $user;
    }
}
