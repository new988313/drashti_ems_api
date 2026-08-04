<?php

namespace App\Http\Controllers;

use App\Models\DynamicFormsData;
use App\Models\Forms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\URL;
use App\Models\User;
use Lang;
use Exception;

class DynamicFormsDataController extends Controller
{
    public function addFormData(Request $request, $formname)
    {
        $this->response['status'] = false;
        try {
            $user = Auth::user();
            if (!$user) {
                $this->response['message'] = Lang::get('messages.401');
                return response()->json($this->response, 401);
            }
    
            $form = Forms::where('form_name', $formname)->first();
            if (!$form) {
                $this->response['message'] = 'Invalid form type';
                return response()->json($this->response, 400);
            }
    
            $requiredFields = [];
            $labelMap = [];
            $titleWiseFields = [];
    
            foreach (array_merge($form->form_details, $form->form_content) as $field) {
                $normalizedLabel = str_replace(' ', '_', $field['label']);
                $labelMap[$normalizedLabel] = $field['label'];
    
                $title = $field['title'] ?? 'default';
                if (!isset($titleWiseFields[$title])) {
                    $titleWiseFields[$title] = [];
                }
                $titleWiseFields[$title][$normalizedLabel] = $field;
    
                switch ($field['type']) {
                    case 'file':
                        $requiredFields[$normalizedLabel] = 'required|file|mimes:jpeg,png,gif,svg|max:2048';
                        break;
                    case 'email':
                        $requiredFields[$normalizedLabel] = 'required|email';
                        break;
                    default:
                        $requiredFields[$normalizedLabel] = 'required|string';
                        break;
                }
            }
    
            $requestData = $request->all();
            $formattedRequestData = [];
            foreach ($requestData as $key => $value) {
                $formattedRequestData[str_replace(' ', '_', $key)] = $value;
            }
    
            $validateRequest = Validator::make($formattedRequestData, $requiredFields);
    
            if ($validateRequest->fails()) {
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
    
            $data = [];
            foreach ($titleWiseFields as $title => $fields) {
                $data[$title] = [];
                foreach ($fields as $normalizedLabel => $field) {
                    $originalLabel = $labelMap[$normalizedLabel];
                    if ($field['type'] === 'file' && $request->hasFile($normalizedLabel)) {
                        $file = $request->file($normalizedLabel);
                        $extension = $file->getClientOriginalExtension();
                        $fileName = time() . '.' . $extension;
                        $uploadFolder = 'uploads/forms_files';
                        $file->move(public_path($uploadFolder), $fileName);
                        $data[$title][$originalLabel] = URL::to($uploadFolder . '/' . $fileName);
                    } else {
                        $data[$title][$originalLabel] = $formattedRequestData[$normalizedLabel] ?? null;
                    }
                }
            }
    
            $formData = DynamicFormsData::create([
                'form_name' => $formname,
                'data' => $data,
                'user_id' => $user->id
            ]);
    
            if ($formData) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.201');
                return response()->json($this->response, 201);
            }
    
            $this->response['message'] = Lang::get('messages.500');
    
        foreach ($titleWiseFields as $title => $fields) {
            $requiredLabels = array_map(function($field) {
                return $field['label'];
            }, $fields);
            echo "Title: $title\n";
            echo "Required Labels: " . implode(', ', $requiredLabels) . "\n";
        }
    } catch (Exception $e) {
        $this->response['message'] = $e->getMessage();
    }
    return response()->json($this->response, 500);
    }

    public function getAllForms($formname)
    {
        $this->response['status'] = false;
        try {
            $forms = DynamicFormsData::where('form_name', $formname) 
                ->orderBy('created_at', 'desc')
                ->get();
                // dd($forms);
    
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $forms;
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    public function deleteForm($id)
    {
        $this->response['status'] = false;
        try {
            $form = DynamicFormsData::find($id);
            if (!$form) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.404');
                return response()->json($this->response, 404);
            }

            $form->forceDelete();
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    public function getFormsByUserId($userId)
    {
        $this->response['status'] = false;
        try {
            $user = User::find($userId);
            if (!$user) {
                $this->response['message'] = Lang::get('messages.404');
                return response()->json($this->response, 404);
            }

            $forms = DynamicFormsData::where('user_id', $userId)
                ->orderBy('created_at', 'desc')
                ->get();

            $formsWithUserName = $forms->map(function ($form) use ($user) {
                $form->first_name = $user->firstName;
                return $form;
            });

            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $formsWithUserName;
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    public function getAllUserForms()
    {
        $this->response['status'] = false;
        try {
            $forms = DynamicFormsData::orderBy('created_at', 'desc')->get();
            $formsWithUserNames = $forms->map(function ($form) {
                $user = User::find($form->user_id);
                $form->first_name = $user ? $user->firstName : null;
                return $form;
            });

            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $formsWithUserNames;
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }
}
