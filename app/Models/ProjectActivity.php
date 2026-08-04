<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Projects;
use App\Models\User;

class ProjectActivity extends Model
{
    protected $table = 'project_activities';
    protected $fillable = ['project_id','user_id','action','entity_type','entity_id','message','changes'];

    protected $casts = [
        'changes' => 'array',
    ];

    public function project() { return $this->belongsTo(Projects::class, 'project_id'); }
    public function actor() { return $this->belongsTo(User::class, 'user_id'); }
}
?>
