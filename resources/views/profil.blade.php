{{-- Maquette 05 : Profil / Inventaire / Amis (3 onglets Alpine) --}}
<x-app-layout>
    <x-slot name="titre">Profil</x-slot>

    {{-- "onglet" est la variable Alpine qui décide quel panneau est visible --}}
    <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6" x-data="{ onglet: '{{ $onglet }}' }">

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="titre-section">Quartier général</p>
                <h1 class="font-titre text-3xl">{{ $joueur->pseudo }}</h1>
            </div>
            <a href="{{ route('profile.edit') }}" class="text-sm text-slate-400 hover:text-radar">Paramètres du compte →</a>
        </div>

        @include('partials.messages')

        <div class="flex gap-2 border-b border-acier/60">
            @foreach (['profil' => 'Profil', 'inventaire' => 'Inventaire', 'amis' => 'Amis'] as $cle => $titre)
                <button type="button" @click="onglet = '{{ $cle }}'"
                        :class="onglet === '{{ $cle }}' ? 'border-radar text-radar' : 'border-transparent text-slate-400 hover:text-slate-200'"
                        class="px-4 py-2 -mb-px border-b-2 font-titre uppercase tracking-widest text-sm transition">
                    {{ $titre }}
                    @if ($cle === 'amis' && $demandesRecues->count())
                        <span class="ml-1 px-1.5 rounded-full bg-alerte text-white text-xs">{{ $demandesRecues->count() }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        {{-- ============ ONGLET PROFIL ============ --}}
        <div x-show="onglet === 'profil'" class="space-y-6">
            <section class="panneau p-6 flex flex-col sm:flex-row sm:items-center gap-6">
                <div class="flex items-center justify-center w-20 h-20 rounded-full border-2 border-radar shrink-0">
                    <div class="text-center leading-none">
                        <div class="text-[10px] uppercase tracking-widest text-slate-400">Niv.</div>
                        <div class="font-titre text-3xl text-radar">{{ $joueur->niveau }}</div>
                    </div>
                </div>
                <div class="flex-1">
                    <div class="flex justify-between text-xs text-slate-400 mb-1">
                        <span>Expérience</span>
                        <span>{{ $joueur->xp }} / {{ $joueur->xpPourNiveauSuivant() }} XP</span>
                    </div>
                    <div class="h-2.5 rounded-full bg-abysse border border-acier overflow-hidden">
                        <div class="h-full bg-gradient-to-r from-radar/60 to-radar" style="width: {{ $joueur->pourcentageXp() }}%"></div>
                    </div>
                </div>
                <div class="sm:text-right">
                    <div class="text-xs uppercase tracking-widest text-slate-400">Trésor</div>
                    <div class="font-titre text-2xl text-or flex sm:justify-end items-center gap-2">
                        <x-icone-piece class="w-6 h-6" /> {{ number_format($joueur->monnaie, 0, ',', ' ') }}
                    </div>
                </div>
            </section>

            <section class="panneau p-6">
                <h2 class="titre-section mb-4">Statistiques</h2>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    @include('jeu.partials.stat', ['valeur' => $stats['parties'], 'label' => 'parties jouées'])
                    @include('jeu.partials.stat', ['valeur' => $stats['victoires'], 'label' => 'victoires', 'couleur' => 'text-radar'])
                    @include('jeu.partials.stat', ['valeur' => $stats['defaites'], 'label' => 'défaites', 'couleur' => 'text-alerte'])
                    @include('jeu.partials.stat', ['valeur' => $stats['ratio'].'%', 'label' => 'victoires / parties'])
                    @include('jeu.partials.stat', ['valeur' => $stats['precision'].'%', 'label' => 'précision'])
                    @include('jeu.partials.stat', ['valeur' => $stats['meilleure_serie'], 'label' => 'meilleure série', 'couleur' => 'text-or'])
                    @include('jeu.partials.stat', ['valeur' => $stats['caisses'], 'label' => 'caisses ramassées', 'couleur' => 'text-or'])
                    @if ($stats['sans_vainqueur'])
                        @include('jeu.partials.stat', ['valeur' => $stats['sans_vainqueur'], 'label' => 'abandonnées (sans vainqueur)'])
                    @endif
                </div>
            </section>

            <section class="panneau p-6">
                <h2 class="titre-section mb-4">Dernières parties</h2>
                @forelse ($historique as $participation)
                    @php
                        $partie = $participation->partie;
                        $gagne = $participation->equipe === $partie->equipe_gagnante;
                        // Partie abandonnée par tous les joueurs : sans vainqueur
                        [$resultat, $couleur] = match (true) {
                            $partie->equipe_gagnante === null => ['Abandonnée', 'text-slate-400'],
                            $gagne => ['Victoire', 'text-radar'],
                            default => ['Défaite', 'text-alerte'],
                        };
                        $adversaires = $partie->participants->where('equipe', '!=', $participation->equipe);
                        $nomAdversaires = $adversaires->map(fn ($a) => $a->est_ia ? 'IA' : ($a->user?->pseudo ?? 'Joueur supprimé'))->join(', ');
                    @endphp
                    <a href="{{ route('parties.fin', $partie) }}" class="flex items-center justify-between gap-3 py-3 border-b border-acier/50 last:border-0 hover:bg-white/5 px-2 rounded">
                        <span class="font-titre w-24 {{ $couleur }}">{{ $resultat }}</span>
                        <span class="flex-1 truncate">contre {{ $nomAdversaires }}</span>
                        <span class="text-sm text-slate-400">{{ $partie->fin_at?->format('d/m/Y H:i') }}</span>
                    </a>
                @empty
                    <p class="text-sm text-slate-400">Aucune partie terminée pour l'instant. Lance une bataille depuis l'accueil !</p>
                @endforelse
            </section>
        </div>

        {{-- ============ ONGLET INVENTAIRE ============ --}}
        <div x-show="onglet === 'inventaire'" x-cloak class="space-y-6">
            {{-- Un emplacement par type de bateau --}}
            <section class="panneau p-6">
                <h2 class="titre-section mb-4">Emplacements de ta flotte</h2>
                <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @foreach ($typesBateaux as $type)
                        @php($equipe = $exemplaires->firstWhere('type_bateau_equipe_id', $type->id))
                        <div class="rounded-lg border {{ $equipe ? 'border-radar/60' : 'border-acier border-dashed' }} p-3">
                            <div class="text-sm text-slate-400">{{ $type->nom }} <span class="text-xs">({{ $type->taille }} cases)</span></div>
                            @if ($equipe)
                                <div class="font-titre text-radar mt-1">{{ $equipe->arme->nom }}</div>
                                <form method="POST" action="{{ route('inventaire.desequiper', $equipe) }}" class="mt-2">
                                    @csrf
                                    <button class="text-xs text-alerte hover:underline">Déséquiper</button>
                                </form>
                            @else
                                <div class="text-sm text-slate-500 mt-1">Aucune arme équipée</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Tous mes exemplaires --}}
            <section class="panneau p-6">
                <h2 class="titre-section mb-4">Mes armes ({{ $exemplaires->count() }})</h2>
                @forelse ($exemplaires as $exemplaire)
                    @php($compatibles = $typesBateaux->filter(fn ($t) => $exemplaire->arme->estCompatibleAvec($t)))
                    <div class="flex flex-wrap items-center justify-between gap-3 py-3 border-b border-acier/50 last:border-0">
                        <div>
                            <div class="font-titre">{{ $exemplaire->arme->nom }}</div>
                            <div class="text-xs text-slate-400">
                                {{ $exemplaire->arme->typeBateau?->nom ?? 'Universelle' }} ·
                                @if ($exemplaire->typeBateauEquipe)
                                    <span class="text-radar">équipée sur {{ $exemplaire->typeBateauEquipe->nom }}</span>
                                @else
                                    dans l'inventaire
                                @endif
                            </div>
                        </div>

                        <form method="POST" action="{{ route('inventaire.equiper', $exemplaire) }}" class="flex items-center gap-2">
                            @csrf
                            <select name="type_bateau_id" class="rounded-md bg-abysse border-acier text-sm py-1.5">
                                @foreach ($compatibles as $type)
                                    <option value="{{ $type->id }}" @selected($exemplaire->type_bateau_equipe_id === $type->id)>{{ $type->nom }}</option>
                                @endforeach
                            </select>
                            <x-secondary-button type="submit">Équiper</x-secondary-button>
                        </form>
                    </div>
                @empty
                    <p class="text-sm text-slate-400">
                        Tu ne possèdes encore aucune arme. <a href="{{ route('boutique') }}" class="text-radar hover:underline">Va à la boutique</a>.
                    </p>
                @endforelse
            </section>
        </div>

        {{-- ============ ONGLET AMIS ============ --}}
        <div x-show="onglet === 'amis'" x-cloak class="grid gap-6 md:grid-cols-2">
            <div class="space-y-6">
                {{-- Recherche par pseudo (GET : on ne modifie rien) --}}
                <section class="panneau p-6">
                    <h2 class="titre-section mb-4">Chercher un joueur</h2>
                    <form method="GET" action="{{ route('profil') }}" class="flex gap-2">
                        <input type="hidden" name="onglet" value="amis">
                        <input type="text" name="recherche" value="{{ $recherche }}" placeholder="Pseudo…" maxlength="30"
                               class="flex-1 rounded-md bg-abysse border-acier text-sm">
                        <x-secondary-button type="submit">Chercher</x-secondary-button>
                    </form>

                    @if ($recherche !== '')
                        <div class="mt-4">
                            @forelse ($resultats as $resultat)
                                <div class="flex items-center justify-between py-2 border-b border-acier/50 last:border-0">
                                    <span>{{ $resultat->pseudo }} <span class="text-xs text-slate-400">Niv. {{ $resultat->niveau }}</span></span>
                                    <form method="POST" action="{{ route('amis.demander') }}">
                                        @csrf
                                        <input type="hidden" name="pseudo" value="{{ $resultat->pseudo }}">
                                        <button class="text-sm text-radar hover:underline">Ajouter</button>
                                    </form>
                                </div>
                            @empty
                                <p class="text-sm text-slate-400">Aucun joueur trouvé.</p>
                            @endforelse
                        </div>
                    @endif
                </section>

                <section class="panneau p-6">
                    <h2 class="titre-section mb-4">Demandes reçues ({{ $demandesRecues->count() }})</h2>
                    @forelse ($demandesRecues as $demandeur)
                        <div class="flex items-center justify-between py-2 border-b border-acier/50 last:border-0">
                            <span>{{ $demandeur->pseudo }}</span>
                            <div class="flex gap-3 text-sm">
                                <form method="POST" action="{{ route('amis.accepter', $demandeur) }}">@csrf<button class="text-radar hover:underline">Accepter</button></form>
                                <form method="POST" action="{{ route('amis.refuser', $demandeur) }}">@csrf<button class="text-alerte hover:underline">Refuser</button></form>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-slate-400">Aucune demande en attente.</p>
                    @endforelse

                    @if ($demandesEnvoyees->count())
                        <h3 class="text-sm text-slate-300 mt-5 mb-2">Demandes envoyées</h3>
                        @foreach ($demandesEnvoyees as $receveur)
                            <div class="flex items-center justify-between py-2 border-b border-acier/50 last:border-0">
                                <span>{{ $receveur->pseudo }} <span class="text-xs text-slate-400">en attente</span></span>
                                <form method="POST" action="{{ route('amis.annuler', $receveur) }}">@csrf<button class="text-sm text-alerte hover:underline">Annuler</button></form>
                            </div>
                        @endforeach
                    @endif
                </section>
            </div>

            <section class="panneau p-6 h-fit">
                <h2 class="titre-section mb-4">Mes amis ({{ $amis->count() }})</h2>
                @forelse ($amis as $ami)
                    <div class="flex items-center justify-between py-2 border-b border-acier/50 last:border-0">
                        <div>
                            <div>{{ $ami->pseudo }}</div>
                            <div class="text-xs {{ $ami->presence === 'hors_ligne' ? 'text-slate-500' : 'text-radar' }}">
                                {{ str_replace('_', ' ', $ami->presence) }} · Niv. {{ $ami->niveau }}
                            </div>
                        </div>
                        <form method="POST" action="{{ route('amis.retirer', $ami) }}" onsubmit="return confirm('Retirer {{ $ami->pseudo }} de tes amis ?')">
                            @csrf
                            <button class="text-xs text-alerte hover:underline">Retirer</button>
                        </form>
                    </div>
                @empty
                    <p class="text-sm text-slate-400">Aucun ami pour l'instant. Cherche un joueur par son pseudo.</p>
                @endforelse
            </section>
        </div>
    </div>
</x-app-layout>
