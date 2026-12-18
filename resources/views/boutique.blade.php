{{-- Maquette 04 : Boutique / Armurerie --}}
<x-app-layout>
    <x-slot name="titre">Boutique</x-slot>

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8 space-y-6" x-data="{ filtre: 'toutes' }">

        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <p class="titre-section">Armurerie</p>
                <h1 class="font-titre text-3xl">Boutique</h1>
                <p class="text-sm text-slate-400 mt-1">Les armes se débloquent avec ton niveau et s'achètent avec tes pièces.</p>
            </div>
            <div class="text-right">
                <div class="text-xs uppercase tracking-widest text-slate-400">Ton trésor · Niv. {{ $joueur->niveau }}</div>
                <div class="font-titre text-2xl text-or flex justify-end items-center gap-2">
                    <x-icone-piece class="w-6 h-6" /> {{ number_format($joueur->monnaie, 0, ',', ' ') }}
                </div>
            </div>
        </div>

        @include('partials.messages')

        {{-- Filtres (Alpine) : on change simplement la variable "filtre" --}}
        <div class="flex flex-wrap gap-2">
            <button type="button" @click="filtre = 'toutes'"
                    :class="filtre === 'toutes' ? 'border-radar text-radar' : 'border-acier text-slate-300'"
                    class="px-3 py-1.5 rounded-full border text-sm transition">Toutes</button>
            <button type="button" @click="filtre = 'universelle'"
                    :class="filtre === 'universelle' ? 'border-radar text-radar' : 'border-acier text-slate-300'"
                    class="px-3 py-1.5 rounded-full border text-sm transition">Universelles</button>
            @foreach ($typesBateaux as $type)
                <button type="button" @click="filtre = '{{ $type->id }}'"
                        :class="filtre === '{{ $type->id }}' ? 'border-radar text-radar' : 'border-acier text-slate-300'"
                        class="px-3 py-1.5 rounded-full border text-sm transition">{{ $type->nom }}</button>
            @endforeach
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach ($armes as $arme)
                @php
                    $verrouillee = $joueur->niveau < $arme->niveau_requis;
                    $tropChere = ! $verrouillee && $joueur->monnaie < $arme->prix;
                    $nbPossedes = $possedes[$arme->id] ?? 0;
                @endphp

                {{-- La carte s'affiche si le filtre est "toutes", "universelle" (pour les universelles) ou l'id de son bateau --}}
                <article x-show="filtre === 'toutes' || filtre === '{{ $arme->type_bateau_id ?? 'universelle' }}'"
                         class="panneau p-5 flex flex-col {{ $verrouillee ? 'opacity-60' : '' }}">
                    <div class="flex items-start justify-between gap-3">
                        <h2 class="font-titre text-xl {{ $verrouillee ? 'text-slate-400' : 'text-radar' }}">{{ $arme->nom }}</h2>
                        @if ($verrouillee)
                            {{-- Cadenas --}}
                            <svg class="w-5 h-5 text-slate-400 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-label="Verrouillée">
                                <path fill-rule="evenodd" d="M10 2a4 4 0 00-4 4v2H5a1 1 0 00-1 1v7a1 1 0 001 1h10a1 1 0 001-1V9a1 1 0 00-1-1h-1V6a4 4 0 00-4-4zm2 6V6a2 2 0 10-4 0v2h4z" clip-rule="evenodd"/>
                            </svg>
                        @endif
                    </div>

                    <p class="text-sm text-slate-300 mt-2 flex-1">{{ $arme->description }}</p>

                    <dl class="mt-4 grid grid-cols-2 gap-x-4 gap-y-1 text-sm">
                        <dt class="text-slate-400">Bateau</dt>
                        <dd class="text-right">{{ $arme->typeBateau?->nom ?? 'Universelle' }}</dd>
                        <dt class="text-slate-400">Recharge</dt>
                        <dd class="text-right">{{ $arme->recharge_tirs }} tirs</dd>
                        <dt class="text-slate-400">Niveau requis</dt>
                        <dd class="text-right">{{ $arme->niveau_requis }}</dd>
                        <dt class="text-slate-400">Possédées</dt>
                        <dd class="text-right">{{ $nbPossedes }}</dd>
                    </dl>

                    <div class="mt-4 pt-4 border-t border-acier/60 flex items-center justify-between gap-3">
                        <span class="font-titre text-xl text-or flex items-center gap-1.5">
                            <x-icone-piece class="w-5 h-5" /> {{ number_format($arme->prix, 0, ',', ' ') }}
                        </span>

                        @if ($verrouillee)
                            <span class="text-sm text-slate-400">Niveau {{ $arme->niveau_requis }} requis</span>
                        @elseif ($tropChere)
                            <span class="text-sm text-alerte">Pas assez de pièces</span>
                        @else
                            {{-- Achat = POST (il modifie la base) --}}
                            <form method="POST" action="{{ route('boutique.acheter', $arme) }}">
                                @csrf
                                <x-primary-button>Acheter</x-primary-button>
                            </form>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>

        <p class="text-sm text-slate-400">
            Tu as acheté une arme ? <a href="{{ route('profil', ['onglet' => 'inventaire']) }}" class="text-radar hover:underline">Équipe-la depuis ton inventaire</a>.
        </p>
    </div>
</x-app-layout>
