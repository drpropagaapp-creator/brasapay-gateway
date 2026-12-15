<?php

namespace App\Services\Shipping;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class ViaCepResolver
{
    /**
     * @return array{uf: string, city: string, neighborhood: string, street: string}|null
     */
    public function resolve(string $cep): ?array
    {
        $digits = preg_replace('/\D/', '', $cep) ?? '';
        if (strlen($digits) !== 8) {
            return null;
        }

        // Resultado nulo não fica em cache (Cache::remember ignora null): tenta de novo na próxima.
        return Cache::remember('viacep:'.$digits, now()->addDay(), function () use ($digits) {
            return $this->fromViaCep($digits) ?? $this->fromBrasilApi($digits);
        });
    }

    /** @return array{uf: string, city: string, neighborhood: string, street: string}|null */
    private function fromViaCep(string $digits): ?array
    {
        try {
            $response = Http::timeout(6)->get("https://viacep.com.br/ws/{$digits}/json/");
            if (! $response->successful()) {
                return null;
            }
            $data = $response->json();
            if (! is_array($data) || ! empty($data['erro'])) {
                return null;
            }

            return [
                'uf' => strtoupper((string) ($data['uf'] ?? '')),
                'city' => (string) ($data['localidade'] ?? ''),
                'neighborhood' => (string) ($data['bairro'] ?? ''),
                'street' => (string) ($data['logradouro'] ?? ''),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    /** Reserva quando o ViaCEP cai ou demora. */
    private function fromBrasilApi(string $digits): ?array
    {
        try {
            $response = Http::timeout(6)->get("https://brasilapi.com.br/api/cep/v1/{$digits}");
            if (! $response->successful()) {
                return null;
            }
            $data = $response->json();
            if (! is_array($data) || empty($data['city'])) {
                return null;
            }

            return [
                'uf' => strtoupper((string) ($data['state'] ?? '')),
                'city' => (string) ($data['city'] ?? ''),
                'neighborhood' => (string) ($data['neighborhood'] ?? ''),
                'street' => (string) ($data['street'] ?? ''),
            ];
        } catch (\Throwable) {
            return null;
        }
    }
}
