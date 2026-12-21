{{-- Maquette 02 : Inscription --}}
<x-guest-layout>
    <h1 class="font-titre text-2xl mb-6">Créer un compte</h1>

    <form method="POST" action="{{ route('register') }}" class="space-y-5">
        @csrf

        <div>
            <x-input-label for="pseudo" value="Pseudo" />
            <x-text-input id="pseudo" class="block mt-1 w-full" type="text" name="pseudo" :value="old('pseudo')" required autofocus autocomplete="nickname" />
            <p class="mt-1 text-xs text-encre/80">3 à 30 caractères : lettres, chiffres, - et _</p>
            <x-input-error :messages="$errors->get('pseudo')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="email" value="Email" />
            <x-text-input id="email" class="block mt-1 w-full" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" value="Mot de passe" />
            <x-text-input id="password" class="block mt-1 w-full" type="password" name="password" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password_confirmation" value="Confirmer le mot de passe" />
            <x-text-input id="password_confirmation" class="block mt-1 w-full" type="password" name="password_confirmation" required autocomplete="new-password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <x-primary-button class="w-full">S'engager</x-primary-button>

        <p class="text-center text-sm text-encre/80">
            Déjà inscrit ?
            <a href="{{ route('login') }}" class="underline underline-offset-4 decoration-encre/40 hover:decoration-encre">Se connecter</a>
        </p>
    </form>
</x-guest-layout>
