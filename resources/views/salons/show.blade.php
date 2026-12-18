{{-- Maquette 06 (2/2) : le salon, deux équipes, « prêt », lancement --}}
<x-app-layout>
    <x-slot name="titre">Salon {{ $salon->code }}</x-slot>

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
        ]))" class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">

        {{-- En-tête : mode, code à partager --}}
        <section class="panneau p-6 flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="titre-section">Salon multijoueur</p>
                <h1 class="font-titre text-3xl"><span x-text="etat.mode"></span>
                    <span class="text-base text-slate-400" x-text="etat.tailleEquipe === 1 ? 'duel' : 'équipes'"></span>
                    <span x-show="etat.estPrive" class="ms-2 align-middle text-xs px-2 py-0.5 rounded bg-or/20 text-or font-sans" title="Absent de la liste publique">🔒 privé</span>
                </h1>
            </div>
            <div class="text-center">
                <div class="text-xs uppercase tracking-widest text-slate-400">Code du salon</div>
                <button type="button" @click="copierCode()" title="Copier le code"
                        class="font-titre text-3xl tracking-[0.3em] text-radar hover:brightness-125" x-text="etat.code"></button>
                <div class="text-xs h-4 text-radar" x-text="copie ? 'Copié !' : ''"></div>
            </div>
            <form method="POST" action="{{ route('salons.quitter', $salon) }}">
                @csrf
                <x-secondary-button type="submit" class="hover:!border-alerte hover:!text-alerte">Quitter le salon</x-secondary-button>
            </form>
        </section>

        {{-- Partie en cours : lien pour y retourner --}}
        <template x-if="etat.urlPartie">
            <a :href="etat.urlPartie" class="panneau p-4 flex justify-between border-or text-or">
                <span>Une partie de ce salon est en cours.</span><span>Y retourner →</span>
            </a>
        </template>

        {{-- Les deux équipes --}}
        <div class="grid md:grid-cols-2 gap-6">
            <template x-for="equipe in [1, 2]" :key="equipe">
                <section class="panneau p-5" :class="equipe === 1 ? 'border-radar/60' : 'border-alerte/60'">
                    <div class="flex items-baseline justify-between mb-3">
                        <h2 class="titre-section" :class="equipe === 2 && '!text-alerte'" x-text="'Équipe ' + equipe"></h2>
                        <span class="text-sm text-slate-400" x-text="membresDe(equipe).length + ' / ' + etat.tailleEquipe"></span>
                    </div>
                    <ul class="space-y-2">
                        <template x-for="membre in membresDe(equipe)" :key="membre.id">
                            <li class="flex items-center justify-between gap-2 px-3 py-2 rounded-md border"
                                :class="membre.id === moiId ? 'border-radar/70 bg-radar/5' : 'border-acier'">
                                <span class="flex items-center gap-2 min-w-0">
                                    {{-- Point vert : le joueur a la page du salon ouverte (canal de présence) --}}
                                    <span class="w-2.5 h-2.5 rounded-full shrink-0" :class="estConnecte(membre.id) ? 'bg-radar' : 'bg-slate-600'"
                                          :title="estConnecte(membre.id) ? 'Connecté au salon' : 'Absent de la page'"></span>
                                    <span class="truncate" x-text="membre.pseudo"></span>
                                    <span class="text-xs text-slate-400" x-text="'niv. ' + membre.niveau"></span>
                                    <span x-show="membre.id === etat.hoteId" class="text-xs px-1.5 rounded bg-or/20 text-or">hôte</span>
                                </span>
                                <span class="flex items-center gap-2">
                                    <span class="text-xs font-titre uppercase" :class="membre.pret ? 'text-radar' : 'text-slate-500'"
                                          x-text="membre.pret ? 'Prêt' : 'Pas prêt'"></span>
                                    <button type="button" x-show="estHote && membre.id !== moiId" @click="expulser(membre)"
                                            class="text-xs text-alerte hover:underline">Expulser</button>
                                </span>
                            </li>
                        </template>
                        {{-- Places libres --}}
                        <template x-for="n in Math.max(0, etat.tailleEquipe - membresDe(equipe).length)">
                            <li class="px-3 py-2 rounded-md border border-dashed border-acier/60 text-sm text-slate-500">Place libre</li>
                        </template>
                    </ul>
                </section>
            </template>
        </div>

        {{-- Mes actions --}}
        <section class="panneau p-5 flex flex-wrap items-center gap-3">
            <x-secondary-button @click="changerEquipe()" x-bind:disabled="occupe">Changer d'équipe</x-secondary-button>
            <button type="button" @click="basculerPret()" :disabled="occupe"
                    class="px-5 py-2.5 rounded-md font-titre text-sm uppercase tracking-widest border transition"
                    :class="moi?.pret ? 'bg-radar text-abysse border-radar' : 'border-radar text-radar hover:bg-radar/10'"
                    x-text="moi?.pret ? '✓ Prêt' : 'Je suis prêt'"></button>

            {{-- Réservé à l'hôte --}}
            <template x-if="estHote">
                <div class="flex flex-wrap items-center gap-3 ms-auto">
                    <button type="button" x-show="etat.tailleEquipe > 1" @click="lancer(true)" :disabled="occupe || etat.raisonBlocageAvecIa"
                            :title="etat.raisonBlocageAvecIa || 'Les places libres seront prises par des IA'"
                            class="px-4 py-2.5 rounded-md border border-or text-or font-titre text-sm uppercase tracking-widest disabled:opacity-40">
                        Compléter avec des IA et lancer
                    </button>
                    <x-primary-button type="button" @click="lancer(false)" x-bind:disabled="occupe || etat.raisonBlocage">Lancer la partie</x-primary-button>
                </div>
            </template>
            <p class="w-full text-sm text-slate-400" x-show="etat.raisonBlocage">
                <span x-text="estHote ? 'Pour lancer : ' : 'En attente de l\'hôte. '"></span><span x-text="etat.raisonBlocage"></span>
            </p>
            <p class="w-full text-sm text-alerte" x-show="erreur" x-text="erreur"></p>
        </section>

        {{-- Inviter : un ami en ligne d'un clic, ou n'importe quel joueur par son pseudo --}}
        <section class="panneau p-5 space-y-4">
            <h2 class="titre-section">Inviter un joueur</h2>
            <div class="grid md:grid-cols-2 gap-5">
                <div>
                    <h3 class="text-sm text-slate-300 mb-2">Mes amis en ligne</h3>
                    <ul class="space-y-2 max-h-56 overflow-y-auto pe-1" data-test="amis-en-ligne">
                        <template x-for="ami in amis" :key="ami.id">
                            <li class="flex items-center justify-between gap-2 px-3 py-2 rounded-md border border-acier">
                                <span class="flex items-center gap-2 min-w-0">
                                    <span class="w-2.5 h-2.5 rounded-full shrink-0" :class="ami.presence === 'en_ligne' ? 'bg-radar' : 'bg-or'"></span>
                                    <span class="truncate" x-text="ami.pseudo"></span>
                                    <span class="text-xs text-slate-400" x-text="statutAmi(ami)"></span>
                                </span>
                                <button type="button" x-show="!ami.dansLeSalon && !etat.membres.some((m) => m.id === ami.id)"
                                        @click="inviterAmi(ami)" :disabled="invites.includes(ami.id)"
                                        class="text-xs font-titre uppercase tracking-widest px-3 py-1 rounded border border-radar text-radar hover:bg-radar/10 disabled:opacity-40"
                                        x-text="invites.includes(ami.id) ? 'Invité ✓' : 'Inviter'"></button>
                            </li>
                        </template>
                        <li x-show="amis.length === 0" class="text-sm text-slate-500">Aucun ami en ligne pour l'instant.
                            <a href="{{ route('profil', ['onglet' => 'amis']) }}" class="text-radar hover:underline">Ajouter des amis</a></li>
                    </ul>
                </div>
                <form class="space-y-2" @submit.prevent="inviter()">
                    <h3 class="text-sm text-slate-300">Par pseudo</h3>
                    <div class="flex flex-wrap gap-2">
                        <x-text-input x-model="pseudoInvite" placeholder="Pseudo du joueur" class="flex-1 min-w-[160px]" />
                        <x-secondary-button type="submit" x-bind:disabled="!pseudoInvite">Envoyer</x-secondary-button>
                    </div>
                    <p class="text-xs text-slate-400">Il recevra l'invitation sur n'importe quelle page du site. Sinon, donne-lui le code du salon.</p>
                </form>
            </div>
            <p class="text-sm" :class="invitationOk ? 'text-radar' : 'text-alerte'" x-text="messageInvitation"></p>
        </section>
    </div>
</x-app-layout>
