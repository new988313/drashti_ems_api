<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Lang, Validator;
use App\Models\User;
use App\Models\EmpInOut;

class EmpInOutContoller extends Controller
{
	protected $request;
	protected $response;
	protected $user;
	protected $validateRequest;
	protected $empInOut;

	function __construct(Request $request, Validator $validateRequest, User $user, EmpInOut $empInOut)
	{
		$this->request = $request;
		$this->user = $user;
		$this->validateRequest = $validateRequest;
		$this->empInOut = $empInOut;
	}

	public function empInTime()
	{
		$this->response['status'] = false;
		try {
			$this->validateData([ 'inTime' => 'required']);

			$user = auth()->user();
			if(isset($user) && $user !== null){
				$data = [
					'user_id' => $user->id,
					'in_time' => $this->request->input('inTime'),
				];
				if($this->empInOut->addInTime($data)){
					$this->response['status'] = true;
					$this->response['message'] 	= Lang::get('messages.200');
					return response()->json($this->response,200);			
				}
			}

	        $this->response['message'] 	= Lang::get('messages.500');						
		} catch (Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response);
	}

	public function empOutTime($value='')
	{
		$this->response['status'] = false;
		try {
			$this->validateData([ 'outTime' => 'required']);

			$user = auth()->user();
			if(isset($user) && $user !== null){
				$data = [
					'user_id' => $user->id,
					'out_time' => $this->request->input('outTime'),
				];
				if($this->empInOut->addOutTime($data)){
					$this->response['status'] = true;
					$this->response['message'] 	= Lang::get('messages.200');
					return response()->json($this->response,200);			
				}
			}

	        $this->response['message'] 	= Lang::get('messages.500');						
		} catch (Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response);
	}

	public function validateData($rules)
	{
		$validateRequest = $this->validateRequest::make($this->request->all(), $rules);
		if ($validateRequest->fails()) {
	        $this->response['status'] 		= false;
	        $this->response['message'] 		= Lang::get('messages.400');
	        $this->response['error'] 		= $validateRequest->errors();
	        return response()->json($this->response, 400);
		}
	}
}
