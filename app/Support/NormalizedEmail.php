<?php

namespace App\Support;

use App\Models\User;

class NormalizedEmail
{
    private const GMAIL_DOMAINS = ['gmail.com', 'googlemail.com'];

    public static function normalize(?string $email): string
    {
        return strtolower(trim((string) $email));
    }

    /**
     * Forma canônica da caixa de entrada: sem "+etiqueta" e, no Gmail, sem pontos no usuário.
     * fulano+qualquer@gmail.com, f.u.lano@googlemail.com e fulano@gmail.com são a mesma caixa.
     */
    public static function canonical(?string $email): string
    {
        $normalized = self::normalize($email);
        $at = strrpos($normalized, '@');
        if ($at === false || $at === 0) {
            return $normalized;
        }

        $local = substr($normalized, 0, $at);
        $domain = substr($normalized, $at + 1);

        $plus = strpos($local, '+');
        if ($plus !== false && $plus > 0) {
            $local = substr($local, 0, $plus);
        }

        if (in_array($domain, self::GMAIL_DOMAINS, true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local.'@'.$domain;
    }

    public static function isReservedForRegistration(string $email): bool
    {
        $canonical = self::canonical($email);
        if ($canonical === '') {
            return false;
        }

        return User::query()
            ->where('role', User::ROLE_PLATFORM_ADMIN)
            ->pluck('email')
            ->contains(fn ($adminEmail) => self::canonical((string) $adminEmail) === $canonical);
    }

    /**
     * E-mail indisponível para cadastro: igual a uma conta existente ou alias da mesma caixa
     * (o ataque de 2026-12 abriu contas em série com fulano+kyc143@gmail.com, fulano+kyc144@...).
     */
    public static function isTaken(string $email, ?int $ignoreUserId = null): bool
    {
        $normalized = self::normalize($email);
        if ($normalized === '') {
            return false;
        }

        $query = User::query()->whereRaw('LOWER(email) = ?', [$normalized]);
        if ($ignoreUserId !== null) {
            $query->where('id', '!=', $ignoreUserId);
        }

        return $query->exists() || self::isAliasOfExistingAccount($normalized, $ignoreUserId);
    }

    /** Já existe conta na mesma caixa de entrada com outra grafia (alias "+" ou pontos do Gmail)? */
    public static function isAliasOfExistingAccount(string $email, ?int $ignoreUserId = null): bool
    {
        $canonical = self::canonical($email);
        $at = strrpos($canonical, '@');
        if ($at === false) {
            return false;
        }
        $domain = substr($canonical, $at + 1);
        $domains = $domain === 'gmail.com' ? self::GMAIL_DOMAINS : [$domain];

        $query = User::query()->where(function ($q) use ($domains) {
            foreach ($domains as $d) {
                $q->orWhereRaw('LOWER(email) LIKE ?', ['%@'.$d]);
            }
        });
        if ($ignoreUserId !== null) {
            $query->where('id', '!=', $ignoreUserId);
        }

        foreach ($query->select(['id', 'email'])->cursor() as $user) {
            if (self::canonical((string) $user->email) === $canonical) {
                return true;
            }
        }

        return false;
    }
}
