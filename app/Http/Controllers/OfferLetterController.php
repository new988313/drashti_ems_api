<?php

namespace App\Http\Controllers;

use App\Models\OfferLetter;
use App\Models\User;
use Auth;
use Illuminate\Http\Request;
use Lang;
use PDF;
use Validator;

class OfferLetterController extends Controller
{
    public function __construct(Request $request, OfferLetter $offerLetter, User $user, Validator $validateRequest)
    {
        $this->request = $request;
        $this->offerLetter = $offerLetter;
        $this->validateRequest = $validateRequest;
        $this->user = $user;
        // $this->user = $user;        // // $this->leaveTicket = $leaveTicket;
        // $this->userRole = $userRole;

    }
    public function addLetter()
    {
        // dd(12345);
        $this->response['status'] = false;
        try {
            $user = Auth::user();
            if (!$user) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.401');
                return response()->json($this->response, 401);
            }
            $validateRequest = $this->validateRequest::make($this->request->all(), ['candidate_name' => 'required', 'designation' => 'required', 'date_of_join' => 'required', 'monthly_salary' => 'required', 'location' => 'required']);
            // $user = auth()->user();
            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
            $saveHoliday = $this->offerLetter->saveOfferLetter([
                'user_id' => $user->id,
                'candidate_name' => $this->request->input('candidate_name'),
                'designation' => $this->request->input('designation'),
                'date_of_join' => $this->request->input('date_of_join'),
                'monthly_salary' => $this->request->input('monthly_salary'),
                'location' => $this->request->input('location'),
            ]);
            if (isset($saveHoliday) && $saveHoliday !== false) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.201');
                return response()->json($this->response, 201);
            }
            $this->response['message'] = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }

    public function editLetter($offerLetterId)
    {
        $this->response['status'] = false;
        try {
            // $user = Auth::user();
            // if (!$user) {
            //     $this->response['status']     = false;
            //     $this->response['message']     = Lang::get('messages.401');
            //     return response()->json($this->response, 401);
            // }
            $validateRequest = $this->validateRequest::make($this->request->all(), ['candidate_name' => 'required', 'designation' => 'required', 'date_of_join' => 'required', 'monthly_salary' => 'required', 'location' => 'required']);
            if ($validateRequest->fails()) {
                $this->response['status'] = false;
                $this->response['message'] = Lang::get('messages.400');
                $this->response['error'] = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
            $offerLetter = $this->offerLetter->findOrFail($offerLetterId);
            $offerLetter->update([
                // 'user_id' => $user->id,
                'candidate_name' => $this->request->input('candidate_name'),
                'designation' => $this->request->input('designation'),
                'date_of_join' => $this->request->input('date_of_join'),
                'monthly_salary' => $this->request->input('monthly_salary'),
                'location' => $this->request->input('location'),
            ]);
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.200');
            return response()->json($this->response, 200);
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }

    public function getAllLetters()
    {
        $this->response['status'] = false;
        try {
            $offerLetters = $this->offerLetter->orderBy('created_at', 'desc')->get();
            if ($offerLetters->count() > 0) {
                $this->response['status'] = true;
                $this->response['data'] = $offerLetters;
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.404');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }

    public function forceDeleteLetter($offerLetterId)
{
    $this->response['status'] = false;
    try {
        $user = Auth::user();
        if (!$user) {
            $this->response['status']     = false;
            $this->response['message']     = Lang::get('messages.401');
            return response()->json($this->response, 401);
        }
        $offerLetter = $this->offerLetter->findOrFail($offerLetterId);
        $offerLetter->forceDelete(); 
        $this->response['status']     = true;
        $this->response['message']     = Lang::get('messages.200');
        return response()->json($this->response, 200);
    } catch (Exception $e) {
        $this->response['status'] = false;
    }
    return response()->json($this->response, 500);
}

    public function generateOfferLetterPDF($offerLetterId)
    {
        $this->response['status'] = false;
        try {
            $offerLetter = $this->offerLetter->findOrFail($offerLetterId);
            $htmlContent = "
            <!DOCTYPE html>
            <html>
            <head>
                <title>Offer Letter</title>
            </head>
            <body>
                <h1>Offer Letter</h1>
                <p>Dear {$offerLetter->candidate_name},</p>
                <p>We are pleased to offer you the position of {$offerLetter->designation} at our company. Below are the details of your employment:</p>
                <ul>
                    <li>Date of Joining: {$offerLetter->date_of_join}</li>
                    <li>Monthly Salary: {$offerLetter->monthly_salary}</li>
                    <li>Location: {$offerLetter->location}</li>
                </ul>
                <p>We look forward to having you on our team!</p>
            </body>
            </html>
        ";
            $pdf = PDF::loadHTML($htmlContent);
            return $pdf->download('offer_letter.pdf');
        } catch (\Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
            return response()->json($this->response, 500);
        }
    }

    public function viewOfferLetterPDF($offerLetterId)
    {
        // $this->response['status'] = false;
        try {
            $offerLetter = $this->offerLetter->findOrFail($offerLetterId);
            $htmlContent = "
            <!DOCTYPE html>
            <html>
            <head>
                <title>Offer Letter</title>
            </head>
            <body>
                <h1>Offer Letter</h1>
                <p>Dear {$offerLetter->candidate_name},</p>
                <p>We are pleased to offer you the position of {$offerLetter->designation} at our company. Below are the details of your employment:</p>
                <ul>
                    <li>Date of Joining: {$offerLetter->date_of_join}</li>
                    <li>Monthly Salary: {$offerLetter->monthly_salary}</li>
                    <li>Location: {$offerLetter->location}</li>
                </ul>
                <p>We look forward to having you on our team!</p>
            </body>
            </html>
        ";
            $pdf = PDF::loadHTML($htmlContent);
            return response($pdf->stream('offer_letter.pdf'))->header('Content-Type', 'application/pdf');
        } catch (\Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
            return response()->json($this->response, 500);
        }
    }


  public function previewOfferLetter($id)
{
    $data = OfferLetter::find($id);

    if ($data) {
        $htmlContent = view('Previewofferletter', ['caseData' => $data])->render();

        return response()->json([
            'html' => $htmlContent,
        ]);
    } else {
        return response()->json(['error' => 'Offer letter not found'], 404);
    }
}
}
