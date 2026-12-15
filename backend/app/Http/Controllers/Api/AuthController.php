<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string|max:255']);
        if (!Auth::guard('web')->attempt($credentials + ['blocked_at' => null])) {
            throw ValidationException::withMessages(['email' => ['Неверная почта или пароль.']]);
        }
        $request->session()->regenerate();
        return response()->json($request->user()->load('group')->append('avatar_url'));
    }

    public function me(Request $request)
    {
        return response()->json($request->user()->load('group')->append('avatar_url'));
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->noContent();
    }
}
