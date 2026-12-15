<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Concerns\RequiresPlatformStepUp;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\PlatformAuditService;
use App\Support\CustomerImpersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Admin da plataforma abre o painel do vendedor sem a senha dele, para dar suporte.
 * Somente leitura, 30 minutos, com 2FA do operador e registro no log da plataforma.
 */
class SellerImpersonationController extends Controller
{
    use RequiresPlatformStepUp;

    public function start(Request $request, User $user): RedirectResponse
    {
        $admin = $request->user();
        if (! $admin || ! $admin->canAccessPlatformPanel()) {
            abort(403);
        }

        Gate::authorize('manageMerchantForPlatform', $user);

        if (! $user->canAccessSellerPanel() || $user->canAccessPlatformPanel()) {
            abort(404);
        }

        $this->validatePlatformStepUp($request);

        PlatformAuditService::log('platform.seller.impersonation_started', [
            'seller_id' => $user->id,
            'seller_email' => $user->email,
        ], $request);

        CustomerImpersonation::start($request, $admin, $user, CustomerImpersonation::MODE_SELLER);

        return redirect('/dashboard');
    }
}
