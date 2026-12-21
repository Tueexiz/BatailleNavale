{{-- Maquette 10 : Fin de partie, défaite --}}
<x-app-layout>
    <x-slot name="titre">Défaite</x-slot>

    @php($raison = match (true) {
        (bool) $abandon => $abandon->id === $moi->id ? 'Tu as abandonné' : \App\Jeu\MoteurDeJeu::nomDe($abandon).' a abandonné',
        (bool) $forfait => 'Défaite par forfait : '.($partie->mode === 'equipe' ? 'ton équipe était déconnectée' : 'tu étais déconnecté'),
        default => $partie->mode === 'equipe' ? 'La flotte de ton équipe a sombré' : 'Ta flotte a sombré',
    })

    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 pb-10 space-y-5">
        @include('jeu.partials.entete-fin', ['titre' => 'Défaite', 'coulee' => true])

        <div class="grid md:grid-cols-2 gap-5">
            {{-- Bilan des dégâts subis --}}
            <section class="entree panneau p-6 space-y-5" style="--i: 4">
                <h2 class="titre-section !text-braise">Dégâts subis</h2>
                <div class="grid grid-cols-3 gap-3">
                    @include('jeu.partials.stat', ['valeur' => $tirsRecus, 'label' => 'tirs encaissés'])
                    @include('jeu.partials.stat', ['valeur' => $touchesRecues, 'label' => 'touches reçues', 'couleur' => 'text-braise'])
                    @include('jeu.partials.stat', ['valeur' => $naviresPerdus->count().'/5', 'label' => 'navires perdus', 'couleur' => 'text-braise'])
                </div>
                <div>
                    <h3 class="text-sm text-encre/80 mb-2">Navires perdus</h3>
                    <div class="flex flex-wrap items-end gap-x-5 gap-y-3">
                        @foreach ($naviresPerdus as $navire)
                            <span class="text-center text-sm text-encre/80">
                                <x-icone-navire :nom="$navire->typeBateau->nom" class="w-20 mx-auto opacity-50" />
                                {{ $navire->typeBateau->nom }}
                            </span>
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
