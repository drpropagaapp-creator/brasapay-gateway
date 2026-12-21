<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VakinhaMessage extends Model
{
    public const MAX_LENGTH = 280;

    public const PER_PAGE = 20;

    protected $fillable = [
        'vakinha_campaign_id',
        'tenant_id',
        'order_id',
        'donor_name',
        'anonymous',
        'amount',
        'body',
        'published_at',
        'hidden_at',
        'reply_body',
        'replied_at',
    ];

    protected function casts(): array
    {
        return [
            'anonymous' => 'boolean',
            'amount' => 'decimal:2',
            'published_at' => 'datetime',
            'hidden_at' => 'datetime',
            'replied_at' => 'datetime',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(VakinhaCampaign::class, 'vakinha_campaign_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->whereNotNull('published_at')->whereNull('hidden_at');
    }

    public static function clean(?string $value): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $value);
        $text = strip_tags($text);
        $text = preg_replace("/[^\P{C}\n]+/u", '', $text) ?? '';
        $text = preg_replace("/[ \t]+\n/u", "\n", $text) ?? $text;
        $text = preg_replace("/\n{3,}/u", "\n\n", $text) ?? $text;
        $text = trim($text);
        if (mb_strlen($text) > self::MAX_LENGTH) {
            $text = rtrim(mb_substr($text, 0, self::MAX_LENGTH));
        }

        return $text;
    }

    public function isVisible(): bool
    {
        return $this->published_at !== null && $this->hidden_at === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(string $organizerName): array
    {
        return [
            'id' => $this->id,
            'name' => $this->anonymous ? 'Anônimo' : $this->donor_name,
            'amount' => (float) $this->amount,
            'body' => $this->body,
            'created_at' => $this->published_at?->toIso8601String(),
            'reply' => $this->reply_body ? [
                'body' => $this->reply_body,
                'author' => $organizerName !== '' ? $organizerName : 'Organizador',
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toSellerArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->donor_name,
            'anonymous' => (bool) $this->anonymous,
            'amount' => (float) $this->amount,
            'body' => $this->body,
            'reply_body' => $this->reply_body,
            'replied_at' => $this->replied_at?->toIso8601String(),
            'created_at' => ($this->published_at ?? $this->created_at)?->toIso8601String(),
        ];
    }
}
