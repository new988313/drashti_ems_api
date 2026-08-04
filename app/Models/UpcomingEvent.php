<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class UpcomingEvent extends Model
{
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'upcoming_events';

    protected $fillable = ['name', 'date', 'image', 'description'];

    protected $casts = [
        'created_at' => 'datetime:d-m-Y',
        'updated_at' => 'datetime:F jS, Y',
    ];
}
