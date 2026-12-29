<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $user = User::where('email', $credentials['email'])->first();
        if ($user && (! $user->is_active || $user->trashed())) {
            throw ValidationException::withMessages(['email' => ['This account is inactive.']]);
        }
        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => ['The provided credentials are incorrect.']]);
        }
        if ($user->password_change_required) {
            throw ValidationException::withMessages(['email' => ['Change your temporary password through the web login before using the API.']]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        return response()->json(['token' => $user->createToken('api')->plainTextToken, 'user' => $user], 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } elseif ($request->bearerToken() !== null) {
            $request->user()->tokens()->where('token', hash('sha256', $request->bearerToken()))->delete();
        }

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => $request->user()->load('roles.permissions')]);
    }
}
