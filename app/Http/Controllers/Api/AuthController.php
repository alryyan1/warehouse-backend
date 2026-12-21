<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ArabicValidation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required'],
        ]);

        // Slow down password guessing. Only FAILED attempts count, so many staff signing in
        // from one shared network at the start of a shift are never blocked:
        // 5 failures per minute for one username from one address, 20 per minute from one address.
        $userKey = 'login:'.Str::lower($credentials['username']).'|'.$request->ip();
        $ipKey = 'login-ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($userKey, 5) || RateLimiter::tooManyAttempts($ipKey, 20)) {
            return response()->json([
                'message' => 'محاولات دخول كثيرة، يرجى المحاولة بعد دقيقة',
            ], 429);
        }

        $user = User::where('username', $credentials['username'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($userKey, 60);
            RateLimiter::hit($ipKey, 60);

            throw ValidationException::withMessages([
                'username' => 'بيانات الدخول غير صحيحة',
            ]);
        }

        RateLimiter::clear($userKey);

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'username' => 'هذا الحساب موقوف، يرجى التواصل مع الإدارة',
            ]);
        }

        // Expired tokens are rejected anyway; drop this user's old ones so they don't pile up.
        if ($minutes = config('sanctum.expiration')) {
            $user->tokens()->where('created_at', '<', now()->subMinutes($minutes))->delete();
        }

        $token = $user->createToken('api-token')->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->load('department'),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'تم تسجيل الخروج']);
    }

    public function me(Request $request)
    {
        return response()->json($request->user()->load('department'));
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'current_password' => ['nullable', 'required_with:password', 'string'],
            'password' => ['nullable', Password::min(6)],
        ], ArabicValidation::messages(), [
            'name' => 'الاسم',
            'current_password' => 'كلمة المرور الحالية',
            'password' => 'كلمة المرور الجديدة',
        ]);

        if (! empty($data['password'])) {
            if (! Hash::check($data['current_password'], $user->password)) {
                throw ValidationException::withMessages([
                    'current_password' => 'كلمة المرور الحالية غير صحيحة',
                ]);
            }

            $user->password = Hash::make($data['password']);
        }

        $user->name = $data['name'];
        $user->save();

        return response()->json($user->load('department'));
    }
}
