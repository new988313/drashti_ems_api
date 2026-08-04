<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
class LeaveTicket extends Model
{
    use HasFactory;
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'leave_tickets';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['user_id','leaveType','ticket_mesasge','date_range', 'firstleavetype', 'secondleavetype','no_of_days','status'];

    protected $casts = [
        'date_range' => 'array',
        // 'no_of_days' => 'float'
    ];

    // public function createLeaveTicket($data)
    // {
    //     $_this = $this;
    //     $_this->user_id = $data['user_id'];
    //     $_this->leaveType = $data['leaveType'];
    //     $_this->ticket_mesasge = $data['ticketMesasge'];
    //     $_this->date_range = $data['dateRange'];
    //     $_this->no_of_days = $data['noOfDays'];
    //     $_this->status = 'pending';
    //     return $_this->save();
    // }

    public function hasUser()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
