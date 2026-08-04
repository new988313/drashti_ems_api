<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class ProjectIssueComment extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'project_issue_comments';

    // Add file_* columns here too
    protected $fillable = [
        'project_id',
        'issue_id',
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

    protected $appends = [
        'has_attachment',
    ];

    public function getHasAttachmentAttribute(): bool
    {
        return !empty($this->file_url) || !empty($this->file_path);
    }

    public function getResolvedFileUrlAttribute(): ?string
    {
        if (!empty($this->file_url)) return $this->file_url;
        if (!empty($this->file_path) && \Storage::disk('public')->exists($this->file_path)) {
            return \Storage::disk('public')->url($this->file_path);
        }
        return null;
    }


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

    public function author()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function parent()
    {
        return $this->belongsTo(ProjectIssueComment::class, 'parent_comment_id');
    }

    public function replies()
    {
        return $this->hasMany(ProjectIssueComment::class, 'parent_comment_id')->orderBy('created_at', 'asc');
    }
}