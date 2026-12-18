<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    /** 舊系統轉移時,無車主車輛共用的預設客戶 */
    public const PLACEHOLDER_NAME = '(未指定客戶)';

    protected $guarded = [];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'birthday' => 'date',
            'password' => 'hashed',
        ];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function repairOrders(): HasMany
    {
        return $this->hasMany(RepairOrder::class);
    }

    public function notes(): MorphMany
    {
        return $this->morphMany(Note::class, 'notable')->latest();
    }

    public function isPlaceholder(): bool
    {
        return $this->name === self::PLACEHOLDER_NAME;
    }

    /** 前台公開顯示用:只露姓氏 */
    public function getMaskedNameAttribute(): string
    {
        $name = trim($this->name ?? '');

        return $name === '' ? '****' : mb_substr($name, 0, 1).'**';
    }
}
