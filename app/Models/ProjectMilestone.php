<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Projects;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\ProjectIssue;

class ProjectMilestone extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'project_milestones';

    protected $fillable = [
        'project_id',
        'name',
        'description',
        'due_date', // Y-m-d
    ];

    protected $casts = [
        'due_date' => 'date:Y-m-d',
    ];

    public function project()
    {
        return $this->belongsTo(Projects::class, 'project_id');
    }

    public function issues()
{
    return $this->hasMany(\App\Models\ProjectIssue::class, 'milestone_id');
}
}  