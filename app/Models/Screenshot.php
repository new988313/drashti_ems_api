<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Screenshot extends Model
{
    use SoftDeletes;
    protected $table = 'screenshots';
	 public $timestamps = false;
    protected $fillable=[
            'user_id','screenShotImage','screeShotDateTime'
        ];
		
}