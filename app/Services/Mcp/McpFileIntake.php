<?php

namespace App\Services\Mcp;

use App\Services\StorageService;
use App\Support\HtmlSanitizer;
use App\Support\MemberLessonMaterialUpload;
use App\Support\UploadLimits;
use App\Support\WebhookUrlValidator;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Entrada de arquivos pelo MCP: anexo da conversa (ChatGPT, "openai/fileParams") ou link público.
 * O arquivo é copiado para o storage da plataforma; o link original nunca fica gravado.
 *
 * O endereço vem de fora, então cada salto é validado (https, sem IP interno), o DNS é fixado
 * na conexão, o tamanho é limitado durante o download e o tipo real é conferido pelo conteúdo.
 */
class McpFileIntake
{
    /** Mesmo teto do upload de imagem do checkout no painel. */
    public const CHECKOUT_IMAGE_MAX_KB = 5120;

    public const MAX_FILES = 10;

    private const MAX_REDIRECTS = 3;

    private const FILE_TIMEOUT = 60;

    /** Tempo somado de todos os arquivos de uma chamada. */
    private const CALL_TIMEOUT = 150;

    /** @var array<string, string> */
    private const IMAGE_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    /**
     * Formato exato que o ChatGPT exige para campos de arquivo (developers.openai.com/apps-sdk/reference).
     *
     * @return array<string, mixed>
     */
    public static function fileSchema(string $description): array
    {
        return [
            'type' => 'object',
            'description' => $description,
            'properties' => [
                'download_url' => ['type' => 'string'],
                'file_id' => ['type' => 'string'],
                'mime_type' => ['type' => 'string'],
                'file_name' => ['type' => 'string'],
            ],
            'required' => ['download_url', 'file_id'],
            'additionalProperties' => false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function fileListSchema(string $description): array
    {
        return [
            'type' => 'array',
            'description' => $description,
            'maxItems' => self::MAX_FILES,
            'items' => self::fileSchema('Arquivo anexado.'),
        ];
    }

    /**
     * Lista de links: texto simples ou {url, name}.
     *
     * @return array<string, mixed>
     */
    public static function linkListSchema(string $description): array
    {
        return [
            'type' => 'array',
            'description' => $description,
            'maxItems' => self::MAX_FILES,
            'items' => [
                'type' => 'object',
                'properties' => [
                    'url' => ['type' => 'string', 'description' => 'Link https público e direto do arquivo.'],
                    'name' => ['type' => 'string', 'description' => 'Nome do arquivo que o aluno vê, ex.: Apostila.pdf'],
                ],
                'required' => ['url'],
                'additionalProperties' => false,
            ],
        ];
    }

    /**
     * Junta anexos e links numa lista só. Aceita um item ou vários.
     *
     * @return list<array{url: string, name: string}>
     */
    public function references(mixed $attachments, mixed $links): array
    {
        $refs = [];
        foreach ([$attachments, $links] as $source) {
            if ($source === null || $source === '' || $source === []) {
                continue;
            }
            $items = is_array($source) && array_is_list($source) ? $source : [$source];
            foreach ($items as $item) {
                $url = is_array($item) ? ($item['download_url'] ?? $item['url'] ?? '') : $item;
                $name = is_array($item) ? ($item['file_name'] ?? $item['name'] ?? '') : '';
                $url = is_string($url) ? trim($url) : '';
                if (! preg_match('#^https?://#i', $url)) {
                    throw new McpCatalogException(
                        'O anexo chegou sem o endereço do arquivo. Anexe de novo na conversa (pelo computador, se estiver no celular) ou informe um link público https.',
                        'validation'
                    );
                }
                $refs[] = ['url' => $url, 'name' => is_string($name) ? trim($name) : ''];
            }
        }
        if (count($refs) > self::MAX_FILES) {
            throw new McpCatalogException('Envie no máximo '.self::MAX_FILES.' arquivos por vez.', 'validation');
        }

        return $refs;
    }

    /**
     * @param  list<array{url: string, name: string}>  $refs
     * @return list<array{path: string, url: string, name: string}>
     */
    public function storeImages(array $refs, string $directory, int $tenantId, int $maxKb): array
    {
        return $this->storeAll($refs, $directory, $tenantId, $maxKb, function (string $tmp, string $name): array {
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            $extension = self::IMAGE_EXTENSIONS[$mime] ?? null;
            $size = $extension !== null ? @getimagesize($tmp) : false;
            if ($extension === null || $size === false || (int) $size[0] < 1) {
                throw new McpCatalogException(
                    'O arquivo'.$this->quoted($name).' não é uma imagem JPG, PNG, WebP ou GIF. Se for um link, ele precisa abrir a imagem direto, não uma página.',
                    'invalid_file'
                );
            }

            return [
                'file' => new UploadedFile($tmp, 'imagem.'.$extension, $mime, null, true),
                'stored_name' => Str::uuid().'.'.$extension,
                'name' => $name !== '' ? $name : 'imagem.'.$extension,
                'options' => [],
            ];
        });
    }

    /**
     * Materiais de aula (PDF e demais formatos que o painel aceita).
     *
     * @param  list<array{url: string, name: string}>  $refs
     * @return list<array{path: string, url: string, name: string}>
     */
    public function storeMaterials(array $refs, string $directory, int $tenantId): array
    {
        return $this->storeAll($refs, $directory, $tenantId, UploadLimits::memberBuilderPdfMaxKb(), function (string $tmp, string $name): array {
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            $name = $name !== '' ? $name : 'Material';
            $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
            if ($mime === 'application/pdf' && $extension !== 'pdf') {
                $name .= '.pdf';
            }

            $file = new UploadedFile($tmp, $name, $mime, null, true);
            try {
                $resolved = MemberLessonMaterialUpload::assertValid($file);
            } catch (ValidationException $e) {
                $first = collect($e->errors())->flatten()->first();
                throw new McpCatalogException(
                    (is_string($first) ? $first : 'Arquivo não aceito.').$this->fileSuffix($name).' Se for um link, ele precisa abrir o arquivo direto, não uma página.',
                    'invalid_file'
                );
            }
            $storedName = MemberLessonMaterialUpload::safeStoredName($name, $resolved['extension']);

            return [
                'file' => $file,
                'stored_name' => $storedName,
                'name' => $name,
                'options' => MemberLessonMaterialUpload::storageUploadOptions($storedName, $resolved['mime']),
            ];
        });
    }

    /**
     * Baixa e confere todos antes de gravar o primeiro: um arquivo ruim não deixa a metade enviada.
     *
     * @param  list<array{url: string, name: string}>  $refs
     * @param  callable(string, string): array{file: UploadedFile, stored_name: string, name: string, options: array<string, string>}  $inspect
     * @return list<array{path: string, url: string, name: string}>
     */
    private function storeAll(array $refs, string $directory, int $tenantId, int $maxKb, callable $inspect): array
    {
        $deadline = microtime(true) + self::CALL_TIMEOUT;
        $storage = new StorageService($tenantId);
        $temps = [];
        $stored = [];

        try {
            $ready = [];
            foreach ($refs as $ref) {
                $name = $this->displayName($ref['name'], $ref['url']);
                $tmp = $temps[] = $this->tempFile();
                $this->download($ref['url'], $tmp, $maxKb * 1024, $deadline);
                $ready[] = $inspect($tmp, $name);
            }

            foreach ($ready as $item) {
                try {
                    $path = $storage->putFileAs($directory, $item['file'], $item['stored_name'], $item['options']);
                } catch (\RuntimeException $e) {
                    foreach ($stored as $done) {
                        $storage->delete($done['path']);
                    }
                    throw new McpCatalogException('Não foi possível guardar o arquivo agora. Tente de novo em instantes.', 'storage');
                }
                $stored[] = ['path' => $path, 'url' => $storage->url($path), 'name' => $item['name']];
            }

            return $stored;
        } finally {
            foreach ($temps as $tmp) {
                @unlink($tmp);
            }
        }
    }

    private function download(string $url, string $tmp, int $maxBytes, float $deadline): void
    {
        $current = $url;
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $target = $this->assertPublicHttps($current);
            $remaining = (int) floor($deadline - microtime(true));
            if ($remaining < 1) {
                throw new McpCatalogException('Os arquivos demoraram demais para baixar. Envie menos arquivos por vez.', 'timeout');
            }

            $tooLarge = false;
            try {
                $response = Http::connectTimeout(5)
                    ->timeout(min(self::FILE_TIMEOUT, $remaining))
                    ->withUserAgent('Mozilla/5.0 (compatible; BrasaPayImport/1.0)')
                    ->withOptions([
                        'sink' => $tmp,
                        'allow_redirects' => false,
                        'verify' => true,
                        // Sem descompactar: um gzip pequeno não vira um arquivo gigante no disco.
                        'decode_content' => false,
                        'curl' => [
                            CURLOPT_RESOLVE => [$target['host'].':'.$target['port'].':'.$target['ip']],
                            CURLOPT_NOPROGRESS => false,
                            CURLOPT_XFERINFOFUNCTION => static function ($handle, $total, $received) use ($maxBytes, &$tooLarge): int {
                                $tooLarge = $tooLarge || $received > $maxBytes || $total > $maxBytes;

                                return $tooLarge ? 1 : 0;
                            },
                        ],
                    ])
                    ->get($target['url']);
            } catch (\Throwable $e) {
                if ($tooLarge) {
                    throw $this->tooLarge($maxBytes);
                }
                Log::warning('mcp.file_download_failed', ['host' => $target['host'], 'error' => $e::class]);
                throw new McpCatalogException('Não foi possível baixar o arquivo. Confira se o link abre sem login.', 'download_failed');
            }

            if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                $location = trim((string) $response->header('Location'));
                if ($location === '') {
                    break;
                }
                try {
                    $current = (string) UriResolver::resolve(new Uri($current), new Uri($location));
                } catch (\InvalidArgumentException) {
                    break;
                }
                file_put_contents($tmp, '');

                continue;
            }
            if (! $response->successful()) {
                throw new McpCatalogException(
                    'O link do arquivo respondeu com erro '.$response->status().'. Confira se ele é público e ainda está válido.',
                    'download_failed'
                );
            }

            clearstatcache(true, $tmp);
            if ((int) filesize($tmp) === 0 && $response->body() !== '') {
                file_put_contents($tmp, $response->body());
                clearstatcache(true, $tmp);
            }
            $size = (int) filesize($tmp);
            if ($size === 0) {
                throw new McpCatalogException('O arquivo veio vazio.', 'invalid_file');
            }
            if ($size > $maxBytes) {
                throw $this->tooLarge($maxBytes);
            }

            return;
        }

        throw new McpCatalogException('O link redireciona demais. Use o link direto do arquivo.', 'download_failed');
    }

