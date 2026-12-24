<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CodeConnexion extends Notification
{
    public function __construct(public string $code, private int $minutes) {}

    public function via(object $joueur): array
    {
        return ['mail'];
    }

    public function toMail(object $joueur): MailMessage
    {
        return EmailDuJeu::codeConnexion($joueur, $this->code, $this->minutes);
    }
}
