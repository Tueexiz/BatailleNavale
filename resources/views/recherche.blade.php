{{-- Duel en ligne : la page cherche un adversaire toute seule. Trouvé, son pseudo surgit de la mer et le duel commence --}}
<x-app-layout>
    <x-slot name="titre">Duel en ligne</x-slot>
    <x-slot name="surScene">1</x-slot>

    @php($grade = $joueur->grade())
    <div x-data="recherche(@js(['url' => route('recherche.avancer'), 'urlQuitter' => route('recherche.quitter')]))" class="recherche">
        <div x-ref="scene" class="absolute inset-0" aria-hidden="true"></div>
        <div class="voile-bas"></div>

        <div class="recherche-bas" :class="depart && 'opacity-0'">
            <div class="min-w-0">
                <h1 class="recherche-titre" aria-live="polite" x-text="titre">On cherche ton adversaire</h1>
                <p class="mt-2 lg:mt-3 lg:text-lg" x-show="!adversaire">
                    <span x-text="duree">0:00</span><span class="ms-4 lg:ms-6" x-show="enLigne !== null" x-text="presents"></span>
                </p>
                <p class="mt-2 lg:mt-3 lg:text-lg flex items-center gap-2.5" x-show="adversaire" x-cloak>
                    <img :src="adversaire?.image" alt="" class="h-10 lg:h-12"><span x-text="adversaire?.nom"></span>
                </p>
                <p class="mt-2 lg:text-lg max-w-[46ch]" x-show="attenteLongue && !adversaire" x-cloak>
                    Affronte l'IA en attendant : si quelqu'un cherche un duel, tu seras prévenu pendant ta partie.
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-x-6 gap-y-3 shrink-0" x-show="!adversaire">
                <form method="POST" action="{{ route('parties.ia') }}" x-show="attenteLongue" x-cloak>
                    @csrf
                    <button class="bouton-vif">Affronter l'IA</button>
                </form>
                <a href="{{ route('salons.index', ['equipe' => 1]) }}" class="lien">Défier un ami</a>
                <a href="{{ route('accueil') }}" class="lien">Annuler</a>
            </div>
        </div>
    </div>
</x-app-layout>
