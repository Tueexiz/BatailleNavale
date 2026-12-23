{{-- Bas de la bataille : changer de grille, journal, son, menu --}}
<div class="interface absolute bottom-3 inset-x-2 xl:inset-x-[270px] flex items-center justify-center gap-2">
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
            <div class="hud !p-4 absolute bottom-[calc(100%+14px)] right-0 w-64 text-sm" x-show="panneau === 'menu'" x-cloak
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
