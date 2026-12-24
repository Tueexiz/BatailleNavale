<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\CodeConnexion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Double vérification (A2F) : le mot de passe est bon, mais le joueur n'est PAS encore connecté.
 * Sa connexion attend en session (jamais dans la page) le code à 6 chiffres reçu par email.
 */
class CodeConnexionController extends Controller
{
    private const MINUTES = 10;

    private const ESSAIS = 5; // par code

    private const ENVOIS = 5; // par joueur et par quart d'heure

    public function create(Request $request): View|RedirectResponse
    {
        $joueur = $this->joueurEnAttente($request);

        return $joueur ? view('auth.code', ['email' => $joueur->email]) : redirect()->route('login');
    }

    /** Vérifie le code tapé. */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'digits:6']], ['code' => 'Le code a 6 chiffres.']);

        if (! $joueur = $this->joueurEnAttente($request)) {
            return redirect()->route('login')->withErrors(['identifiant' => 'Ton code a expiré. Reconnecte-toi.']);
        }

        $attente = $request->session()->get('connexion');
        // Compté AVANT de vérifier et hors session : des essais envoyés en même temps ne passent pas au travers
        if (RateLimiter::hit('code-essai:'.sha1($attente['code']), self::MINUTES * 60) > self::ESSAIS) {
            $request->session()->forget('connexion');

            return redirect()->route('login')->withErrors(['identifiant' => 'Trop d\'essais. Reconnecte-toi pour recevoir un nouveau code.']);
        }
        if (! Hash::check($request->input('code'), $attente['code'])) {
            return back()->withErrors(['code' => 'Ce n\'est pas le bon code.']);
        }

        $request->session()->forget('connexion');

        return AuthenticatedSessionController::connecter($request, $joueur, $attente['souvenir']);
    }

    public function renvoyer(Request $request): RedirectResponse
    {
        if (! $joueur = $this->joueurEnAttente($request)) {
            return redirect()->route('login');
        }

        return self::demander($request, $joueur, $request->session()->get('connexion.souvenir'));
    }

    /** Met la connexion en attente et envoie un nouveau code. L'ancien ne marche plus. */
    public static function demander(Request $request, User $joueur, bool $souvenir): RedirectResponse
    {
        $page = redirect()->route('connexion.code');
        $limite = 'code-envoi:'.$joueur->id;
        if (RateLimiter::tooManyAttempts($limite, self::ENVOIS)) {
            $erreur = ['code' => 'Trop de codes demandés. Réessaie dans '.ceil(RateLimiter::availableIn($limite) / 60).' min.'];

            return $request->session()->has('connexion')
                ? $page->withErrors($erreur)
                : redirect()->route('login')->withErrors(['identifiant' => $erreur['code']]);
        }
        RateLimiter::hit($limite, 15 * 60);

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $request->session()->put('connexion', [
            'joueur' => $joueur->id,
            'souvenir' => $souvenir,
            'code' => Hash::make($code),
            'expire' => now()->addMinutes(self::MINUTES)->timestamp,
        ]);

        return $joueur->envoyer(new CodeConnexion($code, self::MINUTES))
            ? $page->with('status', 'Code envoyé.')
            : $page->withErrors(['code' => 'Le code n\'est pas parti. Réessaie dans un instant.']);
    }

    private function joueurEnAttente(Request $request): ?User
    {
        $attente = $request->session()->get('connexion');

        return $attente && $attente['expire'] > now()->timestamp ? User::find($attente['joueur']) : null;
    }
}
