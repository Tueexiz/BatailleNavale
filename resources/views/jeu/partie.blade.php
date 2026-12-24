{{-- Maquette 08 : In-Game, en train de jouer --}}
<x-app-layout>
    <x-slot name="titre">Bataille</x-slot>
    <x-slot name="surMer">1</x-slot>

    <div x-data="partie(@js([
            'etat' => $etat,
            'urlTir' => route('parties.tirer', $partie),
            'urlEtat' => route('parties.etat', $partie),
            'urlTempsEcoule' => route('parties.temps-ecoule', $partie),
            'urlPresence' => route('parties.presence', $partie),
            'urlForfait' => route('parties.forfait', $partie),
         ]))"
         :class="film && 'en-film'" class="relative h-dvh xl:min-h-[640px] overflow-hidden">

        {{-- Scène 3D : toute la page, l'interface flotte par-dessus --}}
        <div class="scene-mer absolute inset-0 overflow-hidden">
            <div x-ref="scene" class="absolute inset-0" :class="monTour ? 'cursor-crosshair' : 'cursor-default'"></div>

            {{-- À qui le tour ? + chrono --}}
            <div class="interface absolute top-12 xl:top-3 inset-x-2 couche:right-auto couche:w-52 xl:inset-x-[300px] flex flex-col items-center gap-2 pointer-events-none text-center">
                <div class="hud max-xl:!px-4 max-xl:!py-2 !px-7 max-xl:w-full max-xl:max-w-md xl:min-w-[19rem] transition-colors duration-300" :class="monTour && '!bg-vif !text-white'" role="status" x-ref="haut">
                    <p class="font-titre text-xl xl:text-3xl leading-tight"
                       x-text="texteTour"></p>
                    <p class="text-sm mt-0.5"
                       x-text="feu ? 'Obus en vol' : !monTour ? 'Surveille ta flotte' : vue === 'alliee' ? 'Reviens à la grille ennemie pour tirer' : cible && !tactile ? 'Clique pour tirer en ' + cible : tactile ? 'Touche une case de la grille rose' : 'Choisis une case de la grille rose'"></p>

                    <template x-if="monTour && (etat.prochaineArme || etat.moi.tirsBonus > 0)">
                        <p class="text-sm mt-0.5">
                            <span x-show="etat.prochaineArme">Arme prête : <strong x-text="etat.prochaineArme"></strong>.</span>
                            <span x-show="etat.moi.tirsBonus > 0" x-text="`Tirs bonus : ${etat.moi.tirsBonus}.`"></span>
                        </p>
                    </template>

                    {{-- CHRONO du tour (en ligne) : calculé à partir de l'échéance envoyée par le serveur --}}
                    <template x-if="avecChrono">
                        <div class="mt-2 flex items-center gap-3" id="chrono">
                            <div class="flex-1 h-2 rounded-full overflow-hidden" :class="monTour ? 'bg-white/30' : 'bg-encre/10'">
                                <div class="h-full rounded-full transition-[width] duration-200 ease-linear"
                                     :class="monTour ? 'bg-white' : 'bg-encre/40'"
                                     :style="`width: ${pourcentageChrono}%`"></div>
                            </div>
                            <span class="font-titre" :class="monTour && secondesRestantes <= 5 && 'text-2xl'"
                                  x-text="Math.ceil(secondesRestantes) + ' s'" data-chrono></span>
                            <span x-show="chronoReduit" class="font-semibold text-sm">Pression !</span>
                        </div>
                    </template>
                </div>

            {{-- Adversaire déconnecté : compte à rebours, puis victoire par forfait (vérifiée par le serveur) --}}
            <template x-if="adversaireDeconnecte">
                <div class="hud pointer-events-auto text-left border-braise flex flex-wrap items-center justify-between gap-3" id="deconnexion">
                    <div>
                        <p class="font-titre text-braise" x-text="texteDeconnexion"></p>
                        <p class="text-sm text-encre/80" x-show="!forfaitPret">
                            Victoire par forfait possible dans <span class="text-encre font-titre" x-text="secondesAvantForfait + ' s'"></span>
                            s'il ne revient pas. Ses tours passent au chrono.
                        </p>
                        <p class="text-sm text-encre/80" x-show="forfaitPret">Il n'est pas revenu à temps.</p>
                    </div>
                    <button type="button" class="bouton-vif disabled:opacity-50" x-show="forfaitPret" :disabled="forfaitEnCours"
                            @click="reclamerForfait()">Réclamer la victoire</button>
                </div>
            </template>

            {{-- Brouillage radar subi : mes résultats sont masqués par le serveur --}}
            <template x-if="etat.moi.brouillage > 0 || etat.moi.brouille">
                <div class="hud border-encre text-sm text-encre">
                    <span class="font-titre">Radar brouillé</span> :
                    <span x-text="etat.moi.brouillage > 0
                        ? `le résultat de tes ${etat.moi.brouillage} prochain(s) tir(s) restera caché (?).`
                        : 'résultats cachés jusqu\'à ton prochain tour.'"></span>
                </div>
            </template>

                <p x-show="erreur" x-cloak x-text="erreur" class="hud !py-1.5 text-braise"></p>
            </div>

            <div class="bandes" aria-hidden="true"></div>

            {{-- Résultat du tir, en grand --}}
            <div class="absolute z-20 inset-x-0 top-[30%] text-center pointer-events-none" aria-live="polite">
                <p x-show="annonce && !fin" x-cloak x-text="annonce?.texte"
                   x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 scale-75"
                   x-transition:leave="transition duration-300" x-transition:leave-end="opacity-0"
                   class="annonce" :class="{ 'annonce-forte': ['succes', 'danger'].includes(annonce?.genre), 'text-bleu': annonce?.genre === 'or' }"></p>
                <p x-show="fin" x-cloak x-transition.opacity.duration.700ms class="annonce !text-7xl sm:!text-8xl"
                   :class="fin === 'defaite' && 'annonce-forte'" x-text="fin === 'victoire' ? 'Victoire' : 'Défaite'"></p>
            </div>

            @include('jeu.partials.barre')

            {{-- Bulles d'aide (affichées toutes seules à la première partie) --}}
            <template x-if="aide !== null">
                <div class="absolute inset-0 grid place-items-center bg-encre/50 p-4" @keydown.escape.window="fermerAide()">
                    <div class="hud !p-7 max-w-md" role="dialog" aria-modal="true" aria-label="Comment jouer">
                        <p class="font-titre text-2xl text-encre" x-text="['Vise', 'Lis le résultat', 'Enchaîne les touches'][aide]"></p>
                        <p class="mt-3 text-lg leading-relaxed" x-text="[
                            'La flotte ennemie est cachée sous la grille rose. ' + (tactile ? 'Touche' : 'Clique') + ' une case pour tirer dessus.',
                            'Point blanc : raté. Case rose en feu : touché. Continue sur les cases voisines pour couler le navire entier.',
                            'Plusieurs touches de suite débloquent des bonus, et chaque tir recharge tes armes spéciales. Coule les navires ennemis avant de perdre les tiens.'][aide]"></p>
                        <div class="mt-6 flex items-center justify-between">
                            <button type="button" class="text-encre/80 hover:text-encre underline underline-offset-4" @click="fermerAide()">Passer</button>
                            <span class="text-encre/80" x-text="(aide + 1) + ' / 3'"></span>
                            <button type="button" class="bouton-vif" x-init="$nextTick(() => $el.focus())" @click="aide < 2 ? aide++ : fermerAide()"
                                    x-text="aide < 2 ? 'Suivant' : 'À l\'attaque'"></button>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        @include('jeu.partials.panneaux')

        <x-mise-a-leau />
    </div>
</x-app-layout>
