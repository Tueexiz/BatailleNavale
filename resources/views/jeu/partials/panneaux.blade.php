{{-- Panneaux de la bataille : ma flotte à gauche, l'ennemi et ma progression à droite, journal à la demande --}}
<div class="contents">
    <div class="fixed inset-0 z-20 bg-encre/50 xl:hidden" x-show="panneau === 'flottes'" x-cloak x-transition.opacity @click="fermerPanneau()"></div>
    <div class="panneaux" :class="panneau !== 'flottes' && 'panneaux-fermes'">
        <div class="xl:hidden order-first col-span-2 sticky top-0 bg-blanc flex items-center justify-between ps-3.5 pt-3">
            <h2 class="titre-section">Les flottes</h2>
            <button type="button" class="outil !w-11 !h-11" x-ref="fermerFlottes" @click="fermerPanneau()" aria-label="Fermer">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <aside class="flanc xl:left-3 interface">
            <section class="hud order-2">
                <h2 class="hud-titre">Ta flotte</h2>
                <ul class="mt-1.5 space-y-2.5">
                    <template x-for="navire in etat.flotte" :key="navire.nom">
                        <li :class="navire.coule && 'opacity-60'">
                            <p class="text-sm font-medium" :class="navire.coule && 'line-through'" x-text="navire.bateau ?? navire.nom"></p>
                            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
                                <img :src="iconeNavire(navire)" :style="`width: ${navire.taille * 21}px`" alt="" :class="navire.coule && 'grayscale'">
                                {{-- Une case du navire = un carré ; rose : touchée --}}
                                <span class="flex gap-1" role="img" :aria-label="navire.coule ? 'coulé' : degats(navire).filter(Boolean).length + ' case(s) touchée(s) sur ' + navire.taille">
                                    <template x-for="(touchee, i) in degats(navire)" :key="i">
                                        <span class="w-3 h-3 rounded-[3px]" :class="touchee ? 'bg-vif' : 'bg-encre'"></span>
                                    </template>
                                </span>
                            </div>
                            <template x-if="navire.arme && !navire.coule">
                                <p class="text-sm flex justify-between gap-2">
                                    <span x-text="navire.arme.nom"></span>
                                    <span :class="navire.arme.compteur >= navire.arme.recharge ? 'font-semibold text-braise' : 'text-encre/80'"
                                          x-text="navire.arme.compteur >= navire.arme.recharge ? 'Prête' : `${navire.arme.compteur} / ${navire.arme.recharge}`"></span>
                                </p>
                            </template>
                        </li>
                    </template>
                </ul>
            </section>

            {{-- En ligne : qui joue, puis qui suit --}}
            <template x-if="enLigne">
                <section class="hud order-4 col-span-2">
                    <h2 class="hud-titre">Prochains tours</h2>
                    <ol class="mt-1.5 text-sm space-y-0.5 max-h-60 overflow-y-auto -mx-2">
                        <template x-for="p in tousLesTours ? etat.participants : prochainsTours" :key="p.id">
                            <li class="flex items-center gap-2 px-2 py-1 rounded-lg" :class="etat.partie.joueurActif?.id === p.id && 'bg-bleu font-semibold'">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" :class="p.equipe === etat.moi.equipe ? 'bg-encre' : 'bg-vif'"></span>
                                <span class="truncate" :class="p.flotteCoulee && 'line-through'" x-text="p.id === etat.moi.id ? 'Toi' : p.nom"></span>
                                <span class="sr-only" x-text="p.equipe === etat.moi.equipe ? '(ton camp)' : '(adversaire)'"></span>
                                <span class="ms-auto ps-2 text-encre/80 font-normal whitespace-nowrap" x-show="p.grade && !sembleAbsent(p)" x-text="p.grade"></span>
                                <span class="ms-auto text-braise" x-show="sembleAbsent(p)">déconnecté</span>
                            </li>
                        </template>
                    </ol>
                    <button type="button" class="lien mt-1.5 text-sm" x-show="etat.participants.length > 4" @click="tousLesTours = !tousLesTours"
                            x-text="tousLesTours ? 'Réduire' : `Voir les ${etat.participants.length} joueurs`"></button>
                </section>
            </template>
        </aside>

        <aside class="flanc xl:right-3 interface">
            <section class="hud order-2">
                <h2 class="hud-titre flex justify-between">À couler <span x-text="ennemisRestants"></span></h2>
                <ul class="mt-1.5 space-y-1.5">
                    <template x-for="navire in flotteEnnemie" :key="navire.nom">
                        <li class="flex flex-wrap items-center justify-between gap-x-2" :class="!navire.restants && 'opacity-60'">
                            <img :src="iconeNavire(navire)" :style="`width: min(${navire.taille * 18}px, 42%)`" alt="" :class="!navire.restants && 'grayscale'">
                            <span class="text-sm" :class="!navire.restants && 'line-through'"
                                  x-text="navire.nom + (navire.total > 1 ? ` ${navire.restants}/${navire.total}` : '')"></span>
                        </li>
                    </template>
                </ul>
            </section>

            {{-- Série : une pastille par touche de suite, plus grande quand elle débloque un bonus --}}
            <section class="hud order-3 col-span-2">
                <h2 class="hud-titre flex justify-between">Touches de suite <span x-text="etat.moi.serie ?? '?'"></span></h2>
                <div class="mt-2 h-4 flex items-center gap-1.5" aria-hidden="true">
                    <template x-for="n in etat.series[etat.series.length - 1].tirs_requis" :key="n">
                        <span class="rounded-full" :class="[(etat.moi.serie ?? 0) >= n ? 'bg-vif' : 'bg-encre/20', etat.series.some((s) => s.tirs_requis === n) ? 'w-4 h-4' : 'w-2 h-2']"></span>
                    </template>
                </div>
                <template x-if="prochaineSerie && etat.moi.serie !== null">
                    <p class="mt-1.5 text-sm">
                        <span class="font-semibold" x-text="`${prochaineSerie.nom} dans ${prochaineSerie.tirs_requis - etat.moi.serie}.`"></span>
                        <span x-text="prochaineSerie.description"></span>
                    </p>
                </template>
            </section>

            <section class="hud max-xl:hidden xl:order-3">
                <h2 class="hud-titre">Derniers tirs</h2>
                <p class="mt-1 text-sm text-encre/80" x-show="!derniersCoups.length">Aucun tir pour l'instant.</p>
                <ul class="mt-1 -mx-2">
                    <template x-for="ligne in derniersCoups" :key="ligne.id">
                        <li>@include('jeu.partials.ligne-coup')</li>
                    </template>
                </ul>
            </section>
        </aside>
    </div>

    {{-- Journal complet : fermé par défaut --}}
    <aside class="tiroir" :class="panneau !== 'journal' && 'tiroir-ferme'" aria-label="Journal de la partie">
        <div class="flex items-center justify-between gap-3 px-5 pt-4">
            <h2 class="titre-section">Journal</h2>
            <button type="button" class="outil max-xl:!w-11 max-xl:!h-11 -me-2" x-ref="fermerJournal" @click="fermerPanneau()" aria-label="Fermer le journal">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <div class="px-4 py-2 flex" role="group" aria-label="Filtrer les tirs">
            <template x-for="[cle, nom] in [['tous', 'Tout'], ['nous', enLigne && etat.partie.mode === 'equipe' ? 'Ton équipe' : 'Tes tirs'], ['eux', 'Tirs ennemis']]" :key="cle">
                <button type="button" class="onglet !px-3" :class="filtre === cle && 'onglet-actif'" :aria-pressed="filtre === cle" @click="filtre = cle" x-text="nom"></button>
            </template>
        </div>
        <ul class="flex-1 overflow-y-auto overscroll-contain px-3 pb-5">
            <template x-for="ligne in journalFiltre" :key="ligne.id">
                <li>
                    <template x-if="ligne.coup"><div>@include('jeu.partials.ligne-coup')</div></template>
                    <template x-if="!ligne.coup"><p class="px-2 py-1.5 text-sm" :class="ligne.genre === 'danger' && 'text-braise'" x-text="ligne.texte"></p></template>
                </li>
            </template>
        </ul>
    </aside>
</div>
