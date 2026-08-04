<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\EmailTemplate;
use Lang, Validator, Auth, Notification, Mail;
use App\Models\User;
use Dompdf\Dompdf;
use Exception;
use PDF;
use Carbon\Carbon;
use Illuminate\Support\Str;

class EmailTemplateController extends Controller
{
    protected $request;
    protected $response;
    protected $user;
    protected $validateRequest;
    protected $emailtemplate;

    function __construct(Request $request, Validator $validateRequest, User $user, EmailTemplate $emailtemplate)
    {
        $this->request = $request;
        $this->user = $user;
        $this->validateRequest = $validateRequest;
        $this->emailtemplate = $emailtemplate;
    }

    public function addEmailTemplate()
    {
        $this->response['status'] = false;
        try {
            $validateRequest = $this->validateRequest::make($this->request->all(), [
                'template_name' => 'required',
                'template_subject' => 'required',
                'template_body' => 'required',
                'template_design' => 'required', // Ensure this is validated
            ]);
    
            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
    
            // Convert template_design to JSON string if it's an array
            $templateDesign = $this->request->input('template_design');
            if (is_array($templateDesign)) {
                $templateDesign = json_encode($templateDesign);
            }
    
            $saveTemplate = $this->emailtemplate->saveEmailTemplate([
                'template_name' => $this->request->input('template_name'),
                'template_subject' => $this->request->input('template_subject'),
                'template_body' => $this->request->input('template_body'),
                'template_design' => $templateDesign, // Save as JSON string
            ]);
    
            if (isset($saveTemplate) && $saveTemplate !== false) {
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

    public function updateEmailTemplate(Request $request, $id)
    {
        $this->response['status'] = false;
        try {
            $validateRequest = $this->validateRequest::make($request->all(), [
                'template_name' => 'required',
                'template_subject' => 'required',
                'template_body' => 'required',
                'template_design' => 'required', // Add validation for template_design
            ]);
    
            if ($validateRequest->fails()) {
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
    
            $emailtemplate = EmailTemplate::find($id);
            if (!$emailtemplate) {
                $this->response['message'] = Lang::get('messages.not_found');
                return response()->json($this->response, 404);
            }
    
            // Convert template_design to JSON string if it's an array
            $templateDesign = $request->input('template_design');
            if (is_array($templateDesign)) {
                $templateDesign = json_encode($templateDesign);
            }
    
            $emailtemplate->update([
                'template_name' => $request->input('template_name'),
                'template_subject' => $request->input('template_subject'),
                'template_body' => $request->input('template_body'),
                'template_design' => $templateDesign, // Update with JSON string
            ]);
    
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $emailtemplate;
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['message'] = $e->getMessage();
            return response()->json($this->response, 500);
        }
    }

    public function getEmailTemplateById($id)
{
    $this->response['status'] = false;
    try {
        $emailTemplate = EmailTemplate::find($id);

        if ($emailTemplate) {
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            $this->response['data'] = $emailTemplate;
            return response()->json($this->response, 200);
        }

        $this->response['message'] = Lang::get('messages.404');
        return response()->json($this->response, 404);
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = Lang::get('messages.500');
        return response()->json($this->response, 500);
    }
}


    public function getAllEmailTemplates()
    {
        $this->response['status'] = false;
        try {
            $emailtemplates = EmailTemplate::all();

            if (isset($emailtemplates) && $emailtemplates !== null) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['data'] = $emailtemplates;
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.404');
            return response()->json($this->response, 404);
        } catch (Exception $e) {
            $this->response['status'] = false;
            return response()->json($this->response, 500);
        }
    }


    public function deleteEmailTemplate($id)
{
    $this->response['status'] = false;
    try {
        $emailtemplate = EmailTemplate::find($id);
        if (!$emailtemplate) {
            $this->response['message'] = Lang::get('messages.not_found');
            return response()->json($this->response, 404);
        }

        $emailtemplate->forceDelete();
        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        return response()->json($this->response, 200);
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = Lang::get('messages.500');
        return response()->json($this->response, 500);
    }
}

public function updateEmailTemplateStatus()
{
    $this->response['status'] = false;
    try {
        $emailtemplateId = $this->request->input('id');
        $newStatus = $this->request->input('status');

        $emailtemplate = $this->emailtemplate->find($emailtemplateId);
        if (isset($emailtemplate) && $emailtemplate !== null) {
            $emailtemplateSlug = $emailtemplate->slug;

            $existingemailTemplate = EmailTemplate::where('slug', $emailtemplateSlug)->where('status', 1)->first();
            if ($newStatus == 1 && $existingemailTemplate && $existingemailTemplate->id != $emailtemplateId) {
                $this->response['message'] = Lang::get('Already same template activated , Disable that template after you can active this template.');
                return response()->json($this->response, 400);
            }

            EmailTemplate::where('slug', $emailtemplateSlug)->update(['status' => 0]);

            $emailtemplate->status = $newStatus;
            if ($emailtemplate->save()) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                return response()->json($this->response, 200);
            }
        }
        $this->response['message'] = Lang::get('messages.500');
    } catch (Exception $e) {
        $this->response['status'] = false;
    }
    return response()->json($this->response);
}

}
