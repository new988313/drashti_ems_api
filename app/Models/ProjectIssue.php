<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Projects;
use App\Models\ProjectMilestone;

class ProjectIssue extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'project_issues';

    protected $fillable = [
        'project_id',
        'parent_issue_id',
        'milestone_id',
        'title',
        'description',
        'priority',
        'status',
        'assignee_id',
    ];

    protected $casts = [
        'project_id'       => 'integer',
        'parent_issue_id'  => 'integer',
        'milestone_id'     => 'integer',
        'assignee_id'      => 'integer',
    ];

    public function project()
    {
        return $this->belongsTo(Projects::class, 'project_id');
    }

    public function milestone()
    {
        return $this->belongsTo(ProjectMilestone::class, 'milestone_id');
    }

    public function parent()
    {
        return $this->belongsTo(ProjectIssue::class, 'parent_issue_id');
    }

    public function subtasks()
    {
        return $this->hasMany(ProjectIssue::class, 'parent_issue_id')->orderBy('id', 'asc');
    }
}