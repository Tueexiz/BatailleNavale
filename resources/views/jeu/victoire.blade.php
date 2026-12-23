{{-- Maquette 09 : Fin de partie, victoire --}}
<x-app-layout>
    <x-slot name="titre">Victoire</x-slot>

    @php($raison = match (true) {
        (bool) $abandon => \App\Jeu\MoteurDeJeu::nomDe($abandon).' a abandonné',
        (bool) $forfait => 'Victoire par forfait : '.($partie->mode === 'equipe' ? "l'équipe adverse s'est déconnectée" : \App\Jeu\MoteurDeJeu::nomDe($forfait)." s'est déconnecté"),
        default => "Toute la flotte ennemie est par le fond.",
    })

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 pb-10 space-y-5">
        @include('jeu.partials.entete-fin', ['titre' => 'Victoire', 'coulee' => false])

        <div class="grid md:grid-cols-2 gap-5">
            {{-- Bilan statistique de la bataille --}}
            <section class="entree panneau p-6 space-y-5" style="--i: 4">
                <h2 class="titre-section">Bilan de la bataille</h2>
                <div class="grid grid-cols-3 gap-3">
                    @include('jeu.partials.stat', ['valeur' => $moi->nb_tirs, 'label' => 'tirs'])
                    @include('jeu.partials.stat', ['valeur' => $moi->nb_touches, 'label' => 'touches'])
                    @include('jeu.partials.stat', ['valeur' => ($moi->nb_tirs ? round($moi->nb_touches / $moi->nb_tirs * 100) : 0).'%', 'label' => 'précision'])
                    @include('jeu.partials.stat', ['valeur' => $moi->meilleure_serie, 'label' => 'meilleure série', 'couleur' => 'text-encre'])
                    @include('jeu.partials.stat', ['valeur' => $partie->numero_tour, 'label' => 'tours'])
                    @include('jeu.partials.stat', ['valeur' => $partie->debut_at?->diff($partie->fin_at)->format('%i:%S'), 'label' => 'durée'])
                </div>
                <div>
                    <h3 class="text-sm text-encre/80 mb-2">Navires ennemis coulés</h3>
                    <div class="flex flex-wrap items-end gap-x-5 gap-y-3">
                        @foreach ($naviresCoules as $navire)
                            <span class="text-center text-sm text-encre/80">
                                <x-icone-navire :nom="$navire->bateau?->nom ?? $navire->typeBateau->nom" class="w-20 mx-auto " />
                                {{ $navire->typeBateau->nom }}
                            </span>
                        @endforeach
                    </div>
                </div>
                <p class="text-sm text-encre/80">Ta flotte a encaissé {{ $touchesRecues }} touche(s) et perdu {{ $naviresPerdus->count() }} navire(s).</p>
            </section>

            @include('jeu.partials.gains')
        </div>

        @include('jeu.partials.boutons-fin')
    </div>
</x-app-layout>
