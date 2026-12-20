<?php

namespace App\Models;

use App\Services\StorageService;
use App\Services\VakinhaAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class VakinhaCampaign extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_CLOSED = 'closed';

    /** @var list<int> */
    public const DEFAULT_SUGGESTED_AMOUNTS = [20, 50, 100, 200];

    protected $fillable = [
        'tenant_id',
        'title',
        'slug',
        'description',
        'image',
        'goal_amount',
        'ends_at',
        'suggested_amounts',
        'status',
        'require_cpf',
        'raised_amount',
        'donations_count',
    ];

    protected function casts(): array
    {
        return [
            'goal_amount' => 'decimal:2',
            'raised_amount' => 'decimal:2',
            'donations_count' => 'integer',
            'suggested_amounts' => 'array',
            'require_cpf' => 'boolean',
            'ends_at' => 'datetime',
        ];
    }

    public function tenantOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tenant_id');
    }

    public function imageUrl(): ?string
    {
        if ($this->image === null || $this->image === '') {
            return null;
        }

        return app(StorageService::class)->url($this->image);
    }

    public function publicUrl(): string
    {
        return url('/vakinha/'.$this->slug);
    }

    public function isExpired(): bool
    {
        return $this->ends_at !== null && $this->ends_at->isPast();
    }

    public function sellerCanReceive(): bool
    {
        return VakinhaAccess::effectiveForTenant((int) $this->tenant_id);
    }

    public function canAcceptDonations(): bool
    {
        return $this->status === self::STATUS_ACTIVE
            && ! $this->isExpired()
            && $this->sellerCanReceive();
    }

    public function statusLabel(): string
    {
        if ($this->status === self::STATUS_CLOSED) {
            return 'Encerrada';
        }
        if ($this->status === self::STATUS_PAUSED) {
            return 'Pausada';
        }
        if ($this->isExpired()) {
            return 'Prazo encerrado';
        }
        if (! $this->sellerCanReceive()) {
            return 'Bloqueada';
        }

        return 'Ativa';
    }

    /**
     * @return list<float>
     */
    public function suggestedAmountsList(): array
    {
        $raw = $this->suggested_amounts;
        if (! is_array($raw) || $raw === []) {
            $raw = self::DEFAULT_SUGGESTED_AMOUNTS;
        }

        $out = [];
        foreach ($raw as $value) {
            $amount = round((float) $value, 2);
            if ($amount > 0) {
                $out[] = $amount;
            }
        }

        return $out !== [] ? array_values(array_unique($out)) : array_map('floatval', self::DEFAULT_SUGGESTED_AMOUNTS);
    }

    public static function uniqueSlugFromTitle(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title);
        if ($base === '') {
            $base = 'vakinha';
        }
        $base = Str::limit($base, 80, '');
        $slug = $base;
        $i = 2;
        while (self::query()
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('slug', $slug)
            ->exists()) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSellerArray(): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'image_url' => $this->imageUrl(),
            'goal_amount' => $this->goal_amount !== null ? (float) $this->goal_amount : null,
            'ends_at' => $this->ends_at?->toIso8601String(),
            'suggested_amounts' => $this->suggestedAmountsList(),
            'status' => $this->status,
            'require_cpf' => $this->require_cpf !== false,
            'status_label' => $this->statusLabel(),
            'raised_amount' => (float) $this->raised_amount,
            'donations_count' => (int) $this->donations_count,
            'public_url' => $this->publicUrl(),
            'can_accept_donations' => $this->canAcceptDonations(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
