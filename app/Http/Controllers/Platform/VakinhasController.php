<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\VakinhaCampaign;
use App\Services\PlatformAuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class VakinhasController extends Controller
{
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
}
