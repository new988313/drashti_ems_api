<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Auth;
use Illuminate\Support\Str;

class Template extends Model
{
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'templates';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['template_name','letters', 'templates'];

    protected $casts = [
        'created_at' => 'datetime:F jS, Y',
        'updated_at' => 'datetime:F jS, Y',
        'templates' => 'array',
    ];


    public static function boot()
    {
        parent::boot();
    
        static::saving(function ($template) {

            $template->slug = Str::slug(str_replace(' ', '_', $template->template_name));
            
        });
    }

    public function saveTemplate($data)
    {
       
        $this->template_name = $data['title'];
        $this->letters = $data['letters'];
        $this->templates = $data['templates'];
        return $this->save();
    }

    public function hasUser()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }

    public function getofferletter($template)
    {
        $data = Template::where('template_name', '=', $template)->get();
       
        return $data;
    }
}
