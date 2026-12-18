{{-- Maquette 08 : In-Game, en train de jouer --}}
<x-app-layout>
    <x-slot name="titre">Bataille</x-slot>

    <div x-data="partie(@js([
            'etat' => $etat,
            'urlTir' => route('parties.tirer', $partie),
            'urlEtat' => route('parties.etat', $partie),
            'urlTempsEcoule' => route('parties.temps-ecoule', $partie),
            'urlPresence' => route('parties.presence', $partie),
            'urlForfait' => route('parties.forfait', $partie),
         ]))"
         class="max-w-[1400px] mx-auto px-4 sm:px-6 lg:px-8 py-6 grid gap-6 xl:grid-cols-[1fr_340px]">

        <div class="space-y-4">
            {{-- Indicateur de tour --}}
            <div class="panneau px-5 py-3 flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="relative flex h-3 w-3">
                        <span class="absolute inline-flex h-full w-full rounded-full opacity-75"
                              :class="monTour ? 'bg-radar animate-ping' : 'bg-alerte animate-ping'"></span>
                        <span class="relative inline-flex rounded-full h-3 w-3" :class="monTour ? 'bg-radar' : 'bg-alerte'"></span>
                    </span>
                    <span class="font-titre uppercase tracking-widest" :class="monTour ? 'text-radar' : 'text-alerte'"
                          x-text="texteTour"></span>
                </div>
                <div class="text-sm text-slate-400 flex items-center">
                    Tour <span class="ms-1 text-slate-100 font-titre" x-text="etat.partie.tour"></span>
                    <template x-if="etat.moi.tirsBonus > 0">
                        <span class="ms-3 text-or">+<span x-text="etat.moi.tirsBonus"></span> tir(s) bonus</span>
                    </template>
                    {{-- Abandon : défaite pour mon équipe, victoire pour l'autre --}}
                    <form method="POST" action="{{ route('parties.abandon', $partie) }}" class="ms-4"
                          onsubmit="return confirm('Abandonner la partie ? Ce sera une défaite.')">
                        @csrf
                        <button class="text-xs uppercase tracking-widest text-slate-400 hover:text-alerte border border-acier hover:border-alerte rounded px-2 py-1">Abandonner</button>
                    </form>
                </div>
            </div>

            {{-- CHRONO du tour (en ligne) : calculé à partir de l'échéance envoyée par le serveur --}}
            <template x-if="avecChrono">
                <div class="panneau px-5 py-3" id="chrono">
                    <div class="flex justify-between text-xs uppercase tracking-widest mb-1.5">
                        <span :class="monTour ? 'text-radar' : 'text-slate-400'"
                              x-text="(monTour ? 'Ton temps' : 'Temps de ' + (etat.partie.joueurActif?.nom ?? '…')) + (chronoReduit ? ' · Pression !' : '')"></span>
                        <span class="font-titre text-base" :class="secondesRestantes <= 5 ? 'text-alerte' : 'text-slate-100'"
                              x-text="Math.ceil(secondesRestantes) + ' s'" data-chrono></span>
                    </div>
                    <div class="h-2.5 rounded-full bg-abysse border border-acier overflow-hidden">
                        <div class="h-full rounded-full transition-[width] duration-200 ease-linear"
                             :class="secondesRestantes <= 5 ? 'bg-alerte animate-pulse' : (monTour ? 'bg-radar' : 'bg-slate-400')"
                             :style="`width: ${pourcentageChrono}%`"></div>
                    </div>
                </div>
            </template>

            {{-- Adversaire déconnecté : compte à rebours, puis victoire par forfait (vérifiée par le serveur) --}}
            <template x-if="adversaireDeconnecte">
                <div class="panneau px-5 py-4 border-alerte/60 flex flex-wrap items-center justify-between gap-3" id="deconnexion">
                    <div>
                        <p class="font-titre uppercase tracking-widest text-alerte" x-text="texteDeconnexion"></p>
                        <p class="text-sm text-slate-400" x-show="!forfaitPret">
                            Victoire par forfait possible dans <span class="text-slate-100 font-titre" x-text="secondesAvantForfait + ' s'"></span>
                            s'il ne revient pas. Ses tours passent au chrono.
                        </p>
                        <p class="text-sm text-slate-400" x-show="forfaitPret">Il n'est pas revenu à temps.</p>
                    </div>
                    <button type="button" class="px-5 py-2.5 rounded-md font-titre text-sm uppercase tracking-widest bg-radar text-abysse border border-radar hover:brightness-110 disabled:opacity-50" x-show="forfaitPret" :disabled="forfaitEnCours"
                            @click="reclamerForfait()">Réclamer la victoire</button>
                </div>
            </template>

            {{-- Brouillage radar subi : mes résultats sont masqués par le serveur --}}
            <template x-if="etat.moi.brouillage > 0 || etat.moi.brouille">
                <div class="panneau px-5 py-3 border-purple-400/60 text-sm text-purple-300">
                    <span class="font-titre uppercase tracking-widest">Radar brouillé</span> :
                    <span x-text="etat.moi.brouillage > 0
                        ? `le résultat de tes ${etat.moi.brouillage} prochain(s) tir(s) restera caché (?).`
                        : 'résultats cachés jusqu\'à ton prochain tour.'"></span>
                </div>
            </template>

            {{-- Scène 3D --}}
            <div class="panneau relative overflow-hidden">
                <div class="absolute top-3 inset-x-0 flex justify-around pointer-events-none z-10">
                    <span class="titre-section" x-text="etat.partie.mode === 'equipe' ? 'Ton équipe' : 'Ta flotte'"></span>
                    <span class="titre-section !text-alerte">Grille ennemie : clique pour tirer</span>
                </div>
                <div x-ref="scene" class="h-[62vh] min-h-[440px] w-full" :class="monTour ? 'cursor-crosshair' : 'cursor-wait'"></div>

                <template x-if="etat.prochaineArme">
                    <div class="absolute bottom-12 inset-x-0 text-center pointer-events-none">
                        <span class="inline-block px-4 py-1.5 rounded-full bg-or/20 border border-or text-or font-titre text-sm">
                            Arme chargée, prochain tir : <span x-text="etat.prochaineArme"></span>
                        </span>
                    </div>
                </template>

                {{-- Légende des états de case --}}
                <div class="absolute bottom-3 inset-x-0 flex justify-center gap-5 text-xs text-slate-400 pointer-events-none">
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-sm bg-[#14466e]"></span>Eau</span>
                    <span class="flex items-center gap-1.5"><span class="w-2 h-3 rounded-sm bg-slate-200"></span>Raté</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full bg-alerte"></span>Touché</span>
                    <span class="flex items-center gap-1.5"><span class="w-4 h-2 rounded-sm bg-[#3a2328] border border-alerte/50"></span>Coulé</span>
                    <span class="flex items-center gap-1.5"><span class="w-2 h-3 rounded-sm bg-or"></span>Caisse lootée</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full border-2 border-alerte"></span>Navire détecté</span>
                    <span class="flex items-center gap-1.5"><span class="w-3 h-3 rounded-full border-2 border-radar"></span>Eau détectée</span>
                    <span class="flex items-center gap-1.5" x-show="enLigne"><span class="text-purple-400 font-bold">?</span>Brouillé</span>
                </div>
            </div>

            <p x-show="erreur" x-text="erreur" class="text-alerte text-sm"></p>
        </div>

        <aside class="space-y-4">
            {{-- En ligne : l'ordre des tours (les équipes alternent) --}}
            <template x-if="enLigne">
                <section class="panneau p-5">
                    <h2 class="titre-section mb-3">Ordre des tours</h2>
                    <ol class="space-y-1 text-sm max-h-48 overflow-y-auto pe-1">
                        <template x-for="p in etat.participants" :key="p.id">
                            <li class="flex items-center justify-between px-2 py-1 rounded"
                                :class="etat.partie.joueurActif?.id === p.id ? 'bg-radar/15 text-radar' : ''">
                                <span>
                                    <span class="inline-block w-2 h-2 rounded-full me-1" :class="p.equipe === etat.moi.equipe ? 'bg-radar' : 'bg-alerte'"></span>
                                    <span x-text="p.nom + (p.id === etat.moi.id ? ' (toi)' : '')" :class="p.flotteCoulee && 'line-through opacity-60'"></span>
                                </span>
                                <span class="text-xs" :class="sembleAbsent(p) ? 'text-alerte' : 'text-slate-500'"
                                      x-text="sembleAbsent(p) ? 'déconnecté' : (p.flotteCoulee ? 'flotte coulée' : ('équipe ' + p.equipe))"></span>
                            </li>
                        </template>
                    </ol>
                </section>
            </template>

            {{-- Jauge de série de tirs --}}
            <section class="panneau p-5">
                <div class="flex justify-between items-baseline">
                    <h2 class="titre-section">Série de tirs</h2>
                    <span class="font-titre text-2xl" x-text="etat.moi.serie ?? '?'"></span>
                </div>
                <div class="relative mt-3 h-3 rounded-full bg-abysse border border-acier">
                    <div class="h-full rounded-full bg-gradient-to-r from-radar to-or transition-all duration-500" :style="`width: ${jaugeSerie}%`"></div>
                    <template x-for="serie in etat.series" :key="serie.nom">
                        <span class="absolute -top-1 w-0.5 h-5"
                              :class="(etat.moi.serie ?? 0) >= serie.tirs_requis ? 'bg-or' : 'bg-slate-500'"
                              :style="`left: ${serie.tirs_requis / etat.series[etat.series.length - 1].tirs_requis * 100}%`"></span>
                    </template>
                </div>
                <ul class="mt-4 space-y-1.5 text-sm">
                    <template x-for="serie in etat.series" :key="serie.nom">
                        <li class="flex justify-between" :title="serie.description"
                            :class="(etat.moi.serie ?? 0) >= serie.tirs_requis ? 'text-or' : 'text-slate-400'">
                            <span x-text="serie.nom"></span>
                            <span x-text="serie.tirs_requis + ' touches'"></span>
                        </li>
                    </template>
                </ul>
            </section>

            {{-- Armes spéciales : compteur de recharge par navire --}}
            <section class="panneau p-5">
                <h2 class="titre-section mb-3">Ta flotte & armes</h2>
                <ul class="space-y-2.5">
                    <template x-for="navire in etat.flotte" :key="navire.nom">
                        <li :class="navire.coule && 'opacity-40'">
                            <div class="flex justify-between text-sm">
                                <span :class="navire.coule && 'line-through'" x-text="navire.nom"></span>
                                <span class="text-slate-400" x-text="navire.arme ? navire.arme.nom : 'Aucune arme'"></span>
                            </div>
                            <template x-if="navire.arme">
                                <div class="mt-1 flex gap-0.5">
                                    <template x-for="i in navire.arme.recharge">
                                        <span class="flex-1 h-1.5 rounded-sm"
                                              :class="i <= navire.arme.compteur ? (navire.arme.compteur >= navire.arme.recharge ? 'bg-or' : 'bg-radar') : 'bg-acier'"></span>
                                    </template>
                                </div>
                            </template>
                        </li>
                    </template>
                </ul>
                <p class="mt-3 text-xs text-slate-500">Chaque tir normal recharge les armes des navires encore à flot.</p>
            </section>

            {{-- Statistiques --}}
            <section class="panneau p-5 grid grid-cols-3 gap-3 text-center">
                <div><div class="font-titre text-xl" x-text="etat.moi.tirs"></div><div class="text-xs text-slate-400">tirs</div></div>
                <div><div class="font-titre text-xl" x-text="precision"></div><div class="text-xs text-slate-400">précision</div></div>
                <div><div class="font-titre text-xl text-or" x-text="'+' + (etat.moi.monnaie ?? '?')"></div><div class="text-xs text-slate-400">pièces</div></div>
            </section>

            {{-- Journal de bord --}}
            <section class="panneau p-5">
                <h2 class="titre-section mb-3">Journal</h2>
                <ul class="space-y-1 text-sm max-h-56 overflow-y-auto pe-1">
                    <template x-for="ligne in journal" :key="ligne.id">
                        <li x-text="ligne.texte" :class="{
                            'text-slate-400': ligne.genre === 'rate' || ligne.genre === 'info',
                            'text-radar': ligne.genre === 'succes',
                            'text-alerte': ligne.genre === 'danger',
                            'text-or': ligne.genre === 'or' || ligne.genre === 'arme' || ligne.genre === 'serie',
                        }"></li>
                    </template>
                </ul>
            </section>
        </aside>
    </div>
</x-app-layout>
