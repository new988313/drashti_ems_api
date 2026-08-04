<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Helpers\APIHelpers;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class JobController extends Controller
{
  /**
   * Display a listing of the resource.
   *
   * @return \Illuminate\Http\Response
   */

  public function index()
  {
  }

  public function create(Request $request)
  {
    $jobs = new Job();
    $jobs->jobTitle  = $request->input('jobTitle');
    $jobs->numberOfVacancies = $request->input('numberOfVacancies');
    $jobs->expRequired = $request->input('expRequired');
    $jobs->minQuallification = $request->input('minQuallification');
    $jobs->jobActive = $request->input('jobActive');
    $jobs->jobDescription = $request->input('jobDescription');
    $jobs->companyProfile = $request->input('companyProfile');
    $jobs->rolesResponbilities = $request->input('rolesResponbilities');
        $save = $jobs->save();
    
	 if($save){
	  $response= APIHelpers::createAPIResponse(false, 201, 'Record inserted successfully', null);
      return response()->json($response, 201);
	 }else{
		$response= APIHelpers::createAPIResponse(true, 400, 'Record insertion failed', null);
        return response()->json($response, 400);
	}
	
  }

  public function show()
  {
      $jobs = Job::orderBy('created_at', 'desc')->get();
      $response = APIHelpers::createAPIResponse(false, 200, '', $jobs);
      return response()->json($response, 200);
  }

  public function showbyid($id)
  {
     $jobs = Job::find($id);
   
		if($jobs!=null){
		   $response= APIHelpers::createAPIResponse(false, 200, '', $jobs);
           return response()->json($response, 200);
	    }else{
	       $response= APIHelpers::createAPIResponse(true, 400, 'Bad input parameter', $jobs);
           return response()->json($response, 400);
		   }
  }

  public function store(Request $request)
  {
  }

  public function update(Request $request, $id)
  {
   try{
    $jobs = Job::find($id);
    $jobs->jobTitle  = $request->input('jobTitle');
    $jobs->numberOfVacancies = $request->input('numberOfVacancies');
    $jobs->expRequired = $request->input('expRequired');
    $jobs->minQuallification = $request->input('minQuallification');
    $jobs->jobActive = $request->input('jobActive');
    $jobs->jobDescription = $request->input('jobDescription');
    $jobs->companyProfile = $request->input('companyProfile');
    $jobs->rolesResponbilities = $request->input('rolesResponbilities');

     if($jobs->save()){
	   $response= APIHelpers::createAPIResponse(false, 200, 'Record updated successfully', null);
       return response()->json($response, 200);
	 }else{
		$response= APIHelpers::createAPIResponse(true, 400, 'Record update failed', null);
        return response()->json($response, 400);
	}
  
   }catch (\Exception $e) {
            $this->response['status'] = false;
			$this->response['message']     = Lang::get('messages.400');
        }
		 return response()->json($this->response, 500);
   // return response()->json($jobs);
  }

  public function edit($id)
  {
  }

  public function delete(Request $request, $id)
  {
    $jobs = Job::find($id);
	
	 if($jobs==null)
	   {
		  $this->response['status']     = false;
          $this->response['message']     = Lang::get('messages.400');
          return response()->json($this->response, 400);
	   }
     $jobs->delete();
     $jobs->deleted = 1;
  
	  if($jobs->save()){
	    $response= APIHelpers::createAPIResponse(false, 200, 'Record deleted successfully', null);
        return response()->json($response, 200);
	  }else{
		$response= APIHelpers::createAPIResponse(true, 400, 'Record delete failed', null);
        return response()->json($response, 400);
     }
   // return response()->json($jobs);
  }
}
