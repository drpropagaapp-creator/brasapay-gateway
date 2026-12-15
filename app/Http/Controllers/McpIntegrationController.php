<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\LogsSellerActivity;
use App\Models\McpCredential;
use App\Services\Mcp\McpCredentialService;
use App\Services\Mcp\McpOauthService;
use App\Services\SellerActivityLogService;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class McpIntegrationController extends Controller
{
    use LogsSellerActivity;

    public function __construct(
        private readonly McpCredentialService $credentials,
        private readonly McpOauthService $oauth,
    ) {}

    /**
     * Página "BrasaPay MCP": passo a passo por IA (login, sem chave), IAs conectadas
     * e, para desenvolvedores, o token fixo.
     */
    public function show(): InertiaResponse
    {
        $tenantId = $this->tenantId();
        $credential = McpCredential::query()->forTenant($tenantId)->first();

        return Inertia::render('Integrations/Mcp', [
            'mcp' => $this->credentials->toPublicArray($credential, $this->serverUrl(), $tenantId),
            'is_team' => (bool) auth()->user()?->isTeam(),
            'docs_url' => url('/docs/mcp'),
        ]);
    }

    public function store(): JsonResponse
    {
        if ($denied = $this->denyTeamMember()) {
            return $denied;
        }
        $tenantId = $this->tenantId();
        $existing = McpCredential::query()->forTenant($tenantId)->first();
        $issued = $this->credentials->activate($tenantId);

        $this->logSellerActivity(
            $existing === null
                ? SellerActivityLogService::INTEGRATION_MCP_ACTIVATED
                : SellerActivityLogService::INTEGRATION_MCP_ROTATED,
            $issued['credential'],
            ['name' => 'MCP']
        );

        return response()->json([
            'mcp' => $this->credentials->toPublicArray($issued['credential'], $this->serverUrl(), $tenantId),
            'token' => $issued['token'],
            'server_url' => $this->serverUrl(),
        ], $existing === null ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function rotate(): JsonResponse
    {
        if ($denied = $this->denyTeamMember()) {
            return $denied;
        }
        $tenantId = $this->tenantId();
        $credential = McpCredential::query()->forTenant($tenantId)->first();
        if ($credential === null) {
            return response()->json(['message' => 'Ative o MCP antes de rotacionar o token.'], Response::HTTP_NOT_FOUND);
        }

        $issued = $this->credentials->rotate($credential);
        $this->logSellerActivity(SellerActivityLogService::INTEGRATION_MCP_ROTATED, $issued['credential'], [
            'name' => 'MCP',
        ]);

        return response()->json([
            'mcp' => $this->credentials->toPublicArray($issued['credential'], $this->serverUrl(), $tenantId),
            'token' => $issued['token'],
            'server_url' => $this->serverUrl(),
        ]);
    }

    public function destroy(): JsonResponse
    {
        if ($denied = $this->denyTeamMember()) {
            return $denied;
        }
        $tenantId = $this->tenantId();
        $credential = McpCredential::query()->forTenant($tenantId)->first();
        $hasApps = $this->credentials->oauthApps($tenantId) !== [];
        if ($credential === null && ! $hasApps) {
            return response()->json(['message' => 'MCP não está ativo.'], Response::HTTP_NOT_FOUND);
        }

        if ($credential !== null) {
            $this->logSellerActivity(SellerActivityLogService::INTEGRATION_MCP_REVOKED, $credential, [
                'name' => 'MCP',
            ]);
        }
        // Desconecta tudo: as IAs que entraram pelo login e o token de desenvolvedor.
        $this->oauth->revokeTenantTokens($tenantId);
        $credential?->delete();

        return response()->json([
            'mcp' => $this->credentials->toPublicArray(null, $this->serverUrl(), $tenantId),
        ]);
    }

    /**
     * O token MCP lê vendas e altera qualquer produto da conta, sem o recorte de
     * permissões/produtos da equipe. Por isso só o titular da conta gerencia.
     */
    private function denyTeamMember(): ?JsonResponse
    {
        if (auth()->user()?->isTeam()) {
            return response()->json(['message' => 'Somente o titular da conta pode gerenciar o MCP.'], Response::HTTP_FORBIDDEN);
        }

        return null;
    }

    private function tenantId(): int
    {
        return (int) auth()->user()->tenant_id;
    }

    private function serverUrl(): string
    {
        return url('/mcp');
    }
}
