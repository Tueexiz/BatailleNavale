<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\Salon;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $joueur = $request->authenticate();

        return $joueur->demandeUnCode()
            ? CodeConnexionController::demander($request, $joueur, $request->boolean('remember'))
            : self::connecter($request, $joueur, $request->boolean('remember'));
    }

    public static function connecter(Request $request, User $joueur, bool $souvenir): RedirectResponse
    {
        Auth::login($joueur, $souvenir);

        $request->session()->regenerate();
        $request->user()->noterActivite(forcer: true); // repasse « en ligne »

        return redirect()->intended(route('accueil', absolute: false));
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        // Déconnexion volontaire : le joueur apparaît tout de suite « hors ligne » chez ses amis
        Salon::changerPresence([$request->user()->id], 'hors_ligne');

        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
