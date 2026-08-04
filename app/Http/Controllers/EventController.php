<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class EventController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */

    protected $request;
    protected $response;
    protected $validateRequest;

    public function getEvent($month, $year)
    {
        $data = Event::whereMonth('date', '=', $month)->whereYear('date', '=', $year)->orderBy('id', 'DESC')->get();
        $this->response['status']     = true;
        $this->response['message']    = Lang::get('messages.200');
        $this->response['data']       = $data;
        return response()->json($this->response, 200);
    }

    public function getEventById($id)
    {
        $data = Event::find($id);
        $this->response['status']     = true;
        $this->response['message']    = Lang::get('messages.200');
        $this->response['data']       = $data;
        return response()->json($this->response, 200);
    }

    public function createEvent(Request $request)
    {

        $images = $request->images;
        $imagesArray = [];
        if (!empty($request->images)) {
            // dd("Hello");
            foreach ($images as $key => $value) {
                $data = base64_decode($value); // decode an image
                // Log::info($value);

                $im = imagecreatefromstring($data); // php function to create image from string
                // condition check if valid conversion
                if ($im !== false) {
                    // saves an image to specific location
                    $imagePath = public_path() . '/uploads/event/';
                    $imageName = date('dmyhis') . rand(1000, 100000) . '.png';
                    $resp = imagepng($im, $imagePath . $imageName);
                    // print_r($imageName);
                    array_push($imagesArray, asset('/uploads/event/' . $imageName));

                    // frees image from memory
                    imagedestroy($im);
                }
            }
        }
        // dd("Bye");
        // return response()->json([
        //     'request'=>$imagesArray
        // ]);
        $rules = [
            'name' => 'required',
            'date' => 'required',
        ];
        $validate = Validator::make($request->all(), $rules);
        if ($validate->fails()) {
            $this->response['status']         = false;
            $this->response['message']         = Lang::get('messages.400');
            $this->response['error']         = $validate->errors();
            return response()->json($this->response, 400);
        }
        // dd($imagesArray);
        $data = [
            'name' => $request->input('name'),
            'date' => $request->input('date'),
            'images' => json_encode($imagesArray)
        ];
        // print_r($data);
        // exit;
        if (isset($data) && $data !== false) {
            // Save notification in the notification table
            $noti = \App\Models\Notification::insert([
                'type' => 'New Event',
                'notification' => 'A new Event has been created',
                // 'user_id' => $user->id, // Assuming you want to link the notification to the user
            ]);
        } else {
            $this->response['message'] = Lang::get('messages.500');
        }

        if (Event::create($data)) {
            $this->response['status']     = true;
            $this->response['message']     = Lang::get('messages.201');
            return response()->json($this->response, 201);
        }
        $this->response['message']     = Lang::get('messages.500');
    }

    public function updateEvent(Request $request, $id)
    {
        $event = Event::find($id);

        $imagesArray = [];
        if ($images = $request->images) {
            foreach ($images as $key => $value) {
                $data = base64_decode($value); // decode an image
                $im = imagecreatefromstring($data); // php function to create image from string
                // condition check if valid conversion
                if ($im !== false) {
                    // saves an image to specific location
                    $imagePath = public_path() . '/uploads/event/';
                    $imageName = date('ymdhis') . rand(1000, 100000) . '.png';
                    $resp = imagepng($im, $imagePath . $imageName);
                    $new = asset('/uploads/event/' . $imageName);
                    array_push($imagesArray, $new);
                    // frees image from memory
                    imagedestroy($im);
                }
            }
        }
        $allImages = array_merge(json_decode($event->images), $imagesArray);
        $newImages = [];
        foreach ($allImages as $k => $value) {
            array_push($newImages, $value);
        }
        $event->name = $request->name;
        $event->date = $request->date;
        $event->images = json_encode($newImages);
        if ($event->save()) {
            $this->response['status']     = true;
            $this->response['message']     = Lang::get('messages.201');
            return response()->json($this->response, 201);
        }


        // $this->response['message']     = Lang::get('messages.500');
    }

    public function removeImage($id, $key)
    {
        $img = Event::find($id);
        $images = json_decode($img->images);
        // dd($images);
        $image_name = basename($images[$key]);
        unlink("uploads/event/" . $image_name);
        $newImages = [];
        foreach ($images as $k => $value) {
            if ($k != $key) {
                array_push($newImages, $value);
            }
        }
        $img->images = json_encode($newImages);
        if ($img->save()) {
            $this->response['status']     = true;
            $this->response['message']     = Lang::get('messages.200');
            return response()->json($this->response, 200);
        }
        $this->response['message']     = Lang::get('messages.500');
    }

    public function deleteEvent($id)
    {
        $event = Event::find($id);
        if ($event->delete()) {
            $this->response['status']     = true;
            $this->response['message']     = Lang::get('messages.200');
            return response()->json($this->response, 200);
        }
        $this->response['message']     = Lang::get('messages.500');
    }
}
