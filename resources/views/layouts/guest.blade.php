<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'Bataille Navale') }}</title>

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600|russo-one:400&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-slate-100 antialiased">
        <div class="min-h-screen flex flex-col justify-center items-center px-4 py-10">
            <a href="/" class="flex flex-col items-center gap-3">
                <x-application-logo class="w-16 h-16 text-radar" />
                <span class="font-titre text-3xl tracking-[0.15em] uppercase">Bataille Navale</span>
            </a>

            <div class="panneau w-full sm:max-w-md mt-8 px-8 py-7">
                {{ $slot }}
            </div>
        </div>
    </body>
</html>
