<?php

namespace App\Services\Med;

use App\Models\MedDispute;
use App\Models\Order;
use App\Models\User;
use App\Support\SqlDialect;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Panorama anual de MEDs de todas as contas, para o admin da plataforma.
 */
class PlatformInfractionReportService
{
    public const ALERT_PERCENT = 2.0;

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

    /**
     * @return array<string, mixed>
     */
    public function payload(Request $request): array
    {
        $year = $this->resolveYear($request);
        $name = $this->searchTerm($request->query('name'));
        $email = $this->searchTerm($request->query('email'));
        $filtered = $name !== '' || $email !== '';

        $platform = $this->totals($year, '', '');
        $summary = $filtered ? $this->totals($year, $name, $email) : $platform;
        $months = $this->months($year, $name, $email);
        $sellers = $this->sellers($year, $name, $email);
        $alerts = array_values(array_filter($sellers, fn (array $seller) => $seller['alerta']));

        $current = (int) now()->year;

        return [
            'year' => $year,
            'years' => range($current, $current - 4),
            'filters' => [
                'name' => $name,
                'email' => $email,
            ],
            'alert_percent' => self::ALERT_PERCENT,
            'platform' => $platform,
            'summary' => $summary,
            'months' => $months,
            'alerts' => $alerts,
            'sellers' => array_slice($sellers, 0, 200),
            'sellers_truncated' => count($sellers) > 200,
        ];
    }

    /**
     * @return array<string, int|float>
     */
    private function totals(int $year, string $name, string $email): array
    {
        $counts = $this->blankCounts();
        $retido = 0;

        $disputes = $this->disputeBase($year, $name, $email)
            ->selectRaw('status, COUNT(*) as total, SUM(amount_cents) as amount')
            ->groupBy('status')
            ->get();

        foreach ($disputes as $row) {
            $total = (int) $row->total;
            $counts['recebidos'] += $total;
            $bucket = $this->statusBucket((string) $row->status);
            if ($bucket !== null) {
                $counts[$bucket] += $total;
            }
            if (in_array((string) $row->status, MedDispute::openStatuses(), true)) {
                $retido += (int) $row->amount;
            }
        }

        $orders = $this->orderBase($year, $name, $email)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->get();

        foreach ($orders as $row) {
            $total = (int) $row->total;
            if (in_array((string) $row->status, self::PAID_STATUSES, true)) {
                $counts['pago'] += $total;
            } elseif (in_array((string) $row->status, self::CANCELED_STATUSES, true)) {
                $counts['cancelado'] += $total;
            }
        }

        $counts['processadas'] = $counts['pago'] + $counts['cancelado'];
        $counts['percentual'] = $this->percent($counts['recebidos'], $counts['processadas']);
        $counts['retido_cents'] = $retido;

        return $counts;
    }

    /**
     * @return list<array<string, int|float|string>>
     */
    private function months(int $year, string $name, string $email): array
    {
        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $months[$month] = $this->blankCounts();
        }

