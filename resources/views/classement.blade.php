{{-- Classement : les duels (points et grades), les niveaux (toutes les parties), et l'échelle des grades --}}
<x-app-layout>
    <x-slot name="titre">Classement</x-slot>

    <x-fond-mer :mot="['CLASSEMENT']" vue="page" />

    @php($grade = $moi->grade())
    <div class="max-w-6xl mx-auto coque px-3 sm:px-6 lg:px-8 lg:pb-10 sous-titre-en-mer lg:grid lg:grid-cols-[360px_1fr] lg:items-start lg:gap-6" x-data="{ onglet: 'duels' }">
        <h1 class="sr-only">Classement</h1>

        <div class="max-lg:contents lg:space-y-4">
        <section class="panneau shrink-0 p-4 lg:p-6 flex items-center gap-4 lg:gap-5">
            <img src="{{ $grade['image'] }}" alt="" class="h-14 lg:h-20 shrink-0">
            <div class="flex-1 min-w-0">
                <div class="flex items-baseline justify-between gap-3">
                    <span class="font-titre text-xl lg:text-2xl">{{ $grade['nom'] }}</span>
                    <span class="whitespace-nowrap"><span class="font-titre text-xl lg:text-2xl" data-compteur>{{ $moi->points }}</span> points</span>
                </div>
                <div class="jauge mt-2"><div data-jauge style="width: {{ $grade['pourcentage'] }}%"></div></div>
                <p class="mt-2 text-sm">
                    @if ($grade['suivant'])
                        Encore {{ $grade['suivant']['manque'] }} points pour devenir {{ $grade['suivant']['nom'] }}
                    @else
                        Tu as atteint le plus haut grade
                    @endif
                </p>
            </div>
        </section>

        <div class="flex items-center gap-2 shrink-0 lg:flex-col lg:items-stretch lg:gap-4">
            <div class="panneau p-1.5 flex gap-1 max-lg:flex-1">
                @foreach (['duels' => 'Duels', 'niveaux' => 'Niveaux', 'grades' => 'Grades'] as $cle => $nom)
                    <button type="button" class="onglet lg:!text-base flex-1 !px-2" @click="onglet = '{{ $cle }}'"
                            :class="onglet === '{{ $cle }}' && 'onglet-actif'" :aria-pressed="onglet === '{{ $cle }}'">{{ $nom }}</button>
                @endforeach
            </div>
            <a href="{{ route('recherche') }}" class="bouton-vif whitespace-nowrap text-center max-lg:!px-4 max-lg:h-[52px] max-lg:grid max-lg:place-items-center">Duel en ligne</a>
        </div>
        </div>

        <div class="coque-defile">
            <section class="panneau p-2 lg:p-4" x-show="onglet === 'duels'">
                @forelse ($duels as $joueur)
                    <x-rang :place="$loop->iteration" :joueur="$joueur" :moi="$joueur->is($moi)" :valeur="$joueur->points" unite="points"
                            :detail="$joueur->victoires.' '.($joueur->victoires > 1 ? 'victoires' : 'victoire').', '.$joueur->defaites.' '.($joueur->defaites > 1 ? 'défaites' : 'défaite')" />
                @empty
                    <p class="p-4 text-center">Aucun duel joué pour l'instant. La première place est libre.</p>
                @endforelse
                @if ($maPlace > $duels->count())
                    <div class="border-t border-encre/20 mt-1 pt-1">
                        <x-rang :place="$maPlace" :joueur="$moi" :moi="true" :valeur="$moi->points" unite="points" />
                    </div>
                @endif
            </section>

            <section class="panneau p-2 lg:p-4" x-show="onglet === 'niveaux'" x-cloak>
                @forelse ($niveaux as $joueur)
                    <x-rang :place="$loop->iteration" :joueur="$joueur" :moi="$joueur->is($moi)" :valeur="$joueur->niveau" unite="niveau" :detail="$joueur->xp.' / '.$joueur->xpPourNiveauSuivant().' XP'" />
                @empty
                    <p class="p-4 text-center">Personne n'a encore terminé de partie.</p>
                @endforelse
            </section>

            <section class="panneau p-2 lg:p-4" x-show="onglet === 'grades'" x-cloak>
                <ol>
                    @foreach (array_reverse(\App\Jeu\Classement::GRADES, true) as $seuil => $nom)
                        @php($g = \App\Jeu\Classement::grade($seuil))
                        <li class="rang {{ $g['rang'] === $grade['rang'] ? 'rang-moi' : '' }}">
                            <img src="{{ $g['image'] }}" alt="" class="h-9 lg:h-11 {{ $g['rang'] > $grade['rang'] ? 'opacity-40' : '' }}">
                            <span class="flex-1 font-titre lg:text-lg">{{ $nom }}</span>
                            <span>{{ $seuil }} points</span>
                        </li>
                    @endforeach
                </ol>
                <p class="px-3 pt-3 pb-2 text-sm">Gagne un duel pour monter, surtout contre mieux classé que toi. Une défaite coûte deux fois moins qu'une victoire ne rapporte. Les salons privés ne comptent pas.</p>
            </section>
        </div>
    </div>
</x-app-layout>
