<?php

namespace App\Models;


use Illuminate\Support\Facades\DB;  
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Models\User;

class SalarySlip extends Model
{
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'salary_slips';

    protected $fillable = ['user_id','firstName','lastName','BasicSalary', 'DA', 'HRA', 'CA', 'Tax', 'netSalary', 'MonthYear'];

    protected $casts = [
        'created_at' => 'datetime:F jS, Y',
        'updated_at' => 'datetime:F jS, Y',
    ];

    public function hasUser()
    {
        return $this->hasOne(User::class, 'id', 'user_id');
    }

    public static function SalarySlip()
    {
        $result = DB::table('salary_slips')->leftJoin('users', 'salary_slips.user_id', '=', 'users.id')->select('salary_slips.*', 'users.firstName', 'users.name')->get();
        
        return $result;
    }
}
