{{-- Le signe d'un résultat de tir, le même que sur la grille. resultat : une expression Alpine, ex. "coup.resultat" --}}
@props(['resultat'])
<span class="signe" aria-hidden="true" :data-signe="{{ $resultat }}"></span>
