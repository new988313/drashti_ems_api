<?php

namespace App\Http\Controllers;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificationController extends Controller
{
    /**
     * Store a new notification in the database.
     *
     * @param Request $request
     * @return \Illuminate\Http\Respon se
     */

    public function fetchUserNotifications($Id)
    {
        // $userId = Auth::id();
        $notifications = Notification::where('id', $Id)->get();

        return response()->json($notifications);
    }

    public function fetchAllNotifications()
    {
        $notifications = Notification::all();
        return response()->json($notifications);
    }
    
    public function fetchAdminNotifications()
    {
        $adminId = Auth::id(); 
    
        $notifications = Notification::where(function($query) use ($adminId) {
                $query->whereIn('type', ['Birthday', 'Upcoming Event', 'New Holiday'])
                      ->where('user_id', $adminId) 
                      ->orWhere(function($query) use ($adminId) {
                          $query->whereIn('type', ['Project Activity', 'Issue Activity', 'Milestone Activity'])
                                ->where('user_id', $adminId);
                      })
                      ->orWhere(function($query) {
                          $query->whereIn('type', ['Leave Ticket', 'Resign-Letter', 'Time-Entry', 'Task Update', 'New Task'])
                                ->orWhere(function($query) {
                                    $query->where('type', 'Leave Status')
                                          ->where('notification', 'like', '%Their%');
                                });
                      });
            })
            ->where('readed', 0)
            ->join('users', 'notifications.user_id', '=', 'users.id') 
            ->where('users.user_logged', 1) 
            ->orderBy('notifications.created_at', 'desc')
            ->select('notifications.*') 
            ->get()
            ->groupBy('type');
    
        return response()->json($notifications);
    }

    public function ReadedAdminNotifications()
    {
        $adminId = Auth::id(); 
    
        $notifications = Notification::where(function($query) use ($adminId) {
                $query->whereIn('type', ['Birthday', 'Upcoming Event', 'New Holiday'])
                      ->where('user_id', $adminId) 
                      ->orWhere(function($query) use ($adminId) {
                          $query->whereIn('type', ['Project Activity', 'Issue Activity', 'Milestone Activity'])
                                ->where('user_id', $adminId);
                      })
                      ->orWhere(function($query) {
                          $query->whereIn('type', ['Leave Ticket', 'Resign-Letter', 'Time-Entry', 'Task Update', 'New Task'])
                                ->orWhere(function($query) {
                                    $query->where('type', 'Leave Status')
                                          ->where('notification', 'like', '%Their%');
                                });
                      });
            })
            ->where('readed', 1)
            ->join('users', 'notifications.user_id', '=', 'users.id') 
            ->where('users.user_logged', 1) 
            ->orderBy('notifications.created_at', 'desc')
            ->select('notifications.*') 
            ->get()
            ->groupBy('type');
    
        return response()->json($notifications);
    }

    public function fetchEmployeeNotifications()
    { 
        $user = auth()->user();
        
        $notifications = Notification::where(function($query) use ($user) {
            $query->whereIn('type', [''])
                  ->orWhere(function($query) use ($user) {
                      $query->whereIn('type', ['Upcoming Event','Birthday','Salary-Slip', 'Leave Status', 'Resignation Status', 'New Holiday', 'Time-Entry Status', 'Task Update', 'New Task', 'Project Activity', 'Issue Activity', 'Milestone Activity'])
                            ->where('user_id', $user->id);
                  });
        })->where('readed', 0)->orderBy('created_at', 'desc')->get()->groupBy('type');
        
        return response()->json($notifications);
    }

    public function ReadedEmployeeNotifications()
    { 
        $user = auth()->user();
        
        $notifications = Notification::where(function($query) use ($user) {
            $query->whereIn('type', [ '' ])
                  ->orWhere(function($query) use ($user) {
                      $query->whereIn('type', ['Upcoming Event','Birthday','Salary-Slip', 'Leave Status', 'Resignation Status', 'New Holiday', 'Time-Entry Status', 'Task Update', 'New Task', 'Project Activity', 'Issue Activity', 'Milestone Activity'])
                            ->where('user_id', $user->id);
                  });
        })->where('readed', 1)->orderBy('created_at', 'desc')->get()->groupBy('type');
        
        return response()->json($notifications);
    }

    public function markNotificationAsRead($notificationId)
    {
        $notification = Notification::find($notificationId);
        if ($notification) {
            $notification->update(['readed' => 1]);
            return response()->json(['message' => 'Notification marked as read.']);
        } else {
            return response()->json(['message' => 'Notification not found.'], 404);
        }
    }

    public function markNotificationAsView($notificationId)
    {
        $notification = Notification::find($notificationId);
        if ($notification) {
            $notification->update(['is_view' => 1]);
            return response()->json(['message' => 'Notification marked as view.']);
        } else {
            return response()->json(['message' => 'Notification not found.'], 404);
        }
    }

