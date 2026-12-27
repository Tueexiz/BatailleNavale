{{-- Maquette 05 : Profil / Inventaire / Amis (3 onglets Alpine) --}}
<x-app-layout>
    <x-slot name="titre">Profil</x-slot>

    <x-fond-mer :mot="[mb_strtoupper($joueur->pseudo)]" vue="page" />

    {{-- "onglet" est la variable Alpine qui décide quel panneau est visible --}}
    <div class="max-w-5xl mx-auto coque px-3 sm:px-6 lg:px-8 lg:pb-10 sous-titre-en-mer space-y-6" x-data="{ onglet: '{{ $onglet }}' }">

        <h1 class="sr-only">{{ $joueur->pseudo }}</h1>
        @include('partials.messages')

        <div class="flex lg:flex-wrap items-center justify-between gap-2 lg:gap-4">
        <div class="panneau p-1.5 lg:w-fit max-lg:flex-1 flex gap-1">
            @foreach (['profil' => 'Profil', 'inventaire' => 'Inventaire', 'amis' => 'Amis'] as $cle => $titre)
                <button type="button" @click="onglet = '{{ $cle }}'"
                        :class="onglet === '{{ $cle }}' && 'onglet-actif'"
                        class="onglet lg:!text-base max-lg:flex-1 max-lg:!px-2">
                    {{ $titre }}
                    @if ($cle === 'amis' && $demandesRecues->count())
                        <span class="ml-1 px-1.5 rounded-full bg-vif text-white text-xs">{{ $demandesRecues->count() }}</span>
                    @endif
                </button>
            @endforeach
        </div>
            {{-- Téléphone : une seule entrée, la déconnexion est dans la page du compte --}}
            <a href="{{ route('profile.edit') }}" class="panneau lg:hidden px-4 h-[52px] grid place-items-center text-sm font-medium">Compte</a>
            <div class="panneau max-lg:hidden px-5 py-2.5 flex gap-6 text-sm">
                <a href="{{ route('profile.edit') }}" class="lien">Paramètres du compte</a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="lien">Se déconnecter</button></form>
            </div>
        </div>

        <div class="coque-defile">
        {{-- ============ ONGLET PROFIL ============ --}}
        <div x-show="onglet === 'profil'" class="space-y-3 lg:space-y-6">
            <section class="panneau p-4 lg:p-6 flex items-center gap-4 lg:gap-6">
                <div class="flex items-center justify-center w-16 h-16 lg:w-20 lg:h-20 rounded-full border-2 border-encre shrink-0">
                    <div class="text-center leading-none">
                        <div class="text-xs text-encre/80">Niv.</div>
                        <div class="font-titre text-2xl lg:text-3xl text-encre">{{ $joueur->niveau }}</div>
                    </div>
                </div>
                <div class="flex-1">
                    <a href="{{ route('classement') }}" class="flex justify-between gap-3 mb-2 lg:mb-3">
                        <x-grade :grade="$joueur->grade()" class="font-titre lg:text-xl" />
                        <span><span class="font-titre lg:text-xl">{{ $joueur->points }}</span> points</span>
                    </a>
                    <div class="flex justify-between text-xs text-encre/80 mb-1">
                        <span>Expérience</span>
                        <span>{{ $joueur->xp }} / {{ $joueur->xpPourNiveauSuivant() }} XP</span>
                    </div>
                    <div class="jauge">
                        <div data-jauge style="width: {{ $joueur->pourcentageXp() }}%"></div>
                    </div>
                </div>
                <div class="max-sm:hidden sm:text-right">
                    <div class="text-sm text-encre/80">Trésor</div>
                    <div class="font-titre text-2xl text-encre flex sm:justify-end items-center gap-2">
                        <x-icone-piece class="w-6 h-6" /> {{ number_format($joueur->monnaie, 0, ',', ' ') }}
                    </div>
                </div>
            </section>

            <section class="panneau p-4 lg:p-6">
                <h2 class="titre-section mb-2 lg:mb-4">Statistiques</h2>
                <div class="grid grid-cols-3 sm:grid-cols-4 gap-x-3 gap-y-3 lg:gap-x-4 lg:gap-y-6">
                    @include('jeu.partials.stat', ['valeur' => $stats['parties'], 'label' => 'parties jouées'])
                    @include('jeu.partials.stat', ['valeur' => $stats['victoires'], 'label' => 'victoires', 'couleur' => 'text-encre'])
                    @include('jeu.partials.stat', ['valeur' => $stats['defaites'], 'label' => 'défaites', 'couleur' => 'text-braise'])
                    @include('jeu.partials.stat', ['valeur' => $stats['ratio'].'%', 'label' => 'victoires / parties'])
                    @include('jeu.partials.stat', ['valeur' => $stats['precision'].'%', 'label' => 'précision'])
                    @include('jeu.partials.stat', ['valeur' => $stats['meilleure_serie'], 'label' => 'meilleure série', 'couleur' => 'text-encre'])
                    @include('jeu.partials.stat', ['valeur' => $stats['caisses'], 'label' => 'caisses ramassées', 'couleur' => 'text-encre'])
                    @if ($stats['sans_vainqueur'])
                        @include('jeu.partials.stat', ['valeur' => $stats['sans_vainqueur'], 'label' => 'abandonnées (sans vainqueur)'])
                    @endif
                </div>
            </section>

            <section class="panneau p-4 lg:p-6">
                <h2 class="titre-section mb-2 lg:mb-4">Dernières parties</h2>
                @forelse ($historique as $participation)
                    @php
                        $partie = $participation->partie;
                        $gagne = $participation->equipe === $partie->equipe_gagnante;
                        // Partie abandonnée par tous les joueurs : sans vainqueur
                        [$resultat, $couleur] = match (true) {
                            $partie->equipe_gagnante === null => ['Abandonnée', 'text-encre/80'],
                            $gagne => ['Victoire', 'text-encre'],
                            default => ['Défaite', 'text-braise'],
                        };
                        $adversaires = $partie->participants->where('equipe', '!=', $participation->equipe);
                        $nomAdversaires = $adversaires->map(fn ($a) => $a->est_ia ? 'IA' : ($a->user?->pseudo ?? 'Joueur supprimé'))->join(', ');
                    @endphp
                    <a href="{{ route('parties.fin', $partie) }}" class="flex items-center justify-between gap-3 py-3 border-b border-encre/20 last:border-0 hover:bg-encre/10 px-2 rounded">
                        <span class="font-titre w-24 {{ $couleur }}">{{ $resultat }}</span>
                        <span class="flex-1 truncate">contre {{ $nomAdversaires }}</span>
                        <span class="text-sm text-encre/80">{{ $partie->fin_at?->format('d/m/Y H:i') }}</span>
                    </a>
                @empty
                    <p class="text-sm text-encre/80">Aucune partie terminée pour l'instant. Lance une bataille depuis l'accueil !</p>
                @endforelse
            </section>
        </div>

        {{-- ============ ONGLET INVENTAIRE ============ --}}
        <div x-show="onglet === 'inventaire'" x-cloak class="space-y-3 lg:space-y-6">
            {{-- Un emplacement par type de bateau --}}
            <section class="panneau p-4 lg:p-6">
                <h2 class="titre-section mb-2 lg:mb-4">Emplacements de ta flotte</h2>
                <div class="grid grid-cols-2 lg:grid-cols-3 gap-2 lg:gap-3">
                    @foreach ($typesBateaux as $type)
                        @php($equipe = $exemplaires->firstWhere('type_bateau_equipe_id', $type->id))
                        <div class="rounded-lg border {{ $equipe ? 'border-encre/60' : 'border-encre/20 border-dashed' }} p-3">
                            <div class="h-14 mb-2 flex items-center"><x-icone-navire :nom="$bateaux->get($type->id)?->nom ?? $type->nom" style="width: min(100%, {{ 4 + 1.2 * $type->taille }}rem)" /></div>
                            <div class="text-sm text-encre/80">{{ $type->nom }}, {{ $type->taille }} cases</div>
                            @if ($bateau = $bateaux->get($type->id))
                                <div class="text-sm mt-1"><span class="font-titre">{{ $bateau->nom }}</span> : {{ lcfirst($bateau->phraseBonus()) }}</div>
                            @endif
                            @if ($equipe)
                                <div class="font-titre text-encre mt-1">{{ $equipe->arme->nom }}</div>
                                <form method="POST" action="{{ route('inventaire.desequiper', $equipe) }}" class="mt-2">
                                    @csrf
                                    <button class="text-xs text-braise hover:underline">Déséquiper</button>
                                </form>
                            @else
                                <div class="text-sm text-encre/80 mt-1">Aucune arme équipée</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Tous mes exemplaires --}}
            <section class="panneau p-4 lg:p-6">
                <h2 class="titre-section mb-2 lg:mb-4">Mes armes ({{ $exemplaires->count() }})</h2>
                @forelse ($exemplaires as $exemplaire)
                    @php($compatibles = $typesBateaux->filter(fn ($t) => $exemplaire->arme->estCompatibleAvec($t)))
                    <div class="flex flex-wrap items-center justify-between gap-3 py-3 border-b border-encre/20 last:border-0">
                        <div>
                            <div class="font-titre">{{ $exemplaire->arme->nom }}</div>
                            <div class="text-xs text-encre/80">
                                {{ $exemplaire->arme->typeBateau?->nom ?? 'Universelle' }} ·
                                @if ($exemplaire->typeBateauEquipe)
                                    <span class="text-encre">équipée sur {{ $exemplaire->typeBateauEquipe->nom }}</span>
                                @else
                                    dans l'inventaire
                                @endif
                            </div>
                        </div>

                        <form method="POST" action="{{ route('inventaire.equiper', $exemplaire) }}" class="flex items-center gap-2">
                            @csrf
                            <select name="type_bateau_id" class="liste text-sm py-1.5">
                                @foreach ($compatibles as $type)
                                    <option value="{{ $type->id }}" @selected($exemplaire->type_bateau_equipe_id === $type->id)>{{ $type->nom }}</option>
                                @endforeach
                            </select>
                            <x-secondary-button type="submit">Équiper</x-secondary-button>
                        </form>
                    </div>
                @empty
                    <p class="text-sm text-encre/80">
                        Tu ne possèdes encore aucune arme. <a href="{{ route('boutique') }}" class="underline underline-offset-4 decoration-encre/40 hover:decoration-encre">Va à la boutique</a>.
                    </p>
                @endforelse
            </section>
        </div>

        {{-- ============ ONGLET AMIS ============ --}}
        <div x-show="onglet === 'amis'" x-cloak class="grid gap-3 lg:gap-6 md:grid-cols-2">
            <div class="space-y-3 lg:space-y-6">
                {{-- Recherche par pseudo (GET : on ne modifie rien) --}}
                <section class="panneau p-4 lg:p-6">
                    <h2 class="titre-section mb-2 lg:mb-4">Chercher un joueur</h2>
                    <form method="GET" action="{{ route('profil') }}" class="flex gap-2">
                        <input type="hidden" name="onglet" value="amis">
                        <input type="text" name="recherche" value="{{ $recherche }}" placeholder="Pseudo…" maxlength="30"
                               class="flex-1 min-w-0 rounded-md bg-white/60 border-encre/40 text-sm">
                        <x-secondary-button type="submit">Chercher</x-secondary-button>
                    </form>

                    @if ($recherche !== '')
                        <div class="mt-4">
                            @forelse ($resultats as $resultat)
                                <div class="flex items-center justify-between py-2 border-b border-encre/20 last:border-0">
                                    <span>{{ $resultat->pseudo }} <span class="text-xs text-encre/80">Niv. {{ $resultat->niveau }}</span></span>
                                    <form method="POST" action="{{ route('amis.demander') }}">
                                        @csrf
                                        <input type="hidden" name="pseudo" value="{{ $resultat->pseudo }}">
                                        <button class="text-sm underline underline-offset-4 decoration-encre/40 hover:decoration-encre">Ajouter</button>
                                    </form>
                                </div>
                            @empty
                                <p class="text-sm text-encre/80">Aucun joueur trouvé.</p>
                            @endforelse
                        </div>
                    @endif
                </section>

                <section class="panneau p-4 lg:p-6">
                    <h2 class="titre-section mb-2 lg:mb-4">Demandes reçues ({{ $demandesRecues->count() }})</h2>
                    @forelse ($demandesRecues as $demandeur)
                        <div class="flex items-center justify-between py-2 border-b border-encre/20 last:border-0">
                            <span>{{ $demandeur->pseudo }}</span>
                            <div class="flex gap-3 text-sm">
                                <form method="POST" action="{{ route('amis.accepter', $demandeur) }}">@csrf<button class="underline underline-offset-4 decoration-encre/40 hover:decoration-encre">Accepter</button></form>
                                <form method="POST" action="{{ route('amis.refuser', $demandeur) }}">@csrf<button class="text-braise hover:underline">Refuser</button></form>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-encre/80">Aucune demande en attente.</p>
                    @endforelse

                    @if ($demandesEnvoyees->count())
                        <h3 class="text-sm text-encre/80 mt-5 mb-2">Demandes envoyées</h3>
                        @foreach ($demandesEnvoyees as $receveur)
                            <div class="flex items-center justify-between py-2 border-b border-encre/20 last:border-0">
                                <span>{{ $receveur->pseudo }} <span class="text-xs text-encre/80">en attente</span></span>
                                <form method="POST" action="{{ route('amis.annuler', $receveur) }}">@csrf<button class="text-sm text-braise hover:underline">Annuler</button></form>
                            </div>
                        @endforeach
                    @endif
                </section>
            </div>

            <section class="panneau p-4 lg:p-6 h-fit">
                <h2 class="titre-section mb-2 lg:mb-4">Mes amis ({{ $amis->count() }})</h2>
                @forelse ($amis as $ami)
                    <div class="flex items-center justify-between py-2 border-b border-encre/20 last:border-0">
                        <div>
                            <div>{{ $ami->pseudo }}</div>
                            <div class="text-xs {{ $ami->presence === 'hors_ligne' ? 'text-encre/80' : 'text-encre' }}">
                                {{ str_replace('_', ' ', $ami->presence) }} · Niv. {{ $ami->niveau }}
                            </div>
                        </div>
                        <form method="POST" action="{{ route('amis.retirer', $ami) }}" onsubmit="return confirm('Retirer {{ $ami->pseudo }} de tes amis ?')">
                            @csrf
                            <button class="text-xs text-braise hover:underline">Retirer</button>
                        </form>
                    </div>
                @empty
                    <p class="text-sm text-encre/80">Aucun ami pour l'instant. Cherche un joueur par son pseudo.</p>
                @endforelse
            </section>
        </div>
        </div>
    </div>
</x-app-layout>
