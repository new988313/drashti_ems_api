<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Job extends Model
{
    use SoftDeletes;
    protected $table = 'jobs';
    protected $fillable=[
            'jobTitle','numberOfVacancies','expRequired','minQuallification','jobActive','jobDescription','companyProfile','rolesResponbilities'
        ];

        protected $casts = [
            'created_at' => 'datetime:d-m-Y',
            'updated_at' => 'datetime:F jS, Y',
        ];
		
}