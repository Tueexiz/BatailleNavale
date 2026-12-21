{{-- Écrans de fin : le résultat en lettres géantes dans la mer, la raison dessous. Variables : titre, raison, coulee --}}
<x-fond-mer :coulee="$coulee" :mot="[mb_strtoupper($titre)]" vue="fin">
    <div class="voile-bas"></div>
</x-fond-mer>

<header class="min-h-[calc(82dvh-3.5rem)] flex flex-col justify-end text-blanc">
    <h1 class="sr-only">{{ $titre }}</h1>
    <p class="entree font-titre text-3xl sm:text-5xl text-balance" style="--i: 2">{{ $raison }}</p>
    <div class="entree text-lg" style="--i: 3">@include('jeu.partials.adversaires')</div>
</header>
