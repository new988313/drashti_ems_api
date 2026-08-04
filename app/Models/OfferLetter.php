<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;
use Auth;

class OfferLetter extends Model
{
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'offer_letters';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['user_id','candidate_name','designation','date_of_join', 'monthly_salary', 'location	'];

    protected $casts = [
        'created_at' => 'datetime:F jS, Y',
        'updated_at' => 'datetime:F jS, Y',
    ];

    public function saveOfferLetter($data)
    {
        $this->user_id = $data['user_id'];
        $this->candidate_name = $data['candidate_name'];
        $this->designation = $data['designation'];
        $this->date_of_join = $data['date_of_join'];
        $this->monthly_salary = $data['monthly_salary'];
        $this->location = $data['location'];
        return $this->save();
    }

    public function hasUser()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }
}
