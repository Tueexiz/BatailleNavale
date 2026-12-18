{{-- Maquette 10 : Fin de partie, défaite --}}
<x-app-layout>
    <x-slot name="titre">Défaite</x-slot>

    <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8 py-10 space-y-6">
        <div class="text-center">
            <p class="titre-section !text-alerte">
                @if ($abandon)
                    {{ $abandon->id === $moi->id ? 'Tu as abandonné' : \App\Jeu\MoteurDeJeu::nomDe($abandon).' a abandonné' }}
                @elseif ($forfait)
                    Défaite par forfait : {{ $partie->mode === 'equipe' ? 'ton équipe était déconnectée' : 'tu étais déconnecté' }}
                @else
                    {{ $partie->mode === 'equipe' ? 'La flotte de ton équipe a sombré' : 'Ta flotte a sombré' }}
                @endif
            </p>
            <h1 class="font-titre text-6xl sm:text-7xl uppercase tracking-widest text-alerte drop-shadow-[0_0_25px_rgba(255,90,78,0.4)]">Défaite</h1>
            @include('jeu.partials.adversaires')
        </div>

        <div class="grid md:grid-cols-2 gap-6">
            {{-- Bilan des dégâts subis --}}
            <section class="panneau p-6 space-y-4">
                <h2 class="titre-section !text-alerte">Dégâts subis</h2>
                <div class="grid grid-cols-3 gap-3">
                    @include('jeu.partials.stat', ['valeur' => $tirsRecus, 'label' => 'tirs encaissés'])
                    @include('jeu.partials.stat', ['valeur' => $touchesRecues, 'label' => 'touches reçues', 'couleur' => 'text-alerte'])
                    @include('jeu.partials.stat', ['valeur' => $naviresPerdus->count().'/5', 'label' => 'navires perdus', 'couleur' => 'text-alerte'])
                </div>
                <div>
                    <h3 class="text-sm text-slate-300 mb-2">Navires perdus</h3>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($naviresPerdus as $navire)
                            <span class="px-2 py-1 rounded border border-alerte/50 text-alerte text-sm line-through">{{ $navire->typeBateau->nom }}</span>
                        @endforeach
                    </div>
                </div>

                <h2 class="titre-section pt-2">Ta performance</h2>
                <div class="grid grid-cols-3 gap-3">
                    @include('jeu.partials.stat', ['valeur' => $moi->nb_touches, 'label' => 'touches'])
                    @include('jeu.partials.stat', ['valeur' => ($moi->nb_tirs ? round($moi->nb_touches / $moi->nb_tirs * 100) : 0).'%', 'label' => 'précision'])
                    @include('jeu.partials.stat', ['valeur' => $naviresCoules->count().'/'.(5 * $adversaires->count()), 'label' => 'navires coulés'])
                </div>
            </section>

            {{-- Gains de consolation (caisses incluses) --}}
            @include('jeu.partials.gains')
        </div>

        @include('jeu.partials.boutons-fin')
    </div>
</x-app-layout>
