<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Qualification extends Model
{
    use HasFactory;
	 use SoftDeletes;
    protected $table = 'qualifications';
	
    protected $fillable=[
            'qualification'
        ];

        protected $casts = [
            'created_at' => 'datetime:d-m-Y',
            'updated_at' => 'datetime:F jS, Y',
        ];
}
