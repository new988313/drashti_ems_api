<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class TaskManagement extends Model
{
    use HasFactory;
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'task_managements';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'project_task_id',
        'task',
        'project_name',
        'developer_name',
        'developer_user_id',
        'task_date_time',
        'task_deliver_date',
        'description',
        'assign_by',
        'status',
        'notified',
        'sub_tasks',
        'activity_logs'
    ];

    protected $casts = [
        // 'date_range' => 'array',
        // 'sub_tasks' => 'array'
    ];

    public function assignByUser()
    {
        return $this->belongsTo(User::class, 'assign_by');
    }
}
