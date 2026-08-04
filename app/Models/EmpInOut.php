<?php

namespace App\Models;

use DateTime;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;

class EmpInOut extends Authenticatable
{
    use Notifiable, HasRoles, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'emp_in_out';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['*'];

    protected $casts = [
        'created_at' => 'datetime:F jS, Y',
        'updated_at' => 'datetime:F jS, Y',
    ];

    public function hasUser()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }


    public function addInTime($data)
    {
        $this->user_id = $data['user_id'];
        $this->date = $data['in_date'];
        $this->in_time = $data['in_time'];
        $this->created_at = $data['in_date'] ." ". $data['in_time'];
        // $this->firstName = User::where('id', $data['user_id'])->value('firstName');
        $this->out_time = null;
        // $this->firstName = User::where('id', $data['user_id'])->value('firstName');
        return $this->save();
    }

    public function addOutTime($data)
    {
        // dd($data);
        $empData = $this->where('user_id', $data['user_id'])->where('date', '=',  $data['in_date'])->where('in_time', "!=", null)->where('out_time', null)->where('deleted_at', null)->where('duration', null)->limit(1)->orderBy('id', 'DESC')->first();
        $empObj = $this->find($empData->id);
        $empObj->out_time = $data['out_time'];
        $empObj->duration = $data['duration'];
        $empObj->updated_at = $data['in_date'] ." ". $data['out_time'];
        return $empObj->save();
    }

    public static function empWorkingDays($userId, $month, $year)
    {
        $sql = DB::table('emp_in_out');
        
        $result = $sql->select('user_id', 'date', 'in_time', 'out_time',
            DB::raw('TIMESTAMPDIFF(SECOND, in_time, out_time) as duration'))
        ->where('user_id', $userId)
        ->where('is_approved', '=', 0)
        ->whereNotNull('out_time')
        ->whereMonth('date', '=', $month)
        ->whereYear('date', '=', $year)
        ->get();
    
        return $result;
    }

    public static function allempWorkingDays($month, $year)
    {
        $sql = DB::table('emp_in_out');
        $result = $sql->select('*')
            ->where('is_approved', '=', 0)
            ->where('out_time', '<>', null)
            ->whereMonth('created_at', '=', $month)
            ->whereYear('created_at', '=', $year)
            // ->groupBy('user_id')
            ->get();
        
    
        return $result;
    }


    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    public function getAllEmpWorkingDays($month, $year)
    {
        return DB::table($this->getTable())
            ->whereYear('date', $year)
            ->whereMonth('date', $month)
            ->get();
    }
    
}
