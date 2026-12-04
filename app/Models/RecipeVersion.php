<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecipeVersion extends Model
{
    protected $fillable = ['product_id', 'version_no', 'is_current', 'verified_by', 'verified_at'];

    protected function casts(): array
    {
        return [
            'is_current' => 'boolean',
            'verified_at' => 'datetime',
        ];
    }

    public function components(): HasMany
    {
        return $this->hasMany(RecipeComponent::class);
    }
}