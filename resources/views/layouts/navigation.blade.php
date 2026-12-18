@php($joueur = Auth::user())
{{-- Brouillage radar (page de bataille) : le trésor et le niveau trahiraient une caisse ramassée --}}
@php($tresorMasque = $tresorMasque ?? false)
<nav x-data="{ open: false }" class="bg-abysse/80 backdrop-blur border-b border-acier/60 sticky top-0 z-40">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between h-16">
            <div class="flex">
                <a href="{{ route('accueil') }}" class="shrink-0 flex items-center gap-2">
                    <x-application-logo class="h-8 w-8 text-radar" />
                    <span class="font-titre tracking-widest uppercase hidden md:inline">Bataille Navale</span>
                </a>

                <div class="hidden space-x-8 sm:-my-px sm:ms-10 sm:flex">
                    <x-nav-link :href="route('accueil')" :active="request()->routeIs('accueil')">Accueil</x-nav-link>
                    <x-nav-link :href="route('regles')" :active="request()->routeIs('regles')">Règles</x-nav-link>
                    <x-nav-link :href="route('boutique')" :active="request()->routeIs('boutique*')">Boutique</x-nav-link>
                    <x-nav-link :href="route('salons.index')" :active="request()->routeIs('salons.*')">Multijoueur</x-nav-link>
                    <x-nav-link :href="route('profil')" :active="request()->routeIs('profil')">Profil</x-nav-link>
                </div>
            </div>

            <div class="hidden sm:flex sm:items-center sm:gap-5">
                {{-- Niveau + monnaie toujours visibles --}}
                <span class="text-xs uppercase tracking-widest text-slate-400">Niv. <span class="font-titre text-base text-radar">{{ $tresorMasque ? '?' : $joueur->niveau }}</span></span>
                <span class="flex items-center gap-1 font-titre text-or">
                    <x-icone-piece class="w-4 h-4" /> {{ $tresorMasque ? '?' : number_format($joueur->monnaie, 0, ',', ' ') }}
                </span>

                <x-dropdown align="right" width="48">
                    <x-slot name="trigger">
                        <button class="inline-flex items-center px-3 py-2 border border-acier text-sm leading-4 font-medium rounded-md text-slate-200 hover:border-radar focus:outline-none transition">
                            <div>{{ $joueur->pseudo }}</div>
                            <svg class="ms-1 fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" /></svg>
                        </button>
                    </x-slot>

                    <x-slot name="content">
                        <x-dropdown-link :href="route('profil')">Profil</x-dropdown-link>
                        <x-dropdown-link :href="route('profile.edit')">Paramètres du compte</x-dropdown-link>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <x-dropdown-link :href="route('logout')" onclick="event.preventDefault(); this.closest('form').submit();">
                                Déconnexion
                            </x-dropdown-link>
                        </form>
                    </x-slot>
                </x-dropdown>
            </div>

            {{-- Menu burger (mobile) --}}
            <div class="-me-2 flex items-center sm:hidden">
                <button @click="open = ! open" class="p-2 rounded-md text-slate-400 hover:text-white focus:outline-none">
                    <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                        <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                        <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>
    </div>

    <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden border-t border-acier/60">
        <div class="pt-2 pb-3 space-y-1">
            <x-responsive-nav-link :href="route('accueil')" :active="request()->routeIs('accueil')">Accueil</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('regles')" :active="request()->routeIs('regles')">Règles</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('boutique')" :active="request()->routeIs('boutique*')">Boutique</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('salons.index')" :active="request()->routeIs('salons.*')">Multijoueur</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('profil')" :active="request()->routeIs('profil')">Profil</x-responsive-nav-link>
            <x-responsive-nav-link :href="route('profile.edit')" :active="request()->routeIs('profile.*')">Paramètres du compte</x-responsive-nav-link>
        </div>
        <div class="py-3 px-4 border-t border-acier/60 flex justify-between items-center">
            <div>
                <div class="font-medium text-slate-100">{{ $joueur->pseudo }}</div>
                <div class="text-sm text-slate-400">Niv. {{ $tresorMasque ? '?' : $joueur->niveau }} · <span class="text-or">{{ $tresorMasque ? '?' : $joueur->monnaie }} pièces</span></div>
            </div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="text-sm text-alerte">Déconnexion</button>
            </form>
        </div>
    </div>
</nav>
