{{-- Fin de partie SANS VAINQUEUR : tous les joueurs étaient partis depuis plus de 5 minutes --}}
<x-app-layout>
    <x-slot name="titre">Partie abandonnée</x-slot>

    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-6">
        <div class="text-center">
            <p class="titre-section">Tous les joueurs ont quitté la partie</p>
            <h1 class="font-titre text-5xl sm:text-6xl uppercase tracking-widest text-slate-300">Partie abandonnée</h1>
            @include('jeu.partials.adversaires')
            <p class="mt-4 text-slate-400">
                Plus aucun joueur n'avait donné signe de vie depuis {{ intdiv(config('jeu.deconnexion.delai_abandon'), 60) }} minutes :
                la partie a été close automatiquement, <strong>sans vainqueur</strong>.
                Les caisses ramassées restent acquises, mais il n'y a pas de récompense de fin de partie.
            </p>
        </div>

        <section class="panneau p-6">
            <h2 class="titre-section mb-4">Ta partie</h2>
            <div class="grid grid-cols-3 gap-3">
                @include('jeu.partials.stat', ['valeur' => $moi->nb_tirs, 'label' => 'tirs'])
                @include('jeu.partials.stat', ['valeur' => $moi->nb_touches, 'label' => 'touches', 'couleur' => 'text-radar'])
                @include('jeu.partials.stat', ['valeur' => $caisses->count(), 'label' => 'caisses ramassées', 'couleur' => 'text-or'])
            </div>
        </section>

        @include('jeu.partials.boutons-fin')
    </div>
</x-app-layout>
