<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

class VakinhaAccess
{
    public const SETTING_ENABLED = 'vakinha_enabled';

    public const MODE_INHERIT = 'inherit';

    public const MODE_ENABLED = 'enabled';

    public const MODE_DISABLED = 'disabled';

    public static function globalEnabled(): bool
    {
        $raw = Setting::get(self::SETTING_ENABLED, '0', null);

        return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
    }

    public static function setEnabled(bool $enabled): void
    {
        Setting::set(self::SETTING_ENABLED, $enabled ? '1' : '0', null);
    }

    public static function tenantOverride(?int $tenantId): ?bool
    {
        if ($tenantId === null || $tenantId < 1) {
            return null;
        }

        $row = Setting::query()
            ->where('key', self::SETTING_ENABLED)
            ->where('tenant_id', $tenantId)
            ->first();

        if ($row === null) {
            return null;
        }

        return filter_var($row->value, FILTER_VALIDATE_BOOLEAN);
    }

    public static function tenantMode(?int $tenantId): string
    {
        $override = self::tenantOverride($tenantId);
        if ($override === null) {
            return self::MODE_INHERIT;
        }

        return $override ? self::MODE_ENABLED : self::MODE_DISABLED;
    }

    public static function setTenantMode(int $tenantId, string $mode): void
    {
        if ($mode === self::MODE_INHERIT) {
            Setting::query()
                ->where('key', self::SETTING_ENABLED)
                ->where('tenant_id', $tenantId)
                ->delete();
            Cache::forget('setting.'.$tenantId.'.'.self::SETTING_ENABLED);

            return;
        }

        Setting::set(
            self::SETTING_ENABLED,
            $mode === self::MODE_ENABLED ? '1' : '0',
            $tenantId
        );
    }

    public static function setTenantEnabled(int $tenantId, bool $enabled): void
    {
        self::setTenantMode($tenantId, $enabled ? self::MODE_ENABLED : self::MODE_DISABLED);
    }

    public static function effectiveForTenant(?int $tenantId): bool
    {
        $override = self::tenantOverride($tenantId);
        if ($override !== null) {
            return $override;
        }

        return self::globalEnabled();
    }
}
