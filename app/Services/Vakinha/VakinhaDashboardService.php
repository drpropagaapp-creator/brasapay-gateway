<?php

namespace App\Services\Vakinha;

use App\Models\Order;
use App\Support\SqlDialect;
use Illuminate\Support\Collection;

class VakinhaDashboardService
{
    /**
     * @return array<string, mixed>
     */
    public function forTenant(int $tenantId, ?string $start, ?string $end, string $granularity): array
    {
        $base = Order::query()
            ->where('tenant_id', $tenantId)
            ->where(function ($query) {
                $query->where('sale_origin', 'vakinha')
                    ->orWhere('metadata->source', 'vakinha');
            });

        if ($start && $end) {
            $base->whereBetween('created_at', [$start, $end]);
        } elseif ($start) {
            $base->where('created_at', '>=', $start);
        } elseif ($end) {
            $base->where('created_at', '<=', $end);
        }

        $paid = (clone $base)->where('status', 'completed');
        $pending = (clone $base)->where('status', 'pending');

        $raised = (float) (clone $paid)->sum('amount');
        $paidCount = (clone $paid)->count();
        $unpaidAmount = (float) (clone $pending)->sum('amount');
        $unpaidCount = (clone $pending)->count();
        $generatedCount = (clone $base)->count();
        $effectiveness = $generatedCount > 0
            ? round(($paidCount / $generatedCount) * 100, 1)
            : 0.0;

        $paidOrders = (clone $paid)
            ->orderByDesc('amount')
            ->orderByDesc('id')
            ->get(['id', 'amount', 'email', 'metadata', 'created_at']);

        return [
            'total_arrecadado' => round($raised, 2),
            'quantidade_pagas' => $paidCount,
            'doacoes_nao_pagas' => round($unpaidAmount, 2),
            'quantidade_nao_pagas' => $unpaidCount,
            'quantidade_geradas' => $generatedCount,
            'efetividade' => $effectiveness,
            'grafico' => $this->chart($paid, $granularity),
            'maiores_doacoes' => $this->largestDonations($paidOrders),
            'maior_doador' => $this->topDonor($paidOrders),
        ];
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<Order>  $paid
     * @return list<array{data: string, total: float}>
     */
    private function chart($paid, string $granularity): array
    {
        $expression = match ($granularity) {
            'hour' => SqlDialect::hourExpression('created_at'),
            'month' => SqlDialect::monthExpression('created_at'),
            default => SqlDialect::dateExpression('created_at'),
        };

        $rows = (clone $paid)
            ->selectRaw($expression.' as bucket, SUM(amount) as total')
            ->groupBy('bucket')
            ->orderBy('bucket')
            ->get();

        if ($granularity === 'hour') {
            $byHour = $rows->keyBy(fn ($row) => (string) (int) $row->bucket);
            $result = [];
            for ($hour = 0; $hour <= 23; $hour++) {
                $result[] = [
                    'data' => (string) $hour,
                    'total' => (float) ($byHour->get((string) $hour)?->total ?? 0),
                ];
            }

            return $result;
        }

        return $rows->map(fn ($row) => [
            'data' => (string) $row->bucket,
            'total' => (float) $row->total,
        ])->values()->all();
    }

    /**
     * @param  Collection<int, Order>  $paidOrders
     * @return list<array<string, mixed>>
     */
    private function largestDonations(Collection $paidOrders): array
    {
        return $paidOrders->take(10)->map(function (Order $order) {
            $meta = is_array($order->metadata) ? $order->metadata : [];

            return [
                'id' => $order->id,
                'nome' => $this->donorName($order),
                'valor' => round((float) $order->amount, 2),
                'vakinha' => (string) ($meta['vakinha_campaign_title'] ?? 'Vakinha'),
                'created_at' => $order->created_at?->toIso8601String(),
            ];
        })->values()->all();
    }

    /**
     * @param  Collection<int, Order>  $paidOrders
     * @return array{nome: string, valor: float, quantidade: int}|null
     */
    private function topDonor(Collection $paidOrders): ?array
    {
        if ($paidOrders->isEmpty()) {
            return null;
        }

        $grouped = [];
        foreach ($paidOrders as $order) {
            $email = strtolower(trim((string) $order->email));
            $key = $email !== '' ? $email : 'pedido-'.$order->id;
            if (! isset($grouped[$key])) {
                $grouped[$key] = [
                    'nome' => $this->donorName($order),
                    'valor' => 0.0,
                    'quantidade' => 0,
                ];
            }
            $grouped[$key]['valor'] += (float) $order->amount;
            $grouped[$key]['quantidade']++;
        }

        usort($grouped, function (array $a, array $b) {
            return $b['valor'] <=> $a['valor'];
        });

        $top = $grouped[0];

        return [
            'nome' => $top['nome'],
            'valor' => round((float) $top['valor'], 2),
            'quantidade' => (int) $top['quantidade'],
        ];
    }

    private function donorName(Order $order): string
    {
        $meta = is_array($order->metadata) ? $order->metadata : [];
        $name = trim((string) ($meta['consumer_name'] ?? ''));

        return $name !== '' ? $name : 'Apoiador';
    }
}
