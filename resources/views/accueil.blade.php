{{-- Maquette 03 : Accueil / Menu principal --}}
<x-app-layout>
    <x-slot name="titre">Accueil</x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 grid gap-6 lg:grid-cols-[1fr_320px]">

        <div class="space-y-6">
            {{-- Carte du joueur : niveau, XP, monnaie --}}
            <section class="panneau p-6 flex flex-col sm:flex-row sm:items-center gap-6">
                <div class="flex items-center justify-center w-20 h-20 rounded-full border-2 border-radar shrink-0">
                    <div class="text-center leading-none">
                        <div class="text-[10px] uppercase tracking-widest text-slate-400">Niv.</div>
                        <div class="font-titre text-3xl text-radar">{{ $joueur->niveau }}</div>
                    </div>
                </div>

                <div class="flex-1">
                    <p class="text-slate-400 text-sm">Bienvenue à bord,</p>
                    <h1 class="font-titre text-2xl">{{ $joueur->pseudo }}</h1>

                    <div class="mt-3">
                        <div class="flex justify-between text-xs text-slate-400 mb-1">
                            <span>Expérience</span>
                            <span>{{ $joueur->xp }} / {{ $joueur->xpPourNiveauSuivant() }} XP</span>
                        </div>
                        <div class="h-2.5 rounded-full bg-abysse border border-acier overflow-hidden">
                            <div class="h-full bg-gradient-to-r from-radar/60 to-radar" style="width: {{ $joueur->pourcentageXp() }}%"></div>
                        </div>
                    </div>
                </div>

                <div class="sm:text-right">
                    <div class="text-xs uppercase tracking-widest text-slate-400">Trésor</div>
                    <div class="font-titre text-2xl text-or flex sm:justify-end items-center gap-2">
                        <x-icone-piece class="w-6 h-6" /> {{ number_format($joueur->monnaie, 0, ',', ' ') }}
                    </div>
                </div>
            </section>

            {{-- Boutons de jeu --}}
            <section class="grid sm:grid-cols-2 gap-4">
                {{-- Un formulaire POST, car cliquer CRÉE une partie en base --}}
                <form method="POST" action="{{ route('parties.ia') }}">
                    @csrf
                    <button class="panneau group p-6 hover:border-radar transition w-full h-full text-left">
                        <div class="titre-section">1v1</div>
                        <div class="font-titre text-2xl mt-1 group-hover:text-radar">Contre l'IA</div>
                        <p class="text-sm text-slate-400 mt-2">Entraîne-toi contre l'ordinateur.</p>
                    </button>
                </form>

                {{-- En ligne : on passe par un salon (maquette 06) --}}
                <a href="{{ route('salons.index') }}" class="panneau group p-6 hover:border-radar transition">
                    <div class="titre-section">1v1</div>
                    <div class="font-titre text-2xl mt-1 group-hover:text-radar">Joueur en ligne</div>
                    <p class="text-sm text-slate-400 mt-2">Affronte un autre joueur en temps réel.</p>
                </a>

                <a href="{{ route('salons.index') }}" class="panneau group p-6 hover:border-radar transition">
                    <div class="titre-section">2v2 → 16v16</div>
                    <div class="font-titre text-2xl mt-1 group-hover:text-radar">Multijoueur</div>
                    <p class="text-sm text-slate-400 mt-2">Crée un salon et joue en équipe.</p>
                </a>

                <a href="{{ route('regles') }}" class="panneau group p-6 hover:border-radar transition">
                    <div class="titre-section">Manuel</div>
                    <div class="font-titre text-2xl mt-1 group-hover:text-radar">Règles du jeu</div>
                    <p class="text-sm text-slate-400 mt-2">Flotte, caisses, armes spéciales et séries.</p>
                </a>
            </section>

            <section class="grid sm:grid-cols-2 gap-4">
                <div class="panneau p-5 flex items-center justify-between opacity-50" title="Bientôt disponible">
                    <span class="font-titre">Boutique · Armurerie</span>
                    <span class="text-xs text-slate-400">bientôt</span>
                </div>
                <a href="{{ route('profile.edit') }}" class="panneau p-5 flex items-center justify-between hover:border-radar transition">
                    <span class="font-titre">Profil · Inventaire</span>
                    <span class="text-radar">→</span>
                </a>
            </section>
        </div>

        {{-- Accès rapide à la liste d'amis --}}
        <aside class="panneau p-5 h-fit">
            <h2 class="titre-section mb-4">Amis ({{ $amis->count() }})</h2>

            @forelse ($amis as $ami)
                <div class="flex items-center justify-between py-2 border-b border-acier/50 last:border-0">
                    <span>{{ $ami->pseudo }}</span>
                    <span class="text-xs {{ $ami->statut_presence === 'hors_ligne' ? 'text-slate-500' : 'text-radar' }}">
                        {{ str_replace('_', ' ', $ami->statut_presence) }}
                    </span>
                </div>
            @empty
                <p class="text-sm text-slate-400">Aucun ami pour l'instant. La gestion des amis arrive avec le profil.</p>
            @endforelse
        </aside>
    </div>
</x-app-layout>
