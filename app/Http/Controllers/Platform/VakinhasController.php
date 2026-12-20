<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\VakinhaCampaign;
use App\Services\PlatformAuditService;
use App\Services\Vakinha\VakinhaCampaignReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VakinhasController extends Controller
{
    public function __construct(private VakinhaCampaignReportService $reports) {}

    public function index(Request $request): Response
    {
        $q = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', 'all');
        if (! in_array($status, ['all', 'active', 'paused', 'closed'], true)) {
            $status = 'all';
        }

        $query = VakinhaCampaign::query()->with('tenantOwner')->orderByDesc('id');
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if ($q !== '') {
            $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $q).'%';
            $query->where(function ($w) use ($like) {
                $w->where('title', 'like', $like)
                    ->orWhere('slug', 'like', $like)
                    ->orWhereHas('tenantOwner', function ($u) use ($like) {
                        $u->where('name', 'like', $like)->orWhere('email', 'like', $like);
                    });
            });
        }

        $paginator = $query->paginate(25)->withQueryString()->through(function (VakinhaCampaign $campaign) {
            $owner = $campaign->tenantOwner;

            return [
                'id' => $campaign->id,
                'title' => $campaign->title,
                'slug' => $campaign->slug,
                'status' => $campaign->status,
                'status_label' => $campaign->statusLabel(),
                'raised_amount' => (float) $campaign->raised_amount,
                'goal_amount' => $campaign->goal_amount !== null ? (float) $campaign->goal_amount : null,
                'donations_count' => (int) $campaign->donations_count,
                'public_url' => $campaign->publicUrl(),
                'image_url' => $campaign->imageUrl(),
                'created_at' => $campaign->created_at?->toIso8601String(),
                'seller_id' => $owner?->id,
                'seller_name' => $owner?->name ?? '—',
                'seller_email' => $owner?->email,
                'seller_enabled' => $campaign->sellerCanReceive(),
            ];
        });

        return Inertia::render('Platform/Vakinhas/Index', [
            'campaigns' => $paginator,
            'filters' => [
                'q' => $q,
                'status' => $status,
            ],
        ]);
    }

    public function show(VakinhaCampaign $vakinha): Response
    {
        $vakinha->load('tenantOwner');

        $donations = $this->reports->donationsQuery($vakinha)
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Order $order) => $this->reports->mapDonation($order));

        return Inertia::render('Platform/Vakinhas/Show', [
            'campaign' => $this->campaignPayload($vakinha),
            'report' => $this->reports->report($vakinha),
            'donations' => $donations,
        ]);
    }

    public function exportDonors(Request $request, VakinhaCampaign $vakinha): StreamedResponse
    {
        PlatformAuditService::log('platform.vakinha.donors_exported', [
            'campaign_id' => $vakinha->id,
            'records' => $this->reports->donationCount($vakinha),
        ], $request);

        return $this->reports->exportDonors($vakinha);
    }

    public function exportReport(Request $request, VakinhaCampaign $vakinha): StreamedResponse
    {
        $vakinha->load('tenantOwner');
        $campaign = $this->campaignPayload($vakinha);
        $report = $this->reports->report($vakinha);

        PlatformAuditService::log('platform.vakinha.report_exported', [
            'campaign_id' => $vakinha->id,
        ], $request);

        return $this->reports->exportReport($vakinha, [
            ['Vakinha', $campaign['title']],
            ['Infoprodutor', $campaign['seller_name']],
            ['E-mail do infoprodutor', $campaign['seller_email'] ?? ''],
            ['Status', $campaign['status_label']],
            ['Link público', $campaign['public_url']],
            ['Meta', $campaign['goal_amount'] !== null ? $this->reports->csvMoney($campaign['goal_amount']) : ''],
            ['Arrecadado', $this->reports->csvMoney($report['raised_amount'])],
            ['Doações pagas', $report['paid_count']],
            ['Doações geradas', $report['generated_count']],
            ['Doações não pagas', $report['pending_count']],
            ['Valor não pago', $this->reports->csvMoney($report['pending_amount'])],
            ['Reembolsos', $report['refunded_count']],
            ['Valor reembolsado', $this->reports->csvMoney($report['refunded_amount'])],
            ['Efetividade (%)', $this->reports->csvMoney($report['effectiveness'])],
            ['Doadores únicos', $report['unique_donors']],
        ]);
    }

    public function updateStatus(Request $request, VakinhaCampaign $vakinha): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:active,paused,closed'],
        ]);

        $from = $vakinha->status;
        $vakinha->status = $validated['status'];
        $vakinha->save();

        PlatformAuditService::log('platform.vakinha.status', [
            'campaign_id' => $vakinha->id,
            'from' => $from,
            'to' => $vakinha->status,
        ], $request);

        return back()->with('success', 'Status da Vakinha atualizado.');
    }

    /**
     * @return array<string, mixed>
     */
    private function campaignPayload(VakinhaCampaign $campaign): array
    {
        $owner = $campaign->tenantOwner;

        return [
            'id' => $campaign->id,
            'title' => $campaign->title,
            'slug' => $campaign->slug,
            'description' => $campaign->description,
            'status' => $campaign->status,
            'status_label' => $campaign->statusLabel(),
            'raised_amount' => (float) $campaign->raised_amount,
            'goal_amount' => $campaign->goal_amount !== null ? (float) $campaign->goal_amount : null,
            'donations_count' => (int) $campaign->donations_count,
            'public_url' => $campaign->publicUrl(),
            'image_url' => $campaign->imageUrl(),
            'require_cpf' => $campaign->require_cpf !== false,
            'ends_at' => $campaign->ends_at?->toIso8601String(),
            'created_at' => $campaign->created_at?->toIso8601String(),
            'seller_id' => $owner?->id,
            'seller_name' => $owner?->name ?? '—',
            'seller_email' => $owner?->email,
            'seller_enabled' => $campaign->sellerCanReceive(),
        ];
    }
}
