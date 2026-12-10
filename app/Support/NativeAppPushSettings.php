<?php

namespace App\Support;

use App\Models\BrandingSetting;
use Illuminate\Support\Facades\Crypt;

/**
 * Push do app da BrasaPay nas lojas (Android e iPhone).
 *
 * - Android: FCM (API HTTP v1) com a mesma conta de serviço do Firebase do push do painel
 *   (`firebase_service_account`, enviada em Plataforma → App → Push). O app Android leva o `google-services.json`
 *   do mesmo projeto Firebase.
 * - iPhone: direto pela Apple (APNs), com a chave de push da conta Apple Developer (.p8). Sem Firebase no iPhone,
 *   como no app EVIA.
 *
 * A chave .p8 fica cifrada no branding global (tenant_id null), como os outros segredos do push. Nunca vai para o app.
 */
final class NativeAppPushSettings
{
    public const DEFAULT_BUNDLE_ID = 'br.com.brasapay.app';

    /** Canal de notificação do Android: o app cria com este id e o servidor manda para ele. */
    public const ANDROID_CHANNEL = 'avisos';

    private const KEY_ID = 'apns_key_id';

    private const TEAM_ID = 'apns_team_id';

    private const BUNDLE_ID = 'apns_bundle_id';

    private const PRIVATE_KEY = 'apns_private_key';

    /**
     * @return array{key_id: ?string, team_id: ?string, bundle_id: string, private_key: ?string}
     */
    public static function apns(): array
    {
        $data = self::stored();

        return [
            'key_id' => self::stringOrNull($data[self::KEY_ID] ?? null),
            'team_id' => self::stringOrNull($data[self::TEAM_ID] ?? null),
            'bundle_id' => self::stringOrNull($data[self::BUNDLE_ID] ?? null) ?? self::DEFAULT_BUNDLE_ID,
            'private_key' => self::decrypt($data[self::PRIVATE_KEY] ?? null),
        ];
    }

    public static function isIosConfigured(): bool
    {
        $apns = self::apns();

        return self::validKeyId($apns['key_id'])
            && self::validKeyId($apns['team_id'])
            && is_string($apns['private_key'])
            && str_contains($apns['private_key'], 'PRIVATE KEY');
    }

    public static function isAndroidConfigured(): bool
    {
        try {
            $json = PanelPushSettings::globalData()['firebase_service_account'] ?? null;
        } catch (\Throwable) {
            return false;
        }
        if (! is_string($json) || trim($json) === '') {
            return false;
        }
        $decoded = json_decode($json, true);

        return is_array($decoded)
            && ! empty($decoded['project_id'])
            && ! empty($decoded['client_email'])
            && str_contains((string) ($decoded['private_key'] ?? ''), 'PRIVATE KEY');
    }

    public static function isConfigured(): bool
    {
        return self::isAndroidConfigured() || self::isIosConfigured();
    }

    /**
     * Dados para a tela do admin (sem a chave).
     *
     * @return array<string, mixed>
     */
    public static function adminPayload(): array
    {
        $apns = self::apns();

        return [
            'apns_key_id' => $apns['key_id'] ?? '',
            'apns_team_id' => $apns['team_id'] ?? '',
            'apns_bundle_id' => $apns['bundle_id'],
            'apns_private_key_configured' => is_string($apns['private_key']) && $apns['private_key'] !== '',
            'ios_ready' => self::isIosConfigured(),
            'android_ready' => self::isAndroidConfigured(),
        ];
    }

    /**
     * @param  array{apns_key_id?: ?string, apns_team_id?: ?string, apns_bundle_id?: ?string, apns_private_key?: ?string}  $input
     */
    public static function saveApns(array $input): void
    {
        $row = BrandingSetting::query()->firstOrCreate(['tenant_id' => null], ['data' => []]);
        $data = is_array($row->data) ? $row->data : [];

        foreach ([self::KEY_ID => 'apns_key_id', self::TEAM_ID => 'apns_team_id', self::BUNDLE_ID => 'apns_bundle_id'] as $key => $field) {
            if (! array_key_exists($field, $input)) {
                continue;
            }
            $value = self::stringOrNull($input[$field]);
            if ($value === null) {
                unset($data[$key]);
            } else {
                $data[$key] = $key === self::BUNDLE_ID ? $value : strtoupper($value);
            }
        }

        // A chave só é trocada quando vem preenchida: deixar o campo vazio mantém a atual.
        $privateKey = self::stringOrNull($input['apns_private_key'] ?? null);
        if ($privateKey !== null) {
            $data[self::PRIVATE_KEY] = Crypt::encryptString($privateKey);
        }

        $row->update(['data' => $data]);
    }

    public static function validKeyId(?string $value): bool
    {
        return is_string($value) && preg_match('/^[A-Z0-9]{10}$/', $value) === 1;
    }

    /**
     * @return array<string, mixed>
     */
    private static function stored(): array
    {
        try {
            $row = BrandingSetting::query()->whereNull('tenant_id')->first();
        } catch (\Throwable) {
            return [];
        }

        return is_array($row?->data) ? $row->data : [];
    }

    private static function decrypt(mixed $value): ?string
    {
        $value = self::stringOrNull($value);
        if ($value === null) {
            return null;
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
