<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\File; 
use Illuminate\Support\Facades\Validator;


class MediaController extends Controller
{
	protected $request;
	protected $response;
	protected $validateRequest;

	function __construct(Request $request, Validator $validateRequest)
	{
		$this->request = $request;
		$this->validateRequest = $validateRequest;
	}

	public function uploadFile()
	{
		$this->response['status'] = false;
		try {
			$this->validateData([ 'file' => 'required|image:jpeg,png,jpg,gif,svg|max:2048',]);
			$uploadFolder = 'users';
			$file = $this->request->file('file');
			$imageName = time().'.jpg';
			$uploadStatus = $this->request->file->move(public_path('/uploads/users'), $imageName);
			$uploadedImageResponse = array(
				"image_name" => $imageName,
				"image_url" => URL::to('/uploads/users/'.$imageName),
				"mime" => $file->getClientMimeType()
			);
			if(isset($uploadedImageResponse) && ($uploadedImageResponse !== null || $uploadedImageResponse !== false)){
				$this->response['status'] = true;
				$this->response['message'] 	= Lang::get('messages.200');
				$this->response['data'] 	= $uploadedImageResponse;
				return response()->json($this->response,200);	
			}
			$this->response['message'] 	= Lang::get('messages.500');						
		} catch (\Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response,500);
	}

	public function removeFile()
	{
		$this->response['status'] = false;
		try {
			$this->validateData(['file' => 'required']);
			$file = $this->request->input('file');
			
			$user = DB::table('users')
				->where('photo', 'like', '%' . $file . '%')
				->first();
			
			if ($user) {
				DB::table('users')
					->where('id', $user->id)
					->update(['photo' => null]);
				
				$this->response['status'] = true;
				$this->response['message'] = Lang::get('messages.200');
				return response()->json($this->response, 200);
			} else {
				$this->response['message'] = "Image not found!";
			}
		} catch (Exception $e) {
			$this->response['status'] = false;
		}
		return response()->json($this->response, 500);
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
