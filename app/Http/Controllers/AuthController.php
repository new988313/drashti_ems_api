<?php

namespace App\Http\Controllers;

use App\Models\User;
use Hash;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use JWTAuth;
use Lang;
use Validator;
use Jenssegers\Agent\Agent;

class AuthController extends Controller
{
    protected $request;
    protected $response;
    protected $user;
    protected $validator;

    /**
     * Create a new AuthController instance.
     *
     * @return void
     */
    public function __construct(Request $request, User $user, Validator $validator)
    {
        //$this->middleware('auth:api', ['except' => ['login', 'register']]);
        $this->request = $request;
        $this->user = $user;
        $this->validator = $validator;
    }

    /**
     * Get a JWT via given credentials.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(Request $request)
    {
        $validator = $this->validator::make($request->all(), [
            'email' => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        if ($validator->fails()) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('Invalid Credentials');
            $this->response['error'] = $validator->errors();
            return response()->json($this->response, 400);
        }

        $credentials = $validator->validated();
        $user = User::where('email', $credentials['email'])->first();
        if (!$user) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('User Not Found');
            return response()->json($this->response, 401);
        }

        // $IpAddress = gethostbyname(gethostname());

        // if (is_null($user->allowed_ip)) {
        //     $this->response['status'] = false;
        //     $this->response['message'] = Lang::get('Ip Not Available');
        //     return response()->json($this->response, 401);
        // }

        // if ($user->allowed_ip !== $IpAddress) {
        //     $this->response['status'] = false;
        //     $this->response['message'] = Lang::get('Unauthorized Ip');
        //     return response()->json($this->response, 401);
        // }

        $agent = new Agent();
        $isMobile = $agent->isMobile();
        $isWindows = $agent->is('Windows');
        $isIphone = $agent->is('iPhone');
        $isFirefox = $agent->browser() == 'Firefox';
        $isDesktopMode = $agent->is('Macintosh') || $agent->is('Linux');

        $isMobileWindows = $isMobile && $isWindows;
        $isMobileIphone = $isMobile && $isIphone;
        $isMobileBrowser = $isMobile && $isFirefox;

        if (($isMobileWindows || $isMobileIphone || $isMobileBrowser  || $isDesktopMode) && !$user->hasRole('Super Admin')) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('Only admins can log in from mobile devices');
            return response()->json($this->response, 403);
        }

        if (!Hash::check($credentials['password'], $user->password)) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('Password Does Not Match');
            return response()->json($this->response, 401);
        }

        if ($user->user_logged == 0) {
            $this->response['status'] = false;
            $this->response['message'] = 'Your account is under review by administrator. We will get back to you soon!';
            return response()->json($this->response, 401);
        }

        User::where('id', $user->id)->update(['user_logged' => 1]);

        if (!$token = auth()->attempt($credentials)) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('Token Creation Failed');
            return response()->json($this->response, 401);
        }

        return $this->createNewToken($token);
    }
    /**
     * Register a User.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function register(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|between:2,100',
            'email' => 'required|string|email|max:100|unique:users',
            'password' => 'required|string|confirmed|min:6',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()], 400);
        }

        $user = new User;
        $user = $user->saveUser(array_merge(
            $validator->validated(),
            ['password' => Hash::make($request->password)]
        ));

        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.201');
        return response()->json($this->response, 201);
    }

    /**
     * Log the user out (Invalidate the token).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout()
    {
        try {
            auth()->logout();
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.logout');
            return response()->json($this->response, 200);
        } catch (\Tymon\JWTAuth\Exceptions\TokenExpiredException $e) {
            $this->response['status'] = true;
            $this->response['message'] = Lang::get('messages.logout');
            return response()->json($this->response, 200);
        } catch (\Tymon\JWTAuth\Exceptions\TokenInvalidException $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
            return response()->json($this->response, 400);
        } catch (\Tymon\JWTAuth\Exceptions\JWTException $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
            return response()->json($this->response, 400);
        }
    }

    /**
     * Refresh a token.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function refresh(Request $request)
    {
        try {
            $userId = $request->input('user_id');
            $user = User::findOrFail($userId);
    
            $newToken = JWTAuth::fromUser($user);
    
            // Fetch user permissions and roles
            $userPermissions = $user->getPermissionsViaRoles()->toArray();
            $permissions = [];
            foreach ($userPermissions as $userPermission) {
                array_push($permissions, $userPermission['name']);
            }
    
            $roles = $user->roles->pluck('name')->toArray();
    
            $response = [
                'status' => true,
                'message' => Lang::get('messages.200'),
                'data' => [
                    'access_token' => $newToken,
                    'token_type' => 'bearer',
                    'user' => $user,
                    'userAccess' => $permissions,
                    'roles' => $roles,
                ],
            ];
    
            return response()->json([
                'status' => true,
                'message' => 'Request process successfully',
                'data' => [
                    'headers' => [],
                    'original' => $response,
                    'exception' => null,
                ],
            ], 200);
    
        } catch (\Exception $e) {
            $this->response['status'] = false;
            $this->response['message'] = Lang::get('messages.500');
    
            return response()->json([
                'status' => true,
                'message' => 'Request process successfully',
                'data' => [
                    'headers' => [],
                    'original' => [
                        'status' => false,
                        'message' => Lang::get('messages.500'),
                        'data' => null,
                    ],
                    'exception' => $e->getMessage(),
                ],
            ], 400);
        }
    }

    /**
     * Get the token array structure.
     *
     * @param  string $token
     *
     * @return \Illuminate\Http\JsonResponse
     */
    protected function createNewToken($token)
    {
        $userPermissions = (Auth::user() !== null) ? Auth::user()->getPermissionsViaRoles()->toArray() : [];
        $permissions = [];
        foreach ($userPermissions as $key => $userPermission) {
            array_push($permissions, $userPermission['name']);
        }
        $this->response['status'] = true;
        $this->response['message'] = Lang::get('messages.200');
        $this->response['data'] = [
            'access_token' => $token,
            'token_type' => 'bearer',
            'user' => Auth()->user(),
            'userAccess' => $permissions,
        ];
        return response()->json($this->response, 200);
    }

