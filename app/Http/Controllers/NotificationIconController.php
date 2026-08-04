<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\NotificationIcon;

class NotificationIconController extends Controller
{
    public function index()
    {
        $icons = NotificationIcon::all()->pluck('icon_key', 'label');
        return response()->json($icons);
    }

public function store(Request $request)
{
    $data = $request->all();
    \Log::info('Received data:', $data); 
    try {
        foreach ($data as $label => $iconKey) {
            NotificationIcon::updateOrCreate(
                ['label' => $label],
                ['icon_key' => $iconKey]
            );
        }
        return response()->json(['message' => 'Icons saved successfully!']);
    } catch (\Exception $e) {
        \Log::error('Error saving icons:', ['error' => $e->getMessage()]);
        return response()->json(['message' => 'Error saving icons.'], 500);
    }
}
}