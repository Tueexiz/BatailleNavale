{{-- Maquette 06 (1/2) : multijoueur, créer ou rejoindre un salon --}}
<x-app-layout>
    <x-slot name="titre">Salons</x-slot>

    <x-fond-mer :mot="['EN LIGNE']" vue="page" />

    <div class="max-w-6xl mx-auto coque px-3 sm:px-6 lg:px-8 lg:pb-10 sous-titre-en-mer space-y-6"
         x-data="{ volet: '{{ old('code') ? 'code' : 'creer' }}' }">
        <h1 class="sr-only">Jouer en ligne</h1>

        @if ($monSalon)
            <a href="{{ route('salons.show', $monSalon) }}" class="panneau border p-4 flex items-center justify-between border-encre ">
                <span>Tu es déjà dans le salon <span class="font-titre text-encre tracking-widest">{{ $monSalon->code }}</span>.</span>
                <span class="text-encre inline-flex items-center gap-2 whitespace-nowrap">Y retourner <x-fleche /></span>
            </a>
        @endif

        @if (request('expulse'))
            <div class="panneau border p-4 border-braise text-braise text-sm">L'hôte t'a retiré du salon.</div>
        @endif

        @if ($errors->any())
            <div class="panneau border p-4 border-braise text-braise text-sm">{{ $errors->first() }}</div>
        @endif

        <div class="volets" role="group" aria-label="Jouer en ligne">
            @foreach (['creer' => 'Créer', 'code' => 'Avec un code', 'ouverts' => 'Ouverts ('.$salonsOuverts->count().')'] as $cle => $nom)
                <button type="button" class="onglet" @click="volet = '{{ $cle }}'" :class="volet === '{{ $cle }}' && 'onglet-actif'" :aria-pressed="volet === '{{ $cle }}'">{{ $nom }}</button>
            @endforeach
        </div>

        <div class="coque-defile space-y-6">
        <div class="grid lg:grid-cols-2 gap-6" :class="volet === 'ouverts' && 'max-lg:hidden'">
            {{-- Créer un salon --}}
            <form method="POST" action="{{ route('salons.creer') }}" class="panneau p-5 lg:p-6 space-y-4" :class="volet !== 'creer' && 'max-lg:hidden'">
                @csrf
                <h2 class="titre-section">Créer un salon</h2>
                <label class="block text-sm text-encre/80">
                    Mode de jeu
                    <select name="taille_equipe" class="liste mt-1 w-full">
                        {{-- ?equipe=2 : l'accueil présélectionne le mode choisi --}}
                        <option value="1">1v1 : duel contre un joueur</option>
                        @for ($n = 2; $n <= 16; $n++)
                            <option value="{{ $n }}" @selected((int) old('taille_equipe', request('equipe')) === $n)>{{ $n }}v{{ $n }} : équipes, grille de {{ \App\Models\Partie::tailleGrillePour($n) }}×{{ \App\Models\Partie::tailleGrillePour($n) }}</option>
                        @endfor
                    </select>
                </label>
                <label class="flex items-start gap-2 text-sm text-encre/80">
                    <input type="checkbox" name="est_prive" value="1" class="mt-0.5 rounded bg-white/60 border-encre/40 text-encre focus:ring-encre">
                    <span>Salon privé <span class="block text-xs text-encre/80">Caché de la liste : on ne le rejoint qu'avec son code ou ton invitation. Partie amicale, sans points au classement.</span></span>
                </label>
                <p class="text-xs text-encre/80">Tu seras l'hôte : tu lances la partie quand tout le monde est prêt. Un code court te permet d'inviter tes amis.</p>
                <x-primary-button class="w-full">Créer le salon</x-primary-button>
            </form>

            {{-- Rejoindre avec un code --}}
            <form method="POST" action="{{ route('salons.rejoindre.code') }}" class="panneau p-5 lg:p-6 space-y-4 max-lg:hidden" :class="volet === 'code' && 'max-lg:!block'">
                @csrf
                <h2 class="titre-section">Rejoindre avec un code</h2>
                <x-text-input name="code" placeholder="EX : K7QF2M" maxlength="8" required
                              class="w-full uppercase tracking-[0.4em] font-titre text-center text-xl" value="{{ old('code') }}" />
                <p class="text-xs text-encre/80">Demande le code à l'hôte du salon (il est affiché en haut de sa page).</p>
                <x-secondary-button type="submit" class="w-full justify-center">Rejoindre</x-secondary-button>
            </form>
        </div>

        {{-- Liste des salons ouverts --}}
        <section class="panneau p-5 lg:p-6 !mt-0 lg:!mt-6 max-lg:hidden" :class="volet === 'ouverts' && 'max-lg:!block'">
            <h2 class="titre-section mb-4">Salons publics ouverts ({{ $salonsOuverts->count() }})</h2>
            @forelse ($salonsOuverts as $salon)
                <div class="flex flex-wrap items-center justify-between gap-3 py-3 border-b border-encre/20 last:border-0">
                    <div class="flex items-center gap-4">
                        <span class="font-titre text-xl w-20">{{ $salon->taille_equipe }}v{{ $salon->taille_equipe }}</span>
                        <div>
                            <div>Salon de <span class="text-encre">{{ $salon->hote->pseudo }}</span></div>
                            <div class="text-xs text-encre/80">Code {{ $salon->code }} · {{ $salon->membres_count }} / {{ 2 * $salon->taille_equipe }} joueurs</div>
                        </div>
                    </div>
                    <form method="POST" action="{{ route('salons.rejoindre', $salon) }}">
                        @csrf
                        <x-secondary-button type="submit">Rejoindre</x-secondary-button>
                    </form>
                </div>
            @empty
                <p class="text-sm text-encre/80">Aucun salon ouvert pour l'instant. Crée le tien !</p>
            @endforelse
        </section>
        </div>
    </div>
</x-app-layout>
