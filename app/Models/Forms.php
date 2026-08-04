<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Auth;
use Illuminate\Support\Str;

class Forms extends Model
{
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'forms';

       /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['form_name','form_details', 'form_content'];

    protected $casts = [
        'created_at' => 'datetime:F jS, Y',
        'updated_at' => 'datetime:F jS, Y',
        'form_details' => 'array',
        'form_content' => 'array',
    ];

    public function saveForm($data)
    {
       
        $this->form_name = $data['form_name'];
        $this->form_details = $data['form_details'];
        $this->form_content = $data['form_content'];
        return $this->save();
    }

    public function hasUser()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }


}