<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pedido de encerramento da conta feito pelo seller (painel ou app das lojas). A equipe conclui a exclusão.
 */
class AccountDeletionRequest extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_DONE = 'done';

    protected $fillable = [
        'user_id',
        'tenant_id',
        'status',
        'reason',
        'source',
        'requested_at',
        'cancelled_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public static function pendingFor(int $userId): ?self
    {
        return self::query()->pending()->where('user_id', $userId)->latest('requested_at')->first();
    }
}
