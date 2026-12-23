{{-- Page plein écran sur la mer (boutique, règles) : un menu de chapitres, et le texte du chapitre choisi.
     chapitres : [cle => ['nom' => 'Sonar', 'mot' => ['SONAR'], 'vue' => 'accueil', 'note' => 'niveau 3', 'groupe' => 'Armes']]
     Le slot contient un bloc <x-vitrine-texte cle="..."> par chapitre. Voir vitrine() dans fondMer.js --}}
@props(['titre', 'chapitres'])
<div x-data="vitrine(@js(['chapitres' => collect($chapitres)->map(fn ($c) => ['mot' => $c['mot'], 'vue' => $c['vue'] ?? 'accueil', 'bateau' => $c['bateau'] ?? null])]))" class="vitrine">
    <div x-ref="scene" class="absolute inset-0" aria-hidden="true"></div>
    <div class="voile-bas"></div>
    <h1 class="sr-only">{{ $titre }}</h1>

    <div class="vitrine-bas">
        <nav class="vitrine-menu" aria-label="{{ $titre }}">
            {{-- Une colonne par groupe (boutique : bateaux, armes) ; une seule colonne sans groupe --}}
            @foreach (collect($chapitres)->groupBy(fn ($c) => $c['groupe'] ?? '', preserveKeys: true) as $groupe => $liste)
                <div class="vitrine-colonne">
                    @if ($groupe)
                        <h2>{{ $groupe }}</h2>
                    @endif
                    @foreach ($liste as $cle => $chapitre)
                        <button type="button" class="entree" style="--i: {{ $loop->index }}" @click="choisir('{{ $cle }}')"
                                :class="chapitre === '{{ $cle }}' && 'actif'" :aria-current="chapitre === '{{ $cle }}'">
                            {{ $chapitre['nom'] }}@isset($chapitre['note'])<span class="note">{{ $chapitre['note'] }}</span>@endisset
                        </button>
                    @endforeach
                </div>
            @endforeach
        </nav>
        <div x-ref="textes" class="vitrine-textes" aria-live="polite">
            {{ $slot }}
        </div>
    </div>
</div>
