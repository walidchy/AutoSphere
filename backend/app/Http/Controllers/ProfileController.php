<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:100', 'phone' => ['nullable', 'string', 'min:7', 'max:32', 'regex:/^[+0-9 ().-]+$/'],
            'locale' => 'sometimes|in:en,fr,ar', 'email_updates' => 'sometimes|boolean',
        ]);
        $user = $request->user();
        $user->forceFill($data)->save();
        return $user->fresh();
    }

    public function password(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => 'required|string|current_password:web',
            'password' => ['required', 'string', 'confirmed', 'max:128', Password::min(12), 'different:current_password'],
        ]);
        $user->password = $data['password'];
        $user->save();

        // Database-backed sessions can be revoked account-wide after a password change.
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)->delete();
        }
        return response()->noContent();
    }
}
