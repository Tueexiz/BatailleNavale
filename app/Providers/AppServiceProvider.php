<?php

namespace App\Providers;

use App\Notifications\EmailDuJeu;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        VerifyEmail::toMailUsing(EmailDuJeu::verification(...));
        ResetPassword::toMailUsing(EmailDuJeu::motDePasse(...));
    }
}
