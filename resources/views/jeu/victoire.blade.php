{{-- Maquette 09 : Fin de partie, victoire --}}
<x-app-layout>
    <x-slot name="titre">Victoire</x-slot>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-6">
        <div class="text-center">
            <p class="titre-section">
                @if ($abandon)
                    {{ \App\Jeu\MoteurDeJeu::nomDe($abandon) }} a abandonné
                @elseif ($forfait)
                    Victoire par forfait : {{ $partie->mode === 'equipe' ? "l'équipe adverse s'est déconnectée" : \App\Jeu\MoteurDeJeu::nomDe($forfait).' s\'est déconnecté' }}
                @else
                    Flotte ennemie anéantie
                @endif
            </p>
            <h1 class="font-titre text-6xl sm:text-7xl uppercase tracking-widest text-radar drop-shadow-[0_0_25px_rgba(62,224,197,0.45)]">Victoire</h1>
            @include('jeu.partials.adversaires')
        </div>

        <div class="grid md:grid-cols-2 gap-6">
            {{-- Bilan statistique de la bataille --}}
            <section class="panneau p-6 space-y-4">
                <h2 class="titre-section">Bilan de la bataille</h2>
                <div class="grid grid-cols-3 gap-3">
                    @include('jeu.partials.stat', ['valeur' => $moi->nb_tirs, 'label' => 'tirs'])
                    @include('jeu.partials.stat', ['valeur' => $moi->nb_touches, 'label' => 'touches'])
                    @include('jeu.partials.stat', ['valeur' => ($moi->nb_tirs ? round($moi->nb_touches / $moi->nb_tirs * 100) : 0).'%', 'label' => 'précision'])
                    @include('jeu.partials.stat', ['valeur' => $moi->meilleure_serie, 'label' => 'meilleure série', 'couleur' => 'text-or'])
                    @include('jeu.partials.stat', ['valeur' => $partie->numero_tour, 'label' => 'tours'])
                    @include('jeu.partials.stat', ['valeur' => $partie->debut_at?->diff($partie->fin_at)->format('%i:%S'), 'label' => 'durée'])
                </div>
                <div>
                    <h3 class="text-sm text-slate-300 mb-2">Navires ennemis coulés</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($naviresCoules as $navire)
                            <span class="px-2 py-1 rounded border border-alerte/50 text-alerte text-sm">{{ $navire->typeBateau->nom }}</span>
                        @endforeach
                    </div>
                </div>
                <p class="text-sm text-slate-400">Ta flotte a encaissé {{ $touchesRecues }} touche(s) et perdu {{ $naviresPerdus->count() }} navire(s).</p>
            </section>

            @include('jeu.partials.gains')
        </div>

        @include('jeu.partials.boutons-fin')
    </div>
</x-app-layout>
