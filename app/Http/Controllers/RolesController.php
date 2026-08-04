<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Lang, DateTime, Auth, Validator;
use Spatie\Permission\Models\Role;
use App\Models\Role as UserRole;
use Spatie\Permission\Models\Permission;
use Illuminate\Support\Facades\DB;

class RolesController extends Controller
{
	protected $request;
	protected $response;
	protected $roles;
	protected $validateRequest;
	protected $Permissions;
	protected $userRole;

	function __construct(Request $request, Validator $validateRequest, Role $roles, Permission $permissions, UserRole $userRole)
	{
		$this->request = $request;
		$this->roles = $roles;
		$this->validateRequest = $validateRequest;
		$this->permissions = $permissions;
		$this->userRole = $userRole;
	}

	public function createRole()
	{
		$this->response['status'] = false;
		try {

			$validateRequest = $this->validateRequest::make($this->request->all(), [
	            'roleName' => 'required',
	        ]);

	        if ($validateRequest->fails()) {
	        	$this->response['status'] 		= false;
	        	$this->response['message'] 		= Lang::get('messages.400');
	        	$this->response['error'] 		= $validateRequest->errors();
	            return response()->json($this->response, 400);
	        }
			
			$resultData = $this->roles->findOrCreate($this->request->input('roleName'), Auth::getDefaultDriver());
			if(isset($resultData)){
				$role = $this->roles->findByName($this->request->input('roleName'));
				if(!empty($this->request->input('permissionName'))){
					$role->givePermissionTo($this->request->input('permissionName'));
				}
				$this->response['status'] 	= true;
				$this->response['message'] 	= Lang::get('messages.200');
				return response()->json($this->response, 201);
			}
			$this->response['message'] 	= Lang::get('messages.500');						
		} catch (Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response, 500);
	}

	public function getRoles()
	{
		$this->response['status'] = false;
		try {
			$resultData = $this->roles->with('permissions')->orderBy('created_at', 'DESC')->get()->toArray();
			foreach ($resultData as $key => &$role) {
				$role['created_at'] = Date('d-m-Y',strtotime($role['created_at']));
				$role['updated_at'] = Date('F jS, Y',strtotime($role['updated_at']));
				foreach ($role['permissions'] as $key => &$rolesPermissions) {
					$rolesPermissions['created_at'] = Date('F jS, Y',strtotime($rolesPermissions['created_at']));
					$rolesPermissions['updated_at'] = Date('F jS, Y',strtotime($rolesPermissions['updated_at']));
				}
			}
			if(isset($resultData)){
				$this->response['status'] 	= true;
				$this->response['message'] 	= Lang::get('messages.200');
				$this->response['data'] 	= $resultData;
				return response()->json($this->response, 200);
			}
			$this->response['message'] 	= Lang::get('messages.500');						
		} catch (Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response, 500);
	}

	public function getRoleById($roleId)
	{
		$this->response['status'] = false;
		try {
			$role = $this->roles->where('id', $roleId)->first();
			if (!$role) {
				$this->response['message'] = Lang::get('messages.404');
				return response()->json($this->response, 404);
			}
	
			$rolePermissions = $role->permissions->pluck('name', 'id')->toArray();
	
			$permissions = Permission::select('id', 'name')->get();
			$permissionsArrayAll = [];
			foreach ($permissions as $permission) {
				$keyValue = explode('.', $permission->name);
				$key = trim($keyValue[0]);
	
				if (isset($keyValue[1])) {
					$value = trim($keyValue[1]);
					$checked = isset($rolePermissions[$permission->id]);
	
					$permissionsArrayAll[$key][] = [
						'id' => $permission->id,
						'value' => $value,
						'checked' => $checked,
					];
				}
			}
	
			$roleData = [
				'role_id' => $role->id,
				'role_name' => $role->name,
				'permissions' => $permissionsArrayAll
			];
	
			$this->response['status'] = true;
			$this->response['message'] = Lang::get('messages.200');
			$this->response['data'] = $roleData;
			return response()->json($this->response, 200);
		} catch (Exception $e) {
			$this->response['status'] = false;
			return response()->json($this->response, 500);
		}
	}

	public function updateRole($id)
	{
		// $this->response['status'] = false;
		// try {
	
			$role = $this->userRole->find($id);
			if (!$role) {
				$this->response['message'] = Lang::get('messages.404');
				return response()->json($this->response, 404);
			}

			if ($this->request->has('roleName')) {
				$role->name = $this->request->input('roleName');
				$role->save();
			}
	
			$newPermissions = $this->request->permission_id;
			$currentPermissions = $role->permissions()->pluck('permissions.id')->toArray();

	
			$toAdd = array_diff($newPermissions, $currentPermissions);
			$toRemove = array_diff($currentPermissions, $newPermissions);
	
			foreach ($toAdd as $permissionId) {
				DB::table('role_has_permissions')->insert([
					'permission_id' => $permissionId,
					'role_id' => $id
				]);
			}
	
			if (!empty($toRemove)) {
				DB::table('role_has_permissions')
					->where('role_id', $id)
					->whereIn('permission_id', $toRemove)
					->delete();
			}
	
			$this->response['status'] = true;
			$this->response['message'] = Lang::get('messages.200');
			return response()->json($this->response, 200);
	
		// } catch (Exception $e) {
		// 	$this->response['status'] = false;
		// 	$this->response['message'] = Lang::get('messages.500');
		// 	$this->response['error'] = $e->getMessage();
		// 	return response()->json($this->response, 500);
		// }
	}

	public function assignPermission($roleId)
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
			
			$role = $this->roles->findById($roleId);
			if(isset($role) && $role !== null){
				if($role->name === 'super-admin'){
					$role->givePermissionTo($this->permissions::getPermissions());	
				}else{
					$role->givePermissionTo($this->request->input('permissionName'));
				}
				$this->response['status'] 	= true;
				$this->response['message'] 	= Lang::get('messages.200');
				return response()->json($this->response, 200);
			}
			$this->response['message'] 	= Lang::get('messages.500');						
		} catch (Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response, 500);
	}

	public function removePermission($roleId)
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
			
			$role = $this->roles->findById($roleId);
			if(isset($role) && $role !== null){
				$role->revokePermissionTo($this->request->input('permissionName'));
				$this->response['status'] 	= true;
				$this->response['message'] 	= Lang::get('messages.200');
				return response()->json($this->response, 200);
			}
			$this->response['message'] 	= Lang::get('messages.500');						
		} catch (Exception $e) {
			$this->response['status'] = false; 
		}
		return response()->json($this->response, 500);
	}

	public function removeRole($id)
	{
		$this->response['status'] = false;
		try {
			$resultData = $this->roles->findById($id);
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
