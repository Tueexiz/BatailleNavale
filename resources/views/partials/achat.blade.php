{{-- Prix et bouton d'achat d'un article (arme ou bateau). $action se termine par #chapitre : on y revient après l'achat --}}
<div class="flex flex-wrap items-center gap-x-6 gap-y-3">
    <span class="font-titre text-3xl">{{ number_format($article->prix, 0, ',', ' ') }} pièces</span>
    @if ($joueur->niveau < $article->niveau_requis)
        <span>Niveau {{ $article->niveau_requis }} requis, tu es niveau {{ $joueur->niveau }}</span>
    @elseif ($joueur->monnaie < $article->prix)
        <span>Il te manque {{ number_format($article->prix - $joueur->monnaie, 0, ',', ' ') }} pièces</span>
    @else
        {{-- Achat = POST : il modifie la base --}}
        <form method="POST" action="{{ $action }}">
            @csrf
            <x-primary-button>Acheter</x-primary-button>
        </form>
    @endif
</div>
