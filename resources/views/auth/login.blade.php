{{-- Maquette 01 : Connexion --}}
<x-guest-layout>
    <h1 class="titre-section mb-6">Connexion</h1>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="identifiant" value="Pseudo ou email" />
            <x-text-input id="identifiant" class="block mt-1 w-full" type="text" name="identifiant" :value="old('identifiant')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('identifiant')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" value="Mot de passe" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div class="flex items-center justify-between">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded bg-abysse border-acier text-radar focus:ring-radar" name="remember">
                <span class="ms-2 text-sm text-slate-400">Se souvenir de moi</span>
            </label>
            @if (Route::has('password.request'))
                <a class="text-sm text-slate-400 hover:text-radar" href="{{ route('password.request') }}">Mot de passe oublié ?</a>
            @endif
        </div>

        <x-primary-button class="w-full">Prendre la mer</x-primary-button>

        <p class="text-center text-sm text-slate-400">
            Pas encore de compte ?
            <a href="{{ route('register') }}" class="text-radar hover:underline">S'inscrire</a>
        </p>
    </form>
</x-guest-layout>
