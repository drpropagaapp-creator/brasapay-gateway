<?php

namespace App\Services;

use App\Models\User;
use App\Support\DiditKycSettings;
use App\Support\DiditWebhookSignature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Compara o que a Didit decidiu com o que o BrasaPay registrou para o vendedor.
 *
 * O caminho normal é o webhook da Didit; isto cobre o caso de o aviso não chegar
 * (site fora do ar, assinatura, rede): o admin vê a diferença e pode trazer o resultado,
 * e o agendador faz a mesma conferência sozinho.
 */
class DiditKycReconciler
{
    /** Situações da Didit que já são decisão (ou pedem ação) e devem refletir no BrasaPay. */
    public const ACTIONABLE = ['Approved', 'Declined', 'Kyc Expired', 'In Review'];

    public function __construct(
        protected DiditSessionClient $client,
        protected DiditKycSync $sync,
    ) {}

    public static function sessionIdFor(User $user): string
    {
        if (! Schema::hasColumn('users', 'kyc_external_session_id')) {
            return '';
        }

        return trim((string) ($user->kyc_external_session_id ?? ''));
    }

    /**
     * Situação dos dois lados e o veredito, pronto para a tela do admin.
     *
     * @return array<string, mixed>
     */
    public function inspect(User $user, bool $useCache = false): array
    {
        $sessionId = self::sessionIdFor($user);
        $base = [
            'enabled' => DiditKycSettings::isEnabled(),
            'ready' => DiditKycSettings::isReady(),
            'has_session' => $sessionId !== '',
            'provider' => (string) ($user->kyc_provider ?? ''),
            'brasapay' => $this->brasapaySide($user),
            'didit' => null,
        ];

        if ($sessionId === '') {
            return $base + $this->verdict('no_session', 'neutral', 'Este vendedor ainda não abriu a verificação na Didit.');
        }

        if (! DiditKycSettings::isReady()) {
            return $base + $this->verdict('not_ready', 'warning', 'A Didit não está configurada (chave da API). Não dá para consultar agora.');
        }

        try {
            $raw = $useCache
                ? Cache::remember('didit:decision:'.$sessionId, 120, fn () => $this->client->decision($sessionId))
                : $this->client->decision($sessionId);
        } catch (\Throwable $e) {
            report($e);

            return $base + $this->verdict('api_error', 'warning', 'Não consegui falar com a Didit agora. Tente de novo em instantes.');
        }

        $didit = $this->summarize($raw);
        $base['didit'] = $didit;

        return $base + $this->compare($user, (string) $didit['status']);
    }

    /**
     * Confere e, se a Didit já decidiu e o BrasaPay não acompanhou, aplica sozinho.
     * O admin não precisa aprovar nada que a Didit já aprovou.
     *
     * @return array<string, mixed>
     */
    public function inspectAndFix(User $user, bool $useCache = false): array
    {
        $check = $this->inspect($user, $useCache);
        if (! ($check['can_sync'] ?? false)) {
            return $check;
        }

        try {
            $after = $this->syncFromDidit($user);
        } catch (\Throwable $e) {
            report($e);

            return $check;
        }

        PlatformAuditService::log('platform.kyc.didit_auto_synced', [
            'merchant_id' => $user->id,
            'didit_status' => $check['didit']['status'] ?? null,
            'result' => $after['code'] ?? null,
        ]);

        if (! ($after['can_sync'] ?? false)) {
            $after['auto_synced'] = true;
            $after['message'] = 'O aviso da Didit não tinha chegado. O BrasaPay acabou de buscar o resultado e aplicar sozinho. '.$after['message'];
        }

        return $after;
    }

    /**
     * Aplica no BrasaPay a decisão atual da Didit (o mesmo que o webhook faria).
     *
     * @return array<string, mixed> situação depois da sincronização
     */
    public function syncFromDidit(User $user): array
    {
        $sessionId = self::sessionIdFor($user);
        if ($sessionId === '') {
            return $this->inspect($user);
        }

        $raw = $this->client->decision($sessionId);
        $status = trim((string) ($raw['status'] ?? ''));
        if ($status !== '') {
            $this->sync->apply([
                'status' => $status,
                'session_id' => $sessionId,
                'webhook_type' => 'status.updated',
                'vendor_data' => (string) $user->id,
            ], DiditWebhookSignature::FULL);
        }
        Cache::forget('didit:decision:'.$sessionId);

        return $this->inspect($user->fresh());
    }

