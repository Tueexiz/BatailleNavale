<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Tous les emails du jeu ont le même habillage : resources/views/emails. Ici, seulement leurs textes. */
class EmailDuJeu
{
    public static function verification(object $joueur, string $lien): MailMessage
    {
        return self::creer('Confirme ton adresse pour jouer', [
            'titre' => 'Bienvenue à bord, '.$joueur->pseudo.'.',
            'texte' => 'Confirme ton adresse email et ta flotte peut prendre la mer.',
            'bouton' => 'Confirmer mon adresse',
            'lien' => $lien,
            'note' => 'Le lien marche pendant '.config('auth.verification.expire', 60).' minutes. Tu n\'as pas créé de compte ? Ignore cet email.',
        ]);
    }

    public static function motDePasse(object $joueur, string $jeton): MailMessage
    {
        return self::creer('Choisis un nouveau mot de passe', [
            'titre' => 'Mot de passe oublié ?',
            'texte' => $joueur->pseudo.', choisis-en un nouveau et reprends la barre.',
            'bouton' => 'Changer mon mot de passe',
            'lien' => route('password.reset', ['token' => $jeton, 'email' => $joueur->getEmailForPasswordReset()]),
            'note' => 'Le lien marche pendant '.config('auth.passwords.users.expire').' minutes. Tu n\'as rien demandé ? Ignore cet email, ton mot de passe ne change pas.',
        ]);
    }

    public static function codeConnexion(object $joueur, string $code, int $minutes): MailMessage
    {
        return self::creer($code.' est ton code de connexion', [
            'titre' => 'Ton code de connexion',
            'texte' => $joueur->pseudo.', tape ce code dans le jeu pour te connecter.',
            'code' => $code,
            'note' => "Le code marche pendant $minutes minutes. Ne le donne à personne. Ce n'était pas toi ? Quelqu'un connaît ton mot de passe : change-le vite.",
        ]);
    }

    private static function creer(string $sujet, array $donnees): MailMessage
    {
        return (new MailMessage)
            ->subject($sujet)
            ->view(['html' => 'emails.message', 'text' => 'emails.message-texte'], $donnees + ['sujet' => $sujet, 'code' => null, 'lien' => null, 'bouton' => null]);
    }
}
