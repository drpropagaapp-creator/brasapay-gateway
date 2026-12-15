<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\LogsSellerActivity;
use App\Models\AccountDeletionRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Encerrar minha conta" (Meu perfil). Exigência do Google Play e da App Store: o seller pede pelo próprio app.
 *
 * O pedido fica pendente para a equipe da plataforma, que confere saldo, saques e disputas antes de excluir. Até lá
 * o seller pode desistir. Registros financeiros (vendas, saques, notas) ficam guardados pelo prazo legal.
 */
class AccountDeletionRequestController extends Controller
{
    use LogsSellerActivity;

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);

        if (! Hash::check($validated['current_password'], (string) $user->password)) {
            return back()->withErrors(['current_password' => 'Senha incorreta.']);
        }

        if (! Schema::hasTable('account_deletion_requests')) {
            return back()->with('error', 'Não foi possível registrar o pedido agora. Tente de novo mais tarde.');
        }

        $existing = AccountDeletionRequest::pendingFor((int) $user->id);
        if (! $existing) {
            $existing = AccountDeletionRequest::create([
                'user_id' => $user->id,
                'tenant_id' => $user->tenant_id,
                'status' => AccountDeletionRequest::STATUS_PENDING,
                'reason' => $validated['reason'] ?? null,
                'source' => str_contains((string) $request->userAgent(), 'BrasaPay-App/') ? 'app' : 'web',
                'requested_at' => now(),
            ]);

            $this->logSellerActivity('account.deletion_requested', $existing, ['source' => $existing->source]);
            Log::info('AccountDeletionRequest: pedido de encerramento', ['user_id' => $user->id, 'request_id' => $existing->id]);
        }

        return redirect()->route('profile.index')
            ->with('success', 'Pedido de encerramento recebido. A equipe confere saldo e saques e conclui em até 15 dias.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $user = $request->user();
        $pending = Schema::hasTable('account_deletion_requests')
            ? AccountDeletionRequest::pendingFor((int) $user->id)
            : null;

        if ($pending) {
            $pending->update(['status' => AccountDeletionRequest::STATUS_CANCELLED, 'cancelled_at' => now()]);
            $this->logSellerActivity('account.deletion_cancelled', $pending);
        }

        return redirect()->route('profile.index')->with('success', 'Pedido de encerramento cancelado. Sua conta continua ativa.');
    }

    /** Página pública "Excluir conta" (o Google Play pede o link na ficha do app). */
    public function publicPage(): Response
    {
        return Inertia::render('Legal/AccountDeletion', [
            'title' => 'Excluir sua conta',
            'app_name' => (string) config('getfy.app_name', 'BrasaPay'),
            'support_email' => $this->supportEmail(),
        ]);
    }

    /**
     * E-mail publicado em /ajuda e /excluir-conta.
     *
     * Ordem: BRASAPAY_SUPPORT_EMAIL (se o ambiente do container tiver), depois o e-mail de contato de privacidade
     * salvo no painel (Configurações → LGPD e documentos legais), e por último o remetente padrão.
     * O container monta o próprio .env a partir do .env.example: o .env do servidor não chega até aqui.
     */
    private function supportEmail(): string
    {
        $fromEnv = trim((string) config('mobile_app.support_email'));
        if ($fromEnv !== '') {
            return $fromEnv;
        }

        try {
            $privacy = app(\App\Services\LegalDocumentsService::class)->privacyContactEmail();
            if (filter_var($privacy, FILTER_VALIDATE_EMAIL)
                && $privacy !== \App\Support\LegalDocumentDefaults::defaultPrivacyContactPlaceholder()) {
                return $privacy;
            }
        } catch (\Throwable) {
            //
        }

        return (string) (config('mail.from.address') ?: '');
    }

    /** Página pública de ajuda (URL de suporte exigida pela App Store). */
    public function helpPage(): Response
    {
        return Inertia::render('Legal/Help', [
            'title' => 'Ajuda',
            'app_name' => (string) config('getfy.app_name', 'BrasaPay'),
            'support_email' => $this->supportEmail(),
        ]);
    }
}