        $disputeBucket = SqlDialect::monthExpression('COALESCE(opened_at, created_at)');
        $disputeRows = $this->disputeBase($year, $name, $email)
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
            $bucket = $this->statusBucket((string) $row->status);
            if ($bucket !== null) {
                $months[$month][$bucket] += $total;
            }
        }

        $orderBucket = SqlDialect::monthExpression('created_at');
        $orderRows = $this->orderBase($year, $name, $email)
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

        $list = [];
        foreach ($months as $month => $counts) {
            $processadas = $counts['pago'] + $counts['cancelado'];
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
                'percentual' => $this->percent($counts['recebidos'], $processadas),
            ];
        }

        return $list;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sellers(int $year, string $name, string $email): array
    {
        /** @var array<int, array<string, int>> $byTenant */
        $byTenant = [];

        $disputes = $this->disputeBase($year, $name, $email)
            ->whereNotNull('tenant_id')
            ->selectRaw('tenant_id, status, COUNT(*) as total, SUM(amount_cents) as amount')
            ->groupBy('tenant_id', 'status')
            ->get();

        foreach ($disputes as $row) {
            $tenantId = (int) $row->tenant_id;
            $slot = $byTenant[$tenantId] ?? $this->blankCounts();
            $total = (int) $row->total;
            $slot['recebidos'] += $total;
            $bucket = $this->statusBucket((string) $row->status);
            if ($bucket !== null) {
                $slot[$bucket] += $total;
            }
            if (in_array((string) $row->status, MedDispute::openStatuses(), true)) {
                $slot['retido_cents'] += (int) $row->amount;
            }
            $byTenant[$tenantId] = $slot;
        }

        $orders = $this->orderBase($year, $name, $email)
            ->whereNotNull('tenant_id')
            ->selectRaw('tenant_id, status, COUNT(*) as total')
            ->groupBy('tenant_id', 'status')
            ->get();

        foreach ($orders as $row) {
            $tenantId = (int) $row->tenant_id;
            $slot = $byTenant[$tenantId] ?? $this->blankCounts();
            $total = (int) $row->total;
            if (in_array((string) $row->status, self::PAID_STATUSES, true)) {
                $slot['pago'] += $total;
            } elseif (in_array((string) $row->status, self::CANCELED_STATUSES, true)) {
                $slot['cancelado'] += $total;
            }
            $byTenant[$tenantId] = $slot;
        }

        if ($byTenant === []) {
            return [];
        }

        $users = User::query()
            ->whereIn('id', array_keys($byTenant))
            ->get(['id', 'name', 'email'])
            ->keyBy('id');

        $sellers = [];
        foreach ($byTenant as $tenantId => $counts) {
            $hasSales = $counts['pago'] > 0 || $counts['cancelado'] > 0;
            if ($counts['recebidos'] === 0 && ($name === '' && $email === '' || ! $hasSales)) {
                continue;
            }
            $processadas = $counts['pago'] + $counts['cancelado'];
            $percentual = $this->percent($counts['recebidos'], $processadas);
            $user = $users->get($tenantId);
            $sellers[] = [
                'id' => $tenantId,
                'name' => trim((string) ($user->name ?? '')) !== '' ? (string) $user->name : 'Conta #'.$tenantId,
                'email' => (string) ($user->email ?? ''),
                'recebidos' => $counts['recebidos'],
                'ganhos' => $counts['ganhos'],
                'perdidos' => $counts['perdidos'],
                'pendentes' => $counts['pendentes'],
                'canceladas' => $counts['canceladas'],
                'processadas' => $processadas,
                'percentual' => $percentual,
                'retido_cents' => $counts['retido_cents'],
                'alerta' => $percentual > self::ALERT_PERCENT,
            ];
        }

        usort($sellers, function (array $a, array $b): int {
            $byPercent = $b['percentual'] <=> $a['percentual'];
            if ($byPercent !== 0) {
                return $byPercent;
            }
            $byMed = $b['recebidos'] <=> $a['recebidos'];
            if ($byMed !== 0) {
                return $byMed;
            }

            return strcasecmp($a['name'], $b['name']);
        });

        return $sellers;
    }

    /**
     * @return Builder<MedDispute>
     */
    private function disputeBase(int $year, string $name, string $email): Builder
    {
        $query = MedDispute::query()
            ->where(function (Builder $opened) use ($year) {
                $opened->whereYear('opened_at', $year)
                    ->orWhere(function (Builder $fallback) use ($year) {
                        $fallback->whereNull('opened_at')->whereYear('created_at', $year);
                    });
            });
        $this->restrictTenants($query, $name, $email);

        return $query;
    }

    /**
     * @return Builder<Order>
     */
    private function orderBase(int $year, string $name, string $email): Builder
    {
        $query = Order::query()
            ->whereYear('created_at', $year)
            ->whereIn('status', array_merge(self::PAID_STATUSES, self::CANCELED_STATUSES));
        $this->restrictTenants($query, $name, $email);

        return $query;
    }

    /**
     * @param  Builder<MedDispute>|Builder<Order>  $query
     */
    private function restrictTenants(Builder $query, string $name, string $email): void
    {
        if ($name === '' && $email === '') {
            return;
        }

        $query->where(function (Builder $tenants) use ($name, $email) {
            $tenants->whereIn('tenant_id', function (QueryBuilder $sub) use ($name, $email) {
                $sub->select('id')->from('users');
                $this->applyIdentity($sub, $name, $email);
            })->orWhereIn('tenant_id', function (QueryBuilder $sub) use ($name, $email) {
                $sub->select('tenant_id')
                    ->from('users')
                    ->where('role', User::ROLE_TEAM)
                    ->whereNotNull('tenant_id');
                $this->applyIdentity($sub, $name, $email);
            });
        });
    }

    private function applyIdentity(QueryBuilder $query, string $name, string $email): void
    {
        if ($name !== '') {
            $query->whereRaw("LOWER(name) LIKE ? ESCAPE '\\'", [$this->like($name)]);
        }
        if ($email !== '') {
            $query->whereRaw("LOWER(email) LIKE ? ESCAPE '\\'", [$this->like($email)]);
        }
    }

    private function statusBucket(string $status): ?string
    {
        return match ($status) {
            MedDispute::STATUS_RESOLVED_WON => 'ganhos',
            MedDispute::STATUS_RESOLVED_LOST => 'perdidos',
            MedDispute::STATUS_OPEN, MedDispute::STATUS_DEFENSE_RECEIVED, MedDispute::STATUS_DEFENSE_SUBMITTED => 'pendentes',
            MedDispute::STATUS_CANCELLED => 'canceladas',
            default => null,
        };
    }

    private function percent(int $recebidos, int $processadas): float
    {
        if ($processadas <= 0) {
            return 0.0;
        }

        return round($recebidos / $processadas * 100, 2);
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

    private function searchTerm(mixed $value): string
    {
        $term = trim((string) $value);
        if ($term === '') {
            return '';
        }

        return mb_substr($term, 0, 80);
    }

    private function like(string $value): string
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($value, 'UTF-8'));

        return '%'.$escaped.'%';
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
            'retido_cents' => 0,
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
