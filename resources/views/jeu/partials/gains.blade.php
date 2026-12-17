{{-- Gains d'XP / monnaie et caisses : commun aux écrans de victoire et de défaite --}}
@php($niveauDepart = $moi->effet('niveau_depart', $joueur->niveau))
<section class="panneau p-6 space-y-5">
    <h2 class="titre-section">Butin</h2>

    <div class="grid grid-cols-2 gap-4">
        <div class="rounded-lg border border-acier p-4">
            <div class="text-xs uppercase tracking-widest text-slate-400">Expérience</div>
            <div class="font-titre text-3xl text-radar">+{{ $moi->xp_gagne }} XP</div>
        </div>
        <div class="rounded-lg border border-acier p-4">
            <div class="text-xs uppercase tracking-widest text-slate-400">Monnaie</div>
            <div class="font-titre text-3xl text-or flex items-center gap-2"><x-icone-piece class="w-7 h-7" /> +{{ $moi->monnaie_gagnee }}</div>
        </div>
    </div>

    {{-- Progression vers le niveau suivant --}}
    <div>
        <div class="flex justify-between text-sm mb-1">
            <span>
                Niveau <span class="font-titre text-radar">{{ $joueur->niveau }}</span>
                @if ($joueur->niveau > $niveauDepart)
                    <span class="ms-2 px-2 py-0.5 rounded bg-radar/20 text-radar text-xs font-titre uppercase">Niveau supérieur !</span>
                @endif
            </span>
            <span class="text-slate-400">{{ $joueur->xp }} / {{ $joueur->xpPourNiveauSuivant() }} XP</span>
        </div>
        <div class="h-3 rounded-full bg-abysse border border-acier overflow-hidden">
            <div class="h-full bg-gradient-to-r from-radar/60 to-radar" style="width: {{ $joueur->pourcentageXp() }}%"></div>
        </div>
    </div>

    {{-- Récapitulatif des caisses --}}
    <div>
        <h3 class="text-sm text-slate-300 mb-2">Caisses récupérées : {{ $caisses->count() }}</h3>
        @forelse ($caisses as $caisse)
            <div class="flex justify-between text-sm py-1 border-b border-acier/50 last:border-0">
                <span>Caisse en {{ \App\Jeu\Placement::nomCase($caisse->x, $caisse->y) }}</span>
                <span><span class="text-or">+{{ $caisse->gain_monnaie }}</span> · <span class="text-radar">+{{ $caisse->gain_xp }} XP</span></span>
            </div>
        @empty
            <p class="text-sm text-slate-500">Aucune caisse ramassée cette fois.</p>
        @endforelse
    </div>
</section>
