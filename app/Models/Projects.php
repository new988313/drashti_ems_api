<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\ProjectIssue;
use App\Models\ProjectMilestone;
use App\Models\ProjectUpdate;
use App\Models\ProjectActivity;

class Projects extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'projects';

    protected $fillable = [
        'project_name','summary','priority','start_date','target_date',
        'description','lead_ids','member_ids','status',
    ];
    
    protected $casts = [
        'created_at'  => 'datetime:d-m-Y',
        'updated_at'  => 'datetime:F jS, Y',
        'start_date'  => 'date:Y-m-d',
        'target_date' => 'date:Y-m-d',
        'lead_ids' => 'array',
        'member_ids'  => 'array',
    ];

    // Add these new methods for rich text handling
    /**
     * Get the description as parsed rich text content
     */
    public function getParsedDescriptionAttribute()
    {
        if (empty($this->description)) {
            return null;
        }

        try {
            $decoded = json_decode($this->description, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        } catch (\Exception $e) {
            // If it's not JSON, return as plain text
        }

        return $this->description;
    }

    /**
     * Get plain text version of description
     */
    public function getPlainDescriptionAttribute()
    {
        $parsed = $this->parsed_description;
        
        if (is_array($parsed) && isset($parsed['blocks'])) {
            $text = '';
            foreach ($parsed['blocks'] as $block) {
                if (isset($block['text'])) {
                    $text .= $block['text'] . "\n";
                }
            }
            return trim($text);
        }

        return $this->description;
    }

    /**
     * Check if description is rich text (JSON format)
     */
    public function getIsRichTextAttribute()
    {
        if (empty($this->description)) {
            return false;
        }

        try {
            $decoded = json_decode($this->description, true);
            return json_last_error() === JSON_ERROR_NONE && is_array($decoded);
        } catch (\Exception $e) {
            return false;
        }
    }

    public function milestones()
    {
        return $this->hasMany(ProjectMilestone::class, 'project_id');
    }

    public function issues()
    {
        return $this->hasMany(\App\Models\ProjectIssue::class, 'project_id');
    }

    public function getLeadIdAttribute()
    {
        $leadIds = $this->lead_ids;
        return is_array($leadIds) && !empty($leadIds) ? $leadIds[0] : null;
    }

    public function updates()
    {
        return $this->hasMany(\App\Models\ProjectUpdate::class, 'project_id')->latest();
    }

    public function activities()
    {
        return $this->hasMany(\App\Models\ProjectActivity::class, 'project_id')->latest();
    }

    public function resources()
    {
        return $this->hasMany(\App\Models\ProjectResource::class, 'project_id');
    }
}