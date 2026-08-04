<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class HolidayLeaves extends Model
{
    use HasFactory, SoftDeletes;
    protected $guard_name = 'api';
    protected $table = 'holiday_leaves';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = ['*'];

    protected $casts = [
        'created_at' => 'datetime:F jS, Y',
        'updated_at' => 'datetime:F jS, Y',
        'date_range' => 'array',
        'no_of_days' => 'float',
    ];

    /*
     * Mutators that wil set data manipulation before insert record
     */
    public function setNameAttribute($value)
    {
        $value = preg_replace('/\s+/', ' ', $value);
        $this->attributes['name'] = ucfirst(strtolower($value));
    }
    // / End of Mutators /

    // / Accessor /
    public function getNameAttribute($value)
    {
        return ucfirst(strtolower($value));
    }

    public function saveHolidayLeave($data)
    {
        $this->name = $data['name'];
        $this->date = $data['date'];
        $this->no_of_days = 1;
        $this->leave_type = 'festive';
        if (preg_match("/paid/", strtolower($data['name']))) {
            $this->leave_type = 'paid';
        }
        $this->save();

        return $this; // Return the saved instance
    }

    public function getHolidayLeave()
    {
        return $this->get();
    }

    public function getHolidayLeaveById($id)
    {
        return $this->find($id);
    }

    public function updateHolidayLeave($data, $id)
    {
        $_this = $this->find($id);
        if ($_this) {
            $_this->name = $data['name'];
            $_this->date = $data['date']; // Ensure date is in Y-m-d format
            $_this->no_of_days = 1; // Set default value to 1
            $_this->leave_type = 'festive';
            if (preg_match("/paid/", strtolower(trim($data['name']))) > 0) {
                $_this->leave_type = 'paid';
            }
            return $_this->save();
        }
        return false;
    }
}
