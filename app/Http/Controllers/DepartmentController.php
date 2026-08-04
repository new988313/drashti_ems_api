<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Department;
use App\Helpers\APIHelpers;
use Illuminate\Support\Facades\Lang;

class DepartmentController extends Controller
{
    public function create(Request $request)
    {
        $department = new Department();
        $department->department = $request->input('department');
        // $department->paid_leave_allowed = $request->input('paid_leave_allowed');

        if ($department->save()) {
            $response = APIHelpers::createAPIResponse(false, 201, 'Department created successfully', null);
            return response()->json($response, 201);
        } else {
            $response = APIHelpers::createAPIResponse(true, 400, 'Department creation failed', null);
            return response()->json($response, 400);
        }
    }

    public function show()
    {
        $departments = Department::orderBy('created_at', 'desc')->get();
        $response = APIHelpers::createAPIResponse(false, 200, '', $departments);
        return response()->json($response, 200);
    }

    public function showById($id)
    {
        $department = Department::find($id);
        if ($department != null) {
            $response = APIHelpers::createAPIResponse(false, 200, '', $department);
            return response()->json($response, 200);
        } else {
            $response = APIHelpers::createAPIResponse(true, 400, 'Bad input parameter', null);
            return response()->json($response, 400);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $department = Department::find($id);
            $department->department = $request->input('department');

            if ($department->save()) {
                $response = APIHelpers::createAPIResponse(false, 200, 'Department updated successfully', null);
                return response()->json($response, 200);
            } else {
                $response = APIHelpers::createAPIResponse(true, 400, 'Department update failed', null);
                return response()->json($response, 400);
            }
        } catch (\Exception $e) {
            $response['status'] = false;
            $response['message'] = Lang::get('messages.400');
            return response()->json($response, 500);
        }
    }

    public function delete($id)
    {
        $department = Department::find($id);

        if ($department == null) {
            $response['status'] = false;
            $response['message'] = Lang::get('messages.400');
            return response()->json($response, 400);
        }

        if ($department->delete()) {
            $response = APIHelpers::createAPIResponse(false, 200, 'Department deleted successfully', null);
            return response()->json($response, 200);
        } else {
            $response = APIHelpers::createAPIResponse(true, 400, 'Department delete failed', null);
            return response()->json($response, 400);
        }
    }
}