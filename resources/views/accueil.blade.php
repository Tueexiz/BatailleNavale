{{-- Maquette 03 : Accueil. Le titre est planté dans la mer, en 3D ; chaque mode de jeu fait surgir son mot --}}
<x-app-layout>
    <x-slot name="titre">Accueil</x-slot>
    <x-slot name="sansMenu">1</x-slot>

    @php
        $enLigne = $amis->where('presence', '!=', 'hors_ligne')->count();
        $parDefaut = $partieEnCours ? 'reprise' : 'ia'; // ce que lance « Jouer » si on n'a rien choisi
    @endphp

    <div x-data="accueil" class="accueil" :class="depart && 'accueil-part'">
        <div x-ref="scene" class="absolute inset-0" aria-hidden="true"></div>
        <div class="voile-bas"></div>
        <h1 class="sr-only">Bataille Navale</h1>

        <nav class="entree absolute top-5 left-5 lg:top-9 lg:left-11 flex gap-5 lg:gap-7" aria-label="Pages">
            @foreach (['Classement' => route('classement'), 'Boutique' => route('boutique'), 'Règles' => route('regles'), 'Profil' => route('profil')] as $nom => $url)
                <a href="{{ $url }}" class="lien" @mouseenter="montrerPage('{{ mb_strtoupper($nom) }}')" @mouseleave="montrerPage(null)">{{ $nom }}</a>
            @endforeach
        </nav>

        <div class="entree absolute top-14 inset-x-5 lg:top-9 lg:left-auto lg:right-11 flex flex-wrap gap-x-4 max-lg:text-[15px] lg:gap-x-7" style="--i: 1">
            <a href="{{ route('profil', ['onglet' => 'amis']) }}" class="lien">{{ $enLigne }} {{ $enLigne > 1 ? 'amis' : 'ami' }} en ligne</a>
            <a href="{{ route('classement') }}" class="lien inline-flex items-center gap-1.5"><x-grade :grade="$joueur->grade()" :nom="false" />{{ $joueur->pseudo }}, niveau {{ $joueur->niveau }}</a>
            <span>{{ number_format($joueur->monnaie, 0, ',', ' ') }} pièces</span>
        </div>

        {{-- x-bind="choix(...)" : survol, clavier et clic, voir resources/js/interface/fondMer.js --}}
        <div class="modes absolute left-5 bottom-8 lg:left-11 lg:bottom-9" :class="mode && 'modes-choisi'">
            @if ($partieEnCours)
                <a href="{{ route('parties.show', $partieEnCours) }}" class="entree" data-mode="reprise" x-bind="choix('reprise')">Reprendre ta partie</a>
            @endif
            {{-- Un formulaire POST, car cliquer CRÉE une partie en base --}}
            <form method="POST" action="{{ route('parties.ia') }}">
                @csrf
                <button class="entree" style="--i: 1" data-mode="ia" x-bind="choix('ia')">Contre l'IA</button>
            </form>
            <a href="{{ route('recherche') }}" class="entree" style="--i: 2" data-mode="duel" x-bind="choix('duel')">Duel en ligne</a>
            <a href="{{ route('salons.index', ['equipe' => 2]) }}" class="entree" style="--i: 3" data-mode="equipe" x-bind="choix('equipe')">En équipe</a>
        </div>

        <div class="absolute right-5 bottom-8 lg:right-11 lg:bottom-9 flex items-end gap-8">
            <p class="entree hidden lg:block max-w-[22ch] text-right text-lg text-balance" style="--i: 4" x-text="description">Choisis ta bataille</p>
            <button type="button" class="jouer entree" style="--i: 5" @click="lancer(mode ?? '{{ $parDefaut }}')">Jouer</button>
        </div>
    </div>
</x-app-layout>
