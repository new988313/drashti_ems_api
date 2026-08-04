<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\Projects;


class ProjectResource extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'project_id',
        'title',
        'url',
        'storage_path',
        'original_name',
        'mime_type',
        'size_bytes',
        'uploaded_by',
        'file_name', 
    ];

    protected $casts = [
        'size_bytes' => 'integer',
    ];

    public function project()
    {
        return $this->belongsTo(Projects::class, 'project_id');
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    // Optional helper: prefer storage URL when present
    public function getPublicUrlAttribute(): string
    {
        if (!empty($this->storage_path)) {
            try {
                return \Storage::disk('public')->url($this->storage_path);
            } catch (\Throwable $e) {}
        }
        return (string)($this->url ?? '');
    }
    
}
?>