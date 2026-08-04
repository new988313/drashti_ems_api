<?php

namespace App\Http\Controllers;

use App\Models\UpcomingEvent;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\URL;
use App\Models\Role;
use App\Models\User;
use Auth;

class UpcomingEventController extends Controller
{
    public function getUpcomingEvent()
    {
        $date = Carbon::now()->format('Y-m-d');
        // dd($date);
        $data = UpcomingEvent::whereDate('date', '>=', $date)->orderBy('date', 'DESC')->get();
    
        $data->transform(function ($event) {
            $event->date = Carbon::parse($event->date)->format('d-m-Y');
            return $event;
        });
    
        $this->response['status']     = true;
        $this->response['message']    = Lang::get('messages.200');
        $this->response['data']       = $data;
        return response()->json($this->response, 200);
    }

    public function getUpcomingEventById($id)
    {
        $data = UpcomingEvent::find($id);
        $this->response['status']     = true;
        $this->response['message']    = Lang::get('messages.200');
        $this->response['data']       = $data;
        return response()->json($this->response, 200);
    }


    public function uploadFile(Request $request)
    {
        $this->response['status'] = false;
        try {
            if ($request->hasFile('file')) {

                $file = $request->file('file');
                $imageName = date('ymdhis') . rand(1000, 100000) . '.png';
                $uploadStatus = $file->move(public_path('/uploads/upcomingevent'), $imageName);
                $uploadedImageResponse = array(
                    "image_name" => $imageName,
                    "image_url" => URL::to('/uploads/upcomingevent/' . $imageName),
                    "mime" => $file->getClientMimeType()
                );
                if (isset($uploadedImageResponse) && ($uploadedImageResponse !== null || $uploadedImageResponse !== false)) {
                    $this->response['status'] = true;
                    $this->response['message']     = Lang::get('messages.200');
                    $this->response['data']     = $uploadedImageResponse;
                    return response()->json($this->response, 200);
                }
                $this->response['message']     = Lang::get('messages.500');
            }
        } catch (\Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }

    public function removeFile(Request $request)
    {
        $file = $request->input('file');
        $event = DB::table('upcoming_events')
            ->where('image', 'like', '%' . $file . '%')
            ->first();

        $fileName =  basename($file, '?' . $file);
        $path = public_path('/uploads/upcomingevent/' . $fileName);

        if (File::exists($path)) {
            if (File::delete($path)) {
                if ($event) {
                    DB::table('upcoming_events')
                        ->where('id', $event->id)
                        ->update(['image' => null]);
                }
                $this->response['status'] = true;
                $this->response['message']     = Lang::get('messages.200');
                return response()->json($this->response, 200);
            }
        }
        $this->response['message']     = "Image not found!";

        return response()->json($this->response, 500);
    }

    public function createUpcomingEvent(Request $request)
    {
        $user = Auth::user();
        $rules = [
            'name' => 'required',
            'date' => 'required',
            'description' => 'required',
        ];
        $validate = Validator::make($request->all(), $rules);
        if ($validate->fails()) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.400');
            $this->response['error'] = $validate->errors();
            return response()->json($this->response, 400);
        }
    
        $data = [
            'name' => $request->name,
            'date' => $request->date,
            'image' => $request->image,
            'description' => $request->description,
        ];
    
        try {
            $upcomingEvent = UpcomingEvent::create($data);
            if ($upcomingEvent) {
                $loggedUsers = User::where('user_logged', 1)->get();
    
                foreach ($loggedUsers as $loggedUser) {
                    \App\Models\Notification::create([
                        'type' => 'Upcoming Event',
                        'notification' => "A new upcoming event has been created by {$user->firstName} {$user->lastName}.",
                        'user_id' => $loggedUser->id,
                        'data_id' => $upcomingEvent->id,
                    ]);
                }
    
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.201');
                return response()->json($this->response, 201);
            } else {
                \Log::error('Failed to save notification for new upcoming event.');
            }
        } catch (\Exception $e) {
            \Log::error('Error creating upcoming event: ' . $e->getMessage());
            $this->response['message'] = Lang::get('messages.500');
            return response()->json($this->response, 500);
        }
    }

    public function updateUpcomingEvent(Request $request, $id)
    {
        $event = UpcomingEvent::find($id);

        $event->name = $request->name;
        $event->date = $request->date;
        $event->image = $request->image;
        $event->description = $request->description;
        if ($event->save()) {
            $this->response['status']     = true;
            $this->response['message']     = Lang::get('messages.200');
            return response()->json($this->response, 200);
        }
    }

    public function deleteUpcomingEvent($id)
    {
        $event = UpcomingEvent::find($id);
        if ($event->delete()) {
            $this->response['status']     = true;
            $this->response['message']     = Lang::get('messages.200');
            return response()->json($this->response, 200);
        }
        $this->response['message']     = Lang::get('messages.500');
    }
}
