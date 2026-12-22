<?php

namespace App\Support;

use App\Models\ApiApplication;
use App\Models\ApiKey;
use Illuminate\Support\Facades\Schema;

/**
 * Listagem admin das chaves de API em uso de um infoprodutor.
 * Nunca inclui secret, hash ou material criptografado.
 */
final class MerchantAdminApiKeysListing
{
    public static function totalCount(?int $tenantId): int
    {
        return count(self::forTenant($tenantId));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function forTenant(?int $tenantId): array
    {
        if ($tenantId === null || ! Schema::hasTable('api_applications')) {
            return [];
        }

        $keys = [];

        $applications = ApiApplication::query()
            ->forTenant($tenantId)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();

        foreach ($applications as $application) {
            if (! $application->isLegacyKeyActive()) {
                continue;
            }

            $keys[] = self::legacyPayload($application);
        }

        if (! Schema::hasTable('api_keys') || $applications->isEmpty()) {
            return $keys;
        }

        $applicationIds = $applications->pluck('id')->all();
        $applicationNames = $applications->pluck('name', 'id');

        $scoped = ApiKey::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('api_application_id', $applicationIds)
            ->active()
            ->orderByDesc('id')
            ->get();

        foreach ($scoped as $apiKey) {
            $keys[] = self::scopedPayload($apiKey, $applicationNames[$apiKey->api_application_id] ?? null);
        }

        return $keys;
    }

    /**
     * @return array<string, mixed>
     */
    private static function legacyPayload(ApiApplication $application): array
    {
        $scopes = is_array($application->scopes) && $application->scopes !== []
            ? $application->scopes
            : ApiScopes::legacyDefaults();

        return [
            'id' => 'legacy-'.$application->id,
            'type' => 'legacy',
            'name' => $application->name ?: 'Integração principal',
            'application_name' => $application->name ?: 'Integração API PIX',
            'public_key_masked' => self::maskPublicKey($application->public_key),
            'scopes' => array_values($scopes),
            'scope_labels' => self::scopeLabels($scopes, true),
            'is_active' => true,
            'last_used_at' => null,
            'created_at' => $application->created_at?->toIso8601String(),
            'expires_at' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function scopedPayload(ApiKey $apiKey, ?string $applicationName): array
    {
        $scopes = is_array($apiKey->scopes) ? $apiKey->scopes : [];

        return [
            'id' => $apiKey->id,
            'type' => 'scoped',
            'name' => $apiKey->name ?: 'Chave de API',
            'application_name' => $applicationName ?: 'Integração API PIX',
            'public_key_masked' => self::maskPublicKey($apiKey->public_key),
            'scopes' => array_values($scopes),
            'scope_labels' => self::scopeLabels($scopes, false),
            'is_active' => true,
            'last_used_at' => $apiKey->last_used_at?->toIso8601String(),
            'created_at' => $apiKey->created_at?->toIso8601String(),
            'expires_at' => $apiKey->expires_at?->toIso8601String(),
        ];
    }

    /**
     * @param  list<string>  $scopes
     * @return list<string>
     */
    private static function scopeLabels(array $scopes, bool $legacy): array
    {
        if ($legacy || in_array(ApiScopes::WILDCARD, $scopes, true)) {
            return ['Acesso completo'];
        }

        $catalog = ApiScopes::catalog();
        $labels = [];
        foreach ($scopes as $scope) {
            if (! is_string($scope) || $scope === '') {
                continue;
            }
            $labels[] = $catalog[$scope]['label'] ?? $scope;
        }

        return $labels !== [] ? $labels : ['Sem permissões'];
    }

    public static function maskPublicKey(?string $key): string
    {
        if (! is_string($key) || $key === '') {
            return '—';
        }
        if (strlen($key) < 16) {
            return $key;
        }

        return substr($key, 0, 10).'...'.substr($key, -6);
    }
}
