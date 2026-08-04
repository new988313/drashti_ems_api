<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectUpdateComment extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'project_update_comments';

    // Add file_* columns here
    protected $fillable = [
        'project_update_id',
        'user_id',
        'text',
        'parent_comment_id',
        'file_path',
        'file_url',
        'file_name',
        'file_mime',
        'file_size',
    ];

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'file_size'  => 'integer',
    ];

    // Virtuals to simplify UI logic
    protected $appends = [
        'has_attachment',
    ];

    public function getHasAttachmentAttribute(): bool
    {
        return !empty($this->file_url) || !empty($this->file_path);
    }

    // If you want a single resolved URL (prefer file_url if present)
    public function getResolvedFileUrlAttribute(): ?string
    {
        if (!empty($this->file_url)) return $this->file_url;
        if (!empty($this->file_path) && \Storage::disk('public')->exists($this->file_path)) {
            return \Storage::disk('public')->url($this->file_path);
        }
        return null;
    }

    // Clean up stored file on force-delete only
    protected static function booted(): void
    {
        static::forceDeleted(function (self $comment) {
            try {
                if (!empty($comment->file_path) && \Storage::disk('public')->exists($comment->file_path)) {
                    \Storage::disk('public')->delete($comment->file_path);
                }
            } catch (\Throwable $e) {
                \Log::warning('Failed to delete ProjectUpdateComment file', [
                    'id' => $comment->id, 'error' => $e->getMessage()
                ]);
            }
        });
    }

    public function parentUpdate()
    {
        return $this->belongsTo(ProjectUpdate::class, 'project_update_id');
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function parentComment()
    {
        return $this->belongsTo(ProjectUpdateComment::class, 'parent_comment_id');
    }

    public function replies()
    {
        return $this->hasMany(ProjectUpdateComment::class, 'parent_comment_id')->orderBy('created_at', 'asc');
    }

    public function isReply()
    {
        return !is_null($this->parent_comment_id);
    }

    public function allReplies()
    {
        return $this->replies()->with('allReplies');
    }
}