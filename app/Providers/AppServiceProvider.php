<?php

namespace App\Providers;

use App\Notifications\EmailDuJeu;
use App\Support\ConnexionSQLite;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Connection;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Connection::resolverFor('sqlite', fn (...$reglages) => new ConnexionSQLite(...$reglages));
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
