<?php

namespace App\Http\Controllers;
use App\Models\ResignLetter;
use Illuminate\Http\Request;
use Lang, Validator, Auth, Notification, Mail;
use PDF; 


class ResignLetterController extends Controller
{
    function __construct(Request $request, ResignLetter $resignLetter, Validator $validateRequest)
    {
        $this->request = $request;
        $this->resignLetter = $resignLetter;
        $this->validateRequest = $validateRequest;
        // $this->user = $user;        // // $this->leaveTicket = $leaveTicket;
        // $this->userRole = $userRole;
  
    }
    public function addLetter()
    {
        $this->response['status'] = false;
        try {
			$user = Auth::user();
			if (!$user) {
				$this->response['status'] 		= false;
				$this->response['message'] 		= Lang::get('messages.401');
				return response()->json($this->response, 401);
			}
            $validateRequest = $this->validateRequest::make($this->request->all(), ['candidate_name' => 'required', 'designation' => 'required','location' => 'required','mobileNo' => 'required', 'doj' => 'required','end_date' => 'required']);
            if ($validateRequest->fails()) {
                $this->response['status']         = false;
                $this->response['message']         = Lang::get('messages.400');
                $this->response['error']         = $validateRequest->errors();
                return response()->json($this->response, 400);
            }
            $save = $this->resignLetter->saveResignLetter([
                'user_id' => $user->id,
                'candidate_name' => $this->request->input('candidate_name'), 
                'designation' => $this->request->input('designation'),
                'end_date' => $this->request->input('end_date'),
                'location' => $this->request->input('location'),
                'mobileNo' => $this->request->input('mobileNo'),
                'doj' => $this->request->input('doj'),
                'status' => 'Pending',
            ]);
            // if (isset($save) && $save !== false) {
            //     // Save notification in the notification table
            //     $noti = \App\Models\Notification::insert([
            //         'type' => 'Resign-Letter',
            //         'notification' => 'Resign-Letter has been generated.',
            //         // 'user_id' => $userId, // Assuming you want to link the notification to the user
            //     ]);
            //     if (!$noti) {
            //         $this->response['message'] = Lang::get('messages.error_saving_notification');
            //     }
            // } else {
            //     $this->response['message'] = Lang::get('messages.500');
            // }
            if (isset($save) && $save !== false) {
                $this->response['status']     = true;
                $this->response['message']     = Lang::get('messages.201');
                return response()->json($this->response, 201);
            }
            $this->response['message']     = Lang::get('messages.500');
        } catch (Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
    }

    public function updateResignLetterStatus($resignLetterId)
{
    $this->response['status'] = false;
    try {
        $validateRequest = $this->validateRequest::make($this->request->all(), ['status' => 'required']);
        if ($validateRequest->fails()) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.400');
            $this->response['error'] = $validateRequest->errors();
            return response()->json($this->response, 400);
        }
        $resignLetter = $this->resignLetter->findOrFail($resignLetterId);
        $resignLetter->update([
            'status' => $this->request->input('status'),
        ]);

        // Determine the notification message based on the status
        // $notificationMessage = '';
        // if ($this->request->input('status') == 'accepted') {
        //     $notificationMessage = 'Your resignation has been accepted.';
        // } elseif ($this->request->input('status') == 'rejected') {
        //     $notificationMessage = 'Your resignation has been rejected.';
        // }

        // // Save notification in the notification table
        // if (!empty($notificationMessage)) {
        //     $noti = \App\Models\Notification::insert([
        //         'type' => 'Resignation Status',
        //         'notification' => $notificationMessage,
        //         'user_id' => $resignLetter->user_id, // Link the notification to the user
        //     ]);
        // }

        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        return response()->json($this->response, 200);
    } catch (Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = Lang::get('messages.500');
        return response()->json($this->response, 500);
    }
}

