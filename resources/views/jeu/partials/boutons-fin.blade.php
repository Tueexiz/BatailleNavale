{{-- Écrans de fin : partie en ligne → retour au salon (revanche) ; contre l'IA → rejouer --}}
<div class="flex flex-wrap justify-center gap-3">
    @if ($salon)
        <a href="{{ route('salons.show', $salon) }}"><x-primary-button type="button">Retour au salon (revanche)</x-primary-button></a>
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
