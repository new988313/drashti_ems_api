<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Experience extends Model
{
    use HasFactory;
    use SoftDeletes;
    protected $table = 'experiences';
	
    protected $fillable=[
            'minExpYear','maxExpYear'
        ];

        protected $casts = [
            'created_at' => 'datetime:d-m-Y',
            'updated_at' => 'datetime:F jS, Y',
        ];
}
