<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Laravel 11 est prévu pour PHP 8.2 à 8.4. Sous PHP 8.5, Laravel lit sa configuration
// interne avant d'installer son propre gestionnaire d'erreurs : PHP afficherait alors
// des avertissements « Deprecated » au milieu des pages et des réponses JSON.
// On les masque jusque-là ; ensuite Laravel les gère lui-même (sans les afficher).
error_reporting(E_ALL & ~E_DEPRECATED);

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Bootstrap Laravel and handle the request...
(require_once __DIR__.'/../bootstrap/app.php')
    ->handleRequest(Request::capture());
