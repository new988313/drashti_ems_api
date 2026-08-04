<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WorkingHours extends Model
{
    use HasFactory;

    protected $fillable = [
        'full_day_hours',
        'half_day_hours',
        'late_threshold_time',
        'status_colors',
        'carry_forward_expiry_months', 
    ];

    protected $casts = [
        'created_at' => 'datetime:d-m-Y',
        'updated_at' => 'datetime:F jS, Y',
        'status_colors' => 'array',
    ];
    
    public $timestamps = true;
    public $incrementing = false;
    protected $primaryKey = null;

    public function getStatusColor($status)
    {
        $colors = $this->status_colors ?? [];
        return $colors[$status] ?? '#607D8B'; 
    }

    /**
     * Get the carry forward expiry period in months (default to 3 if not set)
     */
    public function getCarryForwardExpiryMonths()
    {
        return $this->carry_forward_expiry_months ?? 3;
    }
}
