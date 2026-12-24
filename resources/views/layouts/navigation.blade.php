{{-- Haut de page : pas de barre, juste le retour à l'accueil et le joueur. $surMer : posé sur la mer (placement, bataille) ; $surScene : posé sur le ciel (boutique, règles) --}}
@php
    $joueur = Auth::user();
    // Brouillage radar (page de bataille) : le trésor et le niveau trahiraient une caisse ramassée
    $tresorMasque = $tresorMasque ?? false;
@endphp
<nav aria-label="Navigation" class="flex items-center justify-between gap-4 px-4 sm:px-8 h-14 shrink-0
    {{ $surScene ? 'absolute inset-x-0 top-0 z-10' : '' }}
    {{ $surMer ? 'absolute inset-x-0 top-0 z-10 max-xl:h-12 xl:px-5 text-blanc [text-shadow:0_1px_3px_rgb(4_40_54/0.85),0_0_14px_rgb(4_40_54/0.7)]' : '' }}">
    <a href="{{ route(Auth::check() ? 'accueil' : 'presentation') }}" class="lien">Accueil</a>
    @auth
    <a href="{{ route('profil') }}" class="lien text-right">{{ $joueur->pseudo }}, niveau {{ $tresorMasque ? '?' : $joueur->niveau }}<span class="ms-4 sm:ms-7">{{ $tresorMasque ? '?' : number_format($joueur->monnaie, 0, ',', ' ') }} pièces</span></a>
    @else
    {{-- Visiteur sans compte (règles) --}}
    <a href="{{ route('login') }}" class="lien">Se connecter</a>
    @endauth
</nav>
