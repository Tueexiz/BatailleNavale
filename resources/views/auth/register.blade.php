{{-- Maquette 02 : Inscription. Sert aussi de première page du site ($racine), la seule avec les règles que Google lit --}}
@php $racine ??= false; @endphp
<x-guest-layout>
    @if ($racine)
        <x-slot name="seo">
            <x-seo titre="Bataille Navale en ligne gratuite, en 3D et à plusieurs"
                description="Joue à la bataille navale en ligne dans ton navigateur : contre l'IA, en duel ou en équipe jusqu'à 16 contre 16. Gratuit, en 3D, sans téléchargement." />
        </x-slot>
    @endif

    {{-- À la racine, le titre de la page est celui du jeu : à l'écran, ce sont les lettres 3D --}}
    @if ($racine)
        <h1 class="sr-only">Bataille Navale en ligne, gratuite et en 3D</h1>
        <h2 class="font-titre text-xl lg:text-2xl mb-3 lg:mb-6">Créer un compte</h2>
    @else
        <h1 class="font-titre text-xl lg:text-2xl mb-3 lg:mb-6">Créer un compte</h1>
    @endif

    <form method="POST" action="{{ route('register') }}" class="space-y-3 lg:space-y-5">
        @csrf

        <div>
            <div class="flex items-baseline justify-between gap-3">
                <x-input-label for="pseudo" value="Pseudo" />
                <p class="text-xs text-encre/80">3 à 30 lettres, chiffres, - ou _</p>
            </div>
            <x-text-input id="pseudo" class="block mt-1 w-full" type="text" name="pseudo" :value="old('pseudo')" required :autofocus="! $racine" autocomplete="nickname" />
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

        {{-- Piège à robots : invisible et hors du parcours clavier, un robot le remplit --}}
        <div class="absolute -left-[9999px]" aria-hidden="true"><input type="text" name="info_sup" tabindex="-1" autocomplete="off"></div>
        <x-input-error :messages="$errors->get('info_sup')" />

        <x-primary-button class="w-full">S'engager</x-primary-button>

        <p class="text-center text-sm text-encre/80">
            Déjà inscrit ?
            <a href="{{ route('login') }}" class="underline underline-offset-4 decoration-encre/40 hover:decoration-encre">Se connecter</a>
        </p>
    </form>
</x-guest-layout>
