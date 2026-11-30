<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class SessionController extends Controller
{
    public function register(Request $request)
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'email' => ['required', 'email', 'max:254', 'unique:users'],
            'password' => ['required', 'string', 'max:128', Password::min(12)],
            'locale' => ['sometimes', 'in:en,fr,ar'],
        ]);
        $user = User::create($data)->refresh();
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        AccountRecoveryController::sendVerification($user);
        return response()->json($user, 201);
    }

    public function login(Request $request)
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }
        $credentials = $request->validate(['email' => 'required|email|max:254', 'password' => 'required|string|max:128']);
        if (!Auth::guard('web')->attempt([...$credentials, 'active' => true])) {
            throw ValidationException::withMessages(['email' => 'Check your email address and password.']);
        }
        $request->session()->regenerate();
        return response()->json(Auth::guard('web')->user());
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->noContent();
    }
}
