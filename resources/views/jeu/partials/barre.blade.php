{{-- Bas de la bataille : changer de grille, journal, son, menu --}}
<div class="interface absolute bottom-3 inset-x-2 couche:left-auto couche:w-72 xl:inset-x-[270px] flex flex-wrap items-center justify-center gap-2" x-ref="bas">
    {{-- Téléphone : la flotte de la grille affichée, d'un coup d'œil. Un appui ouvre le détail --}}
    <button type="button" class="hud xl:hidden w-full max-w-md !px-3 !py-2 text-left" x-ref="boutonFlottes" :aria-expanded="panneau === 'flottes'" @click="ouvrir('flottes')">
        <span class="flex justify-between gap-3 text-sm">
            <span class="font-semibold whitespace-nowrap" x-text="vue === 'ennemie' ? `À couler : ${ennemisRestants}` : 'Ta flotte'"></span>
            <span class="truncate text-encre/80" x-text="prochaineSerie && etat.moi.serie !== null ? `${prochaineSerie.nom} dans ${prochaineSerie.tirs_requis - etat.moi.serie}` : 'Détails'"></span>
        </span>
        <span class="mt-1 flex items-end gap-2">
            <template x-for="navire in vue === 'ennemie' ? flotteEnnemie : etat.flotte" :key="vue + navire.nom">
                <span class="basis-0 min-w-0 text-center" :style="`flex-grow: ${navire.taille + 1}`">
                    <img :src="iconeNavire(navire)" alt="" class="w-full h-6 object-contain" :class="(vue === 'ennemie' ? !navire.restants : navire.coule) && 'grayscale opacity-30'">
                    <span class="mt-1 h-2.5 flex justify-center items-center gap-0.5" x-show="vue !== 'ennemie' || navire.total === 1">
                        <template x-for="(touchee, i) in vue === 'ennemie' ? Array(navire.taille).fill(!navire.restants) : degats(navire)" :key="i">
                            <span class="w-1.5 h-1.5 rounded-[2px]" :class="touchee ? 'bg-vif' : 'bg-encre'"></span>
                        </template>
                    </span>
                    <span class="block text-xs leading-[0.875rem]" x-show="vue === 'ennemie' && navire.total > 1" x-text="`${navire.restants} / ${navire.total}`"></span>
                </span>
            </template>
        </span>
    </button>

    <div class="hud !p-1 flex" role="group" aria-label="Vue de la caméra">
        <button type="button" class="onglet max-sm:!px-3" :class="vue === 'ennemie' && 'onglet-actif'" :aria-pressed="vue === 'ennemie'" @click="regarder('ennemie')">
            <span class="max-sm:hidden">Grille ennemie</span><span class="sm:hidden">Ennemi</span></button>
        <button type="button" class="onglet max-sm:!px-3" :class="vue === 'alliee' && 'onglet-actif'" :aria-pressed="vue === 'alliee'" @click="regarder('alliee')"
                x-text="etat.partie.mode === 'equipe' ? 'Ton équipe' : 'Ta flotte'"></button>
    </div>

    <div class="hud !p-1 flex items-center">
        <button type="button" class="onglet max-sm:!px-3" x-ref="boutonJournal" :class="panneau === 'journal' && 'onglet-actif'"
                :aria-expanded="panneau === 'journal'" @click="ouvrir('journal')">Journal</button>
        <button type="button" class="outil" @click="basculerSon()" :aria-pressed="son" aria-label="Son" :title="son ? 'Couper le son (M)' : 'Remettre le son (M)'">
            <svg viewBox="0 0 24 24" aria-hidden="true">
                <path d="M4 9.5v5h3.5L12 18.5v-13L7.5 9.5z"/>
                <path x-show="son" d="M15.5 9a4.2 4.2 0 0 1 0 6M18.2 6.5a8 8 0 0 1 0 11"/>
                <path x-show="!son" d="m16 9.5 5 5m0-5-5 5"/>
            </svg>
        </button>
        <div class="relative" @click.outside="panneau === 'menu' && (panneau = null)">
            <button type="button" class="onglet max-sm:!px-3" x-ref="boutonMenu" :class="panneau === 'menu' && 'onglet-actif'"
                    :aria-expanded="panneau === 'menu'" @click="ouvrir('menu')">Menu</button>
            <div class="hud !p-4 absolute z-10 bottom-[calc(100%+14px)] right-0 w-64 max-xl:max-h-[70dvh] max-xl:overflow-y-auto text-sm max-xl:!bg-blanc max-xl:shadow-xl" x-show="panneau === 'menu'" x-cloak
                 x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="opacity-0 translate-y-2">
                <ul class="space-y-1.5">
                    <li class="flex items-center gap-2"><x-signe resultat="'rate'" />Raté</li>
                    <li class="flex items-center gap-2"><x-signe resultat="'touche'" />Touché</li>
                    <li class="flex items-center gap-2"><x-signe resultat="'coule'" />Coulé</li>
                    <li class="flex items-center gap-2"><x-signe resultat="'caisse'" />Caisse</li>
                    <li class="flex items-center gap-2" x-show="etat.grilleEnnemie.revelees.length"><x-signe resultat="'revele_occupe'" />Navire détecté</li>
                    <li class="flex items-center gap-2" x-show="etat.grilleEnnemie.revelees.length"><x-signe resultat="'revele_vide'" />Eau détectée</li>
                </ul>
                <dl class="mt-3 pt-3 border-t border-encre/20 space-y-1">
                    <div class="flex justify-between"><dt>Tirs</dt><dd class="font-titre" x-text="etat.moi.tirs"></dd></div>
                    <div class="flex justify-between"><dt>Précision</dt><dd class="font-titre" x-text="precision"></dd></div>
                    <div class="flex justify-between"><dt>Pièces gagnées</dt><dd class="font-titre" x-text="'+' + (etat.moi.monnaie ?? '?')"></dd></div>
                </dl>
                <div class="mt-3 pt-3 border-t border-encre/20 flex flex-col items-start gap-2.5">
                    <label class="flex items-center gap-2.5 cursor-pointer motion-reduce:hidden">
                        <input type="checkbox" class="rounded border-encre/50 text-encre focus:ring-encre" :checked="cinema" @change="basculerCinema()">
                        La caméra suit tes obus
                    </label>
                    <button type="button" class="lien" @click="panneau = null; aide = 0">Comment jouer</button>
                    {{-- Abandon : défaite pour mon équipe, victoire pour l'autre --}}
                    <form method="POST" action="{{ route('parties.abandon', $partie) }}"
                          onsubmit="return confirm('Abandonner la partie ? Ce sera une défaite.')">
                        @csrf
                        <button class="lien text-braise">Abandonner la partie</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
