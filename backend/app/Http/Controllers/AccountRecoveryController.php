<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\AccountSecurityMail;
use App\Services\CustomerUpdates;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AccountRecoveryController extends Controller
{
    public function forgot(Request $request)
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['email' => 'required|email|max:254']);
        abort_unless(CustomerUpdates::mailEnabled(), 503, 'Password recovery email is unavailable.');
        Password::sendResetLink([...$data, 'active' => true], function (User $user, string $token) {
            $url = rtrim(config('card.frontend_url'), '/').'/reset-password#'.http_build_query(['email' => $user->email, 'token' => $token]);
            $user->notify((new AccountSecurityMail('reset_password', $url))->locale($user->locale));
        });
        return response()->noContent(202);
    }

    public function reset(Request $request)
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'email' => 'required|email|max:254', 'token' => 'required|string|size:64',
            'password' => ['required', 'confirmed', 'string', 'max:128', PasswordRule::min(12)],
        ]);
        $status = DB::transaction(function () use ($data) {
            User::where('email', $data['email'])->lockForUpdate()->first();
            return Password::reset([...$data, 'active' => true], function (User $user, string $password) {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                if (config('session.driver') === 'database') {
                    DB::connection(config('session.connection'))->table(config('session.table'))->where('user_id', $user->id)->delete();
                }
            });
        });
        if ($status !== Password::PasswordReset) {
            throw ValidationException::withMessages(['email' => 'This reset link is invalid or expired.']);
        }
        return response()->noContent();
    }

    public function requestVerification(Request $request)
    {
        abort_unless(CustomerUpdates::mailEnabled(), 503, 'Email verification is unavailable.');
        self::sendVerification($request->user());
        return response()->noContent(202);
    }

    public static function sendVerification(User $user): void
    {
        if ($user->email_verified_at || !CustomerUpdates::mailEnabled()) {
            return;
        }
        $url = URL::temporarySignedRoute('account.email.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
        $user->notify((new AccountSecurityMail('verify_email', $url))->locale($user->locale));
    }

    public function verify(int $id, string $hash)
    {
        $user = User::findOrFail($id);
        abort_unless(hash_equals(sha1($user->email), $hash), 403);
        User::whereKey($id)->where('email', $user->email)->whereNull('email_verified_at')->update(['email_verified_at' => now()]);
        return redirect(rtrim(config('card.frontend_url'), '/').'/sign-in?verified=1');
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower($request->input('email'))]);
        }
    }
}
