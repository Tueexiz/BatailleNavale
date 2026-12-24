{{-- Fin de partie SANS VAINQUEUR : tous les joueurs étaient partis depuis plus de 5 minutes --}}
<x-app-layout>
    <x-slot name="titre">Partie abandonnée</x-slot>

    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-4 lg:py-10 space-y-6 max-lg:h-full max-lg:overflow-y-auto">
        <header class="text-center">
            <h1 class="entree titre-page !text-[clamp(2.4rem,6vw,4.5rem)]">Partie abandonnée</h1>
            @include('jeu.partials.adversaires')
            <p class="mt-4 text-encre/80">
                Plus aucun joueur n'avait donné signe de vie depuis {{ intdiv(config('jeu.deconnexion.delai_abandon'), 60) }} minutes :
                la partie a été close automatiquement, <strong>sans vainqueur</strong>.
                Les caisses ramassées restent acquises, mais il n'y a pas de récompense de fin de partie.
            </p>
        </header>

        <section class="panneau p-6">
            <h2 class="titre-section mb-4">Ta partie</h2>
            <div class="grid grid-cols-3 gap-3">
                @include('jeu.partials.stat', ['valeur' => $moi->nb_tirs, 'label' => 'tirs'])
                @include('jeu.partials.stat', ['valeur' => $moi->nb_touches, 'label' => 'touches', 'couleur' => 'text-encre'])
                @include('jeu.partials.stat', ['valeur' => $caisses->count(), 'label' => 'caisses ramassées', 'couleur' => 'text-encre'])
            </div>
        </section>

        @include('jeu.partials.boutons-fin')
    </div>
</x-app-layout>
