<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function show(Request $request): Response
    {
        return Inertia::render('Accounts', [
            'section' => 'profile',
            'emailAvailable' => \App\Services\CustomerSecurity::emailAvailable(),
            'organization' => $request->user()->organization()->first(),
            'profile' => $request->user()->only('name', 'email', 'phone', 'company', 'company_website', 'email_verified_at'),
            'status' => session('account_status'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:254', Rule::unique('users')->ignore($user)],
            ...\App\Support\CustomerDetails::rules($request),
        ]);
        $emailChanged = $data['email'] !== $user->email;
        if ($emailChanged) {
            $request->validate(['current_password' => ['required', 'string', 'current_password']]);
            Password::deleteToken($user);
            $user->email_verified_at = null;
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $data) {
            $user->newQuery()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            \App\Support\CustomerDetails::save($user, $data);
        });
        if ($emailChanged) {
            $user->invalidateSessions();
            $request->session()->regenerate(true);

            return $this->resend($request);
        }

        return to_route('profile')->with('account_status', 'Profile saved.');
    }

    public function verificationPage(EmailVerificationRequest $request): \Illuminate\Http\Response
    {
        return response()->view('verifying', [], 200, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return to_route('profile')->with('account_status', 'Email verified.');
    }

    public function resend(Request $request): RedirectResponse
    {
        if (!\App\Services\CustomerSecurity::emailAvailable()) {
            return to_route('profile')->with('account_status', 'Email verification is temporarily unavailable.');
        }
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return redirect(\App\Services\CustomerSecurity::pending($request) ? '/security' : '/profile')->with('account_status', $request->user()->hasVerifiedEmail()
            ? 'Email already verified.'
            : 'Check your inbox for a verification link.');
    }
}
