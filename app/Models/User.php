<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;
use Tymon\JWTAuth\Contracts\JWTSubject;
use App\Models\EmpInOut;
use App\Models\Department;
use Carbon\Carbon;
use Mail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Chatify\Facades\ChatifyMessenger as Chatify;

class User extends Authenticatable implements JWTSubject
{
    use Notifiable, HasRoles, SoftDeletes, HasFactory;
    protected $guard_name = 'api';

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
   
    protected $fillable = [
        'name', 'firstName', 'lastName', 'photo', 'gender', 'dob', 'qualification', 'last_organization', 'email', 'theme', 'personal_email', 'password', 'salary','designation_id', 'assigned_users', 'reporting_person_id', 'do_not_disturb_from', 'do_not_disturb_to','deactivated_at', 'working_hours_alert_status',
        'working_hours_full_day', 'working_hours_upper_hour'
    ];

    protected $guarded = [];

    protected $casts = [
        'created_at' => 'datetime:d-m-Y',
        'updated_at' => 'datetime:F jS, Y',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $hidden = ['password', 'email_verified_at', 'remember_token'];

    /*
     * Mutators that wil set data manipulation before insert record
     */
    public function setCreated_atAttribute($value)
    {
        $this->attributes['created_at'] = new \MongoDB\BSON\UTCDateTime(new DateTime);
    }

    public function setUpdated_atAttribute($value)
    {
        $this->attributes['updated_at'] = new \MongoDB\BSON\UTCDateTime(new DateTime);
    }
    /* End of Mutators */

    /* Accessor */
    public function getFirstNameAttribute($value)
    {
        return ucfirst($value);
    }

    public function getLastNameAttribute($value)
    {
        return ucfirst($value);
    }

    public function getNameAttribute($value)
    {
        return strtolower($value);
    }

    public function getGenderAttribute($value)
    {
        return ucfirst($value);
    }

    public function getQualificationAttribute($value)
    {
        return ucfirst($value);
    }

    public function getLastOrganizationAttribute($value)
    {
        return ucfirst($value);
    }
    /* End of Accessor */

    public function getUsers()
    {
        return $this->with(['roles', 'permissions'])->get();
    }

    public function getUser($id)
    {
        return $this->with(['roles', 'permissions'])->find($id);
    }

    public function generateToken()
    {
        $this->api_token = str_random(60);
        $this->save();

        return $this->api_token;
    }

    public function saveUser($data)
    {
        $this->firstName = $data['firstName'];
        $this->lastName = $data['lastName'];
        $this->photo = $data['photo'];
        $this->gender = $data['gender'];
        $this->dob = $data['dob'];
        $this->qualification = $data['qualification'];
        $this->last_organization = $data['last_organization'];
        $this->name = $data['name'];
        $this->email = $data['email'];
        $this->personal_email = $data['personal_email'];
        $this->password = $data['password'];
        $this->salary = $data['salary'];
        $this->mobileNo = $data['mobileNo'];
        $this->bankName = $data['bankName'];
        $this->bankAccNo = $data['bankAccNo'];
        $this->doj = $data['doj'];
        $this->location = $data['location'];
        $this->department = $data['department'];
        $this->designation = $data['designation'];
        $this->designation_id = $data['designation_id'];
        $this->assigned_users = $data['assigned_users'];
        $this->reporting_person_id = $data['reporting_person_id'];
        // $this->allowed_ip = $data['allowed_ip'];
        return $this->save();
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [];
    }

    /**
     * Send an e-mail reminder to the user.
     *
     * @param  Request  $request
     * @param  int  $id
     * @return Response
     */
    public function sendEmailReminder($request, $id)
    {
        $user = User::findOrFail($id);

        Mail::send('mail.html.message', ['user' => $user], function ($m) use ($user) {
            $m->from('hello@app.com', 'Your Application');

            $m->to($user->email, $user->name)->subject('Your Reminder!');
        });
    }

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id', 'id');
    }
}
