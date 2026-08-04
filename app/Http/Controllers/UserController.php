<?php

namespace App\Http\Controllers;

use App\Mail\SalarySlipMail;
use App\Models\CronLogs;
use App\Models\Designation;
use App\Models\EmpInOut;
use App\Models\EmployeeLeaves;
use App\Models\HolidayLeaves;
use App\Models\LeaveBalance;
use App\Models\LeaveTicket;
use App\Models\SalarySlip;
use App\Models\Section;
use App\Models\Template;
use App\Models\User;
use App\Models\WorkingHours;
use Artisan;
use Auth;
use Carbon\Carbon;
use DateTime;
use DB;
use Hash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Lang;
use PDF;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Spatie\Permission\Models\Role;
use Validator;
use App\Services\StreamChatService;
use Illuminate\Support\Facades\App;
       


class UserController extends Controller
{
    protected $request;
    protected $response;
    protected $user;
    protected $role;
    protected $validateRequest;
    protected $empWorkingDays;
    protected $searchValue;
    protected $SalarySlip;

    public function __construct(Request $request, Validator $validateRequest, User $user, Role $role, EmpInOut $empWorkingDays, SalarySlip $SalarySlip)
    {
        $this->request = $request;
        $this->user = $user;
        $this->role = $role;
        $this->validateRequest = $validateRequest;
        $this->empWorkingDays = $empWorkingDays;
        $this->SalarySlip = $SalarySlip;
    }

