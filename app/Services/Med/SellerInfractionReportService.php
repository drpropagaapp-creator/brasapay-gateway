<?php

namespace App\Services\Med;

use App\Gateways\GatewayRegistry;
use App\Models\MedDispute;
use App\Models\Order;
use App\Support\SqlDialect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Resumo anual de infrações MED visíveis ao infoprodutor, de todas as adquirentes.
 */
class SellerInfractionReportService
{
    /** @var list<string> */
    private const PAID_STATUSES = ['completed', 'disputed'];

    /** @var list<string> */
    private const CANCELED_STATUSES = ['cancelled', 'refunded', 'refund_pending'];

    /** @var array<int, string> */
    private const MONTHS = [
        1 => 'Janeiro',
        2 => 'Fevereiro',
        3 => 'Março',
        4 => 'Abril',
        5 => 'Maio',
        6 => 'Junho',
        7 => 'Julho',
        8 => 'Agosto',
        9 => 'Setembro',
        10 => 'Outubro',
        11 => 'Novembro',
        12 => 'Dezembro',
    ];

    /** @var array<int, string> */
    private const MONTHS_SHORT = [
        1 => 'Jan',
        2 => 'Fev',
        3 => 'Mar',
        4 => 'Abr',
        5 => 'Mai',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Ago',
        9 => 'Set',
        10 => 'Out',
        11 => 'Nov',
        12 => 'Dez',
    ];

    public function __construct(private MedPolicyService $policy) {}

    /**
     * @return array{
     *     year: int,
     *     gateway: ?string,
     *     years: list<int>,
     *     acquirers: list<array{slug: string, name: string}>,
     *     summary: array<string, int|float>,
     *     months: list<array<string, int|float|string>>
     * }
     */
    public function payload(int $tenantId, Request $request): array
    {
        $year = $this->resolveYear($request);
        $gateway = $this->resolveGateway($request);
        $months = $this->emptyMonths();

        $disputeBucket = SqlDialect::monthExpression('COALESCE(opened_at, created_at)');
        $disputeRows = $this->disputesQuery($tenantId, $year, $gateway)
            ->selectRaw($disputeBucket.' as bucket, status, COUNT(*) as total')
            ->groupBy(DB::raw($disputeBucket), 'status')
            ->get();

        foreach ($disputeRows as $row) {
            $month = $this->monthNumber($row->bucket);
            if ($month === null) {
                continue;
            }
            $total = (int) $row->total;
            $months[$month]['recebidos'] += $total;
            $bucket = match ((string) $row->status) {
                MedDispute::STATUS_RESOLVED_WON => 'ganhos',
                MedDispute::STATUS_RESOLVED_LOST => 'perdidos',
                MedDispute::STATUS_OPEN, 'defense_received', MedDispute::STATUS_DEFENSE_SUBMITTED => 'pendentes',
                MedDispute::STATUS_CANCELLED => 'canceladas',
                default => null,
            };
            if ($bucket !== null) {
                $months[$month][$bucket] += $total;
            }
        }

        $orderBucket = SqlDialect::monthExpression('created_at');
        $orderRows = $this->ordersQuery($tenantId, $year, $gateway)
            ->selectRaw($orderBucket.' as bucket, status, COUNT(*) as total')
            ->groupBy(DB::raw($orderBucket), 'status')
            ->get();

        foreach ($orderRows as $row) {
            $month = $this->monthNumber($row->bucket);
            if ($month === null) {
                continue;
            }
            $total = (int) $row->total;
            if (in_array((string) $row->status, self::PAID_STATUSES, true)) {
                $months[$month]['pago'] += $total;
            } elseif (in_array((string) $row->status, self::CANCELED_STATUSES, true)) {
                $months[$month]['cancelado'] += $total;
            }
        }

        $retido = (int) $this->disputesQuery($tenantId, $year, $gateway)
            ->whereIn('status', [MedDispute::STATUS_OPEN, 'defense_received', MedDispute::STATUS_DEFENSE_SUBMITTED])
            ->sum('amount_cents');

        $list = [];
        $summary = $this->blankCounts();
        foreach ($months as $month => $counts) {
            $processadas = $counts['pago'] + $counts['cancelado'];
            $percentual = $processadas > 0
                ? round($counts['recebidos'] / $processadas * 100, 2)
                : 0.0;
            $list[] = [
                'month' => $month,
                'label' => self::MONTHS[$month],
                'short' => self::MONTHS_SHORT[$month],
                'recebidos' => $counts['recebidos'],
                'ganhos' => $counts['ganhos'],
                'perdidos' => $counts['perdidos'],
                'pendentes' => $counts['pendentes'],
                'canceladas' => $counts['canceladas'],
                'pago' => $counts['pago'],
                'cancelado' => $counts['cancelado'],
                'processadas' => $processadas,
                'percentual' => $percentual,
            ];
            foreach (['recebidos', 'ganhos', 'perdidos', 'pendentes', 'canceladas', 'pago', 'cancelado'] as $key) {
                $summary[$key] += $counts[$key];
            }
        }

        $summary['processadas'] = $summary['pago'] + $summary['cancelado'];
        $summary['percentual'] = $summary['processadas'] > 0
            ? round($summary['recebidos'] / $summary['processadas'] * 100, 2)
            : 0.0;
        $summary['retido_cents'] = $retido;

        $current = (int) now()->year;

        return [
            'year' => $year,
            'gateway' => $gateway,
            'years' => range($current, $current - 4),
            'acquirers' => $this->acquirerOptions($tenantId),
            'summary' => $summary,
            'months' => $list,
        ];
    }

