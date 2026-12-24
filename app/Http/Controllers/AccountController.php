<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController
{
    public function edit(Request $request)
    {
        return response()->view('account', ['user' => $request->user()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $request)
    {
        // The account ID comes exclusively from the authenticated session.
        $accountId = $request->user()->getAuthIdentifier();
        $data = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($accountId)],
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'min:12', 'max:72', 'confirmed'],
            'password_confirmation' => ['nullable', 'string', 'max:72', 'required_with:password'],
        ]);

        $newPassword = $data['password'] ?? null;
        // bcrypt has a 72-byte input limit; do not silently truncate multibyte passwords.
        if ($newPassword !== null && strlen($newPassword) > 72) {
            throw ValidationException::withMessages(['password' => 'Use a password of no more than 72 bytes.']);
        }
        if ($newPassword === null && !empty($data['password_confirmation'])) {
            throw ValidationException::withMessages(['password' => 'Enter a new password before confirming it.']);
        }

        try {
            DB::transaction(function () use ($accountId, $data, $newPassword) {
                $user = User::query()->lockForUpdate()->findOrFail($accountId);
                if (!Hash::check($data['current_password'], $user->password)) {
                    throw ValidationException::withMessages(['current_password' => 'Your current password is incorrect.']);
                }
                if ($newPassword !== null && Hash::check($newPassword, $user->password)) {
                    throw ValidationException::withMessages(['password' => 'Choose a different new password.']);
                }
                if ($user->email === $data['email'] && $newPassword === null) {
                    throw ValidationException::withMessages(['email' => 'Enter a different email address or a new password.']);
                }
                // Do not accept an account ID, role, or other attributes supplied by the browser.
                $user->email = $data['email'];
                if ($newPassword !== null) {
                    $user->password = Hash::make($newPassword);
                }
                $user->setRememberToken(Str::random(60));
                $user->save();
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['email' => 'This email address is already in use.']);
        }

        // Require a fresh login, rotate CSRF token, and never retain submitted passwords.
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Account credentials updated. Sign in with your updated email and password.');
    }
}
