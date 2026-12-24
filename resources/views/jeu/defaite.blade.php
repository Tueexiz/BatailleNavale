{{-- Maquette 10 : Fin de partie, défaite --}}
<x-app-layout>
    <x-slot name="titre">Défaite</x-slot>

    @php($raison = match (true) {
        (bool) $abandon => $abandon->id === $moi->id ? 'Tu as abandonné' : \App\Jeu\MoteurDeJeu::nomDe($abandon).' a abandonné',
        (bool) $forfait => 'Défaite par forfait : '.($partie->mode === 'equipe' ? 'ton équipe était déconnectée' : 'tu étais déconnecté'),
        default => $partie->mode === 'equipe' ? 'La flotte de ton équipe a sombré' : 'Ta flotte a sombré',
    })

    <div class="coque max-w-5xl mx-auto px-3 sm:px-6 lg:px-8 lg:pb-10 space-y-5" x-data="{ volet: 'butin' }">
        @include('jeu.partials.entete-fin', ['titre' => 'Défaite', 'coulee' => true])

        <div class="volets" role="group" aria-label="Résultats">
            @foreach (['butin' => 'Butin', 'bilan' => 'Bataille'] as $cle => $nom)
                <button type="button" class="onglet" @click="volet = '{{ $cle }}'" :class="volet === '{{ $cle }}' && 'onglet-actif'" :aria-pressed="volet === '{{ $cle }}'">{{ $nom }}</button>
            @endforeach
        </div>

        <div class="coque-defile grid lg:grid-cols-2 content-start gap-5">
            {{-- Bilan des dégâts subis --}}
            <section class="entree panneau p-4 lg:p-6 space-y-3 lg:space-y-5 max-lg:hidden" :class="volet === 'bilan' && 'max-lg:!block'" style="--i: 4">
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
