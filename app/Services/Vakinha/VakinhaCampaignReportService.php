<?php

namespace App\Services\Vakinha;

use App\Models\Order;
use App\Models\VakinhaCampaign;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VakinhaCampaignReportService
{
    /**
     * @return Builder<Order>
     */
    public function donationsQuery(VakinhaCampaign $campaign): Builder
    {
        return Order::query()
            ->where('tenant_id', $campaign->tenant_id)
            ->where(function ($query) {
                $query->where('sale_origin', 'vakinha')
                    ->orWhere('metadata->source', 'vakinha');
            })
            ->where('metadata->vakinha_campaign_id', $campaign->id);
    }

    /**
     * @return array<string, mixed>
     */
    public function report(VakinhaCampaign $campaign): array
    {
        $base = $this->donationsQuery($campaign);
        $paid = (clone $base)->where('status', 'completed');
        $pending = (clone $base)->where('status', 'pending');
        $refunded = (clone $base)->where('status', 'refunded');

        $paidCount = (clone $paid)->count();
        $generatedCount = (clone $base)->count();
        $uniqueDonors = (clone $paid)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->distinct()
            ->count('email');

        return [
            'raised_amount' => round((float) (clone $paid)->sum('amount'), 2),
            'paid_count' => $paidCount,
            'generated_count' => $generatedCount,
            'pending_count' => (clone $pending)->count(),
            'pending_amount' => round((float) (clone $pending)->sum('amount'), 2),
            'refunded_count' => (clone $refunded)->count(),
            'refunded_amount' => round((float) (clone $refunded)->sum('amount'), 2),
            'effectiveness' => $generatedCount > 0 ? round(($paidCount / $generatedCount) * 100, 1) : 0.0,
            'unique_donors' => $uniqueDonors,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function mapDonation(Order $order): array
    {
        $meta = is_array($order->metadata) ? $order->metadata : [];
        $name = trim((string) ($meta['consumer_name'] ?? ''));
        $createdAt = $order->created_at;

        return [
            'id' => $order->id,
            'name' => $name !== '' ? $name : 'Apoiador',
            'email' => (string) ($order->email ?? ''),
            'cpf' => (string) ($order->cpf ?? ''),
            'amount' => round((float) $order->amount, 2),
            'status' => (string) $order->status,
            'status_label' => $this->donationStatusLabel((string) $order->status),
            'anonymous' => ! empty($meta['vakinha_anonymous']),
            'created_at' => $createdAt?->toIso8601String(),
            'created_at_label' => $createdAt?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? '',
        ];
    }

    public function exportDonors(VakinhaCampaign $campaign): StreamedResponse
    {
        $filename = 'vakinha-'.$campaign->id.'-doadores-'.now()->format('Y-m-d-H-i').'.csv';
        $query = $this->donationsQuery($campaign)->orderBy('id');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            Csv::writeBom($out);
            Csv::writeRow($out, ['Nome', 'E-mail', 'CPF', 'Valor', 'Status', 'Anônima', 'Data']);

            $query->chunkById(200, function ($orders) use ($out) {
                foreach ($orders as $order) {
                    $row = $this->mapDonation($order);
                    Csv::writeRow($out, [
                        $row['name'],
                        $row['email'],
                        $row['cpf'],
                        $this->csvMoney($row['amount']),
                        $row['status_label'],
                        $row['anonymous'] ? 'Sim' : 'Não',
                        $row['created_at_label'],
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  list<array{0: string, 1: mixed}>  $rows
     */
    public function exportReport(VakinhaCampaign $campaign, array $rows): StreamedResponse
    {
        $filename = 'vakinha-'.$campaign->id.'-relatorio-'.now()->format('Y-m-d-H-i').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            Csv::writeBom($out);
            Csv::writeRow($out, ['Campo', 'Valor']);
            foreach ($rows as $row) {
                Csv::writeRow($out, $row);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function csvMoney(float $value): string
    {
        return number_format($value, 2, ',', '.');
    }

    public function donationCount(VakinhaCampaign $campaign): int
    {
        return $this->donationsQuery($campaign)->count();
    }

    private function donationStatusLabel(string $status): string
    {
        return match ($status) {
            'completed' => 'Paga',
            'pending' => 'Pendente',
            'refunded' => 'Reembolsada',
            'cancelled' => 'Cancelada',
            'refund_pending' => 'Aguardando reembolso',
            'disputed' => 'MED',
            default => $status,
        };
    }
}
