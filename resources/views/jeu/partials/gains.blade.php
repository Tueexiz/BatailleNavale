{{-- Gains d'XP / monnaie et caisses : commun aux écrans de victoire et de défaite --}}
@php($niveauDepart = $moi->effet('niveau_depart', $joueur->niveau))
<section class="entree panneau p-4 lg:p-6 space-y-3 lg:space-y-5" :class="volet !== 'butin' && 'max-lg:hidden'" style="--i: 5">
    <h2 class="titre-section">Butin</h2>

    <div class="flex flex-wrap gap-x-10 gap-y-3">
        <div class="font-titre text-3xl lg:text-4xl text-encre tabular-nums" data-compteur>+{{ $moi->xp_gagne }} XP</div>
        <div class="font-titre text-3xl lg:text-4xl text-encre flex items-center gap-2 tabular-nums"><x-icone-piece class="w-8 h-8" /> <span data-compteur>+{{ $moi->monnaie_gagnee }}</span></div>
    </div>

    {{-- Progression vers le niveau suivant --}}
    <div>
        <div class="flex justify-between text-sm mb-1">
            <span>
                Niveau <span class="font-titre text-encre">{{ $joueur->niveau }}</span>
                @if ($joueur->niveau > $niveauDepart)
                    <span class="ms-2 px-2 py-0.5 rounded bg-bleu text-encre text-sm font-titre">Niveau supérieur !</span>
                @endif
            </span>
            <span class="text-encre/80">{{ $joueur->xp }} / {{ $joueur->xpPourNiveauSuivant() }} XP</span>
        </div>
        <div class="jauge !h-3">
            <div data-jauge style="width: {{ $joueur->pourcentageXp() }}%"></div>
        </div>
    </div>

    @if ($prime = $moi->effet('prime_niveaux'))
        <p class="text-sm">Dont <span class="font-titre">+{{ $prime }} pièces</span> offertes pour ton passage de niveau.</p>
    @endif

    {{-- Récapitulatif des caisses --}}
    <div>
        <h3 class="text-sm text-encre/80 mb-2">Caisses récupérées : {{ $caisses->count() }}</h3>
        @forelse ($caisses as $caisse)
            <div class="flex justify-between text-sm py-1 border-b border-encre/20 last:border-0">
                <span>Caisse en {{ \App\Jeu\Placement::nomCase($caisse->x, $caisse->y) }}</span>
                <span><span class="text-encre">+{{ $caisse->gain_monnaie }}</span> · <span class="text-encre">+{{ $caisse->gain_xp }} XP</span></span>
            </div>
        @empty
            <p class="text-sm text-encre/80">Aucune caisse ramassée cette fois.</p>
        @endforelse
    </div>
</section>
