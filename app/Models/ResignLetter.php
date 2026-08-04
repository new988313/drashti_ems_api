<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Auth;

class ResignLetter extends Model
{
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'resign_letters';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['user_id','candidate_name','designation', 'location','mobileNo', 'doj','end_date','status'];

    protected $casts = [
        'created_at' => 'datetime:F jS, Y',
        'updated_at' => 'datetime:F jS, Y',
    ];

    public function saveResignLetter($data)
    {
        $this->user_id = $data['user_id'];
        $this->candidate_name = $data['candidate_name'];
        $this->designation = $data['designation'];
        $this->location = $data['location'];
        $this->mobileNo = $data['mobileNo'];
        $this->doj = $data['doj'];
        $this->end_date = $data['end_date'];
        $this->status = 'pending';
        return $this->save();
    }

    public function hasUser()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }
}
