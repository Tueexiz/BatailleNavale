<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        if ($request->user()->wasChanged('email')) {
            $request->user()->sendEmailVerificationNotification();
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    /** Active ou coupe la double vérification. Le mot de passe est demandé dans les deux sens. */
    public function doubleVerification(Request $request): RedirectResponse
    {
        $donnees = $request->validateWithBag('doubleVerification', [
            'password' => ['required', 'current_password'],
            'activer' => ['required', 'boolean'],
        ]);
        abort_if($donnees['activer'] && ! $request->user()->hasVerifiedEmail(), 403); // le code n'arriverait pas
        $request->user()->forceFill(['double_verification' => $donnees['activer']])->save();

        return Redirect::route('profile.edit')->with('status', 'double-verification');
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }
}
