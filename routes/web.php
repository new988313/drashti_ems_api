<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/
use Illuminate\Http\Request;
Route::get('/', function () {
    return response()->json([ 'status' => 'false', 'message' => 'Something went wrong, Please try again!' ]);
});

Route::get('/*', function () {
    return response()->json([ 'status' => 'false', 'message' => 'Something went wrong, Please try again!' ]);
});
