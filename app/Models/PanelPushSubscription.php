<?php

namespace App\Models;

use App\Support\PanelPushSettings;
use App\Support\VapidEnvKeys;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PanelPushSubscription extends Model
{
    public const PROVIDER_VAPID = 'vapid';

    public const PROVIDER_FCM = 'fcm';

    /** Aparelho do app das lojas (Android ou iPhone). Recebe push nativo, qualquer que seja o provedor do PWA. */
    public const PROVIDER_APP = 'app';

    public const PLATFORM_ANDROID = 'android';

    public const PLATFORM_IOS = 'ios';

    protected $fillable = [
        'user_id',
        'tenant_id',
        'provider',
        'platform',
        'vapid_public_key',
        'endpoint',
        'fcm_token',
        'keys',
        'user_agent',
        'device_label',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'keys' => 'array',
            'last_used_at' => 'datetime',
        ];
    }

    public function isFcm(): bool
    {
        return $this->provider === self::PROVIDER_FCM;
    }

    public function isApp(): bool
    {
        return $this->provider === self::PROVIDER_APP;
    }

    /** Chave do aparelho para não entregar duas vezes no mesmo aparelho. */
    public function deliveryKey(): string
    {
        if ($this->isApp()) {
            return 'app:'.trim((string) $this->fcm_token);
        }
        if ($this->isFcm()) {
            return 'fcm:'.trim((string) $this->fcm_token);
        }

        return 'vapid:'.(string) $this->endpoint;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function matchesActiveProvider(): bool
    {
        // O app das lojas não depende do provedor escolhido para o PWA.
        if ($this->isApp()) {
            return true;
        }

        $active = PanelPushSettings::activeProvider();

        return $this->isFcm()
            ? $active === self::PROVIDER_FCM
            : $active === self::PROVIDER_VAPID;
    }

    public function matchesCurrentVapidKey(): bool
    {
        if ($this->isFcm() || $this->isApp()) {
            return true;
        }

        $current = VapidEnvKeys::normalize(config('getfy.pwa.vapid_public'));
        if (! $current) {
            return false;
        }

        $stored = VapidEnvKeys::normalize($this->vapid_public_key);

        return $stored !== null && $stored === $current;
    }

    public function isValidForPush(): bool
    {
        if (! $this->matchesActiveProvider()) {
            return false;
        }

        if ($this->isApp()) {
            return is_string($this->fcm_token) && trim($this->fcm_token) !== ''
                && in_array($this->platform, [self::PLATFORM_ANDROID, self::PLATFORM_IOS], true);
        }

        if ($this->isFcm()) {
            return is_string($this->fcm_token) && trim($this->fcm_token) !== '';
        }

        $keys = $this->keys ?? [];

        return is_string($this->endpoint) && $this->endpoint !== ''
            && is_string($keys['auth'] ?? null) && trim((string) $keys['auth']) !== ''
            && is_string($keys['p256dh'] ?? null) && trim((string) $keys['p256dh']) !== ''
            && $this->matchesCurrentVapidKey();
    }

    /**
     * @return array{push_subscribed: bool, push_needs_resubscribe: bool}
     */
    public static function pushStatusForUser(int $userId, ?int $tenantId): array
    {
        $subscriptions = self::query()
            ->where('user_id', $userId)
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->get();

        return self::pushStatusFromSubscriptions($subscriptions);
    }

    /**
     * @param  Collection<int, PanelPushSubscription>  $subscriptions
     * @return array{push_subscribed: bool, push_needs_resubscribe: bool}
     */
    public static function pushStatusFromSubscriptions(Collection $subscriptions): array
    {
        $hasAny = $subscriptions->isNotEmpty();
        $hasValid = $subscriptions->contains(fn (self $sub) => $sub->isValidForPush());
        $hasStale = $subscriptions->contains(function (self $sub) {
            if (! $sub->matchesActiveProvider()) {
                return true;
            }
            if ($sub->isFcm() || $sub->isApp()) {
                return ! (is_string($sub->fcm_token) && trim($sub->fcm_token) !== '');
            }

            return ! $sub->matchesCurrentVapidKey();
        });

        return [
            'push_subscribed' => $hasValid,
            'push_needs_resubscribe' => $hasAny && ($hasStale || ! $hasValid),
        ];
    }
}
