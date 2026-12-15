<?php

namespace App\Services\Med;

use App\Models\MedDispute;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Guarda a defesa do infoprodutor na plataforma. O envio à adquirente fica com o admin.
 */
class MedSellerDefenseService
{
    public function __construct(private MedDefenseDossierService $dossier) {}

    /**
     * @param  list<UploadedFile>  $attachments
     */
    public function receive(MedDispute $dispute, string $text, array $attachments = []): MedDispute
    {
        if (! in_array($dispute->status, [MedDispute::STATUS_OPEN, MedDispute::STATUS_DEFENSE_RECEIVED], true)) {
            throw new \InvalidArgumentException('Esta disputa não aceita mais defesa.');
        }

        $text = trim($text);
        if ($text === '') {
            throw new \InvalidArgumentException('Informe o texto da defesa.');
        }
        if (count($attachments) > 10) {
            throw new \InvalidArgumentException('Máximo de 10 anexos.');
        }

        $directory = 'med-defenses/'.$dispute->id;
        $disk = Storage::disk('local');
        $disk->deleteDirectory($directory);

        $stored = [];
        foreach ($attachments as $file) {
            if ($file->getSize() > 8 * 1024 * 1024) {
                throw new \InvalidArgumentException('Cada anexo deve ter no máximo 8 MiB.');
            }
            $original = $this->safeName($file->getClientOriginalName());
            $filename = Str::uuid()->toString().'-'.$original;
            $path = $file->storeAs($directory, $filename, 'local');
            if (! is_string($path) || $path === '') {
                throw new \RuntimeException('Não foi possível guardar o anexo.');
            }
            $stored[] = [
                'path' => $path,
                'name' => $original,
                'mime' => (string) ($file->getClientMimeType() ?: 'application/octet-stream'),
                'size' => (int) $file->getSize(),
            ];
        }

        $meta = is_array($dispute->metadata) ? $dispute->metadata : [];
        $meta['seller_defense'] = [
            'text' => $text,
            'received_at' => now()->toIso8601String(),
            'attachments' => $stored,
        ];

        $dispute->update([
            'defense_text' => $text,
            'defended_at' => now(),
            'status' => MedDispute::STATUS_DEFENSE_RECEIVED,
            'metadata' => $meta,
        ]);

        return $dispute->fresh();
    }

    /**
     * @return array{text: string, received_at: ?string, attachments: list<array{index: int, name: string, size: int}>}|null
     */
    public function publicPayload(MedDispute $dispute): ?array
    {
        $meta = is_array($dispute->metadata) ? $dispute->metadata : [];
        $seller = $meta['seller_defense'] ?? null;
        if (! is_array($seller)) {
            return null;
        }

        $text = trim((string) ($seller['text'] ?? ''));
        if ($text === '') {
            return null;
        }

        $attachments = [];
        foreach (array_values(is_array($seller['attachments'] ?? null) ? $seller['attachments'] : []) as $index => $item) {
            if (! is_array($item)) {
                continue;
            }
            $attachments[] = [
                'index' => $index,
                'name' => (string) ($item['name'] ?? 'anexo'),
                'size' => (int) ($item['size'] ?? 0),
            ];
        }

        return [
            'text' => $text,
            'received_at' => isset($seller['received_at']) ? (string) $seller['received_at'] : null,
            'attachments' => $attachments,
        ];
    }

    public function absolutePath(MedDispute $dispute, int $index): ?string
    {
        $item = $this->storedItems($dispute)[$index] ?? null;
        if (! is_array($item)) {
            return null;
        }

        $path = (string) ($item['path'] ?? '');
        $prefix = 'med-defenses/'.$dispute->id.'/';
        if ($path === '' || ! str_starts_with($path, $prefix) || str_contains($path, '..')) {
            return null;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($path)) {
            return null;
        }

        return $disk->path($path);
    }

    public function downloadName(MedDispute $dispute, int $index): string
    {
        $item = $this->storedItems($dispute)[$index] ?? null;

        return is_array($item) ? $this->safeName((string) ($item['name'] ?? 'anexo')) : 'anexo';
    }

    /**
     * Anexos do infoprodutor, dossiê e arquivos novos do admin, no limite da adquirente.
     *
     * @param  list<UploadedFile>  $extra
     * @return list<UploadedFile>
     */
    public function filesForAcquirer(MedDispute $dispute, array $extra = []): array
    {
        $files = [];
        foreach ($this->storedItems($dispute) as $index => $item) {
            $absolute = $this->absolutePath($dispute, $index);
            if ($absolute === null || ! is_file($absolute)) {
                continue;
            }
            $mime = is_array($item) ? (string) ($item['mime'] ?? 'application/octet-stream') : 'application/octet-stream';
            $files[] = new UploadedFile($absolute, $this->downloadName($dispute, $index), $mime, null, true);
        }

        $dossier = $this->dossier->downloadPath($dispute);
        if ($dossier !== null && is_file($dossier)) {
            $files[] = new UploadedFile($dossier, 'med-dossie-'.$dispute->id.'.pdf', 'application/pdf', null, true);
        }

        foreach ($extra as $file) {
            $files[] = $file;
        }

        return array_slice($files, 0, 10);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function storedItems(MedDispute $dispute): array
    {
        $meta = is_array($dispute->metadata) ? $dispute->metadata : [];
        $seller = $meta['seller_defense'] ?? null;
        $items = is_array($seller) ? ($seller['attachments'] ?? null) : null;

        return is_array($items) ? array_values($items) : [];
    }

    private function safeName(string $name): string
    {
        $base = basename(str_replace('\\', '/', $name));
        $clean = preg_replace('/[^A-Za-z0-9._-]+/', '-', $base) ?? '';
        $clean = trim($clean, '.-');

        return $clean !== '' ? substr($clean, 0, 80) : 'anexo';
    }
}
