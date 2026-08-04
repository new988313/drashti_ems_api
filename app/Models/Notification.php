<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class Notification extends Model
{
    use HasFactory;

    protected $guard_name = 'api';
    protected $table = 'notifications';

    protected $fillable = ['user_id', 'data_id', 'type', 'notification', 'readed','is_view'];

    // protected $casts = [
    //     'created_at' => 'datetime:Y-m-d H:i:s',
    //     'updated_at' => 'datetime:Y-m-d H:i:s',
    // ];

    public static function insert(array $values)
    {
        $currentDateTime = self::getCurrentDateTimeFromApi();
        if ($currentDateTime) {
            if (isset($values['type'])) {
                $values = [$values];
            }

            foreach ($values as &$value) {
                $value['created_at'] = $currentDateTime;
                $value['updated_at'] = $currentDateTime;
            }
        } else {
            Log::error('Failed to fetch API time, using server time as fallback.');
            $currentDateTime = now();
            foreach ($values as &$value) {
                $value['created_at'] = $currentDateTime;
                $value['updated_at'] = $currentDateTime;
            }
        }

        return DB::table((new static)->getTable())->insert($values);
    }

    private static function getCurrentDateTimeFromApi()
    {
        // Use server time in Asia/Kolkata timezone to avoid slow/fragile external API calls
        return Carbon::now('Asia/Kolkata')->format('Y-m-d H:i:s');
    }

    public function hasUser()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }
}


