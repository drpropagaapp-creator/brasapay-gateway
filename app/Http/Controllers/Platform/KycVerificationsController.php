<?php

namespace App\Http\Controllers\Platform;

use App\Events\KycApproved;
use App\Events\KycRejected;
use App\Http\Controllers\Concerns\RequiresPlatformStepUp;
use App\Http\Controllers\Controller;
use App\Models\KycDocument;
use App\Models\User;
use App\Services\DiditKycReconciler;
use App\Services\PjConversionService;
use App\Services\Platform\PlatformTotpService;
use App\Services\PlatformAuditService;
use App\Services\PlatformEmailNotifications;
use App\Support\BlockedDocuments;
use App\Support\DiditKycSettings;
use App\Support\CnpjLookup;
use App\Support\KycRequiredDocuments;
use App\Support\KycUpload;
use App\Support\MerchantProfileSnapshot;
use App\Support\PjConversion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class KycVerificationsController extends Controller
{
    use RequiresPlatformStepUp;
    public function index(Request $request): Response
    {
        $filter = (string) $request->query('status', 'pending_review');

        $q = User::query()
            ->where('role', User::ROLE_INFOPRODUTOR)
            ->whereNotNull('tenant_id');

        if ($filter === 'pending_review') {
            $q->where('kyc_status', User::KYC_PENDING_REVIEW);
        } elseif ($filter === 'rejected') {
            $q->where('kyc_status', User::KYC_REJECTED);
        } elseif ($filter === 'blocked') {
            $q->where('kyc_status', User::KYC_BLOCKED);
        } elseif ($filter === 'not_submitted') {
            $q->where('kyc_status', User::KYC_NOT_SUBMITTED);
        } elseif ($filter === 'approved') {
            $q->where('kyc_status', User::KYC_APPROVED);
        } elseif ($filter === 'didit' && Schema::hasColumn('users', 'kyc_external_session_id')) {
            $q->whereNotNull('kyc_external_session_id')->where('kyc_external_session_id', '!=', '');
        } elseif ($filter === 'needs_document_review' && Schema::hasColumn('users', 'kyc_needs_document_review')) {
            $q->where('kyc_needs_document_review', true);
        }
        // 'all' = sem filtro extra

        $paginator = $q->orderByDesc('updated_at')->paginate(25)->withQueryString();
        // Na aba Didit, consulta a situação real de cada sessão (com cache curto) para achar divergências.
        $reconciler = $filter === 'didit' ? app(DiditKycReconciler::class) : null;
        $paginator->setCollection(
            $paginator->getCollection()->map(function (User $u) use ($reconciler) {
                $check = $reconciler?->inspectAndFix($u, useCache: true);
                $u->refresh();
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'person_type' => $u->person_type,
                    'kyc_status' => $u->kyc_status,
                    'kyc_provider' => Schema::hasColumn('users', 'kyc_provider') ? $u->kyc_provider : null,
                    'approval_mode' => self::approvalMode($u),
                    'pj_conversion_status' => PjConversion::status($u),
                    'didit_session' => DiditKycReconciler::sessionIdFor($u) !== '',
                    'didit_status_label' => $check['didit']['status_label'] ?? null,
                    'didit_tone' => $check['tone'] ?? null,
                    'didit_mismatch' => (bool) ($check['can_sync'] ?? false),
                    'updated_at' => $u->updated_at?->toIso8601String(),
                ];
            })
        );

        return Inertia::render('Platform/Kyc/Index', [
            'users' => $paginator,
            'filter' => $filter,
            'approved_unseen' => (int) $request->attributes->get('kyc_approved_unseen', 0),
        ]);
    }

    public function show(User $user): Response
    {
        abort_unless($user->role === User::ROLE_INFOPRODUTOR, 404);

        $profile = MerchantProfileSnapshot::forUser($user);

        $allDocuments = $user->kycDocuments()->orderByDesc('created_at')->get();
        $mapDoc = function (KycDocument $d) {
            $base = route('plataforma.kyc.document', ['document' => $d]);

            return [
                'id' => $d->id,
                'public_token' => $d->public_token,
                'kind' => $d->kind,
                'mime' => $d->original_mime,
                'size_bytes' => $d->size_bytes,
                'superseded_at' => $d->superseded_at?->toIso8601String(),
                'is_active' => $d->superseded_at === null,
                'created_at' => $d->created_at?->toIso8601String(),
                'view_url' => $base,
                'download_url' => $base.'?download=1',
            ];
        };

        $documents = $allDocuments->map($mapDoc)->values();

        return Inertia::render('Platform/Kyc/Show', [
            'merchant' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $profile['phone'] ?? null,
                'whatsapp' => $profile['whatsapp'] ?? null,
                'whatsapp_url' => $profile['whatsapp_url'] ?? null,
                'person_type' => $user->person_type,
                'document' => $user->document,
                'company_name' => $user->company_name,
                'legal_representative_cpf' => $user->legal_representative_cpf,
                'birth_date' => $user->birth_date?->format('Y-m-d'),
                'address_zip' => $user->address_zip,
                'address_street' => $user->address_street,
                'address_number' => $user->address_number,
                'address_complement' => $user->address_complement,
                'address_neighborhood' => $user->address_neighborhood,
                'address_city' => $user->address_city,
                'address_state' => $user->address_state,
                'monthly_revenue_range' => $user->monthly_revenue_range,
                'kyc_status' => $user->kyc_status,
                'kyc_provider' => $user->kyc_provider ?? null,
                'identity_verified' => $user->kyc_identity_verified_at !== null,
                'approval_mode' => self::approvalMode($user),
                'kyc_rejection_reason' => $user->kyc_rejection_reason,
                'kyc_reviewed_at' => $user->kyc_reviewed_at?->toIso8601String(),
                'identity_document_type' => $user->identity_document_type ?? null,
                'company_legal_nature' => $user->company_legal_nature ?? null,
                'kyc_requirements_version' => (int) ($user->kyc_requirements_version ?? 1),
                'pj_conversion' => PjConversion::forFrontend($user),
            ],
            'cnpj_lookup' => CnpjLookup::forKycAdmin($user),
            'documents' => $documents,
            'platform_totp_enabled' => PlatformTotpService::isEnabledFor(request()->user()),
        ]);
    }

    public function approve(Request $request, User $user, PlatformEmailNotifications $platformEmailNotifications): RedirectResponse
    {
        abort_unless($user->role === User::ROLE_INFOPRODUTOR, 404);
        abort_unless($user->kyc_status === User::KYC_PENDING_REVIEW, 422);

        $this->validatePlatformStepUp($request, redirectRoute: 'plataforma.kyc.show');

        $verifiedByDidit = (string) ($user->kyc_provider ?? '') === DiditKycSettings::PROVIDER;
        if (KycRequiredDocuments::diditLeavesCompanyReview($user)) {
            if (! KycRequiredDocuments::hasCompanyPackage($user)) {
                throw ValidationException::withMessages([
                    'kyc' => 'Faltam os documentos da empresa para concluir a análise manual.',
                ]);
            }
        } elseif (! $verifiedByDidit && ! KycRequiredDocuments::hasAllRequired($user)) {
            $missing = implode(', ', KycRequiredDocuments::missingLabelsForUser($user));
            throw ValidationException::withMessages([
                'kyc' => 'Documentos obrigatórios ausentes: '.$missing.'.',
            ]);
        }

        $attrs = [
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
            'kyc_rejection_reason' => null,
            'kyc_reviewed_at' => now(),
            'kyc_reviewed_by' => $request->user()?->id,
        ];
        if (Schema::hasColumn('users', 'kyc_needs_document_review')) {
            $attrs['kyc_needs_document_review'] = false;
        }

        $user->forceFill($attrs)->save();

        PlatformAuditService::log('platform.kyc.approved', ['merchant_id' => $user->id], $request);

        $platformEmailNotifications->kycApproved($user->fresh());
        KycApproved::dispatch($user->fresh());

        return redirect()->route('plataforma.kyc.show', ['user' => $user->id])->with('success', 'Verificação aprovada.');
    }

    public function reject(Request $request, User $user, PlatformEmailNotifications $platformEmailNotifications): RedirectResponse
    {
        abort_unless($user->role === User::ROLE_INFOPRODUTOR, 404);
        abort_unless($user->kyc_status === User::KYC_PENDING_REVIEW, 422);

        $this->validatePlatformStepUp($request, redirectRoute: 'plataforma.kyc.show');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $user->forceFill([
            'kyc_status' => User::KYC_REJECTED,
            'kyc_rejection_reason' => $validated['reason'],
            'kyc_reviewed_at' => now(),
            'kyc_reviewed_by' => $request->user()?->id,
        ])->save();

        PlatformAuditService::log('platform.kyc.rejected', ['merchant_id' => $user->id, 'reason' => $validated['reason']], $request);

        $platformEmailNotifications->kycRejected($user->fresh(), $validated['reason']);
        KycRejected::dispatch($user->fresh(), $validated['reason']);

        return redirect()->route('plataforma.kyc.show', ['user' => $user->id])->with('success', 'Verificação rejeitada. O infoprodutor pode reenviar documentos.');
    }

    public function rejectAndBlock(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === User::ROLE_INFOPRODUTOR, 404);
        abort_unless($user->kyc_status === User::KYC_PENDING_REVIEW, 422);

        $this->validatePlatformStepUp($request, redirectRoute: 'plataforma.kyc.show');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        $blockedDocuments = [];
        DB::transaction(function () use ($request, $user, $validated, &$blockedDocuments) {
            $blockedDocuments = BlockedDocuments::blockMerchant($user, $validated['reason'], $request->user()?->id);

            $attrs = [
                'kyc_status' => User::KYC_BLOCKED,
                'account_status' => 'blocked',
                'kyc_rejection_reason' => $validated['reason'],
                'kyc_reviewed_at' => now(),
                'kyc_reviewed_by' => $request->user()?->id,
            ];
            if (Schema::hasColumn('users', 'kyc_needs_document_review')) {
                $attrs['kyc_needs_document_review'] = false;
            }

            $user->forceFill($attrs)->save();
        });

        PlatformAuditService::log('platform.kyc.rejected_and_blocked', [
            'merchant_id' => $user->id,
            'reason' => $validated['reason'],
            'documents' => $blockedDocuments,
        ], $request);

        return redirect()
            ->route('plataforma.kyc.show', ['user' => $user->id])
            ->with('success', 'Verificação recusada. Os documentos desta conta foram bloqueados e não poderão ser usados em um novo cadastro.');
    }

    public function approvePjConversion(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === User::ROLE_INFOPRODUTOR, 404);
        abort_unless(PjConversion::isPendingReview($user), 422);

        $this->validatePlatformStepUp($request, redirectRoute: 'plataforma.kyc.show');

        $cpfBefore = (string) $user->document;
        $cnpj = PjConversion::cnpj($user);

        app(PjConversionService::class)->approve($user->fresh());

        PlatformAuditService::log('platform.kyc.pj_conversion_approved', [
            'merchant_id' => $user->id,
            'previous_document' => $cpfBefore,
            'cnpj' => $cnpj,
        ], $request);

        return redirect()->route('plataforma.kyc.show', ['user' => $user->id])->with('success', 'Migração para CNPJ aprovada. O CPF anterior ficou como responsável legal.');
    }

    public function rejectPjConversion(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === User::ROLE_INFOPRODUTOR, 404);
        abort_unless(PjConversion::isPendingReview($user), 422);

        $this->validatePlatformStepUp($request, redirectRoute: 'plataforma.kyc.show');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        app(PjConversionService::class)->reject($user->fresh(), $validated['reason']);

        PlatformAuditService::log('platform.kyc.pj_conversion_rejected', [
            'merchant_id' => $user->id,
            'reason' => $validated['reason'],
        ], $request);

        return redirect()->route('plataforma.kyc.show', ['user' => $user->id])->with('success', 'Migração para CNPJ rejeitada. A conta permanece pessoa física e operacional.');
    }

    public function refreshCnpj(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === User::ROLE_INFOPRODUTOR, 404);
        $cnpj = preg_replace('/\D/', '', (string) $user->document) ?? '';
        if (strlen($cnpj) !== 14) {
            $cnpj = PjConversion::cnpj($user) ?? '';
        }
        abort_unless($user->person_type === 'pj' || PjConversion::hasCnpj($user), 422);

        if (strlen($cnpj) !== 14) {
            return redirect()
                ->route('plataforma.kyc.show', ['user' => $user->id])
                ->with('error', 'CNPJ do cadastro inválido para consulta.');
        }

        try {
            $snapshot = CnpjLookup::persistForUser(
                $user->fresh(),
                $cnpj,
                (string) (PjConversion::companyName($user) ?? $user->company_name ?? ''),
                null,
                true,
            );
        } catch (\Throwable $e) {
            PlatformAuditService::log('platform.kyc.cnpj_refresh_failed', [
                'merchant_id' => $user->id,
                'error' => $e->getMessage(),
            ], $request);

            return redirect()
                ->route('plataforma.kyc.show', ['user' => $user->id])
                ->with('error', 'Não foi possível consultar o CNPJ agora. Tente de novo em instantes.');
        }

        $refreshOk = ($snapshot['status'] ?? '') === \App\Services\Cnpj\BrasilApiCnpjClient::STATUS_OK
            && filled($snapshot['razao_social'] ?? null)
            && ($snapshot['has_official_data'] ?? true) !== false
            && empty($snapshot['last_error']);

        PlatformAuditService::log('platform.kyc.cnpj_refreshed', [
            'merchant_id' => $user->id,
            'status' => $snapshot['status'] ?? null,
            'ok' => $refreshOk,
        ], $request);

        if ($refreshOk) {
            return redirect()
                ->route('plataforma.kyc.show', ['user' => $user->id])
                ->with('success', 'Consulta CNPJ atualizada. Compare os dados da Receita com o cadastro.');
        }

        return redirect()
            ->route('plataforma.kyc.show', ['user' => $user->id])
            ->with('error', 'A consulta via API não foi bem-sucedida. Os dados anteriores, se houver, foram mantidos. Atenção na análise.');
    }

    public function downloadDocument(Request $request, KycDocument $document): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        abort_unless($request->user()?->canAccessPlatformPanel(), 403);

        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->disk_path), 404);

        $mime = $document->original_mime ?? 'application/octet-stream';
        $ext = KycUpload::extensionForMime($mime);
        if ($ext === 'bin') {
            $ext = pathinfo($document->disk_path, PATHINFO_EXTENSION) ?: 'bin';
        }

        $filename = 'kyc-document.'.$ext;
        $forceDownload = $request->boolean('download');

        // Inline = abrir no navegador / modal; attachment = baixar arquivo.
        $disposition = $forceDownload ? 'attachment' : 'inline';

        return $disk->response($document->disk_path, $filename, [
            'Content-Type' => $mime,
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Situação da verificação na Didit comparada com o BrasaPay (carregada pela tela do vendedor). */
    public function diditStatus(User $user, DiditKycReconciler $reconciler): JsonResponse
    {
        abort_unless($user->role === User::ROLE_INFOPRODUTOR, 404);

        return response()->json($reconciler->inspectAndFix($user));
    }

    /** Traz para o BrasaPay a decisão atual da Didit (o que o aviso automático deveria ter feito). */
    public function diditSync(Request $request, User $user, DiditKycReconciler $reconciler): RedirectResponse
    {
        abort_unless($user->role === User::ROLE_INFOPRODUTOR, 404);

        try {
            $after = $reconciler->syncFromDidit($user);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('plataforma.kyc.show', ['user' => $user->id])
                ->with('error', 'Não consegui falar com a Didit agora. Tente de novo em instantes.');
        }

        PlatformAuditService::log('platform.kyc.didit_synced', [
            'merchant_id' => $user->id,
            'didit_status' => $after['didit']['status'] ?? null,
            'result' => $after['code'] ?? null,
        ], $request);

        return redirect()->route('plataforma.kyc.show', ['user' => $user->id])
            ->with(($after['can_sync'] ?? false) ? 'error' : 'success', ($after['can_sync'] ?? false)
                ? 'A Didit respondeu, mas o BrasaPay não conseguiu aplicar o resultado. Use a liberação manual se os dados estiverem certos.'
                : 'Resultado da Didit trazido para o BrasaPay. '.($after['message'] ?? ''));
    }

    /**
     * Liberação manual pela plataforma, para quando a Didit não resolve (falha, recusa
     * indevida, vendedor sem conseguir fazer a selfie...). Pede motivo e 2FA, e fica no log.
     */
    public function manualRelease(Request $request, User $user, PlatformEmailNotifications $platformEmailNotifications): RedirectResponse
    {
        abort_unless($user->role === User::ROLE_INFOPRODUTOR, 404);
        abort_if(in_array($user->kyc_status, [User::KYC_APPROVED, User::KYC_BLOCKED], true), 422);

        $this->validatePlatformStepUp($request, redirectRoute: 'plataforma.kyc.show');

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $attrs = [
            'kyc_status' => User::KYC_APPROVED,
            'account_status' => 'approved',
            'kyc_rejection_reason' => null,
            'kyc_reviewed_at' => now(),
            'kyc_reviewed_by' => $request->user()?->id,
        ];
        if (Schema::hasColumn('users', 'kyc_provider')) {
            // Decisão da plataforma vale acima da Didit: avisos atrasados da Didit não desfazem a liberação.
            $attrs['kyc_provider'] = DiditKycSettings::MANUAL;
        }
        if (Schema::hasColumn('users', 'kyc_needs_document_review')) {
            $attrs['kyc_needs_document_review'] = false;
        }
        if (Schema::hasColumn('users', 'kyc_requirements_version')) {
            $attrs['kyc_requirements_version'] = KycRequiredDocuments::VERSION_CURRENT;
        }

        $previous = $user->kyc_status;
        $user->forceFill($attrs)->save();

        PlatformAuditService::log('platform.kyc.manual_release', [
            'merchant_id' => $user->id,
            'previous_status' => $previous,
            'reason' => $validated['reason'],
            'didit_session' => DiditKycReconciler::sessionIdFor($user) !== '',
        ], $request);

        $platformEmailNotifications->kycApproved($user->fresh());
        KycApproved::dispatch($user->fresh());

        return redirect()->route('plataforma.kyc.show', ['user' => $user->id])
            ->with('success', 'Conta liberada manualmente. O vendedor já pode sacar e usar o painel completo.');
    }

    private static function approvalMode(User $user): ?string
    {
        if ((string) ($user->kyc_status ?? '') !== User::KYC_APPROVED) {
            return null;
        }

        if (! Schema::hasColumn('users', 'kyc_provider')) {
            return 'manual';
        }

        if ($user->kyc_reviewed_by) {
            return 'manual';
        }

        return (string) ($user->kyc_provider ?? '') === DiditKycSettings::PROVIDER
            ? 'automatic'
            : 'manual';
    }
}
