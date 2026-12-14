<?php

namespace App\Services\Mcp;

use App\Models\McpCredential;
use App\Models\McpOauthAccessToken;
use App\Models\McpOauthClient;

class McpCredentialService
{
    /**
     * @return array{credential: McpCredential, token: string}
     */
    public function activate(int $tenantId): array
    {
        $existing = McpCredential::query()->forTenant($tenantId)->first();
        if ($existing !== null) {
            return $this->rotate($existing);
        }

        $parts = McpCredential::issueTokenParts();
        $credential = McpCredential::query()->create([
            'tenant_id' => $tenantId,
            'public_id' => $parts['public_id'],
            'token_hash' => McpCredential::hashToken($parts['plain']),
            'token_suffix' => $parts['suffix'],
            'is_active' => true,
        ]);

        return [
            'credential' => $credential,
            'token' => $parts['plain'],
        ];
    }

    /**
     * @return array{credential: McpCredential, token: string}
     */
    public function rotate(McpCredential $credential): array
    {
        $parts = McpCredential::issueTokenParts();
        $credential->forceFill([
            'public_id' => $parts['public_id'],
            'token_hash' => McpCredential::hashToken($parts['plain']),
            'token_suffix' => $parts['suffix'],
            'is_active' => true,
            'last_used_at' => null,
        ])->save();

        return [
            'credential' => $credential->fresh() ?? $credential,
            'token' => $parts['plain'],
        ];
    }

    public function findActiveByPlainToken(string $plain): ?McpCredential
    {
        $publicId = McpCredential::parsePublicId($plain);
        if ($publicId === null) {
            return null;
        }

        $credential = McpCredential::query()
            ->active()
            ->where('public_id', $publicId)
            ->first();

        if ($credential === null || ! $credential->verifyToken($plain)) {
            return null;
        }

        return $credential;
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(?McpCredential $credential, string $serverUrl, ?int $tenantId = null): array
    {
        $apps = $tenantId !== null ? $this->oauthApps($tenantId) : [];
        $tokenActive = $credential !== null && $credential->is_active;

        return [
            'connected' => $tokenActive || $apps !== [],
            'token_active' => $tokenActive,
            'apps' => $apps,
            'public_id' => $credential?->public_id,
            'masked_token' => $credential?->maskedToken(),
            'created_at' => $credential?->created_at?->toIso8601String(),
            'last_used_at' => $credential?->last_used_at?->toIso8601String(),
            'server_url' => $serverUrl,
        ];
    }

    /**
     * IAs conectadas pelo login (OAuth) que ainda podem renovar o acesso.
     *
     * @return list<array{name: string, last_used_at: ?string, connected_at: ?string}>
     */
    public function oauthApps(int $tenantId): array
    {
        $rows = McpOauthAccessToken::query()
            ->where('tenant_id', $tenantId)
            ->where('audience', McpOauthAccessToken::AUDIENCE_SELLER)
            ->where(function ($q) {
                $q->where('refresh_expires_at', '>', now())->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('last_used_at')
            ->get(['client_id', 'last_used_at', 'created_at']);
        if ($rows->isEmpty()) {
            return [];
        }
        $names = McpOauthClient::query()->whereIn('client_id', $rows->pluck('client_id')->unique())->pluck('client_name', 'client_id');

        return $rows->groupBy('client_id')->map(function ($group, $clientId) use ($names) {
            return [
                'name' => (string) ($names[$clientId] ?? 'Assistente de IA'),
                'last_used_at' => $group->max('last_used_at')?->toIso8601String(),
                'connected_at' => $group->min('created_at')?->toIso8601String(),
            ];
        })->values()->all();
    }
}
