<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @isset($seo)
            {{ $seo }}
        @else
            <title>{{ config('app.name', 'Bataille Navale') }}</title>
            {{-- Connexion, mot de passe… : rien à montrer dans Google, c'est la racine qui compte --}}
            <meta name="robots" content="noindex, follow">
        @endisset
        <x-icones-site />

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=archivo:400,500,600,700|archivo-black:400&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-encre antialiased">
        <x-fond-mer :mot="['BATAILLE', 'NAVALE']" vue="connexion" :a-droite="true" />

        <a href="{{ route('regles') }}" class="lien entree absolute top-5 right-5 lg:top-9 lg:right-11 z-10">Règles</a>

        <div class="h-dvh lg:h-auto lg:min-h-dvh flex flex-col justify-end couche:justify-center lg:justify-center px-3 sm:px-6 lg:px-11 pt-[25dvh] couche:pt-3 lg:pt-10 pb-3 lg:pb-10">
            <p class="sr-only">Bataille Navale</p>
            <div class="entree panneau w-full sm:max-w-md px-5 sm:px-9 py-5 lg:py-8 min-h-0 max-lg:overflow-y-auto overscroll-contain [scrollbar-width:none]">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
