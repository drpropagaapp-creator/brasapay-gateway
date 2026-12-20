<?php

namespace App\Services;

use App\Http\Middleware\ApplyBrandingConfig;
use App\Models\BrandingSetting;
use App\Support\BrandingAssetUrls;
use App\Support\PublicAppUrl;
use Illuminate\Support\Facades\Schema;

/**
 * Dados de marca para templates de e-mail (lê sempre da base; URLs absolutas para imagens).
 */
class BrandingEmailData
{
    /**
     * @return array{app_name: string, theme_primary: string, logo_url: ?string}
     */
    public static function forTenant(?int $tenantId): array
    {
        try {
            if (! Schema::hasTable('branding_settings')) {
                return self::fallback();
            }
        } catch (\Throwable) {
            return self::fallback();
        }

        $global = BrandingSetting::query()->whereNull('tenant_id')->first();
        $globalData = is_array($global?->data) ? $global->data : [];

        if ($tenantId === null) {
            $merged = $globalData;
        } else {
            $tenant = BrandingSetting::query()->where('tenant_id', $tenantId)->first();
            $tenantData = is_array($tenant?->data) ? $tenant->data : [];
            $merged = ApplyBrandingConfig::mergeLayers($globalData, $tenantData);
        }

        return self::normalize($merged);
    }

    /**
     * Converte path/URL de logo em URL absoluta utilizável em clientes de e-mail.
     */
    public static function absoluteAssetUrl(?string $url): ?string
    {
        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        $resolved = BrandingAssetUrls::resolve(trim($url));
        if ($resolved === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $resolved)) {
            return $resolved;
        }

        return PublicAppUrl::to('/'.ltrim($resolved, '/'));
    }

    /**
     * @param  array<string, mixed>  $merged
     * @return array{app_name: string, theme_primary: string, logo_url: ?string}
     */
    private static function normalize(array $merged): array
    {
        $appName = $merged['app_name'] ?? null;
        if (! is_string($appName) || $appName === '') {
            $appName = (string) config('app.name', 'Getfy');
        }

        $primary = $merged['theme_primary'] ?? null;
        if (! is_string($primary) || ! preg_match('/^#[0-9A-Fa-f]{6}$/', $primary)) {
            $primary = (string) config('getfy.theme_primary', '#0050fc');
        }

        $logo = self::firstNonEmptyString(
            $merged['app_logo'] ?? null,
            config('getfy.app_logo'),
            $merged['app_logo_icon'] ?? null,
            config('getfy.app_logo_icon'),
        );

        return [
            'app_name' => $appName,
            'theme_primary' => $primary,
            'logo_url' => self::absoluteAssetUrl($logo),
        ];
    }

    /**
     * @return array{app_name: string, theme_primary: string, logo_url: ?string}
     */
    private static function fallback(): array
    {
        return self::normalize([]);
    }

    private static function firstNonEmptyString(mixed ...$values): string
    {
        foreach ($values as $value) {
            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }
}
