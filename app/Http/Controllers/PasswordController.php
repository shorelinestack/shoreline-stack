<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    private const PASSWORD_RULES = ['required', 'string', 'min:12', 'max:72', 'confirmed'];

    public function requestLink(): Response
    {
        return Inertia::render('Accounts', [
            'section' => session('password_changed') ? 'changed' : 'forgot',
            'status' => session('account_status'),
        ]);
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email', 'max:254']]);
        Password::sendResetLink($credentials + ['is_active' => true]);

        return to_route('password.request')->with('account_status',
            'If this address belongs to an active account, check your inbox for a reset link.');
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('Accounts', [
            'section' => 'reset', 'setup'=>$request->boolean('setup'),
            'token' => $token,
            'email' => $request->string('email')->toString(),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:254'],
            'password' => self::PASSWORD_RULES,
        ]);
        $details = $request->boolean('setup')
            ? $request->validate(\App\Support\CustomerDetails::rules($request)) : [];
        $status = Password::reset($credentials + ['is_active' => true], function (User $user, string $password) use ($details) {
            if ($details && !$user->is_admin && !$user->hasVerifiedEmail()) {
                \Illuminate\Support\Facades\DB::transaction(function () use ($user, $details) {
                    $owner = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                    $missing = array_filter($details, fn ($value, $key) => filled($value) && blank($owner->$key), ARRAY_FILTER_USE_BOTH);
                    if ($missing) \App\Support\CustomerDetails::save($owner, $missing);
                });
            }
            $this->savePassword($user, $password);
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['email' => 'This reset link is invalid or expired. Request a new link.']);
        }

        return to_route('password.request')->with('password_changed', true);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => self::PASSWORD_RULES,
        ]);
        $this->savePassword($request->user(), $data['password']);
        Password::deleteToken($request->user());
        $request->session()->regenerate(true);

        return to_route('profile')->with('account_status', 'Password updated.');
    }

    private function savePassword(User $user, string $password): void
    {
        $user->password = Hash::make($password);
        $user->invalidateSessions();
    }
}
