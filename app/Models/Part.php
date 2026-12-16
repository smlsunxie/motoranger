<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Part extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
        ];
    }

    /** 所有分類,依零件數多到少 */
    public static function allTags(): array
    {
        return static::query()
            ->whereNotNull('tags')
            ->pluck('tags')
            ->flatten()
            ->filter()
            ->countBy()
            ->sortDesc()
            ->keys()
            ->all();
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function repairOrderItems(): HasMany
    {
        return $this->hasMany(RepairOrderItem::class);
    }
}
