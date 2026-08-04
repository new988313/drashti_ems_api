<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Experience;
use App\Helpers\APIHelpers;
use Carbon\Carbon;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class ExperienceController extends Controller
{
    public function create(Request $request)
	{
		 $experience = new Experience();
         $experience->minExpYear  = $request->input('minExpYear');
         $experience->maxExpYear = $request->input('maxExpYear');
		 
		/*if($experience->save())
		{
		  $this->response['status']     = true;
          $this->response['message']     = Lang::get('messages.201');
          return response()->json($this->response, 201);
        } else {
          $this->response['status']     = false;
          $this->response['message']     = Lang::get('messages.400');
          return response()->json($this->response, 400);
               }*/
	  if($experience->save()){
	 $response= APIHelpers::createAPIResponse(false, 201, 'Record inserted successfully', null);
    return response()->json($response, 201);
	}else{
		$response= APIHelpers::createAPIResponse(true, 400, 'Record insertion failed', null);
    return response()->json($response, 400);
	}
	}
	
  public function show()
  {
      $experience = Experience::orderBy('created_at', 'desc')->get();
  
      $response = APIHelpers::createAPIResponse(false, 200, '', $experience);
      return response()->json($response, 200);
  }

    public function showbyid($id)
    {
      $experience = Experience::find($id);
      //return response()->json($experience);
	  /* if($experience!=null){
	      $this->response['status']     = true;
          $this->response['message']    = Lang::get('messages.200');
          $this->response['data']       = $experience;
	      return response()->json($this->response, 200);
	    }
       //return response()->json($qualification);
	    else{ 
	      $this->response['status']     = false;
          $this->response['message']     = Lang::get('messages.400');
          return response()->json($this->response, 400);}*/
		   if($experience!=null){
		   $response= APIHelpers::createAPIResponse(false, 200, '', $experience);
       return response()->json($response, 200);
		   }else{
			    $response= APIHelpers::createAPIResponse(true, 400, 'Bad input parameter', $experience);
         return response()->json($response, 400);
		   }
    }
	
	public function update(Request $request, $id)
    {
	 try{
       $experience = Experience::find($id);
       $experience->minExpYear  = $request->input('minExpYear');
       $experience->maxExpYear = $request->input('maxExpYear');
	   
	  /* if($experience->save())
		{
		  $this->response['status']     = true;
          $this->response['message']     = Lang::get('messages.201');
          return response()->json($this->response, 201);
        } else {
          $this->response['status']     = false;
          $this->response['message']     = Lang::get('messages.400');
          return response()->json($this->response, 400);
               }*/
			       if($experience->save()){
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
	}
	
    public function delete(Request $request, $id)
    {
       $experience = Experience::find($id);
	   
	   if($experience==null)
	   {
		   $this->response['status']     = false;
          $this->response['message']     = Lang::get('messages.400');
          return response()->json($this->response, 400);
	   }
       $experience->delete();
       $experience->deleted = 1;
      /* if ($experience->save()) {
       $this->response['status']     = true;
       $this->response['message']     = Lang::get('messages.200');
       return response()->json($this->response, 200);
     } else {
      $this->response['status']     = false;
      $this->response['message']     = Lang::get('messages.400');
      return response()->json($this->response, 400);
     }*/
	 if($experience->save()){
	 $response= APIHelpers::createAPIResponse(false, 200, 'Record deleted successfully', null);
    return response()->json($response, 200);
	}else{
		$response= APIHelpers::createAPIResponse(true, 400, 'Record delete failed', null);
    return response()->json($response, 400);
    }

   // return response()->json($jobs);
    }
}
