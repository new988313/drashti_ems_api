<?php

namespace App\Http\Controllers;

use App\Models\GenericLetter;
use App\Models\Template;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\URL;
use Lang;
use Exception;

class GenericLetterController extends Controller
{
   
    public function addLetter(Request $request, $type)
    {
        $this->response['status'] = false;
        try {
            $user = Auth::user();
            if (!$user) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.401');
                return response()->json($this->response, 401);
            }

            $template = Template::where('template_name', $type)->first();
            if (!$template) {
                $this->response['status'] = false;
                $this->response['message'] = 'Invalid letter type';
                return response()->json($this->response, 400);
            }

            $requiredFields = [];
            $labelMap = []; 
            foreach ($template->templates as $field) {
                $normalizedLabel = str_replace(' ', '_', $field['label']);
                $labelMap[$normalizedLabel] = $field['label'];
                if ($field['type'] === 'file') {
                    $requiredFields[$normalizedLabel] = 'required|file|mimes:jpeg,png,gif,svg|max:2048';
                } else {
                    $requiredFields[$normalizedLabel] = 'required|string';
                }
            }

            $requestData = $request->all();
            $formattedRequestData = [];
            foreach ($requestData as $key => $value) {
                $formattedRequestData[str_replace(' ', '_', $key)] = $value;
            }

            $validateRequest = Validator::make($formattedRequestData, $requiredFields);

            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }

            $data = [];
            foreach ($requiredFields as $normalizedLabel => $rules) {
                $originalLabel = $labelMap[$normalizedLabel];
                $data[$originalLabel] = $formattedRequestData[$normalizedLabel] ?? null;
            }

            foreach ($template->templates as $field) {
                $normalizedLabel = str_replace(' ', '_', $field['label']);
                if ($field['type'] === 'file' && $request->hasFile($normalizedLabel)) {
                    $file = $request->file($normalizedLabel);
                    $extension = $file->getClientOriginalExtension();  
                    $imageName = time() . '.' . $extension; 
                    $uploadFolder = 'uploads/letters_images';
                    $file->move(public_path($uploadFolder), $imageName);
                    $data[$field['label']] = URL::to($uploadFolder . '/' . $imageName);
                }
            }

            $genericLetter = GenericLetter::create([
                'type' => $type,
                'data' => $data,
                'user_id' => $user->id
            ]);

            if ($genericLetter) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.201');
                return response()->json($this->response, 201);
            }

            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage(); 
        }
        return response()->json($this->response, 500);
    }


    public function getAllLetters($type)
    {
        $this->response['status'] = false;
        try {
            $letters = GenericLetter::where('type', $type)
                ->orderBy('created_at', 'desc')
                ->get();
    
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $letters;
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    // private function getRequiredFieldsFromTemplate($template)
    // {
    //     $requiredFields = [];
    //     foreach ($template   ->templates as $field) {
    //         if ($field['type'] === 'file') {
    //             $requiredFields[$field['label']] = 'required|file|mimes:jpeg,png,gif,svg|max:2048'; 
    //         } else {
    //             $requiredFields[$field['label']] = 'required|string';
    //         }
    //     }
    //     return $requiredFields;
    // }

    public function deleteLetter($id)
    {
        $this->response['status'] = false;
        try {
            $letter = GenericLetter::find($id);
            if (!$letter) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.404');
                return response()->json($this->response, 404);
            }

            $letter->forceDelete();
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            return response()->json($this->response, 200);   
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }
    
}