    public function getUsers()
    {
        $this->response['status'] = false;
        try {
            $resultData = $this->user->orderBy('created_at', 'desc')->get();
            if (isset($resultData)) {
                foreach ($resultData as $user) {
                    $user->created_at = date('d-m-Y', strtotime($user->created_at));
                }

                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $resultData;
                return response()->json($this->response);
            }
            $this->response['data'] = [];
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function getLoggedUserImage()
    {
        $this->response['status'] = false;
        try {
            $userId = Auth::id();
            $user = $this->user->find($userId);

            if ($user) {
                $userImage = $user->photo;
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $userImage;
                return response()->json($this->response);
            } else {
                $this->response['message'] = Lang::get('messages.404');
            }
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function getUserImageById($id)
    {
        $this->response['status'] = false;
        try {
            $user = $this->user->find($id);

            if ($user) {
                $userImage = $user->photo;
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $userImage;
                return response()->json($this->response);
            } else {
                $this->response['message'] = Lang::get('messages.404');
            }
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
        }
        return response()->json($this->response);
    }

    public function toggleRole($userId)
    {
        $response = ['status' => false];
        try {
            $currentUser = Auth::user();
            if (!$currentUser->hasRole('Super Admin') && !$currentUser->hasRole('Employee')) {
                $response['message'] = Lang::get('messages.403');
                return response()->json($response, 403);
            }

            $targetUser = User::find($userId);
            if (!$targetUser) {
                $response['message'] = Lang::get('messages.404');
                return response()->json($response, 404);
            }

            if ($targetUser->hasRole('Super Admin')) {
                $targetUser->removeRole('Super Admin');
                $targetUser->assignRole('Employee');
                $targetUser->is_role_toggled = true;
            } else {
                $targetUser->removeRole('Employee');
                $targetUser->assignRole('Super Admin');
                $targetUser->is_role_toggled = false;
            }

            $targetUser->save();

            $response['status'] = true;
            $response['message'] = Lang::get('messages.200');
            return response()->json($response, 200);

        } catch (Exception $e) {
            $response['message'] = Lang::get('messages.500');
            return response()->json($response, 500);
        }
    }

    public function getCurrentUserRole()
    {
        $user = Auth::user();

        $role = $user->roles->pluck('name')->first();
        $roleToggled = $user->is_role_toggled;
        return response()->json(['role' => $role, 'roleToggled' => $roleToggled], 200);
    }

    public function assignRole()
    {
        $this->response['status'] = false;
        try {
            $validateRequest = $this->validateRequest::make($this->request->all(), [
                'userId' => 'required',
                'roleName' => 'required',
            ]);

            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }

            $data = [
                'userId' => $this->request->input('userId'),
                'roleName' => $this->request->input('roleName'),
            ];
            $user = $this->user->getUser($data['userId']);
            if (!$user) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.204');
                return response()->json($this->response);
            } else {
                $user->assignRole([$data['roleName']]);
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (\Tymon\JWTAuth\Exceptions\TokenExpiredException $e) {
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.logout');
        } catch (\Tymon\JWTAuth\Exceptions\TokenInvalidException $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
        } catch (\Tymon\JWTAuth\Exceptions\JWTException $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function removeRole()
    {
        $this->response['status'] = false;
        try {
            $validateRequest = $this->validateRequest::make($this->request->all(), [
                'userId' => 'required',
                'roleName' => 'required',
            ]);

            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }

            $data = [
                'userId' => $this->request->input('userId'),
                'roleName' => $this->request->input('roleName'),
            ];
            $user = $this->user->getUser($data['userId']);
            if (!$user) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.204');
                return response()->json($this->response);
            } else {
                $user->removeRole($data['roleName']);
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function updateUser($userId)
    {
        $this->response['status'] = false;
        try {
            $validateRequest = $this->validateRequest::make($this->request->all(), [
                'firstName' => 'required',
                'lastName' => 'required',
                // 'photo' => 'required',
                'gender' => 'required',
                'dob' => 'required',
                'qualification' => 'required',
                // 'last_organization' => 'required',
                'email' => 'required|string|email|max:100|unique:users' . ',id,' . $userId,
                'assigned_users.*' => 'exists:users,id',
                'reporting_person_id' => 'exists:users,id',
            ]);

            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }

            $user = $this->user->getUser($userId);
            if (isset($user) && $user !== null) {
                $oldReportingPersonIds = json_decode($user->reporting_person_id, true) ?? [];

                $user->email = $this->request->input('email');
                $user->personal_email = $this->request->input('personal_email');
                $user->firstName = $this->request->input('firstName');
                $user->lastName = $this->request->input('lastName');
                $user->photo = $this->request->input('photo');
                $user->gender = $this->request->input('gender');
                $user->dob = $this->request->input('dob');
                $user->qualification = $this->request->input('qualification');
                $user->last_organization = $this->request->input('last_organization');
                $user->salary = $this->request->input('salary');
                $user->mobileNo = $this->request->input('mobileNo');
                $user->bankName = $this->request->input('bankName');
                $user->bankAccNo = $this->request->input('bankAccNo');
                $user->doj = $this->request->input('doj');
                $user->location = $this->request->input('location');
                $user->department = $this->request->input('department');
                $user->designation = $this->request->input('designation');
                $user->designation_id = $this->request->input('designation_id');
                $user->assigned_users = $this->request->has('assigned_users') ? json_encode($this->request->input('assigned_users')) : null;
                $user->reporting_person_id = $this->request->has('reporting_person_id') ? json_encode($this->request->input('reporting_person_id')) : null;
                // $user->allowed_ip = $this->request->input('allowed_ip');

                if ($this->request->input('password') != "") {
                    $user->password = Hash::make($this->request->input('password'));
                }

                if (!empty($this->request->input('roleName'))) {
                    $user->syncRoles($this->request->input('roleName'));
                }

                if ($user->save()) {
                    $newReportingPersonIds = $this->request->input('reporting_person_id', []);

                    if (is_string($newReportingPersonIds)) {
                        $newReportingPersonIds = json_decode($newReportingPersonIds, true);
                    }

                    $removedReportingPersons = array_diff($oldReportingPersonIds, $newReportingPersonIds);

                    foreach ($removedReportingPersons as $removedId) {
                        $removedUser = User::find($removedId);
                        if ($removedUser) {
                            $currentAssignedUsers = $removedUser->assigned_users ? json_decode($removedUser->assigned_users, true) : [];
                            if (($key = array_search($userId, $currentAssignedUsers)) !== false) {
                                unset($currentAssignedUsers[$key]);
                                $removedUser->assigned_users = json_encode(array_values($currentAssignedUsers));
                                $removedUser->save();
                            }
                        }
                    }

                    foreach ($newReportingPersonIds as $assignedUserId) {
                        $assignedUser = User::find($assignedUserId);
                        if ($assignedUser) {
                            $currentAssignedUsers = $assignedUser->assigned_users ? json_decode($assignedUser->assigned_users, true) : [];
                            if (!in_array($userId, $currentAssignedUsers)) {
                                $currentAssignedUsers[] = $userId;
                                $assignedUser->assigned_users = json_encode($currentAssignedUsers);
                                $assignedUser->save();
                            }
                        }
                    }

                    $this->response['status'] = true;
                    $this->response['message'] = Lang::get('messages.200');
                    $this->response['data'] = $this->user->getUser($userId)->toArray();
                    return response()->json($this->response, 200);
                }
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function getAuthUser()
    {
        $this->response['status'] = false;
        try {
            $user = Auth::user();
            $userPermissions = (Auth::user() !== null) ? Auth::user()->getPermissionsViaRoles()->toArray() : [];
            $permissions = [];
            foreach ($userPermissions as $key => $userPermission) {
                array_push($permissions, $userPermission['name']);
            }
            $data = [
                'user' => $user,
                'userAccess' => $permissions,
            ];
            if (isset($user) && $user !== null) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $data;
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function getAuthUserPermissions()
    {
        $this->response['status'] = false;
        try {
            $user = Auth::user();
            if ($user) {
                $permissions = $user->roles()->with('permissions')->get()->flatMap(function ($role) {
                    return $role->permissions;
                })->pluck('name')->unique()->values()->toArray();

                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = ['permissions' => $permissions];
                return response()->json($this->response, 200);
            } else {
                $this->response['message'] = Lang::get('messages.404');
                return response()->json($this->response, 404);
            }
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
            return response()->json($this->response, 500);
        }
    }

    public function createUser()
    {
        $this->response['status'] = false;
        try {
            $validateRequest = $this->validateRequest::make($this->request->all(), [
                'firstName' => 'required',
                'lastName' => 'required',
                // 'photo' => 'required',
                'gender' => 'required',
                'dob' => 'required',
                'qualification' => 'required',
                // 'last_organization' => 'required',
                'email' => 'required|string|email|max:100|unique:users',
                'password' => 'required|regex:/^(?=.*\d)(?=.*[A-Z])(?=.*\W).{8,16}$/',
                'salary' => 'required',
                // 'mobileNo' => 'required',
                // 'bankName' => 'required',
                // 'bankAccNo' => 'required',
                'doj' => 'required',
                // 'location' => 'required',
                // 'department' => 'required',
                // 'designation' => 'required',
                'assigned_users.*' => 'exists:users,id',
                'reporting_person_id' => 'exists:users,id',
            ]);

            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
            $data = [
                'firstName' => $this->request->input('firstName'),
                'lastName' => $this->request->input('lastName'),
                'photo' => $this->request->input('photo'),
                'gender' => $this->request->input('gender'),
                'dob' => date('Y-m-d', strtotime($this->request->input('dob'))),
                'qualification' => $this->request->input('qualification'),
                'last_organization' => $this->request->input('last_organization'),
                'email' => $this->request->input('email'),
                'personal_email' => $this->request->input('personal_email'),
                'name' => "emp_" . (($this->user->limit(1)->orderBy('id', 'DESC')->first()) && $this->user->limit(1)->orderBy('id', 'DESC')->first()['id'] > 0 ? (int) ($this->user->limit(1)->orderBy('id', 'DESC')->first()['id'] + 1) : 1),
                'password' => Hash::make($this->request->input('password')),
                'salary' => $this->request->input('salary'),
                'mobileNo' => $this->request->input('mobileNo'),
                'bankName' => $this->request->input('bankName'),
                'bankAccNo' => $this->request->input('bankAccNo'),
                'doj' => date('Y-m-d', strtotime($this->request->input('doj'))),
                'location' => $this->request->input('location'),
                'department' => $this->request->input('department'),
                'designation' => $this->request->input('designation'),
                'designation_id' => $this->request->input('designation_id'),
                'assigned_users' => $this->request->has('assigned_users') ? json_encode($this->request->input('assigned_users')) : null,
                'reporting_person_id' => $this->request->has('reporting_person_id') ? json_encode($this->request->input('reporting_person_id')) : null,
            ];
            $user = $this->user->saveUser($data);
            if (isset($user) && $user !== false) {
                $lastUser = $this->user->limit(1)->orderBy('id', 'DESC')->first();
                $lastUser2 = $lastUser->id;

                $assignedUserIds = $this->request->input('reporting_person_id', []);
                foreach ($assignedUserIds as $assignedUserId) {
                    $assignedUser = User::find($assignedUserId);
                    // dd($assignedUser);
                    if ($assignedUser) {
                        $currentAssignedUsers = $assignedUser->assigned_users ? json_decode($assignedUser->assigned_users, true) : [];
                        if (!in_array($lastUser2, $currentAssignedUsers)) {
                            $currentAssignedUsers[] = $lastUser2;
                            $assignedUser->assigned_users = json_encode($currentAssignedUsers);
                            $assignedUser->save();
                        }
                    }
                }

                if (!empty($this->request->input('roleName'))) {
                    $role = Role::where('name', $this->request->input('roleName'))->first();
                    if ($role) {
                        $lastUser->assignRole([$role->id]);
                        $lastUser->role_id = $role->id;
                        $lastUser->save();
                    }
                }
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.201');
                return response()->json($this->response, 201);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function calculateWorkingHrs()
    {
        $this->response['status'] = false;
        try {
            $artisan = Artisan::call('calculate:workingHours');
            if (isset($artisan) && (bool) $artisan === true) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                return response()->json($this->response);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function removeUser($id)
    {
        $this->response['status'] = false;
        try {
            $resultData = $this->user->find($id);
            if (isset($resultData)) {
                $resultData->delete();
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }

    public function getAttendence($month, $year)
    {
        $this->response['status'] = false;
        try {
            if (Auth::user() === null) {
                $this->response['message'] = Lang::get('messages.401');
                return response()->json($this->response, 200);
            }
            $resultData = $this->empWorkingDays->empWorkingDays(Auth::user()->id, $month, $year);
            $attendendeddays = $this->empWorkingDays->where('user_id', Auth::user()->id)->whereMonth('created_at', '=', $month)->get()->groupBy('date');
            $totalAttendedDays = new HolidayLeaves;
            $totalAttendedDays = $totalAttendedDays->where('leave_type', 'paid')->first();
            $data = [
                'totalWorkingDays' => $this->getWorkingDays($month),
                'totalLeaveDays' => (int) 1,
                'totalPaidLeaveDays' => (isset($totalAttendedDays) && $totalAttendedDays !== null) ? (float) $totalAttendedDays['no_of_days'] : (float) 1,
                'totalAttendedDays' => (int) sizeof($attendendeddays),
                'attendedWorkingDays' => $resultData,
            ];

            if (isset($resultData)) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $data;
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }

    public static function getWorkingDays($month)
    {

        $workdays = 0;
        $type = CAL_GREGORIAN;
        $day_count = cal_days_in_month($type, $month, date('Y'));

        for ($i = 1; $i <= $day_count; $i++) {

            $date = date('Y') . '/' . $month . '/' . $i; //format date
            $get_name = date('l', strtotime($date)); //get week day
            $day_name = substr($get_name, 0, 3); // Trim day name to 3 chars

            //if not a weekend add day to array
            if ($day_name != 'Sun' && $day_name != 'Sat') {
                $workdays = $workdays + 1;
                // $workdays[] = $i;
            }
        }
        $holidayLeaves = new HolidayLeaves;
        $holidayLeaves = $holidayLeaves->where('leave_type', 'festive')->whereMonth('date', (int) $month)->get();
        $totalHolidayLeaves = 0;
        foreach ($holidayLeaves as $holidayLeave) {
            $totalHolidayLeaves += $holidayLeave['no_of_days'];
        }
        return $workdays - $totalHolidayLeaves;
    }

    public function getSingleUser($useId)
    {
        $this->response['status'] = false;
        try {
            $resultData = $this->user->getUser($useId);
            if (isset($resultData)) {
                $resultData['dob'] = date('d-m-Y', strtotime($resultData['dob']));
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $resultData;
                return response()->json($this->response);
            }
            $this->response['data'] = [];
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function getWorkingHours()
    {
        $this->response['status'] = false;
        try {
            $workingHoursConfig = WorkingHours::first();
            if ($workingHoursConfig) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $workingHoursConfig;
                return response()->json($this->response, 200);
            } else {
                $this->response['message'] = Lang::get('messages.404');
                return response()->json($this->response, 404);
            }
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = 'Error fetching working hours';
            return response()->json($this->response, 500);
        }
    }

    public function saveWorkingHours(Request $request)
    {
        $this->response['status'] = false;
        try {
            if (Auth::user() === null) {
                $this->response['message'] = Lang::get('messages.401');
                return response()->json($this->response, 401);
            }

            $fullDayHours = $request->input('fullDayHours');
            $halfDayHours = $request->input('halfDayHours');
            $lateThresholdTime = $request->input('lateThresholdTime', '10:30:00'); 

            // Check if there is an existing record
            $workingHoursConfig = WorkingHours::first();

            if ($workingHoursConfig) {
                // Update existing record
                $workingHoursConfig->old_full_day_hours = $workingHoursConfig->full_day_hours;
                $workingHoursConfig->old_half_day_hours = $workingHoursConfig->half_day_hours;
                $workingHoursConfig->effective_date = Carbon::now()->addDay()->format('Y-m-d');
                $workingHoursConfig->update([
                    'full_day_hours' => $fullDayHours,
                    'half_day_hours' => $halfDayHours,
                    'late_threshold_time' => $lateThresholdTime,
                ]);
            } else {
                // Create new record
                WorkingHours::create([
                    'full_day_hours' => $fullDayHours,
                    'half_day_hours' => $halfDayHours,
                    'old_full_day_hours' => null,
                    'old_half_day_hours' => null,
                    'effective_date' => Carbon::now()->addDay()->format('Y-m-d'),
                    'late_threshold_time' => $lateThresholdTime,
                ]);
            }

            $this->response['status'] = true;
            $this->response['message'] = 'Working hours saved successfully';
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = 'Error saving working hours';
        }
        return response()->json($this->response, 500);
    }

    public function getStatusColors()
    {
        $workingHoursConfig = \App\Models\WorkingHours::first();
        $statusColors = [];
    
        if ($workingHoursConfig && is_array($workingHoursConfig->status_colors)) {
            $statusColors = $workingHoursConfig->status_colors;
        } elseif ($workingHoursConfig && is_string($workingHoursConfig->status_colors)) {
            // In case it's stored as JSON string in DB
            $decoded = json_decode($workingHoursConfig->status_colors, true);
            if (is_array($decoded)) {
                $statusColors = $decoded;
            }
        }
    
        return response()->json([
            'status' => true,
            'data' => $statusColors,
            'working_hours' => $workingHoursConfig,
        ]);
    }

public function updateStatusColors(Request $request)
{
    $this->response['status'] = false;
    try {
        $statusColors = $request->input('status_colors');
        if (!is_array($statusColors)) {
            return response()->json([
                'status' => false,
                'message' => 'status_colors must be an associative array.'
            ], 400);
        }

        $defaultStatuses = [
            'Present',
            'Absent',
            'Half day',
            'Left Early',
            'Comes Late',
            'Week Off',
            'Holiday'
        ];

        $workingHoursConfig = \App\Models\WorkingHours::first(); // will get the row with the lowest id

        if ($workingHoursConfig) {
            // Update only provided statuses, keep others unchanged
            $currentColors = is_array($workingHoursConfig->status_colors) ? $workingHoursConfig->status_colors : [];
            foreach ($defaultStatuses as $status) {
                if (!isset($currentColors[$status])) {
                    $currentColors[$status] = '#000000';
                }
            }
            foreach ($statusColors as $status => $color) {
                $currentColors[$status] = empty($color) ? '#000000' : $color;
            }
            $workingHoursConfig->status_colors = $currentColors;
            $workingHoursConfig->save();

            $finalStatusColors = $workingHoursConfig->status_colors;
        } else {
            // No existing data, create new with provided or default
            $finalStatusColors = [];
            foreach ($defaultStatuses as $status) {
                $finalStatusColors[$status] = !empty($statusColors[$status]) ? $statusColors[$status] : '#000000';
            }
            // Add any extra statuses from request
            foreach ($statusColors as $status => $color) {
                if (!isset($finalStatusColors[$status])) {
                    $finalStatusColors[$status] = empty($color) ? '#000000' : $color;
                }
            }
            \App\Models\WorkingHours::create([
                'status_colors' => $finalStatusColors,
            ]);
        }

        return response()->json([
            'status' => true,
            'message' => 'Status colors updated successfully.',
            'data' => $finalStatusColors
        ], 200);
    } catch (\Exception $e) {
        return response()->json([
            'status' => false,
            'message' => $e->getMessage()
        ], 500);
    }
}

    /**
     * Function for get duration based on dates - 08/04/2021
     */

    private function timeToSeconds($time)
    {
        $parts = explode(':', $time);
        return ($parts[0] * 3600) + ($parts[1] * 60) + $parts[2];
    }

    private function convertTimeToSecond(string $time): int
    {
        $d = explode(':', $time);
        return ($d[0] * 3600) + ($d[1] * 60) + $d[2];
    }

    public function addSalary($userId)
    {

        $this->response['status'] = false;
        try {
            $user = $this->user->getUser($userId);

            if (isset($user) && $user !== null) {
                $user->salary = $this->request->input('salary');

                if ($user->save()) {
                    $this->response['status'] = true;
                    $this->response['message'] = Lang::get('messages.200');
                    return response()->json($this->response, 200);
                }
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function addSalarySlip()
    {
        set_time_limit(300);
        $this->response['status'] = false;
        try {
            $currentMonth = date('m');
            $currentYear = date('Y');

            $userIds = User::where('user_logged', 1)->pluck('id')->toArray();
            // dd($userIds);

            if (!empty($userIds)) {
                $allSlipsGenerated = true;
                foreach ($userIds as $userId) {
                    $exists = SalarySlip::where('user_id', $userId)
                        ->whereMonth('created_at', '=', $currentMonth)
                        ->whereYear('created_at', '=', $currentYear)
                        ->exists();
                    if (!$exists) {
                        $allSlipsGenerated = false;
                        break;
                    }
                }

                if ($allSlipsGenerated) {
                    $this->response['message'] = Lang::get('Salary Slip for this month are already generated');
                    return response()->json($this->response, 409);
                }

                $artisan = Artisan::call('salary:cron');
                foreach ($userIds as $userId) {
                    $this->generatePdfSalary($userId);
                }

                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                return response()->json($this->response);
            } else {
                $this->response['message'] = Lang::get('messages.no_users_found');
                return response()->json($this->response, 404);
            }
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    public function deleteSalarySlip($id)
    {
        $this->response['status'] = false;
        try {
            $salarySlip = SalarySlip::withTrashed()->find($id);
            if ($salarySlip) {
                $salarySlip->forceDelete();
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                return response()->json($this->response);
            } else {
                $this->response['message'] = Lang::get('messages.404');
            }
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function getSalarySlip($month, $year, $userId)
    {
        $this->response['status'] = false;
        try {
            $user = $this->user->where('id', $userId)->first();

            $salarySlip = SalarySlip::where('user_id', $userId)->whereMonth('created_at', '=', $month)->whereYear('created_at', '=', $year)->get();
            $totalWorkingDays = $this->getWorkingDays($month);
            $PaidLeave = new EmployeeLeaves;
            $totalPaidLeaveDays = (float) 0;
            $PaidLeave = $PaidLeave->where('user_id', $userId)->whereMonth('created_at', '=', $month)->whereYear('created_at', '=', $year)->get();
            foreach ($PaidLeave as $values) {
                if ($values->leaveType == "full-leave") {
                    $totalPaidLeaveDays = $totalPaidLeaveDays + (float) 1;
                } else if ($values->leaveType == "half-leave") {
                    $totalPaidLeaveDays = $totalPaidLeaveDays + (float) 0.5;
                }
            }

            // Fetch leave balance
            $leaveBalance = LeaveBalance::first();
            $totalFreeleave = $leaveBalance ? $leaveBalance->casual_leave_balance : 1;

            if ($totalPaidLeaveDays > 0) {
                $totalPaidLeaveDays = $totalPaidLeaveDays - $totalFreeleave;
            } else {
                $totalPaidLeaveDays = 0;
                $totalFreeleave = 0;
            }

            $LeaveTickets = new LeaveTicket;
            $LeaveTickets = LeaveTicket::where('user_id', $user->id)
                ->where('status', 'Approved')
                ->get()
                ->filter(function ($ticket) use ($month, $year) {
                    $dateRange = $ticket->date_range;
                    foreach ($dateRange as $date) {
                        $dateMonth = Carbon::parse($date)->format('m');
                        $dateYear = Carbon::parse($date)->format('Y');
                        if ($dateMonth == $month && $dateYear == $year) {
                            return true;
                        }
                    }
                    return false;
                });

            foreach ($LeaveTickets as $ticket) {
                if ($ticket->leaveType == "Casual Leave") {
                    $totalFreeleave = $ticket->no_of_days;
                } else if ($ticket->leaveType == "Loss Of Pay") {
                    $totalPaidLeaveDays += $ticket->no_of_days;
                }
            }

            $data = [
                'status' => true,
                'message' => Lang::get('messages.200'),
                'user' => $user,
                'salarySlip' => $salarySlip,
                'totalWorkingDays' => $totalWorkingDays,
                'totalFreeLeaveDays' => $totalFreeleave,
                'totalPaidLeaveDays' => $totalPaidLeaveDays,
                'totalAttendedDays' => $totalWorkingDays - $totalPaidLeaveDays - $totalFreeleave,
            ];

            if (isset($salarySlip) && (bool) $salarySlip === true) {
                $this->response = $data;
                return response()->json($this->response);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function getalldatasalary()
    {
        $this->response['status'] = false;
        try {
            $resultData = $this->SalarySlip
                ->join('users', 'users.id', '=', 'salary_slips.user_id')
                ->where('users.user_logged', 1)
                ->select('salary_slips.*', 'users.name', DB::raw("CONCAT(users.firstName, ' ', users.lastName) as Name"))
                ->orderBy('salary_slips.created_at', 'desc')
                ->get();

            if ($resultData->isNotEmpty()) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $resultData;
                return response()->json($this->response);
            }

            $this->response['data'] = [];
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function getSalarySlipsById($month, $year, $userId)
    {
        $this->response['status'] = false;
        try {
            $resultData = $this->SalarySlip->where('user_id', $userId)
                ->where('MonthYear', $month . '-' . $year)
                ->join('users', 'users.id', '=', 'salary_slips.user_id')
                ->select('salary_slips.*', 'users.firstName', 'users.name')
                ->get();

            if (isset($resultData) && !$resultData->isEmpty()) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $resultData;
                return response()->json($this->response);
            }

            $this->response['data'] = [];
            $this->response['message'] = Lang::get('messages.404');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }


    public function generatePdfSalary($userId)
{
    try {
        $salarySlip = DB::table('salary_slips')
            ->where('user_id', $userId)
            ->orderBy('MonthYear', 'desc')
            ->first();

        $user = DB::table('salary_slips')
            ->leftjoin('users', 'users.id', 'user_id')
            ->select('salary_slips.*', 'users.firstName', 'users.lastName', 'users.name', 'users.salary', 'users.email', 'users.personal_email', 'users.designation', 'users.id as user_id', 'users.designation_id')
            ->where('user_id', $userId)
            ->orderBy('MonthYear', 'desc')
            ->first();

        if ($user) {
            $monthYear = explode('-', $user->MonthYear);
            $month = $monthYear[0];
            $year = $monthYear[1];
            $formattedMonthYear = date('F Y', strtotime("$year-$month-01"));

            // Fetch monthly attendance report for this user
            $empInOutController = app(\App\Http\Controllers\EmpInOutContoller::class);
            $monthlyReportResponse = $empInOutController->getUserMonthlyReport($user->user_id, $month, $year);
            $monthlyReportData = $monthlyReportResponse->getData();
            $records = isset($monthlyReportData->data) ? $monthlyReportData->data : [];

            $statusCounts = [
                'Present' => 0,
                'Absent' => 0,
                'Half day' => 0,
                'Left Early' => 0,
                'Comes Late' => 0,
                'Week Off' => 0,
                'Holiday' => 0,
            ];
            $totalPaidLeaveDays = 0;
            $presentDays = 0;
            foreach ($records as $rec) {
                $status = $rec->status;
                if (isset($statusCounts[$status])) {
                    $statusCounts[$status]++;
                }
                $date = isset($rec->date) ? $rec->date : null;
                $dayOfWeek = $date ? Carbon::createFromFormat('d-m-Y', $date)->format('l') : null;
                $isWeekend = ($dayOfWeek === 'Saturday' || $dayOfWeek === 'Sunday');
                $isHoliday = false;
                if ($date) {
                    $holidayDate = Carbon::createFromFormat('d-m-Y', $date)->format('Y-m-d');
                    $isHoliday = \App\Models\HolidayLeaves::where('date', $holidayDate)->exists();
                }
                if (!$isWeekend && !$isHoliday) {
                    if ($status === 'Absent') {
                        if ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') {
                            $totalPaidLeaveDays += 1.5;
                        } else {
                            $totalPaidLeaveDays += 1;
                        }
                    } elseif ($status === 'Half day') {
                        $totalPaidLeaveDays += 0.5;
                    } elseif ($status === 'Left Early') {
                        if ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') {
                            $totalPaidLeaveDays += 1.5;
                        } else {
                            $totalPaidLeaveDays += 1;
                        }
                    }
                }
                if ($status === 'Present') {
                    $presentDays += 1;
                } else if ($status === 'Half day') {
                    $presentDays += 0.5;
                }
            }
            $totalWorkingDays = $statusCounts['Present'] + $statusCounts['Absent'] + $statusCounts['Half day'] + $statusCounts['Left Early'] + $statusCounts['Comes Late'];

            // --- CARRY FORWARD LOGIC WITH EXPIRY STARTS HERE ---
            $workingHoursConfig = \App\Models\WorkingHours::first();
            $expiryMonths = $workingHoursConfig ? $workingHoursConfig->getCarryForwardExpiryMonths() : 3;

            $leaveBalance = \App\Models\LeaveBalance::where('user_id', $user->user_id)
                ->where('month', $month)
                ->where('year', $year)
                ->first();

            $carryForward = 0;
            if ($leaveBalance && $leaveBalance->carry_forward_details) {
                $details = json_decode($leaveBalance->carry_forward_details, true);
                $carryForward = array_sum(array_map(function($item) use ($month, $year, $expiryMonths) {
                    $earned = Carbon::create($item['year'], $item['month'], 1);
                    $current = Carbon::create($year, $month, 1);
                    return ($earned->diffInMonths($current) < $expiryMonths) ? $item['count'] : 0;
                }, $details));
            } elseif ($leaveBalance) {
                $carryForward = $leaveBalance->carry_forward;
            }

            $designation = Designation::find($user->designation_id);
            $paidLeaveAllowed = $designation ? $designation->paid_leave_allowed : 0;
            $availablePaidLeave = $paidLeaveAllowed + $carryForward;
            $finalLeaves = max(0, $totalPaidLeaveDays - $availablePaidLeave);
            $totalAttendedDays = $presentDays;
            
            // Calculate salary components to ensure they don't go below 0
            $salary = $user->salary;
            $totalWorkingDays = $statusCounts['Present'] + $statusCounts['Absent'] + $statusCounts['Half day'] + $statusCounts['Left Early'] + $statusCounts['Comes Late'];
            
            if ($salary != null && $totalWorkingDays > 0) {
                $perDaySalary = $salary / $totalWorkingDays;
                $payableSalary = $salary - ($perDaySalary * $finalLeaves);
                
                // Ensure payable salary doesn't go below 0
                $payableSalary = max(0, $payableSalary);
                
                $basic = $payableSalary * 50 / 100;
                $da = $basic * 30 / 100;
                $hra = ($basic + $da) * 40 / 100;
                $ca = $basic * 18 / 100;
                $tax = ($salary <= 5999) ? 0 : 200;
                $grossSalary = $basic + $da + $hra + $ca;
                $netSalary = $grossSalary - $tax;
                
                // Ensure net salary doesn't go below 0
                $netSalary = max(0, $netSalary);
                
                if ($totalAttendedDays == 0) {
                    $grossSalary = 0;
                    $netSalary = 0;
                }
            } else {
                $basic = 0;
                $da = 0;
                $hra = 0;
                $ca = 0;
                $tax = 0;
                $grossSalary = 0;
                $netSalary = 0;
            }
            // --- CARRY FORWARD LOGIC WITH EXPIRY ENDS HERE ---

            $template = Template::where('status', 1)
                ->where('slug', 'salary-slip')
                ->first();

            $empid = $user->name;
            $usersalary = $user->salary;
            $employeename = $user->firstName . ' ' . $user->lastName;
            $monthyear = $user->MonthYear;
            $dsg = $user->designation;
            $basicsalary = $basic;
            $da = $da;
            $hra = $hra;
            $ca = $ca;
            $gross = $grossSalary;
            $deductions = $tax;
            $tax = $tax;
            $netalary = $netSalary;
            $imagePath = public_path('uploads/company_logo/p-trans (1).png');
            $imageData = file_get_contents($imagePath);
            $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
            $todayDate = date('d-m-Y');

            $var = ['--employee_name--', '--empid--', '--monthyear--', '--workdays--', '--freeleaves--', '--attendeddays--', '--paidleavedays--', '--dsg--', '--basicsalary--', '--da--', '--hra--', '--ca--', '--tax--', '--netsalary--', '--image_path--', '--today_date--', '--usersalary--', '--gross--', '--deduction--'];
            $var1 = [$employeename, $empid, $monthyear, $totalWorkingDays, $paidLeaveAllowed, $totalAttendedDays, $totalPaidLeaveDays, $dsg, $basicsalary, $da, $hra, $ca, $tax, $netalary, '<img src="' . $base64Image . '" style="height: 80px; width: 200px; position: absolute; top: 0; right: 0;">', $todayDate, $usersalary, $gross, $deductions];
            $content1 = $template->letters;

            $content = str_replace($var, $var1, $content1);

            $pdf = PDF::loadHTML($content);

            $path = storage_path('app/public/salary_slips/');
            $fileName = 'Salary_Slip_' . $user->firstName . '_' . Carbon::now()->format('Y_m_d') . '.pdf';

            $pdf->save($path . $fileName);

            if (isset($pdf) && $pdf !== false) { 
                $mailDetail = \App\Models\MailDetail::create([
                    'user_id' => $userId,
                    'email_type' => 'Salary Slip',
                    'email_to' => $user->personal_email,
                    'mail_details' => ($path . $fileName),
                ]);

                try {
                    Mail::to($user->personal_email)->send(new SalarySlipMail($user, $path . $fileName, $formattedMonthYear)); 
                    $mailDetail->update(['is_sent' => 1]);
                } catch (\Exception $e) {
                    $mailDetail->update(['is_sent' => 0]);
                }

                $notificationMessage = "Your salary-slip has been generated for $month-$year.";

                $noti = \App\Models\Notification::insert([
                    'type' => 'Salary-Slip',
                    'notification' => $notificationMessage,
                    'user_id' => $userId,
                    'data_id' => $salarySlip->id,
                ]);
                if (!$noti) {
                    $this->response['message'] = Lang::get('messages.error_saving_notification');
                }
            }
            return $pdf->download('Salary_Slip.pdf');
        } else {
            return response()->json(['message' => 'Failed to generate PDF.'], 500);
        }
    } catch (Exception $e) {
        return response()->json(['message' => 'An error occurred.'], 500);
    }
}


    // public function generatePdfSalary($userId)
    // {

    //     try {
    //         $user = DB::table('salary_slips')
    //             ->leftjoin('users', 'users.id', 'user_id')
    //             ->select('salary_slips.*', 'users.firstName', 'users.lastName', 'users.name', 'users.salary', 'users.email', 'users.designation')
    //             ->where('user_id', $userId)
    //             ->orderBy('MonthYear', 'desc')
    //             ->first();

    //         $salarySlip = DB::table('salary_slips')
    //             ->where('user_id', $userId)
    //             ->orderBy('MonthYear', 'desc')
    //             ->first();

    //         if ($user) {
    //             $monthYear = explode('-', $user->MonthYear);
    //             $month = $monthYear[0];
    //             $year = $monthYear[1];
    //             $formattedMonthYear = date('F Y', strtotime("$year-$month-01")); 

    //             $totalWorkingDays = $this->getWorkingDays($month);
    //             $PaidLeave = new EmployeeLeaves;
    //             $totalPaidLeaveDays = (float) 0;
    //             $PaidLeave = $PaidLeave->where('user_id', $userId)
    //                 ->whereMonth('created_at', '=', $month)
    //                 ->whereYear('created_at', '=', $year)
    //                 ->get();

    //             foreach ($PaidLeave as $values) {
    //                 if ($values->leaveType == "full-leave") {
    //                     $totalPaidLeaveDays = $totalPaidLeaveDays + (float) 1;
    //                 } else if ($values->leaveType == "half-leave") {
    //                     $totalPaidLeaveDays = $totalPaidLeaveDays + (float) 0.5;
    //                 }
    //             }
    //             $leaveBalance = LeaveBalance::first();
    //             $totalFreeleave = $leaveBalance ? $leaveBalance->casual_leave_balance : 1;
    //             if ($totalPaidLeaveDays > 0) {
    //                 $totalPaidLeaveDays = $totalPaidLeaveDays - $totalFreeleave;
    //             } else {
    //                 $totalPaidLeaveDays = 0;
    //                 $totalFreeleave = 0;
    //             }

    //             $LeaveTickets = new LeaveTicket;
    //             $LeaveTickets = LeaveTicket::where('user_id', $user->id)
    //                 ->where('status', 'Approved')
    //                 ->get()
    //                 ->filter(function ($ticket) use ($month, $year) {
    //                     $dateRange = $ticket->date_range;
    //                     foreach ($dateRange as $date) {
    //                         $dateMonth = Carbon::parse($date)->format('m');
    //                         $dateYear = Carbon::parse($date)->format('Y');
    //                         if ($dateMonth == $month && $dateYear == $year) {
    //                             return true;
    //                         }
    //                     }
    //                     return false;
    //                 });

    //             foreach ($LeaveTickets as $ticket) {
    //                 if ($ticket->leaveType == "Casual Leave") {
    //                     $totalFreeleave = $ticket->no_of_days;
    //                 } else if ($ticket->leaveType == "Loss Of Pay") {
    //                     $totalPaidLeaveDays += $ticket->no_of_days;
    //                 }
    //             }

    //             $totalAttendedDays = $totalWorkingDays - $totalPaidLeaveDays - $totalFreeleave;

    //             $template = Template::where('status', 1)
    //                 ->where('slug', 'salary-slip')
    //                 ->first();

    //             $empid = $user->name;
    //             $usersalary = $user->salary;
    //             $employeename = $user->firstName . ' ' . $user->lastName;
    //             $monthyear = $user->MonthYear;
    //             $dsg = $user->designation;
    //             $basicsalary = $user->BasicSalary;
    //             $da = $user->DA;
    //             $hra = $user->HRA;
    //             $ca = $user->CA;
    //             $gross = $basicsalary + $da + $hra + $ca;
    //             $deductions = $user->Tax;
    //             $tax = $user->Tax;
    //             $netalary = $user->netSalary;
    //             $imagePath = public_path('uploads/company_logo/p-trans (1).png');
    //             $imageData = file_get_contents($imagePath);
    //             $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
    //             $todayDate = date('d-m-Y');

    //             $var = ['--employee_name--', '--empid--', '--monthyear--', '--workdays--', '--freeleaves--', '--attendeddays--', '--paidleavedays--', '--dsg--', '--basicsalary--', '--da--', '--hra--', '--ca--', '--tax--', '--netsalary--', '--image_path--', '--today_date--', '--usersalary--', '--gross--', '--deduction--'];
    //             $var1 = [$employeename, $empid, $monthyear, $totalWorkingDays, $totalFreeleave, $totalAttendedDays, $totalPaidLeaveDays, $dsg, $basicsalary, $da, $hra, $ca, $tax, $netalary, '<img src="' . $base64Image . '" style="height: 80px; width: 200px; position: absolute; top: 0; right: 0;">', $todayDate, $usersalary, $gross, $deductions];
    //             $content1 = $template->letters;

    //             $content = str_replace($var, $var1, $content1);

    //             $pdf = PDF::loadHTML($content);

    //             $path = storage_path('app/public/salary_slips/');
    //             $fileName = 'Salary_Slip_' . $user->firstName . '_' . Carbon::now()->format('Y_m_d') . '.pdf';

    //             $pdf->save($path . $fileName);

    //             if (isset($pdf) && $pdf !== false) {
    //                 $mailDetail = \App\Models\MailDetail::create([
    //                     'user_id' => $userId,
    //                     'email_type' => 'Salary Slip',
    //                     'email_to' => $user->email,
    //                     'mail_details' => ($path . $fileName),
    //                 ]);

    //                 try {
    //                     Mail::to($user->email)->send(new SalarySlipMail($user, $path . $fileName, $formattedMonthYear)); 
    //                     $mailDetail->update(['is_sent' => 1]);
    //                 } catch (\Exception $e) {
    //                     $mailDetail->update(['is_sent' => 0]);
    //                 }

    //                 // $dateObj   = DateTime::createFromFormat('!m', $month);
    //                 // $monthName = $dateObj->format('F');
    //                 // dd($monthName);
    //                 $notificationMessage = "Your salary-slip has been generated for $month-$year.";

    //                 $noti = \App\Models\Notification::insert([
    //                     'type' => 'Salary-Slip',
    //                     'notification' => $notificationMessage,
    //                     'user_id' => $userId,
    //                     'data_id' => $salarySlip->id,
    //                 ]);
    //                 if (!$noti) {
    //                     $this->response['message'] = Lang::get('messages.error_saving_notification');
    //                 }
    //             }
    //             return $pdf->download('Salary_Slip.pdf');
    //         } else {
    //             return response()->json(['message' => 'Failed to generate PDF.'], 500);
    //         }
    //     } catch (Exception $e) {
    //         return response()->json(['message' => 'An error occurred.'], 500);
    //     }
    // }

    public function generatePdfSalaryForAllLoggedUsers()
    {
        try {
            $users = DB::table('users')
                ->where('user_logged', 1)
                ->get();

            foreach ($users as $user) {
                $userId = $user->id;
                $userSalarySlip = DB::table('salary_slips')
                    ->where('user_id', $userId)
                    ->orderBy('MonthYear', 'desc')
                    ->first();

                if ($userSalarySlip) {
                    $this->generatePdfSalary($userId);
                }
            }

            return response()->json(['message' => 'Salary slips generated for all logged users.'], 200);
        } catch (Exception $e) {
            return response()->json(['message' => 'An error occurred while generating salary slips.'], 500);
        }
    }

    public function viewPdfSalary($userId)
    {
        try {
            $user = DB::table('salary_slips')
                ->leftjoin('users', 'users.id', 'user_id')
                ->select('salary_slips.*', 'users.firstName', 'users.lastName', 'users.name', 'users.salary', 'users.email', 'users.designation')
                ->where('user_id', $userId)
                ->first();

            $salarySlip = DB::table('salary_slips')->where('user_id', $userId)->get();

            if ($user) {
                $monthYear = explode('-', $user->MonthYear);
                $month = $monthYear[0];
                $year = $monthYear[1];

                $totalWorkingDays = $this->getWorkingDays($month);
                $PaidLeave = new EmployeeLeaves;
                $totalPaidLeaveDays = (float) 0;
                $PaidLeave = $PaidLeave->where('user_id', $userId)
                    ->whereMonth('created_at', '=', $month)
                    ->whereYear('created_at', '=', $year)
                    ->get();

                foreach ($PaidLeave as $values) {
                    if ($values->leaveType == "full-leave") {
                        $totalPaidLeaveDays = $totalPaidLeaveDays + (float) 1;
                    } else if ($values->leaveType == "half-leave") {
                        $totalPaidLeaveDays = $totalPaidLeaveDays + (float) 0.5;
                    }
                }
                $leaveBalance = LeaveBalance::first();
                $totalFreeleave = $leaveBalance ? $leaveBalance->casual_leave_balance : 1;
                if ($totalPaidLeaveDays > 0) {
                    $totalPaidLeaveDays = $totalPaidLeaveDays - $totalFreeleave;
                } else {
                    $totalPaidLeaveDays = 0;
                    $totalFreeleave = 0;
                }

                $LeaveTickets = new LeaveTicket;
                $LeaveTickets = LeaveTicket::where('user_id', $user->id)
                    ->where('status', 'Approved')
                    ->get()
                    ->filter(function ($ticket) use ($month, $year) {
                        $dateRange = $ticket->date_range;
                        foreach ($dateRange as $date) {
                            $dateMonth = Carbon::parse($date)->format('m');
                            $dateYear = Carbon::parse($date)->format('Y');
                            if ($dateMonth == $month && $dateYear == $year) {
                                return true;
                            }
                        }
                        return false;
                    });

                foreach ($LeaveTickets as $ticket) {
                    if ($ticket->leaveType == "Casual Leave") {
                        $totalFreeleave = $ticket->no_of_days;
                    } else if ($ticket->leaveType == "Loss Of Pay") {
                        $totalPaidLeaveDays += $ticket->no_of_days;
                    }
                }

                $totalAttendedDays = $totalWorkingDays - $totalPaidLeaveDays - $totalFreeleave;

                $template = Template::where('status', 1)
                    ->where('slug', 'salary-slip')
                    ->first();

                $empid = $user->name;
                $usersalary = $user->salary;
                $employeename = $user->firstName . ' ' . $user->lastName;
                $monthyear = $month . '-' . $year;
                $dsg = $user->designation;
                $basicsalary = $user->BasicSalary;
                $da = $user->DA;
                $hra = $user->HRA;
                $ca = $user->CA;
                $gross = $basicsalary + $da + $hra + $ca;
                $deductions = $user->Tax;
                $tax = $user->Tax;
                $netalary = $user->netSalary;
                $imagePath = public_path('uploads/company_logo/p-trans (1).png');
                $imageData = file_get_contents($imagePath);
                $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
                $todayDate = date('d-m-Y');

                $var = ['--employee_name--', '--empid--', '--monthyear--', '--workdays--', '--freeleaves--', '--attendeddays--', '--paidleavedays--', '--dsg--', '--basicsalary--', '--da--', '--hra--', '--ca--', '--tax--', '--netsalary--', '--image_path--', '--today_date--', '--usersalary--', '--gross--', '--deduction--'];
                $var1 = [$employeename, $empid, $monthyear, $totalWorkingDays, $totalFreeleave, $totalAttendedDays, $totalPaidLeaveDays, $dsg, $basicsalary, $da, $hra, $ca, $tax, $netalary, '<img src="' . $base64Image . '" style="height: 80px; width: 200px; position: absolute; top: 0; right: 0;">', $todayDate, $usersalary, $gross, $deductions];
                $content1 = $template->letters;
                $content = str_replace($var, $var1, $content1);

                $pdf = PDF::loadHTML($content);

                return $pdf->download('Salary_Slip.pdf');
            } else {

            }
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function downloadSalarySlip($salarySlipId)
    {
        try {
            $salarySlip = SalarySlip::find($salarySlipId);

            if ($salarySlip) {
                $user = User::find($salarySlip->user_id);

                $monthYear = explode('-', $salarySlip->MonthYear);
                $month = $monthYear[0];
                $year = $monthYear[1];

                $totalWorkingDays = $this->getWorkingDays($month);
                $PaidLeave = new EmployeeLeaves;
                $totalPaidLeaveDays = (float) 0;
                $PaidLeave = $PaidLeave->where('user_id', $user->id)
                    ->whereMonth('created_at', '=', $month)
                    ->whereYear('created_at', '=', $year)
                    ->get();

                foreach ($PaidLeave as $values) {
                    if ($values->leaveType == "full-leave") {
                        $totalPaidLeaveDays = $totalPaidLeaveDays + (float) 1;
                    } else if ($values->leaveType == "half-leave") {
                        $totalPaidLeaveDays = $totalPaidLeaveDays + (float) 0.5;
                    }
                }
                $leaveBalance = LeaveBalance::first();
                $totalFreeleave = $leaveBalance ? $leaveBalance->casual_leave_balance : 1;
                if ($totalPaidLeaveDays > 0) {
                    $totalPaidLeaveDays = $totalPaidLeaveDays - $totalFreeleave;
                } else {
                    $totalPaidLeaveDays = 0;
                    $totalFreeleave = 0;
                }

                $LeaveTickets = new LeaveTicket;
                $LeaveTickets = LeaveTicket::where('user_id', $user->id)
                    ->where('status', 'Approved')
                    ->get()
                    ->filter(function ($ticket) use ($month, $year) {
                        $dateRange = $ticket->date_range;
                        foreach ($dateRange as $date) {
                            $dateMonth = Carbon::parse($date)->format('m');
                            $dateYear = Carbon::parse($date)->format('Y');
                            if ($dateMonth == $month && $dateYear == $year) {
                                return true;
                            }
                        }
                        return false;
                    });

                foreach ($LeaveTickets as $ticket) {
                    if ($ticket->leaveType == "Casual Leave") {
                        $totalFreeleave = $ticket->no_of_days;
                    } else if ($ticket->leaveType == "Loss Of Pay") {
                        $totalPaidLeaveDays += $ticket->no_of_days;
                    }
                }

                $totalAttendedDays = $totalWorkingDays - $totalPaidLeaveDays - $totalFreeleave;

                $template = Template::where('status', 1)
                    ->where('slug', 'salary-slip')
                    ->first();
                $imagePath = public_path('uploads/company_logo/p-trans (1).png');
                $imageData = file_get_contents($imagePath);
                $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
                $gross = $salarySlip->BasicSalary + $salarySlip->DA + $salarySlip->HRA + $salarySlip->CA;
                $deductions = $salarySlip->Tax;

                $var = ['--employee_name--', '--empid--', '--monthyear--', '--workdays--', '--freeleaves--', '--attendeddays--', '--paidleavedays--', '--dsg--', '--basicsalary--', '--da--', '--hra--', '--ca--', '--tax--', '--netsalary--', '--image_path--', '--today_date--', '--usersalary--', '--gross--', '--deduction--'];
                $var1 = [$user->firstName . ' ' . $user->lastName, $user->name, $salarySlip->MonthYear, $totalWorkingDays, $totalFreeleave, $totalAttendedDays, $totalPaidLeaveDays, $user->designation, $salarySlip->BasicSalary, $salarySlip->DA, $salarySlip->HRA, $salarySlip->CA, $salarySlip->Tax, $salarySlip->netSalary, '<img src="' . $base64Image . '" style="height: 80px; width: 200px; position: absolute; top: 0; right: 0;">', date('d-m-Y'), $user->salary, $gross, $deductions];
                $content = str_replace($var, $var1, $template->letters);

                $pdf = PDF::loadHTML($content);

                $path = storage_path('app/public/salary_slips/');
                $fileName = 'Salary_Slip_' . $user->firstName . '_' . Carbon::now()->format('Y_m_d') . '.pdf';

                $pdf->save($path . $fileName);

                return $pdf->download('Salary_Slip.pdf');
            } else {
                return response()->json(['message' => 'Failed to generate PDF.'], 500);
            }
        } catch (Exception $e) {
            return response()->json(['message' => 'An error occurred.'], 500);
        }
    }

    public function viewSalarySlip($salarySlipId)
    {
        try {
            $salarySlip = SalarySlip::find($salarySlipId);

            if ($salarySlip) {
                $user = User::find($salarySlip->user_id);

                $monthYear = explode('-', $salarySlip->MonthYear);
                $month = $monthYear[0];
                $year = $monthYear[1];

                $totalWorkingDays = $this->getWorkingDays($month);
                $PaidLeave = new EmployeeLeaves;
                $totalPaidLeaveDays = (float) 0;
                $PaidLeave = $PaidLeave->where('user_id', $user->id)
                    ->whereMonth('created_at', '=', $month)
                    ->whereYear('created_at', '=', $year)
                    ->get();

                foreach ($PaidLeave as $values) {
                    if ($values->leaveType == "full-leave") {
                        $totalPaidLeaveDays = $totalPaidLeaveDays + (float) 1;
                    } else if ($values->leaveType == "half-leave") {
                        $totalPaidLeaveDays = $totalPaidLeaveDays + (float) 0.5;
                    }
                }
                $leaveBalance = LeaveBalance::first();
                $totalFreeleave = $leaveBalance ? $leaveBalance->casual_leave_balance : 1;
                if ($totalPaidLeaveDays > 0) {
                    $totalPaidLeaveDays = $totalPaidLeaveDays - $totalFreeleave;
                } else {
                    $totalPaidLeaveDays = 0;
                    $totalFreeleave = 0;
                }

                $LeaveTickets = new LeaveTicket;
                $LeaveTickets = LeaveTicket::where('user_id', $user->id)
                    ->where('status', 'Approved')
                    ->get()
                    ->filter(function ($ticket) use ($month, $year) {
                        $dateRange = $ticket->date_range;
                        foreach ($dateRange as $date) {
                            $dateMonth = Carbon::parse($date)->format('m');
                            $dateYear = Carbon::parse($date)->format('Y');
                            if ($dateMonth == $month && $dateYear == $year) {
                                return true;
                            }
                        }
                        return false;
                    });

                foreach ($LeaveTickets as $ticket) {
                    if ($ticket->leaveType == "Casual Leave") {
                        $totalFreeleave = $ticket->no_of_days;
                    } else if ($ticket->leaveType == "Loss Of Pay") {
                        $totalPaidLeaveDays += $ticket->no_of_days;
                    }
                }

                $totalAttendedDays = $totalWorkingDays - $totalPaidLeaveDays - $totalFreeleave;

                $template = Template::where('status', 1)->where('slug', 'salary-slip')->first();

                $imagePath = public_path('uploads/company_logo/p-trans (1).png');
                $imageData = file_get_contents($imagePath);
                $base64Image = 'data:image/png;base64,' . base64_encode($imageData);
                $gross = $salarySlip->BasicSalary + $salarySlip->DA + $salarySlip->HRA + $salarySlip->CA;
                $deductions = $salarySlip->Tax;

                $var = ['--employee_name--', '--empid--', '--monthyear--', '--workdays--', '--freeleaves--', '--attendeddays--', '--paidleavedays--', '--dsg--', '--basicsalary--', '--da--', '--hra--', '--ca--', '--tax--', '--netsalary--', '--image_path--', '--today_date--', '--usersalary--', '--gross--', '--deduction--'];
                $var1 = [$user->firstName . ' ' . $user->lastName, $user->name, $salarySlip->MonthYear, $totalWorkingDays, $totalFreeleave, $totalAttendedDays, $totalPaidLeaveDays, $user->designation, $salarySlip->BasicSalary, $salarySlip->DA, $salarySlip->HRA, $salarySlip->CA, $salarySlip->Tax, $salarySlip->netSalary, '<img src="' . $base64Image . '" style="height: 80px; width: 200px; position: absolute; top: 0; right: 0;">', date('d-m-Y'), $user->salary, $gross, $deductions];
                $content = str_replace($var, $var1, $template->letters);

                $pdf = PDF::loadHTML($content);

                return $pdf->download('Salary_Slip.pdf');
            } else {
                return response()->json(['message' => 'Failed to generate PDF.'], 500);
            }
        } catch (Exception $e) {
            return response()->json(['message' => 'An error occurred.'], 500);
        }
    }

    public function UpdateuserStatus()
    {
        $this->response['status'] = false;
        try {
            $user = $this->user->getUser($this->request->input('userid'));
            if (isset($user) && $user !== null) {
                $newStatus = $this->request->input('status');
                $user->user_logged = $newStatus;
    
                if ($newStatus == 0) {
                    $user->deactivated_at = Carbon::now();
                } elseif ($newStatus == 1) {
                    $user->deactivated_at = null;
                }
    
                if ($user->save()) {
                    $this->response['status'] = true;
                    $this->response['message'] = Lang::get('messages.200');
                    return response()->json($this->response, 200);
                }
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function getCronLogs()
    {
        $this->response['status'] = false;
        try {
            $cronLogs = CronLogs::orderBy('created_at', 'desc')->get();
            if ($cronLogs->isNotEmpty()) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $cronLogs;
                return response()->json($this->response);
            }
            $this->response['data'] = [];
            $this->response['message'] = Lang::get('messages.404');
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
        }
        return response()->json($this->response);
    }

    public function deleteCronLog($id)
    {
        $this->response['status'] = false;
        try {
            $cronLog = CronLogs::find($id);
            if ($cronLog) {
                $cronLog->forceDelete();
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                return response()->json($this->response, 200);
            } else {
                $this->response['message'] = Lang::get('messages.404');
                return response()->json($this->response, 404);
            }
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    public function salarycron()
    {
        if (php_sapi_name() == 'cli') {
            $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        }

        try {
            $users = User::where('user_logged', 1)->get();
            $userIds = [];
            $success = 0;
            $failed = 0;

            foreach ($users as $user) {
                $currentDate = Carbon::now();
                $month = $currentDate->format('m');
                $year = $currentDate->format('Y');

                $totalWorkingDays = $this->getWorkingDays($month, $user->id);
                $totalPaidLeaveDays = (float) 0;
                $PaidLeave = EmployeeLeaves::where('user_id', $user->id)
                    ->whereMonth('created_at', '=', $month)
                    ->whereYear('created_at', '=', $year)
                    ->get();

                foreach ($PaidLeave as $values) {
                    if ($values->leaveType == "full-leave") {
                        $totalPaidLeaveDays += 1;
                    } else if ($values->leaveType == "half-leave") {
                        $totalPaidLeaveDays += 0.5;
                    }
                }
                // $leaveBalance = LeaveBalance::first();
                // $totalFreeleave = $leaveBalance ? $leaveBalance->casual_leave_balance : 1;
                // if ($totalPaidLeaveDays > 0) {
                //     $totalPaidLeaveDays -= $totalFreeleave;
                // } else {
                //     $totalPaidLeaveDays = 0;
                //     $totalFreeleave = 0;
                // }

                $LeaveTickets = LeaveTicket::where('user_id', $user->id)
                    ->where('status', 'Approved')
                    ->get()
                    ->filter(function ($ticket) use ($month, $year) {
                        $dateRange = $ticket->date_range;
                        foreach ($dateRange as $date) {
                            $dateMonth = Carbon::parse($date)->format('m');
                            $dateYear = Carbon::parse($date)->format('Y');
                            if ($dateMonth == $month && $dateYear == $year) {
                                return true;
                            }
                        }
                        return false;
                    });

                foreach ($LeaveTickets as $ticket) {
                    if ($ticket->leaveType == "Casual Leave") {
                        $totalFreeleave = $ticket->no_of_days;
                    } else if ($ticket->leaveType == "Loss Of Pay") {
                        $totalPaidLeaveDays += $ticket->no_of_days;
                    }
                }

                $designation = Designation::find($user->designation_id);
                $paidLeaveAllowed = $designation ? $designation->paid_leave_allowed : 0;

                $finalLeaves = max(0, $totalPaidLeaveDays - $paidLeaveAllowed);
                $totalAttendedDays = $totalWorkingDays - $finalLeaves;

                $data = [
                    'totalWorkingDays' => $totalWorkingDays,
                    'totalFreeLeaveDays' => $paidLeaveAllowed,
                    'totalPaidLeaveDays' => $totalPaidLeaveDays,
                    'totalAttendedDays' => $totalAttendedDays,
                ];

                $salary = $user->salary;

                if ($salary != null) {
                    $perDaySalary = $salary / $data['totalWorkingDays'];
                    $payableSalary = $salary - ($perDaySalary * $finalLeaves);
                    $basic = $payableSalary * 50 / 100;
                    $da = $basic * 30 / 100;
                    $hra = ($basic + $da) * 40 / 100;
                    $ca = $basic * 18 / 100;

                    if ($salary <= 5999) {
                        $tax = 0;
                        // } else if ($salary >= 6000 && $salary <= 8999) {
                        //     $tax = 80;
                        // } else if ($salary >= 9000 && $salary <= 11999) {
                        //     $tax = 150;
                    } else {
                        $tax = 200;
                    }
                    $netSalary = ($basic + $da + $hra + $ca) - ($tax);
                    $date = $currentDate->format('m-Y');

                    $slip = SalarySlip::create([
                        'user_id' => $user->id,
                        'BasicSalary' => (int) round($basic, 0),
                        'DA' => (int) round($da, 0),
                        'HRA' => (int) round($hra, 0),
                        'CA' => (int) round($ca, 0),
                        'Tax' => (int) round($tax, 0),
                        'netSalary' => (int) round($netSalary, 0),
                        'MonthYear' => $date,
                    ]);
                    if ($slip) {
                        $success++;
                        $userIds[] = $user->id;
                    } else {
                        $failed++;
                    }
                }
            }

            Cache::put('salary_cron_user_ids', $userIds, 3600);

            CronLogs::createLog(['crone_name' => 'salary:cron', 'crone_status' => 1]);

            return response()->json([
                'status' => true,
                'message' => 'Salary slips generated successfully.',
                'success_count' => $success,
                'failed_count' => $failed,
            ]);
        } catch (\Exception $e) {
            \Log::error($e->getMessage());
            CronLogs::createLog(['crone_name' => 'salary:cron', 'crone_status' => 0]);

            return response()->json([
                'status' => false,
                'message' => 'An error occurred while generating salary slips.',
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function saveSectionsOrder(Request $request)
    {
        $userId = Auth::id();
        $sections = $request->input('sections');

        $section = Section::updateOrCreate(
            ['user_id' => $userId],
            ['sections' => json_encode($sections)]
        );

        return response()->json(['status' => true, 'data' => $section]);
    }

    public function getSectionsOrder(Request $request)
    {
        $userId = $request->query('user_id');
        $section = Section::where('user_id', $userId)->first();

        if ($section) {
            return response()->json([
                'status' => true,
                'sections' => json_decode($section->sections),
            ]);
        } else {
            return response()->json([
                'status' => false,
                'message' => 'Sections not found',
            ]);
        }
    }

    public function calculateAndDownloadSalaryDetails($month, $year)
    {
        $currentDate = Carbon::now();
        $lastDayOfMonth = Carbon::createFromDate($year, $month)->endOfMonth();
    
        if ($currentDate->lessThanOrEqualTo($lastDayOfMonth)) {
            return response()->json(['message' => 'The month is not complete. Please try again after the month ends.'], 400);
        }

        $workingHoursConfig = \App\Models\WorkingHours::first();
        $expiryMonths = $workingHoursConfig ? $workingHoursConfig->getCarryForwardExpiryMonths() : 3;

        $empInOutController = app(\App\Http\Controllers\EmpInOutContoller::class);
        $monthlyReportResponse = $empInOutController->getAllUserMonthlyReport($month, $year);
        $monthlyReportData = $monthlyReportResponse->getData();
        $records = isset($monthlyReportData->data) ? $monthlyReportData->data : [];

        $userRecords = [];
        foreach ($records as $record) {
            $userRecords[$record->user_id][] = $record;
        }

        $salaryData = [];
        $users = User::where(function ($query) use ($month, $year) {
            $query->where('user_logged', 1)
                  ->orWhere(function ($subQuery) use ($month, $year) {
                      $subQuery->whereMonth('deactivated_at', $month)
                               ->whereYear('deactivated_at', $year);
                  });
        })->get();

        foreach ($users as $user) {
            $records = isset($userRecords[$user->id]) ? $userRecords[$user->id] : [];
            $statusCounts = [
                'Present' => 0,
                'Absent' => 0,
                'Half day' => 0,
                'Left Early' => 0,
                'Comes Late' => 0,
                'Week Off' => 0,
                'Holiday' => 0,
            ];
            $totalPaidLeaveDays = 0;
            $presentDays = 0;
            foreach ($records as $rec) {
                $status = $rec->status;
                if (isset($statusCounts[$status])) {
                    $statusCounts[$status]++;
                }
                $date = isset($rec->date) ? $rec->date : null;
                $dayOfWeek = $date ? Carbon::createFromFormat('d-m-Y', $date)->format('l') : null;
                $isWeekend = ($dayOfWeek === 'Saturday' || $dayOfWeek === 'Sunday');
                $isHoliday = false;
                if ($date) {
                    $holidayDate = Carbon::createFromFormat('d-m-Y', $date)->format('Y-m-d');
                    $isHoliday = \App\Models\HolidayLeaves::where('date', $holidayDate)->exists();
                }
                if (!$isWeekend && !$isHoliday) {
                    if ($status === 'Absent') {
                        if ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') {
                            $totalPaidLeaveDays += 1.5;
                        } else {
                            $totalPaidLeaveDays += 1;
                        }
                    } elseif ($status === 'Half day') {
                        $totalPaidLeaveDays += 0.5;
                    } elseif ($status === 'Left Early') {
                        if ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') {
                            $totalPaidLeaveDays += 1.5;
                        } else {
                            $totalPaidLeaveDays += 1;
                        }
                    }
                }
                if ($status === 'Present') {
                    $presentDays += 1;
                } else if ($status === 'Half day') {
                    $presentDays += 0.5;
                }
            }
            $totalWorkingDays = $statusCounts['Present'] + $statusCounts['Absent'] + $statusCounts['Half day'] + $statusCounts['Left Early'] + $statusCounts['Comes Late'];

            // --- CARRY FORWARD LOGIC WITH EXPIRY STARTS HERE ---
            $leaveBalance = LeaveBalance::where('user_id', $user->id)
                ->where('month', $month)
                ->where('year', $year)
                ->first();

            if (!$leaveBalance) {
                $prev = Carbon::create($year, $month, 1)->subMonth();
                $prevBalance = LeaveBalance::where('user_id', $user->id)
                    ->where('month', $prev->month)
                    ->where('year', $prev->year)
                    ->first();


                $carryForwardDetails = [];
                if ($prevBalance && $prevBalance->carry_forward_details) {
                    $details = json_decode($prevBalance->carry_forward_details, true);
                    $carryForwardDetails = array_filter($details, function($item) use ($month, $year, $expiryMonths) {
                        $earned = Carbon::create($item['year'], $item['month'], 1);
                        $current = Carbon::create($year, $month, 1);
                        return $earned->diffInMonths($current) < $expiryMonths;
                    });
                }

                if ($prevBalance) {
                    $unused = $prevBalance->paid_leave_allowed - $prevBalance->paid_leave_used;
                    if ($unused > 0) {
                        $carryForwardDetails[] = [
                            'month' => $prev->month,
                            'year' => $prev->year,
                            'count' => $unused
                        ];
                    }
                }

                $carryForward = array_sum(array_column($carryForwardDetails, 'count'));

                $designation = Designation::find($user->designation_id);
                $paidLeaveAllowed = $designation ? $designation->paid_leave_allowed : 0;

                $leaveBalance = LeaveBalance::create([
                    'user_id' => $user->id,
                    'month' => $month,
                    'year' => $year,
                    'paid_leave_allowed' => $paidLeaveAllowed,
                    'paid_leave_used' => 0,
                    'carry_forward' => $carryForward,
                    'carry_forward_details' => json_encode(array_values($carryForwardDetails)),
                ]);
            } else {
                $paidLeaveAllowed = $leaveBalance->paid_leave_allowed;
                $carryForward = $leaveBalance->carry_forward;
            }

            $availablePaidLeave = $paidLeaveAllowed + $carryForward;
            $finalLeaves = max(0, $totalPaidLeaveDays - $availablePaidLeave);

            $leaveBalance->paid_leave_used = $totalPaidLeaveDays;
            $leaveBalance->save();
            // --- CARRY FORWARD LOGIC WITH EXPIRY ENDS HERE ---

            $totalAttendedDays = $presentDays;
            $salary = $user->salary;
            if ($salary != null && $totalWorkingDays > 0) {
                $perDaySalary = $salary / $totalWorkingDays;
                $payableSalary = $salary - ($perDaySalary * $finalLeaves);
                $basic = $payableSalary * 50 / 100;
                $da = $basic * 30 / 100;
                $hra = ($basic + $da) * 40 / 100;
                $ca = $basic * 18 / 100;
                $tax = ($salary <= 5999) ? 0 : 200;
                $netSalary = ($basic + $da + $hra + $ca) - ($tax);

                $grossSalary = $basic + $da + $hra + $ca;
                $netSalary = $grossSalary - $tax;

                if ($totalAttendedDays == 0) {
                    $grossSalary = 0;
                    $netSalary = 0;
                    $finalSalary = 0;
                    $finalSalaryAfterTax = 0;
                } else {
                    $finalSalary = round($grossSalary, 2);           
                    $finalSalaryAfterTax = round($netSalary, 2);     
                }
                
                $salaryData[] = [
                    'name' => $user->firstName . ' ' . $user->lastName,
                    'contact' => $user->mobileNo,
                    'actualSalary' => $salary,
                    'presentDays' => $totalAttendedDays,
                    'finalSalary' => $finalSalary, 
                    'totalLeavesTaken' => $totalPaidLeaveDays,
                    'paidLeaveAllowed' => $paidLeaveAllowed,
                    'carryForward' => $carryForward,
                    'finalLeaves' => $finalLeaves,
                    'totalSalary' => $salary,
                    'advanceSalaryPaid' => $user->advance_salary,
                    'finalSalaryAfterTax' => $finalSalaryAfterTax, 
                    'bankName' => $user->bankName,
                    'accountNumber' => $user->bankAccNo,
                    'employeeId' => $user->name,
                    'userid' => $user->id,
                    'totalWorkingDays' => $totalWorkingDays,
                ];
            }
        }
        return $this->generateAndDownloadSpreadsheet($salaryData, $month, $year);
    }

    private function generateAndDownloadSpreadsheet($salaryData, $month, $year)
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $daysInMonth = Carbon::createFromDate($year, $month)->daysInMonth;

        $sheet->setCellValue('A1', Carbon::createFromDate($year, $month)->format('F Y'));
        $sheet->mergeCells('A1:E1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => '1F4E78']],
        ]);

        $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->setCellValue('B2', 'Total Payment this month:');
        $sheet->setCellValue('D2', array_sum(array_column($salaryData, 'finalSalary')));
        $sheet->setCellValue('B3', 'Total working days of month:');

        if (!empty($salaryData)) {
            $totalWorkingDays = $salaryData[0]['totalWorkingDays'];
            $sheet->setCellValue('D3', $totalWorkingDays);
        } else {
            $sheet->setCellValue('D3', 0); 
        }

        $headerStyle2 = [
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => '1F4E78']],
        ];

        $headerStyle = [
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => '4CAF50']],
        ];

        $sheet->getStyle('A2:N2')->applyFromArray($headerStyle);
        $sheet->getStyle('A3:N3')->applyFromArray($headerStyle);
        $sheet->getStyle('F1:N1')->applyFromArray($headerStyle2);
        $sheet->getStyle('A2:E2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A3:E3')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        $sheet->setCellValue('A4', 'Names');
        $sheet->setCellValue('B4', 'Contact');
        $sheet->setCellValue('C4', 'Actual Salary');
        $sheet->setCellValue('D4', 'Present Days');
        $sheet->setCellValue('E4', 'Final Salary');
        $sheet->setCellValue('F4', 'Total Leaves Taken');
        $sheet->setCellValue('G4', 'Paid Leave Allowed');
        $sheet->setCellValue('H4', 'Final Leaves');
        $sheet->setCellValue('I4', 'Total Salary');
        $sheet->setCellValue('J4', 'Advance Salary Paid');
        $sheet->setCellValue('K4', 'Final Salary After Tax');
        $sheet->setCellValue('L4', 'Bank Name');
        $sheet->setCellValue('M4', 'Account Number');
        $sheet->setCellValue('N4', 'Employee ID');

        $dataHeaderStyle = [
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => '2196F3']],
        ];
        $sheet->getStyle('A4:N4')->applyFromArray($dataHeaderStyle);
        $sheet->getStyle('A4:N4')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A4:N4')->getAlignment()->setWrapText(true);
        $sheet->freezePane('F5');

        $row = 5;
        foreach ($salaryData as $data) {
            $sheet->setCellValue('A' . $row, $data['name']);
            $sheet->setCellValue('B' . $row, $data['contact']);
            $sheet->setCellValue('C' . $row, $data['actualSalary']);
            $sheet->setCellValue('D' . $row, $data['presentDays']);
            $sheet->setCellValue('E' . $row, $data['finalSalary']);
            $sheet->setCellValue('F' . $row, $data['totalLeavesTaken']);
            $sheet->setCellValue('G' . $row, $data['paidLeaveAllowed']);
            $sheet->setCellValue('H' . $row, $data['finalLeaves']);
            $sheet->setCellValue('I' . $row, $data['totalSalary']);
            $sheet->setCellValue('J' . $row, $data['advanceSalaryPaid']);
            $sheet->setCellValue('K' . $row, $data['finalSalaryAfterTax']);
            $sheet->setCellValue('L' . $row, $data['bankName']);
            $sheet->setCellValue('M' . $row, $data['accountNumber']);
            $sheet->setCellValue('N' . $row, $data['employeeId']);

            $leaveDays = $this->getUserLeaveDays($data['userid'], $month, $year);

            for ($day = 1; $day <= $daysInMonth; $day++) {
                $date = Carbon::createFromDate($year, $month, $day);
                $dayOfWeek = $date->format('l');
                $columnIndex = 16 + $day - 1;

                if ($dayOfWeek === 'Saturday' || $dayOfWeek === 'Sunday') {
                    $sheet->setCellValueByColumnAndRow($columnIndex, $row, 0);
                    $sheet->getStyleByColumnAndRow($columnIndex, $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                } else {
                    $formattedDate = $date->format('d-m-Y');
                    $leaveCount = $leaveDays[$formattedDate] ?? null;
                    if ($leaveCount !== null) {
                        $sheet->setCellValueByColumnAndRow($columnIndex, $row, $leaveCount);
                        $sheet->getStyleByColumnAndRow($columnIndex, $row)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                    }
                }
            }

            $row++;
        }

        $endColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(16 + $daysInMonth - 1);
        for ($col = 16; $col <= 16 + $daysInMonth - 1; $col++) {
            $sheet->getStyleByColumnAndRow($col, 1)->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF9800']],
            ]);
            $sheet->getStyleByColumnAndRow($col, 1)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        }

        $sheet->setCellValue('P2', 'Date By Number Of Leaves');
        $sheet->mergeCells("P2:{$endColumn}2");
        $sheet->getStyle("P2:{$endColumn}2")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF9800']],
        ]);
        $sheet->getStyle("P2:{$endColumn}2")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

        $dateRow = 3;
        for ($day = 1; $day <= $daysInMonth; $day++) {
            $date = Carbon::createFromDate($year, $month, $day);
            $dayOfWeek = $date->format('l');
            $formattedDate = $date->format('d/m/Y');
            $columnIndex = 16 + $day - 1;

            $sheet->setCellValueByColumnAndRow($columnIndex, $dateRow, $formattedDate);
            $sheet->setCellValueByColumnAndRow($columnIndex, $dateRow + 1, $dayOfWeek);
            $sheet->getStyleByColumnAndRow($columnIndex, $dateRow)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyleByColumnAndRow($columnIndex, $dateRow + 1)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            if ($dayOfWeek === 'Saturday' || $dayOfWeek === 'Sunday') {
                $sheet->getStyleByColumnAndRow($columnIndex, $dateRow)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('A4C2F4');
                $sheet->getStyleByColumnAndRow($columnIndex, $dateRow + 1)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FF6666');
            } elseif ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') {
                $sheet->getStyleByColumnAndRow($columnIndex, $dateRow)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('A4C2F4');
                $sheet->getStyleByColumnAndRow($columnIndex, $dateRow + 1)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FFD700');
            } else {
                $sheet->getStyleByColumnAndRow($columnIndex, $dateRow)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('A4C2F4');
                $sheet->getStyleByColumnAndRow($columnIndex, $dateRow + 1)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('66FF66');
            }

            $sheet->getStyleByColumnAndRow($columnIndex, $dateRow)->getFont()->setBold(true);
            $sheet->getStyleByColumnAndRow($columnIndex, $dateRow + 1)->getFont()->setBold(true);
        }

        $highestColumnIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestColumn());
        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $sheet->getColumnDimensionByColumn($col)->setWidth(15);
        }

        $legendStartRow = $row + 2;

        $sheet->setCellValue('Q' . ($legendStartRow + 1), 'This color represents, week off dates');
        $sheet->setCellValue('Q' . ($legendStartRow + 2), 'This color represents, monday and friday dates');
        $sheet->setCellValue('Q' . ($legendStartRow + 3), 'This color represents tuesday, wednesday, and thursday dates');

        $sheet->getStyle('Q' . ($legendStartRow + 1) . ':Q' . ($legendStartRow + 3))->applyFromArray([
            'font' => ['bold' => true],
        ]);

        $sheet->getStyle('P' . ($legendStartRow + 1))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FF6666');
        $sheet->getStyle('P' . ($legendStartRow + 2))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFD700');
        $sheet->getStyle('P' . ($legendStartRow + 3))->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('66FF66');

        $writer = new Xlsx($spreadsheet);
        $filePath = 'Salary_Details.xlsx';
        $writer->save($filePath);

        return response()->download($filePath)->deleteFileAfterSend(true);
    }

    public function getUserLeaveDays($userId, $month, $year)
    {
        $empInOutController = app(\App\Http\Controllers\EmpInOutContoller::class);
        $monthlyReportResponse = $empInOutController->getUserMonthlyReport($userId, $month, $year);
        $monthlyReportData = $monthlyReportResponse->getData();
        $records = isset($monthlyReportData->data) ? $monthlyReportData->data : [];
    
        $leaveDays = [];
        foreach ($records as $rec) {
            $uid = is_array($rec) ? $rec['user_id'] : $rec->user_id;
            $date = is_array($rec) ? $rec['date'] : $rec->date;
            $status = is_array($rec) ? $rec['status'] : $rec->status;
    
            if ($uid == $userId && !empty($date)) {
                try {
                    $dayOfWeek = \Carbon\Carbon::createFromFormat('d-m-Y', $date)->format('l');
                } catch (\Exception $e) {
                    continue; 
                }
                $value = 0;
                if ($status === 'Absent') {
                    $value = ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') ? 1.5 : 1;
                } elseif ($status === 'Half day') {
                    $value = 0.5;
                } elseif ($status === 'Left Early') {
                    $value = ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') ? 1.5 : 1;
                }
                $leaveDays[$date] = $value;
            }
        }
        return $leaveDays;
    }

    public function getLeaveAndAbsentStatus()
    {
        $this->response['status'] = false;
        try {
            $currentDateTime = new DateTime();
            $currentDate = $currentDateTime->format('Y-m-d');
            $tenAM = $currentDateTime->setTime(10, 0, 0)->format('H:i:s');

            $usersOnLeave = LeaveTicket::where('status', 'Approved')
                ->where(function ($query) use ($currentDate) {
                    $query->whereJsonContains('date_range', $currentDate)
                        ->orWhereRaw('? BETWEEN JSON_UNQUOTE(JSON_EXTRACT(date_range, "$[0]")) AND JSON_UNQUOTE(JSON_EXTRACT(date_range, "$[1]"))', [$currentDate]);
                })
                ->pluck('user_id')
                ->toArray();

            $usersClockedInToday = EmpInOut::where('date', $currentDate)
                ->pluck('user_id')
                ->toArray();

            $usersNotInBefore10AM = EmpInOut::where('date', $currentDate)
                ->where('in_time', '>', $tenAM)
                ->pluck('user_id')
                ->toArray();

            $result = [];
            $allUsers = User::where('user_logged', 1)->get();
            foreach ($allUsers as $user) {
                if (in_array($user->id, $usersOnLeave)) {
                    $result[] = [
                        'user_id' => $user->id,
                        'empid' => $user->name,
                        'name' => $user->firstName . ' ' . $user->lastName,
                        'status' => 'On Leave',
                    ];
                } elseif (!in_array($user->id, $usersClockedInToday) && !in_array($user->id, $usersOnLeave)) {
                    $result[] = [
                        'user_id' => $user->id,
                        'empid' => $user->name,
                        'name' => $user->firstName . ' ' . $user->lastName,
                        'status' => 'Absent',
                    ];
                }
            }

            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $result;
            return response()->json($this->response);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            $this->response['data'] = [];
            return response()->json($this->response, 500);
        }
    }

    public function NotificationStatus()
    {
        $this->response['status'] = false;
        try {
            $userId = $this->request->input('userid');
            $user = $this->user->getUser($userId);

            if (isset($user) && $user !== null) {
                $user->Notification_Status = $user->Notification_Status == 1 ? 0 : 1;
                if ($user->save()) {
                    $this->response['status'] = true;
                    $this->response['message'] = Lang::get('messages.200');
                    return response()->json($this->response, 200);
                }
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
        }
        return response()->json($this->response);
    }

    public function BreakNotificationStatus()
    {
        $this->response['status'] = false;
        try {
            $userId = $this->request->input('userid');
            $user = $this->user->getUser($userId);

            if (isset($user) && $user !== null) {
                $user->Break_notification_status = $user->Break_notification_status == 1 ? 0 : 1;
                if ($user->save()) {
                    $this->response['status'] = true;
                    $this->response['message'] = Lang::get('messages.200');
                    return response()->json($this->response, 200);
                }
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
        }
        return response()->json($this->response);
    }


    public function Reviewformupdate()
    {
        $this->response['status'] = false;
        try {
            $userId = $this->request->input('userid');
            $user = $this->user->getUser($userId);

            if (isset($user) && $user !== null) {
                $user->Review_form_status = $user->Review_form_status == 1 ? 0 : 1;
                if ($user->save()) {
                    $this->response['status'] = true;
                    $this->response['message'] = Lang::get('messages.200');
                    return response()->json($this->response, 200);
                }
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
        }
        return response()->json($this->response);
    }

    /**
     * Save the carry forward expiry period (in months) via API.
     * Stores the value in the WorkingHours table.
     */
    public function saveCarryForwardExpiry(Request $request)
    {
        $this->response['status'] = false;
        try {
            $expiryMonths = $request->input('carry_forward_expiry');
            if (!is_numeric($expiryMonths) || $expiryMonths < 1) {
                $this->response['message'] = 'Invalid expiry period.';
                return response()->json($this->response, 400);
            }

            // Update the WorkingHours table (assume only one row)
            $workingHours = \App\Models\WorkingHours::first();
            if ($workingHours) {
                $workingHours->carry_forward_expiry_months = (int)$expiryMonths;
                $workingHours->save();
            } else {
                // If no record exists, create one
                \App\Models\WorkingHours::create([
                    'carry_forward_expiry_months' => (int)$expiryMonths
                ]);
            }

            $this->response['status'] = true;
            $this->response['message'] = 'Carry forward expiry period saved successfully.';
            $this->response['carry_forward_expiry_months'] = (int)$expiryMonths;
            return response()->json($this->response, 200);
        } catch (\Exception $e) {
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    /**
     * Get all leave balance records
     */
    public function getAllLeaveBalances()
    {
        $this->response['status'] = false;
        try {
            $leaveBalances = \App\Models\LeaveBalance::with('user')->orderBy('created_at', 'desc')->get();
            $this->response['status'] = true;
            $this->response['message'] = 'Leave balances fetched successfully.';
            $this->response['data'] = $leaveBalances;
            return response()->json($this->response, 200);
        } catch (\Exception $e) {
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    /**
     * Get leave balance records for a specific user ID
     */
    public function getLeaveBalanceByUserId($userId)
    {
        $this->response['status'] = false;
        try {
            $leaveBalances = \App\Models\LeaveBalance::with('user')->where('user_id', $userId)->orderBy('created_at', 'desc')->get();
            $this->response['status'] = true;
            $this->response['message'] = 'Leave balance fetched successfully.';
            $this->response['data'] = $leaveBalances;
            return response()->json($this->response, 200);
        } catch (\Exception $e) {
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    /**
     * Generate salary slips for a given month and year (API version of SalaryCron)
     * @param int|string $month
     * @param int|string $year
     * @return \Illuminate\Http\JsonResponse
     */
    public function salaryCronForMonthYear($month, $year)
    {
        if (php_sapi_name() == 'cli') {
            $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        }

        try {
            $currentDate = Carbon::createFromDate($year, $month, 1);
            $lastDayOfMonth = Carbon::createFromDate($year, $month)->endOfMonth();

            if (Carbon::now()->lessThanOrEqualTo($lastDayOfMonth)) {
                return response()->json([
                    'status' => false,
                    'message' => 'The month is not complete. Please try again after the month ends.'
                ]);
            }

            $empInOutController = app(\App\Http\Controllers\EmpInOutContoller::class);
            $monthlyReportResponse = $empInOutController->getAllUserMonthlyReport($month, $year);
            $monthlyReportData = $monthlyReportResponse->getData();
            $records = isset($monthlyReportData->data) ? $monthlyReportData->data : [];

            $userRecords = [];
            foreach ($records as $record) {
                $userRecords[$record->user_id][] = $record;
            }

            $users = User::where(function ($query) use ($month, $year) {
                $query->where('user_logged', 1)
                      ->orWhere(function ($subQuery) use ($month, $year) {
                          $subQuery->whereMonth('deactivated_at', $month)
                                   ->whereYear('deactivated_at', $year);
                      });
            })->get();

            $userIds = [];
            $workingHoursConfig = \App\Models\WorkingHours::first();
            $expiryMonths = $workingHoursConfig ? $workingHoursConfig->getCarryForwardExpiryMonths() : 3;
            foreach ($users as $user) {
                $records = isset($userRecords[$user->id]) ? $userRecords[$user->id] : [];
                $statusCounts = [
                    'Present' => 0,
                    'Absent' => 0,
                    'Half day' => 0,
                    'Left Early' => 0,
                    'Comes Late' => 0,
                    'Week Off' => 0,
                    'Holiday' => 0,
                ];
                $totalPaidLeaveDays = 0;
                $presentDays = 0;
                foreach ($records as $rec) {
                    $status = $rec->status;
                    if (isset($statusCounts[$status])) {
                        $statusCounts[$status]++;
                    }
                    $date = isset($rec->date) ? $rec->date : null;
                    $dayOfWeek = $date ? Carbon::createFromFormat('d-m-Y', $date)->format('l') : null;
                    $isWeekend = ($dayOfWeek === 'Saturday' || $dayOfWeek === 'Sunday');
                    $isHoliday = false;
                    if ($date) {
                        $holidayDate = Carbon::createFromFormat('d-m-Y', $date)->format('Y-m-d');
                        $isHoliday = \App\Models\HolidayLeaves::where('date', $holidayDate)->exists();
                    }
                    if (!$isWeekend && !$isHoliday) {
                        if ($status === 'Absent') {
                            if ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') {
                                $totalPaidLeaveDays += 1.5;
                            } else {
                                $totalPaidLeaveDays += 1;
                            }
                        } elseif ($status === 'Half day') {
                            $totalPaidLeaveDays += 0.5;
                        } elseif ($status === 'Left Early') {
                            if ($dayOfWeek === 'Monday' || $dayOfWeek === 'Friday') {
                                $totalPaidLeaveDays += 1.5;
                            } else {
                                $totalPaidLeaveDays += 1;
                            }
                        }
                    }
                    if ($status === 'Present') {
                        $presentDays += 1;
                    } else if ($status === 'Half day') {
                        $presentDays += 0.5;
                    }
                }
                $totalWorkingDays = $statusCounts['Present'] + $statusCounts['Absent'] + $statusCounts['Half day'] + $statusCounts['Left Early'] + $statusCounts['Comes Late'];

                // --- CARRY FORWARD LOGIC WITH EXPIRY STARTS HERE ---
                $leaveBalance = LeaveBalance::where('user_id', $user->id)
                    ->where('month', $month)
                    ->where('year', $year)
                    ->first();

                if (!$leaveBalance) {
                    $prev = Carbon::create($year, $month, 1)->subMonth();
                    $prevBalance = LeaveBalance::where('user_id', $user->id)
                        ->where('month', $prev->month)
                        ->where('year', $prev->year)
                        ->first();

                    $carryForwardDetails = [];
                    if ($prevBalance && $prevBalance->carry_forward_details) {
                        $details = json_decode($prevBalance->carry_forward_details, true);
                        $carryForwardDetails = array_filter($details, function($item) use ($month, $year, $expiryMonths) {
                            $earned = Carbon::create($item['year'], $item['month'], 1);
                            $current = Carbon::create($year, $month, 1);
                            return $earned->diffInMonths($current) < $expiryMonths;
                        });
                    }

                    if ($prevBalance) {
                        $unused = $prevBalance->paid_leave_allowed - $prevBalance->paid_leave_used;
                        if ($unused > 0) {
                            $carryForwardDetails[] = [
                                'month' => $prev->month,
                                'year' => $prev->year,
                                'count' => $unused
                            ];
                        }
                    }

                    $carryForward = array_sum(array_column($carryForwardDetails, 'count'));

                    $designation = Designation::find($user->designation_id);
                    $paidLeaveAllowed = $designation ? $designation->paid_leave_allowed : 0;

                    $leaveBalance = LeaveBalance::create([
                        'user_id' => $user->id,
                        'month' => $month,
                        'year' => $year,
                        'paid_leave_allowed' => $paidLeaveAllowed,
                        'paid_leave_used' => 0,
                        'carry_forward' => $carryForward,
                        'carry_forward_details' => json_encode(array_values($carryForwardDetails)),
                    ]);
                } else {
                    $paidLeaveAllowed = $leaveBalance->paid_leave_allowed;
                    $carryForward = $leaveBalance->carry_forward;
                }

                $leaveBalance->paid_leave_used = $totalPaidLeaveDays;
                $leaveBalance->save();
                // --- CARRY FORWARD LOGIC WITH EXPIRY ENDS HERE ---

                $finalLeaves = max(0, $totalPaidLeaveDays - ($paidLeaveAllowed + $carryForward));
                $totalAttendedDays = $presentDays;
                $salary = $user->salary;
                if ($salary != null && $totalWorkingDays > 0) {
                    $perDaySalary = $salary / $totalWorkingDays;
                    $payableSalary = $salary - ($perDaySalary * $finalLeaves);
                    $basic = $payableSalary * 50 / 100;
                    $da = $basic * 30 / 100;
                    $hra = ($basic + $da) * 40 / 100;
                    $ca = $basic * 18 / 100;
                    $tax = ($salary <= 5999) ? 0 : 200;
                    $grossSalary = $basic + $da + $hra + $ca;
                    $netSalary = $grossSalary - $tax;

                    // Ensure no negative values
                    $basic = max(0, $basic);
                    $da = max(0, $da);
                    $hra = max(0, $hra);
                    $ca = max(0, $ca);
                    $grossSalary = max(0, $grossSalary);
                    $netSalary = max(0, $netSalary);

                    if ($totalAttendedDays == 0) {
                        $grossSalary = 0;
                        $netSalary = 0;
                    }

                    $date = Carbon::createFromDate($year, $month, 1)->format('m-Y');

                    $slip = SalarySlip::create([
                        'user_id' => $user->id,
                        'BasicSalary' => (int) round($basic, 0),
                        'DA' => (int) round($da, 0),
                        'HRA' => (int) round($hra, 0),
                        'CA' => (int) round($ca, 0),
                        'Tax' => (int) round($tax, 0),
                        'netSalary' => (int) round($netSalary, 0),
                        'MonthYear' => $date,
                    ]);
                    if ($slip) {
                        $userIds[] = $user->id;
                    }
                }
            }

            Cache::put('salary_cron_user_ids', $userIds, 3600);
            CronLogs::createLog(['crone_name' => 'salary:cron', 'crone_status' => 1]);

            // Optionally, generate PDFs for each user (uncomment if needed)
            $userController = App::make(UserController::class);
            foreach ($userIds as $userId) {
                $userController->generatePdfSalary($userId);
            }

            return response()->json([
                'status' => true,
                'user_ids' => $userIds,
                'message' => 'Salary slips generated for the given month and year.'
            ]);
        } catch (\Exception $e) {
            \Log::error($e);
            CronLogs::createLog(['crone_name' => 'salary:cron', 'crone_status' => 0]);
            return response()->json([
                'status' => false,
                'message' => 'An error occurred while generating salary slips.',
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Run salary cron job via API endpoint
     * This function allows running the salary:cron command through Postman
     * 
     * @return \Illuminate\Http\JsonResponse
     */
    public function runSalaryCron()
    {
        $this->response['status'] = false;
        try {
            // Check if user is authenticated and has proper permissions
            // if (Auth::user() === null) {
            //     $this->response['message'] = Lang::get('messages.401');
            //     return response()->json($this->response, 401);
            // }

            // Optional: Add role-based access control
            // if (!Auth::user()->hasRole('Super Admin') && !Auth::user()->hasRole('HR')) {
            //     $this->response['message'] = 'Unauthorized access. Only Super Admin or HR can run salary cron.';
            //     return response()->json($this->response, 403);
            // }

            $this->response['message'] = 'Starting salary cron job...';
            
            // Call the artisan command
            $exitCode = Artisan::call('salary:cron');
            
            // Get the output from the command
            $output = Artisan::output();
            
            if ($exitCode === 0) {
                $this->response['status'] = true;
                $this->response['message'] = 'Salary cron job completed successfully!';
                $this->response['output'] = $output;
                $this->response['exit_code'] = $exitCode;
                
                // Get the user IDs that were processed (from cache)
                $userIds = Cache::get('salary_cron_user_ids', []);
                $this->response['processed_users'] = $userIds;
                $this->response['total_processed'] = count($userIds);
                
                return response()->json($this->response, 200);
            } else {
                $this->response['message'] = 'Salary cron job failed!';
                $this->response['output'] = $output;
                $this->response['exit_code'] = $exitCode;
                return response()->json($this->response, 500);
            }
            
        } catch (\Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = 'Error running salary cron job: ' . $e->getMessage();
            $this->response['error'] = $e->getMessage();
            \Log::error("Salary Cron API Error: " . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json($this->response, 500);
        }
    }


     public function saveThemePreference(Request $request)
    {
        try {
            $validator = Validator::make($request->all(), [
                'theme' => 'required|in:light,dark'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => false,
                    'message' => 'Validation error',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = Auth::user();
            
            if (!$user) {
                return response()->json([
                    'status' => false,
                    'message' => 'User not authenticated'
                ], 401);
            }

            $user->theme = $request->theme;
            $user->save();

            return response()->json([
                'status' => true,
                'message' => 'Theme preference saved successfully',
                'data' => [
                    'theme' => $user->theme
                ]
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Error saving theme preference',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get user theme preference
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getThemePreference()
    {
        try {
            $user = Auth::user();
            
            if (!$user) {
                return response()->json([
                    'status' => false,
                    'message' => 'User not authenticated'
                ], 401);
            }

            return response()->json([
                'status' => true,
                'message' => 'Theme preference retrieved successfully',
                'data' => [
                    'theme' => $user->theme ?? 'light'
                ]
            ], 200);

        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Error fetching theme preference',
                'error' => $e->getMessage()
            ], 500);
        }
    }

}