    /**
     * @return array<string, mixed>
     */
    private function brasapaySide(User $user): array
    {
        return [
            'kyc_status' => (string) ($user->kyc_status ?? ''),
            'identity_verified' => Schema::hasColumn('users', 'kyc_identity_verified_at') && $user->kyc_identity_verified_at !== null,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function summarize(array $raw): array
    {
        $idv = $this->first($raw['id_verifications'] ?? $raw['id_verification'] ?? null);
        $warnings = [];
        foreach (['id_verifications', 'liveness_checks', 'face_matches', 'aml_screenings', 'ip_analyses', 'database_validations'] as $key) {
            foreach ((array) ($raw[$key] ?? []) as $feature) {
                foreach ((array) (is_array($feature) ? ($feature['warnings'] ?? []) : []) as $w) {
                    $text = is_array($w) ? (string) ($w['short_description'] ?? $w['risk'] ?? '') : (string) $w;
                    if ($text !== '' && ! in_array($text, $warnings, true)) {
                        $warnings[] = $text;
                    }
                }
            }
        }

        return [
            'status' => (string) ($raw['status'] ?? ''),
            'status_label' => self::statusLabel((string) ($raw['status'] ?? '')),
            'session_number' => $raw['session_number'] ?? null,
            'full_name' => is_array($idv) ? ($idv['full_name'] ?? null) : null,
            'document_type' => is_array($idv) ? ($idv['document_type'] ?? null) : null,
            'warnings' => array_slice($warnings, 0, 6),
            'created_at' => $raw['created_at'] ?? null,
        ];
    }

    private function first(mixed $value): ?array
    {
        if (! is_array($value) || $value === []) {
            return null;
        }

        return array_is_list($value) ? (is_array($value[0] ?? null) ? $value[0] : null) : $value;
    }

    /**
     * @return array<string, mixed>
     */
    private function compare(User $user, string $status): array
    {
        $kyc = (string) ($user->kyc_status ?? '');
        $released = $kyc === User::KYC_APPROVED
            || (Schema::hasColumn('users', 'kyc_identity_verified_at') && $user->kyc_identity_verified_at !== null);
        $manual = (string) ($user->kyc_provider ?? '') === DiditKycSettings::MANUAL;

        if ($manual) {
            return $this->verdict('manual', 'neutral', 'Esta conta foi decidida manualmente pela plataforma. O resultado da Didit não muda mais nada nela.');
        }

        return match ($status) {
            'Approved' => $released
                ? $this->verdict('ok_approved', 'ok', 'Aprovado na Didit e liberado no BrasaPay automaticamente. Você não precisa fazer nada.')
                : $this->verdict('mismatch_approved', 'danger', 'A Didit aprovou, mas o BrasaPay ainda não liberou. O sistema tenta de novo sozinho; se continuar assim, use a liberação manual.', true),
            'Declined', 'Kyc Expired' => $kyc === User::KYC_REJECTED
                ? $this->verdict('ok_declined', 'warning', 'A Didit recusou e o BrasaPay já registrou. O vendedor pode tentar de novo, ou você pode liberar manualmente.')
                : $this->verdict('mismatch_declined', 'danger', 'A Didit recusou, mas o BrasaPay ainda não registrou. O sistema tenta de novo sozinho.', true),
            'In Review' => $kyc === User::KYC_PENDING_REVIEW || $released
                ? $this->verdict('in_review', 'warning', 'A Didit ficou em dúvida e pediu revisão. Essa é a única situação em que você decide: aprove ou rejeite aqui embaixo.')
                : $this->verdict('mismatch_review', 'danger', 'A Didit pediu revisão, mas o BrasaPay não mostra a conta em análise. O sistema tenta de novo sozinho.', true),
            'Not Started' => $this->verdict('not_started', 'neutral', 'O vendedor abriu o link, mas ainda não começou (sem foto do documento nem selfie).'),
            'In Progress' => $this->verdict('in_progress', 'neutral', 'O vendedor está fazendo a verificação na Didit agora.'),
            'Expired', 'Abandoned' => $this->verdict('expired', 'warning', 'O link da Didit venceu ou foi abandonado. O vendedor precisa começar de novo pelo Financeiro › Seus dados.'),
            default => $this->verdict('unknown', 'neutral', 'Situação na Didit: '.($status !== '' ? $status : 'sem informação').'.'),
        };
    }

    /**
     * @return array{code: string, tone: string, message: string, can_sync: bool}
     */
    private function verdict(string $code, string $tone, string $message, bool $canSync = false): array
    {
        return ['code' => $code, 'tone' => $tone, 'message' => $message, 'can_sync' => $canSync];
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'Approved' => 'Aprovado',
            'Declined' => 'Recusado',
            'In Review' => 'Em revisão',
            'Not Started' => 'Não iniciado',
            'In Progress' => 'Em andamento',
            'Expired' => 'Link vencido',
            'Abandoned' => 'Abandonado',
            'Kyc Expired' => 'Documento vencido',
            'Resubmitted' => 'Reenviado',
            'Awaiting User' => 'Aguardando o vendedor',
            '' => '—',
            default => $status,
        };
    }
}
