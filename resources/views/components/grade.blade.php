{{-- L'insigne d'un grade et, si on veut, son nom. grade : le tableau de User::grade() --}}
@props(['grade', 'nom' => true])
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5']) }}>
    <img src="{{ $grade['image'] }}" alt="{{ $nom ? '' : $grade['nom'] }}" title="{{ $grade['nom'] }}" width="16" height="20" class="h-[1.25em] w-auto">@if ($nom)<span>{{ $grade['nom'] }}</span>@endif
</span>
