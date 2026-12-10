<?php

namespace App\Services\Push;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;

/**
 * Envio direto à Apple (APNs) para o app de iPhone, como no app EVIA.
 *
 * O iPhone entrega ao app o código do aparelho na Apple; o servidor assina um token (JWT ES256) com a chave de push
 * da conta Apple Developer (.p8) e envia por HTTP/2. O código do aparelho não aparece em log nem em erro.
 */
class ApnsClient
{
    public const PRODUCTION = 'https://api.push.apple.com';

    /** A Apple recusa token renovado mais de uma vez a cada 20 minutos e expira em 60: guardamos por 40. */
    private const TOKEN_TTL_SECONDS = 2400;

    /** @var (callable(string, array<int, string>, string): array{status: int, body: string})|null */
    private $transport;

    /**
     * @param  (callable(string, array<int, string>, string): array{status: int, body: string})|null  $transport  Para os testes não abrirem conexão.
     */
    public function __construct(?callable $transport = null, private string $origin = self::PRODUCTION)
    {
        $this->transport = $transport;
    }

    /** Código do aparelho na Apple: hexadecimal, 64 caracteres (aparelhos novos podem ter mais). */
    public static function isDeviceToken(string $token): bool
    {
        return preg_match('/^[0-9a-f]{64,200}$/i', $token) === 1;
    }

    /**
     * Corpo do aviso: título, frase, som e o endereço a abrir no toque (o app lê `url`, como no Android).
     *
     * @return array<string, mixed>
     */
    public static function payload(string $title, string $body, ?string $url): array
    {
        $aps = [
            'alert' => ['title' => $title, 'body' => $body],
            'sound' => 'default',
        ];
        if ($url !== null && $url !== '') {
            $aps['thread-id'] = mb_substr($url, 0, 64);
        }

        return array_filter(['aps' => $aps, 'url' => $url], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @param  array{key_id: string, team_id: string, bundle_id: string, private_key: string}  $key
     * @return array{ok: bool, invalid_token: bool, status: int, reason: string}
     */
    public function send(array $key, string $deviceToken, string $title, string $body, ?string $url = null, ?string $tag = null): array
    {
        if (! self::isDeviceToken($deviceToken)) {
            return ['ok' => false, 'invalid_token' => true, 'status' => 400, 'reason' => 'BadDeviceToken'];
        }

        $headers = [
            'authorization: bearer '.$this->providerToken($key),
            'apns-topic: '.$key['bundle_id'],
            'apns-push-type: alert',
            'apns-priority: 10',
            'content-type: application/json',
        ];
        if ($tag !== null && $tag !== '') {
            // O mesmo aviso repetido substitui o anterior no aparelho. Máx. 64 bytes.
            $headers[] = 'apns-collapse-id: '.substr($tag, 0, 64);
        }

        $response = $this->post(
            $this->origin.'/3/device/'.$deviceToken,
            $headers,
            json_encode(self::payload($title, $body, $url), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        if ($response['status'] === 200) {
            return ['ok' => true, 'invalid_token' => false, 'status' => 200, 'reason' => ''];
        }

        $reason = 'UNKNOWN';
        $decoded = json_decode($response['body'], true);
        if (is_array($decoded) && is_string($decoded['reason'] ?? null)) {
            $reason = $decoded['reason'];
        }

        // 410: o app saiu do aparelho. BadDeviceToken / DeviceTokenNotForTopic: o código não é deste app.
        $invalid = $response['status'] === 410
            || in_array($reason, ['BadDeviceToken', 'DeviceTokenNotForTopic', 'Unregistered'], true);

        // Token de autenticação recusado ou vencido: o próximo envio assina outro.
        if ($response['status'] === 403) {
            Cache::forget($this->cacheKey($key));
        }

        return ['ok' => false, 'invalid_token' => $invalid, 'status' => $response['status'], 'reason' => $reason];
    }

    /**
     * @param  array{key_id: string, team_id: string, bundle_id: string, private_key: string}  $key
     */
    public function providerToken(array $key): string
    {
        return Cache::remember($this->cacheKey($key), self::TOKEN_TTL_SECONDS, function () use ($key) {
            return JWT::encode(['iss' => $key['team_id'], 'iat' => time()], $key['private_key'], 'ES256', $key['key_id']);
        });
    }

    /**
     * @param  array{key_id: string, team_id: string}  $key
     */
    private function cacheKey(array $key): string
    {
        return 'apns_provider_token:'.$key['team_id'].':'.$key['key_id'];
    }

    /**
     * @param  array<int, string>  $headers
     * @return array{status: int, body: string}
     */
    private function post(string $url, array $headers, string $body): array
    {
        if ($this->transport !== null) {
            return ($this->transport)($url, $headers, $body);
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_2_0,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 15,
        ]);
        $responseBody = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($responseBody === false) {
            return ['status' => 0, 'body' => json_encode(['reason' => 'ConnectionFailed: '.$error])];
        }

        return ['status' => $status, 'body' => (string) $responseBody];
    }
}