    public function editLetter($resignLetterId)
{
    $this->response['status'] = false;
    try {
        $user = Auth::user();
        if (!$user) {
            $this->response['status']     = false;
            $this->response['message']     = Lang::get('messages.401');
            return response()->json($this->response, 401);
        }
        $validateRequest = $this->validateRequest::make($this->request->all(), ['candidate_name' => 'required', 'designation' => 'required', 'location' => 'required','end_date' => 'required']);
        if ($validateRequest->fails()) {
            $this->response['status']         = false;
            $this->response['message']         = Lang::get('messages.400');
            $this->response['error']         = $validateRequest->errors();
            return response()->json($this->response, 400);
        }
        $resignLetter = $this->resignLetter->findOrFail($resignLetterId);
        $resignLetter->update([
            'user_id' => $user->id,
            'candidate_name' => $this->request->input('candidate_name'), 
            'designation' => $this->request->input('designation'),
            'location' => $this->request->input('location'),
            'end_date' => $this->request->input('end_date')
        ]);
        $this->response['status']     = true;
        $this->response['message']     = Lang::get('messages.200');
        return response()->json($this->response, 200);
    } catch (Exception $e) {
        $this->response['status'] = false;
    }
    return response()->json($this->response, 500);
}

public function forceDeleteLetter($resignLetterId)
{
    $this->response['status'] = false;
    try {
        $user = Auth::user();
        if (!$user) {
            $this->response['status']     = false;
            $this->response['message']     = Lang::get('messages.401');
            return response()->json($this->response, 401);
        }
        $resignLetter = $this->resignLetter->findOrFail($resignLetterId);
        $resignLetter->forceDelete(); 
        $this->response['status']     = true;
        $this->response['message']     = Lang::get('messages.200');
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
        $resignLetters = $this->resignLetter->orderBy('created_at', 'desc')->get();

        if ($resignLetters->count() > 0) {
            $formattedLetters = $resignLetters->map(function ($letter) {
                $letter->end_date = date('d-m-Y', strtotime($letter->end_date));
                return $letter;
            });

            $this->response['status'] = true;
            $this->response['data'] = $formattedLetters;
            return response()->json($this->response, 200);
        }

        $this->response['message'] = Lang::get('messages.404');
    } catch (Exception $e) {
        $this->response['status'] = false;
    }

    return response()->json($this->response, 500);
}


public function generateResignLetterPDF($resignLetterId)
{
    $this->response['status'] = false;
    try {
        $resignLetter = $this->resignLetter->findOrFail($resignLetterId);

        if ($resignLetter->status === 'accepted') {
            $htmlContent = "
            <!DOCTYPE html>
            <html>
            <head>
                <title>Resignation Letter</title>
            </head>
            <body>
                <h1>Resignation Letter</h1>
            <ul>
            <li> Name: {$resignLetter->candidate_name}</li>
            <li> Location:{$resignLetter->location}</li>
            </ul>
                <p>Dear Sir/Madam,</p>
                <p> I am writing to formally announce my resignation from the position of {$resignLetter->designation} at this company, with my last working day being on {$resignLetter->end_date}.
                I have greatly appreciated the opportunities for growth and development that I have had during my time here, and I am grateful for the support and guidance provided by the team.</p>
                <p>Thank you for the experience and the knowledge I have gained.</p>
                <p>Sincerely, {$resignLetter->candidate_name}</p>
            </body>
            </html>
            ";
            $pdf = PDF::loadHTML($htmlContent);
            return $pdf->download('resignation_letter.pdf');
        } else {
            return response()->json(['message' => 'PDF generation not allowed for pending status'], 400);
        }
    } catch (\Exception $e) {
        $this->response['status'] = false;
        $this->response['message'] = Lang::get('messages.500');
        return response()->json($this->response, 500);
    }
}

public function viewResignLetterPDF($resignLetterId)
{
    try {
        $resignLetter = $this->resignLetter->findOrFail($resignLetterId);
        $htmlContent = "
            <!DOCTYPE html>
            <html>
            <head>
                <title>Resignation Letter</title>
            </head>
            <body>
                <h1>Resignation Letter</h1>
            <ul>
            <li> Name: {$resignLetter->candidate_name}</li>
            <li> Location: {$resignLetter->location}</li>
            </ul>
                <p>Dear Sir/Madam,</p>
                <p> I am writing to formally announce my resignation from the position of {$resignLetter->designation} at this company, with my last working day being on {$resignLetter->end_date}.
                I have greatly appreciated the opportunities for growth and development that I have had during my time here, and I am grateful for the support and guidance provided by the team.</p>
                <p>Thank you for the experience and the knowledge I have gained.</p>
                <p>Sincerely, {$resignLetter->candidate_name}</p>
            </body>
            </html>
        "; 
        $pdf = PDF::loadHTML($htmlContent);
        return response($pdf->stream('resignation_letter.pdf'))->header('Content-Type', 'application/pdf');
    } catch (\Exception $e) {
        return response()->json(['message' => 'Error generating PDF'], 500);
    }
}
}
