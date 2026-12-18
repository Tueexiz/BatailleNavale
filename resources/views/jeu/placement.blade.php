{{-- Maquette 07 : In-Game, placement des bateaux & caisses --}}
<x-app-layout>
    <x-slot name="titre">Placement</x-slot>

    <div x-data="placement(@js([
        'taille' => $partie->taille_grille,
        'flotte' => $flotte,
        'url' => route('parties.placement.valider', $partie),
        'allies' => $allies,
        // Partie en ligne : de quoi écouter Reverb et recharger les navires des coéquipiers
        'partieId' => $partie->mode === 'ia' ? null : $partie->id,
        'urlAllies' => $partie->mode === 'ia' ? null : route('parties.allies', $partie),
        'urlPartie' => route('parties.show', $partie),
        // Chrono de placement (null contre l'IA)
        'chrono' => $chrono,
    ]))" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6 grid gap-6 lg:grid-cols-[1fr_300px]">

        {{-- Scène 3D --}}
        <div class="panneau relative overflow-hidden h-fit">
            <div class="absolute top-3 inset-x-0 flex justify-around pointer-events-none z-10">
                <span class="titre-section">{{ $partie->mode === 'equipe' ? 'Grille de ton équipe' : 'Ta flotte' }}</span>
                <span class="titre-section !text-alerte">Grille ennemie</span>
            </div>
            <div x-ref="scene" class="h-[60vh] min-h-[420px] w-full"></div>
            <p class="absolute bottom-3 inset-x-0 text-center text-xs text-slate-400 pointer-events-none">
                Clic : poser · R : tourner · Clic-glisser : tourner la caméra · Molette : zoom
            </p>
        </div>

        {{-- Panneau de contrôle --}}
        <aside class="panneau p-5 space-y-5 h-fit">
            @include('jeu.partials.chrono-placement')
            @if ($partie->mode === 'equipe')
                {{-- Mode équipe : grille commune, on ne pose pas sur les navires des coéquipiers --}}
                <div class="rounded-md border border-acier p-3 text-sm space-y-1">
                    <div class="titre-section">Équipe {{ $moi->equipe }} · grille {{ $partie->taille_grille }}×{{ $partie->taille_grille }}</div>
                    <p class="text-slate-400">Tes coéquipiers placent sur la même grille. Leurs navires validés sont en bleu.</p>
                    <div class="max-h-32 overflow-y-auto pe-1">
                        <template x-for="j in allies.joueurs" :key="j.nom">
                            <div class="flex justify-between"><span x-text="j.nom"></span>
                                <span :class="j.valide ? 'text-radar' : 'text-slate-500'" x-text="j.valide ? '✓ placé' : 'en cours…'"></span></div>
                        </template>
                    </div>
                </div>
            @endif
            <div>
                <h2 class="titre-section">Étape</h2>
                <p class="mt-1 text-lg" x-show="etape === 'navires'">Place tes navires sur ta grille.</p>
                <p class="mt-1 text-lg" x-show="etape === 'caisses'">
                    Cache <span class="text-or" x-text="caissesRestantes"></span> caisse(s) sur la grille ennemie.
                    <span class="block text-sm text-slate-400">Elles sont pour toi : tire dessus pendant la partie pour les ramasser.</span>
                </p>
                <p class="mt-1 text-lg text-radar" x-show="etape === 'termine'">Prêt au combat !</p>
            </div>

            <ul class="space-y-1">
                <template x-for="(navire, i) in flotte" :key="navire.nom">
                    <li class="flex items-center justify-between px-3 py-2 rounded-md border"
                        :class="i < navires.length ? 'border-acier text-slate-500 line-through'
                              : (i === indexNavire ? 'border-radar text-radar' : 'border-acier/50')">
                        <span x-text="navire.nom"></span>
                        <span class="flex gap-0.5">
                            <template x-for="n in navire.taille"><span class="w-2.5 h-2.5 rounded-sm bg-current"></span></template>
                        </span>
                    </li>
                </template>
            </ul>

            <div class="flex gap-2">
                <x-secondary-button class="flex-1 justify-center" @click="tourner()" x-bind:disabled="etape !== 'navires'">
                    <span x-text="orientation === 'H' ? '↔ Horizontal' : '↕ Vertical'"></span>
                </x-secondary-button>
                <x-secondary-button class="flex-1 justify-center" @click="aleatoire()">Aléatoire</x-secondary-button>
            </div>

            <div class="flex gap-2">
                <x-secondary-button class="justify-center" @click="recommencer()">Recommencer</x-secondary-button>
                <x-primary-button type="button" class="flex-1" @click="valider()" x-bind:disabled="etape !== 'termine' || envoi">
                    <span x-text="envoi ? 'Envoi…' : 'Au combat !'"></span>
                </x-primary-button>
            </div>

            <p x-show="erreur" x-text="erreur" class="text-sm text-alerte"></p>
        </aside>
    </div>
</x-app-layout>
