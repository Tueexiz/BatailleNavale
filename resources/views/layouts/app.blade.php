<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        @isset($seo)
            {{ $seo }}
        @else
            <title>{{ isset($titre) ? $titre.' · ' : '' }}{{ config('app.name', 'Bataille Navale') }}</title>
        @endisset
        <x-icones-site />

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=archivo:400,500,600,700|archivo-black:400&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        {{-- Permet à une page d'ajouter son propre script (ex. la scène 3D) --}}
        @stack('scripts')
    </head>
    <body class="font-sans antialiased text-encre">
        <div class="min-h-dvh max-lg:h-dvh max-lg:flex max-lg:flex-col">
            {{-- sansMenu : l'accueil a ses propres liens --}}
            @unless (isset($sansMenu))
                @include('layouts.navigation', ['surMer' => isset($surMer), 'surScene' => isset($surScene)])
            @endunless

            @isset($header)
                <header class="border-b border-encre/20">
                    <div class="max-w-7xl mx-auto py-5 px-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <main class="max-lg:flex-1 max-lg:min-h-0">
                {{ $slot }}
            </main>
        </div>

        {{-- Invitations à un salon reçues en direct --}}
        @include('salons.partials.invitations')
    </body>
</html>
