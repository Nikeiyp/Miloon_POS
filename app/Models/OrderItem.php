<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id', 'product_id', 'recipe_version_id', 'product_name', 'unit_price',
        'quantity', 'modifiers', 'note', 'line_total', 'hpp_snapshot',
    ];

    protected function casts(): array
    {
        return ['modifiers' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}