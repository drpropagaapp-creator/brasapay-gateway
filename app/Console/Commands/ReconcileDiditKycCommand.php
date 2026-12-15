<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\DiditKycReconciler;
use App\Support\DiditKycSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Rede de segurança do KYC: se o aviso (webhook) da Didit não chegou, consulta a Didit
 * e aplica a decisão no BrasaPay. Só olha vendedores ainda sem decisão e com link recente.
 */
class ReconcileDiditKycCommand extends Command
{
    protected $signature = 'kyc:reconcile-didit
                            {--limit=50 : Máximo de vendedores por execução}
                            {--days=8 : Só sessões abertas nos últimos X dias (o link da Didit vale 7)}
                            {--user= : Conferir um vendedor específico (id)}';

    protected $description = 'Confere na Didit as verificações sem decisão e traz para o BrasaPay o que já foi decidido.';

    public function handle(DiditKycReconciler $reconciler): int
    {
        if (! DiditKycSettings::isReady() || ! Schema::hasColumn('users', 'kyc_external_session_id')) {
            return self::SUCCESS;
        }

        $q = User::query()
            ->where('role', User::ROLE_INFOPRODUTOR)
            ->whereNotNull('kyc_external_session_id')
            ->where('kyc_external_session_id', '!=', '')
            ->where('kyc_provider', DiditKycSettings::PROVIDER);

        if ($this->option('user')) {
            $q->whereKey((int) $this->option('user'));
        } else {
            $q->whereIn('kyc_status', [User::KYC_NOT_SUBMITTED, User::KYC_PENDING_REVIEW])
                ->where('updated_at', '>=', now()->subDays(max(1, (int) $this->option('days'))));
            if (Schema::hasColumn('users', 'kyc_identity_verified_at')) {
                $q->whereNull('kyc_identity_verified_at');
            }
        }

        $fixed = 0;
        foreach ($q->orderByDesc('updated_at')->limit(max(1, (int) $this->option('limit')))->get() as $user) {
            $after = $reconciler->inspectAndFix($user);
            if ($after['auto_synced'] ?? false) {
                $fixed++;
                $this->line("Vendedor {$user->id}: {$after['didit']['status_label']} trazido da Didit.");
            }
        }

        $this->info("Conferência Didit concluída. Corrigidos: {$fixed}.");

        return self::SUCCESS;
    }
}