    /**
     * @return array{url: string, host: string, port: int, ip: string}
     */
    private function assertPublicHttps(string $url): array
    {
        if (! str_starts_with(strtolower(trim($url)), 'https://')) {
            throw new McpCatalogException('O link do arquivo precisa começar com https://.', 'invalid_url');
        }
        try {
            $resolved = WebhookUrlValidator::assertAllowedAndResolve($url);
        } catch (InvalidArgumentException) {
            throw new McpCatalogException('Este link não pode ser usado. Informe um endereço https público, sem login e sem porta.', 'invalid_url');
        }

        $ip = $resolved['pinned_ip'];
        foreach ($resolved['ips'] as $candidate) {
            if (filter_var($candidate, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                $ip = $candidate;
                break;
            }
        }

        return ['url' => $resolved['url'], 'host' => $resolved['host'], 'port' => $resolved['port'], 'ip' => $ip];
    }

    private function displayName(string $given, string $url): string
    {
        $name = $given !== '' ? $given : rawurldecode(basename((string) parse_url($url, PHP_URL_PATH)));
        $name = str_replace(['/', '\\'], '-', HtmlSanitizer::plainText($name, 0));
        if (mb_strlen($name) <= 200) {
            return $name;
        }
        $extension = (string) pathinfo($name, PATHINFO_EXTENSION);

        return mb_substr($name, 0, 190).(mb_strlen($extension) <= 5 && $extension !== '' ? '.'.$extension : '');
    }

    private function tempFile(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'mcpfile');
        if ($tmp === false) {
            throw new McpCatalogException('Não foi possível preparar o envio agora. Tente de novo.', 'storage');
        }

        return $tmp;
    }

    private function tooLarge(int $maxBytes): McpCatalogException
    {
        return new McpCatalogException('Arquivo grande demais. O limite é '.max(1, intdiv($maxBytes, 1024 * 1024)).' MB.', 'too_large');
    }

    private function quoted(string $name): string
    {
        return $name !== '' ? ' "'.$name.'"' : '';
    }

    private function fileSuffix(string $name): string
    {
        return ' (arquivo "'.$name.'").';
    }
}
