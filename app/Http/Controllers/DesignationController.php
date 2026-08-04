<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Designation;
use App\Helpers\APIHelpers;
use Illuminate\Support\Facades\Lang;

class DesignationController extends Controller
{
    public function create(Request $request)
    {
        $designation = new Designation();
        $designation->designation = $request->input('designation');
        $designation->paid_leave_allowed = $request->input('paid_leave_allowed');

        if ($designation->save()) {
            $response = APIHelpers::createAPIResponse(false, 201, 'Designation created successfully', null);
            return response()->json($response, 201);
        } else {
            $response = APIHelpers::createAPIResponse(true, 400, 'Designation creation failed', null);
            return response()->json($response, 400);
        }
    }

    public function show()
    {
        $designations = Designation::orderBy('created_at', 'desc')->get();
        $response = APIHelpers::createAPIResponse(false, 200, '', $designations);
        return response()->json($response, 200);
    }

    public function showById($id)
    {
        $designation = Designation::find($id);
        if ($designation != null) {
            $response = APIHelpers::createAPIResponse(false, 200, '', $designation);
            return response()->json($response, 200);
        } else {
            $response = APIHelpers::createAPIResponse(true, 400, 'Bad input parameter', null);
            return response()->json($response, 400);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $designation = Designation::find($id);
            $designation->designation = $request->input('designation');
            $designation->paid_leave_allowed = $request->input('paid_leave_allowed');

            if ($designation->save()) {
                $response = APIHelpers::createAPIResponse(false, 200, 'Designation updated successfully', null);
                return response()->json($response, 200);
            } else {
                $response = APIHelpers::createAPIResponse(true, 400, 'Designation update failed', null);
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
        $designation = Designation::find($id);

        if ($designation == null) {
            $response['status'] = false;
            $response['message'] = Lang::get('messages.400');
            return response()->json($response, 400);
        }

        if ($designation->delete()) {
            $response = APIHelpers::createAPIResponse(false, 200, 'Designation deleted successfully', null);
            return response()->json($response, 200);
        } else {
            $response = APIHelpers::createAPIResponse(true, 400, 'Designation delete failed', null);
            return response()->json($response, 400);
        }
    }
}