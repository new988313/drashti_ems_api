<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeLeaves extends Model
{
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'emp_leaves';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['user_id', 'leaveType', 'leaveTime'];

    protected $casts = [
        'created_at' => 'datetime:F jS, Y',
        'updated_at' => 'datetime:F jS, Y'
    ];

    public function saveLeave($data)
    {
        $this->user_id = $data['user_id'];
        $this->leaveType = $data['leaveType'];
        if($this->leaveType === 'half-leave'){
            $this->leaveTime = '05:00:00';
        }else if($this->leaveType === 'sick-leave'){
            $this->leaveTime = $data['leaveTime'];
        }else if($this->leaveType === 'early-leave'){
            $this->leaveTime = $data['leaveTime'];
        }else{
            $this->leaveTime = null;
        }
        return $this->save();
    }
}
