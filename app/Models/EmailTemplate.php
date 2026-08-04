<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Auth;
use Illuminate\Support\Str;

class EmailTemplate extends Model
{
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'email_templates';

        /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['template_name','template_subject','template_body','template_design'];

    protected $casts = [
        'created_at' => 'datetime:F jS, Y',
        'updated_at' => 'datetime:F jS, Y',
        // 'templates' => 'array',
    ];

    public static function boot()
    {
        parent::boot();
    
        static::saving(function ($emailtemplate) {

            $emailtemplate->slug = Str::slug(str_replace(' ', '_', $emailtemplate->template_name));
            
        });
    }

    public function saveEmailTemplate($data)
    {
       
        $this->template_name = $data['template_name'];
        $this->template_subject = $data['template_subject'];
        $this->template_body = $data['template_body'];
        $this->template_design = $data['template_design'];
        return $this->save();
    }

    public function hasUser()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }

}
