{{-- Écran d'attente : mon placement est validé, les autres joueurs placent encore --}}
<x-app-layout>
    <x-slot name="titre">En attente</x-slot>

    <div x-data="attente(@js([
            'etat' => $etat,
            'urlEtat' => route('parties.etat', $partie),
            'urlPartie' => route('parties.show', $partie),
            'chrono' => $chrono,
        ]))" class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-12 space-y-6 text-center">

        <div>
            <p class="titre-section">Flotte en position</p>
            <h1 class="font-titre text-4xl mt-2">En attente des autres joueurs</h1>
            <p class="mt-3 text-slate-400">
                Les tirs sont bloqués tant que tout le monde n'a pas validé son placement.
                <span class="block mt-1"><span class="text-radar font-titre" x-text="nbValides"></span> / <span x-text="etat.participants.length"></span> prêts</span>
            </p>
        </div>

        <div class="max-w-sm mx-auto text-left">
            @include('jeu.partials.chrono-placement')
        </div>

        <div class="grid sm:grid-cols-2 gap-4 text-left">
            <template x-for="equipe in [1, 2]" :key="equipe">
                <section class="panneau p-5">
                    <h2 class="titre-section mb-3" :class="equipe !== etat.moi.equipe && '!text-alerte'"
                        x-text="equipe === etat.moi.equipe ? 'Ton équipe' : 'Adversaires'"></h2>
                    <ul class="space-y-2">
                        <template x-for="p in etat.participants.filter((p) => p.equipe === equipe)" :key="p.id">
                            <li class="flex justify-between">
                                <span x-text="p.nom + (p.id === etat.moi.id ? ' (toi)' : '')"></span>
                                <span :class="p.placementValide ? 'text-radar' : 'text-slate-500 animate-pulse'"
                                      x-text="p.placementValide ? '✓ placé' : 'place sa flotte…'"></span>
                            </li>
                        </template>
                    </ul>
                </section>
            </template>
        </div>

        <form method="POST" action="{{ route('parties.abandon', $partie) }}" onsubmit="return confirm('Abandonner ? Ton équipe perdra la partie.')">
            @csrf
            <x-secondary-button type="submit" class="hover:!border-alerte hover:!text-alerte">Abandonner</x-secondary-button>
        </form>
    </div>
</x-app-layout>
