{{-- Une ligne du classement --}}
@props(['place', 'joueur', 'moi' => false, 'valeur', 'unite', 'detail' => null])
@php($grade = $joueur->grade())
<div class="rang {{ $moi ? 'rang-moi' : '' }}">
    <span class="rang-place {{ $place <= 3 ? 'rang-podium' : '' }}">{{ $place }}</span>
    <img src="{{ $grade['image'] }}" alt="{{ $grade['nom'] }}" title="{{ $grade['nom'] }}" class="h-8 lg:h-10">
    <span class="flex-1 min-w-0">
        <span class="block font-titre lg:text-lg truncate">{{ $joueur->pseudo }}</span>
        @if ($detail)<span class="block text-sm text-encre/80">{{ $detail }}</span>@endif
    </span>
    <span class="text-right whitespace-nowrap">@if ($unite === 'niveau')niveau @endif<span class="font-titre text-xl lg:text-2xl">{{ $valeur }}</span>@if ($unite !== 'niveau') {{ $unite }}@endif</span>
</div>
