<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\TaskManagement;
use App\Models\User;
use Auth;
use Lang;
// use Notification;
use App\Models\Notification;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class TaskManagementController extends Controller
{
    /**
     * Create a new task.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */

    protected function logActivity(TaskManagement $task, string $description)
    {
        $activityLogs = json_decode($task->activity_logs, true) ?? [];
        
        $activityLogs[] = [
            'description' => $description,
            'timestamp' => Carbon::now()->format('d-m-Y h:i A'),
            'user' => Auth::user()->firstName, 
        ];
        
        $task->activity_logs = json_encode($activityLogs);
        $task->save();
    }

    public function createTask(Request $request)
{
    $user = Auth::user();
    try {
        $rules = [
            'task' => 'required',
            'project_name' => 'required',
            'task_date_time' => 'required',
            'description' => 'required',
            'status' => 'required',
            'sub_tasks' => 'nullable',
            'sub_tasks.*.name' => 'nullable|string',
            'sub_tasks.*.status' => 'nullable|string',
            'sub_tasks.*.details' => 'nullable|string',
            'task_deliver_date' => 'nullable|date',
        ];

        if ($user->hasRole('Super Admin')) {
            $rules['developer_name'] = 'required';
            $rules['developer_user_id'] = 'required';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.400');
            $this->response['error'] = $validator->errors();
            return response()->json($this->response, 400);
        }

        $validatedData = $validator->validated();

        if ($user->hasRole('Employee')) {
            $validatedData['assign_by'] = $user->id;
            $validatedData['developer_name'] = $user->firstName;
            $validatedData['developer_user_id'] = $user->id;
        } elseif ($user->hasRole('Super Admin')) {
            $validatedData['assign_by'] = $user->id;
        }

        if (isset($validatedData['sub_tasks'])) {
            $validatedData['sub_tasks'] = json_encode($validatedData['sub_tasks']);
        }

        $projectName = $validatedData['project_name'];
        $taskCount = \App\Models\TaskManagement::where('project_name', $projectName)->count();
        $nextTaskNumber = $taskCount + 1;
        $validatedData['project_task_id'] = $projectName . '_' . $nextTaskNumber;

        // The deliver date will be saved automatically if present in $validatedData
        $task = TaskManagement::create($validatedData);
        $this->logActivity($task, "Task '{$validatedData['task']}' created by {$user->firstName}.");

        $subTaskDetails = '';
        if (isset($validatedData['sub_tasks'])) {
            $subTasks = json_decode($validatedData['sub_tasks'], true);
            foreach ($subTasks as $subTask) {
                if (!empty($subTask['name'])) {
                    $subTaskDetails .= "Sub-task: {$subTask['name']} (Status: {$subTask['status']})\n";
                }
            }
        }

        $notificationMessage = "New task '{$validatedData['task']}' for project '{$validatedData['project_name']}' has been created.\n";
        if (!empty($subTaskDetails)) {
            $notificationMessage .= "Sub-tasks:\n" . $subTaskDetails;
        }

        if ($user->hasRole('Employee')) {
            $superAdmin = User::role('Super Admin')->first();
            if ($superAdmin) {
                \App\Models\Notification::insert([
                    'type' => 'New Task',
                    'notification' => $notificationMessage,
                    'user_id' => $superAdmin->id,
                    'data_id' => $task->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } elseif ($user->hasRole('Super Admin')) {
            $developer = User::find($validatedData['developer_user_id']);
            if ($developer) {
                \App\Models\Notification::insert([
                    'type' => 'New Task',
                    'notification' => $notificationMessage,
                    'user_id' => $developer->id,
                    'data_id' => $task->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        $this->response['data'] = $task;
        return response()->json($this->response);

    } catch (\Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}

//     public function createTask(Request $request)
// {
//     $user = Auth::user();
//     try {
//         $rules = [
//             'task' => 'required',
//             'project_name' => 'required',
//             'task_date_time' => 'required',
//             'description' => 'required',
//             'status' => 'required',
//             'sub_tasks' => 'nullable',
//             'sub_tasks.*.name' => 'nullable|string',
//             'sub_tasks.*.status' => 'nullable|string',
//             'sub_tasks.*.details' => 'nullable|string',
//         ];

//         if ($user->hasRole('Super Admin')) {
//             $rules['developer_name'] = 'required';
//             $rules['developer_user_id'] = 'required';
//         }

//         $validator = Validator::make($request->all(), $rules);

//         if ($validator->fails()) {
//             $this->response['status'] = false;
//             $this->response['message'] = Lang::get('messages.400');
//             $this->response['error'] = $validator->errors();
//             return response()->json($this->response, 400);
//         }

//         $validatedData = $validator->validated();

//         if ($user->hasRole('Employee')) {
//             $validatedData['assign_by'] = $user->id;
//             $validatedData['developer_name'] = $user->firstName;
//             $validatedData['developer_user_id'] = $user->id;
//         } elseif ($user->hasRole('Super Admin')) {
//             $validatedData['assign_by'] = $user->id;
//         }

//         if (isset($validatedData['sub_tasks'])) {
//             $validatedData['sub_tasks'] = json_encode($validatedData['sub_tasks']);
//         }

//         $projectName = $validatedData['project_name'];
//         $taskCount = \App\Models\TaskManagement::where('project_name', $projectName)->count();
//         $nextTaskNumber = $taskCount + 1;
//         $validatedData['project_task_id'] = $projectName . '_' . $nextTaskNumber;

//         $task = TaskManagement::create($validatedData);
//         $this->logActivity($task, "Task '{$validatedData['task']}' created by {$user->firstName}.");

//         $subTaskDetails = '';
//         if (isset($validatedData['sub_tasks'])) {
//             $subTasks = json_decode($validatedData['sub_tasks'], true);
//             foreach ($subTasks as $subTask) {
//                 if (!empty($subTask['name'])) {
//                     $subTaskDetails .= "Sub-task: {$subTask['name']} (Status: {$subTask['status']})\n";
//                 }
//             }
//         }

//         $notificationMessage = "New task '{$validatedData['task']}' for project '{$validatedData['project_name']}' has been created.\n";
//         if (!empty($subTaskDetails)) {
//             $notificationMessage .= "Sub-tasks:\n" . $subTaskDetails;
//         }

//         if ($user->hasRole('Employee')) {
//             $superAdmin = User::role('Super Admin')->first();
//             if ($superAdmin) {
//                 \App\Models\Notification::insert([
//                     'type' => 'New Task',
//                     'notification' => $notificationMessage,
//                     'user_id' => $superAdmin->id,
//                     'data_id' => $task->id,
//                     'created_at' => now(),
//                     'updated_at' => now(),
//                 ]);
//             }
//         } elseif ($user->hasRole('Super Admin')) {
//             $developer = User::find($validatedData['developer_user_id']);
//             if ($developer) {
//                 \App\Models\Notification::insert([
//                     'type' => 'New Task',
//                     'notification' => $notificationMessage,
//                     'user_id' => $developer->id,
//                     'data_id' => $task->id,
//                     'created_at' => now(),
//                     'updated_at' => now(),
//                 ]);
//             }
//         }

//         $this->response['status'] = true;
//         $this->response['message'] = Lang::get('messages.200');
//         $this->response['data'] = $task;
//         return response()->json($this->response);

//     } catch (\Exception $e) {
//         $this->response['status'] = false;
//         $this->response['message'] = $e->getMessage();
//         return response()->json($this->response, 500);
//     }
// }



// public function updateTask(Request $request, $taskId)
// {
//     $user = Auth::user();

//     if (!$user) {
//         return response()->json(['status' => false, 'message' => 'User not authenticated'], 401);
//     }

//     try {
//         $rules = [
//             'task' => 'sometimes|required',
//             'project_name' => 'sometimes|required',
//             'task_date_time' => 'sometimes|required',
//             'description' => 'sometimes|required',
//             'status' => 'sometimes|required',
//             'sub_tasks' => 'sometimes|string',
//         ];

//         if ($user->hasRole('Super Admin')) {
//             $rules['developer_name'] = 'sometimes|required';
//             $rules['developer_user_id'] = 'sometimes|required';
//         }

//         $validator = Validator::make($request->all(), $rules);

//         if ($validator->fails()) {
//             return response()->json(['status' => false, 'message' => Lang::get('messages.400'), 'error' => $validator->errors()], 400);
//         }

//         $task = TaskManagement::find($taskId);
//         if (!$task) {
//             return response()->json(['status' => false, 'message' => Lang::get('messages.task_not_found')], 404);
//         }  
  
//         $originalTask = $task->toArray();  
//         $originalSubTasks = json_decode($task->sub_tasks, true);    
  
//         $validatedData = array_merge($task->toArray(), $validator->validated());  

//         $taskChanged = false;
//         $changes = [];
//         foreach (['task', 'project_name', 'task_date_time', 'description', 'status'] as $field) {
//             if (isset($validatedData[$field]) && $validatedData[$field] !== $originalTask[$field]) {
//                 $taskChanged = true;
//                 if ($field === 'description') {
//                     $originalDescriptionText = $this->extractTextFromDescription($originalTask[$field]);
//                     $newDescriptionText = $this->extractTextFromDescription($validatedData[$field]);
//                     $changes[] = ucfirst($field) . " changed from '{$originalDescriptionText}' to '{$newDescriptionText}'";
//                 } else {
//                     $changes[] = ucfirst($field) . " changed from '{$originalTask[$field]}' to '{$validatedData[$field]}'";
//                 }
//             }
//         }

//         if ($user->hasRole('Employee')) {
//             $validatedData['assign_by'] = $user->id;
//             $validatedData['developer_name'] = $user->firstName;
//             $validatedData['developer_user_id'] = $user->id;
//         } elseif ($user->hasRole('Super Admin')) {
//             $validatedData['assign_by'] = $user->id;
//         }

//         $task->update($validatedData);

//         if ($taskChanged) {
//             $changeLog = implode(", ", $changes);
//             \Log::info('Task Change Log:', ['changeLog' => $changeLog]);
//             $this->logActivity($task, "Task '{$task->task}' updated by {$user->firstName}. Changes: {$changeLog}");
//         }

//         $subTaskChanges = [];
//         if (isset($validatedData['sub_tasks'])) {
//             $newSubTasks = json_decode($validatedData['sub_tasks'], true); 

//             if ($newSubTasks !== $originalSubTasks) {
//                 foreach ($newSubTasks as $index => $newSubTask) {
//                     $originalSubTask = isset($originalSubTasks[$index]) ? $originalSubTasks[$index] : null;

//                     if (!$originalSubTask) {
//                         continue;
//                     }

//                     $subTaskChange = [];
//                     if (trim(strtolower($newSubTask['name'])) !== trim(strtolower($originalSubTask['name']))) {
//                         $subTaskChange[] = "Name changed from '{$originalSubTask['name']}' to '{$newSubTask['name']}'";
//                     }

//                     if ($newSubTask['status'] !== $originalSubTask['status']) {
//                         $subTaskChange[] = "Status changed from '{$originalSubTask['status']}' to '{$newSubTask['status']}'";
//                     }

//                     if ($newSubTask['details'] !== $originalSubTask['details']) {
//                         $originalDetailsText = $this->extractTextFromDescription($originalSubTask['details']);
//                         $newDetailsText = $this->extractTextFromDescription($newSubTask['details']);
//                         $subTaskChange[] = "Details changed from '{$originalDetailsText}' to '{$newDetailsText}'";
//                     }

//                     if (!empty($subTaskChange)) {
//                         $subTaskChanges[] = "Sub-task '{$newSubTask['name']}' updated: " . implode(", ", $subTaskChange);
//                         $this->logActivity($task, "Sub-task '{$newSubTask['name']}' updated: " . implode(", ", $subTaskChange) . " by {$user->firstName}.");
//                     }
//                 }

//                 $task->sub_tasks = json_encode($newSubTasks);
//                 $task->save();
//             }
//         }

//         $descriptionText = $this->extractTextFromDescription($validatedData['description']);

//         $notificationMessage = "Task of {$validatedData['project_name']} updated by {$user->firstName}.";
//         if ($taskChanged) {
//             $notificationMessage .= " Changes: " . implode(", ", $changes);
//         }
//         if (!empty($subTaskChanges)) {
//             $notificationMessage .= " Sub-task changes: " . implode("; ", $subTaskChanges);
//         }
//         // if ($descriptionText) {
//         //     $notificationMessage .= " Description: {$descriptionText}";
//         // }

//         if ($user->hasRole('Employee')) {
//             $superAdmin = User::role('Super Admin')->first();
//             if ($superAdmin) {
//                 \App\Models\Notification::insert([ 
//                     'type' => 'Task Update',
//                     'notification' => $notificationMessage,
//                     'user_id' => $superAdmin->id,
//                     'data_id' => $task->id,
//                     'created_at' => now(),
//                     'updated_at' => now(),
//                 ]);
//             }
//         } elseif ($user->hasRole('Super Admin')) {
//             $developer = User::find($validatedData['developer_user_id']);
//             if ($developer) {
//                 \App\Models\Notification::insert([
//                     'type' => 'Task Update',
//                     'notification' => $notificationMessage,
//                     'user_id' => $developer->id,
//                     'data_id' => $task->id,
//                     'created_at' => now(),
//                     'updated_at' => now(),
//                 ]);
//             }
//         }

//         return response()->json(['status' => true, 'message' => Lang::get('messages.200'), 'data' => $task]);

//     } catch (\Exception $e) {
//         \Log::error('Exception:', ['message' => $e->getMessage()]);
//         return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
//     }
// }

// public function updateTask(Request $request, $taskId)
// {
//     $user = Auth::user();

//     if (!$user) {
//         return response()->json(['status' => false, 'message' => 'User not authenticated'], 401);
//     }

//     try {
//         $rules = [
//             'task' => 'sometimes|required',
//             'project_name' => 'sometimes|required',
//             'task_date_time' => 'sometimes|required',
//             'description' => 'sometimes|required',
//             'status' => 'sometimes|required',
//             'sub_tasks' => 'sometimes|string',
//         ];

//         if ($user->hasRole('Super Admin')) {
//             $rules['developer_name'] = 'sometimes|required';
//             $rules['developer_user_id'] = 'sometimes|required';
//         }

//         $validator = Validator::make($request->all(), $rules);

//         if ($validator->fails()) {
//             return response()->json(['status' => false, 'message' => Lang::get('messages.400'), 'error' => $validator->errors()], 400);
//         }

//         $task = TaskManagement::find($taskId);
//         if (!$task) {
//             return response()->json(['status' => false, 'message' => Lang::get('messages.task_not_found')], 404);
//         }  
  
//         $originalTask = $task->toArray();  
//         $originalSubTasks = json_decode($task->sub_tasks, true);    
  
//         $validatedData = array_merge($task->toArray(), $validator->validated());  

//         $taskChanged = false;
//         $changes = [];
//         foreach (['task', 'project_name', 'task_date_time', 'description', 'status', 'developer_user_id'] as $field) {
//             if (isset($validatedData[$field]) && $validatedData[$field] !== $originalTask[$field]) {
//                 $taskChanged = true;
//                 if ($field === 'description') {
//                     $originalDescriptionText = $this->extractTextFromDescription($originalTask[$field]);
//                     $newDescriptionText = $this->extractTextFromDescription($validatedData[$field]);
//                     $changes[] = ucfirst($field) . " changed from '{$originalDescriptionText}' to '{$newDescriptionText}'";
//                 } elseif ($field === 'task_date_time') {
//                     $originalDateTime = Carbon::parse($originalTask[$field])->format('d-m-Y h:i A');
//                     $newDateTime = Carbon::parse($validatedData[$field])->format('d-m-Y h:i A');
//                     $changes[] = ucfirst($field) . " changed from '{$originalDateTime}' to '{$newDateTime}'";
//                 } elseif ($field === 'developer_user_id') {
//                     $oldDev = \App\Models\User::find($originalTask[$field]);
//                     $newDev = \App\Models\User::find($validatedData[$field]);
//                     $oldName = $oldDev ? $oldDev->firstName : $originalTask[$field];
//                     $newName = $newDev ? $newDev->firstName : $validatedData[$field];
//                     $changes[] = "Developer changed from '{$oldName}' to '{$newName}'";
//                 } else {
//                     $changes[] = ucfirst($field) . " changed from '{$originalTask[$field]}' to '{$validatedData[$field]}'";
//                 }
//             }
//         }

//         if ($user->hasRole('Employee')) {
//             $validatedData['assign_by'] = $user->id;
//             $validatedData['developer_name'] = $user->firstName;
//             $validatedData['developer_user_id'] = $user->id;
//         } elseif ($user->hasRole('Super Admin')) {
//             $validatedData['assign_by'] = $user->id;
//         }

//         $task->update($validatedData);

//         if ($taskChanged) {
//             $changeLog = implode(", ", $changes);
//             \Log::info('Task Change Log:', ['changeLog' => $changeLog]);
//             $this->logActivity($task, "Task '{$task->task}' updated by {$user->firstName}. Changes: {$changeLog}");
//         }

//         $subTaskChanges = [];
//         if (isset($validatedData['sub_tasks'])) {
//             $newSubTasks = json_decode($validatedData['sub_tasks'], true); 

//             if ($newSubTasks !== $originalSubTasks) {
//                 foreach ($newSubTasks as $index => $newSubTask) {
//                     $originalSubTask = isset($originalSubTasks[$index]) ? $originalSubTasks[$index] : null;

//                     if (!$originalSubTask) {
//                         continue;
//                     }

//                     $subTaskChange = [];
//                     if (trim(strtolower($newSubTask['name'])) !== trim(strtolower($originalSubTask['name']))) {
//                         $subTaskChange[] = "Name changed from '{$originalSubTask['name']}' to '{$newSubTask['name']}'";
//                     }

//                     if ($newSubTask['status'] !== $originalSubTask['status']) {
//                         $subTaskChange[] = "Status changed from '{$originalSubTask['status']}' to '{$newSubTask['status']}'";
//                     }

//                     if ($newSubTask['details'] !== $originalSubTask['details']) {
//                         $originalDetailsText = $this->extractTextFromDescription($originalSubTask['details']);
//                         $newDetailsText = $this->extractTextFromDescription($newSubTask['details']);
//                         $subTaskChange[] = "Details changed from '{$originalDetailsText}' to '{$newDetailsText}'";
//                     }

//                     if (!empty($subTaskChange)) {
//                         $subTaskChanges[] = "Sub-task '{$newSubTask['name']}' updated: " . implode(", ", $subTaskChange);
//                         $this->logActivity($task, "Sub-task '{$newSubTask['name']}' updated: " . implode(", ", $subTaskChange) . " by {$user->firstName}.");
//                     }
//                 }

//                 $task->sub_tasks = json_encode($newSubTasks);
//                 $task->save();
//             }
//         }

//         $descriptionText = $this->extractTextFromDescription($validatedData['description']);

//         $notificationMessage = "Task of {$validatedData['project_name']} updated by {$user->firstName}.";
//         if ($taskChanged) {
//             $notificationMessage .= " Changes: " . implode(", ", $changes);
//         }
//         if (!empty($subTaskChanges)) {
//             $notificationMessage .= " Sub-task changes: " . implode("; ", $subTaskChanges);
//         }
//         // if ($descriptionText) {
//         //     $notificationMessage .= " Description: {$descriptionText}";
//         // }

//         if ($user->hasRole('Employee')) {
//             $superAdmin = User::role('Super Admin')->first();
//             if ($superAdmin) {
//                 \App\Models\Notification::insert([ 
//                     'type' => 'Task Update',
//                     'notification' => $notificationMessage,
//                     'user_id' => $superAdmin->id,
//                     'data_id' => $task->id,
//                     'created_at' => now(),
//                     'updated_at' => now(),
//                 ]);
//             }
//         } elseif ($user->hasRole('Super Admin')) {
//             $developer = User::find($validatedData['developer_user_id']);
//             if ($developer) {
//                 \App\Models\Notification::insert([
//                     'type' => 'Task Update',
//                     'notification' => $notificationMessage,
//                     'user_id' => $developer->id,
//                     'data_id' => $task->id,
//                     'created_at' => now(),
//                     'updated_at' => now(),
//                 ]);
//             }
//         }

//         return response()->json(['status' => true, 'message' => Lang::get('messages.200'), 'data' => $task]);

//     } catch (\Exception $e) {
//         \Log::error('Exception:', ['message' => $e->getMessage()]);
//         return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
//     }
// }

public function updateTask(Request $request, $taskId)
{
    $user = Auth::user();

    if (!$user) {
        return response()->json(['status' => false, 'message' => 'User not authenticated'], 401);
    }

    try {
        $rules = [
            'task' => 'sometimes|required',
            'project_name' => 'sometimes|required',
            'task_date_time' => 'sometimes|required',
            'description' => 'sometimes|required',
            'status' => 'sometimes|required',
            'sub_tasks' => 'sometimes|string',
            'task_deliver_date' => 'nullable|date', 
        ];

        if ($user->hasRole('Super Admin')) {
            $rules['developer_name'] = 'sometimes|required';
            $rules['developer_user_id'] = 'sometimes|required';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => Lang::get('messages.400'), 'error' => $validator->errors()], 400);
        }

        $task = TaskManagement::find($taskId);
        if (!$task) {
            return response()->json(['status' => false, 'message' => Lang::get('messages.task_not_found')], 404);
        }  

        $originalTask = $task->toArray();  
        $originalSubTasks = json_decode($task->sub_tasks, true);    

        $validatedData = array_merge($task->toArray(), $validator->validated());  

        $taskChanged = false;
        $changes = [];
        foreach (['task', 'project_name', 'task_date_time', 'description', 'status', 'developer_user_id', 'task_deliver_date'] as $field) { // <-- Added to change log
            if (isset($validatedData[$field]) && $validatedData[$field] !== $originalTask[$field]) {
                $taskChanged = true;
                if ($field === 'description') {
                    $originalDescriptionText = $this->extractTextFromDescription($originalTask[$field]);
                    $newDescriptionText = $this->extractTextFromDescription($validatedData[$field]);
                    $changes[] = ucfirst($field) . " changed from '{$originalDescriptionText}' to '{$newDescriptionText}'";
                } elseif ($field === 'task_date_time' || $field === 'task_deliver_date') { // <-- Added deliver date formatting
                    $originalDateTime = $originalTask[$field] ? \Carbon\Carbon::parse($originalTask[$field])->format('d-m-Y h:i A') : 'N/A';
                    $newDateTime = $validatedData[$field] ? \Carbon\Carbon::parse($validatedData[$field])->format('d-m-Y h:i A') : 'N/A';
                    $changes[] = ucfirst(str_replace('_', ' ', $field)) . " changed from '{$originalDateTime}' to '{$newDateTime}'";
                } elseif ($field === 'developer_user_id') {
                    $oldDev = \App\Models\User::find($originalTask[$field]);
                    $newDev = \App\Models\User::find($validatedData[$field]);
                    $oldName = $oldDev ? $oldDev->firstName : $originalTask[$field];
                    $newName = $newDev ? $newDev->firstName : $validatedData[$field];
                    $changes[] = "Developer changed from '{$oldName}' to '{$newName}'";
                } else {
                    $changes[] = ucfirst($field) . " changed from '{$originalTask[$field]}' to '{$validatedData[$field]}'";
                }
            }
        }

        if ($user->hasRole('Employee')) {
            $validatedData['assign_by'] = $user->id;
            $validatedData['developer_name'] = $user->firstName;
            $validatedData['developer_user_id'] = $user->id;
        } elseif ($user->hasRole('Super Admin')) {
            $validatedData['assign_by'] = $user->id;
        }

        if (
            isset($validatedData['project_name']) &&
            $validatedData['project_name'] !== $originalTask['project_name']
        ) {
            $projectName = $validatedData['project_name'];
            $taskCount = \App\Models\TaskManagement::where('project_name', $projectName)->count();
            $nextTaskNumber = $taskCount + 1;
            $validatedData['project_task_id'] = $projectName . '_' . $nextTaskNumber;
            $changes[] = "Project Task ID regenerated to '{$validatedData['project_task_id']}'";
        }

        $task->update($validatedData);

        if ($taskChanged) {
            $changeLog = implode(", ", $changes);
            \Log::info('Task Change Log:', ['changeLog' => $changeLog]);
            $this->logActivity($task, "Task '{$task->task}' updated by {$user->firstName}. Changes: {$changeLog}");
        }

        $subTaskChanges = [];
        if (isset($validatedData['sub_tasks'])) {
            $newSubTasks = json_decode($validatedData['sub_tasks'], true); 

            if ($newSubTasks !== $originalSubTasks) {
                foreach ($newSubTasks as $index => $newSubTask) {
                    $originalSubTask = isset($originalSubTasks[$index]) ? $originalSubTasks[$index] : null;

                    if (!$originalSubTask) {
                        continue;
                    }

                    $subTaskChange = [];
                    if (trim(strtolower($newSubTask['name'])) !== trim(strtolower($originalSubTask['name']))) {
                        $subTaskChange[] = "Name changed from '{$originalSubTask['name']}' to '{$newSubTask['name']}'";
                    }

                    if ($newSubTask['status'] !== $originalSubTask['status']) {
                        $subTaskChange[] = "Status changed from '{$originalSubTask['status']}' to '{$newSubTask['status']}'";
                    }

                    if ($newSubTask['details'] !== $originalSubTask['details']) {
                        $originalDetailsText = $this->extractTextFromDescription($originalSubTask['details']);
                        $newDetailsText = $this->extractTextFromDescription($newSubTask['details']);
                        $subTaskChange[] = "Details changed from '{$originalDetailsText}' to '{$newDetailsText}'";
                    }

                    if (!empty($subTaskChange)) {
                        $subTaskChanges[] = "Sub-task '{$newSubTask['name']}' updated: " . implode(", ", $subTaskChange);
                        $this->logActivity($task, "Sub-task '{$newSubTask['name']}' updated: " . implode(", ", $subTaskChange) . " by {$user->firstName}.");
                    }
                }

                $task->sub_tasks = json_encode($newSubTasks);
                $task->save();
            }
        }

        $descriptionText = $this->extractTextFromDescription($validatedData['description']);

        $notificationMessage = "Task of {$validatedData['project_name']} updated by {$user->firstName}.";
        if ($taskChanged) {
            $notificationMessage .= " Changes: " . implode(", ", $changes);
        }
        if (!empty($subTaskChanges)) {
            $notificationMessage .= " Sub-task changes: " . implode("; ", $subTaskChanges);
        }

        if ($user->hasRole('Employee')) {
            $superAdmin = User::role('Super Admin')->first();
            if ($superAdmin) {
                \App\Models\Notification::insert([ 
                    'type' => 'Task Update',
                    'notification' => $notificationMessage,
                    'user_id' => $superAdmin->id,
                    'data_id' => $task->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } elseif ($user->hasRole('Super Admin')) {
            $developer = User::find($validatedData['developer_user_id']);
            if ($developer) {
                \App\Models\Notification::insert([
                    'type' => 'Task Update',
                    'notification' => $notificationMessage,
                    'user_id' => $developer->id,
                    'data_id' => $task->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return response()->json(['status' => true, 'message' => Lang::get('messages.200'), 'data' => $task]);

    } catch (\Exception $e) {
        \Log::error('Exception:', ['message' => $e->getMessage()]);
        return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
    }
}

private function extractTextFromDescription($description)
{
    $descriptionText = '';
    $descriptionData = json_decode($description, true);
    if (isset($descriptionData['blocks']) && is_array($descriptionData['blocks'])) {
        foreach ($descriptionData['blocks'] as $block) {
            $descriptionText .= $block['text'] . ' ';
        }
        $descriptionText = trim($descriptionText);
    }
    return $descriptionText;
}

private function logSubTaskActivity($task, $originalSubTasks, $newSubTasks, $user)
{
    foreach ($newSubTasks as $index => $newSubTask) {
        $originalSubTask = isset($originalSubTasks[$index]) ? $originalSubTasks[$index] : null;

        if (!$originalSubTask) {
            continue;
        }
        $changes = [];

        if (trim(strtolower($newSubTask['name'])) !== trim(strtolower($originalSubTask['name']))) {
            $changes[] = "Name changed from '{$originalSubTask['name']}' to '{$newSubTask['name']}'";
        }

        if ($newSubTask['status'] !== $originalSubTask['status']) {
            $changes[] = "Status changed from '{$originalSubTask['status']}' to '{$newSubTask['status']}'";
        }

        if ($newSubTask['details'] !== $originalSubTask['details']) {
            $originalDetailsText = $this->extractTextFromDescription($originalSubTask['details']);
            $newDetailsText = $this->extractTextFromDescription($newSubTask['details']);
            $changes[] = "Details changed from '{$originalDetailsText}' to '{$newDetailsText}'";
        }

        if (!empty($changes)) {
            $changeLog = implode(", ", $changes);
            $this->logActivity($task, "Sub-task '{$newSubTask['name']}' updated: {$changeLog} by {$user->firstName}.");
        }
    }
}


public function updateTaskStatus(Request $request, $taskId)
{
    $user = Auth::user();

    if (!$user) {
        // \Log::error('User not authenticated');
        return response()->json(['status' => false, 'message' => 'User not authenticated'], 401);
    }

    try {
        // \Log::info('Update Task Status Request:', $request->all());
        // \Log::info('Task ID:', ['taskId' => $taskId]);

        $rules = [
            'status' => 'required',
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            \Log::error('Validation Errors:', $validator->errors()->toArray());
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.400');
            $this->response['error'] = $validator->errors();
            return response()->json($this->response, 400);
        }

        $task = TaskManagement::find($taskId);
        if (!$task) {
            \Log::error('Task not found:', ['taskId' => $taskId]);
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.task_not_found');
            return response()->json($this->response, 404);
        }

        $task->status = $request->input('status');
        $task->save();
        $this->logActivity($task, "Task status updated to '{$task->status}' by {$user->firstName}.");

        $notificationMessage = "Task status of {$task->project_name} updated to {$task->status} by {$user->firstName}.";
        $notificationUserId = $user->hasRole('Employee') ? User::role('Super Admin')->first()->id : $task->developer_user_id;

        \App\Models\Notification::insert([
            'type' => 'Task Update',
            'notification' => $notificationMessage,
            'user_id' => $notificationUserId,
            'data_id' => $task->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        $this->response['data'] = $task;
        return response()->json($this->response);

    } catch (\Exception $e) {
        \Log::error('Exception:', ['message' => $e->getMessage()]);
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}

public function updateSubTaskStatus(Request $request, $taskId)
{
    $user = Auth::user();

    if (!$user) {
        return response()->json(['status' => false, 'message' => 'User not authenticated'], 401);
    }

    try {
        $rules = [
            'status' => 'required|string',
            'name' => 'required|string',
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => Lang::get('messages.400'), 'error' => $validator->errors()], 400);
        }

        $task = TaskManagement::find($taskId);
        if (!$task) {
            return response()->json(['status' => false, 'message' => Lang::get('messages.task_not_found')], 404);
        }

        $subTasks = json_decode($task->sub_tasks, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return response()->json(['status' => false, 'message' => 'Invalid JSON format in sub_tasks'], 500);
        }

        $subTaskFound = false;
        $subTaskName = trim($request->input('name')); 

        foreach ($subTasks as &$subTask) {
            if (trim($subTask['name']) === $subTaskName) { 
                $subTask['status'] = $request->input('status');
                $subTaskFound = true;
                break;
            }
        }

        if (!$subTaskFound) {
            return response()->json(['status' => false, 'message' => 'Sub-task not found'], 404);
        }

        $task->sub_tasks = json_encode($subTasks);
        $task->save();
        $this->logActivity($task, "Sub-task '{$subTaskName}' status updated to '{$request->input('status')}' by {$user->firstName}.");

        $notificationMessage = "Sub-task '{$subTaskName}' status updated to '{$request->input('status')}' by {$user->firstName}.";
        $notificationUserId = $user->hasRole('Employee') ? User::role('Super Admin')->first()->id : $task->developer_user_id;

        \App\Models\Notification::insert([
            'type' => 'Task Update',
            'notification' => $notificationMessage,
            'user_id' => $notificationUserId,
            'data_id' => $task->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json(['status' => true, 'message' => Lang::get('messages.200'), 'data' => $task]);

    } catch (\Exception $e) {
        return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
    }
}


public function getAllTasks()
{
    try {
        $tasks = TaskManagement::orderBy('created_at', 'desc')->get()->map(function ($task) {
            $assignByUser = User::find($task->assign_by);
            $task->assign_by = $assignByUser ? $assignByUser->firstName : null;
            
            if ($task->task_date_time) {
                $task->task_date_time = Carbon::parse($task->task_date_time)->format('d-m-Y h:i A');
            }
            
            $subTasks = json_decode($task->sub_tasks, true);
            $task->sub_tasks_count = is_array($subTasks) ? count($subTasks) : 0;
            
            return $task;
        });

        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        $this->response['data'] = $tasks;
        return response()->json($this->response, 200);

    } catch (\Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}

// public function getTasksByAuthUser()
// {
//     $user = Auth::user();
//     try {
//         $tasks = TaskManagement::where('developer_user_id', $user->id)
//                             //    ->orWhere('assign_by', $user->id)
//                                ->get();

//         $this->response['status'] = true;
//         $this->response['message'] = Lang::get('messages.200');
//         $this->response['data'] = $tasks;
//         return response()->json($this->response, 200);

//     } catch (\Exception $e) {
//         $this->response['status'] = false;
//         $this->response['message'] = $e->getMessage();
//         return response()->json($this->response, 500);
//     }
// }

public function getTasksForAuthUser()
{
    $user = Auth::user();
    try {
        $tasks = TaskManagement::where('developer_user_id', $user->id)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($task) {
                $assignByUser = User::find($task->assign_by);
                $task->assign_by = $assignByUser ? $assignByUser->firstName : null;
                
                if ($task->task_date_time) {
                    $task->task_date_time = \Carbon\Carbon::parse($task->task_date_time)->format('d-m-Y h:i A');
                }
                

                $subTasks = json_decode($task->sub_tasks, true);
                $task->sub_tasks_count = is_array($subTasks) ? count($subTasks) : 0;
                
                return $task;
            });

        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        $this->response['data'] = $tasks;
        return response()->json($this->response, 200);

    } catch (\Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}


public function getTaskById($taskId)
{
    try {
        $task = TaskManagement::where('id', $taskId)->first();

        if (!$task) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.task_not_found');
            return response()->json($this->response, 404);
        }

        $assignByUser = User::find($task->assign_by);
        $task->assign_by = $assignByUser ? $assignByUser->firstName : null;

        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        $this->response['data'] = $task;
        return response()->json($this->response, 200);

    } catch (\Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}

public function deleteTask($taskId)
{
    try {
        $task = TaskManagement::find($taskId);

        if (!$task) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.task_not_found');
            return response()->json($this->response, 404);
        }

        $task->forceDelete();
        $this->logActivity($task, "Task deleted by {$user->firstName}.");

        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.task_deleted');
        return response()->json($this->response, 200);

    } catch (\Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}

public function notifyTasksDeadlinePassed()
{
    try {
        $tasks = TaskManagement::where('task_date_time', '<', now())
            ->whereIn('status', ['Pending', 'In Progress'])
            ->where('notified', 0)
            ->get();

        $notificationMessages = [];

        foreach ($tasks as $task) {
            $notificationMessage = "The deadline for the task '{$task->project_name}' with status '{$task->status}' has passed.";
            $notificationUserId = $task->developer_user_id;

            // Collect notification messages
            $notificationMessages[] = $notificationMessage;

            // Notify the developer
            \App\Models\Notification::insert([
                'type' => 'Task Update',
                'notification' => $notificationMessage,
                'user_id' => $notificationUserId,
                'data_id' => $task->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Optionally, notify the Super Admin
            $superAdmin = User::role('Super Admin')->first();
            if ($superAdmin) {
                \App\Models\Notification::insert([
                    'type' => 'Task Update',
                    'notification' => $notificationMessage,
                    'user_id' => $superAdmin->id,
                    'data_id' => $task->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $task->update(['notified' => true]);
        }

        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.notifications_sent') . ' ' . implode(' ', $notificationMessages);
        return response()->json($this->response, 200);

    } catch (\Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}

public function getActivityLogs($taskId)
{
    try {
        $task = TaskManagement::find($taskId);

        if (!$task) {
            return response()->json(['status' => false, 'message' => 'Task not found'], 404);
        }

        $activityLogs = json_decode($task->activity_logs, true);

        $formattedLogs = array_map(function ($log) {
            $log['timestamp'] = Carbon::parse($log['timestamp'])->format('d-m-Y h:i A');
            return $log;
        }, $activityLogs);

        return response()->json(['status' => true, 'data' => $formattedLogs]);
    } catch (\Exception $e) {
        return response()->json(['status' => false, 'message' => $e->getMessage()], 500);
    }
}

}
