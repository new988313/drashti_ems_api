<?php

namespace App\Http\Controllers;

use App\Mail\LeaveApplicationTicket;
use App\Mail\LeaveStatusUpdated;
use App\Models\HolidayLeaves;
use App\Models\LeaveBalance;
use App\Models\LeaveTicket;
use App\Models\Role as UserRole;
use App\Models\User;
use Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Lang;
use Mail;
use Carbon\Carbon;
use Spatie\Permission\Models\Role;
use Validator;

class LeaveController extends Controller
{
    protected $request;
    protected $response;
    protected $validateRequest;
    protected $holidayLeaves;
    // protected $leaveTicket;
    protected $userRole;
    protected $user;

    public function __construct(Request $request, Validator $validateRequest, HolidayLeaves $holidayLeaves, UserRole $userRole, User $user)
    {
        $this->request = $request;
        $this->validateRequest = $validateRequest;
        $this->holidayLeaves = $holidayLeaves;
        // $this->leaveTicket = $leaveTicket;
        $this->userRole = $userRole;
        $this->user = $user;
    }

    public function createHoliDayLeave(Request $request)
    {
        $this->response['status'] = false;
        try {
            $user = Auth::user();
            $validateRequest = Validator::make($request->all(), [
                'leaveName' => 'required',
                'date' => 'required|date',
            ]);
    
            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
    
            $leaveName = $request->input('leaveName');
            $date = date('Y-m-d', strtotime($request->input('date')));
            $year = date('Y', strtotime($date));
    
            $existingHoliday = $this->holidayLeaves->where('name', $leaveName)
                ->whereYear('date', $year)
                ->first();
    
            if ($existingHoliday) {
                $this->response['status'] = false;
                $this->response['message'] = 'The holiday name has already been taken for the current year.';
                return response()->json($this->response, 400);
            }

         
    
    
            $existingDate = $this->holidayLeaves->where('date', $date)->first();
            if ($existingDate) {
                $this->response['status'] = false;
                $this->response['message'] = 'The selected date is already a holiday.';
                return response()->json($this->response, 400);
            }
    
            $holidayLeave = $this->holidayLeaves->saveHolidayLeave([
                'name' => $leaveName,
                'date' => $date,
            ]);

       
          if ($holidayLeave) {
            $formattedDate = date('d-m-Y', strtotime($holidayLeave->date));
            $updatedBy = $request->input('userName');
            $notificationMessage = "A New Holiday Has Been Created On: $formattedDate By $updatedBy";

            $loggedUsers = User::where('user_logged', 1)->select('id')->get();

            $notifications = [];
            foreach ($loggedUsers as $loggedUser) {
                $notifications[] = [
                    'type' => 'New Holiday',
                    'notification' => $notificationMessage,
                    'user_id' => $loggedUser->id,
                    'data_id' => $holidayLeave->id,
                ];
            }
                        
             $currentTime = now();
             foreach ($notifications as &$notification) {
                 $notification['created_at'] = $currentTime;
                 $notification['updated_at'] = $currentTime;
             }
             
             foreach (array_chunk($notifications, 500) as $chunk) {
                 \Illuminate\Support\Facades\DB::table('notifications')->insert($chunk);
             }
    
                // if ($noti) {
                    $this->response['status'] = true;
                    $this->response['message'] = Lang::get('messages.201');
                    return response()->json($this->response, 201);
                } else {
                    \Log::error('Failed to save notification for new holiday leave.');
                }
            // } else {
            //     \Log::error('Failed to save holiday leave.');
            // }
        } catch (\Exception $e) {
            \Log::error('Error creating holiday leave: ' . $e->getMessage());
            $this->response['message'] = Lang::get('messages.500');
            $this->response['error'] = $e->getMessage(); 
        }
        if (empty($this->response['error'])) {
            $this->response['error'] = 'Unknown error occurred in createHoliDayLeave.';
        }
        \Log::error('Returning 500 from createHoliDayLeave', ['response' => $this->response]);
        return response()->json($this->response, 500);
    }

