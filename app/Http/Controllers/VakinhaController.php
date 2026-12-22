<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\User;
use App\Models\VakinhaCampaign;
use App\Models\VakinhaMessage;
use App\Services\MinimumChargeService;
use App\Services\StorageService;
use App\Services\Vakinha\VakinhaCampaignReportService;
use App\Services\VakinhaAccess;
use App\Support\HtmlSanitizer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class VakinhaController extends Controller
{
    public function __construct(private VakinhaCampaignReportService $reports) {}

    public function index(Request $request): Response
    {
        $tenantId = $this->assertAvailable($request);

        $campaigns = VakinhaCampaign::query()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->get()
            ->map(fn (VakinhaCampaign $c) => $c->toSellerArray())
            ->values()
            ->all();

        return Inertia::render('Vakinhas/Index', [
            'campaigns' => $campaigns,
        ]);
    }

    public function create(Request $request): Response
    {
        $this->assertAvailable($request);

        return Inertia::render('Vakinhas/Form', [
            'campaign' => null,
            'defaults' => [
                'suggested_amounts' => VakinhaCampaign::DEFAULT_SUGGESTED_AMOUNTS,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenantId = $this->assertAvailable($request);
        $validated = $this->validateCampaign($request, creating: true);

        $path = app(StorageService::class)->putFile('vakinhas', $request->file('image'));

        $campaign = VakinhaCampaign::create([
            'tenant_id' => $tenantId,
            'title' => $validated['title'],
            'slug' => VakinhaCampaign::uniqueSlugFromTitle($validated['title']),
            'description' => HtmlSanitizer::sanitizeLessonHtml($validated['description']),
            'image' => $path,
            'goal_amount' => $validated['goal_amount'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
            'suggested_amounts' => $this->normalizeSuggested($validated['suggested_amounts'] ?? null),
            'require_cpf' => $request->has('require_cpf') ? $request->boolean('require_cpf') : true,
            'status' => VakinhaCampaign::STATUS_ACTIVE,
        ]);

        return redirect()
            ->route('vakinhas.share', $campaign)
            ->with('success', 'Vakinha publicada. O link já pode ser compartilhado.');
    }

    public function show(Request $request, VakinhaCampaign $vakinha): Response
    {
        $tenantId = $this->assertAvailable($request);
        $this->assertOwned($vakinha, $tenantId);

        $donations = $this->reports->donationsQuery($vakinha)
            ->orderByDesc('id')
            ->paginate(25, ['*'], 'doadores')
            ->withQueryString()
            ->through(fn (Order $order) => $this->reports->mapDonation($order));

        $messages = VakinhaMessage::query()
            ->where('vakinha_campaign_id', $vakinha->id)
            ->where('tenant_id', $tenantId)
            ->visible()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(VakinhaMessage::PER_PAGE, ['*'], 'mensagens')
            ->withQueryString()
            ->through(fn (VakinhaMessage $message) => $message->toSellerArray());

        return Inertia::render('Vakinhas/Show', [
            'campaign' => $vakinha->toSellerArray(),
            'report' => $this->reports->report($vakinha),
            'donations' => $donations,
            'messages' => $messages,
        ]);
    }

    public function replyMessage(Request $request, VakinhaCampaign $vakinha, VakinhaMessage $message): RedirectResponse
    {
        $tenantId = $this->assertAvailable($request);
        $this->assertOwned($vakinha, $tenantId);
        $message = $this->ownedMessage($vakinha, $message);

        if ($message->reply_body) {
            throw ValidationException::withMessages([
                'body' => 'Esta mensagem já tem uma resposta.',
            ]);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:'.VakinhaMessage::MAX_LENGTH],
        ]);
        $body = VakinhaMessage::clean($validated['body']);
        if ($body === '') {
            throw ValidationException::withMessages([
                'body' => 'Escreva a resposta.',
            ]);
        }

        $message->reply_body = $body;
        $message->replied_at = now();
        $message->save();

        return back()->with('success', 'Resposta publicada.');
    }

    public function destroyMessage(Request $request, VakinhaCampaign $vakinha, VakinhaMessage $message): RedirectResponse
    {
        $tenantId = $this->assertAvailable($request);
        $this->assertOwned($vakinha, $tenantId);
        $message = $this->ownedMessage($vakinha, $message);
        $message->hidden_at = now();
        $message->save();

        return back()->with('success', 'Mensagem removida da página pública.');
    }

    public function exportDonors(Request $request, VakinhaCampaign $vakinha): StreamedResponse
    {
        $tenantId = $this->assertAvailable($request);
        $this->assertOwned($vakinha, $tenantId);

        return $this->reports->exportDonors($vakinha);
    }

    public function exportReport(Request $request, VakinhaCampaign $vakinha): StreamedResponse
    {
        $tenantId = $this->assertAvailable($request);
        $this->assertOwned($vakinha, $tenantId);

        $campaign = $vakinha->toSellerArray();
        $report = $this->reports->report($vakinha);

        return $this->reports->exportReport($vakinha, [
            ['Vakinha', $campaign['title']],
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

    public function share(Request $request, VakinhaCampaign $vakinha): Response
    {
        $tenantId = $this->assertAvailable($request);
        $this->assertOwned($vakinha, $tenantId);

        return Inertia::render('Vakinhas/Share', [
            'campaign' => $vakinha->toSellerArray(),
        ]);
    }

    public function edit(Request $request, VakinhaCampaign $vakinha): Response
    {
        $tenantId = $this->assertAvailable($request);
        $this->assertOwned($vakinha, $tenantId);

        return Inertia::render('Vakinhas/Form', [
            'campaign' => $vakinha->toSellerArray(),
            'defaults' => [
                'suggested_amounts' => VakinhaCampaign::DEFAULT_SUGGESTED_AMOUNTS,
            ],
        ]);
    }

    public function update(Request $request, VakinhaCampaign $vakinha): RedirectResponse
    {
        $tenantId = $this->assertAvailable($request);
        $this->assertOwned($vakinha, $tenantId);
        $validated = $this->validateCampaign($request, creating: false);

        $vakinha->title = $validated['title'];
        $vakinha->description = HtmlSanitizer::sanitizeLessonHtml($validated['description']);
        $vakinha->goal_amount = $validated['goal_amount'] ?? null;
        $vakinha->ends_at = $validated['ends_at'] ?? null;
        $vakinha->suggested_amounts = $this->normalizeSuggested($validated['suggested_amounts'] ?? null);
        if ($request->has('require_cpf')) {
            $vakinha->require_cpf = $request->boolean('require_cpf');
        }

        if ($request->hasFile('image')) {
            $vakinha->image = app(StorageService::class)->putFile('vakinhas', $request->file('image'));
        }

        $vakinha->save();

        return redirect()
            ->route('vakinhas.show', $vakinha)
            ->with('success', 'Vakinha atualizada.');
    }

    public function updateStatus(Request $request, VakinhaCampaign $vakinha): RedirectResponse
    {
        $tenantId = $this->assertAvailable($request);
        $this->assertOwned($vakinha, $tenantId);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:active,paused,closed'],
        ]);

        $vakinha->status = $validated['status'];
        $vakinha->save();

        return back()->with('success', 'Status da Vakinha atualizado.');
    }

    private function assertAvailable(Request $request): int
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        $tenantId = (int) ($user->tenant_id ?: $user->id);
        if ($tenantId < 1 || ! VakinhaAccess::effectiveForTenant($tenantId)) {
            throw new NotFoundHttpException;
        }

        return $tenantId;
    }

    private function assertOwned(VakinhaCampaign $campaign, int $tenantId): void
    {
        if ((int) $campaign->tenant_id !== $tenantId) {
            abort(404);
        }
    }

    private function ownedMessage(VakinhaCampaign $campaign, VakinhaMessage $message): VakinhaMessage
    {
        if ((int) $message->vakinha_campaign_id !== (int) $campaign->id || ! $message->isVisible()) {
            abort(404);
        }

        return $message;
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCampaign(Request $request, bool $creating): array
    {
        $min = app(MinimumChargeService::class)->platformMinimumBrl();

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:20000'],
            'image' => [$creating ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
            'goal_amount' => ['nullable', 'numeric', 'min:'.max(0.01, $min), 'max:9999999'],
            'ends_at' => ['nullable', 'date'],
            'suggested_amounts' => ['nullable', 'array', 'max:8'],
            'suggested_amounts.*' => ['nullable', 'numeric', 'min:0.01', 'max:9999999'],
            'require_cpf' => ['nullable'],
        ]);

        $plain = trim(html_entity_decode(strip_tags((string) $validated['description']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($plain === '') {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'description' => 'Conte a história da sua Vakinha.',
            ]);
        }

        return $validated;
    }

    /**
     * @param  mixed  $raw
     * @return list<float>
     */
    private function normalizeSuggested(mixed $raw): array
    {
        if (! is_array($raw) || $raw === []) {
            return VakinhaCampaign::DEFAULT_SUGGESTED_AMOUNTS;
        }

        $out = [];
        foreach ($raw as $value) {
            $amount = round((float) $value, 2);
            if ($amount > 0) {
                $out[] = $amount;
            }
        }

        return $out !== [] ? array_values(array_unique($out)) : VakinhaCampaign::DEFAULT_SUGGESTED_AMOUNTS;
    }
}
