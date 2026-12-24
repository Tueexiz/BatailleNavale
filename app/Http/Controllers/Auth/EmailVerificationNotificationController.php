<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification notification.
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('accueil', absolute: false));
        }

        return $request->user()->sendEmailVerificationNotification()
            ? back()->with('status', 'verification-link-sent')
            : back()->withErrors(['email' => 'L\'email n\'est pas parti. Réessaie dans un instant.']);
    }
}
