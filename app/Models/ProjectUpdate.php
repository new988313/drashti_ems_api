<?php
namespace App\Models;

use App\Models\Projects;
use App\Models\ProjectUpdateComment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;


class ProjectUpdate extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'project_updates';

    protected $fillable = ['project_id','user_id','status','text'];

    public function project() { return $this->belongsTo(Projects::class, 'project_id'); }
    public function comments()
    {
        return $this->hasMany(ProjectUpdateComment::class, 'project_update_id');
    }
    
    public function author() { return $this->belongsTo(User::class, 'user_id'); }
}
?>
