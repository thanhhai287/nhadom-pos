<?php

namespace Modules\Sale\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CashShift extends Model
{
    use HasFactory;

    protected $table = 'cash_shifts';

    protected $guarded = [];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function sales()
    {
        return $this->hasMany(Sale::class, 'cash_shift_id', 'id');
    }

    public function scopeOpen($query)
    {
        return $query->where('status', 'open');
    }

    public function scopeClosed($query)
    {
        return $query->where('status', 'closed');
    }

    public function getOpeningCashAttribute($value)
    {
        return $value === null ? 0 : $value / 100;
    }

    public function getCountedCashAttribute($value)
    {
        return $value === null ? null : $value / 100;
    }

    public function getExpectedCashAttribute($value)
    {
        return $value === null ? null : $value / 100;
    }

    public function getDifferenceAttribute($value)
    {
        return $value === null ? null : $value / 100;
    }
}