    public function markFetchedEmployeeNotificationsAsRead()
    {
        $user = auth()->user();
        $this->response = ['status' => false, 'message' => '', 'data' => []];

        try {
        $notifications = Notification::where(function($query) use ($user) {
            $query->whereIn('type', [''])
                  ->orWhere(function($query) use ($user) {
                      $query->whereIn('type', ['Upcoming Event','Birthday','Salary-Slip', 'Leave Status', 'Resignation Status', 'New Holiday', 'Time-Entry Status', 'Task Update', 'New Task', 'Project Activity', 'Issue Activity', 'Milestone Activity'])
                            ->where('user_id', $user->id);
                  });
        })->where('readed', 0)->get();

        $updatedCount = Notification::whereIn('id', $notifications->pluck('id'))->update(['readed' => 1]);

        // return response()->json(['message' => 'Fetched notifications marked as read.']);
        if ($updatedCount > 0) {
            $this->response['status'] = true;
            $this->response['message'] = "Fetched employee notifications marked as read.";
            $this->response['data'] = $notifications->pluck('id');
        } else {
            $this->response['message'] = "Failed employee notifications marked as read.";
            return response()->json($this->response, 500);
        }
    } catch (Exception $e) {
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }

    return response()->json($this->response);
    }

    public function markFetchedAdminNotificationsAsRead()
    {
        $adminId = Auth::id(); 
        $this->response = ['status' => false, 'message' => '', 'data' => []];

        try {
        $notifications = Notification::where(function($query) use ($adminId) {
                $query->whereIn('type', ['Birthday', 'Upcoming Event', 'New Holiday'])
                      ->where('user_id', $adminId) 
                      ->orWhere(function($query) use ($adminId) {
                          $query->whereIn('type', ['Project Activity', 'Issue Activity', 'Milestone Activity'])
                                ->where('user_id', $adminId);
                      })
                      ->orWhere(function($query) {
                          $query->whereIn('type', ['Leave Ticket', 'Resign-Letter', 'Time-Entry', 'Task Update', 'New Task'])
                                ->orWhere(function($query) {
                                    $query->where('type', 'Leave Status')
                                          ->where('notification', 'like', '%Their%');
                                });
                      });
            })
            ->where('readed', 0)
            ->join('users', 'notifications.user_id', '=', 'users.id') 
            ->where('users.user_logged', 1) 
            ->select('notifications.id') 
            ->get();

            $updatedCount = Notification::whereIn('id', $notifications->pluck('id'))->update(['readed' => 1]);

        // return response()->json(['message' => 'Fetched admin notifications marked as read.']);
        if ($updatedCount > 0) {
            $this->response['status'] = true;
            $this->response['message'] = "Fetched admin notifications marked as read.";
            $this->response['data'] = $notifications->pluck('id');
        } else {
            $this->response['message'] = "Failed admin notifications marked as read.";
            return response()->json($this->response, 500);
        }
    } catch (Exception $e) {
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }

    return response()->json($this->response);
    }

    public function markFetchedEmployeeNotificationsAsReadByType($type)
    {

        $user = auth()->user();
        
        $this->response = ['status' => false, 'message' => '', 'data' => []];

        try {
        $notifications = Notification::where(function($query) use ($user, $type) {
            $query->where('type', $type)
                  ->where('user_id', $user->id);
        })->where('readed', 0)->get();

        $updatedCount = Notification::whereIn('id', $notifications->pluck('id'))->update(['readed' => 1]);

         if ($updatedCount > 0) {
            $this->response['status'] = true;
            $this->response['message'] = "Fetched $type notifications marked as read.";
            $this->response['data'] = $notifications->pluck('id');
        } else {
            $this->response['message'] = "Failed to mark $type notifications as read.";
            return response()->json($this->response, 500);
        }
    } catch (Exception $e) {
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }

    return response()->json($this->response);
    }

    public function markFetchedAdminNotificationsAsReadByType($type)
    {
        $this->response = ['status' => false, 'message' => '', 'data' => []];

        try {
        $notifications = Notification::where(function($query) use ($type) {
                $query->where('type', $type)
                      ->orWhere(function($query) use ($type) {
                          $query->where('type', $type)
                                ->where('notification', 'like', '%Their%');
                      });
            })
            ->where('readed', 0)
            ->join('users', 'notifications.user_id', '=', 'users.id') 
            ->where('users.user_logged', 1) 
            ->select('notifications.id') 
            ->get();

            $updatedCount = Notification::whereIn('id', $notifications->pluck('id'))->update(['readed' => 1]);

            if ($updatedCount > 0) {
                $this->response['status'] = true;
                $this->response['message'] = "Fetched $type notifications marked as read.";
                $this->response['data'] = $notifications->pluck('id');
            } else {
                $this->response['message'] = "Failed to mark $type notifications as read.";
                return response()->json($this->response, 500);
            }
        } catch (Exception $e) {
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }

        return response()->json($this->response);
    }

}
