<x-app-layout>
    <x-slot name="titre">Paramètres du compte</x-slot>

    <x-fond-mer :mot="['COMPTE']" vue="page" />

    @php($voletOuvert = match (true) {
        $errors->updatePassword->isNotEmpty() || session('status') === 'password-updated' => 'passe',
        $errors->userDeletion->isNotEmpty() => 'supprimer',
        default => 'identite',
    })
    <div class="coque max-w-3xl mx-auto px-3 sm:px-6 lg:px-8 lg:pb-10 sous-titre-en-mer space-y-5" x-data="{ volet: '{{ $voletOuvert }}' }">
            <h1 class="sr-only">Ton compte</h1>
            <div class="volets" role="group" aria-label="Ton compte">
                @foreach (['identite' => 'Identité', 'passe' => 'Mot de passe', 'supprimer' => 'Supprimer'] as $cle => $nom)
                    <button type="button" class="onglet" @click="volet = '{{ $cle }}'" :class="volet === '{{ $cle }}' && 'onglet-actif'" :aria-pressed="volet === '{{ $cle }}'">{{ $nom }}</button>
                @endforeach
            </div>

            <div class="coque-defile space-y-5">
            <div class="panneau p-4 sm:p-8" :class="volet !== 'identite' && 'max-lg:hidden'">
                <div class="max-w-xl">
                    @include('profile.partials.update-profile-information-form')
                </div>
            </div>

            <div class="panneau p-4 sm:p-8 max-lg:!mt-0" :class="volet !== 'passe' && 'max-lg:hidden'">
                <div class="max-w-xl">
                    @include('profile.partials.update-password-form')
                </div>
            </div>

            <div class="panneau p-4 sm:p-8 max-lg:!mt-0" :class="volet !== 'supprimer' && 'max-lg:hidden'">
                <div class="max-w-xl">
                    @include('profile.partials.delete-user-form')
                </div>
            </div>
            </div>

            <form method="POST" action="{{ route('logout') }}" class="lg:hidden">@csrf<x-secondary-button type="submit" class="w-full">Se déconnecter</x-secondary-button></form>
    </div>
</x-app-layout>
