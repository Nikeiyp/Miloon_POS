<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryBatch extends Model
{
    protected $fillable = [
        'batch_code', 'inventory_item_id', 'received_at', 'accepted_qty',
        'reserve_qty', 'active_qty', 'held_qty', 'cost_total', 'status', 'created_by',
    ];

    protected function casts(): array
    {
        return ['received_at' => 'datetime'];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}