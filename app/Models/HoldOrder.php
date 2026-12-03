<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HoldOrder extends Model
{
    protected $fillable = [
        'hold_number', 'created_by', 'order_type', 'customer_id',
        'note', 'cart', 'status', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'cart' => 'array',          // { items: [...], customer: {name, whatsapp}|null }
            'expires_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Hold yang masih open dan belum kedaluwarsa. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'open')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isActive(): bool
    {
        return $this->status === 'open' && ! $this->expires_at?->isPast();
    }
}