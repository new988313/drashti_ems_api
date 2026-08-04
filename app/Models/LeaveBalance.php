<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LeaveBalance extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'month',
        'year',
        'paid_leave_allowed',
        'paid_leave_used',
        'carry_forward',
        'carry_forward_details',
    ];

    /**
     * Get the user that owns the leave balance.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
