<?php

namespace App\Models;

use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Database\Eloquent\SoftDeletes;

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

    public function addInTime($data)
    {
    	$this->user_id = $data['user_id'];
    	$this->date = Date('Y-m-d');
    	$this->in_time = $data['in_time'];
    	$this->out_time = null;
    	return $this->save();
    }

    public function addOutTime($data)
    {
        $empData = $this->where('user_id', $data['user_id'])->where('out_time', null)->limit(1)->orderBy('id', 'DESC')->first();
        $empObj = $this->find($empData->id);
        $empObj->out_time = $data['out_time'];
        return $empObj->save();
    }

    public function empWorkingDays($userId, $month)
    {
        return $this->where('user_id', $userId)->where('out_time', '<>', null)->whereMonth('created_at', '=', $month)->get();
    }
}
