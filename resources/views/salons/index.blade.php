{{-- Maquette 06 (1/2) : multijoueur, créer ou rejoindre un salon --}}
<x-app-layout>
    <x-slot name="titre">Salons</x-slot>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6">
        <div>
            <p class="titre-section">Multijoueur</p>
            <h1 class="font-titre text-3xl">Salons de bataille</h1>
        </div>

        @if ($monSalon)
            <a href="{{ route('salons.show', $monSalon) }}" class="panneau p-4 flex items-center justify-between border-radar hover:brightness-110">
                <span>Tu es déjà dans le salon <span class="font-titre text-radar tracking-widest">{{ $monSalon->code }}</span>.</span>
                <span class="text-radar">Y retourner →</span>
            </a>
        @endif

        @if (request('expulse'))
            <div class="panneau p-4 border-alerte text-alerte text-sm">L'hôte t'a retiré du salon.</div>
        @endif

        @if ($errors->any())
            <div class="panneau p-4 border-alerte text-alerte text-sm">{{ $errors->first() }}</div>
        @endif

        <div class="grid md:grid-cols-2 gap-6">
            {{-- Créer un salon --}}
            <form method="POST" action="{{ route('salons.creer') }}" class="panneau p-6 space-y-4">
                @csrf
                <h2 class="titre-section">Créer un salon</h2>
                <label class="block text-sm text-slate-300">
                    Mode de jeu
                    <select name="taille_equipe" class="mt-1 w-full bg-abysse border-acier text-slate-100 focus:border-radar focus:ring-radar rounded-md">
                        <option value="1">1v1 : duel contre un joueur</option>
                        @for ($n = 2; $n <= 16; $n++)
                            <option value="{{ $n }}">{{ $n }}v{{ $n }} : équipes, grille de {{ \App\Models\Partie::tailleGrillePour($n) }}×{{ \App\Models\Partie::tailleGrillePour($n) }}</option>
                        @endfor
                    </select>
                </label>
                <label class="flex items-start gap-2 text-sm text-slate-300">
                    <input type="checkbox" name="est_prive" value="1" class="mt-0.5 rounded bg-abysse border-acier text-radar focus:ring-radar">
                    <span>Salon privé <span class="block text-xs text-slate-400">Caché de la liste : on ne le rejoint qu'avec son code ou ton invitation.</span></span>
                </label>
                <p class="text-xs text-slate-400">Tu seras l'hôte : tu lances la partie quand tout le monde est prêt. Un code court te permet d'inviter tes amis.</p>
                <x-primary-button class="w-full">Créer le salon</x-primary-button>
            </form>

            {{-- Rejoindre avec un code --}}
            <form method="POST" action="{{ route('salons.rejoindre.code') }}" class="panneau p-6 space-y-4">
                @csrf
                <h2 class="titre-section">Rejoindre avec un code</h2>
                <x-text-input name="code" placeholder="EX : K7QF2M" maxlength="8" required
                              class="w-full uppercase tracking-[0.4em] font-titre text-center text-xl" value="{{ old('code') }}" />
                <p class="text-xs text-slate-400">Demande le code à l'hôte du salon (il est affiché en haut de sa page).</p>
                <x-secondary-button type="submit" class="w-full justify-center">Rejoindre</x-secondary-button>
            </form>
        </div>

        {{-- Liste des salons ouverts --}}
        <section class="panneau p-6">
            <h2 class="titre-section mb-4">Salons publics ouverts ({{ $salonsOuverts->count() }})</h2>
            @forelse ($salonsOuverts as $salon)
                <div class="flex flex-wrap items-center justify-between gap-3 py-3 border-b border-acier/50 last:border-0">
                    <div class="flex items-center gap-4">
                        <span class="font-titre text-xl w-20">{{ $salon->taille_equipe }}v{{ $salon->taille_equipe }}</span>
                        <div>
                            <div>Salon de <span class="text-radar">{{ $salon->hote->pseudo }}</span></div>
                            <div class="text-xs text-slate-400">Code {{ $salon->code }} · {{ $salon->membres_count }} / {{ 2 * $salon->taille_equipe }} joueurs</div>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('salons.rejoindre', $salon) }}">
                        @csrf
                        <x-secondary-button type="submit">Rejoindre</x-secondary-button>
                    </form>
                </div>
            @empty
                <p class="text-sm text-slate-400">Aucun salon ouvert pour l'instant. Crée le tien !</p>
            @endforelse
        </section>
    </div>
</x-app-layout>
