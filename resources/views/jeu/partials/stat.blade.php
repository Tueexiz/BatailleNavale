{{-- Un chiffre et ce qu'il compte. data-compteur : le nombre défile depuis 0 (resources/js/interface/animations.js) --}}
<div>
    <div class="font-titre text-3xl tabular-nums {{ $couleur ?? '' }}" data-compteur>{{ $valeur }}</div>
    <div class="text-sm text-encre/80">{{ $label }}</div>
</div>
