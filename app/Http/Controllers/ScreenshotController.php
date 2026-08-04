<?php

namespace App\Http\Controllers;



use Illuminate\Http\Request;
use Carbon\Carbon;
use App\Helpers\APIHelpers;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;
use App\Models\Screenshot;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\File;

use Illuminate\Support\Facades\DB;





class ScreenshotController extends Controller
{
     public function savescreenshot(Request $request)
     {
	   
        $screenshots = new Screenshot();
        $screenshots->user_id  = $request->input('user_id');
        $screenshots->screenShotImage  = $request->input('screenShotImage');
	    $screenshots->screeShotDateTime  = $request->input('screeShotDateTime');
       
         if ($screenshots->save()) {
           $response= APIHelpers::createAPIResponse(false, 201, 'Record inserted successfully', null);
           return response()->json($response, 201);
	    }else{
		   $response= APIHelpers::createAPIResponse(true, 400, 'Record insertion failed', null);
           return response()->json($response, 400);
	  }
     }
   
    public function uploadscreenshot(Request $request)
	{
		 $this->response['status'] = false;
        try {
            if($request->hasFile('file')) {

            $file = $request->file('file');
            $imageName = date('ymdhis') . rand(1000, 100000) . '.png';
            $uploadStatus = $file->move(public_path('/uploads/screenshot'), $imageName);
            $uploadedImageResponse = array(
                "image_name" => $imageName,
                "image_url" => URL::to('/uploads/screenshot/' . $imageName),
                "mime" => $file->getClientMimeType()
            );
            if (isset($uploadedImageResponse) && ($uploadedImageResponse !== null || $uploadedImageResponse !== false)) {
                $this->response['status'] = true;
                $this->response['message']     = Lang::get('messages.200');
                $this->response['data']     = $uploadedImageResponse;
                return response()->json($this->response, 200);
            }
            $this->response['message']     = Lang::get('messages.500');
        }
        } catch (\Exception $e) {
            $this->response['status'] = false;
        }
        return response()->json($this->response, 500);
	}

   
   public function removescreenshot($id)
    {
        $screenshots = Screenshot::find($id);
		
		if($screenshots==null)
	   {
		   $this->response['status']     = false;
          $this->response['message']     = Lang::get('messages.400');
          return response()->json($this->response, 400);
	   }
        $screenshots->delete();
        $screenshots->deleted = 1;
      if($screenshots->save()){
	    $response= APIHelpers::createAPIResponse(false, 200, 'Record deleted successfully', null);
        return response()->json($response, 200);
	  }else{
		$response= APIHelpers::createAPIResponse(true, 400, 'Record delete failed', null);
        return response()->json($response, 400);
     }
	}
  
   public function showScreenshot()
   {
      $screenshots = Screenshot::all();
      $response= APIHelpers::createAPIResponse(false, 200, '', $screenshots);
      return response()->json($response, 200);
   }
    
   public function showScreenshotbyid(Request $request,$user_id)
  {
    //$screenshot['data'] = Screenshot::find($user_id);
	$screenshot=Screenshot::where('user_id',$user_id) -> get();	
     
	 if(!empty($screenshot->toArray())){
		   $response= APIHelpers::createAPIResponse(false, 200, '', $screenshot);
           return response()->json($response, 200);
	    }else{
	       $response= APIHelpers::createAPIResponse(true, 400, 'Bad input parameter', $screenshot);
           return response()->json($response, 400);
		}
		
  }

}