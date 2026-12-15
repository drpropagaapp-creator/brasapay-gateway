<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Quando o KYC trava a operação do infoprodutor.
 * onboarding: padrão — vender e sacar exigem KYC aprovado.
 * withdrawal: vender exige só a aprovação básica da conta; o KYC trava o saque.
 */
final class KycEnforcement
{
    public const KEY = 'kyc_enforcement';

    public const ONBOARDING = 'onboarding';

    public const WITHDRAWAL = 'withdrawal';

    public static function mode(): string
    {
        $raw = strtolower(trim((string) Setting::get(self::KEY, self::ONBOARDING, null)));

        return $raw === self::WITHDRAWAL ? self::WITHDRAWAL : self::ONBOARDING;
    }

    public static function requiresKycBeforeSelling(): bool
    {
        return self::mode() !== self::WITHDRAWAL;
    }

    /**
     * No modo "KYC só no saque", a conta começa a vender sozinha, sem o admin aprovar:
     * basta o e-mail confirmado (quando a confirmação está ligada). O saque segue
     * travado até a verificação de identidade (Didit) ser aprovada.
     */
    public static function grantSelfServiceBasicApproval(User $user): bool
    {
        if (self::requiresKycBeforeSelling()) {
            return false;
        }

        $subject = $user->kycSubjectUser();
        if ($subject === null || $subject->role !== User::ROLE_INFOPRODUTOR) {
            return false;
        }
        if (! in_array((string) ($subject->account_status ?? ''), ['', 'pending'], true)) {
            return false;
        }
        if ((string) ($subject->kyc_status ?? '') === User::KYC_BLOCKED) {
            return false;
        }
        if (RegistrationEmailVerificationSettings::isEnabled() && $subject->email_verified_at === null) {
            return false;
        }

        $subject->forceFill(['account_status' => 'approved'])->save();
        if ($subject->id === $user->id) {
            $user->account_status = 'approved';
        }

        return true;
    }

    /**
     * @return array{kyc_enforcement: string}
     */
    public static function forSettingsForm(): array
    {
        return [
            'kyc_enforcement' => self::mode(),
        ];
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function persistFromValidated(array $validated): void
    {
        if (! array_key_exists('kyc_enforcement', $validated)) {
            return;
        }

        $mode = $validated['kyc_enforcement'] === self::WITHDRAWAL
            ? self::WITHDRAWAL
            : self::ONBOARDING;

        Setting::set(self::KEY, $mode, null);
    }
}
