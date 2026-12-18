{{-- Maquette 08 : In-Game, en train de jouer --}}
<x-app-layout>
    <x-slot name="titre">Bataille</x-slot>

    <div x-data="partie(@js(['etat' => $etat, 'urlTir' => route('parties.tirer', $partie)]))"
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
                          x-text="monTour ? 'À toi de tirer' : 'L\'IA vise…'"></span>
                </div>
                <div class="text-sm text-slate-400">
                    Tour <span class="text-slate-100 font-titre" x-text="etat.partie.tour"></span>
                    <template x-if="etat.moi.tirsBonus > 0">
                        <span class="ms-3 text-or">+<span x-text="etat.moi.tirsBonus"></span> tir(s) bonus</span>
                    </template>
                </div>
            </div>

            {{-- Scène 3D --}}
            <div class="panneau relative overflow-hidden">
                <div class="absolute top-3 inset-x-0 flex justify-around pointer-events-none z-10">
                    <span class="titre-section">Ta flotte</span>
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
                </div>
            </div>

            <p x-show="erreur" x-text="erreur" class="text-alerte text-sm"></p>
        </div>

        <aside class="space-y-4">
            {{-- Jauge de série de tirs --}}
            <section class="panneau p-5">
                <div class="flex justify-between items-baseline">
                    <h2 class="titre-section">Série de tirs</h2>
                    <span class="font-titre text-2xl" x-text="etat.moi.serie"></span>
                </div>
                <div class="relative mt-3 h-3 rounded-full bg-abysse border border-acier">
                    <div class="h-full rounded-full bg-gradient-to-r from-radar to-or transition-all duration-500" :style="`width: ${jaugeSerie}%`"></div>
                    <template x-for="serie in etat.series" :key="serie.nom">
                        <span class="absolute -top-1 w-0.5 h-5"
                              :class="etat.moi.serie >= serie.tirs_requis ? 'bg-or' : 'bg-slate-500'"
                              :style="`left: ${serie.tirs_requis / etat.series[etat.series.length - 1].tirs_requis * 100}%`"></span>
                    </template>
                </div>
                <ul class="mt-4 space-y-1.5 text-sm">
                    <template x-for="serie in etat.series" :key="serie.nom">
                        <li class="flex justify-between" :title="serie.description"
                            :class="etat.moi.serie >= serie.tirs_requis ? 'text-or' : 'text-slate-400'">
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
                <div><div class="font-titre text-xl" x-text="precision + '%'"></div><div class="text-xs text-slate-400">précision</div></div>
                <div><div class="font-titre text-xl text-or" x-text="'+' + etat.moi.monnaie"></div><div class="text-xs text-slate-400">pièces</div></div>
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
