{{-- Écrans de fin : le résultat en lettres géantes dans la mer, la raison dessous. Variables : titre, raison, coulee --}}
<x-fond-mer :coulee="$coulee" :mot="[mb_strtoupper($titre)]" vue="fin">
    <div class="voile-bas"></div>
</x-fond-mer>

<header class="h-[calc(44dvh-3.5rem)] couche:h-auto lg:h-auto lg:min-h-[calc(82dvh-3.5rem)] flex flex-col justify-end text-blanc">
    <h1 class="sr-only">{{ $titre }}</h1>
    <p class="entree font-titre text-2xl sm:text-5xl text-balance" style="--i: 2">{{ $raison }}</p>
    <div class="entree text-base lg:text-lg [&>p]:max-lg:mt-0.5" style="--i: 3">@include('jeu.partials.adversaires')</div>
</header>
