<?php

namespace App\Http\Controllers;

use App\Models\Forms;
use Illuminate\Http\Request;
use Lang, Validator, Auth, Notification, Mail;
use App\Models\User;
use Dompdf\Dompdf;
use Exception;
use PDF;
use Carbon\Carbon;
use Illuminate\Support\Str;

class FormsController extends Controller
{
    protected $request;
    protected $response;
    protected $user;
    protected $validateRequest;
    protected $forms;

    function __construct(Request $request, Validator $validateRequest, User $user, Forms $forms)
    {
        $this->request = $request;
        $this->user = $user;
        $this->validateRequest = $validateRequest;
        $this->forms = $forms;
    }

    public function addForms()
{
    $this->response['status'] = false;
    try {
        
        $validateRequest = $this->validateRequest::make($this->request->all(), [
            'form_name' => 'required|string',
            'form_details' => 'required',
            'form_details.*.label' => 'required|string',
            'form_details.*.type' => 'required|string',
            'form_content' => 'required',
            'form_content.*.title' => 'required|string',
            'form_content.*.label' => 'required|string',
            'form_content.*.type' => 'required|string'
        ]);

        if ($validateRequest->fails()) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.400');
            $this->response['error'] = $validateRequest->errors();
            return response()->json($this->response, 400);
        }

        $formDetails = $this->request->input('form_details');
        // foreach ($this->request->input('form_details') as $detail) {
        //     $formDetails[] = [
        //         'label' => $detail['label'],
        //         'type' => $detail['type']
        //     ];
        // }

        $formContent = $this->request->input('form_content');
        // foreach ($this->request->input('form_content') as $content) {
        //     $formContent[$content['title']] = [
        //         'label' => $content['label'],
        //         'type' => $content['type']
        //     ];
        // }

        $formData = [
            'form_name' => $this->request->input('form_name'),
            'form_details' => $formDetails,
            'form_content' => $formContent
        ];

        $saveForm = $this->forms->saveForm($formData);

        if (isset($saveForm) && $saveForm !== false) {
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

public function updateForm(Request $request, $id)
{
    $this->response['status'] = false;
    try {
        $validateRequest = $this->validateRequest::make($request->all(), [
            'form_name' => 'required|string',
            'form_details' => 'required',
            'form_details.*.label' => 'required|string',
            'form_details.*.type' => 'required|string',
            'form_content' => 'required',
            'form_content.*.title' => 'required|string',
            'form_content.*.label' => 'required|string',
            'form_content.*.type' => 'required|string'
        ]);

        if ($validateRequest->fails()) {
            $this->response['message'] = Lang::get('messages.400');
            $this->response['error'] = $validateRequest->errors();
            return response()->json($this->response, 400);
        }

        $form = Forms::find($id);
        if (!$form) {
            $this->response['message'] = Lang::get('messages.not_found');
            return response()->json($this->response, 404);
        }

        $formDetails = $this->request->input('form_details');
        // foreach ($request->input('form_details') as $detail) {
        //     $formDetails[] = [
        //         'label' => $detail['label'],
        //         'type' => $detail['type']
        //     ];
        // }

        $formContent = $this->request->input('form_content');
        // foreach ($request->input('form_content') as $content) {
        //     $formContent[$content['title']] = [
        //         'label' => $content['label'],
        //         'type' => $content['type']
        //     ];
        // }

        $form->update([
            'form_name' => $request->input('form_name'),
            'form_details' => $formDetails,
            'form_content' => $formContent
        ]);

        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        $this->response['data'] = $form;
        return response()->json($this->response, 200);
    } catch (Exception $e) {
        $this->response['message'] = $e->getMessage();
        return response()->json($this->response, 500);
    }
}

public function getAllForms()
{
    $this->response['status'] = false;
    try {
        $forms = Forms::all();

        if (isset($forms) && $forms !== null) {
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $forms;
            return response()->json($this->response, 200);
        }
        $this->response['message'] = Lang::get('messages.404');
        return response()->json($this->response, 404);
    } catch (Exception $e) {
        $this->response['status'] = false;
        return response()->json($this->response, 500);
    }
}

public function getFormById($id)
{
    $this->response['status'] = false;
    try {
        $forms = Forms::find($id);

        if (isset($forms) && $forms !== null) {
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $forms;
            return response()->json($this->response, 200);
        }
        $this->response['message'] = Lang::get('messages.404');
        return response()->json($this->response, 404);
    } catch (Exception $e) {
        $this->response['status'] = false;
        return response()->json($this->response, 500);
    }
}  

public function deleteForm($id)
{
    $this->response['status'] = false;
    try {
        $form = Forms::find($id);
        if (!$form) {
            $this->response['message'] = Lang::get('messages.not_found');
            return response()->json($this->response, 404);
        }

        $form->forceDelete();
        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        return response()->json($this->response, 200);
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = Lang::get('messages.500');
        return response()->json($this->response, 500);
    }
}
    
}