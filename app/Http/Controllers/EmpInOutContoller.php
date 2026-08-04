<?php

namespace App\Http\Controllers;

use App\Models\CronLogs;
use App\Models\EmpDailyHrs;
use App\Models\EmpInOut;
use App\Models\EmployeeLeaves;
use App\Models\LeaveTicket;
use App\Models\User;
use App\Models\WorkingHours;
use App\Models\HolidayLeaves;
use Auth;
use Carbon\Carbon;
use DateTime;
use Exception;
use Illuminate\Http\Request;
use Lang;
use Validator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class EmpInOutContoller extends Controller
{
    protected $request;
    protected $response;
    protected $user;
    protected $validateRequest;
    protected $empInOut;
    protected $empWorkingDays;

    public function __construct(Request $request, Validator $validateRequest, User $user, EmpInOut $empInOut, EmpInOut $empWorkingDays)
    {
        $this->request = $request;
        $this->user = $user;
        $this->validateRequest = $validateRequest;
        $this->empInOut = $empInOut;
        $this->empWorkingDays = $empWorkingDays;
    }

    public function empInTime()
    {
        set_time_limit(300); 
        $this->response['status'] = false;
        $clockInMessage = '';
        try {
            $this->validateData(['inTime' => 'required']);
            $user = auth()->user();
            if (isset($user) && $user !== null) {
                
                $initialDateTime = Carbon::now();
                $formattedTime = $initialDateTime->format('H:i:s');
                $formattedDate = $initialDateTime->format('Y-m-d');
                $previousDate = $initialDateTime->copy()->subDay()->format('Y-m-d'); 
    
                $existingInEntry = EmpInOut::where('user_id', $user->id)
                    ->where('date', $formattedDate)
                    ->whereNull('out_time')
                    ->orderBy('in_time', 'desc')
                    ->first();
    
                if ($existingInEntry) { 
                    $this->response['message'] = 'You have already "Clocked In" today!! Please refresh the page.';
                    return response()->json($this->response, 400);
                }
    
                if (!$user->roles()->where('name', 'Super Admin')->exists()) {
                    $leaveTickets = LeaveTicket::where('user_id', $user->id)
                        ->where(function($query) {
                            $query->where('status', 'Approved')
                                  ->orWhere('status', 'Pending');
                        })
                        ->get();
    
                    $lastWorkingDay = null;
                    for ($i = 1; $i <= 7; $i++) { 
                        $date = $initialDateTime->copy()->subDays($i)->format('Y-m-d');
                        $isWeekend = Carbon::parse($date)->isWeekend();
                        $isHoliday = HolidayLeaves::where('date', $date)->exists();
                        if (!$isWeekend && !$isHoliday) {
                            $lastWorkingDay = $date;
                            break;
                        }
                    }

                    if ($lastWorkingDay) {
                        $leaveExists = false;
                        foreach ($leaveTickets as $leaveTicket) {
                            $dateRange = is_string($leaveTicket->date_range) ? json_decode($leaveTicket->date_range, true) : $leaveTicket->date_range;
                            if (is_array($dateRange) && in_array($lastWorkingDay, $dateRange)) {
                                $leaveExists = true;
                                break;
                            }
                        }

                        if (!$leaveExists) {
                            $timeEntries = EmpInOut::where('user_id', $user->id)
                                ->where('date', $lastWorkingDay)
                                ->get();

                            if ($timeEntries->isEmpty()) {
                                $this->response['message'] = 'Add Your Pending Leave.';
                                return response()->json($this->response, 400);
                            }
                        }
                    }
                }
    
                $inTimeInput = $this->request->input('inTime');
                if (isset($inTimeInput) && $inTimeInput == "intimedata") {
                    $data = [
                        'user_id' => $user->id,
                        'in_time' => $formattedTime,
                        'in_date' => $formattedDate,
                    ];
                    if ($this->empInOut->addInTime($data)) {
                        $this->response['status'] = true;
                        $this->response['message'] = Lang::get('messages.200');
                        $clockInMessage = $user->firstName . ' clocked in for the day.';
                        $this->response['clockInMessage'] = $clockInMessage;
                        $this->updateInTimeWithApi($user->id, $formattedDate);
                        return response()->json($this->response, 200);
                    
                    }
                } else {
                    $this->response['status'] = false;
                }
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
        }
        return response()->json($this->response);
    }

    public function getRecentClockIns(Request $request)
    {
        try {
            $since = $request->query('since');
            $sinceTime = $since ? Carbon::createFromTimestamp($since) : Carbon::now()->subMinutes(5);
            $recentClockIns = EmpInOut::where('created_at', '>', $sinceTime)
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function($entry) {
                    $user = \App\Models\User::find($entry->user_id);
                    return [
                        'user_id' => $entry->user_id,
                        'firstName' => $user ? $user->firstName : null,
                        'in_time' => $entry->in_time,
                        'in_date' => $entry->date,
                        'created_at' => $entry->created_at->timestamp,
                    ];
                });

            return response()->json([
                'status' => true,
                'clockIns' => $recentClockIns,
                'serverTime' => Carbon::now()->timestamp,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => false,
                'message' => 'Internal Server Error',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get live presence status for all logged employees for today.
     *
     * Status rules:
     *  - Working   : last record has in_time and out_time is null
     *  - On Break  : last record has out_time and (now - out_time) > 10 minutes
     *  - Offline   : no records today OR last record has out_time and (now - out_time) <= 10 minutes
     */
    public function getEmployeePresenceMap()
    {
        $this->response['status'] = false;
        try {
            $today = Carbon::today()->format('Y-m-d');
            $now   = Carbon::now();
    
            // Get ALL employees. Remove 'user_logged = 1' if you want truly ALL.
            $users = User::where('user_logged', 1)->get();
    
            $presence = [];
    
            foreach ($users as $user) {
                $lastRecord = EmpInOut::where('user_id', $user->id)
                    ->where('date', $today)
                    ->where('is_approved', 0)
                    ->whereNull('deleted_at')
                    ->orderBy('in_time', 'desc')
                    ->orderBy('created_at', 'desc')
                    ->first();
    
                // Default: if user has no IN/OUT record for today, treat as Absent
                $status = 'Absent';
                $statusColor = 'gray';
                $since = null;
    
                if ($lastRecord) {
                    // Currently clocked in and no out_time yet
                    if ($lastRecord->in_time && !$lastRecord->out_time) {
                        $status = 'Working';
                        $statusColor = 'green';
                        try {
                            $sinceTime = Carbon::createFromFormat('H:i:s', $lastRecord->in_time);
                            $since = $sinceTime->diffForHumans($now, true);
                        } catch (\Exception $e) {
                            $since = null;
                        }
                    } elseif ($lastRecord->out_time) {
                        // Last action was OUT – decide between On Break and Offline
                        try {
                            $outTime = Carbon::createFromFormat('H:i:s', $lastRecord->out_time);
                            $diffMinutes = $outTime->diffInMinutes($now);
    
                            if ($diffMinutes > 10) {
                                $status = 'On Break';
                                $statusColor = 'orange';
                            } else {
                                $status = 'Offline';
                                $statusColor = 'red';
                            }
                            $since = $outTime->diffForHumans($now, true);
                        } catch (\Exception $e) {
                            $status = 'Offline';
                            $statusColor = 'gray';
                            $since = null;
                        }
                    }
                }
    
                $photo_url = null;
                if (!empty($user->photo)) {
                    // auto builds a full URL if photo is a relative path
                    $photo_url = url($user->photo);
                }
    
                $presence[] = [
                    'user_id'  => $user->id,
                    'name'     => $user->firstName . ' ' . $user->lastName,
                    'username' => strtolower($user->name),
                    'status'   => $status,       // Working / On Break / Offline / Absent
                    'color'    => $statusColor,  // For UI usage
                    'last_in'  => $lastRecord ? $lastRecord->in_time : null,
                    'last_out' => $lastRecord ? $lastRecord->out_time : null,
                    'since'    => $since,        // Human readable duration from last change
                    'photo'    => $photo_url     // Always a full URL or null
                ];
            }
    
            $this->response['status'] = true;
            $this->response['data'] = $presence;
            $this->response['date'] = $today;
    
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    private function updateInTimeWithApi($userId, $formattedDate)
    {
        try {
            $currentDateTime = new DateTime();
            $formattedTime = $currentDateTime->format('H:i:s');
            EmpInOut::where('user_id', $userId)
                ->where('date', $formattedDate)
                ->whereNull('out_time')
                ->orderBy('in_time', 'desc')
                ->update(['in_time' => $formattedTime]);
        } catch (Exception $e) {
            \Log::error('Error updating in_time: ' . $e->getMessage());

            $this->response['status'] = false;
            $this->response['message'] = 'An error occurred while updating the in_time. Please try again later.';
            return response()->json($this->response, 500);
        }
    }


    public function empOutTime($value = '')
{
    set_time_limit(300); 
    $this->response['status'] = false;
    try {
        $this->validateData(['outTime' => 'required']);
        $user = auth()->user();
        if (isset($user) && $user !== null) {
           
            $initialDateTime = Carbon::now();
            $formattedDate = $initialDateTime->format('Y-m-d');
            $formattedTime = $initialDateTime->format('H:i:s');

            $outtimedata = $this->request->input('outTime');
            if (isset($outtimedata) && $outtimedata == "outtimedata") {
                $allData = EmpInOut::where('user_id', "=", $user->id)
                    ->where('date', '=', $formattedDate)
                    ->where('in_time', "!=", null)
                    ->where('out_time', null)
                    ->where('duration', null)
                    ->where('deleted_at', null)
                    ->first();

                if ($allData) {
                    $inTime = DateTime::createFromFormat('H:i:s', $allData->in_time);
                    $outTime = DateTime::createFromFormat('H:i:s', $formattedTime);
                    $timeDifference = $inTime->diff($outTime);
                    $timeDifference = $timeDifference->format('%h:%i:%s');

                    $data = [
                        'user_id' => $user->id,
                        'out_time' => $formattedTime,
                        'duration' => $timeDifference,
                        'in_date' => $formattedDate,
                    ];

                    if ($this->empInOut->addOutTime($data)) {
                        $this->response['status'] = true;
                        $this->response['message'] = Lang::get('messages.200');
                        $this->updateOutTimeWithApi($user->id, $formattedDate);
                        return response()->json($this->response, 200);
                    }
                }
            }
        }

        $this->response['message'] = Lang::get('messages.500');
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
    }
    return response()->json($this->response);
}

private function updateOutTimeWithApi($userId, $formattedDate)
{
    try {
        $currentDateTime = new DateTime();
        $formattedTime = $currentDateTime->format('H:i:s');
        EmpInOut::where('user_id', $userId)
            ->where('date', $formattedDate)
            ->whereNull('out_time')
            ->orderBy('in_time', 'desc')
            ->update(['out_time' => $formattedTime]);
    } catch (Exception $e) {
        \Log::error('Error updating out_time: ' . $e->getMessage());

        $this->response['status'] = false;
        $this->response['message'] = 'An error occurred while updating the out_time. Please try again later.';
        return response()->json($this->response, 500);
    }
}


    public function getUnapprovedInOutData()
    {
        try {
            $unapprovedData = EmpInOut::where('is_approved', '=', 0)->get();

            return response()->json($unapprovedData, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }

    public function getUserTimezoneDateTime()
    {
        $this->response['status'] = false;
        try {
            $ip = json_decode(file_get_contents('https://api.ipify.org?format=json'), true)['ip'];
            $locationData = json_decode(file_get_contents("http://ip-api.com/json/{$ip}"), true);

            if ($locationData['status'] !== 'success') {
                $this->response['message'] = 'Unable to determine timezone';
                return response()->json($this->response, 400);
            }

            $timezone = $locationData['timezone'];
            $timeApiUrl = "https://timeapi.io/api/Time/current/zone?timeZone={$timezone}";
            $timeData = json_decode(file_get_contents($timeApiUrl), true);

            if (!$timeData) {
                $this->response['message'] = 'Unable to fetch time data';
                return response()->json($this->response, 500);
            }

            $formattedDateTime = $timeData['dateTime'];

            $this->response['status'] = true;
            $this->response['dateTime'] = $formattedDateTime;
            $this->response['timezone'] = $timezone;
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    public function totalDuration($userId)
    {
        set_time_limit(300); 

        try {
            if (isset($userId) && $userId !== null) {
                $currentTime = new DateTime();
                $formatteddate = $currentTime->format('Y-m-d');
                $formattedTime = $currentTime->format('H:i:s');
                $totalDurationInSeconds = 0;

                $inOutRecord = EmpInOut::where('user_id', '=', $userId)
                    ->where('in_time', '!=', null)
                    ->where('out_time', null)
                    ->where('deleted_at', null)
                    ->whereDate('created_at', $formatteddate)
                    ->orderBy('in_time', 'desc')
                    ->first();

                if ($inOutRecord) {
                    $inTime = DateTime::createFromFormat('H:i:s', $inOutRecord->in_time);
                    $outTime = DateTime::createFromFormat('H:i:s', $formattedTime);
                    $timeDifference = $inTime->diff($outTime);
                    $totalDurationInSeconds = ($timeDifference->h * 3600) + ($timeDifference->i * 60) + $timeDifference->s;
                }

                $this->response['totalDurationInSec'] = (int) $totalDurationInSeconds;
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }

    public function totalDurationallinoutenter($userId)
{
    try {
        if (isset($userId) && $userId !== null) {

            $initialDateTime = Carbon::now();
            $formattedDate = $initialDateTime->format('Y-m-d');
            $formattedTime = $initialDateTime->format('H:i:s');
            $totalDurationInSeconds = 0;

            $inOutRecords = EmpInOut::where('user_id', '=', $userId)
                ->where('in_time', '!=', null)
                ->where('deleted_at', null)
                ->where('date', $formattedDate) 
                ->where('is_approved', 0)
                ->get();
                
            $currentTime = new DateTime(); 
            $lastOutTime = null; 

            foreach ($inOutRecords as $record) {
                $inTime = DateTime::createFromFormat('H:i:s', $record->in_time);
                if ($record->out_time) {
                    $outTime = DateTime::createFromFormat('H:i:s', $record->out_time);
                    $totalDurationInSeconds += ($inTime->diff($outTime)->h * 3600) + ($inTime->diff($outTime)->i * 60) + $inTime->diff($outTime)->s;
                    $lastOutTime = $outTime; 
                } else {
                    $totalDurationInSeconds += ($inTime->diff($currentTime)->h * 3600) + ($inTime->diff($currentTime)->i * 60) + $inTime->diff($currentTime)->s;
                }
            }

            $this->response['totalDurationInSec'] = (int) $totalDurationInSeconds;
            return response()->json($this->response, 200);
        }
        $this->response['message'] = Lang::get('messages.500');
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
    }
    return response()->json($this->response, 500);
}

/**
 * Get monthly work hours data for a user with comprehensive logging
 */
// public function getMonthlyWorkHours($userId)
// {
//     // Start logging
//     Log::info("=== MONTHLY WORK HOURS API CALLED ===");
//     Log::info("User ID: " . $userId);
//     Log::info("Timestamp: " . Carbon::now()->toDateTimeString());
    
//     try {
//         // Validate user ID
//         if (!isset($userId) || $userId === null || $userId <= 0) {
//             Log::warning("Invalid User ID provided: " . $userId);
//             return response()->json([
//                 'status' => false,
//                 'message' => 'Valid User ID is required'
//             ], 400);
//         }

//         $currentDate = Carbon::now();
//         $currentMonth = $currentDate->format('Y-m');
//         $today = $currentDate->format('Y-m-d');
        
//         Log::info("Current Date: " . $currentDate->toDateTimeString());
//         Log::info("Current Month: " . $currentMonth);
//         Log::info("Today: " . $today);
        
//         // Get monthly records
//         Log::info("Fetching monthly records for user: " . $userId);
        
//         $monthlyRecords = EmpInOut::where('user_id', $userId)
//             ->whereNull('deleted_at')
//             ->where('is_approved', 0)
//             ->whereRaw("DATE_FORMAT(date, '%Y-%m') = ?", [$currentMonth])
//             ->whereNotNull('in_time')
//             ->whereNotNull('out_time')
//             ->get();

//         Log::info("Monthly records found: " . $monthlyRecords->count());
        
//         $sevenHourCount = 0;
//         $totalDurationToday = 0;
//         $monthlySessions = [];

//         // Process monthly records
//         foreach ($monthlyRecords as $record) {
//             try {
//                 $inTime = Carbon::createFromFormat('H:i:s', $record->in_time);
//                 $outTime = Carbon::createFromFormat('H:i:s', $record->out_time);
                
//                 $durationInSeconds = $inTime->diffInSeconds($outTime);
//                 $durationInHours = round($durationInSeconds / 3600, 2);
                
//                 Log::info("Session on " . $record->date . ": " . $record->in_time . " to " . $record->out_time . " = " . $durationInHours . " hours");
                
//                 if ($durationInSeconds >= 25200) {
//                     $sevenHourCount++;
//                     Log::info("✓ 7+ hour session found on " . $record->date . " (" . $durationInHours . " hours)");
//                 }
//             } catch (Exception $e) {
//                 Log::error("Error processing monthly record: " . $e->getMessage());
//                 continue;
//             }
//         }

//         Log::info("Total 7+ hour sessions this month: " . $sevenHourCount);

//         // Get today's records
//         Log::info("Fetching today's records for user: " . $userId);
        
//         $todayRecords = EmpInOut::where('user_id', $userId)
//             ->whereNull('deleted_at')
//             ->where('is_approved', 0)
//             ->where('date', $today)
//             ->whereNotNull('in_time')
//             ->get();

//         Log::info("Today's records found: " . $todayRecords->count());
        
//         $currentTime = Carbon::now();
//         $activeSession = false;
        
//         foreach ($todayRecords as $record) {
//             try {
//                 $inTime = Carbon::createFromFormat('H:i:s', $record->in_time);
                
//                 if ($record->out_time) {
//                     // Completed session
//                     $outTime = Carbon::createFromFormat('H:i:s', $record->out_time);
//                     $duration = $inTime->diffInSeconds($outTime);
//                     $durationHours = round($duration / 3600, 2);
                    
//                     $totalDurationToday += $duration;
//                     Log::info("Completed session today: " . $record->in_time . " to " . $record->out_time . " = " . $durationHours . " hours");
//                 } else {
//                     // Active session
//                     $duration = $inTime->diffInSeconds($currentTime);
//                     $durationHours = round($duration / 3600, 2);
                    
//                     $totalDurationToday += $duration;
//                     $activeSession = true;
//                     Log::info("Active session today: " . $record->in_time . " to now = " . $durationHours . " hours (still running)");
//                 }
//             } catch (Exception $e) {
//                 Log::error("Error processing today's record: " . $e->getMessage());
//                 continue;
//             }
//         }

//         $totalDurationTodayHours = round($totalDurationToday / 3600, 2);
//         $isCurrentSessionSevenPlus = $totalDurationToday >= 25200;
        
//         Log::info("Total duration today: " . $totalDurationToday . " seconds (" . $totalDurationTodayHours . " hours)");
//         Log::info("Is current session 7+ hours: " . ($isCurrentSessionSevenPlus ? 'YES' : 'NO'));
//         Log::info("Active session running: " . ($activeSession ? 'YES' : 'NO'));

//         // Prepare response
//         $responseData = [
//             'status' => true,
//             'sevenHourCount' => $sevenHourCount,
//             'totalDurationToday' => $totalDurationToday,
//             'totalDurationTodayHours' => $totalDurationTodayHours,
//             'isCurrentSessionSevenPlus' => $isCurrentSessionSevenPlus,
//             'activeSession' => $activeSession,
//             'currentMonth' => $currentMonth,
//             'today' => $today,
//             'message' => 'Monthly work hours data retrieved successfully'
//         ];

//         Log::info("=== API RESPONSE ===");
//         Log::info("Response data: " . json_encode($responseData, JSON_PRETTY_PRINT));
//         Log::info("=== END MONTHLY WORK HOURS API ===");

//         return response()->json($responseData, 200);

//     } catch (Exception $e) {
//         Log::error("=== MONTHLY WORK HOURS API ERROR ===");
//         Log::error("Error message: " . $e->getMessage());
//         Log::error("Error file: " . $e->getFile());
//         Log::error("Error line: " . $e->getLine());
//         Log::error("Stack trace: " . $e->getTraceAsString());
//         Log::error("=== END ERROR ===");
        
//         return response()->json([
//             'status' => false,
//             'message' => 'An error occurred while fetching monthly work hours: ' . $e->getMessage()
//         ], 500);
//     }
// }

public function getMonthlyWorkHours($userId)
{
    // Start logging
    Log::info("=== MONTHLY WORK HOURS API CALLED ===");
    Log::info("User ID: " . $userId);
    Log::info("Timestamp: " . Carbon::now()->toDateTimeString());
    
    try {
        // Validate user ID
        if (!isset($userId) || $userId === null || $userId <= 0) {
            Log::warning("Invalid User ID provided: " . $userId);
            return response()->json([
                'status' => false,
                'message' => 'Valid User ID is required'
            ], 400);
        }

        $user = User::find($userId);
if (!$user) {
    Log::warning("User not found: " . $userId);
    return response()->json([
        'status' => false,
        'message' => 'User not found',
    ], 404);
}
        $workingHoursAlertEnabled = (bool) ($user->working_hours_alert_status ?? true);


        $currentDate = Carbon::now();
        $currentMonth = $currentDate->format('Y-m');
        $today = $currentDate->format('Y-m-d');
        
        // Determine per-user thresholds for full day hours (lower and upper bounds) - integer hours
        $targetFullDayHours = (int) ($user->working_hours_full_day ?? 7);
        $targetUpperHours = (int) ($user->working_hours_upper_hour ?? ($targetFullDayHours + 1));
        $lowerBoundSeconds = $targetFullDayHours * 3600;
        $upperBoundSeconds = $targetUpperHours * 3600;
        
        Log::info("Current Date: " . $currentDate->toDateTimeString());
        Log::info("Current Month: " . $currentMonth);
        Log::info("Today: " . $today);
        
        // Get monthly records (all entries with an in_time for the month)
        Log::info("Fetching monthly records for user: " . $userId);

        $monthlyRecords = EmpInOut::where('user_id', $userId)
            ->whereNull('deleted_at')
            ->where('is_approved', 0)
            ->whereRaw("DATE_FORMAT(date, '%Y-%m') = ?", [$currentMonth])
            ->whereNotNull('in_time')
            ->orderBy('date')
            ->orderBy('in_time')
            ->get();

        Log::info("Monthly records found: " . $monthlyRecords->count());

        $sevenHourCount = 0;
        $totalDurationToday = 0;
        $monthlySessions = [];

        // Group records by date and sum durations per day
        $recordsByDate = $monthlyRecords->groupBy('date');
        foreach ($recordsByDate as $date => $records) {
            try {
                $totalSecondsForDay = 0;
                foreach ($records as $record) {
                    // Skip records without in_time just in case
                    if (!$record->in_time) {
                        continue;
                    }

                    $inTime = Carbon::createFromFormat('H:i:s', $record->in_time);

                    if ($record->out_time) {
                        $outTime = Carbon::createFromFormat('H:i:s', $record->out_time);
                        $totalSecondsForDay += $inTime->diffInSeconds($outTime);
                    } else if ($date === $today) {
                        // Count ongoing session for today up to now
                        $totalSecondsForDay += $inTime->diffInSeconds(Carbon::now());
                    }
                }

                $hoursForDay = round($totalSecondsForDay / 3600, 2);
                $monthlySessions[$date] = $hoursForDay;
                Log::info("Total hours for $date = $hoursForDay");

                // Count the day if total duration is between dynamic full day window (e.g., N to N+1 hours)
                if ($totalSecondsForDay >= $lowerBoundSeconds && $totalSecondsForDay < $upperBoundSeconds) {
                    $sevenHourCount++;
                    Log::info("✓ 7-8 hour DAY counted on $date ($hoursForDay hours)");
                }
            } catch (Exception $e) {
                Log::error("Error processing monthly day total for $date: " . $e->getMessage());
                continue;
            }
        }

        Log::info("Total 7-8 hour DAYS this month: " . $sevenHourCount);

        // Get today's records
        Log::info("Fetching today's records for user: " . $userId);
        
        $todayRecords = EmpInOut::where('user_id', $userId)
            ->whereNull('deleted_at')
            ->where('is_approved', 0)
            ->where('date', $today)
            ->whereNotNull('in_time')
            ->get();

        Log::info("Today's records found: " . $todayRecords->count());
        
        $currentTime = Carbon::now();
        $activeSession = false;
        
        foreach ($todayRecords as $record) {
            try {
                $inTime = Carbon::createFromFormat('H:i:s', $record->in_time);
                
                if ($record->out_time) {
                    // Completed session
                    $outTime = Carbon::createFromFormat('H:i:s', $record->out_time);
                    $duration = $inTime->diffInSeconds($outTime);
                    $durationHours = round($duration / 3600, 2);
                    
                    $totalDurationToday += $duration;
                    Log::info("Completed session today: " . $record->in_time . " to " . $record->out_time . " = " . $durationHours . " hours");
                } else {
                    // Active session
                    $duration = $inTime->diffInSeconds($currentTime);
                    $durationHours = round($duration / 3600, 2);
                    
                    $totalDurationToday += $duration;
                    $activeSession = true;
                    Log::info("Active session today: " . $record->in_time . " to now = " . $durationHours . " hours (still running)");
                }
            } catch (Exception $e) {
                Log::error("Error processing today's record: " . $e->getMessage());
                continue;
            }
        }

        $totalDurationTodayHours = round($totalDurationToday / 3600, 2);
        
        // CHANGED: Check if current session is between dynamic full day window (not just 7+ hours)
        $isCurrentSessionSevenToEight = ($totalDurationToday >= $lowerBoundSeconds && $totalDurationToday < $upperBoundSeconds);
        
        Log::info("Total duration today: " . $totalDurationToday . " seconds (" . $totalDurationTodayHours . " hours)");
        Log::info("Is current session 7-8 hours: " . ($isCurrentSessionSevenToEight ? 'YES' : 'NO'));
        Log::info("Active session running: " . ($activeSession ? 'YES' : 'NO'));

        // Prepare response
        $responseData = [
            'status' => true,
            'sevenHourCount' => $sevenHourCount,
            'totalDurationToday' => $totalDurationToday,
            'totalDurationTodayHours' => $totalDurationTodayHours,
            'isCurrentSessionSevenToEight' => $isCurrentSessionSevenToEight,
            'workingHoursAlertEnabled' => $workingHoursAlertEnabled,
            'activeSession' => $activeSession,
            'targetFullDayHours' => $targetFullDayHours,
            'targetUpperHours' => $targetUpperHours,
            'currentMonth' => $currentMonth,
            'today' => $today,
            'message' => 'Monthly work hours data retrieved successfully'
        ];

        Log::info("=== API RESPONSE ===");
        Log::info("Response data: " . json_encode($responseData, JSON_PRETTY_PRINT));
        Log::info("=== END MONTHLY WORK HOURS API ===");

        return response()->json($responseData, 200);

    } catch (Exception $e) {
        Log::error("=== MONTHLY WORK HOURS API ERROR ===");
        Log::error("Error message: " . $e->getMessage());
        Log::error("Error file: " . $e->getFile());
        Log::error("Error line: " . $e->getLine());
        Log::error("Stack trace: " . $e->getTraceAsString());
        Log::error("=== END ERROR ===");
        
        return response()->json([
            'status' => false,
            'message' => 'An error occurred while fetching monthly work hours: ' . $e->getMessage()
        ], 500);
    }
}

public function getWorkingHoursAlertStatus($userId)
{
    try {
        $user = User::find($userId);
        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }

        return response()->json([
            'status' => true,
            'userId' => $user->id,
            'working_hours_alert_status' => (bool) ($user->working_hours_alert_status ?? true),
        ], 200);
    } catch (Exception $e) {
        return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
    }
}

public function setWorkingHoursAlertStatus(Request $request, $userId)
{
    try {
        $data = $this->validate($request, [
            'status' => 'required|boolean',
        ]);

        $user = User::find($userId);
        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }

        // Optionally enforce permissions here (self/admin)
        // if (auth()->id() !== (int)$userId && !auth()->user()->hasRole('Super Admin')) {
        //     return response()->json(['status' => false, 'message' => 'Forbidden'], 403);
        // }

        $user->working_hours_alert_status = (bool) $data['status'];
        $user->save();

        return response()->json([
            'status' => true,
            'message' => 'Working hours alert status updated successfully',
            'userId' => $user->id,
            'working_hours_alert_status' => (bool) $user->working_hours_alert_status,
        ], 200);
    } catch (Exception $e) {
        return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
    }
}

public function getUserWorkingHours($userId)
{
    try {
        $user = User::find($userId);
        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }

        $fullDay = (int) ($user->working_hours_full_day ?? 7);
        $upper = (int) ($user->working_hours_upper_hour ?? ($fullDay + 1));

        return response()->json([
            'status' => true,
            'userId' => $user->id,
            'working_hours_full_day' => $fullDay,
            'working_hours_upper_hour' => $upper,
        ], 200);
    } catch (Exception $e) {
        return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
    }
}

public function setUserWorkingHours(Request $request, $userId)
{
    try {
        $data = $this->validate($request, [
            'working_hours_full_day' => 'required|integer|min:1|max:24',
            'working_hours_upper_hour' => 'required|integer|min:1|max:24',
        ]);

        $user = User::find($userId);
        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found'], 404);
        }

        if ($data['working_hours_upper_hour'] <= $data['working_hours_full_day']) {
            return response()->json([
                'status' => false,
                'message' => 'working_hours_upper_hour must be greater than working_hours_full_day'
            ], 422);
        }

        $user->working_hours_full_day = (int) $data['working_hours_full_day'];
        $user->working_hours_upper_hour = (int) $data['working_hours_upper_hour'];
        $user->save();

        return response()->json([
            'status' => true,
            'message' => 'Working hours updated successfully',
            'working_hours_full_day' => $user->working_hours_full_day,
            'working_hours_upper_hour' => $user->working_hours_upper_hour,
        ], 200);
    } catch (Exception $e) {
        return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
    }
}
private function updateTotalDurationAllInOutWithApi($userId, $formattedDate)
{
    try {
        $currentTime = new DateTime();
        $formattedTime = $currentTime->format('H:i:s');

        $inOutRecords = EmpInOut::where('user_id', '=', $userId)
            ->where('in_time', '!=', null)
            ->where('deleted_at', null)
            ->where('date', $formattedDate) 
            ->where('is_approved', 0)
            ->get();
            
        $totalDurationInSeconds = 0;

        foreach ($inOutRecords as $record) {
            $inTime = DateTime::createFromFormat('H:i:s', $record->in_time);
            if ($record->out_time) {
                $outTime = DateTime::createFromFormat('H:i:s', $record->out_time);
                $totalDurationInSeconds += ($inTime->diff($outTime)->h * 3600) + ($inTime->diff($outTime)->i * 60) + $inTime->diff($outTime)->s;
            } else {
                $outTime = DateTime::createFromFormat('H:i:s', $formattedTime);
                $totalDurationInSeconds += ($inTime->diff($outTime)->h * 3600) + ($inTime->diff($outTime)->i * 60) + $inTime->diff($outTime)->s;
            }
        }

        $this->response['totalDurationInSec'] = (int) $totalDurationInSeconds;
    } catch (Exception $e) {

        \Log::error('Error updating total duration: ' . $e->getMessage());

        $this->response['status'] = false;
        $this->response['message'] = 'An error occurred while updating the total duration. Please try again later.';
    }
}


    public function validateData($rules)
    {
        $validateRequest = $this->validateRequest::make($this->request->all(), $rules);
        if ($validateRequest->fails()) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.400');
            $this->response['error'] = $validateRequest->errors();
            return response()->json($this->response, 400);
        }
    }

    // Userid wise user daily report function 
    public function getUserDailyReport($userId, $day, $month, $year)
    {
        try {
            $user = User::find($userId);
            $report = [];

            if (!$user) {
                return response()->json(['message' => 'User not found'], 404);
            }

            $date = Carbon::createFromDate($year, $month, $day)->format('Y-m-d');

            $assignedUserIds = is_string($user->assigned_users) ? json_decode($user->assigned_users, true) : $user->assigned_users;
            $assignedUserIds = is_array($assignedUserIds) ? $assignedUserIds : [];

            $userIds = array_merge([$user->id], $assignedUserIds);

            $inOutRecords = EmpInOut::whereIn('user_id', $userIds)
                ->whereDate('date', $date)
                ->where('is_approved', 0)
                ->orderBy('in_time', 'asc')
                ->get();

            $firstInTimes = [];
            foreach ($userIds as $uid) {
                $firstInRecord = $inOutRecords->where('user_id', $uid)->sortBy('in_time')->first();
                if ($firstInRecord) {
                    $firstInTimes[$uid] = $firstInRecord->in_time;
                }
            }

            $serialNo = 1;
            foreach ($inOutRecords as $record) {
                $recordUser = User::find($record->user_id); 
                if ($record->in_time) {
                    $type = 'IN';
                    $workingHoursConfig = WorkingHours::first();
                    $lateThreshold = $workingHoursConfig->late_threshold_time ?? '10:30:00';
                    if (
                        isset($firstInTimes[$record->user_id]) &&
                        $record->in_time === $firstInTimes[$record->user_id] &&
                        $record->in_time > $lateThreshold
                    ) {
                        $type = 'IN / Comes Late';
                    }
                    $report[] = [
                        'serial_no' => $serialNo++,
                        'user_id' => $recordUser->id,
                        'firstname' => $recordUser->firstName . ' ' . $recordUser->lastName,
                        'user_name' => strtolower($recordUser->name),
                        'date' => Carbon::parse($date)->format('d-m-Y'),
                        'time' => (new DateTime($record->in_time))->format('h:i:s A'),
                        'type' => $type,
                        'duration' => "--",
                        'record' => ['id' => $record->id],
                    ];
                }
                if ($record->out_time) {
                    $inTime = new DateTime($record->in_time);
                    $outTime = new DateTime($record->out_time);
                    $timeDifference = $inTime->diff($outTime);
                    $duration = $this->formatDurationdaily($timeDifference);

                    $report[] = [
                        'serial_no' => $serialNo++,
                        'user_id' => $recordUser->id,
                        'firstname' => $recordUser->firstName . ' ' . $recordUser->lastName,
                        'user_name' => strtolower($recordUser->name),
                        'date' => Carbon::parse($date)->format('d-m-Y'),
                        'time' => (new DateTime($record->out_time))->format('h:i:s A'),
                        'type' => 'OUT',
                        'duration' => $duration,
                        'record' => ['id' => $record->id],
                    ];
                }
            }

            $this->response['status'] = true;
            $this->response['data'] = $report;
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage(); 
            return response()->json($this->response, 500);
        }
    }

    private function formatDurationdaily($timeDifference)
    {
        $hours = $timeDifference->h;
        $minutes = $timeDifference->i;
        $seconds = $timeDifference->s;

        $duration = '';
        if ($hours > 0) {
            $duration .= $hours . ' hour' . ($hours > 1 ? 's ' : ' ');
        }
        if ($minutes > 0) {
            $duration .= $minutes . ' minute' . ($minutes > 1 ? 's ' : ' ');
        }
        // if ($seconds > 0) {
        //     $duration .= $seconds . ' second' . ($seconds > 1 ? 's' : '');
        // }

        return trim($duration);
    }

    public function getAllUsersDailyReport($day, $month, $year)
    {
        try {
            $date = Carbon::createFromDate($year, $month, $day)->format('Y-m-d');
            $users = User::where('user_logged', 1)->get();
            $report = [];
            $serialNo = 1;

            foreach ($users as $user) {
                $inOutRecords = EmpInOut::where('user_id', $user->id)
                    ->whereDate('date', $date)
                    ->where('is_approved', 0)
                    ->orderBy('in_time', 'asc')
                    ->get();

                $firstInRecord = $inOutRecords->sortBy('in_time')->first();
                $firstInTime = $firstInRecord ? $firstInRecord->in_time : null;
                $workingHoursConfig = WorkingHours::first();
                $lateThreshold = $workingHoursConfig->late_threshold_time ?? '10:30:00';

                foreach ($inOutRecords as $record) {
                    if ($record->in_time) {
                        $type = 'IN';
                        if (
                            $record->in_time === $firstInTime &&
                            $record->in_time > $lateThreshold
                        ) {
                            $type = 'IN / Comes Late';
                        }
                        $report[] = [
                            'serial_no' => $serialNo++,
                            'user_id' => $user->id,
                            'firstname' => $user->firstName . ' ' . $user->lastName,
                            'user_name' => strtolower($user->name),
                            'date' => Carbon::parse($date)->format('d-m-Y'),
                            'time' => (new DateTime($record->in_time))->format('h:i:s A'),
                            'type' => $type,
                            'duration' => "--",
                            'record' => ['id' => $record->id],
                        ];
                    }
                    if ($record->out_time) {
                        $inTime = new DateTime($record->in_time);
                        $outTime = new DateTime($record->out_time);
                        $timeDifference = $inTime->diff($outTime);
                        $duration = $this->formatDurationdaily($timeDifference);
                        $report[] = [
                            'serial_no' => $serialNo++,
                            'user_id' => $user->id,
                            'firstname' => $user->firstName . ' ' . $user->lastName,
                            'user_name' => strtolower($user->name),
                            'date' => Carbon::parse($date)->format('d-m-Y'),
                            'time' => (new DateTime($record->out_time))->format('h:i:s A'),
                            'type' => 'OUT',
                            'duration' => $duration,
                            'record' => ['id' => $record->id],
                        ];
                    }
                }
            }

            $this->response['status'] = true;
            $this->response['data'] = $report;
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
            return response()->json($this->response, 500);
        }
    }

    private function formatDuration($seconds)
    {
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);

        if ($hours > 0) {
            return "{$hours} hours {$minutes} minutes";
        } else {
            return "{$minutes} minutes";
        }
    }

    /**
   * Check if user has approved leave for a specific date
   */
  private function hasApprovedLeave($userId, $date)
  {
      return LeaveTicket::where('user_id', $userId)
          ->where('status', 'Approved')
          ->whereJsonContains('date_range', $date)
          ->exists();
  }

  /**
   * Get total leave days for a user in a specific month/year
   */
  private function getTotalLeaveDays($userId, $month, $year)
  {
      $approvedTickets = LeaveTicket::where('user_id', $userId)
          ->where('status', 'Approved')
          ->get();

      $sumForMonth = 0.0;

      foreach ($approvedTickets as $ticket) {
          $dateRange = is_string($ticket->date_range)
              ? json_decode($ticket->date_range, true)
              : $ticket->date_range;

          if (!is_array($dateRange) || empty($dateRange)) {
              continue;
          }

          $hasAnyDateInMonth = false;
          foreach ($dateRange as $dateString) {
              try {
                  $date = Carbon::parse($dateString);
              } catch (Exception $e) {
                  continue;
              }

              if ((int) $date->month === (int) $month && (int) $date->year === (int) $year) {
                  $hasAnyDateInMonth = true;
                  break;
              }
          }

          if ($hasAnyDateInMonth) {
              $sumForMonth += (float) $ticket->no_of_days;
          }
      }

      return round($sumForMonth, 2);
  }

  /**
   * Get total leave days for a user in a specific date range
   */
  private function getTotalLeaveDaysForDateRange($userId, $startDate, $endDate)
  {
      $approvedTickets = LeaveTicket::where('user_id', $userId)
          ->where('status', 'Approved')
          ->get();

      $sumForDateRange = 0.0;
      $startCarbon = Carbon::parse($startDate);
      $endCarbon = Carbon::parse($endDate);

      foreach ($approvedTickets as $ticket) {
          $dateRange = is_string($ticket->date_range)
              ? json_decode($ticket->date_range, true)
              : $ticket->date_range;

          if (!is_array($dateRange) || empty($dateRange)) {
              continue;
          }

          $hasAnyDateInRange = false;
          foreach ($dateRange as $dateString) {
              try {
                  $date = Carbon::parse($dateString);
              } catch (Exception $e) {
                  continue;
              }

              if ($date->gte($startCarbon) && $date->lte($endCarbon)) {
                  $hasAnyDateInRange = true;
                  break;
              }
          }

          if ($hasAnyDateInRange) {
              $sumForDateRange += (float) $ticket->no_of_days;
          }
      }

      return round($sumForDateRange, 2);
  }

  public function getUserMonthlyReport($userId, $month, $year)
{
    try {
        $startOfMonth = Carbon::createFromDate($year, $month, 1)->startOfMonth()->format('Y-m-d');
        $endOfMonth = Carbon::createFromDate($year, $month, 1)->endOfMonth()->format('Y-m-d');
        $today = Carbon::now()->format('Y-m-d');
        $user = User::find($userId);
        $report = [];

        $workingHoursConfig = WorkingHours::first();
        $currentDate = Carbon::now()->format('Y-m-d');
        $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;

        $oldFullDaySeconds = ($workingHoursConfig->old_full_day_hours ?? 7) * 3600;
        $oldHalfDaySeconds = ($workingHoursConfig->old_half_day_hours ?? 5) * 3600;
        $newFullDaySeconds = ($workingHoursConfig->full_day_hours ?? 7) * 3600;
        $newHalfDaySeconds = ($workingHoursConfig->half_day_hours ?? 5) * 3600;

        if (!$user) {
            return response()->json(['message' => 'User not found'], 404);
        }

        $endDate = ($month == Carbon::now()->month && $year == Carbon::now()->year) ? $today : $endOfMonth;

        $assignedUserIds = is_string($user->assigned_users) ? json_decode($user->assigned_users, true) : $user->assigned_users;
        $assignedUserIds = is_array($assignedUserIds) ? $assignedUserIds : [];

        $userIds = array_merge([$user->id], $assignedUserIds);

        // Initialize user statistics for all users (main user + assigned users)
        $userStatistics = [];
        foreach ($userIds as $uid) {
            $userRecord = User::find($uid);
            $userStatistics[$uid] = [
                'user_id' => $uid,
                'user_name' => strtolower($userRecord->name),
                'firstname' => $userRecord->firstName . ' ' . $userRecord->lastName,
                'comes_late_count' => 0,
                'absent_count' => 0,
                'leave_count' => 0,
                'leave_days_count' => 0,
                'half_day_count' => 0,
                'present_count' => 0,
                'week_off_count' => 0,
                'holiday_count' => 0,
                'left_early_count' => 0
            ];
        }

        $inOutRecords = EmpInOut::whereIn('user_id', $userIds)
            ->whereBetween('date', [$startOfMonth, $endDate])
            ->where('is_approved', 0)
            ->orderBy('in_time', 'asc')
            ->get()
            ->groupBy(['date', 'user_id']);

        $dates = [];
        $currentDate = Carbon::createFromDate($year, $month, 1);
        while ($currentDate->format('Y-m-d') <= $endDate) {
            $dates[] = $currentDate->format('Y-m-d');
            $currentDate->addDay();
        }

        foreach ($dates as $date) {
            foreach ($userIds as $uid) {
                $records = $inOutRecords->get($date, collect())->get($uid, collect());

                $firstInTime = $records->isNotEmpty() ? $records->first()->in_time : null;
                $lastOutTime = $records->isNotEmpty() && $records->last()->out_time ? new DateTime($records->last()->out_time) : null;
                $totalDurationInSeconds = 0;
                $breakDurationInSeconds = 0;
                $breaks = 0;

                foreach ($records as $record) {
                    if ($record->out_time) {
                        $inTime = new DateTime($record->in_time);
                        $outTime = new DateTime($record->out_time);
                        $totalDurationInSeconds += $inTime->diff($outTime)->h * 3600 + $inTime->diff($outTime)->i * 60 + $inTime->diff($outTime)->s;
                    }
                }

                for ($i = 1; $i < count($records); $i++) {
                    $previousOutTime = new DateTime($records[$i - 1]->out_time);
                    $currentInTime = new DateTime($records[$i]->in_time);
                    $breakDurationInSeconds += $previousOutTime->diff($currentInTime)->h * 3600 + $previousOutTime->diff($currentInTime)->i * 60 + $previousOutTime->diff($currentInTime)->s;
                    $breaks++;
                }

                $totalDuration = $this->formatDuration($totalDurationInSeconds);
                $breakDuration = $this->formatDuration($breakDurationInSeconds);

                if (strtotime($date) < strtotime($effectiveDate)) {
                    $fullDaySeconds = $oldFullDaySeconds;
                    $halfDaySeconds = $oldHalfDaySeconds;
                } else {
                    $fullDaySeconds = $newFullDaySeconds;
                    $halfDaySeconds = $newHalfDaySeconds;
                }

                // Status logic
                if (Carbon::parse($date)->isWeekend()) {
                    $status = 'Week Off';
                    $userStatistics[$uid]['week_off_count']++;
                } elseif (HolidayLeaves::where('date', $date)->exists()) {
                    $status = 'Holiday';
                    $userStatistics[$uid]['holiday_count']++;
                } elseif ($totalDurationInSeconds >= $fullDaySeconds) {
                    $status = 'Present';
                    $userStatistics[$uid]['present_count']++;
                } elseif ($totalDurationInSeconds >= $halfDaySeconds) {
                    $status = 'Half day';
                    $userStatistics[$uid]['half_day_count']++;
                } elseif ($totalDurationInSeconds > 0 && $totalDurationInSeconds < $halfDaySeconds) {
                    $status = 'Left Early';
                    $userStatistics[$uid]['left_early_count']++;
                } elseif ($totalDurationInSeconds == 0) {
                    // Check if user has approved leave for this date
                    if ($this->hasApprovedLeave($uid, $date)) {
                        $status = 'Leave';
                        $userStatistics[$uid]['leave_count']++;
                    } else {
                        $status = 'Absent';
                        // Apply weight based on day of week (Monday=1, Friday=5)
                        $dayOfWeek = Carbon::parse($date)->dayOfWeek;
                        $weight = ($dayOfWeek == 1 || $dayOfWeek == 5) ? 1.5 : 1.0; // Monday or Friday = 1.5, others = 1.0
                        $userStatistics[$uid]['absent_count'] += $weight;
                    }
                }

                $lateThreshold = $workingHoursConfig->late_threshold_time ?? '10:30:00';
                if ($firstInTime !== null && isset($status) && !in_array($status, ['Absent', 'Leave', 'Week Off', 'Holiday'])) {
                    if ($firstInTime > $lateThreshold) {
                        $status = 'Comes Late';
                        $userStatistics[$uid]['comes_late_count']++;
                        // Adjust other counts since this overrides the previous status
                        if ($totalDurationInSeconds >= $fullDaySeconds) {
                            $userStatistics[$uid]['present_count']--;
                        } elseif ($totalDurationInSeconds >= $halfDaySeconds) {
                            $userStatistics[$uid]['half_day_count']--;
                        } elseif ($totalDurationInSeconds > 0 && $totalDurationInSeconds < $halfDaySeconds) {
                            $userStatistics[$uid]['left_early_count']--;
                        }
                    }
                }

                $userRecord = User::find($uid);
                $report[] = [
                    'user_id' => $uid,
                    'user_name' => strtolower($userRecord->name),
                    'firstname' => $userRecord->firstName . ' ' . $userRecord->lastName,
                    'month' => Carbon::createFromDate($year, $month, 1)->format('F Y'),
                    'status' => $status,
                    'first_in_time' => $firstInTime ? (new DateTime($firstInTime))->format('h:i:s A') : '--',
                    'last_out_time' => $lastOutTime ? $lastOutTime->format('h:i:s A') : '--',
                    'total_duration' => $totalDuration,
                    'break_duration' => $breakDuration,
                    'breaks' => $breaks,
                    'date' => Carbon::parse($date)->format('d-m-Y'),
                ];
            }
        }

        usort($report, function ($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });

        // Add total leave days count from LeaveTicket records
        foreach ($userIds as $uid) {
            $userStatistics[$uid]['leave_days_count'] = $this->getTotalLeaveDays($uid, $month, $year);
        }

        $this->response['status'] = true;
        $this->response['data'] = $report;
        $this->response['user_statistics'] = array_values($userStatistics); // Add statistics to response
        return response()->json($this->response, 200);
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage(); 
        return response()->json($this->response, 500);
    }
}

    // public function getUserMonthlyReport($userId, $month, $year)
    // {
    //     try {
    //         $startOfMonth = Carbon::createFromDate($year, $month, 1)->startOfMonth()->format('Y-m-d');
    //         $endOfMonth = Carbon::createFromDate($year, $month, 1)->endOfMonth()->format('Y-m-d');
    //         $today = Carbon::now()->format('Y-m-d');
    //         $user = User::find($userId);
    //         $report = [];

    //         $workingHoursConfig = WorkingHours::first();
    //         $currentDate = Carbon::now()->format('Y-m-d');
    //         $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;

    //         $oldFullDaySeconds = ($workingHoursConfig->old_full_day_hours ?? 7) * 3600;
    //         $oldHalfDaySeconds = ($workingHoursConfig->old_half_day_hours ?? 5) * 3600;
    //         $newFullDaySeconds = ($workingHoursConfig->full_day_hours ?? 7) * 3600;
    //         $newHalfDaySeconds = ($workingHoursConfig->half_day_hours ?? 5) * 3600;

    //         if (!$user) {
    //             return response()->json(['message' => 'User not found'], 404);
    //         }

    //         $endDate = ($month == Carbon::now()->month && $year == Carbon::now()->year) ? $today : $endOfMonth;

    //         $assignedUserIds = is_string($user->assigned_users) ? json_decode($user->assigned_users, true) : $user->assigned_users;
    //         $assignedUserIds = is_array($assignedUserIds) ? $assignedUserIds : [];

    //         $userIds = array_merge([$user->id], $assignedUserIds);

    //         $inOutRecords = EmpInOut::whereIn('user_id', $userIds)
    //             ->whereBetween('date', [$startOfMonth, $endDate])
    //             ->where('is_approved', 0)
    //             ->orderBy('in_time', 'asc')
    //             ->get()
    //             ->groupBy(['date', 'user_id']);

    //         $dates = [];
    //         $currentDate = Carbon::createFromDate($year, $month, 1);
    //         while ($currentDate->format('Y-m-d') <= $endDate) {
    //             $dates[] = $currentDate->format('Y-m-d');
    //             $currentDate->addDay();
    //         }

    //         foreach ($dates as $date) {
    //             foreach ($userIds as $uid) {
    //                 $records = $inOutRecords->get($date, collect())->get($uid, collect());

    //                 $firstInTime = $records->isNotEmpty() ? $records->first()->in_time : null;
    //                 $lastOutTime = $records->isNotEmpty() && $records->last()->out_time ? new DateTime($records->last()->out_time) : null;
    //                 $totalDurationInSeconds = 0;
    //                 $breakDurationInSeconds = 0;
    //                 $breaks = 0;

    //                 foreach ($records as $record) {
    //                     if ($record->out_time) {
    //                         $inTime = new DateTime($record->in_time);
    //                         $outTime = new DateTime($record->out_time);
    //                         $totalDurationInSeconds += $inTime->diff($outTime)->h * 3600 + $inTime->diff($outTime)->i * 60 + $inTime->diff($outTime)->s;
    //                     }
    //                 }

    //                 for ($i = 1; $i < count($records); $i++) {
    //                     $previousOutTime = new DateTime($records[$i - 1]->out_time);
    //                     $currentInTime = new DateTime($records[$i]->in_time);
    //                     $breakDurationInSeconds += $previousOutTime->diff($currentInTime)->h * 3600 + $previousOutTime->diff($currentInTime)->i * 60 + $previousOutTime->diff($currentInTime)->s;
    //                     $breaks++;
    //                 }

    //                 $totalDuration = $this->formatDuration($totalDurationInSeconds);
    //                 $breakDuration = $this->formatDuration($breakDurationInSeconds);

    //                 if (strtotime($date) < strtotime($effectiveDate)) {
    //                     $fullDaySeconds = $oldFullDaySeconds;
    //                     $halfDaySeconds = $oldHalfDaySeconds;
    //                 } else {
    //                     $fullDaySeconds = $newFullDaySeconds;
    //                     $halfDaySeconds = $newHalfDaySeconds;
    //                 }

    //                 // Status logic
    //                 if (Carbon::parse($date)->isWeekend()) {
    //                     $status = 'Week Off';
    //                 } elseif (HolidayLeaves::where('date', $date)->exists()) {
    //                     $status = 'Holiday';
    //                 } elseif ($totalDurationInSeconds >= $fullDaySeconds) {
    //                     $status = 'Present';
    //                 } elseif ($totalDurationInSeconds >= $halfDaySeconds) {
    //                     $status = 'Half day';
    //                 } elseif ($totalDurationInSeconds > 0 && $totalDurationInSeconds < $halfDaySeconds) {
    //                     $status = 'Left Early';
    //                 } elseif ($totalDurationInSeconds == 0) {
    //                     $status = 'Absent';
    //                 }

    //                 // $workingHoursConfig = WorkingHours::first();
    //                 $lateThreshold = $workingHoursConfig->late_threshold_time ?? '10:30:00';
    //                 if ($firstInTime !== null && isset($status) && !in_array($status, ['Absent', 'Leave', 'Week Off', 'Holiday'])) {
    //                     if ($firstInTime > $lateThreshold) {
    //                         $status = 'Comes Late';
    //                     }
    //                 }

    //                 $userRecord = User::find($uid);
    //                 $report[] = [
    //                     'user_id' => $uid,
    //                     'user_name' => strtolower($userRecord->name),
    //                     'firstname' => $userRecord->firstName . ' ' . $userRecord->lastName,
    //                     'month' => Carbon::createFromDate($year, $month, 1)->format('F Y'),
    //                     'status' => $status,
    //                     'first_in_time' => $firstInTime ? (new DateTime($firstInTime))->format('h:i:s A') : '--',
    //                     'last_out_time' => $lastOutTime ? $lastOutTime->format('h:i:s A') : '--',
    //                     'total_duration' => $totalDuration,
    //                     'break_duration' => $breakDuration,
    //                     'breaks' => $breaks,
    //                     'date' => Carbon::parse($date)->format('d-m-Y'),
    //                 ];
    //             }
    //         }

    //         usort($report, function ($a, $b) {
    //             return strtotime($b['date']) - strtotime($a['date']);
    //         });

    //         $this->response['status'] = true;
    //         $this->response['data'] = $report;
    //         return response()->json($this->response, 200);
    //     } catch (Exception $e) {
    //         $this->response['status'] = false;
    //         $this->response['message'] = $e->getMessage(); 
    //         return response()->json($this->response, 500);
    //     }
    // }

    public function getAllUserMonthlyReport($month, $year)
{
    try {
        $startOfMonth = Carbon::createFromDate($year, $month, 1)->startOfMonth()->format('Y-m-d');
        $endOfMonth = Carbon::createFromDate($year, $month, 1)->endOfMonth()->format('Y-m-d');
        $today = Carbon::now()->format('Y-m-d');
        $users = User::where('user_logged', 1)->get();
        $report = [];

        $workingHoursConfig = WorkingHours::first();
        $currentDate = Carbon::now()->format('Y-m-d');
        $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;

        $oldFullDaySeconds = ($workingHoursConfig->old_full_day_hours ?? 7) * 3600;
        $oldHalfDaySeconds = ($workingHoursConfig->old_half_day_hours ?? 5) * 3600;
        $newFullDaySeconds = ($workingHoursConfig->full_day_hours ?? 7) * 3600;
        $newHalfDaySeconds = ($workingHoursConfig->half_day_hours ?? 5) * 3600;

        $allRecords = collect();
        $userStatistics = []; // New array to store user statistics

        // Adjust end date if the selected month is the current month
        $endDate = ($month == Carbon::now()->month && $year == Carbon::now()->year) ? $today : $endOfMonth;

        foreach ($users as $user) {
            // Initialize user statistics
            $userStats = [
                'user_id' => $user->id,
                'user_name' => strtolower($user->name),
                'firstname' => $user->firstName . ' ' . $user->lastName,
                'comes_late_count' => 0,
                'absent_count' => 0,
                'leave_count' => 0,
                'leave_days_count' => 0,
                'half_day_count' => 0,
                'present_count' => 0,
                'week_off_count' => 0,
                'holiday_count' => 0,
                'left_early_count' => 0
            ];

            $inOutRecords = EmpInOut::where('user_id', $user->id)
                ->whereBetween('date', [$startOfMonth, $endDate])
                ->where('is_approved', 0)
                ->orderBy('in_time', 'asc')
                ->get()
                ->groupBy('date');

            $dates = [];
            $currentDate = Carbon::createFromDate($year, $month, 1);
            while ($currentDate->format('Y-m-d') <= $endDate) {
                $dates[] = $currentDate->format('Y-m-d');
                $currentDate->addDay();
            }

            foreach ($dates as $date) {
                $records = $inOutRecords->get($date, collect());

                $firstInTime = $records->isNotEmpty() ? $records->first()->in_time : null;
                $lastOutTime = $records->isNotEmpty() && $records->last()->out_time ? new DateTime($records->last()->out_time) : null;
                $totalDurationInSeconds = 0;
                $breakDurationInSeconds = 0;
                $breaks = 0;

                foreach ($records as $record) {
                    if ($record->out_time) {
                        $inTime = new DateTime($record->in_time);
                        $outTime = new DateTime($record->out_time);
                        $totalDurationInSeconds += $inTime->diff($outTime)->h * 3600 + $inTime->diff($outTime)->i * 60 + $inTime->diff($outTime)->s;
                    }
                }

                for ($i = 1; $i < count($records); $i++) {
                    $previousOutTime = new DateTime($records[$i - 1]->out_time);
                    $currentInTime = new DateTime($records[$i]->in_time);
                    $breakDurationInSeconds += $previousOutTime->diff($currentInTime)->h * 3600 + $previousOutTime->diff($currentInTime)->i * 60 + $previousOutTime->diff($currentInTime)->s;
                    $breaks++;
                }

                $totalDuration = $this->formatDuration($totalDurationInSeconds);
                $breakDuration = $this->formatDuration($breakDurationInSeconds);

                if (strtotime($date) < strtotime($effectiveDate)) {
                    $fullDaySeconds = $oldFullDaySeconds;
                    $halfDaySeconds = $oldHalfDaySeconds;
                } else {
                    $fullDaySeconds = $newFullDaySeconds;
                    $halfDaySeconds = $newHalfDaySeconds;
                }

                // Status logic
                if (Carbon::parse($date)->isWeekend()) {
                    $status = 'Week Off';
                    $userStats['week_off_count']++;
                } elseif (HolidayLeaves::where('date', $date)->exists()) {
                    $status = 'Holiday';
                    $userStats['holiday_count']++;
                } elseif ($totalDurationInSeconds >= $fullDaySeconds) {
                    $status = 'Present';
                    $userStats['present_count']++;
                } elseif ($totalDurationInSeconds >= $halfDaySeconds) {
                    $status = 'Half day';
                    $userStats['half_day_count']++;
                } elseif ($totalDurationInSeconds > 0 && $totalDurationInSeconds < $halfDaySeconds) {
                    $status = 'Left Early';
                    $userStats['left_early_count']++;
                } elseif ($totalDurationInSeconds == 0) {
                    // Check if user has approved leave for this date
                    if ($this->hasApprovedLeave($user->id, $date)) {
                        $status = 'Leave';
                        $userStats['leave_count']++;
                    } else {
                        $status = 'Absent';
                        // Apply weight based on day of week (Monday=1, Friday=5)
                        $dayOfWeek = Carbon::parse($date)->dayOfWeek;
                        $weight = ($dayOfWeek == 1 || $dayOfWeek == 5) ? 1.5 : 1.0; // Monday or Friday = 1.5, others = 1.0
                        $userStats['absent_count'] += $weight;
                    }
                }

                $lateThreshold = $workingHoursConfig->late_threshold_time ?? '10:30:00';
                if ($firstInTime !== null && isset($status) && !in_array($status, ['Absent', 'Leave', 'Week Off', 'Holiday'])) {
                    if ($firstInTime > $lateThreshold) {
                        $status = 'Comes Late';
                        $userStats['comes_late_count']++;
                        // Adjust other counts since this overrides the previous status
                        if ($totalDurationInSeconds >= $fullDaySeconds) {
                            $userStats['present_count']--;
                        } elseif ($totalDurationInSeconds >= $halfDaySeconds) {
                            $userStats['half_day_count']--;
                        } elseif ($totalDurationInSeconds > 0 && $totalDurationInSeconds < $halfDaySeconds) {
                            $userStats['left_early_count']--;
                        }
                    }
                }

                $allRecords->push([
                    'user_id' => $user->id,
                    'user_name' => strtolower($user->name),
                    'firstname' => $user->firstName . ' ' . $user->lastName,
                    'month' => Carbon::createFromDate($year, $month, 1)->format('F Y'),
                    'status' => $status,
                    'first_in_time' => $firstInTime ? (new DateTime($firstInTime))->format('h:i:s A') : '--',
                    'last_out_time' => $lastOutTime ? $lastOutTime->format('h:i:s A') : '--',
                    'total_duration' => $totalDuration,
                    'break_duration' => $breakDuration,
                    'breaks' => $breaks,
                    'date' => Carbon::parse($date)->format('d-m-Y'),
                ]);
            }

            // Calculate total leave days from LeaveTicket records
            $userStats['leave_days_count'] = $this->getTotalLeaveDays($user->id, $month, $year);

            // Add user statistics to the array
            $userStatistics[] = $userStats;
        }

        $sortedRecords = $allRecords->sortByDesc('date');

        $this->response['status'] = true;
        $this->response['data'] = $sortedRecords->values()->all();
        $this->response['user_statistics'] = $userStatistics; // Add statistics to response
        return response()->json($this->response, 200);
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage(); 
        return response()->json($this->response, 500);
    }
}

    // public function getAllUserMonthlyReport($month, $year)
    // {
    //     try {
    //         $startOfMonth = Carbon::createFromDate($year, $month, 1)->startOfMonth()->format('Y-m-d');
    //         $endOfMonth = Carbon::createFromDate($year, $month, 1)->endOfMonth()->format('Y-m-d');
    //         $today = Carbon::now()->format('Y-m-d');
    //         $users = User::where('user_logged', 1)->get();
    //         $report = [];

    //         $workingHoursConfig = WorkingHours::first();
    //         $currentDate = Carbon::now()->format('Y-m-d');
    //         $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;

    //         $oldFullDaySeconds = ($workingHoursConfig->old_full_day_hours ?? 7) * 3600;
    //         $oldHalfDaySeconds = ($workingHoursConfig->old_half_day_hours ?? 5) * 3600;
    //         $newFullDaySeconds = ($workingHoursConfig->full_day_hours ?? 7) * 3600;
    //         $newHalfDaySeconds = ($workingHoursConfig->half_day_hours ?? 5) * 3600;

    //         $allRecords = collect();

    //         // Adjust end date if the selected month is the current month
    //         $endDate = ($month == Carbon::now()->month && $year == Carbon::now()->year) ? $today : $endOfMonth;

    //         foreach ($users as $user) {
    //             $inOutRecords = EmpInOut::where('user_id', $user->id)
    //                 ->whereBetween('date', [$startOfMonth, $endDate])
    //                 ->where('is_approved', 0)
    //                 ->orderBy('in_time', 'asc')
    //                 ->get()
    //                 ->groupBy('date');

    //             $dates = [];
    //             $currentDate = Carbon::createFromDate($year, $month, 1);
    //             while ($currentDate->format('Y-m-d') <= $endDate) {
    //                 $dates[] = $currentDate->format('Y-m-d');
    //                 $currentDate->addDay();
    //             }

    //             foreach ($dates as $date) {
    //                 $records = $inOutRecords->get($date, collect());

    //                 $firstInTime = $records->isNotEmpty() ? $records->first()->in_time : null;
    //                 $lastOutTime = $records->isNotEmpty() && $records->last()->out_time ? new DateTime($records->last()->out_time) : null;
    //                 $totalDurationInSeconds = 0;
    //                 $breakDurationInSeconds = 0;
    //                 $breaks = 0;

    //                 foreach ($records as $record) {
    //                     if ($record->out_time) {
    //                         $inTime = new DateTime($record->in_time);
    //                         $outTime = new DateTime($record->out_time);
    //                         $totalDurationInSeconds += $inTime->diff($outTime)->h * 3600 + $inTime->diff($outTime)->i * 60 + $inTime->diff($outTime)->s;
    //                     }
    //                 }

    //                 for ($i = 1; $i < count($records); $i++) {
    //                     $previousOutTime = new DateTime($records[$i - 1]->out_time);
    //                     $currentInTime = new DateTime($records[$i]->in_time);
    //                     $breakDurationInSeconds += $previousOutTime->diff($currentInTime)->h * 3600 + $previousOutTime->diff($currentInTime)->i * 60 + $previousOutTime->diff($currentInTime)->s;
    //                     $breaks++;
    //                 }

    //                 $totalDuration = $this->formatDuration($totalDurationInSeconds);
    //                 $breakDuration = $this->formatDuration($breakDurationInSeconds);

    //                 if (strtotime($date) < strtotime($effectiveDate)) {
    //                     $fullDaySeconds = $oldFullDaySeconds;
    //                     $halfDaySeconds = $oldHalfDaySeconds;
    //                 } else {
    //                     $fullDaySeconds = $newFullDaySeconds;
    //                     $halfDaySeconds = $newHalfDaySeconds;
    //                 }

    //                 // Status logic
    //                 if (Carbon::parse($date)->isWeekend()) {
    //                     $status = 'Week Off';
    //                 } elseif (HolidayLeaves::where('date', $date)->exists()) {
    //                     $status = 'Holiday';
    //                 } elseif ($totalDurationInSeconds >= $fullDaySeconds) {
    //                     $status = 'Present';
    //                 } elseif ($totalDurationInSeconds >= $halfDaySeconds) {
    //                     $status = 'Half day';
    //                 } elseif ($totalDurationInSeconds > 0 && $totalDurationInSeconds < $halfDaySeconds) {
    //                     $status = 'Left Early';
    //                 } elseif ($totalDurationInSeconds == 0) {
    //                     $status = 'Absent';
    //                 }

    //                 $lateThreshold = $workingHoursConfig->late_threshold_time ?? '10:30:00';
    //                 if ($firstInTime !== null && isset($status) && !in_array($status, ['Absent', 'Leave', 'Week Off', 'Holiday'])) {
    //                     if ($firstInTime > $lateThreshold) {
    //                         $status = 'Comes Late';
    //                     }
    //                 }

    //                 $allRecords->push([
    //                     'user_id' => $user->id,
    //                     'user_name' => strtolower($user->name),
    //                     'firstname' => $user->firstName . ' ' . $user->lastName,
    //                     'month' => Carbon::createFromDate($year, $month, 1)->format('F Y'),
    //                     'status' => $status,
    //                     'first_in_time' => $firstInTime ? (new DateTime($firstInTime))->format('h:i:s A') : '--',
    //                     'last_out_time' => $lastOutTime ? $lastOutTime->format('h:i:s A') : '--',
    //                     'total_duration' => $totalDuration,
    //                     'break_duration' => $breakDuration,
    //                     'breaks' => $breaks,
    //                     'date' => Carbon::parse($date)->format('d-m-Y'),
    //                 ]);
    //             }
    //         }

    //         $sortedRecords = $allRecords->sortByDesc('date');

    //         $this->response['status'] = true;
    //         $this->response['data'] = $sortedRecords->values()->all();
    //         return response()->json($this->response, 200);
    //     } catch (Exception $e) {
    //         $this->response['status'] = false;
    //         $this->response['message'] = $e->getMessage(); 
    //         return response()->json($this->response, 500);
    //     }
    // }
    


    public function getUserReportByDateRange($userId, $dateRange)
    {
        try {
            $user = User::find($userId);
            if (!$user) {
                return response()->json(['message' => 'User not found'], 404);
            }
    
            $report = [];
            $workingHoursConfig = WorkingHours::first();
            $currentDate = Carbon::now()->format('Y-m-d');
            $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;
    
            $oldFullDaySeconds = ($workingHoursConfig->old_full_day_hours ?? 7) * 3600;
            $oldHalfDaySeconds = ($workingHoursConfig->old_half_day_hours ?? 5) * 3600;
            $newFullDaySeconds = ($workingHoursConfig->full_day_hours ?? 7) * 3600;
            $newHalfDaySeconds = ($workingHoursConfig->half_day_hours ?? 5) * 3600;
    
            $query = EmpInOut::where('user_id', $user->id);
    
            switch ($dateRange) {
                case 'today':
                    $startDate = Carbon::today();
                    $endDate = Carbon::today();
                    break;
                case 'last7days':
                    $startDate = Carbon::now()->subDays(7);
                    $endDate = Carbon::now();
                    break;
                case 'last30days':
                    $startDate = Carbon::now()->subDays(30);
                    $endDate = Carbon::now();
                    break;
                default:
                    return response()->json(['message' => 'Invalid date range'], 400);
            }
    
            // Initialize user statistics
            $userStatistics = [
                'user_id' => $user->id,
                'user_name' => strtolower($user->name),
                'firstname' => $user->firstName . ' ' . $user->lastName,
                'comes_late_count' => 0,
                'absent_count' => 0,
                'leave_count' => 0,
                'leave_days_count' => 0,
                'half_day_count' => 0,
                'present_count' => 0,
                'week_off_count' => 0,
                'holiday_count' => 0,
                'left_early_count' => 0
            ];
    
            $inOutRecords = $query->whereBetween('date', [$startDate, $endDate])
                ->orderBy('in_time', 'asc')
                ->where('is_approved', 0)
                ->get()
                ->groupBy('date');
    
            $dates = [];
            $currentDate = $startDate->copy();
            while ($currentDate->lte($endDate)) {
                $dates[] = $currentDate->format('Y-m-d');
                $currentDate->addDay();
            }
    
            foreach ($dates as $date) {
                $records = $inOutRecords->get($date, collect());
    
                $firstInTime = $records->isNotEmpty() ? new DateTime($records->first()->in_time) : null;
                $lastOutTime = $records->isNotEmpty() && $records->last()->out_time ? new DateTime($records->last()->out_time) : null;
                $totalDurationInSeconds = 0;
                $breakDurationInSeconds = 0;
                $breaks = 0;
    
                foreach ($records as $record) {
                    if ($record->out_time) {
                        $inTime = new DateTime($record->in_time);
                        $outTime = new DateTime($record->out_time);
                        $totalDurationInSeconds += $inTime->diff($outTime)->h * 3600 + $inTime->diff($outTime)->i * 60 + $inTime->diff($outTime)->s;
                    }
                }
    
                for ($i = 1; $i < count($records); $i++) {
                    $previousOutTime = new DateTime($records[$i - 1]->out_time);
                    $currentInTime = new DateTime($records[$i]->in_time);
                    $breakDurationInSeconds += $previousOutTime->diff($currentInTime)->h * 3600 + $previousOutTime->diff($currentInTime)->i * 60 + $previousOutTime->diff($currentInTime)->s;
                    $breaks++;
                }
    
                $totalDuration = $this->formatDuration($totalDurationInSeconds);
                $breakDuration = $this->formatDuration($breakDurationInSeconds);
    
                if (strtotime($date) < strtotime($effectiveDate)) {
                    $fullDaySeconds = $oldFullDaySeconds;
                    $halfDaySeconds = $oldHalfDaySeconds;
                } else {
                    $fullDaySeconds = $newFullDaySeconds;
                    $halfDaySeconds = $newHalfDaySeconds;
                }
    
                // Status logic
                if (Carbon::parse($date)->isWeekend()) {
                    $status = 'Week Off';
                    $userStatistics['week_off_count']++;
                } elseif (HolidayLeaves::where('date', $date)->exists()) {
                    $status = 'Holiday';
                    $userStatistics['holiday_count']++;
                } elseif ($totalDurationInSeconds >= $fullDaySeconds) {
                    $status = 'Present';
                    $userStatistics['present_count']++;
                } elseif ($totalDurationInSeconds >= $halfDaySeconds) {
                    $status = 'Half day';
                    $userStatistics['half_day_count']++;
                } elseif ($totalDurationInSeconds > 0 && $totalDurationInSeconds < $halfDaySeconds) {
                    $status = 'Left Early';
                    $userStatistics['left_early_count']++;
                } elseif ($totalDurationInSeconds == 0) {
                    // Check if user has approved leave for this date
                    if ($this->hasApprovedLeave($user->id, $date)) {
                        $status = 'Leave';
                        $userStatistics['leave_count']++;
                    } else {
                        $status = 'Absent';
                        // Apply weight based on day of week (Monday=1, Friday=5)
                        $dayOfWeek = Carbon::parse($date)->dayOfWeek;
                        $weight = ($dayOfWeek == 1 || $dayOfWeek == 5) ? 1.5 : 1.0; // Monday or Friday = 1.5, others = 1.0
                        $userStatistics['absent_count'] += $weight;
                    }
                }

                $lateThreshold = $workingHoursConfig->late_threshold_time ?? '10:30:00';
                if ($firstInTime !== null && isset($status) && !in_array($status, ['Absent', 'Leave', 'Week Off', 'Holiday'])) {
                    if ($firstInTime->format('H:i:s') > $lateThreshold) {
                        $status = 'Comes Late';
                        $userStatistics['comes_late_count']++;
                        // Adjust other counts since this overrides the previous status
                        if ($totalDurationInSeconds >= $fullDaySeconds) {
                            $userStatistics['present_count']--;
                        } elseif ($totalDurationInSeconds >= $halfDaySeconds) {
                            $userStatistics['half_day_count']--;
                        } elseif ($totalDurationInSeconds > 0 && $totalDurationInSeconds < $halfDaySeconds) {
                            $userStatistics['left_early_count']--;
                        }
                    }
                }
    
                $report[] = [
                    'user_id' => $user->id,
                    'user_name' => strtolower($user->name),
                    'firstname' => $user->firstName . ' ' . $user->lastName,
                    'status' => $status,
                    'first_in_time' => $firstInTime ? $firstInTime->format('h:i:s A') : '--',
                    'last_out_time' => $lastOutTime ? $lastOutTime->format('h:i:s A') : '--',
                    'total_duration' => $totalDuration,
                    'break_duration' => $breakDuration,
                    'breaks' => $breaks,
                    'date' => Carbon::parse($date)->format('d-m-Y'),
                ];
            }
    
            usort($report, function ($a, $b) {
                return strtotime($b['date']) - strtotime($a['date']);
            });
    
            // Add total leave days count from LeaveTicket records for the date range
            $userStatistics['leave_days_count'] = $this->getTotalLeaveDaysForDateRange($user->id, $startDate->format('Y-m-d'), $endDate->format('Y-m-d'));
    
            $this->response['status'] = true;
            $this->response['data'] = $report;
            $this->response['user_statistics'] = $userStatistics; // Add statistics to response
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage(); 
            return response()->json($this->response, 500);
        }
    }

    public function getUserReportByDateRangefrom($userId, $startDay, $startMonth, $startYear, $endDay, $endMonth, $endYear)
    {
        try {
            $user = User::find($userId);
            if (!$user) {
                return response()->json(['message' => 'User not found'], 404);
            }
    
            $report = [];
            $workingHoursConfig = WorkingHours::first();
            $currentDate = Carbon::now()->format('Y-m-d');
            $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;
    
            $oldFullDaySeconds = ($workingHoursConfig->old_full_day_hours ?? 7) * 3600;
            $oldHalfDaySeconds = ($workingHoursConfig->old_half_day_hours ?? 5) * 3600;
            $newFullDaySeconds = ($workingHoursConfig->full_day_hours ?? 7) * 3600;
            $newHalfDaySeconds = ($workingHoursConfig->half_day_hours ?? 5) * 3600;
    
            $startDate = Carbon::createFromDate($startYear, $startMonth, $startDay)->startOfDay();
            $endDate = Carbon::createFromDate($endYear, $endMonth, $endDay)->endOfDay();
    
            // Initialize user statistics
            $userStatistics = [
                'user_id' => $user->id,
                'user_name' => strtolower($user->name),
                'firstname' => $user->firstName . ' ' . $user->lastName,
                'comes_late_count' => 0,
                'absent_count' => 0,
                'leave_count' => 0,
                'leave_days_count' => 0,
                'half_day_count' => 0,
                'present_count' => 0,
                'week_off_count' => 0,
                'holiday_count' => 0,
                'left_early_count' => 0
            ];
    
            $inOutRecords = EmpInOut::where('user_id', $user->id)
                ->whereBetween('date', [$startDate, $endDate])
                ->orderBy('in_time', 'asc')
                ->where('is_approved', 0)
                ->get()
                ->groupBy('date');
    
            $dates = [];
            $currentDate = $startDate->copy();
            while ($currentDate->lte($endDate)) {
                $dates[] = $currentDate->format('Y-m-d');
                $currentDate->addDay();
            }
    
            foreach ($dates as $date) {
                $records = $inOutRecords->get($date, collect());
    
                $firstInTime = $records->isNotEmpty() ? new DateTime($records->first()->in_time) : null;
                $lastOutTime = $records->isNotEmpty() && $records->last()->out_time ? new DateTime($records->last()->out_time) : null;
                $totalDurationInSeconds = 0;
                $breakDurationInSeconds = 0;
                $breaks = 0;
    
                foreach ($records as $record) {
                    if ($record->out_time) {
                        $inTime = new DateTime($record->in_time);
                        $outTime = new DateTime($record->out_time);
                        $totalDurationInSeconds += $inTime->diff($outTime)->h * 3600 + $inTime->diff($outTime)->i * 60 + $inTime->diff($outTime)->s;
                    }
                }
    
                for ($i = 1; $i < count($records); $i++) {
                    $previousOutTime = new DateTime($records[$i - 1]->out_time);
                    $currentInTime = new DateTime($records[$i]->in_time);
                    $breakDurationInSeconds += $previousOutTime->diff($currentInTime)->h * 3600 + $previousOutTime->diff($currentInTime)->i * 60 + $previousOutTime->diff($currentInTime)->s;
                    $breaks++;
                }
    
                $totalDuration = $this->formatDuration($totalDurationInSeconds);
                $breakDuration = $this->formatDuration($breakDurationInSeconds);
    
                if (strtotime($date) < strtotime($effectiveDate)) {
                    $fullDaySeconds = $oldFullDaySeconds;
                    $halfDaySeconds = $oldHalfDaySeconds;
                } else {
                    $fullDaySeconds = $newFullDaySeconds;
                    $halfDaySeconds = $newHalfDaySeconds;
                }
    
                // Status logic
                if (Carbon::parse($date)->isWeekend()) {
                    $status = 'Week Off';
                    $userStatistics['week_off_count']++;
                } elseif (HolidayLeaves::where('date', $date)->exists()) {
                    $status = 'Holiday';
                    $userStatistics['holiday_count']++;
                } elseif ($totalDurationInSeconds >= $fullDaySeconds) {
                    $status = 'Present';
                    $userStatistics['present_count']++;
                } elseif ($totalDurationInSeconds >= $halfDaySeconds) {
                    $status = 'Half day';
                    $userStatistics['half_day_count']++;
                } elseif ($totalDurationInSeconds > 0 && $totalDurationInSeconds < $halfDaySeconds) {
                    $status = 'Left Early';
                    $userStatistics['left_early_count']++;
                } elseif ($totalDurationInSeconds == 0) {
                    // Check if user has approved leave for this date
                    if ($this->hasApprovedLeave($user->id, $date)) {
                        $status = 'Leave';
                        $userStatistics['leave_count']++;
                    } else {
                        $status = 'Absent';
                        // Apply weight based on day of week (Monday=1, Friday=5)
                        $dayOfWeek = Carbon::parse($date)->dayOfWeek;
                        $weight = ($dayOfWeek == 1 || $dayOfWeek == 5) ? 1.5 : 1.0; // Monday or Friday = 1.5, others = 1.0
                        $userStatistics['absent_count'] += $weight;
                    }
                }

                $lateThreshold = $workingHoursConfig->late_threshold_time ?? '10:30:00';
                if ($firstInTime !== null && isset($status) && !in_array($status, ['Absent', 'Leave', 'Week Off', 'Holiday'])) {
                    if ($firstInTime->format('H:i:s') > $lateThreshold) {
                        $status = 'Comes Late';
                        $userStatistics['comes_late_count']++;
                        // Adjust other counts since this overrides the previous status
                        if ($totalDurationInSeconds >= $fullDaySeconds) {
                            $userStatistics['present_count']--;
                        } elseif ($totalDurationInSeconds >= $halfDaySeconds) {
                            $userStatistics['half_day_count']--;
                        } elseif ($totalDurationInSeconds > 0 && $totalDurationInSeconds < $halfDaySeconds) {
                            $userStatistics['left_early_count']--;
                        }
                    }
                }
    
                $report[] = [
                    'user_id' => $user->id,
                    'user_name' => strtolower($user->name),
                    'firstname' => $user->firstName . ' ' . $user->lastName,
                    'status' => $status,
                    'first_in_time' => $firstInTime ? $firstInTime->format('h:i:s A') : '--',
                    'last_out_time' => $lastOutTime ? $lastOutTime->format('h:i:s A') : '--',
                    'total_duration' => $totalDuration,
                    'break_duration' => $breakDuration,
                    'breaks' => $breaks,
                    'date' => Carbon::parse($date)->format('d-m-Y'),
                ];
            }
                usort($report, function ($a, $b) {
                return strtotime($b['date']) - strtotime($a['date']);
            });
    
            // Add total leave days count from LeaveTicket records for the date range
            $userStatistics['leave_days_count'] = $this->getTotalLeaveDaysForDateRange($user->id, $startDate->format('Y-m-d'), $endDate->format('Y-m-d'));
    
            $this->response['status'] = true;
            $this->response['data'] = $report;
            $this->response['user_statistics'] = $userStatistics; // Add statistics to response
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage(); 
            return response()->json($this->response, 500);
        }
    }

    public function forceDeleteEmpInOut($id)
    {
        $this->response['status'] = false;
        try {
            $empInOut = EmpInOut::withTrashed()->find($id);
    
            if (!$empInOut) {
                $this->response['message'] = Lang::get('messages.404');
                return response()->json($this->response, 404);
            }
            $empInOut->forceDelete();
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    public function calculateWorkingHours()
    {
        if (php_sapi_name() == 'cli') {
            $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        }

        $success = 0;
        $failed = 0;

        $empInOutRows = EmpInOut::whereDate('created_at', Carbon::today())
            ->where('out_time', '<>', null)
            ->orderBy('created_at', 'asc')
            ->where('is_approved', 0)
            ->get()
            ->groupBy('user_id')
            ->toArray();

        foreach ($empInOutRows as $user_id => $empInOutRow) {
            $totalSeconds = 0;
            $workingHoursConfig = WorkingHours::first();
            $currentDate = Carbon::now()->format('Y-m-d');
            $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;

            if ($currentDate < $effectiveDate) {
                $fullDayHours = $workingHoursConfig->old_full_day_hours ?? 7;
                $halfDayHours = $workingHoursConfig->old_half_day_hours ?? 5;
            } else {
                $fullDayHours = $workingHoursConfig->full_day_hours ?? 7;
                $halfDayHours = $workingHoursConfig->half_day_hours ?? 5;
            }

            foreach ($empInOutRow as $key => $singleInOut) {
                $inTime = strtotime($singleInOut['in_time']);
                $outTime = strtotime($singleInOut['out_time']);
                $elapsed = $outTime - $inTime;
                $totalSeconds += $elapsed;
            }

            $hours = floor($totalSeconds / 3600);
            $minutes = floor(($totalSeconds % 3600) / 60);
            $seconds = $totalSeconds % 60;
            $formattedTime = sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);

            $empDailyHrs = EmpDailyHrs::create([
                'user_id' => $user_id,
                'working_hrs' => $formattedTime,
                'date' => date('Y-m-d'),
            ]);

            if (isset($empDailyHrs) && $empDailyHrs !== false) {
                $success++;
            } else {
                $failed++;
            }

            $leaveType = $hours < $halfDayHours ? 'full-leave' : ($hours < $fullDayHours ? 'half-leave' : null);

            if ($leaveType) {
                EmployeeLeaves::create([
                    'user_id' => $user_id,
                    'leaveType' => $leaveType,
                    'leaveTime' => false,
                ]);
            }
        }

        CronLogs::createLog(['crone_name' => 'calculate:workingHours', 'crone_status' => ($failed > 0) ? false : true]);

        if ($failed > 0) {
            return response()->json([
                'status' => false,
                'message' => 'Failed to calculate working hours for some employees.',
            ], 500);
        }

        return response()->json([
            'status' => true,
            'message' => 'Working hours calculated successfully for all employees.',
        ], 200);
    }

    // public function getWorkingDurationemployee($month, $year)
    // {
    //     $this->response['status'] = false;
    //     try {
    //         if (Auth::user() === null) {
    //             $this->response['message'] = Lang::get('messages.401');
    //             return response()->json($this->response, 401);
    //         }
    
    //         $workingHoursConfig = WorkingHours::first();
    //         $currentDate = Carbon::now()->format('Y-m-d');
    //         $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;
    
    //         $oldFullDaySeconds = ($workingHoursConfig->old_full_day_hours ?? 7) * 3600;
    //         $oldHalfDaySeconds = ($workingHoursConfig->old_half_day_hours ?? 5) * 3600;
    //         $newFullDaySeconds = ($workingHoursConfig->full_day_hours ?? 7) * 3600;
    //         $newHalfDaySeconds = ($workingHoursConfig->half_day_hours ?? 5) * 3600;
    
    //         $user = Auth::user();
    //         $assignedUserIds = is_string($user->assigned_users) ? json_decode($user->assigned_users, true) : $user->assigned_users;
    //         $assignedUserIds = is_array($assignedUserIds) ? $assignedUserIds : [];
    
    //         $userIds = array_merge([$user->id], $assignedUserIds);
    
    //         $responseData = [];
    
    //         foreach ($userIds as $userId) {
    //             $workingHrsResultData = $this->empWorkingDays->empWorkingDays($userId, $month, $year);
    //             $scheduleTimeSeconds = [];
    
    //             foreach ($workingHrsResultData as $resultData) {
    //                 $date = $resultData->date;
    //                 if (!isset($scheduleTimeSeconds[$date])) {
    //                     $scheduleTimeSeconds[$date] = 0;
    //                 }
    
    //                 // $scheduleTimeSeconds[$date] += is_numeric($resultData->duration) ? $resultData->duration : 0;
    //             }
    
    //             uksort($scheduleTimeSeconds, function ($a, $b) {
    //                 return strtotime($b) - strtotime($a);
    //             });
    
    //             foreach ($scheduleTimeSeconds as $date => $totalSeconds) {
    //                 $formattedDate = date('d-m-Y', strtotime($date));
    
    //                 $totalDurationInSeconds = 0;
    //                 foreach ($workingHrsResultData as $record) {
    //                     if ($record->date == $date && $record->out_time) {
    //                         $inTime = new DateTime($record->in_time);
    //                         $outTime = new DateTime($record->out_time);
    //                         $totalDurationInSeconds += $inTime->diff($outTime)->h * 3600 + $inTime->diff($outTime)->i * 60 + $inTime->diff($outTime)->s;
    //                     }
    //                 }
    
    //                 $totalDuration = $this->formatDuration($totalDurationInSeconds);
    
    //                 if (strtotime($date) < strtotime($effectiveDate)) {
    //                     $fullDaySeconds = $oldFullDaySeconds;
    //                     $halfDaySeconds = $oldHalfDaySeconds;
    //                 } else {
    //                     $fullDaySeconds = $newFullDaySeconds;
    //                     $halfDaySeconds = $newHalfDaySeconds;
    //                 }
    
    //                 $userRecord = User::find($userId);
    //                 $responseArr = [
    //                     'userId' => $userId,
    //                     'name' => $userRecord->name,
    //                     'firstName' => $userRecord->firstName . ' ' . $userRecord->lastName,
    //                     'date' => $formattedDate,
    //                     'hours' => $totalDuration,
    //                     'attendance' => ($totalDurationInSeconds > 0) ? 'Present' : 'Absent',
    //                     'dayType' => ($totalDurationInSeconds >= $fullDaySeconds) ? 'Full-day' :
    //                     (($totalDurationInSeconds >= $halfDaySeconds) ? 'Half-day' : 'Left Early'),
    //                 ];
    //                 array_push($responseData, $responseArr);
    //             }
    //         }
    
    //         $this->response['status'] = true;
    //         $this->response['message'] = Lang::get('messages.200');
    //         $this->response['data'] = $responseData;
    //         return response()->json($this->response, 200);
    //     } catch (Exception $e) {
    //         $this->response['status'] = false;
    //         $this->response['message'] = $e->getMessage();
    //     }
    //     return response()->json($this->response, 500);
    // }

    public function getWorkingDurationemployee($month, $year)
    {
        $this->response['status'] = false;
        try {
            if (Auth::user() === null) {
                $this->response['message'] = Lang::get('messages.401');
                return response()->json($this->response, 401);
            }
    
            $workingHoursConfig = WorkingHours::first();
            $currentDate = Carbon::now()->format('Y-m-d');
            $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;
    
            $oldFullDaySeconds = ($workingHoursConfig->old_full_day_hours ?? 7) * 3600;
            $oldHalfDaySeconds = ($workingHoursConfig->old_half_day_hours ?? 5) * 3600;
            $newFullDaySeconds = ($workingHoursConfig->full_day_hours ?? 7) * 3600;
            $newHalfDaySeconds = ($workingHoursConfig->half_day_hours ?? 5) * 3600;
    
            $user = Auth::user();
            $assignedUserIds = is_string($user->assigned_users) ? json_decode($user->assigned_users, true) : $user->assigned_users;
            $assignedUserIds = is_array($assignedUserIds) ? $assignedUserIds : [];
    
            $userIds = array_merge([$user->id], $assignedUserIds);
    
            $responseData = [];
    
            foreach ($userIds as $userId) {
                $workingHrsResultData = $this->empWorkingDays->empWorkingDays($userId, $month, $year)
                    ->where('is_approved', 0); 
    
                $scheduleTimeSeconds = [];
    
                foreach ($workingHrsResultData as $resultData) {
                    $date = $resultData->date;
                    if (!isset($scheduleTimeSeconds[$date])) {
                        $scheduleTimeSeconds[$date] = 0;
                    }
                    // $scheduleTimeSeconds[$date] += is_numeric($resultData->duration) ? $resultData->duration : 0;
                }
    
                uksort($scheduleTimeSeconds, function ($a, $b) {
                    return strtotime($b) - strtotime($a);
                });
    
                foreach ($scheduleTimeSeconds as $date => $totalSeconds) {
                    $dateObj = DateTime::createFromFormat('Y-m-d', $date);
                    if (!$dateObj || (int)$dateObj->format('m') != (int)$month || (int)$dateObj->format('Y') != (int)$year) {
                        continue;
                    }
                    $formattedDate = $dateObj->format('d-m-Y');
    
                    $totalDurationInSeconds = 0;
                    $firstInTime = null;
                    foreach ($workingHrsResultData as $record) {
                        if ($record->date == $date && $record->out_time) {
                            $inTime = new DateTime($record->in_time);
                            $outTime = new DateTime($record->out_time);
                            $totalDurationInSeconds += $inTime->diff($outTime)->h * 3600 + $inTime->diff($outTime)->i * 60 + $inTime->diff($outTime)->s;
                        }
                        if ($record->date == $date && $record->in_time && ($firstInTime === null || $record->in_time < $firstInTime)) {
                            $firstInTime = $record->in_time;
                        }
                    }
    
                    $totalDuration = $this->formatDuration($totalDurationInSeconds);
    
                    if (strtotime($date) < strtotime($effectiveDate)) {
                        $fullDaySeconds = $oldFullDaySeconds; 
                        $halfDaySeconds = $oldHalfDaySeconds;
                    } else {
                        $fullDaySeconds = $newFullDaySeconds;
                        $halfDaySeconds = $newHalfDaySeconds;
                    }
    
                    $attendance = ($totalDurationInSeconds > 0) ? 'Present' : 'Absent';
                    $dayType = ($totalDurationInSeconds >= $fullDaySeconds) ? 'Full-day' :
                        (($totalDurationInSeconds >= $halfDaySeconds) ? 'Half-day' : 'Left Early');
    
                   
                        $lateThreshold = $workingHoursConfig->late_threshold_time ?? '10:30:00';
                        if ($firstInTime !== null) {
                            if ($firstInTime > $lateThreshold) {
                                $attendance = 'Comes Late';
                            } else if ($totalDurationInSeconds > 0) {
                                $attendance = 'Present';
                            }
                        }
    
                    $userRecord = User::find($userId);
                    $responseArr = [
                        'userId' => $userId,
                        'name' => $userRecord->name,
                        'firstName' => $userRecord->firstName . ' ' . $userRecord->lastName,
                        'date' => $formattedDate,
                        'hours' => $totalDuration,
                        'attendance' => $attendance,
                        'dayType' => $dayType,
                    ];
                    array_push($responseData, $responseArr);
                }
            }
    
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $responseData;
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
        }
        return response()->json($this->response, 500);
    }

    // public function getAllUsersWorkingDurationadmin($month, $year)
    // {
    //     $this->response['status'] = false;
    //     try {
    //         // Fetch only users with user_logged field set to 1
    //         $allUsers = $this->user->where('user_logged', 1)->get();
    //         $allUsersData = [];
    
    //         $workingHoursConfig = WorkingHours::first();
    //         $currentDate = Carbon::now()->format('Y-m-d');
    //         $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;
    
    //         $oldFullDaySeconds = ($workingHoursConfig->old_full_day_hours ?? 7) * 3600;
    //         $oldHalfDaySeconds = ($workingHoursConfig->old_half_day_hours ?? 5) * 3600;
    //         $newFullDaySeconds = ($workingHoursConfig->full_day_hours ?? 7) * 3600;
    //         $newHalfDaySeconds = ($workingHoursConfig->half_day_hours ?? 5) * 3600;
    
    //         foreach ($allUsers as $user) {
    //             $workingHrsResultData = $this->empWorkingDays->empWorkingDays($user->id, $month, $year);
    
    //             $scheduleTimeSeconds = [];
    //             foreach ($workingHrsResultData as $resultData) {
    //                 $date = $resultData->date;
    //                 if (!isset($scheduleTimeSeconds[$date])) {
    //                     $scheduleTimeSeconds[$date] = 0;
    //                 }
    
    //                 // $scheduleTimeSeconds[$date] += is_numeric($resultData->duration) ? $resultData->duration : 0;
    //             }
    
    //             $responseData = [];
    //             uksort($scheduleTimeSeconds, function ($a, $b) {
    //                 return strtotime($b) - strtotime($a);
    //             });
    
    //             foreach ($scheduleTimeSeconds as $date => $totalSeconds) {
    //                 $formattedDate = date('d-m-Y', strtotime($date));
    
    //                 $totalDurationInSeconds = 0;
    //                 foreach ($workingHrsResultData as $record) {
    //                     if ($record->date == $date && $record->out_time) {
    //                         $inTime = new DateTime($record->in_time);
    //                         $outTime = new DateTime($record->out_time);
    //                         $totalDurationInSeconds += $inTime->diff($outTime)->h * 3600 + $inTime->diff($outTime)->i * 60 + $inTime->diff($outTime)->s;
    //                     }
    //                 }
    
    //                 $totalDuration = $this->formatDuration($totalDurationInSeconds);
    
    //                 // Determine which working hours to use based on the date
    //                 if (strtotime($date) < strtotime($effectiveDate)) {
    //                     $fullDaySeconds = $oldFullDaySeconds;
    //                     $halfDaySeconds = $oldHalfDaySeconds;
    //                 } else {
    //                     $fullDaySeconds = $newFullDaySeconds;
    //                     $halfDaySeconds = $newHalfDaySeconds;
    //                 }
    
    //                 $responseArr = [
    //                     'userId' => $user->id,
    //                     'name' => strtolower($user->name), 
    //                     'firstName' => $user->firstName . ' ' . $user->lastName,
    //                     'date' => $formattedDate,
    //                     'hours' => $totalDuration,
    //                     'attendance' => ($totalDurationInSeconds > 0) ? 'Present' : 'Absent',
    //                     'dayType' => ($totalDurationInSeconds >= $fullDaySeconds) ? 'Full-day' :
    //                     (($totalDurationInSeconds >= $halfDaySeconds) ? 'Half-day' : 'Left Early'),
    //                 ];
    //                 array_push($responseData, $responseArr);
    //             }
    
    //             if (!empty($responseData)) {
    //                 $allUsersData = array_merge($allUsersData, $responseData);
    //             }
    //         }
    
    //         usort($allUsersData, function ($a, $b) {
    //             return strtotime($b['date']) - strtotime($a['date']);
    //         });
    
    //         if (!empty($allUsersData)) {
    //             $this->response['status'] = true;
    //             $this->response['message'] = Lang::get('messages.200');
    //             $this->response['data'] = $allUsersData;
    //             return response()->json($this->response, 200);
    //         } else {
    //             $this->response['data'] = [];
    //             return response()->json($this->response, 200);
    //         }
    //     } catch (Exception $e) {
    //         $this->response['status'] = false;
    //         $this->response['message'] = $e->getMessage();
    //         return response()->json($this->response, 500);
    //     }
    // }

    public function getAllUsersWorkingDurationadmin($month, $year)
{
    $this->response['status'] = false;
    try {
        $allUsers = $this->user->where('user_logged', 1)->get();
        $allUsersData = [];

        $workingHoursConfig = WorkingHours::first();
        $currentDate = Carbon::now()->format('Y-m-d');
        $effectiveDate = $workingHoursConfig->effective_date ?? $currentDate;

        $oldFullDaySeconds = ($workingHoursConfig->old_full_day_hours ?? 7) * 3600;
        $oldHalfDaySeconds = ($workingHoursConfig->old_half_day_hours ?? 5) * 3600;
        $newFullDaySeconds = ($workingHoursConfig->full_day_hours ?? 7) * 3600;
        $newHalfDaySeconds = ($workingHoursConfig->half_day_hours ?? 5) * 3600;

        foreach ($allUsers as $user) {
            $workingHrsResultData = $this->empWorkingDays->empWorkingDays($user->id, $month, $year)
                ->where('is_approved', 0); // Filter for unapproved entries

            $scheduleTimeSeconds = [];
            foreach ($workingHrsResultData as $resultData) {
                $date = $resultData->date;
                if (!isset($scheduleTimeSeconds[$date])) {
                    $scheduleTimeSeconds[$date] = 0;
                }

                // $scheduleTimeSeconds[$date] += is_numeric($resultData->duration) ? $resultData->duration : 0;
            }

            $responseData = [];
            uksort($scheduleTimeSeconds, function ($a, $b) {
                return strtotime($b) - strtotime($a);
            });

            foreach ($scheduleTimeSeconds as $date => $totalSeconds) {
                $dateObj = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dateObj || (int)$dateObj->format('m') != (int)$month || (int)$dateObj->format('Y') != (int)$year) {
        continue;
    }
    $formattedDate = $dateObj->format('d-m-Y');

                $totalDurationInSeconds = 0;
                $firstInTime = null;
                foreach ($workingHrsResultData as $record) {
                    if ($record->date == $date && $record->out_time) {
                        $inTime = new DateTime($record->in_time);
                        $outTime = new DateTime($record->out_time);
                        $totalDurationInSeconds += $inTime->diff($outTime)->h * 3600 + $inTime->diff($outTime)->i * 60 + $inTime->diff($outTime)->s;
                    }
                      if ($record->date == $date && $record->in_time && ($firstInTime === null || $record->in_time < $firstInTime)) {
                        $firstInTime = $record->in_time;
                    }
                }

                $totalDuration = $this->formatDuration($totalDurationInSeconds);

                // Determine which working hours to use based on the date
                if (strtotime($date) < strtotime($effectiveDate)) {
                    $fullDaySeconds = $oldFullDaySeconds;
                    $halfDaySeconds = $oldHalfDaySeconds;
                } else {
                    $fullDaySeconds = $newFullDaySeconds;
                    $halfDaySeconds = $newHalfDaySeconds;
                }

                $attendance = ($totalDurationInSeconds > 0) ? 'Present' : 'Absent';
                $dayType = ($totalDurationInSeconds >= $fullDaySeconds) ? 'Full-day' :
                    (($totalDurationInSeconds >= $halfDaySeconds) ? 'Half-day' : 'Left Early');

               
                    $lateThreshold = $workingHoursConfig->late_threshold_time ?? '10:30:00';
                    if ($firstInTime !== null) {
                        if ($firstInTime > $lateThreshold) {
                            $attendance = 'Comes Late';
                        } else if ($totalDurationInSeconds > 0) {
                            $attendance = 'Present';
                        }
                    }

                $responseArr = [
                    'userId' => $user->id,
                    'name' => strtolower($user->name),
                    'firstName' => $user->firstName . ' ' . $user->lastName,
                    'date' => $formattedDate,
                    'hours' => $totalDuration,
                    'attendance' => $attendance,
                    'dayType' => $dayType,
                ];
                array_push($responseData, $responseArr);
            }

            if (!empty($responseData)) {
                $allUsersData = array_merge($allUsersData, $responseData);
            }
        }

        usort($allUsersData, function ($a, $b) {
            return strtotime($b['date']) - strtotime($a['date']);
        });

        if (!empty($allUsersData)) {
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $allUsersData;
            return response()->json($this->response, 200);
        } else {
            $this->response['data'] = [];
            return response()->json($this->response, 200);
        }
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}

public function remindUserToClock()
{
    $this->response['status'] = false;

    try {
        $currentDateTime = new DateTime();
        $currentDate = $currentDateTime->format('Y-m-d');
        $currentTime = $currentDateTime->format('H:i');

        $user = auth()->user();

        if (!$user) {
            $this->response['message'] = 'User not authenticated.';
            return response()->json($this->response, 401);
        }

        $doNotDisturbFrom = $user->do_not_disturb_from;
        $doNotDisturbTo = $user->do_not_disturb_to;

        if ($currentTime >= $doNotDisturbFrom && $currentTime <= $doNotDisturbTo) {
            $this->response['status'] = false;
            $this->response['message'] = "No reminders needed during do not disturb period.";
            return response()->json($this->response, 200);
        }


        $todayInEntry = EmpInOut::where('user_id', $user->id)
            ->where('date', $currentDate)
            ->whereNotNull('in_time')
            ->first();

        if (!$todayInEntry) {
            $this->response['status'] = true;
            $this->response['message'] = "Please clock in for today.";
            return response()->json($this->response, 200);
        } else {
            $lastOutEntry = EmpInOut::where('user_id', $user->id)
                ->where('date', $currentDate)
                ->whereNotNull('out_time')
                ->orderBy('out_time', 'desc')
                ->first();

            if ($lastOutEntry) {
                $outTime = new DateTime($lastOutEntry->out_time);
                $timeDifference = $outTime->diff($currentDateTime);

                $afterOutInEntry = EmpInOut::where('user_id', $user->id)
                    ->where('date', $currentDate)
                    ->where('in_time', '>', $lastOutEntry->out_time)
                    ->first();

                if ($timeDifference->i >= 5 && !$afterOutInEntry) {
                    $this->response['status'] = true;
                    $this->response['message'] = "Please clock in if you are starting work again.";
                    return response()->json($this->response, 200);
                }
            }
        }

        $this->response['status'] = false;
        $this->response['message'] = "No reminders needed.";
        return response()->json($this->response, 200);
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
    }

    return response()->json($this->response, 500);
}

public function setDoNotDisturbTimes(Request $request)
{
    try {
        $this->validate($request, [
            'do_not_disturb_from' => 'required',
            'do_not_disturb_to' => 'required',
        ]);

        $user = auth()->user();

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not authenticated.'], 401);
        }

        $user->do_not_disturb_from = $request->input('do_not_disturb_from');
        $user->do_not_disturb_to = $request->input('do_not_disturb_to');
        $user->save();

        return response()->json(['status' => true, 'message' => 'Do not disturb times updated successfully.'], 200);
    } catch (Exception $e) {
        return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
    }
}

public function getDoNotDisturbTimes()
{
    try {
        $user = auth()->user();

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not authenticated.'], 401);
        }

        $doNotDisturbFrom = $user->do_not_disturb_from ?? 'Not set';
        $doNotDisturbTo = $user->do_not_disturb_to ?? 'Not set';

        return response()->json([
            'status' => true,
            'message' => 'Do not disturb times fetched successfully.',
            'data' => [
                'do_not_disturb_from' => $doNotDisturbFrom,
                'do_not_disturb_to' => $doNotDisturbTo,
            ],
        ], 200);
    } catch (Exception $e) {
        return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
    }
}


    public function getFrequentLatecomers(Request $request)
    {
        try {
            $month = $request->input('month');
            $year = $request->input('year');
            
            if (!$month || !$year) {
                $month = Carbon::now()->month;
                $year = Carbon::now()->year;
            }

            $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
            $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();
            
            if ($month == Carbon::now()->month && $year == Carbon::now()->year) {
                $endDate = Carbon::now();
            }

            $users = User::where('user_logged', 1)->get();
            $latecomersData = [];

            foreach ($users as $user) {
                $records = EmpInOut::where('user_id', $user->id)
                    ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
                    ->whereNotNull('in_time')
                    ->orderBy('date')
                    ->orderBy('in_time')
                    ->get()
                    ->groupBy('date');

                $userStats = [
                    'user_id' => $user->id,
                    'name' => $user->firstName . ' ' . $user->lastName,
                    'green_count' => 0, 
                    'yellow_count' => 0, 
                    'red_count' => 0,   
                    'total_late' => 0,
                    'details' => []
                ];

                foreach ($records as $date => $dayRecords) {
                    $firstRecord = $dayRecords->first();
                    if ($firstRecord && $firstRecord->in_time) {
                        $inTime = Carbon::createFromFormat('H:i:s', $firstRecord->in_time);
                        $status = '';
                        $color = '';

                        $time1020 = Carbon::createFromFormat('H:i:s', '10:20:00');
                        $time1030 = Carbon::createFromFormat('H:i:s', '10:30:00');

                        if ($inTime->lt($time1020)) {
                            $userStats['green_count']++;
                            $status = 'On Time';
                            $color = 'green';
                        } elseif ($inTime->gte($time1020) && $inTime->lt($time1030)) {
                            $userStats['yellow_count']++;
                            $status = 'Late (Grace Period)';
                            $color = 'yellow';
                        } else {
                            $userStats['red_count']++;
                            $status = 'Late';
                            $color = 'red';
                        }

                        $userStats['details'][] = [
                            'date' => $date,
                            'in_time' => $firstRecord->in_time,
                            'status' => $status,
                            'color' => $color
                        ];
                    }
                }
                
                $userStats['total_late'] = $userStats['red_count'] + $userStats['yellow_count'];
                
                if (count($userStats['details']) > 0) {
                    $latecomersData[] = $userStats;
                }
            }

            usort($latecomersData, function ($a, $b) {
                return $b['red_count'] <=> $a['red_count'];
            });

            return response()->json([
                'status' => true,
                'data' => $latecomersData,
                'message' => 'Frequent latecomers data retrieved successfully'
            ], 200);

        } catch (Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    public function getLongBreaks(Request $request)
    {
        try {
            $month = $request->input('month');
            $year = $request->input('year');
            
            if (!$month || !$year) {
                $month = Carbon::now()->month;
                $year = Carbon::now()->year;
            }

            $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
            $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();

             if ($month == Carbon::now()->month && $year == Carbon::now()->year) {
                $endDate = Carbon::now();
            }

            $users = User::where('user_logged', 1)->get();
            $breakData = [];

            foreach ($users as $user) {
                $records = EmpInOut::where('user_id', $user->id)
                    ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
                    ->orderBy('date')
                    ->orderBy('in_time')
                    ->get()
                    ->groupBy('date');

                $userStats = [
                    'user_id' => $user->id,
                    'name' => $user->firstName . ' ' . $user->lastName,
                    'green_count' => 0, 
                    'yellow_count' => 0, 
                    'red_count' => 0,   
                    'flagged_count' => 0, 
                    'details' => []
                ];

                foreach ($records as $date => $dayRecords) {
                    $dayRecords = $dayRecords->values();
                    $count = $dayRecords->count();

                    for ($i = 0; $i < $count - 1; $i++) {
                        $currentOut = $dayRecords[$i]->out_time;
                        $nextIn = $dayRecords[$i+1]->in_time;

                        if ($currentOut && $nextIn) {
                            $outTime = Carbon::createFromFormat('H:i:s', $currentOut);
                            $inTime = Carbon::createFromFormat('H:i:s', $nextIn);
                            
                            $diffInMinutes = $outTime->diffInMinutes($inTime);
                            $diffFormatted = $outTime->diff($inTime)->format('%H:%I:%S');

                            $color = '';
                            $status = '';

                            if ($diffInMinutes >= 46 && $diffInMinutes <= 60) {
                                $userStats['green_count']++;
                                $color = 'green';
                                $status = 'Normal Break';
                            } elseif ($diffInMinutes > 60 && $diffInMinutes < 90) { 
                                $userStats['yellow_count']++;
                                $color = 'yellow';
                                $status = 'Extended Break';
                            } elseif ($diffInMinutes >= 90) { 
                                $userStats['red_count']++;
                                $color = 'red';
                                $status = 'Long Break';
                            }

                            if ($diffInMinutes > 120) {
                                $userStats['flagged_count']++;
                                $status = 'Excessive Break (>2h)';
                            }

                            if ($color) {
                                $userStats['details'][] = [
                                    'date' => $date,
                                    'start_time' => $currentOut,
                                    'end_time' => $nextIn,
                                    'duration' => $diffFormatted,
                                    'duration_minutes' => $diffInMinutes,
                                    'color' => $color,
                                    'status' => $status
                                ];
                            }
                        }
                    }
                }

                if (count($userStats['details']) > 0) {
                    $breakData[] = $userStats;
                }
            }
            
             usort($breakData, function ($a, $b) {
                return $b['red_count'] <=> $a['red_count'];
            });

            return response()->json([
                'status' => true,
                'data' => $breakData,
                'message' => 'Long break data retrieved successfully'
            ], 200);

        } catch (Exception $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }



public function getDailyAttendanceStats(Request $request)
{
    try {
        $date = $request->input('date');
        $filterType = $request->input('filter_type', 'daily'); // daily, monthly, quarterly, yearly
        
        if (!$date) {
            $date = Carbon::now()->format('Y-m-d');
        }

        // Calculate date range based on filter type
        $dateRange = $this->getDateRange($date, $filterType);
        $startDate = $dateRange['start'];
        $endDate = $dateRange['end'];
        
        $users = User::where('user_logged', 1)->get();
        $dailyData = [];
        
        $arrivalCounts = [
            'On Time' => 0,
            'Late (Grace Period)' => 0,
            'Late' => 0
        ];
        
        $breakCounts = [
            'Normal Break' => 0,
            'Extended Break' => 0,
            'Long Break' => 0
        ];

        // For aggregated views (monthly/quarterly/yearly), we'll aggregate user stats
        $userAggregatedStats = [];

        foreach ($users as $user) {
            // Get all records within the date range
            $records = EmpInOut::where('user_id', $user->id)
                ->whereBetween('date', [$startDate, $endDate])
                ->orderBy('date')
                ->orderBy('in_time')
                ->get();

            // Initialize user aggregated stats
            $userStat = [
                'user_id' => $user->id,
                'name' => $user->firstName . ' ' . $user->lastName,
                'arrival' => null,
                'breaks' => [],
                'total_break_duration' => '00:00:00',
                'status' => 'Absent',
                'days_present' => 0,
                'days_absent' => 0,
                'total_days' => 0
            ];

            if ($filterType === 'daily') {
                // Daily logic - same as original
                $dayRecords = $records->where('date', $date);
                
                if ($dayRecords->count() > 0) {
                    $userStat['status'] = 'Present';
                    $userStat['days_present'] = 1;
                    $userStat['total_days'] = 1;
                    
                    // Arrival Logic
                    $firstRecord = $dayRecords->sortBy('in_time')->first();
                    if ($firstRecord && $firstRecord->in_time) {
                        $arrivalInfo = $this->calculateArrivalStatus($firstRecord->in_time);
                        $userStat['arrival'] = [
                            'time' => $firstRecord->in_time,
                            'status' => $arrivalInfo['status'],
                            'color' => $arrivalInfo['color']
                        ];
                        $arrivalCounts[$arrivalInfo['status']]++;
                    }
                    
                    // Break Logic
                    $breakInfo = $this->calculateBreaks($dayRecords);
                    $userStat['breaks'] = $breakInfo['breaks'];
                    $userStat['total_break_duration'] = $breakInfo['total_duration'];
                    
                    foreach ($breakInfo['break_counts'] as $breakType => $count) {
                        if (isset($breakCounts[$breakType])) {
                            $breakCounts[$breakType] += $count;
                        }
                    }
                } else {
                    $userStat['days_absent'] = 1;
                    $userStat['total_days'] = 1;
                }
                
                $dailyData[] = $userStat;
            } else {
                // Monthly, Quarterly, or Yearly - aggregate across days
                $datesInRange = $this->getDatesInRange($startDate, $endDate);
                $userStat['total_days'] = count($datesInRange);
                
                $userArrivalCounts = [
                    'On Time' => 0,
                    'Late (Grace Period)' => 0,
                    'Late' => 0
                ];
                
                $userBreakCounts = [
                    'Normal Break' => 0,
                    'Extended Break' => 0,
                    'Long Break' => 0
                ];
                
                $totalBreakMinutes = 0;
                $presentDays = 0;
                
                foreach ($datesInRange as $currentDate) {
                    $dayRecords = $records->where('date', $currentDate);
                    
                    if ($dayRecords->count() > 0) {
                        $presentDays++;
                        
                        // Calculate arrival for this day
                        $firstRecord = $dayRecords->sortBy('in_time')->first();
                        if ($firstRecord && $firstRecord->in_time) {
                            $arrivalInfo = $this->calculateArrivalStatus($firstRecord->in_time);
                            $userArrivalCounts[$arrivalInfo['status']]++;
                        }
                        
                        // Calculate breaks for this day
                        $breakInfo = $this->calculateBreaks($dayRecords);
                        $totalBreakMinutes += $breakInfo['total_minutes'];
                        
                        foreach ($breakInfo['break_counts'] as $breakType => $count) {
                            if (isset($userBreakCounts[$breakType])) {
                                $userBreakCounts[$breakType] += $count;
                            }
                        }
                    }
                }
                
                $userStat['days_present'] = $presentDays;
                $userStat['days_absent'] = $userStat['total_days'] - $presentDays;
                $userStat['status'] = $presentDays > 0 ? 'Present' : 'Absent';
                
                // Determine most common arrival status
                $mostCommonArrival = $this->getMostCommonStatus($userArrivalCounts);
                if ($mostCommonArrival) {
                    $arrivalInfo = $this->getArrivalInfoByStatus($mostCommonArrival);
                    $userStat['arrival'] = [
                        'time' => null,
                        'status' => $mostCommonArrival,
                        'color' => $arrivalInfo['color'],
                        'count' => $userArrivalCounts[$mostCommonArrival]
                    ];
                }
                
                // Aggregate breaks
                $userStat['breaks'] = [];
                foreach ($userBreakCounts as $breakType => $count) {
                    if ($count > 0) {
                        $breakInfo = $this->getBreakInfoByType($breakType);
                        $userStat['breaks'][] = [
                            'status' => $breakType,
                            'color' => $breakInfo['color'],
                            'count' => $count
                        ];
                    }
                }
                
                // Format total break duration
                $hours = floor($totalBreakMinutes / 60);
                $minutes = $totalBreakMinutes % 60;
                $userStat['total_break_duration'] = sprintf('%02d:%02d:00', $hours, $minutes);
                
                // Aggregate counts for charts
                foreach ($userArrivalCounts as $status => $count) {
                    $arrivalCounts[$status] += $count;
                }
                
                foreach ($userBreakCounts as $breakType => $count) {
                    if (isset($breakCounts[$breakType])) {
                        $breakCounts[$breakType] += $count;
                    }
                }
                
                $dailyData[] = $userStat;
            }
        }

        // Prepare Chart Data
        $arrivalChart = [
            ['name' => 'On Time', 'value' => $arrivalCounts['On Time'], 'color' => '#28a745'],
            ['name' => 'Late (Grace Period)', 'value' => $arrivalCounts['Late (Grace Period)'], 'color' => '#ffc107'],
            ['name' => 'Late', 'value' => $arrivalCounts['Late'], 'color' => '#dc3545'],
        ];

        $breakChart = [
            ['name' => 'Normal Break', 'value' => $breakCounts['Normal Break'], 'color' => '#28a745'],
            ['name' => 'Extended Break', 'value' => $breakCounts['Extended Break'], 'color' => '#ffc107'],
            ['name' => 'Long Break', 'value' => $breakCounts['Long Break'], 'color' => '#dc3545'],
        ];

        return response()->json([
            'status' => true,
            'date' => $date,
            'filter_type' => $filterType,
            'date_range' => [
                'start' => $startDate,
                'end' => $endDate
            ],
            'arrival_chart' => $arrivalChart,
            'break_chart' => $breakChart,
            'data' => $dailyData,
            'message' => ucfirst($filterType) . ' attendance stats retrieved successfully'
        ], 200);

    } catch (Exception $e) {
        return response()->json([
            'status' => false,
            'message' => $e->getMessage()
        ], 500);
    }
}

/**
 * Calculate date range based on filter type
 */
private function getDateRange($date, $filterType)
{
    $carbonDate = Carbon::parse($date);
    
    switch ($filterType) {
        case 'monthly':
            $startDate = $carbonDate->copy()->startOfMonth()->format('Y-m-d');
            $endDate = $carbonDate->copy()->endOfMonth()->format('Y-m-d');
            break;
            
        case 'quarterly':
            $quarter = ceil($carbonDate->month / 3);
            $startDate = $carbonDate->copy()->month(($quarter - 1) * 3 + 1)->startOfMonth()->format('Y-m-d');
            $endDate = $carbonDate->copy()->month($quarter * 3)->endOfMonth()->format('Y-m-d');
            break;
            
        case 'yearly':
            $startDate = $carbonDate->copy()->startOfYear()->format('Y-m-d');
            $endDate = $carbonDate->copy()->endOfYear()->format('Y-m-d');
            break;
            
        case 'daily':
        default:
            $startDate = $date;
            $endDate = $date;
            break;
    }
    
    return [
        'start' => $startDate,
        'end' => $endDate
    ];
}

/**
 * Get all dates in a range
 */
private function getDatesInRange($startDate, $endDate)
{
    $dates = [];
    $start = Carbon::parse($startDate);
    $end = Carbon::parse($endDate);
    
    while ($start->lte($end)) {
        $dates[] = $start->format('Y-m-d');
        $start->addDay();
    }
    
    return $dates;
}

/**
 * Calculate arrival status based on in_time
 */
private function calculateArrivalStatus($inTime)
{
    $inTimeCarbon = Carbon::createFromFormat('H:i:s', $inTime);
    $time1020 = Carbon::createFromFormat('H:i:s', '10:20:00');
    $time1030 = Carbon::createFromFormat('H:i:s', '10:30:00');
    
    if ($inTimeCarbon->lt($time1020)) {
        return [
            'status' => 'On Time',
            'color' => 'green'
        ];
    } elseif ($inTimeCarbon->gte($time1020) && $inTimeCarbon->lt($time1030)) {
        return [
            'status' => 'Late (Grace Period)',
            'color' => 'yellow'
        ];
    } else {
        return [
            'status' => 'Late',
            'color' => 'red'
        ];
    }
}

/**
 * Calculate breaks for a day's records
 */
private function calculateBreaks($records)
{
    $breaks = [];
    $breakCounts = [
        'Normal Break' => 0,
        'Extended Break' => 0,
        'Long Break' => 0
    ];
    $totalBreakMinutes = 0;
    
    $sortedRecords = $records->sortBy('in_time')->values();
    $count = $sortedRecords->count();
    
    for ($i = 0; $i < $count - 1; $i++) {
        $currentOut = $sortedRecords[$i]->out_time;
        $nextIn = $sortedRecords[$i + 1]->in_time;
        
        if ($currentOut && $nextIn) {
            $outTime = Carbon::createFromFormat('H:i:s', $currentOut);
            $inTime = Carbon::createFromFormat('H:i:s', $nextIn);
            
            $diffInMinutes = $outTime->diffInMinutes($inTime);
            $diffFormatted = $outTime->diff($inTime)->format('%H:%I:%S');
            $totalBreakMinutes += $diffInMinutes;
            
            $breakStatus = 'Short Break';
            $breakColor = 'blue';
            
            if ($diffInMinutes >= 46 && $diffInMinutes <= 60) {
                $breakStatus = 'Normal Break';
                $breakColor = 'green';
                $breakCounts['Normal Break']++;
            } elseif ($diffInMinutes > 60 && $diffInMinutes < 90) {
                $breakStatus = 'Extended Break';
                $breakColor = 'yellow';
                $breakCounts['Extended Break']++;
            } elseif ($diffInMinutes >= 90) {
                $breakStatus = 'Long Break';
                $breakColor = 'red';
                $breakCounts['Long Break']++;
            }
            
            if ($diffInMinutes > 120) {
                $breakStatus = 'Excessive Break (>2h)';
            }
            
            $breaks[] = [
                'start_time' => $currentOut,
                'end_time' => $nextIn,
                'duration' => $diffFormatted,
                'duration_minutes' => $diffInMinutes,
                'status' => $breakStatus,
                'color' => $breakColor
            ];
        }
    }
    
    $hours = floor($totalBreakMinutes / 60);
    $minutes = $totalBreakMinutes % 60;
    $totalDuration = sprintf('%02d:%02d:00', $hours, $minutes);
    
    return [
        'breaks' => $breaks,
        'total_duration' => $totalDuration,
        'total_minutes' => $totalBreakMinutes,
        'break_counts' => $breakCounts
    ];
}

/**
 * Get most common arrival status
 */
private function getMostCommonStatus($counts)
{
    $maxCount = max($counts);
    if ($maxCount === 0) {
        return null;
    }
    
    foreach ($counts as $status => $count) {
        if ($count === $maxCount) {
            return $status;
        }
    }
    
    return null;
}

/**
 * Get arrival info by status
 */
private function getArrivalInfoByStatus($status)
{
    $info = [
        'On Time' => ['color' => 'green'],
        'Late (Grace Period)' => ['color' => 'yellow'],
        'Late' => ['color' => 'red']
    ];
    
    return $info[$status] ?? ['color' => 'gray'];
}

/**
 * Get break info by type
 */
private function getBreakInfoByType($type)
{
    $info = [
        'Normal Break' => ['color' => 'green'],
        'Extended Break' => ['color' => 'yellow'],
        'Long Break' => ['color' => 'red']
    ];
    
    return $info[$type] ?? ['color' => 'blue'];
}
}

