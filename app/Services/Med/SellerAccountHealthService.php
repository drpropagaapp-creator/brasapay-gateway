<?php

namespace App\Services\Med;

use App\Models\MedDispute;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Nota de 0 a 100 da conta do infoprodutor, a partir de Pix e disputas MED.
 */
class SellerAccountHealthService
{
    public const CACHE_TTL_SECONDS = 14400;

    /** @var list<string> */
    private const PIX_METHODS = ['pix', 'pix_auto'];

    /** Vendas que chegaram a ser pagas, inclusive as depois contestadas ou devolvidas. */
    private const PAID_STATUSES = ['completed', 'disputed', 'refunded', 'refund_pending'];

    /** Cobranças Pix que permaneceram depois da geração. */
    private const GENERATED_STATUSES = ['pending', 'completed', 'disputed', 'refunded', 'refund_pending', 'cancelled', 'rejected'];

    public function __construct(private MedPolicyService $policy) {}

    public function forget(int $tenantId): void
    {
        Cache::forget($this->cacheKey($tenantId));
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(int $tenantId): array
    {
        return Cache::remember($this->cacheKey($tenantId), self::CACHE_TTL_SECONDS, function () use ($tenantId) {
            $history = $this->window($tenantId, null);
            $recent = $this->window($tenantId, now()->subDays(60));

            return [
                'calculated_at' => now()->toIso8601String(),
                'history' => $history,
                'recent' => $recent,
                'recent_versus_history' => $this->compare($recent['level'], $history['level']),
            ];
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function window(int $tenantId, ?Carbon $since): array
    {
        $orders = $this->pixOrders($tenantId, $since)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $paid = $this->sumStatuses($orders, self::PAID_STATUSES);
        $generated = $this->sumStatuses($orders, self::GENERATED_STATUSES);

        $disputes = $this->visiblePixDisputes($tenantId, $since)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $received = (int) $disputes->sum();
        $lost = (int) ($disputes[MedDispute::STATUS_RESOLVED_LOST] ?? 0);

        $medRate = $this->percent($received, $paid);
        $returnRate = $this->percent($lost, $received);
        $conversionRate = $this->percent($paid, $generated);

        $medPenalty = $this->medPenalty($medRate, $paid);
        $returnPenalty = $this->returnPenalty($returnRate, $received);
        $conversionPenalty = $this->conversionPenalty($conversionRate, $generated);
        $score = (int) max(0, min(100, round(100 - $medPenalty - $returnPenalty - $conversionPenalty)));

        $medWithin = $paid === 0 || $medRate <= 1.5;
        $returnWithin = $received === 0 || $returnRate <= 6;
        $conversionWithin = $generated === 0 || $conversionRate >= 60;

        return [
            'score' => $score,
            'level' => $this->level($score),
            'med' => [
                'rate' => $medRate,
                'disputes' => $received,
                'paid' => $paid,
                'within_limit' => $medWithin,
                'penalty' => round($medPenalty, 2),
            ],
            'returns' => [
                'rate' => $returnRate,
                'lost' => $lost,
                'disputes' => $received,
                'within_limit' => $returnWithin,
                'penalty' => round($returnPenalty, 2),
            ],
            'conversion' => [
                'rate' => $conversionRate,
                'paid' => $paid,
                'generated' => $generated,
                'within_limit' => $conversionWithin,
                'penalty' => round($conversionPenalty, 2),
            ],
            'all_within_limit' => $medWithin && $returnWithin && $conversionWithin,
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<string, mixed>  $rows
     * @param  list<string>  $statuses
     */
    private function sumStatuses($rows, array $statuses): int
    {
        $total = 0;
        foreach ($statuses as $status) {
            $total += (int) ($rows[$status] ?? 0);
        }

        return $total;
    }

    private function medPenalty(float $rate, int $paid): float
    {
        if ($paid <= 0 || $rate <= 1.5) {
            return 0.0;
        }
        if ($rate >= 8) {
            return 100.0;
        }

        return ($rate - 1.5) / 6.5 * 100;
    }

    private function returnPenalty(float $rate, int $disputes): float
    {
        if ($disputes <= 0 || $rate <= 6) {
            return 0.0;
        }
        if ($rate >= 30) {
            return 25.0;
        }

        return ($rate - 6) / 24 * 25;
    }

    private function conversionPenalty(float $rate, int $generated): float
    {
        if ($generated <= 0 || $rate >= 60) {
            return 0.0;
        }

        return (60 - $rate) / 60 * 20;
    }

    private function percent(int $part, int $whole): float
    {
        if ($whole <= 0) {
            return 0.0;
        }

        return round($part / $whole * 100, 2);
    }

    private function level(int $score): string
    {
        if ($score >= 60) {
            return 'healthy';
        }
        if ($score >= 40) {
            return 'risk';
        }

        return 'critical';
    }

    private function compare(string $recent, string $history): string
    {
        $rank = ['critical' => 0, 'risk' => 1, 'healthy' => 2];
        $recentRank = $rank[$recent] ?? 0;
        $historyRank = $rank[$history] ?? 0;
        if ($recentRank === $historyRank) {
            return 'same';
        }

        return $recentRank > $historyRank ? 'above' : 'below';
    }

    /**
     * @return Builder<Order>
     */
    private function pixOrders(int $tenantId, ?Carbon $since): Builder
    {
        return Order::query()
            ->forTenant($tenantId)
            ->whereIn('payment_method', self::PIX_METHODS)
            ->when($since !== null, fn (Builder $query) => $query->where('created_at', '>=', $since));
    }

    /**
     * @return Builder<MedDispute>
     */
    private function visiblePixDisputes(int $tenantId, ?Carbon $since): Builder
    {
        return MedDispute::query()
            ->where('tenant_id', $tenantId)
            ->whereHas('order', fn (Builder $order) => $order->whereIn('payment_method', self::PIX_METHODS))
            ->tap(fn (Builder $query) => $this->policy->scopeDisputesVisibleToSeller($query))
            ->when($since !== null, function (Builder $query) use ($since) {
                $query->where(function (Builder $opened) use ($since) {
                    $opened->where('opened_at', '>=', $since)
                        ->orWhere(function (Builder $fallback) use ($since) {
                            $fallback->whereNull('opened_at')->where('created_at', '>=', $since);
                        });
                });
            });
    }

    private function cacheKey(int $tenantId): string
    {
        return 'seller-account-health:v1:'.$tenantId;
    }
}
