<?php

namespace App\Http\Controllers;

use App\Helpers\APIHelpers;
use App\Models\EmpInOut;
use App\Models\User;
use Carbon\Carbon;
use DateTime;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;

class TimeEntryController extends Controller
{
    protected $request;
    protected $response;
    protected $user;
    protected $validateRequest;
    protected $empInOut;

    public function __construct(Request $request, Validator $validateRequest, User $user, EmpInOut $empInOut)
    {
        $this->request = $request;
        $this->user = $user;
        $this->validateRequest = $validateRequest;
        $this->empInOut = $empInOut;
    }

    public function addtime(Request $request, $userId)
    {
        $this->response['status'] = false;
        try {
            $user = User::find($userId);
            if (!$user) {
                $response = APIHelpers::createAPIResponse(true, 404, 'User not found', null);
                return response()->json($response, 404);
            }
            $firstName = $user->firstName;

            if ($this->request->input('in_time') != null
                && $this->request->input('out_time') != null
                && $this->request->input('date') != null) {

                $inTime = $this->request->input('in_time');
                $outTime = $this->request->input('out_time');

                $existingEntries = EmpInOut::where('user_id', $user->id)
                    ->where('date', $this->request->input('date'))
                    ->where(function ($query) use ($inTime, $outTime) {
                        $query->where(function ($query) use ($inTime, $outTime) {
                            $query->whereBetween('in_time', [$inTime, $outTime])
                                ->orWhereBetween('out_time', [$inTime, $outTime]);
                        })
                            ->orWhere(function ($query) use ($inTime, $outTime) {
                                $query->where('in_time', '<', $inTime)
                                    ->where('out_time', '>', $outTime);
                            });
                    })
                    ->exists();

                if ($existingEntries) {
                    $response = APIHelpers::createAPIResponse(true, 400, 'Time entry conflict with existing entry', null);
                    return response()->json($response, 400);
                }

                $inTimeObj = new DateTime($inTime);
                $outTimeObj = new DateTime($outTime);
                $timeDiffernce = $inTimeObj->diff($outTimeObj);
                $timeDiffernce = $timeDiffernce->format('%H:%I:%S');

                $time = new EmpInOut();
                $time->user_id = $user->id;
                $time->date = $request->input('date');
                $time->in_time = $inTime;
                $time->out_time = $outTime;
                $time->duration = $timeDiffernce;
                $time->is_approved = $request->input('is_approved');

                if ($time->is_approved == null) {
                    $time->is_approved = 1;
                }

                $save = $time->save();
                
                if ($save) {
                    try {
                        \App\Models\Notification::insert([
                            'type' => 'Time-Entry',
                            'notification' => 'A new time entry has been added by ' . $firstName,
                            'user_id' => $user->id,
                            'data_id' => $time->id,
                        ]);
                    } catch (Exception $e) {
                        \Log::error('Notification failed for time entry: ' . $e->getMessage());
                    }
                }

                if ($save) {
                    $response = APIHelpers::createAPIResponse(false, 201, 'Record inserted successfully', null);
                    return response()->json($response, 201);
                } else {
                    $response = APIHelpers::createAPIResponse(true, 400, 'Record insertion failed', null);
                    return response()->json($response, 400);
                }
            }
        } catch (Exception $e) {
            $this->response['message'] = Lang::get('messages.500');
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function edittime(Request $request, $userId, $timeEntryId)
    {
        $response = ['status' => false];
        try {
            $timeEntry = EmpInOut::findOrFail($timeEntryId);

            $user = User::findOrFail($userId);
            $firstName = $user->firstName;

            $request->validate([
                'date' => 'required',
                'in_time' => 'required',
                'out_time' => 'required',
                // 'is_approved' => 'nullable|boolean'
            ]);

            $inTime = $request->input('in_time');
            $outTime = $request->input('out_time');

            $existingEntries = EmpInOut::where('user_id', $user->id)
                ->where('date', $request->input('date'))
                ->where('id', '!=', $timeEntryId)
                ->where(function ($query) use ($inTime, $outTime) {
                    $query->where(function ($query) use ($inTime, $outTime) {
                        $query->whereBetween('in_time', [$inTime, $outTime])
                            ->orWhereBetween('out_time', [$inTime, $outTime]);
                    })
                        ->orWhere(function ($query) use ($inTime, $outTime) {
                            $query->where('in_time', '<', $inTime)
                                ->where('out_time', '>', $outTime);
                        });
                })
                ->exists();

            if ($existingEntries) {
                $response = APIHelpers::createAPIResponse(true, 400, 'Time entry conflict with existing entry', null);
                return response()->json($response, 400);
            }

            $inTimeObj = new DateTime($inTime);
            $outTimeObj = new DateTime($outTime);
            $timeDifference = $inTimeObj->diff($outTimeObj);
            $timeDifference = $timeDifference->format('%H:%I:%S');

            $timeEntry->date = $request->input('date');
            $timeEntry->in_time = $inTime;
            $timeEntry->out_time = $outTime;
            $timeEntry->duration = $timeDifference;
            $timeEntry->is_approved = $request->input('is_approved', 1);

            $save = $timeEntry->save();
            if ($save) {
                // \App\Models\Notification::insert([
                //    'type' => 'Time-Entry',
                //    'notification' => 'A Time Entry Has Been Edited By ' . $firstName,
                //    'user_id' => $user->id,
                //    'data_id' => $timeEntry->id,
                // ]);
                $response = APIHelpers::createAPIResponse(false, 200, 'Record updated successfully', null);
                return response()->json($response, 200);
            } else {
                $response = APIHelpers::createAPIResponse(true, 400, 'Record update failed', null);
                return response()->json($response, 400);
            }
        } catch (ModelNotFoundException $e) {
            $response = APIHelpers::createAPIResponse(true, 404, $e->getMessage(), null);
            return response()->json($response, 404);
        } catch (ValidationException $e) {
            $response = APIHelpers::createAPIResponse(true, 422, $e->errors(), null);
            return response()->json($response, 422);
        } catch (Exception $e) {
            $response = APIHelpers::createAPIResponse(true, 500, $e->getMessage(), null);
            return response()->json($response, 500);
        }
    }

    public function show()
    {
        $user = auth()->user();
        if (isset($user) && $user !== null) {
            $approvedTime = EmpInOut::where('is_approved', '=', 1)
                ->join('users', 'emp_in_out.user_id', '=', 'users.id')
                ->where('users.user_logged', 1)
                ->select('emp_in_out.*', 'users.name', \DB::raw("CONCAT(users.firstName, ' ', users.lastName) as Name"))
                ->orderBy('emp_in_out.created_at', 'desc')
                ->get();

            $updatedTime = EmpInOut::where('status_flag', 'updated')
                ->join('users', 'emp_in_out.user_id', '=', 'users.id')
                ->where('users.user_logged', 1)
                ->select('emp_in_out.*', 'users.name', \DB::raw("CONCAT(users.firstName, ' ', users.lastName) as Name"))
                ->orderBy('emp_in_out.created_at', 'desc')
                ->get();

            $approvedTime->transform(function ($entry) {
                $entry->date = Carbon::parse($entry->date)->format('d-m-Y');
                return $entry;
            });

            $updatedTime->transform(function ($entry) {
                $entry->date = Carbon::parse($entry->date)->format('d-m-Y');
                return $entry;
            });

            $mergedTime = $approvedTime->merge($updatedTime);

            $response = APIHelpers::createAPIResponse(false, 200, '', $mergedTime);
            return response()->json($response, 200);
        } else {
            $this->response['message'] = Lang::get('messages.500');
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function showbyseprate($userId)
    {
        $user = User::find($userId);
        if (isset($user) && $user !== null) {
            $assignedUserIds = json_decode($user->assigned_users, true);
            if (!is_array($assignedUserIds)) {
                $assignedUserIds = [];
            }
    
            $userIds = array_merge([$userId], $assignedUserIds);
    
            $approvedTime = EmpInOut::whereIn('user_id', $userIds)
                ->where('is_approved', '=', 1)
                ->join('users', 'emp_in_out.user_id', '=', 'users.id')
                ->where('users.user_logged', 1)
                ->select('emp_in_out.*', 'users.name', \DB::raw("CONCAT(users.firstName, ' ', users.lastName) as Name"))
                ->orderBy('emp_in_out.created_at', 'desc')
                ->get();
    
            $updatedTime = EmpInOut::whereIn('user_id', $userIds)
                ->where('status_flag', 'updated')
                ->join('users', 'emp_in_out.user_id', '=', 'users.id')
                ->where('users.user_logged', 1)
                ->select('emp_in_out.*', 'users.name', \DB::raw("CONCAT(users.firstName, ' ', users.lastName) as Name"))
                ->orderBy('emp_in_out.created_at', 'desc')
                ->get();
    
            $approvedTime->transform(function ($entry) {
                $entry->date = Carbon::parse($entry->date)->format('d-m-Y');
                return $entry;
            });
    
            $updatedTime->transform(function ($entry) {
                $entry->date = Carbon::parse($entry->date)->format('d-m-Y');
                return $entry;
            });
    
            $mergedTime = $approvedTime->merge($updatedTime);
    
            $response = APIHelpers::createAPIResponse(false, 200, '', $mergedTime);
            return response()->json($response, 200);
        } else {
            $this->response['message'] = Lang::get('messages.500');
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    // public function ShowMissingTimeEntriesById($userId, $day, $month, $year)
    // {
    //     $user = User::find($userId);
    //     if (isset($user) && $user !== null) {
    //         $date = Carbon::createFromDate($year, $month, $day)->format('Y-m-d');
    //         $formattedDate = Carbon::createFromDate($year, $month, $day)->format('d-m-Y');

    //         $startTime = Carbon::createFromTimeString('10:00:00');
    //         $endTime = Carbon::createFromTimeString('20:00:00');

    //         $timeEntries = EmpInOut::where('user_id', $userId)
    //             ->where('date', $date)
    //             ->orderBy('in_time', 'asc')
    //             ->get();

    //         $missingEntries = [];
    //         $previousOutTime = $startTime;

    //         if ($timeEntries->isEmpty()) {
    //             // If no entries for the day, add the entire time range as missing
    //             $duration = $startTime->diffInMinutes($endTime);
    //             if ($duration > 1) {
    //                 $missingEntries[] = [
    //                     'user_id' => $userId,
    //                     'emp_id' => $user->name,
    //                     'date' => $formattedDate,
    //                     'in_time' => $startTime->format('h:i A'),
    //                     'out_time' => $endTime->format('h:i A'),
    //                     'duration' => $startTime->diff($endTime)->format('%H:%I:%S'),
    //                     // 'is_approved' => 1,
    //                 ];
    //             }
    //         } else {
    //             foreach ($timeEntries as $entry) {
    //                 $inTime = Carbon::createFromTimeString($entry->in_time);
    //                 $duration = $previousOutTime->diffInMinutes($inTime);
    //                 if ($previousOutTime->lt($inTime) && $duration > 1) {
    //                     $missingEntries[] = [
    //                         'user_id' => $userId,
    //                         'emp_id' => $user->name,
    //                         'date' => $formattedDate,
    //                         'in_time' => $previousOutTime->format('h:i A'),
    //                         'out_time' => $inTime->subMinute()->format('h:i A'),
    //                         'duration' => $previousOutTime->diff($inTime->subMinute())->format('%H:%I:%S'),
    //                         // 'is_approved' => 1,
    //                     ];
    //                 }
    //                 $previousOutTime = Carbon::createFromTimeString($entry->out_time);
    //             }

    //             $duration = $previousOutTime->diffInMinutes($endTime);
    //             if ($previousOutTime->lt($endTime) && $duration > 1) {
    //                 $missingEntries[] = [
    //                     'user_id' => $userId,
    //                     'emp_id' => $user->name,
    //                     'date' => $formattedDate,
    //                     'in_time' => $previousOutTime->addMinute()->format('h:i A'),
    //                     'out_time' => $endTime->format('h:i A'),
    //                     'duration' => $previousOutTime->diff($endTime)->format('%H:%I:%S'),
    //                     // 'is_approved' => 1,
    //                 ];
    //             }
    //         }

    //         $response = APIHelpers::createAPIResponse(false, 200, '', $missingEntries);
    //         return response()->json($response, 200);
    //     } else {
    //         $this->response['message'] = Lang::get('messages.500');
    //         $this->response['status'] = false;
    //     }
    //     return response()->json($this->response);
    // }

   
    public function ShowMissingTimeEntriesById($userId, $day, $month, $year)
    {
        $user = User::find($userId);
        if (isset($user) && $user !== null) {
            $date = Carbon::createFromDate($year, $month, $day)->format('Y-m-d');
            $formattedDate = Carbon::createFromDate($year, $month, $day)->format('d-m-Y');

            $startTime = Carbon::createFromTimeString('10:00:00');
            $endTime = Carbon::createFromTimeString('20:00:00');

            $timeEntries = EmpInOut::where('user_id', $userId)
                ->where('date', $date)
                ->orderBy('in_time', 'asc')
                ->get();

            $missingEntries = [];
            $previousOutTime = $startTime;

            if ($timeEntries->isEmpty()) {
                $duration = $startTime->diffInMinutes($endTime);
                if ($duration > 1) {
                    $missingEntries[] = [
                        'user_id' => $userId,
                        'name' => $user->firstName,
                        'emp_id' => $user->name,
                        'date' => $formattedDate,
                        'in_time' => $startTime->format('h:i A'),
                        'out_time' => $endTime->format('h:i A'),
                        'duration' => $startTime->diff($endTime)->format('%H:%I:%S'),
                        // 'is_approved' => 1,
                    ];
                }
            } else {
                foreach ($timeEntries as $entry) {
                    $inTime = Carbon::createFromTimeString($entry->in_time);
                    $duration = $previousOutTime->diffInMinutes($inTime);
                    if ($previousOutTime->lt($inTime) && $duration > 1) {
                        $missingEntries[] = [
                            'user_id' => $userId,
                            'name' => $user->firstName,
                            'emp_id' => $user->name,
                            'date' => $formattedDate,
                            'in_time' => $previousOutTime->format('h:i A'),
                            'out_time' => $inTime->subMinute()->format('h:i A'),
                            'duration' => $previousOutTime->diff($inTime->subMinute())->format('%H:%I:%S'),
                            // 'is_approved' => 1,
                        ];
                    }
                    $previousOutTime = Carbon::createFromTimeString($entry->out_time);
                }

                $duration = $previousOutTime->diffInMinutes($endTime);
                if ($previousOutTime->lt($endTime) && $duration > 1) {
                    $missingEntries[] = [
                        'user_id' => $userId,
                        'name' => $user->firstName,
                        'emp_id' => $user->name,
                        'date' => $formattedDate,
                        'in_time' => $previousOutTime->addMinute()->format('h:i A'),
                        'out_time' => $endTime->format('h:i A'),
                        'duration' => $previousOutTime->diff($endTime)->format('%H:%I:%S'),
                        // 'is_approved' => 1,
                    ];
                } else {
                    // $missingEntries[] = false;
                }
            }

            $response = APIHelpers::createAPIResponse(false, 200, '', $missingEntries);
            return response()->json($response, 200);
        } else {
            $this->response['message'] = Lang::get('messages.500');
            $this->response['status'] = false;
        }
        return response()->json($this->response);
    }

    public function showbyId($id)
    {
        $user = auth()->user();
        if (isset($user) && $user !== null) {
            $time = EmpInOut::find($id);

            if ($time != null) {
                $response = APIHelpers::createAPIResponse(false, 200, '', $time);
                return response()->json($response, 200);
            } else {
                $response = APIHelpers::createAPIResponse(true, 400, 'Bad input parameter', $time);
                return response()->json($response, 400);
            }
        } else {
            $this->response['message'] = Lang::get('messages.500');
            $this->response['status'] = false;

        }
        return response()->json($this->response);
    }

    public function UpdateStatus(Request $request, $id)
    {
        $time = EmpInOut::find($id);
        $time->is_approved = $request->input('is_approved');
        $time->status_flag = 'updated';
        $save = $time->save();

        if ($save) {
            $notificationMessage = '';
            $updatedBy = $this->request->input('userName');
            if ($request->input('is_approved') == 0) {
                $notificationMessage = "Your time entry was approved by $updatedBy.";
            } elseif ($request->input('is_approved') == 2) {
                $notificationMessage = "Your time entry was rejected by $updatedBy.";
            }

            if (!empty($notificationMessage)) {
                $noti = \App\Models\Notification::insert([
                    'type' => 'Time-Entry Status',
                    'notification' => $notificationMessage,
                    'user_id' => $time->user_id,
                    'data_id' => $id,
                ]);
            }

            if ($save) {
                $response = APIHelpers::createAPIResponse(false, 201, 'Record inserted successfully', null);
                return response()->json($response, 201);
            } else {
                $response = APIHelpers::createAPIResponse(true, 400, 'Record insertion failed', null);
                return response()->json($response, 400);
            }
        }
        return response()->json($this->response);
    }

}
