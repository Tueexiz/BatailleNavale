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
         class="xl:relative xl:h-dvh xl:min-h-[640px] xl:overflow-hidden">

        {{-- Scène 3D : toute la page sur grand écran, les panneaux flottent par-dessus --}}
        <div class="relative h-[68dvh] min-h-[460px] xl:absolute xl:inset-0 xl:h-auto overflow-hidden">
            <div x-ref="scene" class="absolute inset-0" :class="monTour ? 'cursor-crosshair' : 'cursor-default'"></div>

            {{-- À qui le tour ? + chrono --}}
            <div class="absolute top-3 inset-x-3 xl:inset-x-[300px] flex flex-col items-center gap-2 pointer-events-none text-center">
                <div class="hud !px-7 min-w-[19rem] transition-colors duration-300" :class="monTour && '!bg-vif !text-white'" role="status">
                    <p class="font-titre text-2xl sm:text-3xl leading-tight"
                       x-text="texteTour"></p>
                    <p class="text-sm mt-0.5"
                       x-text="feu ? 'Obus en vol' : !monTour ? 'Surveille ta flotte' : vue === 'alliee' ? 'Reviens à la grille ennemie pour tirer' : cible ? 'Clique pour tirer en ' + cible : 'Choisis une case de la grille rose'"></p>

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

            {{-- Résultat du tir, en grand --}}
            <div class="absolute inset-x-0 top-[30%] text-center pointer-events-none" aria-live="polite">
                <p x-show="annonce && !fin" x-cloak x-text="annonce?.texte"
                   x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 scale-75"
                   x-transition:leave="transition duration-300" x-transition:leave-end="opacity-0"
                   class="annonce" :class="{ 'annonce-forte': ['succes', 'danger'].includes(annonce?.genre), 'text-bleu': annonce?.genre === 'or' }"></p>
                <p x-show="fin" x-cloak x-transition.opacity.duration.700ms class="annonce !text-7xl sm:!text-8xl"
                   :class="fin === 'defaite' && 'annonce-forte'" x-text="fin === 'victoire' ? 'Victoire' : 'Défaite'"></p>
            </div>

            {{-- Bas de l'écran : changer de vue, légende, aide --}}
            <div class="absolute bottom-3 inset-x-3 xl:inset-x-[300px] flex flex-wrap items-center justify-center gap-2">
                <div class="hud !p-1 flex" role="group" aria-label="Vue de la caméra">
                    <button type="button" class="onglet" :class="vue === 'ennemie' && 'onglet-actif'" :aria-pressed="vue === 'ennemie'" @click="regarder('ennemie')">Grille ennemie</button>
                    <button type="button" class="onglet" :class="vue === 'alliee' && 'onglet-actif'" :aria-pressed="vue === 'alliee'" @click="regarder('alliee')"
                            x-text="etat.partie.mode === 'equipe' ? 'Ton équipe' : 'Ta flotte'"></button>
                </div>
                <div class="hud !py-2 hidden sm:flex gap-4 text-sm text-encre">
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-white border border-encre/40"></span>Raté</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 bg-vif rotate-45"></span>Touché</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 bg-[#5e0a32]"></span>Coulé</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 bg-bleu"></span>Caisse</span>
                    <template x-if="etat.grilleEnnemie.revelees.length">
                        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full border-2 border-vif"></span>Navire détecté</span>
                    </template>
                    <template x-if="etat.grilleEnnemie.revelees.length">
                        <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full border-2 border-encre"></span>Eau détectée</span>
                    </template>
                </div>
                <div class="hud !p-1 flex motion-reduce:hidden">
                    <button type="button" class="onglet" :class="cinema && 'onglet-actif'" :aria-pressed="cinema" @click="basculerCinema()" title="La caméra suit tes obus (environ 1,5 s de plus par tir)">Cinéma</button>
                </div>
                <button type="button" class="hud !p-0 w-10 h-10 font-titre text-lg hover:text-encre" aria-label="Aide" @click="aide = 0">?</button>
            </div>

            {{-- Bulles d'aide (affichées toutes seules à la première partie) --}}
            <template x-if="aide !== null">
                <div class="absolute inset-0 grid place-items-center bg-encre/50 p-4" @keydown.escape.window="fermerAide()">
                    <div class="hud !p-7 max-w-md" role="dialog" aria-modal="true" aria-label="Comment jouer">
                        <p class="font-titre text-2xl text-encre" x-text="['Vise', 'Lis le résultat', 'Enchaîne les touches'][aide]"></p>
                        <p class="mt-3 text-lg leading-relaxed" x-text="[
                            'La flotte ennemie est cachée sous la grille rose. Clique une case pour tirer dessus.',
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

        {{-- À gauche : moi --}}
        <aside class="colonne xl:left-3">
            <section class="hud">
                <h2 class="hud-titre" x-text="'Ta flotte'"></h2>
                <ul class="mt-2 space-y-3">
                    <template x-for="navire in etat.flotte" :key="navire.nom">
                        <li>
                            <div class="flex items-end justify-between gap-2" :class="navire.coule && 'opacity-40 grayscale'">
                                <img :src="iconeNavire(navire)" :style="`width: ${navire.taille * 27}px`" alt="" class="-mb-0.5">
                                <span class="text-sm whitespace-nowrap" :class="navire.coule && 'line-through'" ><span x-text="navire.nom"></span><span x-show="navire.bateau" class="block text-end text-encre/80" x-text="navire.bateau"></span></span>
                            </div>
                            {{-- Une barre par case : rose = touchée --}}
                            <div class="mt-1 flex gap-1" role="img" :aria-label="navire.coule ? 'coulé' : degats(navire).filter(Boolean).length + ' case(s) touchée(s) sur ' + navire.taille">
                                <template x-for="(touchee, i) in degats(navire)" :key="i">
                                    <span class="h-1.5 w-7 rounded-sm" :class="touchee ? 'bg-vif' : 'bg-encre'"></span>
                                </template>
                            </div>
                            <template x-if="navire.arme && !navire.coule">
                                <p class="mt-1 text-sm" :class="navire.arme.compteur >= navire.arme.recharge ? 'text-encre' : 'text-encre/80'"
                                   x-text="navire.arme.nom + (navire.arme.compteur >= navire.arme.recharge ? ' : prête' : ` : ${navire.arme.compteur} / ${navire.arme.recharge} tirs`)"></p>
                            </template>
                        </li>
                    </template>
                </ul>
            </section>

            {{-- En ligne : l'ordre des tours (les équipes alternent) --}}
            <template x-if="enLigne">
                <section class="hud">
                    <h2 class="titre-section mb-3">Ordre des tours</h2>
                    <ol class="space-y-1 text-sm max-h-40 overflow-y-auto pe-1">
                        <template x-for="p in etat.participants" :key="p.id">
                            <li class="flex items-center justify-between px-2 py-1 rounded"
                                :class="etat.partie.joueurActif?.id === p.id ? 'bg-bleu text-encre' : ''">
                                <span>
                                    <span class="inline-block w-2 h-2 rounded-full me-1" :class="p.equipe === etat.moi.equipe ? 'bg-encre' : 'bg-vif'"></span>
                                    <span x-text="p.nom + (p.id === etat.moi.id ? ' (toi)' : '')" :class="p.flotteCoulee && 'line-through opacity-60'"></span>
                                </span>
                                <span class="text-xs" :class="sembleAbsent(p) ? 'text-braise' : 'text-encre/80'"
                                      x-text="sembleAbsent(p) ? 'déconnecté' : (p.flotteCoulee ? 'flotte coulée' : ('équipe ' + p.equipe))"></span>
                            </li>
                        </template>
                    </ol>
                </section>
            </template>

            {{-- Abandon : défaite pour mon équipe, victoire pour l'autre --}}
            <form method="POST" action="{{ route('parties.abandon', $partie) }}"
                  onsubmit="return confirm('Abandonner la partie ? Ce sera une défaite.')">
                @csrf
                <button class="hud !py-2 w-full text-sm text-encre/80 hover:text-braise ">Abandonner la partie</button>
            </form>
        </aside>

        {{-- À droite : l'ennemi et ma progression --}}
        <aside class="colonne xl:right-3">
            <section class="hud">
                <h2 class="hud-titre !text-braise">Flotte ennemie</h2>
                <p class="text-sm text-encre/80"><span class="font-titre text-xl text-encre" x-text="ennemisRestants"></span> navire(s) à couler</p>
                <ul class="mt-2 space-y-2">
                    <template x-for="navire in flotteEnnemie" :key="navire.nom">
                        <li class="flex items-end justify-between gap-2" :class="!navire.restants && 'opacity-40'">
                            <img :src="iconeNavire(navire)" :style="`width: ${navire.taille * 22}px`" alt="" :class="!navire.restants && 'grayscale'">
                            <span class="text-sm text-right whitespace-nowrap" :class="!navire.restants && 'line-through'"
                                  x-text="navire.nom + (navire.total > 1 ? ` ${navire.restants}/${navire.total}` : '')"></span>
                        </li>
                    </template>
                </ul>
            </section>

            {{-- Jauge de série de tirs --}}
            <section class="hud">
                <div class="flex justify-between items-baseline">
                    <h2 class="hud-titre">Série de tirs</h2>
                    <span class="font-titre text-2xl" x-text="etat.moi.serie ?? '?'"></span>
                </div>
                <div class="relative mt-2 h-2.5 rounded-full bg-encre/10">
                    <div class="h-full rounded-full bg-bleu transition-all duration-500" :style="`width: ${jaugeSerie}%`"></div>
                    <template x-for="serie in etat.series" :key="serie.nom">
                        <span class="absolute -top-1 w-0.5 h-[18px]" :title="`${serie.nom} : ${serie.description}`"
                              :class="(etat.moi.serie ?? 0) >= serie.tirs_requis ? 'bg-bleu' : 'bg-encre/40'"
                              :style="`left: ${serie.tirs_requis / etat.series[etat.series.length - 1].tirs_requis * 100}%`"></span>
                    </template>
                </div>
                <template x-if="prochaineSerie && etat.moi.serie !== null">
                    <p class="mt-2.5 text-sm text-encre/80">
                        Encore <span class="text-encre" x-text="prochaineSerie.tirs_requis - etat.moi.serie"></span> touche(s) de suite :
                        <span class="text-encre" x-text="prochaineSerie.nom"></span>.
                        <span x-text="prochaineSerie.description"></span>
                    </p>
                </template>
                <dl class="mt-3 pt-3 border-t border-encre/20 flex justify-between text-sm">
                    <div><dt class="text-encre/80">Tirs</dt><dd class="font-titre text-lg" x-text="etat.moi.tirs"></dd></div>
                    <div><dt class="text-encre/80">Précision</dt><dd class="font-titre text-lg" x-text="precision"></dd></div>
                    <div><dt class="text-encre/80">Pièces</dt><dd class="font-titre text-lg text-encre" x-text="'+' + (etat.moi.monnaie ?? '?')"></dd></div>
                </dl>
            </section>

            {{-- Journal de bord --}}
            <section class="hud xl:min-h-0 xl:flex-1 xl:flex xl:flex-col">
                <h2 class="hud-titre">Journal</h2>
                <ul class="mt-2 space-y-1 text-sm max-h-56 xl:max-h-none overflow-y-auto pe-1">
                    <template x-for="ligne in journal" :key="ligne.id">
                        <li x-text="ligne.texte" :class="{
                            'text-encre/80': ligne.genre === 'rate' || ligne.genre === 'info',
                            'text-encre': ligne.genre === 'succes',
                            'text-braise': ligne.genre === 'danger',
                            'text-encre': ligne.genre === 'or' || ligne.genre === 'arme' || ligne.genre === 'serie',
                        }"></li>
                    </template>
                </ul>
            </section>
        </aside>
    </div>
</x-app-layout>
