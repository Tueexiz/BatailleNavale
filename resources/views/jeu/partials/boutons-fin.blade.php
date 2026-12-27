{{-- Écrans de fin : partie en ligne → retour au salon (revanche) ; contre l'IA → rejouer --}}
<div class="flex flex-wrap justify-center gap-2 lg:gap-3 max-lg:[&>*]:flex-1 max-lg:[&_button]:w-full max-lg:[&_button]:!px-3 max-lg:[&_button]:min-h-12 max-lg:[&_button]:text-sm">
    @if ($salon)
        <a href="{{ route('salons.show', $salon) }}"><x-primary-button type="button">Retour au salon (revanche)</x-primary-button></a>
    @elseif ($partie->mode === 'joueur')
        <a href="{{ route('recherche') }}"><x-primary-button type="button">Nouveau duel</x-primary-button></a>
    @elseif ($partie->mode !== 'ia')
        <a href="{{ route('salons.index') }}"><x-primary-button type="button">Trouver un salon</x-primary-button></a>
    @else
        <form method="POST" action="{{ route('parties.ia') }}">
            @csrf
            <x-primary-button>Rejouer contre l'IA</x-primary-button>
        </form>
    @endif
    <a href="{{ route('accueil') }}"><x-secondary-button class="h-full">Retour à l'accueil</x-secondary-button></a>
</div>