    /**
     * @return Builder<MedDispute>
     */
    private function disputesQuery(int $tenantId, int $year, ?string $gateway): Builder
    {
        return MedDispute::query()
            ->where('tenant_id', $tenantId)
            ->where(function (Builder $opened) use ($year) {
                $opened->whereYear('opened_at', $year)
                    ->orWhere(function (Builder $fallback) use ($year) {
                        $fallback->whereNull('opened_at')->whereYear('created_at', $year);
                    });
            })
            ->tap(fn (Builder $query) => $this->policy->scopeDisputesVisibleToSeller($query))
            ->when($gateway !== null, function (Builder $query) use ($gateway) {
                $query->whereHas('order', fn (Builder $order) => $order->where('gateway', $gateway));
            });
    }

    /**
     * @return Builder<Order>
     */
    private function ordersQuery(int $tenantId, int $year, ?string $gateway): Builder
    {
        return Order::query()
            ->forTenant($tenantId)
            ->whereYear('created_at', $year)
            ->whereIn('status', array_merge(self::PAID_STATUSES, self::CANCELED_STATUSES))
            ->when($gateway !== null, fn (Builder $query) => $query->where('gateway', $gateway));
    }

    /**
     * @return list<array{slug: string, name: string}>
     */
    private function acquirerOptions(int $tenantId): array
    {
        $orderIds = MedDispute::query()
            ->where('tenant_id', $tenantId)
            ->tap(fn (Builder $query) => $this->policy->scopeDisputesVisibleToSeller($query))
            ->pluck('order_id');

        if ($orderIds->isEmpty()) {
            return [];
        }

        return Order::query()
            ->whereIn('id', $orderIds)
            ->whereNotNull('gateway')
            ->distinct()
            ->pluck('gateway')
            ->map(function ($slug) {
                $slug = strtolower(trim((string) $slug));

                return [
                    'slug' => $slug,
                    'name' => $this->acquirerName($slug),
                ];
            })
            ->filter(fn (array $row) => $row['slug'] !== '')
            ->unique('slug')
            ->sortBy('name')
            ->values()
            ->all();
    }

    private function acquirerName(string $slug): string
    {
        $def = GatewayRegistry::get($slug);
        $name = is_array($def) ? trim((string) ($def['name'] ?? '')) : '';
        if ($name !== '') {
            return $name;
        }

        return Str::headline(str_replace(['_', '-'], ' ', $slug));
    }

    private function resolveYear(Request $request): int
    {
        $current = (int) now()->year;
        $year = (int) $request->query('year', $current);
        if ($year < 2020 || $year > $current + 1) {
            return $current;
        }

        return $year;
    }

    private function resolveGateway(Request $request): ?string
    {
        $gateway = strtolower(trim((string) $request->query('gateway', '')));
        if ($gateway === '' || $gateway === 'todas' || ! preg_match('/^[a-z0-9_-]{1,40}$/', $gateway)) {
            return null;
        }

        return $gateway;
    }

    /**
     * @return array<int, array<string, int>>
     */
    private function emptyMonths(): array
    {
        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $months[$month] = $this->blankCounts();
        }

        return $months;
    }

    /**
     * @return array<string, int>
     */
    private function blankCounts(): array
    {
        return [
            'recebidos' => 0,
            'ganhos' => 0,
            'perdidos' => 0,
            'pendentes' => 0,
            'canceladas' => 0,
            'pago' => 0,
            'cancelado' => 0,
        ];
    }

    private function monthNumber(mixed $bucket): ?int
    {
        if (! preg_match('/(\d{2})$/', (string) $bucket, $matches)) {
            return null;
        }

        $month = (int) $matches[1];

        return ($month >= 1 && $month <= 12) ? $month : null;
    }
}
