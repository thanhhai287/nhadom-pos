<?php

namespace Modules\People\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DebtAdjustment extends Model
{
    use HasFactory;

    protected $table = 'debt_adjustments';

    protected $guarded = [];

    protected $casts = [
        'adjusted_at' => 'datetime',
    ];

    public function adjustable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function getAmountAttribute($value): int|float
    {
        return $value === null ? 0 : ((int) $value) / 100;
    }
}
