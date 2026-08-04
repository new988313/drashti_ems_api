<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmpDailyHrs extends Model
{
    use HasFactory, Notifiable, HasRoles, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'emp_daily_hrs';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['user_id', 'working_hrs', 'date'];

    public function saveWorkingHours($data)
    {
    	$this->user_id = $data['user_id'];
    	$this->date = Date('Y-m-d');
    	$this->working_hrs = $data['working_hrs'];
    	return $this->save();
    }
}