    public function getHoliDayLeave()
    {
        $this->response['status'] = false;
        try {
            $leaveData = $this->holidayLeaves->orderBy('created_at', 'desc')->get();
    
            if ($leaveData->isNotEmpty()) {
                $leaveData->transform(function ($leave) {
                    $leave->date = date('d-m-Y', strtotime($leave->date));
                    return $leave;
                });
    
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $leaveData;
                return response()->json($this->response, 200);
            }
    
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
            $this->response['error'] = $e->getMessage();
        }
        return response()->json($this->response, 500);
    }

    public function getHoliDayLeaveById($id)
    {
        $this->response['status'] = false;
        try {
            $leaveData = $this->holidayLeaves->getHolidayLeaveById($id);
            if (isset($leaveData) && $leaveData !== null) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
    
                // Format the date
                $leaveData->date = date('d-m-Y', strtotime($leaveData->date));
    
                $this->response['data'] = $leaveData;
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
            $this->response['error'] = $e->getMessage(); 
        }
        return response()->json($this->response, 500);
    }

    public function updateHoliDayLeave($leaveId)
    {
        $this->response['status'] = false;
        try {
            $validateRequest = Validator::make($this->request->all(), [
                'name' => 'required',
                'date' => 'required|date',
            ]);
    
            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
    
            $name = $this->request->input('name');
            $date = date('Y-m-d', strtotime($this->request->input('date')));
            $year = date('Y', strtotime($date));
    
            $existingHolidayName = $this->holidayLeaves->where('name', $name)
                ->where('id', '!=', $leaveId)
                ->whereYear('date', $year)
                ->first();
    
            if ($existingHolidayName) {
                $this->response['status'] = false;
                $this->response['message'] = 'The holiday name has already been taken for the current year.';
                return response()->json($this->response, 400);
            }
    
            $existingDate = $this->holidayLeaves->where('date', $date)
                ->where('id', '!=', $leaveId)
                ->first();
    
            if ($existingDate) {
                $this->response['status'] = false;
                $this->response['message'] = 'The selected date is already a holiday.';
                return response()->json($this->response, 400);
            }
    
           
            $saveHoliday = $this->holidayLeaves->updateHolidayLeave([
                'name' => $name,
                'date' => $date,
            ], $leaveId);
    
            if (isset($saveHoliday) && $saveHoliday !== false) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
            $this->response['error'] = $e->getMessage(); 
        }
        return response()->json($this->response, 500);
    }

