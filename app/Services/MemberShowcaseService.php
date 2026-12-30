<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * Vitrine da área de membros: os outros produtos do mesmo vendedor, abertos para quem já
 * comprou e com cadeado para quem ainda não tem. É opcional e configurada por área.
 */
class MemberShowcaseService
{
    public const DEFAULT_TITLE = 'Todos os produtos';

    private const MAX_PRODUCTS = 60;

    /** @return array{enabled: bool, title: string, hidden_product_ids: list<string>} */
    public static function normalize(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $title = is_scalar($raw['title'] ?? null) ? trim(strip_tags((string) $raw['title'])) : '';
        $hidden = is_array($raw['hidden_product_ids'] ?? null) ? $raw['hidden_product_ids'] : [];

        return [
            'enabled' => filter_var($raw['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'title' => $title !== '' ? mb_substr($title, 0, 80) : self::DEFAULT_TITLE,
            'hidden_product_ids' => array_values(array_unique(array_filter(
                array_map(fn ($id) => is_scalar($id) ? trim((string) $id) : '', $hidden)
            ))),
        ];
    }

    /** @return array{enabled: bool, title: string, hidden_product_ids: list<string>} */
    public function settings(Product $area): array
    {
        return self::normalize($area->member_area_config['showcase'] ?? null);
    }

    /**
     * Outros produtos do vendedor desta área, do mais barato ao mais caro.
     *
     * @return Collection<int, Product>
     */
    public function otherProducts(Product $area): Collection
    {
        if ($area->tenant_id === null) {
            return collect();
        }

        return Product::query()
            ->where('tenant_id', $area->tenant_id)
            ->where('id', '!=', $area->id)
            ->whereNotIn('id', $this->settings($area)['hidden_product_ids'])
            ->orderBy('price')
            ->orderBy('name')
            ->limit(self::MAX_PRODUCTS)
            ->get();
    }

    public function canBeSold(Product $product): bool
    {
        return (string) $product->checkout_slug !== '' && $product->isAvailableForPurchase();
    }

    /** @return array<string, mixed> */
    public function card(Product $product, bool $hasAccess, ?string $accessUrl = null): array
    {
        return [
            'id' => (string) $product->id,
            'name' => (string) $product->name,
            'type' => $product->type,
            'image_url' => $product->image ? (new StorageService($product->tenant_id))->url($product->image) : null,
            'price' => $hasAccess ? null : (float) $product->price,
            'currency' => strtoupper((string) ($product->currency ?: 'BRL')),
            'has_access' => $hasAccess,
            'access_url' => $hasAccess ? $accessUrl : null,
            'checkout_url' => $hasAccess ? null : url('/c/'.$product->checkout_slug),
        ];
    }
}
