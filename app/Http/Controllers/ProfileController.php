<?php

namespace App\Http\Controllers;

use App\Services\CredentialRevocationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $old = $user->only(['name', 'email', 'phone']);

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
        ]);

        $this->audit('profile.updated', $user, 'User updated profile details', $old, $user->only(['name', 'email', 'phone']));

        return redirect()->route('profile.edit')->with('success', 'Profile details updated.');
    }

    public function passwordEdit(Request $request): View
    {
        return view('profile.password', ['user' => $request->user()]);
    }

    public function passwordUpdate(Request $request, CredentialRevocationService $revocation): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($data['password']),
            'must_change_password' => false,
        ])->save();

        $request->session()->regenerate();
        $revoked = $revocation->revokeAll($user, $request->session()->getId());

        $this->audit('auth.password_changed', $user, "User changed password; revoked {$revoked['sessions']} other session(s) and {$revoked['tokens']} API token(s)");

        return redirect()->route('dashboard')->with('success', 'Password updated successfully. Other browser sessions and API tokens were revoked.');
    }
}