    public function removeHoliDayLeave($leaveId)
    {
        $this->response['status'] = false;
        try {
            $leaveData = $this->holidayLeaves->find($leaveId);
            if (isset($leaveData) && $leaveData !== null) {
                $leaveData->delete();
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

    // / Employee leave ticket apis /
    public function createLeaveTicket()
    {
        $this->response['status'] = false;
        try {
            $user = Auth::user();
            $firstName = $user->firstName;
            if (!$user) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.401');
                return response()->json($this->response, 401);
            }
    
            $leaveType = $this->request->input('leaveType');
            $dateRange = $this->request->input('dateRange');
            $firstLeaveType = $this->request->input('firstleavetype');
            $secondLeaveType = $this->request->input('secondleavetype');
    
            $startDate = new \DateTime($dateRange[0]);
            $endDate = new \DateTime($dateRange[1]);
            $interval = $startDate->diff($endDate);
            $totalDays = $interval->days + 1;

            $startYmd = $startDate->format('Y-m-d');
            $endYmd = $endDate->format('Y-m-d');
            $holidayDates = HolidayLeaves::whereBetween('date', [$startYmd, $endYmd])
                ->pluck('date')
                ->map(function ($d) { return (new \DateTime($d))->format('Y-m-d'); })
                ->toArray();
            $holidayDateLookup = array_flip($holidayDates);

            $holidayCount = 0;
            $weekendCount = 0;
            $mondayOrFridayCount = 0;
            $currentDate = clone $startDate;
            while ($currentDate <= $endDate) {
                $dayOfWeek = (int) $currentDate->format('N');
                $ymd = $currentDate->format('Y-m-d');
                $isHoliday = isset($holidayDateLookup[$ymd]);
                $isWeekend = ($dayOfWeek === 6 || $dayOfWeek === 7);

                if ($isHoliday) {
                    $holidayCount++;
                }
                if ($isWeekend) {
                    $weekendCount++;
                }
                if ($dayOfWeek === 1 || $dayOfWeek === 5) {
                    $mondayOrFridayCount++;
                }
                $currentDate->modify('+1 day');
            }

            $isEntireRangeHoliday = ($holidayCount === $totalDays);
            $isEntireRangeWeekend = ($weekendCount === $totalDays);

            if ($isEntireRangeHoliday) {
                $this->response['status'] = false;
                $this->response['message'] = 'The selected date range has a holiday. Please choose different dates.';
                return response()->json($this->response, 400);
            }

            if ($isEntireRangeWeekend) {
                $this->response['status'] = false;
                $this->response['message'] = 'The selected date range has a weekends. Please choose different dates.';
                return response()->json($this->response, 400);
            }
    
            if ($startDate == $endDate && $firstLeaveType === 'first-half' && $secondLeaveType === 'first-half') {
                $noOfDays = 0.5;
            } elseif ($firstLeaveType === 'second-half' && $secondLeaveType === 'first-half') {
                $noOfDays = $totalDays - 1;
            } elseif ($firstLeaveType === 'first-half' && $secondLeaveType === 'second-half') {
                $noOfDays = $totalDays;
            } elseif ($firstLeaveType === 'first-half' || $secondLeaveType === 'second-half') {
                $noOfDays = $totalDays - 0.5;
            } else {
                $noOfDays = $totalDays;
            }
    
            if ($mondayOrFridayCount > 0) {
                $noOfDays += $mondayOrFridayCount * 0.5;
            }
    
            if ($holidayCount > 0 || $weekendCount > 0) {
                $noOfDays -= ($holidayCount + $weekendCount);
                $this->response['message'] = "Your number of leave days has been adjusted by " . ($holidayCount + $weekendCount) . " day(s) due to holidays and weekends.";
            }
    
            // Increase leave days by 0.5 for each adjacent holiday (before start or after end)
            $adjacentHolidayCount = 0;
            $prevDate = (clone $startDate)->modify('-1 day')->format('Y-m-d');
            $nextDate = (clone $endDate)->modify('+1 day')->format('Y-m-d');
            if (HolidayLeaves::whereDate('date', $prevDate)->exists()) {
                $adjacentHolidayCount++;
            }
            if (HolidayLeaves::whereDate('date', $nextDate)->exists()) {
                $adjacentHolidayCount++;
            }
            if ($adjacentHolidayCount > 0) {
                $noOfDays += 0.5 * $adjacentHolidayCount;
            }

    

            $existingLeave = LeaveTicket::where('user_id', $user->id)
                ->where(function($query) use ($startDate, $endDate) {
                    $query->where(function($q) use ($startDate, $endDate) {
                        $q->whereRaw("JSON_EXTRACT(date_range, '$[0]') <= ? AND JSON_EXTRACT(date_range, '$[1]') >= ?", [$endDate->format('Y-m-d'), $startDate->format('Y-m-d')]);
                    })
                    ->orWhere(function($q) use ($startDate, $endDate) {
                        $q->whereRaw("JSON_EXTRACT(date_range, '$[0]') = ?", [$startDate->format('Y-m-d')])
                          ->orWhereRaw("JSON_EXTRACT(date_range, '$[1]') = ?", [$startDate->format('Y-m-d')]);
                    })
                    ->orWhere(function($q) use ($startDate, $endDate) {
                        $q->whereRaw("JSON_EXTRACT(date_range, '$[0]') = ?", [$endDate->format('Y-m-d')])
                          ->orWhereRaw("JSON_EXTRACT(date_range, '$[1]') = ?", [$endDate->format('Y-m-d')]);
                    });
                })
                ->whereIn('status', ['pending', 'approved'])
                ->first();

            if ($existingLeave) {
                $this->response['status'] = false;
                $this->response['message'] = 'You already have a leave request for the same date range or matching dates. Please choose different dates.';
                return response()->json($this->response, 400);
            }
    
            $validateRequest = Validator::make($this->request->all(), [
                'leaveType' => 'required',
                'ticketMesasge' => 'required',
                'dateRange' => 'required|array',
                'firstleavetype' => 'required',
                'secondleavetype' => 'required',
            ]);
    
            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
    
            $data = [
                'user_id' => $user->id,
                'leaveType' => $leaveType,
                'ticket_mesasge' => $this->request->input('ticketMesasge'),
                'date_range' => $dateRange,
                'firstleavetype' => $firstLeaveType,
                'secondleavetype' => $secondLeaveType,
                'no_of_days' => $noOfDays,
                'status' => 'pending',
            ];
            $saveLeaveTicket = LeaveTicket::create($data);
    
                         if (isset($saveLeaveTicket) && $saveLeaveTicket !== false) {
                 try {
                 
                     \Illuminate\Support\Facades\DB::table('notifications')->insert([
                         'type' => 'Leave Ticket',
                         'notification' => 'A new leave ticket has been created by ' . $firstName,
                         'user_id' => $user->id,
                         'data_id' => $saveLeaveTicket->id,
                         'created_at' => now(),
                         'updated_at' => now()
                     ]);
                 } catch (Exception $e) {
                     \Log::error('Notification failed for leave ticket: ' . $e->getMessage());
                 }

                $mailDetails = [
                    'leaveMessage' => $this->request->input('ticketMesasge'),
                    'leaveType' => $leaveType,
                    'userName' => $user->firstName . ' ' . $user->lastName,
                    'dateRange' => (!empty($dateRange) && sizeof($dateRange) > 0) ? implode(' To ', array_map(function ($date) {
                        return date('d-m-Y', strtotime($date));
                    }, $dateRange)) : '-',
                    'noOfDays' => $noOfDays,
                ];
    
                try {
                    if (!empty($user->personal_email)) {
                        $mailDetail = \App\Models\MailDetail::create([
                            'user_id' => $user->id,
                            'email_type' => 'Leave Application Ticket',
                            'email_to' => $user->personal_email,
                            'mail_details' => json_encode($mailDetails),
                        ]);
        
                        // Send mail to the super admin
                        $superAdmin = User::role('Super Admin')->first();
                        if ($superAdmin && !empty($superAdmin->personal_email)) {
                            try {
                                Mail::to($superAdmin->personal_email)->send(new LeaveApplicationTicket($mailDetails));
                                $mailDetail->update(['is_sent' => 1]);
                            } catch (\Exception $e) {
                                \Log::error('Email sending failed for leave ticket: ' . $e->getMessage());
                                $mailDetail->update(['is_sent' => 0]);
                            }
                        } else {
                            \Log::warning('Super admin email not available for leave ticket notification');
                            if (isset($mailDetail)) {
                                $mailDetail->update(['is_sent' => 0]);
                            }
                        }
                    } else {
                        \Log::warning('User personal email not available for leave ticket: ' . $user->id);
                    }
                } catch (Exception $e) {
                    \Log::error('Mail detail creation failed for leave ticket: ' . $e->getMessage());
                }
    
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.201');
                return response()->json($this->response, 201);
            } else {
                $this->response['message'] = Lang::get('messages.500');
            }
        } catch (Exception $e) {
            $this->response['status'] = false;
            \Log::error('Leave ticket creation failed: ' . $e->getMessage());
        }
        return response()->json($this->response, 500);
    }

    public function getLeaveTickets()
{
    $this->response['status'] = false;
    try {
        $user = auth()->user();

        $assignedUserIds = json_decode($user->assigned_users, true);
        if (!is_array($assignedUserIds)) {
            $assignedUserIds = [];
        }

        $userIds = array_merge([$user->id], $assignedUserIds);

        $leaveData = LeaveTicket::join('users', 'users.id', '=', 'leave_tickets.user_id')
            ->select(DB::raw("CONCAT(users.firstName, ' ', users.lastName) as firstName"), 'leave_tickets.*')
            ->whereIn('leave_tickets.user_id', $userIds) 
            ->orderBy('created_at', 'desc')
            ->get()
            ->toArray();

            foreach ($leaveData as $leaveKey => $leaveDataValues) {
                $startDate = date('d-m-Y', strtotime($leaveDataValues['date_range'][0]));
                $endDate = date('d-m-Y', strtotime($leaveDataValues['date_range'][1]));

                $leaveData[$leaveKey]['date_range'] = $startDate . ' To ' . $endDate;
                $leaveData[$leaveKey]['created_at'] = date('d-m-Y h:i A', strtotime($leaveDataValues['created_at']));
                $leaveData[$leaveKey]['updated_at'] = date('d-m-Y h:i A', strtotime($leaveDataValues['updated_at']));
            }

        if (!empty($leaveData)) {
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $leaveData;
            return response()->json($this->response, 200);
        }

        $this->response['message'] = Lang::get('messages.500');
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = Lang::get('messages.500');
        $this->response['error'] = $e->getMessage(); 
        Log::error('Error fetching leave tickets: ' . $e->getMessage()); 
    }

    return response()->json($this->response, 500);
}

    public function getallLeaveTickets()
    {
        $this->response['status'] = false;
        try {
            $leaveData = DB::table('leave_tickets')
            ->select(DB::raw("CONCAT(users.firstName, ' ', users.lastName) as firstName"), "leave_tickets.*")
            ->leftJoin("users", "users.id", "=", "leave_tickets.user_id")
            ->where('users.user_logged', 1)
            ->orderBy('created_at', 'desc')
            ->get();

            if (isset($leaveData) && $leaveData !== null) {
                foreach ($leaveData as $leave) {
                    $dateRangeArray = json_decode($leave->date_range);
                    $formattedDates = [];
                    foreach ($dateRangeArray as $date) {
                        $formattedDates[] = date('d-m-Y', strtotime($date));
                    }
                    $leave->date_range = implode(' to ', $formattedDates);
                    $leave->created_at = date('d-m-Y h:i A', strtotime($leave->created_at));
                    $leave->updated_at = date('d-m-Y h:i A', strtotime($leave->updated_at));
                }
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $leaveData;
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }



    public function getLeaveTicketsByUserIdAndMonth($userId, $month, $year)
    {
        $this->response['status'] = false;
        try {
            $leaveData = LeaveTicket::join('users', 'users.id', '=', 'leave_tickets.user_id')
                ->select(DB::raw("CONCAT(users.firstName, ' ', users.lastName) as firstName"), 'users.name', 'leave_tickets.*')
                ->where('leave_tickets.user_id', $userId)
                ->get()
                ->filter(function ($leaveTicket) use ($month, $year) {
                    $dateRange = is_string($leaveTicket->date_range) ? json_decode($leaveTicket->date_range, true) : $leaveTicket->date_range;
                    foreach ($dateRange as $date) {
                        if (date('m', strtotime($date)) == $month && date('Y', strtotime($date)) == $year) {
                            return true;
                        }
                    }
                    return false;
                })
                ->map(function ($leaveTicket) {
                    $dateRange = is_string($leaveTicket->date_range) ? json_decode($leaveTicket->date_range, true) : $leaveTicket->date_range;
                    $startDate = date('d-m-Y', strtotime($dateRange[0]));
                    $endDate = date('d-m-Y', strtotime($dateRange[1]));
    
                    return [
                        'id' => $leaveTicket->id,
                        'emp_id' => $leaveTicket->name,
                        'user_id' => $leaveTicket->user_id,
                        'firstName' => $leaveTicket->firstName,
                        'leaveType' => $leaveTicket->leaveType,
                        'ticket_mesasge' => $leaveTicket->ticket_mesasge,
                        'date_range' => $startDate . ' To ' . $endDate,
                        'firstleavetype' => $leaveTicket->firstleavetype,
                        'secondleavetype' => $leaveTicket->secondleavetype,
                        'no_of_days' => $leaveTicket->no_of_days,
                        'status' => $leaveTicket->status,
                        'cancel_reason' => $leaveTicket->cancel_reason,
                        'c_reason' => $leaveTicket->c_reason,
                        'created_at' => date('d-m-Y h:i A', strtotime($leaveTicket->created_at)),
                        'updated_at' => date('d-m-Y h:i A', strtotime($leaveTicket->updated_at)),
                        'deleted_at' => $leaveTicket->deleted_at,
                    ];
                })
                ->values()
                ->toArray();
    
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $leaveData;
            return response()->json($this->response, 200);
    
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
            $this->response['error'] = $e->getMessage();
        }
    
        return response()->json($this->response, 500);
    }


        public function updateLeaveTicketStatus($leaveId)
        {
            $this->response['status'] = false;
            try {
                $validateRequest = Validator::make($this->request->all(), ['leaveStatus' => 'required']);
                if ($validateRequest->fails()) {
                    $this->response['status'] = false;
                    $this->response['message'] = Lang::get('messages.400');
                    $this->response['error'] = $validateRequest->errors();
                    return response()->json($this->response, 400);
                }

                $leaveData = LeaveTicket::with('user')->find($leaveId);
                if (!$leaveData) {
                    $this->response['message'] = 'Leave ticket not found';
                    return response()->json($this->response, 404);
                }

                $newStatus = $this->request->input('leaveStatus');
                if ($leaveData->status === $newStatus) {
                    $this->response['status'] = false;
                    $this->response['message'] = "Leave ticket is already $newStatus";
                    return response()->json($this->response, 400);
                }

                $leaveApplicantUser = $leaveData->user;
                $updatedBy = $this->request->input('userName');

                $leaveData->status = $newStatus;
                if ($newStatus == 'Declined') {
                    $leaveData->cancel_reason = $this->request->input('cancel_reason');
                } elseif ($newStatus == 'Cancelled') {
                    $leaveData->c_reason = $this->request->input('c_reason');
                }
                $leaveData->save();

                $statusMessages = [
                    'Approved' => "Your leave has been approved by $updatedBy.",
                    'Declined' => "Your leave has been declined by $updatedBy.",
                    'Cancelled' => "Your leave has been cancelled by $updatedBy.",
                    'Unapproved' => "Your leave has been marked as unapproved by $updatedBy."
                ];
                $notificationMessage = $statusMessages[$newStatus] ?? '';

        
                $currentTime = now();
                $notifications = [];
                
                if (!empty($notificationMessage)) {
                    $notifications[] = [
                        'type' => 'Leave Status',
                        'notification' => $notificationMessage,
                        'user_id' => $leaveData['user_id'],
                        'data_id' => $leaveId,
                        'created_at' => $currentTime,
                        'updated_at' => $currentTime
                    ];
                }

                if ($newStatus == 'Cancelled' && $leaveApplicantUser->hasRole('Employee')) {
                    $superAdmin = User::role('Super Admin')->first();
                    if ($superAdmin) {
                        $notifications[] = [
                            'type' => 'Leave Status',
                            'notification' => "$updatedBy has cancelled their leave.",
                            'user_id' => $leaveData['user_id'],
                            'data_id' => $leaveId,
                            'created_at' => $currentTime,
                            'updated_at' => $currentTime
                        ];
                    }
                }

                if (!empty($notifications)) {
                    \Illuminate\Support\Facades\DB::table('notifications')->insert($notifications);
                }

        
                $dateRangeArray = $leaveData['date_range'];
                $formattedDates = array_map(function($date) {
                    return date('d-m-Y', strtotime($date));
                }, $dateRangeArray);
                $dateRangeString = implode(' To ', $formattedDates);

                $mailDetails = [
                    'leaveStatus' => $newStatus,
                    'userName' => $leaveApplicantUser->firstName . ' ' . $leaveApplicantUser->lastName,
                    'noOfDays' => $leaveData->no_of_days,
                    'leaveType' => $leaveData->leaveType,
                    'dateRange' => $dateRangeString,
                    'cancel_reason' => $this->request->input('cancel_reason') ?? 'N/A',
                    'c_reason' => $this->request->input('c_reason') ?? 'N/A',
                ];

                
                $mailDetail = \App\Models\MailDetail::create([
                    'user_id' => $leaveApplicantUser->id,
                    'email_type' => 'Leave Status',
                    'email_to' => $leaveApplicantUser->personal_email,
                    'mail_details' => json_encode($mailDetails),
                ]);

                try {
                    Mail::to($leaveApplicantUser->personal_email)
                        ->queue(new LeaveStatusUpdated($mailDetails));
                    $mailDetail->update(['is_sent' => 1]);
                } catch (\Exception $e) {
                    $mailDetail->update(['is_sent' => 0]);
                }

                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $leaveData;
                return response()->json($this->response, 200);

            } catch (Exception $e) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.500');
            }
            return response()->json($this->response, 500);
        }

    public function editLeaveTicketStatus($leaveId)
    {
        $this->response['status'] = false;
        try {
            $leaveData = LeaveTicket::where('id', $leaveId)
                ->with('hasUser')
                ->get()
                ->toArray();

            foreach ($leaveData as $leaveKey => $leaveDataValues) {
                $leaveData[$leaveKey]['user_name'] = $leaveDataValues['has_user']['name'];
            }

            if (isset($leaveData) && $leaveData !== null) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $leaveData;
                return response()->json($this->response, 200);
            }

            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }
    // / END OF Employee leave ticket apis /
    public function updateLeaveTicket(Request $request, $leaveId)
    {
        $this->response['status'] = false;
    
        $validateRequest = Validator::make($request->all(), [
            'leaveType' => 'required',
            'ticketMesasge' => 'required',
            'date_range' => 'required|array',
            'firstleavetype' => 'required',
            'secondleavetype' => 'required',
        ]);
    
        if ($validateRequest->fails()) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.400');
            $this->response['error'] = $validateRequest->errors();
            return response()->json($this->response, 400);
        }
    
        $leaveTicket = LeaveTicket::find($leaveId);
        if (!$leaveTicket) {
            $this->response['message'] = Lang::get('messages.not_found');
            return response()->json($this->response, 404);
        }
    
        $newDateRange = $request->input('date_range');
        $userId = $leaveTicket->user_id;
    
        $existingLeaves = LeaveTicket::where('user_id', $userId)
            ->where('id', '!=', $leaveId)
            ->whereIn('status', ['Approved', 'Pending'])
            ->get();
    
        foreach ($existingLeaves as $leave) {
            $existingDateRange = is_string($leave->date_range) ? json_decode($leave->date_range, true) : $leave->date_range;
            foreach ($existingDateRange as $date) {
                if (in_array($date, $newDateRange)) {
                    $this->response['status'] = false;
                    $this->response['message'] = 'You already have a leave ticket on one of the selected dates.';
                    return response()->json($this->response, 400);
                }
            }
        }
    
        $startDate = new \DateTime($newDateRange[0]);
        $endDate = new \DateTime($newDateRange[1]);
        $interval = $startDate->diff($endDate);
        $totalDays = $interval->days + 1;
    
        $isEntireRangeHoliday = true;
        $isEntireRangeWeekend = true;
        $currentDate = clone $startDate;
        while ($currentDate <= $endDate) {
            $dayOfWeek = $currentDate->format('N');
            $isHoliday = HolidayLeaves::where('date', $currentDate->format('Y-m-d'))->exists();
            $isWeekend = ($dayOfWeek == 6 || $dayOfWeek == 7);
    
            if (!$isHoliday) {
                $isEntireRangeHoliday = false;
            }
            if (!$isWeekend) {
                $isEntireRangeWeekend = false;
            }
            if (!$isHoliday && !$isWeekend) {
                break;
            }
            $currentDate->modify('+1 day');
        }
    
        if ($isEntireRangeHoliday) {
            $this->response['status'] = false;
            $this->response['message'] = 'The selected date range has a holiday. Please choose different dates.';
            return response()->json($this->response, 400);
        }
    
        if ($isEntireRangeWeekend) {
            $this->response['status'] = false;
            $this->response['message'] = 'The selected date range has a weekends. Please choose different dates.';
            return response()->json($this->response, 400);
        }
    
        $holidayCount = 0;
        $weekendCount = 0;
        $mondayOrFridayCount = 0;
        $currentDate = clone $startDate;
        while ($currentDate <= $endDate) {
            $dayOfWeek = $currentDate->format('N');
            $isHoliday = HolidayLeaves::where('date', $currentDate->format('Y-m-d'))->exists();
            $isWeekend = ($dayOfWeek == 6 || $dayOfWeek == 7);
    
            if ($isHoliday) {
                $holidayCount++;
            }
            if ($isWeekend) {
                $weekendCount++;
            }
            if ($dayOfWeek == 1 || $dayOfWeek == 5) { 
                $mondayOrFridayCount++;
            }
            $currentDate->modify('+1 day');
        }
    
        $firstLeaveType = $request->input('firstleavetype');
        $secondLeaveType = $request->input('secondleavetype');
        if ($startDate == $endDate && $firstLeaveType === 'first-half' && $secondLeaveType === 'first-half') {
            $noOfDays = 0.5;
        } elseif ($firstLeaveType === 'second-half' && $secondLeaveType === 'first-half') {
            $noOfDays = $totalDays - 1;
        } elseif ($firstLeaveType === 'first-half' && $secondLeaveType === 'second-half') {
            $noOfDays = $totalDays;
        } elseif ($firstLeaveType === 'first-half' || $secondLeaveType === 'second-half') {
            $noOfDays = $totalDays - 0.5;
        } else {
            $noOfDays = $totalDays;
        }
    
        if ($mondayOrFridayCount > 0) {
            $noOfDays += $mondayOrFridayCount * 0.5;
        }
    
        if ($holidayCount > 0 || $weekendCount > 0) {
            $noOfDays -= ($holidayCount + $weekendCount);
            $this->response['message'] = "Your number of leave days has been adjusted by " . ($holidayCount + $weekendCount) . " day(s) due to holidays and weekends.";
        }
    
        // Increase leave days by 0.5 for each adjacent holiday (before start or after end)
        $adjacentHolidayCount = 0;
        $prevDate = (clone $startDate)->modify('-1 day')->format('Y-m-d');
        $nextDate = (clone $endDate)->modify('+1 day')->format('Y-m-d');
        if (HolidayLeaves::whereDate('date', $prevDate)->exists()) {
            $adjacentHolidayCount++;
        }
        if (HolidayLeaves::whereDate('date', $nextDate)->exists()) {
            $adjacentHolidayCount++;
        }
        if ($adjacentHolidayCount > 0) {
            $noOfDays += 0.5 * $adjacentHolidayCount;
        }

        $leaveTicket->update([
            'leaveType' => $request->input('leaveType'),
            'ticket_mesasge' => $request->input('ticketMesasge'),
            'date_range' => $newDateRange,
            'firstleavetype' => $firstLeaveType,
            'secondleavetype' => $secondLeaveType,
            'no_of_days' => $noOfDays,
        ]);
    
        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        $this->response['data'] = $leaveTicket;
        return response()->json($this->response, 200);
    }

    public function saveLeaveBalances(Request $request)
    {
        $this->response['status'] = false;
        try {
            if (Auth::user() === null) {
                $this->response['message'] = Lang::get('messages.401');
                return response()->json($this->response, 401);
            }

            $casualLeaveBalance = $request->input('casualLeaveBalance');
            $lopLeaveBalance = $request->input('lopLeaveBalance');

            $leaveBalance = LeaveBalance::first();

            if ($leaveBalance) {
                $leaveBalance->update([
                    'casual_leave_balance' => $casualLeaveBalance,
                    'lop_leave_balance' => $lopLeaveBalance,
                ]);
            } else {
                LeaveBalance::create([
                    'casual_leave_balance' => $casualLeaveBalance,
                    'lop_leave_balance' => $lopLeaveBalance,
                ]);
            }

            $this->response['status'] = true;
            $this->response['message'] = 'Leave balances saved successfully';
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = 'Error saving leave balances';
        }
        return response()->json($this->response, 500);
    }

    public function getLeaveBalance()
    {
        $this->response['status'] = false;
        try {
            $getleavebalance = LeaveBalance::first();
            if ($getleavebalance) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $getleavebalance;
                return response()->json($this->response, 200);
            } else {
                $this->response['message'] = Lang::get('messages.404');
                return response()->json($this->response, 404);
            }
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = 'Error fetching leave balance';
            return response()->json($this->response, 500);
        }
    }
}
