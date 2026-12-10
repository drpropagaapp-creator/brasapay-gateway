<?php

namespace App\Support;

use App\Models\GatewayCredential;

/**
 * A InfinitePay não tem split nem subconta: todo pagamento cai na conta dona da chave, e o
 * contrato (cl. 4.3) exige que a venda seja dessa conta. Por isso ela só entra no roteamento
 * dos tenants listados em "allowed_tenant_ids" da credencial.
 *
 * - Lista de IDs ("4, 884, 941"): só esses sellers.
 * - "*": todos os sellers, inclusive os cadastrados depois (decisão do dono: os sellers vendem
 *   os produtos da agência, que é a vendedora na InfinitePay).
 * - Vazio: ninguém.
 */
final class InfinitePayTenantGuard
{
    public const SLUG = 'infinitepay';

    public const ALL_TENANTS = '*';

    /**
     * @param  list<string>  $slugs
     * @return list<string>
     */
    public static function filter(?int $tenantId, array $slugs): array
    {
        if (! in_array(self::SLUG, $slugs, true) || self::allows($tenantId)) {
            return $slugs;
        }

        return array_values(array_filter($slugs, fn ($slug) => $slug !== self::SLUG));
    }

    public static function allows(?int $tenantId): bool
    {
        if ($tenantId === null || $tenantId <= 0) {
            return false;
        }

        $allowed = self::allowedTenants();

        return isset($allowed[self::ALL_TENANTS]) || isset($allowed[$tenantId]);
    }

    /**
     * @return array<int|string, true>
     */
    private static function allowedTenants(): array
    {
        // Sem cache estático: workers de fila vivem muito e a lista pode mudar no painel.
        $allowed = [];
        $credentials = GatewayCredential::query()
            ->whereNull('tenant_id')
            ->where('gateway_slug', self::SLUG)
            ->get();
        foreach ($credentials as $credential) {
            $raw = (string) ($credential->getDecryptedCredentials()['allowed_tenant_ids'] ?? '');
            foreach (preg_split('/[\s,;]+/', $raw) ?: [] as $id) {
                if ($id === self::ALL_TENANTS) {
                    $allowed[self::ALL_TENANTS] = true;
                } elseif (ctype_digit($id) && (int) $id > 0) {
                    $allowed[(int) $id] = true;
                }
            }
        }

        return $allowed;
    }
}
