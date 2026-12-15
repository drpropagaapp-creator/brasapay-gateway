<?php

namespace App\Listeners;

use App\Http\Controllers\PanelPwaController;
use App\Models\PanelPushSubscription;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Log;

/**
 * Sair da conta no app das lojas desliga o aparelho registrado nesse login. Sem isso, o celular seguiria recebendo
 * os avisos de venda de uma conta que saiu (mesma regra do app EVIA).
 */
class DisableAppPushDeviceOnLogout
{
    public function handle(Logout $event): void
    {
        try {
            $session = request()->hasSession() ? request()->session() : null;
            $id = $session?->get(PanelPwaController::APP_DEVICE_SESSION_KEY);
            if (! $id || ! $event->user) {
                return;
            }

            PanelPushSubscription::query()
                ->whereKey($id)
                ->where('user_id', $event->user->getAuthIdentifier())
                ->where('provider', PanelPushSubscription::PROVIDER_APP)
                ->delete();

            $session->forget(PanelPwaController::APP_DEVICE_SESSION_KEY);
        } catch (\Throwable $e) {
            Log::warning('DisableAppPushDeviceOnLogout: falha ao desligar o aparelho', ['message' => $e->getMessage()]);
        }
    }
}