    public function updateUserStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required',
            'user_logged' => 'required',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()], 400);
        }

        $user = User::find($request->id);
        $user->user_logged = $request->user_logged;
        $user->save();

        return response()->json(['status' => true, 'message' => 'User status updated successfully.'], 200);
    }

    public function sendOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()], 400);
        }

        $user = User::where('personal_email', $request->email)->first();

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found.'], 404);
        }

        $otp = rand(100000, 999999);

        \App\Models\Otp::create([
            'user_id' => $user->id,
            'otp' => $otp,
            'expires_at' => now()->addMinutes(10),
        ]);

        try {
            Mail::to($user->personal_email)->send(new \App\Mail\OtpMail($otp, $user));
        } catch (\Exception $e) {
            return response()->json(['status' => false, 'message' => 'Failed to send OTP email. ' . $e->getMessage()], 500);
        }

        return response()->json(['status' => true, 'message' => 'OTP sent to your email.'], 200);
    }

    public function verifyOtp(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'otp' => 'required|integer',
        ]);

        if ($validator->fails()) {
            return response()->json(['status' => false, 'message' => $validator->errors()], 400);
        }

        $user = User::where('personal_email', $request->email)->first();

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found.'], 404);
        }

        $otpRecord = \App\Models\Otp::where('user_id', $user->id)
            ->where('otp', $request->otp)
            ->where('expires_at', '>', now())
            ->first();

        if (!$otpRecord) {
            return response()->json(['status' => false, 'message' => 'Invalid or expired OTP.'], 400);
        }

        return response()->json(['status' => true, 'message' => 'OTP verified.'], 200);
    }

    public function resetPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
            'otp' => 'required|integer',
            'password' => ['required', 'regex:/^(?=.*\d)(?=.*[A-Z])(?=.*\W).{8,16}$/', 'confirmed'],
            'password_confirmation' => ['required', 'regex:/^(?=.*\d)(?=.*[A-Z])(?=.*\W).{8,16}$/'],
        ]);

        if ($validator->fails()) {
            if ($validator->errors()->has('password')) {
                return response()->json(['status' => false, 'message' => 'Password confirmation does not match.'], 400);
            }
            return response()->json(['status' => false, 'message' => $validator->errors()->first()], 400);
        }

        $user = User::where('personal_email', $request->email)->first();

        if (!$user) {
            return response()->json(['status' => false, 'message' => 'User not found.'], 404);
        }

        $otpRecord = \App\Models\Otp::where('user_id', $user->id)
            ->where('otp', $request->otp)
            ->where('expires_at', '>', now())
            ->first();

        if (!$otpRecord) {
            return response()->json(['status' => false, 'message' => 'Invalid or expired OTP.'], 400);
        }

        $user->password = Hash::make($request->password);
        $user->save();

        $otpRecord->forceDelete();

        return response()->json(['status' => true, 'message' => 'Password reset successfully.'], 200);
    }


}

