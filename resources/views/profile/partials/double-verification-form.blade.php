@php($active = $user->double_verification)
<section>
    <h2 class="titre-section">Double vérification {{ $active ? 'activée' : '' }}</h2>
    <p class="mt-1 text-sm text-encre/80">À chaque connexion, en plus du mot de passe, un code arrive par email. Même avec ton mot de passe, personne d'autre n'entre.</p>

    @unless ($user->hasVerifiedEmail())
        <p class="mt-3 font-semibold text-sm">Confirme d'abord ton adresse email.</p>
    @else
    <form method="post" action="{{ route('profile.double-verification') }}" class="mt-4 space-y-3 lg:space-y-6">
        @csrf
        @method('put')
        <input type="hidden" name="activer" value="{{ $active ? 0 : 1 }}">
        <div>
            <x-input-label for="double_verification_password" value="Ton mot de passe" />
            <x-text-input id="double_verification_password" name="password" type="password" class="mt-1 block w-full" required autocomplete="current-password" />
            <x-input-error :messages="$errors->doubleVerification->all()" class="mt-2" />
        </div>
        @if ($active)
            <x-secondary-button type="submit">Désactiver</x-secondary-button>
        @else
            <x-primary-button>Activer</x-primary-button>
        @endif
    </form>
    @endunless
</section>
