{{-- Maquette 07 : In-Game, placement des bateaux & caisses --}}
<x-app-layout>
    <x-slot name="titre">Placement</x-slot>
    <x-slot name="surMer">1</x-slot>

    @php($enLigne = $partie->mode !== 'ia')

    <div x-data="placement(@js([
        'taille' => $partie->taille_grille,
        'numero' => $partie->id, // le temps qu'il fait en dépend
        'flotte' => $flotte,
        'url' => route('parties.placement.valider', $partie),
        'allies' => $allies,
        // Partie en ligne : de quoi écouter Reverb et recharger les navires des coéquipiers
        'partieId' => $partie->mode === 'ia' ? null : $partie->id,
        'urlAllies' => $partie->mode === 'ia' ? null : route('parties.allies', $partie),
        'urlPartie' => route('parties.show', $partie),
        // Chrono de placement (null contre l'IA)
        'chrono' => $chrono,
    ]))" class="xl:relative xl:h-dvh xl:min-h-[640px] xl:overflow-hidden">

        {{-- Scène 3D : toute la page sur grand écran, les panneaux flottent par-dessus --}}
        <div class="scene-mer relative h-[68dvh] min-h-[460px] xl:absolute xl:inset-0 xl:h-auto overflow-hidden">
            <div x-ref="scene" class="absolute inset-0"
                 :class="glisse?.bouge ? 'cursor-grabbing' : (survole ? 'cursor-grab' : 'cursor-pointer')"></div>

            {{-- Que faire maintenant ? --}}
            <div class="interface absolute top-3 inset-x-3 xl:left-[300px] {{ $enLigne ? 'xl:right-[300px]' : '' }} flex justify-center pointer-events-none text-center">
                <div class="hud !px-7 min-w-[19rem] max-w-xl" role="status">
                    <p class="font-titre text-2xl sm:text-3xl leading-tight text-encre" x-text="titre"></p>
                    <p class="text-sm mt-0.5" :class="erreur || (glisse?.bouge && !placeOk) ? 'text-braise' : 'text-encre/80'" x-text="erreur ?? consigne"></p>
                </div>
            </div>

            <p x-show="!pret && voile === 'absent'" x-cloak class="absolute inset-0 grid place-items-center">Mise à l'eau…</p>

            {{-- Les deux étapes, les outils, et le bouton qui annonce la suite --}}
            <div class="interface absolute bottom-3 inset-x-3 xl:left-[300px] {{ $enLigne ? 'xl:right-[300px]' : '' }} flex flex-wrap items-center justify-center gap-2">
                <div class="hud !p-1 flex" role="group" aria-label="Étapes du placement">
                    <button type="button" class="onglet" :class="etape === 'navires' && 'onglet-actif'" :aria-pressed="etape === 'navires'" @click="allerA('navires')"
                            x-text="`1. Flotte ${poses.length}/${navires.length}`"></button>
                    <button type="button" class="onglet" :class="etape === 'caisses' && 'onglet-actif'" :aria-pressed="etape === 'caisses'" @click="allerA('caisses')"
                            x-text="`2. Caisses ${caisses.length}/3`"></button>
                </div>
                <div class="hud !p-1 flex">
                    <button type="button" class="onglet" x-show="etape === 'navires'" @click="tourner()" title="Touche R ou clic droit">Tourner (R)</button>
                    <button type="button" class="onglet" @click="aleatoire()">Au hasard</button>
                    <button type="button" class="onglet disabled:opacity-40" @click="toutRetirer()" :disabled="!poses.length && !caisses.length">Tout retirer</button>
                </div>
                <button type="button" class="bouton-vif min-w-[11rem] disabled:bg-encre/20 disabled:text-encre disabled:cursor-not-allowed"
                        :disabled="!boutonActif" @click="suivant()" x-text="texteBouton"></button>
            </div>
        </div>

        {{-- À gauche : les navires à glisser sur la grille --}}
        <aside class="interface colonne xl:left-3">
            <section class="hud">
                <h2 class="hud-titre">Ta flotte</h2>
                <ul class="mt-2 space-y-1.5">
                    <template x-for="navire in navires" :key="navire.id">
                        <li>
                            <button type="button" class="w-full rounded-md border px-2.5 py-2 text-left select-none touch-pan-y xl:touch-none cursor-grab active:cursor-grabbing transition-colors"
                                    :class="enMain()?.id === navire.id ? 'border-encre bg-bleu' : (navire.pose ? 'border-transparent' : 'border-encre/20 hover:border-encre/60')"
                                    :aria-label="navire.nom + ', ' + navire.taille + ' cases' + (navire.pose ? ', posé' : '')"
                                    @pointerdown="attraperDansLaListe(navire, $event)"
                                    @keydown.enter.prevent="navire.pose || (choisi = navire.id)">
                                <span class="flex items-center justify-between gap-2">
                                    <span class="text-sm whitespace-nowrap" x-text="navire.nom"></span>
                                    <span class="text-sm" :class="navire.pose ? 'text-encre' : 'text-encre/80'"
                                          x-text="navire.pose ? 'Posé' : navire.taille + ' cases'"></span>
                                </span>
                                <img :src="iconeNavire(navire)" :style="`width: ${navire.taille * 36}px`" alt="" draggable="false"
                                     class="mt-1 pointer-events-none" :class="navire.pose && 'opacity-40'">
                            </button>
                        </li>
                    </template>
                </ul>
            </section>

            <section class="hud">
                <h2 class="hud-titre !text-encre">Tes caisses</h2>
                <p class="mt-1 text-sm text-encre/80">Tu les caches sur la grille ennemie. Pendant la bataille, tire dessus pour gagner des pièces et de l'expérience.</p>
            </section>
        </aside>

        {{-- À droite, en ligne seulement : chrono et coéquipiers --}}
        @if ($enLigne)
            <aside class="interface colonne xl:right-3">
                <section class="hud" x-show="chrono">@include('jeu.partials.chrono-placement')</section>
                @if ($partie->mode === 'equipe')
                    {{-- Mode équipe : grille commune, on ne pose pas sur les navires des coéquipiers --}}
                    <section class="hud text-sm">
                        <h2 class="hud-titre">Équipe {{ $moi->equipe }} · grille {{ $partie->taille_grille }}×{{ $partie->taille_grille }}</h2>
                        <p class="mt-1 text-encre/80">Vous placez tous sur la même grille. Les navires validés de tes coéquipiers sont en bleu.</p>
                        <ul class="mt-2 space-y-1 max-h-64 overflow-y-auto pe-1">
                            <template x-for="j in allies.joueurs" :key="j.nom">
                                <li class="flex justify-between"><span x-text="j.nom"></span>
                                    <span :class="j.valide ? 'text-encre' : 'text-encre/80'" x-text="j.valide ? 'Placé' : 'En cours…'"></span></li>
                            </template>
                        </ul>
                    </section>
                @endif
            </aside>
        @endif

        <x-mise-a-leau />
    </div>
</x-app-layout>
