{{-- Écrans de fin : contre qui on a joué (IA, un joueur, ou des équipes) --}}
@php($nom = fn ($p) => \App\Jeu\MoteurDeJeu::nomDe($p))
<p class="mt-2 text-sm text-slate-400">
    @if ($partie->mode === 'ia')
        Contre l'IA
    @else
        Contre <span class="text-alerte">{{ $adversaires->map($nom)->join(', ') }}</span>
        @if ($allies->isNotEmpty())
            · avec <span class="text-radar">{{ $allies->map($nom)->join(', ') }}</span>
        @endif
    @endif
</p>
