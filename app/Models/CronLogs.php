<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Log;

class CronLogs extends Model
{
    use HasFactory, Notifiable, HasRoles, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'cron_logs';
    protected $guarded = [];
    
    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['crone_name', 'crone_status', 'ip_address'];

    protected $casts = [
        'created_at' => 'datetime:d-m-Y',
        'updated_at' => 'datetime:F jS, Y',
    ];
    
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
    }

    public static function createLog($data)
    {
        try {
            $data['ip_address'] = $_SERVER['REMOTE_ADDR'];
            return self::create($data);
        } catch (\Exception $e) {
            Log::error('Error creating cron log: ' . $e->getMessage());
            return false;
        }
    }
}