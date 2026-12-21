{{-- Écrans de fin : contre qui on a joué (IA, un joueur, ou des équipes) --}}
@php($nom = fn ($p) => \App\Jeu\MoteurDeJeu::nomDe($p))
<p class="mt-2">
    @if ($partie->mode === 'ia')
        Contre l'IA
    @else
        Contre <span class="font-semibold">{{ $adversaires->map($nom)->join(', ') }}</span>
        @if ($allies->isNotEmpty())
            · avec <span class="font-semibold">{{ $allies->map($nom)->join(', ') }}</span>
        @endif
    @endif
</p>
