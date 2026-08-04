<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Helpers\APIHelpers;
use Lang, Validator, Hash, Artisan, Auth;
use Carbon\Carbon;
use Carbon\CarbonInterval;
use Illuminate\Support\Facades\Mail;
use App\Mail\BirthdayMail;
use Illuminate\Mail\Mailable;
use App\Models\User;
use Spatie\Permission\Models\Role;

class EmployeeBdyController extends Controller
{
	public function show(){
		$this->response['status'] = false;
		try {
			$bdy = User::select('id','name','firstName','dob','photo')
				->whereMonth('dob', '=', Carbon::now()->format('m'))
				->whereDay('dob', '=', Carbon::now()->format('d'))
				->where('user_logged', 1)
				->get();
			
			if(!$bdy->isEmpty()){
				$combinedMessage = '';
				$birthdayNames = [];
				foreach ($bdy as $birthdayUser) {
					$combinedMessage .= 'Happy Birthday, ' . $birthdayUser->firstName . '! ';
					$birthdayNames[] = $birthdayUser->firstName;
				}
				
				if(count($birthdayNames) > 1) {
					$last = array_pop($birthdayNames);
					$birthdayname = implode(', ', $birthdayNames) . ' and ' . $last;
				} else {
					$birthdayname = implode('', $birthdayNames);
				}
				
				$loggedUsers = User::where('user_logged', 1)->get();
	
				foreach ($loggedUsers as $recipient) {
					$existingNotification = \App\Models\Notification::where('user_id', $recipient->id)
						->where('type', 'Birthday')
						->whereDate('created_at', Carbon::today())
						->first();
	
					if (!$existingNotification) {
						\App\Models\Notification::insert([
							'type' => 'Birthday',
							'notification' => $combinedMessage,
							'user_id' => $recipient->id,
							'data_id' => $birthdayUser->id,
						]);
	
						$mailDetail = \App\Models\MailDetail::where('user_id', $recipient->id)
															->where('email_type', 'Birthday')
															->whereDate('created_at', Carbon::today())
															->first();
						if (!$mailDetail || $mailDetail->is_sent == 0) {
							$mailDetail = \App\Models\MailDetail::create([
								'user_id' => $recipient->id,
								'email_type' => 'Birthday',
								'email_to' => $recipient->personal_email,
								'mail_details' => $combinedMessage,
							]);
							
							try {
								Mail::to($recipient->personal_email)->send(new BirthdayMail($bdy->first()));
								$mailDetail->update(['is_sent' => 1]);
							} catch (\Exception $e) {
								$mailDetail->update(['is_sent' => 0]);
							}
						}
					}
				}
				
				$response = APIHelpers::createAPIResponse(false, 200, '', $bdy);
				return response()->json($response, 200);
			} else {
				$this->response['status'] = true;
				$this->response['message'] = "Request processed successfully";
				$this->response['data'] = $bdy;
				return response()->json($this->response, 201);
			}
		} catch (\Exception $e) {
			$this->response['status'] = false;
		}
		return response()->json($this->response);
	}
}
