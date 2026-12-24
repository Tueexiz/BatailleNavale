{{-- Maquette 01 : Connexion --}}
<x-guest-layout>
    <h1 class="font-titre text-xl lg:text-2xl mb-3 lg:mb-6">Connexion</h1>

    <x-auth-session-status class="mb-4" :status="session('status')" />

    <form method="POST" action="{{ route('login') }}" class="space-y-4 lg:space-y-5">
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
                <input id="remember_me" type="checkbox" class="rounded bg-white/60 border-encre/40 text-encre focus:ring-encre" name="remember">
                <span class="ms-2 text-sm text-encre/80">Se souvenir de moi</span>
            </label>
            @if (Route::has('password.request'))
                <a class="text-sm text-encre/80 hover:text-encre" href="{{ route('password.request') }}">Mot de passe oublié ?</a>
            @endif
        </div>

        <x-primary-button class="w-full">Prendre la mer</x-primary-button>

        <p class="text-center text-sm text-encre/80">
            Pas encore de compte ?
            <a href="{{ route('register') }}" class="underline underline-offset-4 decoration-encre/40 hover:decoration-encre">S'inscrire</a>
        </p>
    </form>
</x-guest-layout>
