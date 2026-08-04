<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Qualification;
use App\Helpers\APIHelpers;
use Carbon\Carbon;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class QualificationController extends Controller
{
     public function create(Request $request)
	{
		 $qualification = new Qualification();
         $qualification->qualification  = $request->input('qualification');
         
		 if($qualification->save()){
	       $response= APIHelpers::createAPIResponse(false, 201, 'Record inserted successfully', null);
          return response()->json($response, 201);
	    }else{
		  $response= APIHelpers::createAPIResponse(true, 400, 'Record insertion failed', null);
          return response()->json($response, 400);
	    }
		
	}
	
	public function show()
    {
        $qualification = Qualification::orderBy('created_at', 'desc')->get();
      $response= APIHelpers::createAPIResponse(false, 200, '', $qualification);
      return response()->json($response, 200);
    }

    public function showbyid($id)
    {
      $qualification = Qualification::find($id);
	     if($qualification!=null){
		   $response= APIHelpers::createAPIResponse(false, 200, '', $qualification);
           return response()->json($response, 200);
	     }else{
	       $response= APIHelpers::createAPIResponse(true, 400, 'Bad input parameter', $qualification);
           return response()->json($response, 400);
		   }
    }
	
	public function update(Request $request, $id)
    {
		try{
       $qualification = Qualification::find($id);
       $qualification->qualification  = $request->input('qualification');
       
	    if($qualification->save()){
	       $response= APIHelpers::createAPIResponse(false, 200, 'Record updated successfully', null);
           return response()->json($response, 200);
	    }else{
		$response= APIHelpers::createAPIResponse(true, 400, 'Record update failed', null);
        return response()->json($response, 400);
	    }
	   
		} catch (\Exception $e) {
            $this->response['status'] = false;
			$this->response['message']     = Lang::get('messages.400');
        }
		 return response()->json($this->response, 500);
	}
	
    public function delete(Request $request, $id)
    {
	 
       $qualification = Qualification::find($id);
	  
	  if($qualification==null)
	   {
		   $this->response['status']     = false;
          $this->response['message']     = Lang::get('messages.400');
          return response()->json($this->response, 400);
	   }
       $qualification->delete();
       $qualification->deleted = 1;
      
	  if ($qualification->save()) {
         $response= APIHelpers::createAPIResponse(false, 200, 'Record deleted successfully', null);
         return response()->json($response, 200);
	   }else{
		 $response= APIHelpers::createAPIResponse(true, 400, 'Record delete failed', null);
         return response()->json($response, 400);
     }
	 
	 
		 return response()->json($this->response, 500);
	 
    }
}
