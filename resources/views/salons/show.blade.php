{{-- Maquette 06 (2/2) : le salon, deux équipes, « prêt », lancement --}}
<x-app-layout>
    <x-slot name="titre">Salon {{ $salon->code }}</x-slot>

    <x-fond-mer :mot="[$salon->taille_equipe.'V'.$salon->taille_equipe]" vue="page" />

    <div x-data="salon(@js([
            'etat' => $etat,
            'moiId' => auth()->id(),
            'amis' => $amis,
            'urls' => [
                'etat' => route('salons.etat', $salon),
                'presence' => route('salons.presence', $salon),
                'intervallePresence' => config('jeu.deconnexion.intervalle_presence'),
                'equipe' => route('salons.equipe', $salon),
                'pret' => route('salons.pret', $salon),
                'inviter' => route('salons.inviter', $salon),
                'lancer' => route('salons.lancer', $salon),
                'expulser' => url('/salons/'.$salon->id.'/expulser'),
                'index' => route('salons.index'),
            ],
        ]))" class="coque max-w-6xl mx-auto px-3 sm:px-6 lg:px-8 lg:pb-10 sous-titre-en-mer space-y-5">

        {{-- En-tête : mode, code à partager --}}
        <section class="panneau px-4 py-2.5 lg:p-6 flex lg:flex-wrap items-center justify-between gap-3 lg:gap-4">
            <div>
                <h1 class="font-titre text-2xl lg:text-4xl whitespace-nowrap"><span x-text="etat.mode"></span>
                    <span class="max-sm:hidden text-base text-encre/80" x-text="etat.tailleEquipe === 1 ? 'duel' : 'équipes'"></span>
                    <span x-show="etat.estPrive" class="ms-2 align-middle text-sm px-2 py-0.5 rounded bg-bleu text-encre font-sans" title="Absent de la liste publique">privé</span>
                </h1>
            </div>
            <div class="text-center">
                <div class="text-xs lg:text-sm text-encre/80" x-text="copie ? 'Copié !' : 'Code du salon'">Code du salon</div>
                <button type="button" @click="copierCode()" title="Copier le code"
                        class="font-titre text-xl lg:text-3xl tracking-[0.2em] lg:tracking-[0.3em] text-encre" x-text="etat.code"></button>
            </div>
            <form method="POST" action="{{ route('salons.quitter', $salon) }}">
                @csrf
                <x-secondary-button type="submit" class="max-lg:!px-4 hover:!border-braise hover:!text-braise">Quitter<span class="max-lg:sr-only">&nbsp;le salon</span></x-secondary-button>
            </form>
        </section>

        {{-- Partie en cours : lien pour y retourner --}}
        <template x-if="etat.urlPartie">
            <a :href="etat.urlPartie" class="panneau border p-4 flex justify-between border-encre text-encre">
                <span>Une partie de ce salon est en cours.</span><span class="inline-flex items-center gap-2">Y retourner <x-fleche /></span>
            </a>
        </template>

        <div class="volets" role="group" aria-label="Salon">
            <button type="button" class="onglet" @click="volet = 'equipes'" :class="volet === 'equipes' && 'onglet-actif'" :aria-pressed="volet === 'equipes'">Équipes</button>
            <button type="button" class="onglet" @click="volet = 'inviter'" :class="volet === 'inviter' && 'onglet-actif'" :aria-pressed="volet === 'inviter'">Inviter</button>
        </div>

        {{-- Les deux équipes --}}
        <div class="coque-defile grid md:grid-cols-2 content-start gap-2 lg:gap-6" :class="volet !== 'equipes' && 'max-lg:!hidden'">
            <template x-for="equipe in [1, 2]" :key="equipe">
                <section class="panneau p-3 lg:p-5 border" :class="equipe === 1 ? 'border-encre/60' : 'border-braise'">
                    <div class="flex items-baseline justify-between mb-3">
                        <h2 class="titre-section" :class="equipe === 2 && '!text-braise'" x-text="'Équipe ' + equipe"></h2>
                        <span class="text-sm text-encre/80" x-text="membresDe(equipe).length + ' / ' + etat.tailleEquipe"></span>
                    </div>
                    <ul class="space-y-2">
                        <template x-for="membre in membresDe(equipe)" :key="membre.id">
                            <li class="flex items-center justify-between gap-2 px-3 py-2 rounded-md border"
                                :class="membre.id === moiId ? 'border-encre/70 bg-bleu' : 'border-encre/20'">
                                <span class="flex items-center gap-2 min-w-0">
                                    {{-- Point foncé : le joueur a la page du salon ouverte (canal de présence) --}}
                                    <span class="w-2.5 h-2.5 rounded-full shrink-0" :class="estConnecte(membre.id) ? 'bg-encre' : 'bg-encre/20'"
                                          :title="estConnecte(membre.id) ? 'Connecté au salon' : 'Absent de la page'"></span>
                                    <img :src="membre.grade.image" :alt="membre.grade.nom" :title="membre.grade.nom" class="h-6 shrink-0">
                                    <span class="truncate" x-text="membre.pseudo"></span>
                                    <span class="text-xs text-encre/80" x-text="'niv. ' + membre.niveau"></span>
                                    <span x-show="membre.id === etat.hoteId" class="text-xs px-1.5 rounded bg-bleu text-encre">hôte</span>
                                </span>
                                <span class="flex items-center gap-2">
                                    <span class="text-sm font-titre" :class="membre.pret ? 'text-encre' : 'text-encre/80'"
                                          x-text="membre.pret ? 'Prêt' : 'Pas prêt'"></span>
                                    <button type="button" x-show="estHote && membre.id !== moiId" @click="expulser(membre)"
                                            class="text-xs text-braise hover:underline">Expulser</button>
                                </span>
                            </li>
                        </template>
                        {{-- Places libres --}}
                        <template x-for="n in Math.max(0, etat.tailleEquipe - membresDe(equipe).length)">
                            <li class="px-3 py-2 rounded-md border border-dashed border-encre/20 text-sm text-encre/80">Place libre</li>
                        </template>
                    </ul>
                </section>
            </template>
        </div>

        {{-- Mes actions --}}
        <section :class="volet === 'inviter' && 'max-lg:hidden'" class="panneau p-3 lg:p-5 flex flex-wrap items-center gap-2 lg:gap-3 max-lg:order-last max-lg:[&>button]:flex-1 max-lg:[&>button]:min-h-11 max-lg:[&>button]:!px-2 max-lg:[&>button]:text-sm">
            <x-secondary-button @click="changerEquipe()" x-bind:disabled="occupe">Changer d'équipe</x-secondary-button>
            <button type="button" @click="basculerPret()" :disabled="occupe"
                    class="px-5 py-2.5 rounded-full font-titre text-sm border transition"
                    :class="moi?.pret ? 'bg-encre text-blanc border-encre' : 'border-encre text-encre hover:bg-bleu'"
                    x-text="moi?.pret ? 'Prêt' : 'Je suis prêt'"></button>

            {{-- Réservé à l'hôte --}}
            <template x-if="estHote">
                <div class="flex flex-wrap items-center gap-2 lg:gap-3 max-lg:w-full max-lg:[&>button]:w-full ms-auto">
                    <button type="button" x-show="etat.tailleEquipe > 1" @click="lancer(true)" :disabled="occupe || etat.raisonBlocageAvecIa"
                            :title="etat.raisonBlocageAvecIa || 'Les places libres seront prises par des IA'"
                            class="px-5 py-2.5 rounded-full border border-encre text-encre font-titre text-sm disabled:opacity-40">
                        Compléter avec des IA et lancer
                    </button>
                    <x-primary-button type="button" @click="lancer(false)" x-bind:disabled="occupe || etat.raisonBlocage">Lancer la partie</x-primary-button>
                </div>
            </template>
            <p class="w-full text-sm text-encre/80" x-show="etat.raisonBlocage">
                <span x-text="estHote ? 'Pour lancer : ' : 'En attente de l\'hôte. '"></span><span x-text="etat.raisonBlocage"></span>
            </p>
            <p class="w-full text-sm text-braise" x-show="erreur" x-text="erreur"></p>
        </section>

        {{-- Inviter : un ami en ligne d'un clic, ou n'importe quel joueur par son pseudo --}}
        <section class="panneau p-4 lg:p-5 space-y-4 max-lg:hidden" :class="volet === 'inviter' && 'coque-defile max-lg:!block'">
            <h2 class="titre-section">Inviter un joueur</h2>
            <div class="grid md:grid-cols-2 gap-5">
                <div>
                    <h3 class="text-sm text-encre/80 mb-2">Mes amis en ligne</h3>
                    <ul class="space-y-2 max-h-56 overflow-y-auto pe-1" data-test="amis-en-ligne">
                        <template x-for="ami in amis" :key="ami.id">
                            <li class="flex items-center justify-between gap-2 px-3 py-2 rounded-md border border-encre/20">
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="w-2.5 h-2.5 rounded-full shrink-0" :class="ami.presence === 'en_ligne' ? 'bg-encre' : 'bg-bleu'"></span>
                                    <span class="truncate" x-text="ami.pseudo"></span>
                                    <span class="text-xs text-encre/80" x-text="statutAmi(ami)"></span>
                                </span>
                                <button type="button" x-show="!ami.dansLeSalon && !etat.membres.some((m) => m.id === ami.id)"
                                        @click="inviterAmi(ami)" :disabled="invites.includes(ami.id)"
                                        class="text-xs font-titre px-3 py-1 rounded border border-encre text-encre hover:bg-bleu disabled:opacity-40"
                                        x-text="invites.includes(ami.id) ? 'Invité' : 'Inviter'"></button>
                            </li>
                        </template>
                        <li x-show="amis.length === 0" class="text-sm text-encre/80">Aucun ami en ligne pour l'instant.
                            <a href="{{ route('profil', ['onglet' => 'amis']) }}" class="underline underline-offset-4 decoration-encre/40 hover:decoration-encre">Ajouter des amis</a></li>
                    </ul>
                </div>
                <form class="space-y-2" @submit.prevent="inviter()">
                    <h3 class="text-sm text-encre/80">Par pseudo</h3>
                    <div class="flex flex-wrap gap-2">
                        <x-text-input x-model="pseudoInvite" placeholder="Pseudo du joueur" class="flex-1 min-w-[160px]" />
                        <x-secondary-button type="submit" x-bind:disabled="!pseudoInvite">Envoyer</x-secondary-button>
                    </div>
                    <p class="text-xs text-encre/80">Il recevra l'invitation sur n'importe quelle page du site. Sinon, donne-lui le code du salon.</p>
                </form>
            </div>
            <p class="text-sm" :class="invitationOk ? 'text-encre' : 'text-braise'" x-text="messageInvitation"></p>
        </section>
    </div>
</x-app-layout>
