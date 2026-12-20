<?php

namespace App\Console\Commands;

use App\Gateways\PushinPay\PushinPayDriver;
use App\Models\GatewayCredential;
use App\Models\Withdrawal;
use App\Services\MerchantWithdrawalService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class ReconcilePushinPayWithdrawalsCommand extends Command
{
    protected $signature = 'withdrawals:reconcile-pushinpay
                            {--limit=80 : Máximo de saques para checar por execução}
                            {--min-age-minutes=1 : Ignorar registros atualizados há menos de X minutos}
                            {--withdrawal= : ID interno do saque (um registro; ignora min-age)}';

    protected $description = 'Consulta na Pushin Pay saques PIX automáticos ainda pendentes e marca como pagos quando a API já liquidou.';

    public function handle(): int
    {
        if (! Schema::hasTable('withdrawals')) {
            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));
        $minAge = max(0, (int) $this->option('min-age-minutes'));
        $onlyId = $this->option('withdrawal');

        $cred = GatewayCredential::resolveForPayment(null, 'pushinpay');
        if ($cred === null || ! $cred->is_connected) {
            $this->warn('Credencial Pushin Pay (plataforma) não conectada.');

            return self::SUCCESS;
        }

        $credentials = $cred->getDecryptedCredentials();
        if ($credentials === []) {
            return self::SUCCESS;
        }

        $driver = new PushinPayDriver;

        if ($onlyId !== null && $onlyId !== '') {
            $w = Withdrawal::query()->find((int) $onlyId);
            if ($w === null) {
                $this->error('Saque não encontrado.');

                return self::FAILURE;
            }
            $this->reconcileOne($w, $driver, $credentials);

            return self::SUCCESS;
        }

        $q = Withdrawal::query()
            ->where('payout_provider', 'pushinpay')
            ->whereIn('status', ['pending', 'processing'])
            ->orderBy('id');

        if ($minAge > 0) {
            $q->where('updated_at', '<=', now()->subMinutes($minAge));
        }

        $rows = $q->limit($limit)->get();
        foreach ($rows as $w) {
            $this->reconcileOne($w, $driver, $credentials);
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    private function reconcileOne(Withdrawal $w, PushinPayDriver $driver, array $credentials): void
    {
        if (! in_array($w->status, ['pending', 'processing'], true) || $w->payout_provider !== 'pushinpay') {
            $this->warn('Saque ignorado (não está pending/pushinpay).');

            return;
        }

        $tx = trim((string) $w->payout_external_id);
        if ($tx === '') {
            $this->warn('Saque #'.$w->id.' sem ID externo na Pushin Pay.');

            return;
        }

        try {
            $status = $driver->getCashOutStatus($tx, $credentials);
        } catch (\Throwable $e) {
            $this->error('Falha ao consultar saque #'.$w->id.': '.$e->getMessage());

            return;
        }

        if ($status === 'paid') {
            MerchantWithdrawalService::markPaid($w->fresh());
            $this->info('Saque #'.$w->id.' marcado como pago.');

            return;
        }

        if (in_array($status, ['failed', 'cancelled'], true)) {
            MerchantWithdrawalService::markFailed($w->fresh(), 'Payout Pushin Pay falhou (comando): '.(string) $status);
            $this->warn('Saque #'.$w->id.' marcado como falhou.');
        }
    }
}
