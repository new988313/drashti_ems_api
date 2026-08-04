<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Section extends Model
{
    use HasFactory;
    protected $guard_name = 'api';
    protected $table = 'sections';
    protected $fillable = ['user_id', 'sections'];
}
