<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;
use App\Models\Permission as rolePermission;
use Lang, DateTime, Validator;

class PermissionController extends Controller
{
	protected $request;
	protected $response;
	protected $Permissions;
	protected $rolePermission;
	protected $validateRequest;

	function __construct(Request $request, Validator $validateRequest, Permission $permissions, rolePermission $rolePermission)
	{
		$this->request = $request;
		$this->permissions = $permissions;
		$this->validateRequest = $validateRequest;
		$this->rolePermission = $rolePermission;
	}
	
	public function createPermission()
	{
		$this->response['status'] = false;
		try {
			$validateRequest = $this->validateRequest::make($this->request->all(), [
	            'permissionName' => 'required',
	        ]);

	        if ($validateRequest->fails()) {
	        	$this->response['status'] 		= false;
	        	$this->response['message'] 		= Lang::get('messages.400');
	        	$this->response['error'] 		= $validateRequest->errors();
	            return response()->json($this->response, 400);
	        }
			
			$resultData = $this->permissions->findOrCreate($this->request->input('permissionName'));
			if(isset($resultData)){
				$this->response['status'] 	= true;
				$this->response['message'] 	= Lang::get('messages.200');
				return response()->json($this->response, 201);
			}
			$this->response['message'] 	= Lang::get('messages.500');						
		} catch (Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response,500);
	}

	public function getPermissions()
	{
		$this->response['status'] = false;
		try {
			$resultData = $this->rolePermission->orderBy('created_at', 'desc')->get()->toArray();
			foreach ($resultData as $key => &$permission) {
				$permission['created_at'] = Date('d-m-Y',strtotime($permission['created_at']));
				$permission['updated_at'] = Date('F jS, Y',strtotime($permission['updated_at']));
			}
			if(isset($resultData)){
				$this->response['status'] 	= true;
				$this->response['message'] 	= Lang::get('messages.200');
				$this->response['data'] 	= $resultData;
				return response()->json($this->response,200);
			}
			$this->response['message'] 	= Lang::get('messages.500');						
		} catch (Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response,500);
	}

	
	public function get_permissions()
    {
        $this->response['status'] = false;
        try {
			$permissions = $this->permissions ->select('id','name')->get();
			$permissionsArray = [];
	
			foreach ($permissions as $permission) {
				$keyValue = explode('.', $permission->name);
				$key = trim($keyValue[0]);
	

				if (isset($keyValue[1])) {
					$value = $keyValue[1];
					$permissionsArray[$key][] = [
						'id' => $permission->id,
						'value' => trim($value)
					];
				}
			}
	// $data = [ $permissions ,$permissionsArray];

            if ($permissions) {
                $this->response['status'] = true;
                $this->response['message'] = Lang::get('messages.200');
                $this->response['permissions'] =$permissionsArray;
                return response()->json($this->response, 200);
            }
            $this->response['message'] = Lang::get('messages.404');
            return response()->json($this->response, 404);
        } catch (Exception $e) {
            $this->response['status'] = false;
            return response()->json($this->response, 500);
        }
    }

	public function updatePermission($id)
	{
		$this->response['status'] = false;
		try {
			$validateRequest = $this->validateRequest::make($this->request->all(), [
	            'permissionName' => 'required',
	        ]);

	        if ($validateRequest->fails()) {
	        	$this->response['status'] 		= false;
	        	$this->response['message'] 		= Lang::get('messages.400');
	        	$this->response['error'] 		= $validateRequest->errors();
	            return response()->json($this->response, 400);
	        }
			$permission = $this->rolePermission->find($id);
			if(isset($permission) && $permission !== null){
				$permission->name = $this->request->input('permissionName');
				$permission->save();
				$this->response['status'] 	= true;
				$this->response['message'] 	= Lang::get('messages.200');
				return response()->json($this->response, 200);
			}
			$this->response['message'] 	= Lang::get('messages.500');						
		} catch (Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response,500);
	}

	public function removePermission($id)
	{
		$this->response['status'] = false;
		try {
			$resultData = $this->permissions->findById($id);
			if(isset($resultData)){
				$resultData->delete();
				$this->response['status'] 	= true;
				$this->response['message'] 	= Lang::get('messages.200');
				return response()->json($this->response, 200);
			}
			$this->response['message'] 	= Lang::get('messages.500');						
		} catch (Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response,500);
	}
}
